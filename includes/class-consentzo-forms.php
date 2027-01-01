<?php
/**
 * The website's forms: which send leads, which field is which, and an enquiry turned into a lead.
 *
 * @package Consentzo
 */

defined( 'ABSPATH' ) || exit;

final class Consentzo_Forms {

	const OPTION = 'consentzo_forms';
	const SEEN   = 'consentzo_seen_forms';

	/** The longest each of Deskzo's fields takes; a longer answer goes into the message whole. */
	const LONGEST = array(
		'name'             => 120,
		'email'            => 200,
		'phone'            => 20,
		'company'          => 160,
		'designation'      => 80,
		'city'             => 80,
		'state'            => 80,
		'pincode'          => 12,
		'country'          => 60,
		'product_interest' => 200,
	);

	private static $sources = array();
	private static $told    = array();

	public static function hooks() {
		foreach ( Consentzo_Sources::all() as $key => $s ) {
			self::$sources[ $key ] = $s;
			if ( isset( $s['listen'] ) ) {
				call_user_func( $s['listen'] );
			}
		}
	}

	/** The form plugins this knows, and whether each is on this website. */
	public static function sources() {
		return self::$sources;
	}

	/** Every form found, by "source:id": name, fields, and what the plugin's own list says of it. */
	public static function all() {
		$out = array();
		foreach ( self::$sources as $key => $s ) {
			if ( isset( $s['forms'] ) && call_user_func( $s['here'] ) ) {
				foreach ( call_user_func( $s['forms'] ) as $id => $f ) {
					$out[ $key . ':' . $id ] = $f + array(
						'source' => $key,
						'id'     => (string) $id,
						'label'  => $s['label'],
						'edit'   => '',
						'fields' => array(),
					);
				}
			}
		}
		// Forms that can't be listed until somebody uses one.
		foreach ( (array) get_option( self::SEEN, array() ) as $k => $f ) {
			$key = strtok( $k, ':' );
			if ( ! isset( $out[ $k ] ) && isset( self::$sources[ $key ] ) && call_user_func( self::$sources[ $key ]['here'] ) ) {
				$out[ $k ] = $f + array(
					'source' => $key,
					'id'     => substr( $k, strlen( $key ) + 1 ),
					'label'  => self::$sources[ $key ]['label'],
					'edit'   => '',
				);
			}
		}
		return $out;
	}

	public static function get( $k ) {
		$all = self::all();
		return isset( $all[ $k ] ) ? $all[ $k ] : null;
	}

	/** A form's settings: on, map (field => target), when (a field that must be filled), title, fixed (target => value), first (when it was first switched on) and past (enquiries up to then were sent as past ones). */
	public static function settings( $k ) {
		$saved = get_option( self::OPTION, array() );
		return ( isset( $saved[ $k ] ) && is_array( $saved[ $k ] ) ? $saved[ $k ] : array() ) + array(
			'on'    => false,
			'map'   => array(),
			'when'  => '',
			'title' => '',
			'fixed' => array(),
			'first' => 0,
			'past'  => 0,
		);
	}

	public static function save( $k, array $settings ) {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		if ( $settings['on'] && empty( $settings['first'] ) ) {
			$settings['first'] = time();
		}
		$saved[ $k ] = $settings;
		update_option( self::OPTION, $saved, false );
	}

