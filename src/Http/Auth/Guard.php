<?php

declare(strict_types=1);

namespace Zenith\Http\Auth;

use Psr\Http\Message\ServerRequestInterface;
use Zenith\Domain\Users\User;
use Zenith\Infrastructure\Session\SessionInterface;
use ZiraPHP\Core\Http\Exception\HttpException;
use ZiraPHP\Security\Csrf\CsrfTokenManager;

/** Keeps track of the signed-in user in the session. */
final class Guard
{
    /** The request attribute Authenticate puts the signed-in User under. */
    public const REQUEST_ATTRIBUTE = 'zenith.user';

    private const SESSION_KEY = 'auth.user_id';

    public function __construct(
        private readonly SessionInterface $session,
        private readonly CsrfTokenManager $csrf,
    ) {
    }

    /** The signed-in user, with their role loaded; null when nobody is signed in or the account was disabled. */
    public function user(): ?User
    {
        $id = $this->session->get(self::SESSION_KEY);
        if (!is_int($id)) {
            return null;
        }

        $user = User::with('role')->find($id);
        if (!$user instanceof User || !$user->isActive()) {
            $this->session->remove(self::SESSION_KEY);

            return null;
        }

        return $user;
    }

    public function login(User $user): void
    {
        $this->session->regenerate();
        $this->session->set(self::SESSION_KEY, $user->id);
        $this->csrf->refreshToken();
    }

    public function logout(): void
    {
        $this->session->invalidate();
        $this->csrf->refreshToken();
    }

    /** The user Authenticate attached to the request. */
    public static function userFrom(ServerRequestInterface $request): User
    {
        $user = $request->getAttribute(self::REQUEST_ATTRIBUTE);
        if (!$user instanceof User) {
            throw new HttpException(401, 'Unauthorized');
        }

        return $user;
    }

    /** @throws HttpException 403 when the signed-in user lacks the permission. */
    public static function authorize(ServerRequestInterface $request, string $permission): User
    {
        $user = self::userFrom($request);
        if (!$user->can($permission)) {
            throw new HttpException(403, 'Forbidden');
        }

        return $user;
    }
}
