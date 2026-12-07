<?php

declare(strict_types=1);

namespace Zenith\Extension\Marketplace;

use Zenith\Domain\Settings\Settings;
use Zenith\Extension\Plugins\PluginManager;
use Zenith\Extension\Plugins\PluginManifest;
use Zenith\Extension\Themes\ThemeManager;
use ZipArchive;

/**
 * Installs, updates and removes marketplace themes and plugins.
 *
 * A package is a zip with theme.json or plugin.json at its top (or inside one
 * top folder). Before anything is written to themes/ or plugins/:
 *
 * - the download must match the SHA-256 checksum in the registry;
 * - no entry may be an absolute path, contain "..", a backslash or be a
 *   symbolic link, and the package is limited in file count and size;
 * - themes may not contain PHP files;
 * - the manifest must be valid and its version must match the registry.
 *
 * The package is unpacked into var/marketplace first and moved into place in
 * one step; an update keeps the old folder until the new one is in place.
 * Only folders installed by the marketplace are ever replaced or removed.
 * Plugins are installed switched off: an administrator enables them.
 */
final class PackageInstaller
{
    /** Setting: "plugin/reading-time" => "1.0.0" for each package the marketplace installed. */
    public const SETTING = 'marketplace.installed';

    public const STATUS_AVAILABLE = 'available';
    public const STATUS_INSTALLED = 'installed';
    public const STATUS_UPDATE = 'update';
    public const STATUS_MANUAL = 'manual';

    public function __construct(
        private readonly HttpClient $http,
        private readonly ThemeManager $themes,
        private readonly PluginManager $plugins,
        private readonly Settings $settings,
        private readonly string $workDirectory,
    ) {
    }

    /** @return array<string, string> Package key ("theme/midnight") => installed version. */
    public function installed(): array
    {
        $installed = [];
        $value = $this->settings->get(self::SETTING);
        foreach (is_array($value) ? $value : [] as $key => $version) {
            if (is_string($key) && is_string($version)) {
                $installed[$key] = $version;
            }
        }

        return $installed;
    }

    /** The version of the theme or plugin in its folder, or null when there is no such folder. */
    public function localVersion(string $type, string $name): ?string
    {
        $local = $type === RegistryItem::THEME ? $this->themes->find($name) : $this->plugins->find($name);

        return $local?->version;
    }

    public function status(RegistryItem $item): string
    {
        $local = $this->localVersion($item->type, $item->name);
        if ($local === null) {
            return self::STATUS_AVAILABLE;
        }
        if (!isset($this->installed()[$item->key()])) {
            return self::STATUS_MANUAL;
        }

        return version_compare($item->version, $local, '>') ? self::STATUS_UPDATE : self::STATUS_INSTALLED;
    }

    /**
     * Install the item, or update it when an older version is installed.
     *
     * @return bool True for an update, false for a new install.
     * @throws MarketplaceException
     */
    public function install(RegistryItem $item, string $zenithVersion): bool
    {
        if (!class_exists(ZipArchive::class)) {
            throw new MarketplaceException('Installing needs the zip PHP extension.');
        }
        if (!$item->isCompatibleWith($zenithVersion)) {
            throw new MarketplaceException(sprintf('%s needs Zenith CMS %s or newer; this site runs %s.', $item->title, $item->zenith, $zenithVersion));
        }
        $status = $this->status($item);
        if ($status === self::STATUS_MANUAL) {
            throw new MarketplaceException(sprintf('A %s folder named "%s" already exists and was not installed from the marketplace. Remove or rename it to install this one.', $item->type, $item->name));
        }
        if ($status === self::STATUS_INSTALLED) {
            throw new MarketplaceException(sprintf('%s %s is already installed.', $item->title, $item->version));
        }

        try {
            $zip = $this->http->get($item->download, Package::MAX_DOWNLOAD_BYTES);
        } catch (MarketplaceException $e) {
            throw new MarketplaceException(sprintf('%s could not be downloaded: %s', $item->title, $e->getMessage()), 0, $e);
        }
        if (!hash_equals($item->sha256, hash('sha256', $zip))) {
            throw new MarketplaceException(sprintf('The download of %s does not match its checksum in the registry, so it was not installed. It may have been changed after it was listed.', $item->title));
        }

        $work = $this->workDirectory . '/' . bin2hex(random_bytes(8));
        if (!@mkdir($work . '/staging', 0775, true)) {
            throw new MarketplaceException(sprintf('Could not create %s. Let the web server write to var/.', $this->workDirectory));
        }

        try {
            file_put_contents($work . '/package.zip', $zip);
            $staged = $work . '/staging/' . $item->name;
            self::unpack($work . '/package.zip', $staged, $item->type);
            $this->checkManifest($item, $staged);
            $this->moveIntoPlace($staged, $item, $work);
        } finally {
            Package::deleteDirectory($work);
        }

        $installed = $this->installed();
        $installed[$item->key()] = $item->version;
        ksort($installed);
        $this->settings->set(self::SETTING, $installed);
        $this->refresh($item->type);

        return $status === self::STATUS_UPDATE;
    }

