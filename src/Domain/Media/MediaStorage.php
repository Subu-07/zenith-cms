<?php

declare(strict_types=1);

namespace Zenith\Domain\Media;

/**
 * Where uploaded files are kept. Paths are relative, use "/" and never
 * contain "..". The local implementation writes below public/uploads; a
 * plugin can provide another (S3, for example).
 */
interface MediaStorage
{
    /** Copy the local file $source to $path, replacing any file there. */
    public function put(string $source, string $path): void;

    public function exists(string $path): bool;

    /** Remove $path; a missing file is not an error. */
    public function delete(string $path): void;

    /** The public URL of $path: a path such as /uploads/2026/12/a.jpg, or a full URL. */
    public function url(string $path): string;
}
