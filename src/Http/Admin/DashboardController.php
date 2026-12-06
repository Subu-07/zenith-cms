<?php

declare(strict_types=1);

namespace Zenith\Http\Admin;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Zenith\Domain\Users\Permission;
use Zenith\Domain\Users\User;
use Zenith\Http\Admin\Support\AdminResponder;
use Zenith\Http\Auth\Guard;
use Zenith\Http\Middleware\Authenticate;
use ZiraPHP\Router\Attribute\Get;
use ZiraPHP\Router\Attribute\Middleware;

#[Middleware(Authenticate::class)]
final class DashboardController
{
    public function __construct(private readonly AdminResponder $respond)
    {
    }

    #[Get('/admin', name: 'admin.dashboard')]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $user = Guard::userFrom($request);

        return $this->respond->page($request, 'Dashboard', [
            'stats' => $user->can(Permission::USERS_MANAGE)
                ? ['users' => User::query()->count(), 'active_users' => User::query()->where('status', User::STATUS_ACTIVE)->count()]
                : null,
            'system' => [
                'php' => PHP_VERSION,
                'database' => (new User())->getConnection()->getDriverName(),
            ],
        ]);
    }
}
