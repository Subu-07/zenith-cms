<?php

declare(strict_types=1);

namespace Zenith\Extension\Marketplace;

/**
 * One theme or plugin in the marketplace registry, at its latest version.
 * Built only from validated data: fromArray() returns null for anything else.
 */
final class RegistryItem
{
    public const THEME = 'theme';
    public const PLUGIN = 'plugin';
    public const TYPES = [self::THEME, self::PLUGIN];

    public const NAME_PATTERN = '[a-z0-9][a-z0-9-]{0,63}';
    private const VERSION_PATTERN = '\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?';

    /** @param list<string> $tags */
    public function __construct(
        public readonly string $type,
        public readonly string $name,
        public readonly string $title,
        public readonly string $description,
        public readonly string $author,
        public readonly string $version,
        public readonly string $download,
        public readonly string $sha256,
        public readonly string $zenith = '0.1.0',
        public readonly ?string $homepage = null,
        public readonly ?string $license = null,
        public readonly ?string $screenshot = null,
        public readonly ?string $released = null,
        public readonly array $tags = [],
    ) {
    }

    /** "plugin/reading-time": unique across the registry. */
    public function key(): string
    {
        return $this->type . '/' . $this->name;
    }

    /** Whether this Zenith version is at least the one the item needs. */
    public function isCompatibleWith(string $zenithVersion): bool
    {
        return version_compare($zenithVersion, $this->zenith, '>=');
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): ?self
    {
        $text = static fn (string $key, int $max): ?string => is_string($data[$key] ?? null) && trim($data[$key]) !== '' && mb_strlen(trim($data[$key])) <= $max
            ? trim($data[$key])
            : null;
        $url = static function (string $key) use ($data): ?string {
            $value = $data[$key] ?? null;

            return is_string($value) && strlen($value) <= 500 && preg_match('~^https://[^\s"<>]+$~', $value) === 1 ? $value : null;
        };

        $type = $text('type', 10);
        $name = $text('name', 64);
        $title = $text('title', 100);
        $version = $text('version', 50);
        $download = $url('download');
        $sha256 = is_string($data['sha256'] ?? null) ? strtolower($data['sha256']) : '';
        $zenith = $text('zenith', 50) ?? '0.1.0';

        if ($type === null || !in_array($type, self::TYPES, true)
            || $name === null || preg_match('/^' . self::NAME_PATTERN . '$/', $name) !== 1
            || ($type === self::PLUGIN && ($name === 'theme' || str_starts_with($name, 'theme-')))
            || $title === null || $download === null
            || $version === null || preg_match('/^' . self::VERSION_PATTERN . '$/', $version) !== 1
            || preg_match('/^' . self::VERSION_PATTERN . '$/', $zenith) !== 1
            || preg_match('/^[0-9a-f]{64}$/', $sha256) !== 1) {
            return null;
        }

        $tags = [];
        foreach (is_array($data['tags'] ?? null) ? $data['tags'] : [] as $tag) {
            if (is_string($tag) && preg_match('/^[a-z0-9][a-z0-9-]{0,29}$/', $tag) === 1) {
                $tags[] = $tag;
            }
        }
        $released = is_string($data['released'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['released']) === 1 ? $data['released'] : null;

        return new self(
            type: $type,
            name: $name,
            title: $title,
            description: $text('description', 300) ?? '',
            author: $text('author', 100) ?? '',
            version: $version,
            download: $download,
            sha256: $sha256,
            zenith: $zenith,
            homepage: $url('homepage'),
            license: $text('license', 50),
            screenshot: $url('screenshot'),
            released: $released,
            tags: array_slice(array_values(array_unique($tags)), 0, 8),
        );
    }
}
