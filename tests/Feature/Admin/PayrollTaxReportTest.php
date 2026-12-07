<?php

declare(strict_types=1);

use App\Exports\PayrollTaxReportExport;
use App\Models\Pas\EmployeeProfile;
use App\Models\Pas\PayPeriod;
use App\Models\Pas\PayrollRun;
use App\Models\Pas\Payslip;
use App\Models\Pas\School;
use App\Models\User;
use App\Services\Payroll\PayrollTaxReport;
use App\Services\SchoolLogo;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\View\View as RenderedView;
use Inertia\Testing\AssertableInertia as Assert;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\ConditionalFormatting\CellMatcher;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

beforeEach(function (): void {
    useLmsSqliteMirror();
    Schema::create('sm_staffs', function (Blueprint $table): void {
        $table->id();
        $table->string('full_name');
        $table->string('staff_no')->nullable();
    });
    $this->travelTo(CarbonImmutable::parse('2026-02-15'));
    $this->actor = User::factory()->withoutLmsMirror()->create();
    $this->actor->syncRoles(['super-admin']);
    $this->actingAs($this->actor);
});

function payrollTaxProfile(string $name = 'Demo Teacher', ?int $schoolId = null): EmployeeProfile
{
    $id = DB::table('sm_staffs')->insertGetId(['full_name' => $name, 'staff_no' => '00017']);

    return EmployeeProfile::factory()->create(['lms_staff_id' => $id, 'school_id' => $schoolId ?? School::current()->id]);
}

function payrollTaxPayslip(EmployeeProfile $profile, int $month, int $employeeTax, int $employerTax = 0, string $status = PayrollRun::STATUS_APPROVED, int $year = 2026): Payslip
{
    $code = sprintf('%04d-%02d', $year, $month);
    $period = PayPeriod::query()->withoutGlobalScopes()->where('school_id', $profile->school_id)->where('code', $code)->first()
        ?? PayPeriod::factory()->monthly($year, $month)->create(['school_id' => $profile->school_id]);
    $run = PayrollRun::factory()->create(['school_id' => $profile->school_id, 'pay_period_id' => $period->id, 'status' => $status]);

    return Payslip::factory()->create([
        'school_id' => $profile->school_id, 'employee_profile_id' => $profile->id, 'lms_staff_id' => $profile->lms_staff_id,
        'payroll_run_id' => $run->id, 'gross_pay_centavos' => 1_200_050, 'taxable_income_centavos' => 1_100_050,
        'computed_at' => '2025-11-01 12:00:00',
        'audit_lines' => [
            ['code' => 'BIR_WITHHOLDING_EMPLOYEE', 'bucket' => 'employee_deduction', 'amount' => $employeeTax],
            ['code' => 'BIR_WITHHOLDING_EMPLOYER', 'bucket' => 'employer_contribution', 'amount' => $employerTax],
            ['code' => 'SSS_EMPLOYEE', 'bucket' => 'employee_deduction', 'amount' => 999_999],
            ['code' => 'BIR_WITHHOLDING_EMPLOYEE', 'bucket' => 'earning', 'amount' => 888_888],
        ],
    ]);
}

it('uses frozen signed tax shares by period end and includes earlier employees in YTD', function (): void {
    $teacher = payrollTaxProfile();
    payrollTaxPayslip($teacher, 1, 50_050)->update(['taxable_income_centavos' => 900_000]);
    payrollTaxPayslip($teacher, 2, 60_000, 5000, PayrollRun::STATUS_POSTED);
    payrollTaxPayslip(payrollTaxProfile('January Only'), 1, 100_000)->update(['taxable_income_centavos' => 700_000]);
    payrollTaxPayslip($teacher, 3, 900_000);
    payrollTaxPayslip($teacher, 12, 800_000, year: 2025);
    $teacher->update(['exempted_contribution_codes' => ['BIR_WITHHOLDING']]);
    $this->get('/admin/reports/payroll-tax?from=2026-02-01&to=2026-02-28')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/reports/payroll-tax')
            ->where('report.totals.payslip_count', 1)->where('report.totals.taxable_income_centavos', 1_100_050)
            ->where('report.totals.employee_tax_centavos', 60_000)->where('report.totals.employer_tax_centavos', 5000)
            ->where('report.totals.total_tax_centavos', 65_000)->where('report.ytd_totals.total_tax_centavos', 215_050)
            ->where('report.ytd_totals.taxable_income_centavos', 2_700_050)
            ->where('report.ytd_from', '2026-01-01')->where('report.ytd_to', '2026-02-28')
            ->has('rows.data', 2)->where('rows.data.1.full_name', 'January Only')
            ->where('rows.data.1.period.payslip_count', 0)->where('rows.data.1.ytd.employee_tax_centavos', 100_000));
});

