<?php

declare(strict_types=1);

namespace Zenith\Domain\Content;

use Zenith\Domain\Users\Permission;
use Zenith\Domain\Users\User;

/**
 * Who may do what with posts and pages.
 *
 * - Pages: anyone with pages.manage.
 * - Posts: posts.edit_any edits every post; posts.create edits your own.
 *   Publishing, unpublishing and changing a live post need posts.publish.
 *   Deleting needs posts.delete, except for your own drafts.
 */
final class ContentPolicy
{
    public function canCreate(User $user, string $type): bool
    {
        return $type === Post::TYPE_PAGE
            ? $user->can(Permission::PAGES_MANAGE)
            : $user->can(Permission::POSTS_CREATE);
    }

    /** Whether the user sees every post of this type in the list, or only their own. */
    public function canSeeAll(User $user, string $type): bool
    {
        return $type === Post::TYPE_PAGE
            ? $user->can(Permission::PAGES_MANAGE)
            : $user->can(Permission::POSTS_EDIT_ANY);
    }

    public function canEdit(User $user, Post $post): bool
    {
        if ($post->isPage()) {
            return $user->can(Permission::PAGES_MANAGE);
        }
        if (!$user->can(Permission::POSTS_EDIT_ANY) && !($this->owns($user, $post) && $user->can(Permission::POSTS_CREATE))) {
            return false;
        }

        // Changes to a live or scheduled post are as good as publishing.
        return $post->status !== Post::STATUS_PUBLISHED || $this->canPublish($user, $post->type);
    }

    public function canPublish(User $user, string $type): bool
    {
        return $type === Post::TYPE_PAGE
            ? $user->can(Permission::PAGES_MANAGE)
            : $user->can(Permission::POSTS_PUBLISH);
    }

    public function canDelete(User $user, Post $post): bool
    {
        if (!$this->canEdit($user, $post)) {
            return false;
        }
        if ($post->isPage() || $user->can(Permission::POSTS_DELETE)) {
            return true;
        }

        return $this->owns($user, $post) && $post->status === Post::STATUS_DRAFT;
    }

    private function owns(User $user, Post $post): bool
    {
        return $post->author_id !== null && $post->author_id === $user->id;
    }
}
