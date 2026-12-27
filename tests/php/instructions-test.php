<?php
/** wp eval-file wp-content/plugins/opengdpr/tests/php/instructions-test.php */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sandbox.php';

// Nothing is saved: the facts are injected.
$page = 'https://shop.example/recesso/?a=1&b=2';
add_filter( 'wpog_page_url', function ( $url, $which ) use ( &$page ) {
	return 'withdrawal' === $which ? $page : $url;
}, 99, 2 );
wpog_sandbox( array( 'wpog_general', 'wpog_profile', 'wpog_services' ) );
WPOG_Settings::update( 'general', array( 'withdrawal_page_id' => 0 ) );

$base = array( 'country' => 'IT', 'company' => 'Prova & Figli S.r.l.', 'address' => 'Via Roma 12', 'postcode' => '40121', 'city' => 'Bologna', 'province' => 'BO', 'email' => 'info@example.test', 'phone' => '+39 051 0000000', 'sells' => array( 'physical' ), 'sells_to' => 'consumers' );
$case = array();
$site = array();
add_filter( 'wpog_document_facts', function ( $facts ) use ( &$case, &$site, $base ) {
	return array( 'profile' => $case + $base + WPOG_Schema::defaults( 'profile' ), 'site' => $site + array( 'shop' => true, 'currency' => 'EUR' ) + $facts['site'] );
} );
$html = function ( $profile, $locale = 'it_IT', $more = array() ) use ( &$case, &$site ) {
	$case = $profile;
	$site = $more;
	return WPOG_Document_Instructions::html( new WPOG_Facts( $locale ) );
};
$text = function ( $html ) {
	return html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
};
$has  = function ( $html, $part ) use ( $text ) {
	return false !== strpos( $text( $html ), $part );
};

// The wording is the law: each text as it was compared with the source on 27 December 2026.
$law    = require WPOG_PLUGIN_DIR . 'includes/documents/withdrawal-instructions.php';
$hashes = array(
	'it' => 'a33c96aff39d4bb7',
	'en' => 'a07017ef1b3487c3',
	'de' => '81a83ab74b5b150f',
	'fr' => '3846ab7865ee71a9',
	'es' => 'e24fcc32c6249b21',
	'nl' => '469a3165c4a2e937',
	'pl' => '5fe1ebcc5ad16467',
	'pt' => 'aebdc7445ceba07a',
	'it_IT' => '895389685d679e13',
);
wpog_eq( array_keys( $hashes ), array_keys( $law ), 'the eight languages, and Italy' );
foreach ( $hashes as $lang => $hash ) {
	wpog_eq( $hash, substr( hash( 'sha256', wp_json_encode( $law[ $lang ] ) ), 0, 16 ), "the official text in $lang is untouched" );
	wpog_eq( array(), array_diff( array_keys( $law[ $lang ] ), array_keys( $law['en'] ) ), "$lang has no unknown text" );
}

