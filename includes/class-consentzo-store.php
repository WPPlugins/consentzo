<?php
/**
 * What was sent, what is waiting and what was refused: one row for each enquiry, and the sending of them.
 *
 * @package Consentzo
 */

defined( 'ABSPATH' ) || exit;

/**
 * An enquiry is written down before it is sent, so nothing is lost when Deskzo can't be reached. What the visitor wrote
 * is kept sealed, and only until Deskzo has it; the row itself (time, form, result) goes after 30 days.
 */
final class Consentzo_Store {

	const DB        = '2';
	const KEEP_DAYS = 30;
	const TRY_HOURS = 48;
	const CRON      = 'consentzo_send_waiting';

	/** Minutes until each next try; the last repeats. */
	const TRIES = array( 5, 15, 60, 180, 360, 720 );

	private static $now = array();

	public static function hooks() {
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
		add_action( self::CRON, array( __CLASS__, 'send_waiting' ) );
		add_action( 'init', array( __CLASS__, 'ready' ) );
		add_action( 'wp_ajax_consentzo_deliver', array( __CLASS__, 'deliver_asked' ) );
		add_action( 'wp_ajax_nopriv_consentzo_deliver', array( __CLASS__, 'deliver_asked' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
	}

	public static function schedules( $s ) {
		$s['consentzo_five_minutes'] = array(
			'interval' => 300,
			'display'  => 'Every five minutes (Consentzo)',
		);
		return $s;
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'consentzo_sends';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			'CREATE TABLE ' . self::table() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  source varchar(20) NOT NULL,
  form_id varchar(100) NOT NULL,
  form_name varchar(200) NOT NULL,
  external_id varchar(100) NOT NULL,
  state varchar(10) NOT NULL,
  note text NOT NULL,
  reference varchar(40) NOT NULL DEFAULT '',
  payload longtext,
  attempts int(11) NOT NULL DEFAULT 0,
  next_at datetime DEFAULT NULL,
  locked_until datetime DEFAULT NULL,
  past tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY external_id (external_id),
  KEY state_next (state,next_at),
  KEY created_at (created_at)
) " . $wpdb->get_charset_collate() . ';'
		);
		Consentzo_Banner::carry_over();
		update_option( 'consentzo_db', self::DB, true );
	}

