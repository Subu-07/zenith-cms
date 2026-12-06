<?php

declare(strict_types=1);

namespace Zenith\Domain\Users;

use DateTimeImmutable;
use Zenith\Domain\Users\Exception\AuthenticationException;
use Zenith\Domain\Users\Exception\TooManyLoginAttemptsException;
use ZiraPHP\Security\Hashing\PasswordHasherInterface;

/**
 * Checks credentials. Keeping the signed-in user in the session is the HTTP
 * layer's job (Zenith\Http\Auth\Guard).
 */
final class AuthService
{
    /**
     * A hash of a random password, verified when the email is unknown, so a
     * failed sign-in takes as long whether or not the account exists.
     */
    private ?string $dummyHash = null;

    public function __construct(
        private readonly PasswordHasherInterface $hasher,
        private readonly LoginThrottle $throttle,
    ) {
    }

    /**
     * @throws TooManyLoginAttemptsException When this email and IP address are locked out.
     * @throws AuthenticationException When the credentials are wrong, or the account is disabled.
     */
    public function attempt(string $email, string $password, string $ip): User
    {
        $key = LoginThrottle::key($email, $ip);
        $lockedFor = $this->throttle->lockedFor($key);
        if ($lockedFor > 0) {
            throw new TooManyLoginAttemptsException($lockedFor);
        }

        $user = User::findByEmail($email);
        $valid = $user !== null
            ? $this->hasher->verify($password, $user->password_hash)
            : $this->hasher->verify($password, $this->dummyHash ??= $this->hasher->hash(bin2hex(random_bytes(16))));

        if ($user === null || !$valid || !$user->isActive()) {
            $this->throttle->hit($key);
            throw AuthenticationException::invalidCredentials();
        }

        $this->throttle->clear($key);
        if ($this->hasher->needsRehash($user->password_hash)) {
            $user->forceFill(['password_hash' => $this->hasher->hash($password)]);
        }
        $user->forceFill(['last_login_at' => new DateTimeImmutable()]);
        $user->save();

        return $user;
    }
}
