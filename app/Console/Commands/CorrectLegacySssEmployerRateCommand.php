<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Payroll\CorrectLegacySssEmployerRate;
use App\Models\User;
use DomainException;
use Illuminate\Console\Command;

final class CorrectLegacySssEmployerRateCommand extends Command
{
    protected $signature = 'payroll:correct-sss-2025 {--apply : Apply the reviewed correction} {--actor= : Native platform administrator user ID} {--reason= : Explanation retained in the audit trail}';

    protected $description = 'Review or explicitly correct the original 2025 SSS employer rate seed from 9% to 10%';

    public function handle(CorrectLegacySssEmployerRate $action): int
    {
        $apply = (bool) $this->option('apply');
        $actor = $this->option('actor') !== null ? User::query()->find((int) $this->option('actor')) : null;
        try {
            $report = $action->execute($apply, $actor, $this->option('reason'));
        } catch (DomainException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->info($apply ? 'Correction applied. Regenerate the listed draft runs before approval or posting.' : 'Dry run only. No data changed.');
        $this->line('Matching original rate rows: '.implode(', ', $report['corrected_rate_ids']));
        $this->line('Skipped custom, corrected, superseded or voided rate rows: '.implode(', ', $report['skipped_rate_ids']));
        $this->table(['Run', 'Organisation', 'Status', 'Action'], array_map(static fn (array $run): array => [$run['id'], $run['school_id'], $run['status'], $run['disposition']], $report['affected_runs']));

        return self::SUCCESS;
    }
}
