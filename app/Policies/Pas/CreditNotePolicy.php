<?php

declare(strict_types=1);

namespace App\Policies\Pas;

use App\Models\Pas\CreditNote;
use App\Models\User;

final class CreditNotePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(AccountingRoles::VIEW);
    }

    public function view(User $user, CreditNote $note): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(AccountingRoles::MANAGE);
    }

    public function update(User $user, CreditNote $note): bool
    {
        return $this->create($user) && $note->isDraft();
    }

    public function approve(User $user, CreditNote $note): bool
    {
        return $user->hasAnyRole(AccountingRoles::POST_LEDGER) && $note->isDraft();
    }

    public function allocate(User $user, CreditNote $note): bool
    {
        return $this->create($user) && $note->isApproved();
    }

    public function reverseAllocation(User $user, CreditNote $note): bool
    {
        return $this->create($user) && $note->isApproved();
    }

    public function void(User $user, CreditNote $note): bool
    {
        return $user->hasAnyRole(AccountingRoles::POST_LEDGER) && $note->isApproved();
    }

    public function download(User $user, CreditNote $note): bool
    {
        return $this->viewAny($user);
    }

    public function reissue(User $user, CreditNote $note): bool
    {
        return $this->void($user, $note) && $this->create($user);
    }

    public function send(User $user, CreditNote $note): bool
    {
        return $this->create($user) && $note->isApproved();
    }
}
