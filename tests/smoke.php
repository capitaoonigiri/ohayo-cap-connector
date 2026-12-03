<?php
/**
 * Smoke test for P0: run with `make test` (wp eval-file inside the wordpress container).
 * Restores the stored settings when it finishes.
 */

use OhayoCap\Core\Cache;
use OhayoCap\Core\Logger;
use OhayoCap\Admin\LogsPage;
use OhayoCap\Admin\PollPage;
use OhayoCap\Landing\Service as LandingService;
use OhayoCap\Poll\Repository as PollRepository;
use OhayoCap\Poll\Schema as PollSchema;
use OhayoCap\Poll\Service as PollService;
use OhayoCap\Settings\Defaults;
use OhayoCap\Settings\Repository;
use OhayoCap\Settings\Schema;
use OhayoCap\Settings\Service;
use OhayoCap\Settings\PrivacyDefault;
use OhayoCap\Settings\Spotify;
use OhayoCap\Signups\Csv;
use OhayoCap\Signups\Repository as SignupsRepository;
use OhayoCap\Signups\Schema as SignupsSchema;
use OhayoCap\Signups\Service as SignupsService;
use OhayoCap\Api\SignupsRoute;
use OhayoCap\Analytics\EventsRepository;
use OhayoCap\Analytics\LogsRepository;
use OhayoCap\Analytics\Range;
use OhayoCap\Analytics\Sanitizer;
use OhayoCap\Analytics\Schema as AnalyticsSchema;
use OhayoCap\Analytics\Service as AnalyticsService;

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
$check( 'landing: version and every section of the landing is served', 'ohayo/v1' === $payload['version'] && array( 'version', 'updatedAt', 'settings', 'meta', 'ticker', 'splash', 'hero', 'drop', 'protagonista', 'trilha', 'galera', 'event', 'signup', 'sisterBrand', 'header', 'footer', 'storeNotice', 'privacy' ) === array_keys( $payload ) );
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
// A dev wp-config may already define the constants (e.g. a local Next.js): expect the values in effect.
$check( 'revalidate: POST /api/revalidate with the landing tag', 1 === count( $sent ) && untrailingslashit( (string) OHAYO_NEXT_URL ) . '/api/revalidate' === $sent[0]['url'] && 'POST' === $sent[0]['args']['method'] && false === $sent[0]['args']['blocking'] );
$check( 'revalidate: secret header and body', (string) OHAYO_REVALIDATE_SECRET === ( $sent[0]['args']['headers']['x-ohayo-secret'] ?? '' ) && array( 'tags' => array( 'landing' ) ) === json_decode( $sent[0]['args']['body'] ?? '', true ) );
$sent = array();
$service->save( array_merge( $changed, array( 'hero_body' => 'Com constantes.' ) ) );
$check( 'revalidate: an unchanged save does not ping', array() === $sent );

// Splash texts (DVB-709): the copy on screen today is the default, and every text is editable.
$defaults = Schema::defaults();
$splash0  = $landing->build()['splash'];
$check( 'splash: defaults are the copy on screen today', 'Bom dia, galera' === $splash0['greeting'] && 'Drop 03 · no ar' === $splash0['kicker'] && 'CHAMANDO GALERA...' === $splash0['title'] && 100 === $splash0['titleSize'] && 'Sozinho é uma letra. Junto é Ohayo.' === $splash0['sub'] && 'Bom dia :|' === $splash0['bubble'] );
$check( 'splash: default poll is the question on the final frame', array( 'question' => 'Já conhece a Ohayo?', 'yes' => 'Sim', 'no' => 'Não' ) === $splash0['poll'] );
$check( 'splash: 8 default chips with their tones', 8 === count( $splash0['tags'] ) && array( 'label' => 'Drop 03', 'tone' => 'drop' ) === $splash0['tags'][0] && array( 'label' => 'オハヨ', 'tone' => 'default' ) === $splash0['tags'][4] && array( 'label' => 'Do P ao XGG', 'tone' => 'drop' ) === $splash0['tags'][7] );
$check( 'splash: the five photos are served, the legacy buttons are not (the landing no longer renders them)', 5 === count( $splash0['tiles'] ) && ! isset( $splash0['ctaEnter'], $splash0['ctaStore'] ) );

