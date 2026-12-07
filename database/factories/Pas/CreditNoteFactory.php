<?php

declare(strict_types=1);

namespace Database\Factories\Pas;

use App\Models\Pas\ChartOfAccount;
use App\Models\Pas\CreditNote;
use App\Models\Pas\Invoice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CreditNote> */
final class CreditNoteFactory extends Factory
{
    protected $model = CreditNote::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['source_invoice_id' => Invoice::factory(), 'contact_id' => fn (array $attributes): int => Invoice::query()->findOrFail((int) $attributes['source_invoice_id'])->contact_id, 'receivable_account_id' => ChartOfAccount::factory(), 'number' => 'CN-'.fake()->unique()->numerify('########'), 'issue_date' => CarbonImmutable::today(), 'reason' => 'Correction of the original charge', 'status' => CreditNote::STATUS_DRAFT, 'revision' => 1, 'net_centavos' => 100_000, 'tax_centavos' => 0, 'total_centavos' => 100_000];
    }

    public function forInvoice(Invoice $invoice): self
    {
        return $this->state(fn (): array => ['source_invoice_id' => $invoice->id, 'contact_id' => $invoice->contact_id, 'school_id' => $invoice->school_id, 'currency' => $invoice->currency]);
    }

    public function approved(): self
    {
        return $this->state(fn (): array => ['status' => CreditNote::STATUS_APPROVED, 'approved_at' => CarbonImmutable::now()]);
    }

    public function voided(): self
    {
        return $this->approved()->state(fn (): array => ['status' => CreditNote::STATUS_VOIDED, 'voided_at' => CarbonImmutable::now(), 'void_date' => CarbonImmutable::today(), 'void_reason' => 'Cancelled for correction']);
    }
}
