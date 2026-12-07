<?php

declare(strict_types=1);

namespace App\Models\Pas;

use App\Concerns\Auditable;
use App\Concerns\BelongsToTenant;
use App\Concerns\HasCurrency;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\Pas\PaymentAcknowledgementFactory;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $school_id
 * @property int $payment_id
 * @property string $number
 * @property CarbonImmutable $issue_date
 * @property CarbonImmutable $issued_at
 * @property int $issued_by_user_id
 * @property string $currency
 * @property string $currency_display
 * @property int $amount_centavos
 * @property int $allocated_centavos
 * @property int $unallocated_centavos
 * @property array<string, mixed> $snapshot
 */
final class PaymentAcknowledgement extends Model
{
    use Auditable;
    use BelongsToTenant;
    use HasCurrency;

    /** @use HasFactory<PaymentAcknowledgementFactory> */
    use HasFactory;

    protected $table = 'pas_payment_acknowledgements';

    protected $fillable = [
        'school_id', 'payment_id', 'number', 'issue_date', 'issued_at',
        'issued_by_user_id', 'currency', 'currency_display', 'amount_centavos',
        'allocated_centavos', 'unallocated_centavos', 'snapshot',
    ];

    protected $hidden = ['snapshot'];

    protected static function newFactory(): PaymentAcknowledgementFactory
    {
        return PaymentAcknowledgementFactory::new();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'school_id' => 'integer',
            'payment_id' => 'integer',
            'issue_date' => 'immutable_date',
            'issued_at' => 'immutable_datetime',
            'issued_by_user_id' => 'integer',
            'amount_centavos' => 'integer',
            'allocated_centavos' => 'integer',
            'unallocated_centavos' => 'integer',
            'snapshot' => 'encrypted:array',
        ];
    }

    /** @return list<string> */
    public function auditExclude(): array
    {
        return ['snapshot'];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new DomainException('Issued payment acknowledgements cannot be changed.'));
        self::deleting(fn () => throw new DomainException('Issued payment acknowledgements cannot be deleted.'));
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_user_id');
    }
}
