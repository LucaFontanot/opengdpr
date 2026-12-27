<?php
/**
 * One-time upgrade of settings and records written by version 1.x.
 * Old options stay in place so that a rollback is possible. The two old log
 * tables are copied in small steps and removed 90 days after the copy.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- copies and removes old tables under a database lock, so nothing may come from a cache.

class WPOG_Migrate {

	/** { form: last copied id, shop: last copied id, done: timestamp when finished } */
	const COPY = 'wpog_migrate_records';

	const OLD_LOGS = array( 'form' => 'wpog_form_consent_log', 'shop' => 'wpog_terms_consent_log' );

	public static function init() {
		// Order e-mails can be read only once the shop has registered its orders.
		add_action( 'init', array( __CLASS__, 'copy_records' ), 99 );
		add_action( 'wpog_daily_event', array( __CLASS__, 'clean_old_logs' ) );
		add_action( 'pre_uninstall_plugin', array( __CLASS__, 'keep_data' ) );
	}

	/**
	 * Version 1.x had another folder name and deletes settings and proofs when
	 * it is removed. They belong to this version now.
	 */
	public static function keep_data( $plugin ) {
		if ( 'wp-opengdpr.php' !== basename( $plugin ) || WPOG_PLUGIN_BASENAME === $plugin ) {
			return;
		}
		$file = WP_PLUGIN_DIR . '/' . dirname( $plugin ) . '/uninstall.php';
		if ( file_exists( $file ) ) {
			wp_delete_file( $file );
		}
		if ( file_exists( $file ) ) {
			wp_die( esc_html__( 'The old version was not deleted, because it would delete your settings and proofs of consent too. Remove its folder by hand.', 'opengdpr' ) );
		}
	}

	public static function from_v1() {
		if ( get_option( 'wpog_migrated_v2' ) ) {
			// Back from 1.x: the settings are here already, the proofs collected meanwhile are not.
			$state = get_option( self::COPY );
			if ( is_array( $state ) ) {
				update_option( self::COPY, array_merge( $state, array( 'done' => 0 ) ) );
			}
			return;
		}
		$old = array();
		foreach ( array( 'general', 'banner', 'popup', 'categories', 'translations', 'form_consent', 'terms_consent', 'blocker_rules' ) as $name ) {
			$value        = get_option( 'wpog_' . $name, array() );
			$old[ $name ] = is_array( $value ) ? $value : array();
		}
		$old['translations'] += self::early_labels( $old );
		self::general( $old );
		self::design( $old );
		self::texts( $old['translations'] );
		self::consents( $old );
		self::rules( $old );
		$extra = trim( wp_strip_all_tags( (string) get_option( 'wpog_cookie_policy', '' ) ) );
		if ( '' !== $extra ) {
			WPOG_Settings::update( 'profile', array( 'extra_cookie' => $extra ) );
		}
		add_option( self::COPY, array( 'form' => 0, 'shop' => 0, 'done' => 0 ) );
		WPOG_Settings::update( 'setup', array( 'status' => 'started' ) );
		update_option( 'wpog_migrated_v2', gmdate( 'c' ), false );
	}

	/** Snippets saved before they had a switch go on running. */
	public static function keep_scripts() {
		$saved = get_option( 'wpog_general', array() );
		if ( WPOG_Scripts::all() && ! isset( $saved['advanced'] ) ) {
			WPOG_Settings::update( 'general', array( 'advanced' => 1 ) );
		}
	}

	/** Before 1.5.1 the checkbox texts were kept with the modules. */
	private static function early_labels( $old ) {
		$out = array();
		if ( version_compare( (string) get_option( 'wpog_db_version' ), '1.5.1', '>=' ) ) {
			return $out;
		}
		$map = array(
			'form_consent'  => array(
				'checkbox_main_label'      => 'form_privacy_checkbox_label',
				'checkbox_marketing_label' => 'form_marketing_checkbox_label',
			),
			'terms_consent' => array(
				'terms_checkbox_label'     => 'terms_terms_checkbox_label',
				'privacy_checkbox_label'   => 'terms_privacy_checkbox_label',
				'marketing_checkbox_label' => 'terms_marketing_checkbox_label',
			),
		);
		// The texts shipped with 1.x are not a choice of the owner.
		$shipped = '/^I (have read and accept the <a|consent to receive commercial communications and updates\.$|would like to receive offers and updates by email\.$)/';
		foreach ( $map as $module => $keys ) {
			foreach ( $keys as $from => $to ) {
				if ( ! empty( $old[ $module ][ $from ] ) && is_string( $old[ $module ][ $from ] ) && ! preg_match( $shipped, $old[ $module ][ $from ] ) ) {
					$out[ $to ] = $old[ $module ][ $from ];
				}
			}
		}
		return $out;
	}

	private static function general( $old ) {
		$g = $old['general'];
		$n = array_intersect_key( $g, array_flip( array( 'enabled', 'consent_duration', 'policy_version', 'privacy_url', 'privacy_page_id', 'cookie_url', 'cookie_page_id', 'log_enabled', 'log_retention_days' ) ) );
		if ( isset( $g['autoblocker_enabled'] ) ) {
			$n['blocking'] = $g['autoblocker_enabled'];
		}
		if ( isset( $g['tracking_enabled'] ) ) {
			$n['detections'] = $g['tracking_enabled'];
		}
		if ( ! empty( $old['terms_consent']['terms_page_id'] ) ) {
			$n['terms_page_id'] = $old['terms_consent']['terms_page_id'];
		}
		if ( empty( $n['privacy_page_id'] ) && empty( $n['privacy_url'] ) && ! empty( $old['terms_consent']['privacy_page_id'] ) ) {
			$n['privacy_page_id'] = $old['terms_consent']['privacy_page_id'];
		}
		// Two logs become one: keep the longer period, where 0 means forever.
		$keep = array();
		foreach ( array( 'form_consent', 'terms_consent' ) as $module ) {
			if ( isset( $old[ $module ]['log_retention_days'] ) ) {
				$keep[] = absint( $old[ $module ]['log_retention_days'] );
			}
		}
		if ( $keep ) {
			$n['records_retention_days'] = in_array( 0, $keep, true ) ? 0 : max( $keep );
		}
		WPOG_Settings::update( 'general', $n );
	}

	private static function design( $old ) {
		$b = $old['banner'];
		$p = $old['popup'];
		$g = $old['general'];
		if ( ! $b && ! $p ) {
			return;
		}
		$map = array(
			'surface'      => 'bg_color',
			'text'         => 'text_color',
			'button'       => 'primary_bg',
			'button_text'  => 'primary_text',
			'button2'      => 'secondary_bg',
			'button2_text' => 'secondary_text',
		);
		$colors = array();
		foreach ( $map as $new => $key ) {
			if ( ! empty( $b[ $key ] ) ) {
				$colors[ $new ] = $b[ $key ];
			}
		}
		foreach ( array( 'toggle_on', 'toggle_off' ) as $key ) {
			if ( ! empty( $p[ $key ] ) ) {
				$colors[ $key ] = $p[ $key ];
			}
		}
		$pos    = isset( $b['position'] ) ? $b['position'] : 'bottom';
		$pos    = 'left' === $pos ? 'bottom-left' : ( 'right' === $pos ? 'bottom-right' : $pos );
		$layout = in_array( $pos, array( 'top', 'bottom' ), true ) ? 'bar' : ( 'center' === $pos ? 'modal' : 'box' );
		$design = array(
			'colors'      => $colors,
			'banner'      => array( 'layout' => $layout, 'position' => $pos ),
			'shape'       => array(),
			'type'        => array(),
			'preferences' => array(),
			'launcher'    => array(),
		);
		if ( isset( $b['border_radius'] ) ) {
			$design['shape']['button_radius'] = $b['border_radius'];
		}
		if ( isset( $p['border_radius'] ) ) {
			$design['shape']['radius'] = $p['border_radius'];
		}
		if ( isset( $b['font_size'] ) ) {
			$design['type']['size'] = $b['font_size'];
		}
		foreach ( array( 'overlay', 'logo', 'animation' ) as $key ) {
			if ( isset( $b[ $key ] ) ) {
				$design['banner'][ $key ] = $b[ $key ];
			}
		}
		if ( isset( $p['width'] ) ) {
			$design['preferences']['width'] = $p['width'];
		}
		if ( isset( $g['fab_enabled'] ) && ! $g['fab_enabled'] ) {
			$design['launcher']['style'] = 'hidden';
		}
		if ( isset( $g['fab_position'] ) ) {
			$design['launcher']['position'] = $g['fab_position'];
		}
		WPOG_Settings::update( 'design', array_filter( $design ) );
	}

	private static function texts( $t ) {
		$map = array(
			'banner_message'         => 'banner_message',
			'banner_accept_all'      => 'banner_accept',
			'banner_reject_all'      => 'banner_reject',
			'banner_customize'       => 'banner_customize',
			'banner_privacy_link'    => 'link_privacy',
			'banner_cookie_link'     => 'link_cookie',
			'popup_title'            => 'prefs_title',
			'popup_save'             => 'prefs_save',
			'popup_always_active'    => 'prefs_always_on',
			'popup_necessary_label'  => 'cat_necessary',
			'popup_necessary_desc'   => 'cat_necessary_desc',
			'popup_functional_label' => 'cat_functional',
			'popup_functional_desc'  => 'cat_functional_desc',
			'popup_analytics_label'  => 'cat_analytics',
			'popup_analytics_desc'   => 'cat_analytics_desc',
			'popup_marketing_label'  => 'cat_marketing',
			'popup_marketing_desc'   => 'cat_marketing_desc',
			'fab_aria_label'         => 'launcher_label',
		);
		$new = array();
		foreach ( $map as $from => $to ) {
			if ( ! empty( $t[ $from ] ) && is_string( $t[ $from ] ) ) {
				$new[ $to ] = WPOG_Label::from_html( $t[ $from ] );
			}
		}
		if ( $new ) {
			WPOG_Texts::save( WPOG_Languages::owner(), $new );
		}
	}

	private static function consents( $old ) {
		$fc     = array_merge( array( 'enabled' => 1, 'checkbox_main_enabled' => 1, 'checkbox_main_required' => 1, 'checkbox_marketing_enabled' => 0, 'cf7_enabled' => 1, 'cf7_form_ids' => array(), 'wpforms_enabled' => 1, 'wpforms_form_ids' => array() ), $old['form_consent'] );
		$tc     = array_merge( array( 'enabled' => 1, 'woocommerce_enabled' => 1, 'require_terms_acceptance' => 1, 'require_privacy_acceptance' => 1, 'show_marketing_consent' => 0, 'require_age_verification' => 0, 'minimum_age' => 18, 'wc_registration_consent' => 1 ), $old['terms_consent'] );
		$locale = WPOG_Languages::owner();
		$text   = function ( $key ) use ( $old, $locale ) {
			return empty( $old['translations'][ $key ] ) ? array() : array( $locale => WPOG_Label::from_html( $old['translations'][ $key ] ) );
		};
		$places = array();
		foreach ( array( 'cf7', 'wpforms' ) as $k ) {
			if ( $fc['enabled'] && $fc[ $k . '_enabled' ] ) {
				foreach ( $fc[ $k . '_form_ids' ] ? $fc[ $k . '_form_ids' ] : array( '*' ) as $id ) {
					$places[] = $k . ':' . $id;
				}
			}
		}
		$shop  = $tc['enabled'] && $tc['woocommerce_enabled'];
		$items = array();
		$add   = function ( $id, $purpose, $kind, $on, $locations, $extra = array() ) use ( &$items ) {
			if ( $on && $locations ) {
				$preset  = WPOG_Presets::get( $id );
				$items[] = array_merge( $preset ? $preset : array( 'id' => $id, 'purpose' => $purpose, 'kind' => $kind ), array( 'locations' => $locations ), array_filter( $extra ) );
			}
		};
		$add( 'privacy_forms', 'privacy', 'notice', $fc['checkbox_main_enabled'], $places, array( 'label' => $text( 'form_privacy_checkbox_label' ), 'error' => $text( 'form_privacy_error' ), 'display' => 'checkbox', 'required' => (bool) $fc['checkbox_main_required'] ) );
		$add( 'marketing_forms', 'marketing', 'consent', $fc['checkbox_marketing_enabled'], $places, array( 'label' => $text( 'form_marketing_checkbox_label' ) ) );
		$add( 'terms_shop', 'terms', 'agreement', $shop && $tc['require_terms_acceptance'], array( 'woocommerce_checkout' ), array( 'label' => $text( 'terms_terms_checkbox_label' ), 'error' => $text( 'terms_terms_error_message' ) ) );
		$privacy_at = $tc['wc_registration_consent'] ? array( 'woocommerce_checkout', 'woocommerce_register' ) : array( 'woocommerce_checkout' );
		$add( 'privacy_shop', 'privacy', 'notice', $shop && $tc['require_privacy_acceptance'], $privacy_at, array( 'label' => $text( 'terms_privacy_checkbox_label' ), 'error' => $text( 'terms_privacy_error_message' ), 'display' => 'checkbox', 'required' => true ) );
		$add( 'marketing_shop', 'marketing', 'consent', $shop && ( $tc['show_marketing_consent'] || $tc['wc_registration_consent'] ), array_merge( $tc['show_marketing_consent'] ? array( 'woocommerce_checkout' ) : array(), $tc['wc_registration_consent'] ? array( 'woocommerce_register' ) : array() ), array( 'label' => $text( 'terms_marketing_checkbox_label' ) ) );

		$age = (int) $tc['minimum_age'];
		$add( 'age_shop', 'age', 'declaration', $shop && $tc['require_age_verification'], array( 'woocommerce_checkout' ), array(
			'label' => array_map( function ( $label ) use ( $age ) {
				return str_replace( '{min_age}', $age, $label );
			}, $text( 'terms_age_checkbox_label' ) ) + array_map( function ( $label ) use ( $age ) {
				return str_replace( '{age}', $age, $label );
			}, WPOG_Language::each( 'Dichiaro di avere almeno {age} anni.', 'I am at least {age} years old.' ) ),
		) );
		if ( $items ) {
			WPOG_Consents::save_all( $items );
		}
	}

	/** Domain rules and hand-written cookie tables become custom services. */
	private static function rules( $old ) {
		$services = array();
		foreach ( $old['blocker_rules'] as $r ) {
			if ( ! empty( $r['domain'] ) ) {
				$slug              = 'custom-' . sanitize_title( $r['domain'] . ( isset( $r['path'] ) ? $r['path'] : '' ) );
				$services[ $slug ] = array(
					'name'     => ! empty( $r['note'] ) ? $r['note'] : $r['domain'],
					'category' => isset( $r['category'] ) ? $r['category'] : 'marketing',
					'domains'  => array( $r['domain'] . ( isset( $r['path'] ) ? rtrim( $r['path'], '/' ) : '' ) ),
					'active'   => ! empty( $r['active'] ),
				);
			}
		}
		foreach ( $old['categories'] as $cat => $data ) {
			foreach ( isset( $data['cookies'] ) ? (array) $data['cookies'] : array() as $c ) {
				$provider = ! empty( $c['provider'] ) ? $c['provider'] : WPOG_Settings::site_name();
				$slug     = 'custom-' . $cat . '-' . sanitize_title( $provider );
				if ( ! isset( $services[ $slug ] ) ) {
					$services[ $slug ] = array( 'name' => $provider, 'provider' => $provider, 'category' => $cat, 'domains' => array(), 'active' => true );
				}
				$services[ $slug ]['cookies'][] = array(
					'name'     => $c['name'],
					'duration' => isset( $c['duration'] ) ? $c['duration'] : '',
					'purpose'  => isset( $c['purpose'] ) ? $c['purpose'] : '',
				);
				if ( ! empty( $c['privacy'] ) ) {
					$services[ $slug ]['privacy_url'] = $c['privacy'];
				}
			}
		}
		foreach ( $services as $slug => $service ) {
			WPOG_Services::save_custom( $slug, $service );
		}
	}

	/**
	 * Copies the old logs into the unified table, a few seconds at a time, on
	 * as many requests as it takes. Rows and progress are saved together, so an
	 * interrupted copy resumes without losing or repeating a proof.
	 */
	public static function copy_records() {
		global $wpdb;
		$state = get_option( self::COPY );
		if ( ! is_array( $state ) || $state['done'] || ! self::lock( 'copy', 0 ) ) {
			return;
		}
		// Another request may have advanced since the option was loaded.
		$state = maybe_unserialize( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::COPY ) ) );
		$until = microtime( true ) + 4;
		foreach ( self::OLD_LOGS as $log => $table ) {
			$table = $wpdb->prefix . $table;
			if ( ! self::exists( $table ) ) {
				continue;
			}
			do {
				if ( microtime( true ) > $until ) {
					self::unlock( 'copy' );
					return;
				}
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE id > %d ORDER BY id LIMIT 200', $table, $state[ $log ] ), ARRAY_A );
				$wpdb->query( 'START TRANSACTION' );
				foreach ( $rows as $row ) {
					foreach ( 'form' === $log ? self::form_records( $row ) : array( self::shop_record( $row ) ) as $record ) {
						if ( ! $wpdb->insert( WPOG_Records::table(), $record ) ) {
							$wpdb->query( 'ROLLBACK' );
							self::unlock( 'copy' );
							return;
						}
					}
					$state[ $log ] = (int) $row['id'];
				}
				if ( $rows ) {
					update_option( self::COPY, $state );
				}
				$wpdb->query( 'COMMIT' );
			} while ( $rows );
		}
		$state['done'] = time();
		update_option( self::COPY, $state );
		self::unlock( 'copy' );
	}

	private static function common( $row ) {
		return array(
			'submission' => substr( $row['consent_id'], 0, 36 ),
			'ip'         => (string) $row['ip_address'],
			'user_agent' => mb_substr( (string) $row['user_agent'], 0, 255 ),
			'page_url'   => (string) $row['page_url'],
			// Old dates are in site time, new ones in UTC.
			'created_at' => get_gmt_from_date( $row['consent_date'] ),
		);
	}

	private static function form_records( $row ) {
		$base = self::common( $row ) + array(
			'source'       => (string) $row['form_type'],
			'source_id'    => (string) $row['form_id'],
			'source_title' => (string) $row['form_title'],
		);
		$out  = array(
			$base + array( 'item' => 'privacy_forms', 'kind' => 'notice', 'purpose' => 'privacy', 'action' => $row['consent_given'] ? 'given' : 'refused', 'text' => $row['consent_text'] ),
		);
		if ( $row['marketing_consent'] ) {
			$out[] = $base + array( 'item' => 'marketing_forms', 'kind' => 'consent', 'purpose' => 'marketing', 'action' => 'given' );
		}
		return $out;
	}

	private static function shop_record( $row ) {
		$kinds   = array( 'terms' => 'agreement', 'marketing' => 'consent', 'age' => 'declaration' );
		$sources = array( 'registration' => 'woocommerce_register', 'account' => 'woocommerce_account' );
		$type    = $row['document_type'];
		return self::common( $row ) + array(
			'item'      => $type . '_shop',
			'kind'      => isset( $kinds[ $type ] ) ? $kinds[ $type ] : 'notice',
			'purpose'   => $type,
			'action'    => $row['consent_given'] ? 'given' : ( 'account' === $row['context'] ? 'withdrawn' : 'refused' ),
			'text'      => trim( 'v' . $row['document_version'] . ' ' . $row['document_hash'] ),
			'source'    => isset( $sources[ $row['context'] ] ) ? $sources[ $row['context'] ] : 'woocommerce_checkout',
			'object_id' => (int) $row['order_id'],
			'user_id'   => (int) $row['user_id'],
			'subject'   => WPOG_Records::subject( self::email( (int) $row['order_id'], (int) $row['user_id'] ) ),
		);
	}

	private static function email( $order_id, $user_id ) {
		static $known = array();
		$key = $order_id . ':' . $user_id;
		if ( ! isset( $known[ $key ] ) ) {
			$order = $order_id && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
			$email = $order && is_callable( array( $order, 'get_billing_email' ) ) ? $order->get_billing_email() : '';
			if ( ! $email && $order_id ) {
				$email = get_post_meta( $order_id, '_billing_email', true );
			}
			$user          = $email || ! $user_id ? null : get_userdata( $user_id );
			$known[ $key ] = $user ? $user->user_email : (string) $email;
		}
		return $known[ $key ];
	}

	/** The copies follow the owner's retention period; the originals must too. */
	public static function clean_old_logs() {
		global $wpdb;
		$state = get_option( self::COPY );
		if ( ! is_array( $state ) || ! $state['done'] ) {
			return;
		}
		$days = (int) WPOG_Settings::get( 'general', 'records_retention_days' );
		foreach ( self::OLD_LOGS as $log => $table ) {
			$table = $wpdb->prefix . $table;
			if ( ! self::exists( $table ) ) {
				continue;
			}
			if ( $state['done'] < time() - 90 * DAY_IN_SECONDS ) {
				$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $table ) );
				// Version 1.x would create it again and count from one.
				$state[ $log ] = 0;
				update_option( self::COPY, $state );
			} elseif ( $days ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE consent_date < %s', $table, gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
			}
		}
	}

	private static function exists( $table ) {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * One request at a time. The database frees the lock when the connection
	 * ends, so a crash cannot leave it behind.
	 *
	 * @return bool False while another request holds it; true also on servers
	 *              without named locks, which must still be able to upgrade.
	 */
	public static function lock( $name, $wait ) {
		global $wpdb;
		return '0' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', self::lock_name( $name ), $wait ) );
	}

	public static function unlock( $name ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', self::lock_name( $name ) ) );
	}

	private static function lock_name( $name ) {
		global $wpdb;
		// Locks are shared by the whole database server.
		return 'wpog_' . $name . '_' . substr( md5( DB_NAME . $wpdb->prefix ), 0, 12 );
	}
}
