<?php
/**
 * Deleting the plugin deletes everything it kept here. Nothing in Deskzo or Consentzo is touched.
 *
 * @package Consentzo
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

function consentzo_uninstall_site() {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'consentzo_sends' ) ); // phpcs:ignore WordPress.DB
	foreach ( array( 'connection', 'banner', 'blocker', 'found', 'forms', 'seen_forms', 'whatsapp', 'alerts', 'told', 'site', 'atomic_unread', 'shop', 'db' ) as $o ) {
		delete_option( 'consentzo_' . $o );
	}
	// The first plugin's own, on a website it was never opened on since.
	delete_option( 'consentzo' );
	wp_clear_scheduled_hook( 'consentzo_send_waiting' );
	wp_unschedule_hook( 'consentzo_order_unpaid' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $consentzo_site ) {
		switch_to_blog( $consentzo_site );
		consentzo_uninstall_site();
		restore_current_blog();
	}
} else {
	consentzo_uninstall_site();
}
