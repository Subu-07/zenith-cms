# Roadmap

## Phase 1: Foundation (done)

- [x] Project setup on ZiraPHP: layered `src/`, configuration, CI
- [x] Users, roles and permissions
- [x] Sign-in with rate limiting, sign-out, profile and password change
- [x] Vue admin panel on Impulse: layout, menu, dashboard and user management
- [x] `zenith:install` and `zenith:user:create` commands
- [x] PHPUnit tests through the full HTTP stack; PHPStan level 8

## Phase 2: Content (done)

- [x] Posts and pages with draft, scheduled and published states
- [x] Revisions, with restore
- [x] Categories and tags
- [x] Rich-text editor (Tiptap), with HTML sanitized on save
- [x] Slugs, excerpts and SEO fields (title, description, Open Graph)
- [x] Public site: blog, pages, archives and RSS feed (themes follow in Phase 4)

## Phase 3: Media (done)

- [x] Uploads with type and size checks
- [x] Image thumbnails
- [x] Media library, and a media picker in the editor

## Phase 4: Themes and plugins (done)

- [x] Themes in `themes/<name>/theme.json` with Twig templates; switch themes in the admin
- [x] Child themes that inherit templates and assets
- [x] Plugins in `plugins/<name>/plugin.json`, enabled in the admin
- [x] Events (PSR-14) and filters for content, rendering and the admin menu
- [x] An example plugin (Reading time) and guides for theme and plugin authors

## Phase 5: API and release (done)

- [x] Read-only JSON content API (`/api/v1`) with API tokens
- [x] Site settings: name, tagline, posts per page
- [x] Web installer (`/install`)
- [x] Release archives with the built admin panel and `vendor/`, so installs need no Node.js or Composer
- [x] Documentation in `docs/`, `v0.1.0` release

## Marketplace (done)

- [x] A registry of themes and plugins in the [zenith-marketplace](https://github.com/Subu-07/zenith-marketplace) repository, published to GitHub Pages; authors submit by pull request, checked by CI
- [x] Browse, install, update and remove themes and plugins in the admin panel, with checksum and package checks
- [x] `zenith:package` to build marketplace zips
- [x] Midnight and Reading time moved to the marketplace

## Ideas after 0.1.0

Not promised; open an issue to discuss or help.

- Writing through the API (create and update posts with a token)
- Menus edited in the admin panel
- Comments, with moderation
- An XML sitemap
- Translations of the admin panel
- More storage drivers for media (S3-compatible), as plugins