    /**
     * Delete a theme or plugin the marketplace installed.
     *
     * @throws MarketplaceException
     */
    public function remove(string $type, string $name): void
    {
        $key = $type . '/' . $name;
        if (!in_array($type, RegistryItem::TYPES, true) || !isset($this->installed()[$key])) {
            throw new MarketplaceException(sprintf('"%s" was not installed from the marketplace, so it is not removed here.', $name));
        }

        if ($type === RegistryItem::PLUGIN && $this->plugins->isEnabled($name)) {
            throw new MarketplaceException('Disable the plugin on the Plugins page first.');
        }
        if ($type === RegistryItem::THEME) {
            if ($this->themes->active()->name === $name) {
                throw new MarketplaceException('This is the active theme. Activate another theme first.');
            }
            foreach ($this->themes->all() as $theme) {
                if ($theme->parent === $name) {
                    throw new MarketplaceException(sprintf('The theme "%s" builds on this one. Remove it first.', $theme->title));
                }
            }
        }

        $directory = $this->directoryFor($type);
        $folder = realpath($directory . '/' . $name);
        $root = realpath($directory);
        if ($folder !== false && $root !== false && str_starts_with($folder, $root . DIRECTORY_SEPARATOR)) {
            Package::deleteDirectory($folder);
            if (is_dir($folder)) {
                throw new MarketplaceException(sprintf('Could not delete %s. Check that the web server may write to it.', $folder));
            }
        }

        $installed = $this->installed();
        unset($installed[$key]);
        $this->settings->set(self::SETTING, $installed);
        $this->refresh($type);
    }

