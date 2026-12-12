<?php

namespace App\Policies;

use App\Domain\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Records the console never creates or deletes by hand: they come from the
 * portal, the API or the sign-in flow (access requests, change requests,
 * new-staff requests, tickets, sign-in events). Their own actions (approve,
 * assign, reply) check their own rules.
 */
class ReadOnlyRecordPolicy
{
    public function create(User $actor): bool
    {
        return false;
    }

    public function delete(User $actor, Model $record): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
