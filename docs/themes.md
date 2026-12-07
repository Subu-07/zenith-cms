# Writing a theme

A theme decides how the public site looks. It is a folder in `themes/`:

```
themes/my-theme/
  theme.json          name, description, parent theme
  templates/          Twig templates
  assets/             CSS, JavaScript, images, fonts
    screenshot.png    optional; shown in the admin panel (also .jpg or .webp)
```

The folder name is the theme's name: lowercase letters, digits and hyphens.
Choose the active theme in the admin panel under **Themes**.

## theme.json

```json
{
    "title": "My Theme",
    "description": "What it looks like, in one sentence.",
    "version": "1.0.0",
    "author": "Your name",
    "parent": "default"
}
```

Only `parent` changes behaviour. Without a parent, the theme must have a
`templates/` folder.

## Templates

Zenith renders these templates. A theme only needs the ones it changes: any
template it lacks comes from its parent, and finally from the `default` theme.

| Template | Used for | Variables |
| --- | --- | --- |
| `layout.html.twig` | The page around everything else | `seo`, `preview` |
| `list.html.twig` | Home page, `/blog`, category and tag archives | `posts`, `pagination`, `path`, `archive`, `seo` |
| `post.html.twig` | A post (`/blog/{slug}`) | `post`, `categories`, `tags`, `preview`, `seo` |
| `page.html.twig` | A page (`/{slug}`) | `post`, `preview`, `seo` |

Templates refer to each other through the `@theme` namespace, for example
`{% extends '@theme/layout.html.twig' %}`. Every theme's own templates are also
available as `@theme-<name>/...`, so a child theme can extend its parent's
layout and change one block:

```twig
{# themes/my-theme/templates/layout.html.twig #}
{% extends '@theme-default/layout.html.twig' %}

{% block styles %}
    {{ parent() }}
    <link rel="stylesheet" href="{{ theme_asset('my-theme.css') }}">
{% endblock %}
```

The `default` layout has the blocks `styles`, `content` and `footer`. The
Midnight theme in the [marketplace](marketplace.md) is a complete example of a
child theme ([source](https://github.com/Subu-07/zenith-marketplace/tree/main/packages/themes/midnight)).

`post.body` is HTML that was cleaned when it was saved, so print it with
`{{ post.body|raw }}`. Everything else is escaped by Twig as usual.

## Functions

| Function | Returns |
| --- | --- |
| `theme_asset('site.css')` | The URL of a file in `assets/`, from the first theme in the chain that has it. The URL changes when the file does, so browsers cache it for a year. |
| `site_nav()` | The navigation links (`label`, `url`), after plugins changed them. |
| `hook('post.meta', post)` | HTML that plugins add at this place. See [plugins](plugins.md#filters). |

Keep these hooks in your templates so plugins work with your theme:

- `{{ hook('site.head', seo) }}` at the end of `<head>`
- `{{ hook('site.footer') }}` at the end of `<body>`
- `{{ hook('post.meta', post) }}` after a post's date and author
- `{{ hook('post.after', post) }}` after a post's body

## Assets

Files in `assets/` are served at `/themes/<name>/<path>`. Only these types are
served: CSS, JavaScript, source maps, images (PNG, JPEG, GIF, WebP, AVIF, SVG,
ICO) and fonts (WOFF, WOFF2, TTF, OTF). Nothing outside `assets/` is served,
so templates and `theme.json` stay private.
