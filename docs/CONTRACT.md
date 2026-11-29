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
| `Access-Control-Allow-Origin` | only when the request `Origin` is one of the allowed origins (Settings > 5 · Loja e ajustes). Otherwise the header is absent |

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
  "splash": {
    "greeting": "…", "kicker": "…", "titleLines": ["…", "…"], "sub": "…", "bubble": "…",
    "poll": { "question": "…", "yes": "…", "no": "…" },
    "tags": [ { "label": "…", "tone": "drop" } ]
  },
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
| `settings.storeUrl` | 5 · Loja e ajustes | empty setting → the WooCommerce shop page |
| `settings.playlistUrl`, `instagramUrl` | 5 · Loja e ajustes | `""` when empty |
| `settings.playerEnabled` | 5 · Loja e ajustes | boolean |
| `meta.title`, `meta.description` | 4 · Busca e compartilhamento | required, ≤ 60 / ≤ 160 characters |
| `meta.ogImage` | 4 · Busca e compartilhamento | left out when no image is set or the attachment is gone. `src` is the `large` size, absolute URL; `alt` is the media library alt text |
| `ticker` | 2 · Faixa e topo | 2–8 items, each ≤ 40 characters |
| `splash.greeting`, `kicker`, `sub`, `bubble` | 1 · Splash | required, ≤ 24 / 32 / 60 / 16 characters. The defaults are the copy on screen today |
| `splash.titleLines` | 1 · Splash | exactly two lines (two fields), each ≤ 12 characters |
| `splash.poll` | 1 · Splash | the question on the final frame (≤ 32) and its two answers (≤ 16): "sim" goes to the Drop, "não" to the top |
| `splash.tags` | 1 · Splash | the chips: 2–8, each `{ label ≤ 24, tone }` with the tone one of `default`, `drop`, `new`, `acid`, `soldout`. Edited as one line per chip, `Texto \| tom` |
| `hero.*` | 2 · Faixa e topo | all required, limits in `src/Settings/Schema.php` |
| `hero.capMessage` | 2 · Faixa e topo | left out unless both label and body are filled |

All text is plain: no HTML, line breaks are `\n`. Copy is pt-BR.

`tiles` (the five splash photos) and the legacy `ctaEnter` / `ctaStore` buttons are left out of `splash` on purpose: the
landing keeps its static photos and no longer renders those two buttons (the poll took their place). The landing accepts a
splash without them since `ohayo_frontend` DVB-709. The marquee under the splash is the page `ticker`, not a splash field.

### Settings tabs follow the page

The tabs follow the order the landing shows things, so an editor finds a text where they see it: 1 · Splash, 2 · Faixa e
topo, 3 · Marca irmã e rodapé, 4 · Busca e compartilhamento, 5 · Loja e ajustes. A map of the page sits above the tabs
(sections that are still fixed in the code are greyed), the Splash, Topo and Busca tabs show a sketch of the page that updates
while typing and marks the field in focus, and fields that are saved but not read by the landing yet say "em breve na
landing". Field ids never change when a field moves between tabs: they are the keys of the saved option.

### Sections not served yet

`drop`, `protagonista`, `trilha`, `galera`, `event`, `signup`, `sisterBrand`, `footer` and `storeNotice` are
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
