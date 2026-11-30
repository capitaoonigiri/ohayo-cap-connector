<?php
/**
 * Smoke test for P0: run with `make test` (wp eval-file inside the wordpress container).
 * Restores the stored settings when it finishes.
 */

use OhayoCap\Core\Cache;
use OhayoCap\Core\Logger;
use OhayoCap\Landing\Service as LandingService;
use OhayoCap\Settings\Repository;
use OhayoCap\Settings\Schema;
use OhayoCap\Settings\Service;

$fail = 0;
$check = static function ( string $name, bool $ok ) use ( &$fail ): void {
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};

$stored  = get_option( Repository::OPTION, null );
$stamped = get_option( LandingService::UPDATED_OPTION, null );
$logger  = new Logger();
$cache   = new Cache( $logger );
$repo    = new Repository();
$service = new Service( $repo, $logger );
$landing = new LandingService( $repo, $cache );
$cache->register_hooks();
$landing->register_hooks();

$valid = Schema::defaults();
$valid['meta_description'] = 'Drop 03 tá no ar.';
$valid['hero_body']        = 'Texto do topo.';
$valid['allowed_origin']   = "https://ohayo.com.br/\nHTTP://localhost:3000";
$valid['footer_links']     = "Loja | https://loja.example/loja | loja\nGaleria | #galera";

$result = $service->validate( $valid );
$check( 'valid input has no errors', array() === $result['errors'] );
$check( 'origins normalised', array( 'https://ohayo.com.br', 'http://localhost:3000' ) === $result['values']['allowed_origin'] );
$check( 'links parsed', 2 === count( $result['values']['footer_links'] ) && true === $result['values']['footer_links'][0]['store'] && '#galera' === $result['values']['footer_links'][1]['href'] );

$bad = $valid;
$bad['meta_title']     = str_repeat( 'x', 61 );
$bad['allowed_origin'] = 'https://ohayo.com.br/path';
$bad['store_url']      = 'javascript:alert(1)';
$bad['playlist_url']   = 'https://example.com/playlist';
$bad['ticker']         = 'only one';
$bad['category']       = 'does-not-exist';
$bad['og_image_id']    = '999999';
$errors                = $service->validate( $bad )['errors'];
foreach ( array( 'meta_title', 'allowed_origin', 'store_url', 'playlist_url', 'ticker', 'category', 'og_image_id' ) as $field ) {
	$check( "rejects bad $field", isset( $errors[ $field ] ) );
}

// DVB-509 QA: the origin host itself must be syntactically valid, not just present.
foreach ( array( 'https://bad host.example', 'https://qa.example\\other', 'https://*.example.com', 'https://-bad.example', 'ftp://ohayo.com.br', 'https://ohayo.com.br:80/x' ) as $origin ) {
	$probe                   = $valid;
	$probe['allowed_origin'] = $origin;
	$check( "rejects origin $origin", isset( $service->validate( $probe )['errors']['allowed_origin'] ) );
}
$probe                   = $valid;
$probe['allowed_origin'] = "http://localhost:3007\nhttp://127.0.0.1:3000\nhttps://xn--e1afmkfd.xn--p1ai\nhttp://[::1]:8080\nhttps://Loja.Ohayo.com.br/";
$probe_result            = $service->validate( $probe );
$check( 'accepts localhost, IPv4, punycode, IPv6 and lower-cases', array() === $probe_result['errors'] && array( 'http://localhost:3007', 'http://127.0.0.1:3000', 'https://xn--e1afmkfd.xn--p1ai', 'http://[::1]:8080', 'https://loja.ohayo.com.br' ) === $probe_result['values']['allowed_origin'] );

update_option( Repository::OPTION, array( 'meta_title' => 'old' ), false );
$version = $cache->version();
$check( 'invalid save returns errors and keeps the old option', array() !== $service->save( $bad ) && 'old' === $repo->get( 'meta_title' ) && $version === $cache->version() );
$check( 'valid save returns no errors', array() === $service->save( $valid ) );
$check( 'valid save persisted', 'https://loja.example/loja' === $repo->get( 'footer_links' )[0]['href'] );
$check( 'valid save flushed the cache', $cache->version() > $version );

