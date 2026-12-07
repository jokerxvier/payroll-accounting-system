<?php

declare(strict_types=1);

use App\Actions\Currencies\CreateCurrency;
use App\Exports\EmployeeHistoryReportExport;
use App\Exports\PayrollSummaryReportExport;
use App\Models\Pas\PayPeriod;
use App\Models\Pas\PayrollRun;
use App\Models\Pas\Payslip;
use App\Models\Pas\School;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\ConditionalFormatting\CellMatcher;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/*
 * Phase 4 acceptance criterion: "Three reports export cleanly to all three
 * formats." W13 shipped xlsx only; these pin xlsx / csv / pdf across both
 * report endpoints.
 *
 * The format is a `format` query parameter defaulting to xlsx, so the
 * original export links keep working untouched.
 */

beforeEach(function (): void {
    useLmsSqliteMirror();
    Schema::create('sm_staffs', function (Blueprint $table): void {
        $table->id();
        $table->string('full_name')->nullable();
        $table->string('staff_no')->nullable();
        $table->string('email')->nullable();
    });
});

function reportExportAuthAs(string $payrollRole): User
{
    $user = User::factory()->create();
    $user->syncRoles([$payrollRole]);

    return $user;
}

function seedRunForExport(): PayrollRun
{
    $period = PayPeriod::factory()->create([
        'code' => '2026-05',
        'start_date' => '2026-05-01',
        'end_date' => '2026-05-31',
    ]);

    $run = PayrollRun::factory()->create([
        'pay_period_id' => $period->id,
        'status' => PayrollRun::STATUS_POSTED,
        'total_employee_deductions_centavos' => 250_000,
        'total_employer_contributions_centavos' => 180_000,
        'total_net_pay_centavos' => 4_750_000,
    ]);

    Payslip::factory()->create([
        'payroll_run_id' => $run->id,
        'lms_staff_id' => 4242,
        'gross_pay_centavos' => 5_000_000,
        'total_employee_deductions_centavos' => 250_000,
        'total_employer_contributions_centavos' => 180_000,
        'net_pay_centavos' => 4_750_000,
    ]);

    return $run;
}

function payrollExportDisplay(Worksheet $sheet, string $coordinate): string
{
    $cell = $sheet->getCell($coordinate);
    $format = $cell->getStyle()->getNumberFormat()->getFormatCode();
    $range = $sheet->getConditionalRange($coordinate);
    if ($range !== null) {
        // getAppliedStyle() mutates base styles in the installed library.
        $matcher = new CellMatcher($cell, $range);
        foreach ($sheet->getConditionalStyles($coordinate) as $condition) {
            if ($matcher->evaluateConditional($condition)) {
                $format = $condition->getStyle()->getNumberFormat()->getFormatCode();
            }
        }
    }

    return (string) NumberFormat::toFormattedString($cell->getValue(), $format);
}

it('defaults the payroll summary export to xlsx when no format is given', function () {
    Excel::fake();
    seedRunForExport();

    $this->actingAs(reportExportAuthAs('payroll-officer'))
        ->get('/admin/reports/payroll-summary/export?from=2026-05-01&to=2026-05-31')
        ->assertOk();

    Excel::assertDownloaded(
        'payroll-summary_2026-05-01_2026-05-31.xlsx',
        fn ($export): bool => $export instanceof PayrollSummaryReportExport,
    );
});

it('exports the payroll summary as csv', function () {
    Excel::fake();
    seedRunForExport();

    $this->actingAs(reportExportAuthAs('payroll-officer'))
        ->get('/admin/reports/payroll-summary/export?from=2026-05-01&to=2026-05-31&format=csv')
        ->assertOk();

    Excel::assertDownloaded(
        'payroll-summary_2026-05-01_2026-05-31.csv',
        fn ($export): bool => $export instanceof PayrollSummaryReportExport,
    );
});

it('exports the payroll summary as a pdf', function () {
    seedRunForExport();

    $response = $this->actingAs(reportExportAuthAs('payroll-officer'))
        ->get('/admin/reports/payroll-summary/export?from=2026-05-01&to=2026-05-31&format=pdf')
        ->assertOk();

    expect($response->headers->get('content-type'))->toContain('application/pdf');
    expect($response->headers->get('content-disposition'))
        ->toContain('payroll-summary_2026-05-01_2026-05-31.pdf');

    // A real dompdf document, not an empty body or an error page.
    // dompdf's ->download() returns a plain Response, not a streamed one.
    $body = $response->getContent();
    expect(substr($body, 0, 4))->toBe('%PDF');
    expect(strlen($body))->toBeGreaterThan(1000);
});