	/** What a field can be, grouped for the list: target => label. */
	public static function targets() {
		$c    = get_option( Consentzo_Api::OPTION );
		$own  = is_array( $c ) && ! empty( $c['fields'] ) ? $c['fields'] : array();
		$list = array(
			__( 'Person', 'consentzo' )  => array(
				'name'        => __( 'Name', 'consentzo' ),
				'first'       => __( 'First name', 'consentzo' ),
				'last'        => __( 'Last name', 'consentzo' ),
				'email'       => __( 'Email', 'consentzo' ),
				'phone'       => __( 'Phone', 'consentzo' ),
				'designation' => __( 'Designation', 'consentzo' ),
			),
			__( 'Company', 'consentzo' ) => array(
				'company' => __( 'Company', 'consentzo' ),
				'city'    => __( 'City', 'consentzo' ),
				'state'   => __( 'State', 'consentzo' ),
				'pincode' => __( 'PIN code', 'consentzo' ),
				'country' => __( 'Country', 'consentzo' ),
			),
			__( 'Enquiry', 'consentzo' ) => array(
				'product_interest' => __( 'Product interest', 'consentzo' ),
				'budget'           => __( 'Budget', 'consentzo' ),
				'message'          => __( 'Message', 'consentzo' ),
			),
		);
		$names = array(
			'custom_fields'  => __( 'Your own lead fields', 'consentzo' ),
			'company_fields' => __( 'Your own company fields (new companies)', 'consentzo' ),
			'contact_fields' => __( 'Your own contact fields (new contacts)', 'consentzo' ),
		);
		foreach ( $names as $group => $label ) {
			if ( ! empty( $own[ $group ] ) ) {
				foreach ( $own[ $group ] as $key => $name ) {
					$list[ $label ][ $group . '.' . $key ] = $name;
				}
			}
		}
		$list[ __( 'Other', 'consentzo' ) ] = array(
			'note' => __( 'Add to the message', 'consentzo' ),
			'skip' => __( "Don't send", 'consentzo' ),
		);
		return $list;
	}

	private static function words( $s ) {
		return trim( preg_replace( '/[\s_\-*:]+/u', ' ', mb_strtolower( wp_strip_all_tags( (string) $s ) ) ) );
	}

	/**
	 * What a field most likely is: by its type, then its own name, then its label. The same rules Deskzo uses for an
	 * Elementor form (src/lib/lead-capture/elementor.ts), and three of the plugin's own.
	 */
	public static function guess( array $f ) {
		$type = isset( $f['type'] ) ? $f['type'] : '';
		if ( 'email' === $type ) {
			return 'email';
		}
		if ( in_array( $type, array( 'tel', 'phone' ), true ) ) {
			return 'phone';
		}
		if ( in_array( $type, array( 'consent', 'file', 'password' ), true ) ) {
			return 'consent' === $type ? 'note' : 'skip';
		}
		$rules = array(
			'email'            => '/e ?mail/',
			'phone'            => '/phone|mobile|whatsapp|contact (no|number)|^(your )?tel/',
			'first'            => '/^(your )?first( ?name)?$|^fname$/',
			'last'             => '/^(your )?(last( ?name)?|surname|lname)$/',
			'company'          => '/company|organi[sz]ation|business name|firm/',
			'designation'      => '/designation|job ?title|position/',
			'name'             => '/^(your |full |contact )?names?$|^(your )?full name$/',
			'pincode'          => '/pin ?code|\bzip\b|postal/',
			'city'             => '/^(your )?city|town/',
			'state'            => '/^(your )?state/',
			'country'          => '/^(your )?country/',
			'budget'           => '/^(your )?budget/',
			'product_interest' => '/^(your )?subject$|^(product|service)s?$|service needed|(product|service)s? (of interest|interest|required|needed)|interested in/',
			'message'          => '/message|comment|enquiry|inquiry|requirement|query|details|description|how can we help/',
		);
		foreach ( array( $f['id'], isset( $f['label'] ) ? $f['label'] : '' ) as $text ) {
			$text = self::words( $text );
			foreach ( $rules as $target => $rule ) {
				if ( '' !== $text && preg_match( $rule, $text ) ) {
					return $target;
				}
			}
		}
		return 'textarea' === $type ? 'message' : 'note';
	}

	/** The guesses for a form's fields. A single answer is given once: the next field like it goes into the message. */
	public static function guesses( array $fields ) {
		$out  = array();
		$used = array();
		foreach ( $fields as $f ) {
			$t = self::guess( $f );
			if ( isset( $used[ $t ] ) && ! in_array( $t, array( 'note', 'skip' ), true ) ) {
				$t = 'note';
			}
			$used[ $t ]                 = true;
			$out[ (string) $f['id'] ] = $t;
		}
		return $out;
	}

