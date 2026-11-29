# `ohayo/v1`: landing content contract

The plugin serves the content of the Ohayo landing (Next.js, `ohayo_frontend`) as JSON. The frontend validates each
section on its own and uses its static copy for any section that is missing or invalid, so serving a section later is
an additive change.

Frontend side of this contract: `ohayo_frontend` `docs/cms/SPEC.md` and `src/cms/landing/schemas.ts`.

## Endpoint

| Method | Path | Auth | Returns |
|---|---|---|---|
| GET | `/wp-json/ohayo/v1/landing` | public, read-only | the landing payload below |

One endpoint, one request per page. The four paths in the first draft of DVB-510 (`/content`, `/products`, `/links`,
`/sister-brand`) are **not** served: the landing never calls them, and the frontend spec asks for a single payload.
Write methods answer 404.

### Response headers

| Header | Value |
|---|---|
| `Cache-Control` | `public, max-age=60` |
| `ETag` | hash of the payload. `If-None-Match` (also weak `W/"…"` and lists) gets `304 Not Modified` with no body |
| `Vary` | `Origin` |
| `Access-Control-Allow-Origin` | only when the request `Origin` is one of the allowed origins (Settings > Geral). Otherwise the header is absent |

CORS never sends `Access-Control-Allow-Credentials`. WordPress core would answer any `Origin`; the plugin replaces that
on `/ohayo/v1/*`. The landing reads this on the server, so a browser origin is the exception, not the rule.

### Cache

WordPress keeps the assembled payload in a transient under a version counter (`Core\Cache`, 5 min). Saving the settings
bumps the counter, so the next request rebuilds it. `updatedAt` is stamped on every save.

## Payload

```json
{
  "version": "ohayo/v1",
  "updatedAt": "2026-11-29T13:00:00+00:00",
  "settings": { "storeUrl": "…", "playlistUrl": "", "playerEnabled": true, "instagramUrl": "" },
  "meta": { "title": "…", "description": "…", "ogImage": { "src": "…", "alt": "", "width": 1024, "height": 538 } },
  "ticker": ["…", "…"],
  "hero": {
    "kicker": "…", "title": "…", "figcaption": "…", "heading": "…", "body": "…",
    "ctaSignup": "…", "ctaStore": "…",
    "capMessage": { "label": "…", "body": "…" }
  }
}
```

| Field | Source (Settings tab) | Notes |
|---|---|---|
| `version` | constant | `ohayo/v1`. A breaking change means `ohayo/v2`, never a rename inside v1 |
| `updatedAt` | stamped on save | ISO 8601 with offset, or `null` before the first save |
| `settings.storeUrl` | Geral | empty setting → the WooCommerce shop page |
| `settings.playlistUrl`, `instagramUrl` | Geral | `""` when empty |
| `settings.playerEnabled` | Geral | boolean |
| `meta.title`, `meta.description` | Textos | required, ≤ 60 / ≤ 160 characters |
| `meta.ogImage` | Imagens | left out when no image is set or the attachment is gone. `src` is the `large` size, absolute URL; `alt` is the media library alt text |
| `ticker` | Textos | 2–8 items, each ≤ 40 characters |
| `hero.*` | Textos | all required, limits in `src/Settings/Schema.php` |
| `hero.capMessage` | Textos | left out unless both label and body are filled |

All text is plain: no HTML, line breaks are `\n`. Copy is pt-BR.

### Sections not served yet

`splash`, `drop`, `protagonista`, `trilha`, `galera`, `event`, `signup`, `sisterBrand`, `footer` and `storeNotice` are
left out. The landing keeps its static copy for them (`x-ohayo-content-source: partial`). They need fields the settings
do not have yet (for example the drop's number, name and heading, or the footer's sign and tagline), and a section is
never half-filled with invented text.

The product category setting (`category`) and the footer links (`footer_links`) are stored but unused until `drop` and
`footer` are served.

## Revalidate ping (optional)

After a settings save the plugin can tell the landing to drop its cached copy, so an edit shows on the next visit
instead of after the landing's own revalidate window (300 s). Off unless both constants are set in `wp-config.php`:

```php
define( 'OHAYO_NEXT_URL', 'https://ohayo.com.br' );
define( 'OHAYO_REVALIDATE_SECRET', '…32+ random characters, same value as the Next.js app…' );
```

It sends `POST {OHAYO_NEXT_URL}/api/revalidate` with header `x-ohayo-secret` and body `{"tags":["landing"]}`. The request
is non-blocking with a 3 s timeout: a landing that is down never slows or fails a save. The secret is never logged.
Only a save that changes the settings pings.

## Checks

- `make test`: smoke tests (settings, payload, REST, revalidate ping) inside the container.
- `make test-api`: HTTP checks against the running site (CORS, cache headers, 304, read-only).
- The payload also validates against the frontend's own zod schemas (`schemas.ts`) for `settings`, `meta`, `ticker` and
  `hero`.
