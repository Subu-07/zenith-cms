# Build your first site

This guide takes you from nothing to a working site: you install Zenith,
write some content, give the site its own look with a theme, add a feature
with a plugin, and read your posts from another program through the API.

It takes about 30 minutes. You need PHP 8.2 or newer on your computer, and
Node.js 18 or newer for the last step.

## 1. Install Zenith

The quickest way to try Zenith on your computer uses Composer:

```shell
composer create-project zenithcms/zenith my-site
cd my-site
npm install
npm run build
composer serve
```

`npm run build` builds the admin panel. If you don't have Node.js, download
`zenith-cms-0.1.0.zip` from the
[releases page](https://github.com/Subu-07/zenith-cms/releases) instead: it
includes the built admin panel. Unpack it and run
`php -S localhost:8080 -t public bin/dev-router.php` in its folder.

Open <http://localhost:8080>. Zenith is not installed yet, so it sends you to
the installer. It checks your PHP setup, then asks for:

- the **site name**, such as "My Notes"
- **your name, email address and a password** of at least 10 characters, for
  the first administrator

Choose **Install Zenith CMS**. Zenith creates its database (SQLite, in
`var/zenith.sqlite`) and switches the installer off.

::: tip Putting it online later
For a real server, see [Installation](installation.md): it covers MySQL and
PostgreSQL, Apache, nginx and Caddy, and the `INSTALL_TOKEN` that stops
strangers from running the installer before you.
:::

## 2. Set up the site

Sign in at <http://localhost:8080/admin> with the email address and password
you just chose.

Open **Settings** and fill in a **tagline**, such as "Notes on building
things". Themes show it next to the site name, and search engines see it as
the home page's description. **Posts per page** decides how long the blog
pages are.

## 3. Write content

### A post

1. Open **Posts** and choose **New post**.
2. Give it a title. Zenith fills in the **Address** (the *slug*) from it, for
   example `/blog/my-first-post`.
3. Write in the editor. The image button opens the media library, where you
   can upload a picture or drop one in.
4. Choose a **category** (create "Notes" under **Categories & tags** first)
   and type a few **tags**, separated by commas. New tags are created for you.
5. Set **Status** to **Published** and choose **Publish**. With a **Publish
   date** in the future the button says **Schedule** instead, and the post
   appears on its own at that time.

Every save keeps a **revision**, so you can go back to an earlier version.
Drafts have a **Preview** button that shows the post as visitors will see it.

### A page

Pages are for content that isn't part of the blog, such as an About page.
Open **Pages**, choose **New page**, call it "About" and publish it. It lives
at the top level: <http://localhost:8080/about>.

Look at the site. Your post is on the home page, with its category and tags
linking to archive pages, and there is an RSS feed at `/feed.xml`. The About
page works, but nothing links to it yet. A plugin fixes that in step 5.

## 4. Give it your own look with a theme

A theme is a folder in `themes/`. Rather than starting from scratch, make a
**child theme**: it uses everything from its parent and changes only what you
want.

Create these three files:

**`themes/my-theme/theme.json`**

```json
{
    "title": "My Theme",
    "description": "The default theme with my own colours.",
    "version": "1.0.0",
    "author": "You",
    "parent": "default"
}
```

**`themes/my-theme/templates/layout.html.twig`**

```twig
{% extends '@theme-default/layout.html.twig' %}

{% block styles %}
    {{ parent() }}
    <link rel="stylesheet" href="{{ theme_asset('my-theme.css') }}">
{% endblock %}

{% block footer %}
    © {{ 'now'|date('Y') }} {{ seo.site_name }}
{% endblock %}
```

**`themes/my-theme/assets/my-theme.css`**

```css
.site-header { background: #fdf6e3; }
.site-name { color: #b45309; }
a { color: #b45309; }
.thanks { margin-top: 2rem; padding: 1rem; border-left: 4px solid #b45309; background: #fdf6e3; }
```

The layout extends the default theme's layout, adds your stylesheet after the
default one, and replaces the footer. `theme_asset()` gives the file a URL
that changes whenever the file does, so browsers never show an old version.

Open **Themes** in the admin panel and activate **My Theme**. Reload the site:
the header and links have your colours, and the footer shows your site name.

To change more, copy a template from `themes/default/templates/` into your
theme and edit it. [Writing a theme](themes.md) lists every template and the
variables it gets.

## 5. Add a feature with a plugin

Plugins change what Zenith does without changing its code. This one adds the
About page to the navigation and a note after every post.

**`plugins/site-extras/plugin.json`**

```json
{
    "title": "Site extras",
    "description": "Adds an About link to the navigation and a note after each post.",
    "version": "1.0.0",
    "author": "You",
    "class": "SiteExtras\\SiteExtrasPlugin",
    "autoload": {
        "psr-4": {
            "SiteExtras\\": "src/"
        }
    }
}
```

**`plugins/site-extras/src/SiteExtrasPlugin.php`**

```php
<?php

declare(strict_types=1);

namespace SiteExtras;

use Zenith\Extension\Hooks\Filter;
use Zenith\Extension\Plugins\Plugin;
use Zenith\Extension\Plugins\PluginContext;

final class SiteExtrasPlugin extends Plugin
{
    public function boot(PluginContext $plugin): void
    {
        // Put "About" between "Blog" and "RSS" in the site navigation.
        $plugin->hooks()->addFilter(Filter::SITE_NAV, function (array $items): array {
            array_splice($items, 1, 0, [['label' => 'About', 'url' => '/about']]);

            return $items;
        });

        // Add a note after the body of every post.
        $plugin->hooks()->addFilter(Filter::POST_AFTER, function (string $html, array $post): string {
            $title = htmlspecialchars((string) $post['title'], ENT_QUOTES);

            return $html . '<p class="thanks">Thanks for reading “' . $title . '”.</p>';
        });
    }
}
```

Both are **filters**: Zenith passes a value through every plugin's callback
before using it. `site.nav` is the list of navigation links; `post.after` is
HTML printed after a post's body. HTML from a filter is printed as it is, so
the plugin escapes the post title with `htmlspecialchars()`.

Open **Plugins** in the admin panel and enable **Site extras**. Reload a post:
"About" is in the navigation, and the note appears after the post, styled by
the `.thanks` rule in your theme.

If a plugin throws an error while loading, Zenith skips it, shows the error on
the Plugins page and keeps the site running.
[Writing a plugin](plugins.md) covers events, the other filters, routes,
templates and admin menu entries.

## 6. Read your content from another program

Everything you publish is also available as JSON. Open
<http://localhost:8080/api/v1/posts> in your browser to see it.

Here is a small Node.js script that prints your newest posts:

**`latest-posts.mjs`**

```js
const site = process.env.ZENITH_URL ?? 'http://localhost:8080';

const status = process.env.ZENITH_TOKEN ? 'any' : 'published';

const response = await fetch(`${site}/api/v1/posts?per_page=5&status=${status}`, {
    headers: process.env.ZENITH_TOKEN ? { Authorization: `Bearer ${process.env.ZENITH_TOKEN}` } : {},
});
if (!response.ok) {
    const { error } = await response.json();
    throw new Error(`${error.status}: ${error.message}`);
}

const { data, meta } = await response.json();
console.log(`${meta.total} posts in total. The newest:`);
for (const post of data) {
    const tags = post.tags.map((tag) => `#${tag.slug}`).join(' ');
    const date = post.published_at ? post.published_at.slice(0, 10) : post.status;
    console.log(`- ${date}  ${post.title}  ${tags}`);
}
```

```shell
node latest-posts.mjs
```

```text
2 posts in total. The newest:
- 2026-12-07  My first post  #welcome #notes
- 2026-12-06  Hello from Zenith  #zenith
```

Without a token, the API shows only what the public site shows. To include
drafts and scheduled posts, create a token under **Profile → API tokens** in
the admin panel and pass it in `ZENITH_TOKEN`. The script then asks for
`status=any` (see the [API reference](api.md#query-parameters)), and drafts
show "draft" where the date would be.

```shell
ZENITH_TOKEN=zen_... node latest-posts.mjs
```

A token can read every draft its user can, so keep it on a server and out of
JavaScript that runs in visitors' browsers.

## What's next

- [Installation](installation.md): put the site online, with web server examples.
- [Writing a theme](themes.md): every template, variable and Twig function.
- [Writing a plugin](plugins.md): events, filters, routes, templates and admin pages.
- [Content API](api.md): every endpoint, parameter and response.
