<?php

declare(strict_types=1);

namespace Zenith\Domain\Content\Event;

use Zenith\Domain\Content\Post;
use Zenith\Domain\Users\User;

/** A post or page was created, changed or restored from a revision. */
final class PostSaved
{
    public function __construct(
        public readonly Post $post,
        public readonly bool $created,
        public readonly User $user,
    ) {
    }
}
