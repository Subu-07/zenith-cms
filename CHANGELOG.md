# Changelog

All notable changes to Zenith CMS are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow
[Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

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
- A router script for PHP's built-in server, so `composer serve` passes paths
  such as `/feed.xml` to Zenith.
