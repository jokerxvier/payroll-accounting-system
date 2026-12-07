<?php

declare(strict_types=1);

namespace App\Policies\Pas;

use App\Models\Pas\ContactStatement;
use App\Models\Pas\School;
use App\Models\User;

final class ContactStatementPolicy
{
    public function viewAny(User $user): bool
    {
        return School::current() instanceof School && $user->hasAnyRole(AccountingRoles::VIEW);
    }

    public function create(User $user): bool
    {
        return School::current() instanceof School && $user->hasAnyRole(AccountingRoles::MANAGE);
    }

    public function view(User $user, ContactStatement $statement): bool
    {
        return $this->viewAny($user) && School::current()?->id === $statement->school_id;
    }

    public function send(User $user, ContactStatement $statement): bool
    {
        return $this->create($user) && School::current()?->id === $statement->school_id;
    }

    public function download(User $user, ContactStatement $statement): bool
    {
        return $this->view($user, $statement);
    }
}
