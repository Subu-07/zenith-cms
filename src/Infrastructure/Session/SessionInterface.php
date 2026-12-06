<?php

declare(strict_types=1);

namespace Zenith\Infrastructure\Session;

/** Data kept for one visitor between requests. */
interface SessionInterface
{
    public function get(string $key, mixed $default = null): mixed;

    public function set(string $key, mixed $value): void;

    public function remove(string $key): void;

    /** Read a value and remove it, for one-time messages. */
    public function pull(string $key, mixed $default = null): mixed;

    /** A new session id with the same data. Call it on sign-in, against session fixation. */
    public function regenerate(): void;

    /** Remove all data and start over with a new id. Call it on sign-out. */
    public function invalidate(): void;
}
