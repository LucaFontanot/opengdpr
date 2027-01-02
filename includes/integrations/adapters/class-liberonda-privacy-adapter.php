<?php
/**
 * What the form and newsletter adapters have in common: markup adjusted to the
 * host form, validation, recording and withdrawals started in the host plugin.
 *
 * The file name sorts before the adapters, so the class exists when they load.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class Liberonda_Privacy_Adapter extends Liberonda_Privacy_Integration {

	/**
	 * Host forms add their message as last child of the row or of its text.
	 * Give it a line of its own, and show only one message per box.
	 */
	const CSS = '.lbp-consents .lbp-consent{flex-wrap:wrap}'
		. '.lbp-consents .lbp-consent>:not(input,.lbp-consent__body){flex:0 0 100%;order:9;box-sizing:border-box}'
		// Classes that make a row a field of the host also bring its spacing.
		. '.lbp-consents--box-none .lbp-consent{margin:0!important;padding:0!important}'
		// The log-in screen draws its own boxes, which have no size of their own.
		. '.login .lbp-consents--theme input.lbp-consent__input{width:1rem;min-width:1rem}'
		. '.lbp-consent:has(.wpcf7-not-valid-tip,.wpforms-error,.evf-error,.frm_error,.error.text-danger,.forminator-error-message,.elementor-message,.lbf-extra-error) .lbp-consent__error{display:none}';

	/** What a host knows about an address and a list, see standing(). */
	const UNKNOWN = 'unknown';
	const ON      = 'on';
	const NEVER   = 'never';
	const PENDING = 'pending';
	const LEFT    = 'left';

	/** Confirmation e-mails to one address per day and host. */
	const MAX_QUESTIONS = 3;

	/** Errors found in this request, { form id: { item id: message } }. */
	private $errors = array();

	/** Item ids the next rendering is limited to, or null for all. */
	private static $subset = null;

	/**
	 * Markup of the items placed on a form, with the errors of this request.
	 *
	 * @param string $form_id Form id.
	 * @param array  $look    How the markup fits the host, all optional:
	 *                        item_class, body_class: extra classes;
	 *                        body_attrs, input_attrs: function( item id, item ) returning attributes;
	 *                        seen_name: name of the hidden field that lists the texts shown;
	 *                        anchor: function( item id ) returning the id of an empty element at the
	 *                        end of the item, for hosts that look up the field by element id.
	 * @param array  $ids     Limit to these items; null for all.
	 */
	protected function html( $form_id = '', $look = array(), $ids = null ) {
		self::$subset = $ids;
		add_filter( 'liberonda_privacy_consents_for_location', array( __CLASS__, 'apply_subset' ), 100 );
		$html = Liberonda_Privacy_Consent_Renderer::html( $this->key(), (string) $form_id );
		remove_filter( 'liberonda_privacy_consents_for_location', array( __CLASS__, 'apply_subset' ), 100 );
		self::$subset = null;
		if ( ! $html ) {
			return '';
		}
		if ( ! in_array( self::CSS, (array) wp_styles()->get_data( 'liberonda_privacy_forms', 'after' ), true ) ) {
			wp_add_inline_style( 'liberonda_privacy_forms', self::CSS );
		}
		return $this->adjust( $html, (string) $form_id, $look );
	}

	/** @internal */
	public static function apply_subset( $items ) {
		$subset = self::$subset;
		return null === $subset ? $items : array_values( array_filter( $items, function ( $i ) use ( $subset ) {
			return in_array( $i['id'], $subset, true );
		} ) );
	}

	private function adjust( $html, $form_id, $look ) {
		$errors = isset( $this->errors[ $form_id ] ) ? $this->errors[ $form_id ] : array();
		$tags   = new WP_HTML_Tag_Processor( $html );
		$id     = '';
		$set    = function ( $attrs ) use ( $tags ) {
			foreach ( $attrs as $name => $value ) {
				$tags->set_attribute( $name, $value );
			}
		};
		while ( $tags->next_tag() ) {
			if ( $tags->has_class( 'lbp-consents__seen' ) ) {
				if ( ! empty( $look['seen_name'] ) ) {
					$tags->set_attribute( 'name', $look['seen_name'] );
				}
			} elseif ( null !== $tags->get_attribute( 'data-lbp-notice' ) ) {
				if ( ! empty( $look['item_class'] ) ) {
					$tags->add_class( $look['item_class'] );
				}
			} elseif ( null !== $tags->get_attribute( 'data-lbp-item' ) ) {
				$id = (string) $tags->get_attribute( 'data-lbp-item' );
				if ( ! empty( $look['item_class'] ) ) {
					$tags->add_class( $look['item_class'] );
				}
			} elseif ( $tags->has_class( 'lbp-consent__input' ) ) {
				if ( ! empty( $look['input_attrs'] ) ) {
					$set( call_user_func( $look['input_attrs'], $id, Liberonda_Privacy_Consents::get( $id ) ) );
				}
				if ( isset( $errors[ $id ] ) ) {
					$tags->set_attribute( 'aria-invalid', 'true' );
				}
			} elseif ( $tags->has_class( 'lbp-consent__body' ) ) {
				if ( ! empty( $look['body_class'] ) ) {
					$tags->add_class( $look['body_class'] );
				}
				if ( ! empty( $look['body_attrs'] ) ) {
					$set( call_user_func( $look['body_attrs'], $id, Liberonda_Privacy_Consents::get( $id ) ) );
				}
			} elseif ( isset( $errors[ $id ] ) && $tags->has_class( 'lbp-consent__error' ) ) {
				$tags->remove_attribute( 'hidden' );
			}
		}
		$html = $tags->get_updated_html();
		if ( ! empty( $look['anchor'] ) ) {
			$html = preg_replace_callback(
				'/(data-lbp-item="([^"]+)".*?)(<span class="lbp-consent__error")/s',
				function ( $m ) use ( $look ) {
					return $m[1] . '<span id="' . esc_attr( call_user_func( $look['anchor'], $m[2] ) ) . '"></span>' . $m[3];
				},
				$html
			);
		}
		return $html;
	}

	/** For hosts that validate with jQuery Validate: our wording instead of the generic one. */
	public static function required_message( $id, $item ) {
		return $item && $item['required'] ? array( 'data-msg-required' => Liberonda_Privacy_Label::text( Liberonda_Privacy_Consents::localized( $item, 'error' ), false ) ) : array();
	}

	/** Missing mandatory items as { id: message }; remembered for a re-rendered form. */
	protected function errors( $form_id = '', $values = null, $ctx = array() ) {
		$errors = Liberonda_Privacy_Consent_Renderer::validate( $this->key(), (string) $form_id, $ctx, $values );
		$this->errors[ (string) $form_id ] = $errors;
		return $errors;
	}

	/** Store the proof of an accepted submission. $ctx: see Liberonda_Privacy_Records::log(). */
	protected function record( $form_id = '', $ctx = array(), $values = null ) {
		$ctx = array_merge( array( 'page_url' => self::page_url() ), array_filter( $ctx ) );
		return Liberonda_Privacy_Consent_Renderer::record( $this->key(), (string) $form_id, $ctx, $values );
	}

	/** Address of the page the form was on; AJAX and REST calls only know the referrer. */
	protected static function page_url() {
		$url = wp_get_raw_referer();
		return $url && wp_validate_redirect( $url, '' ) ? $url : home_url( add_query_arg( array() ) );
	}

	/** The submitter's e-mail: a field named like one first, then any valid address. */
	protected static function email_in( $data ) {
		$named = '';
		$any   = '';
		$data  = (array) $data;
		array_walk_recursive( $data, function ( $value, $key ) use ( &$named, &$any ) {
			if ( ! is_string( $value ) || ! is_email( trim( $value ) ) ) {
				return;
			}
			$value = sanitize_email( trim( $value ) );
			$any   = $any ? $any : $value;
			if ( ! $named && preg_match( '/e?-?mail/i', (string) $key ) ) {
				$named = $value;
			}
		} );
		return $named ? $named : $any;
	}

	/**
	 * Insert markup right before a form's submit button without splitting a
	 * paragraph that holds it.
	 *
	 * @param string $html     Form markup.
	 * @param string $consents Markup to insert.
	 * @param string $wrapper  Pattern of an element around the button to insert before instead.
	 */
	protected static function before_submit( $html, $consents, $wrapper = '' ) {
		if ( '' === $consents ) {
			return $html;
		}
		if ( $wrapper && preg_match_all( $wrapper, $html, $m, PREG_OFFSET_CAPTURE ) ) {
			$at = end( $m[0] )[1];
			return substr( $html, 0, $at ) . $consents . substr( $html, $at );
		}
		if ( ! preg_match_all( '/<(?:input|button)\b[^>]*\btype=(["\']?)(?:submit|image)\1[^>]*>/i', $html, $m, PREG_OFFSET_CAPTURE ) ) {
			$end = stripos( $html, '</form>' );
			return false === $end ? $html . $consents : substr( $html, 0, $end ) . $consents . substr( $html, $end );
		}
		$at     = end( $m[0] )[1];
		$before = substr( $html, 0, $at );
		$after  = substr( $html, $at );
		if ( preg_match( '/<p\b[^>]*>(?!.*<\/p>)(.*)$/is', $before, $p, PREG_OFFSET_CAPTURE ) ) {
			// A block element inside a paragraph would make the browser close it early.
			$own = preg_match( '/<(input|select|textarea|img)\b/i', $p[1][0] ) || '' !== trim( wp_strip_all_tags( $p[1][0] ) );
			if ( $own ) {
				return $before . '</p>' . $consents . '<p>' . $after;
			}
			$at = $p[0][1];
			return substr( $html, 0, $at ) . $consents . substr( $html, $at );
		}
		return $before . $consents . $after;
	}

	/**
	 * UNKNOWN: the host does not know the address. ON: subscribed to the list.
	 * NEVER: subscribed, and never was on this list. PENDING: known, but the
	 * address never confirmed; some hosts note every new account like this. LEFT: anything else, also
	 * when the host cannot tell whether the person was on the list before.
	 */
	public function standing( $email, $list ) {
		return self::UNKNOWN;
	}

	/** Add the address at once. */
	protected function add( $email, $list ) {
		return false;
	}

	/**
	 * Let the host ask the address to confirm, and add it only then.
	 *
	 * @param bool $fresh The address never refused anything, so where the owner
	 *                    chose to do without confirmations it may be added.
	 */
	protected function ask( $email, $list, $fresh ) {
		return false;
	}

	/** Counts forms, not lists: one box can be connected to many. */
	private function may_ask( $email, $submission ) {
		static $known = array();
		$who = $this->key() . '|' . strtolower( $email );
		$key = $who . '|' . $submission;
		if ( '' === $submission || ! isset( $known[ $key ] ) ) {
			$known[ $key ] = Liberonda_Privacy_REST::hit( 'optin|' . $who, DAY_IN_SECONDS ) <= self::MAX_QUESTIONS;
		}
		return $known[ $key ];
	}

	/**
	 * Only somebody who has proved to read the address is added directly.
	 * Everybody else may have typed the address of another person.
	 */
	public function subscribe( $email, $list, $ctx = array() ) {
		$standing = $this->standing( $email, $list );
		if ( self::ON === $standing ) {
			return true;
		}
		if ( ! empty( $ctx['proved'] ) ) {
			return $this->add( $email, $list );
		}
		if ( isset( $ctx['asked'] ) && ! $ctx['asked'] ) {
			if ( self::LEFT === $standing ) {
				return false;
			}
			if ( self::NEVER === $standing ) {
				return $this->add( $email, $list );
			}
		}
		if ( ! $this->may_ask( $email, isset( $ctx['submission'] ) ? $ctx['submission'] : '' ) ) {
			return false;
		}
		return $this->ask( $email, $list, empty( $ctx['confirm'] ) && in_array( $standing, array( self::UNKNOWN, self::NEVER ), true ) );
	}

	/**
	 * The owner of the address followed the link in the host's e-mail: what was
	 * ticked for lists they are now on becomes a consent.
	 *
	 * @param bool $all The confirmation is about the person, not about lists.
	 */
	protected function confirmed( $email, $all = false ) {
		foreach ( is_email( $email ) ? Liberonda_Privacy_Records::unconfirmed( $email ) : array() as $id => $row ) {
			$item = Liberonda_Privacy_Consents::get( $id );
			if ( ! $item ) {
				continue;
			}
			$mine = wp_list_filter( $item['connect'], array( 'provider' => $this->key() ) );
			$here = $mine ? $all : $row['source'] === $this->key();
			foreach ( $here ? array() : $mine as $c ) {
				$here = $here || self::ON === $this->standing( $email, $c['list'] );
			}
			if ( $here ) {
				Liberonda_Privacy_Records::confirm( $item, $row, array(
					'email'        => $email,
					'user_id'      => (int) $row['user_id'],
					'source'       => $this->key(),
					'source_title' => $this->name(),
				) );
			}
		}
	}

	/**
	 * The person unsubscribed in the host plugin: record a withdrawal for every
	 * item that had put them there. Items already withdrawn are left alone,
	 * which also ends the round trip when the withdrawal started on our side.
	 *
	 * @param string $email Address.
	 * @param array  $lists List ids left, or null for all of them.
	 */
	protected function withdrawn( $email, $lists = null ) {
		if ( ! is_email( $email ) ) {
			return;
		}
		foreach ( Liberonda_Privacy_Records::state( $email ) as $id => $row ) {
			$item = Liberonda_Privacy_Consents::get( $id );
			// Without an objection the person receives the messages, so leaving counts there too.
			$on = $item && ( 'given' === $row['action'] && 'consent' === $item['kind'] || 'shown' === $row['action'] && 'objection' === $item['kind'] );
			if ( ! $on ) {
				continue;
			}
			$mine = wp_list_filter( $item['connect'], array( 'provider' => $this->key() ) );
			$here = $mine
				? null === $lists || array_intersect( wp_list_pluck( $mine, 'list' ), array_map( 'strval', $lists ) )
				: $row['source'] === $this->key();
			if ( $here ) {
				Liberonda_Privacy_Records::withdraw( $item, array(
					'email'        => $email,
					'user_id'      => (int) $row['user_id'],
					'source'       => $this->key(),
					'source_title' => $this->name(),
				) );
			}
		}
	}

	/** Titles of posts as { id: title }, for hosts that store forms as posts. */
	protected static function posts( $type, $extra = array() ) {
		$out = array();
		foreach ( get_posts( array_merge( array( 'post_type' => $type, 'numberposts' => 300, 'orderby' => 'title', 'order' => 'ASC', 'suppress_filters' => false ), $extra ) ) as $p ) {
			$out[ $p->ID ] = $p->post_title ? $p->post_title : '#' . $p->ID;
		}
		return $out;
	}
}
