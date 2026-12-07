<?php

declare(strict_types=1);

use App\Exports\AccountingTaxReportExport;
use App\Models\Pas\AuditLog;
use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\CreditNote;
use App\Models\Pas\Invoice;
use App\Models\Pas\JournalEntry;
use App\Models\Pas\JournalEntryLine;
use App\Models\Pas\School;
use App\Models\User;
use App\Services\Accounting\Reports\AccountingTaxReportService;
use App\Services\SchoolLogo;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountingCatalogSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(AccountingCatalogSeeder::class);
    $this->actor = User::factory()->withoutLmsMirror()->create()->refresh();
    $this->actor->syncRoles(['accountant']);
    $this->actingAs($this->actor);
    $this->school = School::current();
    $this->outputTax = ChartOfAccount::query()->where('system_code', ChartOfAccount::SYSTEM_VAT_OUTPUT)->firstOrFail();
    $this->inputTax = ChartOfAccount::query()->where('system_code', ChartOfAccount::SYSTEM_VAT_INPUT)->firstOrFail();
});

/** @param array<string,mixed> $attributes */
function accountingTaxEntry(string $date, int $amount, bool $output = true, array $attributes = []): JournalEntry
{
    $entry = JournalEntry::factory()->posted(abs($amount))->create(array_replace(['date' => $date, 'reference' => 'TAX-'.fake()->unique()->numerify('#####')], $attributes));
    $debit = $output ? $amount < 0 : $amount > 0;
    JournalEntryLine::factory()->create([
        'journal_entry_id' => $entry->id, 'account_id' => $output ? test()->outputTax->id : test()->inputTax->id,
        'debit_centavos' => $debit ? abs($amount) : 0, 'credit_centavos' => $debit ? 0 : abs($amount),
    ]);

    return $entry;
}

/** @return array<string,mixed> */
function accountingTaxReport(string $from = '2026-11-01', string $to = '2026-11-30', ?int $perPage = null): array
{
    return app(AccountingTaxReportService::class)->report(CarbonImmutable::parse($from), CarbonImmutable::parse($to), $perPage);
}

it('reports stored output input credit notes and dated reversals without recalculating tax', function (): void {
    $sale = accountingTaxEntry('2026-11-01', 120_050, attributes: ['source_type' => Invoice::class]);
    accountingTaxEntry('2026-11-30', 30_000, false, ['source_type' => Invoice::class]);
    $credit = accountingTaxEntry('2026-11-15', -12_000, attributes: ['source_type' => CreditNote::class]);
    accountingTaxEntry('2026-11-20', 12_000, attributes: ['source_type' => CreditNote::class, 'reversal_of_entry_id' => $credit->id]);
    accountingTaxEntry('2026-11-22', -50);
    accountingTaxEntry('2026-12-01', -120_050, attributes: ['source_type' => Invoice::class, 'reversal_of_entry_id' => $sale->id]);

    $report = accountingTaxReport();
    expect($report['totals'])->toBe(['output_tax_centavos' => 120_000, 'input_tax_centavos' => 30_000, 'net_tax_centavos' => 90_000, 'entry_count' => 5])
        ->and(array_column($report['rows'], 'source_type'))->toBe(['sales_invoice', 'credit_note', 'credit_note', 'adjustment', 'purchase_bill'])
        ->and($report['rows'][2]['is_reversal'])->toBeTrue()
        ->and(accountingTaxReport('2026-12-01', '2026-12-31')['totals']['output_tax_centavos'])->toBe(-120_050)
        ->and(accountingTaxReport('2026-11-01', '2026-12-31')['totals']['net_tax_centavos'])->toBe(-30_050);
});

it('retains original tax movement when the source invoice is now voided', function (): void {
    $invoice = Invoice::factory()->approved()->create(['status' => Invoice::STATUS_VOIDED, 'void_date' => '2026-12-01']);
    accountingTaxEntry('2026-11-10', 120_000, attributes: ['source_type' => Invoice::class, 'source_id' => $invoice->id]);
    expect(accountingTaxReport()['totals']['output_tax_centavos'])->toBe(120_000);
});

