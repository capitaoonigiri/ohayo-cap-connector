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

## Build (release zip)

```bash
make build           # dist/ohayo-cap-connector-<version>.zip and its .sha256
make verify-build    # checks the zip itself (needs make up)
```

The version comes from the plugin header and must equal the `OHAYO_CAP_VERSION` constant (the build stops otherwise). The zip has
one top-level folder, `ohayo-cap-connector/`, which is what WordPress expects, and only the contents of
`plugin/ohayo-cap-connector/`: no tests, docker files or docs. It is reproducible: the same code gives the same zip and the same
checksum, so the checksum identifies a version. `make verify-build` unpacks the archive inside the WordPress container, lints
every PHP file with PHP 8.2.36 (the minimum the plugin supports) and reads the header the way WordPress does.

To release: bump `Version:` and `OHAYO_CAP_VERSION` together, `make test setup test-api build verify-build` (`make test`
ends with the uninstall check, which wipes the settings; `setup` seeds the allowed origins back for `test-api`), then install
the zip in the CAP site (Plugins > Add New > Upload > Replace current with uploaded). Tags and GitHub releases are made by hand.

## Plugin (P0)

Admin menu **Ohayo** (capability `manage_woocommerce`): fourteen tabs in the order the landing shows things (Splash, Faixa e topo, Drop, Modo protagonista, Trilha, A galera, O rolê, Cadastro, Marca irmã, Cabeçalho e rodapé, Aviso da loja, Busca e compartilhamento, Loja e ajustes) plus Privacidade (the text of the site's `/privacidade` page), a page map above them and a live sketch of the section next to each form, one form saved through
`admin-post.php` (nonce + capability, every field validated, nothing is saved when any field is invalid).
Settings live in the option `ohayo_cap_settings`; the field list, limits and defaults are in
`src/Settings/Schema.php` (they follow `ohayo_frontend` `docs/cms/SPEC.md` §4).

| Layer | Class |
| --- | --- |
| bootstrap | `Plugin` |
| core | `Core\Logger` (WooCommerce logs, source `ohayo-cap-connector`), `Core\Cache` (transients under a version counter, flushed when the option changes) |
| settings | `Settings\Schema` (fields, limits and the texts that are the default), `Settings\Defaults` (bundled images, example product cards), `Settings\PrivacyDefault` (default privacy text), `Settings\Spotify` (Spotify link / URI / embed code to the canonical link), `Settings\Repository`, `Settings\Service` |
| admin | `Admin\SettingsPage`, `Admin\SignupsPage` (Cadastros), `Admin\PollPage` (Enquete), `Admin\LogsPage` (Logs: errors and logs from the landing, filters, CSV, clear), `Admin\Branding` (menu icon and the logo in the plugin's row on the Plugins page; artwork in `assets/`) |
| api | `Api\Router` (`GET /ohayo/v1/landing`, ETag, CORS for the allowed origins), `Landing\Service` (assembles the sections and the privacy text), `Landing\Images`, `Landing\Products` (Drop cards), `Landing\Revalidate` (optional ping to the landing) |

`make setup` seeds `OHAYO_ALLOWED_ORIGINS` (the local landing, `http://localhost:3000` and `:3007`) into the allowed
origins. `make test` runs the smoke tests in `tests/smoke.php`; `make test-api` runs the HTTP checks in `tests/api.sh` (CORS, cache
headers, 304). The REST API is `GET /wp-json/ohayo/v1/landing` (DVB-510), documented in `docs/CONTRACT.md`.
