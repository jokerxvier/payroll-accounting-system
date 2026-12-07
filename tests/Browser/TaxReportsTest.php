<?php

declare(strict_types=1);

use App\Actions\Accounting\PostJournalEntry;
use App\Models\Pas\AccountingPeriod;
use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\EmployeeProfile;
use App\Models\Pas\JournalEntry;
use App\Models\Pas\JournalEntryLine;
use App\Models\Pas\PayPeriod;
use App\Models\Pas\PayrollRun;
use App\Models\Pas\Payslip;
use App\Models\User;
use App\Services\Payroll\PayrollLineItem;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountingCatalogSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    useLmsSqliteMirror();
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2026-11-29 09:00:00', 'Asia/Manila'));
    $this->actor = User::factory()->withoutLmsMirror()->create();
    $this->actor->syncRoles(['super-admin']);
    $this->actingAs($this->actor);
    $this->seed(AccountingCatalogSeeder::class);
});

function taxBrowserEntry(string $date, string $reference, string $taxType, int $centavos): JournalEntry
{
    $account = ChartOfAccount::query()->where('system_code', $taxType === 'input'
        ? ChartOfAccount::SYSTEM_VAT_INPUT : ChartOfAccount::SYSTEM_VAT_OUTPUT)->firstOrFail();
    $cash = ChartOfAccount::query()->where('code', '1100')->firstOrFail();
    $entry = JournalEntry::factory()->create(['date' => $date, 'reference' => $reference, 'narration' => 'Fictional tax adjustment']);
    JournalEntryLine::factory()->create([
        'journal_entry_id' => $entry->id, 'line_number' => 1, 'account_id' => $account->id,
        'debit_centavos' => $taxType === 'input' ? $centavos : 0,
        'credit_centavos' => $taxType === 'input' ? 0 : $centavos,
    ]);
    JournalEntryLine::factory()->create([
        'journal_entry_id' => $entry->id, 'line_number' => 2, 'account_id' => $cash->id,
        'debit_centavos' => $taxType === 'input' ? 0 : $centavos,
        'credit_centavos' => $taxType === 'input' ? $centavos : 0,
    ]);

    return app(PostJournalEntry::class)->execute($entry, test()->actor->id);
}

function taxBrowserPayslip(EmployeeProfile $profile, string $end, int $employeeTax, int $employerTax = 0): void
{
    $date = CarbonImmutable::parse($end);
    $period = PayPeriod::factory()->create([
        'code' => 'TAX-'.$end, 'start_date' => $date->startOfMonth()->toDateString(), 'end_date' => $end,
        'frequency' => $date->day === 15 ? 'semi_monthly' : 'monthly',
    ]);
    $run = PayrollRun::factory()->approved()->create(['pay_period_id' => $period->id]);
    Payslip::factory()->create([
        'payroll_run_id' => $run->id, 'employee_profile_id' => $profile->id, 'lms_staff_id' => $profile->lms_staff_id,
        'gross_pay_centavos' => 100_000, 'taxable_income_centavos' => 90_000,
        'net_pay_centavos' => 100_000 - $employeeTax, 'total_employee_deductions_centavos' => $employeeTax,
        'total_employer_contributions_centavos' => $employerTax,
        // Deliberately all computed today: filtering must use period end.
        'computed_at' => now(),
        'audit_lines' => [
            ['code' => 'BIR_WITHHOLDING_EMPLOYEE', 'label' => 'Employee tax', 'amount' => $employeeTax, 'bucket' => PayrollLineItem::BUCKET_EMPLOYEE_DEDUCTION, 'meta' => null],
            ['code' => 'BIR_WITHHOLDING_EMPLOYER', 'label' => 'School-paid tax', 'amount' => $employerTax, 'bucket' => PayrollLineItem::BUCKET_EMPLOYER_CONTRIBUTION, 'meta' => null],
        ],
    ]);
}

