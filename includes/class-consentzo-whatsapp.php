<?php
/**
 * A WhatsApp button that keeps the lead: the visitor leaves a name and number, then WhatsApp opens.
 *
 * @package Consentzo
 */

defined( 'ABSPATH' ) || exit;

/**
 * A plain WhatsApp link tells the business nothing: who came, from which page or advert, is lost unless they write. This
 * asks first, sends it to Deskzo as an enquiry with the page and the campaign, and opens WhatsApp either way. It is
 * listed under Consentzo › Forms as a form of its own.
 */
final class Consentzo_WhatsApp {

	const OPTION = 'consentzo_whatsapp';
	const FORM   = 'whatsapp:button';

	public static function hooks() {
		add_action( 'wp_footer', array( __CLASS__, 'show' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_ajax_consentzo_whatsapp', array( __CLASS__, 'sent' ) );
		add_action( 'wp_ajax_nopriv_consentzo_whatsapp', array( __CLASS__, 'sent' ) );
	}

	/** on, number (digits, with the country), title, text (what WhatsApp opens with), agree (words beside a box, or none) and side. */
	public static function settings() {
		$o = get_option( self::OPTION );
		return ( is_array( $o ) ? $o : array() ) + array(
			'on'     => false,
			'number' => '',
			'title'  => __( 'Chat with us on WhatsApp', 'consentzo' ),
			'text'   => __( 'Hello, I have a question.', 'consentzo' ),
			'agree'  => '',
			'side'   => 'left',
		);
	}

	public static function on() {
		$s = self::settings();
		return $s['on'] && preg_match( '/^\d{8,15}$/', $s['number'] );
	}

	/** Its place in the list of forms. */
	public static function forms() {
		$s = self::settings();
		$f = array(
			array(
				'id'    => 'name',
				'label' => __( 'Your name', 'consentzo' ),
				'type'  => 'text',
			),
			array(
				'id'    => 'phone',
				'label' => __( 'WhatsApp number', 'consentzo' ),
				'type'  => 'tel',
			),
			array(
				'id'    => 'message',
				'label' => __( 'How can we help?', 'consentzo' ),
				'type'  => 'textarea',
			),
		);
		if ( '' !== $s['agree'] ) {
			$f[] = array(
				'id'    => 'agree',
				'label' => $s['agree'],
				'type'  => 'consent',
			);
		}
		return array(
			'button' => array(
				'name'   => __( 'WhatsApp button', 'consentzo' ),
				'fields' => $f,
			),
		);
	}

	public static function enqueue() {
		if ( ! self::on() || Consentzo_Banner::designing() ) {
			return;
		}
		wp_enqueue_style( 'consentzo-whatsapp', plugins_url( 'assets/whatsapp.css', CONSENTZO_FILE ), array(), CONSENTZO_VERSION );
		wp_enqueue_script(
			'consentzo-whatsapp',
			plugins_url( 'assets/whatsapp.js', CONSENTZO_FILE ),
			array(),
			CONSENTZO_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
	}

	public static function show() {
		if ( ! self::on() || Consentzo_Banner::designing() ) {
			return;
		}
		$s    = self::settings();
		$link = 'https://wa.me/' . $s['number'] . '?text=' . rawurlencode( $s['text'] );
		// Without JavaScript the button is the plain link it would otherwise have been.
		?>
<div class="cz-wa cz-wa-<?php echo 'right' === $s['side'] ? 'right' : 'left'; ?>" data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">
	<form class="cz-wa-card" hidden aria-label="<?php echo esc_attr( $s['title'] ); ?>">
		<strong><?php echo esc_html( $s['title'] ); ?></strong>
		<label><?php esc_html_e( 'Your name', 'consentzo' ); ?><input name="name" autocomplete="name" maxlength="120" required></label>
		<label><?php esc_html_e( 'WhatsApp number', 'consentzo' ); ?><input name="phone" type="tel" autocomplete="tel" maxlength="20" pattern="[0-9+() \-]{8,20}" required></label>
		<label><?php esc_html_e( 'How can we help?', 'consentzo' ); ?><textarea name="message" rows="2" maxlength="1000"></textarea></label>
		<label class="cz-wa-trap" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>
		<?php if ( '' !== $s['agree'] ) : ?>
		<label class="cz-wa-box"><input type="checkbox" name="agree" value="1"> <span><?php echo esc_html( $s['agree'] ); ?></span></label>
		<?php endif; ?>
		<button type="submit"><?php esc_html_e( 'Open WhatsApp', 'consentzo' ); ?></button>
	</form>
	<a class="cz-wa-open" href="<?php echo esc_url( $link ); ?>" target="_blank" rel="noopener" aria-label="<?php echo esc_attr( $s['title'] ); ?>"><svg viewBox="0 0 24 24" width="28" height="28" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.6-6.1c-.3-.1-1.5-.7-1.7-.8s-.4-.1-.6.1-.6.8-.8 1-.3.2-.5.1a6.800 6.800 0 0 1-3.400-3c-.3-.4.3-.4.7-1.300a.5.5 0 0 0 0-.5l-.8-1.800c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.200 5.200 5.200 0 0 0 1.100 2.700 11.800 11.800 0 0 0 4.500 4c1.700.7 2.300.8 3.100.6a2.700 2.700 0 0 0 1.800-1.200 2.200 2.200 0 0 0 .1-1.200c-.1-.2-.3-.2-.5-.3Z"/></svg></a>
</div>
		<?php
	}

	/** The card was sent. A public address, so it takes little, and not often from the same place. */
	public static function sent() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- for visitors, on pages that may be cached for days: a nonce would have run out. Nothing is changed for whoever sends it.
		$get = static function ( $k, $most ) {
			return isset( $_POST[ $k ] ) && is_string( $_POST[ $k ] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST[ $k ] ) ), 0, $most ) : '';
		};
		// phpcs:enable
		$name  = $get( 'name', 120 );
		$phone = $get( 'phone', 20 );
		$from  = 'consentzo_wa_' . substr( hash_hmac( 'sha256', isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '', wp_salt( 'nonce' ) ), 0, 20 );
		$count = (int) get_transient( $from );
		$n     = strlen( preg_replace( '/\D/', '', $phone ) );
		// The hidden field, or sent faster than anybody types: a robot, told the same as everybody.
		if ( ! self::on() || '' === $name || $n < 8 || $n > 15 || '' !== $get( 'website', 200 ) || (int) $get( 'after', 12 ) < 1500 || $count >= 10 ) {
			wp_send_json( array( 'ok' => true ) );
		}
		set_transient( $from, $count + 1, 10 * MINUTE_IN_SECONDS );

		$fields = array();
		foreach ( self::forms()['button']['fields'] as $f ) {
			$fields[] = $f + array( 'value' => 'agree' === $f['id'] ? $get( 'agree', 1 ) : $get( $f['id'], 1000 ) );
		}
		Consentzo_Forms::submitted( 'whatsapp', 'button', __( 'WhatsApp button', 'consentzo' ), $fields );
		wp_send_json( array( 'ok' => true ) );
	}
}