it('excludes unposted entries opening balances and their reversals', function (): void {
    foreach (['draft', 'pending', 'voided'] as $status) {
        accountingTaxEntry('2026-11-12', 99_999, attributes: ['status' => $status]);
    }
    $opening = accountingTaxEntry('2026-11-01', 500_000, attributes: ['source_type' => JournalEntry::SOURCE_OPENING_BALANCE]);
    accountingTaxEntry('2026-11-20', -500_000, attributes: ['source_type' => JournalEntry::SOURCE_OPENING_BALANCE, 'reversal_of_entry_id' => $opening->id]);
    accountingTaxEntry('2026-10-31', 12_000);
    accountingTaxEntry('2026-12-01', 12_000);
    expect(accountingTaxReport()['rows'])->toBe([])->and(accountingTaxReport()['totals']['net_tax_centavos'])->toBe(0);
});

it('keeps inactive tax accounts and excludes unrelated accounts', function (): void {
    accountingTaxEntry('2026-11-30', 12_050);
    DB::table('pas_chart_of_accounts')->where('id', $this->outputTax->id)->update(['is_active' => false]);
    $unrelated = accountingTaxEntry('2026-11-30', 88_888);
    $expense = ChartOfAccount::factory()->expense()->create();
    DB::table('pas_journal_entry_lines')->where('journal_entry_id', $unrelated->id)->update(['account_id' => $expense->id]);
    expect(accountingTaxReport()['totals']['output_tax_centavos'])->toBe(12_050);
});

it('requires matching schools on every joined row even for a platform admin', function (string $table): void {
    $entry = accountingTaxEntry('2026-11-15', 12_000);
    $other = School::factory()->create();
    if ($table === 'pas_chart_of_accounts') {
        DB::table('pas_chart_of_accounts')->where('school_id', $other->id)->where('system_code', ChartOfAccount::SYSTEM_VAT_OUTPUT)->update(['system_code' => null, 'code' => 'OTHER-OUTPUT']);
    }
    $id = match ($table) {
        'pas_journal_entries' => $entry->id,
        'pas_chart_of_accounts' => $this->outputTax->id,
        default => $entry->lines()->firstOrFail()->id,
    };
    DB::table($table)->where('id', $id)->update(['school_id' => $other->id]);
    $this->actor->syncRoles(['platform-admin']);
    $this->get('/admin/reports/accounting-tax?from=2026-11-01&to=2026-11-30')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('report.rows.data', 0)->where('report.totals.net_tax_centavos', 0)
            ->where('report.ytd_totals.net_tax_centavos', 0)->where('report.ytd_totals.entry_count', 0));
})->with(['pas_journal_entries', 'pas_journal_entry_lines', 'pas_chart_of_accounts']);

it('does not combine currencies on either the entry or line', function (string $table): void {
    $entry = accountingTaxEntry('2026-11-15', 12_000);
    $id = $table === 'pas_journal_entries' ? $entry->id : $entry->lines()->firstOrFail()->id;
    DB::table($table)->where('id', $id)->update(['currency' => 'AED']);
    expect(accountingTaxReport()['rows'])->toBe([])->and(accountingTaxReport()['ytd_totals']['net_tax_centavos'])->toBe(0);
})->with(['pas_journal_entries', 'pas_journal_entry_lines']);

it('uses the school currency and paginates without changing full-range totals', function (): void {
    $this->school->update(['base_currency' => 'AED']);
    $this->school->refresh()->makeCurrent();
    for ($i = 0; $i < 27; $i++) {
        accountingTaxEntry('2026-11-01', 100_050);
    }
    $this->get('/admin/reports/accounting-tax?from=2026-11-01&to=2026-11-30&page=2')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/accounting/reports/tax')
            ->where('report.currency', 'AED')->where('report.rows.total', 27)->where('report.rows.current_page', 2)
            ->has('report.rows.data', 2)->where('report.totals.output_tax_centavos', 2_701_350));
    expect(accountingTaxReport()['rows'])->toHaveCount(27);
});

it('uses the current month when filters are absent', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-29 12:00:00'));
    $this->get('/admin/reports/accounting-tax')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('filters.from', '2026-11-01')->where('filters.to', '2026-11-30')->where('filters.per_page', 25)
        ->has('report.rows.data', 0)->where('report.totals.entry_count', 0));
});

it('allows multi-year reports with valid ranges', function (): void {
    accountingTaxEntry('2024-01-01', 100);
    accountingTaxEntry('2026-12-31', 200);
    $this->get('/admin/reports/accounting-tax?from=2024-01-01&to=2026-12-31')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('report.totals.output_tax_centavos', 300));
});

it('defaults to the Manila month at the UTC month boundary', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 16:30:00', 'UTC'));
    $this->get('/admin/reports/accounting-tax')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('filters.from', '2026-12-01')->where('filters.to', '2026-12-31'));
});

