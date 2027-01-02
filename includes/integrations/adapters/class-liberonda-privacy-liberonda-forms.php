<?php
/**
 * Liberonda Forms.
 *
 * The host prints our boxes, asks for their errors and keeps with the message
 * what we give it. The proof is written when the message is accepted, which can
 * be days later: until then the texts that were read and the time stay with the
 * message, and disappear with it if it is refused or erased.
 *
 * The consent fields of Liberonda Forms are not ours: Liberonda Forms records them itself.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Liberonda_Forms extends Liberonda_Privacy_Adapter {

	/** Our key in the data that Liberonda Forms keeps with a message. */
	const META = 'liberonda_privacy';

	/** Liberonda Forms keeps 16 KB for all plugins together and refuses more: longer texts are compressed. */
	const PLAIN_BYTES = 8000;

	/** Fields of Liberonda Forms that ask the same as a purpose of ours: { field type: purpose }. */
	const SAME = array( 'privacy' => 'privacy', 'terms' => 'terms' );

	/** @var array Submissions of this request, { id: true }: here the device is the person's. */
	private $own = array();

	/** @var array The snapshot of the submission being received, until the next one begins: { form, data }. */
	private $last = array();

	public function key() {
		return 'liberonda-forms';
	}

	public function name() {
		return 'Liberonda Forms';
	}

	public function available() {
		return defined( 'LIBERONDA_FORMS_API_VERSION' ) && version_compare( LIBERONDA_FORMS_API_VERSION, '1.0', '>=' ) && class_exists( 'Liberonda\Forms\Api\Forms' );
	}

	public function forms() {
		$out = array();
		foreach ( self::all() as $form ) {
			$out[ $form['id'] ] = '' !== (string) $form['title'] ? $form['title'] : '#' . $form['id'];
		}
		asort( $out, SORT_NATURAL | SORT_FLAG_CASE );
		return $out;
	}

	private static function all( $args = array() ) {
		return \Liberonda\Forms\Api\Forms::query( $args + array( 'per_page' => 0 ) )['items'];
	}

	public function register() {
		add_filter( 'liberonda_forms_extra_html', array( $this, 'render' ), 10, 3 );
		add_filter( 'liberonda_forms_extra_errors', array( $this, 'validate' ), 10, 4 );
		add_filter( 'liberonda_forms_entry_meta', array( $this, 'keep' ), 10, 4 );
		add_action( 'liberonda_forms_entry_created', array( $this, 'save' ), 10, 2 );
		add_filter( 'liberonda_privacy_checks', array( $this, 'checks' ) );
		add_filter( 'liberonda_forms_form_notices', array( $this, 'notices' ), 10, 3 );
	}

	/* ---------- Boxes ---------- */

	/** Element id of a box in one copy of a form. */
	private static function box_id( $instance, $item_id ) {
		return $instance . '-lbp-' . $item_id;
	}

	public function render( $html, $form_id, $context ) {
		$ours = Liberonda_Privacy_Languages::in( Liberonda_Privacy_Languages::valid( $context['lang'] ), function () use ( $form_id ) {
			return $this->html( $form_id );
		} );
		if ( '' === $ours ) {
			return $html;
		}
		$instance = (string) $context['instance'];
		// phpcs:ignore WordPress.Security -- only compared.
		$sent = isset( $_POST['liberonda_forms_instance'] ) ? $_POST['liberonda_forms_instance'] : $instance;
		$tags = new WP_HTML_Tag_Processor( $ours );
		$item = '';
		$ids  = array();
		while ( $tags->next_tag() ) {
			if ( null !== $tags->get_attribute( 'data-lbp-item' ) ) {
				$item = (string) $tags->get_attribute( 'data-lbp-item' );
			}
			if ( $tags->has_class( 'lbp-consent__input' ) ) {
				$ids[ (string) $tags->get_attribute( 'id' ) ] = self::box_id( $instance, $item );
			}
			// Liberonda Forms prints the message of the server, and only in the copy that was sent.
			if ( $tags->has_class( 'lbp-consent__error' ) ) {
				$tags->set_attribute( 'hidden', true );
			}
			if ( $sent !== $instance ) {
				$tags->remove_attribute( 'checked' );
				$tags->remove_attribute( 'aria-invalid' );
			}
		}
		$ours = $tags->get_updated_html();
		// The message has to find its box, in whichever copy and also when parts of the page come from a cache.
		foreach ( $ids as $old => $new ) {
			foreach ( array( '', '-h', '-e' ) as $part ) {
				$ours = str_replace( '"' . $old . $part . '"', '"' . esc_attr( $new . $part ) . '"', $ours );
			}
		}
		return $html . $ours;
	}

	/* ---------- Answers ---------- */

	private static function values( $request ) {
		return Liberonda_Privacy_Consent_Renderer::posted( isset( $request[ Liberonda_Privacy_Consent_Renderer::FIELD ] ) ? $request[ Liberonda_Privacy_Consent_Renderer::FIELD ] : array() );
	}

	/**
	 * What the script sends comes without a nonce, so WordPress says that nobody
	 * is logged in. The cookie only tells which boxes the page had: nothing is
	 * done in the name of that account.
	 */
	private static function visitor( $context ) {
		return array( 'logged_in' => ! empty( $context['user_id'] ) || wp_validate_auth_cookie( '', 'logged_in' ) );
	}

	public function validate( $errors, $form_id, $request, $context ) {
		// Code that sends a message has no page with boxes.
		if ( 'api' === $context['source'] ) {
			return $errors;
		}
		// The name of the copy comes from the request. Liberonda Forms drops an error for an id it cannot
		// accept, and the form would pass without the tick.
		$copy  = $context['instance'];
		$copy  = is_string( $copy ) && preg_match( '/^lbf-' . (int) $form_id . '(-\d{1,3})?$/D', $copy ) ? $copy : 'lbf-' . (int) $form_id;
		$found = Liberonda_Privacy_Languages::in( Liberonda_Privacy_Languages::valid( $context['lang'] ), function () use ( $form_id, $request, $context ) {
			return $this->errors( $form_id, self::values( $request ), self::visitor( $context ) );
		} );
		foreach ( $found as $id => $message ) {
			$errors[ self::box_id( $copy, $id ) ] = $message;
		}
		return $errors;
	}

	/** What Liberonda Forms keeps with the message for us. */
	public function keep( $meta, $form_id, $request, $context ) {
		// One request can send several messages, also for different people.
		$this->last = array();
		$values     = self::values( $request );
		// A box that was not in the page, for example in an old copy from a cache, was not shown to anybody.
		$items = array_filter( Liberonda_Privacy_Consents::for_location( $this->key(), (string) $form_id, self::visitor( $context ) ), function ( $item ) use ( $values ) {
			return isset( $values['_seen'][ $item['id'] ] ) || ! empty( $values[ $item['id'] ] );
		} );
		if ( ! $items ) {
			return $meta;
		}
		$consents = Liberonda_Privacy_Records::snapshot( $items, $values, array( 'locale' => Liberonda_Privacy_Languages::valid( $context['lang'] ) ) );
		$json     = wp_json_encode( $consents );
		if ( strlen( $json ) > self::PLAIN_BYTES && function_exists( 'gzdeflate' ) ) {
			$consents = base64_encode( gzdeflate( $json, 9 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- the database keeps text, not bytes.
		}
		$meta[ self::META ] = array(
			'submission' => wp_generate_uuid4(),
			'given_at'   => current_time( 'mysql', true ),
			'consents'   => $consents,
		);
		$this->last = array( 'form' => (int) $form_id, 'data' => $meta[ self::META ] );
		$this->own[ $meta[ self::META ]['submission'] ] = true;
		return $meta;
	}

	/**
	 * Liberonda Forms keeps nothing if all plugins together gave it too much. A message
	 * accepted at once has its proof all the same.
	 */
	private function unstored( $entry ) {
		$last = $this->last;
		return $last && $last['form'] === (int) $entry['form_id'] && $entry['created_at'] >= $last['data']['given_at'] ? $last['data'] : array();
	}

	/** The message was accepted, at once or later by the staff. */
	public function save( $entry, $doc ) {
		$data = isset( $entry['meta'][ self::META ] ) ? $entry['meta'][ self::META ] : $this->unstored( $entry );
		if ( ! isset( $data['submission'], $data['given_at'], $data['consents'] ) ) {
			return;
		}
		$consents = $data['consents'];
		if ( is_string( $consents ) ) {
			$consents = json_decode( (string) gzinflate( (string) base64_decode( $consents ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- written by keep().
		}
		$email = '';
		foreach ( (array) $doc['fields'] as $field ) {
			$value = isset( $entry['data'][ $field['key'] ] ) ? $entry['data'][ $field['key'] ] : '';
			if ( '' === $email && 'email' === $field['type'] && is_string( $value ) && is_email( $value ) ) {
				$email = $value;
			}
		}
		$own = isset( $this->own[ $data['submission'] ] );
		$done = Liberonda_Privacy_Records::log_snapshot( $consents, array(
			'submission'   => $data['submission'],
			'given_at'     => $own ? '' : $data['given_at'],
			'source'       => $this->key(),
			'source_id'    => (string) $entry['form_id'],
			'source_title' => isset( $doc['title'] ) ? $doc['title'] : '',
			'object_id'    => $entry['id'],
			'user_id'      => $entry['user_id'],
			'email'        => $email,
			'page_url'     => $entry['source_url'],
			// Forms have no nonce, because pages are cached: another site could have sent this one.
			'proved'       => false,
			'by_staff'     => ! $own,
		) );
		if ( ! $done && is_callable( array( 'Liberonda\Forms\Api\Entries', 'add_note' ) ) ) {
			\Liberonda\Forms\Api\Entries::add_note( $entry['id'], __( 'Liberonda Privacy could not record all the consents of this message in its register.', 'liberonda-privacy' ) );
		}
	}

	/* ---------- The same question twice ---------- */

	/** Names of our boxes on a form that ask what a field of the form asks already. */
	private function same( $doc, $form_id ) {
		$asked = array_intersect_key( self::SAME, array_flip( wp_list_pluck( isset( $doc['fields'] ) ? (array) $doc['fields'] : array(), 'type' ) ) );
		$out   = array();
		foreach ( $asked ? wp_list_filter( Liberonda_Privacy_Consents::all(), array( 'active' => true, 'display' => 'checkbox' ) ) : array() as $item ) {
			if ( in_array( $item['purpose'], $asked, true ) && Liberonda_Privacy_Consents::is_placed( $item, $this->key(), (string) $form_id ) ) {
				$out[] = $item['title'];
			}
		}
		return $out;
	}

	/** The published forms with such boxes, as readable names. */
	private function doubles() {
		$out = array();
		foreach ( Liberonda_Privacy_Consents::all() ? self::all( array( 'status' => 'published' ) ) : array() as $form ) {
			foreach ( $this->same( $form['doc'], $form['id'] ) as $title ) {
				/* translators: 1: title of a form, 2: name of a consent box */
				$out[] = sprintf( __( '“%1$s” (box “%2$s”)', 'liberonda-privacy' ), $form['title'], $title );
			}
		}
		return $out;
	}

	/** The same warning in the editor of Liberonda Forms, while the form is being written. */
	public function notices( $notices, $doc, $form_id ) {
		foreach ( $this->same( $doc, $form_id ) as $title ) {
			$notices[] = array(
				'plugin'  => 'Liberonda Privacy',
				/* translators: %s: name of a consent box */
				'message' => sprintf( __( 'The box “%s” of Liberonda Privacy appears on this form and asks the same thing as a field of the form, so visitors are asked twice. Remove the field, or do not show the box on this form.', 'liberonda-privacy' ), $title ),
				'url'     => admin_url( 'admin.php?page=liberonda-privacy-consents' ),
			);
		}
		return $notices;
	}

	private static function explain( $doubles ) {
		$list = implode( ', ', array_slice( $doubles, 0, 5 ) ) . ( count( $doubles ) > 5 ? ', …' : '' );
		/* translators: %s: list of forms, each with the name of a box */
		return sprintf( __( 'These forms already have a field of their own for the same thing, so visitors are asked twice: %s. Remove the field in Liberonda Forms, or do not show the box on that form. Until then both answers are recorded.', 'liberonda-privacy' ), $list );
	}

	public function note() {
		$doubles = $this->available() ? $this->doubles() : array();
		return $doubles ? self::explain( $doubles ) : '';
	}

	public function checks( $items ) {
		$doubles = $this->doubles();
		if ( $doubles ) {
			$items[] = array(
				'id'     => 'liberonda_forms_twice',
				'area'   => 'consents',
				'status' => 'warn',
				'title'  => __( 'Some forms ask the same thing twice', 'liberonda-privacy' ),
				'why'    => self::explain( $doubles ),
				'law'    => '',
				'fix'    => array( 'label' => __( 'Open the consents', 'liberonda-privacy' ), 'url' => admin_url( 'admin.php?page=liberonda-privacy-consents' ) ),
			);
		}
		return $items;
	}
}
