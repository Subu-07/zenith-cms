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

## Phase 5: API and release

- Read-only JSON content API (`/api/v1`) with API tokens
- Web installer (`/install`)
- Built admin assets shipped in release archives, so installs need no Node.js
- Documentation site, `v0.1.0` release
