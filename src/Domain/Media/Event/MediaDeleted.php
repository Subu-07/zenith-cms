<?php

declare(strict_types=1);

namespace Zenith\Domain\Media\Event;

use Zenith\Domain\Media\Media;

/** A file and its copies were deleted. $media still holds its last values. */
final class MediaDeleted
{
    public function __construct(public readonly Media $media)
    {
    }
}
