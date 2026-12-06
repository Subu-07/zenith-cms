<?php

declare(strict_types=1);

namespace Zenith\Domain\Media\Event;

use Zenith\Domain\Media\Media;

/** A file was uploaded and stored, with any smaller copies. */
final class MediaUploaded
{
    public function __construct(public readonly Media $media)
    {
    }
}