it('excludes preparatory and voided runs and preserves negative stored adjustments', function (string $status): void {
    $teacher = payrollTaxProfile();
    payrollTaxPayslip($teacher, 2, 900_000, status: $status);
    payrollTaxPayslip($teacher, 2, -50, -25);
    $this->get('/admin/reports/payroll-tax')->assertInertia(fn (Assert $page) => $page
        ->where('report.totals.payslip_count', 1)->where('report.totals.total_tax_centavos', -75));
})->with(['draft', 'processing', 'computed', 'pending_approval', 'failed', 'voided']);

it('keeps zero withholding when tax was disabled', function (): void {
    payrollTaxPayslip(payrollTaxProfile(), 2, 0)->update(['audit_lines' => []]);
    $this->get('/admin/reports/payroll-tax')->assertInertia(fn (Assert $page) => $page
        ->where('report.totals.taxable_income_centavos', 1_100_050)->where('report.totals.total_tax_centavos', 0));
});

it('uses the end date calendar year for YTD across a year boundary', function (): void {
    $teacher = payrollTaxProfile();
    payrollTaxPayslip($teacher, 12, 300_000, year: 2025);
    payrollTaxPayslip($teacher, 1, 10_050);
    $this->get('/admin/reports/payroll-tax?from=2025-12-01&to=2026-01-31')->assertInertia(fn (Assert $page) => $page
        ->where('report.totals.total_tax_centavos', 310_050)->where('report.ytd_totals.total_tax_centavos', 10_050)
        ->where('report.ytd_from', '2026-01-01'));
});

it('isolates school sources including crossed run period and profile associations', function (string $relation): void {
    $school = School::current();
    $other = School::factory()->create();
    $good = payrollTaxPayslip(payrollTaxProfile(), 2, 50_000);
    $bad = payrollTaxPayslip(payrollTaxProfile('Foreign Record', $other->id), 2, 990_000);
    if ($relation !== 'all') {
        DB::table('pas_payslips')->where('id', $bad->id)->update(['school_id' => $school->id]);
        if ($relation !== 'run') {
            DB::table('pas_payroll_runs')->where('id', $bad->payroll_run_id)->update(['school_id' => $school->id]);
        }
        if ($relation !== 'profile') {
            DB::table('pas_employee_profiles')->where('id', $bad->employee_profile_id)->update(['school_id' => $school->id]);
        }
        if ($relation !== 'period') {
            $periodId = DB::table('pas_payroll_runs')->where('id', $bad->payroll_run_id)->value('pay_period_id');
            DB::table('pas_pay_periods')->where('id', $periodId)->update(['school_id' => $school->id, 'code' => 'CROSSED-PERIOD']);
        }
    }
    $this->get('/admin/reports/payroll-tax?school_id='.$other->id)->assertInertia(fn (Assert $page) => $page
        ->where('report.totals.total_tax_centavos', 50_000)->has('rows.data', 1)
        ->where('rows.data.0.employee_profile_id', $good->employee_profile_id));
})->with(['all', 'run', 'period', 'profile']);

it('authorizes both page and export with the payroll report roles', function (string $role, bool $allowed): void {
    $this->actor->syncRoles([$role]);
    foreach (['/admin/reports/payroll-tax', '/admin/reports/payroll-tax/export'] as $url) {
        $response = $this->get($url);
        $allowed ? $response->assertOk() : $response->assertForbidden();
    }
})->with([['super-admin', true], ['platform-admin', true], ['payroll-officer', true], ['hr', true],
    ['employee', false], ['accountant', false], ['auditor', false], ['payroll-approver', false]]);

