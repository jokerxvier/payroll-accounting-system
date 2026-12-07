<?php

declare(strict_types=1);

use App\Actions\Payroll\BuildBulkPayslipsZipAction;
use App\Jobs\Payroll\RenderPayslipPdfJob;
use App\Models\Pas\PayrollRun;
use App\Models\Pas\Payslip;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    useLmsSqliteMirror();
    Schema::create('sm_staffs', function (Blueprint $table): void {
        $table->id();
        $table->string('full_name')->nullable();
        $table->string('staff_no')->nullable();
        $table->string('email')->nullable();
    });
});

function authBulkPdfsAs(string $role): User
{
    config([
        'payroll.employee_role_allowlist' => [1, 4, 5],
        'payroll.lms_role_to_payroll_role' => [],
    ]);

    $user = User::factory()->create();
    $user->syncRoles([$role]);

    return $user;
}

it('build endpoint dispatches one RenderPayslipPdfJob per payslip in a Bus batch', function () {
    Bus::fake();
    $user = authBulkPdfsAs('super-admin');
    $run = PayrollRun::factory()->computed()->create();
    Payslip::factory()->count(3)->for($run, 'payrollRun')->create();

    $this->actingAs($user)
        ->post('/admin/payroll-runs/'.$run->id.'/bulk-pdfs')
        ->assertRedirect('/admin/payroll-runs/'.$run->id)
        ->assertSessionHas('success');

    Bus::assertBatched(
        fn ($batch): bool => $batch->jobs->count() === 3
            && $batch->jobs->every(fn ($j): bool => $j instanceof RenderPayslipPdfJob),
    );
});

it('build endpoint short-circuits when the run has no payslips', function () {
    Bus::fake();
    $user = authBulkPdfsAs('super-admin');
    $run = PayrollRun::factory()->computed()->create();

    $this->actingAs($user)
        ->post('/admin/payroll-runs/'.$run->id.'/bulk-pdfs')
        ->assertRedirect('/admin/payroll-runs/'.$run->id);

    Bus::assertNothingBatched();
});

it('build endpoint is forbidden for auditor and employee', function (string $role) {
    Bus::fake();
    $user = authBulkPdfsAs($role);
    $run = PayrollRun::factory()->computed()->create();

    $this->actingAs($user)
        ->post('/admin/payroll-runs/'.$run->id.'/bulk-pdfs')
        ->assertForbidden();
})->with(['auditor', 'employee']);

it('download endpoint streams the assembled zip when the run has one', function () {
    Storage::fake();
    $user = authBulkPdfsAs('super-admin');
    $run = PayrollRun::factory()->computed()->create();

    // Pretend the action has already assembled a zip for this run.
    $path = BuildBulkPayslipsZipAction::artefactPath($run, (string) Str::uuid());
    Storage::put($path, 'PK\x03\x04 fake zip body');
    $run->forceFill([
        'bulk_pdf_zip_path' => $path,
        'bulk_pdf_built_at' => now(),
    ])->save();

    $response = $this->actingAs($user)
        ->get('/admin/payroll-runs/'.$run->id.'/bulk-pdfs');

    $response->assertOk();
    expect($response->headers->get('Content-Disposition'))
        ->toContain('attachment')
        ->toContain('.zip');
});

it('download endpoint returns 404 when no zip has been built', function () {
    $user = authBulkPdfsAs('super-admin');
    $run = PayrollRun::factory()->computed()->create();

    $this->actingAs($user)
        ->get('/admin/payroll-runs/'.$run->id.'/bulk-pdfs')
        ->assertNotFound();
});

it('download endpoint returns 404 when the run claims a zip path but the file is gone', function () {
    Storage::fake();
    $user = authBulkPdfsAs('super-admin');
    $run = PayrollRun::factory()->computed()->create([
        'bulk_pdf_zip_path' => 'phantom/path.zip',
        'bulk_pdf_built_at' => now(),
    ]);

    $this->actingAs($user)
        ->get('/admin/payroll-runs/'.$run->id.'/bulk-pdfs')
        ->assertNotFound();
});

it('download endpoint is forbidden for auditor and employee', function (string $role) {
    Storage::fake();
    $user = authBulkPdfsAs($role);
    $run = PayrollRun::factory()->computed()->create([
        'bulk_pdf_zip_path' => 'fake/path.zip',
    ]);

    $this->actingAs($user)
        ->get('/admin/payroll-runs/'.$run->id.'/bulk-pdfs')
        ->assertForbidden();
})->with(['auditor', 'employee']);

it('show payload includes has_bulk_pdf only for a current stored artefact', function () {
    Storage::fake();
    $user = authBulkPdfsAs('super-admin');
    $run = PayrollRun::factory()->computed()->create();

    $this->actingAs($user)
        ->get('/admin/payroll-runs/'.$run->id)
        ->assertInertia(
            fn ($page) => $page
                ->where('run.has_bulk_pdf', false),
        );

    $path = BuildBulkPayslipsZipAction::artefactPath($run, (string) Str::uuid());
    Storage::put($path, 'fake zip');
    $run->forceFill(['bulk_pdf_zip_path' => $path, 'bulk_pdf_built_at' => now()])->save();

    $this->actingAs($user)
        ->get('/admin/payroll-runs/'.$run->id)
        ->assertInertia(
            fn ($page) => $page
                ->where('run.has_bulk_pdf', true),
        );
});

it('action assembleZip stamps the run with the artefact path on success', function () {
    Storage::fake();
    $run = PayrollRun::factory()->computed()->create();

    $slips = Payslip::factory()->count(2)->for($run, 'payrollRun')->create();
    $build = (string) Str::uuid();
    $tempDir = BuildBulkPayslipsZipAction::tempDir($run, $build);
    foreach ($slips as $slip) {
        $bytes = '%PDF-1.4 fake '.$slip->id;
        Storage::put($tempDir.'/'.$slip->id.'.pdf', $bytes);
        Storage::put($tempDir.'/'.$slip->id.'.json', json_encode([
            'filename' => 'staff-'.$slip->id.'.pdf', 'sha256' => hash('sha256', $bytes),
        ], JSON_THROW_ON_ERROR));
    }

    BuildBulkPayslipsZipAction::assembleZip($run, $run->school_id, $run->calculation_revision,
        $run->pay_period_revision, $build, $run->status, $slips->modelKeys());

    $run->refresh();
    expect($run->bulk_pdf_zip_path)->toBe(BuildBulkPayslipsZipAction::artefactPath($run, $build))
        ->and($run->bulk_pdf_built_at)->not->toBeNull()
        ->and(Storage::exists($run->bulk_pdf_zip_path))->toBeTrue();

    expect(Storage::files($tempDir))->toBe([]);
});