it('renders a payroll summary pdf even when the range has no runs', function () {
    $response = $this->actingAs(reportExportAuthAs('payroll-officer'))
        ->get('/admin/reports/payroll-summary/export?from=2030-01-01&to=2030-01-31&format=pdf')
        ->assertOk();

    expect(substr((string) $response->getContent(), 0, 4))->toBe('%PDF');
});

it('defaults the employee history export to xlsx', function () {
    Excel::fake();
    seedRunForExport();

    $this->actingAs(reportExportAuthAs('payroll-officer'))
        ->get('/admin/reports/employee-history/export?employee=4242')
        ->assertOk();

    Excel::assertDownloaded(
        sprintf('employee-history_staff4242_%s.xlsx', now()->toDateString()),
        fn ($export): bool => $export instanceof EmployeeHistoryReportExport,
    );
});

it('exports the employee history as csv', function () {
    Excel::fake();
    seedRunForExport();

    $this->actingAs(reportExportAuthAs('payroll-officer'))
        ->get('/admin/reports/employee-history/export?employee=4242&format=csv')
        ->assertOk();

    Excel::assertDownloaded(
        sprintf('employee-history_staff4242_%s.csv', now()->toDateString()),
        fn ($export): bool => $export instanceof EmployeeHistoryReportExport,
    );
});

it('exports the employee history as a pdf', function () {
    seedRunForExport();

    $response = $this->actingAs(reportExportAuthAs('payroll-officer'))
        ->get('/admin/reports/employee-history/export?employee=4242&format=pdf')
        ->assertOk();

    expect($response->headers->get('content-type'))->toContain('application/pdf');
    expect($response->headers->get('content-disposition'))
        ->toContain(sprintf('employee-history_staff4242_%s.pdf', now()->toDateString()));

    $body = $response->getContent();
    expect(substr($body, 0, 4))->toBe('%PDF');
    expect(strlen($body))->toBeGreaterThan(1000);
});

it('still requires an employee for the history export in every format', function (string $format) {
    $this->actingAs(reportExportAuthAs('payroll-officer'))
        ->get("/admin/reports/employee-history/export?format={$format}")
        ->assertStatus(422);
})->with(['xlsx', 'csv', 'pdf']);

it('rejects an unrecognised format rather than silently falling back', function (string $endpoint) {
    // Falling back to xlsx on a typo would hand the operator a file type
    // they did not ask for, with no signal that anything went wrong.
    $this->actingAs(reportExportAuthAs('payroll-officer'))
        ->get("{$endpoint}?employee=4242&format=docx")
        ->assertStatus(422);
})->with([
    '/admin/reports/payroll-summary/export',
    '/admin/reports/employee-history/export',
]);

it('keeps every export format behind the report roles', function (string $format) {
    $this->actingAs(reportExportAuthAs('employee'))
        ->get("/admin/reports/payroll-summary/export?format={$format}")
        ->assertForbidden();

    $this->actingAs(reportExportAuthAs('employee'))
        ->get("/admin/reports/employee-history/export?employee=4242&format={$format}")
        ->assertForbidden();
})->with(['xlsx', 'csv', 'pdf']);

