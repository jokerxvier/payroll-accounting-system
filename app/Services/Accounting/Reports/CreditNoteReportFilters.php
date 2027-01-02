<?php

declare(strict_types=1);

namespace App\Services\Accounting\Reports;

use App\Models\Pas\Contact;
use App\Models\Pas\CreditNote;
use App\Support\DayBoundary;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * How the credit note report is narrowed, read from a query string once.
 *
 * The page and its exports both build one of these, so a filter cannot be
 * understood one way on screen and another way in the file.
 */
final readonly class CreditNoteReportFilters
{
    /** What a reader calls each status. An approved credit note is an issued one. */
    public const STATUS_LABELS = [
        CreditNote::STATUS_APPROVED => 'Issued',
        CreditNote::STATUS_DRAFT => 'Draft',
        CreditNote::STATUS_VOIDED => 'Voided',
    ];

    public function __construct(
        public ?CarbonImmutable $from = null,
        public ?CarbonImmutable $to = null,
        public ?Contact $customer = null,
        public ?string $status = null,
    ) {}

    /**
     * An unreadable value declines to narrow the report rather than erroring.
     *
     * The customer is looked up through the tenant scope, so another school's
     * contact id reads as no customer at all.
     */
    public static function fromRequest(Request $request): self
    {
        $status = $request->query('status');
        $contactId = $request->query('contact_id');

        return new self(
            from: DayBoundary::parse($request->query('from')),
            to: DayBoundary::parse($request->query('to')),
            customer: is_string($contactId) && ctype_digit($contactId) ? Contact::query()->find((int) $contactId) : null,
            status: is_string($status) && isset(self::STATUS_LABELS[$status]) ? $status : null,
        );
    }

    /** @return array{from: ?string, to: ?string, contact_id: ?int, status: ?string} */
    public function toArray(): array
    {
        return [
            'from' => $this->from?->toDateString(),
            'to' => $this->to?->toDateString(),
            'contact_id' => $this->customer?->id,
            'status' => $this->status,
        ];
    }

    public function periodLabel(): string
    {
        $from = $this->from?->toDateString();
        $to = $this->to?->toDateString();

        return match (true) {
            $from !== null && $to !== null => $from.' to '.$to,
            $from !== null => 'From '.$from,
            $to !== null => 'Up to '.$to,
            default => 'All dates',
        };
    }

    public function filterLabel(): string
    {
        return sprintf(
            'Customer: %s | Status: %s',
            $this->customer->name ?? 'All',
            $this->status !== null ? self::STATUS_LABELS[$this->status] : 'All',
        );
    }

    public function filename(string $extension): string
    {
        return sprintf('credit-notes_%s.%s', str_replace(' ', '-', strtolower($this->periodLabel())), $extension);
    }
}
