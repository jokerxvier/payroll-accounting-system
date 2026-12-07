<?php

declare(strict_types=1);

namespace App\Policies\Pas;

use App\Models\Pas\Invoice;
use App\Models\Pas\InvoiceAttachment;
use App\Models\Pas\School;
use App\Models\User;

final class InvoiceAttachmentPolicy
{
    public function create(User $user, Invoice $invoice): bool
    {
        return $user->hasAnyRole(AccountingRoles::MANAGE)
            && $invoice->school_id === School::current()?->id && $invoice->isPurchase() && ! $invoice->isVoided();
    }

    public function view(User $user, InvoiceAttachment $attachment): bool
    {
        return $user->hasAnyRole(AccountingRoles::VIEW) && $attachment->school_id === School::current()?->id;
    }

    public function delete(User $user, InvoiceAttachment $attachment): bool
    {
        return $user->hasAnyRole(AccountingRoles::MANAGE) && $attachment->school_id === School::current()?->id
            && $attachment->invoice?->isDraft() === true;
    }
}
