<?php
/**
 * Sign-up rules: what counts as a phone or an e-mail, the stored form of each, and the outcome of a submission.
 * A phone is a Brazilian number kept as E.164 (+55DDNNNNNNNNN); an e-mail is kept lower-cased.
 *
 * @package OhayoCapConnector
 */

declare(strict_types=1);

namespace OhayoCap\Signups;

defined( 'ABSPATH' ) || exit;

class Service {

	public const SOURCE = 'landing';

	public function __construct( private readonly Repository $repository ) {}

	/** @return array{contact: string, type: string}|null null when the value is not valid for the declared type. */
	public function normalise( string $contact, string $type ): ?array {
		$contact = trim( $contact );
		if ( 'email' === $type ) {
			$email = strtolower( $contact );
			return ( strlen( $email ) <= 190 && false !== is_email( $email ) ) ? array( 'contact' => $email, 'type' => 'email' ) : null;
		}
		if ( 'phone' === $type ) {
			$phone = self::normalise_phone( $contact );
			return null === $phone ? null : array( 'contact' => $phone, 'type' => 'phone' );
		}
		return null;
	}

	/**
	 * Brazilian number, with or without +55 / 55, punctuation or spaces. DDD 11-99; 11 digits must be a mobile (9 after
	 * the DDD), 10 digits a landline (2-5 after the DDD).
	 */
	public static function normalise_phone( string $value ): ?string {
		$digits = preg_replace( '/\D+/', '', $value ) ?? '';
		if ( ( 12 === strlen( $digits ) || 13 === strlen( $digits ) ) && str_starts_with( $digits, '55' ) ) {
			$digits = substr( $digits, 2 );
		}
		if ( ! preg_match( '/^[1-9][1-9](9\d{8}|[2-5]\d{7})$/', $digits ) ) {
			return null;
		}
		return '+55' . $digits;
	}

	/** @return 'created'|'duplicate'|'invalid'|'error' */
	public function submit( string $contact, string $type ): string {
		$clean = $this->normalise( $contact, $type );
		if ( null === $clean ) {
			return 'invalid';
		}
		if ( $this->repository->insert( $clean['contact'], $clean['type'], self::SOURCE ) ) {
			return 'created';
		}
		return $this->repository->exists( $clean['contact'] ) ? 'duplicate' : 'error';
	}
}
