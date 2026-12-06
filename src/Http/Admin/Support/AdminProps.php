<?php

declare(strict_types=1);

namespace Zenith\Http\Admin\Support;

use Psr\Http\Message\ServerRequestInterface;
use Zenith\Domain\Users\User;
use Zenith\Http\Auth\Guard;
use Zenith\Zenith;
use ZiraPHP\Impulse\SharedPropsInterface;
use ZiraPHP\Security\Csrf\CsrfTokenManager;
use ZiraPHP\ServiceProvider\Config\ConfigInterface;

/** Props every admin page gets: the site, the signed-in user, the menu, the CSRF token and flash messages. */
final class AdminProps implements SharedPropsInterface
{
    public function __construct(
        private readonly ConfigInterface $config,
        private readonly CsrfTokenManager $csrf,
        private readonly AdminMenu $menu,
        private readonly Flash $flash,
    ) {
    }

    public function props(ServerRequestInterface $request): array
    {
        $user = $request->getAttribute(Guard::REQUEST_ATTRIBUTE);
        $user = $user instanceof User ? $user : null;

        return [
            'app' => [
                'name' => $this->config->string('app.name', 'Zenith CMS'),
                'version' => Zenith::VERSION,
            ],
            'auth' => $user === null ? null : [
                'user' => $user->summary(),
                'permissions' => $user->roleModel()?->permissionList() ?? [],
            ],
            'menu' => $user === null ? [] : $this->menu->for($user),
            'csrf' => $this->csrf->getToken(),
            'flash' => $this->flash->pull(),
        ];
    }
}
