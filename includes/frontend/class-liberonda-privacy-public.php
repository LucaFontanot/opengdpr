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

class Liberonda_Privacy_Public {

	/** Texts printed by the server or by the gate: consent.js does not need them. */
	const NOT_IN_CONFIG = array( 'mini_text', 'embed_plain', 'embed_open', 'embed_elsewhere' );

	/** @var array|null Configuration printed in this page. */
	private static $printed = null;

	public static function init() {
		add_action( 'init', array( __CLASS__, 'serve_ui' ), 99 );
		add_filter( 'liberonda_privacy_texts_catalog', array( __CLASS__, 'texts' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 5 );
		add_filter( 'script_loader_tag', array( __CLASS__, 'script_tag' ), 10, 2 );
		add_filter( 'wp_preload_resources', array( __CLASS__, 'preload' ) );
		add_shortcode( 'liberonda_privacy_settings', array( __CLASS__, 'settings_shortcode' ) );
		add_shortcode( 'liberonda_privacy_cookie_table', array( __CLASS__, 'table_shortcode' ) );
		add_action( 'template_redirect', array( __CLASS__, 'prepare_preview' ), 0 );
	}

	public static function texts( $c ) {
		$t = function ( $section, $label, $en, $it ) {
			return compact( 'section', 'label', 'en', 'it' );
		};
		return $c + array(
			'banner_changed'     => $t( 'banner', 'Line shown when the services changed', 'The services on this site have changed since your last choice, so we are asking again.', 'I servizi usati da questo sito sono cambiati dopo la tua ultima scelta, perciò te lo chiediamo di nuovo.' ),
			'mini_text'          => $t( 'banner', 'Small notice, shown when a content blocker stops the normal one', 'With your consent, we and third parties use cookies and similar tools for {purposes}. If you refuse, only the necessary ones are used. You can change your mind at any time.', 'Con il tuo consenso, noi e terze parti usiamo cookie e strumenti simili per {purposes}. Se rifiuti, restano attivi solo quelli necessari. Puoi cambiare idea quando vuoi.' ),
			'embed_plain'        => $t( 'embeds', 'Blocked content without buttons: text', 'This content comes from {service} and waits for your choice about cookies.', 'Questo contenuto è di {service} e attende la tua scelta sui cookie.' ),
			'embed_open'         => $t( 'embeds', 'Blocked content without buttons: link', 'Open it separately', 'Aprilo a parte' ),
			'embed_elsewhere'    => $t( 'embeds', 'Blocked content without buttons, when the service has no name', 'This content comes from another site and needs your consent.', 'Questo contenuto è di un altro sito e richiede il tuo consenso.' ),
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
		return isset( $_GET['liberonda_privacy_preview'] ) && ! is_admin() && current_user_can( Liberonda_Privacy_REST::CAP );
	}

	public static function enqueue() {
		$preview = self::is_preview();
		$scan    = class_exists( 'Liberonda_Privacy_Scanner' ) && Liberonda_Privacy_Scanner::is_probe();
		if ( ! $preview && ( $scan || ! Liberonda_Privacy_Blocker::runs() ) ) {
			return;
		}
		wp_enqueue_style( 'liberonda_privacy_design', false, array(), LIBERONDA_PRIVACY_VERSION );
		Liberonda_Privacy_Design::attach( 'liberonda_privacy_design' );
		wp_enqueue_script( 'liberonda_privacy_consent', self::asset( 'consent.js' ), array(), LIBERONDA_PRIVACY_VERSION, array( 'strategy' => 'defer', 'in_footer' => false ) );
		$config = self::config( $preview );
		if ( ! $preview ) {
			self::$printed    = $config;
			$config['notice'] = Liberonda_Privacy_Notices::remember( $config, self::small( $config ) );
		}
		wp_add_inline_script( 'liberonda_privacy_consent', 'window.liberondaPrivacyConfig=' . self::json( $config ) . ';', 'before' );
		if ( $preview ) {
			Liberonda_Privacy_Consent_Renderer::enqueue();
			wp_enqueue_script( 'liberonda_privacy_preview', self::asset( 'preview.js' ), array( 'liberonda_privacy_consent' ), LIBERONDA_PRIVACY_VERSION, array( 'strategy' => 'defer', 'in_footer' => false ) );
			wp_add_inline_script( 'liberonda_privacy_preview', 'window.liberondaPrivacyPreview=' . self::json( array(
				'tokens'   => Liberonda_Privacy_Design::tokens(),
				'defaults' => Liberonda_Privacy_Schema::defaults( 'design' ),
				'saved'    => Liberonda_Privacy_Settings::get( 'design' ),
				'form'     => self::sample_form(),
			) ) . ';', 'before' );
		}
	}

	/** Address of a public file, minified when the build produced it. */
	private static function asset( $file ) {
		return LIBERONDA_PRIVACY_PLUGIN_URL . 'assets/public/' . self::built( $file );
	}

	private static function built( $file ) {
		$min = preg_replace( '/\.(js|css)$/', '.min.$1', $file );
		return ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) && is_readable( LIBERONDA_PRIVACY_PLUGIN_DIR . 'assets/public/' . $min ) ? $min : $file;
	}

	/* ---------- When the notice does not arrive ---------- */

	/**
	 * Content blockers refuse files by their address. The script and its style
	 * are also at an address of the site without a telling name; "&as=css" is
	 * the style. gate.js asks for them only after the normal files have failed.
	 */
	private static function ui_url() {
		return add_query_arg( array( 'liberonda_privacy_view' => 'ui', 'v' => self::ui_version() ), home_url( '/' ) );
	}

	private static function ui_version() {
		$dir = LIBERONDA_PRIVACY_PLUGIN_DIR . 'assets/public/';
		return substr( md5( LIBERONDA_PRIVACY_VERSION . filemtime( $dir . self::built( 'consent.js' ) ) . filemtime( $dir . self::built( 'consent.css' ) ) ), 0, 10 );
	}

	public static function serve_ui() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a public file.
		if ( ! isset( $_GET['liberonda_privacy_view'] ) || 'ui' !== $_GET['liberonda_privacy_view'] || is_admin() ) {
			return;
		}
		$css = isset( $_GET['as'] ) && 'css' === $_GET['as'];
		$now = isset( $_GET['v'] ) && self::ui_version() === $_GET['v'];
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- name read by cache plugins, which would store it as a page.
		}
		while ( ob_get_level() ) {
			if ( ! ob_end_clean() ) {
				break;
			}
		}
		status_header( 200 );
		header( 'Content-Type: ' . ( $css ? 'text/css' : 'application/javascript' ) . '; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex' );
		header( 'Cache-Control: public, max-age=' . ( $now ? YEAR_IN_SECONDS . ', immutable' : 300 ) );
		echo Liberonda_Privacy_Blocker::file( self::built( $css ? 'consent.css' : 'consent.js' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- files of the plugin.
		exit;
	}

	/** What the gate needs to replace the notice. Nothing where no notice was printed. */
	public static function gate_config( $scan ) {
		$out = array( 'send' => array( rest_url( Liberonda_Privacy_REST::NS . '/consent' ), rest_url( Liberonda_Privacy_REST::NS . '/ui' ) ) );
		if ( $scan || ! self::$printed ) {
			return $out;
		}
		$out['ui'] = self::ui_url();
		$small     = Liberonda_Privacy_Settings::get( 'general', 'persistent_notice' ) ? self::small( self::$printed ) : null;
		if ( $small ) {
			$out['small'] = $small + array( 'notice' => Liberonda_Privacy_Notices::current() );
		}
		return $out;
	}

	/** The small notice of gate.js, or null when there is nothing to ask. */
	private static function small( $config ) {
		$optional = array_diff( $config['categories'], array( 'necessary' ) );
		if ( ! $optional ) {
			return null;
		}
		$locale   = Liberonda_Privacy_Languages::current();
		$purposes = array_filter( array_map( function ( $c ) use ( $config ) {
			return isset( $config['texts'][ 'purpose_' . $c ] ) ? $config['texts'][ 'purpose_' . $c ] : '';
		}, $optional ) );
		$last     = array_pop( $purposes );
		$vars     = $config['vars'] + array( '{purposes}' => $purposes ? implode( ', ', $purposes ) . $config['and'] . $last : (string) $last );
		$plain    = function ( $text ) use ( $vars ) {
			// Links of the owner become their words: here there is only one link.
			return preg_replace( '/\[([^\]\[]+)\]\([^()\s]+\)/', '$1', strtr( $text, $vars ) );
		};
		$to       = isset( $config['urls']['cookie'] ) ? 'cookie' : 'privacy';
		return array(
			'title'      => $plain( $config['texts']['banner_title'] ),
			'text'       => $plain( Liberonda_Privacy_Texts::get( 'mini_text', $locale ) ),
			'accept'     => $plain( $config['texts']['banner_accept'] ),
			'reject'     => $plain( $config['texts']['banner_reject'] ),
			'open'       => $plain( $config['texts']['launcher_label'] ),
			'link'       => isset( $config['urls'][ $to ] ) ? $plain( $config['texts'][ 'link_' . $to ] ) : '',
			'url'        => isset( $config['urls'][ $to ] ) ? $config['urls'][ $to ] : '',
			'auto'       => $config['auto'] ? 1 : 0,
			'bots'       => $config['bots'] ? 1 : 0,
			'categories' => array_values( $optional ),
			'services'   => array_values( array_map( function ( $s ) {
				return $s['slug'];
			}, array_filter( $config['services'], function ( $s ) {
				return 'necessary' !== $s['category'];
			} ) ) ),
		);
	}

	private static function css_url() {
		return add_query_arg( 'ver', LIBERONDA_PRIVACY_VERSION, self::asset( 'consent.css' ) );
	}

	/** The script asks for this file: a hint in the page saves a round trip before the banner. */
	public static function preload( $list ) {
		if ( wp_script_is( 'liberonda_privacy_consent', 'enqueued' ) ) {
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
		return 'liberonda_privacy_consent' === $handle ? str_replace( '<script ', '<script' . Liberonda_Privacy_Blocker::opt_out() . ' ', $tag ) : $tag;
	}

	/**
	 * Everything consent.js needs. Depends on the page and its language, never
	 * on the visitor.
	 */
	public static function config( $preview = false ) {
		$g      = Liberonda_Privacy_Settings::get( 'general' );
		$design = Liberonda_Privacy_Settings::get( 'design' );
		$locale = Liberonda_Privacy_Languages::current();
		$p      = Liberonda_Privacy_Settings::get( 'profile' );

		$texts = array();
		foreach ( Liberonda_Privacy_Texts::catalog() as $key => $t ) {
			if ( in_array( $t['section'], array( 'banner', 'preferences', 'categories', 'launcher', 'embeds' ), true ) && ! in_array( $key, self::NOT_IN_CONFIG, true ) ) {
				$texts[ $key ] = Liberonda_Privacy_Texts::get( $key, $locale );
			}
		}
		$urls = array();
		foreach ( Liberonda_Privacy_Label::TARGETS as $target ) {
			$urls[ $target ] = Liberonda_Privacy_Settings::page_url( $target );
		}
		$services = self::services( $locale );
		$cats     = self::categories( $services );
		if ( $preview && count( $cats ) < 2 ) {
			$services = array_merge( $services, self::sample_services( $locale ) );
			$cats     = Liberonda_Privacy_Schema::CATEGORIES;
		}
		// The built-in message names third parties only where there are some.
		$others = array_filter( $services, function ( $s ) {
			return 'necessary' !== $s['category'] && empty( $s['own'] );
		} );
		if ( ! $others && Liberonda_Privacy_Texts::builtin( 'banner_message', Liberonda_Privacy_Language::code( $locale ) ) === $texts['banner_message'] ) {
			$texts['banner_message'] = Liberonda_Privacy_Language::pick(
				'Usiamo cookie e strumenti simili necessari al sito. Con il tuo consenso ne usiamo altri per {purposes}. Se chiudi questo avviso o rifiuti, restano attivi solo quelli necessari. Puoi cambiare idea quando vuoi.',
				'We use cookies and similar tools that the site needs. With your consent we use others for {purposes}. If you close this notice or refuse, only the necessary ones are used. You can change your mind at any time.',
				$locale
			);
		}
		return apply_filters( 'liberonda_privacy_public_config', Liberonda_Privacy_Consent::cookie_config() + array(
			'version'    => (string) $g['policy_version'],
			'days'       => Liberonda_Privacy_Consent::duration(),
			'endpoint'   => rest_url( Liberonda_Privacy_REST::NS . '/consent' ),
			'css'        => self::css_url(),
			'customCss'  => Liberonda_Privacy_Design::custom_css(),
			'lang'       => str_replace( '_', '-', $locale ),
			'keep'       => '' !== Liberonda_Privacy_Languages::mark( $locale ),
			'and'        => Liberonda_Privacy_Language::pick( ' e ', ' and ', $locale ),
			'auto'       => ! self::is_excluded( $g['excluded_pages'] ) && ( $preview || ! self::is_hidden_role( $g['hidden_roles'] ) ),
			'legal'      => ! $preview && self::is_legal_page(),
			'reload'     => (bool) $g['reload_on_change'],
			'gpc'        => (bool) $g['respect_gpc'],
			'bots'       => (bool) $g['hide_for_bots'],
			'containers' => Liberonda_Privacy_Blocker::containers(),
			'persist'    => (bool) $g['persistent_notice'],
			'preview'    => (bool) $preview,
			'design'     => array_intersect_key( $design, array_flip( array( 'banner', 'preferences', 'launcher' ) ) ),
			'texts'      => $texts,
			'vars'       => array(
				'{company}' => $p['company'] ? $p['company'] : Liberonda_Privacy_Settings::site_name(),
				'{site}'    => Liberonda_Privacy_Settings::site_name(),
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
		foreach ( Liberonda_Privacy_Services::active() as $slug => $s ) {
			$out[ $slug ] = self::service( $slug, $s, $locale );
		}
		foreach ( Liberonda_Privacy_Services::cookies( null, $locale ) as $c ) {
			if ( isset( $out[ $c['service'] ] ) ) {
				$row = array_intersect_key( $c, array_flip( array( 'name', 'duration', 'purpose' ) ) );
				if ( 'http' !== $c['type'] ) {
					$row['type'] = $c['type'];
				}
				$out[ $c['service'] ]['cookies'][] = $row;
			}
		}
		// The administrator's own code is refused or allowed like any other service.
		foreach ( Liberonda_Privacy_Scripts::running() as $s ) {
			$out[ $s['id'] ] = array( 'slug' => $s['id'], 'name' => $s['name'] ? $s['name'] : Liberonda_Privacy_Settings::site_name(), 'provider' => '', 'category' => $s['category'], 'purpose' => '', 'url' => '', 'cookies' => array() );
		}
		return array_values( $out );
	}

	private static function service( $slug, $s, $locale ) {
		return array(
			'slug'     => $slug,
			'name'     => Liberonda_Privacy_Services::name( $s, $locale ),
			'provider' => $s['provider'],
			'category' => $s['category'],
			'purpose'  => Liberonda_Privacy_Services::purpose( $s, $locale ),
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
		foreach ( Liberonda_Privacy_Services::library() as $slug => $s ) {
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
		$used = (array) apply_filters( 'liberonda_privacy_used_categories', $used );
		return array_values( array_intersect( Liberonda_Privacy_Schema::CATEGORIES, $used ) );
	}

	/** People of these roles are not asked. Nothing changes for visitors, and pages of people who are logged in are not cached. */
	private static function is_hidden_role( $roles ) {
		return $roles && is_user_logged_in() && array_intersect( (array) $roles, wp_get_current_user()->roles );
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
		foreach ( Liberonda_Privacy_Label::TARGETS as $target ) {
			$ids[] = (int) Liberonda_Privacy_Settings::get( 'general', $target . '_page_id' );
		}
		return is_singular() && (bool) array_intersect( self::page_ids(), array_filter( $ids ) );
	}

	/** The page being shown and the one it translates: the settings know only the second. */
	private static function page_ids() {
		$id = get_queried_object_id();
		return array( $id, (int) Liberonda_Privacy_Languages::adapter()->original( $id ) );
	}

	/** Data for forms.js: the only documents it may open in a window. */
	public static function form_data() {
		static $done = false;
		if ( $done || ! wp_script_is( 'liberonda_privacy_forms', 'registered' ) ) {
			return;
		}
		$done = true;
		$urls = array();
		foreach ( Liberonda_Privacy_Label::TARGETS as $target ) {
			$urls[ $target ] = Liberonda_Privacy_Settings::page_url( $target );
		}
		wp_add_inline_script( 'liberonda_privacy_forms', 'window.liberondaPrivacyDocs=' . self::json( array(
			'urls'    => array_filter( $urls ),
			'open'    => Liberonda_Privacy_Texts::get( 'doc_open' ),
			'close'   => Liberonda_Privacy_Texts::get( 'doc_close' ),
			'loading' => Liberonda_Privacy_Texts::get( 'doc_loading' ),
		) ) . ';', 'before' );
	}

	/* ---------- Shortcodes ---------- */

	/** [liberonda_privacy_settings label="" class="" type="button|link"] opens the preferences. */
	public static function settings_shortcode( $atts ) {
		$atts  = shortcode_atts( array( 'label' => '', 'class' => '', 'type' => 'button' ), $atts, 'liberonda_privacy_settings' );
		$label = $atts['label'] ? $atts['label'] : Liberonda_Privacy_Texts::get( 'settings_link' );
		$class = implode( ' ', array_map( 'sanitize_html_class', explode( ' ', $atts['class'] ) ) );
		if ( 'link' === $atts['type'] ) {
			return '<a href="#lbp-settings" class="' . esc_attr( trim( $class ) ) . '">' . esc_html( $label ) . '</a>';
		}
		return '<button type="button" class="' . esc_attr( trim( 'lbp-open wp-element-button button ' . $class ) ) . '">' . esc_html( $label ) . '</button>';
	}

	/** [liberonda_privacy_cookie_table category=""] lists the cookies of the active services. */
	public static function table_shortcode( $atts ) {
		$atts = shortcode_atts( array( 'category' => '' ), $atts, 'liberonda_privacy_cookie_table' );
		$services = self::services( Liberonda_Privacy_Languages::current() );
		$cats     = in_array( $atts['category'], Liberonda_Privacy_Schema::CATEGORIES, true ) ? array( $atts['category'] ) : self::categories( $services );
		wp_enqueue_style( 'liberonda_privacy_forms', self::asset( 'forms.css' ), array(), LIBERONDA_PRIVACY_VERSION );

		$cols = array();
		foreach ( array( 'cookie', 'provider', 'purpose', 'duration' ) as $c ) {
			$cols[ $c ] = Liberonda_Privacy_Texts::get( 'col_' . $c );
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
			$title = esc_html( Liberonda_Privacy_Texts::get( 'cat_' . $cat ) );
			$html .= '<h3>' . $title . '</h3><p>' . esc_html( Liberonda_Privacy_Texts::get( 'cat_' . $cat . '_desc' ) ) . '</p>';
			$html .= $rows
				? '<table class="lbp-table"><caption class="screen-reader-text">' . $title . '</caption><thead><tr><th scope="col">' . implode( '</th><th scope="col">', array_map( 'esc_html', $cols ) ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table>'
				: '<p>' . esc_html( Liberonda_Privacy_Texts::get( 'cookies_none' ) ) . '</p>';
		}
		return '<div class="lbp-cookie-table">' . $html . '</div>';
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
		$items = array_slice( Liberonda_Privacy_Consents::all(), 0, 3 );
		if ( ! $items ) {
			$samples = class_exists( 'Liberonda_Privacy_Presets' ) ? array_filter( array( Liberonda_Privacy_Presets::get( 'terms_shop' ), Liberonda_Privacy_Presets::get( 'marketing_forms' ) ) ) : array();
			$items   = array_map( array( 'Liberonda_Privacy_Consents', 'sanitize' ), $samples );
		}
		return Liberonda_Privacy_Consent_Renderer::items( $items, 'preview' );
	}
}
