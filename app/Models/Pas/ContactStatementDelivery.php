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
 * @property int $contact_statement_id
 * @property int $contact_statement_archive_id
 * @property int $requested_by_user_id
 * @property string $idempotency_key
 * @property string $recipient
 * @property array<string, mixed> $payload
 * @property string $status
 * @property CarbonImmutable $queued_at
 * @property CarbonImmutable|null $attempted_at
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $failed_at
 * @property string|null $last_error
 */
final class ContactStatementDelivery extends Model
{
    use Auditable;
    use BelongsToTenant;

    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENDING = 'sending';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    protected $table = 'pas_contact_statement_deliveries';

    protected $attributes = ['status' => self::STATUS_QUEUED];

    protected $fillable = [
        'school_id', 'contact_statement_id', 'contact_statement_archive_id', 'requested_by_user_id',
        'idempotency_key', 'recipient', 'payload', 'status', 'queued_at', 'attempted_at', 'sent_at', 'failed_at', 'last_error',
    ];

    protected $hidden = ['recipient', 'payload', 'idempotency_key'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'school_id' => 'integer', 'contact_statement_id' => 'integer', 'contact_statement_archive_id' => 'integer',
            'requested_by_user_id' => 'integer', 'recipient' => 'encrypted', 'payload' => 'encrypted:array',
            'queued_at' => 'immutable_datetime', 'attempted_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime', 'failed_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        self::updating(function (self $delivery): void {
            if ($delivery->isDirty(['school_id', 'contact_statement_id', 'contact_statement_archive_id', 'requested_by_user_id', 'idempotency_key', 'recipient', 'payload', 'queued_at'])) {
                throw new DomainException('A delivery request cannot be rewritten. Create a new request to resend.');
            }
        });
        self::deleting(fn () => throw new DomainException('Statement email history cannot be deleted.'));
    }

    /** @return list<string> */
    public function auditExclude(): array
    {
        return ['recipient', 'payload', 'idempotency_key'];
    }

    /** @return BelongsTo<ContactStatement, $this> */
    public function statement(): BelongsTo
    {
        return $this->belongsTo(ContactStatement::class, 'contact_statement_id');
    }

    /** @return BelongsTo<ContactStatementArchive, $this> */
    public function archive(): BelongsTo
    {
        return $this->belongsTo(ContactStatementArchive::class, 'contact_statement_archive_id');
    }

    /** @return BelongsTo<User, $this> */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }
}
