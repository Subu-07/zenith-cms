<?php

declare(strict_types=1);

namespace HelloPlugin;

use Zenith\Domain\Content\Event\PostSaved;
use Zenith\Extension\Hooks\Filter;
use Zenith\Extension\Plugins\Plugin;
use Zenith\Extension\Plugins\PluginContext;
use Zenith\Http\Admin\Support\AdminMenu;
use Zenith\Domain\Users\Permission;

/** Test plugin: uses every kind of extension point. */
final class HelloPlugin extends Plugin
{
    /** @var list<string> Titles of the posts saved since the application started. */
    public static array $saved = [];

    public function boot(PluginContext $plugin): void
    {
        $hooks = $plugin->hooks();
        $hooks->on(PostSaved::class, static function (PostSaved $event): void {
            self::$saved[] = $event->post->title;
        });
        $hooks->addFilter(Filter::SITE_HEAD, static fn (string $html): string => $html . '<meta name="hello-plugin" content="1">');
        $hooks->addFilter(Filter::POST_META, static fn (string $html, array $post): string => $html . ' · <span class="hello">Hello, ' . htmlspecialchars((string) $post['title']) . '</span>');
        $hooks->addFilter(Filter::CONTENT_HTML, static fn (string $html): string => str_replace('[hello]', '<strong>Hello!</strong>', $html));
        $hooks->addFilter(Filter::SITE_NAV, static fn (array $items): array => [...$items, ['label' => 'Hello', 'url' => '/hello-plugin']]);
        $hooks->addFilter(Filter::SITE_SEO, static fn (array $seo): array => [...$seo, 'description' => $seo['description'] ?? 'Said hello.']);

        $plugin->routes('src/Controller', 'HelloPlugin\\Controller');
        $plugin->views('templates');
        $plugin->service(AdminMenu::class)->add('hello', 'Hello', '/hello-plugin', 'plugin', Permission::PLUGINS_MANAGE, 90);
    }
}
