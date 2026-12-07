<?php

declare(strict_types=1);

use App\Actions\Currencies\CreateCurrency;
use App\Actions\Currencies\SetCurrencyEnabled;
use App\Models\Pas\Currency;
use App\Models\Pas\EmployeeProfile;
use App\Models\Pas\Invoice;
use App\Models\Pas\School;
use App\Models\User;
use App\Support\CurrencyFormatter;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

it('makes a newly enabled currency available to school settings and locks its first financial record', function (string $record): void {
    app(CreateCurrency::class)->execute('EUR', true);
    $school = School::current();
    $user = User::factory()->withoutLmsMirror()->create();
    $user->assignRole('super-admin');

    $this->actingAs($user)->patch('/admin/organization', ['base_currency' => 'EUR'])
        ->assertSessionHasNoErrors();
    $school->refresh();
    $financialRecord = $record === 'salary'
        ? EmployeeProfile::factory()->create(['basic_salary_centavos' => 5_900_050])
        : Invoice::factory()->create(['total_centavos' => 5_900_050]);

    expect($financialRecord->currency)->toBe('EUR')
        ->and($school->fresh()->currency_locked_at)->not->toBeNull();
    $this->patch('/admin/organization', ['base_currency' => 'USD'])->assertSessionHasErrors('base_currency');
    expect($school->fresh()->base_currency)->toBe('EUR');
})->with(['salary', 'invoice']);

it('keeps an assigned disabled currency usable for settings and financial records', function (): void {
    $currency = app(CreateCurrency::class)->execute('EUR', true);
    $school = School::current();
    $school->update(['base_currency' => 'EUR']);
    EmployeeProfile::factory()->create(['basic_salary_centavos' => 5_900_050]);
    $lockedAt = $school->fresh()->currency_locked_at;
    app(SetCurrencyEnabled::class)->execute($currency, false);

    $user = User::factory()->withoutLmsMirror()->create();
    $user->assignRole('super-admin');
    $this->actingAs($user)->patch('/admin/organization', [
        'base_currency' => 'EUR', 'currency_display' => 'symbol', 'registered_name' => 'Renamed School',
    ])->assertSessionHasNoErrors();
    $school->refresh();
    expect($school->registered_name)->toBe('Renamed School')
        ->and($school->currency_locked_at->equalTo($lockedAt))->toBeTrue()
        ->and(Invoice::factory()->create()->currency)->toBe('EUR')
        ->and(CurrencyFormatter::format(5_900_050))->toBe('€59,000.50');
    $this->get('/admin/organization')->assertOk()->assertInertia(fn (Assert $page): Assert => $page
        ->where('currency.code', 'EUR')
        ->where('currencyOptions', fn ($options): bool => collect($options)->contains(
            fn ($option): bool => $option['code'] === 'EUR' && $option['is_enabled'] === false,
        )));
});

it('rejects disabled or unregistered currencies at the school write boundary', function (bool $registered): void {
    if ($registered) {
        app(CreateCurrency::class)->execute('EUR', false);
    }
    $school = School::current();
    expect(fn () => $school->update(['base_currency' => 'EUR']))->toThrow(ValidationException::class);
    expect(fn () => School::factory()->create(['base_currency' => 'EUR']))->toThrow(ValidationException::class);
    expect($school->fresh()->base_currency)->toBe('PHP');
})->with([true, false]);

it('does not bypass disabled default currency validation when creating a school without a code', function (): void {
    app(SetCurrencyEnabled::class)->execute(Currency::query()->where('code', 'PHP')->firstOrFail(), false);
    expect(fn () => School::factory()->create())->toThrow(ValidationException::class);
    School::current()->update(['registered_name' => 'Existing PHP school']);
    expect(School::current()->fresh()->registered_name)->toBe('Existing PHP school');
});

it('preserves a permanent lock after deleting records and toggling a currency', function (): void {
    $currency = app(CreateCurrency::class)->execute('EUR', true);
    $school = School::current();
    $school->update(['base_currency' => 'EUR']);
    EmployeeProfile::factory()->create()->delete();
    app(SetCurrencyEnabled::class)->execute($currency, false);
    app(SetCurrencyEnabled::class)->execute($currency, true);
    expect(fn () => $school->fresh()->update(['base_currency' => 'USD']))->toThrow(ValidationException::class);
    $school->refresh()->forceFill(['currency_locked_at' => null])->save();
    expect($school->fresh()->currency_locked_at)->not->toBeNull();
});
