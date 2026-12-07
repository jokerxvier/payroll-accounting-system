<?php

declare(strict_types=1);

use App\Imports\EmployeeBulkEditImport;
use App\Models\Pas\EmployeeProfile;
use App\Models\Pas\School;
use App\Models\User;
use App\Support\EmployeeSalaryTemplate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Multitenancy\Models\Tenant;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** @return array<string, mixed> */
function salaryTemplateRow(EmployeeProfile $profile, mixed $amount, array $overrides = []): array
{
    return array_merge([
        'lms_staff_id' => $profile->lms_staff_id,
        'basic_salary' => $amount,
        'template_version' => EmployeeSalaryTemplate::VERSION,
        'currency' => EmployeeSalaryTemplate::CURRENCY,
        'organisation_id' => Tenant::current()?->getKey(),
    ], $overrides);
}

it('downloads the approved salary format and round trips exact minor units and zero', function (): void {
    useLmsSqliteMirror();
    Schema::create('sm_staffs', function (Blueprint $table): void {
        $table->unsignedBigInteger('id');
        $table->string('full_name');
    });
    $amounts = [5_900_000, 5_900_050, 0, 29, EmployeeSalaryTemplate::MAX_CENTAVOS];
    foreach ($amounts as $index => $amount) {
        EmployeeProfile::factory()->create(['lms_staff_id' => $index + 1, 'basic_salary_centavos' => $amount]);
    }
    $user = User::factory()->withoutLmsMirror()->create();
    $user->syncRoles(['super-admin']);
    $response = $this->actingAs($user)->get(route('admin.employees.import.template'))
        ->assertOk()->assertDownload('employees-bulk-edit-template.xlsx');
    $download = $response->baseResponse;
    expect($download)->toBeInstanceOf(BinaryFileResponse::class);
    assert($download instanceof BinaryFileResponse);
    $path = $download->getFile()->getPathname();
    try {
        $sheet = IOFactory::load($path)->getActiveSheet();
        expect($sheet->getCell('E1')->getValue())->toBe('basic_salary')
            ->and($sheet->getCell('J2')->getValue())->toEqual(2)
            ->and($sheet->getCell('K2')->getValue())->toBe('PHP')
            ->and($sheet->getStyle('E2')->getNumberFormat()->getFormatCode())->toBe('#,##0.00');
        $conditional = $sheet->getStyle('E2:E6')->getConditionalStyles();
        expect($conditional)->toHaveCount(1)
            ->and($conditional[0]->getConditions())->toBe(['MOD(ABS(E2),1)=0'])
            ->and($conditional[0]->getStyle()->getNumberFormat()->getFormatCode())->toBe('#,##0');
        foreach ($amounts as $index => $amount) {
            $cell = $sheet->getCell('E'.($index + 2));
            expect($cell->getDataType())->toBe('n')
                ->and(EmployeeSalaryTemplate::parseSalary($cell->getValue()))->toBe($amount);
        }
        $import = new EmployeeBulkEditImport;
        Excel::import($import, $path, null, ExcelFormat::XLSX);
        expect($import->parsed())->toHaveCount(count($amounts));
        foreach ($import->parsed() as $row) {
            expect($row['errors'])->toBe([])->and($row['changes'])->toBe([]);
        }
    } finally {
        unlink($path);
    }
});

it('parses readable salary amounts without rounding', function (mixed $amount, int $expected): void {
    $profile = EmployeeProfile::factory()->create(['basic_salary_centavos' => 1]);
    $import = new EmployeeBulkEditImport;
    $import->collection(collect([salaryTemplateRow($profile, $amount)]));
    expect($import->parsed()[0]['errors'])->toBe([])
        ->and($import->parsed()[0]['changes']['basic_salary_centavos']['to'])->toBe($expected);
})->with([
    ['59000', 5_900_000], ['59,000', 5_900_000], ['59,000.50', 5_900_050],
    ['0', 0], ['0.29', 29], ['0.5', 50], ['9,999,999,999.99', 999_999_999_999],
]);

it('rejects ambiguous or lossy salary inputs', function (mixed $amount): void {
    $profile = EmployeeProfile::factory()->create(['basic_salary_centavos' => 5_900_050]);
    $import = new EmployeeBulkEditImport;
    $import->collection(collect([salaryTemplateRow($profile, $amount)]));
    expect($import->parsed()[0]['errors'])->not->toBeEmpty()
        ->and($import->parsed()[0]['changes'])->toBe([])
        ->and($profile->fresh()->basic_salary_centavos)->toBe(5_900_050);
})->with(['59000.501', '5.9e4', '59,00', '59.000,50', '-10', 'PHP 59000', '=59000*2', '10000000000', str_repeat('9', 100)]);

it('rejects template metadata errors and mixed salary schemas', function (array $overrides): void {
    $profile = EmployeeProfile::factory()->create();
    $import = new EmployeeBulkEditImport;
    $import->collection(collect([salaryTemplateRow($profile, '59000', $overrides)]));
    expect($import->parsed()[0]['errors'])->not->toBeEmpty()
        ->and($import->parsed()[0]['changes'])->toBe([]);
})->with([
    [['currency' => 'AED']], [['currency' => null]], [['template_version' => '3']],
    [['template_version' => null]], [['organisation_id' => 999999]], [['basic_salary_centavos' => null]],
]);

it('retains legacy centavo units but rejects fractional or scientific legacy amounts', function (mixed $amount, bool $valid): void {
    $profile = EmployeeProfile::factory()->create(['basic_salary_centavos' => 0]);
    $import = new EmployeeBulkEditImport;
    $import->collection(collect([['lms_staff_id' => $profile->lms_staff_id, 'basic_salary_centavos' => $amount]]));
    expect($import->parsed()[0]['errors'] === [])->toBe($valid);
    if ($valid) {
        expect($import->parsed()[0]['changes']['basic_salary_centavos']['to'])->toBe(5_900_050);
    } else {
        expect($import->parsed()[0]['changes'])->toBe([]);
    }
})->with([[5900050, true], ['5900050', true], ['5900050.9', false], ['5.90005e6', false]]);

it('previews and confirms a major-unit CSV with exact stored salary', function (): void {
    $profile = EmployeeProfile::factory()->create(['basic_salary_centavos' => 0]);
    $user = User::factory()->create();
    $user->syncRoles(['super-admin']);
    $schoolId = Tenant::current()->getKey();
    $csv = "lms_staff_id,basic_salary,template_version,currency,organisation_id\n{$profile->lms_staff_id},\"59,000.50\",2,PHP,{$schoolId}\n";
    $this->actingAs($user)->post('/admin/employees/import/preview', [
        'file' => UploadedFile::fake()->createWithContent('salaries.csv', $csv),
    ])->assertSessionHasNoErrors();
    expect(session('employee_bulk_import.parsed')[0]['errors'])->toBe([]);
    $this->post('/admin/employees/import/confirm/'.session('employee_bulk_import.token'))
        ->assertSessionHasNoErrors()->assertRedirect('/employees');
    expect($profile->fresh()->basic_salary_centavos)->toBe(5_900_050);
});

it('does not apply an import preview created for another tenant', function (): void {
    $user = User::factory()->create();
    $user->syncRoles(['super-admin']);
    session([
        'employee_bulk_import.token' => 'another-school',
        'employee_bulk_import.school_id' => School::factory()->create()->getKey(),
        'employee_bulk_import.parsed' => [],
    ]);
    $this->actingAs($user)->post('/admin/employees/import/confirm/another-school')
        ->assertSessionHasErrors('token');
});
