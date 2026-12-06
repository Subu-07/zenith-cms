<?php

declare(strict_types=1);

namespace Zenith\Http\Admin;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Zenith\Domain\Exception\ValidationException;
use Zenith\Domain\Users\UserService;
use Zenith\Http\Admin\Support\AdminResponder;
use Zenith\Http\Auth\Guard;
use Zenith\Http\Middleware\Authenticate;
use ZiraPHP\Router\Attribute\Get;
use ZiraPHP\Router\Attribute\Middleware;
use ZiraPHP\Router\Attribute\Post;
use ZiraPHP\Security\Hashing\PasswordHasherInterface;

/** The signed-in user's own account. */
#[Middleware(Authenticate::class)]
final class ProfileController
{
    public function __construct(
        private readonly AdminResponder $respond,
        private readonly UserService $users,
        private readonly PasswordHasherInterface $hasher,
    ) {
    }

    #[Get('/admin/profile', name: 'admin.profile')]
    public function edit(ServerRequestInterface $request): ResponseInterface
    {
        return $this->respond->page($request, 'Profile', ['user' => Guard::userFrom($request)->summary()]);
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
}