$edit                         = $valid;
$edit['splash_greeting']      = 'Oi, galera';
$edit['splash_title']         = 'VEM AÍ...';
$edit['splash_title_size']    = 70;
$edit['splash_poll_question'] = 'Já viu o drop?';
$edit['splash_poll_no']       = 'Ainda não';
$edit['splash_tags']          = "Novo | new\nDrop 04 | DROP\nsem tom";
$check( 'splash: an edit saves', array() === $service->save( $edit ) );
$splash1 = $landing->get()['payload']['splash'];
$check( 'splash: edits reach the payload', 'Oi, galera' === $splash1['greeting'] && 'VEM AÍ...' === $splash1['title'] && 70 === $splash1['titleSize'] && 'Já viu o drop?' === $splash1['poll']['question'] && 'Ainda não' === $splash1['poll']['no'] );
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
// DVB-736: the admin posts chips as rows (one per "Adicionar chip"); blank rows are dropped, the stored shape stays.
$rows                = $valid;
$rows['splash_tags'] = array(
	array( 'label' => 'Drop 05', 'tone' => 'drop' ),
	array( 'label' => '', 'tone' => 'new' ),
	array( 'label' => ' Novo ', 'tone' => 'NEW' ),
	array( 'label' => 'Sem tom' ),
);
$rows_result = $service->validate( $rows );
$check( 'splash: chips post as rows (blank rows dropped, tone case-insensitive, missing tone = default)', ! isset( $rows_result['errors']['splash_tags'] ) && array( array( 'label' => 'Drop 05', 'tone' => 'drop' ), array( 'label' => 'Novo', 'tone' => 'new' ), array( 'label' => 'Sem tom', 'tone' => 'default' ) ) === $rows_result['values']['splash_tags'] );
foreach ( array(
	'row with unknown tone' => array( array( 'label' => 'Novo', 'tone' => 'neon' ), array( 'label' => 'Outro', 'tone' => 'drop' ) ),
	'one row'               => array( array( 'label' => 'Só um', 'tone' => 'drop' ) ),
	'all rows blank'        => array( array( 'label' => '', 'tone' => 'drop' ), array( 'label' => '  ', 'tone' => 'drop' ) ),
	'nine rows'             => array_map( static fn ( int $n ): array => array( 'label' => "Chip $n", 'tone' => 'drop' ), range( 1, 9 ) ),
	'row label too long'    => array( array( 'label' => str_repeat( 'x', 25 ), 'tone' => 'drop' ), array( 'label' => 'Outro', 'tone' => 'drop' ) ),
) as $name => $chips ) {
	$bad                = $valid;
	$bad['splash_tags'] = $chips;
	$check( "splash: rejects chip rows ($name)", isset( $service->validate( $bad )['errors']['splash_tags'] ) );
}
foreach ( array( '0', '49', '151', '1.5', 'abc', '' ) as $size ) {
	$bad                       = $valid;
	$bad['splash_title_size']  = $size;
	$check( "splash: title size '$size' is rejected", isset( $service->validate( $bad )['errors']['splash_title_size'] ) );
}
foreach ( array( 'splash_title' => 41, 'splash_greeting' => 25, 'splash_kicker' => 33, 'splash_sub' => 61, 'splash_poll_question' => 33, 'splash_poll_yes' => 17, 'splash_bubble' => 17 ) as $field => $over ) {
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
$check( 'schema: tabs follow the page order', array( 'splash', 'topo', 'drop', 'protagonista', 'trilha', 'galera', 'role', 'cadastro', 'rodape', 'cabecalho', 'aviso', 'busca', 'loja', 'privacidade' ) === array_keys( Schema::groups() ) );
$check( 'schema: header and footer have their own tab (DVB-725)', array( 'cabecalho' ) === array_values( array_unique( array_map( static fn ( string $id ): string => Schema::fields()[ $id ]['group'], array( 'header_nav', 'header_store_label', 'footer_sign', 'footer_links', 'footer_tagline', 'instagram_url' ) ) ) ) );
$check( 'schema: every field belongs to a tab', array() === array_diff( array_column( Schema::fields(), 'group' ), array_keys( Schema::groups() ) ) );
$check( 'schema: the ticker is in the top tab, with the splash noted in its help', 'topo' === Schema::fields()['ticker']['group'] && str_contains( Schema::fields()['ticker']['help'], 'splash' ) );
$check( 'schema: the page map only points at tabs that exist', array() === array_diff( array_filter( array_column( Schema::page_map(), 'group' ) ), array_keys( Schema::groups() ) ) );
$check( 'schema: the page map starts at the splash, covers every tab that is a section and ends at the store notice', 'Splash' === Schema::page_map()[0]['label'] && 'Aviso da loja' === Schema::page_map()[ count( Schema::page_map() ) - 1 ]['label'] && array() === array_diff( array( 'splash', 'topo', 'drop', 'protagonista', 'trilha', 'galera', 'role', 'cadastro', 'rodape', 'cabecalho', 'aviso' ), array_column( Schema::page_map(), 'group' ) ) );
$check( 'schema: every field reaches the landing now (nothing is marked em breve)', array() === array_filter( array_column( Schema::fields(), 'live' ), static fn ( $live ): bool => ! $live ) );
$check( 'schema: no tab is em breve', array() === array_filter( array_keys( Schema::groups() ), static fn ( string $g ): bool => ! Schema::group_is_live( $g ) ) );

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

// Every section (DVB-714): the defaults are the site today, and everything editable reaches the payload.
$check( 'defaults: every default value passes validation (all the original texts respect their limits)', array() === $service->validate( Schema::defaults() )['errors'] );
$missing_images = array();
foreach ( Defaults::images() as $def ) {
	if ( ! is_readable( OHAYO_CAP_DIR . 'assets/defaults/' . $def[0] ) ) {
		$missing_images[] = $def[0];
	}
}
$check( 'defaults: every bundled image exists in the plugin' . ( $missing_images ? ' - missing: ' . implode( ', ', $missing_images ) : '' ), array() === $missing_images );
$fire = Defaults::image( 'protag_fire' );
$check( 'defaults: an image is an absolute URL into the plugin, with its real size and its own alt', str_starts_with( $fire['src'], 'http' ) && str_contains( $fire['src'], '/assets/defaults/fx-fire.jpg' ) && 1200 === $fire['width'] && 1600 === $fire['height'] && str_starts_with( $fire['alt'], 'Pessoa em pose de luta' ) );
$check( 'defaults: the same photo has a different alt on a product card and in Modo protagonista', Defaults::image( 'product_1' )['alt'] !== Defaults::image( 'protag_fire' )['alt'] && Defaults::image( 'product_1' )['src'] === Defaults::image( 'protag_fire' )['src'] );
$check( 'defaults: an unknown image key is null, not a broken URL', null === Defaults::image( 'nope' ) );

// A category with no products: the Drop falls back to the eight example cards. (Created here, removed at the end.)
$empty_term = wp_insert_term( 'Ohayo vazia (teste)', 'product_cat', array( 'slug' => 'ohayo-vazia-teste' ) );
$empty_id   = is_wp_error( $empty_term ) ? (int) $empty_term->get_error_data( 'term_exists' ) : (int) $empty_term['term_id'];
update_option( Repository::OPTION, array( 'category' => 'ohayo-vazia-teste' ), false ); // A fresh install: nothing else saved.
$fresh = $landing->build();
$d     = $fresh['drop'];
$check( 'fresh install: the Drop texts are the site today', '03' === $d['number'] && 'Metal Katana' === $d['name'] && 'Arte pesada, palavra gentil.' === $d['heading'] && 'Frete grátis acima de R$ 250' === $d['footNote'] && 'Ver o drop inteiro na loja' === $d['ctaLabel'] );
$check( 'fresh install: the Drop shows the 8 example cards (ids 1-8, no price yet)', 8 === count( $d['products'] ) && array( 1, 8 ) === array( $d['products'][0]['id'], $d['products'][7]['id'] ) && 'Camiseta Metal Katana — preta' === $d['products'][0]['name'] && '' === $d['products'][0]['price']['amount'] && 'R$ [preço]' === $d['products'][0]['price']['formatted'] );
$check( 'fresh install: example card 1 has its badges and its own photo', array( array( 'label' => 'Drop 03', 'tone' => 'drop' ), array( 'label' => 'Novo', 'tone' => 'new' ) ) === $d['products'][0]['badges'] && str_ends_with( $d['products'][0]['image']['src'], '/fx-fire.jpg' ) && 'P–XGG unissex' === $d['products'][0]['sizes']['label'] );
$check( 'fresh install: Modo protagonista has water, fire and wind with their photos and captions', array( 'water', 'fire', 'wind' ) === array_column( $fresh['protagonista']['frames'], 'element' ) && str_ends_with( $fresh['protagonista']['frames'][0]['image']['src'], '/fx-water.jpg' ) && '02 · Fogo — anel' === $fresh['protagonista']['frames'][1]['caption'] );
$check( 'fresh install: the setlist is six placeholder tracks with no duration yet', 6 === count( $fresh['trilha']['tracks'] ) && '[Nome da faixa]' === $fresh['trilha']['tracks'][0]['title'] && null === $fresh['trilha']['tracks'][0]['durationSec'] && 'Lado A' === $fresh['trilha']['sideLabel'] );
$check( 'fresh install: A galera has the 8 photos (4 real, 4 provisional) and the hashtag', 8 === count( $fresh['galera']['snaps'] ) && 'Fila do rolê' === $fresh['galera']['snaps'][2]['caption'] && str_ends_with( $fresh['galera']['snaps'][2]['image']['src'], '/crew.jpg' ) && '#ohayo' === $fresh['galera']['hashtag'] );
$check( 'fresh install: the poster has no date yet (null, so the page keeps its placeholder)', null === $fresh['event']['startsAt'] && 'O ROLÊ' === $fresh['event']['title'] && '[Nome do lugar]' === $fresh['event']['venue'] );
$check( 'fresh install: signup, store notice and Cap logo are the site today', 'ENTRA PRO ROLÊ' === $fresh['signup']['title'] && 3 === count( $fresh['storeNotice']['items'] ) && 'Bora pra loja ↗' === $fresh['storeNotice']['confirm'] && str_ends_with( $fresh['sisterBrand']['logo']['src'], '/cap-onigiri-logo.png' ) && 2303 === $fresh['sisterBrand']['logo']['width'] && array() === $fresh['sisterBrand']['images'] );
$store_now = $fresh['settings']['storeUrl'];
$footer    = $fresh['footer']['links'];
$check( 'fresh install: the footer has 8 links and @loja / @instagram resolve (store URL, #galera until Instagram is set)', 8 === count( $footer ) && $store_now === $footer[4]['href'] && true === $footer[4]['store'] && '#galera' === $footer[7]['href'] && '#drop' === $footer[0]['href'] );
$check( 'fresh install: the splash has its five photos', 5 === count( $fresh['splash']['tiles'] ) && str_ends_with( $fresh['splash']['tiles'][0]['src'], '/splash-tile-01.jpg' ) && '' === $fresh['splash']['tiles'][0]['alt'] );
$check( 'fresh install: the payload is valid JSON with no empty required image', false !== wp_json_encode( $fresh ) && ! in_array( null, array( $fresh['sisterBrand']['logo'], $fresh['protagonista']['frames'][0]['image'] ), true ) );

// With products in the shop category (the seeded ones in the dev site): real cards, not the examples.
$seeded = function_exists( 'wc_get_products' ) ? wc_get_products( array( 'category' => array( 'ohayo' ), 'status' => 'publish', 'limit' => 1 ) ) : array();
if ( $seeded ) {
	update_option( Repository::OPTION, array( 'category' => 'ohayo' ), false );
	$shop  = $landing->build()['drop'];
	$first = $shop['products'][0];
	$check( 'shop products: the category\'s products replace the example cards (1 to 8)', count( $shop['products'] ) >= 1 && count( $shop['products'] ) <= 8 && 'Camiseta Metal Katana — preta' !== $first['name'] );
	$check( 'shop products: a card has a decimal price, the formatted text, its photo and its page', 1 === preg_match( '/^\d+\.\d{2}$/', $first['price']['amount'] ) && str_starts_with( $first['price']['formatted'], 'R$' ) && ! str_contains( $first['price']['formatted'], '&' ) && str_starts_with( $first['image']['src'], 'http' ) && str_contains( $first['url'], '/product/' ) );
	$check( 'shop products: the Drop button goes to the category page, not the example link', str_contains( $shop['url'], '/product-category/ohayo' ) );
}

// An image chosen in the media library replaces the bundled one; a deleted one falls back to it.
$attachments = get_posts( array( 'post_type' => 'attachment', 'numberposts' => 1, 'fields' => 'ids' ) );
if ( $attachments ) {
	update_option( Repository::OPTION, array( 'category' => 'ohayo-vazia-teste', 'protag_water_image' => $attachments[0], 'splash_tile_2' => $attachments[0] ), false );
	$over = $landing->build();
	$check( 'images: a chosen attachment replaces the bundled photo', ! str_contains( $over['protagonista']['frames'][0]['image']['src'], '/assets/defaults/' ) && str_ends_with( $over['protagonista']['frames'][1]['image']['src'], '/fx-fire.jpg' ) && ! str_contains( $over['splash']['tiles'][1]['image']['src'] ?? $over['splash']['tiles'][1]['src'], '/assets/defaults/' ) && str_ends_with( $over['splash']['tiles'][0]['src'], '/splash-tile-01.jpg' ) );
}
update_option( Repository::OPTION, array( 'category' => 'ohayo-vazia-teste', 'protag_water_image' => 99999999 ), false );
$check( 'images: a deleted attachment falls back to the bundled photo (never a broken image)', str_ends_with( $landing->build()['protagonista']['frames'][0]['image']['src'], '/fx-water.jpg' ) );

// Galera: a photo without caption leaves the carousel. Event: the date becomes an ISO time in Sao Paulo.
update_option( Repository::OPTION, array( 'category' => 'ohayo-vazia-teste', 'galera_snap_5_caption' => '', 'galera_snap_8_caption' => '', 'event_starts_at' => '2026-12-04T20:00' ), false );
$edited = $landing->build();
$check( 'galera: clearing the caption of photos 5 and 8 leaves 6 photos, in order', 6 === count( $edited['galera']['snaps'] ) && 'Fila do rolê' === $edited['galera']['snaps'][2]['caption'] && '[Lookinho de cliente]' === $edited['galera']['snaps'][5]['caption'] );
$check( 'event: the date is served as ISO 8601 with the Sao Paulo offset', '2026-12-04T20:00:00-03:00' === $edited['event']['startsAt'] );

$base = Schema::defaults();
$bad  = static function ( array $changes ) use ( $service, $base ): array {
	return $service->validate( array_merge( $base, $changes ) )['errors'];
};
$check( 'event: a made-up date is rejected, a real one and an empty one are accepted', isset( $bad( array( 'event_starts_at' => '2026-13-40T99:99' ) )['event_starts_at'] ) && array() === $bad( array( 'event_starts_at' => '2026-12-04T20:30' ) ) && array() === $bad( array( 'event_starts_at' => '' ) ) );
$check( 'drop: the number must be two digits, the hashtag must start with #', isset( $bad( array( 'drop_number' => '3' ) )['drop_number'] ) && isset( $bad( array( 'galera_hashtag' => 'ohayo' ) )['galera_hashtag'] ) && array() === $bad( array( 'drop_number' => '04', 'galera_hashtag' => '#cap' ) ) );
$tracks = $service->validate( array_merge( $base, array( 'trilha_tracks' => "Faixa A | Artista A | 3:21 | https://open.spotify.com/track/abc\nFaixa B | Artista B\nFaixa C | Artista C | 90" ) ) );
$check( 'tracks: m:ss, plain seconds, an optional Spotify link and no duration all parse', array() === $tracks['errors'] && 201 === $tracks['values']['trilha_tracks'][0]['durationSec'] && 'https://open.spotify.com/track/abc' === $tracks['values']['trilha_tracks'][0]['spotifyUrl'] && null === $tracks['values']['trilha_tracks'][1]['durationSec'] && 90 === $tracks['values']['trilha_tracks'][2]['durationSec'] );
$check( 'tracks: a bad duration, a non-Spotify link, a missing artist and 13 tracks are rejected', isset( $bad( array( 'trilha_tracks' => "A | B | 99:99\nC | D" ) )['trilha_tracks'] ) && isset( $bad( array( 'trilha_tracks' => "A | B | 1:00 | https://example.com/x\nC | D" ) )['trilha_tracks'] ) && isset( $bad( array( 'trilha_tracks' => "Só o título\nC | D" ) )['trilha_tracks'] ) && isset( $bad( array( 'trilha_tracks' => implode( "\n", array_fill( 0, 13, 'A | B' ) ) ) )['trilha_tracks'] ) );
$check( 'tracks: a duration over an hour or of zero is rejected', isset( $bad( array( 'trilha_tracks' => "A | B | 3601\nC | D" ) )['trilha_tracks'] ) && isset( $bad( array( 'trilha_tracks' => "A | B | 0\nC | D" ) )['trilha_tracks'] ) );
$check( 'links: @loja and @instagram are accepted (any case), a made-up @token is not', array() === $bad( array( 'footer_links' => "Loja | @LOJA | loja\nInsta | @instagram" ) ) && isset( $bad( array( 'footer_links' => 'Algo | @foo' ) )['footer_links'] ) && isset( $bad( array( 'footer_links' => 'Algo | javascript:alert(1)' ) )['footer_links'] ) );
$check( 'lists: the Marca irma text takes 1 to 3 paragraphs and the notice 1 to 4 items', isset( $bad( array( 'sister_paragraphs' => "a\nb\nc\nd" ) )['sister_paragraphs'] ) && isset( $bad( array( 'notice_items' => "1\n2\n3\n4\n5" ) )['notice_items'] ) && array() === $bad( array( 'sister_paragraphs' => "a\nb", 'notice_items' => '1' ) ) );

// Spotify links (DVB-746): share links, spotify: URIs and the embed code are stored as https://open.spotify.com/<kind>/<id>.
$pl     = '37i9dQZF1DXcBWIGoYBM5M';
$canon  = "https://open.spotify.com/playlist/$pl";
$embed  = '<iframe style="border-radius:12px" src="https://open.spotify.com/embed/playlist/' . $pl . '?utm_source=generator" width="100%" height="352" frameBorder="0" allowfullscreen="" allow="autoplay; clipboard-write; encrypted-media; fullscreen; picture-in-picture" loading="lazy"></iframe>';
$accept = array(
	'share link with ?si='   => "https://open.spotify.com/playlist/$pl?si=a1b2c3d4e5f6",
	'locale prefix'          => "https://open.spotify.com/intl-pt/playlist/$pl",
	'embed URL'              => "https://open.spotify.com/embed/playlist/$pl?utm_source=generator",
	'spotify: URI'           => "spotify:playlist:$pl",
	'embed code'             => $embed,
	'embed code, single quotes and &amp;' => "<iframe src='https://open.spotify.com/embed/playlist/$pl?utm_source=generator&amp;theme=0' height='152'></iframe>",
	'no scheme'              => "open.spotify.com/playlist/$pl",
	'spaces around'          => "  $canon  ",
	'canonical'              => $canon,
);
foreach ( $accept as $what => $input ) {
	$r = $service->validate( array_merge( $base, array( 'playlist_url' => $input ) ) );
	$check( "spotify: playlist $what is stored canonical", array() === $r['errors'] && $canon === $r['values']['playlist_url'] );
}
foreach ( array( 'album', 'track', 'artist', 'episode', 'show' ) as $kind ) {
	$check( "spotify: $kind links are accepted", "https://open.spotify.com/$kind/Ab12" === Spotify::normalize( "https://open.spotify.com/intl-en/$kind/Ab12?si=x" ) && "https://open.spotify.com/$kind/Ab12" === Spotify::normalize( "spotify:$kind:Ab12" ) );
}
$check( 'spotify: empty stays allowed (the demo player)', array() === $bad( array( 'playlist_url' => '' ) ) && '' === $service->validate( array_merge( $base, array( 'playlist_url' => '' ) ) )['values']['playlist_url'] );
$reject = array( 'https://example.com/playlist', 'https://open.spotify.com.evil.example/playlist/abc', 'https://open.spotify.com/playlist/', 'https://open.spotify.com/playlist/abc-def', 'https://open.spotify.com/user/abc', 'spotify:user:abc', 'spotify:playlist:', 'javascript:alert(1)', 'ftp://open.spotify.com/playlist/abc', '<iframe src="https://example.com/embed/playlist/abc"></iframe>', '<iframe title="sem src"></iframe>', 'playlist boa' );
foreach ( $reject as $input ) {
	$err = $bad( array( 'playlist_url' => $input ) )['playlist_url'] ?? '';
	$check( "spotify: rejects $input", '' !== $err && str_contains( $err, 'Incorporar' ) );
}
$short = $bad( array( 'playlist_url' => 'https://spotify.link/AbCdEf123' ) )['playlist_url'] ?? '';
$check( 'spotify: a spotify.link short link is rejected with the "Compartilhar > Copiar link da playlist" hint', str_contains( $short, 'spotify.link' ) && str_contains( $short, 'Compartilhar > Copiar link da playlist' ) && str_contains( $short, 'Incorporar playlist' ) );
$check( 'spotify: the embed URL of any accepted value', "https://open.spotify.com/embed/playlist/$pl" === Spotify::embed_url( $embed ) && null === Spotify::embed_url( 'https://example.com' ) );
$tl = $service->validate( array_merge( $base, array( 'trilha_tracks' => "A | B | 3:00 | spotify:track:Tr4ck1\nC | D | | https://open.spotify.com/intl-pt/track/Tr4ck2?si=zz\nE | F | 1:00 | <iframe src=\"https://open.spotify.com/embed/track/Tr4ck3?utm_source=generator\" height=\"152\"></iframe>\nG | H" ) ) );
$check( 'spotify: track links (URI, locale + ?si=, embed code) are stored canonical, no link stays empty', array() === $tl['errors'] && array( 'https://open.spotify.com/track/Tr4ck1', 'https://open.spotify.com/track/Tr4ck2', 'https://open.spotify.com/track/Tr4ck3', '' ) === array_column( $tl['values']['trilha_tracks'], 'spotifyUrl' ) );
$tshort = $bad( array( 'trilha_tracks' => "A | B | 1:00 | https://spotify.link/xyz\nC | D" ) )['trilha_tracks'] ?? '';
$check( 'spotify: a short link or a non-Spotify link on a track is rejected', str_contains( $tshort, 'spotify.link' ) && isset( $bad( array( 'trilha_tracks' => "A | B | 1:00 | spotify:user:x\nC | D" ) )['trilha_tracks'] ) );
$check( 'spotify: the stored canonical value is what the landing\'s toSpotifyUri accepts (open.spotify.com/<kind>/<id>, no query)', 1 === preg_match( '#^https://open\.spotify\.com/(playlist|album|track|artist|episode|show)/[A-Za-z0-9]+$#', (string) Spotify::normalize( $embed ) ) );
update_option( Repository::OPTION, array( 'category' => 'ohayo-vazia-teste' ), false );
$check( 'spotify: the embed code saved through the settings service reaches the payload canonical', array() === $service->save( array_merge( $base, array( 'category' => 'ohayo', 'playlist_url' => $embed ) ) ) && $canon === $landing->build()['settings']['playlistUrl'] );
$page = new \OhayoCap\Admin\SettingsPage( $service, $repo );
$prev = new ReflectionMethod( $page, 'render_spotify_preview' );
ob_start();
$prev->invoke( $page, $canon );
$html = (string) ob_get_clean();
ob_start();
$prev->invoke( $page, 'https://example.com/x"><script>' );
$none = (string) ob_get_clean();
$check( 'spotify: the admin shows the embed player (152px, lazy, encrypted-media) for a saved playlist, nothing for an invalid value', str_contains( $html, 'src="https://open.spotify.com/embed/playlist/' . $pl . '"' ) && str_contains( $html, 'height="152"' ) && str_contains( $html, 'loading="lazy"' ) && str_contains( $html, 'allow="encrypted-media"' ) && str_contains( $html, 'title="' ) && '' === $none );

// Privacy page (DVB-745): tab 14, the reviewed default text, the payload's `privacy`.
$privacy_sha = '42fefd3082fb16255f49b095f62b20f95573e0753415027a84502c77efacdbc6';
$check( 'privacy: the default body is the reviewed text, byte for byte', $privacy_sha === hash( 'sha256', PrivacyDefault::body() ) && PrivacyDefault::body() === Schema::defaults()['privacy_body'] );
$check( 'privacy: the fields live in the Privacidade tab with their defaults', array( 'privacidade' ) === array_values( array_unique( array_map( static fn ( string $id ): string => Schema::fields()[ $id ]['group'], array( 'privacy_title', 'privacy_updated', 'privacy_body' ) ) ) ) && 'Política de privacidade' === Schema::defaults()['privacy_title'] && '2026-12-03' === Schema::defaults()['privacy_updated'] && str_contains( Schema::group_intro( 'privacidade' ), 'revisão jurídica' ) );
update_option( Repository::OPTION, array( 'category' => 'ohayo-vazia-teste' ), false );
$pv = $landing->build()['privacy'];
$check( 'privacy: a fresh install serves { title, updatedAt, body } with the defaults', array( 'title', 'updatedAt', 'body' ) === array_keys( $pv ) && 'Política de privacidade' === $pv['title'] && '2026-12-03' === $pv['updatedAt'] && PrivacyDefault::body() === $pv['body'] );
$edited_body = "Texto novo.\n\n## Seção\n\n- **Item:** um.\n- Item dois.";
$check( 'privacy: an edited title, date and body save and reach the payload (line breaks kept)', array() === $service->save( array_merge( $base, array( 'category' => 'ohayo', 'privacy_title' => 'Privacidade', 'privacy_updated' => '2027-01-15', 'privacy_body' => $edited_body ) ) ) && array( 'title' => 'Privacidade', 'updatedAt' => '2027-01-15', 'body' => $edited_body ) === $landing->build()['privacy'] );
$check( 'privacy: a body saved empty is accepted and serves the default again', array() === $service->save( array_merge( $base, array( 'category' => 'ohayo', 'privacy_body' => '   ' ) ) ) && PrivacyDefault::body() === $landing->build()['privacy']['body'] );
$check( 'privacy: a made-up date, a wrong format, a title over 80 and a body over 20000 characters are rejected', isset( $bad( array( 'privacy_updated' => '2026-02-30' ) )['privacy_updated'] ) && isset( $bad( array( 'privacy_updated' => '03/12/2026' ) )['privacy_updated'] ) && isset( $bad( array( 'privacy_title' => str_repeat( 'x', 81 ) ) )['privacy_title'] ) && isset( $bad( array( 'privacy_body' => str_repeat( 'x', 20001 ) ) )['privacy_body'] ) && isset( $bad( array( 'privacy_title' => '' ) )['privacy_title'] ) );
$check( 'privacy: HTML in the body is stripped (the landing renders plain text)', ! str_contains( $service->validate( array_merge( $base, array( 'privacy_body' => "Oi <script>alert(1)</script>\n\n**ok**" ) ) )['values']['privacy_body'], '<script' ) );
update_option( Repository::OPTION, array( 'category' => 'ohayo-vazia-teste' ), false );

// Photo lists (DVB-726): any count within the limits, in the order posted, each photo with a caption.
$slot  = static fn ( string $key, string $caption, string $element = '' ): array => array( 'image' => '0', 'slot' => $key, 'caption' => $caption, 'element' => $element );
$three = $service->validate( array_merge( $base, array( 'galera_items' => array( $slot( 'snap_3', 'Fila' ), array( 'image' => '0', 'slot' => '', 'caption' => '' ), $slot( 'snap_1', 'Festa' ), $slot( 'snap_2', 'Sofá' ) ) ) ) );
$check( 'photos: a list of 3 saves in the order posted, an empty added row is skipped', array() === $three['errors'] && array( 'snap_3', 'snap_1', 'snap_2' ) === array_column( $three['values']['galera_items'], 'slot' ) );
$check( 'photos: a photo without caption, an unknown slot only, an attachment that is not an image and 13 photos are rejected', isset( $bad( array( 'galera_items' => array( $slot( 'snap_1', '' ) ) ) )['galera_items'] ) && isset( $bad( array( 'galera_items' => array( array( 'image' => '99999999', 'slot' => '', 'caption' => 'x' ) ) ) )['galera_items'] ) && isset( $bad( array( 'galera_items' => array_fill( 0, 13, $slot( 'snap_1', 'x' ) ) ) )['galera_items'] ) && array() === $service->validate( array_merge( $base, array( 'galera_items' => array( array( 'image' => '0', 'slot' => 'nope', 'caption' => 'x' ) ) ) ) )['values']['galera_items'] );
$check( 'photos: Modo protagonista takes 1 to 6 photos, a drawing may repeat, a missing drawing is rejected', array() === $bad( array( 'protag_items' => array( $slot( 'protag_fire', 'A', 'fire' ) ) ) ) && array() === $bad( array( 'protag_items' => array_fill( 0, 6, $slot( 'protag_fire', 'A', 'fire' ) ) ) ) && isset( $bad( array( 'protag_items' => array_fill( 0, 7, $slot( 'protag_fire', 'A', 'fire' ) ) ) )['protag_items'] ) && isset( $bad( array( 'protag_items' => array( $slot( 'protag_fire', 'A', 'lava' ) ) ) )['protag_items'] ) );
$check( 'photos: a caption over its limit is rejected (24 in A galera, 32 in Modo protagonista)', isset( $bad( array( 'galera_items' => array( $slot( 'snap_1', str_repeat( 'x', 25 ) ) ) ) )['galera_items'] ) && array() === $bad( array( 'protag_items' => array( $slot( 'protag_fire', str_repeat( 'x', 32 ), 'fire' ) ) ) ) );
update_option( Repository::OPTION, array( 'category' => 'ohayo-vazia-teste', 'galera_items' => array( $slot( 'snap_4', 'Espelho' ), $slot( 'snap_2', 'Sofá' ) ), 'protag_items' => array( $slot( 'protag_wind', 'Vento', 'wind' ), $slot( 'protag_wind', 'De novo', 'wind' ), $slot( 'protag_water', 'Água', 'water' ), $slot( 'protag_fire', 'Fogo', 'fire' ) ) ), false );
$lists = $landing->build();
$check( 'photos: the payload follows the list (2 snaps in A galera, 4 frames in Modo protagonista, wind twice)', array( 'Espelho', 'Sofá' ) === array_column( $lists['galera']['snaps'], 'caption' ) && str_ends_with( $lists['galera']['snaps'][0]['image']['src'], '/galera-espelho.jpg' ) && array( 'wind', 'wind', 'water', 'fire' ) === array_column( $lists['protagonista']['frames'], 'element' ) );
update_option( Repository::OPTION, array( 'category' => 'ohayo-vazia-teste', 'galera_items' => array(), 'protag_items' => array() ), false );
$restored = $landing->build();
$check( 'photos: a list saved empty serves the site\'s photos again (8 snaps, water / fire / wind)', 8 === count( $restored['galera']['snaps'] ) && array( 'water', 'fire', 'wind' ) === array_column( $restored['protagonista']['frames'], 'element' ) );
$check( 'photos: deleting every photo in the form saves and serves the defaults (no error)', array() === $bad( array( 'galera_items' => null, 'protag_items' => null ) ) );
update_option( Repository::OPTION, array( 'category' => 'ohayo-vazia-teste', 'protag_fire_caption' => 'Fogo antigo', 'galera_snap_2_caption' => 'Sofá antigo', 'galera_snap_6_caption' => '', 'galera_snap_7_caption' => '' ), false );
$migrated = $landing->build();
$check( 'photos: settings saved before the lists (one field per photo) still show after the update', 'Fogo antigo' === $migrated['protagonista']['frames'][1]['caption'] && 3 === count( $migrated['protagonista']['frames'] ) && 'Sofá antigo' === $migrated['galera']['snaps'][1]['caption'] && 6 === count( $migrated['galera']['snaps'] ) );

// Header and footer links (DVB-725): the list editor posts one row per link.
$rows = $service->validate( array_merge( $base, array( 'footer_links' => array( array( 'label' => 'Loja', 'href' => '@loja', 'store' => '1' ), array( 'label' => '', 'href' => '' ), array( 'label' => 'Galeria', 'href' => '#galera' ) ) ) ) );
$check( 'links: rows from the list editor parse, an empty added row is skipped, the store box is read', array() === $rows['errors'] && 2 === count( $rows['values']['footer_links'] ) && true === $rows['values']['footer_links'][0]['store'] && false === $rows['values']['footer_links'][1]['store'] );
$check( 'links: a row with text and no link (or a bad one) is rejected, a header text over 24 characters too', isset( $bad( array( 'footer_links' => array( array( 'label' => 'Loja', 'href' => '' ) ) ) )['footer_links'] ) && isset( $bad( array( 'header_nav' => array( array( 'label' => 'x', 'href' => 'javascript:alert(1)' ) ) ) )['header_nav'] ) && isset( $bad( array( 'header_nav' => array( array( 'label' => str_repeat( 'x', 25 ), 'href' => '#drop' ) ) ) )['header_nav'] ) );
$check( 'links: the header takes at most 6 links, the footer 10', isset( $bad( array( 'header_nav' => array_fill( 0, 7, array( 'label' => 'x', 'href' => '#drop' ) ) ) )['header_nav'] ) && isset( $bad( array( 'footer_links' => array_fill( 0, 11, array( 'label' => 'x', 'href' => '#drop' ) ) ) )['footer_links'] ) );
$check( 'links: deleting every link saves (empty) and the list serves the plugin\'s links again', array() === $bad( array( 'footer_links' => null ) ) && array() === $service->validate( array_merge( $base, array( 'footer_links' => null ) ) )['values']['footer_links'] );
update_option( Repository::OPTION, array( 'category' => 'ohayo-vazia-teste', 'header_nav' => array( array( 'label' => 'Loja', 'href' => '@loja', 'store' => true ), array( 'label' => 'Insta', 'href' => '@instagram', 'store' => false ) ), 'header_store_label' => 'Comprar' ), false );
$head = $landing->build()['header'];
$check( 'header: the payload has the nav (placeholders resolved) and the store button label', 'Comprar' === $head['storeLabel'] && 2 === count( $head['nav'] ) && $head['nav'][0]['href'] === $landing->build()['settings']['storeUrl'] && true === $head['nav'][0]['store'] && '#galera' === $head['nav'][1]['href'] );
update_option( Repository::OPTION, array( 'category' => 'ohayo-vazia-teste', 'header_nav' => array() ), false );
$check( 'header: a fresh install serves the four anchors and "Loja Cap Oniguiri"', array( '#drop', '#role', '#trilha', '#galera' ) === array_column( $landing->build()['header']['nav'], 'href' ) && 'Loja Cap Oniguiri' === $landing->build()['header']['storeLabel'] );

// A required field saved empty (an older version saved the footer links empty) falls back to the default.
update_option( Repository::OPTION, array( 'category' => 'ohayo-vazia-teste', 'footer_links' => array(), 'footer_sign' => '', 'hero_title' => 'Meu título' ), false );
$check( 'repository: a required field saved empty serves its default, a filled one is kept', 8 === count( $repo->get( 'footer_links' ) ) && 'Ohayo. Até o próximo rolê.' === $repo->get( 'footer_sign' ) && 'Meu título' === $repo->get( 'hero_title' ) );
$check( 'repository: an optional field saved empty stays empty (the editor cleared it on purpose)', '' === ( new Repository() )->get( 'drop_foot_note' ) || 'Frete grátis acima de R$ 250' === ( new Repository() )->get( 'drop_foot_note' ) );
update_option( Repository::OPTION, array( 'category' => 'ohayo-vazia-teste', 'drop_foot_note' => '' ), false );
$check( 'repository: clearing an optional field is respected', '' === $repo->get( 'drop_foot_note' ) );
if ( $empty_id ) {
	wp_delete_term( $empty_id, 'product_cat' );
}

// Sign-ups (DVB-727): table, validation, de-duplication, REST endpoint, CSV, delete.
global $wpdb;
SignupsSchema::install();
$signupsRepo = new SignupsRepository();
$signups     = new SignupsService( $signupsRepo );
$wpdb->query( 'DELETE FROM ' . SignupsSchema::table() ); // phpcs:ignore
$check( 'signups: the table exists after install', SignupsSchema::table() === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', SignupsSchema::table() ) ) );
$check( 'signups: a valid phone is stored as E.164', 'created' === $signups->submit( '(11) 91234-5678', 'phone' ) && $signupsRepo->exists( '+5511912345678' ) );
$check( 'signups: a valid e-mail is stored lower-cased', 'created' === $signups->submit( '  Voce@Email.COM ', 'email' ) && $signupsRepo->exists( 'voce@email.com' ) );
$check( 'signups: the same phone in another format is a duplicate', 'duplicate' === $signups->submit( '+55 11 91234-5678', 'phone' ) && 'duplicate' === $signups->submit( '5511912345678', 'phone' ) );
$check( 'signups: the same e-mail in another case is a duplicate', 'duplicate' === $signups->submit( 'VOCE@email.com', 'email' ) );
$check( 'signups: a duplicate does not add a row', 2 === $signupsRepo->count() );
$invalid = array( array( '123', 'phone' ), array( '(00) 91234-5678', 'phone' ), array( '(11) 81234-5678', 'phone' ), array( 'not-an-email', 'email' ), array( 'a@b', 'email' ), array( '', 'email' ), array( 'x@y.com', 'whatsapp' ), array( 'voce@email.com', 'phone' ) );
$allInvalid = true;
foreach ( $invalid as $pair ) {
	$allInvalid = $allInvalid && 'invalid' === $signups->submit( $pair[0], $pair[1] );
}
$check( 'signups: invalid values, wrong types and unknown types are rejected', $allInvalid && 2 === $signupsRepo->count() );
$check( 'signups: a landline is accepted', '+551133334444' === SignupsService::normalise_phone( '(11) 3333-4444' ) );

$isDefined = static fn() => '' !== SignupsRoute::secret();
if ( ! $isDefined() ) {
	define( 'OHAYO_SIGNUP_SECRET', 'smoke-test-secret' );
}
$secret = SignupsRoute::secret();
$post   = static function ( array $body, ?string $given ) {
	$request = new WP_REST_Request( 'POST', '/ohayo/v1/signups' );
	$request->set_header( 'content-type', 'application/json' );
	if ( null !== $given ) {
		$request->set_header( 'x-ohayo-secret', $given );
	}
	$request->set_body( wp_json_encode( $body ) );
	return rest_do_request( $request );
};
$check( 'signups rest: no secret header is refused (401)', 401 === $post( array( 'contact' => 'rest1@email.com', 'type' => 'email' ), null )->get_status() );
$check( 'signups rest: a wrong secret is refused (401) and nothing is stored', 401 === $post( array( 'contact' => 'rest1@email.com', 'type' => 'email' ), 'nope' )->get_status() && ! $signupsRepo->exists( 'rest1@email.com' ) );
$created = $post( array( 'contact' => 'rest1@email.com', 'type' => 'email' ), $secret );
$check( 'signups rest: a valid e-mail is created (201)', 201 === $created->get_status() && 'created' === $created->get_data()['status'] && $signupsRepo->exists( 'rest1@email.com' ) );
$phone = $post( array( 'contact' => '11 98888-7777', 'type' => 'phone' ), $secret );
$check( 'signups rest: a valid phone is created (201) as E.164', 201 === $phone->get_status() && $signupsRepo->exists( '+5511988887777' ) );
$dup = $post( array( 'contact' => 'REST1@email.com', 'type' => 'email' ), $secret );
$check( 'signups rest: a duplicate answers 200 "duplicate" and adds nothing', 200 === $dup->get_status() && 'duplicate' === $dup->get_data()['status'] && 4 === $signupsRepo->count() );
$check( 'signups rest: an invalid value is refused (400)', 400 === $post( array( 'contact' => '12345', 'type' => 'phone' ), $secret )->get_status() );
$check( 'signups rest: an unknown type or a missing field is refused (400)', 400 === $post( array( 'contact' => 'a@b.com', 'type' => 'fax' ), $secret )->get_status() && 400 === $post( array( 'type' => 'email' ), $secret )->get_status() );
$check( 'signups rest: GET is not served', in_array( rest_do_request( new WP_REST_Request( 'GET', '/ohayo/v1/signups' ) )->get_status(), array( 404, 405 ), true ) );

$wpdb->insert( SignupsSchema::table(), array( 'contact' => '=HYPERLINK("http://evil")', 'type' => 'email', 'source' => 'landing', 'status' => 'active', 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) );
$csv = Csv::build( $signupsRepo->find( array() ) );
$check( 'csv: starts with the UTF-8 BOM and the header', str_starts_with( $csv, "\xEF\xBB\xBFid,contato,tipo,origem,status,criado_em_utc\n" ) );
$check( 'csv: one line per sign-up plus the header', 6 === count( array_filter( explode( "\n", $csv ) ) ) );
$check( 'csv: a cell that starts with = is neutralised, a phone is exported as text', str_contains( $csv, "'=HYPERLINK" ) && ! str_contains( $csv, ',=HYPERLINK' ) && str_contains( $csv, "'+5511912345678" ) );
$check( 'csv: a filter narrows the export', 2 === count( $signupsRepo->find( array( 'type' => 'phone' ) ) ) && 1 === count( $signupsRepo->find( array( 'search' => 'rest1' ) ) ) );
$check( 'signups: counts per type', array( 'all' => 5, 'phone' => 2, 'email' => 3 ) === $signupsRepo->counts() );
$deleteId = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . SignupsSchema::table() . ' WHERE contact = %s', 'rest1@email.com' ) ); // phpcs:ignore
$check( 'signups: delete removes the row, so the contact can sign up again', $signupsRepo->delete( $deleteId ) && ! $signupsRepo->exists( 'rest1@email.com' ) && 'created' === $signups->submit( 'rest1@email.com', 'email' ) );

