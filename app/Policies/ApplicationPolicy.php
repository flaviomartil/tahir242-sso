<?php

namespace App\Policies;

use App\Domain\Federation\Models\Application;
use App\Domain\Identity\Models\User;

/**
 * Admin console: super-admins register applications; an application owner may
 * edit their own (the form locks the fields only super-admins may change).
 */
class ApplicationPolicy
{
    public function create(User $actor): bool
    {
        return $actor->hasRole('super-admin');
    }

    public function update(User $actor, Application $application): bool
    {
        return $actor->hasRole('super-admin') || $application->owner_user_id === $actor->getKey();
    }

    /** Deactivate instead: keeps the audit trail and stops sign-ins. */
    public function delete(User $actor, Application $application): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
