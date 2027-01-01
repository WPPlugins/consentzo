<?php
/**
 * The enquiries a form plugin kept from before the form was switched on.
 *
 * @package Consentzo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Each is given the id it would have had when it was sent, from the form plugin's own number for it. So one sent in the
 * last 30 days is known here. Older ones are offered only from before the form was first switched on, since the rest went
 * as they came.
 */
final class Consentzo_Past {

	const DAYS = 90;
	const MOST = 500;

	/** Form plugins that keep enquiries where they can be read. Contact Form 7 and WPForms Lite don't. */
	private static function readers() {
		return array(
			'fluent'     => array( __CLASS__, 'fluent' ),
			'formidable' => array( __CLASS__, 'formidable' ),
			'forminator' => array( __CLASS__, 'forminator' ),
			'ninja'      => array( __CLASS__, 'ninja' ),
			'gravity'    => array( __CLASS__, 'gravity' ),
		);
	}

	public static function can( array $form ) {
		return isset( self::readers()[ $form['source'] ] );
	}

	/** What this plugin hasn't sent, newest first: entry, when, page and fields. */
	public static function unsent( array $form ) {
		$since = time() - self::DAYS * DAY_IN_SECONDS;
		$all   = call_user_func( self::readers()[ $form['source'] ], $form['id'], $since );
		$k     = $form['source'] . ':' . $form['id'];
		$s     = Consentzo_Forms::settings( $k );
		// How far back the queue still remembers, less a day.
		$sure  = time() - ( Consentzo_Store::KEEP_DAYS - 1 ) * DAY_IN_SECONDS;
		$ids   = array();
		$maybe = array();
		foreach ( $all as $e ) {
			$clean = Consentzo_Forms::clean( $e['fields'] );
			if ( $e['when'] >= $since && $e['when'] > $s['past'] && ( $e['when'] > $sure || ! $s['first'] || $e['when'] < $s['first'] ) && Consentzo_Forms::wanted( $s, $clean ) ) {
				$maybe[] = $e;
				$ids[]   = Consentzo_Forms::external_id( $k, $e['entry'], $clean );
			}
		}
		$known = array_flip( $ids ? Consentzo_Store::known( $ids ) : array() );
		return array_values( array_filter( $maybe, static function ( $i ) use ( $ids, $known ) {
			return ! isset( $known[ $ids[ $i ] ] );
		}, ARRAY_FILTER_USE_KEY ) );
	}

	/** Puts them in the queue, oldest first; the timer sends 40 at a time. How many. */
	public static function send( array $form ) {
		$n    = 0;
		$last = 0;
		foreach ( array_reverse( self::unsent( $form ) ) as $e ) {
			$last = max( $last, $e['when'] );
			if ( Consentzo_Forms::past( $form['source'], $form['id'], $form['name'], $e['fields'], $e['entry'], $e['when'], $e['page'] ) ) {
				++$n;
			}
		}
		if ( $last ) {
			$k         = $form['source'] . ':' . $form['id'];
			$s         = Consentzo_Forms::settings( $k );
			$s['past'] = $last;
			Consentzo_Forms::save( $k, $s );
		}
		return $n;
	}

	private static function entry( $id, $when, array $fields, $page = '' ) {
		return array(
			'entry'  => (string) $id,
			'when'   => (int) $when,
			'fields' => $fields,
			'page'   => (string) $page,
		);
	}

	private static function fluent( $form_id, $since ) {
		$out  = array();
		$rows = wpFluent()->table( 'fluentform_submissions' )->where( 'form_id', $form_id )->whereNotIn( 'status', array( 'spam', 'trashed' ) )->where( 'created_at', '>=', wp_date( 'Y-m-d H:i:s', $since ) )->orderBy( 'id', 'DESC' )->limit( self::MOST )->get();
		foreach ( $rows as $r ) {
			$out[] = self::entry( $r->id, strtotime( get_gmt_from_date( $r->created_at ) . ' UTC' ), Consentzo_Sources::fluent_fields( $form_id, (array) json_decode( $r->response, true ) ), $r->source_url );
		}
		return $out;
	}

