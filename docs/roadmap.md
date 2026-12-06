# Roadmap

## Phase 1: Foundation (done)

- [x] Project setup on ZiraPHP: layered `src/`, configuration, CI
- [x] Users, roles and permissions
- [x] Sign-in with rate limiting, sign-out, profile and password change
- [x] Vue admin panel on Impulse: layout, menu, dashboard and user management
- [x] `zenith:install` and `zenith:user:create` commands
- [x] PHPUnit tests through the full HTTP stack; PHPStan level 8

## Phase 2: Content

- Posts and pages with draft, scheduled and published states
- Revisions, with restore
- Categories and tags
- Rich-text editor (Tiptap)
- Slugs, excerpts and SEO fields (title, description, Open Graph)
- Public pages render published content with the active theme

## Phase 3: Media

- Uploads with type and size checks
- Image thumbnails
- Media library, and a media picker in the editor

## Phase 4: Themes and plugins

- Themes in `themes/<name>/theme.json` with Twig templates; switch themes in the admin
- Plugins in `plugins/<name>/plugin.json`, each a service provider
- Hooks on top of ZiraPHP's PSR-14 events: actions and filters for content,
  rendering, the admin menu and permissions
- An example plugin

## Phase 5: API and release

- Read-only JSON content API (`/api/v1`) with API tokens
- Web installer (`/install`)
- Built admin assets shipped in release archives, so installs need no Node.js
- Documentation site, `v0.1.0` release
