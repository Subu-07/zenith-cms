<?php

declare(strict_types=1);

namespace Zenith\Http\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Zenith\Domain\Users\Permission;
use Zenith\Http\Auth\Guard;
use ZiraPHP\Core\Http\Exception\HttpException;
use ZiraPHP\Impulse\Impulse;

/**
 * Lets only signed-in users with admin access through, and attaches the user
 * to the request under Guard::REQUEST_ATTRIBUTE. Others are sent to the
 * sign-in page.
 */
final class Authenticate implements MiddlewareInterface
{
    public const LOGIN_PATH = '/admin/login';

    public function __construct(
        private readonly Guard $guard,
        private readonly Impulse $impulse,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $user = $this->guard->user();
        if ($user === null) {
            return $this->impulse->location($request, self::LOGIN_PATH);
        }
        if (!$user->can(Permission::ADMIN_ACCESS)) {
            throw new HttpException(403, 'Forbidden');
        }

        return $handler->handle($request->withAttribute(Guard::REQUEST_ATTRIBUTE, $user));
    }
}
