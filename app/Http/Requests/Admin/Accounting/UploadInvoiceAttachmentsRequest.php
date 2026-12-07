<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Accounting;

use App\Models\Pas\Invoice;
use App\Models\Pas\InvoiceAttachment;
use App\Models\Pas\School;
use App\Services\Accounting\InvoiceAttachments;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class UploadInvoiceAttachmentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $invoice = $this->route('invoice');

        return $invoice instanceof Invoice && $invoice->school_id === School::current()?->id
            && $invoice->isPurchase() && ! $invoice->isVoided()
            && Gate::allows('create', [InvoiceAttachment::class, $invoice]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return InvoiceAttachments::rules(true);
    }
}