// CSV export and delete through admin-post: capability and nonce checks.
$exportPage = new OhayoCap\Admin\SignupsPage( $signupsRepo );
$exportPage->register_hooks();
$check( 'admin: the export and delete actions are registered on admin-post', has_action( 'admin_post_' . OhayoCap\Admin\SignupsPage::ACTION_EXPORT ) && has_action( 'admin_post_' . OhayoCap\Admin\SignupsPage::ACTION_DELETE ) );

// Poll (the splash question "Já conhece a Ohayo?"): table, write endpoint, aggregation, CSV.
global $wpdb;
PollSchema::maybe_install();
$poll_table = PollSchema::table();
$wpdb->query( "DELETE FROM {$poll_table}" );
$poll_repo = new PollRepository();
$poll      = new PollService( $poll_repo, $logger );
if ( ! defined( 'OHAYO_POLL_SECRET' ) ) {
	define( 'OHAYO_POLL_SECRET', 'smoke-test-secret-smoke-test-secret' );
}
$poll_secret = $poll->secret();
$post_poll   = static function ( ?array $body, ?string $secret ) {
	$request = new WP_REST_Request( 'POST', '/ohayo/v1/poll' );
	$request->set_header( 'content-type', 'application/json' );
	if ( null !== $secret ) {
		$request->set_header( 'x-ohayo-secret', $secret );
	}
	if ( null !== $body ) {
		$request->set_body( wp_json_encode( $body ) );
	}
	return rest_do_request( $request );
};
$uuid = static fn( int $n ): string => sprintf( '00000000-0000-4000-8000-%012d', $n );

