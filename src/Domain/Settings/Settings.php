<?php

declare(strict_types=1);

namespace Zenith\Domain\Settings;

use Throwable;
use ZiraPHP\Orm\Connection;

/**
 * Site settings stored in the database as JSON, such as the active theme
 * and the enabled plugins. All settings are read with one query, the first
 * time one is needed.
 *
 * Before the database is installed there is no settings table: reads then
 * return the defaults, so "zenith:install" can still boot the application.
 */
final class Settings
{
    /** @var array<string, mixed>|null */
    private ?array $values = null;

    public function __construct(private readonly Connection $connection)
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $values = $this->load();

        return array_key_exists($key, $values) ? $values[$key] : $default;
    }

    public function string(string $key, string $default = ''): string
    {
        $value = $this->get($key);

        return is_string($value) ? $value : $default;
    }

    /** @return list<string> */
    public function strings(string $key): array
    {
        $value = $this->get($key);

        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }

    public function set(string $key, mixed $value): void
    {
        $this->connection->table('settings')->updateOrInsert(
            ['key' => $key],
            ['value' => json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)],
        );
        $this->values = [...$this->load(), $key => $value];
    }

    public function forget(string $key): void
    {
        $this->connection->table('settings')->where('key', $key)->delete();
        $values = $this->load();
        unset($values[$key]);
        $this->values = $values;
    }

    /** @return array<string, mixed> */
    private function load(): array
    {
        if ($this->values !== null) {
            return $this->values;
        }

        try {
            $rows = $this->connection->table('settings')->pluck('value', 'key');
        } catch (Throwable) {
            // Not installed yet. Nothing is remembered, so the next read tries again.
            return [];
        }

        $values = [];
        foreach ($rows as $key => $json) {
            $values[(string) $key] = is_string($json) ? json_decode($json, true) : null;
        }

        return $this->values = $values;
    }
}
