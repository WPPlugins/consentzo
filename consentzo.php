<?php
/**
 * Plugin Name:       Consentzo, by Deskzo
 * Plugin URI:        https://deskzo.com/consentzo
 * Description:       Your Consentzo cookie banner on this website, enquiries from the forms you switch on sent to Deskzo as leads, and consent at the WooCommerce checkout.
 * Version:           1.3.1
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Deskzo Software Private Limited
 * Author URI:        https://deskzo.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       consentzo
 *
 * @package Consentzo
 */

defined( 'ABSPATH' ) || exit;

define( 'CONSENTZO_VERSION', '1.3.1' );
define( 'CONSENTZO_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-consentzo-api.php';
require_once __DIR__ . '/includes/class-consentzo-store.php';
require_once __DIR__ . '/includes/class-consentzo-forms.php';
require_once __DIR__ . '/includes/class-consentzo-source.php';
require_once __DIR__ . '/includes/class-consentzo-past.php';
require_once __DIR__ . '/includes/class-consentzo-alerts.php';
require_once __DIR__ . '/includes/class-consentzo-whatsapp.php';
require_once __DIR__ . '/includes/class-consentzo-shop.php';
require_once __DIR__ . '/includes/sources.php';
require_once __DIR__ . '/includes/class-consentzo-banner.php';
require_once __DIR__ . '/includes/class-consentzo-blocker.php';
require_once __DIR__ . '/includes/class-consentzo-admin.php';

register_activation_hook( __FILE__, array( 'Consentzo_Store', 'install' ) );
register_deactivation_hook( __FILE__, array( 'Consentzo_Store', 'stop' ) );

Consentzo_Store::hooks();
Consentzo_Banner::hooks();
Consentzo_Blocker::hooks();
Consentzo_Source::hooks();
Consentzo_WhatsApp::hooks();
Consentzo_Shop::hooks();
Consentzo_Admin::hooks();
// Before anything a form plugin does with a submission; not sooner, because translations aren't loaded until init.
add_action( 'init', array( 'Consentzo_Forms', 'hooks' ), 0 );

/**
 * Sends an enquiry from any other form, for developers. It is listed under Consentzo › Forms like the rest, and sent
 * once somebody switches it on there.
 *
 *     consentzo_lead( 'dealer-form', 'Become a dealer', array(
 *         array( 'id' => 'name', 'label' => 'Your name', 'value' => $name ),
 *         array( 'id' => 'mail', 'label' => 'Email', 'type' => 'email', 'value' => $email ),
 *     ) );
 *
 * @param string $form_id   Your own short name for the form; it never changes.
 * @param string $form_name What people call it.
 * @param array  $fields    Each field: id, label, type (optional) and value.
 */
function consentzo_lead( $form_id, $form_name, array $fields ) {
	Consentzo_Forms::submitted( 'custom', $form_id, $form_name, $fields );
}
