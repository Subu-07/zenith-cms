<?php

declare(strict_types=1);

namespace Zenith\Http\Admin;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Zenith\Domain\Exception\ValidationException;
use Zenith\Domain\Users\Permission;
use Zenith\Extension\Themes\Theme;
use Zenith\Extension\Themes\ThemeManager;
use Zenith\Http\Admin\Support\AdminResponder;
use Zenith\Http\Auth\Guard;
use Zenith\Http\Middleware\Authenticate;
use ZiraPHP\Router\Attribute\Get;
use ZiraPHP\Router\Attribute\Middleware;
use ZiraPHP\Router\Attribute\Post;
use ZiraPHP\Router\Attribute\Prefix;

/** Choose the site's theme. Themes are installed by copying them into themes/. */
#[Prefix('/admin/themes', name: 'admin.themes.')]
#[Middleware(Authenticate::class)]
final class ThemeController
{
    public function __construct(
        private readonly AdminResponder $respond,
        private readonly ThemeManager $themes,
    ) {
    }

    #[Get('', name: 'index')]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        Guard::authorize($request, Permission::THEMES_MANAGE);
        $active = $this->themes->active();

        return $this->respond->page($request, 'Themes/Index', [
            'themes' => array_values(array_map(fn (Theme $theme): array => [
                'name' => $theme->name,
                'title' => $theme->title,
                'description' => $theme->description,
                'version' => $theme->version,
                'author' => $theme->author,
                'parent' => $theme->parent !== null ? ($this->themes->find($theme->parent)->title ?? $theme->parent) : null,
                'screenshot' => $theme->screenshot() !== null ? '/themes/' . $theme->name . '/' . $theme->screenshot() : null,
                'active' => $theme->name === $active->name,
                'errors' => $theme->errors,
            ], $this->themes->all())),
        ]);
    }

    #[Post('/{name:' . ThemeManager::NAME_PATTERN . '}/activate', name: 'activate')]
    public function activate(ServerRequestInterface $request, string $name): ResponseInterface
    {
        Guard::authorize($request, Permission::THEMES_MANAGE);

        try {
            $theme = $this->themes->activate($name);
        } catch (ValidationException $e) {
            return $this->respond->invalid($e->errors(), message: $e->errors()['theme'] ?? 'This theme cannot be used.');
        }

        return $this->respond->redirect('/admin/themes', sprintf('The site now uses the "%s" theme.', $theme->title));
    }
}