it('validates dates pagination and formats on both report endpoints', function (array $filters, string $key): void {
    foreach (['/admin/reports/accounting-tax', '/admin/reports/accounting-tax/export'] as $path) {
        $this->getJson($path.'?'.http_build_query($filters))->assertUnprocessable()->assertJsonValidationErrors($key);
    }
})->with([
    [['from' => '2026-02-30'], 'from'], [['from' => 'tomorrow'], 'from'], [['from' => ['2026-11-01']], 'from'],
    [['from' => '2026-11-30', 'to' => '2026-11-01'], 'to'], [['to' => '2026-13-01'], 'to'],
    [['format' => 'html'], 'format'], [['per_page' => '50000'], 'per_page'], [['page' => '-1'], 'page'],
]);

it('authorizes the report and both downloads with ledger read permission', function (string $role, int $status): void {
    $this->actor->syncRoles([$role]);
    Excel::fake();
    $this->get('/admin/reports/accounting-tax')->assertStatus($status);
    $this->get('/admin/reports/accounting-tax/export?format=xlsx')->assertStatus($status);
    $this->get('/admin/reports/accounting-tax/export?format=pdf')->assertStatus($status);
})->with([['accountant', 200], ['payroll-officer', 200], ['auditor', 200], ['super-admin', 200], ['platform-admin', 200], ['hr', 403], ['employee', 403]]);

it('requires authentication for report and exports', function (): void {
    auth()->logout();
    foreach (['/admin/reports/accounting-tax', '/admin/reports/accounting-tax/export?format=pdf', '/admin/reports/accounting-tax/export?format=xlsx'] as $path) {
        $this->get($path)->assertRedirect('/login');
    }
});

it('exports all filtered rows with safe text numeric amounts totals and logo', function (): void {
    Storage::fake('public');
    $logo = imagecreatetruecolor(12, 12);
    ob_start();
    imagepng($logo);
    $bytes = ob_get_clean();
    Storage::disk('public')->put('school-logo.png', $bytes);
    $this->school->update(['logo_path' => 'school-logo.png']);
    $this->school->refresh()->makeCurrent();
    accountingTaxEntry('2026-11-01', 100_000, attributes: ['reference' => '=HYPERLINK("https://invalid.test","click")']);
    accountingTaxEntry('2026-11-02', 100_050);
    accountingTaxEntry('2026-01-05', 100_000);
    accountingTaxEntry('2026-01-20', 20_000, false);
    $report = accountingTaxReport();
    $export = new AccountingTaxReportExport($report, $this->school->name, app(SchoolLogo::class)->dataUri($this->school));
    $file = tempnam(sys_get_temp_dir(), 'accounting-tax-');
    try {
        file_put_contents($file, Excel::raw($export, ExcelWriter::XLSX));
        Cell::setValueBinder(new DefaultValueBinder);
        $sheet = IOFactory::load($file)->getActiveSheet();
        expect($sheet->getCell('C7')->getDataType())->toBe(DataType::TYPE_STRING)
            ->and($sheet->getCell('C7')->getValue())->toStartWith('=HYPERLINK')
            ->and($sheet->getCell('I7')->getDataType())->toBe(DataType::TYPE_NUMERIC)
            ->and($sheet->getCell('I7')->getValue())->toEqual(1000)
            ->and($sheet->getCell('I8')->getValue())->toEqual(1000.50)
            ->and($sheet->getCell('I9')->getValue())->toEqual(2000.50)
            ->and($sheet->getCell('A13')->getValue())->toBe('Year to date · 2026-01-01 to 2026-11-30 · 4 posted journal entries')
            ->and($sheet->getCell('I14')->getValue())->toEqual(3000.50)
            ->and($sheet->getCell('I15')->getValue())->toEqual(200)
            ->and($sheet->getCell('I16')->getValue())->toEqual(2800.50)
            ->and($sheet->getCell('I15')->getDataType())->toBe(DataType::TYPE_NUMERIC)
            ->and($sheet->getStyle('I15')->getConditionalStyles()[0]->getStyle()->getNumberFormat()->getFormatCode())->toBe('#,##0')
            ->and($sheet->getStyle('I7')->getNumberFormat()->getFormatCode())->toBe('#,##0.00')
            ->and($sheet->getStyle('G7:I11')->getConditionalStyles())->not->toBeEmpty()
            ->and($sheet->getDrawingCollection())->toHaveCount(1);
    } finally {
        unlink($file);
    }
    $this->get('/admin/reports/accounting-tax/export?from=2026-11-01&to=2026-11-30&format=xlsx')->assertOk()
        ->assertDownload('accounting-tax_2026-11-01_2026-11-30.xlsx');
});

