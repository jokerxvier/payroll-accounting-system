<?php

declare(strict_types=1);

namespace App\Actions\Payroll;

use App\Jobs\Payroll\RenderPayslipPdfJob;
use App\Models\Pas\PayrollRun;
use App\Models\Pas\School;
use App\Services\Documents\PayslipDocument;
use DomainException;
use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Multitenancy\Models\Tenant;
use Throwable;
use ZipArchive;

/** Each build owns its files; only a complete, current revision may be published. */
final class BuildBulkPayslipsZipAction
{
    public function execute(PayrollRun $run): void
    {
        $school = Tenant::current();
        if (! $school instanceof School || (int) $run->getAttribute('school_id') !== $school->id) {
            throw new DomainException('This payroll run does not belong to the current organisation.');
        }

        /** @var array{PayrollRun, list<int>} $context */
        $context = DB::transaction(function () use ($run, $school): array {
            School::query()->whereKey($school->id)->lockForUpdate()->firstOrFail();
            $current = PayrollRun::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();
            app(PayslipDocument::class)->assertRenderable($current);

            return [$current, array_map('intval', $current->payslips()->orderBy('id')->pluck('id')->all())];
        });
        [$run, $payslipIds] = $context;
        if ($payslipIds === []) {
            return;
        }

        $schoolId = $school->id;
        $calculationRevision = $run->calculation_revision;
        $periodRevision = $run->pay_period_revision;
        $renderStatus = $run->status;
        $buildId = (string) Str::uuid();
        $tempDir = self::tempDir($run, $buildId);

        $jobs = array_map(
            static fn (int $id): RenderPayslipPdfJob => new RenderPayslipPdfJob(
                payrollRunId: $run->id,
                payslipId: $id,
                schoolId: $schoolId,
                calculationRevision: $calculationRevision,
                periodRevision: $periodRevision,
                buildId: $buildId,
                renderStatus: $renderStatus,
            ),
            $payslipIds,
        );

        Bus::batch($jobs)
            ->name(sprintf('payroll-run-%d-bulk-pdfs-%s', $run->id, $buildId))
            ->then(static function (Batch $batch) use ($run, $schoolId, $calculationRevision, $periodRevision, $buildId, $renderStatus, $payslipIds): void {
                self::assembleZip($run, $schoolId, $calculationRevision, $periodRevision, $buildId, $renderStatus, $payslipIds);
            })
            ->catch(static function (Batch $batch, Throwable $e) use ($tempDir): void {
                Storage::deleteDirectory($tempDir);
            })
            ->dispatch();
    }

    /**
     * Optional context exists only to safely discard callbacks queued before
     * revision protection was deployed. Captured null is a real legacy revision.
     *
     * @param  list<int>  $payslipIds
     */
    public static function assembleZip(
        PayrollRun $run,
        ?int $schoolId = null,
        ?string $calculationRevision = null,
        ?int $periodRevision = null,
        ?string $buildId = null,
        ?string $renderStatus = null,
        array $payslipIds = [],
    ): void {
        $school = Tenant::current();
        if (! $school instanceof School || $schoolId !== $school->id || $periodRevision === null
            || $buildId === null || ! Str::isUuid($buildId) || $renderStatus === null || $payslipIds === []) {
            return;
        }

        DB::transaction(function () use ($run, $schoolId, $calculationRevision, $periodRevision, $buildId, $renderStatus, $payslipIds): void {
            School::query()->whereKey($schoolId)->lockForUpdate()->firstOrFail();
            $current = PayrollRun::query()->where('school_id', $schoolId)->whereKey($run->id)->lockForUpdate()->first();
            if ($current === null || ! self::matchesRevision($current, $calculationRevision, $periodRevision, $renderStatus)) {
                return;
            }
            $currentIds = array_map('intval', $current->payslips()->orderBy('id')->pluck('id')->all());
            sort($payslipIds);
            if ($currentIds !== $payslipIds) {
                return;
            }

            $tempDir = self::tempDir($current, $buildId);
            $documents = [];
            foreach ($payslipIds as $id) {
                $manifest = Storage::get($tempDir.'/'.$id.'.json');
                if ($manifest === null || ! Storage::exists($tempDir.'/'.$id.'.pdf')) {
                    return;
                }
                $data = json_decode($manifest, true, flags: JSON_THROW_ON_ERROR);
                if (! is_array($data) || ! is_string($data['filename'] ?? null)
                    || ! is_string($data['sha256'] ?? null)) {
                    return;
                }
                $name = basename($data['filename']);
                while (isset($documents[$name])) {
                    $name = $id.'-'.$name;
                }
                $documents[$name] = ['path' => $tempDir.'/'.$id.'.pdf', 'sha256' => $data['sha256']];
            }

            $zipRelative = self::artefactPath($current, $buildId);
            Storage::makeDirectory(dirname($zipRelative));
            $zip = new ZipArchive;
            if ($zip->open((string) Storage::path($zipRelative), ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('The payslip ZIP could not be created.');
            }
            foreach ($documents as $name => $document) {
                $bytes = Storage::get($document['path']);
                if ($bytes === null || ! hash_equals($document['sha256'], hash('sha256', $bytes))
                    || ! $zip->addFromString($name, $bytes)) {
                    $zip->close();
                    Storage::delete($zipRelative);
                    throw new RuntimeException('A payslip could not be added to the ZIP.');
                }
            }
            if (! $zip->close()) {
                Storage::delete($zipRelative);
                throw new RuntimeException('The payslip ZIP could not be completed.');
            }

            $current->forceFill(['bulk_pdf_zip_path' => $zipRelative, 'bulk_pdf_built_at' => now()])->save();
            Storage::deleteDirectory($tempDir);
        });
    }

    public static function matchesRevision(PayrollRun $run, ?string $calculationRevision, int $periodRevision, string $renderStatus): bool
    {
        return $run->calculation_revision === $calculationRevision
            && $run->pay_period_revision === $periodRevision
            && $run->status === $renderStatus
            && app(PayslipDocument::class)->canRender($run);
    }

    public static function hasDownloadableZip(PayrollRun $run): bool
    {
        if (! app(PayslipDocument::class)->canRender($run) || $run->bulk_pdf_zip_path === null) {
            return false;
        }

        $prefix = sprintf('payroll-runs/%d/%s/', $run->id, self::revisionKey($run));
        $legacyFinal = in_array($run->status, [PayrollRun::STATUS_POSTED, PayrollRun::STATUS_VOIDED], true)
            && $run->bulk_pdf_zip_path === sprintf('payroll-runs/%d/payslips.zip', $run->id);

        return (str_starts_with($run->bulk_pdf_zip_path, $prefix) || $legacyFinal)
            && Storage::exists($run->bulk_pdf_zip_path);
    }

    public static function tempDir(PayrollRun $run, ?string $buildId = null): string
    {
        return sprintf('bulk-pdf-tmp/%d/%s/%s', $run->id, self::revisionKey($run), $buildId ?? 'legacy');
    }

    public static function artefactPath(PayrollRun $run, ?string $buildId = null): string
    {
        return sprintf('payroll-runs/%d/%s/%s.zip', $run->id, self::revisionKey($run), $buildId ?? 'legacy');
    }

    private static function revisionKey(PayrollRun $run): string
    {
        return hash('sha256', json_encode([$run->calculation_revision, $run->pay_period_revision, $run->status], JSON_THROW_ON_ERROR));
    }
}
