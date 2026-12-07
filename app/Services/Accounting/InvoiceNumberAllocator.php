<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Existing callers retain draft-time allocation through the shared internal series. */
final class InvoiceNumberAllocator
{
    public function __construct(private readonly InternalDocumentNumberAllocator $numbers) {}

    public function allocate(string $type, CarbonImmutable $issueDate): string
    {
        return $this->numbers->allocate($type, $issueDate);
    }

    public function allocateInOwnTransaction(string $type, CarbonImmutable $issueDate): string
    {
        return DB::transaction(fn (): string => $this->allocate($type, $issueDate));
    }
}