$cache->set( 'probe', array( 'a' => 1 ), 60 );
$check( 'cache hit', array( 'a' => 1 ) === $cache->get( 'probe' ) );
$cache->flush();
$check( 'cache miss after flush', null === $cache->get( 'probe' ) );

// P1: the `ohayo/v1` landing payload (DVB-510).
$service->save( $valid );
$entry   = $landing->get();
$payload = $entry['payload'];
$check( 'landing: version and served sections', 'ohayo/v1' === $payload['version'] && array( 'version', 'updatedAt', 'settings', 'meta', 'ticker', 'splash', 'hero' ) === array_keys( $payload ) );
$check( 'landing: reflects the saved settings', 'Texto do topo.' === $payload['hero']['body'] && 'Drop 03 tá no ar.' === $payload['meta']['description'] && $valid['ticker'] === $payload['ticker'] );
$check( 'landing: storeUrl falls back to the shop page', wc_get_page_permalink( 'shop' ) === $payload['settings']['storeUrl'] && true === $payload['settings']['playerEnabled'] );
$check( 'landing: updatedAt is stamped on save', is_string( $payload['updatedAt'] ) && false !== strtotime( $payload['updatedAt'] ) );
$check( 'landing: no ogImage without an image', ! isset( $payload['meta']['ogImage'] ) );
$check( 'landing: etag is stable until the next save', $entry['etag'] === $landing->get()['etag'] );

$changed              = $valid;
$changed['hero_body'] = 'Outro texto.';
$service->save( $changed );
$after = $landing->get();
$check( 'landing: rebuilt after a save, new etag', 'Outro texto.' === $after['payload']['hero']['body'] && $entry['etag'] !== $after['etag'] );

$noCap                     = $changed;
$noCap['cap_message_body'] = '';
$service->save( $noCap );
$check( 'landing: capMessage is left out when half empty', ! isset( $landing->get()['payload']['hero']['capMessage'] ) );

$attachments = get_posts( array( 'post_type' => 'attachment', 'numberposts' => 1, 'fields' => 'ids' ) );
if ( $attachments ) {
	$withImage                = $changed;
	$withImage['og_image_id'] = (string) $attachments[0];
	$service->save( $withImage );
	$og = $landing->get()['payload']['meta']['ogImage'] ?? null;
	$check( 'landing: ogImage from the media library', is_array( $og ) && str_starts_with( $og['src'], 'http' ) && $og['width'] > 0 && $og['height'] > 0 && array( 'src', 'alt', 'width', 'height' ) === array_keys( $og ) );
}

// REST: public GET, cache headers, conditional request.
rest_get_server();
$response = rest_do_request( new WP_REST_Request( 'GET', '/ohayo/v1/landing' ) );
$headers  = $response->get_headers();
$check( 'rest: GET /ohayo/v1/landing answers 200 without authentication', 200 === $response->get_status() && 'ohayo/v1' === $response->get_data()['version'] );
$check( 'rest: Cache-Control and ETag', str_contains( $headers['Cache-Control'] ?? '', 'max-age=60' ) && str_starts_with( $headers['ETag'] ?? '', '"' ) );
$conditional = new WP_REST_Request( 'GET', '/ohayo/v1/landing' );
$conditional->set_header( 'If-None-Match', $headers['ETag'] );
$check( 'rest: 304 on a matching If-None-Match', 304 === rest_do_request( $conditional )->get_status() );
$check( 'rest: no write methods', 404 === rest_do_request( new WP_REST_Request( 'POST', '/ohayo/v1/landing' ) )->get_status() || 405 === rest_do_request( new WP_REST_Request( 'POST', '/ohayo/v1/landing' ) )->get_status() );

