# Zenith CMS

An open-source content management system built on
[ZiraPHP](https://github.com/Subu-07/ZiraPHP). Zenith runs a themed website and
a JSON content API from the same content, managed in a fast Vue admin panel.

**Documentation: <https://subu-07.github.io/zenith-cms/>**. New here? Start with
[Build your first site](docs/getting-started.md).

> **Status: 0.1.0, the first release.** Zenith is young: expect changes before
> 1.0, and read the [changelog](CHANGELOG.md) before upgrading.
> See the [roadmap](docs/roadmap.md) and the [documentation](docs/README.md).

## Features

- Admin panel in Vue 3, served by [`ziraphp/impulse`](https://github.com/Subu-07/ziraphp-impulse):
  page changes without full reloads, and no separate admin API to maintain.
- Users with roles (administrator, editor, author) and permission checks.
- Secure sign-in: rate limiting per email address and IP address, session
  fixation protection, CSRF protection, Argon2/bcrypt hashing with rehash on
  sign-in, and security headers.
- Guards against lock-out: you cannot disable, demote or delete yourself, and
  the last user who can manage users cannot be removed.
- Install and user management from the command line.
- Posts and pages with draft, scheduled and published states, written in a
  rich-text editor (Tiptap). HTML is sanitized on save.
- Revisions (the last 30 per post), with one-click restore.
- Categories and tags, with archive pages.
- Slugs, excerpts and SEO fields: title, meta description, canonical URL and
  Open Graph tags. Drafts can be previewed before publishing.
- A public site with a paginated blog, top-level pages and an RSS feed (`/feed.xml`).
- A media library: drag-and-drop uploads with progress, image thumbnails and
  medium-size copies, alt text, search, and a picker in the editor for content
  and featured images. The library shows where each file is used.
- Safe uploads: the file type is detected from the content, files get random
  names, and SVG and scripts are refused.
- Themes with Twig templates, switchable in the admin panel. Child themes
  change only what they need. See [writing a theme](docs/themes.md).
- Plugins with events and filters, their own routes, templates and admin menu
  entries. A failing plugin is skipped and reported, not fatal. See
  [writing a plugin](docs/plugins.md).
- A [marketplace](https://subu-07.github.io/zenith-cms/marketplace) of themes and
  plugins: browse, install, update and remove them in the admin panel. Every
  download is checked against its SHA-256 checksum and inspected before it is
  unpacked; plugins are installed switched off.

- A read-only JSON content API at `/api/v1` for posts, pages, categories, tags
  and media, with pagination, filters, CORS and per-user API tokens. See the
  [API documentation](docs/api.md).
- Site settings in the admin panel: name, tagline and posts per page.
- A web installer at `/install`, and release archives that include everything,
  so a site needs neither Composer nor Node.js.

## Requirements

- PHP 8.2 or newer with `pdo_sqlite`, or another PDO driver (MySQL/MariaDB or
  PostgreSQL), plus `mbstring`, `fileinfo` and `gd` (for image thumbnails;
  `exif` is used to turn photos upright when available)
- To install from source: Composer 2, and Node.js 20 or newer to build the
  admin panel

## Install

**For a website**, download the latest archive from the
[releases page](https://github.com/Subu-07/zenith-cms/releases), unpack it,
point your web server at `public/` and open `/install` in your browser.
[Installing Zenith CMS](docs/installation.md) has the details and web server
examples.

**From source:**

```shell
git clone https://github.com/Subu-07/zenith-cms.git
cd zenith-cms
composer install
cp .env.example .env
npm install
npm run build
vendor/bin/zira zenith:install
composer serve
```

`zenith:install` creates the database tables and default roles, then asks for
the first administrator. Open <http://localhost:8080/admin> and sign in.

SQLite is used by default (`var/zenith.sqlite`). For MySQL or PostgreSQL, set
`DB_CONNECTION` and the `DB_*` values in `.env` before installing.

### Uploads

Uploads are stored in `public/uploads` and served by the web server. The web
server must be able to write to that folder. Zenith accepts files up to 10 MB
(`config/zenith.php`), but PHP's own limits apply too, and PHP's default is
only 2 MB. Raise them in `php.ini` to match:

```ini
upload_max_filesize = 10M
post_max_size = 12M
```

`public/uploads/.htaccess` stops Apache from running anything in that folder.
On nginx, add the same rule yourself:

```nginx
location ^~ /uploads/ { location ~ \.php$ { return 403; } }
```

## Command line

| Command | Does |
| --- | --- |
| `vendor/bin/zira zenith:install` | Creates tables and default roles, and the first administrator. Safe to run again after upgrades. |
| `vendor/bin/zira zenith:user:create --role=editor` | Adds a user. Asks for name, email and password unless you pass `--name`, `--email` and `--password`. |
| `vendor/bin/zira migrate:status` | Shows which migrations ran. |
| `vendor/bin/zira route:list` | Lists every route. |

## Development

```shell
npm run dev        # rebuild the admin panel on every change
composer serve     # http://localhost:8080
composer check     # PHPStan and PHPUnit
```

Read [ARCHITECTURE.md](ARCHITECTURE.md) for how the code is organized, and
[CONTRIBUTING.md](CONTRIBUTING.md) before you open a pull request.

## Built with

| Package | Used for |
| --- | --- |
| [`ziraphp/framework`](https://github.com/Subu-07/ZiraPHP) | Container, HTTP pipeline, routing, events |
| [`ziraphp/orm`](https://github.com/Subu-07/ziraphp-orm) | Database, models and migrations |
| [`ziraphp/impulse`](https://github.com/Subu-07/ziraphp-impulse) | The Vue admin panel |
| [`ziraphp/templating`](https://github.com/Subu-07/ziraphp-templating) | Twig templates for the public site |
| [`ziraphp/security-basic`](https://github.com/Subu-07/ziraphp-security-basic) | CSRF, password hashing and security headers |
| [`ziraphp/router`](https://github.com/Subu-07/ziraphp-router), [`console`](https://github.com/Subu-07/ziraphp-console), [`service-provider`](https://github.com/Subu-07/ziraphp-service-provider), [`error-handler`](https://github.com/Subu-07/ziraphp-error-handler), [`logging`](https://github.com/Subu-07/ziraphp-logging) | Routes, CLI, configuration, error pages and logs |

## License

MIT. See [LICENSE](LICENSE).
