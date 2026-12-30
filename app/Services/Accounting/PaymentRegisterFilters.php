<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Pas\Payment;
use App\Support\DayBoundary;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * How the payment register is narrowed, read from a query string once.
 *
 * The list and its exports both build one of these, so a filter cannot be
 * understood one way on screen and another way in the file.
 */
final readonly class PaymentRegisterFilters
{
    public function __construct(
        public string $type = Payment::TYPE_RECEIPT,
        public ?string $status = null,
        public string $search = '',
        public ?CarbonImmutable $from = null,
        public ?CarbonImmutable $to = null,
    ) {}

    /** An unreadable value declines to narrow the list rather than erroring. */
    public static function fromRequest(Request $request): self
    {
        $type = $request->query('type');
        $status = $request->query('status');
        $search = $request->query('search');

        return new self(
            type: is_string($type) && in_array($type, Payment::TYPES, true) ? $type : Payment::TYPE_RECEIPT,
            status: is_string($status) && in_array($status, Payment::STATUSES, true) ? $status : null,
            search: is_string($search) ? trim($search) : '',
            from: DayBoundary::parse($request->query('from')),
            to: DayBoundary::parse($request->query('to')),
        );
    }

    public function isReceipts(): bool
    {
        return $this->type === Payment::TYPE_RECEIPT;
    }

    /** @return array{type: string, search: ?string, status: ?string, from: ?string, to: ?string} */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'search' => $this->search !== '' ? $this->search : null,
            'status' => $this->status,
            'from' => $this->from?->toDateString(),
            'to' => $this->to?->toDateString(),
        ];
    }

    public function title(): string
    {
        return $this->isReceipts() ? 'Receipts' : 'Payments out';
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

    /** What else narrowed the list, or that nothing did. */
    public function filterLabel(): string
    {
        $parts = [
            'Status: '.($this->status !== null ? ucfirst($this->status) : 'All'),
            ...($this->search !== '' ? ['Search: "'.$this->search.'"'] : []),
        ];

        return implode(' | ', $parts);
    }

    public function filename(string $extension): string
    {
        $period = str_replace(' ', '-', strtolower($this->periodLabel()));

        return sprintf('%s_%s.%s', $this->isReceipts() ? 'receipts' : 'payments-out', $period, $extension);
    }
}
