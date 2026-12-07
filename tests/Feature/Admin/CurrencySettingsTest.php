<?php

declare(strict_types=1);

use App\Actions\Currencies\CreateCurrency;
use App\Actions\Currencies\SetCurrencyEnabled;
use App\Models\Pas\AuditLog;
use App\Models\Pas\Currency;
use App\Models\Pas\School;
use App\Models\User;
use App\Policies\Pas\CurrencyPolicy;
use App\Services\CurrencyService;
use App\Support\CurrencyDefinitions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    useLmsSqliteMirror();
    $this->withoutVite();
});

function currencySettingsAdmin(): User
{
    $user = User::factory()->withoutLmsMirror()->create();
    $user->assignRole('platform-admin');

    return $user;
}

it('seeds the three original currencies as enabled with two decimal places', function (): void {
    expect(Currency::query()->orderBy('code')->pluck('code')->all())->toBe(['AED', 'PHP', 'USD']);

    foreach (Currency::all() as $currency) {
        expect($currency->decimal_places)->toBe(2)
            ->and($currency->is_enabled)->toBeTrue()
            ->and($currency->symbol)->toBe(CurrencyDefinitions::find($currency->code)['symbol']);
    }
});

it('redirects guests from currency settings and writes', function (): void {
    $currency = Currency::query()->firstOrFail();

    $this->get(route('admin.currencies.index'))->assertRedirect(route('login'));
    $this->post(route('admin.currencies.store'), ['code' => 'EUR', 'is_enabled' => true])->assertRedirect(route('login'));
    $this->patch(route('admin.currencies.update', $currency), ['is_enabled' => false])->assertRedirect(route('login'));
});

it('restricts the global catalog to native platform administrators', function (string $role): void {
    $user = User::factory()->create();
    $user->assignRole($role);
    $currency = Currency::query()->firstOrFail();

    $this->actingAs($user)->get(route('admin.currencies.index'))->assertForbidden();
    $this->post(route('admin.currencies.store'), ['code' => 'EUR', 'is_enabled' => true])->assertForbidden();
    $this->patch(route('admin.currencies.update', $currency), ['is_enabled' => false])->assertForbidden();

    expect($currency->refresh()->is_enabled)->toBeTrue()
        ->and(Currency::query()->where('code', 'EUR')->exists())->toBeFalse();
})->with(['super-admin', 'payroll-officer', 'hr', 'auditor', 'employee', 'accountant', 'platform-admin']);

it('requires the platform role even for a native account', function (): void {
    $native = User::factory()->withoutLmsMirror()->create();
    $native->assignRole('super-admin');
    $currency = Currency::query()->firstOrFail();
    $policy = new CurrencyPolicy;

    expect($policy->viewAny($native))->toBeFalse()
        ->and($policy->create($native))->toBeFalse()
        ->and($policy->update($native, $currency))->toBeFalse();

    $native->assignRole('platform-admin');

    expect($policy->viewAny($native))->toBeTrue()
        ->and($policy->create($native))->toBeTrue()
        ->and($policy->update($native, $currency))->toBeTrue();
});

it('shows global school usage and only unregistered supported currencies', function (): void {
    $admin = currencySettingsAdmin();
    School::factory()->create(['base_currency' => 'USD']);
    School::factory()->inactive()->create(['base_currency' => 'USD']);
    $currency = Currency::factory()->disabled()->create();

    $this->actingAs($admin)->get(route('admin.currencies.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/currencies/index')
            ->has('currencies', 4)
            ->where('currencies.0.code', 'AED')
            ->where('currencies.1.code', 'EUR')
            ->where('currencies.1.is_enabled', false)
            ->where('currencies.1.id', $currency->id)
            ->where('currencies.2.code', 'PHP')
            ->where('currencies.2.schools_count', 1)
            ->where('currencies.3.code', 'USD')
            ->where('currencies.3.schools_count', 2)
            ->where('can.create', true)
            ->where('can.update', true)
            ->where('availableCurrencies', function ($available): bool {
                $codes = collect($available)->pluck('code');

                return $codes->contains('GBP')
                    && $codes->intersect(['AED', 'PHP', 'USD', 'EUR', 'JPY', 'KWD', 'XAU'])->isEmpty()
                    && collect($available)->every(fn (array $row): bool => $row['decimal_places'] === 2);
            }));
});

it('adds an official currency and derives its immutable metadata', function (bool $enabled): void {
    $admin = currencySettingsAdmin();

    $this->actingAs($admin)->post(route('admin.currencies.store'), ['code' => ' eur ', 'is_enabled' => $enabled])
        ->assertRedirect(route('admin.currencies.index'))
        ->assertSessionHasNoErrors();

    $currency = Currency::query()->where('code', 'EUR')->firstOrFail();
    expect($currency->only('code', 'name', 'symbol', 'decimal_places'))
        ->toBe(CurrencyDefinitions::find('EUR'))
        ->and($currency->is_enabled)->toBe($enabled);

    $audit = AuditLog::query()->where('auditable_type', Currency::class)->where('auditable_id', $currency->id)->firstOrFail();
    expect($audit->action)->toBe('created')->and($audit->actor_id)->toBe($admin->id);
})->with([true, false]);

it('rejects unsupported currencies and currencies without exactly two minor digits', function (string $code): void {
    $this->actingAs(currencySettingsAdmin())->post(route('admin.currencies.store'), ['code' => $code, 'is_enabled' => true])
        ->assertSessionHasErrors('code');

    expect(Currency::query()->count())->toBe(3);
})->with(['ZZZ', 'JPY', 'KRW', 'KWD', 'BHD', 'CLF', 'CHE', 'XAU', 'EURO']);