// Every language, kind of shop and way of paying for the return.
$locales = array( 'it' => 'it_IT', 'en' => 'en_US', 'de' => 'de_DE', 'fr' => 'fr_FR', 'es' => 'es_ES', 'nl' => 'nl_NL', 'pl' => 'pl_PL', 'pt' => 'pt_PT' );
$sells   = array( array( 'physical' ), array( 'digital' ), array( 'services' ), array( 'subscriptions' ), array( 'physical', 'subscriptions' ), array( 'digital', 'subscriptions' ), array( 'physical', 'digital' ), array( 'physical', 'digital', 'services', 'subscriptions' ) );
$costs   = array(
	array( 'returns_paid_by' => 'customer' ),
	array( 'returns_paid_by' => 'seller', 'bulky_goods' => 'seller' ),
	array( 'returns_paid_by' => 'customer', 'bulky_goods' => 'seller' ),
	array( 'returns_paid_by' => 'customer', 'bulky_goods' => 'amount', 'bulky_amount' => '60' ),
	array( 'returns_paid_by' => 'seller', 'bulky_goods' => 'estimate', 'bulky_amount' => '120,50 €', 'returns_address' => "Magazzino Rossi\nVia Resi 2, Bologna" ),
	array( 'returns_paid_by' => 'customer', 'bulky_goods' => 'amount', 'bulky_amount' => '' ),
);
foreach ( $locales as $lang => $locale ) {
	$w = $law[ $lang ];
	foreach ( array( 'IT', 'DE' ) as $country ) {
		$mine = ( 'it' === $lang && 'IT' === $country ? $law['it_IT'] : array() ) + $w;
		foreach ( $sells as $kinds ) {
			foreach ( $costs as $n => $cost ) {
				$out   = $html( array( 'country' => $country, 'sells' => $kinds ) + $cost, $locale );
				$plain = $text( $out );
				$label = "$locale $country " . implode( '+', $kinds ) . " cost $n";
				wpog_ok( ! preg_match( '/[\[\]{}…⌈⌋]|\bArray\b|\.\.|\(\s*\)|  /u', $plain, $m ), "$label has no leftovers: " . ( $m ? $m[0] : '' ) );
				wpog_eq( force_balance_tags( $out ), $out, "$label has balanced markup" );
				$goods    = in_array( 'physical', $kinds, true );
				$digital  = in_array( 'digital', $kinds, true );
				$services = in_array( 'services', $kinds, true ) || ( ! $goods && in_array( 'subscriptions', $kinds, true ) );
				$models   = (int) $goods + (int) $digital + (int) $services;
				foreach ( array( 'right_text', 'deadline', 'refund' ) as $key ) {
					wpog_eq( $models, substr_count( $plain, $mine[ $key ] ), "$label has a whole model for each kind: $key" );
				}
				wpog_eq( $goods ? 1 : 0, substr_count( $plain, $mine['withhold'] ), "$label: goods may be waited for" );
				wpog_eq( $goods ? 1 : 0, substr_count( $plain, $mine['value'] ), "$label: value of goods" );
				wpog_eq( $services ? 1 : 0, substr_count( $plain, $mine['services'] ), "$label: services already begun" );
				wpog_eq( (int) $digital + (int) $services, substr_count( $plain, strtr( $mine['expires'], array( '{start}' => $mine['start_contract'] ) ) ), "$label: period from the contract" );
				foreach ( array( 'start_goods' => $goods, 'start_last' => $goods, 'start_lot' => $goods, 'start_first' => $goods && in_array( 'subscriptions', $kinds, true ) ) as $key => $on ) {
					wpog_eq( $on ? 1 : 0, substr_count( $plain, strtr( $mine['expires'], array( '{start}' => $mine[ $key ] ) ) ), "$label: $key" );
				}
				wpog_eq( $models, substr_count( $plain, strtr( $mine['online'], array( '{url}' => $page ) ) ), "$label: online function" );
			}
		}
	}
}

// Who pays.
$it = $law['it'];
foreach ( array(
	array( $costs[0], array( $it['cost_customer'] ), array( $it['cost_seller'], 'spedire per posta' ) ),
	array( $costs[1], array( $it['cost_seller'] ), array( $it['cost_customer'], 'spedire per posta' ) ),
	array( $costs[2], array( $it['cost_customer'], $it['cost_seller'] ), array() ),
	array( $costs[3], array( $it['cost_customer'], 'Il costo diretto di 60 EUR per la restituzione' ), array( $it['cost_seller'] ) ),
	array( $costs[4], array( $it['cost_seller'], 'un massimo di circa 120,50 EUR.', 'a noi o a Magazzino Rossi, Via Resi 2, Bologna, senza' ), array( $it['cost_customer'] ) ),
	array( $costs[5], array( 'Prodotti che si possono spedire per posta:', $it['cost_customer'] ), array( 'Il costo diretto', 'per loro natura' ) ),
) as $n => $c ) {
	$out = $html( $c[0] );
	foreach ( $c[1] as $part ) {
		wpog_ok( $has( $out, $part ), "cost $n says: $part" );
	}
	foreach ( $c[2] as $part ) {
		wpog_ok( ! $has( $out, $part ), "cost $n does not say: $part" );
	}
}
wpog_ok( $has( $html( array() ), 'consegnarli a noi, senza' ), 'without another address the goods come to the trader' );
wpog_ok( $has( $html( array( 'returns_address' => 'Via Roma 12, 40121 Bologna (BO), Italia' ) ), 'consegnarli a noi, senza' ), 'the own address is not another one' );
foreach ( array( '€ 60' => '60 EUR', '60 euro' => '60 EUR', '1.200,00' => '1.200,00 EUR', '200 zł' => '200 zł', 'da 30 a 80 euro' => 'da 30 a 80 euro' ) as $typed => $shown ) {
	wpog_ok( $has( $html( array( 'bulky_goods' => 'amount', 'bulky_amount' => $typed ) ), "Il costo diretto di $shown per" ), "amount $typed" );
}
wpog_ok( $has( $html( array( 'bulky_goods' => 'amount', 'bulky_amount' => '60' ), 'it_IT', array( 'currency' => 'PLN' ) ), 'di 60 PLN per' ), 'a bare number has the currency of the shop' );

