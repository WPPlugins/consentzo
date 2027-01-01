<?php
/**
 * The form plugins and builders: how each lists its forms, and how it tells that one was sent.
 *
 * @package Consentzo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Each source is an array:
 *   label   what people call it;
 *   here    whether it's on this website;
 *   forms   its forms, by id: name, edit (its own editor) and fields (id, label, type) — left out when it can't say;
 *   listen  hooks in to hear of each enquiry, only once the form's own checks have passed, never one marked as spam;
 *   learns  its forms are remembered as they're used, for those the list misses;
 *   help    a line shown beside its forms.
 */
final class Consentzo_Sources {

	public static function all() {
		return array(
			'cf7'        => array(
				'label'  => 'Contact Form 7',
				'here'   => static function () {
					return class_exists( 'WPCF7_ContactForm' );
				},
				'forms'  => array( __CLASS__, 'cf7_forms' ),
				'listen' => static function () {
					add_action( 'wpcf7_submit', array( __CLASS__, 'cf7_sent' ), 10, 2 );
				},
			),
			'elementor'  => array(
				'label'  => 'Elementor Pro',
				'here'   => static function () {
					return defined( 'ELEMENTOR_PRO_VERSION' );
				},
				'forms'  => array( __CLASS__, 'elementor_forms' ),
				'listen' => static function () {
					add_action( 'elementor_pro/forms/new_record', array( __CLASS__, 'elementor_sent' ), 10, 1 );
					// Its atomic form tells nobody: this waits beside Elementor for the answer it gives the visitor.
					add_action( 'wp_ajax_' . self::ATOMIC, array( __CLASS__, 'atomic_wait' ), PHP_INT_MIN );
					add_action( 'wp_ajax_nopriv_' . self::ATOMIC, array( __CLASS__, 'atomic_wait' ), PHP_INT_MIN );
				},
				'learns' => true,
				'help'   => __( "Both Elementor's Form and its newer Atomic form are listed. Send yourself a test enquiry from each before relying on it.", 'consentzo' ),
			),
			'wpforms'    => array(
				'label'  => 'WPForms',
				'here'   => static function () {
					return function_exists( 'wpforms' ) && function_exists( 'wpforms_decode' );
				},
				'forms'  => array( __CLASS__, 'wpforms_forms' ),
				'listen' => static function () {
					add_action( 'wpforms_process_complete', array( __CLASS__, 'wpforms_sent' ), 10, 4 );
				},
			),
			'gravity'    => array(
				'label'  => 'Gravity Forms',
				'here'   => static function () {
					return class_exists( 'GFAPI' );
				},
				'forms'  => array( __CLASS__, 'gravity_forms' ),
				'listen' => static function () {
					add_action( 'gform_after_submission', array( __CLASS__, 'gravity_sent' ), 10, 2 );
				},
			),
			'ninja'      => array(
				'label'  => 'Ninja Forms',
				'here'   => static function () {
					return function_exists( 'Ninja_Forms' );
				},
				'forms'  => array( __CLASS__, 'ninja_forms' ),
				'listen' => static function () {
					add_action( 'ninja_forms_after_submission', array( __CLASS__, 'ninja_sent' ) );
				},
			),
			'fluent'     => array(
				'label'  => 'Fluent Forms',
				'here'   => static function () {
					return function_exists( 'wpFluent' ) && class_exists( '\FluentForm\App\Modules\Form\FormFieldsParser' );
				},
				'forms'  => array( __CLASS__, 'fluent_forms' ),
				'listen' => static function () {
					add_action( 'fluentform/submission_inserted', array( __CLASS__, 'fluent_sent' ), 10, 3 );
				},
			),
			'formidable' => array(
				'label'  => 'Formidable Forms',
				'here'   => static function () {
					return class_exists( 'FrmForm' ) && class_exists( 'FrmField' ) && class_exists( 'FrmEntry' );
				},
				'forms'  => array( __CLASS__, 'formidable_forms' ),
				'listen' => static function () {
					add_action( 'frm_after_create_entry', array( __CLASS__, 'formidable_sent' ), 30, 3 );
				},
			),
			'forminator' => array(
				'label'  => 'Forminator',
				'here'   => static function () {
					return class_exists( 'Forminator_API' );
				},
				'forms'  => array( __CLASS__, 'forminator_forms' ),
				'listen' => static function () {
					add_action( 'forminator_custom_form_submit_before_set_fields', array( __CLASS__, 'forminator_sent' ), 10, 3 );
				},
			),
			'divi'       => array(
				'label'  => 'Divi',
				'here'   => static function () {
					return defined( 'ET_BUILDER_VERSION' ) || defined( 'ET_CORE_VERSION' );
				},
				'listen' => static function () {
					add_action( 'et_pb_contact_form_submit', array( __CLASS__, 'divi_sent' ), 10, 3 );
				},
				'learns' => true,
				'help'   => __( 'A Divi form is listed here once somebody has sent it.', 'consentzo' ),
			),
			'bricks'     => array(
				'label'  => 'Bricks',
				'here'   => static function () {
					return defined( 'BRICKS_VERSION' );
				},
				'listen' => static function () {
					add_action( 'bricks/form/custom_action', array( __CLASS__, 'bricks_sent' ), 10, 1 );
				},
				'learns' => true,
				'help'   => __( 'In Bricks, add the action "Custom" to the form. It is listed here once somebody has sent it.', 'consentzo' ),
			),
			'woocommerce' => array(
				'label'  => 'WooCommerce',
				'here'   => array( 'Consentzo_Shop', 'here' ),
				'forms'  => array( 'Consentzo_Shop', 'forms' ),
				'listen' => array( 'Consentzo_Shop', 'listen' ),
			),
			'whatsapp'   => array(
				'label' => 'WhatsApp',
				'here'  => array( 'Consentzo_WhatsApp', 'on' ),
				'forms' => array( 'Consentzo_WhatsApp', 'forms' ),
			),
			'custom'     => array(
				'label'  => __( 'Your own code', 'consentzo' ),
				'here'   => '__return_true',
				'learns' => true,
			),
		);
	}

