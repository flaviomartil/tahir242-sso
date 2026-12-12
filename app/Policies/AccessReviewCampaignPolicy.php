<?php

namespace App\Policies;

use App\Domain\Access\Models\AccessReviewCampaign;
use App\Domain\Identity\Models\User;

/** Super-admins start reviews; auditors only read them. Reviews are audit evidence. */
class AccessReviewCampaignPolicy
{
    public function create(User $actor): bool
    {
        return $actor->hasRole('super-admin');
    }

    public function update(User $actor, AccessReviewCampaign $campaign): bool
    {
        return false;
    }

    public function delete(User $actor, AccessReviewCampaign $campaign): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
