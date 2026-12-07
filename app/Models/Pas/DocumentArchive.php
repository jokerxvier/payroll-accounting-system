<?php

declare(strict_types=1);

namespace App\Models\Pas;

use App\Concerns\Auditable;
use App\Concerns\BelongsToTenant;
use DomainException;
use Illuminate\Database\Eloquent\Model;

/**
 * Immutable issued document. Sensitive render data and PDF bytes are encrypted.
 *
 * @property int $school_id
 * @property string $html
 * @property array<string, mixed> $metadata
 * @property string $pdf_base64
 * @property string $sha256
 * @property bool $reconstructed
 * @property string $currency
 * @property string $currency_display
 */
class DocumentArchive extends Model
{
    use Auditable;
    use BelongsToTenant;

    protected $table = 'pas_document_archives';

    protected $guarded = ['id'];

    protected $hidden = ['html', 'metadata', 'pdf_base64'];

    protected function casts(): array
    {
        return [
            'school_id' => 'integer',
            'reconstructed' => 'boolean',
            'html' => 'encrypted',
            'metadata' => 'encrypted:array',
            'pdf_base64' => 'encrypted',
        ];
    }

    /** @return list<string> */
    public function auditExclude(): array
    {
        return ['html', 'metadata', 'pdf_base64'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new DomainException('Issued document archives cannot be changed.'));
        static::deleting(fn () => throw new DomainException('Issued document archives cannot be deleted.'));
    }
}