	/** The request a website's atomic form makes, in Elementor's own form-handlers.js. */
	const ATOMIC = 'elementor_pro_atomic_forms_send_form';

	/** When Elementor's answer to an atomic form last couldn't be read; the Forms screen says so. */
	const UNREAD = 'consentzo_atomic_unread';

	/** Elementor's answer to an atomic form, as it leaves. */
	private static $answer = '';

	/** Field types that hold nothing a visitor wrote. */
	const NOT_ANSWERS = array( 'submit', 'button', 'html', 'content', 'divider', 'section', 'page', 'pagebreak', 'page-break', 'step', 'end_divider', 'break', 'hr', 'note', 'captcha', 'recaptcha', 'recaptcha_v3', 'recaptchav3', 'recaptcha-v3', 'hcaptcha', 'turnstile', 'honeypot', 'spam', 'quiz', 'captchac', 'captchar', 'layout', 'entry-preview', 'internal-information', 'form', 'summary', 'unknown' );

	/** Other plugins' names for the types this treats apart. */
	private static function type( $t ) {
		$t = strtolower( (string) $t );
		if ( in_array( $t, array( 'acceptance', 'gdpr-checkbox', 'gdpr', 'gdpr_agreement', 'terms_and_condition', 'consent' ), true ) ) {
			return 'consent';
		}
		if ( in_array( $t, array( 'file', 'upload', 'file-upload', 'fileupload', 'input_file', 'input_image', 'image', 'signature', 'post_image' ), true ) ) {
			return 'file';
		}
		$same = array(
			'input_email'    => 'email',
			'phone'          => 'tel',
			'input_password' => 'password',
			'textarea'       => 'textarea',
			'rte'            => 'textarea',
			'post_content'   => 'textarea',
		);
		return isset( $same[ $t ] ) ? $same[ $t ] : $t;
	}

	private static function readable( $name ) {
		return ucfirst( trim( str_replace( array( '-', '_' ), ' ', (string) $name ) ) );
	}

	public static function field( $id, $label, $type, $value = null ) {
		$f = array(
			'id'    => (string) $id,
			'label' => trim( wp_strip_all_tags( (string) $label ) ),
			'type'  => self::type( $type ),
		);
		if ( '' === $f['label'] ) {
			$f['label'] = self::readable( $id );
		}
		if ( null !== $value ) {
			$f['value'] = $value;
		}
		return $f;
	}

	// ── Contact Form 7 ──

