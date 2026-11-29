# ohayo-cap-connector

WordPress plugin for the CAP site. The CAP team edits the Ohayo landing content (texts, images, links, the Ohayo
product category and the allowed origin) in the WordPress admin, and the plugin serves it to the Ohayo landing
(Next.js, `ohayo_frontend`) through `GET /wp-json/ohayo/v1/content`, with cache and CORS for the allowed origin.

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
- `make wp ARGS="plugin list"` runs WP-CLI, `make shell` opens a shell, `make reset` wipes the data volumes.
