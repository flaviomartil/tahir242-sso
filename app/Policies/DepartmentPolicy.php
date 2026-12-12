<?php

namespace App\Policies;

use App\Domain\Identity\Models\Department;
use App\Domain\Identity\Models\User;

/** Departments are deactivated, never deleted: people and requests point at them. */
class DepartmentPolicy
{
    public function delete(User $actor, Department $department): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
