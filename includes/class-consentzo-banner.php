<?php
/**
 * Consentzo's cookie banner on this website.
 *
 * @package Consentzo
 */

defined( 'ABSPATH' ) || exit;

/** The one tag Consentzo gives for a website, put on every page, before the page's own scripts. */
final class Consentzo_Banner {

	const OPTION = 'consentzo_banner';
	const HANDLE = 'consentzo-banner';
	const SCRIPT = '/api/consentzo/public/banner.js';
	/** All that is let through of a pasted tag, for wp_kses(). */
	const TAG = array(
		'script' => array(
			'src'       => true,
			'data-site' => true,
		),
	);

	public static function hooks() {
		add_action( 'wp_head', array( __CLASS__, 'tell_google' ), 0 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 1 );
		add_filter( 'script_loader_tag', array( __CLASS__, 'tag' ), 10, 2 );
		add_shortcode( 'consentzo_choices', array( __CLASS__, 'choices' ) );
		add_shortcode( 'consentzo_notice', array( __CLASS__, 'notice' ) );
		add_shortcode( 'consentzo_rights', array( __CLASS__, 'rights' ) );
		// The WP Consent API: how WooCommerce, Site Kit and others ask what a visitor agreed to.
		add_filter( 'wp_consent_api_registered_' . plugin_basename( CONSENTZO_FILE ), '__return_true' );
		add_filter( 'wp_get_consent_type', array( __CLASS__, 'consent_type' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'tell_others' ), 100 );
		// Page speed plugins put scripts together or hold them back, and the banner has to run as it is.
		foreach ( array( 'rocket_delay_js_exclusions', 'rocket_exclude_defer_js', 'rocket_exclude_js', 'litespeed_optimize_js_excludes', 'litespeed_optm_js_defer_exc' ) as $f ) {
			add_filter( $f, array( __CLASS__, 'leave_alone' ) );
		}
	}

	/**
	 * The first Consentzo plugin (1.0) was the banner alone, and kept its settings in one option. This one takes its
	 * place in the same folder, so they are carried over once and the banner stays on.
	 */
	public static function carry_over() {
		$old = get_option( 'consentzo' );
		if ( ! is_array( $old ) ) {
			return;
		}
		$url  = Consentzo_Api::origin( isset( $old['origin'] ) ? $old['origin'] : '' );
		$key  = isset( $old['key'] ) ? (string) $old['key'] : '';
		$hold = ! isset( $old['hold'] ) || $old['hold'];
		if ( false === get_option( self::OPTION ) && $url && preg_match( '/^cz_[A-Za-z0-9_-]{6,60}$/', $key ) ) {
			update_option(
				self::OPTION,
				array(
					'url' => $url,
					'key' => $key,
					'on'  => true,
				),
				true
			);
		}
		if ( false === get_option( Consentzo_Blocker::OPTION ) ) {
			update_option(
				Consentzo_Blocker::OPTION,
				array(
					'on'       => (bool) $hold,
					// Held, Google's tags are told of each choice as well. Consent mode by itself was "don't hold, but tell".
					'google'   => ! $hold && ! empty( $old['google'] ) ? 'mode' : 'wait',
					'purposes' => array(),
					'more'     => array(),
				),
				true
			);
		}
		delete_option( 'consentzo' );
	}

	/** Reads what was pasted: Consentzo's whole tag. */
	public static function read_tag( $text ) {
		$text = (string) $text;
		if ( ! preg_match( '#src\s*=\s*["\'](https?://[^"\'\s<>]+)' . preg_quote( self::SCRIPT, '#' ) . '["\']#i', $text, $src ) || ! preg_match( '/data-site\s*=\s*["\'](cz_[A-Za-z0-9_-]{6,60})["\']/i', $text, $site ) ) {
			return null;
		}
		$origin = Consentzo_Api::origin( $src[1] );
		return $origin ? array(
			'url' => $origin,
			'key' => $site[1],
		) : null;
	}

	/** Asks Consentzo for this website's banner, as a visitor's browser would. */
	public static function check( array $b ) {
		$home   = wp_parse_url( home_url() );
		$origin = $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
		$r      = wp_remote_get(
			$b['url'] . '/api/consentzo/public/site/' . rawurlencode( $b['key'] ),
			array(
				'timeout'     => 10,
				'redirection' => 0,
				'user-agent'  => 'Consentzo-WordPress/' . CONSENTZO_VERSION,
				'headers'     => array( 'Origin' => $origin ),
			)
		);
		if ( is_wp_error( $r ) ) {
			/* translators: %s: the address */
			return sprintf( __( "Couldn't reach %s. The banner is on, but check the address.", 'consentzo' ), $b['url'] );
		}
		switch ( (int) wp_remote_retrieve_response_code( $r ) ) {
			case 200:
				return '';
			case 403:
				/* translators: %s: this website's address */
				return sprintf( __( "This tag is for another website. In Consentzo, use the tag of %s, or add this address to the website's allowed addresses.", 'consentzo' ), $origin );
			case 404:
				return __( "Consentzo doesn't know this website's key. Copy the tag again from the website's Banner page.", 'consentzo' );
			default:
				return __( "Consentzo couldn't be checked just now. The banner is on; check again in a few minutes.", 'consentzo' );
		}
	}

