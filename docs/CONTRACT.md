# `ohayo/v1`: landing content contract

The plugin serves the content of the Ohayo landing (Next.js, `ohayo_frontend`) as JSON: **every section of the page**. The
frontend validates each section on its own and uses its static copy for any section that is missing or invalid, so a
change to one section never takes the page down.

Frontend side of this contract: `ohayo_frontend` `docs/cms/SPEC.md` and `src/cms/landing/schemas.ts`.

## Endpoint

| Method | Path | Auth | Returns |
|---|---|---|---|
| GET | `/wp-json/ohayo/v1/landing` | public, read-only | the landing payload below |
| POST | `/wp-json/ohayo/v1/signups` | header `x-ohayo-secret` | stores a landing sign-up ([below](#sign-ups-additive)) |
| POST | `/wp-json/ohayo/v1/poll` | shared secret, header `x-ohayo-secret` | the splash poll answer (additive, see [Poll answers](#poll-answers)) |

One endpoint, one request per page. The four paths in the first draft of DVB-510 (`/content`, `/products`, `/links`,
`/sister-brand`) are **not** served: the landing never calls them, and the frontend spec asks for a single payload.
The landing payload itself is read-only: write methods on `/landing` answer 404. The only write endpoints are `/signups` and `/poll`, additive changes that do not touch the payload.

### Response headers

| Header | Value |
|---|---|
| `Cache-Control` | `public, max-age=60` |
| `ETag` | hash of the payload. `If-None-Match` (also weak `W/"…"` and lists) gets `304 Not Modified` with no body |
| `Vary` | `Origin` |
| `Access-Control-Allow-Origin` | only when the request `Origin` is one of the allowed origins (Settings > 13 · Loja e ajustes). Otherwise the header is absent |

CORS never sends `Access-Control-Allow-Credentials`. WordPress core would answer any `Origin`; the plugin replaces that
on `/ohayo/v1/*`. The landing reads this on the server, so a browser origin is the exception, not the rule.

### Cache

WordPress keeps the assembled payload in a transient under a version counter (`Core\Cache`, 5 min). Saving the settings
bumps the counter, so the next request rebuilds it. `updatedAt` is stamped on every save.

## Payload

Eighteen keys: `version`, `updatedAt`, `settings`, `meta`, `ticker`, `splash`, `hero`, `drop`, `protagonista`, `trilha`,
`galera`, `event`, `signup`, `sisterBrand`, `header`, `footer`, `storeNotice`, `privacy`. `header` was added in DVB-725 and
`privacy` in DVB-745 (additive, so `version` stays `ohayo/v1`: a landing that does not know a key ignores it, and a landing
that knows it keeps its static copy when it is missing). The shape of each is the frontend's
`docs/cms/SPEC.md` §4. With a fresh install the landing reports `x-ohayo-content-source: cms` and no issue.

```json
{
  "version": "ohayo/v1",
  "updatedAt": "2026-11-29T13:00:00+00:00",
  "settings": { "storeUrl": "…", "playlistUrl": "", "playerEnabled": true, "instagramUrl": "" },
  "meta": { "title": "…", "description": "…", "ogImage": { "src": "…", "alt": "", "width": 1024, "height": 538 } },
  "ticker": ["…", "…"],
  "splash": { "greeting": "…", "kicker": "…", "title": "…", "titleSize": 100, "sub": "…", "bubble": "…",
              "poll": { "question": "…", "yes": "…", "no": "…" },
              "tags": [ { "label": "…", "tone": "drop" } ], "tiles": [ { "src": "…", "alt": "", "width": 300, "height": 400 } ] },
  "hero": { "kicker": "…", "title": "…", "figcaption": "…", "heading": "…", "body": "…", "ctaSignup": "…", "ctaStore": "…",
            "capMessage": { "label": "…", "body": "…" } },
  "drop": { "id": 3, "slug": "metal-katana", "number": "03", "name": "…", "heading": "…", "description": "…", "footNote": "…",
            "ctaLabel": "…", "url": "…", "products": [ { "id": 1, "name": "…", "price": { "amount": "129.90", "currency": "BRL", "formatted": "R$ 129,90" }, "…": "…" } ] },
  "protagonista": { "title": "…", "lead": "…", "frames": [ { "element": "water", "image": { "…": "…" }, "caption": "…" } ] },
  "trilha": { "title": "…", "heading": "…", "body": "…", "sideLabel": "…", "tracks": [ { "title": "…", "artist": "…", "durationSec": 201, "spotifyUrl": "" } ] },
  "galera": { "title": "…", "lead": "…", "snaps": [ { "image": { "…": "…" }, "caption": "…" } ], "hashtag": "#ohayo", "ugcText": "…" },
  "event": { "title": "…", "label": "…", "tag": "…", "startsAt": "2026-12-04T20:00:00-03:00", "venue": "…", "address": "…", "mapUrl": "", "lineup": "…", "entry": "…", "body": "…", "shareTitle": "…", "shareText": "…" },
  "signup": { "title": "…", "heading": "…", "body": "…", "fieldLabel": "…", "placeholder": "…", "submitLabel": "…", "privacyNote": "…", "successHeading": "…", "successBody": "…" },
  "sisterBrand": { "eyebrow": "…", "logo": { "…": "…" }, "title": "…", "paragraphs": ["…"], "note": "…", "cta": { "label": "…", "href": "…", "store": true }, "images": [] },
  "header": { "nav": [ { "label": "Drop", "href": "#drop", "store": false } ], "storeLabel": "Loja Cap Oniguiri" },
  "footer": { "sign": "…", "links": [ { "label": "…", "href": "…", "store": false } ], "tagline": "…" },
  "storeNotice": { "kicker": "…", "title": "…", "items": ["…"], "confirm": "…", "cancel": "…", "closeLabel": "…" },
  "privacy": { "title": "Política de privacidade", "updatedAt": "2026-12-03", "body": "A Ohayo é uma marca…\n\n## Quem cuida dos seus dados\n\n…" }
}
```

### `settings.playlistUrl` and `trilha.tracks[].spotifyUrl` (DVB-746)

Either `""` (no link: the player runs its demo) or the canonical `https://open.spotify.com/<kind>/<id>`, with `kind` one of
`playlist`, `album`, `track`, `artist`, `episode`, `show`, `id` `[A-Za-z0-9]+` and no query string. The editor may paste a
share link (`?si=…`, a `/intl-pt/` locale prefix, `/embed/`), a `spotify:<kind>:<id>` URI or the whole "Incorporar" embed
code (the iframe's `src` is used); the plugin stores the canonical form (`Settings\Spotify`), which the landing's
`toSpotifyUri` (`ohayo_frontend` `src/lib/spotify.ts`) accepts. Short links (`spotify.link/…`) hide the id and are refused
with a hint to use "Compartilhar > Copiar link da playlist" or "Incorporar playlist". Under the playlist field the admin
shows the Spotify embed player of the saved value.

### `privacy` (DVB-745)

The text of the site's `/privacidade` page, edited in tab **14 · Privacidade** (it needs legal review before it changes).

| Key | Type | Field | Default |
|---|---|---|---|
| `title` | string, ≤ 80 | `privacy_title` | `Política de privacidade` |
| `updatedAt` | string `YYYY-MM-DD` (a real date) | `privacy_updated` | `2026-12-03` |
| `body` | string, ≤ 20000 | `privacy_body` | `Settings\PrivacyDefault::body()` (the reviewed text, byte for byte) |

`body` is plain text with light formatting the landing renders: a line starting with `## ` is a heading, `- ` a list item,
`**bold**`, and a blank line separates paragraphs (`\n` line breaks, no HTML: tags are stripped on save). All three are
required: a field saved empty serves its default, so clearing the body brings the default text back.

All text is plain: no HTML, line breaks are `\n`. Copy is pt-BR. Limits are in `src/Settings/Schema.php` and follow SPEC §4.

## Defaults: a fresh install is the site as it is today

Every text and image the landing shows today is inside the plugin and is what the payload serves until an editor changes
it. **Nothing is written to the database on install.** A field nobody has changed serves its default, so a plugin update can
improve a default nobody has touched. A field the editor saved wins; a **required** field saved empty serves its default
again (the landing needs a value there, and an older version saved some lists empty).

- **Texts:** next to their field in `Schema::fields()`, verbatim from the landing (typos included, e.g. "Cap Oniguiri": the
  client decides if they change).
- **Images:** `assets/defaults/` (the photos of `ohayo_frontend` `public/`, about 2.3 MB) and `Settings\Defaults::images()`,
  which gives each place its file and its own alt text (the same photo is described differently on a product card and in
  Modo protagonista). An image chosen in the media library replaces it; a deleted one falls back to it, never a broken image.
  The hero crew photo is not editable (the face animation is drawn over it).
- **Drop cards:** the published products of the configured WooCommerce category (stars first, not hidden from the catalog,
  shop order, at most 8: price from `get_price()`, sizes from the `pa_tamanho` attribute, badge "Oferta" on sale, sold-out flag).
  While the category has no products the Drop shows the **eight example cards** of the landing (`R$ [preço]`).
- **Placeholders the landing already understands:** an empty price `amount`, `event.startsAt: null` (the poster keeps
  `SEXTA 20H [dd/mm]`) and `tracks[].durationSec: null` (`[0:00]`). They need `ohayo_frontend` DVB-714.
- **Not sent:** the legacy `splash.ctaEnter` / `ctaStore` (the landing no longer renders them; the poll replaced them).

| Section | Tab | Editable here |
|---|---|---|
| `meta` | 12 · Busca e compartilhamento | title, description, share image |
| `ticker` | 2 · Faixa e topo | the marquee (2–8 notices), also the strip under the splash |
| `splash` | 1 · Splash | greeting, kicker, 2 title lines, sub, poll question + 2 answers, balloon, chips (one row per chip: text + tone, added with "Adicionar chip"), 5 photos |
| `hero` | 2 · Faixa e topo | all texts and the Cap message box |
| `drop` | 3 · Drop | number, name, heading, text, foot note, button, product category |
| `protagonista` | 4 · Modo protagonista | title, lead, 1–6 photos, each with a caption and its drawing (água, fogo, vento; may repeat) |
| `trilha` | 5 · Trilha | title, heading, text, side label, 1–12 tracks (`Título \| Artista \| m:ss \| link Spotify`), playlist |
| `galera` | 6 · A galera | title, lead, 1–12 photos, each with a caption, hashtag, call |
| `event` | 7 · O rolê | all texts, date and time (Brasília), map link, share texts |
| `signup` | 8 · Cadastro | the 9 texts (validation messages stay in the code) |
| `sisterBrand` | 9 · Marca irmã | texts, Cap logo, 2 optional photos |
| `header`, `footer` | 10 · Cabeçalho e rodapé | header links (1–6) and store button label; footer sign-off, links (1–10), tagline, Instagram |
| `storeNotice` | 11 · Aviso da loja | the 6 texts |
| `settings` | 13 · Loja e ajustes | store URL, floating player, allowed origins (the playlist is in 5 · Trilha) |
| `privacy` | 14 · Privacidade | title, last review date, the text of `/privacidade` |

### Lists: links and photos

Header and footer links are edited row by row: text, link, "aviso da loja" (goes through the store notice), move up / down,
a trash button and **+** to add a row. A link is an absolute http(s) URL, an `#anchor`, or one of two placeholders that follow
the settings: `@loja` is the store URL and `@instagram` is the Instagram URL (`#galera` while it is empty). Any other `@word`
is rejected. The form posts `ohayo[id][n][label|href|store]`; the text form `Rótulo | URL | loja`, one per line, is still
accepted.

The two photo lists (`galera_items`, `protag_items`) are grids of cards: "Adicionar fotos" picks several from the media
library, files dropped on the grid are uploaded to it, a card is dragged (or moved with the arrows) to reorder and removed
with the trash button. Each item stores `image` (attachment id, 0 for none), `slot` (the bundled photo it shows while no
attachment is chosen), `caption` and, in Modo protagonista, `element`.

**Restaurar padrão** on any list brings back the plugin's items (nothing is saved until "Salvar"), and a list saved empty
serves the defaults again, so deleting a default item can always be undone.

Settings saved before the lists (`protag_{water,fire,wind}_{image,caption}`, `galera_snap_{1-8}_{image,caption}`) are read
into the lists on the fly (a photo 5–8 with an empty caption stays out), and the next save stores the lists.

### Settings tabs follow the page

The tabs follow the order the landing shows things, so an editor finds a text where they see it. A map of the page sits
above the tabs, every tab with something to edit shows a sketch of its section next to the form that updates while typing
and marks the field in focus, and the image fields show the site's own photo until another is chosen. Field ids never change
when a field moves between tabs: they are the keys of the saved option.

## Poll answers

The splash final frame asks "Já conhece a Ohayo?". The landing's **server** (a Next.js route handler, never the browser)
posts the answer here. Additive: the `landing` payload is unchanged.

`POST /wp-json/ohayo/v1/poll`, header `x-ohayo-secret`, JSON body:

```json
{ "visitorId": "0b1e…-uuid-v4", "answer": "yes", "country": "BR", "region": "SP", "city": "São Paulo", "source": "landing" }
```

| Field | Rule |
|---|---|
| `visitorId` | required, UUID. Random id kept in the visitor's first-party cookie, no personal data |
| `answer` | required, `yes` or `no` |
| `country` | optional, ISO 3166-1 alpha-2 (anything else is stored empty) |
| `region`, `city` | optional plain text, ≤ 80 / 120 chars, tags and control characters removed |
| `source` | optional, ≤ 40 chars, default `landing` |

| Status | Meaning |
|---|---|
| `201` `{"status":"recorded"}` | stored |
| `200` `{"status":"duplicate"}` | this visitor already answered: nothing changes, the **first answer stays** |
| `400` | invalid payload (`data.fields` lists the fields) |
| `401` | missing or wrong secret |
| `503` | `OHAYO_POLL_SECRET` is not set in `wp-config.php` |

```php
define( 'OHAYO_POLL_SECRET', '…32+ random characters, same value as the Next.js app (OHAYO_POLL_SECRET)…' );
```

Storage: custom table `{prefix}ohayo_poll_answers` (`id, visitor_id UNIQUE, answer, country, region, city, created_at UTC,
source`), created with `dbDelta` when `ohayo_cap_poll_db_version` is older (so the plugin writes to the database on the
first request after an update, not on install) and dropped on uninstall. The IP address and the user agent are **not**
stored. Place data is whatever the hosting reports (the landing reads `x-vercel-ip-*` or Cloudflare headers): city level at
best, empty on a local run.

Admin: **Ohayo > Enquete** shows totals and percentages, a breakdown by country, state and city, the latest answers, a date
filter and a CSV export (UTF-8 BOM, nonce and `manage_woocommerce` checked, cells starting with `= + - @` get a leading `'`).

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

## Sign-ups (additive)

The `#entra` form of the landing saves its sign-ups here. The Next.js server (`POST /api/signup`) validates the value and
forwards it; a browser never calls this endpoint and never sees the secret.

`POST /wp-json/ohayo/v1/signups`, `content-type: application/json`, header `x-ohayo-secret`:

```json
{ "contact": "(11) 91234-5678", "type": "phone" }
```

| `type` | `contact` | Stored as |
|---|---|---|
| `phone` | Brazilian number, any punctuation, optional `+55`: DDD 11–99, mobile `9XXXXXXXX` or landline `[2-5]XXXXXXX` | E.164, `+5511912345678` |
| `email` | valid e-mail, at most 190 characters | lower-cased |

| Answer | When |
|---|---|
| `201 {"status":"created"}` | stored |
| `200 {"status":"duplicate"}` | the contact is already there (compared in its stored form); nothing is added |
| `400` | value invalid for its `type`, unknown `type`, field missing |
| `401` | missing or wrong secret (compared in constant time) |
| `503` | no secret configured: the endpoint is off |
| `500` | the row could not be written |

Every answer carries `Cache-Control: no-store`. The contact is personal data and is never written to a log.

**Secret:** `OHAYO_SIGNUP_SECRET` in `wp-config.php`; when only `OHAYO_REVALIDATE_SECRET` is set (the constant of the revalidate
ping) that one is used, so a single shared secret works for both directions. The Next.js app reads
`OHAYO_SIGNUP_SECRET`, then `OHAYO_REVALIDATE_SECRET`.

**Table** `{prefix}ohayo_signups` (created with `dbDelta` on activation and on the first request after an update, dropped by
`uninstall.php`):

| Column | Type | Notes |
|---|---|---|
| `id` | bigint, auto increment | |
| `contact` | varchar(190), **unique** | the stored form above; the unique key de-duplicates |
| `type` | varchar(5) | `phone` or `email` |
| `source` | varchar(32) | `landing` |
| `status` | varchar(16) | `active` |
| `created_at` | datetime | UTC |

**Admin screen** Ohayo > Cadastros (capability `manage_woocommerce`): paginated list (20), search, filter and counts per
type, **Exportar CSV** (follows the filter; UTF-8 BOM; nonce + capability; a cell starting with `= + - @` tab or CR gets a
leading `'`, so a phone exports as text) and **Remover** with a confirmation (nonce per row) so a contact can be erased on
request (LGPD). The screen shows the privacy note.

## Analytics events and frontend logs (DVB-739, additive)

Site analytics, accesses, errors and monitoring are stored here only (no third-party service). The landing's Next.js
server batches what the browser collects and forwards it with the same secret and check as sign-ups; a browser never calls
these endpoints. Every answer carries `Cache-Control: no-store`.

**Writes** (`content-type: application/json`, header `x-ohayo-secret`). The body is `{"events": [...]}` / `{"logs": [...]}`
(or `{"items": [...]}`, a JSON list, or one object): 1 to 50 items, at most 64 KB.

`POST /wp-json/ohayo/v1/events`, one item per event:

```json
{ "type": "store_click", "target": "header:loja", "channel": "drop", "path": "/", "ts": 1764730000000, "session_id": "a1b2c3d4", "meta": { "pos": 2 } }
```

- `type`: `page_view`, `channel_view`, `click`, `cta_click`, `store_click`, `player`, `poll`, `signup`, `dead_click`,
  `rage_click` (filter `ohayo_cap_event_types`). Required.
- `target` (120), `channel` (slug, 40), `path` (starts with `/`; query and fragment cut), `ts` (Unix s/ms or ISO; older
  than a day or in the future → arrival time), `session_id` (8–64 `[A-Za-z0-9_-]`, stored only as an HMAC), `meta` (flat
  object, up to 12 scalar values, 1 KB; keys such as `email`, `phone`, `nome`, `cpf`, `ip`, `token` are dropped).

`POST /wp-json/ohayo/v1/logs`, one item per entry, `kind` `error` (default), `access` or `metric`:

| `kind` | Fields | Notes |
|---|---|---|
| `error` | `level` (`fatal`/`error`/`warning`/`info`, `warn` accepted), `message` (required, 500), `stack` (4000), `url`, `ua`, `path`, `ts`, `session_id` | same level + message + top frame + page on the same day is one row with `count` |
| `access` | `path` (required), `referrer` (stored as its domain), `utm_source`/`utm_medium`/`utm_campaign`, `device` (`mobile`/`tablet`/`desktop`/`bot`/`other`), `browser`, `os`, `country` (ISO 2), `status`, `duration_ms`, `bot` | |
| `metric` | `name` (required, `[A-Za-z0-9_.:/-]{1,60}`, e.g. `LCP`, `api:signup`, `wp:reachability`, `uptime`), `value` (required number), `rating` (`good`/`needs-improvement`/`poor`/`ok`/`fail`), `status`, `duration_ms`, `url`, `path` | |

Free text is stripped of tags and control characters; e-mails and numbers of 10+ digits become `[redacted]`. No IP is read
or stored.

| Answer | When |
|---|---|
| `201 {"accepted":n,"rejected":m,"errors":{"<index>":{"<field>":"<reason>"}}}` | at least one item stored |
| `400` | not a batch of 1–50 items, or no item valid (`data.items` has the reasons) |
| `401` / `503` | wrong secret / no secret configured |
| `413` | body over 64 KB |
| `429` | over 600 requests per minute on that endpoint (all callers together; filter `ohayo_cap_analytics_rate_limit`) |

**Reads** for the plugin's dashboard and Logs screen: logged-in users with `manage_woocommerce`, REST nonce. `from`/`to` are
local days `Y-m-d` (default: the last 30 days), answers are `{"from","to","data"}`.

- `GET /ohayo/v1/stats/events?report=summary|per_day|targets|channels|funnel|recent` (`type`, `steps=page_view,signup`, `limit`, `offset`).
- `GET /ohayo/v1/stats/logs?report=summary|per_day|top|errors|metrics|recent&kind=error|access|metric` (`by=<column>` for `top`, `limit`, `offset`).

**Tables** `{prefix}ohayo_events` and `{prefix}ohayo_logs` (one table for the three kinds, indexed on kind/date), created with
`dbDelta` on activation and when `ohayo_cap_analytics_db_version` is older, dropped by `uninstall.php`.

**Admin screen "Ohayo > Logs"** (DVB-741, capability `manage_woocommerce`): only `kind` `error` (levels fatal, error,
warning, info); accesses and metrics are stored but not shown. Cards with the period's occurrences, per level and distinct
errors; filters for the period (hoje, 7, 30 or 90 dias, or from–to days in the site's time zone), level and a text search on
message or page; a table grouped by signature (level, message, page, occurrences, days seen, first and last seen in the
site's time zone), 20 per page, each row expanding to the latest stack, URL and user agent. "Exportar CSV"
(`admin-post.php?action=ohayo_cap_logs_export`, nonce, follows the filters, UTF-8 BOM, cells starting with `=` `+` `-` `@`
get a leading apostrophe) and "Limpar logs" (POST `ohayo_cap_logs_clear`, nonce + confirm; deletes error rows only, all of
them or only those last seen before the period).

**Retention:** a daily WP-Cron job (`ohayo_cap_analytics_prune`) deletes rows older than the days set in Loja e ajustes:
events 180, errors 90, accesses 30 (the largest, kept the shortest), metrics 60.

## Checks

- `make test`: smoke tests (settings, Spotify links, the privacy text, payload, REST, revalidate ping, sign-ups, CSV, poll, analytics events and logs, the Logs screen, retention, uninstall) inside the container.
- `make test-api`: HTTP checks against the running site (CORS, cache headers, 304, read-only landing, sign-up and poll endpoints refuse without the secret; set `SIGNUP_SECRET` to also exercise accepted sign-ups).
- The live payload of a fresh install passes the frontend's own `buildLanding()` with `source: cms` and no issue, and every
  text, tone, count, image file, alt and size equals the frontend's static fallback (the site today).