// Trader, escaping, preview.
wpog_ok( $has( $html( array() ), 'informarci (Prova & Figli S.r.l., Via Roma 12, 40121 Bologna (BO), Italia, +39 051 0000000, info@example.test) della' ), 'the trader is named in full' );
wpog_ok( $has( $html( array( 'phone' => '', 'address' => '' ) ), 'informarci (Prova & Figli S.r.l., info@example.test) della' ), 'what is missing leaves no gap' );
$bad = $html( array( 'company' => '<script>x</script>{url}', 'phone' => '<b>1', 'returns_address' => '<img src=x>{address}', 'bulky_goods' => 'amount', 'bulky_amount' => '"><i>5' ) );
wpog_ok( ! preg_match( '/<(script|b|img|i)\b/', $bad ) && false !== strpos( $bad, '&lt;script&gt;x&lt;/script&gt;{url}, ' ), 'facts are escaped and never read as a pattern' );
wpog_ok( false !== strpos( $html( array() ), 'data-wpog-page="withdrawal" href="https://shop.example/recesso/?a=1&#038;b=2"' ), 'the address of the function can be kept up to date' );
WPOG_Facts::$mark = true;
$marked           = $html( array( 'returns_address' => 'Via Resi 2' ) );
WPOG_Facts::$mark = false;
wpog_ok( false !== strpos( WPOG_Facts::spans( $marked ), '<span data-fact="company">Prova' ), 'the owner finds the facts in the preview' );
wpog_eq( $text( $html( array( 'returns_address' => 'Via Resi 2' ) ) ), $text( WPOG_Facts::spans( $marked ) ), 'marks do not change the text' );

// Languages.
wpog_ok( $has( $html( array( 'country' => 'IT' ) ), 'questa funzione online' ) && $has( $html( array( 'country' => 'DE' ) ), 'questa funzionalità online' ), 'Italy has the text of the Codice del consumo' );
wpog_ok( $has( $html( array(), 'sv_SE' ), $law['en']['right_text'] ), 'an unknown language falls back to English' );
wpog_ok( $has( $html( array(), 'de_AT' ), $law['de']['right_text'] ), 'a regional variant has its language' );

// Without the online function, and where nothing is printed.
$page = '';
wpog_ok( ! $has( $html( array() ), 'online' ), 'no function, no sentence about it' );
wpog_eq( '', $html( array( 'sells_to' => 'business' ) ), 'nothing for businesses' );
wpog_eq( '', $html( array( 'country' => 'GB', 'ships_to' => array( 'GB', 'IT' ) ) ), 'nothing for an owner in the UK' );
wpog_eq( '', $html( array(), 'it_IT', array( 'shop' => false ) ), 'nothing without a shop' );
wpog_eq( '', $html( array( 'country' => 'CH', 'ships_to' => array( 'CH' ) ) ), 'nothing where the directive does not apply' );
wpog_ok( '' !== $html( array( 'country' => 'CH', 'ships_to' => array( 'CH', 'DE' ) ) ), 'a seller from outside with customers in the EU has it' );
wpog_ok( '' !== $html( array( 'sells_to' => 'both' ) ), 'consumers among the customers are enough' );

wpog_done();
