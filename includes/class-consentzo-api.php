<?php
/**
 * The connection to Deskzo: the key pasted in, kept sealed, and every call made with it.
 *
 * @package Consentzo
 */

defined( 'ABSPATH' ) || exit;

/** Deskzo's lead address (/api/v1/leads): HTTP Basic, the key ID and its secret. */
final class Consentzo_Api {

	const OPTION = 'consentzo_connection';
	const PATH   = '/api/v1/leads';

	/** Reads a connection code (dzc1_…), as Deskzo makes it in src/lib/lead-capture/connection-code.ts. */
	public static function read_code( $code ) {
		$code = preg_replace( '/\s+/', '', (string) $code );
		if ( 0 !== strpos( $code, 'dzc1_' ) ) {
			return null;
		}
		$json = json_decode( (string) base64_decode( strtr( substr( $code, 5 ), '-_', '+/' ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( ! is_array( $json ) || ! isset( $json['u'], $json['k'], $json['s'] ) || ! is_string( $json['u'] ) || ! is_string( $json['k'] ) || ! is_string( $json['s'] ) ) {
			return null;
		}
		$origin = self::origin( $json['u'] );
		if ( ! $origin || ! preg_match( '/^lck_[0-9a-f]{20}$/', $json['k'] ) || ! preg_match( '/^lcs_[A-Za-z0-9_-]{20,100}$/', $json['s'] ) ) {
			return null;
		}
		return array(
			'url'    => $origin,
			'key'    => $json['k'],
			'secret' => $json['s'],
		);
	}

	/** An address's origin: https only, but for a website being built on its own computer. */
	public static function origin( $url ) {
		$p = wp_parse_url( trim( (string) $url ) );
		if ( empty( $p['host'] ) || empty( $p['scheme'] ) || isset( $p['user'] ) ) {
			return null;
		}
		$host  = strtolower( $p['host'] );
		// Letters, digits and hyphens between dots, as an address has them: this is kept, and called.
		if ( strlen( $host ) > 253 || ! preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $host ) ) {
			return null;
		}
		$local = 'localhost' === $host || '127.0.0.1' === $host || preg_match( '/\.(localhost|test)$/', $host );
		if ( 'https' !== $p['scheme'] && ! ( 'http' === $p['scheme'] && $local ) ) {
			return null;
		}
		return $p['scheme'] . '://' . $host . ( isset( $p['port'] ) ? ':' . (int) $p['port'] : '' );
	}

	/** The saved connection with its secret opened, or null. */
	public static function connection() {
		$c = get_option( self::OPTION );
		if ( ! is_array( $c ) || empty( $c['url'] ) || empty( $c['key'] ) || empty( $c['secret'] ) ) {
			return null;
		}
		$c['secret'] = self::open( $c['secret'] );
		return $c;
	}

	public static function save( array $c ) {
		$c['secret'] = self::seal( $c['secret'] );
		update_option( self::OPTION, $c, false );
	}

	public static function forget() {
		delete_option( self::OPTION );
	}

	/** Remembers what the last call showed: that the key works, or why it doesn't. */
	public static function note( $error ) {
		$c = get_option( self::OPTION );
		if ( is_array( $c ) && ( isset( $c['error'] ) ? $c['error'] : '' ) !== $error ) {
			$c['error'] = $error;
			update_option( self::OPTION, $c, false );
		}
	}

	/**
	 * Seals text with a key made from this website's own salts, so a copy of the database alone doesn't hold it readable.
	 * If the salts change it can't be opened again, and the website is connected afresh.
	 */
	public static function seal( $text ) {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return base64_encode( $nonce . sodium_crypto_secretbox( $text, $nonce, self::seal_key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	public static function open( $sealed ) {
		$raw = base64_decode( (string) $sealed, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( ! $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$text = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::seal_key() );
		return false === $text ? '' : $text;
	}

	private static function seal_key() {
		return hash( 'sha256', 'consentzo|' . wp_salt( 'auth' ), true );
	}

	private static function call( array $c, $method, $path, $body = null, $timeout = 10 ) {
		return wp_remote_request(
			$c['url'] . $path,
			array(
				'method'      => $method,
				'timeout'     => $timeout,
				'redirection' => 0,
				'user-agent'  => 'Consentzo-WordPress/' . CONSENTZO_VERSION,
				'headers'     => array(
					'Authorization' => 'Basic ' . base64_encode( $c['key'] . ':' . $c['secret'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
					'Accept'        => 'application/json',
				) + ( null === $body ? array() : array( 'Content-Type' => 'application/json' ) ),
				'body'        => null === $body ? null : wp_json_encode( $body ),
			)
		);
	}

	/** Checks a key and reads the workspace's own fields: ok, name, fields, error. */
	public static function check( array $c ) {
		$r = self::call( $c, 'GET', self::PATH . '?fields=1' );
		if ( is_wp_error( $r ) ) {
			return array(
				'ok'    => false,
				/* translators: 1: the workspace's address, 2: the reason */
				'error' => sprintf( __( "Couldn't reach %1\$s: %2\$s", 'consentzo' ), $c['url'], $r->get_error_message() ),
			);
		}
		$status = (int) wp_remote_retrieve_response_code( $r );
		$body   = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( 200 === $status && ! empty( $body['ok'] ) ) {
			return array(
				'ok'     => true,
				'name'   => isset( $body['key'] ) ? sanitize_text_field( $body['key'] ) : '',
				'fields' => self::own_fields( isset( $body['fields'] ) ? $body['fields'] : array() ),
			);
		}
		return array(
			'ok'    => false,
			'error' => 401 === $status ? self::revoked() : sprintf(
				/* translators: %d: the status code */
				__( 'Deskzo answered with an error (%d). Try again in a few minutes.', 'consentzo' ),
				$status
			),
		);
	}

	private static function revoked() {
		return __( "Deskzo doesn't accept this key. It may have been revoked: make a new one in Deskzo and connect again.", 'consentzo' );
	}

	/** The workspace's own fields as target => label, grouped by the record each fills. */
	private static function own_fields( $groups ) {
		$out = array();
		foreach ( (array) $groups as $g ) {
			if ( ! isset( $g['name'], $g['fields'] ) || ! in_array( $g['name'], array( 'custom_fields', 'company_fields', 'contact_fields' ), true ) ) {
				continue;
			}
			foreach ( (array) $g['fields'] as $f ) {
				if ( isset( $f['key'], $f['label'] ) && preg_match( '/^[A-Za-z0-9_-]{1,80}$/', $f['key'] ) ) {
					$out[ $g['name'] ][ $f['key'] ] = sanitize_text_field( $f['label'] );
				}
			}
		}
		return $out;
	}

	/**
	 * Sends one enquiry and says what came of it.
	 *
	 * @return array state: sent, refused or waiting; note; reference; fields (the ones Deskzo named as wrong); after
	 *               (seconds to wait); down (nothing else is worth sending now).
	 */
	public static function send( array $payload ) {
		$c = self::connection();
		if ( ! $c ) {
			return self::result( 'waiting', __( 'This website is not connected to Deskzo.', 'consentzo' ), array( 'down' => true ) );
		}
		$r = self::call( $c, 'POST', self::PATH, $payload, 8 );
		if ( is_wp_error( $r ) ) {
			return self::result( 'waiting', __( "Deskzo didn't answer.", 'consentzo' ), array( 'down' => true ) );
		}
		$status = (int) wp_remote_retrieve_response_code( $r );
		$body   = json_decode( wp_remote_retrieve_body( $r ), true );
		$body   = is_array( $body ) ? $body : array();
		$said   = isset( $body['error'] ) && is_string( $body['error'] ) ? sanitize_text_field( $body['error'] ) : '';

		if ( in_array( $status, array( 200, 201, 202 ), true ) && ! empty( $body['ok'] ) ) {
			self::note( '' );
			return self::received( $body );
		}
		if ( 401 === $status ) {
			self::note( self::revoked() );
			return self::result( 'waiting', self::revoked(), array( 'down' => true ) );
		}
		if ( 400 === $status || 413 === $status || 415 === $status ) {
			/* translators: %d: the status code */
			return self::result( 'refused', $said ? $said : sprintf( __( 'Deskzo refused it (%d).', 'consentzo' ), $status ), array( 'fields' => isset( $body['fields'] ) && is_array( $body['fields'] ) ? array_keys( $body['fields'] ) : array() ) );
		}
		// Switched off, too many in a minute, nobody free to take it, a server in trouble: none is the enquiry's fault.
		return self::result(
			'waiting',
			/* translators: %d: the status code */
			$said ? $said : sprintf( __( 'Deskzo answered with an error (%d).', 'consentzo' ), $status ),
			array(
				'after' => (int) wp_remote_retrieve_header( $r, 'retry-after' ),
				'down'  => 422 !== $status,
			)
		);
	}

	private static function received( array $b ) {
		$ref  = '';
		$note = '';
		if ( ! empty( $b['held'] ) ) {
			$ref  = isset( $b['enquiry']['reference'] ) ? $b['enquiry']['reference'] : '';
			$note = __( 'Waiting for review in Deskzo', 'consentzo' );
		} elseif ( isset( $b['routed'] ) ) {
			$note = 'reseller' === $b['routed'] ? __( "Passed to the partner who looks after this company", 'consentzo' ) : __( 'Saved as a contact', 'consentzo' );
		} else {
			$ref  = isset( $b['lead']['reference'] ) ? $b['lead']['reference'] : '';
			$note = ! empty( $b['duplicate'] ) ? __( 'Already received', 'consentzo' ) : __( 'Lead made', 'consentzo' );
		}
		if ( ! empty( $b['not_saved'] ) && is_array( $b['not_saved'] ) ) {
			$left = array();
			foreach ( $b['not_saved'] as $n ) {
				if ( is_array( $n ) ) {
					// The reason names the field as people know it.
					$left[] = rtrim( isset( $n['reason'] ) ? $n['reason'] : ( isset( $n['field'] ) ? $n['field'] : '' ), '.' );
				}
			}
			if ( array_filter( $left ) ) {
				/* translators: %s: the fields that weren't saved, each with the reason */
				$note .= '. ' . sprintf( __( 'Not saved: %s', 'consentzo' ), implode( ', ', array_filter( $left ) ) );
			}
		}
		return self::result( 'sent', sanitize_text_field( $note ), array( 'reference' => sanitize_text_field( (string) $ref ) ) );
	}

	private static function result( $state, $note, array $more = array() ) {
		return $more + array(
			'state'     => $state,
			'note'      => $note,
			'reference' => '',
			'fields'    => array(),
			'after'     => 0,
			'down'      => false,
		);
	}
}
