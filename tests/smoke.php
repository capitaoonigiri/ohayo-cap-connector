<?php
/**
 * Smoke test for P0: run with `make test` (wp eval-file inside the wordpress container).
 * Restores the stored settings when it finishes.
 */

use OhayoCap\Core\Cache;
use OhayoCap\Core\Logger;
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
$logger  = new Logger();
$cache   = new Cache( $logger );
$repo    = new Repository();
$service = new Service( $repo, $logger );
$cache->register_hooks();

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

if ( null === $stored ) {
	delete_option( Repository::OPTION );
} else {
	update_option( Repository::OPTION, $stored, false );
}

echo $fail ? "\n$fail failed\n" : "\nall passed\n";
exit( $fail ? 1 : 0 );
