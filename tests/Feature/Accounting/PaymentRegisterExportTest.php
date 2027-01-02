<?php

declare(strict_types=1);

use App\Exports\PaymentRegisterExport;
use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\Contact;
use App\Models\Pas\Payment;
use App\Models\Pas\School;
use App\Models\User;
use App\Services\Accounting\PaymentRegister;
use App\Services\Accounting\PaymentRegisterFilters;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountingCatalogSeeder;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;

/*
 * Phase 13a — register totals and exports.
 *
 * The client's acceptance criterion: "The exported number of records and
 * totals match the filtered on-screen register, with the currency and
 * reporting period identified."
 */

beforeEach(function (): void {
    $this->seed(AccountingCatalogSeeder::class);
    $this->cash = ChartOfAccount::query()->where('code', '1100')->firstOrFail();
    $this->customer = Contact::factory()->create(['name' => 'Muñoz Family']);
    $this->actingAs(registerUser('accountant'));
});

function registerUser(string $role): User
{
    $user = User::factory()->create();
    $user->syncRoles([$role]);

    return $user;
}

/** @param array<string, mixed> $attributes */
function registerPayment(string $date, int $amount, string $status = 'posted', array $attributes = []): Payment
{
    return Payment::factory()->create([
        'contact_id' => test()->customer->id,
        'cash_account_id' => test()->cash->id,
        'payment_date' => CarbonImmutable::parse($date),
        'amount_centavos' => $amount,
        'status' => $status,
        ...$attributes,
    ]);
}

/** @return list<list<string>> */
function exportedRegister(array $query): array
{
    Excel::fake();
    test()->get(route('admin.payments.export', $query))->assertOk();

    $rows = [];
    Excel::assertDownloaded(
        PaymentRegisterFilters::fromRequest(request()->duplicate($query))->filename('xlsx'),
        function (PaymentRegisterExport $export) use (&$rows): bool {
            $rows = $export->array();

            return true;
        },
    );

    return $rows;
}

it('exports the same records and totals the filtered screen shows, across pages', function (array $filters, int $expected): void {
    for ($i = 0; $i < 30; $i++) {
        registerPayment('2026-08-31', 10_001, 'posted', ['allocated_centavos' => 4_000, 'reference' => 'OR-'.$i]);
    }
    registerPayment('2026-08-01', 70_000, 'draft');
    registerPayment('2026-08-15', 50_000, 'voided');
    registerPayment('2026-07-31', 900_000);
    registerPayment('2026-09-01', 900_000);
    registerPayment('2026-08-10', 25_000, 'posted', ['type' => 'disbursement']);

    $page = $this->get(route('admin.payments.index', $filters))->assertOk()->viewData('page')['props'];
    $rows = exportedRegister($filters);

    $dataRows = array_filter(array_slice($rows, 6), fn (array $row): bool => ! str_starts_with($row[0], 'Total '));
    $totalRows = array_values(array_filter($rows, fn (array $row): bool => str_starts_with($row[0], 'Total ')));

    expect($page['payments']['total'])->toBe($expected)
        ->and($dataRows)->toHaveCount($expected)
        ->and(array_sum(array_column($page['totals'], 'count')))->toBe($expected)
        ->and(array_column($totalRows, 5))->toBe(array_map(
            fn (array $total): string => sprintf('%d.%02d', intdiv($total['amount_centavos'], 100), $total['amount_centavos'] % 100),
            $page['totals'],
        ));

    // The totals are the rows' own sum, not merely the same query twice.
    foreach ($page['totals'] as $total) {
        $matching = array_filter($dataRows, fn (array $row): bool => $row[7] === ucfirst($total['status']));
        $centavos = fn (int $column): int => array_sum(array_map(fn (array $row): int => (int) str_replace('.', '', $row[$column]), $matching));

        expect($matching)->toHaveCount($total['count'])
            ->and($centavos(5))->toBe($total['amount_centavos'])
            ->and($centavos(6))->toBe($total['unapplied_centavos']);
    }
})->with([
    'one month' => [['type' => 'receipt', 'from' => '2026-08-01', 'to' => '2026-08-31'], 32],
    'no dates' => [['type' => 'receipt'], 34],
    'open start' => [['type' => 'receipt', 'to' => '2026-08-31'], 33],
    'open end' => [['type' => 'receipt', 'from' => '2026-08-01'], 33],
    'one status' => [['type' => 'receipt', 'status' => 'posted', 'from' => '2026-08-01', 'to' => '2026-08-31'], 30],
    'search' => [['type' => 'receipt', 'search' => 'OR-2'], 11],
    'payments out' => [['type' => 'disbursement'], 1],
    'nothing' => [['type' => 'receipt', 'search' => 'no such payment'], 0],
]);

