<?php
/**
 * Contact Form 7.
 *
 * Items appear before the submit button. Form-tags give full control:
 * [wpog_consents] marks the place for all items and [wpog_consent my_item]
 * places a single one, whatever its settings say. The 1.x tags still work.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPOG_Cf7 extends WPOG_Adapter {

	/** 1.x form-tags and the purpose they stood for. */
	const OLD_TAGS = array(
		'wpog_privacy_consent'   => 'privacy',
		'wpog_marketing_consent' => 'marketing',
	);

	public function key() {
		return 'cf7';
	}

	public function name() {
		return 'Contact Form 7';
	}

	public function available() {
		return defined( 'WPCF7_VERSION' ) && version_compare( WPCF7_VERSION, '5.4', '>=' );
	}

	public function forms() {
		return self::posts( 'wpcf7_contact_form' );
	}

	public function note() {
		return __( 'To choose the exact position, write [wpog_consents] in the form template. Use [wpog_consent item_id] to place a single item.', 'opengdpr' );
	}

	public function register() {
		add_action( 'wpcf7_init', array( $this, 'add_tags' ) );
		add_filter( 'wpog_consents_for_location', array( $this, 'add_tagged' ), 10, 3 );
		add_filter( 'wpcf7_form_elements', array( $this, 'inject' ) );
		add_filter( 'wpcf7_validate', array( $this, 'validate' ), 20 );
		add_filter( 'wpcf7_posted_data', array( $this, 'clean' ) );
		add_action( 'wpcf7_submit', array( $this, 'save' ), 10, 2 );
	}

	public function add_tags() {
		wpcf7_add_form_tag( 'wpog_consents', array( $this, 'render_rest' ), array( 'display-block' => true ) );
		wpcf7_add_form_tag( 'wpog_consent', array( $this, 'render_one' ), array( 'name-attr' => true, 'display-block' => true ) );
		wpcf7_add_form_tag( array_keys( self::OLD_TAGS ), array( $this, 'render_one' ), array( 'display-block' => true ) );
	}

	/** Item ids named by one form-tag. */
	private static function tag_ids( $tag ) {
		if ( ! isset( self::OLD_TAGS[ $tag->basetype ] ) ) {
			return array( sanitize_key( $tag->name ) );
		}
		$ids = array();
		foreach ( WPOG_Consents::all() as $item ) {
			if ( $item['purpose'] === self::OLD_TAGS[ $tag->basetype ] && WPOG_Consents::is_placed( $item, 'cf7', self::form_id() ) ) {
				$ids[] = $item['id'];
			}
		}
		return $ids;
	}

	/** Items a form places one by one. */
	private static function tagged( $form ) {
		$ids = array();
		foreach ( $form->scan_form_tags( array( 'type' => array_merge( array( 'wpog_consent' ), array_keys( self::OLD_TAGS ) ) ) ) as $tag ) {
			$ids = array_merge( $ids, self::tag_ids( $tag ) );
		}
		return $ids;
	}

	private static function form_id() {
		$form = wpcf7_get_current_contact_form();
		return $form ? (string) $form->id() : '';
	}

	/** A tag in the template places its item, also when the item's own settings do not. */
	public function add_tagged( $items, $source, $form_id ) {
		if ( 'cf7' !== $source || ! $form_id || ! ( $form = wpcf7_contact_form( $form_id ) ) ) {
			return $items;
		}
		foreach ( self::tagged( $form ) as $id ) {
			$item = WPOG_Consents::get( $id );
			if ( ! $item || ! $item['active'] || in_array( $id, wp_list_pluck( $items, 'id' ), true ) || WPOG_Consents::is_placed( $item, $source, $form_id ) ) {
				continue;
			}
			if ( 'all' === $item['conditions']['audience'] || is_user_logged_in() === ( 'logged' === $item['conditions']['audience'] ) ) {
				$items[] = $item;
			}
		}
		return $items;
	}

	private function markup( $ids ) {
		return $this->html( self::form_id(), array(
			'body_class' => 'wpcf7-form-control-wrap',
			'body_attrs' => function ( $id ) {
				return array( 'data-name' => 'wpog-' . $id );
			},
		), $ids );
	}

	public function render_one( $tag ) {
		return $this->markup( self::tag_ids( $tag ) );
	}

	/** Everything that is not placed one by one. */
	public function render_rest() {
		$form = wpcf7_get_current_contact_form();
		if ( ! $form ) {
			return '';
		}
		$ids = wp_list_pluck( WPOG_Consents::for_location( 'cf7', (string) $form->id() ), 'id' );
		return $this->markup( array_values( array_diff( $ids, self::tagged( $form ) ) ) );
	}

	public function inject( $html ) {
		$form = wpcf7_get_current_contact_form();
		if ( ! $form || $form->scan_form_tags( array( 'type' => 'wpog_consents' ) ) ) {
			return $html;
		}
		return self::before_submit( $html, $this->render_rest() );
	}

	public function validate( $result ) {
		foreach ( $this->errors( self::form_id() ) as $id => $message ) {
			$result->invalidate( array( 'type' => 'checkbox', 'basetype' => 'checkbox', 'name' => 'wpog-' . $id ), $message );
		}
		return $result;
	}

	/** Keep our field out of stored messages. */
	public function clean( $data ) {
		unset( $data[ WPOG_Consent_Renderer::FIELD ] );
		return $data;
	}

	public function save( $form, $result ) {
		$submission = WPCF7_Submission::get_instance();
		if ( ! $submission || 'mail_sent' !== $result['status'] ) {
			return;
		}
		$this->record( $form->id(), array(
			'source_title' => $form->title(),
			'email'        => self::email_in( $submission->get_posted_data() ),
			'page_url'     => $submission->get_meta( 'url' ),
		) );
	}
}
