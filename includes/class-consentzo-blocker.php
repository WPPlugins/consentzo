<?php
/**
 * Holding trackers back until the visitor agrees.
 *
 * @package Consentzo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Two layers, both the same for every visitor, so a page cache can keep the page:
 *
 *   1. the page, as it leaves WordPress: a script, pixel or embed of a tracker is written so the browser doesn't start
 *      it (hold_back);
 *   2. a guard at the top of the page (assets/guard.js): what other scripts add afterwards, as Tag Manager and pixel
 *      plugins do, waits too.
 *
 * The guard then starts each one when its purpose is agreed to. The list of trackers is the scanner's own (services.php).
 */
final class Consentzo_Blocker {

	const OPTION = 'consentzo_blocker';
	const FOUND  = 'consentzo_found';
	const GOOGLE = array( 'google-analytics', 'google-tag-manager', 'google-ads' );

	private static $services = null;
	private static $rules    = null;
	private static $seen     = array();

	public static function hooks() {
		// The last thing before the template: other plugins that rewrite the page started sooner, so they get ours.
		add_filter( 'template_include', array( __CLASS__, 'start' ), PHP_INT_MAX );
	}

	/** on; google ("wait" or "mode"); purposes (service => purpose or "off"); more (address => purpose). */
	public static function settings() {
		$o = get_option( self::OPTION );
		return ( is_array( $o ) ? $o : array() ) + array(
			'on'       => true,
			'google'   => 'wait',
			'purposes' => array(),
			'more'     => array(),
		);
	}

	public static function services() {
		if ( null === self::$services ) {
			self::$services = require __DIR__ . '/services.php';
		}
		return self::$services;
	}

	/** What each service waits for on this website: a purpose, or "off" to let it run. */
	public static function purposes() {
		$s   = self::settings();
		$out = array();
		foreach ( self::services() as $id => $service ) {
			$out[ $id ] = isset( $s['purposes'][ $id ] ) ? $s['purposes'][ $id ] : $service['purpose'];
			// Consent mode: Google's own tags load at once and are told what was agreed to.
			if ( 'mode' === $s['google'] && in_array( $id, self::GOOGLE, true ) ) {
				$out[ $id ] = 'off';
			}
		}
		return $out;
	}

	/** Every address held back, as [address, purpose, service]. The website's own come first. */
	private static function rules() {
		if ( null !== self::$rules ) {
			return self::$rules;
		}
		$s     = self::settings();
		$rules = array();
		foreach ( $s['more'] as $host => $purpose ) {
			$rules[] = array( $host, $purpose, '' );
		}
		$purposes = self::purposes();
		$known    = array();
		$whose    = array();
		foreach ( self::services() as $id => $service ) {
			foreach ( $service['hosts'] as $host ) {
				if ( 'off' !== $purposes[ $id ] && ! isset( $known[ $host ] ) ) {
					$known[ $host ] = $purposes[ $id ];
					$whose[ $host ] = $id;
				}
			}
		}
		/**
		 * Filters what is held for consent, for developers: "host" or "host/path" => functional, analytics or marketing.
		 * Take an address out to let it run.
		 *
		 * @param array $known The trackers Consentzo knows, as this website has set them.
		 */
		foreach ( (array) apply_filters( 'consentzo_trackers', $known ) as $host => $purpose ) {
			if ( in_array( $purpose, array( 'functional', 'analytics', 'marketing' ), true ) ) {
				$rules[] = array( preg_replace( '/^www\./', '', strtolower( (string) $host ) ), $purpose, isset( $whose[ $host ] ) ? $whose[ $host ] : '' );
			}
		}
		self::$rules = $rules;
		return $rules;
	}

	/** Whether an address is a rule's: the same host or one under it, and the path when the rule has one. */
	private static function matches( $url, $rule ) {
		$p = wp_parse_url( 0 === strpos( $url, '//' ) ? 'https:' . $url : $url );
		if ( empty( $p['host'] ) ) {
			return false;
		}
		$host = preg_replace( '/^www\./', '', strtolower( $p['host'] ) );
		$cut  = strpos( $rule, '/' );
		$want = false === $cut ? $rule : substr( $rule, 0, $cut );
		$path = false === $cut ? '' : substr( $rule, $cut );
		if ( $host !== $want && substr( $host, -strlen( $want ) - 1 ) !== '.' . $want ) {
			return false;
		}
		return '' === $path || 0 === strpos( isset( $p['path'] ) ? $p['path'] : '/', $path );
	}

