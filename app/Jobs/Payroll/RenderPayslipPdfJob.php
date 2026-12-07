<?php

declare(strict_types=1);

namespace App\Jobs\Payroll;

use App\Actions\Payroll\BuildBulkPayslipsZipAction;
use App\Models\Pas\PayrollRun;
use App\Models\Pas\Payslip;
use App\Models\Pas\School;
use App\Services\Documents\PayslipDocument;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Multitenancy\Models\Tenant;
use Throwable;

/**
 * Renders one payslip's PDF and writes it to a per-run temp directory.
 * Dispatched in a batch by {@see BuildBulkPayslipsZipAction};
 * the batch's `then` callback assembles the directory into a zip.
 *
 * Each calculation/status revision and build UUID has its own directory.
 * A PDF and integrity manifest are published together under the run lock.
 */
final class RenderPayslipPdfJob implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly int $payrollRunId,
        public readonly int $payslipId,
        public readonly ?int $schoolId = null,
        public readonly ?string $calculationRevision = null,
        public readonly ?int $periodRevision = null,
        public readonly ?string $buildId = null,
        public readonly ?string $renderStatus = null,
    ) {}

    public function handle(): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $school = Tenant::current();
        // Old serialized jobs have no captured revision context. They must not
        // adopt the current run revision when retried after deployment.
        if (! $school instanceof School || ($this->schoolId ?? null) !== $school->id
            || ($this->periodRevision ?? null) === null || ($this->buildId ?? null) === null
            || ! Str::isUuid($this->buildId) || ($this->renderStatus ?? null) === null) {
            return;
        }

        DB::transaction(function () use ($school): void {
            School::query()->whereKey($school->id)->lockForUpdate()->firstOrFail();
            $run = PayrollRun::query()->where('school_id', $school->id)->whereKey($this->payrollRunId)->lockForUpdate()->first();
            if ($run === null || ! BuildBulkPayslipsZipAction::matchesRevision(
                $run, $this->calculationRevision ?? null, $this->periodRevision, $this->renderStatus,
            )) {
                return;
            }
            $payslip = $run->payslips()->whereKey($this->payslipId)->first();
            if ($payslip === null) {
                return;
            }

            $vm = self::buildViewModel($run, $payslip);
            $bytes = app(PayslipDocument::class)->bytes($run, $payslip);
            $base = BuildBulkPayslipsZipAction::tempDir($run, $this->buildId).'/'.$payslip->id;
            $filename = self::pdfFilename($vm['employee']['full_name'] ?? null, $vm['employee']['staff_no'] ?? null, $payslip->lms_staff_id);
            if (! Storage::put($base.'.pdf', $bytes) || ! Storage::put($base.'.json', json_encode([
                'filename' => $filename,
                'sha256' => hash('sha256', $bytes),
            ], JSON_THROW_ON_ERROR))) {
                throw new RuntimeException('The payslip PDF could not be saved.');
            }
        });
    }

    public function failed(?Throwable $exception): void
    {
        // The batch catch callback removes only this build's isolated directory.
        // No current ZIP pointer is cleared by a failed or superseded job.
    }

    /**
     * Build the per-payslip PDF filename: {slug-of-name}-{staff_number}.pdf.
     *
     * Zip entries take this basename verbatim (see
     * BuildBulkPayslipsZipAction::assembleZip). Falls back to stable, unique
     * tokens when the staff name or number is missing so two payslips can
     * never collide within a run's temp dir — the numeric lms_staff_id is
     * unique per payslip and backstops a missing staff number.
     */
    public static function pdfFilename(?string $fullName, int|string|null $staffNo, int $lmsStaffId): string
    {
        $nameSlug = Str::slug((string) $fullName) ?: 'employee';
        $staffNumber = Str::slug((string) $staffNo) ?: (string) $lmsStaffId;

        return sprintf('%s-%s.pdf', $nameSlug, $staffNumber);
    }

    /**
     * Share archived identity and figures with the controller and PDF renderer.
     *
     * @return array<string, mixed>
     */
    public static function buildViewModel(PayrollRun $run, Payslip $payslip): array
    {
        return app(PayslipDocument::class)->viewModel($run, $payslip);
    }
}
