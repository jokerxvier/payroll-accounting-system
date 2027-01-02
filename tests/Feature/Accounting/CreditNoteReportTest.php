<?php

declare(strict_types=1);

use App\Exports\CreditNoteReportExport;
use App\Models\Pas\Contact;
use App\Models\Pas\CreditNote;
use App\Models\Pas\CreditNoteAllocation;
use App\Models\Pas\Invoice;
use App\Models\Pas\School;
use App\Models\User;
use App\Services\Accounting\Reports\CreditNoteReport;
use App\Services\Accounting\Reports\CreditNoteReportFilters;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountingCatalogSeeder;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function (): void {
    $this->seed(AccountingCatalogSeeder::class);
    $this->customer = Contact::factory()->create(['name' => 'Muñoz Family']);
    $this->invoice = Invoice::factory()->create(['contact_id' => $this->customer->id, 'number' => 'INV-REPORT-1']);
    $this->actingAs(creditReportUser('accountant'));
});

function creditReportUser(string $role): User
{
    $user = User::factory()->create();
    $user->syncRoles([$role]);

    return $user;
}

/** @param array<string, mixed> $attributes */
function reportedCredit(string $date, int $net, int $tax = 0, string $state = 'approved', array $attributes = [], ?Invoice $invoice = null): CreditNote
{
    $factory = CreditNote::factory()->forInvoice($invoice ?? test()->invoice);

    return ($state === 'draft' ? $factory : $factory->{$state}())->create([
        'issue_date' => CarbonImmutable::parse($date),
        'net_centavos' => $net, 'tax_centavos' => $tax, 'total_centavos' => $net + $tax,
        ...$attributes,
    ]);
}

function reportedAllocation(CreditNote $note, int $amount, bool $reversed = false): void
{
    CreditNoteAllocation::factory()->forCreditNote($note)->create([
        'invoice_id' => $note->source_invoice_id, 'amount_centavos' => $amount,
        ...($reversed ? ['reversal_date' => CarbonImmutable::today(), 'reversed_at' => CarbonImmutable::now(), 'reversal_reason' => 'Applied in error'] : []),
    ]);
}

/** @return list<list<string>> */
function exportedCredits(array $query): array
{
    Excel::fake();
    test()->get(route('admin.reports.credit-notes.export', $query))->assertOk();

    $rows = [];
    Excel::assertDownloaded(
        CreditNoteReportFilters::fromRequest(request()->duplicate($query))->filename('xlsx'),
        function (CreditNoteReportExport $export) use (&$rows): bool {
            $rows = $export->array();

            return true;
        },
    );

    return $rows;
}

it('shows each credit with its tax split and what is left to use', function (): void {
    $note = reportedCredit('2026-08-15', 100_000, 12_000, attributes: ['number' => 'CN-1', 'reason' => 'Withdrawn subject']);
    reportedAllocation($note, 40_000);
    reportedAllocation($note, 5_000, reversed: true);

    $props = $this->get(route('admin.reports.credit-notes'))->assertOk()->viewData('page')['props'];

    expect($props['rows']['data'])->toBe([[
        'id' => $note->id, 'number' => 'CN-1', 'issue_date' => '2026-08-15', 'customer' => 'Muñoz Family',
        'invoice_id' => $this->invoice->id, 'invoice_number' => 'INV-REPORT-1', 'reason' => 'Withdrawn subject', 'status' => 'approved',
        'net_centavos' => 100_000, 'tax_centavos' => 12_000, 'total_centavos' => 112_000, 'applied_centavos' => 40_000, 'unapplied_centavos' => 72_000,
    ]])->and($props['customers'])->toHaveCount(1);
});

