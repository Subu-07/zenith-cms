<?php

declare(strict_types=1);

namespace Zenith\Http\Admin;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Zenith\Domain\Exception\ValidationException;
use Zenith\Domain\Users\Permission;
use Zenith\Extension\Plugins\PluginManager;
use Zenith\Extension\Plugins\PluginManifest;
use Zenith\Http\Admin\Support\AdminResponder;
use Zenith\Http\Auth\Guard;
use Zenith\Http\Middleware\Authenticate;
use ZiraPHP\Router\Attribute\Get;
use ZiraPHP\Router\Attribute\Middleware;
use ZiraPHP\Router\Attribute\Post;
use ZiraPHP\Router\Attribute\Prefix;

/**
 * Turn plugins on and off. Plugins are installed by copying them into
 * plugins/; uploading code through the admin panel is not offered.
 */
#[Prefix('/admin/plugins', name: 'admin.plugins.')]
#[Middleware(Authenticate::class)]
final class PluginController
{
    public function __construct(
        private readonly AdminResponder $respond,
        private readonly PluginManager $plugins,
    ) {
    }

    #[Get('', name: 'index')]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        Guard::authorize($request, Permission::PLUGINS_MANAGE);
        $failures = $this->plugins->failures();
        $loaded = $this->plugins->loaded();

        return $this->respond->page($request, 'Plugins/Index', [
            'plugins' => array_values(array_map(fn (PluginManifest $plugin): array => [
                'name' => $plugin->name,
                'title' => $plugin->title,
                'description' => $plugin->description,
                'version' => $plugin->version,
                'author' => $plugin->author,
                'enabled' => $this->plugins->isEnabled($plugin->name),
                'locked' => $this->plugins->isLocked($plugin->name),
                // Enabled since this request started: it loads from the next request on.
                'running' => in_array($plugin->name, $loaded, true),
                'errors' => $plugin->errors,
                'failure' => $failures[$plugin->name] ?? null,
            ], $this->plugins->all())),
        ]);
    }

    #[Post('/{name:' . PluginManifest::NAME_PATTERN . '}/enable', name: 'enable')]
    public function enable(ServerRequestInterface $request, string $name): ResponseInterface
    {
        Guard::authorize($request, Permission::PLUGINS_MANAGE);

        try {
            $plugin = $this->plugins->enable($name);
        } catch (ValidationException $e) {
            return $this->respond->invalid($e->errors(), message: $e->errors()['plugin'] ?? 'This plugin cannot be enabled.');
        }

        return $this->respond->redirect('/admin/plugins', sprintf('"%s" was enabled.', $plugin->title));
    }

    #[Post('/{name:' . PluginManifest::NAME_PATTERN . '}/disable', name: 'disable')]
    public function disable(ServerRequestInterface $request, string $name): ResponseInterface
    {
        Guard::authorize($request, Permission::PLUGINS_MANAGE);

        try {
            $plugin = $this->plugins->disable($name);
        } catch (ValidationException $e) {
            return $this->respond->invalid($e->errors(), message: $e->errors()['plugin'] ?? 'This plugin cannot be disabled.');
        }

        return $this->respond->redirect('/admin/plugins', sprintf('"%s" was disabled.', $plugin->title));
    }
}
