<?php
/**
 * Consentzo in the WordPress admin: Cookie banner, Leads, Forms and Activity.
 *
 * @package Consentzo
 */

defined( 'ABSPATH' ) || exit;

final class Consentzo_Admin {

	const PAGE = 'consentzo';
	const CAP  = 'manage_options';
	/** Only a visitor can give these. */
	const NOT_FIXED = array( 'name', 'first', 'last', 'email', 'phone', 'message', 'note', 'skip' );
	const MARK = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="%s" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/></svg>';

	public static function hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_consentzo', array( __CLASS__, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'dashboard_notice' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_text' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CONSENTZO_FILE ), array( __CLASS__, 'links' ) );
	}

	public static function menu() {
		add_menu_page( 'Consentzo', 'Consentzo', self::CAP, self::PAGE, array( __CLASS__, 'page' ), 'data:image/svg+xml;base64,' . base64_encode( sprintf( self::MARK, 'black' ) ), 81 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::PAGE === $hook ) {
			wp_enqueue_style( 'consentzo-admin', plugins_url( 'assets/admin.css', CONSENTZO_FILE ), array(), CONSENTZO_VERSION );
		}
	}

	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'consentzo' ) . '</a>' );
		return $links;
	}

	public static function privacy_text() {
		wp_add_privacy_policy_content(
			'Consentzo',
			wp_kses_post(
				'<p>' . __( 'When you choose cookies on this website, Consentzo records your choice, the time and a random number for your browser, so the website can show what you agreed to. Your choice is kept in cookies named czc and czvid.', 'consentzo' ) . '</p><p>' .
				__( "When you send us an enquiry, what you wrote, the page's address and the campaign that brought you are sent to our customer records at Deskzo. If it can't be sent at once, this website keeps it, sealed, for up to 30 days.", 'consentzo' ) . '</p>' .
				( Consentzo_Shop::here() ? '<p>' . __( 'When you order and tick a box to agree to something, Consentzo records what you agreed to, the words you saw and the time, with your email address and phone number.', 'consentzo' ) . '</p>' : '' )
			)
		);
	}

	public static function url( array $args = array() ) {
		return add_query_arg( array( 'page' => self::PAGE ) + $args, admin_url( 'admin.php' ) );
	}

	/** On the dashboard, where somebody will see it: leads that aren't arriving. */
	public static function dashboard_notice() {
		$screen = get_current_screen();
		if ( ! $screen || 'dashboard' !== $screen->id || ! current_user_can( self::CAP ) ) {
			return;
		}
		$n = Consentzo_Store::stuck();
		if ( $n ) {
			/* translators: %d: how many */
			echo '<div class="notice notice-warning"><p><strong>Consentzo:</strong> ' . esc_html( sprintf( _n( "%d enquiry or consent from your website hasn't reached Deskzo yet.", "%d enquiries or consents from your website haven't reached Deskzo yet.", $n, 'consentzo' ), $n ) ) . ' <a href="' . esc_url( self::url( array( 'tab' => 'activity', 'state' => 'waiting' ) ) ) . '">' . esc_html__( 'See why', 'consentzo' ) . '</a></p></div>';
		}
	}

	// ── What the buttons do ──

	private static function say( $text, $bad = false ) {
		set_transient( 'consentzo_say_' . get_current_user_id(), array( $text, $bad ), 60 );
	}

	/** One form tag for each button: what it does, a nonce for that alone, and where it goes back to. */
	private static function form( $what, array $hidden = array(), $class = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="' . esc_attr( $class ) . '"><input type="hidden" name="action" value="consentzo"><input type="hidden" name="do" value="' . esc_attr( $what ) . '">';
		wp_nonce_field( 'consentzo_' . $what, '_wpnonce', false );
		foreach ( $hidden as $k => $v ) {
			echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
	}

	public static function handle() {
		$what = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : '';
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( "You can't change Consentzo's settings.", 'consentzo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'consentzo_' . $what );
		$text = static function ( $k ) {
			return isset( $_POST[ $k ] ) && is_string( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
		};
		$form = $text( 'form' );
		$back = array( 'tab' => 'banner' );

		switch ( $what ) {
			case 'banner':
				// The tag itself is read, never kept or printed.
				$b = Consentzo_Banner::read_tag( isset( $_POST['tag'] ) && is_string( $_POST['tag'] ) ? wp_kses( wp_unslash( $_POST['tag'] ), Consentzo_Banner::TAG, array( 'http', 'https' ) ) : '' );
				if ( ! $b ) {
					self::say( __( "That isn't Consentzo's tag. Copy the whole line from the website's Banner page in Consentzo; it starts with <script.", 'consentzo' ), true );
					break;
				}
				update_option( Consentzo_Banner::OPTION, $b + array( 'on' => true ), true );
				$wrong = Consentzo_Banner::check( $b );
				self::purge();
				self::say( $wrong ? $wrong : __( 'The banner is on this website.', 'consentzo' ), (bool) $wrong );
				break;

			case 'banner_switch':
				$b = get_option( Consentzo_Banner::OPTION );
				if ( is_array( $b ) ) {
					$b['on'] = empty( $b['on'] );
					update_option( Consentzo_Banner::OPTION, $b, true );
					self::purge();
					self::say( $b['on'] ? __( 'The banner is on.', 'consentzo' ) : __( 'The banner is off.', 'consentzo' ) );
				}
				break;

			case 'banner_check':
				$b = get_option( Consentzo_Banner::OPTION );
				if ( is_array( $b ) ) {
					$wrong = Consentzo_Banner::check( $b );
					self::say( $wrong ? $wrong : __( 'Consentzo knows this website, and shows it its banner.', 'consentzo' ), (bool) $wrong );
				}
				break;

			case 'blocker':
				$known = Consentzo_Blocker::services();
				$asked = isset( $_POST['purpose'] ) && is_array( $_POST['purpose'] ) ? map_deep( wp_unslash( $_POST['purpose'] ), 'sanitize_key' ) : array();
				$s     = array(
					'on'       => isset( $_POST['on'] ),
					'google'   => 'mode' === $text( 'google' ) ? 'mode' : 'wait',
					'purposes' => array(),
					'more'     => array(),
				);
				foreach ( $known as $id => $service ) {
					$to = isset( $asked[ $id ] ) ? $asked[ $id ] : $service['purpose'];
					if ( $to !== $service['purpose'] && in_array( $to, array( 'off', 'functional', 'analytics', 'marketing' ), true ) ) {
						$s['purposes'][ $id ] = $to;
					}
				}
				$bad = array();
				foreach ( preg_split( '/\R/', isset( $_POST['more'] ) && is_string( $_POST['more'] ) ? sanitize_textarea_field( wp_unslash( $_POST['more'] ) ) : '' ) as $line ) {
					$line = trim( $line );
					if ( preg_match( '#^(?:https?://)?(?:www\.)?([a-z0-9-]+(?:\.[a-z0-9-]+)+(?:/[^\s]*)?)\s+(functional|analytics|marketing)$#i', $line, $m ) ) {
						$s['more'][ rtrim( strtolower( $m[1] ), '/' ) ] = strtolower( $m[2] );
					} elseif ( '' !== $line ) {
						$bad[] = $line;
					}
				}
				update_option( Consentzo_Blocker::OPTION, $s, true );
				self::purge();
				/* translators: %s: the lines it couldn't read */
				self::say( $bad ? sprintf( __( "Saved, but not these lines: %s. Write the address, a space, then functional, analytics or marketing.", 'consentzo' ), implode( ', ', $bad ) ) : __( 'Saved.', 'consentzo' ), (bool) $bad );
				break;

			case 'alerts':
				$back = array( 'tab' => 'leads' );
				$to   = sanitize_email( $text( 'to' ) );
				if ( ! is_email( $to ) ) {
					self::say( __( "That isn't an email address.", 'consentzo' ), true );
					break;
				}
				update_option(
					Consentzo_Alerts::OPTION,
					array(
						'on' => isset( $_POST['on'] ),
						'to' => $to,
					),
					false
				);
				self::say( __( 'Saved.', 'consentzo' ) );
				break;

			case 'whatsapp':
				$back   = array( 'tab' => 'forms' );
				$number = preg_replace( '/\D/', '', $text( 'number' ) );
				// Ten digits are an Indian number as people write it.
				$number = 10 === strlen( $number ) ? '91' . $number : ltrim( $number, '0' );
				$on     = isset( $_POST['on'] );
				if ( $on && ! preg_match( '/^\d{8,15}$/', $number ) ) {
					self::say( __( 'Write the WhatsApp number with its country, such as +91 98765 43210.', 'consentzo' ), true );
					break;
				}
				$was = Consentzo_WhatsApp::on();
				update_option(
					Consentzo_WhatsApp::OPTION,
					array_filter(
						array(
							'number' => $number,
							'title'  => mb_substr( $text( 'title' ), 0, 80 ),
							'text'   => mb_substr( $text( 'text' ), 0, 200 ),
						),
						'strlen'
					) + array(
						'on'    => $on,
						'agree' => mb_substr( $text( 'agree' ), 0, 200 ),
						'side'  => 'right' === $text( 'side' ) ? 'right' : 'left',
					),
					true
				);
				if ( $on && ! $was ) {
					Consentzo_Forms::save( Consentzo_WhatsApp::FORM, array( 'on' => true ) + Consentzo_Forms::settings( Consentzo_WhatsApp::FORM ) );
				}
				self::purge();
				self::say( $on ? __( 'The WhatsApp button is on your website.', 'consentzo' ) : __( 'Saved. The WhatsApp button is off.', 'consentzo' ) );
				break;

			case 'past':
				$back = array(
					'tab'  => 'forms',
					'form' => $form,
				);
				$f    = Consentzo_Forms::get( $form );
				if ( $f && Consentzo_Past::can( $f ) && get_option( Consentzo_Api::OPTION ) ) {
					$n = Consentzo_Past::send( $f );
					/* translators: %d: how many */
					self::say( sprintf( _n( '%d past enquiry is on its way. See it under Activity.', '%d past enquiries are on their way, about 40 every five minutes. See them under Activity.', $n, 'consentzo' ), $n ) );
				}
				break;

			case 'connect':
				$back = array( 'tab' => 'leads' );
				$c    = Consentzo_Api::read_code( $text( 'code' ) );
				if ( ! $c ) {
					self::say( __( "That isn't a connection code. In Deskzo it is shown once, when you make the key, and starts with dzc1_.", 'consentzo' ), true );
					break;
				}
				$r = Consentzo_Api::check( $c );
				if ( ! $r['ok'] ) {
					self::say( $r['error'], true );
					break;
				}
				Consentzo_Api::save(
					$c + array(
						'name'    => $r['name'],
						'fields'  => $r['fields'],
						'checked' => time(),
						'error'   => '',
					)
				);
				self::say( __( 'Connected. Now choose which forms send leads.', 'consentzo' ) );
				$back = array( 'tab' => 'forms' );
				break;

			case 'check':
				$back = array( 'tab' => 'leads' );
				$c    = Consentzo_Api::connection();
				if ( $c ) {
					$r = Consentzo_Api::check( $c );
					if ( $r['ok'] ) {
						Consentzo_Api::save(
							array(
								'name'    => $r['name'],
								'fields'  => $r['fields'],
								'checked' => time(),
								'error'   => '',
							) + $c
						);
					} else {
						Consentzo_Api::note( $r['error'] );
					}
					self::say( $r['ok'] ? __( 'The key works.', 'consentzo' ) : $r['error'], ! $r['ok'] );
				}
				break;

			case 'disconnect':
				$back = array( 'tab' => 'leads' );
				Consentzo_Api::forget();
				self::say( __( 'Disconnected. Your forms work as before, and send nothing to Deskzo. The key still exists there: revoke it if you no longer need it.', 'consentzo' ) );
				break;

			case 'shop_connect':
				$back  = array( 'tab' => 'shop' );
				$wrong = Consentzo_Shop::connect( $text( 'url' ), $text( 'key' ) );
				self::say( $wrong ? $wrong : __( 'Connected. Now choose what to ask at checkout.', 'consentzo' ), (bool) $wrong );
				break;

			case 'shop_check':
				$back  = array( 'tab' => 'shop' );
				$wrong = Consentzo_Shop::refresh();
				self::say( $wrong ? $wrong : __( 'The key works, and the words are up to date.', 'consentzo' ), (bool) $wrong );
				break;

			case 'shop_ask':
				$back = array( 'tab' => 'shop' );
				$want = isset( $_POST['on'] );
				$on   = Consentzo_Shop::ask( isset( $_POST['ask'] ) && is_array( $_POST['ask'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['ask'] ) ) : array(), $want );
				self::purge();
				self::say( $want && ! $on ? __( 'Saved, but nothing is asked: choose at least one thing.', 'consentzo' ) : ( $on ? __( 'The boxes are at your checkout.', 'consentzo' ) : __( 'Saved. Nothing is asked at checkout.', 'consentzo' ) ), $want && ! $on );
				break;

			case 'shop_forget':
				$back = array( 'tab' => 'shop' );
				Consentzo_Shop::forget();
				self::say( __( 'Disconnected. Nothing is asked at checkout any more. Consents already recorded stay in Consentzo.', 'consentzo' ) );
				break;

			case 'form_switch':
				$back = array( 'tab' => 'shop' === $text( 'from' ) ? 'shop' : 'forms' );
				$f    = Consentzo_Forms::get( $form );
				if ( $f ) {
					$s       = Consentzo_Forms::settings( $form );
					$s['on'] = ! $s['on'];
					if ( ! $s['map'] ) {
						$s['map'] = Consentzo_Forms::guesses( $f['fields'] );
					}
					Consentzo_Forms::save( $form, $s );
					/* translators: %s: the form's name */
					self::say( sprintf( $s['on'] ? __( '%s now sends leads to Deskzo.', 'consentzo' ) : __( '%s no longer sends leads.', 'consentzo' ), $f['name'] ) );
				}
				break;

			case 'form_save':
			case 'form_test':
				$back = array(
					'tab'  => 'forms',
					'form' => $form,
				);
				$f    = Consentzo_Forms::get( $form );
				if ( $f ) {
					$s  = self::read_form( $f, Consentzo_Forms::settings( $form ) );
					$on = $s['on'];
					Consentzo_Forms::save( $form, $s );
					if ( isset( $_POST['test'] ) ) {
						self::test( $f, $s );
					} else {
						self::say( $on ? __( 'Saved.', 'consentzo' ) : __( 'Saved. This form is still off: switch it on under Forms.', 'consentzo' ) );
					}
				}
				break;

			case 'again':
				$back = array( 'tab' => 'activity' );
				$r    = Consentzo_Store::again( (int) $text( 'id' ) );
				if ( ! $r ) {
					self::say( __( "It is being sent just now, or can't be sent again.", 'consentzo' ), true );
				} else {
					self::say( trim( $r['note'] . ' ' . $r['reference'] ), 'sent' !== $r['state'] );
				}
				break;

			case 'remove':
				$back = array( 'tab' => 'activity' );
				Consentzo_Store::remove( (int) $text( 'id' ) );
				self::say( __( 'Deleted from this website. Anything already in Deskzo stays there.', 'consentzo' ) );
				break;
		}
		wp_safe_redirect( self::url( $back ) );
		exit;
	}

	/** The Match fields screen as it was sent: only fields the form has, and targets there are. */
	private static function read_form( array $f, array $s ) {
		$targets = call_user_func_array( 'array_merge', array_values( Consentzo_Forms::targets() ) );
		$posted  = isset( $_POST['map'] ) && is_array( $_POST['map'] ) ? map_deep( wp_unslash( $_POST['map'] ), 'sanitize_text_field' ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in handle().
		$ids     = array();
		foreach ( $f['fields'] as $i => $field ) {
			$ids[] = $field['id'];
			$to    = isset( $posted[ $i ] ) && is_string( $posted[ $i ] ) ? $posted[ $i ] : '';
			if ( isset( $targets[ $to ] ) ) {
				$s['map'][ $field['id'] ] = $to;
			}
		}
		$when       = isset( $_POST['when'] ) && is_string( $_POST['when'] ) ? sanitize_text_field( wp_unslash( $_POST['when'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$title      = isset( $_POST['title'] ) && is_string( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$s['when']  = in_array( $when, $ids, true ) ? $when : '';
		$s['title'] = 'form' === $title || in_array( $title, $ids, true ) ? $title : '';
		$s['fixed'] = array();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in handle().
		$to    = isset( $_POST['fixed_to'] ) && is_array( $_POST['fixed_to'] ) ? map_deep( wp_unslash( $_POST['fixed_to'] ), 'sanitize_text_field' ) : array();
		$value = isset( $_POST['fixed_value'] ) && is_array( $_POST['fixed_value'] ) ? map_deep( wp_unslash( $_POST['fixed_value'] ), 'sanitize_text_field' ) : array();
		// phpcs:enable
		foreach ( $to as $i => $t ) {
			if ( isset( $targets[ $t ], $value[ $i ] ) && is_string( $value[ $i ] ) && '' !== $value[ $i ] && ! in_array( $t, self::NOT_FIXED, true ) ) {
				$s['fixed'][ $t ] = mb_substr( $value[ $i ], 0, isset( Consentzo_Forms::LONGEST[ $t ] ) ? Consentzo_Forms::LONGEST[ $t ] : 200 );
			}
		}
		return $s;
	}

	/** A page cache would go on showing the pages from before: the well-known ones are asked to start again. */
	private static function purge() {
		foreach ( array( 'rocket_clean_domain', 'w3tc_flush_all', 'wp_cache_clear_cache', 'wpfc_clear_all_cache', 'sg_cachepress_purge_cache' ) as $f ) {
			if ( function_exists( $f ) ) {
				call_user_func( $f );
			}
		}
		if ( is_callable( array( 'autoptimizeCache', 'clearall' ) ) ) {
			call_user_func( array( 'autoptimizeCache', 'clearall' ) );
		}
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- LiteSpeed Cache's own.
	}

	/** A made-up enquiry with this form's matching, marked as a test in its name and message. */
	private static function test( array $f, array $s ) {
		$fields = array();
		$made   = array(
			'name'        => __( 'Test enquiry', 'consentzo' ),
			'first'       => __( 'Test', 'consentzo' ),
			'last'        => __( 'Enquiry', 'consentzo' ),
			'email'       => 'test@example.com',
			'budget'      => '1000',
			'company'     => __( 'Consentzo test', 'consentzo' ),
			'designation' => 'Manager',
			'city'        => 'Mumbai',
			'state'       => 'Maharashtra',
			'pincode'     => '400001',
			'country'     => 'India',
		);
		foreach ( $f['fields'] as $field ) {
			$to = isset( $s['map'][ $field['id'] ] ) ? $s['map'][ $field['id'] ] : 'note';
			if ( 'phone' !== $to && false === strpos( $to, '.' ) ) {
				$fields[] = $field + array( 'value' => isset( $made[ $to ] ) ? $made[ $to ] : __( 'Test answer', 'consentzo' ) );
			}
		}
		$p                = Consentzo_Forms::payload( $fields, $s, $f['name'], home_url( '/' ) );
		$p['email']       = 'test@example.com';
		$p['message']     = __( 'This is a test from the Consentzo plugin. You can delete it.', 'consentzo' ) . "\n" . ( isset( $p['message'] ) ? $p['message'] : '' );
		$p['external_id'] = 'wp-test-' . wp_generate_uuid4();
		$r                = Consentzo_Api::send( $p );
		/* translators: %s: what Deskzo answered */
		self::say( sprintf( 'sent' === $r['state'] ? __( 'Test sent. %s', 'consentzo' ) : __( "The test wasn't sent. %s", 'consentzo' ), trim( $r['note'] . ' ' . $r['reference'] ) ), 'sent' !== $r['state'] );
	}

	// ── The screens ──

	public static function page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which screen to show, nothing more.
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'banner';
		$form = isset( $_GET['form'] ) && is_string( $_GET['form'] ) ? sanitize_text_field( wp_unslash( $_GET['form'] ) ) : '';
		// phpcs:enable
		$tabs = array(
			'banner'   => __( 'Cookie banner', 'consentzo' ),
			'leads'    => __( 'Leads', 'consentzo' ),
			'forms'    => __( 'Forms', 'consentzo' ),
			'shop'     => __( 'Shop', 'consentzo' ),
			'activity' => __( 'Activity', 'consentzo' ),
		);
		if ( ! Consentzo_Shop::here() ) {
			unset( $tabs['shop'] );
		}
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'banner';

		echo '<div class="wrap consentzo"><div class="cz-head"><span class="cz-mark">' . sprintf( self::MARK, '#ffffff' ) . '</span><h1>Consentzo</h1><a class="cz-by" href="https://deskzo.com" target="_blank" rel="noopener">' . esc_html__( 'by Deskzo', 'consentzo' ) . '</a></div><nav class="nav-tab-wrapper">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the mark is this file's own.
		foreach ( $tabs as $k => $label ) {
			echo '<a class="nav-tab' . ( $k === $tab ? ' nav-tab-active" aria-current="page' : '' ) . '" href="' . esc_url( self::url( array( 'tab' => $k ) ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav><hr class="wp-header-end">';
		$say = get_transient( 'consentzo_say_' . get_current_user_id() );
		if ( is_array( $say ) ) {
			delete_transient( 'consentzo_say_' . get_current_user_id() );
			echo '<div class="notice notice-' . ( $say[1] ? 'error' : 'success' ) . '"><p>' . esc_html( $say[0] ) . '</p></div>';
		}
		$c = get_option( Consentzo_Api::OPTION );
		if ( ! in_array( $tab, array( 'banner', 'shop' ), true ) && is_array( $c ) && ! empty( $c['error'] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $c['error'] ) . '</p></div>';
		}
		if ( 'forms' === $tab && $form ) {
			self::match_fields( $form );
		} else {
			call_user_func( array( __CLASS__, 'tab_' . $tab ) );
		}
		echo '</div>';
	}

	private static function pill( $kind, $text ) {
		echo '<span class="cz-pill cz-' . esc_attr( $kind ) . '">' . esc_html( $text ) . '</span>';
	}

	private static function toggle( $on, $label ) {
		echo '<button type="submit" class="cz-switch" role="switch" aria-checked="' . ( $on ? 'true' : 'false' ) . '" aria-label="' . esc_attr( $label ) . '"><span></span></button>';
	}

	private static function tab_banner() {
		$b = get_option( Consentzo_Banner::OPTION );
		echo '<div class="cz-card"><h2>' . esc_html__( 'Cookie banner', 'consentzo' ) . '</h2>';
		if ( is_array( $b ) && ! empty( $b['key'] ) ) {
			echo '<div class="cz-row"><div><strong>' . esc_html( $b['on'] ? __( 'On this website', 'consentzo' ) : __( 'Switched off', 'consentzo' ) ) . '</strong><br><span class="description">' . esc_html( wp_parse_url( $b['url'], PHP_URL_HOST ) . ' · ' . $b['key'] ) . '</span></div><div class="cz-actions">';
			self::form( 'banner_check' );
			echo '<button class="button">' . esc_html__( 'Check now', 'consentzo' ) . '</button></form>';
			self::form( 'banner_switch' );
			self::toggle( ! empty( $b['on'] ), __( 'Show the banner', 'consentzo' ) );
			echo '</form></div></div><p class="description">' . esc_html__( "Its words, look and purposes are set in Consentzo, on the website's Banner page.", 'consentzo' ) . '</p>';
		}
		self::form( 'banner', array(), is_array( $b ) ? 'cz-top' : '' );
		echo '<label for="cz-tag">' . esc_html( is_array( $b ) ? __( 'Use another tag', 'consentzo' ) : __( "In Consentzo, open your website's Banner page, copy the tag, and paste it here.", 'consentzo' ) ) . '</label><textarea id="cz-tag" name="tag" rows="3" class="large-text code" placeholder="&lt;script src=&quot;https://…/banner.js&quot; data-site=&quot;cz_…&quot; async&gt;&lt;/script&gt;" required></textarea><p><button class="button button-primary">' . esc_html__( 'Put the banner on', 'consentzo' ) . '</button></p></form></div>';

		if ( Consentzo_Banner::on() ) {
			self::trackers();
		}
		echo '<div class="cz-card"><h2>' . esc_html__( 'For your footer and pages', 'consentzo' ) . '</h2><p>' . esc_html__( 'Visitors must be able to change their mind and to ask about their data. Put these where they will find them:', 'consentzo' ) . '</p><table class="cz-table"><tbody>';
		foreach ( array(
			'consentzo_choices' => __( 'A link that opens the cookie choices again', 'consentzo' ),
			'consentzo_notice'  => __( 'A link to your privacy notice, once you have published one in Consentzo', 'consentzo' ),
			'consentzo_rights'  => __( 'A link to ask for a copy, a correction or deletion of their data, or to complain', 'consentzo' ),
		) as $code => $about ) {
			echo '<tr><td><code>[' . esc_html( $code ) . ']</code></td><td>' . esc_html( $about ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/** What is held back until the visitor agrees. */
	private static function trackers() {
		$s     = Consentzo_Blocker::settings();
		$found = get_option( Consentzo_Blocker::FOUND, array() );
		$found = is_array( $found ) ? $found : array();
		$waits = array(
			'functional' => __( 'Functional', 'consentzo' ),
			'analytics'  => __( 'Analytics', 'consentzo' ),
			'marketing'  => __( 'Marketing', 'consentzo' ),
			'off'        => __( "Nothing: let it run", 'consentzo' ),
		);
		$row   = static function ( $id, $service ) use ( $s, $found, $waits ) {
			$now = isset( $s['purposes'][ $id ] ) ? $s['purposes'][ $id ] : $service['purpose'];
			echo '<tr><td><label for="cz-s-' . esc_attr( $id ) . '">' . esc_html( $service['name'] ) . '</label>' . ( isset( $found[ $id ] ) ? '<span class="description">' . esc_html( sprintf( /* translators: %s: a page */ __( 'Seen on %s', 'consentzo' ), $found[ $id ] ) ) . '</span>' : '' ) . '</td><td>';
			if ( 'mode' === $s['google'] && in_array( $id, Consentzo_Blocker::GOOGLE, true ) ) {
				echo '<span class="description">' . esc_html__( "Google's consent mode", 'consentzo' ) . '</span><input type="hidden" name="purpose[' . esc_attr( $id ) . ']" value="' . esc_attr( $now ) . '">';
			} else {
				echo '<select id="cz-s-' . esc_attr( $id ) . '" name="purpose[' . esc_attr( $id ) . ']">';
				foreach ( $waits as $k => $label ) {
					echo '<option value="' . esc_attr( $k ) . '"' . selected( $now, $k, false ) . '>' . esc_html( $label ) . '</option>';
				}
				echo '</select>';
			}
			echo '</td></tr>';
		};
		$head  = '<table class="cz-table"><thead><tr><th>' . esc_html__( 'Tracker', 'consentzo' ) . '</th><th>' . esc_html__( 'Waits for', 'consentzo' ) . '</th></tr></thead><tbody>';

		echo '<div class="cz-card"><h2>' . esc_html__( 'Trackers', 'consentzo' ) . '</h2>';
		self::form( 'blocker' );
		echo '<p><label class="cz-check"><input type="checkbox" name="on" value="1"' . checked( $s['on'], true, false ) . '> ' . esc_html__( 'Hold trackers and embeds back until the visitor agrees', 'consentzo' ) . '</label><span class="description">' . esc_html__( 'Your analytics will count fewer people: only those who agree. A held-back video or map says so, with a button to show it.', 'consentzo' ) . '</span></p>';
		$known = Consentzo_Blocker::services();
		$here  = array_intersect_key( $known, $found );
		if ( $here ) {
			echo $head; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			foreach ( $here as $id => $service ) {
				$row( $id, $service );
			}
			echo '</tbody></table>';
		} else {
			echo '<p>' . esc_html__( 'None seen yet. They are listed here as your pages are opened.', 'consentzo' ) . '</p>';
		}
		echo '<details><summary>' . esc_html__( 'The others Consentzo knows', 'consentzo' ) . '</summary>' . $head; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		foreach ( array_diff_key( $known, $here ) as $id => $service ) {
			$row( $id, $service );
		}
		echo '</tbody></table></details>';
		echo '<p><label for="cz-google">' . esc_html__( "Google's tags", 'consentzo' ) . '</label><select id="cz-google" name="google"><option value="wait">' . esc_html__( 'Wait until the visitor agrees (strictest)', 'consentzo' ) . '</option><option value="mode"' . selected( $s['google'], 'mode', false ) . '>' . esc_html__( 'Load at once in consent mode: Google counts people without cookies until they agree', 'consentzo' ) . '</option></select></p>';
		$more = array();
		foreach ( $s['more'] as $host => $purpose ) {
			$more[] = $host . ' ' . $purpose;
		}
		echo '<p><label for="cz-more">' . esc_html__( 'Hold these back too: an address and what it waits for, one to a line', 'consentzo' ) . '</label><textarea id="cz-more" name="more" rows="2" class="large-text code" placeholder="widget.example.com marketing">' . esc_textarea( implode( "\n", $more ) ) . '</textarea></p><p><button class="button button-primary">' . esc_html__( 'Save', 'consentzo' ) . '</button></p></form></div>';
	}

	private static function tab_leads() {
		$c = get_option( Consentzo_Api::OPTION );
		echo '<div class="cz-card"><h2>' . esc_html__( 'Connection to Deskzo', 'consentzo' ) . '</h2>';
		if ( is_array( $c ) ) {
			echo '<div class="cz-row"><div><strong>' . esc_html( $c['name'] ? $c['name'] : $c['key'] ) . '</strong> ';
			empty( $c['error'] ) ? self::pill( 'ok', __( 'Connected', 'consentzo' ) ) : self::pill( 'bad', __( 'Not working', 'consentzo' ) );
			/* translators: 1: the workspace's address, 2: how long ago */
			echo '<br><span class="description">' . esc_html( sprintf( __( '%1$s · checked %2$s ago', 'consentzo' ), wp_parse_url( $c['url'], PHP_URL_HOST ), human_time_diff( (int) $c['checked'] ) ) ) . '</span></div><div class="cz-actions">';
			self::form( 'check' );
			echo '<button class="button">' . esc_html__( 'Check now', 'consentzo' ) . '</button></form>';
			self::form( 'disconnect' );
			echo '<button class="button cz-danger">' . esc_html__( 'Disconnect', 'consentzo' ) . '</button></form></div></div><p class="description">' . esc_html__( 'Check now also brings any fields you have added in Deskzo since.', 'consentzo' ) . '</p>';
		}
		self::form( 'connect', array(), is_array( $c ) ? 'cz-top' : '' );
		echo '<label for="cz-code">' . esc_html( is_array( $c ) ? __( 'Connect with another key', 'consentzo' ) : __( 'In Deskzo, open Settings › Lead capture API, make a key for this website, and paste its connection code here.', 'consentzo' ) ) . '</label><div class="cz-paste"><input type="password" id="cz-code" name="code" class="regular-text code" autocomplete="off" required placeholder="dzc1_…"><button class="button button-primary">' . esc_html__( 'Connect', 'consentzo' ) . '</button></div></form></div>';

		if ( is_array( $c ) ) {
			$a = Consentzo_Alerts::settings();
			echo '<div class="cz-card"><h2>' . esc_html__( 'Tell me when something is wrong', 'consentzo' ) . '</h2>';
			self::form( 'alerts' );
			echo '<p><label class="cz-check"><input type="checkbox" name="on" value="1"' . checked( $a['on'], true, false ) . '> ' . esc_html__( "Email when enquiries aren't reaching Deskzo, or a form that is usually busy goes quiet", 'consentzo' ) . '</label></p><div class="cz-paste"><input type="email" name="to" class="regular-text" value="' . esc_attr( $a['to'] ) . '" aria-label="' . esc_attr__( 'Email to', 'consentzo' ) . '" required><button class="button">' . esc_html__( 'Save', 'consentzo' ) . '</button></div></form></div>';
		}

		$here = array();
		foreach ( Consentzo_Forms::all() as $f ) {
			$here[ $f['label'] ] = isset( $here[ $f['label'] ] ) ? $here[ $f['label'] ] + 1 : 1;
		}
		echo '<div class="cz-card"><h2>' . esc_html__( 'Forms found on this website', 'consentzo' ) . '</h2><table class="cz-table"><tbody>';
		foreach ( Consentzo_Forms::sources() as $key => $s ) {
			if ( ! in_array( $key, array( 'custom', 'whatsapp' ), true ) && call_user_func( $s['here'] ) ) {
				$n = isset( $here[ $s['label'] ] ) ? $here[ $s['label'] ] : 0;
				/* translators: %d: how many forms */
				echo '<tr><td>' . esc_html( $s['label'] ) . '</td><td>' . esc_html( sprintf( _n( '%d form', '%d forms', $n, 'consentzo' ), $n ) ) . ( isset( $s['help'] ) ? '<br><span class="description">' . esc_html( $s['help'] ) . '</span>' : '' ) . '</td></tr>';
			}
		}
		echo '</tbody></table></div>';
	}

	private static function tab_forms() {
		$c      = get_option( Consentzo_Api::OPTION );
		$counts = Consentzo_Store::counts();
		$forms  = Consentzo_Forms::all();
		echo '<div class="cz-card"><h2>' . esc_html__( 'Which forms send leads', 'consentzo' ) . '</h2>';
		if ( ! is_array( $c ) ) {
			echo '<p>' . esc_html__( 'Connect to Deskzo first, under Leads.', 'consentzo' ) . '</p>';
		}
		if ( ! $forms ) {
			echo '<p>' . esc_html__( 'No forms found. Consentzo works with Contact Form 7, Elementor Pro, WPForms, Gravity Forms, Ninja Forms, Fluent Forms, Formidable, Forminator, Divi and Bricks.', 'consentzo' ) . '</p></div>';
			self::whatsapp();
			return;
		}
		echo '<table class="cz-table"><thead><tr><th>' . esc_html__( 'Form', 'consentzo' ) . '</th><th>' . esc_html__( 'Last 30 days', 'consentzo' ) . '</th><th>' . esc_html__( 'Status', 'consentzo' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Fields', 'consentzo' ) . '</span></th><th>' . esc_html__( 'Send', 'consentzo' ) . '</th></tr></thead><tbody>';
		foreach ( $forms as $k => $f ) {
			$s = Consentzo_Forms::settings( $k );
			$n = isset( $counts[ $k ] ) ? $counts[ $k ] : array();
			echo '<tr><td><strong>' . esc_html( $f['name'] ) . '</strong><br><span class="description">' . esc_html( $f['label'] ) . '</span>';
			if ( ! empty( $f['double'] ) ) {
				echo '<br><span class="cz-warn">' . esc_html( $s['on'] ? __( 'This form also posts to Deskzo by its own Webhook action, so each enquiry makes two leads. Remove one of them.', 'consentzo' ) : __( 'Already posts to Deskzo by its own Webhook action. Remove that before you switch this on.', 'consentzo' ) ) . '</span>';
			}
			$reach = array_intersect( array_merge( array_values( $s['map'] + Consentzo_Forms::guesses( $f['fields'] ) ) ), array( 'email', 'phone' ) );
			if ( ! $reach ) {
				echo '<br><span class="cz-warn">' . esc_html__( 'No field is matched to Email or Phone, so its enquiries would be refused.', 'consentzo' ) . '</span>';
			}
			if ( ! empty( $f['atomic'] ) && $s['on'] && get_option( Consentzo_Sources::UNREAD ) ) {
				/* translators: %s: how long ago */
				echo '<br><span class="cz-warn">' . esc_html( sprintf( __( "%s ago an Atomic form was sent, but Elementor's answer couldn't be read, so that enquiry isn't in Deskzo. Look for it in Elementor's Submissions or its email. If this stays after another try, use Elementor's Form widget instead.", 'consentzo' ), human_time_diff( (int) get_option( Consentzo_Sources::UNREAD ) ) ) ) . '</span>';
			}
			// A Form turned into an atomic one keeps its place here, but its fields are new ones.
			if ( ! empty( $f['atomic'] ) && '' !== $s['when'] && ! in_array( $s['when'], array_column( $f['fields'], 'id' ), true ) ) {
				echo '<br><span class="cz-warn">' . esc_html__( 'It waits for a field that is no longer on the form, so nothing is sent. Open Match fields, choose again under Rules, and save.', 'consentzo' ) . '</span>';
			}
			foreach ( $f['fields'] as $field ) {
				if ( '' !== $s['when'] && $field['id'] === $s['when'] ) {
					/* translators: %s: the field */
					echo '<br><span class="description">' . esc_html( sprintf( 'consent' === $field['type'] ? __( 'Only when "%s" is ticked', 'consentzo' ) : __( 'Only when "%s" is filled in', 'consentzo' ), wp_trim_words( $field['label'], 8 ) ) ) . '</span>';
				}
			}
			echo '</td><td>' . ( isset( $n['sent'] ) ? (int) $n['sent'] : '–' ) . '</td><td>';
			if ( ! $s['on'] ) {
				self::pill( 'off', __( 'Off', 'consentzo' ) );
			} elseif ( ! empty( $n['waiting'] ) ) {
				/* translators: %d: how many */
				self::pill( 'wait', sprintf( __( '%d waiting', 'consentzo' ), $n['waiting'] ) );
			} elseif ( ! is_array( $c ) ) {
				self::pill( 'bad', __( 'Not connected', 'consentzo' ) );
			} else {
				self::pill( 'ok', __( 'Sending', 'consentzo' ) );
			}
			echo '</td><td><a href="' . esc_url( self::url( array( 'tab' => 'forms', 'form' => $k ) ) ) . '">' . esc_html__( 'Match fields', 'consentzo' ) . '</a></td><td>';
			self::form( 'form_switch', array( 'form' => $k ) );
			/* translators: %s: the form's name */
			self::toggle( $s['on'], sprintf( __( 'Send leads from %s', 'consentzo' ), $f['name'] ) );
			echo '</form></td></tr>';
		}
		echo '</tbody></table></div>';
		self::whatsapp();
	}

	private static function whatsapp() {
		$s   = Consentzo_WhatsApp::settings();
		$row = static function ( $id, $label, $value, $hint = '' ) {
			echo '<tr><td><label for="cz-w-' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></td><td><input id="cz-w-' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" class="regular-text" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $hint ) . '"></td></tr>';
		};
		echo '<div class="cz-card"><h2>' . esc_html__( 'WhatsApp button that keeps the lead', 'consentzo' ) . '</h2><p>' . esc_html__( 'Asks for a name and number, sends them to Deskzo with the page and the campaign, then opens WhatsApp.', 'consentzo' ) . '</p>';
		self::form( 'whatsapp' );
		echo '<p><label class="cz-check"><input type="checkbox" name="on" value="1"' . checked( $s['on'], true, false ) . '> ' . esc_html__( 'Show it on every page', 'consentzo' ) . '</label></p><table class="cz-table"><tbody>';
		$row( 'number', __( 'Your WhatsApp number', 'consentzo' ), $s['number'] ? '+' . $s['number'] : '', '+91 98765 43210' );
		$row( 'title', __( 'Heading', 'consentzo' ), $s['title'] );
		$row( 'text', __( 'WhatsApp opens with', 'consentzo' ), $s['text'] );
		$row( 'agree', __( 'Words beside a box to tick', 'consentzo' ), $s['agree'], __( 'Send me offers on WhatsApp', 'consentzo' ) );
		echo '<tr><td><label for="cz-w-side">' . esc_html__( 'Corner', 'consentzo' ) . '</label></td><td><select id="cz-w-side" name="side"><option value="left">' . esc_html__( 'Bottom left', 'consentzo' ) . '</option><option value="right"' . selected( $s['side'], 'right', false ) . '>' . esc_html__( 'Bottom right', 'consentzo' ) . '</option></select></td></tr></tbody></table><p><button class="button">' . esc_html__( 'Save', 'consentzo' ) . '</button></p></form></div>';
	}

	private static function match_fields( $k ) {
		$f = Consentzo_Forms::get( $k );
		if ( ! $f ) {
			echo '<div class="cz-card"><p>' . esc_html__( 'This form is no longer on the website.', 'consentzo' ) . '</p></div>';
			return;
		}
		$s   = Consentzo_Forms::settings( $k );
		$map = $s['map'] + Consentzo_Forms::guesses( $f['fields'] );
		echo '<p><a href="' . esc_url( self::url( array( 'tab' => 'forms' ) ) ) . '">← ' . esc_html__( 'All forms', 'consentzo' ) . '</a></p>';
		self::form( 'form_save', array( 'form' => $k ) );
		echo '<div class="cz-card"><h2>' . esc_html( $f['name'] ) . ' <span class="description">' . esc_html( $f['label'] ) . '</span>' . ( $f['edit'] ? ' <a class="cz-small" href="' . esc_url( $f['edit'] ) . '">' . esc_html__( 'Edit the form', 'consentzo' ) . '</a>' : '' ) . '</h2><table class="cz-table"><thead><tr><th>' . esc_html__( 'On the form', 'consentzo' ) . '</th><th>' . esc_html__( 'In Deskzo', 'consentzo' ) . '</th></tr></thead><tbody>';
		$targets = Consentzo_Forms::targets();
		foreach ( $f['fields'] as $i => $field ) {
			$now = isset( $map[ $field['id'] ] ) ? $map[ $field['id'] ] : 'note';
			// A field since removed in Deskzo: its answer goes into the message, and so it says here.
			$now = in_array( true, array_map( static function ( $list ) use ( $now ) { return isset( $list[ $now ] ); }, $targets ), true ) ? $now : 'note';
			echo '<tr><td><label for="cz-f' . (int) $i . '">' . esc_html( wp_trim_words( $field['label'], 14 ) ) . '</label></td><td><select id="cz-f' . (int) $i . '" name="map[' . (int) $i . ']">';
			foreach ( $targets as $group => $list ) {
				echo '<optgroup label="' . esc_attr( $group ) . '">';
				foreach ( $list as $to => $label ) {
					echo '<option value="' . esc_attr( $to ) . '"' . selected( $now, $to, false ) . '>' . esc_html( $label ) . '</option>';
				}
				echo '</optgroup>';
			}
			echo '</select></td></tr>';
		}
		echo '</tbody></table><p class="description">' . esc_html__( "The page's address and its campaign tags are added by themselves. Files aren't sent.", 'consentzo' ) . '</p></div>';

		echo '<div class="cz-card"><h2>' . esc_html__( 'Rules', 'consentzo' ) . '</h2><table class="cz-table"><tbody><tr><td><label for="cz-when">' . esc_html__( 'Only send when', 'consentzo' ) . '</label></td><td><select id="cz-when" name="when"><option value="">' . esc_html__( 'Always', 'consentzo' ) . '</option>';
		foreach ( $f['fields'] as $field ) {
			/* translators: %s: the field */
			echo '<option value="' . esc_attr( $field['id'] ) . '"' . selected( $s['when'], $field['id'], false ) . '>' . esc_html( sprintf( 'consent' === $field['type'] ? __( '"%s" is ticked', 'consentzo' ) : __( '"%s" is filled in', 'consentzo' ), wp_trim_words( $field['label'], 10 ) ) ) . '</option>';
		}
		echo '</select></td></tr><tr><td><label for="cz-title">' . esc_html__( "The lead's title", 'consentzo' ) . '</label></td><td><select id="cz-title" name="title"><option value="">' . esc_html__( 'From Product interest', 'consentzo' ) . '</option><option value="form"' . selected( $s['title'], 'form', false ) . '>' . esc_html__( "The form's name", 'consentzo' ) . '</option>';
		foreach ( $f['fields'] as $field ) {
			/* translators: %s: the field */
			echo '<option value="' . esc_attr( $field['id'] ) . '"' . selected( $s['title'], $field['id'], false ) . '>' . esc_html( sprintf( __( 'From "%s"', 'consentzo' ), wp_trim_words( $field['label'], 10 ) ) ) . '</option>';
		}
		echo '</select></td></tr>';
		// Two rows, and one more than are filled.
		$fixed = array_merge( array_map( null, array_keys( $s['fixed'] ), array_values( $s['fixed'] ) ), array( array( '', '' ), array( '', '' ) ) );
		foreach ( array_slice( $fixed, 0, max( 2, count( $s['fixed'] ) + 1 ) ) as $i => $x ) {
			echo '<tr><td>' . ( 0 === $i ? esc_html__( 'Always send too', 'consentzo' ) . '<br><span class="description">' . esc_html__( "Used when the visitor doesn't give one", 'consentzo' ) . '</span>' : '' ) . '</td><td class="cz-two"><select name="fixed_to[' . (int) $i . ']" aria-label="' . esc_attr__( 'Field in Deskzo', 'consentzo' ) . '"><option value="">' . esc_html__( 'Choose a field', 'consentzo' ) . '</option>';
			foreach ( $targets as $group => $list ) {
				$list = array_diff_key( $list, array_flip( self::NOT_FIXED ) );
				if ( $list ) {
					echo '<optgroup label="' . esc_attr( $group ) . '">';
					foreach ( $list as $to => $label ) {
						echo '<option value="' . esc_attr( $to ) . '"' . selected( $x[0], $to, false ) . '>' . esc_html( $label ) . '</option>';
					}
					echo '</optgroup>';
				}
			}
			echo '</select><input name="fixed_value[' . (int) $i . ']" value="' . esc_attr( $x[1] ) . '" aria-label="' . esc_attr__( 'Value', 'consentzo' ) . '"></td></tr>';
		}
		echo '</tbody></table><p><button class="button button-primary">' . esc_html__( 'Save', 'consentzo' ) . '</button> ';
		if ( get_option( Consentzo_Api::OPTION ) ) {
			echo '<button class="button" name="test" value="1">' . esc_html__( 'Save and send a test lead', 'consentzo' ) . '</button> <span class="description">' . esc_html__( 'The test makes a real lead in Deskzo, marked as a test.', 'consentzo' ) . '</span>';
		}
		echo '</p></div></form>';

		if ( Consentzo_Past::can( $f ) && get_option( Consentzo_Api::OPTION ) ) {
			$n = count( Consentzo_Past::unsent( $f ) );
			echo '<div class="cz-card"><h2>' . esc_html__( 'Past enquiries', 'consentzo' ) . '</h2>';
			if ( $n ) {
				/* translators: 1: how many, 2: the form plugin, 3: how many days */
				echo '<p>' . esc_html( sprintf( _n( '%2$s has %1$d enquiry from the last %3$d days that this plugin hasn\'t sent.', '%2$s has %1$d enquiries from the last %3$d days that this plugin hasn\'t sent.', $n, 'consentzo' ), $n, $f['label'], Consentzo_Past::DAYS ) ) . '</p>';
				self::form( 'past', array( 'form' => $k ) );
				/* translators: %d: how many */
				echo '<button class="button">' . esc_html( sprintf( _n( 'Send %d past enquiry', 'Send %d past enquiries', $n, 'consentzo' ), $n ) ) . '</button> <span class="description">' . esc_html__( 'Each becomes a lead with the date it was sent on. Save your matching first.', 'consentzo' ) . '</span></form>';
			} else {
				echo '<p>' . esc_html__( 'Nothing left to send.', 'consentzo' ) . '</p>';
			}
			echo '</div>';
		}
	}

	private static function tab_shop() {
		$s = Consentzo_Shop::settings();
		echo '<div class="cz-card"><h2>' . esc_html__( 'Consent at checkout', 'consentzo' ) . '</h2><p>' . esc_html__( 'Ask customers what they agree to, in the words you wrote in Consentzo. The boxes are never ticked beforehand, and nobody has to tick one to buy. What a customer ticks goes into your consent record, with the words they saw.', 'consentzo' ) . '</p>';
		if ( $s['key'] ) {
			echo '<div class="cz-row"><div><strong>' . esc_html( wp_parse_url( $s['url'], PHP_URL_HOST ) ) . '</strong> ';
			$s['error'] ? self::pill( 'bad', __( 'Not working', 'consentzo' ) ) : self::pill( 'ok', __( 'Connected', 'consentzo' ) );
			/* translators: %s: how long ago */
			echo '<br><span class="' . ( $s['error'] ? 'cz-warn' : 'description' ) . '">' . esc_html( $s['error'] ? $s['error'] : sprintf( __( 'Checked %s ago', 'consentzo' ), human_time_diff( (int) $s['checked'] ) ) ) . '</span></div><div class="cz-actions">';
			self::form( 'shop_check' );
			echo '<button class="button">' . esc_html__( 'Check now', 'consentzo' ) . '</button></form>';
			self::form( 'shop_forget' );
			echo '<button class="button cz-danger">' . esc_html__( 'Disconnect', 'consentzo' ) . '</button></form></div></div>';
			self::form( 'shop_ask', array(), 'cz-top' );
			if ( $s['purposes'] ) {
				echo '<table class="cz-table"><tbody>';
				foreach ( $s['purposes'] as $k => $p ) {
					$langs = array();
					$text  = '';
					foreach ( $p['words'] as $w ) {
						if ( $w['now'] ) {
							$langs[] = $w['lang'];
							$text    = '' === $text || 'en' === $w['lang'] ? $w['text'] : $text;
						}
					}
					echo '<tr><td><label class="cz-check"><input type="checkbox" name="ask[]" value="' . esc_attr( $k ) . '"' . checked( in_array( $k, $s['ask'], true ), true, false ) . '> ' . esc_html( $p['name'] ) . '</label><span class="description">' . esc_html( $text ) . '</span>';
					/* translators: %s: language codes, such as en, hi */
					echo '<br><span class="description">' . esc_html( sprintf( __( 'Languages: %s', 'consentzo' ), implode( ', ', $langs ) ) . ( $p['adults'] ? ' · ' . __( 'Never counts for anybody under 18', 'consentzo' ) : '' ) ) . '</span></td></tr>';
				}
				echo '</tbody></table><p><label class="cz-check"><input type="checkbox" name="on" value="1"' . checked( $s['on'], true, false ) . '> ' . esc_html__( 'Show these at checkout', 'consentzo' ) . '</label></p><p><button class="button button-primary">' . esc_html__( 'Save', 'consentzo' ) . '</button></p>';
				if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
					echo '<p class="cz-warn">' . esc_html__( 'This WooCommerce is older than 8.9, so the boxes show only on the classic checkout, not on the block one.', 'consentzo' ) . '</p>';
				}
			} else {
				echo '<p>' . esc_html__( 'Consentzo has nothing to ask yet. Add a purpose there under Consents, or take one from an industry pack, then press Check now.', 'consentzo' ) . '</p>';
			}
			echo '</form>';
		}
		$c = get_option( Consentzo_Api::OPTION );
		self::form( 'shop_connect', array(), $s['key'] ? 'cz-top' : '' );
		echo '<p>' . esc_html( $s['key'] ? __( 'Connect with another key', 'consentzo' ) : __( 'In Deskzo, open Settings › Developers & API and make a key that may read and write consents. Paste it here with the address of your workspace.', 'consentzo' ) ) . '</p><p><label for="cz-url">' . esc_html__( "Your workspace's address", 'consentzo' ) . '</label><input id="cz-url" name="url" class="regular-text code" required placeholder="https://…" value="' . esc_attr( $s['url'] ? $s['url'] : ( is_array( $c ) ? $c['url'] : '' ) ) . '"></p><label for="cz-key">' . esc_html__( 'API key', 'consentzo' ) . '</label><div class="cz-paste"><input type="password" id="cz-key" name="key" class="regular-text code" autocomplete="off" required placeholder="dzk_…"><button class="button button-primary">' . esc_html__( 'Connect', 'consentzo' ) . '</button></div></form></div>';

		echo '<div class="cz-card"><h2>' . esc_html__( 'Orders in Deskzo', 'consentzo' ) . '</h2><p>' . esc_html__( "An order can be sent as a lead, with the customer, the items, the total and where they came from. Orders that weren't paid for within an hour can be sent too, so somebody can call. Both are off until you switch them on.", 'consentzo' ) . '</p>';
		if ( ! is_array( $c ) ) {
			echo '<p>' . esc_html__( 'Connect to Deskzo first, under Leads.', 'consentzo' ) . '</p></div>';
			return;
		}
		echo '<table class="cz-table"><tbody>';
		foreach ( Consentzo_Shop::forms() as $id => $f ) {
			$k  = Consentzo_Shop::SOURCE . ':' . $id;
			$on = Consentzo_Forms::settings( $k )['on'];
			echo '<tr><td><strong>' . esc_html( $f['name'] ) . '</strong></td><td><a href="' . esc_url( self::url( array( 'tab' => 'forms', 'form' => $k ) ) ) . '">' . esc_html__( 'Match fields', 'consentzo' ) . '</a></td><td>';
			self::form( 'form_switch', array( 'form' => $k, 'from' => 'shop' ) );
			/* translators: %s: the form's name */
			self::toggle( $on, sprintf( __( 'Send leads from %s', 'consentzo' ), $f['name'] ) );
			echo '</form></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	private static function tab_activity() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which rows to show.
		$state = isset( $_GET['state'] ) ? sanitize_key( $_GET['state'] ) : '';
		$page  = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
		// phpcs:enable
		$states = array(
			''        => __( 'All', 'consentzo' ),
			'sent'    => __( 'Sent', 'consentzo' ),
			'waiting' => __( 'Waiting', 'consentzo' ),
			'refused' => __( 'Refused', 'consentzo' ),
		);
		$state  = isset( $states[ $state ] ) ? $state : '';
		$rows   = Consentzo_Store::rows( $state, $page );
		$links  = array();
		foreach ( $states as $k => $label ) {
			$links[] = '<a href="' . esc_url( self::url( array_filter( array( 'tab' => 'activity', 'state' => $k ) ) ) ) . '"' . ( $k === $state ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '<div class="cz-card"><h2>' . esc_html__( 'What was sent', 'consentzo' ) . '</h2><p class="cz-filter">' . implode( ' | ', $links ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'Nothing here yet.', 'consentzo' ) . '</p></div>';
			return;
		}
		$kinds = array(
			'sent'    => array( 'ok', __( 'Sent', 'consentzo' ) ),
			'waiting' => array( 'wait', __( 'Waiting', 'consentzo' ) ),
			'refused' => array( 'bad', __( 'Refused', 'consentzo' ) ),
		);
		echo '<table class="cz-table"><thead><tr><th>' . esc_html__( 'Time', 'consentzo' ) . '</th><th>' . esc_html__( 'Form', 'consentzo' ) . '</th><th>' . esc_html__( 'Result', 'consentzo' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Actions', 'consentzo' ) . '</span></th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr><td>' . esc_html( get_date_from_gmt( $r->created_at, 'j M, H:i' ) ) . '</td><td>' . esc_html( $r->form_name ) . '</td><td>';
			self::pill( $kinds[ $r->state ][0], $kinds[ $r->state ][1] );
			echo ' ' . esc_html( trim( $r->note . ( $r->reference ? ' · ' . $r->reference : '' ) ) );
			if ( 'waiting' === $r->state && $r->next_at && strtotime( $r->next_at . ' UTC' ) > time() ) {
				/* translators: %s: a length of time */
				echo ' <span class="description">' . esc_html( sprintf( __( 'Next try in %s.', 'consentzo' ), human_time_diff( time(), strtotime( $r->next_at . ' UTC' ) ) ) ) . '</span>';
			}
			echo '</td><td class="cz-actions">';
			if ( 'sent' !== $r->state && $r->payload ) {
				self::form( 'again', array( 'id' => $r->id ) );
				echo '<button class="button button-small">' . esc_html( 'waiting' === $r->state ? __( 'Send now', 'consentzo' ) : __( 'Try again', 'consentzo' ) ) . '</button></form>';
				self::form( 'remove', array( 'id' => $r->id ) );
				echo '<button class="button button-small cz-danger">' . esc_html__( 'Delete', 'consentzo' ) . '</button></form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		if ( $page > 1 || count( $rows ) === 50 ) {
			echo '<p>' . ( $page > 1 ? '<a class="button" href="' . esc_url( self::url( array( 'tab' => 'activity', 'state' => $state, 'paged' => $page - 1 ) ) ) . '">' . esc_html__( 'Newer', 'consentzo' ) . '</a> ' : '' ) . ( count( $rows ) === 50 ? '<a class="button" href="' . esc_url( self::url( array( 'tab' => 'activity', 'state' => $state, 'paged' => $page + 1 ) ) ) . '">' . esc_html__( 'Older', 'consentzo' ) . '</a>' : '' ) . '</p>';
		}
		echo '<p class="description">' . esc_html__( "Kept for 30 days. An enquiry that can't be sent is tried again for two days. What the visitor wrote is kept only until Deskzo has it.", 'consentzo' ) . '</p></div>';
	}
}