it('validates dates pagination and formats on both endpoints', function (string $query): void {
    $this->getJson('/admin/reports/payroll-tax?'.$query)->assertUnprocessable();
    $this->getJson('/admin/reports/payroll-tax/export?'.$query)->assertUnprocessable();
})->with(['from=not-a-date', 'to=2026-02-30', 'from=2026-03-01&to=2026-02-01', 'page=-1', 'format=csv', 'from[]=2026-01-01', 'to[]=2026-02-28']);

it('defaults to the Manila calendar month near a UTC month boundary', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-31 17:00:00', 'UTC'));
    $this->get('/admin/reports/payroll-tax')->assertInertia(fn (Assert $page) => $page
        ->where('filters.from', '2027-01-01')->where('filters.to', '2027-01-31'));
});

it('paginates employees while keeping full filtered totals and export rows', function (): void {
    foreach (range(1, 26) as $number) {
        payrollTaxPayslip(payrollTaxProfile(sprintf('Employee %02d', $number)), 2, 100);
    }
    $this->get('/admin/reports/payroll-tax?page=2')->assertInertia(fn (Assert $page) => $page
        ->has('rows.data', 1)->where('rows.total', 26)->where('report.totals.total_tax_centavos', 2600)
        ->where('rows.data.0.full_name', 'Employee 26'));
    Excel::fake();
    $this->get('/admin/reports/payroll-tax/export?format=xlsx&page=2')->assertOk();
    Excel::assertDownloaded('payroll-tax_2026-02-01_2026-02-28.xlsx', fn (PayrollTaxReportExport $export): bool => count($export->array()) === 65);
});

it('exports numeric whole and fractional amounts plus YTD and protects employee text without writes', function (): void {
    School::current()->update(['base_currency' => 'AED']);
    payrollTaxPayslip(payrollTaxProfile('=1+1'), 1, 500_000);
    payrollTaxPayslip(payrollTaxProfile('Second Teacher'), 2, 50_050, 5000);
    $before = Payslip::query()->orderBy('id')->get()->toArray();
    $response = $this->get('/admin/reports/payroll-tax/export?format=xlsx&from=2026-02-01&to=2026-02-28&page=2')
        ->assertOk()->assertDownload('payroll-tax_2026-02-01_2026-02-28.xlsx');
    $download = $response->baseResponse;
    expect($download)->toBeInstanceOf(BinaryFileResponse::class);
    assert($download instanceof BinaryFileResponse);
    $path = $download->getFile()->getPathname();
    try {
        Cell::setValueBinder(new DefaultValueBinder);
        $sheet = IOFactory::load($path)->getActiveSheet();
        expect($sheet->getCell('B8')->getValue())->toBe('=1+1')
            ->and($sheet->getCell('B8')->getDataType())->toBe(DataType::TYPE_STRING)
            ->and($sheet->getCell('C8')->getValue())->toBe('00017')
            ->and($sheet->getCell('G9')->getValue())->toBe(500.5)
            ->and($sheet->getCell('H9')->getValue())->toBe(50.0)
            ->and($sheet->getCell('I10')->getValue())->toBe(550.5)
            ->and($sheet->getStyle('I10')->getNumberFormat()->getFormatCode())->toBe('#,##0.00')
            ->and($sheet->getStyle('I10')->getConditionalStyles()[0]->getStyle()->getNumberFormat()->getFormatCode())->toBe('#,##0')
            ->and($sheet->getCell('I16')->getValue())->toBe(5550.5)
            ->and($sheet->getCell('A2')->getValue())->toContain(School::current()->name, 'AED')
            ->and($sheet->getCell('A6')->getValue())->toBe('Selected period · 2026-02-01 to 2026-02-28')
            ->and($sheet->getCell('A12')->getValue())->toBe('Year to date · 2026-01-01 to 2026-02-28');

        foreach (['G8' => '0', 'E9' => '12,000.50', 'F9' => '11,000.50', 'G9' => '500.50', 'H9' => '50',
            'I10' => '550.50', 'G14' => '5,000', 'H16' => '50', 'I16' => '5,550.50'] as $coordinate => $display) {
            $cell = $sheet->getCell($coordinate);
            $format = $cell->getStyle()->getNumberFormat()->getFormatCode();
            $range = $sheet->getConditionalRange($coordinate);
            expect($cell->getDataType())->toBe(DataType::TYPE_NUMERIC)
                ->and($range)->not->toBeNull();
            $matcher = new CellMatcher($cell, $range);
            foreach ($sheet->getConditionalStyles($coordinate) as $condition) {
                if ($matcher->evaluateConditional($condition)) {
                    $format = $condition->getStyle()->getNumberFormat()->getFormatCode();
                }
            }
            expect(NumberFormat::toFormattedString($cell->getValue(), $format))->toBe($display);
        }
    } finally {
        unlink($path);
    }
    expect(Payslip::query()->orderBy('id')->get()->toArray())->toBe($before);
});

