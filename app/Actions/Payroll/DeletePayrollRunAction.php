<?php

declare(strict_types=1);

namespace App\Actions\Payroll;

use App\Models\Pas\AuditLog;
use App\Models\Pas\PayrollRun;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class DeletePayrollRunAction
{
    public function __construct(private readonly LockPayrollRunAction $lock) {}

    public function execute(PayrollRun $run, int $actorUserId): void
    {
        DB::transaction(function () use ($run, $actorUserId): void {
            $locked = $this->lock->execute($run);
            $this->lock->assertUnchanged($run, $locked);
            if (! $locked->isDeletable()) {
                throw new DomainException('Only draft or computed payroll can be deleted. Protected payroll must be retained.');
            }
            $zipPath = $locked->bulk_pdf_zip_path;
            AuditLog::query()->create([
                'school_id' => $locked->school_id, 'auditable_type' => PayrollRun::class, 'auditable_id' => $locked->id,
                'actor_id' => $actorUserId, 'action' => 'deletion_requested', 'before' => ['status' => $locked->status, 'calculation_revision' => $locked->calculation_revision],
                'after' => null, 'created_at' => now(),
            ]);
            $locked->delete();
            DB::afterCommit(static function () use ($zipPath, $locked): void {
                if ($zipPath !== null) {
                    Storage::delete($zipPath);
                }
                Storage::deleteDirectory('bulk-pdf-tmp/'.$locked->id);
            });
        });
    }
}