it('downloads numeric payroll amounts with whole or exact decimal display in every report section', function (string $report, array $amounts, array $plainCells, string $currency): void {
    if ($currency === 'EUR') {
        app(CreateCurrency::class)->execute('EUR', true);
        School::current()->update(['base_currency' => 'EUR']);
    }
    $run = seedRunForExport();
    $run->update([
        'total_employee_deductions_centavos' => 999_950,
        'total_employer_contributions_centavos' => -100_025,
        'total_net_pay_centavos' => 5_900_050,
    ]);
    $run->payslips()->firstOrFail()->update([
        'gross_pay_centavos' => 5_900_000,
        'total_employee_deductions_centavos' => 572_050,
        'total_employer_contributions_centavos' => 0,
        'net_pay_centavos' => 5_327_950,
        'computed_at' => '2026-05-01 12:00:00',
    ]);
    Payslip::factory()->create([
        'payroll_run_id' => $run->id,
        'lms_staff_id' => 4242,
        'gross_pay_centavos' => 1_000_000,
        'total_employee_deductions_centavos' => 427_900,
        'total_employer_contributions_centavos' => -100_025,
        'net_pay_centavos' => 572_100,
        'computed_at' => '2026-05-31 12:00:00',
    ]);

    $response = $this->actingAs(reportExportAuthAs('payroll-officer'))
        ->get("/admin/reports/{$report}/export?employee=4242&from=2026-05-01&to=2026-05-31")
        ->assertOk()->assertDownload();
    $download = $response->baseResponse;
    expect($download)->toBeInstanceOf(BinaryFileResponse::class);
    assert($download instanceof BinaryFileResponse);
    $path = $download->getFile()->getPathname();

    try {
        $sheet = IOFactory::load($path)->getActiveSheet();
        expect($sheet->getCell('A1')->getValue())->toContain('Currency: '.$currency);
        foreach ($amounts as $coordinate => [$value, $display]) {
            $cell = $sheet->getCell($coordinate);
            expect($cell->getDataType())->toBe('n')
                ->and($cell->getValue())->toEqual($value)
                ->and(payrollExportDisplay($sheet, $coordinate))->toBe($display);
        }
        foreach ($plainCells as $coordinate => $value) {
            $cell = $sheet->getCell($coordinate);
            expect($cell->getValue())->toEqual($value)
                ->and($cell->getStyle()->getNumberFormat()->getFormatCode())->toBe('General');
        }

        $editableCoordinate = array_key_first($amounts);
        foreach ([59000 => '59,000', 0 => '0', -59000 => '-59,000'] as $value => $display) {
            $sheet->getCell($editableCoordinate)->setValue($value);
            expect(payrollExportDisplay($sheet, $editableCoordinate))->toBe($display);
        }
        $sheet->getCell($editableCoordinate)->setValue(59000.50);
        expect(payrollExportDisplay($sheet, $editableCoordinate))->toBe('59,000.50');
    } finally {
        unlink($path);
    }
})->with([
    'summary details and totals' => ['payroll-summary', [
        'G3' => [69000, '69,000'], 'H3' => [9999.50, '9,999.50'],
        'I3' => [-1000.25, '-1,000.25'], 'J3' => [59000.50, '59,000.50'],
        'G4' => [69000, '69,000'], 'H4' => [9999.50, '9,999.50'],
        'I4' => [-1000.25, '-1,000.25'], 'J4' => [59000.50, '59,000.50'],
    ], ['F3' => 2, 'F4' => 2, 'D3' => '2026-05-01']],
    'history details, cumulative amounts and YTD' => ['employee-history', [
        'E3' => [59000, '59,000'], 'F3' => [5720.50, '5,720.50'], 'G3' => [53279.50, '53,279.50'],
        'H3' => [59000, '59,000'], 'I3' => [5720.50, '5,720.50'], 'J3' => [53279.50, '53,279.50'],
        'E4' => [10000, '10,000'], 'F4' => [4279, '4,279'], 'G4' => [5721, '5,721'],
        'H4' => [69000, '69,000'], 'I4' => [9999.50, '9,999.50'], 'J4' => [59000.50, '59,000.50'],
        'C7' => [69000, '69,000'], 'D7' => [9999.50, '9,999.50'],
        'E7' => [-1000.25, '-1,000.25'], 'F7' => [59000.50, '59,000.50'],
    ], ['A7' => 2026, 'B7' => 2, 'B3' => '2026-05-01']],
])->with(['PHP', 'EUR']);

it('preserves payroll CSV amount serialization', function (string $report, int $firstMoneyColumn): void {
    seedRunForExport();
    $response = $this->actingAs(reportExportAuthAs('payroll-officer'))
        ->get("/admin/reports/{$report}/export?employee=4242&from=2026-05-01&to=2026-05-31&format=csv")
        ->assertOk()->assertDownload();
    $download = $response->baseResponse;
    assert($download instanceof BinaryFileResponse);
    $path = $download->getFile()->getPathname();
    try {
        $lines = file($path);
        expect($lines)->not->toBeFalse();
        $row = str_getcsv($lines[2], ',', '"', '');
        expect($row[$firstMoneyColumn])->toBe('50000')
            ->and($row[$firstMoneyColumn + 1])->toBe('2500');
    } finally {
        unlink($path);
    }
})->with([
    ['payroll-summary', 6],
    ['employee-history', 4],
]);

it('downloads empty payroll workbooks without invalid formatting ranges', function (string $report): void {
    $response = $this->actingAs(reportExportAuthAs('payroll-officer'))
        ->get("/admin/reports/{$report}/export?employee=4242&from=2030-01-01&to=2030-01-31")
        ->assertOk()->assertDownload();
    $download = $response->baseResponse;
    assert($download instanceof BinaryFileResponse);
    $path = $download->getFile()->getPathname();
    try {
        $sheet = IOFactory::load($path)->getActiveSheet();
        if ($report === 'payroll-summary') {
            expect($sheet->getCell('A3')->getValue())->toBe('TOTAL');
            foreach (['G3', 'H3', 'I3', 'J3'] as $coordinate) {
                $cell = $sheet->getCell($coordinate);
                expect($cell->getDataType())->toBe('n')->and($cell->getValue())->toEqual(0)
                    ->and(payrollExportDisplay($sheet, $coordinate))->toBe('0');
            }
        } else {
            expect($sheet->getHighestDataRow())->toBe(2)
                ->and($sheet->getConditionalStylesCollection())->toBe([]);
        }
    } finally {
        unlink($path);
    }
})->with(['payroll-summary', 'employee-history']);
