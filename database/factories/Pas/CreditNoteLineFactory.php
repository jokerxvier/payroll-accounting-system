<?php

declare(strict_types=1);

namespace Database\Factories\Pas;

use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\CreditNote;
use App\Models\Pas\CreditNoteLine;
use App\Models\Pas\InvoiceLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CreditNoteLine> */
final class CreditNoteLineFactory extends Factory
{
    protected $model = CreditNoteLine::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['credit_note_id' => CreditNote::factory(), 'source_invoice_line_id' => InvoiceLine::factory(), 'line_number' => 1, 'description' => 'Tuition correction', 'account_id' => ChartOfAccount::factory(), 'tax_account_id' => null, 'net_centavos' => 100_000, 'tax_centavos' => 0, 'total_centavos' => 100_000, 'snapshot' => []];
    }

    public function forCreditNote(CreditNote $note): self
    {
        return $this->state(fn (): array => ['credit_note_id' => $note->id, 'school_id' => $note->school_id, 'currency' => $note->currency]);
    }
}
