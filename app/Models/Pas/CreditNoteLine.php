<?php

declare(strict_types=1);

namespace App\Models\Pas;

use App\Concerns\Auditable;
use App\Concerns\BelongsToTenant;
use App\Concerns\HasCurrency;
use Database\Factories\Pas\CreditNoteLineFactory;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $school_id
 * @property string $currency
 * @property int $credit_note_id
 * @property int $source_invoice_line_id
 * @property int $line_number
 * @property string $description
 * @property int $account_id
 * @property ?int $tax_account_id
 * @property int $net_centavos
 * @property int $tax_centavos
 * @property int $total_centavos
 * @property array<string, mixed> $snapshot
 */
final class CreditNoteLine extends Model
{
    use Auditable;
    use BelongsToTenant;
    use HasCurrency;

    /** @use HasFactory<CreditNoteLineFactory> */
    use HasFactory;

    protected $table = 'pas_credit_note_lines';

    /** @var list<string> */
    protected $fillable = ['school_id', 'currency', 'credit_note_id', 'source_invoice_line_id', 'line_number', 'description', 'account_id', 'tax_account_id', 'net_centavos', 'tax_centavos', 'total_centavos', 'snapshot'];

    protected static function booted(): void
    {
        $guard = function (self $line): void {
            $originalNoteId = $line->exists ? self::query()->whereKey($line->id)->lockForUpdate()->value('credit_note_id') : $line->credit_note_id;
            if (! $line->creditNote()->lockForUpdate()->firstOrFail()->isDraft() || CreditNote::query()->whereKey($originalNoteId)->lockForUpdate()->value('status') !== CreditNote::STATUS_DRAFT) {
                throw new DomainException('Issued credit-note lines cannot be changed.');
            }
        };
        self::saving($guard);
        self::deleting($guard);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['school_id' => 'integer', 'credit_note_id' => 'integer', 'source_invoice_line_id' => 'integer', 'line_number' => 'integer', 'account_id' => 'integer', 'tax_account_id' => 'integer', 'net_centavos' => 'integer', 'tax_centavos' => 'integer', 'total_centavos' => 'integer', 'snapshot' => 'array'];
    }

    protected static function newFactory(): CreditNoteLineFactory
    {
        return CreditNoteLineFactory::new();
    }

    /** @return BelongsTo<CreditNote, $this> */
    public function creditNote(): BelongsTo
    {
        return $this->belongsTo(CreditNote::class);
    }

    /** @return BelongsTo<InvoiceLine, $this> */
    public function sourceInvoiceLine(): BelongsTo
    {
        return $this->belongsTo(InvoiceLine::class, 'source_invoice_line_id');
    }

    /** @return BelongsTo<ChartOfAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_id');
    }

    /** @return BelongsTo<ChartOfAccount, $this> */
    public function taxAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'tax_account_id');
    }
}
