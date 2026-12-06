<?php

declare(strict_types=1);

namespace Zenith\Infrastructure\Session;

use RuntimeException;

/**
 * PHP's own session, started on first use. Data lives under one key so it
 * does not clash with other users of $_SESSION, such as the CSRF tokens.
 */
final class NativeSession implements SessionInterface
{
    private const ROOT = '_zenith';

    /**
     * Apply the cookie settings. Must run before anything starts the session,
     * so the service provider calls it while registering services.
     */
    public static function configure(string $name, int $lifetime, ?bool $secure, string $sameSite): void
    {
        if (session_status() !== PHP_SESSION_NONE || headers_sent()) {
            return;
        }

        $https = ($_SERVER['HTTPS'] ?? '') !== '' && strtolower((string) $_SERVER['HTTPS']) !== 'off';
        session_name($name);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_set_cookie_params([
            'lifetime' => $lifetime,
            'path' => '/',
            'secure' => $secure ?? $https,
            'httponly' => true,
            'samesite' => match (strtolower($sameSite)) {
                'strict' => 'Strict',
                'none' => 'None',
                default => 'Lax',
            },
        ]);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $data = $this->data();

        return array_key_exists($key, $data) ? $data[$key] : $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->start();
        $data = $this->data();
        $data[$key] = $value;
        $_SESSION[self::ROOT] = $data;
    }

    public function remove(string $key): void
    {
        $this->start();
        $data = $this->data();
        unset($data[$key]);
        $_SESSION[self::ROOT] = $data;
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $this->get($key, $default);
        $this->remove($key);

        return $value;
    }

    public function regenerate(): void
    {
        $this->start();
        session_regenerate_id(true);
    }

    public function invalidate(): void
    {
        $this->start();
        $_SESSION = [];
        session_regenerate_id(true);
    }

    /** @return array<string, mixed> */
    private function data(): array
    {
        $this->start();
        $data = $_SESSION[self::ROOT] ?? [];

        /** @var array<string, mixed> */
        return is_array($data) ? $data : [];
    }

    private function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        if (session_status() === PHP_SESSION_DISABLED) {
            throw new RuntimeException('PHP sessions are disabled; Zenith needs them for signing in.');
        }
        if (!session_start()) {
            throw new RuntimeException('Cannot start the session.');
        }
    }
}
