<?php

declare(strict_types=1);

namespace Zenith\Extension\Plugins;

use JsonException;

/**
 * What plugins/<name>/plugin.json says about a plugin:
 *
 *     {
 *         "title": "Reading time",
 *         "description": "Shows how long a post takes to read.",
 *         "version": "1.0.0",
 *         "author": "Zenith CMS",
 *         "class": "Zenith\\Plugins\\ReadingTime\\ReadingTimePlugin",
 *         "autoload": { "psr-4": { "Zenith\\Plugins\\ReadingTime\\": "src/" } }
 *     }
 *
 * A plugin with its own Composer dependencies may ship vendor/autoload.php
 * instead of (or as well as) "autoload".
 */
final class PluginManifest
{
    public const NAME_PATTERN = '[a-z0-9][a-z0-9-]{0,63}';

    /**
     * @param array<string, string> $psr4 Namespace prefix => absolute folder.
     * @param list<string> $errors Why the plugin cannot be loaded; empty when it can.
     */
    public function __construct(
        public readonly string $name,
        public readonly string $title,
        public readonly string $description,
        public readonly string $version,
        public readonly string $author,
        public readonly string $path,
        public readonly ?string $class,
        public readonly array $psr4 = [],
        public readonly array $errors = [],
    ) {
    }

    public function isValid(): bool
    {
        return $this->errors === [];
    }

    /** Read plugins/<name>/plugin.json; null when the folder name is not a valid plugin name. */
    public static function read(string $path): ?self
    {
        $path = rtrim(str_replace('\\', '/', $path), '/');
        $name = basename($path);
        if (preg_match('/^' . self::NAME_PATTERN . '$/', $name) !== 1) {
            return null;
        }

        $errors = [];
        try {
            $data = json_decode((string) file_get_contents($path . '/plugin.json'), true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $data = [];
            $errors[] = 'plugin.json is not valid JSON: ' . $e->getMessage() . '.';
        }
        $data = is_array($data) ? $data : [];
        $text = static fn (string $key, string $default = ''): string => is_string($data[$key] ?? null) ? trim($data[$key]) : $default;

        if ($name === 'theme' || str_starts_with($name, 'theme-')) {
            // Their Twig namespaces would clash with the theme's.
            $errors[] = 'Plugin folders may not be called "theme" or start with "theme-".';
        }

        $class = $text('class');
        if ($class === '' && $errors === []) {
            $errors[] = 'plugin.json does not name the plugin "class".';
        } elseif ($class !== '' && preg_match('/^\\\\?[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $class) !== 1) {
            $errors[] = sprintf('"%s" is not a valid class name.', $class);
        }

        $psr4 = [];
        $autoload = $data['autoload']['psr-4'] ?? [];
        foreach (is_array($autoload) ? $autoload : [] as $prefix => $folder) {
            $root = realpath($path);
            $absolute = is_string($folder) ? realpath($path . '/' . $folder) : false;
            if (!is_string($prefix) || $prefix === '' || $root === false || $absolute === false || !is_dir($absolute)
                || ($absolute !== $root && !str_starts_with($absolute, $root . DIRECTORY_SEPARATOR))) {
                $errors[] = sprintf('The autoload folder for "%s" does not exist inside the plugin.', (string) $prefix);
                continue;
            }
            $psr4[trim($prefix, '\\') . '\\'] = $absolute;
        }

        return new self(
            name: $name,
            title: $text('title', $name),
            description: $text('description'),
            version: $text('version'),
            author: $text('author'),
            path: $path,
            class: $class === '' ? null : ltrim($class, '\\'),
            psr4: $psr4,
            errors: $errors,
        );
    }
}
