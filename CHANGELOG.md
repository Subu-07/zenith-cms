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
