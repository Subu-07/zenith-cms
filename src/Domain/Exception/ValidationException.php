<?php

declare(strict_types=1);

namespace Zenith\Domain\Exception;

use RuntimeException;

/** Input that breaks a domain rule, with one message per field. */
final class ValidationException extends RuntimeException
{
    /** @param array<string, string> $errors field => message */
    public function __construct(private readonly array $errors)
    {
        parent::__construct('The given data is invalid.');
    }

    /** @param array<string, string> $errors */
    public static function throwIfAny(array $errors): void
    {
        if ($errors !== []) {
            throw new self($errors);
        }
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }
}
