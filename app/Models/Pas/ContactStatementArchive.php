<?php

declare(strict_types=1);

namespace App\Models\Pas;

use App\Concerns\Auditable;
use App\Concerns\BelongsToTenant;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $school_id
 * @property int $contact_statement_id
 * @property string $pdf_content
 * @property string $pdf_sha256
 * @property string $xlsx_content
 * @property string $xlsx_sha256
 * @property array<string, mixed> $metadata
 */
final class ContactStatementArchive extends Model
{
    use Auditable;
    use BelongsToTenant;

    protected $table = 'pas_contact_statement_archives';

    protected $fillable = [
        'school_id', 'contact_statement_id', 'pdf_content', 'pdf_sha256',
        'xlsx_content', 'xlsx_sha256', 'metadata',
    ];

    protected $hidden = ['pdf_content', 'xlsx_content', 'metadata'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'school_id' => 'integer',
            'contact_statement_id' => 'integer',
            'pdf_content' => 'encrypted',
            'xlsx_content' => 'encrypted',
            'metadata' => 'encrypted:array',
        ];
    }

    /** @return list<string> */
    public function auditExclude(): array
    {
        return ['pdf_content', 'xlsx_content', 'metadata'];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new DomainException('Issued statement archives cannot be changed.'));
        self::deleting(fn () => throw new DomainException('Issued statement archives cannot be deleted.'));
    }

    /** @return BelongsTo<ContactStatement, $this> */
    public function statement(): BelongsTo
    {
        return $this->belongsTo(ContactStatement::class, 'contact_statement_id');
    }
}