	private static function formidable( $form_id, $since ) {
		$out = array();
		foreach ( (array) FrmEntry::getAll( array( 'it.form_id' => $form_id, 'it.is_draft' => 0, 'it.parent_item_id' => 0, 'it.created_at >' => gmdate( 'Y-m-d H:i:s', $since ) ), ' ORDER BY it.id DESC', ' LIMIT ' . self::MOST, true ) as $e ) {
			$out[] = self::entry( $e->id, strtotime( $e->created_at . ' UTC' ), Consentzo_Sources::formidable_fields( $form_id, isset( $e->metas ) ? (array) $e->metas : array() ) );
		}
		return $out;
	}

	private static function forminator( $form_id, $since ) {
		$out  = array();
		$form = Forminator_API::get_form( $form_id );
		if ( ! $form || is_wp_error( $form ) ) {
			return $out;
		}
		foreach ( array_slice( (array) Forminator_API::get_entries( $form_id ), 0, self::MOST ) as $e ) {
			$when = isset( $e->date_created_sql ) ? strtotime( get_gmt_from_date( $e->date_created_sql ) . ' UTC' ) : 0;
			if ( $when < $since || ! empty( $e->is_spam ) || ( isset( $e->status ) && 'active' !== $e->status ) ) {
				continue;
			}
			$sent = array();
			foreach ( (array) $e->meta_data as $name => $m ) {
				$sent[ $name ] = isset( $m['value'] ) ? $m['value'] : '';
			}
			$out[] = self::entry( $e->entry_id, $when, Consentzo_Sources::forminator_answers( $form, $sent ) );
		}
		return $out;
	}

	private static function ninja( $form_id, $since ) {
		$out   = array();
		$names = array();
		foreach ( (array) Ninja_Forms()->form( $form_id )->get_fields() as $f ) {
			$names[ $f->get_setting( 'key' ) ] = array( $f->get_setting( 'label' ), $f->get_setting( 'type' ) );
		}
		$subs = get_posts(
			array(
				'post_type'   => 'nf_sub',
				'post_status' => 'publish',
				'numberposts' => self::MOST,
				'meta_key'    => '_form_id', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'  => $form_id, // phpcs:ignore WordPress.DB.SlowDBQuery
				'date_query'  => array( array( 'after' => gmdate( 'Y-m-d H:i:s', $since ), 'column' => 'post_date_gmt' ) ),
			)
		);
		foreach ( $subs as $p ) {
			$list = array();
			$sub  = Ninja_Forms()->form()->sub( $p->ID )->get();
			foreach ( $names as $key => $n ) {
				if ( ! in_array( $n[1], Consentzo_Sources::NOT_ANSWERS, true ) ) {
					$list[] = Consentzo_Sources::field( $key, $n[0], 'checkbox' === $n[1] ? 'consent' : $n[1], $sub->get_field_value( $key ) );
				}
			}
			$out[] = self::entry( $p->ID, strtotime( $p->post_date_gmt . ' UTC' ), $list );
		}
		return $out;
	}

	private static function gravity( $form_id, $since ) {
		$out  = array();
		$form = GFAPI::get_form( $form_id );
		if ( ! $form ) {
			return $out;
		}
		$rows = GFAPI::get_entries(
			$form_id,
			array(
				'status'     => 'active',
				'start_date' => wp_date( 'Y-m-d H:i:s', $since ),
			),
			null,
			array(
				'offset'    => 0,
				'page_size' => self::MOST,
			)
		);
		foreach ( is_wp_error( $rows ) ? array() : $rows as $e ) {
			$out[] = self::entry( $e['id'], strtotime( $e['date_created'] . ' UTC' ), Consentzo_Sources::gravity_answers( $e, $form ), isset( $e['source_url'] ) ? $e['source_url'] : '' );
		}
		return $out;
	}
}
