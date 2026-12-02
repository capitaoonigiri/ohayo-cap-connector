<?php
/**
 * Poll rules: validates what the landing sends and records one answer per visitor.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Poll;

use OhayoCap\Core\Logger;

defined( 'ABSPATH' ) || exit;

class Service {

	public const STATUS_RECORDED  = 'recorded';
	public const STATUS_DUPLICATE = 'duplicate';

	public function __construct(
		private readonly Repository $repository,
		private readonly Logger $logger
	) {}

	/** The shared secret in `wp-config.php`: `define( 'OHAYO_POLL_SECRET', '…32+ random characters…' );`. */
	public function secret(): string {
		return defined( 'OHAYO_POLL_SECRET' ) ? trim( (string) OHAYO_POLL_SECRET ) : '';
	}

	public function secret_matches( string $given ): bool {
		$secret = $this->secret();
		return '' !== $secret && hash_equals( hash( 'sha256', $secret ), hash( 'sha256', $given ) );
	}

	/**
	 * @param array<string, mixed> $input Decoded JSON body.
	 * @return array{errors:array<string,string>,values:array<string,string>}
	 */
	public function validate( array $input ): array {
		$errors = array();

		$visitor = strtolower( is_string( $input['visitorId'] ?? null ) ? trim( $input['visitorId'] ) : '' );
		if ( ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $visitor ) ) {
			$errors['visitorId'] = 'must be a UUID';
		}

		$answer = is_string( $input['answer'] ?? null ) ? $input['answer'] : '';
		if ( ! in_array( $answer, array( Schema::ANSWER_YES, Schema::ANSWER_NO ), true ) ) {
			$errors['answer'] = 'must be "yes" or "no"';
		}

		$country = strtoupper( $this->text( $input['country'] ?? '', 2 ) );
		if ( '' !== $country && ! preg_match( '/^[A-Z]{2}$/', $country ) ) {
			$country = '';
		}

		$source = $this->text( $input['source'] ?? 'landing', 40 );

		return array(
			'errors' => $errors,
			'values' => array(
				'visitor_id' => $visitor,
				'answer'     => $answer,
				'country'    => $country,
				'region'     => $this->text( $input['region'] ?? '', 80 ),
				'city'       => $this->text( $input['city'] ?? '', 120 ),
				'source'     => '' === $source ? 'landing' : $source,
			),
		);
	}

	/**
	 * @param array<string, mixed> $input Decoded JSON body.
	 * @return array{errors:array<string,string>,status:string}
	 */
	public function record( array $input ): array {
		$result = $this->validate( $input );
		if ( $result['errors'] ) {
			return array( 'errors' => $result['errors'], 'status' => '' );
		}
		if ( ! $this->repository->insert( $result['values'] ) ) {
			return array( 'errors' => array(), 'status' => self::STATUS_DUPLICATE );
		}
		$this->logger->info( 'Poll answer recorded', array( 'answer' => $result['values']['answer'], 'country' => $result['values']['country'] ) );
		return array( 'errors' => array(), 'status' => self::STATUS_RECORDED );
	}

	/** Plain text: no tags, no control characters, trimmed, cut to `$max` characters. */
	private function text( mixed $value, int $max ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = wp_strip_all_tags( $value );
		$value = (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $value );
		return mb_substr( trim( $value ), 0, $max );
	}
}
