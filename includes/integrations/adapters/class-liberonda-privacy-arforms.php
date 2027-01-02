<?php
/**
 * ARForms, the free form builder and the paid plugin.
 *
 * Both have the same hooks under two names: the free one writes "arflite" where
 * the paid one writes "arf". While both are active only the paid one takes entries.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_ARForms extends Liberonda_Privacy_Adapter {

	const PAID = 'arforms/arforms.php';

	/** Missing boxes per form. The host asks more than once in a request. */
	private $missing = array();

	public function key() {
		return 'arforms';
	}

	public function name() {
		return 'ARForms';
	}

	public function available() {
		return self::is_paid() || ( defined( 'ARFLITE_FORMPATH' ) && version_compare( self::version(), '1.6.5', '>=' ) );
	}

	/** The host has no constant for its version, only a variable that is not global under WP-CLI. */
	private static function version() {
		if ( isset( $GLOBALS['arfliteversion'] ) && is_string( $GLOBALS['arfliteversion'] ) ) {
			return $GLOBALS['arfliteversion'];
		}
		$file = ARFLITE_FORMPATH . '/arforms-form-builder.php';
		return is_readable( $file ) ? get_file_data( $file, array( 'v' => 'Version' ) )['v'] : '0';
	}

	private static function is_paid() {
		return in_array( self::PAID, (array) get_option( 'active_plugins', array() ), true )
			|| ( is_multisite() && array_key_exists( self::PAID, (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
	}

	public function note() {
		return self::is_paid() ? __( 'Not yet tried with the paid ARForms. After you place a box, send the form once and look for the proof in the register.', 'liberonda-privacy' ) : '';
	}

	/** Published forms; templates and drafts cannot be sent. */
	public function forms() {
		global $wpdb;
		$out = array();
		// The free plugin does not show forms made with the paid one.
		$mine = self::is_paid() ? '' : ' AND arf_is_lite_form = 1';
		// phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- fixed table name and condition.
		foreach ( (array) $wpdb->get_results( "SELECT id, name FROM {$wpdb->prefix}arf_forms WHERE is_template = 0 AND ( status IS NULL OR status IN ( '', 'published' ) ){$mine} ORDER BY name LIMIT 300" ) as $form ) {
			$name             = trim( wp_strip_all_tags( html_entity_decode( wp_unslash( (string) $form->name ) ) ) );
			$out[ $form->id ] = '' === $name ? '#' . $form->id : $name;
		}
		return $out;
	}

	public function register() {
		foreach ( array( 'arflite', 'arf' ) as $prefix ) {
			add_filter( $prefix . '_additional_form_content_outside', array( $this, 'render' ), 20, 3 );
			// Asked only for forms sent by the script of the host, and by its captchas too.
			add_filter( $prefix . '_validate_form_outside_errors', array( $this, 'validate' ), 20, 2 );
			// Asked before every entry, whatever the request says about how it was sent.
			add_filter( $prefix . 'continuetocreate', array( $this, 'allow' ), 20, 2 );
			// Before the e-mails and before a payment page takes over.
			add_action( $prefix . 'aftercreateentry', array( $this, 'save' ), 5, 2 );
		}
	}

	/** $html holds the form up to its submit button, and everything printed before the form. */
	public function render( $html, $form, $uid = '' ) {
		if ( ! is_object( $form ) || empty( $form->id ) ) {
			return $html;
		}
		$consents = $this->html( $form->id, array(
			// The script of the host stops at a missing tick, as for its own fields. The message is ours.
			'item_class' => 'control-group',
		) );
		$consents = self::with_ids( $consents, $uid );
		$at = strrpos( $html, '<div class="arfsubmitbutton' );
		if ( '' === $consents || false === $at ) {
			return self::before_submit( $html, $consents );
		}
		// Inside the last page, so that a form with several pages asks at the end.
		$before = rtrim( substr( $html, 0, $at ) );
		$at     = '</div>' === substr( $before, -6 ) ? strlen( $before ) - 6 : $at;
		return substr( $html, 0, $at ) . $consents . substr( $html, $at );
	}

	/** The script of the host fails on a missing tick in a row without an id. */
	private static function with_ids( $html, $uid ) {
		$tags = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			$id = $tags->get_attribute( 'data-lbp-item' );
			if ( is_string( $id ) ) {
				$tags->set_attribute( 'id', 'arf_field_liberonda_privacy_' . $id . '_' . $uid . '_container' );
			}
		}
		return $tags->get_updated_html();
	}

	private function missing( $form_id ) {
		$form_id = (string) (int) $form_id;
		if ( ! isset( $this->missing[ $form_id ] ) ) {
			$this->missing[ $form_id ] = $this->errors( $form_id );
		}
		return $this->missing[ $form_id ];
	}

	public function validate( $errors, $form_id ) {
		$errors  = (array) $errors;
		$missing = $this->missing( $form_id );
		if ( $missing ) {
			// The one place for messages that belong to no field of the host.
			$own                         = isset( $errors['arf_message_error'] ) ? $errors['arf_message_error'] . ' ' : '';
			$errors['arf_message_error'] = $own . esc_html( implode( ' ', array_unique( $missing ) ) );
		}
		return $errors;
	}

	public function allow( $go_on, $form_id ) {
		return $go_on && ! $this->missing( $form_id );
	}

	public function save( $entry_id, $form_id ) {
		// Entries typed in the dashboard never showed the boxes. Its preview does, and takes entries too.
		// phpcs:ignore WordPress.Security.NonceVerification -- the host accepted the submission.
		if ( is_admin() && ! wp_doing_ajax() && ! isset( $_POST[ Liberonda_Privacy_Consent_Renderer::FIELD ] ) ) {
			return;
		}
		$forms = $this->forms();
		$this->record( (string) (int) $form_id, array(
			'source_title' => isset( $forms[ $form_id ] ) ? $forms[ $form_id ] : '',
			'object_id'    => $entry_id,
			'email'        => self::email_of( $form_id ),
		) );
	}

	/** Values are named by the number of their field: the e-mail fields of the form go first. */
	private static function email_of( $form_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.Security -- the host accepted the submission; sanitised in email_in().
		$values = isset( $_POST['item_meta'] ) && is_array( $_POST['item_meta'] ) ? wp_unslash( $_POST['item_meta'] ) : array();
		$mail   = array();
		$other  = array();
		// phpcs:ignore WordPress.DB -- fixed table name.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, type FROM {$wpdb->prefix}arf_fields WHERE form_id = %d ORDER BY id", $form_id ) ) as $field ) {
			if ( ! isset( $values[ $field->id ] ) ) {
				continue;
			}
			if ( 'email' === $field->type ) {
				$mail[] = $values[ $field->id ];
			} else {
				$other[] = $values[ $field->id ];
			}
		}
		$email = self::email_in( $mail );
		return $email ? $email : self::email_in( $other );
	}
}