	private static function flat( $v ) {
		if ( is_array( $v ) ) {
			return implode( ', ', array_filter( array_map( array( __CLASS__, 'flat' ), $v ), 'strlen' ) );
		}
		return is_scalar( $v ) ? trim( str_replace( "\r", '', sanitize_textarea_field( (string) $v ) ) ) : '';
	}

	/**
	 * A form was sent on the website, and its own checks passed. Called by each source.
	 *
	 * @param string $source    The form plugin.
	 * @param string $form_id   Its form.
	 * @param string $form_name What people call it.
	 * @param array  $fields    Each field: id, label, type and value.
	 * @param string $entry     The form plugin's number for this enquiry, when it keeps them.
	 * @param string $page      The page it was sent from, when the form plugin knows.
	 * @param array  $from      Where the visitor came from, as Consentzo_Source::of_visitor() gave it when they were here:
	 *                          this request isn't theirs. Left out, it is.
	 */
	public static function submitted( $source, $form_id, $form_name, array $fields, $entry = '', $page = '', $from = null ) {
		$k     = $source . ':' . $form_id;
		$clean = self::clean( $fields );
		self::learn( $k, $source, $form_name, $clean );
		$settings = self::settings( $k );
		if ( ! $settings['on'] || ! get_option( Consentzo_Api::OPTION ) ) {
			return;
		}
		if ( ! self::wanted( $settings, $clean ) ) {
			return;
		}
		// Some form plugins tell twice of one enquiry in the same request.
		$print = md5( $k . '|' . $entry . '|' . wp_json_encode( $clean ) );
		if ( isset( self::$told[ $print ] ) ) {
			return;
		}
		self::$told[ $print ] = true;

		$page                 = $page ? $page : self::page();
		list( $tags, $lines ) = $from ? $from : Consentzo_Source::of_visitor();
		$payload              = self::payload( $clean, $settings, $form_name, $page, $lines, ! $from );
		// One visit's campaign or the other's, never some of each.
		if ( ! array_intersect_key( $payload, array_flip( array( 'utm_source', 'utm_medium', 'utm_campaign' ) ) ) ) {
			$payload += $tags;
		}
		$payload['external_id'] = self::external_id( $k, $entry, $clean );
		self::put( $source, $form_id, $form_name, $payload );
	}

	/** An enquiry its form plugin kept from before: sent in its turn, with its own date in the message. */
	public static function past( $source, $form_id, $form_name, array $fields, $entry, $when, $page = '' ) {
		$k        = $source . ':' . $form_id;
		$settings = self::settings( $k );
		$clean    = self::clean( $fields );
		/* translators: %s: a date */
		$payload = self::payload( $clean, $settings, $form_name, $page, array( sprintf( __( 'Sent on the website on %s', 'consentzo' ), wp_date( 'j M Y, H:i', $when ) ) ), false );
		$payload['external_id'] = self::external_id( $k, $entry, $clean );
		return self::put( $source, $form_id, $form_name, $payload, true );
	}

	/** Whether the form's rule lets an enquiry through. */
	public static function wanted( array $settings, array $clean ) {
		return '' === $settings['when'] || self::said_yes( $clean, $settings['when'] );
	}

	private static function put( $source, $form_id, $form_name, array $payload, $past = false ) {
		if ( empty( $payload['email'] ) && empty( $payload['phone'] ) ) {
			return $past ? false : Consentzo_Store::add( $source, $form_id, $form_name, $payload, 'refused', __( 'No email or phone number in it. Deskzo needs one of them.', 'consentzo' ) );
		}
		return Consentzo_Store::add( $source, $form_id, $form_name, $payload, 'waiting', '', $past );
	}

