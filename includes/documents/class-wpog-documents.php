<?php
/**
 * Legal documents: rendering, versions, pages and REST routes.
 *
 * Privacy and cookie policy are always live, so they never describe a service
 * that is gone or omit one that was added. Terms and withdrawal information are
 * part of a contract: visitors see the last published version until the owner
 * publishes the next one. Every text shown is kept as an immutable snapshot.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- published versions are kept in a table of their own, and the next number depends on the last row stored.

require_once __DIR__ . '/class-wpog-national.php';
require_once __DIR__ . '/class-wpog-facts.php';
require_once __DIR__ . '/class-wpog-phrases.php';
require_once __DIR__ . '/class-wpog-document-privacy.php';
require_once __DIR__ . '/class-wpog-document-cookie.php';
require_once __DIR__ . '/class-wpog-document-terms.php';
require_once __DIR__ . '/class-wpog-document-withdrawal.php';

// Before the core starts the modules: the settings schema is read only once.
WPOG_Facts::init();

class WPOG_Documents {

	const OPTION = 'wpog_documents';
	const TYPES  = array( 'privacy', 'cookie', 'terms', 'withdrawal' );
	const LIVE   = array( 'privacy', 'cookie' );

	/** @var array Built sections per type and locale, for this request. */
	private static $built = array();

	/* ------------------------------------------------------------- Set-up */

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'wpog_document_versions';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			type varchar(20) NOT NULL DEFAULT '',
			version varchar(20) NOT NULL DEFAULT '',
			locale varchar(20) NOT NULL DEFAULT '',
			html longtext NOT NULL,
			hash char(64) NOT NULL DEFAULT '',
			meta longtext NULL,
			reason varchar(255) NOT NULL DEFAULT '',
			automatic tinyint(1) NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY version (type,locale,version),
			KEY hash (hash)
		) " . $wpdb->get_charset_collate() . ';' );
	}

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_guide' ) );
		add_filter( 'wpog_document_fingerprint', array( __CLASS__, 'fingerprint' ), 10, 3 );
		add_action( 'wpog_import', array( __CLASS__, 'import' ) );
		foreach ( array( 'wpog_settings_updated', 'wpog_consents_saved', 'wpog_services_updated' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'flush' ), 5, 0 );
		}
	}

	public static function flush() {
		self::$built = array();
		WPOG_Facts::flush();
	}

	public static function register() {
		add_shortcode( 'wpog_document', array( __CLASS__, 'shortcode' ) );
		wp_register_style( 'wpog-documents', WPOG_PLUGIN_URL . 'assets/public/documents.css', array(), WPOG_VERSION );
		wp_register_script( 'wpog-document-block', WPOG_PLUGIN_URL . 'assets/public/document-block.js', array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render' ), WPOG_VERSION, true );
		$titles = array();
		foreach ( self::TYPES as $type ) {
			$titles[] = array( 'value' => $type, 'label' => self::admin_title( $type ) );
		}
		wp_localize_script( 'wpog-document-block', 'WPOG_DOCUMENT_BLOCK', array(
			'types'  => $titles,
			'title'  => __( 'Legal document', 'opengdpr' ),
			'choose' => __( 'Document', 'opengdpr' ),
		) );
		register_block_type( 'wpog/document', array(
			'api_version'           => 3,
			'title'                 => __( 'Legal document', 'opengdpr' ),
			'category'              => 'widgets',
			'attributes'            => array( 'type' => array( 'type' => 'string', 'enum' => self::TYPES, 'default' => 'privacy' ) ),
			'supports'              => array( 'html' => false, 'align' => array( 'wide', 'full' ) ),
			'editor_script_handles' => array( 'wpog-document-block' ),
			'style_handles'         => array( 'wpog-documents' ),
			'render_callback'       => function ( $atts ) {
				return self::shortcode( $atts );
			},
		) );
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'type' => 'privacy' ), $atts, 'wpog_document' );
		if ( ! in_array( $atts['type'], self::TYPES, true ) ) {
			return '';
		}
		wp_enqueue_style( 'wpog-documents' );
		return self::admin_note( $atts['type'] ) . self::render( $atts['type'] );
	}

	/** Titles for the administrator. */
	public static function admin_title( $type ) {
		$t = array(
			'privacy'    => __( 'Privacy policy', 'opengdpr' ),
			'cookie'     => __( 'Cookie policy', 'opengdpr' ),
			'terms'      => __( 'Terms and conditions of sale', 'opengdpr' ),
			'withdrawal' => __( 'Right of withdrawal', 'opengdpr' ),
		);
		return $t[ $type ];
	}

	/** Title of the public page. */
	public static function title( $type, $locale = null ) {
		$f = new WPOG_Facts( self::locale( $locale ) );
		$t = array(
			'privacy'    => $f->t( 'Informativa privacy', 'Privacy policy' ),
			'cookie'     => $f->t( 'Cookie policy', 'Cookie policy' ),
			'terms'      => $f->t( 'Condizioni generali di vendita', 'Terms and conditions of sale' ),
			'withdrawal' => $f->t( 'Diritto di recesso', 'UK' === $f->regime ? 'Right to cancel' : 'Right of withdrawal' ),
		);
		return $t[ $type ];
	}

	/** Does this site need the document at all? */
	public static function applies( $type ) {
		if ( in_array( $type, self::LIVE, true ) ) {
			return true;
		}
		$f = new WPOG_Facts( WPOG_Languages::owner() );
		return $f->s['shop'] && ( 'terms' === $type || $f->to_consumers() );
	}

	/** The site language closest to a locale; snapshots exist only for the languages of the site. */
	public static function locale( $locale = null ) {
		$locale = $locale ? $locale : WPOG_Languages::current();
		$own    = WPOG_Texts::locales();
		if ( in_array( $locale, $own, true ) ) {
			return $locale;
		}
		foreach ( array_merge( $own, array( 'it_IT', 'en_US' ) ) as $l ) {
			if ( WPOG_Language::code( $l ) === WPOG_Language::code( $locale ) ) {
				return $l;
			}
		}
		// A page in a language the site does not list, which we can write.
		return WPOG_Language::used( $locale ) === WPOG_Language::code( $locale ) ? $locale : $own[0];
	}

	/* ------------------------------------------------------------ Content */

	private static function stored( $type ) {
		$all = get_option( self::OPTION, array() );
		return array_merge( array( 'order' => array(), 'disabled' => array(), 'custom' => array(), 'phrases' => array() ), isset( $all[ $type ] ) && is_array( $all[ $type ] ) ? $all[ $type ] : array() );
	}

	/** { built-in text: the owner's } of a document in a language, or in another variant of the same language. */
	public static function phrases( $type, $locale ) {
		$all = self::stored( $type )['phrases'];
		foreach ( isset( $all[ $locale ] ) ? array( $locale ) : array_keys( $all ) as $l ) {
			if ( WPOG_Language::code( $l ) === WPOG_Language::code( $locale ) ) {
				return $all[ $l ];
			}
		}
		return array();
	}

	/** Has the owner written sentences that no longer replace anything, in one of the languages of the site? */
	public static function has_unused_texts( $type ) {
		foreach ( WPOG_Texts::locales() as $locale ) {
			if ( self::phrases( $type, $locale ) && self::preview( $type, $locale )['phrases']['unused'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Every section in display order, including those switched off.
	 *
	 * @return array List of { id, title, body, required, enabled, custom, own }.
	 */
	public static function sections( $type, $locale = null ) {
		$locale = self::locale( $locale );
		if ( ! isset( self::$built[ $type ][ $locale ] ) ) {
			// Links and dates follow the document, not the page or screen that asks for it.
			self::$built[ $type ][ $locale ] = WPOG_Languages::in( $locale, function () use ( $type, $locale ) {
				return self::build( $type, $locale );
			} );
		}
		return self::$built[ $type ][ $locale ];
	}

	private static function build( $type, $locale ) {
		$f      = WPOG_Facts::writing( $type, $locale );
		$class  = 'WPOG_Document_' . ucfirst( $type );
		$list   = call_user_func( array( $class, 'sections' ), $f );
		$extra  = isset( $f->p[ 'extra_' . $type ] ) ? trim( $f->p[ 'extra_' . $type ] ) : '';
		if ( $extra ) {
			$list[] = array( 'id' => 'extra', 'title' => $f->t( 'Altre informazioni', 'Further information' ), 'body' => self::format( $extra ), 'required' => '' );
		}
		$saved = self::stored( $type );
		$by_id = array();
		foreach ( $list as $s ) {
			$note           = self::custom_text( $saved, $s['id'], $locale );
			// The title is also a link in the list of contents.
			$s['title']     = preg_replace( '~</?a\b[^>]*>~', '', $s['title'] );
			$s['body']      = $f->is_rewritten() ? WPOG_Phrases::tidy( $s['body'] ) : $s['body'];
			$s['own']       = false;
			$s['custom']    = $note['text'];
			$s['body']     .= self::format( $note['text'] );
			$by_id[ $s['id'] ] = $s;
		}
		foreach ( array_keys( $saved['custom'] ) as $id ) {
			if ( 0 === strpos( $id, 'custom-' ) ) {
				$note          = self::custom_text( $saved, $id, $locale );
				$by_id[ $id ] = array( 'id' => $id, 'title' => esc_html( $note['title'] ), 'body' => self::format( $note['text'] ), 'required' => '', 'own' => true, 'custom' => $note['text'] );
			}
		}
		$out = array();
		foreach ( array_unique( array_merge( array_intersect( $saved['order'], array_keys( $by_id ) ), array_keys( $by_id ) ) ) as $id ) {
			$by_id[ $id ]['enabled'] = ! in_array( $id, $saved['disabled'], true );
			$out[]                   = $by_id[ $id ];
		}
		/** Lets extensions add or change sections: { id, title, body (safe HTML), required, enabled }. */
		return apply_filters( 'wpog_document_sections', $out, $type, $locale );
	}

	/** The owner's text for a section: exact locale, same language, then any. */
	private static function custom_text( $saved, $id, $locale ) {
		$map  = isset( $saved['custom'][ $id ] ) ? (array) $saved['custom'][ $id ] : array();
		$none = array( 'title' => '', 'text' => '' );
		if ( isset( $map[ $locale ] ) ) {
			return $map[ $locale ] + $none;
		}
		foreach ( $map as $loc => $text ) {
			if ( WPOG_Language::code( $loc ) === WPOG_Language::code( $locale ) ) {
				return $text + $none;
			}
		}
		return $map ? current( $map ) + $none : $none;
	}

	/** Plain text with blank lines, "- " lists and [text](target) links. */
	private static function format( $text ) {
		$html = '';
		foreach ( preg_split( '/\R\s*\R/', trim( (string) $text ) ) as $block ) {
			$lines = array_filter( array_map( 'trim', preg_split( '/\R/', $block ) ), 'strlen' );
			$list  = array();
			$text  = array();
			foreach ( $lines as $line ) {
				if ( preg_match( '/^[-*•]\s+(.+)$/u', $line, $m ) ) {
					$list[] = WPOG_Label::html( $m[1] );
				} else {
					$text[] = WPOG_Label::html( $line );
				}
			}
			$html .= ( $text ? '<p>' . implode( '<br>', $text ) . '</p>' : '' ) . WPOG_Facts::ul( $list );
		}
		return $html;
	}

	/** Body of a document, without version line and notices. This is what gets hashed. */
	private static function body( $type, $locale ) {
		$toc  = array();
		$html = '';
		foreach ( self::sections( $type, $locale ) as $s ) {
			if ( ! $s['enabled'] || '' === $s['body'] ) {
				continue;
			}
			$id    = 'wpog-' . $type . '-' . $s['id'];
			$toc[] = '<a href="#' . esc_attr( $id ) . '">' . $s['title'] . '</a>';
			$html .= '<section class="wpog-doc__section" aria-labelledby="' . esc_attr( $id ) . '"><h2 id="' . esc_attr( $id ) . '" tabindex="-1">' . $s['title'] . '</h2>' . $s['body'] . '</section>';
		}
		$f = WPOG_Facts::writing( $type, $locale );
		return '<nav class="wpog-doc__toc" aria-label="' . esc_attr( wp_strip_all_tags( $f->t( 'Indice del documento', 'Table of contents' ) ) ) . '"><p class="wpog-doc__toc-title">' . $f->t( 'In questa pagina', 'On this page' ) . '</p>' . WPOG_Facts::ul( $toc, 'ol' ) . '</nav>' . $html;
	}

	/** Link to a page of the site. The official instructions also show the address as the text of the link. */
	const PAGE_LINK = '~(<a data-wpog-page="([a-z]+)") href="[^"]*">(https?://[^<]*(?=</a>))?~';

	/** A text without the addresses of our own pages: moving a page does not change what the document says. */
	private static function words( $html ) {
		return preg_replace( self::PAGE_LINK, '$1>', $html );
	}

	/** Point a stored text to the pages where they are now. */
	private static function relink( $html, $locale ) {
		return preg_replace_callback( self::PAGE_LINK, function ( $m ) use ( $locale ) {
			$url = WPOG_Settings::page_url( $m[2], $locale );
			return $url ? $m[1] . ' href="' . esc_url( $url ) . '">' . ( isset( $m[3] ) ? esc_html( $url ) : '' ) : $m[0];
		}, $html );
	}

	/** Does a document read differently from one of its snapshots? */
	private static function differs( $type, $locale, $row ) {
		return self::words( $row['html'] ) !== self::words( self::body( $type, self::locale( $locale ) ) );
	}

	/** Public HTML in the visitor's language. */
	public static function render( $type, $locale = null ) {
		$locale = self::locale( $locale );
		$latest = self::latest( $type, $locale );
		if ( in_array( $type, self::LIVE, true ) || ! $latest ) {
			$body = self::body( $type, $locale );
			if ( $latest && self::words( $body ) !== self::words( $latest['html'] ) ) {
				self::snapshot_changes( $type );
				$latest = self::latest( $type, $locale );
			}
		} else {
			$body = self::relink( $latest['html'], $locale );
		}
		return self::wrap( $type, $locale, $body, $latest );
	}

	private static function wrap( $type, $locale, $body, $row ) {
		$f    = WPOG_Facts::writing( $type, $locale );
		$meta = array();
		if ( $row ) {
			$meta[] = $f->t( 'Versione {v}, in vigore dal {d}', 'Version {v}, in force since {d}', array( 'v' => $row['version'], 'd' => self::date( $row['created_at'], $f->lang ) ) );
		}
		$scan = 'cookie' === $type ? (string) WPOG_Settings::get( 'setup', 'last_scan' ) : '';
		if ( $scan && strtotime( $scan ) ) {
			$meta[] = $f->t( 'Ultimo controllo dei cookie: {d}', 'Cookies last checked: {d}', array( 'd' => self::date( $scan, $f->lang ) ) );
		}
		return '<div class="wpog-doc wpog-doc--' . esc_attr( $type ) . WPOG_Languages::mark_class( $locale ) . '" lang="' . esc_attr( $f->lang ) . '"' . WPOG_Languages::mark( $locale ) . '>'
			. ( $meta ? '<p class="wpog-doc__version">' . implode( '. ', $meta ) . '.</p>' : '' ) . $body . '</div>';
	}

	/** Dates follow the document's language, not the one of the current screen. */
	private static function date( $utc, $lang ) {
		$ts = strtotime( preg_match( '/^\d{4}-\d\d-\d\d( \d\d:\d\d:\d\d)?$/', $utc ) ? $utc . ' UTC' : $utc );
		return WPOG_Language::date( ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( wp_timezone() ), $lang );
	}

	/** Reminder on the public page that only administrators can see. */
	private static function admin_note( $type ) {
		if ( ! current_user_can( WPOG_REST::CAP ) ) {
			return '';
		}
		$missing = ( new WPOG_Facts( self::locale() ) )->missing( $type );
		if ( ! $missing ) {
			return '';
		}
		return '<div class="wpog-doc__admin" role="note"><strong>' . esc_html__( 'Only you can see this note.', 'opengdpr' ) . '</strong> '
			/* translators: %s: list of missing details */
			. esc_html( sprintf( __( 'This document still needs: %s.', 'opengdpr' ), implode( ', ', array_map( array( 'WPOG_Setup', 'label' ), $missing ) ) ) )
			. ' <a href="' . esc_url( admin_url( 'admin.php?page=wpog-setup' ) ) . '">' . esc_html__( 'Add the missing details', 'opengdpr' ) . '</a></div>';
	}

	/* ----------------------------------------------------------- Versions */

	/** Most recent snapshot, automatic ones included unless $published is true. */
	public static function latest( $type, $locale, $published = false ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE type = %s AND locale = %s AND automatic <= %d ORDER BY id DESC LIMIT 1', self::table(), $type, self::locale( $locale ), $published ? 0 : 1 ), ARRAY_A );
	}

	public static function current_version( $type, $locale = null ) {
		$row = self::latest( $type, $locale );
		return $row ? $row['version'] : '';
	}

	/** 1.0, then 1.1 for automatic updates and 2.0 for the next publication. */
	private static function next_version( $type, $automatic ) {
		global $wpdb;
		$last = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT version FROM %i WHERE type = %s ORDER BY id DESC LIMIT 1', self::table(), $type ) );
		if ( '' === $last ) {
			return '1.0';
		}
		list( $major, $minor ) = array_map( 'intval', explode( '.', $last . '.0' ) );
		return $automatic ? $major . '.' . ( $minor + 1 ) : ( $major + 1 ) . '.0';
	}

	private static function snapshot( $type, $version, $reason, $automatic ) {
		global $wpdb;
		foreach ( WPOG_Texts::locales() as $locale ) {
			$body     = self::body( $type, $locale );
			$sections = array();
			foreach ( self::sections( $type, $locale ) as $s ) {
				if ( $s['enabled'] ) {
					$sections[] = array( 'id' => $s['id'], 'title' => $s['title'], 'hash' => md5( self::words( $s['body'] ) ) );
				}
			}
			// Two visitors may trigger the same automatic version at once: the unique key keeps one.
			$quiet = $wpdb->suppress_errors();
			$wpdb->insert( self::table(), array(
				'type'       => $type,
				'version'    => $version,
				'locale'     => $locale,
				'html'       => $body,
				'hash'       => hash( 'sha256', $body ),
				'meta'       => wp_json_encode( array( 'sections' => $sections, 'services' => self::optional_services( $locale ) ) ),
				'reason'     => mb_substr( sanitize_text_field( $reason ), 0, 255 ),
				'automatic'  => $automatic ? 1 : 0,
				'user_id'    => $automatic ? 0 : get_current_user_id(),
				'created_at' => current_time( 'mysql', true ),
			) );
			$wpdb->suppress_errors( $quiet );
		}
	}

	/** Keep a copy of a live document whose text changed since the last snapshot. */
	private static function snapshot_changes( $type ) {
		self::snapshot( $type, self::next_version( $type, true ), 'Automatic update: the site’s settings or services changed.', true );
	}

	/** { slug: category } of the services that need consent. */
	private static function optional_services( $locale ) {
		$f = new WPOG_Facts( $locale );
		return wp_list_pluck( $f->services( array( 'functional', 'analytics', 'marketing' ) ), 'category' );
	}

	/** Services in use that need consent and were not in the last published cookie policy. */
	public static function has_new_services() {
		$locale = self::locale( WPOG_Languages::owner() );
		$row    = self::latest( 'cookie', $locale, true );
		$meta   = $row ? json_decode( $row['meta'], true ) : null;
		return $meta && array_diff_assoc( self::optional_services( $locale ), $meta['services'] );
	}

	/** Section titles that differ between two snapshots' metadata. */
	private static function diff( $old, $new ) {
		$out    = array( 'added' => array(), 'removed' => array(), 'changed' => array() );
		$before = $old ? array_column( $old['sections'], null, 'id' ) : array();
		$after  = array_column( $new['sections'], null, 'id' );
		foreach ( $after as $id => $s ) {
			if ( ! isset( $before[ $id ] ) ) {
				$out['added'][] = $s['title'];
			} elseif ( $before[ $id ]['hash'] !== $s['hash'] || $before[ $id ]['title'] !== $s['title'] ) {
				$out['changed'][] = $s['title'];
			}
		}
		foreach ( array_diff_key( $before, $after ) as $s ) {
			$out['removed'][] = $s['title'];
		}
		return $out;
	}

	public static function versions( $type ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, version, locale, hash, meta, reason, automatic, user_id, created_at FROM %i WHERE type = %s ORDER BY id ASC', self::table(), $type ), ARRAY_A );
		$out  = array();
		$prev = array();
		foreach ( $rows as $r ) {
			$meta  = json_decode( (string) $r['meta'], true );
			$meta  = is_array( $meta ) ? $meta : array( 'sections' => array() );
			$user  = $r['user_id'] ? get_userdata( $r['user_id'] ) : null;
			$first = ! isset( $prev[ $r['locale'] ] );
			$out[] = array(
				'id'        => (int) $r['id'],
				'version'   => $r['version'],
				'locale'    => $r['locale'],
				'date'      => mysql_to_rfc3339( $r['created_at'] ) . 'Z',
				'reason'    => $r['reason'],
				'automatic' => (bool) $r['automatic'],
				'author'    => $user ? $user->display_name : '',
				'hash'      => $r['hash'],
				'first'     => $first,
				'changes'   => $first ? null : self::diff( $prev[ $r['locale'] ], $meta ),
			);
			$prev[ $r['locale'] ] = $meta;
		}
		return array_reverse( $out );
	}

	/** Filter: what exactly was shown when a consent was collected. */
	public static function fingerprint( $data, $target, $locale ) {
		if ( ! in_array( $target, self::TYPES, true ) ) {
			return $data;
		}
		$locale = self::locale( $locale );
		if ( self::is_placed( $target ) && self::latest( $target, $locale ) ) {
			if ( in_array( $target, self::LIVE, true ) && self::differs( $target, $locale, self::latest( $target, $locale ) ) ) {
				self::snapshot_changes( $target );
			}
			$row = self::latest( $target, $locale );
			return $data + array( 'version' => $row['version'], 'hash' => $row['hash'] );
		}
		$post = get_post( self::page_id( $target ) );
		return $post ? $data + array( 'version' => $post->post_modified_gmt, 'hash' => hash( 'sha256', $post->post_content ) ) : $data;
	}

	/* -------------------------------------------------------------- Pages */

	public static function page_id( $type ) {
		$id = (int) WPOG_Settings::get( 'general', $type . '_page_id', 0 );
		if ( ! $id && 'privacy' === $type ) {
			$id = (int) get_option( 'wp_page_for_privacy_policy' );
		}
		if ( ! $id && 'terms' === $type && function_exists( 'wc_terms_and_conditions_page_id' ) ) {
			$id = max( 0, (int) wc_terms_and_conditions_page_id() );
		}
		$status = $id ? get_post_status( $id ) : false;
		return $status && 'trash' !== $status ? $id : 0;
	}

	/** Does a page show the document of this type? */
	public static function contains( $post, $type ) {
		$post = get_post( $post );
		return $post && self::shows( $post->post_content, $type );
	}

	private static function shows( $content, $type ) {
		// The privacy type is the default, so the editor leaves the attribute out.
		foreach ( self::flatten( parse_blocks( $content ) ) as $b ) {
			if ( 'wpog/document' === $b['blockName'] && $type === ( isset( $b['attrs']['type'] ) ? $b['attrs']['type'] : 'privacy' ) ) {
				return true;
			}
		}
		preg_match_all( '/' . get_shortcode_regex( array( 'wpog_document' ) ) . '/', $content, $found );
		foreach ( $found[3] as $atts ) {
			$atts = shortcode_parse_atts( $atts );
			if ( $type === ( is_array( $atts ) && isset( $atts['type'] ) ? $atts['type'] : 'privacy' ) ) {
				return true;
			}
		}
		return false;
	}

	private static function flatten( $blocks ) {
		$out = array();
		foreach ( $blocks as $b ) {
			$out = array_merge( $out, array( $b ), self::flatten( $b['innerBlocks'] ) );
		}
		return $out;
	}

	/** Is the generated document on a published page? */
	public static function is_placed( $type ) {
		$id = self::page_id( $type );
		return $id && 'publish' === get_post_status( $id ) && self::contains( $id, $type );
	}

	private static function page_content( $type ) {
		$doc = '<!-- wp:wpog/document ' . wp_json_encode( array( 'type' => $type ) ) . ' /-->';
		return 'withdrawal' === $type && class_exists( 'WPOG_Withdrawal' ) && WPOG_Withdrawal::enabled() ? "<!-- wp:wpog/withdrawal /-->\n\n" . $doc : $doc;
	}

	/** Only the texts WordPress or this plugin wrote may be replaced without asking. */
	public static function is_stub( $id ) {
		$post = get_post( $id );
		if ( ! $post ) {
			return false;
		}
		$text = trim( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) );
		return '' === $text || false !== strpos( $post->post_content, 'privacy-policy-tutorial' );
	}

	/**
	 * Publish a document: put it on a page and store a new version.
	 *
	 * @param array $args { mode: ''|'create'|'existing', page_id, reason }. Without a mode the
	 *                    current page is used if it already shows the document, otherwise one is created.
	 * @return array|WP_Error
	 */
	public static function publish( $type, $args = array() ) {
		$mode    = isset( $args['mode'] ) ? $args['mode'] : '';
		$page_id = self::place( $type, $mode, isset( $args['page_id'] ) ? absint( $args['page_id'] ) : 0 );
		if ( is_wp_error( $page_id ) ) {
			return $page_id;
		}

		$locale   = self::locale( WPOG_Languages::owner() );
		$previous = self::latest( $type, $locale, true );
		$same     = $previous && self::is_unchanged( $type );
		$out      = array(
			'type'           => $type,
			'page_id'        => $page_id,
			'url'            => get_permalink( $page_id ),
			'unchanged'      => (bool) $same,
			'missing'        => ( new WPOG_Facts( $locale ) )->missing( $type ),
			'changes'        => null,
			'asks_again'     => false,
			'policy_version' => WPOG_Settings::get( 'general', 'policy_version' ),
			'message'        => '',
		);
		if ( ! $same ) {
			self::snapshot( $type, self::next_version( $type, false ), isset( $args['reason'] ) ? $args['reason'] : '', false );
			$row = self::latest( $type, $locale );
			if ( $previous ) {
				$old            = json_decode( $previous['meta'], true );
				$new            = json_decode( $row['meta'], true );
				$out['changes'] = self::diff( $old, $new );
				// Consent covers the services and purposes people were told about, not later ones.
				if ( 'cookie' === $type && array_diff_assoc( $new['services'], $old['services'] ) ) {
					$out['policy_version'] = self::bump( $out['policy_version'] );
					$out['asks_again']     = true;
					WPOG_Settings::update( 'general', array( 'policy_version' => $out['policy_version'] ) );
				}
			}
		}
		$out['version'] = self::current_version( $type, $locale );
		if ( $out['asks_again'] ) {
			$out['message'] = __( 'The new version lists services or purposes that visitors had not been told about, so the banner will ask everyone again. Consent given earlier does not cover them.', 'opengdpr' );
		} elseif ( $same ) {
			$out['message'] = __( 'The text is the same as the published version, so no new version was created.', 'opengdpr' );
		} elseif ( 'cookie' === $type && $previous ) {
			$out['message'] = __( 'Published. No new services or purposes were added, so visitors keep the choice they made.', 'opengdpr' );
		}
		/** Fires after a document was published. */
		do_action( 'wpog_document_published', $type, $out );
		return $out;
	}

	private static function is_unchanged( $type ) {
		foreach ( WPOG_Texts::locales() as $locale ) {
			$row = self::latest( $type, $locale );
			if ( ! $row || $row['automatic'] || self::differs( $type, $locale, $row ) ) {
				return false;
			}
		}
		return true;
	}

	private static function bump( $version ) {
		return preg_match( '/^(.*?)(\d+)$/', $version, $m ) ? $m[1] . ( (int) $m[2] + 1 ) : trim( $version . '.1', '.' );
	}

	/** Put a document on a page without storing a version. Returns the page id or WP_Error. */
	public static function place( $type, $mode = '', $page_id = 0 ) {
		$page_id = self::prepare_page( $type, $mode, $page_id );
		if ( ! is_wp_error( $page_id ) ) {
			self::link_page( $type, $page_id );
			self::place_translations( $type, $page_id );
			self::flush();
		}
		return $page_id;
	}

	/** The same page in the other languages of the site. What the owner has already written there stays. */
	private static function place_translations( $type, $page_id ) {
		foreach ( WPOG_Languages::all() as $code => $l ) {
			if ( $l['locale'] !== WPOG_Languages::owner() ) {
				WPOG_Languages::adapter()->publish_page( $page_id, $code, array( 'title' => self::title( $type, $l['locale'] ), 'content' => self::page_content( $type ) ) );
			}
		}
	}

	/** Where each language of the site shows the document: { locale, name, public, url, placed }. */
	public static function translations( $type ) {
		$id  = self::page_id( $type );
		$out = array();
		foreach ( WPOG_Languages::all() as $code => $l ) {
			$url   = $id ? WPOG_Languages::adapter()->url( $id, $code ) : '';
			$out[] = array(
				'locale' => $l['locale'],
				'name'   => WPOG_Languages::name( $l['locale'] ),
				'public' => (bool) $l['public'],
				'url'    => $url,
				'placed' => '' !== $url && self::shows( WPOG_Languages::adapter()->content( $id, $code ), $type ),
			);
		}
		return $out;
	}

	private static function prepare_page( $type, $mode, $page_id ) {
		$current = self::page_id( $type );
		if ( '' === $mode ) {
			$mode    = $current && ( self::contains( $current, $type ) || self::is_stub( $current ) ) ? 'existing' : 'create';
			$page_id = $current;
		}
		if ( 'existing' === $mode ) {
			$page_id = $page_id ? $page_id : $current;
			$page    = get_post( $page_id );
			if ( ! $page || 'page' !== $page->post_type ) {
				return new WP_Error( 'wpog_no_page', __( 'Choose the page to use.', 'opengdpr' ), array( 'status' => 400 ) );
			}
			$change = array( 'ID' => $page_id );
			if ( ! self::contains( $page, $type ) ) {
				// Keeps the owner's text in the page history even if it was never revised before.
				wp_save_post_revision( $page_id );
				$change['post_content'] = self::page_content( $type );
			}
			if ( 'publish' !== $page->post_status ) {
				$change['post_status'] = 'publish';
			}
			return count( $change ) > 1 ? wp_update_post( wp_slash( $change ), true ) : $page_id;
		}
		return wp_insert_post( wp_slash( array(
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'post_title'     => self::title( $type, WPOG_Languages::owner() ),
			'post_content'   => self::page_content( $type ),
			'comment_status' => 'closed',
			'ping_status'    => 'closed',
		) ), true );
	}

	/** Remember the page here and, where nothing else is set, in WordPress and WooCommerce. */
	public static function link_page( $type, $page_id ) {
		WPOG_Settings::update( 'general', array( $type . '_page_id' => $page_id ) );
		$twin = array( 'privacy' => 'wp_page_for_privacy_policy', 'terms' => 'woocommerce_terms_page_id' );
		if ( isset( $twin[ $type ] ) && ( 'privacy' === $type || class_exists( 'WooCommerce' ) ) ) {
			$used = (int) get_option( $twin[ $type ] );
			if ( ! $used || 'publish' !== get_post_status( $used ) ) {
				update_option( $twin[ $type ], $page_id );
			}
		}
	}

	/* --------------------------------------------------------------- REST */

	public static function routes() {
		$type = '(?P<type>' . implode( '|', self::TYPES ) . ')';
		WPOG_REST::admin( 'GET', '/documents', array( __CLASS__, 'rest_list' ) );
		WPOG_REST::admin( 'GET', '/documents/' . $type . '/preview', array( __CLASS__, 'rest_preview' ) );
		WPOG_REST::admin( 'POST', '/documents/' . $type . '/publish', array( __CLASS__, 'rest_publish' ) );
		WPOG_REST::admin( 'GET', '/documents/' . $type . '/versions', function ( $r ) {
			return self::versions( $r['type'] );
		} );
		WPOG_REST::admin( 'GET', '/documents/' . $type . '/versions/(?P<id>\d+)', array( __CLASS__, 'rest_version' ) );
		WPOG_REST::admin( 'POST', '/documents/' . $type . '/sections', array( __CLASS__, 'rest_sections' ) );
		WPOG_REST::admin( 'POST', '/documents/' . $type . '/texts', array( __CLASS__, 'rest_texts' ) );
	}

	/** State of one document for the admin app and the checks. */
	public static function describe( $type ) {
		$id      = self::page_id( $type );
		$placed  = self::is_placed( $type );
		$locale  = self::locale( WPOG_Languages::owner() );
		$row     = self::latest( $type, $locale );
		$last    = self::latest( $type, $locale, true );
		$changed = $last && self::differs( $type, $locale, $last );
		if ( $placed && $last ) {
			$status = $changed ? 'changed' : 'published';
		} elseif ( $id && 'publish' === get_post_status( $id ) && ! $placed && ! self::is_stub( $id ) ) {
			$status = 'external';
		} else {
			$status = 'none';
		}
		$url = $id && 'publish' === get_post_status( $id ) ? get_permalink( $id ) : (string) WPOG_Settings::get( 'general', $type . '_url', '' );
		if ( 'none' === $status && $url && ! $id ) {
			$status = 'external';
		}
		return array(
			'title'        => self::admin_title( $type ),
			'applies'      => self::applies( $type ),
			'page_id'      => $id,
			'url'          => $url,
			'edit_url'     => $id ? (string) get_edit_post_link( $id, 'raw' ) : '',
			'status'       => $status,
			'version'      => $row ? $row['version'] : '',
			'published_at' => $last ? mysql_to_rfc3339( $last['created_at'] ) . 'Z' : '',
			'changed'      => (bool) $changed,
			'live'         => in_array( $type, self::LIVE, true ),
			'new_services' => 'cookie' === $type && self::has_new_services(),
			'missing'      => ( new WPOG_Facts( $locale ) )->missing( $type ),
			'preview_url'  => rest_url( WPOG_REST::NS . '/documents/' . $type . '/preview' ),
			'shortcode'    => '[wpog_document type="' . $type . '"]',
			'translations' => self::translations( $type ),
		);
	}

	public static function rest_list() {
		$types = array();
		foreach ( self::TYPES as $type ) {
			$types[ $type ] = self::describe( $type );
		}
		$labels = array();
		foreach ( array_unique( array_merge( ...array_values( wp_list_pluck( $types, 'missing' ) ) ) ) as $key ) {
			$labels[ $key ] = WPOG_Setup::label( $key );
		}
		return array( 'types' => $types, 'locales' => WPOG_Texts::locales(), 'missing_labels' => (object) $labels );
	}

	/** The text as it would be published now, with the owner's facts marked. For administrators only. */
	public static function preview( $type, $locale ) {
		$locale           = self::locale( $locale );
		WPOG_Facts::$mark    = true;
		WPOG_Phrases::$seen = array();
		self::flush();
		try {
			return self::marked_preview( $type, $locale );
		} finally {
			WPOG_Facts::$mark = false;
			self::flush();
		}
	}

	private static function marked_preview( $type, $locale ) {
		$sections = array();
		foreach ( self::sections( $type, $locale ) as $s ) {
			$sections[] = array(
				'id'       => $s['id'],
				'title'    => WPOG_Facts::plain( $s['title'] ),
				'enabled'  => $s['enabled'],
				'custom'   => $s['custom'],
				'own'      => $s['own'],
				'required' => $s['required'],
			);
		}
		$body  = self::body( $type, $locale );
		$html  = WPOG_Facts::spans( self::wrap( $type, $locale, $body, null ) );
		// The line with the version is not in the preview, but its words can be changed as well.
		$frame = self::wrap( $type, $locale, strstr( $body, '<ol>', true ), array( 'version' => '1.0', 'created_at' => current_time( 'mysql', true ) ) );
		preg_match_all( '/<span data-fact="([a-z_]+)"/', $html, $found );
		$facts = array();
		foreach ( array_unique( $found[1] ) as $key ) {
			$facts[ $key ] = WPOG_Setup::label( $key );
		}
		return array( 'locale' => $locale, 'html' => $html, 'sections' => $sections, 'facts' => (object) $facts, 'phrases' => WPOG_Phrases::listing( self::sections( $type, $locale ), $frame, self::phrases( $type, $locale ) ) );
	}

	public static function rest_preview( WP_REST_Request $r ) {
		return self::preview( $r['type'], sanitize_text_field( (string) $r['locale'] ) );
	}

	public static function rest_publish( WP_REST_Request $r ) {
		$mode = in_array( $r['mode'], array( 'create', 'existing' ), true ) ? $r['mode'] : '';
		return self::publish( $r['type'], array( 'mode' => $mode, 'page_id' => absint( $r['page_id'] ), 'reason' => sanitize_text_field( (string) $r['reason'] ) ) );
	}

	public static function rest_version( WP_REST_Request $r ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND type = %s', self::table(), $r['id'], $r['type'] ), ARRAY_A );
		if ( ! $row ) {
			return new WP_Error( 'wpog_not_found', __( 'Version not found.', 'opengdpr' ), array( 'status' => 404 ) );
		}
		return array(
			'id'      => (int) $row['id'],
			'version' => $row['version'],
			'locale'  => $row['locale'],
			'date'    => mysql_to_rfc3339( $row['created_at'] ) . 'Z',
			'hash'    => $row['hash'],
			'intact'  => hash( 'sha256', $row['html'] ) === $row['hash'],
			'html'    => self::wrap( $row['type'], $row['locale'], $row['html'], $row ),
		);
	}

	/**
	 * Save order, switched-off sections and the owner's texts.
	 * custom: { id: text } adds a text at the end of a section; an id starting
	 * with "custom-" is a section of its own: { title, text }. Empty text removes it.
	 */
	public static function rest_sections( WP_REST_Request $r ) {
		$type   = $r['type'];
		$locale = self::locale( sanitize_text_field( (string) $r['locale'] ) );
		$saved  = self::stored( $type );
		$keys   = function ( $list ) {
			return array_values( array_unique( array_filter( array_map( 'sanitize_key', array_filter( (array) $list, 'is_scalar' ) ) ) ) );
		};
		if ( null !== $r['order'] ) {
			$saved['order'] = $keys( $r['order'] );
		}
		if ( null !== $r['disabled'] ) {
			$saved['disabled'] = $keys( $r['disabled'] );
		}
		$saved['custom'] = self::merge_custom( $saved['custom'], (array) $r['custom'], $locale );
		self::store( $type, $saved );

		$out             = self::preview( $type, $locale );
		$out['warnings'] = array();
		foreach ( $out['sections'] as $s ) {
			if ( ! $s['enabled'] && $s['required'] ) {
				$out['warnings'][] = array(
					'id'   => $s['id'],
					/* translators: 1: section title, 2: article of law */
					'text' => sprintf( __( '“%1$s” contains information the law requires (%2$s). Switch it off only if you give this information elsewhere in the document.', 'opengdpr' ), $s['title'], $s['required'] ),
				);
			}
		}
		return $out;
	}

	/**
	 * Save the owner's words for single texts: { id: text }, null for the built-in one.
	 * With reset the whole document goes back to the built-in texts in this language.
	 */
	public static function rest_texts( WP_REST_Request $r ) {
		$type   = $r['type'];
		$locale = self::locale( sanitize_text_field( (string) $r['locale'] ) );
		$own    = self::phrases( $type, $locale );
		if ( $r['reset'] ) {
			$own = array();
		} else {
			$now = self::preview( $type, $locale );
			$own = WPOG_Phrases::change( $own, (array) $r['texts'], (array) $now['phrases']['texts'] );
			if ( is_wp_error( $own ) ) {
				return $own;
			}
		}
		$saved = self::stored( $type );
		// One set of texts for each language, whichever its country.
		foreach ( array_keys( $saved['phrases'] ) as $l ) {
			if ( WPOG_Language::code( $l ) === WPOG_Language::code( $locale ) && ( $l === $locale || ! isset( $saved['phrases'][ $locale ] ) ) ) {
				unset( $saved['phrases'][ $l ] );
			}
		}
		$saved['phrases'][ $locale ] = $own;
		$saved['phrases']            = array_filter( $saved['phrases'] );
		self::store( $type, $saved );
		return self::preview( $type, $locale );
	}

	private static function merge_custom( $saved, $in, $locale ) {
		foreach ( $in as $id => $value ) {
			$id    = sanitize_key( $id );
			$value = is_array( $value ) ? $value : array( 'text' => $value );
			$text  = isset( $value['text'] ) && is_scalar( $value['text'] ) ? sanitize_textarea_field( (string) $value['text'] ) : '';
			if ( '' === $id ) {
				continue;
			}
			if ( '' === trim( $text ) ) {
				unset( $saved[ $id ][ $locale ] );
			} else {
				$saved[ $id ][ $locale ] = array( 'title' => isset( $value['title'] ) && is_scalar( $value['title'] ) ? sanitize_text_field( (string) $value['title'] ) : '', 'text' => $text );
			}
		}
		return array_filter( $saved );
	}

	private static function store( $type, $saved ) {
		$all          = get_option( self::OPTION, array() );
		$all          = is_array( $all ) ? $all : array();
		$all[ $type ] = array_intersect_key( $saved, array_flip( array( 'order', 'disabled', 'custom', 'phrases' ) ) );
		update_option( self::OPTION, $all );
		self::flush();
		WPOG_Blocker::schedule_purge();
	}

	/** Bring over the owner's changes to the sections; pages and versions stay local. */
	public static function import( $options ) {
		$in = isset( $options[ self::OPTION ] ) ? (array) $options[ self::OPTION ] : array();
		foreach ( array_intersect_key( $in, array_flip( self::TYPES ) ) as $type => $row ) {
			$row   = (array) $row;
			$saved = self::stored( $type );
			foreach ( array( 'order', 'disabled' ) as $key ) {
				if ( isset( $row[ $key ] ) ) {
					$saved[ $key ] = array_values( array_filter( array_map( 'sanitize_key', array_filter( (array) $row[ $key ], 'is_scalar' ) ) ) );
				}
			}
			foreach ( isset( $row['custom'] ) ? (array) $row['custom'] : array() as $id => $texts ) {
				foreach ( (array) $texts as $locale => $value ) {
					if ( preg_match( '/^[a-z]{2,3}(_[A-Za-z0-9]+)*$/', (string) $locale ) ) {
						$saved['custom'] = self::merge_custom( $saved['custom'], array( $id => $value ), $locale );
					}
				}
			}
			$saved['phrases'] = WPOG_Phrases::import( $saved['phrases'], isset( $row['phrases'] ) ? $row['phrases'] : array() );
			self::store( $type, $saved );
		}
	}

	/* -------------------------------------------- WordPress policy guide */

	/** Suggested text on what this plugin stores, for owners who write their own policy. */
	public static function policy_guide() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) || ! current_user_can( 'manage_privacy_options' ) ) {
			return;
		}
		$f     = new WPOG_Facts( get_user_locale() );
		$block = WPOG_Document_Privacy::proof( $f, '', function ( $it, $en ) use ( $f ) {
			return $f->t( 'legittimo interesse {reason} (art. 6, par. 1, lett. f {gdpr})', 'legitimate interest in {reason} (Article 6(1)(f) {gdpr})', array( 'reason' => WPOG_Language::pick( $it, $en, $f->lang ) ) );
		} );
		wp_add_privacy_policy_content( 'OpenGDPR', '<p class="privacy-policy-tutorial">' . esc_html__( 'You can publish a complete privacy policy from the “Legal documents” page. If you write your own, add this section about the proof of consent this plugin keeps.', 'opengdpr' ) . '</p>'
			. '<h2>' . $block['title'] . '</h2><p>' . $block['purpose'] . '</p>' . WPOG_Facts::ul( array(
				$f->t( 'Dati: ', 'Data: ' ) . $block['data'],
				$f->t( 'Base giuridica: ', 'Legal basis: ' ) . $block['basis'],
				$f->t( 'Conservazione: ', 'How long: ' ) . $block['keep'],
			) ) );
	}
}