it('rejects a duplicate currency without changing its availability', function (): void {
    $this->actingAs(currencySettingsAdmin())->post(route('admin.currencies.store'), ['code' => 'php', 'is_enabled' => false])
        ->assertSessionHasErrors('code');

    expect(Currency::query()->where('code', 'PHP')->firstOrFail()->is_enabled)->toBeTrue()
        ->and(Currency::query()->count())->toBe(3);
});

it('rejects metadata supplied while adding a currency', function (string $field, mixed $value): void {
    $this->actingAs(currencySettingsAdmin())->post(route('admin.currencies.store'), [
        'code' => 'EUR', 'is_enabled' => true, $field => $value,
    ])->assertSessionHasErrors($field);

    expect(Currency::query()->where('code', 'EUR')->exists())->toBeFalse();
})->with([
    'custom name' => ['name', 'Altered euro'],
    'custom symbol' => ['symbol', '$'],
    'custom precision' => ['decimal_places', 3],
]);

it('requires a valid availability value when adding or updating a currency', function (array $payload): void {
    $currency = Currency::query()->firstOrFail();
    $this->actingAs(currencySettingsAdmin())->post(route('admin.currencies.store'), ['code' => 'EUR', ...$payload])
        ->assertSessionHasErrors('is_enabled');
    $this->patch(route('admin.currencies.update', $currency), $payload)->assertSessionHasErrors('is_enabled');
})->with([
    'missing' => [[]],
    'null' => [['is_enabled' => null]],
    'arbitrary string' => [['is_enabled' => 'enabled']],
]);

it('disables and re-enables a currency without changing assigned schools or locks', function (): void {
    $school = School::query()->where('slug', 'default')->firstOrFail();
    $school->forceFill(['currency_locked_at' => now()])->save();
    $lockedAt = $school->currency_locked_at;
    $currency = Currency::query()->where('code', 'PHP')->firstOrFail();
    $service = app(CurrencyService::class);
    $admin = currencySettingsAdmin();

    $this->actingAs($admin)->patch(route('admin.currencies.update', $currency), ['is_enabled' => false])
        ->assertRedirect(route('admin.currencies.index'))->assertSessionHasNoErrors();

    expect($currency->refresh()->is_enabled)->toBeFalse()
        ->and($school->refresh()->base_currency)->toBe('PHP')
        ->and($school->currency_locked_at->equalTo($lockedAt))->toBeTrue()
        ->and($service->enabledCodes())->not->toContain('PHP')
        ->and(collect($service->selectionOptions())->firstWhere('code', 'PHP')['is_enabled'])->toBeFalse();

    $this->patch(route('admin.currencies.update', $currency), ['is_enabled' => true])
        ->assertRedirect(route('admin.currencies.index'))->assertSessionHasNoErrors();

    expect($service->enabledCodes())->toContain('PHP')
        ->and(collect($service->selectionOptions())->firstWhere('code', 'PHP')['is_enabled'])->toBeTrue()
        ->and(AuditLog::query()->where('auditable_type', Currency::class)->where('auditable_id', $currency->id)->where('action', 'updated')->count())->toBe(2);
});

it('rejects metadata edits while changing availability', function (string $field, mixed $value): void {
    $currency = Currency::query()->where('code', 'PHP')->firstOrFail();
    $original = $currency->only('code', 'name', 'symbol', 'decimal_places');

    $this->actingAs(currencySettingsAdmin())->patch(route('admin.currencies.update', $currency), [
        'is_enabled' => false, $field => $value,
    ])->assertSessionHasErrors($field);

    expect($currency->refresh()->only('code', 'name', 'symbol', 'decimal_places'))->toBe($original)
        ->and($currency->is_enabled)->toBeTrue();
})->with([
    'code' => ['code', 'EUR'],
    'name' => ['name', 'Altered peso'],
    'symbol' => ['symbol', '$'],
    'precision' => ['decimal_places', 3],
]);

it('does not expose deletion or updates for missing currencies', function (): void {
    $currency = Currency::query()->firstOrFail();
    $this->actingAs(currencySettingsAdmin())->delete('/admin/currencies/'.$currency->id)->assertStatus(405);
    $this->patch('/admin/currencies/999999', ['is_enabled' => false])->assertNotFound();
    $this->assertModelExists($currency);
});

it('validates currency registration in the write action for non-HTTP callers', function (): void {
    $create = app(CreateCurrency::class);

    expect(fn () => $create->execute('JPY', true))->toThrow(ValidationException::class)
        ->and(fn () => $create->execute('PHP', true))->toThrow(ValidationException::class);

    $currency = $create->execute('EUR', true);
    app(SetCurrencyEnabled::class)->execute($currency, false);

    expect($currency->refresh()->is_enabled)->toBeFalse()
        ->and($currency->decimal_places)->toBe(2);
});

it('requires an enabled registered currency for a new school selection', function (): void {
    $service = app(CurrencyService::class);
    Currency::factory()->disabled()->create();

    DB::transaction(fn () => $service->assertEnabledForSelection('PHP'));

    foreach (['EUR', 'GBP', 'ZZZ'] as $code) {
        try {
            DB::transaction(fn () => $service->assertEnabledForSelection($code));
            $this->fail('Unavailable currency was accepted.');
        } catch (ValidationException $exception) {
            expect($exception->errors())->toHaveKey('base_currency');
        }
    }
});
