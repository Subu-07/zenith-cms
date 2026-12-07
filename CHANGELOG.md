# Changelog

All notable changes to Zenith CMS are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- Documentation website (VitePress, published to GitHub Pages) with search.
- "Build your first site" guide: install, content, a child theme, a plugin and
  reading posts through the API.
- Marketplace: the admin panel lists themes and plugins from the registry at
  <https://subu-07.github.io/zenith-marketplace/registry.json> (the
  [zenith-marketplace](https://github.com/Subu-07/zenith-marketplace)
  repository) and installs, updates and removes them in one click. Downloads
  must match the registry's SHA-256 checksum; packages with paths outside their
  folder, symbolic links, or PHP files in themes are refused. Plugins are
  installed switched off. Settings in `config/zenith.php` (`marketplace`):
  switch installing off, or point at another registry (`MARKETPLACE_REGISTRY`).
- `zira zenith:package <folder>`: zips a theme or plugin for the marketplace and
  prints its checksum and registry entry.
- Marketplace page on the documentation site, with a guide to listing your own.

### Changed

- The Midnight theme and the Reading time plugin moved to the marketplace; a
  new install ships with the default theme only.

## [0.1.0] - 2026-12-07

The first release.

### Added

- Read-only JSON content API at `/api/v1`: posts, pages, categories, tags and
  (with a token) media, with pagination, category, tag and title filters, JSON
  errors, CORS and short public caching. Settings in `config/zenith.php` (`api`).
- API tokens, created and revoked under Profile in the admin panel. A token is
  shown once and stored as a hash; it reads the drafts its user may edit.
- `api.post` filter, so plugins can change the API's JSON for posts and pages.
- Settings page in the admin panel: site name, tagline and posts per page.
  Themes can show the tagline (`seo.site_tagline`), and it describes the home page.
- Web installer at `/install`: checks the server, creates the tables, roles,
  site name and first administrator, then switches itself off. Until then,
  pages redirect to it. `INSTALL_TOKEN` in `.env` locks it on public servers.
- Release archives (`bin/build-release`, attached to GitHub releases) with the
  built admin panel and production dependencies.
- Documentation: installation (Apache, nginx and Caddy examples), content API,
  and a docs index.
- `public/.htaccess` passes the `Authorization` header to PHP and refuses
  hidden files.
- Project foundation on ZiraPHP, with a layered `src/` (Domain, Http,
  Infrastructure, Console) and CI.
- Users, roles (administrator, editor, author) and permissions.
- Admin sign-in with rate limiting per email address and IP address, session
  fixation protection, CSRF protection and password rehashing.
- Vue 3 admin panel on `ziraphp/impulse`: dashboard, user management and
  profile, with a permission-filtered menu that plugins will be able to extend.
- Safeguards that stop administrators from locking themselves or the site out.
- `zenith:install` and `zenith:user:create` console commands.
- Posts and pages with draft, scheduled and published states, a Tiptap
  rich-text editor, HTML sanitizing on save, slugs, excerpts and SEO fields.
- Revisions with restore, and draft previews.
- Categories and tags, managed in the admin panel.
- Public site: home and blog lists with pagination, post and page views,
  category and tag archives, and an RSS feed.
- Media library: uploads with progress (drag and drop), type detection from
  the content, random file names, size and pixel limits, thumbnail and medium
  copies made with GD (photos turned upright from EXIF), alt text, search,
  filters, and a usage count before deleting.
- Media picker in the editor, for images in content and for featured images.
- `MediaStorage` interface, with a local implementation, so plugins can store
  uploads elsewhere.
- Themes in `themes/<name>/` with `theme.json`, Twig templates and assets,
  chosen in the admin panel. Child themes inherit templates and assets from
  their parent. The site templates moved into the `default` theme, and a dark
  `midnight` child theme ships as an example.
- Plugins in `plugins/<name>/` with `plugin.json`, enabled in the admin panel.
  Plugins listen to events (`PostSaved`, `PostDeleted`, `MediaUploaded`,
  `MediaDeleted`), change the site through filters (`site.head`, `site.nav`,
  `site.seo`, `content.html`, `post.meta`...), and add routes, templates and
  admin menu entries. A plugin that fails to load is skipped and reported.
- Example plugin: Reading time.
- A `settings` table for site settings such as the theme and enabled plugins.
- Guides: `docs/themes.md` and `docs/plugins.md`.
- A router script for PHP's built-in server, so `composer serve` passes paths
  such as `/feed.xml` to Zenith.

[Unreleased]: https://github.com/Subu-07/zenith-cms/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/Subu-07/zenith-cms/releases/tag/v0.1.0