	private static function cf7_fields( $form, $posted = null ) {
		$template = (string) $form->prop( 'form' );
		$labels   = array();
		if ( preg_match_all( '#<label[^>]*>(.*?)</label>#is', $template, $m ) ) {
			foreach ( $m[1] as $inside ) {
				if ( preg_match( '/\[[a-z0-9_]+\*?\s+([A-Za-z0-9_-]+)/i', $inside, $tag ) ) {
					$labels[ $tag[1] ] = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( preg_replace( '/\[.*?\]/s', '', $inside ) ) ) );
				}
			}
		}
		$out = array();
		foreach ( $form->scan_form_tags() as $tag ) {
			if ( '' === (string) $tag->name || in_array( $tag->basetype, self::NOT_ANSWERS, true ) ) {
				continue;
			}
			$label = ! empty( $labels[ $tag->name ] ) ? $labels[ $tag->name ] : ( 'acceptance' === $tag->basetype && $tag->content ? $tag->content : '' );
			$out[] = self::field( $tag->name, $label, $tag->basetype, null === $posted ? null : ( isset( $posted[ $tag->name ] ) ? $posted[ $tag->name ] : '' ) );
		}
		return $out;
	}

	public static function cf7_forms() {
		$out = array();
		foreach ( WPCF7_ContactForm::find() as $form ) {
			$out[ $form->id() ] = array(
				'name'   => $form->title(),
				'edit'   => admin_url( 'admin.php?page=wpcf7&action=edit&post=' . $form->id() ),
				'fields' => self::cf7_fields( $form ),
			);
		}
		return $out;
	}

	/** Sent, or the email of it failed: the enquiry is real either way. Spam and mistakes have another status. */
	public static function cf7_sent( $form, $result ) {
		$status = isset( $result['status'] ) ? $result['status'] : '';
		$s      = class_exists( 'WPCF7_Submission' ) ? WPCF7_Submission::get_instance() : null;
		if ( $s && in_array( $status, array( 'mail_sent', 'mail_failed' ), true ) ) {
			Consentzo_Forms::submitted( 'cf7', $form->id(), $form->title(), self::cf7_fields( $form, (array) $s->get_posted_data() ), '', (string) $s->get_meta( 'url' ) );
		}
	}

	// ── Elementor Pro ──

	/** Elementor keeps a page as nested elements in its _elementor_data: the forms of both kinds in it, however deep. */
	private static function elementor_widgets( $elements ) {
		$out = array();
		foreach ( (array) $elements as $e ) {
			if ( ! is_array( $e ) ) {
				continue;
			}
			if ( isset( $e['widgetType'], $e['id'] ) && 'form' === $e['widgetType'] ) {
				$out[ $e['id'] ] = self::elementor_form( isset( $e['settings'] ) ? (array) $e['settings'] : array() );
			} elseif ( isset( $e['elType'], $e['id'] ) && 'e-form' === $e['elType'] ) {
				$out[ $e['id'] ] = self::atomic_form( $e );
			}
			if ( ! empty( $e['elements'] ) ) {
				$out += self::elementor_widgets( $e['elements'] );
			}
		}
		return $out;
	}

	/** A Form widget: its name, its fields, and whether it posts to Deskzo itself. */
	private static function elementor_form( array $s ) {
		$fields = array();
		foreach ( isset( $s['form_fields'] ) ? (array) $s['form_fields'] : array() as $f ) {
			$type = isset( $f['field_type'] ) ? $f['field_type'] : 'text';
			$fid  = ! empty( $f['custom_id'] ) ? $f['custom_id'] : ( isset( $f['_id'] ) ? $f['_id'] : '' );
			if ( '' !== $fid && ! in_array( $type, self::NOT_ANSWERS, true ) ) {
				$fields[] = self::field( $fid, isset( $f['field_label'] ) ? $f['field_label'] : '', $type );
			}
		}
		return array(
			'name'   => ! empty( $s['form_name'] ) ? $s['form_name'] : '',
			'fields' => $fields,
			// It already posts to Deskzo by its own Webhook action: both would make two leads of each enquiry.
			'double' => ! empty( $s['webhooks'] ) && false !== strpos( (string) $s['webhooks'], '/api/v1/leads/elementor/' ),
		);
	}

	public static function elementor_forms() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_title, m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_elementor_data' AND (m.meta_value LIKE %s OR m.meta_value LIKE %s) AND p.post_type <> 'revision' AND p.post_status NOT IN ('trash', 'auto-draft') ORDER BY p.ID LIMIT 300", '%"widgetType":"form"%', '%"elType":"e-form"%' ) );
		$seen = (array) get_option( Consentzo_Forms::SEEN, array() );
		$out  = array();
		foreach ( $rows as $r ) {
			foreach ( self::elementor_widgets( json_decode( $r->meta_value, true ) ) as $id => $f ) {
				/* translators: %s: the page's title */
				$f['name']  = '' !== $f['name'] ? $f['name'] : sprintf( __( 'Form on %s', 'consentzo' ), $r->post_title );
				// A page can leave out what nobody changed from Elementor's own: then the fields are as last sent.
				if ( ! $f['fields'] && ! empty( $seen[ 'elementor:' . $id ]['fields'] ) ) {
					$f['fields'] = $seen[ 'elementor:' . $id ]['fields'];
				}
				$out[ $id ] = array( 'edit' => admin_url( 'post.php?post=' . (int) $r->ID . '&action=elementor' ) ) + $f;
			}
		}
		return $out;
	}

	public static function elementor_sent( $record ) {
		$fields = array();
		foreach ( (array) $record->get( 'fields' ) as $id => $f ) {
			$type = isset( $f['type'] ) ? $f['type'] : '';
			if ( ! in_array( $type, self::NOT_ANSWERS, true ) ) {
				$fields[] = self::field( $id, isset( $f['title'] ) ? $f['title'] : '', $type, isset( $f['value'] ) ? $f['value'] : '' );
			}
		}
		$id = (string) $record->get_form_settings( 'id' );
		if ( '' !== $id ) {
			Consentzo_Forms::submitted( 'elementor', $id, (string) $record->get_form_settings( 'form_name' ), $fields );
		}
	}

	// ── Elementor Pro: the atomic form ──

	/** An atomic setting is kept with its type, sometimes one inside another. A dynamic one has no words of its own. */
	private static function atomic( array $e, $key ) {
		$v = isset( $e['settings'][ $key ] ) ? $e['settings'][ $key ] : '';
		while ( is_array( $v ) ) {
			$v = isset( $v['value'] ) ? $v['value'] : ( isset( $v['content'] ) ? $v['content'] : '' );
		}
		return is_scalar( $v ) ? trim( (string) $v ) : '';
	}

	/** Every widget inside an atomic form, in order. */
	private static function atomic_inside( array $e ) {
		$out = array();
		foreach ( isset( $e['elements'] ) ? (array) $e['elements'] : array() as $c ) {
			if ( is_array( $c ) ) {
				$out[] = $c;
				$out   = array_merge( $out, self::atomic_inside( $c ) );
			}
		}
		return $out;
	}

	/**
	 * An atomic form: each field is a widget, and its label another one that names it by its CSS ID. A field goes by its
	 * widget's id. Radio buttons, or several checkboxes, of one name are a single answer, and go by that name: Elementor
	 * sends the id of whichever was picked.
	 */
	private static function atomic_form( array $e ) {
		$types  = array(
			'e-form-input'        => '',
			'e-form-textarea'     => 'textarea',
			'e-form-select'       => 'select',
			'e-form-checkbox'     => 'checkbox',
			'e-form-radio-button' => 'radio',
			'e-form-date-picker'  => 'date',
			'e-form-time-picker'  => 'time',
			'e-form-hidden'       => 'hidden',
			'e-form-file-upload'  => 'file',
		);
		$labels = array();
		$found  = array();
		$traps  = array();
		$names  = array();
		foreach ( self::atomic_inside( $e ) as $c ) {
			$w = isset( $c['widgetType'] ) ? $c['widgetType'] : '';
			if ( 'e-form-label' === $w ) {
				$labels[ self::atomic( $c, 'input-id' ) ] = self::atomic( $c, 'text' );
			} elseif ( 'e-form-honeypot' === $w && isset( $c['id'] ) ) {
				$traps[] = (string) $c['id'];
			} elseif ( isset( $types[ $w ], $c['id'] ) ) {
				$found[] = $c;
				$name    = in_array( $types[ $w ], array( 'checkbox', 'radio' ), true ) ? $types[ $w ] . ':' . self::atomic( $c, 'name' ) : '';
				$names[] = $name;
			}
		}
		$counts = array_count_values( $names );
		$fields = array();
		foreach ( $found as $i => $c ) {
			$type = $types[ $c['widgetType'] ];
			$css  = self::atomic( $c, '_cssid' );
			$name = self::atomic( $c, 'name' );
			if ( '' !== $name && ( 'radio' === $type || ( 'checkbox' === $type && $counts[ $names[ $i ] ] > 1 ) ) ) {
				$fields[ 'name:' . $name ] = self::field( $name, self::readable( preg_replace( '/^form-field-/', '', $name ) ), $type );
				continue;
			}
			$type  = '' === $type ? self::atomic( $c, 'type' ) : $type;
			$label = '';
			foreach ( array( isset( $labels[ $css ] ) && '' !== $css ? $labels[ $css ] : '', self::atomic( $c, 'label' ), self::atomic( $c, 'placeholder' ), $css ) as $l ) {
				$label = '' === $label ? $l : $label;
			}
			$fields[ $c['id'] ] = self::field( $c['id'], '' !== $label ? $label : __( 'Field without a label', 'consentzo' ), 'checkbox' === $type ? 'consent' : ( '' === $type ? 'text' : $type ) );
		}
		return array(
			'name'   => self::atomic( $e, 'form-name' ),
			'fields' => array_values( $fields ),
			'double' => false !== strpos( self::atomic( $e, 'webhook_url' ), '/api/v1/leads/elementor/' ) && false !== strpos( (string) wp_json_encode( isset( $e['settings']['actions-after-submit'] ) ? $e['settings']['actions-after-submit'] : '' ), '"webhook"' ),
			'atomic' => true,
			'traps'  => $traps,
		);
	}

	/**
	 * Before Elementor looks at an atomic form. It has no documented event for one, so this keeps a copy of the answer it
	 * gives the visitor's browser, and changes nothing in it. What was sent is read only once that answer has gone.
	 */
	public static function atomic_wait() {
		self::$answer = '';
		ob_start(
			static function ( $text, $phase ) {
				if ( ! ( $phase & PHP_OUTPUT_HANDLER_CLEAN ) ) {
					self::$answer .= $text;
				}
				return $text;
			}
		);
		// WordPress lets go of what is held at 1.
		add_action( 'shutdown', array( __CLASS__, 'atomic_sent' ), 2 );
	}

	/** Only what Elementor said yes to: the visitor saw the form's success message. */
	public static function atomic_sent() {
		$answer       = trim( self::$answer );
		$said         = json_decode( $answer, true );
		self::$answer = '';
		// Not an answer this knows, nor WordPress's own refusal (0 or -1): nobody can tell whether it went through.
		$unread = ! in_array( $answer, array( '0', '-1' ), true ) && ( ! is_array( $said ) || ! isset( $said['success'] ) );
		if ( $unread || ( is_array( $said ) && get_option( self::UNREAD ) ) ) {
			update_option( self::UNREAD, $unread ? time() : 0, false );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Elementor has checked its own nonce, or it wouldn't have said yes above.
		if ( ! is_array( $said ) || ! isset( $said['success'] ) || true !== $said['success'] || empty( $_POST['form_id'] ) || ! is_string( $_POST['form_id'] ) || empty( $_POST['form_fields'] ) || ! is_array( $_POST['form_fields'] ) ) {
			return;
		}
		$id      = sanitize_text_field( wp_unslash( $_POST['form_id'] ) );
		$post_id = isset( $_POST['post_id'] ) && is_scalar( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$title   = isset( $_POST['form_name'] ) && is_string( $_POST['form_name'] ) ? sanitize_text_field( wp_unslash( $_POST['form_name'] ) ) : '';
		$page    = isset( $_POST['referrer'] ) && is_string( $_POST['referrer'] ) ? esc_url_raw( wp_unslash( $_POST['referrer'] ) ) : '';
		// Each field's parts are made safe one by one below: its choices come as JSON, which has to be read first.
		$sent = wp_unslash( $_POST['form_fields'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		// phpcs:enable
		$text  = static function ( $a, $k ) {
			return isset( $a[ $k ] ) && is_scalar( $a[ $k ] ) ? sanitize_text_field( (string) $a[ $k ] ) : '';
		};
		$known = self::atomic_saved( $post_id, $id );
		$list  = array();
		foreach ( $sent as $f ) {
			if ( ! is_array( $f ) ) {
				continue;
			}
			$fid   = $text( $f, 'id' );
			$type  = sanitize_key( $text( $f, 'type' ) );
			$name  = $text( $f, 'name' );
			$label = $text( $f, 'label' );
			$value = isset( $f['value'] ) ? map_deep( $f['value'], 'sanitize_textarea_field' ) : '';
			// A field people don't see: only a robot fills it in.
			if ( $known && in_array( $fid, $known['traps'], true ) ) {
				if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
					return;
				}
				continue;
			}
			if ( '' === $fid || in_array( $type, self::NOT_ANSWERS, true ) ) {
				continue;
			}
			$options = isset( $f['options'] ) && is_string( $f['options'] ) ? json_decode( $f['options'], true ) : null;
			$options = is_array( $options ) ? map_deep( $options, 'sanitize_textarea_field' ) : null;
			if ( is_array( $options ) && is_scalar( $value ) ) {
				$value = self::atomic_choice( (string) $value, $options );
			}
			if ( is_array( $options ) && in_array( $type, array( 'radio', 'checkbox' ), true ) ) {
				// A browser says "null" for no name.
				if ( '' !== $name && 'null' !== $name ) {
					$fid   = $name;
					$label = self::readable( preg_replace( '/^form-field-/', '', $name ) );
				}
			} elseif ( 'checkbox' === $type ) {
				$type  = 'consent';
				$value = is_scalar( $value ) && '' !== (string) $value ? '1' : '';
			}
			$list[] = self::field( $fid, $label, $type, $value );
		}
		$title = $known && '' !== $known['name'] ? $known['name'] : $title;
		Consentzo_Forms::submitted( 'elementor', $id, $title, $list, '', 0 === strpos( $page, trailingslashit( home_url() ) ) ? $page : '' );
	}

	/** An atomic form as its page has it now, or null: one inside a component goes by another id when it is shown. */
	private static function atomic_saved( $post_id, $id ) {
		$data  = $post_id ? get_post_meta( $post_id, '_elementor_data', true ) : '';
		$forms = self::elementor_widgets( is_string( $data ) ? json_decode( $data, true ) : $data );
		return isset( $forms[ $id ] ) && ! empty( $forms[ $id ]['atomic'] ) ? $forms[ $id ] : null;
	}

	/** A choice comes as its value, and several joined by commas; people know each by its label. */
	private static function atomic_choice( $value, array $options ) {
		$names = array();
		foreach ( $options as $o ) {
			if ( ! is_array( $o ) || ! isset( $o['value'], $o['label'] ) || ! is_scalar( $o['value'] ) || ! is_scalar( $o['label'] ) ) {
				return $value;
			}
			// Two boxes with the same value: which was ticked can't be told.
			if ( isset( $names[ trim( (string) $o['value'] ) ] ) ) {
				return $value;
			}
			$names[ trim( (string) $o['value'] ) ] = trim( (string) $o['label'] );
		}
		if ( isset( $names[ $value ] ) ) {
			return '' === $value || '' === $names[ $value ] ? $value : $names[ $value ];
		}
		$out = array();
		foreach ( explode( ', ', $value ) as $v ) {
			if ( ! isset( $names[ $v ] ) || '' === $names[ $v ] ) {
				return $value;
			}
			$out[] = $names[ $v ];
		}
		return $out;
	}

	// ── WPForms ──

	public static function wpforms_forms() {
		$out   = array();
		$posts = wpforms()->obj( 'form' )->get( '' );
		foreach ( is_array( $posts ) ? $posts : array() as $p ) {
			$data   = wpforms_decode( $p->post_content );
			$fields = array();
			foreach ( isset( $data['fields'] ) ? (array) $data['fields'] : array() as $f ) {
				if ( isset( $f['id'], $f['type'] ) && ! in_array( $f['type'], self::NOT_ANSWERS, true ) ) {
					$fields[] = self::field( $f['id'], isset( $f['label'] ) ? $f['label'] : '', $f['type'] );
				}
			}
			$out[ $p->ID ] = array(
				'name'   => $p->post_title,
				'edit'   => admin_url( 'admin.php?page=wpforms-builder&view=fields&form_id=' . $p->ID ),
				'fields' => $fields,
			);
		}
		return $out;
	}

	public static function wpforms_sent( $fields, $entry, $form, $entry_id ) {
		$list = array();
		foreach ( (array) $fields as $id => $f ) {
			$type = isset( $f['type'] ) ? $f['type'] : '';
			if ( ! in_array( $type, self::NOT_ANSWERS, true ) ) {
				// Several ticks come one to a line.
				$value  = isset( $f['value'] ) ? $f['value'] : '';
				$list[] = self::field( $id, isset( $f['name'] ) ? $f['name'] : '', $type, is_string( $value ) && 'textarea' !== $type ? str_replace( "\n", ', ', $value ) : $value );
			}
		}
		$name = isset( $form['settings']['form_title'] ) ? $form['settings']['form_title'] : '';
		Consentzo_Forms::submitted( 'wpforms', $form['id'], $name, $list, $entry_id );
	}

	// ── Gravity Forms ──

	public static function gravity_forms() {
		$out = array();
		foreach ( (array) GFAPI::get_forms() as $form ) {
			$fields = array();
			foreach ( isset( $form['fields'] ) ? (array) $form['fields'] : array() as $f ) {
				if ( ! in_array( $f->type, self::NOT_ANSWERS, true ) ) {
					$fields[] = self::field( $f->id, $f->label, $f->type );
				}
			}
			$out[ $form['id'] ] = array(
				'name'   => $form['title'],
				'edit'   => admin_url( 'admin.php?page=gf_edit_forms&id=' . $form['id'] ),
				'fields' => $fields,
			);
		}
		return $out;
	}

	/** Gravity tells of spam too: its entry says so. */
	public static function gravity_sent( $entry, $form ) {
		if ( ! isset( $entry['status'] ) || 'active' !== $entry['status'] ) {
			return;
		}
		Consentzo_Forms::submitted( 'gravity', $form['id'], $form['title'], self::gravity_answers( $entry, $form ), $entry['id'], isset( $entry['source_url'] ) ? $entry['source_url'] : '' );
	}

	public static function gravity_answers( $entry, $form ) {
		$list = array();
		foreach ( (array) $form['fields'] as $f ) {
			if ( in_array( $f->type, self::NOT_ANSWERS, true ) ) {
				continue;
			}
			if ( 'consent' === $f->type ) {
				// Its second part is the words beside the box.
				$value = ! empty( $entry[ $f->id . '.1' ] ) ? ( ! empty( $entry[ $f->id . '.2' ] ) ? $entry[ $f->id . '.2' ] : '1' ) : '';
			} else {
				$value = $f->get_value_export( $entry, $f->id, true );
			}
			$list[] = self::field( $f->id, $f->label, $f->type, $value );
		}
		return $list;
	}

	// ── Ninja Forms ──

	/** Its single checkbox is a yes or no, so it can be what a form waits for. */
	private static function ninja_type( $t ) {
		return 'checkbox' === $t ? 'consent' : $t;
	}

	public static function ninja_forms() {
		$out = array();
		foreach ( (array) Ninja_Forms()->form()->get_forms() as $form ) {
			$fields = array();
			foreach ( (array) Ninja_Forms()->form( $form->get_id() )->get_fields() as $f ) {
				$type = $f->get_setting( 'type' );
				if ( ! in_array( $type, self::NOT_ANSWERS, true ) ) {
					$fields[] = self::field( $f->get_setting( 'key' ), $f->get_setting( 'label' ), self::ninja_type( $type ) );
				}
			}
			$out[ $form->get_id() ] = array(
				'name'   => $form->get_setting( 'title' ),
				'edit'   => admin_url( 'admin.php?page=ninja-forms&form_id=' . $form->get_id() ),
				'fields' => $fields,
			);
		}
		return $out;
	}

	public static function ninja_sent( $data ) {
		// A preview's form has no number yet.
		if ( empty( $data['form_id'] ) || ! is_numeric( $data['form_id'] ) ) {
			return;
		}
		$list = array();
		foreach ( isset( $data['fields'] ) ? (array) $data['fields'] : array() as $f ) {
			$type = isset( $f['type'] ) ? $f['type'] : ( isset( $f['settings']['type'] ) ? $f['settings']['type'] : '' );
			$key  = isset( $f['key'] ) ? $f['key'] : ( isset( $f['settings']['key'] ) ? $f['settings']['key'] : '' );
			if ( '' !== $key && ! in_array( $type, self::NOT_ANSWERS, true ) ) {
				$list[] = self::field( $key, isset( $f['label'] ) ? $f['label'] : ( isset( $f['settings']['label'] ) ? $f['settings']['label'] : '' ), self::ninja_type( $type ), isset( $f['value'] ) ? $f['value'] : '' );
			}
		}
		$entry = isset( $data['actions']['save']['sub_id'] ) ? $data['actions']['save']['sub_id'] : '';
		Consentzo_Forms::submitted( 'ninja', $data['form_id'], isset( $data['settings']['title'] ) ? $data['settings']['title'] : '', $list, $entry );
	}

	// ── Fluent Forms ──

	public static function fluent_fields( $form_id, $sent = null ) {
		$out = array();
		foreach ( (array) \FluentForm\App\Modules\Form\FormFieldsParser::getEntryInputs( $form_id ) as $key => $f ) {
			$type = isset( $f['element'] ) ? $f['element'] : '';
			if ( in_array( $type, self::NOT_ANSWERS, true ) ) {
				continue;
			}
			$value = null;
			if ( null !== $sent ) {
				$value = isset( $sent[ $key ] ) ? $sent[ $key ] : '';
				$value = 'input_name' === $type && is_array( $value ) ? implode( ' ', array_filter( $value, 'is_string' ) ) : $value;
			}
			$out[] = self::field( $key, isset( $f['admin_label'] ) ? $f['admin_label'] : '', $type, $value );
		}
		return $out;
	}

	public static function fluent_forms() {
		$out = array();
		foreach ( wpFluent()->table( 'fluentform_forms' )->select( array( 'id', 'title' ) )->orderBy( 'id' )->get() as $form ) {
			$out[ $form->id ] = array(
				'name'   => $form->title,
				'edit'   => admin_url( 'admin.php?page=fluent_forms&route=editor&form_id=' . $form->id ),
				'fields' => self::fluent_fields( $form->id ),
			);
		}
		return $out;
	}

	public static function fluent_sent( $entry_id, $sent, $form ) {
		$row = wpFluent()->table( 'fluentform_submissions' )->find( $entry_id );
		if ( $row && isset( $row->status ) && 'spam' === $row->status ) {
			return;
		}
		Consentzo_Forms::submitted( 'fluent', $form->id, $form->title, self::fluent_fields( $form->id, (array) $sent ), $entry_id, $row && ! empty( $row->source_url ) ? $row->source_url : '' );
	}

	// ── Formidable Forms ──

	public static function formidable_fields( $form_id, $metas = null ) {
		$out = array();
		foreach ( (array) FrmField::get_all_for_form( $form_id ) as $f ) {
			if ( in_array( $f->type, self::NOT_ANSWERS, true ) ) {
				continue;
			}
			$value = null;
			if ( null !== $metas ) {
				$value = isset( $metas[ $f->id ] ) ? $metas[ $f->id ] : '';
				$value = 'name' === $f->type && is_array( $value ) ? implode( ' ', array_filter( $value, 'is_string' ) ) : $value;
			}
			$out[] = self::field( $f->id, $f->name, $f->type, $value );
		}
		return $out;
	}

	public static function formidable_forms() {
		$out = array();
		foreach ( (array) FrmForm::get_published_forms() as $form ) {
			$out[ $form->id ] = array(
				'name'   => $form->name,
				'edit'   => admin_url( 'admin.php?page=formidable&frm_action=edit&id=' . $form->id ),
				'fields' => self::formidable_fields( $form->id ),
			);
		}
		return $out;
	}

	/** A draft, a spam entry (kept with a status of its own) and a part of another entry aren't enquiries. */
	public static function formidable_sent( $entry_id, $form_id, $args = array() ) {
		$entry = FrmEntry::getOne( $entry_id, true );
		if ( ! $entry || ! empty( $args['is_child'] ) || ! empty( $entry->is_draft ) ) {
			return;
		}
		Consentzo_Forms::submitted( 'formidable', $form_id, (string) $entry->form_name, self::formidable_fields( $form_id, isset( $entry->metas ) ? (array) $entry->metas : array() ), $entry_id );
	}

	// ── Forminator ──

	private static function forminator_fields( $form ) {
		$out = array();
		foreach ( (array) $form->get_real_fields() as $f ) {
			$a = $f->to_formatted_array();
			if ( isset( $a['element_id'], $a['type'] ) && ! in_array( $a['type'], self::NOT_ANSWERS, true ) ) {
				$out[ $a['element_id'] ] = self::field( $a['element_id'], isset( $a['field_label'] ) ? $a['field_label'] : '', $a['type'] ) + array( 'options' => isset( $a['options'] ) ? (array) $a['options'] : array() );
			}
		}
		return $out;
	}

	public static function forminator_forms() {
		$out = array();
		foreach ( (array) Forminator_API::get_forms( null, 1, 500, 'publish' ) as $form ) {
			if ( isset( $form->id ) ) {
				$out[ $form->id ] = array(
					'name'   => ! empty( $form->settings['formName'] ) ? $form->settings['formName'] : $form->name,
					'edit'   => admin_url( 'admin.php?page=forminator-cform-wizard&id=' . $form->id ),
					'fields' => array_values( self::forminator_fields( $form ) ),
				);
			}
		}
		return $out;
	}

	/** Only a finished entry: a draft, one left halfway, spam and one still to be paid or confirmed say otherwise. */
	public static function forminator_sent( $entry, $form_id, $data ) {
		if ( ! isset( $entry->status ) || 'active' !== $entry->status ) {
			return;
		}
		$form = Forminator_API::get_form( $form_id );
		if ( ! $form || is_wp_error( $form ) ) {
			return;
		}
		$sent = array();
		foreach ( (array) $data as $d ) {
			if ( isset( $d['name'] ) ) {
				$sent[ $d['name'] ] = isset( $d['value'] ) ? $d['value'] : '';
			}
		}
		Consentzo_Forms::submitted( 'forminator', $form_id, ! empty( $form->settings['formName'] ) ? $form->settings['formName'] : $form->name, self::forminator_answers( $form, $sent ), isset( $entry->entry_id ) ? $entry->entry_id : '' );
	}

	public static function forminator_answers( $form, array $sent ) {
		$list = array();
		foreach ( self::forminator_fields( $form ) as $id => $f ) {
			$value = isset( $sent[ $id ] ) ? $sent[ $id ] : '';
			if ( 'name' === $f['type'] && is_array( $value ) ) {
				$value = implode( ' ', array_filter( $value, 'is_string' ) );
			}
			// A choice comes as its value; people know it by its label.
			if ( $f['options'] ) {
				$names = array();
				foreach ( $f['options'] as $o ) {
					if ( isset( $o['value'], $o['label'] ) && in_array( (string) $o['value'], array_map( 'strval', array_filter( (array) $value, 'is_scalar' ) ), true ) ) {
						$names[] = $o['label'];
					}
				}
				$value = $names ? $names : $value;
			}
			unset( $f['options'] );
			$list[] = $f + array( 'value' => $value );
		}
		return $list;
	}

	// ── Divi ──

	/** Divi's own hook (4.13.1): each answer by its field ID, whether it failed, and which form. */
	public static function divi_sent( $values, $error, $info ) {
		$id = ! empty( $info['contact_form_unique_id'] ) ? $info['contact_form_unique_id'] : ( ! empty( $info['contact_form_id'] ) ? $info['contact_form_id'] . '-' . ( isset( $info['post_id'] ) ? $info['post_id'] : '' ) : '' );
		if ( $error || '' === $id ) {
			return;
		}
		$list = array();
		foreach ( (array) $values as $key => $f ) {
			$list[] = self::field( $key, isset( $f['label'] ) ? $f['label'] : '', '', isset( $f['value'] ) ? $f['value'] : '' );
		}
		$title = ! empty( $info['post_id'] ) ? get_the_title( (int) $info['post_id'] ) : '';
		/* translators: %s: the page's title */
		Consentzo_Forms::submitted( 'divi', $id, $title ? sprintf( __( 'Form on %s', 'consentzo' ), $title ) : __( 'Contact form', 'consentzo' ), $list );
	}

	// ── Bricks ──

	/** Bricks tells only the forms with its "Custom" action, once everything before it has passed. */
	public static function bricks_sent( $form ) {
		$sent     = (array) $form->get_fields();
		$settings = (array) $form->get_settings();
		$id       = isset( $sent['formId'] ) && is_scalar( $sent['formId'] ) ? (string) $sent['formId'] : '';
		if ( '' === $id ) {
			return;
		}
		$list = array();
		foreach ( isset( $settings['fields'] ) ? (array) $settings['fields'] : array() as $f ) {
			$type = isset( $f['type'] ) ? $f['type'] : 'text';
			if ( isset( $f['id'] ) && ! in_array( $type, self::NOT_ANSWERS, true ) ) {
				$list[] = self::field( $f['id'], isset( $f['label'] ) ? $f['label'] : '', $type, isset( $sent[ 'form-field-' . $f['id'] ] ) ? $sent[ 'form-field-' . $f['id'] ] : '' );
			}
		}
		$post = isset( $sent['postId'] ) ? get_the_title( (int) $sent['postId'] ) : '';
		/* translators: %s: the page's title */
		Consentzo_Forms::submitted( 'bricks', $id, $post ? sprintf( __( 'Form on %s', 'consentzo' ), $post ) : __( 'Bricks form', 'consentzo' ), $list );
	}
}