it('keeps drafts and voided payments out of the posted total', function (): void {
    registerPayment('2026-08-01', 100_000, 'posted', ['allocated_centavos' => 60_000]);
    registerPayment('2026-08-01', 70_000, 'draft');
    registerPayment('2026-08-01', 50_000, 'voided');

    expect(app(PaymentRegister::class)->totals(new PaymentRegisterFilters))->toBe([
        ['status' => 'posted', 'count' => 1, 'amount_centavos' => 100_000, 'unapplied_centavos' => 40_000],
        ['status' => 'draft', 'count' => 1, 'amount_centavos' => 70_000, 'unapplied_centavos' => 70_000],
        ['status' => 'voided', 'count' => 1, 'amount_centavos' => 50_000, 'unapplied_centavos' => 50_000],
    ]);
});

it('identifies the organisation, currency, period and filters in the file', function (): void {
    School::current()->forceFill(['registered_name' => 'Sample Academy FZ', 'base_currency' => 'AED'])->save();
    School::current()->refresh()->makeCurrent();

    $rows = exportedRegister(['type' => 'disbursement', 'status' => 'posted', 'search' => 'taxi', 'from' => '2026-08-01', 'to' => '2026-08-31']);

    expect(array_merge(...array_slice($rows, 0, 4)))->toBe([
        'Sample Academy FZ',
        'Payments out',
        'Period: 2026-08-01 to 2026-08-31 | Currency: AED',
        'Status: Posted | Search: "taxi" | Payments: 0',
    ])->and($rows[5][2])->toBe('To');
});

it('writes references as text and money as numbers', function (): void {
    registerPayment('2026-08-01', 100_050, 'posted', ['reference' => '=HYPERLINK("https://invalid.test","click")']);
    registerPayment('2026-07-31', 100_000, 'posted', ['reference' => '000123']);

    $file = $this->get(route('admin.payments.export', ['format' => 'xlsx']))->assertOk()
        ->assertDownload('receipts_all-dates.xlsx')->baseResponse->getFile()->getPathname();
    Cell::setValueBinder(new DefaultValueBinder);
    $sheet = IOFactory::load($file)->getActiveSheet();

    expect($sheet->getCell('B7')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($sheet->getCell('B7')->getValue())->toStartWith('=HYPERLINK')
        ->and($sheet->getCell('B8')->getValue())->toBe('000123')
        ->and($sheet->getCell('F7')->getDataType())->toBe(DataType::TYPE_NUMERIC)
        ->and($sheet->getCell('F7')->getValue())->toEqual(1000.50)
        ->and($sheet->getCell('A9')->getValue())->toBe('Total posted (2)')
        ->and($sheet->getCell('F9')->getValue())->toEqual(2000.50);
});

it('downloads a CSV Excel can read accented names from, and a PDF', function (): void {
    registerPayment('2026-08-01', 100_000);

    $csv = file_get_contents($this->get(route('admin.payments.export', ['format' => 'csv', 'from' => '2026-08-01']))->assertOk()
        ->assertDownload('receipts_from-2026-08-01.csv')->baseResponse->getFile()->getPathname());
    expect($csv)->toStartWith("\xEF\xBB\xBF")->toContain('Muñoz Family')->toContain('"1000.00"');

    $pdf = $this->get(route('admin.payments.export', ['format' => 'pdf', 'type' => 'disbursement']))->assertOk()
        ->assertDownload('payments-out_all-dates.pdf');
    expect($pdf->getContent())->toStartWith('%PDF');
});

it('refuses a PDF past its row limit but still exports Excel', function (): void {
    $template = registerPayment('2026-08-01', 100)->getAttributes();
    unset($template['id']);
    foreach (array_chunk(array_fill(0, 200, $template), 50) as $chunk) {
        Payment::query()->insert($chunk);
    }

    $this->getJson(route('admin.payments.export', ['format' => 'pdf']))->assertUnprocessable()
        ->assertJsonPath('message', 'A PDF holds up to 200 payments. Narrow the dates, or export to Excel.');
    $this->get(route('admin.payments.export', ['format' => 'xlsx']))->assertOk();
});

it('refuses an unknown format', function (): void {
    $this->getJson(route('admin.payments.export', ['format' => 'html']))->assertUnprocessable();
});

it('lets the roles that read the list export it, and nobody else', function (string $role, int $status): void {
    $this->actingAs(registerUser($role))->get(route('admin.payments.export'))->assertStatus($status);
})->with([['super-admin', 200], ['accountant', 200], ['payroll-officer', 200], ['auditor', 200], ['hr', 403], ['employee', 403]]);

it('never exports another school\'s payments', function (): void {
    registerPayment('2026-08-01', 100_000);
    $other = School::factory()->create();
    $home = School::current();
    $other->makeCurrent();
    Payment::factory()->create(['amount_centavos' => 999_900]);
    $home->makeCurrent();

    expect(app(PaymentRegister::class)->totals(new PaymentRegisterFilters))->toHaveCount(1)
        ->and(app(PaymentRegister::class)->totals(new PaymentRegisterFilters)[0]['amount_centavos'])->toBe(100_000)
        ->and(app(PaymentRegister::class)->export(new PaymentRegisterFilters)['payments'])->toHaveCount(1);
});
