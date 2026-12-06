<?php

declare(strict_types=1);

namespace Zenith\Infrastructure\Storage;

use InvalidArgumentException;
use RuntimeException;
use Zenith\Domain\Media\MediaStorage;

/** Keeps uploads in a folder on this server, served by the web server from $baseUrl. */
final class LocalMediaStorage implements MediaStorage
{
    private readonly string $directory;
    private readonly string $baseUrl;

    public function __construct(string $directory, string $baseUrl)
    {
        $this->directory = rtrim(str_replace('\\', '/', $directory), '/');
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    public function put(string $source, string $path): void
    {
        $target = $this->absolute($path);
        $folder = dirname($target);
        if (!is_dir($folder) && !mkdir($folder, 0775, true) && !is_dir($folder)) {
            throw new RuntimeException(sprintf('The media folder "%s" could not be created.', $folder));
        }
        if (!copy($source, $target)) {
            throw new RuntimeException(sprintf('The file could not be saved to "%s".', $target));
        }
        @chmod($target, 0644);
    }

    public function exists(string $path): bool
    {
        return is_file($this->absolute($path));
    }

    public function delete(string $path): void
    {
        $target = $this->absolute($path);
        if (is_file($target)) {
            unlink($target);
        }
    }

    public function url(string $path): string
    {
        return $this->baseUrl . '/' . self::check($path);
    }

    private function absolute(string $path): string
    {
        return $this->directory . '/' . self::check($path);
    }

    private static function check(string $path): string
    {
        if ($path === '' || str_starts_with($path, '/') || str_contains($path, '\\')
            || in_array('..', explode('/', $path), true) || str_contains($path, "\0")) {
            throw new InvalidArgumentException(sprintf('"%s" is not a valid media path.', $path));
        }

        return $path;
    }
}
