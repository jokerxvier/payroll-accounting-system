<?php

declare(strict_types=1);

namespace App\Models\Pas;

use App\Concerns\Auditable;
use App\Concerns\BelongsToTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $school_id
 * @property int $payment_acknowledgement_id
 * @property int $document_archive_id
 * @property int $requested_by_user_id
 * @property string $idempotency_key
 * @property string $recipient
 * @property array<string, mixed> $payload
 * @property string $status
 * @property CarbonImmutable $queued_at
 * @property CarbonImmutable|null $attempted_at
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable|null $failed_at
 * @property string|null $last_error
 */
final class PaymentAcknowledgementDelivery extends Model
{
    use Auditable;
    use BelongsToTenant;

    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'pas_payment_acknowledgement_deliveries';

    protected $fillable = [
        'school_id', 'payment_acknowledgement_id', 'document_archive_id', 'requested_by_user_id',
        'idempotency_key', 'recipient', 'payload', 'status', 'queued_at',
        'attempted_at', 'sent_at', 'failed_at', 'cancelled_at', 'last_error',
    ];

    protected $hidden = ['payload'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'school_id' => 'integer', 'payment_acknowledgement_id' => 'integer', 'document_archive_id' => 'integer',
            'requested_by_user_id' => 'integer', 'recipient' => 'encrypted', 'payload' => 'encrypted:array',
            'queued_at' => 'immutable_datetime', 'attempted_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime', 'failed_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        self::updating(function (self $delivery): void {
            if ($delivery->isDirty(['school_id', 'payment_acknowledgement_id', 'document_archive_id', 'requested_by_user_id', 'idempotency_key', 'recipient', 'payload', 'queued_at'])) {
                throw new DomainException('A delivery request cannot be rewritten. Create a new request to resend.');
            }
        });
        self::deleting(fn () => throw new DomainException('Payment acknowledgement delivery history cannot be deleted.'));
    }

    /** @return list<string> */
    public function auditExclude(): array
    {
        return ['recipient', 'payload'];
    }

    /** @return BelongsTo<PaymentAcknowledgement, $this> */
    public function acknowledgement(): BelongsTo
    {
        return $this->belongsTo(PaymentAcknowledgement::class, 'payment_acknowledgement_id');
    }

    /** @return BelongsTo<DocumentArchive, $this> */
    public function documentArchive(): BelongsTo
    {
        return $this->belongsTo(DocumentArchive::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }
}
