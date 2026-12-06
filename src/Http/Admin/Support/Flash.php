<?php

declare(strict_types=1);

namespace Zenith\Http\Admin\Support;

use Zenith\Infrastructure\Session\SessionInterface;

/** A one-time message shown on the next admin page, such as "Post saved". */
final class Flash
{
    private const SESSION_KEY = 'flash';

    public function __construct(private readonly SessionInterface $session)
    {
    }

    public function set(string $message, string $type = 'success'): void
    {
        $this->session->set(self::SESSION_KEY, ['type' => $type, 'message' => $message]);
    }

    /** @return array{type: string, message: string}|null */
    public function pull(): ?array
    {
        $flash = $this->session->pull(self::SESSION_KEY);
        if (!is_array($flash) || !is_string($flash['type'] ?? null) || !is_string($flash['message'] ?? null)) {
            return null;
        }

        return ['type' => $flash['type'], 'message' => $flash['message']];
    }
}
