<?php
/**
 * Routes for consent items and the proof register. All of them are for the
 * administrator, except the one that brings boxes of cached pages up to date.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_REST_Consents {

	const ACTIONS = array( 'given', 'unconfirmed', 'refused', 'shown', 'withdrawn', 'objected', 'lifted' );

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'liberonda_privacy_texts_catalog', array( __CLASS__, 'texts' ) );
	}

	public static function texts( $catalog ) {
		$catalog['consent_changed'] = array(
			'section' => 'forms',
			'label'   => 'The text of a box changed while the page was open',
			'en'      => 'The text of a box you ticked has changed. Please read it again and tick it again. If you still see the old text, reload the page.',
			'it'      => 'Il testo di una casella che hai spuntato è cambiato. Rileggilo e spunta di nuovo la casella. Se vedi ancora il vecchio testo, ricarica la pagina.',
		);
		return $catalog;
	}

	public static function routes() {
		// Public: cached pages refresh the boxes of their forms. Only texts the forms show anyway, limited.
		Liberonda_Privacy_REST::open( 'GET', '/consents/current', array( __CLASS__, 'current' ) );
		Liberonda_Privacy_REST::admin( 'GET', '/consents', array( __CLASS__, 'payload' ) );
		Liberonda_Privacy_REST::admin( 'PUT', '/consents', array( __CLASS__, 'save' ) );
		Liberonda_Privacy_REST::admin( 'POST', '/consents/preview', array( __CLASS__, 'preview' ) );
		Liberonda_Privacy_REST::admin( 'GET', '/records', array( __CLASS__, 'records' ) );
		Liberonda_Privacy_REST::admin( 'POST', '/records/withdraw', array( __CLASS__, 'withdraw' ) );
		Liberonda_Privacy_REST::admin( 'GET', '/records/export', array( __CLASS__, 'export' ) );
	}

	public static function payload() {
		$cats = array();
		if ( taxonomy_exists( 'product_cat' ) ) {
			foreach ( get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) ) as $t ) {
				$cats[] = array( 'id' => $t->term_id, 'name' => html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ) );
			}
		}
		return array(
			'items'        => Liberonda_Privacy_Consents::all(),
			'presets'      => array_values( Liberonda_Privacy_Presets::all() ),
			'integrations' => Liberonda_Privacy_Integrations::describe(),
			'locales'      => Liberonda_Privacy_Texts::locales(),
			'product_cats' => $cats,
		);
	}

	/** Current texts of items in use: { id: { token, html } }. They are public on the forms anyway. */
	public static function current( WP_REST_Request $r ) {
		if ( ! Liberonda_Privacy_REST::throttle( 'boxes', 300 ) ) {
			return new WP_Error( 'liberonda_privacy_slow_down', '', array( 'status' => 429 ) );
		}
		$locale = Liberonda_Privacy_Languages::valid( $r['locale'] );
		$ids    = array_slice( explode( ',', is_string( $r['items'] ) ? $r['items'] : '' ), 0, 50 );
		$out    = array();
		foreach ( Liberonda_Privacy_Consents::all() as $item ) {
			if ( $item['active'] && $item['locations'] && in_array( $item['id'], $ids, true ) ) {
				$out[ $item['id'] ] = array(
					'token' => Liberonda_Privacy_Consents::token( $item, $locale ),
					'html'  => Liberonda_Privacy_Languages::in( $locale, function () use ( $item, $locale ) {
						return Liberonda_Privacy_Consent_Renderer::item_html( $item, false, $locale );
					} ),
				);
			}
		}
		$response = new WP_REST_Response( (object) $out );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	public static function save( WP_REST_Request $r ) {
		$body = $r->get_json_params();
		// An incomplete body must not wipe the list.
		if ( ! isset( $body['items'] ) || ! is_array( $body['items'] ) ) {
			return new WP_Error( 'liberonda_privacy_bad_items', __( 'The list of consents is missing.', 'liberonda-privacy' ), array( 'status' => 400 ) );
		}
		Liberonda_Privacy_Consents::save_all( array_filter( $body['items'], 'is_array' ) );
		return self::payload();
	}

	/** Render an item that is not saved yet. Optional 'locale'. */
	public static function preview( WP_REST_Request $r ) {
		$body   = $r->get_json_params();
		$item   = Liberonda_Privacy_Consents::sanitize( isset( $body['item'] ) ? (array) $body['item'] : array() );
		$locale = isset( $body['locale'] ) && in_array( $body['locale'], Liberonda_Privacy_Texts::locales(), true ) ? $body['locale'] : null;
		return array(
			'html'     => Liberonda_Privacy_Consent_Renderer::wrap( Liberonda_Privacy_Consent_Renderer::item_html( $item, false, $locale ), 'preview' ),
			'segments' => Liberonda_Privacy_Label::segments( Liberonda_Privacy_Consents::localized( $item, 'label', $locale ) ),
		);
	}

	private static function filters( WP_REST_Request $r ) {
		$args = array();
		foreach ( array( 'item', 'purpose', 'source', 'search' ) as $key ) {
			$args[ $key ] = sanitize_text_field( (string) $r[ $key ] );
		}
		$args['action'] = in_array( $r['action'], self::ACTIONS, true ) ? $r['action'] : '';
		foreach ( array( 'from', 'to' ) as $key ) {
			$args[ $key ] = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $r[ $key ] ) ? $r[ $key ] : '';
		}
		return $args;
	}

	public static function records( WP_REST_Request $r ) {
		$args             = self::filters( $r );
		$args['page']     = max( 1, absint( $r['page'] ) );
		$args['per_page'] = min( 200, absint( $r['per_page'] ) ? absint( $r['per_page'] ) : 50 );
		$found            = Liberonda_Privacy_Records::query( $args );
		$found['rows']    = array_map( array( __CLASS__, 'row' ), $found['rows'] );
		$found['facets']  = Liberonda_Privacy_Records::facets();
		return $found;
	}

	/** Record that a person took back one consent, told to the owner by phone, letter and so on. */
	public static function withdraw( WP_REST_Request $r ) {
		$email = sanitize_email( (string) $r['email'] );
		$id    = sanitize_key( (string) $r['item'] );
		if ( ! is_email( $email ) || ! $id ) {
			return new WP_Error( 'liberonda_privacy_bad_withdrawal', __( 'Enter the full e-mail address and choose a consent.', 'liberonda-privacy' ), array( 'status' => 400 ) );
		}
		$state = Liberonda_Privacy_Records::state( $email );
		$given = isset( $state[ $id ] ) ? $state[ $id ] : null;
		if ( $given && 'consent' !== $given['kind'] ) {
			return new WP_Error( 'liberonda_privacy_not_optional', __( 'Only optional consents can be taken back.', 'liberonda-privacy' ), array( 'status' => 400 ) );
		}
		if ( ! $given || 'given' !== $given['action'] ) {
			return new WP_Error( 'liberonda_privacy_no_consent', __( 'This person has not given this consent, or already took it back.', 'liberonda-privacy' ), array( 'status' => 404 ) );
		}
		$item = Liberonda_Privacy_Consents::get( $id );
		if ( ! $item ) {
			// The box was deleted since; what the person agreed to is in the proof.
			$item            = Liberonda_Privacy_Consents::sanitize( array( 'id' => $id, 'kind' => 'consent', 'purpose' => $given['purpose'], 'label' => array( $given['locale'] => $given['text'] ) ) );
			$item['version'] = (int) $given['item_version'];
		}
		$row = Liberonda_Privacy_Records::withdraw( $item, array(
			'source'       => 'admin',
			/* translators: %s: name of the administrator */
			'source_title' => sprintf( __( 'Entered by %s', 'liberonda-privacy' ), wp_get_current_user()->display_name ),
			'email'        => $email,
			'user_id'      => (int) $given['user_id'],
			'locale'       => $given['locale'],
			'page_url'     => '',
			'by_staff'     => true,
		) );
		if ( ! $row ) {
			return new WP_Error( 'liberonda_privacy_not_saved', __( 'The withdrawal could not be saved.', 'liberonda-privacy' ), array( 'status' => 500 ) );
		}
		return self::row( Liberonda_Privacy_Records::get( $row ) );
	}

	/** Database row for the admin app. The subject hash stays on the server. */
	private static function row( $row ) {
		$item              = Liberonda_Privacy_Consents::get( $row['item'] );
		$source            = Liberonda_Privacy_Integrations::get( $row['source'] );
		$row['item_title'] = $item ? $item['title'] : $row['item'];
		$row['source_name'] = $source ? $source->name() : $row['source'];
		$row['documents']  = $row['documents'] ? json_decode( $row['documents'], true ) : array();
		$row['created_at'] = str_replace( ' ', 'T', $row['created_at'] ) . 'Z';
		$row['given_at']   = empty( $row['given_at'] ) ? null : str_replace( ' ', 'T', $row['given_at'] ) . 'Z';
		foreach ( array( 'id', 'item_version', 'object_id', 'user_id' ) as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}
		unset( $row['subject'] );
		return $row;
	}

	/** Prevent spreadsheets from running a cell that starts like a formula. */
	public static function csv_cell( $value ) {
		$value = (string) $value;
		return preg_match( '/^[=+\-@\t\r\n]/', $value ) ? "'" . $value : $value;
	}

	/** Sends the file and stops, reading the table in portions. */
	public static function export( WP_REST_Request $r ) {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, Squiz.PHP.DiscouragedFunctions -- blocked on some hosts.
		}
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="consent-records-' . gmdate( 'Y-m-d' ) . '.csv"' );
		self::write_csv( fopen( 'php://output', 'w' ), self::filters( $r ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/** Write the register to an open file, in portions. */
	public static function write_csv( $out, $args ) {
		$cols = array( 'id', 'created_at', 'submission', 'item', 'item_version', 'kind', 'purpose', 'action', 'text', 'documents', 'source', 'source_id', 'source_title', 'object_id', 'user_id', 'ip', 'user_agent', 'page_url', 'locale', 'given_at' );
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- spreadsheets need this to recognise UTF-8.
		fputcsv( $out, $cols, ',', '"', '' );
		$args['per_page'] = 500;
		do {
			$rows = Liberonda_Privacy_Records::query( $args )['rows'];
			foreach ( $rows as $row ) {
				$line = array();
				foreach ( $cols as $col ) {
					$line[] = self::csv_cell( isset( $row[ $col ] ) ? $row[ $col ] : '' );
				}
				fputcsv( $out, $line, ',', '"', '' );
				$args['before'] = $row;
			}
			fflush( $out );
		} while ( count( $rows ) === $args['per_page'] );
	}
}
