<?php
/**
 * OpenForms.
 *
 * The host prints our boxes, asks for their errors and keeps with the message
 * what we give it. The proof is written when the message is accepted, which can
 * be days later: until then the texts that were read and the time stay with the
 * message, and disappear with it if it is refused or erased.
 *
 * The consent fields of OpenForms are not ours: OpenForms records them itself.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPOG_Openforms extends WPOG_Adapter {

	/** Our key in the data that OpenForms keeps with a message. */
	const META = 'opengdpr';

	/** OpenForms keeps 16 KB for all plugins together and refuses more: longer texts are compressed. */
	const PLAIN_BYTES = 8000;

	/** Fields of OpenForms that ask the same as a purpose of ours: { field type: purpose }. */
	const SAME = array( 'privacy' => 'privacy', 'terms' => 'terms' );

	/** @var array Submissions of this request, { id: true }: here the device is the person's. */
	private $own = array();

	/** @var array The snapshot of the submission being received, until the next one begins: { form, data }. */
	private $last = array();

	public function key() {
		return 'openforms';
	}

	public function name() {
		return 'OpenForms';
	}

	public function available() {
		return defined( 'OPENFORMS_API_VERSION' ) && version_compare( OPENFORMS_API_VERSION, '1.0', '>=' ) && class_exists( 'OpenForms\Api\Forms' );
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
		return \OpenForms\Api\Forms::query( $args + array( 'per_page' => 0 ) )['items'];
	}

	public function register() {
		add_filter( 'openforms_extra_html', array( $this, 'render' ), 10, 3 );
		add_filter( 'openforms_extra_errors', array( $this, 'validate' ), 10, 4 );
		add_filter( 'openforms_entry_meta', array( $this, 'keep' ), 10, 4 );
		add_action( 'openforms_entry_created', array( $this, 'save' ), 10, 2 );
		add_filter( 'wpog_checks', array( $this, 'checks' ) );
		add_filter( 'openforms_form_notices', array( $this, 'notices' ), 10, 3 );
	}

	/* ---------- Boxes ---------- */

	/** Element id of a box in one copy of a form. */
	private static function box_id( $instance, $item_id ) {
		return $instance . '-wpog-' . $item_id;
	}

	public function render( $html, $form_id, $context ) {
		$ours = WPOG_Languages::in( WPOG_Languages::valid( $context['lang'] ), function () use ( $form_id ) {
			return $this->html( $form_id );
		} );
		if ( '' === $ours ) {
			return $html;
		}
		$instance = (string) $context['instance'];
		// phpcs:ignore WordPress.Security -- only compared.
		$sent = isset( $_POST['opf_instance'] ) ? $_POST['opf_instance'] : $instance;
		$tags = new WP_HTML_Tag_Processor( $ours );
		$item = '';
		$ids  = array();
		while ( $tags->next_tag() ) {
			if ( null !== $tags->get_attribute( 'data-wpog-item' ) ) {
				$item = (string) $tags->get_attribute( 'data-wpog-item' );
			}
			if ( $tags->has_class( 'wpog-consent__input' ) ) {
				$ids[ (string) $tags->get_attribute( 'id' ) ] = self::box_id( $instance, $item );
			}
			// OpenForms prints the message of the server, and only in the copy that was sent.
			if ( $tags->has_class( 'wpog-consent__error' ) ) {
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
		return WPOG_Consent_Renderer::posted( isset( $request[ WPOG_Consent_Renderer::FIELD ] ) ? $request[ WPOG_Consent_Renderer::FIELD ] : array() );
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
		// The name of the copy comes from the request. OpenForms drops an error for an id it cannot
		// accept, and the form would pass without the tick.
		$copy  = $context['instance'];
		$copy  = is_string( $copy ) && preg_match( '/^opf-' . (int) $form_id . '(-\d{1,3})?$/D', $copy ) ? $copy : 'opf-' . (int) $form_id;
		$found = WPOG_Languages::in( WPOG_Languages::valid( $context['lang'] ), function () use ( $form_id, $request, $context ) {
			return $this->errors( $form_id, self::values( $request ), self::visitor( $context ) );
		} );
		foreach ( $found as $id => $message ) {
			$errors[ self::box_id( $copy, $id ) ] = $message;
		}
		return $errors;
	}

	/** What OpenForms keeps with the message for us. */
	public function keep( $meta, $form_id, $request, $context ) {
		// One request can send several messages, also for different people.
		$this->last = array();
		$values     = self::values( $request );
		// A box that was not in the page, for example in an old copy from a cache, was not shown to anybody.
		$items = array_filter( WPOG_Consents::for_location( $this->key(), (string) $form_id, self::visitor( $context ) ), function ( $item ) use ( $values ) {
			return isset( $values['_seen'][ $item['id'] ] ) || ! empty( $values[ $item['id'] ] );
		} );
		if ( ! $items ) {
			return $meta;
		}
		$consents = WPOG_Records::snapshot( $items, $values, array( 'locale' => WPOG_Languages::valid( $context['lang'] ) ) );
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
	 * OpenForms keeps nothing if all plugins together gave it too much. A message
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
		$done = WPOG_Records::log_snapshot( $consents, array(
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
		if ( ! $done && is_callable( array( 'OpenForms\Api\Entries', 'add_note' ) ) ) {
			\OpenForms\Api\Entries::add_note( $entry['id'], __( 'OpenGDPR could not record all the consents of this message in its register.', 'opengdpr' ) );
		}
	}

	/* ---------- The same question twice ---------- */

	/** Names of our boxes on a form that ask what a field of the form asks already. */
	private function same( $doc, $form_id ) {
		$asked = array_intersect_key( self::SAME, array_flip( wp_list_pluck( isset( $doc['fields'] ) ? (array) $doc['fields'] : array(), 'type' ) ) );
		$out   = array();
		foreach ( $asked ? wp_list_filter( WPOG_Consents::all(), array( 'active' => true, 'display' => 'checkbox' ) ) : array() as $item ) {
			if ( in_array( $item['purpose'], $asked, true ) && WPOG_Consents::is_placed( $item, $this->key(), (string) $form_id ) ) {
				$out[] = $item['title'];
			}
		}
		return $out;
	}

	/** The published forms with such boxes, as readable names. */
	private function doubles() {
		$out = array();
		foreach ( WPOG_Consents::all() ? self::all( array( 'status' => 'published' ) ) : array() as $form ) {
			foreach ( $this->same( $form['doc'], $form['id'] ) as $title ) {
				/* translators: 1: title of a form, 2: name of a consent box */
				$out[] = sprintf( __( '“%1$s” (box “%2$s”)', 'opengdpr' ), $form['title'], $title );
			}
		}
		return $out;
	}

	/** The same warning in the editor of OpenForms, while the form is being written. */
	public function notices( $notices, $doc, $form_id ) {
		foreach ( $this->same( $doc, $form_id ) as $title ) {
			$notices[] = array(
				'plugin'  => 'OpenGDPR',
				/* translators: %s: name of a consent box */
				'message' => sprintf( __( 'The box “%s” of OpenGDPR appears on this form and asks the same thing as a field of the form, so visitors are asked twice. Remove the field, or do not show the box on this form.', 'opengdpr' ), $title ),
				'url'     => admin_url( 'admin.php?page=wpog-consents' ),
			);
		}
		return $notices;
	}

	private static function explain( $doubles ) {
		$list = implode( ', ', array_slice( $doubles, 0, 5 ) ) . ( count( $doubles ) > 5 ? ', …' : '' );
		/* translators: %s: list of forms, each with the name of a box */
		return sprintf( __( 'These forms already have a field of their own for the same thing, so visitors are asked twice: %s. Remove the field in OpenForms, or do not show the box on that form. Until then both answers are recorded.', 'opengdpr' ), $list );
	}

	public function note() {
		$doubles = $this->available() ? $this->doubles() : array();
		return $doubles ? self::explain( $doubles ) : '';
	}

	public function checks( $items ) {
		$doubles = $this->doubles();
		if ( $doubles ) {
			$items[] = array(
				'id'     => 'openforms_twice',
				'area'   => 'consents',
				'status' => 'warn',
				'title'  => __( 'Some forms ask the same thing twice', 'opengdpr' ),
				'why'    => self::explain( $doubles ),
				'law'    => '',
				'fix'    => array( 'label' => __( 'Open the consents', 'opengdpr' ), 'url' => admin_url( 'admin.php?page=wpog-consents' ) ),
			);
		}
		return $items;
	}
}