	public static function clean( array $fields ) {
		$clean = array();
		foreach ( $fields as $f ) {
			if ( isset( $f['id'] ) && '' !== (string) $f['id'] ) {
				$type  = isset( $f['type'] ) ? (string) $f['type'] : '';
				$value = self::flat( isset( $f['value'] ) ? $f['value'] : '' );
				// A box to agree with: ticked or not, whatever the form plugin writes for it.
				$words = array();
				if ( 'consent' === $type ) {
					// Some give the words that were agreed to as the answer.
					$words = mb_strlen( $value ) > 9 ? array( 'wording' => mb_substr( str_replace( "\n", ' ', $value ), 0, 500 ) ) : array();
					$value = self::yes( $value ) ? __( 'Yes', 'consentzo' ) : '';
				}
				$clean[] = $words + array(
					'id'    => (string) $f['id'],
					'label' => isset( $f['label'] ) && '' !== trim( (string) $f['label'] ) ? wp_strip_all_tags( (string) $f['label'] ) : (string) $f['id'],
					'type'  => $type,
					'value' => $value,
				);
			}
		}
		return $clean;
	}

	/**
	 * The id Deskzo knows this enquiry by, so sending it again never makes a second lead.
	 *
	 * The website's part comes from its address, so it is the same after installing again, and is kept when the address
	 * changes. Who wrote is in it too: a staging copy gives its next enquiry the number the live website gives its own,
	 * and Deskzo would take the second for the first.
	 */
	public static function external_id( $k, $entry, array $clean ) {
		$site = get_option( 'consentzo_site' );
		if ( ! $site ) {
			$site = substr( md5( preg_replace( '#^https?://(www\.)?#i', '', untrailingslashit( home_url() ) ) ), 0, 10 );
			update_option( 'consentzo_site', $site, false );
		}
		if ( '' === (string) $entry || '0' === (string) $entry ) {
			return 'wp-' . $site . '-' . wp_generate_uuid4();
		}
		$who = '';
		foreach ( $clean as $f ) {
			if ( is_email( $f['value'] ) ) {
				$who = strtolower( $f['value'] );
				break;
			}
			$who = '' === $who && preg_match( '/^\+?[\d\s().-]{7,}$/', $f['value'] ) ? preg_replace( '/\D/', '', $f['value'] ) : $who;
		}
		return 'wp-' . $site . '-' . substr( md5( $k ), 0, 8 ) . '-' . $entry . '-' . substr( md5( $who ), 0, 6 );
	}

	private static function yes( $v ) {
		return ! in_array( mb_strtolower( trim( (string) $v ) ), array( '', '0', 'no', 'off', 'false', 'unchecked' ), true );
	}

	/** Whether the field a form waits for was ticked or filled in. */
	private static function said_yes( array $fields, $id ) {
		foreach ( $fields as $f ) {
			if ( $f['id'] === (string) $id ) {
				return self::yes( $f['value'] );
			}
		}
		return false;
	}

	/** Remembers a form its plugin can't list: its name and its fields, never what anybody wrote. */
	private static function learn( $k, $source, $form_name, array $fields ) {
		$s = isset( self::$sources[ $source ] ) ? self::$sources[ $source ] : array();
		if ( empty( $s['learns'] ) ) {
			return;
		}
		$seen = get_option( self::SEEN, array() );
		$seen = is_array( $seen ) ? $seen : array();
		$now  = array(
			'name'   => mb_substr( wp_strip_all_tags( (string) $form_name ), 0, 200 ),
			'fields' => array(),
		);
		foreach ( $fields as $f ) {
			unset( $f['value'], $f['wording'] );
			$now['fields'][] = $f;
		}
		if ( ( isset( $seen[ $k ] ) && $seen[ $k ] === $now ) || ( ! isset( $seen[ $k ] ) && count( $seen ) >= 200 ) ) {
			return;
		}
		$seen[ $k ] = $now;
		update_option( self::SEEN, $seen, false );
	}