it('downloads the approved PDF layout with a logo and distinct cross-year selected and YTD totals', function (): void {
    $teacher = payrollTaxProfile();
    payrollTaxPayslip($teacher, 12, 200_000, year: 2025);
    payrollTaxPayslip($teacher, 1, 100_000);
    payrollTaxPayslip($teacher, 2, 50_050, 5000);
    $school = School::current();
    Storage::fake('public');
    $logo = UploadedFile::fake()->image('school.png');
    Storage::disk('public')->put('school.png', file_get_contents($logo->getRealPath()));
    $school->update(['logo_path' => 'school.png']);
    $from = CarbonImmutable::parse('2025-12-01');
    $to = CarbonImmutable::parse('2026-02-28');
    $report = app(PayrollTaxReport::class)->build($school->id, 'PHP', $from, $to);
    $this->view('reports.payroll-tax-pdf', [
        'report' => $report, 'from' => $from, 'to' => $to, 'school' => $school,
        'logo' => app(SchoolLogo::class)->dataUri($school), 'generatedAt' => now(),
    ])->assertSee('data:image/png;base64,', false)->assertSee('PHP 3,550.50')->assertSee('PHP 1,550.50')
        ->assertSee('PHP 50')->assertDontSee('PHP 50.00')
        ->assertSee('Selected period · 2025-12-01 to 2026-02-28')->assertSee('Year to date · 2026-01-01 to 2026-02-28');

    $rendered = [];
    View::composer('reports.payroll-tax-pdf', static function (RenderedView $view) use (&$rendered): void {
        $rendered = $view->getData();
    });
    $before = Payslip::query()->orderBy('id')->get()->toArray();
    $response = $this->get('/admin/reports/payroll-tax/export?format=pdf&from=2025-12-01&to=2026-02-28&page=2')
        ->assertOk()->assertHeader('Content-Type', 'application/pdf')
        ->assertDownload('payroll-tax_2025-12-01_2026-02-28.pdf');
    expect($response->getContent())->toStartWith('%PDF-');
    expect($rendered['from']->toDateString())->toBe('2025-12-01')
        ->and($rendered['to']->toDateString())->toBe('2026-02-28')
        ->and($rendered['report']['ytd_from'])->toBe('2026-01-01')
        ->and($rendered['report']['ytd_to'])->toBe('2026-02-28')
        ->and($rendered['report']['totals']['total_tax_centavos'])->toBe(355_050)
        ->and($rendered['report']['ytd_totals']['total_tax_centavos'])->toBe(155_050)
        ->and($rendered['report']['rows'])->toHaveCount(1)
        ->and($rendered['school']->id)->toBe($school->id)
        ->and($rendered['logo'])->toStartWith('data:image/png;base64,')
        ->and(Payslip::query()->orderBy('id')->get()->toArray())->toBe($before);
});

it('rejects a stored currency mismatch instead of combining amounts', function (): void {
    $payslip = payrollTaxPayslip(payrollTaxProfile(), 2, 5000);
    DB::table('pas_payslips')->where('id', $payslip->id)->update(['currency' => 'AED']);
    expect(fn () => app(PayrollTaxReport::class)->build(School::current()->id, 'PHP', CarbonImmutable::parse('2026-02-01'), CarbonImmutable::parse('2026-02-28')))
        ->toThrow(LogicException::class, 'Payroll tax reports cannot combine different currencies.');
});

it('does not disclose a payslip with a mismatched profile staff identity', function (): void {
    $payslip = payrollTaxPayslip(payrollTaxProfile(), 2, 5000);
    DB::table('pas_payslips')->where('id', $payslip->id)->update(['lms_staff_id' => 99999]);
    $this->get('/admin/reports/payroll-tax')->assertInertia(fn (Assert $page) => $page
        ->where('report.totals.payslip_count', 0)->has('rows.data', 0));
});
