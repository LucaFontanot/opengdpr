<?php
/**
 * Consent items: every checkbox or notice that can be placed on a form,
 * checkout, registration page or anywhere else. Stored as one ordered list.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Consents {

	const OPTION = 'liberonda_privacy_consents';

	/** Replaced texts: { item id: { version: { label, help, kind, until } } }. */
	const HISTORY = 'liberonda_privacy_consents_history';

	/** How long a page may stay open or cached and still be accepted with its old text. */
	const HISTORY_DAYS = 90;
	const HISTORY_MAX  = 20;

	/**
	 * An 'objection' is an opt-out box: ticking it means no. It is what art. 130(4)
	 * of the Italian privacy code asks for when a shop writes to its own customers.
	 */
	const KINDS    = array( 'notice', 'consent', 'agreement', 'declaration', 'objection' );
	const PRODUCTS = array( 'all', 'digital', 'service', 'physical' );
	const PURPOSES = array( 'privacy', 'terms', 'marketing', 'profiling', 'third_party', 'age', 'special', 'custom' );

	public static function all() {
		$items = get_option( self::OPTION, array() );
		return is_array( $items ) ? array_values( $items ) : array();
	}

	public static function get( $id ) {
		foreach ( self::all() as $item ) {
			if ( $item['id'] === $id ) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * Active items for a place, in display order.
	 *
	 * @param string $source    Integration key, e.g. 'cf7' or 'woocommerce_checkout'.
	 * @param string $source_id Form id; '' where the place has no sub-items.
	 * @param array  $ctx       { logged_in?, country?, product_cats?, products? }. Only the facts that
	 *                          are known are tested; unknown facts never hide an item.
	 */
	public static function for_location( $source, $source_id = '', $ctx = array() ) {
		$out = array();
		foreach ( self::all() as $item ) {
			if ( $item['active'] && self::is_placed( $item, $source, $source_id ) && self::matches( $item, $ctx ) ) {
				$out[] = $item;
			}
		}
		return apply_filters( 'liberonda_privacy_consents_for_location', $out, $source, $source_id, $ctx );
	}

	public static function is_placed( $item, $source, $source_id = '' ) {
		$loc = (array) $item['locations'];
		return in_array( $source, $loc, true ) || in_array( $source . ':*', $loc, true )
			|| ( '' !== (string) $source_id && in_array( $source . ':' . $source_id, $loc, true ) );
	}

	private static function matches( $item, $ctx ) {
		$c      = $item['conditions'];
		$logged = isset( $ctx['logged_in'] ) ? (bool) $ctx['logged_in'] : is_user_logged_in();
		if ( ( 'guest' === $c['audience'] && $logged ) || ( 'logged' === $c['audience'] && ! $logged ) ) {
			return false;
		}
		if ( $c['countries'] && ! empty( $ctx['country'] ) && ! in_array( strtoupper( $ctx['country'] ), $c['countries'], true ) ) {
			return false;
		}
		if ( $c['product_cats'] && isset( $ctx['product_cats'] ) && ! array_intersect( $c['product_cats'], array_map( 'intval', $ctx['product_cats'] ) ) ) {
			return false;
		}
		// Items saved before this condition existed have no value.
		if ( ! empty( $c['products'] ) && 'all' !== $c['products'] && isset( $ctx['products'] ) && ! in_array( $c['products'], $ctx['products'], true ) ) {
			return false;
		}
		return true;
	}

	/** Text of a field ('label', 'help', 'error') in the visitor's language. */
	public static function localized( $item, $field, $locale = null ) {
		$locale = $locale ? $locale : Liberonda_Privacy_Languages::current();
		$map    = isset( $item[ $field ] ) ? (array) $item[ $field ] : array();
		if ( ! empty( $map[ $locale ] ) ) {
			return $map[ $locale ];
		}
		$lang = Liberonda_Privacy_Language::code( $locale );
		foreach ( $map as $loc => $text ) {
			if ( '' !== $text && Liberonda_Privacy_Language::code( $loc ) === $lang ) {
				return $text;
			}
		}
		foreach ( array( 'en_US', Liberonda_Privacy_Languages::owner() ) as $fallback ) {
			if ( ! empty( $map[ $fallback ] ) ) {
				return $map[ $fallback ];
			}
		}
		if ( array_filter( $map ) ) {
			return current( array_filter( $map ) );
		}
		return 'error' === $field ? Liberonda_Privacy_Texts::get( 'consent_required', $locale ) : '';
	}

	/**
	 * Names the exact text a page shows: "version.locale.signature". The
	 * signature covers the text, so a made-up token or one of a deleted item
	 * whose id is used again does not match.
	 */
	public static function token( $item, $locale = null ) {
		$locale = $locale ? $locale : Liberonda_Privacy_Languages::current();
		$text   = wp_json_encode( array( $item['id'], (int) $item['version'], $item['kind'], $locale, self::localized( $item, 'label', $locale ), self::localized( $item, 'help', $locale ) ) );
		return (int) $item['version'] . '.' . $locale . '.' . substr( hash_hmac( 'sha256', $text, wp_salt( 'auth' ) ), 0, 16 );
	}

	/** The item with the text a token names and its 'locale', or null when the token cannot be trusted. */
	public static function from_token( $item, $token ) {
		if ( ! is_string( $token ) || ! preg_match( '/^(\d{1,9})\.([a-z]{2,3}(?:_[A-Za-z0-9]+)*)\.[0-9a-f]{16}$/', $token, $m ) ) {
			return null;
		}
		if ( (int) $m[1] !== (int) $item['version'] ) {
			$history = get_option( self::HISTORY, array() );
			$old     = isset( $history[ $item['id'] ][ (int) $m[1] ] ) ? $history[ $item['id'] ][ (int) $m[1] ] : null;
			// A box of another kind asked something else: a tick can even mean the opposite.
			if ( ! $old || $old['kind'] !== $item['kind'] || $old['until'] < time() - self::HISTORY_DAYS * DAY_IN_SECONDS ) {
				return null;
			}
			$item = array_merge( $item, array( 'label' => $old['label'], 'help' => $old['help'], 'version' => (int) $m[1] ) );
		}
		return hash_equals( self::token( $item, $m[2] ), $token ) ? array_merge( $item, array( 'locale' => $m[2] ) ) : null;
	}

	/**
	 * The item as the person saw it.
	 *
	 * @param array $item   Current item.
	 * @param array $values From Liberonda_Privacy_Consent_Renderer::posted(). Values set by code have
	 *                      no '_seen' and mean the current text.
	 * @return array|null Null for a tick on a text we cannot name: it proves nothing, ask again.
	 */
	public static function as_seen( $item, $values ) {
		if ( ! isset( $values['_seen'] ) ) {
			return $item;
		}
		$seen = isset( $values['_seen'][ $item['id'] ] ) ? self::from_token( $item, $values['_seen'][ $item['id'] ] ) : null;
		if ( $seen ) {
			return $seen;
		}
		// An objection always counts, whatever the wording was.
		return 'text' === $item['display'] || 'objection' === $item['kind'] || empty( $values[ $item['id'] ] ) ? $item : null;
	}

	public static function save_all( $items ) {
		$previous = array();
		foreach ( self::all() as $item ) {
			$previous[ $item['id'] ] = $item;
		}
		$history = get_option( self::HISTORY, array() );
		$history = is_array( $history ) ? $history : array();
		$out     = array();
		foreach ( (array) $items as $raw ) {
			$item = self::sanitize( (array) $raw );
			if ( ! $item || isset( $out[ $item['id'] ] ) ) {
				continue;
			}
			$old = isset( $previous[ $item['id'] ] ) ? $previous[ $item['id'] ] : null;
			// The proof refers to a version, so a new meaning needs a new number.
			$changed         = $old && ( $old['label'] != $item['label'] || $old['help'] != $item['help'] || $old['kind'] !== $item['kind'] ); // phpcs:ignore Universal.Operators.StrictComparisons -- the order of the languages does not matter.
			$item['version'] = $old ? (int) $old['version'] + ( $changed ? 1 : 0 ) : 1;
			if ( $changed ) {
				$history[ $item['id'] ][ (int) $old['version'] ] = array(
					'label' => $old['label'],
					'help'  => $old['help'],
					'kind'  => $old['kind'],
					'until' => time(),
				);
			}
			$out[ $item['id'] ] = $item;
		}
		foreach ( $history as $id => $versions ) {
			$versions = array_filter( $versions, function ( $v ) {
				return $v['until'] > time() - self::HISTORY_DAYS * DAY_IN_SECONDS;
			} );
			$history[ $id ] = array_slice( $versions, -self::HISTORY_MAX, null, true );
		}
		update_option( self::HISTORY, array_filter( array_intersect_key( $history, $out ) ), false );
		update_option( self::OPTION, array_values( $out ) );
		do_action( 'liberonda_privacy_consents_saved', array_values( $out ) );
		return array_values( $out );
	}

	/** Add or replace one item by id. */
	public static function save( $item ) {
		$items = self::all();
		$id    = isset( $item['id'] ) ? sanitize_key( $item['id'] ) : '';
		foreach ( $items as $i => $existing ) {
			if ( $existing['id'] === $id ) {
				$items[ $i ] = array_merge( $existing, $item );
				self::save_all( $items );
				return self::get( $id );
			}
		}
		if ( ! $id ) {
			$item['id'] = 'c_' . strtolower( wp_generate_password( 8, false ) );
		}
		$items[] = $item;
		self::save_all( $items );
		return self::get( sanitize_key( $item['id'] ) );
	}

	public static function delete( $id ) {
		self::save_all( array_filter( self::all(), function ( $i ) use ( $id ) {
			return $i['id'] !== $id;
		} ) );
	}

	public static function sanitize( $in ) {
		$id = sanitize_key( isset( $in['id'] ) ? $in['id'] : '' );
		if ( '' === $id ) {
			$id = 'c_' . strtolower( wp_generate_password( 8, false ) );
		}
		$pick = function ( $key, $allowed, $default ) use ( $in ) {
			return isset( $in[ $key ] ) && in_array( $in[ $key ], $allowed, true ) ? $in[ $key ] : $default;
		};
		$texts = function ( $key ) use ( $in ) {
			$out = array();
			foreach ( isset( $in[ $key ] ) ? (array) $in[ $key ] : array() as $locale => $text ) {
				if ( is_string( $text ) && preg_match( '/^[a-z]{2,3}(_[A-Za-z0-9]+)*$/', (string) $locale ) ) {
					$out[ $locale ] = Liberonda_Privacy_Label::sanitize( $text );
				}
			}
			return $out;
		};
		$kind = $pick( 'kind', self::KINDS, 'consent' );
		$c    = isset( $in['conditions'] ) ? (array) $in['conditions'] : array();

		$connect = array();
		foreach ( isset( $in['connect'] ) ? (array) $in['connect'] : array() as $row ) {
			if ( ! empty( $row['provider'] ) ) {
				$connect[] = array(
					'provider' => sanitize_key( $row['provider'] ),
					'list'     => sanitize_text_field( isset( $row['list'] ) ? $row['list'] : '' ),
				);
			}
		}

		return array(
			'id'         => $id,
			'title'      => sanitize_text_field( isset( $in['title'] ) ? $in['title'] : $id ),
			'kind'       => $kind,
			'purpose'    => $pick( 'purpose', self::PURPOSES, 'custom' ),
			// Only a notice makes sense without a box to tick.
			'display'    => 'notice' === $kind ? $pick( 'display', array( 'checkbox', 'text' ), 'text' ) : 'checkbox',
			// Consent must be freely given (art. 7(4) GDPR), so it can never be mandatory.
			'required'   => ! in_array( $kind, array( 'consent', 'objection' ), true ) && ! empty( $in['required'] ),
			'label'      => $texts( 'label' ),
			'help'       => $texts( 'help' ),
			'error'      => $texts( 'error' ),
			'locations'  => array_values( array_unique( array_filter(
				isset( $in['locations'] ) ? (array) $in['locations'] : array(),
				function ( $l ) {
					return is_string( $l ) && preg_match( '/^[a-z0-9_]+(:[A-Za-z0-9_*.\-]+)?$/', $l );
				}
			) ) ),
			'conditions' => array(
				'audience'     => isset( $c['audience'] ) && in_array( $c['audience'], array( 'all', 'guest', 'logged' ), true ) ? $c['audience'] : 'all',
				'product_cats' => array_values( array_filter( array_map( 'absint', isset( $c['product_cats'] ) ? (array) $c['product_cats'] : array() ) ) ),
				'products'     => isset( $c['products'] ) && in_array( $c['products'], self::PRODUCTS, true ) ? $c['products'] : 'all',
				'countries'    => array_values( array_filter( array_map( 'strtoupper', array_map( 'sanitize_key', isset( $c['countries'] ) ? (array) $c['countries'] : array() ) ) ) ),
			),
			'connect'    => $connect,
			// Repeat the accepted text in the order e-mails.
			'email'      => ! empty( $in['email'] ),
			'link_mode'  => $pick( 'link_mode', array( 'tab', 'modal' ), 'tab' ),
			'active'     => ! isset( $in['active'] ) || ! empty( $in['active'] ),
			'version'    => 1,
		);
	}
}