    /**
     * Unpack a package zip into $target, checking every entry first.
     *
     * @throws MarketplaceException
     */
    public static function unpack(string $zipFile, string $target, string $type): void
    {
        $zip = new ZipArchive();
        if ($zip->open($zipFile, ZipArchive::RDONLY) !== true) {
            throw new MarketplaceException('The download is not a valid zip file.');
        }

        try {
            $entries = self::entries($zip);
            $manifest = Package::manifestFile($type);
            $prefix = self::rootPrefix(array_keys($entries), $manifest);

            if (!@mkdir($target, 0775, true) && !is_dir($target)) {
                throw new MarketplaceException('Could not create a folder to unpack the package in.');
            }
            foreach ($entries as $name => $entry) {
                if (!str_starts_with($name, $prefix)) {
                    throw new MarketplaceException(sprintf('The package has files outside its folder ("%s").', $name));
                }
                $relative = substr($name, strlen($prefix));
                if ($relative === '' || Package::isIgnored(rtrim($relative, '/'))) {
                    continue;
                }
                if ($type === RegistryItem::THEME && !$entry['directory'] && Package::isForbiddenInTheme($relative)) {
                    throw new MarketplaceException(sprintf('Themes may not contain PHP files ("%s").', $relative));
                }

                $path = $target . '/' . rtrim($relative, '/');
                if ($entry['directory']) {
                    if (!is_dir($path) && !@mkdir($path, 0775, true)) {
                        throw new MarketplaceException('Could not unpack the package.');
                    }
                    continue;
                }
                if (!is_dir(dirname($path)) && !@mkdir(dirname($path), 0775, true)) {
                    throw new MarketplaceException('Could not unpack the package.');
                }
                self::extractFile($zip, $entry['index'], $path, $entry['size']);
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Every entry, checked: name => index, size and whether it is a folder.
     *
     * @return array<string, array{index: int, size: int, directory: bool}>
     */
    private static function entries(ZipArchive $zip): array
    {
        if ($zip->numFiles > Package::MAX_FILES) {
            throw new MarketplaceException(sprintf('The package has more than %d files.', Package::MAX_FILES));
        }

        $entries = [];
        $total = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $stat = $zip->statIndex($index);
            if ($stat === false) {
                throw new MarketplaceException('The zip file is damaged.');
            }
            $name = $stat['name'];
            if (str_starts_with($name, '__MACOSX/')) {
                continue;
            }

            $segments = explode('/', rtrim($name, '/'));
            $unsafe = $name === '' || str_contains($name, '\\') || str_contains($name, "\0") || str_starts_with($name, '/')
                || preg_match('/^[A-Za-z]:/', $name) === 1
                || array_intersect($segments, ['', '.', '..']) !== [];
            if ($unsafe) {
                throw new MarketplaceException(sprintf('The package contains an unsafe path ("%s").', $name));
            }

            $opsys = 0;
            $attributes = 0;
            if ($zip->getExternalAttributesIndex($index, $opsys, $attributes)
                && $opsys === ZipArchive::OPSYS_UNIX && (($attributes >> 16) & 0170000) === 0120000) {
                throw new MarketplaceException(sprintf('The package contains a symbolic link ("%s").', $name));
            }

            $total += $stat['size'];
            if ($total > Package::MAX_UNPACKED_BYTES) {
                throw new MarketplaceException(sprintf('The package is larger than %d MB when unpacked.', intdiv(Package::MAX_UNPACKED_BYTES, 1024 * 1024)));
            }
            $entries[$name] = ['index' => $index, 'size' => $stat['size'], 'directory' => str_ends_with($name, '/')];
        }

        return $entries;
    }

    /**
     * "" when the manifest is at the top of the zip, "<folder>/" when the zip
     * holds a single folder with the manifest in it.
     *
     * @param list<string> $names
     */
    private static function rootPrefix(array $names, string $manifest): string
    {
        if (in_array($manifest, $names, true)) {
            return '';
        }

        $tops = array_unique(array_map(static fn (string $name): string => explode('/', $name)[0], $names));
        if (count($tops) === 1 && in_array($tops[0] . '/' . $manifest, $names, true)) {
            return $tops[0] . '/';
        }

        throw new MarketplaceException(sprintf('The package has no %s at its top.', $manifest));
    }

    /** Copy one file out of the zip, never writing more than its declared size. */
    private static function extractFile(ZipArchive $zip, int $index, string $path, int $size): void
    {
        $in = $zip->getStreamIndex($index);
        $out = @fopen($path, 'xb');
        if ($in === false || $out === false) {
            throw new MarketplaceException('Could not unpack the package.');
        }
        try {
            $written = stream_copy_to_stream($in, $out, $size + 1);
        } finally {
            fclose($in);
            fclose($out);
        }
        if ($written !== $size) {
            throw new MarketplaceException('The zip file is damaged: a file is not the size it claims.');
        }
    }

    private function checkManifest(RegistryItem $item, string $staged): void
    {
        if ($item->type === RegistryItem::PLUGIN) {
            $manifest = PluginManifest::read($staged);
            $errors = $manifest === null ? ['Its folder name is not a valid plugin name.'] : $manifest->errors;
            $version = $manifest?->version;
        } else {
            $theme = ThemeManager::read($staged);
            $errors = $theme === null ? ['Its folder name is not a valid theme name.'] : $theme->errors;
            if ($theme?->parent !== null && $this->themes->find($theme->parent) === null) {
                $errors[] = sprintf('It builds on the theme "%s", which is not installed.', $theme->parent);
            }
            $version = $theme?->version;
        }

        if ($errors !== []) {
            throw new MarketplaceException(sprintf('%s could not be installed: %s', $item->title, implode(' ', $errors)));
        }
        if ($version !== $item->version) {
            throw new MarketplaceException(sprintf('The package says it is version "%s", but the registry lists %s.', (string) $version, $item->version));
        }
    }

    private function moveIntoPlace(string $staged, RegistryItem $item, string $work): void
    {
        $directory = $this->directoryFor($item->type);
        if (!is_dir($directory) && !@mkdir($directory, 0775, true)) {
            throw new MarketplaceException(sprintf('Could not create %s.', $directory));
        }
        $target = $directory . '/' . $item->name;
        $backup = null;

        if (is_dir($target)) {
            $backup = $work . '/previous';
            if (!@rename($target, $backup)) {
                throw new MarketplaceException(sprintf('Could not replace %s. Check that the web server may write to it.', $target));
            }
        }
        if (!@rename($staged, $target)) {
            if ($backup !== null) {
                @rename($backup, $target);
            }
            throw new MarketplaceException(sprintf('Could not write to %s. Check that the web server may write to it.', $directory));
        }
    }

    private function directoryFor(string $type): string
    {
        return $type === RegistryItem::THEME ? $this->themes->directory() : $this->plugins->directory();
    }

    private function refresh(string $type): void
    {
        $type === RegistryItem::THEME ? $this->themes->refresh() : $this->plugins->refresh();
    }
}
