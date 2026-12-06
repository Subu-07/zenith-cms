<?php

declare(strict_types=1);

namespace Zenith\Domain\Users;

use ZiraPHP\Orm\Connection;

/**
 * Counts failed sign-ins per key (email address + IP address) in the
 * login_attempts table and locks the key out after too many.
 */
final class LoginThrottle
{
    private const TABLE = 'login_attempts';

    public function __construct(
        private readonly Connection $connection,
        private readonly int $maxAttempts = 5,
        private readonly int $lockoutSeconds = 900,
    ) {
    }

    public static function key(string $email, string $ip): string
    {
        return hash('sha256', User::normalizeEmail($email) . '|' . $ip);
    }

    /** Seconds until the key may try again, or 0 when it is not locked out. */
    public function lockedFor(string $key, ?int $now = null): int
    {
        $now ??= time();
        $row = $this->connection->table(self::TABLE)->where('throttle_key', $key)->first();
        if ($row === null) {
            return 0;
        }
        $lockedUntil = (int) ($row['locked_until'] ?? 0);

        return $lockedUntil > $now ? $lockedUntil - $now : 0;
    }

    public function hit(string $key, ?int $now = null): void
    {
        $now ??= time();
        $table = $this->connection->table(self::TABLE);
        $row = (clone $table)->where('throttle_key', $key)->first();

        // Attempts older than the lockout window no longer count.
        $attempts = 1;
        if ($row !== null && (int) ($row['last_attempt_at'] ?? 0) > $now - $this->lockoutSeconds) {
            $attempts = (int) ($row['attempts'] ?? 0) + 1;
        }
        $values = [
            'attempts' => $attempts,
            'last_attempt_at' => $now,
            'locked_until' => $attempts >= $this->maxAttempts ? $now + $this->lockoutSeconds : 0,
        ];

        if ($row === null) {
            $table->insert(['throttle_key' => $key, ...$values]);
        } else {
            $table->where('throttle_key', $key)->update($values);
        }
    }

    public function clear(string $key): void
    {
        $this->connection->table(self::TABLE)->where('throttle_key', $key)->delete();
    }
}
