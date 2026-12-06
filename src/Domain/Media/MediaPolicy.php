<?php

declare(strict_types=1);

namespace Zenith\Domain\Media;

use Zenith\Domain\Users\Permission;
use Zenith\Domain\Users\User;

/**
 * Who may do what with media. Everyone who may upload sees the whole
 * library, so authors can reuse a shared logo, but only people who may
 * manage media change or delete other people's files.
 */
final class MediaPolicy
{
    public function canUpload(User $user): bool
    {
        return $user->can(Permission::MEDIA_UPLOAD) || $user->can(Permission::MEDIA_MANAGE);
    }

    public function canChange(User $user, Media $media): bool
    {
        if ($user->can(Permission::MEDIA_MANAGE)) {
            return true;
        }

        return $user->can(Permission::MEDIA_UPLOAD) && $media->uploaded_by === $user->id;
    }
}
