<?php
/** wp eval-file wp-content/plugins/opengdpr/tests/php/multilingual-test.php */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sandbox.php';

wpog_sandbox( array( 'wpog_texts', 'wpog_documents', 'wpog_general', 'wpog_profile', 'wpog_languages', 'wpog_consents' ), array( 'wpog_texts', 'wpog_documents', 'wpog_languages' ) );

/** A site in four languages, with a page for each. The request can be in any of them. */
class WPOG_Test_Multilingual extends WPOG_Multilingual {
	public $now     = '';
	public $asked   = array();
	public $marks   = false;
	public $pages   = array();
	public $created = array();

	public function key() {
		return 'test';
	}
	public function name() {
		return 'Test';
	}
	public function languages() {
		return array(
			'it' => array( 'locale' => 'it_IT', 'name' => 'Italiano', 'public' => true ),
			'de' => array( 'locale' => 'de_DE', 'name' => 'Deutsch', 'public' => true ),
			'at' => array( 'locale' => 'de_AT', 'name' => 'Österreich', 'public' => true ),
			'fr' => array( 'locale' => 'fr_FR', 'name' => 'Français', 'public' => false ),
			'xx' => array( 'locale' => '<b>', 'name' => 'Broken', 'public' => true ),
		);
	}
	public function current() {
		return $this->now;
	}
	public function url( $page_id, $code ) {
		return 'http://' . $code . '.example.test/' . $page_id;
	}
	public function home( $code ) {
		return 'http://' . $code . '.example.test/';
	}
	public function original( $page_id ) {
		return isset( $this->pages[ $page_id ] ) ? $this->pages[ $page_id ] : $page_id;
	}
	public function publish_page( $page_id, $code, $page ) {
		$this->created[ $code ] = $page;
		return $page_id;
	}
	public function in( $code, $callback ) {
		$before        = $this->now;
		$this->now     = $code;
		$this->asked[] = $code;
		try {
			return $callback();
		} finally {
			$this->now = $before;
		}
	}
	public function rewrites() {
		return $this->marks;
	}
}

/* Every adapter can be asked before its plugin exists */
foreach ( WPOG_Languages::ORDER as $key ) {
	$class = 'WPOG_Multilingual_' . ucfirst( $key );
	wpog_eq( $key, ( new $class() )->key(), "key of $key" );
	wpog_ok( '' !== ( new $class() )->name(), "name of $key" );
}

/* One language: the one of the site, whatever language the visitor reads */
if ( '' === WPOG_Languages::adapter()->key() ) {
	$site = WPOG_Languages::owner();
	switch_to_locale( 'en_US' === $site ? 'it_IT' : 'en_US' );
	wpog_eq( $site, WPOG_Languages::owner(), 'the language of the owner does not follow the request' );
	wpog_eq( array( $site ), WPOG_Languages::locales(), 'a single language' );
	wpog_ok( WPOG_Languages::current() !== $site, 'the text for the visitor does' );
	restore_previous_locale();
	wpog_eq( '', WPOG_Languages::mark(), 'nothing to protect our texts from' );
}

$fake = new WPOG_Test_Multilingual();
add_filter( 'wpog_multilingual_adapter', function () use ( $fake ) {
	return $fake;
} );
WPOG_Languages::flush();
WPOG_Documents::flush();

wpog_eq( array( 'it_IT', 'de_DE', 'de_AT', 'fr_FR' ), WPOG_Languages::locales(), 'languages of the plugin, without what is not a locale' );
wpog_eq( array( 'it_IT', 'de_DE', 'de_AT' ), WPOG_Languages::locales( true ), 'those visitors see' );
wpog_eq( 'it_IT', WPOG_Languages::owner(), 'the first is the one of the owner' );
wpog_eq( 'at', WPOG_Languages::code( 'de_AT' ), 'exact variant' );
wpog_eq( 'de', WPOG_Languages::code( 'de_CH' ), 'another variant of the same language' );
wpog_eq( '', WPOG_Languages::code( 'ja' ), 'unknown language' );
wpog_eq( null, WPOG_Languages::known( 'de_CH' ), 'only the languages of the site from outside' );
wpog_eq( null, WPOG_Languages::known( array( 'x' ) ), 'and only texts' );
wpog_eq( 'Deutsch', WPOG_Languages::name( 'de_DE' ), 'name of the plugin' );

/* in() is always undone */
wpog_eq( 'de_AT', WPOG_Languages::in( 'de_DE', function () {
	return WPOG_Languages::in( 'de_AT', function () {
		return WPOG_Languages::current();
	} );
} ), 'nested languages' );
try {
	WPOG_Languages::in( 'de_DE', function () {
		throw new RuntimeException( 'x' );
	} );
} catch ( RuntimeException $e ) {
	wpog_eq( '', $fake->now, 'undone after an exception' );
}
wpog_eq( 'ja', WPOG_Languages::in( 'ja', function () {
	return WPOG_Languages::current();
} ), 'a language of ours that the site does not have' );
$fake->now = 'de';
wpog_eq( 'de_DE', WPOG_Languages::current(), 'language of the page' );

