<?php

declare(strict_types=1);

namespace Zenith\Extension\Marketplace;

use JsonException;

/**
 * The marketplace's list of themes and plugins: registry.json, published by
 * the zenith-marketplace repository. The list is cached in a file for an hour,
 * and a stale copy is used when the registry cannot be reached.
 */
final class Registry
{
    private const MAX_BYTES = 2 * 1024 * 1024;

    /** @var list<RegistryItem>|null */
    private ?array $items = null;

    private ?string $error = null;

    private ?int $fetchedAt = null;

    public function __construct(
        private readonly HttpClient $http,
        private readonly string $url,
        private readonly string $cacheFile,
        private readonly int $cacheSeconds = 3600,
    ) {
    }

    /**
     * Every valid item, sorted by title. Invalid entries are skipped, so one
     * bad entry cannot hide the rest.
     *
     * @return list<RegistryItem>
     */
    public function items(bool $refresh = false): array
    {
        if ($this->items !== null && !$refresh) {
            return $this->items;
        }

        $cached = $this->readCache();
        if (!$refresh && $cached !== null && $cached['fetched_at'] > time() - $this->cacheSeconds) {
            $this->fetchedAt = $cached['fetched_at'];

            return $this->items = self::parse($cached['body']);
        }

        try {
            $body = $this->http->get($this->url, self::MAX_BYTES);
            $items = self::parse($body, strict: true);
            $this->writeCache($body);
            $this->fetchedAt = time();
            $this->error = null;

            return $this->items = $items;
        } catch (MarketplaceException $e) {
            $this->error = $e->getMessage();
            if ($cached !== null) {
                $this->fetchedAt = $cached['fetched_at'];

                return $this->items = self::parse($cached['body']);
            }

            return $this->items = [];
        }
    }

    public function find(string $type, string $name): ?RegistryItem
    {
        foreach ($this->items() as $item) {
            if ($item->type === $type && $item->name === $name) {
                return $item;
            }
        }

        return null;
    }

    /** Why the registry could not be loaded the last time, or null. */
    public function error(): ?string
    {
        return $this->error;
    }

    /** When the list in use was downloaded (Unix time), or null when there is none. */
    public function fetchedAt(): ?int
    {
        return $this->fetchedAt;
    }

    /**
     * @return list<RegistryItem>
     * @throws MarketplaceException In strict mode, when the body is not a registry.
     */
    private static function parse(string $body, bool $strict = false): array
    {
        try {
            $data = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $data = null;
        }
        if (!is_array($data) || !is_array($data['items'] ?? null)) {
            if ($strict) {
                throw new MarketplaceException('The marketplace registry is not valid JSON with an "items" list.');
            }

            return [];
        }

        $items = [];
        foreach ($data['items'] as $entry) {
            $item = is_array($entry) ? RegistryItem::fromArray($entry) : null;
            if ($item !== null) {
                $items[$item->key()] ??= $item;
            }
        }
        usort($items, static fn (RegistryItem $a, RegistryItem $b): int => strcasecmp($a->title, $b->title));

        return $items;
    }

    /** @return array{fetched_at: int, body: string}|null */
    private function readCache(): ?array
    {
        if (!is_file($this->cacheFile)) {
            return null;
        }
        $body = @file_get_contents($this->cacheFile);
        $fetchedAt = @filemtime($this->cacheFile);

        return is_string($body) && $fetchedAt !== false ? ['fetched_at' => $fetchedAt, 'body' => $body] : null;
    }

    private function writeCache(string $body): void
    {
        $directory = dirname($this->cacheFile);
        if (!is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }
        @file_put_contents($this->cacheFile, $body, LOCK_EX);
    }
}