$check( 'poll: the table exists and the schema version is stored', $poll_table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $poll_table ) ) && PollSchema::VERSION === get_option( PollSchema::VERSION_OPTION ) );
$check( 'poll: no secret is 401', 401 === $post_poll( array( 'visitorId' => $uuid( 1 ), 'answer' => 'yes' ), null )->get_status() );
$check( 'poll: wrong secret is 401', 401 === $post_poll( array( 'visitorId' => $uuid( 1 ), 'answer' => 'yes' ), 'nope' )->get_status() );
$check( 'poll: a wrong secret wrote nothing', 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$poll_table}" ) );

$ok = $post_poll( array( 'visitorId' => $uuid( 1 ), 'answer' => 'yes', 'country' => 'br', 'region' => 'SP', 'city' => 'São Paulo' ), $poll_secret );
$check( 'poll: a valid answer is 201 and recorded', 201 === $ok->get_status() && 'recorded' === $ok->get_data()['status'] );
$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$poll_table} WHERE visitor_id = %s", $uuid( 1 ) ), ARRAY_A );
$check( 'poll: the row has answer, upper-cased country, region and city, no IP column', 'yes' === $row['answer'] && 'BR' === $row['country'] && 'SP' === $row['region'] && 'São Paulo' === $row['city'] && 'landing' === $row['source'] && ! array_key_exists( 'ip', $row ) );

