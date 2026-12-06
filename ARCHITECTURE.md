# Architecture

Zenith CMS is a ZiraPHP application with a layered structure. Each layer may
depend only on the layers below it.

```
src/
  Domain/            business rules; no HTTP code
    Users/           User, Role, Permission, UserService, AuthService, LoginThrottle
    Content/         Post (posts and pages), Term, Revision, ContentService, TermService,
                     ContentPolicy, ContentSanitizer, Slugger
    Media/           Media, MediaService, MediaPolicy, ImageResizer, MediaStorage (interface)
    Exception/       ValidationException (field => message)
  Http/              everything that answers a request
    Admin/           admin panel controllers (Impulse pages, JSON form responses)
      Support/       AdminResponder, AdminProps (shared page props), AdminMenu, Flash
    Auth/            Guard: the signed-in user in the session
    Middleware/      Authenticate
    Site/            the public website: SiteController, SiteRenderer
  Infrastructure/    adapters to the outside world
    Session/         SessionInterface, NativeSession, ArraySession (tests)
    Storage/         LocalMediaStorage: uploads in public/uploads
  Console/           zenith:install, zenith:user:create
  Provider/          ZenithServiceProvider wires it all together
resources/admin/     Vue 3 admin panel (built with Vite into public/build)
templates/           Twig: site/ for the public site, admin/app.html.twig for the admin shell
database/migrations/ schema
config/              configuration; config/testing/ overrides it for PHPUnit
```

Planned layers: `Http/Api`,
`Extension/Themes`, `Extension/Plugins` and `Extension/Hooks`.

## Rules

1. **Domain code has no HTTP code.** Services such as `UserService` take arrays
   and models, enforce every rule, and throw `ValidationException`. The admin
   panel, the console and (later) the API all call the same services, so a rule
   cannot be skipped by using another entry point.
2. **Permissions, not roles, in code.** Code checks `$user->can(Permission::USERS_MANAGE)`.
   Roles are rows in the `roles` table with a JSON list of permissions, so sites
   can change what each role may do. `*` grants everything.
3. **Controllers stay thin.** They authorize (`Guard::authorize()`), read input,
   call a domain service and return a page or a JSON form response.

## Admin panel requests

Admin pages are [Impulse](https://github.com/Subu-07/ziraphp-impulse) pages.
The first visit returns the HTML shell (`templates/admin/app.html.twig`) with
the page object in `data-page`. Later clicks on `<ZiraLink>` fetch only the
next page object as JSON.

Every page gets shared props from `AdminProps`: `app`, `auth` (the user and
their permissions), `menu`, `csrf` and `flash`.

Forms are sent by `useForm()` (`resources/admin/lib/form.js`) as POST requests
with the CSRF token in a header. Controllers answer with `AdminResponder`:

| Outcome | Response | Client |
| --- | --- | --- |
| Success | `200 {"redirect": "/admin/users"}` (+ flash message in the session) | visits the URL |
| Invalid input | `422 {"message": "...", "errors": {"field": "..."}}` | shows errors by the fields |
| Signed out | `409` with `X-Zira-Location: /admin/login` | full page load |

## Content

- Posts and pages share the `posts` table, told apart by `type`. A post is
  visible when its status is `published` and `published_at` has passed; a
  published post with a future date is *scheduled*.
- All dates are stored in UTC (`bootstrap/app.php` sets the default time zone).
  The admin panel converts to and from the browser's local time.
- `ContentService` sanitizes the body with `ContentSanitizer` (an allow-list on
  `symfony/html-sanitizer`) before saving, so templates can print it raw.
- Each change to the title, excerpt or body stores the previous version in
  `revisions`. Restoring a revision saves the current version first.
- `ContentPolicy` decides who may create, edit, publish and delete. Authors
  see and edit only their own posts, and cannot delete them once published.
- Pages live at `/{slug}`, a catch-all route with low priority, so slugs such
  as `admin` or `blog` are reserved.

## Media

- `MediaService::store()` takes a local file. It detects the type with
  `finfo` from the content and accepts only the types in `zenith.media.types`
  (no SVG). The stored name is random (`2026/12/3f9a1c0b7d2e4f61.jpg`) and its
  extension comes from the detected type, so an upload can never be a script.
- Images over `zenith.media.max_pixels` are refused before GD decodes them.
  `ImageResizer` makes a copy for each entry in `zenith.media.sizes` (thumb,
  medium) when the image is larger, and turns JPEG photos upright first.
- Files go through the `MediaStorage` interface. `LocalMediaStorage` writes to
  `public/uploads`; another implementation can be bound in the container.
- `MediaPolicy`: everyone who may upload sees the whole library, but only
  people with `media.manage` change or delete other people's files.
- The admin panel uploads with `XMLHttpRequest` (`resources/admin/lib/upload.js`)
  for progress. `/admin/media/library` and `/admin/media/{id}` answer with JSON
  for the media picker.

## Authentication

- `AuthService::attempt()` checks credentials. It verifies a dummy hash for
  unknown emails, so timing does not reveal which addresses exist. Failures are
  counted per email address and IP address in `login_attempts`. Five failures
  lock that pair out for 15 minutes (configurable in `config/zenith.php`).
- `Guard::login()` regenerates the session id and refreshes the CSRF token.
  `Guard::user()` reloads the user on every request, so a disabled account is
  signed out at once.
- Session cookies are `HttpOnly` and `SameSite=Lax`, and `Secure` over HTTPS
  (`config/session.php`).

## Tests

`tests/TestCase.php` builds the real application with `config/testing/`, which
provides an in-memory SQLite database, an in-memory session and in-memory CSRF
tokens. One application instance handles every request in a test, so a test
can sign in and then make more requests in the same session.
