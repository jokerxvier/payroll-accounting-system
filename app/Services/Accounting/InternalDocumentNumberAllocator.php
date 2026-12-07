<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Pas\ContactStatement;
use App\Models\Pas\CreditNote;
use App\Models\Pas\InternalNumberCounter;
use App\Models\Pas\InternalNumberSeries;
use App\Models\Pas\Invoice;
use App\Models\Pas\PaymentAcknowledgement;
use App\Models\Pas\School;
use App\Services\OrganisationCurrency;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

final class InternalDocumentNumberAllocator
{
    public const DEFAULTS = ['sales' => 'INV', 'purchase' => 'BILL', 'credit_note' => 'CN', 'payment_acknowledgement' => 'PA', 'contact_statement' => 'SOA'];

    public function allocate(string $type, CarbonImmutable $issueDate): string
    {
        if (DB::transactionLevel() === 0) {
            throw new DomainException('Document references must be allocated inside the document transaction.');
        }
        $school = School::current() ?? throw new DomainException('Select an organisation before allocating a reference.');
        OrganisationCurrency::lock($school->id);
        $series = $this->series($type, $school->id);
        $year = $series->reset_annually ? $issueDate->year : 0;
        $counter = InternalNumberCounter::query()
            ->where('school_id', $school->id)->where('series_id', $series->id)->where('year', $year)
            ->lockForUpdate()->first();
        if ($counter === null) {
            $counter = InternalNumberCounter::create([
                'school_id' => $school->id, 'series_id' => $series->id, 'year' => $year,
                'next_number' => $this->nextUnused($series, $year),
            ]);
        }
        $next = max($counter->next_number, $this->nextUnused($series, $year));
        if ($next > 999999999999) {
            throw new DomainException('This document reference sequence is exhausted.');
        }
        $number = $this->format($series, $year, $next);
        $counter->forceFill(['next_number' => $next + 1])->save();

        return $number;
    }

    public function series(string $type, int $schoolId): InternalNumberSeries
    {
        if (! array_key_exists($type, self::DEFAULTS)) {
            throw new DomainException('Unknown document reference type.');
        }

        if (DB::transactionLevel() === 0 || School::current()?->id !== $schoolId) {
            throw new DomainException('Document series changes require an organisation transaction.');
        }
        OrganisationCurrency::lock($schoolId);
        $series = InternalNumberSeries::query()->where('school_id', $schoolId)->where('type', $type)->lockForUpdate()->first();

        return $series ?? InternalNumberSeries::create([
            'school_id' => $schoolId, 'type' => $type,
            'prefix' => self::DEFAULTS[$type], 'padding' => 5, 'reset_annually' => true,
        ]);
    }

    public function nextUnused(InternalNumberSeries $series, int $year): int
    {
        $prefix = $series->prefix.($series->reset_annually ? '-'.$year : '').'-';
        $query = match ($series->type) {
            'credit_note' => CreditNote::query()->where('school_id', $series->school_id),
            'payment_acknowledgement' => PaymentAcknowledgement::query()->where('school_id', $series->school_id),
            'contact_statement' => ContactStatement::query()->where('school_id', $series->school_id),
            default => Invoice::query()->where('school_id', $series->school_id)->where('type', $series->type),
        };
        if (DB::transactionLevel() > 0) {
            $query->lockForUpdate();
        }
        $highest = 0;
        foreach ($query->where('number', 'like', $prefix.'%')->pluck('number') as $number) {
            if (preg_match('/^'.preg_quote($prefix, '/').'(\d+)$/D', (string) $number, $matches)) {
                $digits = ltrim($matches[1], '0');
                $highest = max($highest, strlen($digits) > 12 ? 1000000000000 : (int) $digits);
            }
        }

        return $highest + 1;
    }

    private function format(InternalNumberSeries $series, int $year, int $next): string
    {
        return $series->prefix.($series->reset_annually ? '-'.$year : '').'-'.str_pad((string) $next, $series->padding, '0', STR_PAD_LEFT);
    }
}
