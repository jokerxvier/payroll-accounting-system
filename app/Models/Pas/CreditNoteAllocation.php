<?php

declare(strict_types=1);

namespace App\Models\Pas;

use App\Concerns\Auditable;
use App\Concerns\BelongsToTenant;
use App\Concerns\HasCurrency;
use Carbon\CarbonImmutable;
use Database\Factories\Pas\CreditNoteAllocationFactory;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $school_id
 * @property string $currency
 * @property int $credit_note_id
 * @property int $invoice_id
 * @property int $amount_centavos
 * @property CarbonImmutable $allocation_date
 * @property ?CarbonImmutable $reversal_date
 * @property ?int $created_by
 * @property ?int $reversed_by
 * @property ?string $reversal_reason
 * @property ?CarbonImmutable $reversed_at
 */
final class CreditNoteAllocation extends Model
{
    use Auditable;
    use BelongsToTenant;
    use HasCurrency;

    /** @use HasFactory<CreditNoteAllocationFactory> */
    use HasFactory;

    protected $table = 'pas_credit_note_allocations';

    /** @var list<string> */
    protected $fillable = ['school_id', 'currency', 'credit_note_id', 'invoice_id', 'amount_centavos', 'allocation_date', 'created_by', 'reversal_date', 'reversed_by', 'reversal_reason', 'reversed_at'];

    protected static function booted(): void
    {
        self::updating(function (self $allocation): void {
            if (self::query()->whereKey($allocation->id)->lockForUpdate()->value('reversal_date') !== null || $allocation->reversal_date === null || array_diff(array_keys($allocation->getDirty()), ['reversal_date', 'reversed_by', 'reversal_reason', 'reversed_at', 'updated_at']) !== []) {
                throw new DomainException('Credit allocations are immutable; record a dated reversal.');
            }
        });
        self::deleting(fn () => throw new DomainException('Credit allocation history cannot be deleted.'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['school_id' => 'integer', 'credit_note_id' => 'integer', 'invoice_id' => 'integer', 'amount_centavos' => 'integer', 'created_by' => 'integer', 'reversed_by' => 'integer', 'allocation_date' => 'immutable_date', 'reversal_date' => 'immutable_date', 'reversed_at' => 'immutable_datetime'];
    }

    protected static function newFactory(): CreditNoteAllocationFactory
    {
        return CreditNoteAllocationFactory::new();
    }

    /** @return BelongsTo<CreditNote, $this> */
    public function creditNote(): BelongsTo
    {
        return $this->belongsTo(CreditNote::class);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
