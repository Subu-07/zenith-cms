<?php

declare(strict_types=1);

namespace Zenith\Http\Admin;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Zenith\Domain\Users\AuthService;
use Zenith\Domain\Users\Exception\AuthenticationException;
use Zenith\Domain\Users\Exception\TooManyLoginAttemptsException;
use Zenith\Domain\Users\Permission;
use Zenith\Http\Admin\Support\AdminResponder;
use Zenith\Http\Auth\Guard;
use Zenith\Http\Middleware\Authenticate;
use ZiraPHP\Impulse\Impulse;
use ZiraPHP\Router\Attribute\Get;
use ZiraPHP\Router\Attribute\Post;
use ZiraPHP\Router\Attribute\Prefix;

#[Prefix('/admin', name: 'admin.')]
final class AuthController
{
    public function __construct(
        private readonly Guard $guard,
        private readonly AuthService $auth,
        private readonly AdminResponder $respond,
        private readonly Impulse $impulse,
    ) {
    }

    #[Get('/login', name: 'login')]
    public function showLogin(ServerRequestInterface $request): ResponseInterface
    {
        if ($this->guard->user()?->can(Permission::ADMIN_ACCESS) === true) {
            return $this->impulse->location($request, '/admin');
        }

        return $this->respond->page($request, 'Auth/Login');
    }

    #[Post('/login')]
    public function login(ServerRequestInterface $request): ResponseInterface
    {
        $input = AdminResponder::input($request);
        $email = is_string($input['email'] ?? null) ? $input['email'] : '';
        $password = is_string($input['password'] ?? null) ? $input['password'] : '';
        if (trim($email) === '' || $password === '') {
            return $this->respond->invalid(array_filter([
                'email' => trim($email) === '' ? 'Enter your email address.' : null,
                'password' => $password === '' ? 'Enter your password.' : null,
            ]));
        }

        $ip = $request->getServerParams()['REMOTE_ADDR'] ?? 'unknown';
        try {
            $user = $this->auth->attempt($email, $password, is_string($ip) ? $ip : 'unknown');
        } catch (TooManyLoginAttemptsException $e) {
            return $this->respond->invalid(['email' => $e->getMessage()], 429, $e->getMessage());
        } catch (AuthenticationException $e) {
            return $this->respond->invalid(['email' => $e->getMessage()], 422, $e->getMessage());
        }

        if (!$user->can(Permission::ADMIN_ACCESS)) {
            $message = 'Your account does not have access to the admin panel.';

            return $this->respond->invalid(['email' => $message], 403, $message);
        }

        $this->guard->login($user);

        return $this->respond->redirect('/admin');
    }

    #[Post('/logout', name: 'logout')]
    public function logout(): ResponseInterface
    {
        $this->guard->logout();

        return $this->respond->redirect(Authenticate::LOGIN_PATH);
    }
}
