<?php

declare(strict_types=1);

namespace Zenith\Http\Admin;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Zenith\Domain\Exception\ValidationException;
use Zenith\Domain\Users\ApiToken;
use Zenith\Domain\Users\ApiTokenService;
use Zenith\Domain\Users\UserService;
use Zenith\Http\Admin\Support\AdminResponder;
use Zenith\Http\Auth\Guard;
use Zenith\Http\Middleware\Authenticate;
use Zenith\Infrastructure\Session\SessionInterface;
use ZiraPHP\Router\Attribute\Get;
use ZiraPHP\Router\Attribute\Middleware;
use ZiraPHP\Router\Attribute\Post;
use ZiraPHP\Security\Hashing\PasswordHasherInterface;

/** The signed-in user's own account and API tokens. */
#[Middleware(Authenticate::class)]
final class ProfileController
{
    /** A new token is kept here until the next profile page shows it, once. */
    private const NEW_TOKEN = 'zenith.new_api_token';

    public function __construct(
        private readonly AdminResponder $respond,
        private readonly UserService $users,
        private readonly PasswordHasherInterface $hasher,
        private readonly ApiTokenService $tokens,
        private readonly SessionInterface $session,
    ) {
    }

    #[Get('/admin/profile', name: 'admin.profile')]
    public function edit(ServerRequestInterface $request): ResponseInterface
    {
        $user = Guard::userFrom($request);
        $newToken = $this->session->pull(self::NEW_TOKEN);

        return $this->respond->page($request, 'Profile', [
            'user' => $user->summary(),
            'tokens' => array_map(static fn (ApiToken $token): array => [
                'id' => $token->id,
                'name' => $token->name,
                'prefix' => $token->prefix,
                'last_used_at' => $token->last_used_at?->format(DATE_ATOM),
                'created_at' => $token->created_at?->format(DATE_ATOM),
            ], $this->tokens->tokensOf($user)),
            'newToken' => is_string($newToken) ? $newToken : null,
            'maxTokens' => ApiTokenService::MAX_PER_USER,
        ]);
    }

    #[Post('/admin/profile')]
    public function update(ServerRequestInterface $request): ResponseInterface
    {
        $user = Guard::userFrom($request);
        $input = AdminResponder::input($request);
        $password = is_string($input['password'] ?? null) ? $input['password'] : '';

        // Changing the password needs the current one, so an unattended
        // browser cannot be used to take the account over.
        if ($password !== '') {
            $current = is_string($input['current_password'] ?? null) ? $input['current_password'] : '';
            if (!$this->hasher->verify($current, $user->password_hash)) {
                return $this->respond->invalid(['current_password' => 'Your current password is not correct.']);
            }
        }

        try {
            $this->users->updateProfile($user, [
                'name' => $input['name'] ?? null,
                'email' => $input['email'] ?? null,
                'password' => $password,
            ]);
        } catch (ValidationException $e) {
            return $this->respond->invalid($e->errors());
        }

        return $this->respond->redirect('/admin/profile', 'Your profile was saved.');
    }

    #[Post('/admin/profile/tokens', name: 'admin.profile.tokens.create')]
    public function createToken(ServerRequestInterface $request): ResponseInterface
    {
        $input = AdminResponder::input($request);
        try {
            ['plain' => $plain] = $this->tokens->create(
                Guard::userFrom($request),
                is_string($input['name'] ?? null) ? $input['name'] : '',
            );
        } catch (ValidationException $e) {
            return $this->respond->invalid($e->errors());
        }
        $this->session->set(self::NEW_TOKEN, $plain);

        return $this->respond->redirect('/admin/profile', 'Token created. Copy it now: it is shown only once.');
    }

    #[Post('/admin/profile/tokens/{id:\d+}/revoke', name: 'admin.profile.tokens.revoke')]
    public function revokeToken(ServerRequestInterface $request, int $id): ResponseInterface
    {
        $token = ApiToken::query()->where('id', $id)->where('user_id', Guard::userFrom($request)->id)->first();
        if ($token instanceof ApiToken) {
            $this->tokens->revoke($token);
        }

        return $this->respond->redirect('/admin/profile', 'The token was revoked. Apps that used it can no longer sign in.');
    }
}
