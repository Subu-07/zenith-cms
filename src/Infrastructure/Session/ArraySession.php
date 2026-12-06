<?php

declare(strict_types=1);

namespace Zenith\Infrastructure\Session;

/** A session that lives in memory: for tests and the console. */
final class ArraySession implements SessionInterface
{
    /** @var array<string, mixed> */
    private array $data = [];

    private int $generation = 0;

    public function get(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->data) ? $this->data[$key] : $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
    }

    public function remove(string $key): void
    {
        unset($this->data[$key]);
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $this->get($key, $default);
        $this->remove($key);

        return $value;
    }

    public function regenerate(): void
    {
        ++$this->generation;
    }

    public function invalidate(): void
    {
        $this->data = [];
        ++$this->generation;
    }

    /** How often the id changed; lets tests check that sign-in regenerates it. */
    public function generation(): int
    {
        return $this->generation;
    }
}