	/** A website of a network, or one updated in place, never ran the activation: its table is made on first sight. */
	public static function ready() {
		if ( self::DB !== get_option( 'consentzo_db' ) ) {
			self::install();
		}
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 300, 'consentzo_five_minutes', self::CRON );
		}
	}

	public static function stop() {
		wp_clear_scheduled_hook( self::CRON );
	}

	private static function at( $seconds = 0 ) {
		return gmdate( 'Y-m-d H:i:s', time() + $seconds );
	}

	/** Writes an enquiry down, and sends it once this page has been answered. */
	public static function add( $source, $form_id, $form_name, array $payload, $state = 'waiting', $note = '', $past = false ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$made = $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (created_at, source, form_id, form_name, external_id, state, note, payload, next_at, past) VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %d)',
				self::table(),
				self::at(),
				$source,
				substr( $form_id, 0, 100 ),
				mb_substr( $form_name, 0, 200 ),
				$payload['external_id'],
				$state,
				$note,
				Consentzo_Api::seal( wp_json_encode( $payload ) ),
				self::at(),
				$past
			)
		);
		// Nothing made: this same enquiry is already here (a form plugin telling us twice).
		if ( ! $made || 'waiting' !== $state || $past ) {
			return (bool) $made;
		}
		if ( ! self::$now ) {
			add_action( 'shutdown', array( __CLASS__, 'send_now' ), PHP_INT_MAX );
		}
		self::$now[] = (int) $wpdb->insert_id;
		return true;
	}

	/**
	 * The visitor never waits for Deskzo. Where the server can finish their page first, the sending goes on after it;
	 * where it can't (Apache's own PHP), this website asks itself to do it in another request. If that can't be reached
	 * either, the timer sends it within five minutes.
	 */
	public static function send_now() {
		$ids       = self::$now;
		self::$now = array();
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		} elseif ( ! wp_doing_cron() && 'cli' !== PHP_SAPI ) {
			foreach ( $ids as $id ) {
				wp_remote_post(
					admin_url( 'admin-ajax.php' ),
					array(
						'blocking'  => false,
						'timeout'   => 0.01,
						'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress's own, for a website calling itself.
						'body'      => array(
							'action' => 'consentzo_deliver',
							'id'     => $id,
							'sign'   => self::sign( $id ),
						),
					)
				);
			}
			return;
		}
		array_map( array( __CLASS__, 'deliver' ), $ids );
	}

	private static function sign( $id ) {
		return hash_hmac( 'sha256', 'consentzo_deliver|' . $id, wp_salt( 'nonce' ) );
	}

	/** This website asking itself to send one: signed, so nobody else can. */
	public static function deliver_asked() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- signed instead: there is no person behind it.
		$id   = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		$sign = isset( $_POST['sign'] ) && is_string( $_POST['sign'] ) ? sanitize_text_field( wp_unslash( $_POST['sign'] ) ) : '';
		// phpcs:enable
		if ( ! $id || ! hash_equals( self::sign( $id ), $sign ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		ignore_user_abort( true );
		self::deliver( $id );
		wp_die( '', '', array( 'response' => 204 ) );
	}

	/** Every five minutes: what is due, and what is old. */
	public static function send_waiting() {
		global $wpdb;
		Consentzo_Alerts::check();
		Consentzo_Shop::keep_fresh();
		// Enquiries and consents each have a key of their own, so one that stops doesn't hold up the other.
		foreach ( array( false, true ) as $consents ) {
			$ids = $consents
				? $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE state = 'waiting' AND next_at <= %s AND form_id = %s ORDER BY id LIMIT 40", self::table(), self::at(), Consentzo_Shop::CONSENT ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				: $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE state = 'waiting' AND next_at <= %s AND form_id <> %s ORDER BY past, id LIMIT 40", self::table(), self::at(), Consentzo_Shop::CONSENT ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			foreach ( $ids as $id ) {
				$r = self::deliver( (int) $id );
				if ( $r && $r['down'] ) {
					break;
				}
			}
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', self::table(), self::at( -self::KEEP_DAYS * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Sends one waiting enquiry. Null when another request has it, or it isn't waiting. */
	public static function deliver( $id ) {
		global $wpdb;
		$t = self::table();
		// Taken first, so the timer and a person pressing Send now can't both send it. Deskzo would drop the second anyway.
		if ( ! $wpdb->query( $wpdb->prepare( "UPDATE %i SET locked_until = %s, attempts = attempts + 1 WHERE id = %d AND state = 'waiting' AND (locked_until IS NULL OR locked_until < %s)", $t, self::at( 60 ), $id, self::at() ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return null;
		}
		$row     = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $t, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$payload = json_decode( Consentzo_Api::open( $row->payload ), true );
		if ( ! is_array( $payload ) ) {
			self::finish( $id, 'refused', __( "This website's security keys changed, so what was written can't be read any more.", 'consentzo' ), '', null );
			return null;
		}
		$consent = isset( $payload['purpose'], $payload['decision'] );
		$r       = $consent ? Consentzo_Shop::send( $payload ) : Consentzo_Api::send( $payload );
		// A detail Deskzo can't use (a PIN code with a digit missing) goes into the message instead of losing the lead.
		for ( $i = 0; $i < 3 && ! $consent && 'refused' === $r['state']; $i++ ) {
			$less = Consentzo_Forms::set_aside( $payload, $r['fields'] );
			if ( ! $less ) {
				break;
			}
			$payload = $less;
			$r       = Consentzo_Api::send( $payload );
		}

		if ( 'waiting' !== $r['state'] ) {
			self::finish( $id, $r['state'], $r['note'], $r['reference'], 'sent' === $r['state'] ? null : $payload );
			return $r;
		}
		$wait = max( $r['after'], 60 * self::TRIES[ min( max( 0, (int) $row->attempts - 1 ), count( self::TRIES ) - 1 ) ] );
		if ( strtotime( $row->created_at . ' UTC' ) + self::TRY_HOURS * HOUR_IN_SECONDS < time() + $wait ) {
			/* translators: %s: the last reason */
			self::finish( $id, 'refused', sprintf( __( 'Given up after two days. %s', 'consentzo' ), $r['note'] ), '', $payload );
			return $r;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			$t,
			array(
				'note'         => $r['note'],
				'next_at'      => self::at( $wait ),
				'locked_until' => null,
			),
			array( 'id' => $id )
		);
		return $r;
	}

	private static function finish( $id, $state, $note, $reference, $payload ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			self::table(),
			array(
				'state'        => $state,
				'note'         => $note,
				'reference'    => substr( $reference, 0, 40 ),
				'payload'      => $payload ? Consentzo_Api::seal( wp_json_encode( $payload ) ) : null,
				'next_at'      => null,
				'locked_until' => null,
			),
			array( 'id' => $id )
		);
	}

	/** Puts a refused enquiry back in the queue, or takes a waiting one now. */
	public static function again( $id ) {
		global $wpdb;
		// Its two days start again too, or it would be given up on at once. (MySQL sets these in order: the date, then the state.)
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET created_at = IF(state = 'refused', %s, created_at), state = 'waiting', attempts = 0 WHERE id = %d AND payload IS NOT NULL", self::table(), self::at(), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return self::deliver( $id );
	}

	public static function remove( $id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Which of these ids are here already. */
	public static function known( array $external_ids ) {
		global $wpdb;
		$out = array();
		foreach ( array_chunk( $external_ids, 200 ) as $some ) {
			$out = array_merge( $out, $wpdb->get_col( $wpdb->prepare( 'SELECT external_id FROM %i WHERE external_id IN (' . implode( ',', array_fill( 0, count( $some ), '%s' ) ) . ')', array_merge( array( self::table() ), $some ) ) ) ); // phpcs:ignore WordPress.DB
		}
		return $out;
	}

	/** Rows for Consentzo › Activity, newest first. */
	public static function rows( $state = '', $page = 1, $each = 50 ) {
		global $wpdb;
		$from = max( 0, $page - 1 ) * $each;
		return $state
			? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE state = %s ORDER BY id DESC LIMIT %d OFFSET %d', self::table(), $state, $each, $from ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			: $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', self::table(), $each, $from ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** How many rows each form has in each state: "source:form" => state => count. */
	public static function counts() {
		global $wpdb;
		$out = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT source, form_id, state, COUNT(*) AS n FROM %i GROUP BY source, form_id, state', self::table() ) ) as $r ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$out[ $r->source . ':' . $r->form_id ][ $r->state ] = (int) $r->n;
		}
		return $out;
	}

	/** Enquiries stuck for an hour or more. */
	public static function stuck() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE state = 'waiting' AND past = 0 AND created_at < %s", self::table(), self::at( -HOUR_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function refused_since( $time ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE state = 'refused' AND created_at > %s", self::table(), gmdate( 'Y-m-d H:i:s', $time ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** How often each form is sent: "source:form" => n, first, last, name. Past enquiries brought in don't count. */
	public static function rhythm() {
		global $wpdb;
		$out = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT source, form_id, MAX(form_name) AS name, COUNT(*) AS n, MIN(created_at) AS first, MAX(created_at) AS last FROM %i WHERE past = 0 GROUP BY source, form_id', self::table() ) ) as $r ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$out[ $r->source . ':' . $r->form_id ] = array(
				'n'     => (int) $r->n,
				'first' => strtotime( $r->first . ' UTC' ),
				'last'  => strtotime( $r->last . ' UTC' ),
				'name'  => $r->name,
			);
		}
		return $out;
	}

	// ── WordPress's own export and erase tools ──

	public static function exporters( $list ) {
		$list['consentzo'] = array(
			'exporter_friendly_name' => 'Consentzo',
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $list;
	}

	public static function erasers( $list ) {
		$list['consentzo'] = array(
			'eraser_friendly_name' => 'Consentzo',
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $list;
	}

	/** The unsent enquiries from an email address, a page at a time; what was sent is no longer here. */
	private static function of( $email, $page ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, created_at, form_name, payload FROM %i WHERE payload IS NOT NULL ORDER BY id LIMIT 200 OFFSET %d', self::table(), 200 * ( max( 1, (int) $page ) - 1 ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$mine = array();
		foreach ( $rows as $r ) {
			$p = json_decode( Consentzo_Api::open( $r->payload ), true );
			if ( isset( $p['email'] ) && 0 === strcasecmp( $p['email'], $email ) ) {
				$r->payload = $p;
				$mine[]     = $r;
			}
		}
		return array( $mine, count( $rows ) < 200 );
	}

	public static function export( $email, $page = 1 ) {
		list( $rows, $done ) = self::of( $email, $page );
		$data                = array();
		foreach ( $rows as $r ) {
			$items = array(
				array(
					'name'  => __( 'Form', 'consentzo' ),
					'value' => $r->form_name,
				),
			);
			foreach ( $r->payload as $k => $v ) {
				$items[] = array(
					'name'  => $k,
					'value' => is_array( $v ) ? wp_json_encode( $v ) : $v,
				);
			}
			$data[] = array(
				'group_id'    => 'consentzo',
				'group_label' => __( 'Enquiries waiting to be sent to Deskzo', 'consentzo' ),
				'item_id'     => 'consentzo-' . $r->id,
				'data'        => $items,
			);
		}
		return compact( 'data', 'done' );
	}

	public static function erase( $email, $page = 1 ) {
		// Found first, then deleted: deleting as it goes would shift the pages.
		$found = array();
		do {
			list( $rows, $last ) = self::of( $email, $page++ );
			$found               = array_merge( $found, wp_list_pluck( $rows, 'id' ) );
		} while ( ! $last );
		array_map( array( __CLASS__, 'remove' ), array_map( 'intval', $found ) );
		return array(
			'items_removed'  => (bool) $found,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
