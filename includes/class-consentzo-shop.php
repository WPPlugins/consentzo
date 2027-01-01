<?php
/**
 * WooCommerce: consent boxes at checkout, each choice in Consentzo's record, and orders sent to Deskzo.
 *
 * @package Consentzo
 */

defined( 'ABSPATH' ) || exit;

/**
 * The boxes are the purposes made in Consentzo › Consents, in their own words, never ticked beforehand and never needed to
 * buy. What a customer ticks is recorded with the version of the words they saw. A box left alone records nothing: it
 * isn't a "no", and must not end a consent they gave somewhere else. A box ticked and then unticked before the order
 * goes through is a no.
 *
 * Orders go the way enquiries do (Consentzo_Forms), as two entries under Consentzo › Forms, off until switched on.
 */
final class Consentzo_Shop {

	const OPTION   = 'consentzo_shop';
	const SOURCE   = 'woocommerce';
	const CONSENT  = 'checkout-consent';
	const UNPAID   = 'consentzo_order_unpaid';
	const SAID     = '_consentzo_said';
	const FROM     = '_consentzo_from';
	const PURPOSES = '/api/v1/consent-purposes?status=active&page_size=100';

	public static function hooks() {
		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_compatible' ) );
		add_action( 'woocommerce_init', array( __CLASS__, 'block_fields' ) );
		add_action( 'woocommerce_after_order_notes', array( __CLASS__, 'boxes' ) );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'classic_order' ), 10, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'block_order' ) );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( __CLASS__, 'on_order' ) );
		add_action( self::UNPAID, array( __CLASS__, 'still_unpaid' ) );
	}

	public static function here() {
		return class_exists( 'WooCommerce' );
	}

	public static function declare_compatible() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', CONSENTZO_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', CONSENTZO_FILE, true );
		}
	}

	// ── The key and the purposes ──

	/** on, url, key (sealed), purposes (key => name, adults, words), ask (keys, in order), checked, error. */
	public static function settings() {
		$o = get_option( self::OPTION );
		return ( is_array( $o ) ? $o : array() ) + array(
			'on'       => false,
			'url'      => '',
			'key'      => '',
			'purposes' => array(),
			'ask'      => array(),
			'checked'  => 0,
			'error'    => '',
		);
	}

	private static function save( array $s ) {
		update_option( self::OPTION, $s, true );
	}

	/** Connects with an API key, or says why not: '' when it worked. */
	public static function connect( $url, $key ) {
		$url = Consentzo_Api::origin( false !== strpos( $url, '://' ) ? $url : 'https://' . $url );
		$key = preg_replace( '/^Bearer\s+|\s+/i', '', (string) $key );
		if ( ! $url ) {
			return __( "That isn't your workspace's address. Copy it from the browser when you are in Deskzo.", 'consentzo' );
		}
		if ( ! preg_match( '/^dzk_[0-9a-f]{20}\.dzs_[A-Za-z0-9_-]{43}$/', $key ) ) {
			return __( "That isn't an API key. In Deskzo it is shown once, when you make it, and starts with dzk_.", 'consentzo' );
		}
		$r = self::fetch( $url, $key );
		if ( is_string( $r ) ) {
			return $r;
		}
		$s = self::settings();
		self::save(
			array(
				'url'      => $url,
				'key'      => Consentzo_Api::seal( $key ),
				'purposes' => $r,
				'checked'  => time(),
				'error'    => '',
			) + $s
		);
		return '';
	}

	/** Reads the purposes again, so the boxes show the words in use now: '' when it worked. */
	public static function refresh() {
		$s = self::settings();
		if ( ! $s['key'] ) {
			return '';
		}
		$r            = self::fetch( $s['url'], Consentzo_Api::open( $s['key'] ) );
		$s['checked'] = time();
		$s['error']   = is_string( $r ) ? $r : '';
		if ( is_array( $r ) ) {
			$s['purposes'] = $r;
		}
		self::save( $s );
		return $s['error'];
	}

	/** From the timer: once an hour. */
	public static function keep_fresh() {
		$s = self::settings();
		if ( $s['key'] && $s['checked'] < time() - HOUR_IN_SECONDS ) {
			self::refresh();
		}
	}

	public static function forget() {
		delete_option( self::OPTION );
	}

	/** Which purposes are asked at checkout, and whether they are asked at all. */
	public static function ask( array $keys, $on ) {
		$s        = self::settings();
		$s['ask'] = array_values( array_intersect( array_keys( $s['purposes'] ), $keys ) );
		$s['on']  = $on && $s['ask'];
		self::save( $s );
		return $s['on'];
	}

	private static function call( $url, $key, $method, $path, $body = null, $id = '' ) {
		return wp_remote_request(
			$url . $path,
			array(
				'method'      => $method,
				'timeout'     => 8,
				'redirection' => 0,
				'user-agent'  => 'Consentzo-WordPress/' . CONSENTZO_VERSION,
				'headers'     => array(
					'Authorization' => 'Bearer ' . $key,
					'Accept'        => 'application/json',
				) + ( null === $body ? array() : array(
					'Content-Type'    => 'application/json',
					'Idempotency-Key' => $id,
				) ),
				'body'        => null === $body ? null : wp_json_encode( $body ),
			)
		);
	}

	/** The purposes in use with every version of their words, or what went wrong. */
	private static function fetch( $url, $key ) {
		$r = self::call( $url, $key, 'GET', self::PURPOSES );
		if ( is_wp_error( $r ) ) {
			/* translators: 1: the workspace's address, 2: the reason */
			return sprintf( __( "Couldn't reach %1\$s: %2\$s", 'consentzo' ), $url, $r->get_error_message() );
		}
		$status = (int) wp_remote_retrieve_response_code( $r );
		$body   = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( 200 !== $status || ! isset( $body['data'] ) || ! is_array( $body['data'] ) ) {
			return self::why( $status, $body );
		}
		$out = array();
		foreach ( $body['data'] as $p ) {
			if ( ! isset( $p['key'], $p['name'], $p['versions'] ) || ! preg_match( '/^[a-z][a-z0-9_]{1,39}$/', $p['key'] ) ) {
				continue;
			}
			$words = array();
			foreach ( (array) $p['versions'] as $v ) {
				if ( isset( $v['version'], $v['language'], $v['text'] ) && preg_match( '/^[a-z]{2,3}$/', $v['language'] ) ) {
					$words[ (int) $v['version'] ] = array(
						'lang' => $v['language'],
						'text' => sanitize_textarea_field( $v['text'] ),
						'now'  => ! empty( $v['current'] ),
					);
				}
			}
			$out[ $p['key'] ] = array(
				'name'   => sanitize_text_field( $p['name'] ),
				'adults' => ! empty( $p['adults_only'] ),
				'words'  => $words,
			);
		}
		return $out;
	}

	private static function why( $status, $body ) {
		if ( 401 === $status ) {
			return __( "Deskzo doesn't accept this API key. It may have been revoked or run out: make a new one and connect again.", 'consentzo' );
		}
		if ( isset( $body['error']['message'] ) && is_string( $body['error']['message'] ) ) {
			return sanitize_text_field( $body['error']['message'] );
		}
		/* translators: %d: the status code */
		return sprintf( __( 'Deskzo answered with an error (%d). Try again in a few minutes.', 'consentzo' ), $status );
	}

	// ── The boxes ──

	/** The version of a purpose's words to show: in the page's language, else in English, else what there is. */
	private static function version( array $purpose ) {
		$lang = strtolower( strtok( determine_locale(), '_-' ) );
		$best = array();
		foreach ( $purpose['words'] as $n => $w ) {
			if ( $w['now'] ) {
				$best[ $w['lang'] ] = $n;
			}
		}
		foreach ( array( $lang, 'en' ) as $l ) {
			if ( isset( $best[ $l ] ) ) {
				return $best[ $l ];
			}
		}
		return $best ? reset( $best ) : 0;
	}

	/** What is asked now: purpose => version. */
	private static function asked() {
		$s   = self::settings();
		$out = array();
		foreach ( $s['on'] && $s['key'] ? $s['ask'] : array() as $k ) {
			$n = isset( $s['purposes'][ $k ] ) ? self::version( $s['purposes'][ $k ] ) : 0;
			if ( $n ) {
				$out[ $k ] = $n;
			}
		}
		return $out;
	}

	/** The classic checkout's boxes, under the order notes: outside what WooCommerce draws again as the address changes. */
	public static function boxes() {
		$s = self::settings();
		foreach ( self::asked() as $k => $n ) {
			$w = $s['purposes'][ $k ]['words'][ $n ];
			echo '<p class="form-row form-row-wide consentzo-consent"><label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox" lang="' . esc_attr( $w['lang'] ) . '"><input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" name="consentzo_consent[' . esc_attr( $k ) . ']" value="' . (int) $n . '"> <span>' . esc_html( $w['text'] ) . '</span></label></p>';
		}
	}

	private static function field_id( $k, $n ) {
		return 'consentzo/' . $k . '-v' . (int) $n;
	}

	/**
	 * The block checkout's boxes. The version is in the field's name, so an answer always says which words it was given
	 * to. The page registers what it shows; the request that places the order registers every version, because the words
	 * may have changed, or be in another language, since the page was opened.
	 */
	public static function block_fields() {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		$s = self::settings();
		foreach ( self::asked() as $k => $now ) {
			$versions = WC()->is_rest_api_request() ? array_keys( $s['purposes'][ $k ]['words'] ) : array( $now );
			foreach ( $versions as $n ) {
				$text = $s['purposes'][ $k ]['words'][ $n ]['text'];
				woocommerce_register_additional_checkout_field(
					array(
						'id'                         => self::field_id( $k, $n ),
						'label'                      => $text,
						'optionalLabel'              => $text,
						// "order", never "contact": WooCommerce would fill a contact field in for a customer who comes back, already ticked.
						'location'                   => 'order',
						'type'                       => 'checkbox',
						'required'                   => false,
						'show_in_order_confirmation' => false,
					)
				);
			}
		}
	}

	// ── What was ticked ──

	public static function classic_order( $id, $posted, $order ) {
		// WooCommerce has checked its own nonce by now.
		$ticked = isset( $_POST['consentzo_consent'] ) && is_array( $_POST['consentzo_consent'] ) ? array_map( 'absint', wp_unslash( $_POST['consentzo_consent'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- made whole numbers here.
		self::placed( $order, $ticked );
	}

	public static function block_order( $order ) {
		$ticked = array();
		foreach ( $order->get_meta_data() as $m ) {
			$d = $m->get_data();
			if ( preg_match( '#^_wc_other/consentzo/([a-z0-9_]+)-v(\d+)$#', $d['key'], $x ) ) {
				if ( $d['value'] ) {
					$ticked[ $x[1] ] = (int) $x[2];
				}
				// Kept in Consentzo's own words below, not as a field of WooCommerce's.
				$order->delete_meta_data( $d['key'] );
			}
		}
		self::placed( $order, $ticked );
	}

	/** An order was placed: what was ticked is written on it and sent, and where the customer came from is kept for later. */
	private static function placed( $order, array $ticked ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$s     = self::settings();
		$asked = self::asked();
		$said  = $order->get_meta( self::SAID );
		$said  = is_array( $said ) ? $said : array();
		foreach ( $asked as $k => $now ) {
			$n    = isset( $ticked[ $k ] ) ? (int) $ticked[ $k ] : 0;
			$was  = isset( $said[ $k ] ) ? $said[ $k ] : null;
			$word = isset( $s['purposes'][ $k ]['words'][ $n ] ) ? $s['purposes'][ $k ]['words'][ $n ] : null;
			if ( $word && ( ! $was || ! $was['yes'] || $was['version'] !== $n ) ) {
				$said[ $k ] = array(
					'yes'     => true,
					'version' => $n,
					'name'    => $s['purposes'][ $k ]['name'],
					'at'      => time(),
				);
			} elseif ( ! $word && $was && $was['yes'] ) {
				// The same order, sent again after a payment that failed, with the box now empty.
				$said[ $k ] = array(
					'yes' => false,
					'at'  => time(),
				) + $was;
			} else {
				continue;
			}
			self::queue( $order, $k, $said[ $k ] );
		}
		$order->update_meta_data( self::SAID, $said );
		if ( get_option( Consentzo_Api::OPTION ) ) {
			list( $tags, $lines ) = Consentzo_Source::of_visitor();
			$order->update_meta_data( self::FROM, array( $tags, array_merge( Consentzo_Source::consent( array(), '' ), $lines ) ) );
		}
		$order->save_meta_data();
	}

	/** The billing phone with its country's code. */
	private static function phone( $order ) {
		$p = trim( $order->get_billing_phone() );
		if ( '' === $p || '+' === $p[0] || 0 === strpos( $p, '00' ) ) {
			return $p;
		}
		$code   = WC()->countries->get_country_calling_code( $order->get_billing_country() );
		$code   = preg_replace( '/\D/', '', is_array( $code ) ? reset( $code ) : (string) $code );
		$digits = preg_replace( '/\D/', '', $p );
		// "919876543210": the code is there without its plus.
		if ( $code && 0 === strpos( $digits, $code ) && strlen( $digits ) >= strlen( $code ) + 10 ) {
			return '+' . $digits;
		}
		return $code ? '+' . $code . ltrim( $digits, '0' ) : $p;
	}

	private static function queue( $order, $k, array $said ) {
		$email = $order->get_billing_email();
		$phone = self::phone( $order );
		if ( ! $email && ! $phone ) {
			return;
		}
		Consentzo_Store::add(
			self::SOURCE,
			self::CONSENT,
			/* translators: %s: what they agreed to, such as "Offers on WhatsApp" */
			sprintf( __( 'Checkout consent: %s', 'consentzo' ), $said['name'] ),
			array_filter(
				array(
					'email'       => $email,
					'phone'       => $phone,
					'purpose'     => $k,
					'version'     => $said['version'],
					'decision'    => $said['yes'] ? 'granted' : 'denied',
					'occurred_at' => gmdate( 'Y-m-d\TH:i:s\Z', $said['at'] ),
					'reference'   => 'wc-order-' . $order->get_id(),
					'external_id' => Consentzo_Forms::external_id( self::SOURCE . ':' . self::CONSENT, $order->get_id() . '-' . substr( md5( $k ), 0, 6 ) . '-' . $said['at'], array( array( 'value' => $email ? $email : $phone ) ) ),
				)
			)
		);
	}

	/** Sends one consent from the queue: what came of it, as Consentzo_Api::send() says it. */
	public static function send( array $p ) {
		$s = self::settings();
		if ( ! $s['key'] ) {
			return self::result( 'waiting', __( 'This website has no API key for consents.', 'consentzo' ), true );
		}
		$who = array_intersect_key( $p, array_flip( array( 'email', 'phone' ) ) );
		$r   = self::post( $s, $p, $who );
		// A phone Deskzo can't read, or one it knows as somebody else's: the consent is recorded for the email alone.
		if ( 2 === count( $who ) && in_array( $r['code'], array( 'invalid_request', 'person_conflict' ), true ) ) {
			$r = self::post( $s, $p, array( 'email' => $p['email'] ) );
			if ( 'sent' === $r['state'] ) {
				$r['note'] = __( "Recorded for the email only: the phone number couldn't be used with it", 'consentzo' );
			}
		}
		return $r;
	}

	private static function post( array $s, array $p, array $who ) {
		$body = array( 'person' => $who, 'channel' => 'website' ) + array_intersect_key( $p, array_flip( array( 'purpose', 'version', 'decision', 'occurred_at', 'reference' ) ) );
		$r    = self::call( $s['url'], Consentzo_Api::open( $s['key'] ), 'POST', '/api/v1/consents', $body, $p['external_id'] . '-' . count( $who ) );
		if ( is_wp_error( $r ) ) {
			return self::result( 'waiting', __( "Deskzo didn't answer.", 'consentzo' ), true );
		}
		$status = (int) wp_remote_retrieve_response_code( $r );
		$got    = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( 201 === $status || 200 === $status ) {
			self::note( '' );
			return self::result( 'sent', 'granted' === $p['decision'] ? __( 'Yes, recorded in Consentzo', 'consentzo' ) : __( 'No, recorded in Consentzo', 'consentzo' ) );
		}
		$why  = self::why( $status, $got );
		$code = isset( $got['error']['code'] ) && is_string( $got['error']['code'] ) ? $got['error']['code'] : '';
		if ( in_array( $status, array( 400, 404, 413, 422 ), true ) ) {
			return self::result( 'refused', $why, false, $code );
		}
		// The key, its permissions, the plan, too many in a minute or a server in trouble: not the consent's fault.
		if ( 401 === $status || 403 === $status ) {
			self::note( $why );
		}
		return array( 'after' => (int) wp_remote_retrieve_header( $r, 'retry-after' ) ) + self::result( 'waiting', $why, true, $code );
	}

	private static function note( $error ) {
		$s = self::settings();
		if ( $s['error'] !== $error ) {
			$s['error'] = $error;
			self::save( $s );
		}
	}

	private static function result( $state, $note, $down = false, $code = '' ) {
		return array(
			'state'     => $state,
			'note'      => $note,
			'reference' => '',
			'fields'    => array(),
			'after'     => 0,
			'down'      => $down,
			'code'      => $code,
		);
	}

	/** On the order in WooCommerce: what the customer agreed to. */
	public static function on_order( $order ) {
		$said = $order->get_meta( self::SAID );
		if ( ! is_array( $said ) || ! $said ) {
			return;
		}
		echo '<div class="address"><p><strong>' . esc_html__( 'Consent at checkout:', 'consentzo' ) . '</strong>';
		foreach ( $said as $v ) {
			/* translators: 1: what was asked, 2: yes or no, 3: the time, 4: a version number */
			echo '<br>' . esc_html( sprintf( __( '%1$s: %2$s, %3$s (wording %4$d)', 'consentzo' ), $v['name'], $v['yes'] ? __( 'yes', 'consentzo' ) : __( 'no', 'consentzo' ), wp_date( 'j M Y, H:i', $v['at'] ), $v['version'] ) );
		}
		echo '</p></div>';
	}

	// ── Orders ──

	/** The two kinds of order, listed with the website's forms. */
	public static function forms() {
		$fields = array();
		foreach ( self::order_fields() as $id => $f ) {
			$fields[] = array(
				'id'    => $id,
				'label' => $f[0],
				'type'  => $f[1],
			);
		}
		return array(
			'paid'   => array(
				'name'   => __( 'Shop: paid and cash on delivery orders', 'consentzo' ),
				'fields' => $fields,
			),
			'unpaid' => array(
				'name'   => __( "Shop: orders that weren't paid for", 'consentzo' ),
				'fields' => $fields,
			),
		);
	}

	/** id => label and type. The ids are what Consentzo_Forms::guess() reads. */
	private static function order_fields() {
		return array(
			'name'     => array( __( 'Name', 'consentzo' ), 'text' ),
			'email'    => array( __( 'Email', 'consentzo' ), 'email' ),
			'phone'    => array( __( 'Phone', 'consentzo' ), 'tel' ),
			'company'  => array( __( 'Company', 'consentzo' ), 'text' ),
			'products' => array( __( 'Items', 'consentzo' ), 'text' ),
			'order'    => array( __( 'Order', 'consentzo' ), 'text' ),
			'total'    => array( __( 'Total', 'consentzo' ), 'text' ),
			'payment'  => array( __( 'Payment', 'consentzo' ), 'text' ),
			'coupons'  => array( __( 'Coupons', 'consentzo' ), 'text' ),
			'address'  => array( __( 'Address', 'consentzo' ), 'text' ),
			'city'     => array( __( 'City', 'consentzo' ), 'text' ),
			'state'    => array( __( 'State', 'consentzo' ), 'text' ),
			'pincode'  => array( __( 'PIN code', 'consentzo' ), 'text' ),
			'country'  => array( __( 'Country', 'consentzo' ), 'text' ),
			'note'     => array( __( "Customer's note", 'consentzo' ), 'text' ),
		);
	}

	public static function listen() {
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'order_changed' ), 10, 4 );
	}

	public static function order_changed( $id, $from, $to, $order ) {
		// Only what a customer ordered on the website: not one typed in by staff, or brought in from elsewhere.
		if ( ! $order instanceof WC_Order || ! in_array( $order->get_created_via(), array( 'checkout', 'store-api' ), true ) ) {
			return;
		}
		if ( in_array( $to, wc_get_is_paid_statuses(), true ) ) {
			self::send_order( $order, 'paid' );
		} elseif ( ( 'failed' === $to || ( 'cancelled' === $to && in_array( $from, array( 'pending', 'failed' ), true ) ) ) && ! wp_next_scheduled( self::UNPAID, array( $id ) ) ) {
			// Many people pay at the second try: an hour is given for it.
			wp_schedule_single_event( time() + HOUR_IN_SECONDS, self::UNPAID, array( $id ) );
		}
	}

	public static function still_unpaid( $id ) {
		$order = self::here() ? wc_get_order( $id ) : null;
		if ( $order instanceof WC_Order && ! $order->get_date_paid() && in_array( $order->get_status(), array( 'failed', 'cancelled', 'pending' ), true ) ) {
			self::send_order( $order, 'unpaid' );
		}
	}

	private static function send_order( $order, $kind ) {
		$items = array();
		foreach ( $order->get_items() as $i ) {
			$items[] = $i->get_name() . ( 1 === (int) $i->get_quantity() ? '' : ' × ' . $i->get_quantity() );
		}
		$country = $order->get_billing_country();
		$states  = WC()->countries->get_states( $country );
		$state   = $order->get_billing_state();
		$names   = WC()->countries->get_countries();
		$value   = array(
			'name'     => trim( $order->get_formatted_billing_full_name() ),
			'email'    => $order->get_billing_email(),
			'phone'    => self::phone( $order ),
			'company'  => $order->get_billing_company(),
			'products' => implode( ', ', $items ),
			/* translators: %s: the order's number */
			'order'    => 'unpaid' === $kind ? sprintf( __( '#%s, not paid for', 'consentzo' ), $order->get_order_number() ) : '#' . $order->get_order_number(),
			'total'    => html_entity_decode( wp_strip_all_tags( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' ),
			'payment'  => $order->get_payment_method_title(),
			'coupons'  => implode( ', ', $order->get_coupon_codes() ),
			'address'  => trim( $order->get_billing_address_1() . ', ' . $order->get_billing_address_2(), ', ' ),
			'city'     => $order->get_billing_city(),
			'state'    => is_array( $states ) && isset( $states[ $state ] ) ? html_entity_decode( $states[ $state ], ENT_QUOTES, 'UTF-8' ) : $state,
			'pincode'  => $order->get_billing_postcode(),
			'country'  => isset( $names[ $country ] ) ? html_entity_decode( $names[ $country ], ENT_QUOTES, 'UTF-8' ) : $country,
			'note'     => $order->get_customer_note(),
		);
		$forms   = self::forms();
		$fields  = array();
		foreach ( $forms[ $kind ]['fields'] as $f ) {
			$fields[] = $f + array( 'value' => $value[ $f['id'] ] );
		}
		// Whoever changes the order's status later is staff or the payment company, so where the customer came from is read off the order.
		$from = $order->get_meta( self::FROM );
		$from = is_array( $from ) && 2 === count( $from ) ? $from : array( array(), array() );
		Consentzo_Forms::submitted( self::SOURCE, $kind, $forms[ $kind ]['name'], $fields, (string) $order->get_id(), wc_get_checkout_url(), $from );
	}
}