$dup = $post_poll( array( 'visitorId' => $uuid( 1 ), 'answer' => 'no', 'country' => 'US' ), $poll_secret );
$check( 'poll: the same visitor again is 200 duplicate and does not change the first answer', 200 === $dup->get_status() && 'duplicate' === $dup->get_data()['status'] && 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$poll_table}" ) && 'yes' === $wpdb->get_var( $wpdb->prepare( "SELECT answer FROM {$poll_table} WHERE visitor_id = %s", $uuid( 1 ) ) ) );

foreach ( array(
	'answer is not yes/no' => array( 'visitorId' => $uuid( 2 ), 'answer' => 'maybe' ),
	'answer missing'       => array( 'visitorId' => $uuid( 2 ) ),
	'visitor is not a UUID' => array( 'visitorId' => 'not-a-uuid', 'answer' => 'yes' ),
	'visitor missing'      => array( 'answer' => 'yes' ),
	'answer is an array'   => array( 'visitorId' => $uuid( 2 ), 'answer' => array( 'yes' ) ),
) as $label => $body ) {
	$check( "poll: invalid payload ($label) is 400", 400 === $post_poll( $body, $poll_secret )->get_status() );
}
$check( 'poll: a body that is not JSON is 400', 400 === $post_poll( null, $poll_secret )->get_status() );
$check( 'poll: the invalid ones wrote nothing', 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$poll_table}" ) );

$post_poll( array( 'visitorId' => $uuid( 2 ), 'answer' => 'no', 'country' => 'BR', 'region' => 'SP', 'city' => 'São Paulo' ), $poll_secret );
$post_poll( array( 'visitorId' => $uuid( 3 ), 'answer' => 'yes', 'country' => 'BR', 'region' => 'RJ', 'city' => 'Niterói' ), $poll_secret );
$post_poll( array( 'visitorId' => $uuid( 4 ), 'answer' => 'yes', 'country' => 'PT', 'region' => '11', 'city' => '<b>=HYPERLINK("x")</b>' ), $poll_secret );
$post_poll( array( 'visitorId' => $uuid( 5 ), 'answer' => 'no' ), $poll_secret );
$check( 'poll: totals', array( 'yes' => 3, 'no' => 2, 'total' => 5 ) === $poll_repo->totals() );
$by_country = array_column( $poll_repo->by_place( 'country' ), null, 'country' );
$check( 'poll: aggregation by country (BR 3 = 2 yes + 1 no, PT 1, unknown 1)', 3 === $by_country['BR']['total'] && 2 === $by_country['BR']['yes'] && 1 === $by_country['BR']['no'] && 1 === $by_country['PT']['total'] && 1 === $by_country['']['total'] );
$by_region = array_column( $poll_repo->by_place( 'region' ), null, 'region' );
$check( 'poll: aggregation by state', 2 === $by_region['SP']['total'] && 1 === $by_region['RJ']['total'] );
$by_city = array_column( $poll_repo->by_place( 'city' ), null, 'city' );
$check( 'poll: aggregation by city, biggest first', 2 === $by_city['São Paulo']['total'] && 'São Paulo' === $poll_repo->by_place( 'city' )[0]['city'] );
$check( 'poll: tags are stripped from a city', isset( $by_city['=HYPERLINK("x")'] ) );
$check( 'poll: a date range with no rows gives zero', 0 === $poll_repo->totals( '2000-01-01 00:00:00', '2000-01-02 00:00:00' )['total'] && 5 === $poll_repo->totals( '2000-01-01 00:00:00', '2999-01-01 00:00:00' )['total'] );
$range = ( new PollPage( $poll_repo ) )->range( '2026-12-01', '2026-12-01' );
$check( 'poll: the date filter makes a one-day window and ignores junk', '2026-12-01' === $range['from_input'] && 86400 === strtotime( $range['to'] ) - strtotime( $range['from'] ) && '' === ( new PollPage( $poll_repo ) )->range( 'x', '2026-02-31' )['from'] );

