<?php

declare(strict_types=1);

use App\Actions\Payroll\BuildBulkPayslipsZipAction;
use App\Jobs\Payroll\RenderPayslipPdfJob;
use App\Models\Pas\PayrollRun;
use App\Models\Pas\Payslip;
use App\Models\Pas\School;
use App\Services\Documents\PayslipDocument;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Multitenancy\Models\Tenant;

beforeEach(function (): void {
    useLmsSqliteMirror();
    Schema::create('sm_staffs', function (Blueprint $table): void {
        $table->id();
        $table->string('full_name')->nullable();
        $table->string('staff_no')->nullable();
        $table->string('email')->nullable();
    });
    Storage::fake();
});

/** @return array{PayrollRun, Payslip} */
function currentDocumentRun(?string $revision = null): array
{
    $run = PayrollRun::factory()->computed()->create(['calculation_revision' => $revision]);
    $slip = Payslip::factory()->for($run, 'payrollRun')->create();

    return [$run->refresh(), $slip];
}

function documentJob(PayrollRun $run, Payslip $slip, string $buildId): RenderPayslipPdfJob
{
    return new RenderPayslipPdfJob($run->id, $slip->id, $run->school_id, $run->calculation_revision,
        $run->pay_period_revision, $buildId, $run->status);
}

/** @param list<int> $ids */
function publishDocumentBuild(PayrollRun $run, string $buildId, array $ids): void
{
    BuildBulkPayslipsZipAction::assembleZip($run, $run->school_id, $run->calculation_revision,
        $run->pay_period_revision, $buildId, $run->status, $ids);
}

it('renders the calculation period snapshot instead of the current label and dates', function (): void {
    [$run, $slip] = currentDocumentRun();
    $snapshot = ['code' => 'SNAPSHOT', 'start_date' => '2026-07-01', 'end_date' => '2026-07-31', 'cutoff_date' => '2026-08-01'];
    $run->forceFill(['policy_snapshot' => ['period' => $snapshot]])->save();
    $view = app(PayslipDocument::class)->viewModel($run, $slip);
    expect($view['run']['pay_period'])->toBe($snapshot)
        ->and(app(PayslipDocument::class)->bytes($run, $slip))->toStartWith('%PDF');
});

it('uses live period dates only for a valid legacy calculation without a snapshot', function (): void {
    [$run, $slip] = currentDocumentRun();
    expect(app(PayslipDocument::class)->viewModel($run, $slip)['run']['pay_period']['start_date'])
        ->toBe($run->payPeriod->start_date->toDateString());
});

it('blocks draft failed and computing outputs', function (string $status, ?string $error): void {
    [$run, $slip] = currentDocumentRun();
    $run->forceFill(['status' => $status, 'calculation_error' => $error])->save();
    $service = app(PayslipDocument::class);
    expect($service->canRender($run))->toBeFalse()
        ->and(fn () => $service->bytes($run, $slip))->toThrow(DomainException::class)
        ->and(fn () => app(BuildBulkPayslipsZipAction::class)->execute($run))->toThrow(DomainException::class);
})->with([
    'draft' => [PayrollRun::STATUS_DRAFT, null],
    'computing' => [PayrollRun::STATUS_COMPUTING, null],
    'failed' => [PayrollRun::STATUS_COMPUTED, 'Calculation failed'],
]);

it('rejects a stale bound run even if the caller loaded it before the date edit', function (): void {
    [$run, $slip] = currentDocumentRun();
    $run->payPeriod->forceFill(['revision' => $run->pay_period_revision + 1])->save();
    expect(fn () => app(PayslipDocument::class)->viewModel($run, $slip))->toThrow(DomainException::class)
        ->and(fn () => app(PayslipDocument::class)->bytes($run, $slip))->toThrow(DomainException::class);
});

it('keeps posted original bytes even if current period metadata later differs', function (): void {
    [$run, $slip] = currentDocumentRun();
    $run->forceFill(['status' => PayrollRun::STATUS_POSTED])->save();
    $service = app(PayslipDocument::class);
    $service->captureRun($run);
    $original = $service->bytes($run, $slip);
    $run->payPeriod->forceFill(['code' => 'Changed later', 'revision' => 2])->save();
    expect($service->bytes($run, $slip))->toBe($original);
});