it('keeps drafts and voided credits out of the issued total', function (): void {
    reportedAllocation(reportedCredit('2026-08-01', 100_000, 12_000), 30_000);
    reportedCredit('2026-08-02', 50_000);
    reportedCredit('2026-08-01', 70_000, state: 'draft');
    reportedAllocation(reportedCredit('2026-08-01', 90_000, state: 'voided'), 90_000, reversed: true);

    expect(app(CreditNoteReport::class)->totals(new CreditNoteReportFilters))->toBe([
        ['status' => 'approved', 'count' => 2, 'net_centavos' => 150_000, 'tax_centavos' => 12_000, 'total_centavos' => 162_000, 'applied_centavos' => 30_000, 'unapplied_centavos' => 132_000],
        ['status' => 'draft', 'count' => 1, 'net_centavos' => 70_000, 'tax_centavos' => 0, 'total_centavos' => 70_000, 'applied_centavos' => 0, 'unapplied_centavos' => 0],
        ['status' => 'voided', 'count' => 1, 'net_centavos' => 90_000, 'tax_centavos' => 0, 'total_centavos' => 90_000, 'applied_centavos' => 0, 'unapplied_centavos' => 0],
    ]);
});

it('exports the same records and totals the filtered page shows, across pages', function (array $filters, int $expected): void {
    for ($i = 0; $i < 28; $i++) {
        reportedAllocation(reportedCredit('2026-08-31', 10_001, 1_200), 4_000);
    }
    reportedCredit('2026-08-01', 70_000, state: 'draft');
    reportedCredit('2026-08-15', 50_000, state: 'voided');
    reportedCredit('2026-07-31', 900_000);
    reportedCredit('2026-09-01', 900_000, invoice: Invoice::factory()->create(['contact_id' => Contact::factory()->create()->id]));
    if (isset($filters['contact_id'])) {
        $filters['contact_id'] = (string) $this->customer->id;
    }

    $page = $this->get(route('admin.reports.credit-notes', $filters))->assertOk()->viewData('page')['props'];
    $rows = exportedCredits($filters);
    $isTotal = fn (array $row): bool => str_starts_with($row[0], 'Total ');
    $data = array_filter(array_slice($rows, 6), fn (array $row): bool => ! $isTotal($row));

    expect($page['rows']['total'])->toBe($expected)
        ->and($data)->toHaveCount($expected)
        ->and(array_sum(array_column($page['totals'], 'count')))->toBe($expected)
        ->and(count(array_filter($rows, $isTotal)))->toBe(count($page['totals']));

    // The totals are the rows' own sum, not merely the same query twice.
    foreach ($page['totals'] as $total) {
        $matching = array_filter($data, fn (array $row): bool => $row[5] === CreditNoteReportFilters::STATUS_LABELS[$total['status']]);
        $sum = fn (int $column): int => array_sum(array_map(fn (array $row): int => (int) str_replace('.', '', $row[$column]), $matching));

        expect($matching)->toHaveCount($total['count'])
            ->and([$sum(6), $sum(7), $sum(8), $sum(9), $sum(10)])->toBe([
                $total['net_centavos'], $total['tax_centavos'], $total['total_centavos'], $total['applied_centavos'], $total['unapplied_centavos'],
            ]);
    }
})->with([
    'one month' => [['from' => '2026-08-01', 'to' => '2026-08-31'], 30],
    'no filters' => [[], 32],
    'open start' => [['to' => '2026-08-31'], 31],
    'open end' => [['from' => '2026-08-01'], 31],
    'one status' => [['status' => 'approved', 'from' => '2026-08-01', 'to' => '2026-08-31'], 28],
    'one customer' => [['contact_id' => 'customer'], 31],
    'nothing' => [['from' => '2030-01-01'], 0],
    'unreadable values' => [['status' => 'paid', 'from' => 'soon'], 32],
]);

it('identifies the organisation, currency, period and filters in the file', function (): void {
    School::current()->forceFill(['registered_name' => 'Sample Academy FZ'])->save();
    School::current()->refresh()->makeCurrent();

    $rows = exportedCredits(['contact_id' => (string) $this->customer->id, 'status' => 'approved', 'from' => '2026-08-01', 'to' => '2026-08-31']);

    expect(array_merge(...array_slice($rows, 0, 4)))->toBe([
        'Sample Academy FZ',
        'Credit note report',
        'Issue dates: 2026-08-01 to 2026-08-31 | Currency: PHP',
        'Customer: Muñoz Family | Status: Issued | Credit notes: 0 | Applied and unapplied amounts are current',
    ]);
});

