<?php

declare(strict_types=1);

namespace App\Models\Pas;

use App\Actions\Accounting\ApproveInvoice;
use App\Actions\Accounting\RecordOpeningItems;
use App\Concerns\Auditable;
use App\Concerns\BelongsToTenant;
use App\Concerns\HasCurrency;
use App\Models\User;
use App\Services\Accounting\InvoiceBalanceService;
use App\Support\DayBoundary;
use App\ValueObjects\Money;
use Carbon\CarbonImmutable;
use Database\Factories\Pas\InvoiceFactory;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A sales invoice issued to a customer, or a purchase bill received from a
 * supplier. One class for both — see the migration docblock for why.
 *
 * Status machine:
 *   draft → approved → sent → partially_paid → paid
 *         ↘ voided        ↘ voided
 *
 * Only a draft is editable. Once approved the document carries a
 * BIR-controlled serial and has hit the ledger, so it is corrected the same
 * way a posted journal entry is: by issuing an offsetting document, never by
 * editing it. A void keeps the number rather than releasing it, because the
 * Bureau expects every serial in an authorised range to be accounted for —
 * including the cancelled ones.
 *
 * The predicates below are the single source of truth for which transition
 * is legal from where. The policy, the controller, and the actions all read
 * them rather than re-deriving from `status` — the pattern
 * {@see JournalEntry} established, and the reason a platform admin cannot
 * edit a posted document despite Gate::before granting every ability.
 *
 * @property string $currency
 * @property int $id
 * @property int $school_id
 * @property string $type
 * @property ?int $recurring_invoice_id
 * @property ?int $replaces_invoice_id
 * @property ?string $reissue_reason
 * @property int $contact_id
 * @property ?string $number
 * @property ?string $reference
 * @property CarbonImmutable $issue_date
 * @property ?CarbonImmutable $due_date
 * @property string $status
 * @property bool $is_vat_inclusive
 * @property int $vatable_sales_centavos
 * @property int $vat_exempt_sales_centavos
 * @property int $zero_rated_sales_centavos
 * @property int $vat_centavos
 * @property int $total_centavos
 * @property int $amount_credited_centavos
 * @property int $amount_paid_centavos
 * @property ?string $notes
 * @property ?string $terms
 * @property ?int $journal_entry_id
 * @property bool $is_opening_item
 * @property ?CarbonImmutable $opening_effective_date
 * @property ?int $opening_journal_entry_id
 * @property ?CarbonImmutable $void_date
 * @property ?CarbonImmutable $approved_at
 * @property ?int $approved_by_user_id
 * @property ?CarbonImmutable $sent_at
 * @property ?string $sent_to
 * @property ?CarbonImmutable $expected_payment_date
 * @property ?string $expected_payment_note
 * @property ?CarbonImmutable $voided_at
 * @property ?int $voided_by_user_id
 * @property ?string $void_reason
 */
final class Invoice extends Model
{
    use Auditable;
    use BelongsToTenant;
    use HasCurrency;

    /** @use HasFactory<InvoiceFactory> */
    use HasFactory;

    /** Accounts receivable — issued by the school to a customer. */
    public const TYPE_SALES = 'sales';

    /** Accounts payable — received by the school from a supplier. */
    public const TYPE_PURCHASE = 'purchase';

    /** @var list<string> */
    public const TYPES = [
        self::TYPE_SALES,
        self::TYPE_PURCHASE,
    ];

    public const STATUS_DRAFT = 'draft';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_SENT = 'sent';

    public const STATUS_PARTIALLY_PAID = 'partially_paid';

    public const STATUS_PAID = 'paid';