it('builds a complete ZIP for an explicitly captured legacy null revision', function (): void {
    [$run, $slip] = currentDocumentRun();
    $build = (string) Str::uuid();
    documentJob($run, $slip, $build)->handle();
    publishDocumentBuild($run, $build, [$slip->id]);
    expect(BuildBulkPayslipsZipAction::hasDownloadableZip($run->refresh()))->toBeTrue();
    $zip = new ZipArchive;
    $zip->open(Storage::path($run->bulk_pdf_zip_path));
    expect($zip->numFiles)->toBe(1)->and($zip->getFromIndex(0))->toStartWith('%PDF');
    $zip->close();
});

it('never upgrades captured null to a new retry revision', function (): void {
    [$run, $slip] = currentDocumentRun();
    $build = (string) Str::uuid();
    $oldJob = documentJob($run, $slip, $build);
    $run->newQuery()->whereKey($run->id)->update(['calculation_revision' => (string) Str::uuid()]);
    $oldJob->handle();
    publishDocumentBuild($run, $build, [$slip->id]);
    expect($run->fresh()->bulk_pdf_zip_path)->toBeNull()->and(Storage::allFiles())->toBe([]);
});

it('discards old queued payloads which have no captured revision fields', function (): void {
    [$run, $slip] = currentDocumentRun();
    $oldPayload = (new ReflectionClass(RenderPayslipPdfJob::class))->newInstanceWithoutConstructor();
    $oldPayload->__unserialize(['payrollRunId' => $run->id, 'payslipId' => $slip->id]);
    $oldPayload->handle();
    BuildBulkPayslipsZipAction::assembleZip($run);
    expect(Storage::allFiles())->toBe([])->and($run->fresh()->bulk_pdf_zip_path)->toBeNull();
});

it('cannot publish a partially rendered batch after a period edit', function (): void {
    [$run, $slip] = currentDocumentRun((string) Str::uuid());
    $second = Payslip::factory()->for($run, 'payrollRun')->create();
    $build = (string) Str::uuid();
    documentJob($run, $slip, $build)->handle();
    $secondJob = documentJob($run, $second, $build);
    $run->payPeriod->forceFill(['revision' => 2])->save();
    $secondJob->handle();
    publishDocumentBuild($run, $build, [$slip->id, $second->id]);
    expect($run->fresh()->bulk_pdf_zip_path)->toBeNull()
        ->and(Storage::exists(BuildBulkPayslipsZipAction::tempDir($run, $build).'/'.$second->id.'.pdf'))->toBeFalse();
});

it('does not mix parallel builds or publish a missing payslip', function (): void {
    [$run, $slip] = currentDocumentRun((string) Str::uuid());
    $second = Payslip::factory()->for($run, 'payrollRun')->create();
    $firstBuild = (string) Str::uuid();
    $secondBuild = (string) Str::uuid();
    documentJob($run, $slip, $firstBuild)->handle();
    documentJob($run, $second, $secondBuild)->handle();
    publishDocumentBuild($run, $firstBuild, [$slip->id, $second->id]);
    expect($run->fresh()->bulk_pdf_zip_path)->toBeNull();
    documentJob($run, $second, $firstBuild)->handle();
    publishDocumentBuild($run, $firstBuild, [$slip->id, $second->id]);
    expect($run->fresh()->bulk_pdf_zip_path)->toBe(BuildBulkPayslipsZipAction::artefactPath($run, $firstBuild))
        ->and(Storage::exists(BuildBulkPayslipsZipAction::tempDir($run, $secondBuild).'/'.$second->id.'.pdf'))->toBeTrue();
});

it('refuses cross tenant jobs and finalizers even with loaded records', function (): void {
    [$run, $slip] = currentDocumentRun();
    $build = (string) Str::uuid();
    $job = documentJob($run, $slip, $build);
    School::factory()->create()->makeCurrent();
    $job->handle();
    publishDocumentBuild($run, $build, [$slip->id]);
    expect(Storage::allFiles())->toBe([])
        ->and(fn () => app(BuildBulkPayslipsZipAction::class)->execute($run))->toThrow(DomainException::class);
    Tenant::forgetCurrent();
    $job->handle();
    expect(Storage::allFiles())->toBe([]);
});

it('does not offer a draft ZIP after a revision or posting transition', function (): void {
    [$run, $slip] = currentDocumentRun();
    $build = (string) Str::uuid();
    documentJob($run, $slip, $build)->handle();
    publishDocumentBuild($run, $build, [$slip->id]);
    $run->refresh()->forceFill(['status' => PayrollRun::STATUS_POSTED])->save();
    expect(BuildBulkPayslipsZipAction::hasDownloadableZip($run))->toBeFalse();
});
