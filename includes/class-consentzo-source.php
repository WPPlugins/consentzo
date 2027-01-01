<?php
/**
 * What goes with an enquiry besides its answers: where the visitor came from, and what they agreed to.
 *
 * @package Consentzo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Where a visitor came from is remembered between pages (assets/source.js, the czsrc cookie) only after they agree to
 * analytics or marketing cookies. Without that, an enquiry has only what is in its own page's address.
 */
final class Consentzo_Source {

	const COOKIE = 'czsrc';
	const CLICKS = array(
		'gclid'   => 'Google Ads click ID',
		'gbraid'  => 'Google Ads click ID (gbraid)',
		'wbraid'  => 'Google Ads click ID (wbraid)',
		'fbclid'  => 'Meta click ID',
		'msclkid' => 'Microsoft Ads click ID',
	);

	public static function hooks() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/** Only where leads are sent and somebody asks for consent: Consentzo's banner, or another through the WP Consent API. */
	public static function enqueue() {
		if ( get_option( Consentzo_Api::OPTION ) && ( Consentzo_Banner::on() || function_exists( 'wp_has_consent' ) ) && ! Consentzo_Banner::designing() ) {
			wp_enqueue_script(
				'consentzo-source',
				plugins_url( 'assets/source.js', CONSENTZO_FILE ),
				array(),
				CONSENTZO_VERSION,
				array(
					'strategy'  => 'defer',
					'in_footer' => true,
				)
			);
		}
	}

	private static function cookie( $name ) {
		// PHP has already decoded it. Reading JSON makes nothing safe, so its words are cleaned again once read; yes, no and numbers stay as they are.
		$c = isset( $_COOKIE[ $name ] ) && is_string( $_COOKIE[ $name ] ) ? json_decode( sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) ), true ) : null;
		return is_array( $c ) ? map_deep(
			$c,
			static function ( $v ) {
				return is_string( $v ) ? sanitize_text_field( $v ) : $v;
			}
		) : array();
	}

	/** One visit as the cookie keeps it: t (time), p (page), r (from which website), campaign tags and click IDs. */
	private static function visit( $v ) {
		$out = array();
		foreach ( is_array( $v ) ? $v : array() as $k => $x ) {
			if ( is_scalar( $x ) && preg_match( '/^[a-z_]{1,20}$/', $k ) ) {
				$out[ $k ] = mb_substr( sanitize_text_field( (string) $x ), 0, isset( self::CLICKS[ $k ] ) ? 250 : 100 );
			}
		}
		return $out;
	}

	private static function said( array $v ) {
		$tags = array();
		foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign' ) as $k ) {
			if ( ! empty( $v[ $k ] ) ) {
				$tags[] = $v[ $k ];
			}
		}
		$from = $tags ? implode( ' / ', $tags ) : ( ! empty( $v['r'] ) ? $v['r'] : __( 'typed or an unknown link', 'consentzo' ) );
		/* translators: 1: where from, 2: the page, 3: the date */
		return sprintf( __( '%1$s, to %2$s, %3$s', 'consentzo' ), $from, isset( $v['p'] ) ? $v['p'] : '/', isset( $v['t'] ) ? wp_date( 'j M Y', (int) $v['t'] ) : '' );
	}

	/** The campaign of the visitor's last visit that had one, for an enquiry whose own page has none; and lines for the message. */
	public static function of_visitor() {
		$c     = self::cookie( self::COOKIE );
		$first = self::visit( isset( $c['f'] ) ? $c['f'] : null );
		$last  = self::visit( isset( $c['l'] ) ? $c['l'] : null );
		$lines = array();
		$tags  = array();
		$done  = array();
		if ( $first ) {
			/* translators: %s: where from, on which page and when */
			$lines[] = sprintf( __( 'First visit: %s', 'consentzo' ), self::said( $first ) );
		}
		if ( $last && $last !== $first ) {
			/* translators: %s: where from, on which page and when */
			$lines[] = sprintf( __( 'Latest visit: %s', 'consentzo' ), self::said( $last ) );
		}
		foreach ( array( $last, $first ) as $v ) {
			foreach ( self::CLICKS as $k => $label ) {
				if ( ! empty( $v[ $k ] ) && ! isset( $done[ $k ] ) ) {
					$done[ $k ] = true;
					$lines[]    = $label . ': ' . $v[ $k ];
				}
			}
			$tags = $tags ? $tags : array_intersect_key( $v, array_flip( array( 'utm_source', 'utm_medium', 'utm_campaign' ) ) );
		}
		return array( $tags, $lines );
	}

	/**
	 * What the visitor agreed to, for the record: each box on the form in its own words, and their cookie choices with
	 * the number Consentzo's log knows them by.
	 */
	public static function consent( array $fields, $page ) {
		$lines = array();
		$path  = $page ? (string) wp_parse_url( $page, PHP_URL_PATH ) : '';
		foreach ( $fields as $f ) {
			if ( 'consent' !== $f['type'] ) {
				continue;
			}
			$words = isset( $f['wording'] ) ? $f['wording'] : $f['label'];
			if ( '' !== $f['value'] ) {
				/* translators: %s: the words beside the box */
				$lines[] = sprintf( __( 'Agreed: "%s"', 'consentzo' ), $words ) . ' (' . wp_date( 'j M Y, H:i T' ) . ( $path ? ', ' . $path : '' ) . ')';
			} else {
				/* translators: %s: the words beside the box */
				$lines[] = sprintf( __( 'Did not agree: "%s"', 'consentzo' ), $words );
			}
		}
		$c = self::cookie( 'czc' );
		if ( isset( $c['d'] ) && is_array( $c['d'] ) ) {
			$names = array(
				'functional' => __( 'functional', 'consentzo' ),
				'analytics'  => __( 'analytics', 'consentzo' ),
				'marketing'  => __( 'marketing', 'consentzo' ),
			);
			$say   = array();
			foreach ( $names as $k => $name ) {
				if ( isset( $c['d'][ $k ] ) ) {
					$say[] = $name . ' ' . ( true === $c['d'][ $k ] ? __( 'yes', 'consentzo' ) : __( 'no', 'consentzo' ) );
				}
			}
			$id = isset( $_COOKIE['czvid'] ) && is_string( $_COOKIE['czvid'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['czvid'] ) ) : '';
			/* translators: %s: each purpose, with yes or no */
			$line = sprintf( __( 'Cookie choices: %s.', 'consentzo' ), implode( ', ', $say ) );
			if ( preg_match( '/^[A-Za-z0-9_-]{16,64}$/', $id ) ) {
				/* translators: %s: a number */
				$line .= ' ' . sprintf( __( 'Consentzo record %s', 'consentzo' ), $id );
			}
			$lines[] = $line;
		}
		return $lines;
	}
}
