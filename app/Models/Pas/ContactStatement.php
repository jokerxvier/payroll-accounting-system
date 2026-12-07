<?php

declare(strict_types=1);

namespace App\Models\Pas;

use App\Concerns\Auditable;
use App\Concerns\BelongsToTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\Pas\ContactStatementFactory;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $school_id
 * @property int $contact_id
 * @property string $type
 * @property string $number
 * @property CarbonImmutable $from_date
 * @property CarbonImmutable $to_date
 * @property CarbonImmutable $issued_at
 * @property int $issued_by_user_id
 * @property string $currency
 * @property string $currency_display
 * @property string $source_fingerprint
 * @property string $creation_key
 * @property array<string, mixed> $snapshot
 */
final class ContactStatement extends Model
{
    use Auditable;
    use BelongsToTenant;

    /** @use HasFactory<ContactStatementFactory> */
    use HasFactory;

    protected $table = 'pas_contact_statements';

    protected $fillable = ['school_id', 'contact_id', 'type', 'number', 'from_date', 'to_date', 'issued_at', 'issued_by_user_id', 'currency', 'currency_display', 'source_fingerprint', 'creation_key', 'snapshot'];

    protected $hidden = ['snapshot', 'creation_key'];

    protected static function newFactory(): ContactStatementFactory
    {
        return ContactStatementFactory::new();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['school_id' => 'integer', 'contact_id' => 'integer', 'issued_by_user_id' => 'integer', 'from_date' => 'immutable_date', 'to_date' => 'immutable_date', 'issued_at' => 'immutable_datetime', 'snapshot' => 'encrypted:array'];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new DomainException('Issued statements cannot be changed. Save a new statement instead.'));
        self::deleting(fn () => throw new DomainException('Issued statement history cannot be deleted.'));
    }

    /** @return list<string> */
    public function auditExclude(): array
    {
        return ['snapshot', 'creation_key'];
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** @return BelongsTo<User, $this> */
    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_user_id');
    }
}
