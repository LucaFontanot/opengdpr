<?php
/**
 * Which pages the scan reads.
 *
 * Pages of the same template use the same services, so one page for each kind
 * tells more than many of one kind: every content type and template, every kind
 * of archive, every embed and widget, every language, the menus and the pages
 * where something was found before.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Scan_Plan {

	const SIZES = array( 'quick' => 30, 'normal' => 100, 'all' => 1000 );

	/**
	 * @param string $size Key of SIZES.
	 * @return array { urls: string[], cut: bool } "cut" says that kinds of pages were left out.
	 */
	public static function build( $size = 'quick' ) {
		$limit = self::SIZES[ isset( self::SIZES[ $size ] ) ? $size : 'quick' ];
		$kinds = self::own( array_merge( self::entrances(), self::contents(), self::telling(), self::shown_before(), self::archives() ) );
		$more  = 'all' === $size ? self::everything( $limit + 1 ) : array_merge( self::menus(), self::latest( 20 ) );
		/** Addresses visited by the scan. */
		$urls = self::own( (array) apply_filters( 'liberonda_privacy_scan_urls', self::own( array_merge( $kinds, $more ) ) ) );
		return array(
			'urls' => array_slice( $urls, 0, $limit ),
			'cut'  => count( 'all' === $size ? $urls : $kinds ) > $limit,
		);
	}

	/** A few pages that tell most: home, those with embeds, a page that sells, the newest content. */
	public static function sample( $number ) {
		$shop = function_exists( 'wc_get_page_permalink' ) && wc_get_page_id( 'checkout' ) > 0 ? array( wc_get_page_permalink( 'shop' ), wc_get_page_permalink( 'checkout' ) ) : array();
		$urls = array_merge( array( home_url( '/' ) ), array_slice( self::telling(), 0, $shop ? 1 : 2 ), $shop, self::contents() );
		/** Addresses opened by the trial of a first visit. */
		return array_slice( self::own( (array) apply_filters( 'liberonda_privacy_first_visit_urls', self::own( $urls ) ) ), 0, $number );
	}

	/** Without repeats and without other sites. */
	private static function own( $urls ) {
		$hosts = Liberonda_Privacy_Services::own_hosts();
		return array_values( array_filter( array_unique( array_map( 'esc_url_raw', array_filter( $urls, 'is_string' ) ) ), function ( $url ) use ( $hosts ) {
			return in_array( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ), $hosts, true );
		} ) );
	}

	private static function types() {
		return array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
	}

	/** Home in every language, blog, shop and legal pages. */
	private static function entrances() {
		$urls = array( home_url( '/' ) );
		foreach ( Liberonda_Privacy_Languages::locales( true ) as $locale ) {
			$urls[] = Liberonda_Privacy_Languages::home( $locale );
		}
		$blog = (int) get_option( 'page_for_posts' );
		if ( $blog ) {
			$urls[] = get_permalink( $blog );
		}
		foreach ( array( 'shop', 'cart', 'checkout', 'myaccount' ) as $page ) {
			if ( function_exists( 'wc_get_page_permalink' ) && wc_get_page_id( $page ) > 0 ) {
				$urls[] = wc_get_page_permalink( $page );
			}
		}
		foreach ( array( 'privacy', 'cookie', 'terms' ) as $document ) {
			$urls[] = Liberonda_Privacy_Settings::page_url( $document );
		}
		return $urls;
	}

	/** The newest content of each type, and of each template the owner chose for it. */
	private static function contents() {
		global $wpdb;
		$urls = array();
		foreach ( self::types() as $type ) {
			foreach ( get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'numberposts' => 1, 'has_password' => false ) ) as $p ) {
				$urls[] = get_permalink( $p );
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one row per template, which WordPress cannot ask for.
		$ids = $wpdb->get_col( "SELECT MAX(p.ID) FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_page_template' WHERE p.post_status = 'publish' AND p.post_password = '' AND m.meta_value NOT IN ('','default') GROUP BY p.post_type, m.meta_value LIMIT 60" );
		return array_merge( $urls, self::permalinks( $ids ) );
	}

	/** Published posts with frames, embeds, scripts, forms or builder widgets; one or two for each kind. */
	private static function telling() {
		global $wpdb;
		$types = self::types();
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$ids   = array();
		foreach ( array( '<iframe', 'wp:embed', '<script', 'youtu', 'vimeo.com', 'google.com/maps', '[contact-form', 'wp:contact-form-7', 'wpforms', '[ninja_form', '[fluentform', '[forminator', '[formidable', '[ARForms', 'wp:arforms-form-builder', '[liberonda-forms', 'wp:liberonda-forms/', '[mailpoet', '[mc4wp', 'calendly', 'instagram.com', 'facebook.com', 'spotify.com', 'tiktok.com', '[et_pb_video', '[et_pb_map', '[et_pb_code', '[vc_video', '[vc_gmaps', '[vc_raw_js', '[fusion_youtube', '[fusion_map', '[fusion_code' ) as $needle ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in holds only placeholders, one per type.
			$ids = array_merge( $ids, $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_password = '' AND post_type IN ($in) AND post_content LIKE %s ORDER BY post_modified DESC LIMIT 2", array_merge( $types, array( '%' . $wpdb->esc_like( $needle ) . '%' ) ) ) ) );
		}
		// Builders that keep their widgets in a field of their own.
		foreach ( array(
			'_elementor_data'             => array( '"widgetType":"video"', '"widgetType":"google_maps"', '"widgetType":"form"', '"widgetType":"html"' ),
			'_bricks_page_content_2'      => array( '"video"', '"map"', '"form"', '"code"' ),
			'_fl_builder_data'            => array( '"video"', '"map"', '"contact-form"', '"html"' ),
			'ct_builder_json'             => array( 'ct_video', 'oxy_map', 'ct_code_block' ),
		) as $field => $needles ) {
			foreach ( $needles as $needle ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a search inside a field, done once per scan.
				$ids = array_merge( $ids, $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_status = 'publish' AND p.post_password = '' AND m.meta_value LIKE %s ORDER BY p.post_modified DESC LIMIT 1", $field, '%' . $wpdb->esc_like( $needle ) . '%' ) ) );
			}
		}
		return self::permalinks( $ids );
	}

	/** Without these pages, nobody could say that what was found there is gone. */
	private static function shown_before() {
		global $wpdb;
		$urls = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT pages FROM %i WHERE status IN ('new','resolved')", Liberonda_Privacy_Scanner::table() ) ) as $pages ) {
			$pages = json_decode( (string) $pages, true );
			if ( is_array( $pages ) && $pages && ! array_intersect( $pages, $urls ) ) {
				$urls[] = $pages[0];
			}
		}
		return $urls;
	}

	/** One archive of each kind. */
	private static function archives() {
		$urls = array();
		foreach ( get_taxonomies( array( 'public' => true, 'publicly_queryable' => true ) ) as $taxonomy ) {
			$terms = get_terms( array( 'taxonomy' => $taxonomy, 'number' => 1, 'orderby' => 'count', 'order' => 'DESC', 'hide_empty' => true ) );
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				$link   = get_term_link( $term );
				$urls[] = is_wp_error( $link ) ? '' : $link;
			}
		}
		foreach ( self::types() as $type ) {
			$urls[] = (string) get_post_type_archive_link( $type );
		}
		// Plugins with pages of their own announce them in the sitemap.
		foreach ( function_exists( 'wp_get_sitemap_providers' ) ? wp_get_sitemap_providers() : array() as $name => $provider ) {
			if ( ! in_array( $name, array( 'posts', 'taxonomies' ), true ) ) {
				$urls = array_merge( $urls, array_slice( self::sitemap( $provider ), 0, 1 ) );
			}
		}
		return $urls;
	}

	private static function menus() {
		$urls = array();
		foreach ( wp_get_nav_menus() as $menu ) {
			foreach ( (array) wp_get_nav_menu_items( $menu ) as $item ) {
				$urls[] = isset( $item->url ) ? strtok( $item->url, '#' ) : '';
			}
		}
		foreach ( get_posts( array( 'post_type' => 'wp_navigation', 'post_status' => 'publish', 'numberposts' => 5 ) ) as $menu ) {
			if ( preg_match_all( '/"url":"([^"]+)"/', $menu->post_content, $m ) ) {
				foreach ( $m[1] as $url ) {
					$urls[] = strtok( (string) json_decode( '"' . $url . '"' ), '#' );
				}
			}
		}
		return $urls;
	}

	private static function latest( $number ) {
		return self::permalinks( get_posts( array( 'post_type' => self::types(), 'post_status' => 'publish', 'numberposts' => $number, 'has_password' => false, 'orderby' => 'modified', 'fields' => 'ids' ) ) );
	}

	private static function everything( $limit ) {
		$urls = array();
		foreach ( function_exists( 'wp_get_sitemap_providers' ) ? wp_get_sitemap_providers() : array() as $provider ) {
			$urls = array_merge( $urls, self::sitemap( $provider, $limit ) );
		}
		// Sites with a sitemap of another plugin often switch this one off.
		return array_merge( $urls, self::latest( $limit ) );
	}

	/** Addresses a provider of the WordPress sitemap announces. */
	private static function sitemap( $provider, $limit = 1 ) {
		$urls = array();
		try {
			$subtypes = $provider->get_object_subtypes();
			foreach ( $subtypes ? array_keys( $subtypes ) : array( '' ) as $subtype ) {
				$pages = (int) $provider->get_max_num_pages( $subtype );
				for ( $page = 1; $page <= $pages && count( $urls ) < $limit; $page++ ) {
					$urls = array_merge( $urls, wp_list_pluck( $provider->get_url_list( $page, $subtype ), 'loc' ) );
				}
			}
		} catch ( \Throwable $e ) {
			return $urls;
		}
		return $urls;
	}

	private static function permalinks( $ids ) {
		return array_map( 'get_permalink', array_unique( array_map( 'intval', $ids ) ) );
	}
}
