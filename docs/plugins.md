# Writing a plugin

A plugin adds to Zenith without changing its code. It is a folder in
`plugins/`, enabled in the admin panel under **Plugins**. Install plugins from
the [marketplace](marketplace.md), or copy their folder into `plugins/`:

```
plugins/reading-time/
  plugin.json
  src/ReadingTimePlugin.php
```

The folder name is the plugin's name: lowercase letters, digits and hyphens
(not `theme` or `theme-...`). The Reading time plugin is a small, complete
example: install it from the marketplace, or read its
[source](https://github.com/Subu-07/zenith-marketplace/tree/main/packages/plugins/reading-time).

> Plugins run code on your server with the same rights as Zenith itself. Only
> install plugins you trust. The marketplace installs plugins switched off;
> sites that deploy plugins with their code can turn installing off with
> `zenith.marketplace.install`.

## plugin.json

```json
{
    "title": "Reading time",
    "description": "Shows how many minutes a post takes to read.",
    "version": "1.0.0",
    "author": "Your name",
    "class": "Acme\\ReadingTime\\ReadingTimePlugin",
    "autoload": { "psr-4": { "Acme\\ReadingTime\\": "src/" } }
}
```

`class` is required. Zenith loads classes with the `autoload` map. A plugin
with Composer dependencies can ship its own `vendor/autoload.php` instead;
Zenith loads it first.

## The plugin class

```php
use Zenith\Extension\Plugins\Plugin;
use Zenith\Extension\Plugins\PluginContext;
use ZiraPHP\Interfaces\Container\ContainerInterface;

final class ReadingTimePlugin extends Plugin
{
    public function register(ContainerInterface $container): void
    {
        // Optional: add services. Other plugins' services may not exist yet.
    }

    public function boot(PluginContext $plugin): void
    {
        // Add hooks, routes, templates and menu entries.
    }
}
```

Zenith calls `register()` on every enabled plugin, then `boot()` on each. If
either throws, the plugin is skipped, the error is logged and shown in the
admin panel, and the site keeps working. A PHP fatal error cannot be caught:
if a plugin causes one, remove its folder.

`PluginContext` gives you:

| Method | Does |
| --- | --- |
| `hooks()` | The hooks: events and filters, below. |
| `routes('src/Controller', 'Acme\\ReadingTime\\Controller')` | Loads routes from `#[Get]`, `#[Post]`... attributes, as Zenith's own controllers do. Plugin routes are matched before the site's `/{slug}` page route. |
| `views('templates')` | Makes the folder's Twig templates available as `@<plugin-name>/...`. Extend `@theme/layout.html.twig` to look like the rest of the site. |
| `service(AdminMenu::class)` | Any service, for example the admin menu: `->add('key', 'Label', '/admin/my-page', 'plugin', Permission::SETTINGS_MANAGE)`. |
| `path('data')` | A path inside the plugin's folder. |

## Events

Run code when something happens:

```php
use Zenith\Domain\Content\Event\PostSaved;

$plugin->hooks()->on(PostSaved::class, function (PostSaved $event): void {
    // $event->post, $event->created, $event->user
});
```

| Event | When |
| --- | --- |
| `Zenith\Domain\Content\Event\PostSaved` | A post or page was created, changed or restored. |
| `Zenith\Domain\Content\Event\PostDeleted` | A post or page was deleted. |
| `Zenith\Domain\Media\Event\MediaUploaded` | A file was uploaded. |
| `Zenith\Domain\Media\Event\MediaDeleted` | A file was deleted. |

Events are [PSR-14](https://www.php-fig.org/psr/psr-14/) events dispatched
through ZiraPHP, so code outside plugins can listen to them too.

## Filters

Change a value before Zenith uses it. A callback gets the current value and
the filter's arguments, and returns the new value:

```php
use Zenith\Extension\Hooks\Filter;

$plugin->hooks()->addFilter(Filter::POST_META, function (string $html, array $post): string {
    return $html . ' · <span>' . htmlspecialchars($post['title']) . '</span>';
});
```

| Filter | Value | Arguments |
| --- | --- | --- |
| `Filter::SITE_HEAD` (`site.head`) | HTML for the end of `<head>` | `array $seo` |
| `Filter::SITE_FOOTER` (`site.footer`) | HTML for the end of `<body>` | |
| `Filter::SITE_NAV` (`site.nav`) | The navigation: a list of `['label' => ..., 'url' => ...]` | |
| `Filter::SITE_SEO` (`site.seo`) | `title`, `description`, `canonical`, `image`, `type`, `noindex`, `site_name`, `site_tagline` | |
| `Filter::CONTENT_HTML` (`content.html`) | The body of a post or page, before it is shown | `Post $post` |
| `Filter::POST_META` (`post.meta`) | HTML after a post's date and author | `array $post` |
| `Filter::POST_AFTER` (`post.after`) | HTML after a post's body | `array $post` |
| `Filter::API_POST` (`api.post`) | The JSON of a post or page in the [content API](api.md); add or remove fields | `Post $post` |

HTML returned by a filter is printed as it is. **Escape anything you did not
write yourself**, for example with `htmlspecialchars()`.

Pass a priority as the third argument to run earlier (higher) or later (lower)
than other callbacks; the default is 0.

## Enabling plugins in configuration

Plugins listed in `zenith.plugins.always_enabled` (`config/zenith.php`) are
always on and cannot be disabled in the admin panel. Use this for sites that
manage plugins with code and deployments.
