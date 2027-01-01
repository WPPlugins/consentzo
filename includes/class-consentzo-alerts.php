<?php
/**
 * Emails to whoever looks after the website: enquiries that aren't arriving, and a form that has gone quiet.
 *
 * @package Consentzo
 */

defined( 'ABSPATH' ) || exit;

final class Consentzo_Alerts {

	const OPTION = 'consentzo_alerts';
	const TOLD   = 'consentzo_told';

	/** on, and to: the website's own admin address unless another is given. */
	public static function settings() {
		$o = get_option( self::OPTION );
		return ( is_array( $o ) ? $o : array() ) + array(
			'on' => true,
			'to' => get_option( 'admin_email' ),
		);
	}

	/** From the timer, at most once an hour. */
	public static function check() {
		$told = get_option( self::TOLD, array() );
		$told = ( is_array( $told ) ? $told : array() ) + array(
			'checked' => 0,
			'failed'  => 0,
			'quiet'   => array(),
		);
		if ( $told['checked'] > time() - HOUR_IN_SECONDS || ! ( get_option( Consentzo_Api::OPTION ) || Consentzo_Shop::settings()['key'] ) || ! self::settings()['on'] ) {
			return;
		}
		$told['checked'] = time();

		$waiting = Consentzo_Store::stuck();
		$refused = Consentzo_Store::refused_since( max( (int) $told['failed'], time() - DAY_IN_SECONDS ) );
		if ( ( $waiting || $refused ) && $told['failed'] < time() - DAY_IN_SECONDS ) {
			$told['failed'] = time();
			$lines          = array();
			if ( $waiting ) {
				/* translators: %d: how many */
				$lines[] = sprintf( _n( '%d enquiry or consent has waited more than an hour. It is tried again for two days.', '%d enquiries or consents have waited more than an hour. They are tried again for two days.', $waiting, 'consentzo' ), $waiting );
			}
			if ( $refused ) {
				/* translators: %d: how many */
				$lines[] = sprintf( _n( '%d enquiry or consent was refused.', '%d enquiries or consents were refused.', $refused, 'consentzo' ), $refused );
			}
			$lines[] = __( 'See why, and send them again:', 'consentzo' ) . ' ' . Consentzo_Admin::url( array( 'tab' => 'activity' ) );
			self::mail( __( "Your website isn't reaching Deskzo", 'consentzo' ), $lines );
		}

		foreach ( Consentzo_Store::rhythm() as $k => $r ) {
			$s = Consentzo_Forms::settings( $k );
			// Enough enquiries to know its usual pace, and not told already of this silence.
			if ( ! $s['on'] || $r['n'] < 6 || ( isset( $told['quiet'][ $k ] ) && $told['quiet'][ $k ] >= $r['last'] ) ) {
				continue;
			}
			$usual = ( $r['last'] - $r['first'] ) / ( $r['n'] - 1 );
			if ( time() - $r['last'] <= max( 3 * DAY_IN_SECONDS, 5 * $usual ) ) {
				continue;
			}
			$told['quiet'][ $k ] = $r['last'];
			self::mail(
				/* translators: %s: the form's name */
				sprintf( __( '%s has gone quiet', 'consentzo' ), $r['name'] ),
				array(
					/* translators: 1: the form's name, 2: how long, 3: how often it is usually sent */
					sprintf( __( 'Nobody has sent "%1$s" for %2$s. It is usually sent about every %3$s.', 'consentzo' ), $r['name'], human_time_diff( $r['last'] ), human_time_diff( 0, (int) max( 60, $usual ) ) ),
					__( 'It may just be a slow week. To be sure, open the page and send it yourself: an update to the theme or a plugin can stop a form without anyone noticing.', 'consentzo' ),
					Consentzo_Admin::url( array( 'tab' => 'forms' ) ),
				)
			);
		}
		update_option( self::TOLD, $told, false );
	}

	private static function mail( $subject, array $lines ) {
		$to = self::settings()['to'];
		if ( is_email( $to ) ) {
			wp_mail( $to, '[' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . '] ' . $subject, implode( "\n\n", $lines ) . "\n\nConsentzo, by Deskzo" );
		}
	}
}