it('writes reasons as text and money as numbers', function (): void {
    reportedCredit('2026-08-01', 100_050, attributes: ['reason' => '=HYPERLINK("https://invalid.test","click")']);

    $file = $this->get(route('admin.reports.credit-notes.export', ['format' => 'xlsx']))->assertOk()
        ->assertDownload('credit-notes_all-dates.xlsx')->baseResponse->getFile()->getPathname();
    Cell::setValueBinder(new DefaultValueBinder);
    $sheet = IOFactory::load($file)->getActiveSheet();

    expect($sheet->getCell('E7')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($sheet->getCell('E7')->getValue())->toStartWith('=HYPERLINK')
        ->and($sheet->getCell('G7')->getDataType())->toBe(DataType::TYPE_NUMERIC)
        ->and($sheet->getCell('G7')->getValue())->toEqual(1000.50)
        ->and($sheet->getCell('A8')->getValue())->toBe('Total issued (1)')
        ->and($sheet->getCell('K8')->getValue())->toEqual(1000.50);
});

it('downloads a CSV Excel can read accented names from, and a PDF', function (): void {
    reportedCredit('2026-08-01', 100_000);

    $csv = file_get_contents($this->get(route('admin.reports.credit-notes.export', ['format' => 'csv', 'from' => '2026-08-01']))->assertOk()
        ->assertDownload('credit-notes_from-2026-08-01.csv')->baseResponse->getFile()->getPathname());
    expect($csv)->toStartWith("\xEF\xBB\xBF")->toContain('Muñoz Family')->toContain('"1000.00"');

    foreach ([[], ['from' => '2030-01-01']] as $filters) {
        expect($this->get(route('admin.reports.credit-notes.export', ['format' => 'pdf', ...$filters]))->assertOk()->getContent())->toStartWith('%PDF');
    }
});

it('refuses a PDF past its row limit and an unknown format', function (): void {
    $template = reportedCredit('2026-08-01', 100)->getAttributes();
    unset($template['id']);
    foreach (array_chunk(range(1, 200), 50) as $chunk) {
        CreditNote::query()->insert(array_map(fn (int $i): array => [...$template, 'number' => 'CN-BULK-'.$i], $chunk));
    }

    $this->getJson(route('admin.reports.credit-notes.export', ['format' => 'pdf']))->assertUnprocessable()
        ->assertJsonPath('message', 'A PDF holds up to 200 credit notes. Narrow the dates, or export to Excel.');
    $this->get(route('admin.reports.credit-notes.export', ['format' => 'xlsx']))->assertOk();
    $this->getJson(route('admin.reports.credit-notes.export', ['format' => 'html']))->assertUnprocessable();
});

it('lets the roles that read credit notes open and export it, and nobody else', function (string $role, int $status): void {
    $this->actingAs(creditReportUser($role));
    $this->get(route('admin.reports.credit-notes'))->assertStatus($status);
    $this->get(route('admin.reports.credit-notes.export'))->assertStatus($status);
})->with([['super-admin', 200], ['accountant', 200], ['payroll-officer', 200], ['auditor', 200], ['hr', 403], ['employee', 403]]);

it('never shows another school\'s credits or customers', function (): void {
    reportedCredit('2026-08-01', 100_000);
    $home = School::current();
    School::factory()->create()->makeCurrent();
    $foreign = Contact::factory()->create();
    CreditNote::factory()->forInvoice(Invoice::factory()->create(['contact_id' => $foreign->id]))->approved()->create();
    $home->makeCurrent();

    $props = $this->get(route('admin.reports.credit-notes', ['contact_id' => $foreign->id]))->assertOk()->viewData('page')['props'];

    expect($props['filters']['contact_id'])->toBeNull()
        ->and($props['rows']['total'])->toBe(1)
        ->and($props['totals'])->toHaveCount(1)
        ->and($props['totals'][0]['total_centavos'])->toBe(100_000)
        ->and(array_column($props['customers'], 'id'))->toBe([$this->customer->id]);
});

it('does not query once per credit note', function (): void {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $report = app(CreditNoteReport::class);
        $report->export(new CreditNoteReportFilters);

        return count(DB::getQueryLog());
    };
    reportedAllocation(reportedCredit('2026-08-01', 10_000), 1_000);
    $one = $count();
    for ($i = 0; $i < 5; $i++) {
        reportedAllocation(reportedCredit('2026-08-01', 10_000), 1_000);
    }

    expect($count())->toBe($one);
});
