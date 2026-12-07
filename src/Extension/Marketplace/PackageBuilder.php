<?php

declare(strict_types=1);

namespace Zenith\Extension\Marketplace;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Zenith\Extension\Plugins\PluginManifest;
use Zenith\Extension\Themes\ThemeManager;
use ZipArchive;

/**
 * Builds a marketplace zip from a theme or plugin folder: the files go in one
 * top folder named after the theme or plugin, with the same checks the
 * installer makes, so a package that builds also installs.
 */
final class PackageBuilder
{
    /**
     * @return array{type: string, name: string, title: string, description: string, author: string, version: string, file: string, sha256: string, size: int}
     * @throws MarketplaceException
     */
    public static function build(string $source, string $outputDirectory): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new MarketplaceException('Packaging needs the zip PHP extension.');
        }
        $real = realpath($source);
        if ($real === false || !is_dir($real)) {
            throw new MarketplaceException(sprintf('"%s" is not a folder.', $source));
        }
        $source = rtrim(str_replace('\\', '/', $real), '/');

        if (is_file($source . '/theme.json')) {
            $type = RegistryItem::THEME;
            $theme = ThemeManager::read($source);
            $errors = $theme === null ? ['The folder name is not a valid theme name.'] : $theme->errors;
            $info = $theme;
        } elseif (is_file($source . '/plugin.json')) {
            $type = RegistryItem::PLUGIN;
            $manifest = PluginManifest::read($source);
            $errors = $manifest === null ? ['The folder name is not a valid plugin name.'] : $manifest->errors;
            $info = $manifest;
        } else {
            throw new MarketplaceException(sprintf('"%s" has no theme.json or plugin.json.', $source));
        }
        if ($info === null || $errors !== []) {
            throw new MarketplaceException(implode(' ', $errors));
        }
        if (preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?$/', $info->version) !== 1) {
            throw new MarketplaceException(sprintf('The version "%s" is not a version number like 1.2.0.', $info->version));
        }

        $files = self::files($source, $type);
        if (!is_dir($outputDirectory) && !@mkdir($outputDirectory, 0775, true)) {
            throw new MarketplaceException(sprintf('Could not create %s.', $outputDirectory));
        }
        $file = rtrim(str_replace('\\', '/', $outputDirectory), '/') . '/' . $info->name . '-' . $info->version . '.zip';
        if (is_file($file)) {
            unlink($file);
        }

        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new MarketplaceException(sprintf('Could not write %s.', $file));
        }
        $zip->addEmptyDir($info->name);
        foreach ($files as $relative => $path) {
            $entry = $info->name . '/' . $relative;
            $zip->addFile($path, $entry);
            // A fixed time makes the same files give the same zip, and the same checksum.
            $zip->setMtimeName($entry, 1_700_000_000);
        }
        if (!$zip->close()) {
            throw new MarketplaceException(sprintf('Could not write %s.', $file));
        }

        $sha256 = hash_file('sha256', $file);
        $size = filesize($file);

        return [
            'type' => $type,
            'name' => $info->name,
            'title' => $info->title,
            'description' => $info->description,
            'author' => $info->author,
            'version' => $info->version,
            'file' => $file,
            'sha256' => is_string($sha256) ? $sha256 : '',
            'size' => is_int($size) ? $size : 0,
        ];
    }

    /**
     * Files to pack, sorted: path inside the package => path on disk.
     *
     * @return array<string, string>
     */
    private static function files(string $source, string $type): array
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );

        $files = [];
        $total = 0;
        foreach ($iterator as $item) {
            if (!$item instanceof SplFileInfo) {
                continue;
            }
            $path = str_replace('\\', '/', $item->getPathname());
            $relative = substr($path, strlen($source) + 1);
            if (Package::isIgnored($relative)) {
                continue;
            }
            if ($item->isLink()) {
                throw new MarketplaceException(sprintf('"%s" is a symbolic link; packages may not contain links.', $relative));
            }
            if (!$item->isFile()) {
                continue;
            }
            if ($type === RegistryItem::THEME && Package::isForbiddenInTheme($relative)) {
                throw new MarketplaceException(sprintf('Themes may not contain PHP files ("%s").', $relative));
            }
            $total += $item->getSize() ?: 0;
            $files[$relative] = $path;
        }

        if (count($files) > Package::MAX_FILES) {
            throw new MarketplaceException(sprintf('The package would have more than %d files.', Package::MAX_FILES));
        }
        if ($total > Package::MAX_UNPACKED_BYTES) {
            throw new MarketplaceException('The package would be larger than the marketplace allows.');
        }
        ksort($files, SORT_STRING);

        return $files;
    }
}
