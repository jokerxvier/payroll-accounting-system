<?php

declare(strict_types=1);

namespace App\Events\Accounting;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final class CreditNoteChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly int $creditNoteId, public readonly int $schoolId, public readonly string $operation) {}
}
