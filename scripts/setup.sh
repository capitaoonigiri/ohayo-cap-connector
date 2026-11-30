#!/usr/bin/env bash
# Idempotent WordPress + WooCommerce bootstrap for local development.
set -euo pipefail

WP="wp --allow-root --path=/var/www/html"
cd /var/www/html

if [ ! -f wp-load.php ]; then
  echo "==> Downloading WordPress ${WP_VERSION} (${WP_LOCALE})"
  $WP core download --version="${WP_VERSION}" --locale="${WP_LOCALE}" --force
fi

if [ ! -f wp-config.php ]; then
  echo "==> Creating wp-config.php"
  $WP config create --dbname="${DB_NAME}" --dbuser="${DB_USER}" --dbpass="${DB_PASSWORD}" --dbhost=db --skip-check
  $WP config set WP_DEBUG true --raw
  $WP config set WP_DEBUG_LOG true --raw
  $WP config set WP_DEBUG_DISPLAY false --raw
  $WP config set WP_ENVIRONMENT_TYPE local
  $WP config set DISALLOW_FILE_EDIT true --raw
fi

echo "==> Waiting for the database"
for _ in $(seq 1 30); do $WP db check >/dev/null 2>&1 && break || sleep 2; done

if ! $WP core is-installed >/dev/null 2>&1; then
  echo "==> Installing WordPress at ${WP_URL}"
  $WP core install --url="${WP_URL}" --title="${WP_TITLE}" \
    --admin_user="${WP_ADMIN_USER}" --admin_password="${WP_ADMIN_PASSWORD}" \
    --admin_email="${WP_ADMIN_EMAIL}" --skip-email
  $WP language core install "${WP_LOCALE}" --activate || true
  $WP option update blog_public 0
  $WP rewrite structure '/%postname%/'
fi

# Pretty permalinks (and so /wp-json/) need the WordPress rewrite block in .htaccess; WP-CLI can't write it itself.
if ! grep -q 'BEGIN WordPress' .htaccess 2>/dev/null; then
  cat >> .htaccess <<'HT'
# BEGIN WordPress
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
RewriteBase /
RewriteRule ^index\.php$ - [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . /index.php [L]
</IfModule>
# END WordPress
HT
fi

if ! $WP plugin is-installed woocommerce >/dev/null 2>&1; then
  echo "==> Installing WooCommerce ${WC_VERSION}"
  $WP plugin install woocommerce --version="${WC_VERSION}"
fi
$WP plugin activate woocommerce

echo "==> Ensuring the Ohayo product category"
$WP term get product_cat ohayo --by=slug >/dev/null 2>&1 \
  || $WP term create product_cat "Ohayo" --slug=ohayo

if [ -f wp-content/plugins/ohayo-cap-connector/ohayo-cap-connector.php ]; then
  echo "==> Activating ohayo-cap-connector"
  $WP plugin activate ohayo-cap-connector
else
  echo "==> ohayo-cap-connector not scaffolded yet (plugin/ohayo-cap-connector/ohayo-cap-connector.php): skipping"
fi

# Local landing origins (next dev) so the API accepts them; keeps whatever else is already saved.
if [ -n "${OHAYO_ALLOWED_ORIGINS:-}" ] && $WP plugin is-active ohayo-cap-connector >/dev/null 2>&1; then
  echo "==> Allowing origins: ${OHAYO_ALLOWED_ORIGINS}"
  $WP eval '
    // Only the origins, on top of what is really saved: Repository::all() would also write every default into the
    // database, and a fresh install writes nothing (a plugin update could then no longer improve a default).
    $saved = get_option( OhayoCap\Settings\Repository::OPTION, array() );
    $saved = is_array( $saved ) ? $saved : array();
    $saved["allowed_origin"] = array_values( array_filter( array_map( "trim", explode( ",", getenv( "OHAYO_ALLOWED_ORIGINS" ) ) ) ) );
    update_option( OhayoCap\Settings\Repository::OPTION, $saved, false );
    ( new OhayoCap\Core\Cache( new OhayoCap\Core\Logger() ) )->flush();
  '
fi

chown -R www-data:www-data /var/www/html
echo
echo "Ready: ${WP_URL}   admin: ${WP_URL}/wp-admin   (user ${WP_ADMIN_USER})"
$WP core version; php -v | head -1; $WP plugin list --fields=name,status,version
