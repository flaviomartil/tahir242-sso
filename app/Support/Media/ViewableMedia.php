<?php

namespace App\Support\Media;

use App\Domain\Identity\Models\User;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Models that own media decide who may see each file.
 */
interface ViewableMedia
{
    public function canViewMedia(?User $user, Media $media): bool;
}