it('exports every matching page and keeps totals for the applied date range', function (): void {
    for ($i = 0; $i < 27; $i++) {
        accountingTaxEntry('2026-11-01', 100_050);
    }
    accountingTaxEntry('2026-12-01', 900_000);
    Excel::fake();
    $this->get('/admin/reports/accounting-tax/export?from=2026-11-01&to=2026-11-30&page=2&format=xlsx')->assertOk();
    Excel::assertDownloaded('accounting-tax_2026-11-01_2026-11-30.xlsx', function (AccountingTaxReportExport $export): bool {
        $rows = $export->array();
        expect(array_slice($rows, 6, 27))->toHaveCount(27)
            ->and($rows[32][0])->toBe('2026-11-01')
            ->and($rows[33][8])->toBe('27013.50')
            ->and($rows)->toHaveCount(44)
            ->and($rows[38][8])->toBe('27013.50');

        return true;
    });
});

it('downloads a branded synthetic PDF including tax reversals and fractional amounts', function (): void {
    Storage::fake('public');
    $logo = imagecreatetruecolor(80, 80);
    imagefill($logo, 0, 0, imagecolorallocate($logo, 28, 78, 100));
    imagestring($logo, 5, 33, 30, 'T', imagecolorallocate($logo, 255, 255, 255));
    ob_start();
    imagepng($logo);
    Storage::disk('public')->put('tax-demo.png', ob_get_clean());
    $this->school->update(['name' => 'Tax Report Demo School', 'logo_path' => 'tax-demo.png']);
    $this->school->refresh()->makeCurrent();
    accountingTaxEntry('2026-11-05', 120_000, attributes: ['source_type' => Invoice::class, 'reference' => 'DEMO-SALES-001']);
    $original = accountingTaxEntry('2026-11-10', 60_050, attributes: ['source_type' => Invoice::class, 'reference' => 'DEMO-SALES-002']);
    accountingTaxEntry('2026-11-15', -60_050, attributes: ['source_type' => Invoice::class, 'reference' => 'DEMO-SALES-002', 'reversal_of_entry_id' => $original->id]);
    accountingTaxEntry('2026-11-20', 30_050, false, ['source_type' => Invoice::class, 'reference' => 'DEMO-BILL-001']);
    accountingTaxEntry('2026-01-05', 100_000, attributes: ['source_type' => Invoice::class, 'reference' => 'DEMO-JAN-SALES-001']);
    accountingTaxEntry('2026-01-20', 20_000, false, ['source_type' => Invoice::class, 'reference' => 'DEMO-JAN-BILL-001']);
    $response = $this->get('/admin/reports/accounting-tax/export?from=2026-11-01&to=2026-11-30&format=pdf')->assertOk();
    expect($response->getContent())->toStartWith('%PDF-');
});

it('renders the PDF with the same totals logo and preserved centavos and leaves the ledger unchanged', function (): void {
    accountingTaxEntry('2026-11-01', 100_000);
    accountingTaxEntry('2026-11-02', 100_050, false);
    accountingTaxEntry('2026-01-05', 100_000);
    $report = accountingTaxReport();
    $html = view('reports.accounting-tax-pdf', ['report' => $report, 'schoolName' => 'Demo Tax School', 'logoDataUri' => 'data:image/png;base64,demo', 'generatedAt' => CarbonImmutable::now()])->render();
    expect($html)->toContain('Demo Tax School', 'data:image/png;base64,demo', '1,000.50', '>1,000<', '-0.50', 'Year to date', '2026-01-01 to 2026-11-30', '>2,000<', '999.50')
        ->not->toContain('1,000.00');
    $before = DB::table('pas_journal_entry_lines')->get()->toJson();
    $audits = AuditLog::query()->count();
    $this->get('/admin/reports/accounting-tax/export?from=2026-11-01&to=2026-11-30&format=pdf')->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')->assertDownload('accounting-tax_2026-11-01_2026-11-30.pdf');
    expect(DB::table('pas_journal_entry_lines')->get()->toJson())->toBe($before)->and(AuditLog::query()->count())->toBe($audits);
});