$csv = PollPage::csv( $poll_repo->recent( '', '', 100 ) );
$check( 'poll csv: UTF-8 BOM, header and one line per answer', 0 === strpos( $csv, "\xEF\xBB\xBFdata_hora,resposta,pais,estado,cidade,origem,visitor_id" ) && 6 === count( array_filter( explode( "\n", $csv ) ) ) );
$check( 'poll csv: accents survive and answers read Sim/Não', false !== strpos( $csv, 'São Paulo' ) && false !== strpos( $csv, ',Sim,' ) && false !== strpos( $csv, ',Não,' ) );
$check( 'poll csv: formulas are neutralised', false !== strpos( $csv, "'=HYPERLINK" ) && "'=1+1" === PollPage::cell( '=1+1' ) && "'@SUM(A1)" === PollPage::cell( '@SUM(A1)' ) && "'-2" === PollPage::cell( '-2' ) && "'+3" === PollPage::cell( '+3' ) && 'São Paulo' === PollPage::cell( 'São Paulo' ) );

// Analytics events and frontend logs (DVB-739): tables, ingest endpoints, validation, privacy, aggregates, retention.
AnalyticsSchema::maybe_install();
$events_table = AnalyticsSchema::events_table();
$logs_table   = AnalyticsSchema::logs_table();
$wpdb->query( "DELETE FROM {$events_table}" ); // phpcs:ignore
$wpdb->query( "DELETE FROM {$logs_table}" ); // phpcs:ignore
$events_repo = new EventsRepository();
$logs_repo   = new LogsRepository();
$analytics   = new AnalyticsService( $events_repo, $logs_repo, $repo, $logger );
$send        = static function ( string $endpoint, $body, ?string $given ) {
	$request = new WP_REST_Request( 'POST', '/ohayo/v1/' . $endpoint );
	$request->set_header( 'content-type', 'application/json' );
	if ( null !== $given ) {
		$request->set_header( 'x-ohayo-secret', $given );
	}
	$request->set_body( is_string( $body ) ? $body : wp_json_encode( $body ) );
	return rest_do_request( $request );
};
$count_events = static fn (): int => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$events_table}" ); // phpcs:ignore
$count_logs   = static fn (): int => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$logs_table}" ); // phpcs:ignore

$check( 'analytics: both tables exist and the schema version is stored', $events_table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $events_table ) ) && $logs_table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $logs_table ) ) && AnalyticsSchema::VERSION === get_option( AnalyticsSchema::VERSION_OPTION ) );
$check( 'analytics: the daily retention job is scheduled', false !== wp_next_scheduled( AnalyticsService::CRON_HOOK ) );
$one_event = array( 'events' => array( array( 'type' => 'page_view', 'path' => '/' ) ) );
$check( 'events: no secret is 401', 401 === $send( 'events', $one_event, null )->get_status() );
$check( 'events: a wrong secret is 401 and writes nothing', 401 === $send( 'events', $one_event, 'nope' )->get_status() && 0 === $count_events() );
$check( 'logs: a wrong secret is 401', 401 === $send( 'logs', array( 'message' => 'x' ), 'nope' )->get_status() && 0 === $count_logs() );
$check( 'events/logs: GET is not served to the public', in_array( rest_do_request( new WP_REST_Request( 'GET', '/ohayo/v1/events' ) )->get_status(), array( 404, 405 ), true ) );
$check( 'stats: reads need a logged-in admin', in_array( rest_do_request( new WP_REST_Request( 'GET', '/ohayo/v1/stats/events' ) )->get_status(), array( 401, 403 ), true ) && in_array( rest_do_request( new WP_REST_Request( 'GET', '/ohayo/v1/stats/logs' ) )->get_status(), array( 401, 403 ), true ) );

$sid  = 'sess_aaaaaaaa1';
$sid2 = 'sess_bbbbbbbb2';
$now  = time();
$batch = array(
	'events' => array(
		array( 'type' => 'page_view', 'path' => '/?email=voce@email.com', 'session_id' => $sid, 'ts' => $now * 1000 ),
		array( 'type' => 'channel_view', 'channel' => 'Drop', 'path' => '/', 'session_id' => $sid ),
		array( 'type' => 'store_click', 'target' => 'header:loja', 'path' => '/', 'session_id' => $sid, 'meta' => array( 'store' => true, 'email' => 'voce@email.com', 'pos' => 2 ) ),
		array( 'type' => 'signup', 'target' => 'form', 'session_id' => $sid, 'meta' => array( 'status' => 'ok' ) ),
		array( 'type' => 'page_view', 'path' => '/', 'session_id' => $sid2 ),
		array( 'type' => 'click', 'target' => 'footer:instagram', 'session_id' => $sid2 ),
		array( 'type' => 'click', 'target' => 'footer:instagram', 'session_id' => $sid2 ),
		array( 'type' => 'teleport', 'path' => '/' ),
		array( 'type' => 'click', 'meta' => array( 'nested' => array( 1 ) ) ),
	),
);
$res = $send( 'events', $batch, $secret );
$check( 'events: a batch is 201 with 7 accepted and 2 rejected, each with its reason', 201 === $res->get_status() && 7 === $res->get_data()['accepted'] && 2 === $res->get_data()['rejected'] && isset( ( (array) $res->get_data()['errors'] )[7]['type'], ( (array) $res->get_data()['errors'] )[8]['meta'] ) && 7 === $count_events() );
$check( 'events: a plain JSON list and a single object are accepted too', 201 === $send( 'events', array( array( 'type' => 'poll', 'target' => 'yes' ) ), $secret )->get_status() && 201 === $send( 'events', array( 'type' => 'player', 'target' => 'play' ), $secret )->get_status() && 9 === $count_events() );
$stored_row = $wpdb->get_row( "SELECT * FROM {$events_table} WHERE type = 'store_click'", ARRAY_A ); // phpcs:ignore
$first_row  = $wpdb->get_row( "SELECT * FROM {$events_table} WHERE type = 'page_view' ORDER BY id ASC LIMIT 1", ARRAY_A ); // phpcs:ignore
$check( 'events privacy: the query string is cut from the path', '/' === $first_row['path'] );
$check( 'events privacy: the session id is stored only as a hash', '' !== $first_row['session_hash'] && $sid !== $first_row['session_hash'] && 32 === strlen( $first_row['session_hash'] ) );
$check( 'events privacy: a contact key in meta is dropped, the rest kept', array( 'store' => true, 'pos' => 2 ) === json_decode( $stored_row['meta'], true ) );
$check( 'events: the channel is a lower-case slug', 'drop' === $wpdb->get_var( "SELECT channel FROM {$events_table} WHERE type = 'channel_view'" ) ); // phpcs:ignore
$check( 'events: a timestamp in the future or too old becomes the arrival time', Sanitizer::time( $now + 3600, $now ) === gmdate( 'Y-m-d H:i:s', $now ) && Sanitizer::time( $now - 3 * 86400, $now ) === gmdate( 'Y-m-d H:i:s', $now ) && Sanitizer::time( ( $now - 60 ) * 1000, $now ) === gmdate( 'Y-m-d H:i:s', $now - 60 ) );
$check( 'events: an empty body, an empty list and a batch over 50 are 400', 400 === $send( 'events', '', $secret )->get_status() && 400 === $send( 'events', array( 'events' => array() ), $secret )->get_status() && 400 === $send( 'events', array( 'events' => array_fill( 0, 51, array( 'type' => 'click' ) ) ), $secret )->get_status() );
$check( 'events: a batch where nothing is valid is 400', 400 === $send( 'events', array( array( 'type' => 'nope' ) ), $secret )->get_status() );
$check( 'events: a body over 64 KB is 413', 413 === $send( 'events', array( 'events' => array( array( 'type' => 'click', 'target' => str_repeat( 'x', 70000 ) ) ) ), $secret )->get_status() );

$range = Range::parse( '', '' );
$check( 'events stats: totals by type', 9 === $events_repo->count( $range['from'], $range['to'] ) && 2 === $events_repo->by_type( $range['from'], $range['to'] )['page_view'] && 2 === $events_repo->by_type( $range['from'], $range['to'] )['click'] );
$targets = $events_repo->by_target( $range['from'], $range['to'], 'click' );
$check( 'events stats: most clicked target with its sessions', 'footer:instagram' === $targets[0]['target'] && 2 === $targets[0]['count'] && 1 === $targets[0]['sessions'] );
$check( 'events stats: per day groups by local day', 2 === array_sum( array_column( array_filter( $events_repo->per_day( $range['from'], $range['to'] ), static fn ( $r ) => 'page_view' === $r['type'] ), 'count' ) ) );
$check( 'events stats: channel views per channel', array( array( 'channel' => 'drop', 'count' => 1 ) ) === $events_repo->by_channel( $range['from'], $range['to'] ) );
$funnel = array_column( $events_repo->funnel( $range['from'], $range['to'] ), 'sessions', 'step' );
$check( 'events stats: funnel visit 2 > channel 1 > store 1 > signup 1', array( 'page_view' => 2, 'channel_view' => 1, 'store_click' => 1, 'signup' => 1 ) === $funnel );

