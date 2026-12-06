<?php

declare(strict_types=1);

namespace Zenith\Domain\Users\Exception;

final class TooManyLoginAttemptsException extends AuthenticationException
{
    public function __construct(public readonly int $retryAfterSeconds)
    {
        $minutes = max(1, (int) ceil($retryAfterSeconds / 60));

        parent::__construct(sprintf(
            'Too many sign-in attempts. Try again in %d minute%s.',
            $minutes,
            $minutes === 1 ? '' : 's',
        ));
    }
}
