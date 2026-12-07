<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Pas\CreditNote;
use App\Models\Pas\CreditNoteLine;
use DomainException;
use Illuminate\Support\Facades\DB;

final class CreditNoteLineWriter
{
    /** @param list<array<string, mixed>> $lines */
    public function replace(CreditNote $note, array $lines): void
    {
        if (DB::transactionLevel() === 0) {
            throw new DomainException('Credit lines must be replaced inside the draft transaction.');
        }
        if (! $note->isDraft()) {
            throw new DomainException('Only draft credit lines may be replaced.');
        }
        foreach ($note->lines()->get() as $line) {
            $line->delete();
        }
        foreach ($lines as $index => $line) {
            CreditNoteLine::create($line + ['school_id' => $note->school_id, 'currency' => $note->currency, 'credit_note_id' => $note->id, 'line_number' => $index + 1]);
        }
        $note->forceFill(['net_centavos' => array_sum(array_column($lines, 'net_centavos')), 'tax_centavos' => array_sum(array_column($lines, 'tax_centavos')), 'total_centavos' => array_sum(array_column($lines, 'total_centavos'))])->save();
    }
}
