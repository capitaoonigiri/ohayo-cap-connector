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

One endpoint, one request per page. The four paths in the first draft of DVB-510 (`/content`, `/products`, `/links`,
`/sister-brand`) are **not** served: the landing never calls them, and the frontend spec asks for a single payload.
The landing payload itself is read-only: write methods on `/landing` answer 404. The only write endpoint is `/signups`, an additive change that does not touch the payload.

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

Sixteen keys: `version`, `updatedAt`, `settings`, `meta`, `ticker`, `splash`, `hero`, `drop`, `protagonista`, `trilha`,
`galera`, `event`, `signup`, `sisterBrand`, `footer`, `storeNotice`. The shape of each is the frontend's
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
  "footer": { "sign": "…", "links": [ { "label": "…", "href": "…", "store": false } ], "tagline": "…" },
  "storeNotice": { "kicker": "…", "title": "…", "items": ["…"], "confirm": "…", "cancel": "…", "closeLabel": "…" }
}
```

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
| `meta` | 11 · Busca e compartilhamento | title, description, share image |
| `ticker` | 2 · Faixa e topo | the marquee (2–8 notices), also the strip under the splash |
| `splash` | 1 · Splash | greeting, kicker, 2 title lines, sub, poll question + 2 answers, balloon, chips (`Texto \| tom`), 5 photos |
| `hero` | 2 · Faixa e topo | all texts and the Cap message box |
| `drop` | 3 · Drop | number, name, heading, text, foot note, button, product category |
| `protagonista` | 4 · Modo protagonista | title, lead, 3 photos, 3 captions |
| `trilha` | 5 · Trilha | title, heading, text, side label, 1–12 tracks (`Título \| Artista \| m:ss \| link Spotify`), playlist |
| `galera` | 6 · A galera | title, lead, 8 photos + captions (a photo without caption leaves the carousel), hashtag, call |
| `event` | 7 · O rolê | all texts, date and time (Brasília), map link, share texts |
| `signup` | 8 · Cadastro | the 9 texts (validation messages stay in the code) |
| `sisterBrand`, `footer` | 9 · Marca irmã e rodapé | texts, Cap logo, 2 optional photos, footer links, Instagram |
| `storeNotice` | 10 · Aviso da loja | the 6 texts |
| `settings` | 12 · Loja e ajustes | store URL, floating player, allowed origins |

Footer links: `Rótulo | URL`, optional `| loja` (goes through the store notice), `#anchor` allowed, and two placeholders that follow the
settings: `@loja` is the store URL and `@instagram` is the Instagram URL (`#galera` while it is empty). Any other `@word` is rejected.

### Settings tabs follow the page

The tabs follow the order the landing shows things, so an editor finds a text where they see it. A map of the page sits
above the tabs, every tab with something to edit shows a sketch of its section next to the form that updates while typing
and marks the field in focus, and the image fields show the site's own photo until another is chosen. Field ids never change
when a field moves between tabs: they are the keys of the saved option.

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

## Checks

- `make test`: smoke tests (settings, payload, REST, revalidate ping, sign-ups, CSV, uninstall) inside the container.
- `make test-api`: HTTP checks against the running site (CORS, cache headers, 304, read-only, sign-up endpoint auth; set `SIGNUP_SECRET` to also exercise accepted requests).
- The live payload of a fresh install passes the frontend's own `buildLanding()` with `source: cms` and no issue, and every
  text, tone, count, image file, alt and size equals the frontend's static fallback (the site today).
