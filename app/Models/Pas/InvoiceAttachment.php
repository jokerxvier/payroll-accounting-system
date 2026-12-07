<?php

declare(strict_types=1);

namespace App\Models\Pas;

use App\Concerns\Auditable;
use App\Concerns\BelongsToTenant;
use App\Services\Accounting\InvoiceAttachments;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property int $school_id
 * @property int $invoice_id
 * @property string $path
 * @property string $name
 * @property string $mime_type
 * @property int $size
 * @property string $sha256
 * @property int $uploaded_by_user_id
 */
final class InvoiceAttachment extends Model
{
    use Auditable;
    use BelongsToTenant;

    protected $table = 'pas_invoice_attachments';

    protected $fillable = ['school_id', 'invoice_id', 'path', 'name', 'mime_type', 'size', 'sha256', 'uploaded_by_user_id'];

    protected $hidden = ['path'];

    /** @return list<string> */
    public function auditExclude(): array
    {
        return ['path'];
    }

    protected function casts(): array
    {
        return ['school_id' => 'integer', 'invoice_id' => 'integer', 'size' => 'integer', 'uploaded_by_user_id' => 'integer'];
    }

    protected static function booted(): void
    {
        self::creating(function (self $attachment): void {
            $invoice = Invoice::query()->where('school_id', School::current()?->id)->find($attachment->invoice_id);
            if ($invoice === null || $attachment->school_id !== $invoice->school_id || ! $invoice->isPurchase() || $invoice->isVoided()) {
                throw new DomainException('Attachments must belong to an active bill in the selected organisation.');
            }
        });
        self::updating(fn () => throw new DomainException('Stored bill attachment evidence cannot be rewritten.'));
        self::deleting(function (self $attachment): void {
            $invoice = Invoice::query()->where('school_id', School::current()?->id)->lockForUpdate()->find($attachment->invoice_id);
            if ($invoice === null || $attachment->school_id !== $invoice->school_id || ! $invoice->isPurchase() || ! $invoice->isDraft()) {
                throw new DomainException('Only attachments on a draft bill can be removed.');
            }
        });
        self::deleted(function (self $attachment): void {
            DB::afterCommit(fn () => app(InvoiceAttachments::class)->deleteFile($attachment->path));
        });
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
