<?php

declare(strict_types=1);

namespace Zenith\Http\Admin;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Zenith\Domain\Users\Permission;
use Zenith\Domain\Users\User;
use Zenith\Extension\Marketplace\MarketplaceException;
use Zenith\Extension\Marketplace\PackageInstaller;
use Zenith\Extension\Marketplace\Registry;
use Zenith\Extension\Marketplace\RegistryItem;
use Zenith\Extension\Plugins\PluginManager;
use Zenith\Extension\Themes\ThemeManager;
use Zenith\Http\Admin\Support\AdminResponder;
use Zenith\Http\Auth\Guard;
use Zenith\Http\Middleware\Authenticate;
use Zenith\Zenith;
use ZiraPHP\Core\Http\Exception\HttpException;
use ZiraPHP\Router\Attribute\Get;
use ZiraPHP\Router\Attribute\Middleware;
use ZiraPHP\Router\Attribute\Post;
use ZiraPHP\Router\Attribute\Prefix;
use ZiraPHP\ServiceProvider\Config\ConfigInterface;

/**
 * Browse the marketplace registry, and install, update and remove themes and
 * plugins from it. Installing needs zenith.marketplace.install; themes need
 * the "Manage themes" permission and plugins "Manage plugins".
 */
#[Prefix('/admin/marketplace', name: 'admin.marketplace.')]
#[Middleware(Authenticate::class)]
final class MarketplaceController
{
    private const TYPE = '{type:theme|plugin}';
    private const NAME = '{name:' . RegistryItem::NAME_PATTERN . '}';

    public function __construct(
        private readonly AdminResponder $respond,
        private readonly Registry $registry,
        private readonly PackageInstaller $installer,
        private readonly ThemeManager $themes,
        private readonly PluginManager $plugins,
        private readonly ConfigInterface $config,
    ) {
    }

    #[Get('', name: 'index')]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $user = $this->authorizeAny($request);
        $types = array_values(array_filter(RegistryItem::TYPES, fn (string $type): bool => $this->may($user, $type)));
        $items = array_values(array_filter($this->registry->items(), static fn (RegistryItem $item): bool => in_array($item->type, $types, true)));
        $fetchedAt = $this->registry->fetchedAt();

        return $this->respond->page($request, 'Marketplace/Index', [
            'items' => array_map(fn (RegistryItem $item): array => [
                'type' => $item->type,
                'name' => $item->name,
                'title' => $item->title,
                'description' => $item->description,
                'author' => $item->author,
                'version' => $item->version,
                'homepage' => $item->homepage,
                'license' => $item->license,
                'screenshot' => $item->screenshot,
                'released' => $item->released,
                'tags' => $item->tags,
                'zenith' => $item->zenith,
                'compatible' => $item->isCompatibleWith(Zenith::VERSION),
                'status' => $this->installer->status($item),
                'installedVersion' => $this->installer->localVersion($item->type, $item->name),
                'removable' => $this->removable($item),
            ], $items),
            'types' => $types,
            'canInstall' => $this->installEnabled(),
            'error' => $this->registry->error(),
            'fetchedAt' => $fetchedAt !== null ? date(DATE_ATOM, $fetchedAt) : null,
            'zenithVersion' => Zenith::VERSION,
        ]);
    }

    #[Post('/refresh', name: 'refresh')]
    public function refresh(ServerRequestInterface $request): ResponseInterface
    {
        $this->authorizeAny($request);
        $this->registry->items(refresh: true);
        $error = $this->registry->error();

        return $error === null
            ? $this->respond->redirect('/admin/marketplace', 'The marketplace list is up to date.')
            : $this->respond->redirect('/admin/marketplace', $error, 'error');
    }

    #[Post('/' . self::TYPE . '/' . self::NAME . '/install', name: 'install')]
    public function install(ServerRequestInterface $request, string $type, string $name): ResponseInterface
    {
        $this->authorize($request, $type);
        if (!$this->installEnabled()) {
            return $this->failed('Installing from the marketplace is switched off in the configuration (zenith.marketplace.install).', 403);
        }
        $item = $this->registry->find($type, $name);
        if ($item === null) {
            throw HttpException::notFound();
        }

        try {
            $updated = $this->installer->install($item, Zenith::VERSION);
        } catch (MarketplaceException $e) {
            return $this->failed($e->getMessage());
        }

        $message = match (true) {
            $updated => sprintf('%s was updated to %s.', $item->title, $item->version),
            $type === RegistryItem::PLUGIN => sprintf('%s was installed. Enable it on the Plugins page to use it.', $item->title),
            default => sprintf('%s was installed. Activate it on the Themes page to use it.', $item->title),
        };

        return $this->respond->redirect('/admin/marketplace', $message);
    }

    #[Post('/' . self::TYPE . '/' . self::NAME . '/remove', name: 'remove')]
    public function remove(ServerRequestInterface $request, string $type, string $name): ResponseInterface
    {
        $this->authorize($request, $type);
        if (!$this->installEnabled()) {
            return $this->failed('Installing from the marketplace is switched off in the configuration (zenith.marketplace.install).', 403);
        }

        try {
            $this->installer->remove($type, $name);
        } catch (MarketplaceException $e) {
            return $this->failed($e->getMessage());
        }

        return $this->respond->redirect('/admin/marketplace', sprintf('"%s" was removed.', $name));
    }

    private function failed(string $message, int $status = 422): ResponseInterface
    {
        return $this->respond->invalid(['marketplace' => $message], $status, $message);
    }

    private function removable(RegistryItem $item): bool
    {
        if (!isset($this->installer->installed()[$item->key()])) {
            return false;
        }
        if ($item->type === RegistryItem::PLUGIN) {
            return !$this->plugins->isEnabled($item->name);
        }
        if ($this->themes->active()->name === $item->name) {
            return false;
        }
        foreach ($this->themes->all() as $theme) {
            if ($theme->parent === $item->name) {
                return false;
            }
        }

        return true;
    }

    private function installEnabled(): bool
    {
        return $this->config->get('zenith.marketplace.install', true) === true;
    }

    private function enabled(): bool
    {
        return $this->config->get('zenith.marketplace.enabled', true) === true;
    }

    private function may(User $user, string $type): bool
    {
        return $user->can($type === RegistryItem::THEME ? Permission::THEMES_MANAGE : Permission::PLUGINS_MANAGE);
    }

    /** The marketplace page: open to users who manage themes or plugins. */
    private function authorizeAny(ServerRequestInterface $request): User
    {
        if (!$this->enabled()) {
            throw HttpException::notFound();
        }
        $user = Guard::userFrom($request);
        if (!$this->may($user, RegistryItem::THEME) && !$this->may($user, RegistryItem::PLUGIN)) {
            throw new HttpException(403, 'Forbidden');
        }

        return $user;
    }

    private function authorize(ServerRequestInterface $request, string $type): void
    {
        if (!$this->enabled()) {
            throw HttpException::notFound();
        }
        Guard::authorize($request, $type === RegistryItem::THEME ? Permission::THEMES_MANAGE : Permission::PLUGINS_MANAGE);
    }
}
