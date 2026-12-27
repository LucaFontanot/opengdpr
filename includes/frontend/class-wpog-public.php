<?php
/**
 * Everything visitors see of the cookie module.
 *
 * PHP prints data only: settings, texts and services. consent.js draws the
 * banner, the panel and the launcher from it. The page is therefore the same
 * for every visitor, and the live preview uses the very same drawing code.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPOG_Public {

	public static function init() {
		add_filter( 'wpog_texts_catalog', array( __CLASS__, 'texts' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 5 );
		add_filter( 'script_loader_tag', array( __CLASS__, 'script_tag' ), 10, 2 );
		add_filter( 'wp_preload_resources', array( __CLASS__, 'preload' ) );
		add_shortcode( 'wpog_settings', array( __CLASS__, 'settings_shortcode' ) );
		add_shortcode( 'wpog_cookie_table', array( __CLASS__, 'table_shortcode' ) );
		add_action( 'template_redirect', array( __CLASS__, 'prepare_preview' ), 0 );
	}

	public static function texts( $c ) {
		$t = function ( $section, $label, $en, $it ) {
			return compact( 'section', 'label', 'en', 'it' );
		};
		return $c + array(
			'banner_changed'     => $t( 'banner', 'Line shown when the services changed', 'The services on this site have changed since your last choice, so we are asking again.', 'I servizi usati da questo sito sono cambiati dopo la tua ultima scelta, perciò te lo chiediamo di nuovo.' ),
			'purpose_functional' => $t( 'banner', 'Purpose in the message: features', 'extra content such as videos and maps', 'contenuti aggiuntivi come video e mappe' ),
			'purpose_analytics'  => $t( 'banner', 'Purpose in the message: statistics', 'statistics', 'statistiche' ),
			'purpose_marketing'  => $t( 'banner', 'Purpose in the message: marketing', 'targeted advertising', 'pubblicità personalizzata' ),
			'launcher_saved'     => $t( 'launcher', 'Confirmation after a choice', 'Choice saved', 'Scelta salvata' ),
			'settings_link'      => $t( 'launcher', 'Link in the footer or in a page', 'Review your cookie choices', 'Rivedi le tue scelte sui cookie' ),
			'cookies_none'       => $t( 'preferences', 'No cookies in the table', 'This site uses no cookies of this kind.', 'Questo sito non usa cookie di questo tipo.' ),
			'doc_open'           => $t( 'forms', 'Document window: open the page', 'Open in a new tab', 'Apri in una nuova scheda' ),
			'doc_close'          => $t( 'forms', 'Document window: close', 'Close', 'Chiudi' ),
			'doc_loading'        => $t( 'forms', 'Document window: loading', 'Loading the document…', 'Caricamento del documento…' ),
		);
	}

	/* ---------- Page output ---------- */

	public static function is_preview() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view for administrators.
		return isset( $_GET['wpog_preview'] ) && ! is_admin() && current_user_can( WPOG_REST::CAP );
	}

	public static function enqueue() {
		$preview = self::is_preview();
		$scan    = class_exists( 'WPOG_Scanner' ) && WPOG_Scanner::is_probe();
		if ( ! $preview && ( $scan || ! WPOG_Blocker::runs() ) ) {
			return;
		}
		wp_enqueue_style( 'wpog-design', false, array(), WPOG_VERSION );
		WPOG_Design::attach( 'wpog-design' );
		wp_enqueue_script( 'wpog-consent', self::asset( 'consent.js' ), array(), WPOG_VERSION, array( 'strategy' => 'defer', 'in_footer' => false ) );
		wp_add_inline_script( 'wpog-consent', 'window.WPOG_CONFIG=' . self::json( self::config( $preview ) ) . ';', 'before' );
		if ( $preview ) {
			WPOG_Consent_Renderer::enqueue();
			wp_enqueue_script( 'wpog-preview', self::asset( 'preview.js' ), array( 'wpog-consent' ), WPOG_VERSION, array( 'strategy' => 'defer', 'in_footer' => false ) );
			wp_add_inline_script( 'wpog-preview', 'window.WPOG_PREVIEW=' . self::json( array(
				'tokens'   => WPOG_Design::tokens(),
				'defaults' => WPOG_Schema::defaults( 'design' ),
				'saved'    => WPOG_Settings::get( 'design' ),
				'form'     => self::sample_form(),
			) ) . ';', 'before' );
		}
	}

	/** Address of a public file, minified when the build produced it. */
	private static function asset( $file ) {
		$min = preg_replace( '/\.(js|css)$/', '.min.$1', $file );
		$use = ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) && is_readable( WPOG_PLUGIN_DIR . 'assets/public/' . $min );
		return WPOG_PLUGIN_URL . 'assets/public/' . ( $use ? $min : $file );
	}

	private static function css_url() {
		return add_query_arg( 'ver', WPOG_VERSION, self::asset( 'consent.css' ) );
	}

	/** The script asks for this file: a hint in the page saves a round trip before the banner. */
	public static function preload( $list ) {
		if ( wp_script_is( 'wpog-consent', 'enqueued' ) ) {
			$list[] = array( 'href' => self::css_url(), 'as' => 'style' );
		}
		return $list;
	}

	/** JSON that cannot end the script element it is printed in. */
	public static function json( $data ) {
		return wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	/** Script optimisers must not postpone the notice until the first interaction. */
	public static function script_tag( $tag, $handle ) {
		return 'wpog-consent' === $handle ? str_replace( '<script ', '<script data-no-optimize="1" data-cfasync="false" ', $tag ) : $tag;
	}

	/**
	 * Everything consent.js needs. Depends on the page and its language, never
	 * on the visitor.
	 */
	public static function config( $preview = false ) {
		$g      = WPOG_Settings::get( 'general' );
		$design = WPOG_Settings::get( 'design' );
		$locale = WPOG_Languages::current();
		$p      = WPOG_Settings::get( 'profile' );

		$texts = array();
		foreach ( WPOG_Texts::catalog() as $key => $t ) {
			if ( in_array( $t['section'], array( 'banner', 'preferences', 'categories', 'launcher', 'embeds' ), true ) ) {
				$texts[ $key ] = WPOG_Texts::get( $key, $locale );
			}
		}
		$urls = array();
		foreach ( WPOG_Label::TARGETS as $target ) {
			$urls[ $target ] = WPOG_Settings::page_url( $target );
		}
		$services = self::services( $locale );
		$cats     = self::categories( $services );
		if ( $preview && count( $cats ) < 2 ) {
			$services = array_merge( $services, self::sample_services( $locale ) );
			$cats     = WPOG_Schema::CATEGORIES;
		}
		// The built-in message names third parties only where there are some.
		$others = array_filter( $services, function ( $s ) {
			return 'necessary' !== $s['category'] && empty( $s['own'] );
		} );
		if ( ! $others && WPOG_Texts::builtin( 'banner_message', WPOG_Language::code( $locale ) ) === $texts['banner_message'] ) {
			$texts['banner_message'] = WPOG_Language::pick(
				'Usiamo cookie e strumenti simili necessari al sito. Con il tuo consenso ne usiamo altri per {purposes}. Se chiudi questo avviso o rifiuti, restano attivi solo quelli necessari. Puoi cambiare idea quando vuoi.',
				'We use cookies and similar tools that the site needs. With your consent we use others for {purposes}. If you close this notice or refuse, only the necessary ones are used. You can change your mind at any time.',
				$locale
			);
		}
		return apply_filters( 'wpog_public_config', array(
			'cookie'     => WPOG_Consent::COOKIE_NAME,
			'version'    => (string) $g['policy_version'],
			'days'       => WPOG_Consent::duration(),
			'endpoint'   => rest_url( WPOG_REST::NS . '/consent' ),
			'css'        => self::css_url(),
			'customCss'  => WPOG_Design::custom_css(),
			'lang'       => str_replace( '_', '-', $locale ),
			'keep'       => '' !== WPOG_Languages::mark( $locale ),
			'and'        => WPOG_Language::pick( ' e ', ' and ', $locale ),
			'auto'       => ! self::is_excluded( $g['excluded_pages'] ),
			'legal'      => ! $preview && self::is_legal_page(),
			'reload'     => (bool) $g['reload_on_change'],
			'gpc'        => (bool) $g['respect_gpc'],
			'bots'       => (bool) $g['hide_for_bots'],
			'preview'    => (bool) $preview,
			'design'     => array_intersect_key( $design, array_flip( array( 'banner', 'preferences', 'launcher' ) ) ),
			'texts'      => $texts,
			'vars'       => array(
				'{company}' => $p['company'] ? $p['company'] : WPOG_Settings::site_name(),
				'{site}'    => WPOG_Settings::site_name(),
				'{email}'   => $p['email'],
			),
			'urls'       => array_filter( $urls ),
			'categories' => $cats,
			'services'   => $services,
		), $preview );
	}

	/** Active services with their cookies, in the visitor's language. */
	private static function services( $locale ) {
		$out = array();
		foreach ( WPOG_Services::active() as $slug => $s ) {
			$out[ $slug ] = self::service( $slug, $s, $locale );
		}
		foreach ( WPOG_Services::cookies( null, $locale ) as $c ) {
			if ( isset( $out[ $c['service'] ] ) ) {
				$row = array_intersect_key( $c, array_flip( array( 'name', 'duration', 'purpose' ) ) );
				if ( 'http' !== $c['type'] ) {
					$row['type'] = $c['type'];
				}
				$out[ $c['service'] ]['cookies'][] = $row;
			}
		}
		// The administrator's own code is refused or allowed like any other service.
		foreach ( WPOG_Scripts::running() as $s ) {
			$out[ $s['id'] ] = array( 'slug' => $s['id'], 'name' => $s['name'] ? $s['name'] : WPOG_Settings::site_name(), 'provider' => '', 'category' => $s['category'], 'purpose' => '', 'url' => '', 'cookies' => array() );
		}
		return array_values( $out );
	}

	private static function service( $slug, $s, $locale ) {
		return array(
			'slug'     => $slug,
			'name'     => WPOG_Services::name( $s, $locale ),
			'provider' => $s['provider'],
			'category' => $s['category'],
			'purpose'  => WPOG_Services::purpose( $s, $locale ),
			'url'      => esc_url_raw( $s['privacy_url'], array( 'http', 'https' ) ),
			'own'      => empty( $s['first_party'] ) ? 0 : 1,
			'found'    => isset( $s['source'] ) && 'page' === $s['source'] ? 1 : 0,
			'cookies'  => array(),
		);
	}

	/** Two library services per optional category, so that the preview has something to show. */
	private static function sample_services( $locale ) {
		$out  = array();
		$seen = array();
		foreach ( WPOG_Services::library() as $slug => $s ) {
			$n = isset( $seen[ $s['category'] ] ) ? $seen[ $s['category'] ] : 0;
			if ( 'necessary' === $s['category'] || $n > 1 ) {
				continue;
			}
			$seen[ $s['category'] ] = $n + 1;
			$out[]                  = self::service( $slug, $s, $locale );
		}
		return $out;
	}

	/** Categories in use: without optional ones there is nothing to ask. */
	private static function categories( $services ) {
		$used = array_unique( array_merge( array( 'necessary' ), wp_list_pluck( $services, 'category' ) ) );
		/** Add a category that is used by code the plugin does not know about. */
		$used = (array) apply_filters( 'wpog_used_categories', $used );
		return array_values( array_intersect( WPOG_Schema::CATEGORIES, $used ) );
	}

	/** Page ids, or paths where * stands for anything. */
	private static function is_excluded( $list ) {
		$path = isset( $_SERVER['REQUEST_URI'] ) ? wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
		$path = '/' . trim( (string) $path, '/' );
		foreach ( (array) $list as $rule ) {
			if ( ctype_digit( (string) $rule ) ) {
				if ( is_singular() && in_array( (int) $rule, self::page_ids(), true ) ) {
					return true;
				}
				continue;
			}
			$rule = '/' . trim( (string) wp_parse_url( $rule, PHP_URL_PATH ), '/' );
			if ( preg_match( '#^' . str_replace( '\*', '.*', preg_quote( $rule, '#' ) ) . '$#i', $path ) ) {
				return true;
			}
		}
		return false;
	}

	/** The documents must be readable before choosing, so no window may cover them. */
	private static function is_legal_page() {
		$ids = array( (int) get_option( 'wp_page_for_privacy_policy' ) );
		foreach ( WPOG_Label::TARGETS as $target ) {
			$ids[] = (int) WPOG_Settings::get( 'general', $target . '_page_id' );
		}
		return is_singular() && (bool) array_intersect( self::page_ids(), array_filter( $ids ) );
	}

	/** The page being shown and the one it translates: the settings know only the second. */
	private static function page_ids() {
		$id = get_queried_object_id();
		return array( $id, (int) WPOG_Languages::adapter()->original( $id ) );
	}

	/** Data for forms.js: the only documents it may open in a window. */
	public static function form_data() {
		static $done = false;
		if ( $done || ! wp_script_is( 'wpog-forms', 'registered' ) ) {
			return;
		}
		$done = true;
		$urls = array();
		foreach ( WPOG_Label::TARGETS as $target ) {
			$urls[ $target ] = WPOG_Settings::page_url( $target );
		}
		wp_add_inline_script( 'wpog-forms', 'window.WPOG_DOCS=' . self::json( array(
			'urls'    => array_filter( $urls ),
			'open'    => WPOG_Texts::get( 'doc_open' ),
			'close'   => WPOG_Texts::get( 'doc_close' ),
			'loading' => WPOG_Texts::get( 'doc_loading' ),
		) ) . ';', 'before' );
	}

	/* ---------- Shortcodes ---------- */

	/** [wpog_settings label="" class="" type="button|link"] opens the preferences. */
	public static function settings_shortcode( $atts ) {
		$atts  = shortcode_atts( array( 'label' => '', 'class' => '', 'type' => 'button' ), $atts, 'wpog_settings' );
		$label = $atts['label'] ? $atts['label'] : WPOG_Texts::get( 'settings_link' );
		$class = implode( ' ', array_map( 'sanitize_html_class', explode( ' ', $atts['class'] ) ) );
		if ( 'link' === $atts['type'] ) {
			return '<a href="#wpog-settings" class="' . esc_attr( trim( $class ) ) . '">' . esc_html( $label ) . '</a>';
		}
		return '<button type="button" class="' . esc_attr( trim( 'wpog-open wp-element-button button ' . $class ) ) . '">' . esc_html( $label ) . '</button>';
	}

	/** [wpog_cookie_table category=""] lists the cookies of the active services. */
	public static function table_shortcode( $atts ) {
		$atts = shortcode_atts( array( 'category' => '' ), $atts, 'wpog_cookie_table' );
		$services = self::services( WPOG_Languages::current() );
		$cats     = in_array( $atts['category'], WPOG_Schema::CATEGORIES, true ) ? array( $atts['category'] ) : self::categories( $services );
		wp_enqueue_style( 'wpog-forms', self::asset( 'forms.css' ), array(), WPOG_VERSION );

		$cols = array();
		foreach ( array( 'cookie', 'provider', 'purpose', 'duration' ) as $c ) {
			$cols[ $c ] = WPOG_Texts::get( 'col_' . $c );
		}
		$html = '';
		foreach ( $cats as $cat ) {
			$rows = '';
			foreach ( $services as $s ) {
				foreach ( $cat === $s['category'] ? $s['cookies'] : array() as $c ) {
					$provider = $s['provider'] ? $s['provider'] : $s['name'];
					$cells    = array(
						'cookie'   => '<code>' . esc_html( $c['name'] ) . '</code>',
						'provider' => $s['url'] ? '<a href="' . esc_url( $s['url'] ) . '" target="_blank" rel="noopener nofollow">' . esc_html( $provider ) . '</a>' : esc_html( $provider ),
						'purpose'  => esc_html( $c['purpose'] ? $c['purpose'] : $s['purpose'] ),
						'duration' => esc_html( $c['duration'] ),
					);
					$rows .= '<tr>';
					foreach ( $cells as $key => $cell ) {
						$rows .= '<td data-label="' . esc_attr( $cols[ $key ] ) . '">' . $cell . '</td>';
					}
					$rows .= '</tr>';
				}
			}
			$title = esc_html( WPOG_Texts::get( 'cat_' . $cat ) );
			$html .= '<h3>' . $title . '</h3><p>' . esc_html( WPOG_Texts::get( 'cat_' . $cat . '_desc' ) ) . '</p>';
			$html .= $rows
				? '<table class="wpog-table"><caption class="screen-reader-text">' . $title . '</caption><thead><tr><th scope="col">' . implode( '</th><th scope="col">', array_map( 'esc_html', $cols ) ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table>'
				: '<p>' . esc_html( WPOG_Texts::get( 'cookies_none' ) ) . '</p>';
		}
		return '<div class="wpog-cookie-table">' . $html . '</div>';
	}

	/* ---------- Live preview ---------- */

	public static function prepare_preview() {
		if ( self::is_preview() ) {
			nocache_headers();
			header( 'X-Robots-Tag: noindex, nofollow' );
			add_filter( 'show_admin_bar', '__return_false' );
			add_filter( 'wp_robots', 'wp_robots_no_robots' );
		}
	}

	/** The site's own consent items, or a pair of ready-made ones, as a form would show them. */
	private static function sample_form() {
		$items = array_slice( WPOG_Consents::all(), 0, 3 );
		if ( ! $items ) {
			$samples = class_exists( 'WPOG_Presets' ) ? array_filter( array( WPOG_Presets::get( 'terms_shop' ), WPOG_Presets::get( 'marketing_forms' ) ) ) : array();
			$items   = array_map( array( 'WPOG_Consents', 'sanitize' ), $samples );
		}
		return WPOG_Consent_Renderer::items( $items, 'preview' );
	}
}
