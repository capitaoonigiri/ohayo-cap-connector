#!/usr/bin/env bash
# Idempotent WooCommerce mock data for local development (pt-BR, CAP / Capitão Onigiri merch).
# Run with `make seed`. Products are skipped when their SKU already exists.
set -euo pipefail

cd /var/www/html
PHP_FILE="$(mktemp /tmp/ohayo-seed-XXXXXX.php)"
trap 'rm -f "$PHP_FILE"' EXIT

cat > "$PHP_FILE" <<'PHP'
<?php
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

function ohy_term(string $name, string $slug): int {
	$t = get_term_by('slug', $slug, 'product_cat');
	if ($t) { return (int) $t->term_id; }
	$r = wp_insert_term($name, 'product_cat', ['slug' => $slug]);
	return (int) $r['term_id'];
}

// Placeholder featured image drawn with GD: solid colour + label, no external assets.
function ohy_image(string $label, array $rgb): int {
	$im = imagecreatetruecolor(600, 600);
	imagefill($im, 0, 0, imagecolorallocate($im, $rgb[0], $rgb[1], $rgb[2]));
	$ink = imagecolorallocate($im, 10, 10, 10);
	$white = imagecolorallocate($im, 255, 255, 255);
	imagefilledrectangle($im, 40, 40, 560, 560, $white);
	imagefilledrectangle($im, 52, 52, 548, 548, imagecolorallocate($im, $rgb[0], $rgb[1], $rgb[2]));
	imagestring($im, 5, 70, 290, strtoupper(iconv('UTF-8', 'ASCII//TRANSLIT', $label)), $ink);
	$tmp = wp_tempnam('ohy.png');
	imagepng($im, $tmp);
	imagedestroy($im);
	$id = media_handle_sideload(['name' => sanitize_title($label) . '.png', 'tmp_name' => $tmp], 0);
	return is_wp_error($id) ? 0 : (int) $id;
}

$ohayo = ohy_term('Ohayo', 'ohayo');
$cap   = ohy_term('Capitão Onigiri', 'capitao-onigiri');

// sku, name, short description, regular price, sale price, stock (0 = out), category, colour
$items = [
	['OHY-BONE-001',  'Boné Ohayo Drop 03',        'Boné aba curva com o O que muda de cara.',            '129.90', '',       25, $ohayo, [109, 40, 217]],
	['OHY-CAMI-001',  'Camiseta Ohayo Preta',      'Camiseta de algodão com o logo carimbado.',           '99.90',  '79.90',  40, $ohayo, [10, 10, 10]],
	['OHY-CAMI-002',  'Camiseta Ohayo Chiado',     'Estampa de TV fora do ar, edição limitada.',          '109.90', '',       18, $ohayo, [162, 28, 175]],
	['OHY-ADES-001',  'Cartela de Adesivos Ohayo', '12 adesivos de carinhas Ohayo.',                      '19.90',  '',       200, $ohayo, [155, 229, 44]],
	['OHY-ECOB-001',  'Ecobag Ohayo',              'Ecobag de lona com o logo.',                          '49.90',  '',       0,  $ohayo, [250, 204, 21]],
	['OHY-CANE-001',  'Caneca Ohayo Canal 03',     'Caneca de cerâmica 350 ml.',                          '44.90',  '',       35, $ohayo, [56, 189, 248]],
	['OHY-POST-001',  'Pôster Ohayo A3',           'Pôster A3 em papel fosco.',                           '34.90',  '',       60, $ohayo, [251, 113, 133]],
	['CAP-BONE-001',  'Boné Capitão Onigiri',      'Boné clássico da Capitão Onigiri.',                   '119.90', '',       30, $cap,   [220, 38, 38]],
	['CAP-CAMI-001',  'Camiseta Capitão Onigiri',  'Camiseta branca com o capitão estampado.',            '89.90',  '',       50, $cap,   [245, 245, 244]],
	['CAP-CHAV-001',  'Chaveiro Onigiri',          'Chaveiro emborrachado em formato de onigiri.',        '24.90',  '',       120, $cap,  [34, 197, 94]],
	['CAP-ADES-001',  'Adesivo Capitão Onigiri',   'Adesivo vinil recortado, 8 cm.',                      '9.90',   '',       300, $cap,  [249, 115, 22]],
	['CAP-MOCH-001',  'Mochila Capitão Onigiri',   'Mochila resistente com bolso para notebook.',         '199.90', '169.90', 12, $cap,   [30, 64, 175]],
];

$made = 0; $skipped = 0;
foreach ($items as [$sku, $name, $short, $price, $sale, $stock, $cat, $rgb]) {
	if (wc_get_product_id_by_sku($sku)) { $skipped++; continue; }
	$p = new WC_Product_Simple();
	$p->set_name($name);
	$p->set_sku($sku);
	$p->set_status('publish');
	$p->set_short_description($short);
	$p->set_description($short . ' Item de demonstração para o ambiente de desenvolvimento.');
	$p->set_regular_price($price);
	if ($sale !== '') { $p->set_sale_price($sale); }
	$p->set_manage_stock(true);
	$p->set_stock_quantity($stock);
	$p->set_stock_status($stock > 0 ? 'instock' : 'outofstock');
	$p->set_category_ids([$cat]);
	$img = ohy_image($name, $rgb);
	if ($img) { $p->set_image_id($img); }
	$p->save();
	$made++;
}
WP_CLI::success("Seeded $made product(s), skipped $skipped existing.");
PHP

wp --allow-root --path=/var/www/html eval-file "$PHP_FILE"
chown -R www-data:www-data /var/www/html/wp-content/uploads 2>/dev/null || true
wp --allow-root --path=/var/www/html wc product list --user=1 --fields=id,sku,name,regular_price,sale_price,stock_status --format=table 2>/dev/null \
  || wp --allow-root --path=/var/www/html post list --post_type=product --fields=ID,post_title,post_status
