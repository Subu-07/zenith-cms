<?php

declare(strict_types=1);

namespace Zenith\Domain\Users\Exception;

use RuntimeException;

/** A sign-in that failed. The message is safe to show: it never says which part was wrong. */
class AuthenticationException extends RuntimeException
{
    public static function invalidCredentials(): self
    {
        return new self('These credentials do not match an active account.');
    }
}