	private static function rule_for( $url ) {
		foreach ( self::rules() as $r ) {
			if ( self::matches( $url, $r[0] ) ) {
				return $r;
			}
		}
		return null;
	}

	/** Code written in the page waits for what its service's addresses wait for. */
	private static function rule_in( $code ) {
		$services = self::services();
		$done     = array();
		foreach ( self::rules() as $r ) {
			if ( '' === $r[2] || isset( $done[ $r[2] ] ) ) {
				continue;
			}
			$done[ $r[2] ] = true;
			foreach ( $services[ $r[2] ]['inline'] as $pattern ) {
				if ( preg_match( $pattern, $code ) ) {
					return array( '', $r[1], $r[2] );
				}
			}
		}
		foreach ( self::settings()['more'] as $host => $purpose ) {
			if ( false !== strpos( $code, $host ) ) {
				return array( $host, $purpose, '' );
			}
		}
		return null;
	}

	public static function on() {
		return (bool) Consentzo_Banner::on() && self::settings()['on'];
	}

	public static function start( $template ) {
		if ( self::on() && ! Consentzo_Banner::designing() && ! is_feed() && ! is_robots() && ! is_embed() ) {
			ob_start( array( __CLASS__, 'page' ) );
		}
		return $template;
	}

	/** The finished page. Anything unexpected and it goes out as it was. */
	public static function page( $html ) {
		if ( ! is_string( $html ) || ! preg_match( '/<head\b[^>]*>/i', substr( $html, 0, 20000 ), $head, PREG_OFFSET_CAPTURE ) ) {
			return $html;
		}
		$at    = $head[0][1] + strlen( $head[0][0] );
		$start = self::hold_back( substr( $html, 0, $at ) );
		$rest  = self::hold_back( substr( $html, $at ) );
		self::remember();
		return $start . self::guard() . $rest;
	}

	/** Writes every tracker in some HTML so that it waits. */
	public static function hold_back( $html ) {
		$out = '';
		$at  = 0;
		// One tag at a time, with quoted attributes read whole; a script then runs to its closing tag.
		while ( preg_match( '/<(script|iframe|img|link)\b(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>/i', $html, $m, PREG_OFFSET_CAPTURE, $at ) ) {
			$tag   = $m[0][0];
			$from  = $m[0][1];
			$kind  = strtolower( $m[1][0] );
			$after = $from + strlen( $tag );
			$out  .= substr( $html, $at, $from - $at );
			$at    = $after;
			if ( 'script' === $kind ) {
				$end  = stripos( $html, '</script', $after );
				$end  = false === $end ? strlen( $html ) : $end;
				$code = substr( $html, $after, $end - $after );
				$out .= self::script( $tag, $code ) . $code;
				$at   = $end;
			} elseif ( 'link' === $kind ) {
				// Fetched ahead of a script that is now waiting. Stylesheets stay.
				$href = self::attribute( $tag, 'href' );
				$out .= $href && preg_match( '/\b(preload|modulepreload|prefetch|preconnect|dns-prefetch)\b/i', (string) self::attribute( $tag, 'rel' ) ) && self::rule_for( $href ) ? '' : $tag;
			} else {
				$out .= self::embed( $tag, $kind );
			}
		}
		return $out . substr( $html, $at );
	}

