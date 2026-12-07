<?php

declare(strict_types=1);

use App\Actions\Currencies\CreateCurrency;
use App\Actions\Organisation\UpdateOrganisationSettings;
use App\Imports\EmployeeBulkEditImport;
use App\Models\Pas\EmployeeProfile;
use App\Models\Pas\Invoice;
use App\Models\Pas\InvoiceLine;
use App\Models\Pas\School;
use App\Models\User;
use App\Support\CurrencyFormatter;
use App\ValueObjects\Money;
use Illuminate\Validation\ValidationException;

it('sets an empty organisation currency without changing another tenant', function (string $currency): void {
    $school = School::current();
    $other = School::factory()->create();
    $user = User::factory()->withoutLmsMirror()->create();
    $user->assignRole('super-admin');
    $this->actingAs($user)->patch('/admin/organisation', [
        'base_currency' => $currency, 'currency_display' => 'code',
    ])->assertSessionHasNoErrors();
    expect($school->fresh()->base_currency)->toBe($currency)
        ->and($other->fresh()->base_currency)->toBe('PHP')
        ->and($school->fresh()->currency_locked_at)->toBeNull();
})->with(['AED', 'USD']);

it('locks currency on the first salary and keeps the lock after deletion', function (): void {
    $school = School::current();
    $school->update(['base_currency' => 'AED']);
    $profile = EmployeeProfile::factory()->create(['basic_salary_centavos' => 5_900_050]);
    expect($profile->currency)->toBe('AED')->and($school->fresh()->currency_locked_at)->not->toBeNull();
    $profile->delete();
    expect(fn () => $school->fresh()->update(['base_currency' => 'USD']))->toThrow(ValidationException::class);
    $school->refresh()->forceFill(['currency_locked_at' => null])->save();
    expect($school->fresh()->currency_locked_at)->not->toBeNull();
});

it('locks on a draft invoice without converting its amounts', function (): void {
    $school = School::current();
    $school->update(['base_currency' => 'USD']);
    $invoice = Invoice::factory()->create(['total_centavos' => 59_000_50]);
    expect($invoice->currency)->toBe('USD')->and($invoice->total_centavos)->toBe(5_900_050);
    expect(fn () => $school->fresh()->update(['base_currency' => 'PHP']))->toThrow(ValidationException::class);
    $school->refresh()->update(['currency_display' => 'hidden']);
    expect($invoice->fresh()->total_centavos)->toBe(5_900_050);
});

it('rejects mismatched currency and cross-organisation monetary links', function (): void {
    $invoice = Invoice::factory()->create();
    $other = School::factory()->create(['base_currency' => 'AED']);
    $other->makeCurrent();
    expect(fn () => InvoiceLine::factory()->create(['invoice_id' => $invoice->id]))->toThrow(DomainException::class);
    expect(fn () => EmployeeProfile::factory()->create(['currency' => 'PHP']))->toThrow(DomainException::class);
});

it('cannot reassign existing monetary records to another organisation', function (): void {
    $profile = EmployeeProfile::factory()->create();
    $other = School::factory()->create();
    expect(fn () => $profile->update(['school_id' => $other->id]))->toThrow(DomainException::class);
});

it('accepts correctly labelled foreign-currency salary files and refuses legacy units', function (string $currency): void {
    if ($currency === 'EUR') {
        app(CreateCurrency::class)->execute('EUR', true);
    }
    School::current()->update(['base_currency' => $currency]);
    $profile = EmployeeProfile::factory()->create(['basic_salary_centavos' => 0]);
    $import = new EmployeeBulkEditImport;
    $import->collection(collect([[
        'lms_staff_id' => $profile->lms_staff_id, 'basic_salary' => '59,000.50',
        'template_version' => '2', 'currency' => $currency, 'organisation_id' => $profile->school_id,
    ]]));
    expect($import->parsed()[0]['errors'])->toBe([])
        ->and($import->parsed()[0]['changes']['basic_salary_centavos']['to'])->toBe(5_900_050);
    $legacy = new EmployeeBulkEditImport;
    $legacy->collection(collect([['lms_staff_id' => $profile->lms_staff_id, 'basic_salary_centavos' => '5900050']]));
    expect($legacy->parsed()[0]['errors'])->not->toBeEmpty();
})->with(['AED', 'USD', 'EUR']);

it('keeps the amount and currency through arithmetic and tenant switches', function (): void {
    $aed = Money::fromCentavos(5_900_050, 'AED');
    expect($aed->times(2)->dividedBy(2)->currency())->toBe('AED')
        ->and(CurrencyFormatter::format($aed->centavos(), $aed->currency(), 'code'))->toBe('AED 59,000.50');
    expect(fn () => $aed->plus(Money::fromCentavos(100, 'USD')))->toThrow(InvalidArgumentException::class);
    $other = School::factory()->create(['base_currency' => 'USD']);
    $other->makeCurrent();
    expect(CurrencyFormatter::format(100))->toBe('USD 1.00')
        ->and($aed->currency())->toBe('AED');
});

it('saves deduction settings independently and retains them on branding-only saves', function (): void {
    $user = User::factory()->withoutLmsMirror()->create();
    $user->assignRole('super-admin');
    $school = School::current();
    $this->actingAs($user)->patch('/admin/organisation', [
        'base_currency' => 'AED', 'update_contributions' => true,
        'disabled_contribution_codes' => ['SSS', 'PHILHEALTH', 'PAGIBIG', 'BIR_WITHHOLDING'],
        'contributions_effective_from' => '2026-01-01', 'contributions_reason' => 'Not applicable to this organisation.',
    ])->assertSessionHasNoErrors();
    $this->patch('/admin/organisation', ['registered_name' => 'New display name'])->assertSessionHasNoErrors();
    expect($school->fresh()->base_currency)->toBe('AED');
    $this->assertDatabaseCount('pas_organisation_contribution_policies', 1);
    $this->assertDatabaseHas('pas_organisation_contribution_policies', ['school_id' => $school->id]);
});

it('rolls back currency when changed deduction settings lack a reason', function (): void {
    $user = User::factory()->withoutLmsMirror()->create();
    $user->assignRole('super-admin');
    $this->actingAs($user)->patch('/admin/organisation', [
        'base_currency' => 'AED', 'update_contributions' => true,
        'disabled_contribution_codes' => ['SSS'], 'contributions_effective_from' => '2026-01-01',
    ])->assertSessionHasErrors('contributions_reason');
    expect(School::current()->fresh()->base_currency)->toBe('PHP');
});

it('refuses an organisation settings action for another tenant', function (): void {
    $other = School::factory()->create();
    expect(fn () => app(UpdateOrganisationSettings::class)->execute($other, ['base_currency' => 'AED'], 1))
        ->toThrow(DomainException::class);
});
