# Contributing to Zenith CMS

Thanks for helping. Bug reports, ideas and pull requests are all welcome.

## Set up

Follow the install steps in the [README](README.md), then run `npm run dev` to
rebuild the admin panel as you work.

## Before you open a pull request

1. `composer check` passes. This runs PHPStan and PHPUnit.
2. `npm run build` succeeds if you changed anything in `resources/admin`.
3. New behaviour has tests. Most belong in `tests/Http/`, which sends real
   requests through the application (see `tests/TestCase.php`).
4. Code follows the layering in [ARCHITECTURE.md](ARCHITECTURE.md): rules go in
   `src/Domain`, request handling in `src/Http`.
5. User-facing changes have a line under "Unreleased" in [CHANGELOG.md](CHANGELOG.md).

Keep pull requests focused on one change. For anything large, open an issue
first so we can agree on the approach.

## Commit messages

Use [Conventional Commits](https://www.conventionalcommits.org/):
`feat: add post revisions`, `fix: keep flash messages after redirects`,
`docs: ...`, `test: ...`.

## Security issues

Do not open a public issue. See [SECURITY.md](SECURITY.md).
