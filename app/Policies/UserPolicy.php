<?php

namespace App\Policies;

use App\Domain\Identity\Models\User;

/**
 * Admin console: who may add or change accounts. Viewing the list is the
 * resource's canAccess() (super-admins and helpdesk).
 *
 * Filament authorizes its create and edit pages and its table actions through
 * these policy methods, never through a resource's canCreate()/canEdit(): a
 * rule that lives only on the resource hides a button but leaves the page open.
 */
class UserPolicy
{
    public function create(User $actor): bool
    {
        return $actor->hasRole('super-admin');
    }

    public function update(User $actor, User $user): bool
    {
        return $actor->hasRole('super-admin');
    }

    /** Accounts are disabled, never deleted (audit trail). */
    public function delete(User $actor, User $user): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
