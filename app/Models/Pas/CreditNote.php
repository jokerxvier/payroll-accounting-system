<?php

declare(strict_types=1);

namespace App\Models\Pas;

use App\Concerns\Auditable;
use App\Concerns\BelongsToTenant;
use App\Concerns\HasCurrency;
use App\Models\User;
use App\ValueObjects\Money;
use Carbon\CarbonImmutable;
use Database\Factories\Pas\CreditNoteFactory;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $school_id
 * @property int $source_invoice_id
 * @property int $contact_id
 * @property string $number
 * @property CarbonImmutable $issue_date
 * @property string $reason
 * @property string $currency
 * @property string $currency_display
 * @property string $status
 * @property int $revision
 * @property int $net_centavos
 * @property int $tax_centavos
 * @property int $total_centavos
 * @property int $receivable_account_id
 * @property ?int $journal_entry_id
 * @property ?int $created_by
 * @property ?int $approved_by
 * @property ?CarbonImmutable $approved_at
 * @property ?int $voided_by
 * @property ?CarbonImmutable $voided_at
 * @property ?CarbonImmutable $void_date
 * @property ?string $void_reason
 * @property ?int $replaces_credit_note_id
 * @property ?string $reissue_reason
 */
final class CreditNote extends Model
{
    use Auditable;
    use BelongsToTenant;
    use HasCurrency;

    /** @use HasFactory<CreditNoteFactory> */
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_VOIDED = 'voided';

    protected $table = 'pas_credit_notes';

    /** @var array<string, mixed> */
    protected $attributes = ['status' => self::STATUS_DRAFT, 'revision' => 1, 'currency_display' => 'code', 'net_centavos' => 0, 'tax_centavos' => 0, 'total_centavos' => 0];

    /** @var list<string> */
    protected $fillable = ['school_id', 'source_invoice_id', 'contact_id', 'number', 'issue_date', 'reason', 'currency', 'currency_display', 'status', 'revision', 'net_centavos', 'tax_centavos', 'total_centavos', 'receivable_account_id', 'journal_entry_id', 'created_by', 'approved_by', 'approved_at', 'voided_by', 'voided_at', 'void_date', 'void_reason'];

    protected static function booted(): void
    {
        self::updating(function (self $note): void {
            $original = self::query()->whereKey($note->id)->lockForUpdate()->value('status');
            $allowed = $note->status === self::STATUS_VOIDED
                ? ['status', 'revision', 'voided_by', 'voided_at', 'void_date', 'void_reason', 'updated_at']
                : ['revision', 'updated_at'];
            if ($original === self::STATUS_VOIDED || ($original === self::STATUS_APPROVED && array_diff(array_keys($note->getDirty()), $allowed) !== [])) {
                throw new DomainException('An issued credit note is immutable; cancel it through its reversal workflow.');
            }
        });
        self::deleting(function (self $note): void {
            if (self::query()->whereKey($note->id)->lockForUpdate()->value('status') !== self::STATUS_DRAFT) {
                throw new DomainException('Issued credit notes cannot be deleted.');
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['replaces_credit_note_id' => 'integer', 'school_id' => 'integer', 'source_invoice_id' => 'integer', 'contact_id' => 'integer', 'revision' => 'integer', 'net_centavos' => 'integer', 'tax_centavos' => 'integer', 'total_centavos' => 'integer', 'receivable_account_id' => 'integer', 'journal_entry_id' => 'integer', 'created_by' => 'integer', 'approved_by' => 'integer', 'voided_by' => 'integer', 'issue_date' => 'immutable_date', 'void_date' => 'immutable_date', 'approved_at' => 'immutable_datetime', 'voided_at' => 'immutable_datetime'];
    }

    protected static function newFactory(): CreditNoteFactory
    {
        return CreditNoteFactory::new();
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isIssued(): bool
    {
        return $this->isApproved() || $this->isVoided();
    }

    public function isVoided(): bool
    {
        return $this->status === self::STATUS_VOIDED;
    }

    public function isMutable(): bool
    {
        return $this->isDraft();
    }

    public function isVoidable(): bool
    {
        return $this->isApproved();
    }

    public function total(): Money
    {
        return Money::fromCentavos($this->total_centavos, $this->currency);
    }

    public function allocatedCentavos(): int
    {
        return (int) $this->allocations()->whereNull('reversal_date')
            ->when($this->getConnection()->transactionLevel() > 0, fn ($query) => $query->lockForUpdate())
            ->get()->sum('amount_centavos');
    }

    public function availableCentavos(): int
    {
        return $this->isApproved() ? $this->total_centavos - $this->allocatedCentavos() : 0;
    }

    /** @return BelongsTo<Invoice, $this> */
    public function sourceInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'source_invoice_id');
    }

    /** @return BelongsTo<CreditNote, $this> */
    public function replacesCreditNote(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_credit_note_id');
    }

    /** @return HasOne<CreditNote, $this> */
    public function replacementCreditNote(): HasOne
    {
        return $this->hasOne(self::class, 'replaces_credit_note_id');
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** @return HasMany<CreditNoteLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(CreditNoteLine::class)->orderBy('line_number');
    }

    /** @return HasMany<CreditNoteAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(CreditNoteAllocation::class);
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /** @return BelongsTo<ChartOfAccount, $this> */
    public function receivableAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'receivable_account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}
