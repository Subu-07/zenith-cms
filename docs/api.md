# Content API

Zenith serves its content as JSON at `/api/v1`, so other sites and apps (a
static site generator, a mobile app, a JavaScript front end) can show it. The
API is read-only: content is written in the admin panel.

```shell
curl https://example.com/api/v1/posts
```

## Authentication

Without a token the API shows what the public site shows: published posts and
pages, categories and tags.

With a token it acts as the token's user. That user's drafts and scheduled
posts become readable, and so does the media library. Create tokens under
**Profile → API tokens** in the admin panel. A token is shown once, when it is
created; Zenith stores only its hash. Send it in the `Authorization` header:

```shell
curl -H "Authorization: Bearer zen_..." https://example.com/api/v1/posts?status=draft
```

A token stops working when it is revoked or its user is disabled. A wrong or
revoked token gets `401`, rather than being treated as anonymous, so a client
notices.

Treat a token like a password: it can read every draft its user can. Use it
from a server, not from JavaScript in a browser.

## Endpoints

| Endpoint | Returns |
| --- | --- |
| `GET /api/v1` | API name, version and the endpoint URLs |
| `GET /api/v1/posts` | Posts, newest first |
| `GET /api/v1/posts/{slug}` | One post |
| `GET /api/v1/pages` | Pages, newest first |
| `GET /api/v1/pages/{slug}` | One page |
| `GET /api/v1/categories` | Categories, by name, with the number of published posts |
| `GET /api/v1/categories/{slug}` | One category |
| `GET /api/v1/tags` | Tags, by name, with the number of published posts |
| `GET /api/v1/tags/{slug}` | One tag |
| `GET /api/v1/media` | The media library, newest first (token needed) |
| `GET /api/v1/media/{id}` | One file (token needed) |

### Query parameters

| Parameter | For | Meaning |
| --- | --- | --- |
| `page` | lists | Page number, from 1 |
| `per_page` | lists | Items per page, 1 to 100. Default 10 (20 for media, 100 for terms) |
| `category`, `tag` | posts | Only posts with this category or tag slug |
| `search` | posts, pages | Only items whose title contains this text |
| `status` | posts, pages | `published` (default), `draft`, `scheduled` or `any`. All but `published` need a token, and show only what its user may edit |
| `kind` | media | `image`, `audio` or `video` |

## Responses

Lists:

```json
{
  "data": [ ... ],
  "meta": { "page": 2, "per_page": 10, "total": 42, "last_page": 5 },
  "links": { "prev": "/api/v1/posts?page=1", "next": "/api/v1/posts?page=3" }
}
```

Single items: `{"data": { ... }}`.

A post:

```json
{
  "id": 7,
  "type": "post",
  "title": "Hello world",
  "slug": "hello-world",
  "url": "https://example.com/blog/hello-world",
  "status": "published",
  "excerpt": "A short summary, or null",
  "body": "<p>HTML, sanitized when it was saved.</p>",
  "featured_image": "https://example.com/uploads/2026/12/ab12cd34.jpg",
  "published_at": "2026-12-01T09:30:00Z",
  "updated_at": "2026-12-02T10:00:00Z",
  "author": { "id": 1, "name": "Ada" },
  "seo": { "title": null, "description": null },
  "categories": [{ "id": 3, "name": "Guides", "slug": "guides", "url": "https://example.com/category/guides" }],
  "tags": []
}
```

Pages have the same fields without `categories` and `tags`. `status` is
`published`, `scheduled` or `draft`. Dates are UTC (ISO 8601). URLs are
absolute, built from `APP_URL`.

Plugins can add fields to posts and pages with the `api.post` filter (see
[plugins](plugins.md)).

## Errors

Errors are JSON with the HTTP status:

```json
{ "error": { "status": 404, "message": "There is no post \"missing\"." } }
```

| Status | When |
| --- | --- |
| `400` | A parameter has a value the API does not accept |
| `401` | A token is needed, or the token is wrong or revoked |
| `403` | The token's user may not do this |
| `404` | Nothing at this address |
| `405` | Anything but `GET`, `HEAD` or `OPTIONS` |

## Caching and CORS

Anonymous responses carry `Cache-Control: public, max-age=60`, so a CDN or
proxy can keep them for a minute. Responses for a token are `private, no-store`.

Browser scripts on other sites may read the API. Limit that to your own sites
in `config/zenith.php`:

```php
'api' => [
    'enabled' => true,            // false turns the API off (every endpoint answers 404)
    'require_token' => false,     // true refuses requests without a token
    'cors_origins' => ['https://app.example.com'],
],
```
