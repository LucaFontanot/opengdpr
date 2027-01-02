<?php
/**
 * What the plugin asks of a multilingual plugin. One adapter for each, in
 * includes/multilingual/adapters/. This class is also the answer for a site
 * with a single language. A language never says which country's law applies.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Multilingual {

	public function key() {
		return '';
	}

	public function name() {
		return '';
	}

	/** Is the plugin active and ready? Asked from 'init' on. */
	public function available() {
		return true;
	}

	/**
	 * Languages of the site, the default one first. The code is that of the plugin, the locale that of WordPress.
	 *
	 * @return array[] { code: { locale, name, public } }
	 */
	public function languages() {
		$locale = self::site_locale();
		return array( $locale => array( 'locale' => $locale, 'name' => '', 'public' => true ) );
	}

	/** Code of the language of this request; '' when WordPress knows better. */
	public function current() {
		return '';
	}

	/** Page to look at for a language: the linked one, or the same. 0 if there is none. */
	public function page( $page_id, $code ) {
		return $page_id;
	}

	/** The page the owner chose, starting from any of its translations. */
	public function original( $page_id ) {
		return $page_id;
	}

	/** Address of a page in a language; '' when it does not exist there. */
	public function url( $page_id, $code ) {
		$id = $this->page( $page_id, $code );
		return $id && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
	}

	public function home( $code ) {
		return home_url( '/' );
	}

	/** Stored content of a page in a language, to see whether our block is there. */
	public function content( $page_id, $code ) {
		$id = $this->page( $page_id, $code );
		return $id ? (string) get_post_field( 'post_content', $id, 'raw' ) : '';
	}

	/**
	 * Make a page exist in a language. Never replaces anything the owner wrote.
	 *
	 * @param array $page { title, content }
	 * @return int|WP_Error
	 */
	public function publish_page( $page_id, $code, $page ) {
		return $page_id;
	}

	/** Run something with the links and options of a language. */
	public function in( $code, $callback ) {
		return $callback();
	}

	/** Code of the language of an order; '' when unknown. */
	public function order( WC_Order $order ) {
		return '';
	}

	/** Does the plugin translate the finished page? Our texts must then be marked, or they would be translated twice. */
	public function rewrites() {
		return false;
	}

	public function register() {}

	/** Language chosen in the settings of WordPress. get_locale() can be that of the visitor. */
	protected static function site_locale() {
		$locale = get_option( 'WPLANG' );
		if ( false === $locale && is_multisite() ) {
			$locale = get_site_option( 'WPLANG' );
		}
		if ( false === $locale && defined( 'WPLANG' ) ) {
			$locale = WPLANG;
		}
		return $locale ? (string) $locale : 'en_US';
	}

	/** For plugins that know only the language and not its variant. */
	protected static function to_locale( $code ) {
		$own = array( 'en' => 'en_US', 'it' => 'it_IT', 'de' => 'de_DE', 'fr' => 'fr_FR', 'es' => 'es_ES', 'nl' => 'nl_NL', 'pl' => 'pl_PL', 'pt' => 'pt_PT', 'br' => 'pt_BR', 'pt-br' => 'pt_BR', 'cs' => 'cs_CZ', 'da' => 'da_DK', 'sv' => 'sv_SE', 'no' => 'nb_NO', 'hu' => 'hu_HU', 'ro' => 'ro_RO', 'bg' => 'bg_BG', 'sk' => 'sk_SK', 'sl' => 'sl_SI', 'lt' => 'lt_LT', 'ru' => 'ru_RU', 'tr' => 'tr_TR', 'he' => 'he_IL', 'ko' => 'ko_KR', 'zh' => 'zh_CN', 'zh-tw' => 'zh_TW' );
		$code = strtolower( (string) $code );
		if ( isset( $own[ $code ] ) ) {
			return $own[ $code ];
		}
		$parts = explode( '-', str_replace( '_', '-', $code ) );
		return $parts[0] . ( isset( $parts[1] ) && 2 === strlen( $parts[1] ) ? '_' . strtoupper( $parts[1] ) : '' );
	}

	/** Copy of a page for a plugin that has one page for each language. */
	protected static function insert( $page_id, $page ) {
		return wp_insert_post( wp_slash( array(
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'post_title'     => $page['title'],
			'post_content'   => $page['content'],
			'page_template'  => (string) get_page_template_slug( $page_id ),
			'comment_status' => 'closed',
			'ping_status'    => 'closed',
		) ), true );
	}
}
