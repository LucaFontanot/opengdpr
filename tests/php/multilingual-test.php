<?php
/** wp eval-file wp-content/plugins/liberonda-privacy/tests/php/multilingual-test.php */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sandbox.php';

liberonda_privacy_sandbox( array( 'liberonda_privacy_texts', 'liberonda_privacy_documents', 'liberonda_privacy_general', 'liberonda_privacy_profile', 'liberonda_privacy_languages', 'liberonda_privacy_consents' ), array( 'liberonda_privacy_texts', 'liberonda_privacy_documents', 'liberonda_privacy_languages' ) );

/** A site in four languages, with a page for each. The request can be in any of them. */
class Liberonda_Privacy_Test_Multilingual extends Liberonda_Privacy_Multilingual {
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
foreach ( Liberonda_Privacy_Languages::ORDER as $key ) {
	$class = 'Liberonda_Privacy_Multilingual_' . str_replace( '-', '_', ucfirst( $key ) );
	liberonda_privacy_eq( $key, ( new $class() )->key(), "key of $key" );
	liberonda_privacy_ok( '' !== ( new $class() )->name(), "name of $key" );
}

/* One language: the one of the site, whatever language the visitor reads */
if ( '' === Liberonda_Privacy_Languages::adapter()->key() ) {
	$site = Liberonda_Privacy_Languages::owner();
	switch_to_locale( 'en_US' === $site ? 'it_IT' : 'en_US' );
	liberonda_privacy_eq( $site, Liberonda_Privacy_Languages::owner(), 'the language of the owner does not follow the request' );
	liberonda_privacy_eq( array( $site ), Liberonda_Privacy_Languages::locales(), 'a single language' );
	liberonda_privacy_ok( Liberonda_Privacy_Languages::current() !== $site, 'the text for the visitor does' );
	restore_previous_locale();
	liberonda_privacy_eq( '', Liberonda_Privacy_Languages::mark(), 'nothing to protect our texts from' );
}

$fake = new Liberonda_Privacy_Test_Multilingual();
add_filter( 'liberonda_privacy_multilingual_adapter', function () use ( $fake ) {
	return $fake;
} );
Liberonda_Privacy_Languages::flush();
Liberonda_Privacy_Documents::flush();

liberonda_privacy_eq( array( 'it_IT', 'de_DE', 'de_AT', 'fr_FR' ), Liberonda_Privacy_Languages::locales(), 'languages of the plugin, without what is not a locale' );
liberonda_privacy_eq( array( 'it_IT', 'de_DE', 'de_AT' ), Liberonda_Privacy_Languages::locales( true ), 'those visitors see' );
liberonda_privacy_eq( 'it_IT', Liberonda_Privacy_Languages::owner(), 'the first is the one of the owner' );
liberonda_privacy_eq( 'at', Liberonda_Privacy_Languages::code( 'de_AT' ), 'exact variant' );
liberonda_privacy_eq( 'de', Liberonda_Privacy_Languages::code( 'de_CH' ), 'another variant of the same language' );
liberonda_privacy_eq( '', Liberonda_Privacy_Languages::code( 'ja' ), 'unknown language' );
liberonda_privacy_eq( null, Liberonda_Privacy_Languages::known( 'de_CH' ), 'only the languages of the site from outside' );
liberonda_privacy_eq( null, Liberonda_Privacy_Languages::known( array( 'x' ) ), 'and only texts' );
liberonda_privacy_eq( 'Deutsch', Liberonda_Privacy_Languages::name( 'de_DE' ), 'name of the plugin' );

/* in() is always undone */
liberonda_privacy_eq( 'de_AT', Liberonda_Privacy_Languages::in( 'de_DE', function () {
	return Liberonda_Privacy_Languages::in( 'de_AT', function () {
		return Liberonda_Privacy_Languages::current();
	} );
} ), 'nested languages' );
try {
	Liberonda_Privacy_Languages::in( 'de_DE', function () {
		throw new RuntimeException( 'x' );
	} );
} catch ( RuntimeException $e ) {
	liberonda_privacy_eq( '', $fake->now, 'undone after an exception' );
}
liberonda_privacy_eq( 'ja', Liberonda_Privacy_Languages::in( 'ja', function () {
	return Liberonda_Privacy_Languages::current();
} ), 'a language of ours that the site does not have' );
$fake->now = 'de';
liberonda_privacy_eq( 'de_DE', Liberonda_Privacy_Languages::current(), 'language of the page' );

/* Addresses follow the language of what is being written */
$page = (int) get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'fields' => 'ids', 'numberposts' => 1 ) )[0];
Liberonda_Privacy_Settings::update( 'general', array( 'privacy_page_id' => $page, 'requests_page_id' => 0, 'requests_url' => '' ) );
liberonda_privacy_eq( "http://de.example.test/$page", Liberonda_Privacy_Settings::page_url( 'privacy' ), 'page in the language of the visitor' );
liberonda_privacy_eq( "http://at.example.test/$page", Liberonda_Privacy_Settings::page_url( 'privacy', 'de_AT' ), 'page in a given language' );
if ( Liberonda_Privacy_Request_Form::enabled( 'requests' ) ) {
	liberonda_privacy_eq( 'http://at.example.test/?liberonda_privacy_view=requests', Liberonda_Privacy_Settings::page_url( 'requests', 'de_AT' ), 'built-in address in a language' );
}
preg_match_all( '~http://(it|de|at|fr)\.example\.test~', Liberonda_Privacy_Documents::render( 'cookie', 'fr_FR' ) . Liberonda_Privacy_Documents::render( 'privacy', 'fr_FR' ), $found );
liberonda_privacy_eq( array( 'fr' ), array_values( array_unique( $found[1] ) ), 'a French document links only to French pages' );

