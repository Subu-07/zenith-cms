<?php

declare(strict_types=1);

namespace Zenith\Domain\Content\Event;

use Zenith\Domain\Content\Post;

/** A post or page was deleted. $post still holds its last values. */
final class PostDeleted
{
    public function __construct(public readonly Post $post)
    {
    }
}