	private static function attribute( $tag, $name ) {
		return preg_match( '/\s' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>"\']+))/i', $tag, $m ) ? html_entity_decode( end( $m ), ENT_QUOTES ) : null;
	}

	private static function script( $tag, $code ) {
		$type = self::attribute( $tag, 'type' );
		// Data, templates, and what is already held back.
		if ( $type && ! preg_match( '#^(module|(text|application)/(x-)?(java|ecma)script)$#i', trim( $type ) ) ) {
			return $tag;
		}
		$src = self::attribute( $tag, 'src' );
		if ( false !== strpos( $tag . $code, Consentzo_Banner::SCRIPT ) ) {
			return $tag;
		}
		$rule = $src ? self::rule_for( $src ) : ( '' !== trim( $code ) ? self::rule_in( $code ) : null );
		if ( ! $rule ) {
			return $tag;
		}
		self::$seen[ $rule[2] ] = true;

		$tag = preg_replace( '/\stype\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $tag );
		return substr( $tag, 0, 7 ) . ' type="text/plain" data-consentzo-wait="' . esc_attr( $rule[1] ) . '"' . ( $type ? ' data-type="' . esc_attr( $type ) . '"' : '' ) . substr( $tag, 7 );
	}

	/** A pixel or an embedded page: its address is set aside, and an embed says why it is empty. */
	private static function embed( $tag, $kind ) {
		$src  = self::attribute( $tag, 'src' );
		$rule = $src ? self::rule_for( $src ) : null;
		if ( ! $rule ) {
			return $tag;
		}
		self::$seen[ $rule[2] ] = true;
		$tag = preg_replace( '/\s(src|srcset|srcdoc)(\s*=)/i', ' data-consentzo-$1$2', $tag );
		$add = ' data-consentzo-wait="' . esc_attr( $rule[1] ) . '"';
		if ( 'iframe' === $kind && ! preg_match( '/\s(?:height|width)\s*=\s*["\']?[01]["\'\s>]|display\s*:\s*none|visibility\s*:\s*hidden/i', $tag ) ) {
			$add .= ' srcdoc="' . esc_attr( self::placeholder( $rule[2] ) ) . '"';
		}
		return substr( $tag, 0, 1 + strlen( $kind ) ) . $add . substr( $tag, 1 + strlen( $kind ) );
	}

	private static function embed_name( $id ) {
		return preg_replace( '/ embed$/', '', self::services()[ $id ]['name'] );
	}

	/** What stands in an embed's place. The guard makes its two buttons work, and writes the name where it isn't known yet (null). */
	private static function placeholder( $id ) {
		$name = null === $id ? '{name}' : ( isset( self::services()[ $id ] ) ? self::embed_name( $id ) : __( 'another website', 'consentzo' ) );
		return '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"' . ( is_rtl() ? ' dir="rtl"' : '' ) . '><style>html,body{height:100%;margin:0}body{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:10px;padding:12px;box-sizing:border-box;background:#f3f4f6;color:#1f2937;font:15px/1.45 system-ui,sans-serif;text-align:center}p{margin:0;max-width:34em}button{font:inherit;border-radius:6px;padding:8px 16px;cursor:pointer}.a{background:#0f766e;color:#fff;border:1px solid #0f766e}.b{background:none;border:0;color:#374151;text-decoration:underline}</style><p>' .
			/* translators: %s: YouTube, Google Maps and so on */
			esc_html( sprintf( __( 'This is from %s, which may set cookies and see that you were here.', 'consentzo' ), $name ) ) . '</p><button type="button" class="a" data-load>' . esc_html__( 'Show it', 'consentzo' ) . '</button><button type="button" class="b" data-choices>' . esc_html__( 'Cookie choices', 'consentzo' ) . '</button></html>';
	}

	/** The guard, with this website's list, ahead of every other script. */
	private static function guard() {
		$rules = array();
		foreach ( self::rules() as $r ) {
			$rules[] = array( $r[0], $r[1], esc_html( isset( self::services()[ $r[2] ] ) ? self::embed_name( $r[2] ) : $r[0] ) );
		}
		$purposes = self::purposes();
		$cookies  = array();
		foreach ( self::services() as $id => $service ) {
			$purpose = isset( self::settings()['purposes'][ $id ] ) ? self::settings()['purposes'][ $id ] : $service['purpose'];
			if ( 'off' !== $purpose && $service['cookies'] ) {
				$cookies[ $purpose ][] = implode( '|', $service['cookies'] );
			}
		}
		$config = array(
			'rules'   => $rules,
			'cookies' => array_map( static function ( $c ) {
				return implode( '|', $c );
			}, $cookies ),
			'google'  => self::settings()['google'],
			'embed'   => self::placeholder( null ),
		);
		$js     = (string) file_get_contents( dirname( CONSENTZO_FILE ) . '/assets/guard.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- this plugin's own file.
		return "\n" . wp_get_inline_script_tag(
			str_replace( '__CONSENTZO__', wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ), $js ),
			array(
				'id'               => 'consentzo-guard',
				'data-no-optimize' => '1',
				'data-no-defer'    => '1',
				'data-no-minify'   => '1',
				'data-cfasync'     => 'false',
			)
		);
	}

	/** Notes the first page each service was seen on, for the settings screen. */
	private static function remember() {
		$found = get_option( self::FOUND, array() );
		$found = is_array( $found ) ? $found : array();
		$new   = array_diff_key( self::$seen, $found, array( '' => true ) );
		if ( $new ) {
			$path = isset( $_SERVER['REQUEST_URI'] ) ? strtok( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), '?' ) : '/';
			foreach ( $new as $id => $yes ) {
				$found[ $id ] = mb_substr( $path, 0, 200 );
			}
			update_option( self::FOUND, $found, false );
		}
	}
}
