<?php

declare(strict_types=1);

namespace App\Policies\Pas;

use App\Models\Pas\Currency;
use App\Models\User;

final class CurrencyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->lms_user_id === null && $user->hasRole('platform-admin');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Currency $currency): bool
    {
        return $this->viewAny($user);
    }
}
