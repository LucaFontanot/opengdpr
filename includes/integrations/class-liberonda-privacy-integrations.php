<?php
/**
 * Registry of host-plugin adapters and router for newsletter connections.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Integrations {

	/** @var Liberonda_Privacy_Integration[] */
	private static $items = array();

	public static function init() {
		// Host plugins are all loaded by now, whatever their load order.
		add_action( 'plugins_loaded', array( __CLASS__, 'boot' ), 20 );
		add_action( 'liberonda_privacy_consent_given', array( __CLASS__, 'on_given' ), 10, 2 );
		add_action( 'liberonda_privacy_consent_unconfirmed', array( __CLASS__, 'on_unconfirmed' ), 10, 2 );
		add_action( 'liberonda_privacy_consent_withdrawn', array( __CLASS__, 'on_withdrawn' ), 10, 2 );
		add_filter( 'liberonda_privacy_consent_must_confirm', array( __CLASS__, 'must_confirm' ), 10, 4 );
		add_filter( 'liberonda_privacy_texts_catalog', array( __CLASS__, 'texts' ) );
	}

	public static function texts( $catalog ) {
		$catalog['ac_act_unconfirmed'] = array(
			'section' => 'account',
			'label'   => 'History: not confirmed',
			'en'      => 'Ticked, but the address was not confirmed',
			'it'      => 'Spuntato, ma l’indirizzo non è stato confermato',
		);
		$catalog['forms_too_many'] = array(
			'section' => 'forms',
			'label'   => 'Too many forms sent',
			'en'      => 'Too many forms were sent from your network. Try again in an hour.',
			'it'      => 'Dalla tua rete sono stati inviati troppi moduli. Riprova tra un’ora.',
		);
		return $catalog;
	}

	public static function boot() {
		$classes = array();
		foreach ( Liberonda_Privacy_Loader::integration_files() as $file ) {
			$classes[] = 'Liberonda_Privacy_' . str_replace( ' ', '_', ucwords( str_replace( '-', ' ', substr( basename( $file, '.php' ), strlen( 'class-liberonda-privacy-' ) ) ) ) );
		}
		// File names give the end of the name; PHP class names are case-insensitive.
		foreach ( apply_filters( 'liberonda_privacy_integrations', $classes ) as $class ) {
			if ( ! is_subclass_of( $class, 'Liberonda_Privacy_Integration' ) || ( new ReflectionClass( $class ) )->isAbstract() ) {
				continue;
			}
			$i = new $class();
			self::$items[ $i->key() ] = $i;
			if ( $i->available() ) {
				$i->register();
			}
		}
	}

	/** @return Liberonda_Privacy_Integration[] */
	public static function all() {
		return self::$items;
	}

	public static function get( $key ) {
		return isset( self::$items[ $key ] ) ? self::$items[ $key ] : null;
	}

	/** Description for the admin app. */
	public static function describe() {
		$out  = array();
		$pair = function ( $map ) {
			$rows = array();
			foreach ( $map as $id => $title ) {
				$rows[] = array( 'id' => (string) $id, 'title' => (string) $title );
			}
			return $rows;
		};
		foreach ( self::$items as $key => $i ) {
			$on    = $i->available();
			$out[] = array(
				'key'       => $key,
				'name'      => $i->name(),
				'group'     => $i->group(),
				'available' => (bool) $on,
				'forms'     => $on ? $pair( $i->forms() ) : array(),
				'lists'     => $on ? $pair( $i->lists() ) : array(),
				'note'      => $i->note(),
			);
		}
		return $out;
	}

	/** Did the address leave one of the item's lists, or a sign-up form say that it is known? */
	public static function must_confirm( $must, $item, $email, $ctx ) {
		if ( $must || ! empty( $ctx['known'] ) ) {
			return true;
		}
		foreach ( is_email( $email ) ? $item['connect'] : array() as $c ) {
			$i = self::get( $c['provider'] );
			// On its own sign-up form the host has changed the state already.
			if ( $i instanceof Liberonda_Privacy_Adapter && $i->available() && ( ! isset( $ctx['source'] ) || $ctx['source'] !== $c['provider'] ) ) {
				try {
					if ( Liberonda_Privacy_Adapter::LEFT === $i->standing( $email, $c['list'] ) ) {
						return true;
					}
				} catch ( \Throwable $e ) {
					self::report( $c['provider'], 'standing', $e );
				}
			}
		}
		return false;
	}

	public static function on_given( $item, $ctx ) {
		// An objection box says what happens anyway: nobody asked to be added.
		self::route( 'subscribe', $item, array( 'asked' => 'objection' !== $item['kind'] ) + $ctx );
	}

	public static function on_unconfirmed( $item, $ctx ) {
		self::route( 'subscribe', $item, array( 'asked' => true, 'confirm' => true ) + $ctx );
	}

	public static function on_withdrawn( $item, $ctx ) {
		self::route( 'unsubscribe', $item, $ctx );
	}

	private static function route( $method, $item, $ctx ) {
		$email = isset( $ctx['email'] ) ? $ctx['email'] : '';
		if ( ! $email && ! empty( $ctx['user_id'] ) ) {
			$user  = get_userdata( $ctx['user_id'] );
			$email = $user ? $user->user_email : '';
		}
		if ( ! is_email( $email ) ) {
			return;
		}
		foreach ( $item['connect'] as $c ) {
			$i = self::get( $c['provider'] );
			if ( $i && $i->available() ) {
				try {
					$i->$method( $email, $c['list'], $ctx );
				} catch ( \Throwable $e ) {
					self::report( $c['provider'], $method, $e );
				}
			}
		}
	}

	/** A newsletter failure must never break the visitor's submission. */
	private static function report( $provider, $method, $e ) {
		error_log( '[Liberonda Privacy] ' . $provider . ' ' . $method . ': ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
	}
}