/* The same document from any page of the site */
add_filter( 'option_blogname', function ( $name ) use ( $fake ) {
	return $name . '-' . $fake->now;
} );
$profile = Liberonda_Privacy_Settings::get( 'profile' );
Liberonda_Privacy_Settings::update( 'profile', array( 'company' => '' ) );
foreach ( Liberonda_Privacy_Documents::TYPES as $type ) {
	$texts = array();
	foreach ( array( 'it', 'de', 'at', '' ) as $now ) {
		$fake->now = $now;
		Liberonda_Privacy_Documents::flush();
		foreach ( Liberonda_Privacy_Languages::locales() as $locale ) {
			$list = array();
			foreach ( Liberonda_Privacy_Documents::sections( $type, $locale ) as $s ) {
				$list[] = $s['title'] . $s['body'];
			}
			$texts[ $locale ][ md5( implode( $list ) ) ] = true;
		}
	}
	foreach ( $texts as $locale => $different ) {
		liberonda_privacy_eq( 1, count( $different ), "$type in $locale does not depend on the page that asks for it" );
	}
}
Liberonda_Privacy_Settings::update( 'profile', array( 'company' => $profile['company'] ) );

/* Versions stop growing after the first pass */
global $wpdb;
$last  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(MAX(id),0) FROM %i', Liberonda_Privacy_Documents::table() ) );
$count = function () use ( $wpdb ) {
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Liberonda_Privacy_Documents::table() ) );
};
$visit = function () use ( $fake ) {
	foreach ( array( 'it', 'de', 'at' ) as $now ) {
		$fake->now = $now;
		Liberonda_Privacy_Documents::flush();
		foreach ( Liberonda_Privacy_Documents::LIVE as $type ) {
			Liberonda_Privacy_Documents::render( $type );
			apply_filters( 'liberonda_privacy_document_fingerprint', array(), $type, Liberonda_Privacy_Languages::current() );
		}
	}
};
$visit();
$before = $count();
$visit();
$visit();
liberonda_privacy_eq( $before, $count(), 'visits in several languages do not write new versions' );
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id > %d', Liberonda_Privacy_Documents::table(), $last ) );

/* The page exists in every language */
$fake->now = '';
$placed    = Liberonda_Privacy_Documents::place( 'privacy', 'existing', wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Test', 'post_content' => '<!-- wp:liberonda-privacy/document {"type":"privacy"} /-->' ) ) );
liberonda_privacy_eq( array( 'de', 'at', 'fr' ), array_keys( $fake->created ), 'placed in the other languages' );
liberonda_privacy_ok( $fake->created['de']['title'] === Liberonda_Privacy_Documents::title( 'privacy', 'de_DE' ), 'with the title of the language' );
$state = Liberonda_Privacy_Documents::translations( 'privacy' );
liberonda_privacy_eq( array( 'it_IT', 'de_DE', 'de_AT', 'fr_FR' ), array_column( $state, 'locale' ), 'state of every language' );
liberonda_privacy_eq( array( true, true, true, true ), array_column( $state, 'placed' ), 'all of them show the document' );
wp_delete_post( $placed, true );

/* Texts that another plugin would translate once more */
$fake->marks = true;
$fake->now   = 'de';
liberonda_privacy_ok( false !== strpos( Liberonda_Privacy_Documents::render( 'cookie' ), 'notranslate" lang="de" translate="no"' ), 'our German is left alone on a German page' );
$fake->now = '';
switch_to_locale( 'ja' );
add_filter( 'determine_locale', $ja = function () {
	return 'ja';
} );
liberonda_privacy_eq( '', Liberonda_Privacy_Languages::mark( 'en_US' ), 'an English text on a Japanese page may be translated' );
remove_filter( 'determine_locale', $ja );

liberonda_privacy_done();
