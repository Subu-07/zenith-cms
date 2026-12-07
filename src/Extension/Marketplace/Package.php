<?php

declare(strict_types=1);

namespace Zenith\Extension\Marketplace;

/** Rules shared by packing (zenith:package) and installing marketplace zips. */
final class Package
{
    /** Folders and files never packed or installed. */
    public const IGNORED = ['.git', '.github', '.idea', '.vscode', 'node_modules', '.DS_Store', 'Thumbs.db', '__MACOSX'];

    /** Themes are templates and assets: they never contain PHP. */
    public const THEME_FORBIDDEN_EXTENSIONS = ['php', 'phtml', 'phar', 'pht', 'php3', 'php4', 'php5', 'php7', 'php8', 'phps'];

    public const MAX_FILES = 2000;
    public const MAX_UNPACKED_BYTES = 50 * 1024 * 1024;
    public const MAX_DOWNLOAD_BYTES = 20 * 1024 * 1024;

    private function __construct()
    {
    }

    public static function manifestFile(string $type): string
    {
        return $type === RegistryItem::THEME ? 'theme.json' : 'plugin.json';
    }

    /** Whether a path inside a package (a/b/c.txt) is skipped. */
    public static function isIgnored(string $relativePath): bool
    {
        foreach (explode('/', $relativePath) as $segment) {
            if (in_array($segment, self::IGNORED, true)) {
                return true;
            }
        }

        return false;
    }

    public static function isForbiddenInTheme(string $relativePath): bool
    {
        return in_array(strtolower(pathinfo($relativePath, PATHINFO_EXTENSION)), self::THEME_FORBIDDEN_EXTENSIONS, true);
    }

    /** Delete a folder and everything in it. Symbolic links are removed, never followed. */
    public static function deleteDirectory(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);

            return;
        }
        if (!is_dir($path)) {
            return;
        }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                self::deleteDirectory($path . '/' . $entry);
            }
        }
        @rmdir($path);
    }
}