// Revalidate ping: off without the constants, a non-blocking POST with the secret header when they are set.
$sent = array();
add_filter(
	'pre_http_request',
	static function ( $pre, array $args, string $url ) use ( &$sent ) {
		$sent[] = array( 'url' => $url, 'args' => $args );
		return array( 'headers' => array(), 'body' => '', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
	},
	10,
	3
);
$ping = static fn ( string $body ) => $service->save( array_merge( $changed, array( 'hero_body' => $body ) ) );
if ( ! defined( 'OHAYO_NEXT_URL' ) ) {
	$ping( 'Sem constantes.' );
	$check( 'revalidate: no ping without the constants', array() === $sent );
	define( 'OHAYO_NEXT_URL', 'https://landing.test/' );
	define( 'OHAYO_REVALIDATE_SECRET', 'smoke-secret-smoke-secret-smoke-secret' );
}
$sent = array();
$ping( 'Com constantes.' );
$check( 'revalidate: POST /api/revalidate with the landing tag', 1 === count( $sent ) && 'https://landing.test/api/revalidate' === $sent[0]['url'] && 'POST' === $sent[0]['args']['method'] && false === $sent[0]['args']['blocking'] );
$check( 'revalidate: secret header and body', 'smoke-secret-smoke-secret-smoke-secret' === ( $sent[0]['args']['headers']['x-ohayo-secret'] ?? '' ) && array( 'tags' => array( 'landing' ) ) === json_decode( $sent[0]['args']['body'], true ) );
$sent = array();
$service->save( array_merge( $changed, array( 'hero_body' => 'Com constantes.' ) ) );
$check( 'revalidate: an unchanged save does not ping', array() === $sent );

// Splash texts (DVB-709): the copy on screen today is the default, and every text is editable.
$defaults = Schema::defaults();
$splash0  = $landing->build()['splash'];
$check( 'splash: defaults are the copy on screen today', 'Bom dia, galera' === $splash0['greeting'] && 'Drop 03 · no ar' === $splash0['kicker'] && array( 'CHAMANDO', 'GALERA...' ) === $splash0['titleLines'] && 'Sozinho é uma letra. Junto é Ohayo.' === $splash0['sub'] && 'Bom dia :|' === $splash0['bubble'] );
$check( 'splash: default poll is the question on the final frame', array( 'question' => 'Já conhece a Ohayo?', 'yes' => 'Sim', 'no' => 'Não' ) === $splash0['poll'] );
$check( 'splash: 8 default chips with their tones', 8 === count( $splash0['tags'] ) && array( 'label' => 'Drop 03', 'tone' => 'drop' ) === $splash0['tags'][0] && array( 'label' => 'オハヨ', 'tone' => 'default' ) === $splash0['tags'][4] && array( 'label' => 'Do P ao XGG', 'tone' => 'drop' ) === $splash0['tags'][7] );
$check( 'splash: tiles and the legacy buttons are not sent (the landing keeps its own)', ! isset( $splash0['tiles'], $splash0['ctaEnter'], $splash0['ctaStore'] ) );

$edit                         = $valid;
$edit['splash_greeting']      = 'Oi, galera';
$edit['splash_title_1']       = 'VEM';
$edit['splash_title_2']       = 'AÍ...';
$edit['splash_poll_question'] = 'Já viu o drop?';
$edit['splash_poll_no']       = 'Ainda não';
$edit['splash_tags']          = "Novo | new\nDrop 04 | DROP\nsem tom";
$check( 'splash: an edit saves', array() === $service->save( $edit ) );
$splash1 = $landing->get()['payload']['splash'];
$check( 'splash: edits reach the payload', 'Oi, galera' === $splash1['greeting'] && array( 'VEM', 'AÍ...' ) === $splash1['titleLines'] && 'Já viu o drop?' === $splash1['poll']['question'] && 'Ainda não' === $splash1['poll']['no'] );
$check( 'splash: chips parse (tone case-insensitive, missing tone = default)', array( array( 'label' => 'Novo', 'tone' => 'new' ), array( 'label' => 'Drop 04', 'tone' => 'drop' ), array( 'label' => 'sem tom', 'tone' => 'default' ) ) === $splash1['tags'] );

foreach ( array(
	'unknown tone'     => "Novo | neon\nOutro | drop",
	'too few chips'    => 'Só um | drop',
	'too many chips'   => implode( "\n", array_map( static fn ( int $n ): string => "Chip $n | drop", range( 1, 9 ) ) ),
	'label too long'   => str_repeat( 'x', 25 ) . " | drop\nOutro | drop",
	'empty label'      => " | drop\nOutro | drop",
) as $name => $chips ) {
	$bad = $valid;
	$bad['splash_tags'] = $chips;
	$check( "splash: rejects chips ($name)", isset( $service->validate( $bad )['errors']['splash_tags'] ) );
}
foreach ( array( 'splash_title_1' => 13, 'splash_greeting' => 25, 'splash_kicker' => 33, 'splash_sub' => 61, 'splash_poll_question' => 33, 'splash_poll_yes' => 17, 'splash_bubble' => 17 ) as $field => $over ) {
	$bad           = $valid;
	$bad[ $field ] = str_repeat( 'x', $over );
	$check( "splash: $field over its limit is rejected", isset( $service->validate( $bad )['errors'][ $field ] ) );
}
$bad                    = $valid;
$bad['splash_poll_yes'] = '';
$check( 'splash: an empty required text is rejected', isset( $service->validate( $bad )['errors']['splash_poll_yes'] ) );

// Tabs follow the order of the page, and moving a field between tabs never renames it (the ids are the saved keys).
$ids = array_keys( Schema::fields() );
$legacy_ids = array( 'category', 'allowed_origin', 'store_url', 'playlist_url', 'instagram_url', 'player_enabled', 'meta_title', 'meta_description', 'ticker', 'hero_kicker', 'hero_title', 'hero_figcaption', 'hero_heading', 'hero_body', 'hero_cta_signup', 'hero_cta_store', 'cap_message_label', 'cap_message_body', 'og_image_id', 'sister_logo_id', 'footer_links' );
$missing    = array_diff( $legacy_ids, $ids );
$check( 'schema: every field that existed before still exists (saved settings keep working)' . ( $missing ? ' - missing: ' . implode( ', ', $missing ) : '' ), array() === $missing );
$check( 'schema: tabs follow the page order', array( 'splash', 'topo', 'rodape', 'busca', 'loja' ) === array_keys( Schema::groups() ) );
$check( 'schema: every field belongs to a tab', array() === array_diff( array_column( Schema::fields(), 'group' ), array_keys( Schema::groups() ) ) );
$check( 'schema: the ticker is in the top tab, with the splash noted in its help', 'topo' === Schema::fields()['ticker']['group'] && str_contains( Schema::fields()['ticker']['help'], 'splash' ) );
$check( 'schema: the page map only points at tabs that exist', array() === array_diff( array_filter( array_column( Schema::page_map(), 'group' ) ), array_keys( Schema::groups() ) ) );
$check( 'schema: the page map starts at the splash and ends at the footer', 'Splash' === Schema::page_map()[0]['label'] && 'Rodapé' === Schema::page_map()[ count( Schema::page_map() ) - 1 ]['label'] );
$check( 'schema: fields the landing does not read are flagged', false === Schema::fields()['footer_links']['live'] && false === Schema::fields()['sister_logo_id']['live'] && false === Schema::fields()['category']['live'] && true === Schema::fields()['splash_tags']['live'] && true === Schema::fields()['hero_body']['live'] );
$check( 'schema: only the footer tab is "em breve"', false === Schema::group_is_live( 'rodape' ) && Schema::group_is_live( 'splash' ) && Schema::group_is_live( 'topo' ) && Schema::group_is_live( 'busca' ) && Schema::group_is_live( 'loja' ) );

// Branding (DVB-690): icon files, and the logo in the plugin row on the Plugins page only.
$assets = OHAYO_CAP_DIR . 'assets/';
foreach ( array( 'icon.svg', 'logo-wordmark.svg' ) as $file ) {
	$check( "branding: $file is a non-empty SVG", is_readable( $assets . $file ) && str_contains( (string) file_get_contents( $assets . $file ), '<svg' ) );
}
foreach ( array( 128, 256 ) as $size ) {
	$info = @getimagesize( $assets . "icon-{$size}x{$size}.png" );
	$check( "branding: icon-{$size}x{$size}.png is a {$size}px PNG", is_array( $info ) && $size === $info[0] && $size === $info[1] && 'image/png' === $info['mime'] );
}
$branding = new \OhayoCap\Admin\Branding();
$rowCss   = $branding->plugin_row_css();
$check( 'branding: row CSS targets this plugin only, with the icon as background', str_contains( $rowCss, 'tr[data-plugin="ohayo-cap-connector/ohayo-cap-connector.php"] .plugin-description::before' ) && str_contains( $rowCss, '/assets/icon.svg' ) );
$check( 'branding: menu CSS keeps the logo at full opacity', str_contains( $branding->menu_css(), '.toplevel_page_ohayo-cap' ) && str_contains( $branding->menu_css(), 'opacity:1' ) );
$check( 'assets: the version changes with the file, so a browser never keeps an old admin.js', preg_match( '/^' . preg_quote( OHAYO_CAP_VERSION, '/' ) . '\.\d{9,}$/', \OhayoCap\Admin\Branding::asset_version( 'admin.js' ) ) === 1 && \OhayoCap\Admin\Branding::asset_version( 'admin.js' ) !== OHAYO_CAP_VERSION && OHAYO_CAP_VERSION === \OhayoCap\Admin\Branding::asset_version( 'no-such-file.js' ) );
$check( 'branding: asset URLs point at the plugin assets folder', str_ends_with( \OhayoCap\Admin\Branding::asset_url( 'icon.svg' ), '/assets/icon.svg' ) );

// The row logo is CSS because core runs kses on the description after `all_plugins` (an <img> would be stripped).
$stripped = wp_kses( '<img src="x" /> Description.', array( 'a' => array(), 'code' => array(), 'em' => array(), 'strong' => array() ) );
$check( 'branding: kses strips an <img> from the description (why the row logo is CSS)', ! str_contains( $stripped, '<img' ) );

// Release (DVB-712): the version is the same in the header and in the constant, and uninstall removes what the plugin wrote.
$headerData = get_plugin_data( OHAYO_CAP_FILE, false, false );
$check( 'release: the plugin header version equals OHAYO_CAP_VERSION', '' !== $headerData['Version'] && OHAYO_CAP_VERSION === $headerData['Version'] );

$service->save( $changed ); // Makes sure the settings, the cache counter and the updated-at stamp all exist.
$landing->get();            // Writes a cached payload transient under the current cache version.
set_transient( 'ohayo_cap_draft_999', array( 'input' => array(), 'errors' => array() ), 60 );
set_transient( 'someone_elses_transient', 'keep', 60 );
$before = array( get_option( Repository::OPTION ), get_option( Cache::VERSION_OPTION ), get_option( LandingService::UPDATED_OPTION ), get_transient( 'ohayo_cap_v' . $cache->version() . '_landing' ), get_transient( 'ohayo_cap_draft_999' ) );
$check( 'uninstall (setup): everything the plugin writes exists before', ! in_array( false, $before, true ) );
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	define( 'WP_UNINSTALL_PLUGIN', plugin_basename( OHAYO_CAP_FILE ) );
}
include OHAYO_CAP_DIR . 'uninstall.php';
wp_cache_flush();
$check( 'uninstall: the settings, the cache counter and the updated-at stamp are gone', false === get_option( Repository::OPTION ) && false === get_option( Cache::VERSION_OPTION ) && false === get_option( LandingService::UPDATED_OPTION ) );
$check( 'uninstall: the cached payload and the form draft are gone, whatever the cache version', false === get_transient( 'ohayo_cap_v' . $cache->version() . '_landing' ) && false === get_transient( 'ohayo_cap_draft_999' ) );
$check( 'uninstall: another plugin\'s transient is left alone', 'keep' === get_transient( 'someone_elses_transient' ) );
delete_transient( 'someone_elses_transient' );

if ( null === $stored ) {
	delete_option( Repository::OPTION );
} else {
	update_option( Repository::OPTION, $stored, false );
}
if ( null === $stamped ) {
	delete_option( LandingService::UPDATED_OPTION );
} else {
	update_option( LandingService::UPDATED_OPTION, $stamped, false );
}

echo $fail ? "\n$fail failed\n" : "\nall passed\n";
exit( $fail ? 1 : 0 );