it('adds YTD aggregates from January without changing selected rows and handles credits and later reversals', function (): void {
    accountingTaxEntry('2026-01-01', 100_000);
    accountingTaxEntry('2026-01-20', 20_000, false);
    accountingTaxEntry('2026-11-05', 140_000, attributes: ['source_type' => Invoice::class]);
    $sale = accountingTaxEntry('2026-11-10', 60_050, attributes: ['source_type' => Invoice::class]);
    accountingTaxEntry('2026-11-15', -60_050, attributes: ['source_type' => Invoice::class, 'reversal_of_entry_id' => $sale->id]);
    accountingTaxEntry('2026-11-18', -20_000, attributes: ['source_type' => CreditNote::class]);
    accountingTaxEntry('2026-11-30', 30_050, false);
    accountingTaxEntry('2026-12-01', -140_000);
    accountingTaxEntry('2025-12-31', 99_999);

    $this->get('/admin/reports/accounting-tax?from=2026-11-01&to=2026-11-30')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('report.rows.data', 5)
            ->where('report.totals', ['output_tax_centavos' => 120_000, 'input_tax_centavos' => 30_050, 'net_tax_centavos' => 89_950, 'entry_count' => 5])
            ->where('report.ytd_from', '2026-01-01')->where('report.ytd_to', '2026-11-30')
            ->where('report.ytd_totals', ['output_tax_centavos' => 220_000, 'input_tax_centavos' => 50_050, 'net_tax_centavos' => 169_950, 'entry_count' => 7]));
    expect(accountingTaxReport('2026-12-01', '2026-12-31')['ytd_totals']['output_tax_centavos'])->toBe(80_000)
        ->and(accountingTaxReport()['ytd_totals']['output_tax_centavos'])->toBe(220_000);
});

it('uses the end-date year for YTD when selected dates cross a calendar year', function (): void {
    accountingTaxEntry('2025-12-15', 90_000);
    accountingTaxEntry('2026-01-01', 100_000);
    accountingTaxEntry('2026-11-30', 20_050);
    $report = accountingTaxReport('2025-12-01', '2026-11-30');
    expect($report['totals']['output_tax_centavos'])->toBe(210_050)
        ->and($report['ytd_from'])->toBe('2026-01-01')
        ->and($report['ytd_totals']['output_tax_centavos'])->toBe(120_050)
        ->and($report['ytd_totals']['entry_count'])->toBe(2);
    $nextYear = accountingTaxReport('2026-11-01', '2027-01-31');
    expect($nextYear['totals']['output_tax_centavos'])->toBe(20_050)
        ->and($nextYear['ytd_from'])->toBe('2027-01-01')
        ->and($nextYear['ytd_totals']['output_tax_centavos'])->toBe(0)
        ->and($nextYear['ytd_totals']['entry_count'])->toBe(0);
});

it('exports YTD totals when the selected period has no activity', function (): void {
    accountingTaxEntry('2026-01-05', 100_000);
    accountingTaxEntry('2026-02-20', 50_000, false);
    accountingTaxEntry('2026-03-10', 900_000, attributes: ['status' => JournalEntry::STATUS_DRAFT]);
    $opening = accountingTaxEntry('2026-04-10', 600_000, attributes: ['source_type' => JournalEntry::SOURCE_OPENING_BALANCE]);
    accountingTaxEntry('2026-05-10', -600_000, attributes: ['source_type' => JournalEntry::SOURCE_OPENING_BALANCE, 'reversal_of_entry_id' => $opening->id]);
    $report = accountingTaxReport();
    expect($report['rows'])->toBe([])->and($report['totals']['net_tax_centavos'])->toBe(0)
        ->and($report['ytd_totals'])->toBe(['output_tax_centavos' => 100_000, 'input_tax_centavos' => 50_000, 'net_tax_centavos' => 50_000, 'entry_count' => 2]);
    $this->view('reports.accounting-tax-pdf', ['report' => $report, 'schoolName' => 'Fictional Demo', 'logoDataUri' => null, 'generatedAt' => now()])
        ->assertSee('No posted tax-account activity in this period.')->assertSee('Year to date')
        ->assertSee('2026-01-01 to 2026-11-30')->assertSee('2 posted journal entries')->assertSee('1,000')->assertSee('500');
    $response = $this->get('/admin/reports/accounting-tax/export?from=2026-11-01&to=2026-11-30&format=xlsx')->assertOk();
    Cell::setValueBinder(new DefaultValueBinder);
    $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
    expect($sheet->getCell('I7')->getValue())->toEqual(0)
        ->and($sheet->getCell('I12')->getValue())->toEqual(1000)
        ->and($sheet->getCell('I13')->getValue())->toEqual(500)
        ->and($sheet->getCell('I14')->getValue())->toEqual(500)
        ->and($sheet->getCell('I14')->getDataType())->toBe(DataType::TYPE_NUMERIC);
});