    public const STATUS_VOIDED = 'voided';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_APPROVED,
        self::STATUS_SENT,
        self::STATUS_PARTIALLY_PAID,
        self::STATUS_PAID,
        self::STATUS_VOIDED,
    ];

    /**
     * Statuses in which the document has been issued and posted — everything
     * past approval that has not been voided.
     *
     * @var list<string>
     */
    public const ISSUED_STATUSES = [
        self::STATUS_APPROVED,
        self::STATUS_SENT,
        self::STATUS_PARTIALLY_PAID,
        self::STATUS_PAID,
    ];

    public const EXPECTED_SET = 'set';

    public const EXPECTED_UNSET = 'unset';

    public const EXPECTED_PASSED = 'passed';

    /** Today and the six days after it. */
    public const EXPECTED_NEXT_7_DAYS = 'next_7_days';

    /** @var list<string> */
    public const EXPECTED_FILTERS = [
        self::EXPECTED_SET,
        self::EXPECTED_UNSET,
        self::EXPECTED_PASSED,
        self::EXPECTED_NEXT_7_DAYS,
    ];

    protected $table = 'pas_invoices';

    /** @var list<string> */
    protected $fillable = [
        'school_id',
        'currency',
        'type',
        'recurring_invoice_id',
        'replaces_invoice_id',
        'reissue_reason',
        'contact_id',
        'lms_student_id',
        'student_name',
        'number',
        'pay_token',
        'reference',
        'issue_date',
        'due_date',
        'status',
        'is_vat_inclusive',
        'vatable_sales_centavos',
        'vat_exempt_sales_centavos',
        'zero_rated_sales_centavos',
        'vat_centavos',
        'total_centavos',
        'amount_paid_centavos',
        'amount_credited_centavos',
        'notes',
        'terms',
        'journal_entry_id',
        'is_opening_item',
        'opening_effective_date',
        'opening_journal_entry_id',
        'void_date',
        'approved_at',
        'approved_by_user_id',
        'sent_at',
        'sent_to',
        'expected_payment_date',
        'expected_payment_note',
        'voided_at',
        'voided_by_user_id',
        'void_reason',
    ];

    /** @return Factory<self> */
    protected static function newFactory(): Factory
    {
        return InvoiceFactory::new();
    }

    protected static function booted(): void
    {
        self::creating(function (self $invoice): void {
            if ($invoice->replaces_invoice_id === null) {
                return;
            }

            $source = self::query()->where('school_id', $invoice->school_id)->find($invoice->replaces_invoice_id);
            if ($source === null || ! $source->isSales() || ! $source->isVoided()
                || ! $invoice->isSales() || ! $invoice->isDraft()
                || $invoice->recurring_invoice_id !== null || trim($invoice->reissue_reason ?? '') === '') {
                throw new DomainException('A replacement must be a customer draft linked to its voided original with a reason.');
            }
        });

        self::updating(function (self $invoice): void {
            if ($invoice->isDirty(['replaces_invoice_id', 'reissue_reason'])) {
                throw new DomainException('The original invoice replacement history cannot be changed.');
            }
            if ($invoice->replaces_invoice_id !== null && (! $invoice->isSales() || $invoice->recurring_invoice_id !== null)) {
                throw new DomainException('A replacement must remain a customer invoice without a new recurring schedule.');
            }
            if ($invoice->isDirty('type') && ! $invoice->isPurchase() && $invoice->attachments()->exists()) {
                throw new DomainException('A bill with supporting attachments cannot be changed into a sales invoice.');
            }
            if ($invoice->isDirty(['opening_effective_date', 'opening_journal_entry_id'])) {
                throw new DomainException('Original opening balance evidence cannot be changed.');
            }
            if ($invoice->isDirty('void_date') && (self::query()->whereKey($invoice->id)->lockForUpdate()->value('void_date') !== null
                || ! $invoice->isVoided() || $invoice->void_date === null)) {
                throw new DomainException('The original business-date cancellation evidence cannot be changed.');
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'school_id' => 'integer',
            'replaces_invoice_id' => 'integer',
            'contact_id' => 'integer',
            'lms_student_id' => 'integer',
            'issue_date' => 'immutable_date',
            'due_date' => 'immutable_date',
            'is_vat_inclusive' => 'boolean',
            'vatable_sales_centavos' => 'integer',
            'vat_exempt_sales_centavos' => 'integer',
            'zero_rated_sales_centavos' => 'integer',
            'vat_centavos' => 'integer',
            'total_centavos' => 'integer',
            'amount_paid_centavos' => 'integer',
            'amount_credited_centavos' => 'integer',
            'journal_entry_id' => 'integer',
            'is_opening_item' => 'boolean',
            'opening_effective_date' => 'immutable_date',
            'opening_journal_entry_id' => 'integer',
            'void_date' => 'immutable_date',
            'approved_at' => 'immutable_datetime',
            'approved_by_user_id' => 'integer',
            'sent_at' => 'immutable_datetime',
            'expected_payment_date' => 'immutable_date',
            'voided_at' => 'immutable_datetime',
            'voided_by_user_id' => 'integer',
        ];
    }

    /* ── Type ───────────────────────────────────────────────────────── */

    public function isSales(): bool
    {
        return $this->type === self::TYPE_SALES;
    }

    public function isPurchase(): bool
    {
        return $this->type === self::TYPE_PURCHASE;
    }

    /* ── Status predicates ──────────────────────────────────────────── */

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isVoided(): bool
    {
        return $this->status === self::STATUS_VOIDED;
    }

    /**
     * True once the document has been issued to a third party and posted.
     */
    public function isIssued(): bool
    {
        return in_array($this->status, self::ISSUED_STATUSES, true);
    }

    /**
     * Whether the document may still be edited or deleted.
     *
     * Read this rather than comparing statuses. Gate::before grants a
     * platform admin every ability, so authorization alone cannot protect an
     * issued document — controllers apply this predicate BEFORE the policy
     * and abort outright.
     */
    public function isMutable(): bool
    {
        return $this->isDraft();
    }

    /**
     * A draft with at least one line and a non-zero total can be approved.
     *
     * The line check is deliberately not folded in here — it needs a query,
     * and a predicate that silently hits the database is a predicate people
     * stop trusting. {@see ApproveInvoice} asserts it.
     */
    public function isApprovable(): bool
    {
        return $this->isDraft() && $this->total_centavos > 0;
    }

    /**
     * An issued document can be voided; a draft is deleted instead, and an
     * already-voided one is done.
     */
    public function isVoidable(): bool
    {
        return $this->isIssued();
    }

    /**
     * Issued with a balance left — the row-level twin of
     * {@see scopeOutstanding()}. Only these can carry an expected date.
     */
    public function isAwaitingPayment(): bool
    {
        return $this->isIssued() && $this->balanceDue()->centavos() > 0;
    }

    /* ── Money ──────────────────────────────────────────────────────── */

    public function total(): Money
    {
        return Money::fromCentavos($this->total_centavos, $this->currency);
    }

    public function amountPaid(): Money
    {
        return Money::fromCentavos($this->amount_paid_centavos, $this->currency);
    }

    public function balanceDue(): Money
    {
        return Money::fromCentavos($this->total_centavos - $this->amount_paid_centavos - ($this->amount_credited_centavos ?? 0), $this->currency);
    }

    /**
     * The invariant every calculated invoice must satisfy: the printed total
     * is exactly the three sales buckets plus the tax.
     *
     * A false here means the calculator disagrees with itself, so the
     * posting service checks it before building a journal entry rather than
     * letting PostJournalEntry reject an unbalanced result with a less
     * specific message.
     */
    public function totalsAreConsistent(): bool
    {
        return $this->total_centavos === $this->vatable_sales_centavos
            + $this->vat_exempt_sales_centavos
            + $this->zero_rated_sales_centavos
            + $this->vat_centavos;
    }

    /* ── Scopes ─────────────────────────────────────────────────────── */

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeIssued(Builder $query): Builder
    {
        return $query->whereIn('status', self::ISSUED_STATUSES);
    }

    /**
     * Issued documents that still owe money — the basis of AR/AP ageing.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOutstanding(Builder $query): Builder
    {
        return $query->issued()->whereRaw('amount_paid_centavos + amount_credited_centavos < total_centavos');
    }

    /**
     * Narrow to open documents by their expected payment date.
     *
     * Every option is limited to documents still owed, because a date on a
     * paid one is history and would bury the ones someone has to chase.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeExpectedPayment(Builder $query, string $filter, CarbonImmutable $today): Builder
    {
        $start = DayBoundary::start($today);

        return match ($filter) {
            self::EXPECTED_SET => $query->outstanding()->whereNotNull('expected_payment_date'),
            self::EXPECTED_UNSET => $query->outstanding()->whereNull('expected_payment_date'),
            self::EXPECTED_PASSED => $query->outstanding()->where('expected_payment_date', '<', $start),
            self::EXPECTED_NEXT_7_DAYS => $query->outstanding()
                ->where('expected_payment_date', '>=', $start)
                ->where('expected_payment_date', '<=', DayBoundary::end($today->addDays(6))),
            default => $query,
        };
    }

    /**
     * Free-text lookup across a document, its payer, and the student it is for.
     *
     * Four columns and one relation, and between them they cover how people
     * actually look for an invoice: the number on the paper, the counterparty's
     * own reference, the child the charges are for, and the family that pays.
     *
     * `student_name` is the one worth naming. It is denormalised onto the
     * invoice — a snapshot of who was taught — so a school officer can find a
     * document by the child's name without this touching the LMS at all.
     *
     * The payer's name is `orWhereHas`, not a join: a join would repeat the
     * invoice once per matching contact row and the paginator would then
     * report a total it does not render.
     *
     * The wrapping closure is load-bearing rather than stylistic. Without it
     * the `orWhere` chain escapes the type, status and date predicates the
     * caller has already applied, and a search among sales invoices would
     * quietly return purchase bills.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeMatching(Builder $query, string $term): Builder
    {
        $term = trim($term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.$term.'%';

        return $query->where(function (Builder $inner) use ($like): void {
            $inner->where('number', 'like', $like)
                ->orWhere('reference', 'like', $like)
                ->orWhere('student_name', 'like', $like)
                ->orWhere('notes', 'like', $like)
                ->orWhereHas(
                    'contact',
                    fn (Builder $contact) => $contact->where('name', 'like', $like),
                );
        });
    }

    /**
     * Documents carried in from the school's previous books.
     *
     * These deliberately carry no journal entry — the money is already in the
     * AR/AP control account via the cutover snapshot, and posting them would
     * count it twice. See {@see RecordOpeningItems}.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOpeningItems(Builder $query): Builder
    {
        return $query->where('is_opening_item', true);
    }

    /**
     * Whether this document was transacted here rather than carried in.
     *
     * Read this rather than testing `journal_entry_id` for null. That column
     * is null for a draft AND for an opening item, and the two mean opposite
     * things: one has not been posted yet, the other never will be.
     */
    public function wasTransactedHere(): bool
    {
        return ! $this->is_opening_item;
    }

    /* ── Relations ──────────────────────────────────────────────────── */

    /** @return HasMany<InvoiceAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(InvoiceAttachment::class)->orderBy('id');
    }

    /** @return BelongsTo<Invoice, $this> */
    public function replacesInvoice(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_invoice_id');
    }

    /** @return HasOne<Invoice, $this> */
    public function replacementInvoice(): HasOne
    {
        return $this->hasOne(self::class, 'replaces_invoice_id');
    }

    /** @return HasMany<InvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('line_number');
    }

    /**
     * Payments applied to this document.
     *
     * Includes allocations from drafts and voided payments — they are kept
     * as the record of what was applied. Anything reporting what is actually
     * paid must filter to posted payments, which is what
     * {@see InvoiceBalanceService} does.
     *
     * @return HasMany<PaymentAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /** @return BelongsTo<User, $this> */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by_user_id');
    }
}
