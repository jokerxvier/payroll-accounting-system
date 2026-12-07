<?php

declare(strict_types=1);

namespace App\Policies\Pas;

use App\Models\Pas\Payment;
use App\Models\Pas\PaymentAcknowledgement;
use App\Models\Pas\School;
use App\Models\User;

final class PaymentAcknowledgementPolicy
{
    public function create(User $user, Payment $payment): bool
    {
        return $user->hasAnyRole(AccountingRoles::MANAGE)
            && School::current()?->id === $payment->school_id;
    }

    public function download(User $user, PaymentAcknowledgement $acknowledgement): bool
    {
        return $user->hasAnyRole(AccountingRoles::VIEW)
            && School::current()?->id === $acknowledgement->school_id;
    }

    public function send(User $user, PaymentAcknowledgement $acknowledgement): bool
    {
        return $user->hasAnyRole(AccountingRoles::MANAGE)
            && School::current()?->id === $acknowledgement->school_id;
    }
}
