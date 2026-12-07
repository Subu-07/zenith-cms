<?php

declare(strict_types=1);

namespace Zenith\Http\Admin\Support;

use Zenith\Domain\Users\Permission;
use Zenith\Domain\Users\User;

/**
 * The admin panel's navigation. Plugins add their own entries with add().
 */
final class AdminMenu
{
    /** @var array<string, array{label: string, href: string, icon: string, permission: string, order: int}> */
    private array $items = [];

    public function __construct()
    {
        $this->add('dashboard', 'Dashboard', '/admin', 'home', Permission::ADMIN_ACCESS, 0);
        $this->add('posts', 'Posts', '/admin/posts', 'post', Permission::POSTS_CREATE, 10);
        $this->add('pages', 'Pages', '/admin/pages', 'page', Permission::PAGES_MANAGE, 20);
        $this->add('taxonomy', 'Categories & tags', '/admin/taxonomy', 'tag', Permission::TAXONOMY_MANAGE, 30);
        $this->add('media', 'Media', '/admin/media', 'media', Permission::MEDIA_UPLOAD, 40);
        $this->add('themes', 'Themes', '/admin/themes', 'theme', Permission::THEMES_MANAGE, 60);
        $this->add('plugins', 'Plugins', '/admin/plugins', 'plugin', Permission::PLUGINS_MANAGE, 70);
        $this->add('marketplace', 'Marketplace', '/admin/marketplace', 'store', Permission::PLUGINS_MANAGE, 75);
        $this->add('users', 'Users', '/admin/users', 'users', Permission::USERS_MANAGE, 80);
        $this->add('settings', 'Settings', '/admin/settings', 'settings', Permission::SETTINGS_MANAGE, 90);
    }

    /** Add or replace an entry. Lower $order comes first. */
    public function add(string $key, string $label, string $href, string $icon, string $permission, int $order = 50): void
    {
        $this->items[$key] = [
            'label' => $label,
            'href' => $href,
            'icon' => $icon,
            'permission' => $permission,
            'order' => $order,
        ];
    }

    public function remove(string $key): void
    {
        unset($this->items[$key]);
    }

    /** @return list<array{key: string, label: string, href: string, icon: string}> The entries this user may see. */
    public function for(User $user): array
    {
        $items = array_filter($this->items, static fn (array $item): bool => $user->can($item['permission']));
        uasort($items, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);

        $menu = [];
        foreach ($items as $key => $item) {
            $menu[] = ['key' => $key, 'label' => $item['label'], 'href' => $item['href'], 'icon' => $item['icon']];
        }

        return $menu;
    }
}
