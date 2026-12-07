<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\JournalEntry;
use App\Models\Pas\JournalEntryLine;
use App\Repositories\Contracts\AccountingTaxReportRepositoryInterface;
use App\Support\DayBoundary;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\LazyCollection;
use stdClass;

final class EloquentAccountingTaxReportRepository implements AccountingTaxReportRepositoryInterface
{
    public function paginate(int $schoolId, string $currency, CarbonImmutable $from, CarbonImmutable $to, int $perPage): LengthAwarePaginator
    {
        return $this->rows($schoolId, $currency, $from, $to)->paginate($perPage);
    }

    public function all(int $schoolId, string $currency, CarbonImmutable $from, CarbonImmutable $to): LazyCollection
    {
        return $this->rows($schoolId, $currency, $from, $to)->lazy(500);
    }

    public function totals(int $schoolId, string $currency, CarbonImmutable $from, CarbonImmutable $to): stdClass
    {
        return $this->base($schoolId, $currency, $from, $to)
            ->selectRaw('COUNT(DISTINCT entries.id) AS entry_count')
            ->selectRaw('COALESCE(SUM(CASE WHEN accounts.system_code = ? THEN pas_journal_entry_lines.credit_centavos - pas_journal_entry_lines.debit_centavos ELSE 0 END), 0) AS output_tax_centavos', [ChartOfAccount::SYSTEM_VAT_OUTPUT])
            ->selectRaw('COALESCE(SUM(CASE WHEN accounts.system_code = ? THEN pas_journal_entry_lines.debit_centavos - pas_journal_entry_lines.credit_centavos ELSE 0 END), 0) AS input_tax_centavos', [ChartOfAccount::SYSTEM_VAT_INPUT])
            ->firstOrFail();
    }

    private function rows(int $schoolId, string $currency, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return $this->base($schoolId, $currency, $from, $to)
            ->select([
                'pas_journal_entry_lines.id', 'pas_journal_entry_lines.journal_entry_id',
                'pas_journal_entry_lines.debit_centavos', 'pas_journal_entry_lines.credit_centavos',
                'pas_journal_entry_lines.description', 'entries.date', 'entries.entry_number',
                'entries.reference', 'entries.source_type', 'entries.reversal_of_entry_id',
                'accounts.code AS account_code', 'accounts.name AS account_name', 'accounts.system_code',
            ])
            ->orderBy('entries.date')->orderBy('entries.id')->orderBy('pas_journal_entry_lines.id');
    }

    private function base(int $schoolId, string $currency, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return JournalEntryLine::query()
            ->join('pas_journal_entries AS entries', 'entries.id', '=', 'pas_journal_entry_lines.journal_entry_id')
            ->join('pas_chart_of_accounts AS accounts', 'accounts.id', '=', 'pas_journal_entry_lines.account_id')
            ->where('pas_journal_entry_lines.school_id', $schoolId)
            ->where('entries.school_id', $schoolId)->where('accounts.school_id', $schoolId)
            ->where('pas_journal_entry_lines.currency', $currency)->where('entries.currency', $currency)
            ->where('entries.status', JournalEntry::STATUS_POSTED)
            ->where(fn ($query) => $query->whereNull('entries.source_type')->orWhere('entries.source_type', '!=', JournalEntry::SOURCE_OPENING_BALANCE))
            ->whereIn('accounts.system_code', [ChartOfAccount::SYSTEM_VAT_OUTPUT, ChartOfAccount::SYSTEM_VAT_INPUT])
            ->where('entries.date', '>=', DayBoundary::start($from))
            ->where('entries.date', '<=', DayBoundary::end($to))
            ->toBase();
    }
}
