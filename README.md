# ohayo-cap-connector

WordPress plugin for the CAP site. The CAP team edits the Ohayo landing content (texts, images, links, the Ohayo
product category and the allowed origin) in the WordPress admin, and the plugin serves it to the Ohayo landing
(Next.js, `ohayo_frontend`) through `GET /wp-json/ohayo/v1/landing`, with cache and CORS for the allowed origin (contract: `docs/CONTRACT.md`).

Flow and slices: Linear project "Ohayo" (DVB-509 scaffold/core/settings, DVB-510 REST API + contract).

## Local environment

| Piece | Version |
| --- | --- |
| PHP | 8.2.36 (`php:8.2.36-apache`) |
| WordPress | 7.1.5 (WooCommerce 11.3.1 requires WP 7.0+, tested up to 7.1.5) |
| WooCommerce | 11.3.1 |
| MariaDB | 11.4 |

```bash
cp .env.example .env     # already done once; edit ports/versions if needed
make up                  # build the image, start db + wordpress
make setup               # install WP, WooCommerce, the "Ohayo" product category (idempotent)
```

- Site: http://localhost:8085 — admin: http://localhost:8085/wp-admin (`admin` / `admin`, local only)
- The plugin source is `plugin/ohayo-cap-connector/`, mounted live into `wp-content/plugins/`. Once
  `ohayo-cap-connector.php` exists, `make setup` activates it.
- `make seed` adds 12 mock WooCommerce products (7 in the `ohayo` category, 5 in `capitao-onigiri`; one out of stock, some on sale). Safe to re-run: existing SKUs are skipped.
- `make wp ARGS="plugin list"` runs WP-CLI, `make shell` opens a shell, `make reset` wipes the data volumes.

## Plugin (P0)

Admin menu **Ohayo** (capability `manage_woocommerce`): five tabs in the order the landing shows things (Splash, Faixa e topo, Marca irmã e rodapé, Busca e compartilhamento, Loja e ajustes), a page map above them and a live page sketch next to the Splash, Topo and Busca tabs, one form saved through
`admin-post.php` (nonce + capability, every field validated, nothing is saved when any field is invalid).
Settings live in the option `ohayo_cap_settings`; the field list, limits and defaults are in
`src/Settings/Schema.php` (they follow `ohayo_frontend` `docs/cms/SPEC.md` §4).

| Layer | Class |
| --- | --- |
| bootstrap | `Plugin` |
| core | `Core\Logger` (WooCommerce logs, source `ohayo-cap-connector`), `Core\Cache` (transients under a version counter, flushed when the option changes) |
| settings | `Settings\Schema`, `Settings\Repository`, `Settings\Service` |
| admin | `Admin\SettingsPage`, `Admin\Branding` (menu icon and the logo in the plugin's row on the Plugins page; artwork in `assets/`) |
| api | `Api\Router` (`GET /ohayo/v1/landing`, ETag, CORS for the allowed origins), `Landing\Service` (assembles the payload), `Landing\Revalidate` (optional ping to the landing) |

`make setup` seeds `OHAYO_ALLOWED_ORIGINS` (the local landing, `http://localhost:3000` and `:3007`) into the allowed
origins. `make test` runs the smoke tests in `tests/smoke.php`; `make test-api` runs the HTTP checks in `tests/api.sh` (CORS, cache
headers, 304). The REST API is `GET /wp-json/ohayo/v1/landing` (DVB-510), documented in `docs/CONTRACT.md`.