/* Addresses follow the language of what is being written */
$page = (int) get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'fields' => 'ids', 'numberposts' => 1 ) )[0];
WPOG_Settings::update( 'general', array( 'privacy_page_id' => $page, 'requests_page_id' => 0, 'requests_url' => '' ) );
wpog_eq( "http://de.example.test/$page", WPOG_Settings::page_url( 'privacy' ), 'page in the language of the visitor' );
wpog_eq( "http://at.example.test/$page", WPOG_Settings::page_url( 'privacy', 'de_AT' ), 'page in a given language' );
if ( WPOG_Request_Form::enabled( 'requests' ) ) {
	wpog_eq( 'http://at.example.test/?wpog_view=requests', WPOG_Settings::page_url( 'requests', 'de_AT' ), 'built-in address in a language' );
}
preg_match_all( '~http://(it|de|at|fr)\.example\.test~', WPOG_Documents::render( 'cookie', 'fr_FR' ) . WPOG_Documents::render( 'privacy', 'fr_FR' ), $found );
wpog_eq( array( 'fr' ), array_values( array_unique( $found[1] ) ), 'a French document links only to French pages' );

/* The same document from any page of the site */
add_filter( 'option_blogname', function ( $name ) use ( $fake ) {
	return $name . '-' . $fake->now;
} );
$profile = WPOG_Settings::get( 'profile' );
WPOG_Settings::update( 'profile', array( 'company' => '' ) );
foreach ( WPOG_Documents::TYPES as $type ) {
	$texts = array();
	foreach ( array( 'it', 'de', 'at', '' ) as $now ) {
		$fake->now = $now;
		WPOG_Documents::flush();
		foreach ( WPOG_Languages::locales() as $locale ) {
			$list = array();
			foreach ( WPOG_Documents::sections( $type, $locale ) as $s ) {
				$list[] = $s['title'] . $s['body'];
			}
			$texts[ $locale ][ md5( implode( $list ) ) ] = true;
		}
	}
	foreach ( $texts as $locale => $different ) {
		wpog_eq( 1, count( $different ), "$type in $locale does not depend on the page that asks for it" );
	}
}
WPOG_Settings::update( 'profile', array( 'company' => $profile['company'] ) );

/* Versions stop growing after the first pass */
global $wpdb;
$last  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(MAX(id),0) FROM %i', WPOG_Documents::table() ) );
$count = function () use ( $wpdb ) {
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', WPOG_Documents::table() ) );
};
$visit = function () use ( $fake ) {
	foreach ( array( 'it', 'de', 'at' ) as $now ) {
		$fake->now = $now;
		WPOG_Documents::flush();
		foreach ( WPOG_Documents::LIVE as $type ) {
			WPOG_Documents::render( $type );
			apply_filters( 'wpog_document_fingerprint', array(), $type, WPOG_Languages::current() );
		}
	}
};
$visit();
$before = $count();
$visit();
$visit();
wpog_eq( $before, $count(), 'visits in several languages do not write new versions' );
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id > %d', WPOG_Documents::table(), $last ) );

/* The page exists in every language */
$fake->now = '';
$placed    = WPOG_Documents::place( 'privacy', 'existing', wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Test', 'post_content' => '<!-- wp:wpog/document {"type":"privacy"} /-->' ) ) );
wpog_eq( array( 'de', 'at', 'fr' ), array_keys( $fake->created ), 'placed in the other languages' );
wpog_ok( $fake->created['de']['title'] === WPOG_Documents::title( 'privacy', 'de_DE' ), 'with the title of the language' );
$state = WPOG_Documents::translations( 'privacy' );
wpog_eq( array( 'it_IT', 'de_DE', 'de_AT', 'fr_FR' ), array_column( $state, 'locale' ), 'state of every language' );
wpog_eq( array( true, true, true, true ), array_column( $state, 'placed' ), 'all of them show the document' );
wp_delete_post( $placed, true );

/* Texts that another plugin would translate once more */
$fake->marks = true;
$fake->now   = 'de';
wpog_ok( false !== strpos( WPOG_Documents::render( 'cookie' ), 'notranslate" lang="de" translate="no"' ), 'our German is left alone on a German page' );
$fake->now = '';
switch_to_locale( 'ja' );
add_filter( 'determine_locale', $ja = function () {
	return 'ja';
} );
wpog_eq( '', WPOG_Languages::mark( 'en_US' ), 'an English text on a Japanese page may be translated' );
remove_filter( 'determine_locale', $ja );

wpog_done();
