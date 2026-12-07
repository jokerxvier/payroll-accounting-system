<?php

declare(strict_types=1);

namespace Database\Factories\Pas;

use App\Models\Pas\CreditNote;
use App\Models\Pas\CreditNoteAllocation;
use App\Models\Pas\Invoice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CreditNoteAllocation> */
final class CreditNoteAllocationFactory extends Factory
{
    protected $model = CreditNoteAllocation::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['credit_note_id' => CreditNote::factory()->approved(), 'invoice_id' => Invoice::factory(), 'amount_centavos' => 100_000, 'allocation_date' => CarbonImmutable::today()];
    }

    public function forCreditNote(CreditNote $note): self
    {
        return $this->state(fn (): array => ['credit_note_id' => $note->id, 'school_id' => $note->school_id, 'currency' => $note->currency]);
    }
}
