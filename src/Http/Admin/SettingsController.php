<?php

declare(strict_types=1);

namespace Zenith\Http\Admin;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Zenith\Domain\Exception\ValidationException;
use Zenith\Domain\Settings\SiteSettings;
use Zenith\Domain\Users\Permission;
use Zenith\Http\Admin\Support\AdminResponder;
use Zenith\Http\Auth\Guard;
use Zenith\Http\Middleware\Authenticate;
use ZiraPHP\Router\Attribute\Get;
use ZiraPHP\Router\Attribute\Middleware;
use ZiraPHP\Router\Attribute\Post;

/** General site settings: name, tagline and how many posts a page lists. */
#[Middleware(Authenticate::class)]
final class SettingsController
{
    public function __construct(
        private readonly AdminResponder $respond,
        private readonly SiteSettings $site,
    ) {
    }

    #[Get('/admin/settings', name: 'admin.settings')]
    public function edit(ServerRequestInterface $request): ResponseInterface
    {
        Guard::authorize($request, Permission::SETTINGS_MANAGE);

        return $this->respond->page($request, 'Settings/Index', ['settings' => $this->site->all()]);
    }

    #[Post('/admin/settings')]
    public function update(ServerRequestInterface $request): ResponseInterface
    {
        Guard::authorize($request, Permission::SETTINGS_MANAGE);

        try {
            $this->site->update(AdminResponder::input($request));
        } catch (ValidationException $e) {
            return $this->respond->invalid($e->errors());
        }

        return $this->respond->redirect('/admin/settings', 'Settings saved.');
    }
}