	/** The banner's settings, when it is on this website. */
	public static function on() {
		$b = get_option( self::OPTION );
		return is_array( $b ) && ! empty( $b['on'] ) && ! empty( $b['url'] ) && ! empty( $b['key'] ) ? $b : null;
	}

	/** Not while a page is being designed: the banner would cover the builder's own page. */
	public static function designing() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only to tell a builder's preview.
		return is_customize_preview() || isset( $_GET['elementor-preview'] ) || isset( $_GET['et_fb'] ) || isset( $_GET['fl_builder'] ) || ( isset( $_GET['bricks'] ) && 'run' === $_GET['bricks'] );
	}

	/** Google's consent mode with nothing held back: then there is no guard, and the banner tells Google itself. */
	private static function google_only() {
		return self::on() && ! self::designing() && ! Consentzo_Blocker::on() && 'mode' === Consentzo_Blocker::settings()['google'];
	}

	/** Refused until agreed to, before any of Google's tags. */
	public static function tell_google() {
		if ( self::google_only() ) {
			wp_print_inline_script_tag(
				"window.dataLayer=window.dataLayer||[];window.gtag=window.gtag||function(){dataLayer.push(arguments)};gtag('consent','default',{ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',analytics_storage:'denied',functionality_storage:'denied',personalization_storage:'denied',security_storage:'granted',wait_for_update:500});",
				array(
					'id'               => 'consentzo-google',
					'data-no-optimize' => '1',
					'data-no-defer'    => '1',
					'data-no-minify'   => '1',
					'data-cfasync'     => 'false',
				)
			);
		}
	}

	public static function enqueue() {
		$b = self::on();
		if ( $b && ! self::designing() ) {
			wp_enqueue_script(
				self::HANDLE,
				$b['url'] . self::SCRIPT,
				array(),
				null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- always the current one, from Consentzo.
				array(
					'strategy'  => 'async',
					'in_footer' => false,
				)
			);
		}
	}

	public static function tag( $tag, $handle ) {
		$b = self::on();
		if ( self::HANDLE !== $handle || ! $b ) {
			return $tag;
		}
		return str_replace( '<script ', '<script data-site="' . esc_attr( $b['key'] ) . '"' . ( self::google_only() ? ' data-google-consent="on"' : '' ) . ' data-no-optimize="1" data-no-defer="1" data-no-minify="1" data-cfasync="false" ', $tag );
	}

	/** Without a type, the WP Consent API takes everything as agreed to. */
	public static function consent_type( $type ) {
		return self::on() ? 'optin' : $type;
	}

	/** Passes each choice on in the WP Consent API's own words, where it is installed. */
	public static function tell_others() {
		if ( self::on() && function_exists( 'wp_has_consent' ) && wp_script_is( 'wp-consent-api', 'registered' ) ) {
			wp_add_inline_script(
				'wp-consent-api',
				'(function(){window.wp_consent_type="optin";document.dispatchEvent(new CustomEvent("wp_consent_type_defined"));' .
				'function tell(){var m=document.cookie.match(/(?:^|; )czc=([^;]*)/),d;try{d=m&&JSON.parse(decodeURIComponent(m[1])).d}catch(e){}if(!d||!window.wp_set_consent)return;' .
				'var s={functional:true,preferences:d.functional===true,statistics:d.analytics===true,"statistics-anonymous":d.analytics===true,marketing:d.marketing===true};' .
				'Object.keys(s).forEach(function(k){if(window.wp_has_consent(k)!==s[k])window.wp_set_consent(k,s[k]?"allow":"deny")})}' .
				'tell();window.addEventListener("consentzo:change",tell)})();'
			);
		}
	}

	public static function leave_alone( $list ) {
		$list   = is_array( $list ) ? $list : array();
		$list[] = self::SCRIPT;
		return $list;
	}

	/** [consentzo_choices] or [consentzo_choices text="…"]: a button that opens the visitor's choices again. */
	public static function choices( $atts ) {
		$atts = shortcode_atts( array( 'text' => __( 'Cookie settings', 'consentzo' ) ), $atts, 'consentzo_choices' );
		// A button, for keyboards and screen readers, that looks like the links beside it in a footer.
		return self::on() ? '<button type="button" class="consentzo-choices" style="background:none;border:0;padding:0;margin:0;font:inherit;color:inherit;text-decoration:underline;cursor:pointer" data-consentzo-open>' . esc_html( $atts['text'] ) . '</button>' : '';
	}

	/** A link to one of the website's pages in Consentzo, in this page's language where Consentzo has it. */
	private static function link( $path, $text ) {
		$b = self::on();
		return $b ? '<a href="' . esc_url( $b['url'] . '/privacy/' . rawurlencode( $b['key'] ) . $path . '?lang=' . substr( get_bloginfo( 'language' ), 0, 2 ) ) . '" target="_blank" rel="noopener">' . esc_html( $text ) . '</a>' : '';
	}

	public static function notice( $atts ) {
		$atts = shortcode_atts( array( 'text' => __( 'Privacy notice', 'consentzo' ) ), $atts, 'consentzo_notice' );
		return self::link( '/notice', $atts['text'] );
	}

	public static function rights( $atts ) {
		$atts = shortcode_atts( array( 'text' => __( 'Your data rights', 'consentzo' ) ), $atts, 'consentzo_rights' );
		return self::link( '', $atts['text'] );
	}
}