it('opens accounting tax activity from Reports and carries applied dates into both exports', function (): void {
    AccountingPeriod::factory()->create(['code' => 'TAX-2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
    $output = taxBrowserEntry('2026-11-10', 'TAX-OUTPUT-DEMO', 'output', 12_050);
    taxBrowserEntry('2026-11-25', 'TAX-INPUT-DEMO', 'input', 4_050);
    taxBrowserEntry('2026-10-10', 'PRIOR-TAX-DEMO', 'output', 10_000);

    $page = visit('/admin/workspaces/accounting/reports');
    $page->script(<<<'JS'
        (() => {
            Date = class extends Date {
                constructor(...args) { super(...(args.length ? args : ['2026-11-29T09:00:00Z'])); }
                static now() { return new Date('2026-11-29T09:00:00Z').getTime(); }
            };
        })()
        JS);
    $page->resize(1440, 1000)->assertSee('Accounting reports')
        ->click('a:has-text("Accounting tax report")')
        ->assertPathIs('/admin/reports/accounting-tax')
        ->assertSee('Accounting tax report')
        ->assertSee('TAX-OUTPUT-DEMO')->assertSee('TAX-INPUT-DEMO')->assertDontSee('PRIOR-TAX-DEMO')
        ->assertSee('120.50')->assertSee('40.50')->assertSee('80.00')
        ->assertSee('Year-to-date totals')->assertSee('220.50')->assertSee('180.00')
        ->assertVisible('a[href="/admin/journal-entries/'.$output->id.'"]')
        ->click('#to')->click('button[data-day="11/20/2026"]')
        ->keys('[data-slot="popover-content"]', 'Escape')
        ->click('Apply')->assertQueryStringHas('to', '2026-11-20')
        ->assertSee('TAX-OUTPUT-DEMO')->assertDontSee('TAX-INPUT-DEMO')
        ->assertSee('220.50')->assertDontSee('180.00')
        ->click('Export');

    foreach (['xlsx', 'pdf'] as $format) {
        $selector = 'a[download][href*="format='.$format.'"]';
        $page->assertVisible($selector);
        parse_str((string) parse_url($page->attribute($selector, 'href'), PHP_URL_QUERY), $query);
        expect($query)->toMatchArray(['from' => '2026-11-01', 'to' => '2026-11-20', 'format' => $format]);
    }

    $page->keys('[role="menu"]', 'Escape')
        ->resize(390, 844)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertScript('Array.from(document.querySelectorAll("[data-slot=card]")).every(card => card.getBoundingClientRect().right <= window.innerWidth)')
        ->assertNoJavaScriptErrors()
        ->screenshot(filename: 'accounting-tax-report-mobile')
        ->navigate('/admin/reports/accounting-tax?from=2026-12-01&to=2026-12-31')
        ->assertSee('No tax activity in this period')->assertSee('Year-to-date totals')
        ->assertSee('220.50')->assertSee('180.00')
        ->navigate('/admin/reports/accounting-tax?from=2027-01-01&to=2027-01-31')
        ->assertSee('No tax activity in this period')
        ->assertDontSee('220.50')->assertDontSee('180.00')
        ->assertNoJavaScriptErrors();
    Mail::assertNothingSent();
});

it('shows separate payroll tax shares and year-to-date figures with matching export dates', function (): void {
    Schema::create('sm_staffs', function (Blueprint $table): void {
        $table->id();
        $table->string('full_name')->nullable();
        $table->string('staff_no')->nullable();
        $table->string('email')->nullable();
    });
    DB::table('sm_staffs')->insert(['id' => 8881, 'full_name' => 'Demo Tax Teacher', 'staff_no' => 'TAX-8881', 'email' => 'tax-teacher@example.test']);
    $profile = EmployeeProfile::factory()->create(['lms_staff_id' => 8881]);
    taxBrowserPayslip($profile, '2026-01-31', 10_000);
    taxBrowserPayslip($profile, '2026-11-15', 2_050, 500);
    taxBrowserPayslip($profile, '2026-11-30', 3_000);

    $page = visit('/admin/workspaces/payroll/reports')->inDarkMode();
    $page->script(<<<'JS'
        (() => {
            Date = class extends Date {
                constructor(...args) { super(...(args.length ? args : ['2026-11-29T09:00:00Z'])); }
                static now() { return new Date('2026-11-29T09:00:00Z').getTime(); }
            };
        })()
        JS);
    $page->resize(1440, 1000)->assertSee('Payroll reports')
        ->click('a:has-text("Payroll tax report")')
        ->assertPathIs('/admin/reports/payroll-tax')
        ->assertSee('Payroll tax report')->assertSee('Demo Tax Teacher')
        ->assertSee('Employee tax')->assertSee('School-paid tax')->assertSee('YTD total tax')
        ->assertSee('55.50')->assertSee('155.50')
        ->assertVisible('a[href="/admin/reports/employee-history?employee=8881"]')
        ->click('#to')->click('button[data-day="11/20/2026"]')
        ->keys('[data-slot="popover-content"]', 'Escape')
        ->click('Apply')->assertQueryStringHas('to', '2026-11-20')
        ->assertSee('25.50')->assertSee('125.50')->assertDontSee('155.50')
        ->click('Export');

    foreach (['xlsx', 'pdf'] as $format) {
        $selector = 'a[download][href*="format='.$format.'"]';
        $page->assertVisible($selector);
        parse_str((string) parse_url($page->attribute($selector, 'href'), PHP_URL_QUERY), $query);
        expect($query)->toMatchArray(['from' => '2026-11-01', 'to' => '2026-11-20', 'format' => $format]);
    }

    $page->keys('[role="menu"]', 'Escape')
        ->resize(390, 844)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertScript('Array.from(document.querySelectorAll("[data-slot=card]")).every(card => card.getBoundingClientRect().right <= window.innerWidth)')
        ->assertNoJavaScriptErrors()
        ->screenshot(filename: 'payroll-tax-report-mobile-dark')
        ->navigate('/admin/reports/payroll-tax?from=2027-01-01&to=2027-01-31')
        ->assertSee('No recorded payroll tax figures')
        ->assertNoJavaScriptErrors();
    Mail::assertNothingSent();
});