	/**
	 * An enquiry's fields as the lead Deskzo is sent. Whatever has no place of its own goes into the message, and under it
	 * the lines given: where the visitor came from, or an old enquiry's date.
	 *
	 * @param bool $live From the visitor's own request, which also says what they agreed to.
	 */
	public static function payload( array $fields, array $settings, $form_name, $page = '', array $lines = array(), $live = true ) {
		$map   = $settings['map'] + self::guesses( $fields );
		$got   = array();
		$rest  = array();
		$own   = array();
		$boxes = array();
		foreach ( $fields as $f ) {
			$to = isset( $map[ $f['id'] ] ) ? $map[ $f['id'] ] : 'note';
			$v  = $f['value'];
			// A box to agree with is written down in its own words, ticked or not.
			if ( $live && 'consent' === $f['type'] && 'note' === $to ) {
				$boxes[] = $f;
				continue;
			}
			if ( '' === $v || 'skip' === $to ) {
				continue;
			}
			if ( preg_match( '/^(custom_fields|company_fields|contact_fields)\.(.+)$/', $to, $m ) ) {
				$own[ $m[1] ][ $m[2] ] = $v;
				continue;
			}
			if ( 'message' === $to ) {
				$got['message'] = isset( $got['message'] ) ? $got['message'] . "\n" . $v : $v;
				continue;
			}
			$fits = in_array( $to, array( 'first', 'last', 'budget' ), true ) || isset( self::LONGEST[ $to ] ) ? ! isset( $got[ $to ] ) : false;
			if ( $fits && 'email' === $to ) {
				$fits = (bool) is_email( $v );
			} elseif ( $fits && 'budget' === $to ) {
				$v    = preg_replace( '/^(rs\.?|inr|₹)|[,\s]|\/-$/iu', '', $v );
				$fits = is_numeric( $v ) && $v >= 0 && $v <= 1000000000;
			} elseif ( $fits && isset( self::LONGEST[ $to ] ) ) {
				$fits = mb_strlen( $v ) <= self::LONGEST[ $to ];
			}
			if ( $fits ) {
				$got[ $to ] = 'budget' === $to ? $v + 0 : $v;
			} else {
				$rest[] = $f['label'] . ( preg_match( '/[?:]$/', $f['label'] ) ? ' ' : ': ' ) . $f['value'];
			}
		}

		// What the website always sends with this form, where the visitor gave nothing.
		foreach ( $settings['fixed'] as $to => $v ) {
			if ( preg_match( '/^(custom_fields|company_fields|contact_fields)\.(.+)$/', $to, $m ) ) {
				$own          += array( $m[1] => array() );
				$own[ $m[1] ] += array( $m[2] => $v );
			} else {
				$got += array( $to => $v );
			}
		}

		$both = trim( ( isset( $got['first'] ) ? $got['first'] : '' ) . ' ' . ( isset( $got['last'] ) ? $got['last'] : '' ) );
		$name = isset( $got['name'] ) ? $got['name'] : $both;
		// "Name" beside "Last" is a first name.
		if ( isset( $got['name'], $got['last'] ) && ! isset( $got['first'] ) ) {
			$name .= ' ' . $got['last'];
		}
		foreach ( array( 'email', 'phone' ) as $k ) {
			$name = '' === $name && isset( $got[ $k ] ) ? $got[ $k ] : $name;
		}
		unset( $got['first'], $got['last'] );
		$got['name']   = mb_substr( '' === $name ? __( 'Website enquiry', 'consentzo' ) : $name, 0, 120 );
		$got['source'] = 'website';

		if ( 'form' === $settings['title'] ) {
			$got['product_interest'] = mb_substr( $form_name, 0, 200 );
		} elseif ( '' !== $settings['title'] ) {
			foreach ( $fields as $f ) {
				if ( $f['id'] === $settings['title'] && '' !== $f['value'] ) {
					$got['product_interest'] = mb_substr( str_replace( "\n", ' ', $f['value'] ), 0, 200 );
				}
			}
		}
		$message = implode( "\n", array_filter( array_merge( array( isset( $got['message'] ) ? $got['message'] : '' ), $rest ), 'strlen' ) );
		$lines   = $live ? array_merge( Consentzo_Source::consent( $boxes, $page ), $lines ) : $lines;
		if ( $lines ) {
			$lines   = implode( "\n", $lines );
			$message = trim( mb_substr( $message, 0, max( 0, 4998 - mb_strlen( $lines ) ) ) . "\n\n" . $lines );
		}
		unset( $got['message'] );
		if ( '' !== $message ) {
			$got['message'] = mb_substr( $message, 0, 5000 );
		}

		if ( preg_match( '#^https?://#i', (string) $page ) && filter_var( $page, FILTER_VALIDATE_URL ) ) {
			$query = array();
			wp_parse_str( (string) wp_parse_url( $page, PHP_URL_QUERY ), $query );
			foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign' ) as $u ) {
				if ( ! empty( $query[ $u ] ) && is_string( $query[ $u ] ) ) {
					$got[ $u ] = mb_substr( sanitize_text_field( $query[ $u ] ), 0, 100 );
				}
			}
			$page            = esc_url_raw( $page );
			$got['page_url'] = strlen( $page ) <= 500 ? $page : strtok( $page, '?' );
			if ( strlen( $got['page_url'] ) > 500 ) {
				unset( $got['page_url'] );
			}
		}
		// Deskzo's chat bubble fills in an input of this name, where the visitor agreed to being remembered.
		$visitor = $live && isset( $_POST['visitor_id'] ) && is_string( $_POST['visitor_id'] ) ? sanitize_text_field( wp_unslash( $_POST['visitor_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the form plugin has already checked its own.
		if ( preg_match( '/^[A-Za-z0-9_-]{8,64}$/', $visitor ) ) {
			$got['visitor_id'] = $visitor;
		}
		return $got + $own;
	}

	/**
	 * The page a form was sent from: what the browser says, then what WordPress wrote in the form. Not the other way
	 * round: on a cached page, the form still has the address, and the campaign, of whoever opened it first.
	 */
	private static function page() {
		$home = home_url();
		$from = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		if ( 0 === strpos( $from, $home ) && untrailingslashit( $from ) !== $home ) {
			return $from;
		}
		$path = isset( $_REQUEST['_wp_http_referer'] ) && is_string( $_REQUEST['_wp_http_referer'] ) ? esc_url_raw( wp_unslash( $_REQUEST['_wp_http_referer'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the form plugin has checked its own; this only says which page it was.
		if ( preg_match( '#^/(?!/)#', $path ) ) {
			$h = wp_parse_url( $home );
			return esc_url_raw( $h['scheme'] . '://' . $h['host'] . ( isset( $h['port'] ) ? ':' . $h['port'] : '' ) . strtok( $path, '?' ) );
		}
		return $from;
	}

	/**
	 * A payload with the fields Deskzo couldn't use moved into the message, or null when there is nothing to move: it
	 * needs a name, and an email or a phone.
	 */
	public static function set_aside( array $p, array $wrong ) {
		$moved = false;
		foreach ( $wrong as $k ) {
			if ( ! isset( $p[ $k ] ) || in_array( $k, array( 'name', 'message', 'source', 'external_id' ), true ) || ! is_scalar( $p[ $k ] ) ) {
				continue;
			}
			$v = $p[ $k ];
			unset( $p[ $k ] );
			if ( empty( $p['email'] ) && empty( $p['phone'] ) ) {
				return null;
			}
			$p['message'] = mb_substr( trim( ( isset( $p['message'] ) ? $p['message'] : '' ) . "\n" . ucfirst( str_replace( '_', ' ', $k ) ) . ': ' . $v ), 0, 5000 );
			$moved        = true;
		}
		return $moved ? $p : null;
	}
}