$logs_batch = array(
	'logs' => array(
		array( 'level' => 'error', 'message' => 'TypeError: x is undefined for voce@email.com', 'stack' => "at a (app.js:1:2)\nat b", 'url' => 'https://ohayo.test/drop?utm=x#y', 'ua' => 'Mozilla/5.0', 'session_id' => $sid ),
		array( 'level' => 'error', 'message' => 'TypeError: x is undefined for voce@email.com', 'stack' => "at a (app.js:1:2)\nat c", 'url' => 'https://ohayo.test/drop' ),
		array( 'kind' => 'error', 'level' => 'warn', 'message' => 'slow image', 'path' => '/' ),
		array( 'kind' => 'access', 'path' => '/?ref=x', 'referrer' => 'https://www.Google.com/search?q=ohayo', 'utm_source' => 'Instagram', 'device' => 'mobile', 'browser' => 'Safari', 'os' => 'iOS', 'country' => 'br', 'status' => 200, 'duration_ms' => 123, 'bot' => false ),
		array( 'kind' => 'access', 'path' => '/', 'device' => 'toaster', 'status' => 200, 'bot' => true ),
		array( 'kind' => 'metric', 'name' => 'LCP', 'value' => 1800.5, 'rating' => 'good', 'path' => '/' ),
		array( 'kind' => 'metric', 'name' => 'LCP', 'value' => 4200, 'rating' => 'poor', 'path' => '/' ),
		array( 'kind' => 'metric', 'name' => 'api:signup', 'value' => 340, 'status' => 201, 'duration_ms' => 340 ),
		array( 'kind' => 'metric', 'name' => 'bad name!', 'value' => 'abc' ),
		array( 'kind' => 'access' ),
		array( 'kind' => 'debug', 'message' => 'x' ),
		array( 'level' => 'error' ),
	),
);
$res = $send( 'logs', $logs_batch, $secret );
$check( 'logs: a mixed batch is 201 with 8 accepted and 4 rejected', 201 === $res->get_status() && 8 === $res->get_data()['accepted'] && 4 === $res->get_data()['rejected'] );
$check( 'logs: the same error twice the same day is one row with count 2', 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$logs_table} WHERE kind = 'error' AND message LIKE 'TypeError%'" ) && 2 === (int) $wpdb->get_var( "SELECT count FROM {$logs_table} WHERE kind = 'error' AND message LIKE 'TypeError%'" ) ); // phpcs:ignore
$err = $wpdb->get_row( "SELECT * FROM {$logs_table} WHERE kind = 'error' AND message LIKE 'TypeError%'", ARRAY_A ); // phpcs:ignore
$check( 'logs privacy: an e-mail in the message is redacted, the URL loses query and fragment, path comes from the URL', str_contains( $err['message'], '[redacted]' ) && ! str_contains( $err['message'], '@' ) && 'https://ohayo.test/drop' === $err['url'] && '/drop' === $err['path'] );
$check( 'logs: "warn" is stored as warning', 'warning' === $wpdb->get_var( "SELECT level FROM {$logs_table} WHERE message = 'slow image'" ) ); // phpcs:ignore
$acc = $wpdb->get_row( "SELECT * FROM {$logs_table} WHERE kind = 'access' AND bot = 0", ARRAY_A ); // phpcs:ignore
$check( 'logs access: referrer domain only, UTM slug, upper-case country, status and time', 'google.com' === $acc['referrer'] && 'instagram' === $acc['utm_source'] && 'BR' === $acc['country'] && 200 === (int) $acc['status'] && 123 === (int) $acc['duration_ms'] && '/' === $acc['path'] );
$check( 'logs access: an unknown device becomes "other", the bot flag is kept', 'other' === $wpdb->get_var( "SELECT device FROM {$logs_table} WHERE kind = 'access' AND bot = 1" ) ); // phpcs:ignore
$check( 'logs: no IP column in either table', ! in_array( 'ip', $wpdb->get_col( "SHOW COLUMNS FROM {$logs_table}" ), true ) && ! in_array( 'ip', $wpdb->get_col( "SHOW COLUMNS FROM {$events_table}" ), true ) ); // phpcs:ignore

$check( 'logs stats: totals per kind (errors count every occurrence)', array( 'error' => 3, 'access' => 2, 'metric' => 3 ) === $logs_repo->totals( $range['from'], $range['to'] ) );
$errors_list = $logs_repo->errors( $range['from'], $range['to'] );
$check( 'logs stats: errors grouped by signature with their count', 2 === count( $errors_list ) && 2 === max( array_column( $errors_list, 'count' ) ) );
$metrics = array_column( $logs_repo->metrics( $range['from'], $range['to'] ), null, 'name' );
$check( 'logs stats: metric summary per name (avg, max, ratings)', 2 === $metrics['LCP']['count'] && 1 === $metrics['LCP']['good'] && 1 === $metrics['LCP']['poor'] && 4200.0 === $metrics['LCP']['max'] && 3000.25 === $metrics['LCP']['avg'] && 1 === $metrics['api:signup']['count'] );
$top_ref = $logs_repo->top( 'access', 'referrer', $range['from'], $range['to'] );
$check( 'logs stats: top values of a column, and an unknown column gives nothing', in_array( array( 'value' => 'google.com', 'count' => 1 ), $top_ref, true ) && array() === $logs_repo->top( 'access', 'id; DROP TABLE x', $range['from'], $range['to'] ) );
$check( 'logs stats: recent accesses newest first', 2 === count( $logs_repo->recent( 'access' ) ) );

// Logs screen (DVB-741): only kind=error, grouped by signature, with filters, pagination, samples, CSV and clear.
$old       = static fn ( int $days ): string => gmdate( 'Y-m-d H:i:s', $now - $days * DAY_IN_SECONDS );
$logs_page = new LogsPage( $logs_repo );
$logs_page->register_hooks();
$check( 'logs page: the export and clear actions are registered on admin-post', false !== has_action( 'admin_post_' . LogsPage::ACTION_EXPORT ) && false !== has_action( 'admin_post_' . LogsPage::ACTION_CLEAR ) );
$check( 'logs page: totals per level and distinct errors (accesses and metrics are left out)', array( 'total' => 3, 'distinct' => 2, 'levels' => array( 'fatal' => 0, 'error' => 2, 'warning' => 1, 'info' => 0 ) ) === $logs_repo->error_totals( $range['from'], $range['to'] ) );
$check( 'logs page: level filter and count for pagination', 2 === $logs_repo->count_errors( $range['from'], $range['to'] ) && 1 === $logs_repo->count_errors( $range['from'], $range['to'], array( 'level' => 'warning' ) ) && 'slow image' === $logs_repo->errors( $range['from'], $range['to'], 20, 0, array( 'level' => 'warning' ) )[0]['message'] );
$check( 'logs page: an unknown level is ignored', 2 === $logs_repo->count_errors( $range['from'], $range['to'], array( 'level' => "x' OR 1=1" ) ) );
$check( 'logs page: search matches the message or the path, and LIKE wildcards are literal', 1 === $logs_repo->count_errors( $range['from'], $range['to'], array( 'search' => 'slow' ) ) && 1 === $logs_repo->count_errors( $range['from'], $range['to'], array( 'search' => '/drop' ) ) && 0 === $logs_repo->count_errors( $range['from'], $range['to'], array( 'search' => '%' ) ) );
$page_one = $logs_repo->errors( $range['from'], $range['to'], 1, 0 );
$page_two = $logs_repo->errors( $range['from'], $range['to'], 1, 1 );
$check( 'logs page: limit and offset page through the signatures', 1 === count( $page_one ) && 1 === count( $page_two ) && $page_one[0]['signature'] !== $page_two[0]['signature'] );
$wpdb->insert( $logs_table, array( 'kind' => 'error', 'level' => 'error', 'signature' => $err['signature'], 'dedupe_key' => sha1( 'smoke-yesterday' ), 'message' => $err['message'], 'path' => '/drop', 'stack' => 'old stack', 'url' => 'https://ohayo.test/old', 'ua' => 'Old/1.0', 'first_seen' => $old( 1 ), 'created_at' => $old( 1 ) ) );
$older_id = (int) $wpdb->insert_id;
$samples  = $logs_repo->latest_samples( array( $err['signature'], 'nope' ), $range['from'], $range['to'] );
$grouped  = array_column( $logs_repo->errors( $range['from'], $range['to'] ), null, 'signature' );
$check( 'logs page: the sample is the most recent occurrence, and a signature seen on two days counts both', 1 === count( $samples ) && str_starts_with( $samples[ $err['signature'] ]['stack'], 'at a (app.js:1:2)' ) && 'Mozilla/5.0' === $samples[ $err['signature'] ]['ua'] && 2 === $grouped[ $err['signature'] ]['days'] && 3 === $grouped[ $err['signature'] ]['count'] && $old( 1 ) === $grouped[ $err['signature'] ]['first_seen'] );
$wpdb->delete( $logs_table, array( 'id' => $older_id ) );
$wpdb->insert( $logs_table, array( 'kind' => 'error', 'level' => 'info', 'signature' => sha1( 'smoke-formula' ), 'dedupe_key' => sha1( 'smoke-formula' ), 'message' => '=HYPERLINK("http://evil")', 'path' => '/', 'ua' => '@SUM(A1)', 'first_seen' => gmdate( 'Y-m-d H:i:s', $now ), 'created_at' => gmdate( 'Y-m-d H:i:s', $now ) ) );
$formula_id = (int) $wpdb->insert_id;
$logs_csv   = LogsPage::csv( $logs_page->export_rows( $logs_page->filters( array() ) ) );
$check( 'logs csv: UTF-8 BOM and the header', str_starts_with( $logs_csv, "\xEF\xBB\xBFnivel,mensagem,pagina,ocorrencias,dias,primeira_vez,ultima_vez,url,user_agent,stack,assinatura\n" ) );
$check( 'logs csv: one record per signature with its latest stack, formulas neutralised', 3 === substr_count( $logs_csv, "\n" . 'error,' ) + substr_count( $logs_csv, "\n" . 'warning,' ) + substr_count( $logs_csv, "\n" . 'info,' ) && str_contains( $logs_csv, "\"'=HYPERLINK" ) && str_contains( $logs_csv, "'@SUM(A1)" ) && str_contains( $logs_csv, 'at a (app.js:1:2)' ) );
$check( 'logs csv: follows the level filter', ! str_contains( LogsPage::csv( $logs_page->export_rows( $logs_page->filters( array( 'level' => 'warning' ) ) ) ), 'TypeError' ) );
$wpdb->delete( $logs_table, array( 'id' => $formula_id ) );
$today_filter  = $logs_page->filters( array( 'period' => 'today', 'level' => 'nope' ) );
$custom_filter = $logs_page->filters( array( 'from' => '2026-11-01', 'to' => '2026-11-07', 's' => ' slow ' ) );
$check( 'logs page filters: today is one local day, an unknown level is dropped, the default is 30 days', wp_date( 'Y-m-d' ) === $today_filter['range']['from_day'] && wp_date( 'Y-m-d' ) === $today_filter['range']['to_day'] && '' === $today_filter['level'] && '30' === $logs_page->filters( array() )['period'] && 86400 * 30 === strtotime( $logs_page->filters( array() )['range']['to'] ) - strtotime( $logs_page->filters( array() )['range']['from'] ) );
$check( 'logs page filters: dates alone make a custom period, search is trimmed', 'custom' === $custom_filter['period'] && '2026-11-01' === $custom_filter['range']['from_day'] && '2026-11-07' === $custom_filter['range']['to_day'] && 'slow' === $custom_filter['search'] );

// Read endpoints as an admin.
$admin_id = (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 0 );
$previous = get_current_user_id();
wp_set_current_user( $admin_id );
$get = static function ( string $route, array $params ) {
	$request = new WP_REST_Request( 'GET', $route );
	$request->set_query_params( $params );
	return rest_do_request( $request );
};
$r = $get( '/ohayo/v1/stats/events', array( 'report' => 'funnel' ) );
$check( 'stats rest: the funnel is served to an admin', 200 === $r->get_status() && 2 === $r->get_data()['data'][0]['sessions'] && isset( $r->get_data()['from'], $r->get_data()['to'] ) );
$r = $get( '/ohayo/v1/stats/logs', array( 'report' => 'summary' ) );
$check( 'stats rest: the logs summary is served to an admin', 200 === $r->get_status() && 3 === $r->get_data()['data']['error'] );
$check( 'stats rest: an unknown report or kind is 400', 400 === $get( '/ohayo/v1/stats/events', array( 'report' => 'x' ) )->get_status() && 400 === $get( '/ohayo/v1/stats/logs', array( 'kind' => 'x' ) )->get_status() );

// The Logs screen as an admin: cards, table, the expanded sample and the empty state.
$_GET = array( 'page' => LogsPage::SLUG );
ob_start();
$logs_page->render();
$logs_html = (string) ob_get_clean();
$check( 'logs page render: totals, a row per signature with its stack, export link with a nonce', str_contains( $logs_html, 'data-logs="total">3<' ) && str_contains( $logs_html, 'data-logs="distinct">2<' ) && 2 === substr_count( $logs_html, '<tr data-signature=' ) && str_contains( $logs_html, '<details>' ) && str_contains( $logs_html, 'at a (app.js:1:2)' ) && str_contains( $logs_html, LogsPage::ACTION_EXPORT ) && str_contains( $logs_html, '_wpnonce' ) && str_contains( $logs_html, LogsPage::ACTION_CLEAR ) );
$_GET = array( 'page' => LogsPage::SLUG, 'level' => 'fatal' );
ob_start();
$logs_page->render();
$logs_html = (string) ob_get_clean();
$check( 'logs page render: a filter with no match keeps the totals and says so', 0 === substr_count( $logs_html, '<tr data-signature=' ) && str_contains( $logs_html, 'Nenhum log encontrado com esses filtros.' ) );
$_GET = array( 'page' => LogsPage::SLUG, 'from' => '2020-01-01', 'to' => '2020-01-02' );
ob_start();
$logs_page->render();
$logs_html = (string) ob_get_clean();
$check( 'logs page render: an empty period shows the empty state', str_contains( $logs_html, 'data-logs="empty"' ) && str_contains( $logs_html, 'automaticamente' ) );
$_GET = array();

// "Limpar logs": only error rows; optionally only those before the period.
$wpdb->insert( $logs_table, array( 'kind' => 'error', 'level' => 'error', 'signature' => sha1( 'smoke-old' ), 'dedupe_key' => sha1( 'smoke-old' ), 'message' => 'old error', 'first_seen' => $old( 10 ), 'created_at' => $old( 10 ) ) );
$accesses_before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$logs_table} WHERE kind <> 'error'" ); // phpcs:ignore
$check( 'logs clear: "older than the period" deletes only the old error', 1 === $logs_repo->clear_errors( $old( 5 ) ) && 2 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$logs_table} WHERE kind = 'error'" ) ); // phpcs:ignore
$check( 'logs clear: "all" deletes every error and keeps accesses and metrics', 2 === $logs_repo->clear_errors() && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$logs_table} WHERE kind = 'error'" ) && $accesses_before === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$logs_table} WHERE kind <> 'error'" ) ); // phpcs:ignore
wp_set_current_user( $previous );

// Rate limit: the per-minute budget is shared by all callers of one endpoint.
add_filter( 'ohayo_cap_analytics_rate_limit', $low_limit = static fn (): int => 2 );
delete_transient( 'ohayo_cap_rl_events_' . gmdate( 'YmdHi' ) );
$codes = array();
foreach ( range( 1, 3 ) as $n ) {
	$codes[] = $send( 'events', array( 'type' => 'click' ), $secret )->get_status();
}
remove_filter( 'ohayo_cap_analytics_rate_limit', $low_limit );
delete_transient( 'ohayo_cap_rl_events_' . gmdate( 'YmdHi' ) );
$check( 'events: over the per-minute limit is 429', array( 201, 201, 429 ) === $codes );

// Retention: accesses are kept the shortest by default; old rows go, recent ones stay.
$check( 'retention: defaults are events 180, errors 90, accesses 30, metrics 60 days', 180 === $analytics->retention_days( 'events' ) && 90 === $analytics->retention_days( 'error' ) && 30 === $analytics->retention_days( 'access' ) && 60 === $analytics->retention_days( 'metric' ) );
$old = static fn ( int $days ): string => gmdate( 'Y-m-d H:i:s', $now - $days * DAY_IN_SECONDS );
$wpdb->insert( $events_table, array( 'type' => 'click', 'created_at' => $old( 200 ) ) );
$wpdb->insert( $logs_table, array( 'kind' => 'access', 'path' => '/old', 'first_seen' => $old( 40 ), 'created_at' => $old( 40 ) ) );
$wpdb->insert( $logs_table, array( 'kind' => 'error', 'message' => 'old but kept', 'first_seen' => $old( 40 ), 'created_at' => $old( 40 ) ) );
$wpdb->insert( $logs_table, array( 'kind' => 'error', 'message' => 'too old', 'first_seen' => $old( 100 ), 'created_at' => $old( 100 ) ) );
$wpdb->insert( $logs_table, array( 'kind' => 'metric', 'name' => 'LCP', 'value' => 1, 'first_seen' => $old( 61 ), 'created_at' => $old( 61 ) ) );
$before_events = $count_events();
$before_logs   = $count_logs();
$pruned        = $analytics->prune( $now );
$check( 'retention: one old event, one old access, one old error and one old metric are deleted', array( 'events' => 1, 'error' => 1, 'access' => 1, 'metric' => 1 ) === $pruned && $before_events - 1 === $count_events() && $before_logs - 3 === $count_logs() );
$check( 'retention: a 40-day-old error is kept while a 40-day-old access is not', '1' === $wpdb->get_var( "SELECT COUNT(*) FROM {$logs_table} WHERE message = 'old but kept'" ) && '0' === $wpdb->get_var( "SELECT COUNT(*) FROM {$logs_table} WHERE path = '/old'" ) ); // phpcs:ignore
$check( 'retention: the days come from the settings', 30 === $analytics->retention_days( 'access' ) && array_key_exists( 'retention_access_days', Schema::fields() ) && 'loja' === Schema::fields()['retention_access_days']['group'] );

// Release (DVB-712): the version is the same in the header and in the constant, and uninstall removes what the plugin wrote.
$headerData = get_plugin_data( OHAYO_CAP_FILE, false, false );
$check( 'release: the plugin header version equals OHAYO_CAP_VERSION', '' !== $headerData['Version'] && OHAYO_CAP_VERSION === $headerData['Version'] );

$service->save( $changed ); // Makes sure the settings, the cache counter and the updated-at stamp all exist.
$landing->get();            // Writes a cached payload transient under the current cache version.
set_transient( 'ohayo_cap_draft_999', array( 'input' => array(), 'errors' => array() ), 60 );
set_transient( 'someone_elses_transient', 'keep', 60 );
$before = array( get_option( Repository::OPTION ), get_option( Cache::VERSION_OPTION ), get_option( LandingService::UPDATED_OPTION ), get_transient( 'ohayo_cap_v' . $cache->version() . '_landing' ), get_transient( 'ohayo_cap_draft_999' ) );
$check( 'uninstall (setup): everything the plugin writes exists before', ! in_array( false, $before, true ) && SignupsSchema::table() === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', SignupsSchema::table() ) ) );
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	define( 'WP_UNINSTALL_PLUGIN', plugin_basename( OHAYO_CAP_FILE ) );
}
include OHAYO_CAP_DIR . 'uninstall.php';
wp_cache_flush();
$check( 'uninstall: the settings, the cache counter and the updated-at stamp are gone', false === get_option( Repository::OPTION ) && false === get_option( Cache::VERSION_OPTION ) && false === get_option( LandingService::UPDATED_OPTION ) );
$check( 'uninstall: the cached payload and the form draft are gone, whatever the cache version', false === get_transient( 'ohayo_cap_v' . $cache->version() . '_landing' ) && false === get_transient( 'ohayo_cap_draft_999' ) );
$check( 'uninstall: the sign-ups table is gone', null === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', SignupsSchema::table() ) ) && false === get_option( SignupsSchema::VERSION_OPTION ) );
SignupsSchema::install(); // Leave the table in place for the other checks and the real run.
$check( 'uninstall: another plugin\'s transient is left alone', 'keep' === get_transient( 'someone_elses_transient' ) );
delete_transient( 'someone_elses_transient' );
$check( 'uninstall: the poll answers table and its version are gone', null === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $poll_table ) ) && false === get_option( PollSchema::VERSION_OPTION ) );
PollSchema::maybe_install(); // The plugin stays installed in this container: bring the table back.
$check( 'uninstall: the analytics tables, their version and the retention job are gone', null === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $events_table ) ) && null === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $logs_table ) ) && false === get_option( AnalyticsSchema::VERSION_OPTION ) && false === wp_next_scheduled( AnalyticsService::CRON_HOOK ) );
AnalyticsSchema::maybe_install();
AnalyticsService::schedule();
$check( 'poll: the table is created again when the version is missing', $poll_table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $poll_table ) ) );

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
