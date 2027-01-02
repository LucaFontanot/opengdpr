#!/bin/bash
# Fills the test site with an Italian shop: products, payment methods, legal
# pages and both kinds of checkout. Safe to run repeatedly. Run after setup.sh.
set -euo pipefail
cd "$(dirname "$0")"
wp() { docker compose exec -T cli wp "$@"; }

wp plugin activate woocommerce liberonda-privacy >/dev/null
wp rewrite structure '/%postname%/' >/dev/null

# Italian interface.
wp language core install it_IT >/dev/null || true
wp site switch-language it_IT >/dev/null || true
wp language plugin install woocommerce it_IT >/dev/null || true
wp option update timezone_string Europe/Rome >/dev/null

docker compose exec -T cli wp eval-file - <<'PHP'
<?php
$page = function ( $slug, $title, $content ) {
	$p = get_page_by_path( $slug );
	if ( $p && 'publish' === $p->post_status ) {
		return $p->ID;
	}
	return wp_insert_post( array( 'ID' => $p ? $p->ID : 0, 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug, 'post_title' => $title, 'post_content' => $content ) );
};

$options = array(
	'woocommerce_store_address'        => 'Via Roma 1',
	'woocommerce_store_city'           => 'Trieste',
	'woocommerce_store_postcode'       => '34121',
	'woocommerce_default_country'      => 'IT:TS',
	'woocommerce_currency'             => 'EUR',
	'woocommerce_currency_pos'         => 'right_space',
	'woocommerce_price_decimal_sep'    => ',',
	'woocommerce_price_thousand_sep'   => '.',
	'woocommerce_coming_soon'          => 'no',
	'woocommerce_enable_guest_checkout' => 'yes',
	'woocommerce_enable_signup_and_login_from_checkout' => 'yes',
	'woocommerce_enable_checkout_login_reminder' => 'yes',
	'woocommerce_enable_myaccount_registration' => 'yes',
	'woocommerce_registration_generate_username' => 'yes',
	'woocommerce_registration_generate_password' => 'no',
	'woocommerce_onboarding_profile'   => array( 'skipped' => true ),
	'woocommerce_task_list_hidden'     => 'yes',
	'woocommerce_cod_settings'         => array( 'enabled' => 'yes', 'title' => 'Pagamento alla consegna', 'description' => 'Paghi in contanti al corriere.', 'enable_for_virtual' => 'yes' ),
	'woocommerce_bacs_settings'        => array( 'enabled' => 'yes', 'title' => 'Bonifico bancario', 'description' => 'Ti inviamo le coordinate per email.' ),
);
foreach ( $options as $name => $value ) {
	update_option( $name, $value );
}

WC_Install::create_pages();
$block   = (int) get_option( 'woocommerce_checkout_page_id' );
$classic = $page( 'cassa-classica', 'Cassa classica', '<!-- wp:shortcode -->[woocommerce_checkout]<!-- /wp:shortcode -->' );
$privacy = $page( 'informativa-privacy', 'Informativa privacy', '<!-- wp:paragraph --><p>Testo di prova dell’informativa privacy.</p><!-- /wp:paragraph -->' );
$terms   = $page( 'condizioni-di-vendita', 'Condizioni di vendita', '<!-- wp:paragraph --><p>Testo di prova delle condizioni di vendita.</p><!-- /wp:paragraph -->' );
update_option( 'wp_page_for_privacy_policy', $privacy );
update_option( 'woocommerce_terms_page_id', $terms );

$general = Liberonda_Privacy_Settings::get( 'general' );
Liberonda_Privacy_Settings::update( 'general', array_filter( array(
	'privacy_page_id' => $general['privacy_page_id'] ? 0 : $privacy,
	'terms_page_id'   => $general['terms_page_id'] ? 0 : $terms,
) ) );
if ( ! Liberonda_Privacy_Settings::get( 'profile', 'company' ) ) {
	Liberonda_Privacy_Settings::update( 'profile', array(
		'company'         => 'Bottega Demo S.r.l.',
		'address'         => 'Via Roma 1',
		'postcode'        => '34121',
		'city'            => 'Trieste',
		'province'        => 'TS',
		'vat'             => 'IT01234567890',
		'email'           => 'privacy@bottega.example.test',
		'pec'             => 'bottega@pec.example.test',
		'phone'           => '+39 040 123456',
		'hosting_name'    => 'Aruba S.p.A.',
		'hosting_country' => 'IT',
	) );
}

$cat = function ( $slug, $name ) {
	$t = get_term_by( 'slug', $slug, 'product_cat' );
	return $t ? $t->term_id : wp_insert_term( $name, 'product_cat', array( 'slug' => $slug ) )['term_id'];
};
$home    = $cat( 'casa', 'Casa' );
$digital = $cat( 'digitali', 'Contenuti digitali' );
$rows    = array(
	array( 'tazza', 'Tazza in ceramica', '14.90', $home, false, false ),
	array( 'grembiule', 'Grembiule di lino', '32.00', $home, false, false ),
	array( 'ricettario', 'Ricettario in PDF', '9.90', $digital, true, true ),
	array( 'consulenza', 'Consulenza online', '60.00', $digital, true, false ),
);
foreach ( $rows as $r ) {
	if ( wc_get_product_id_by_sku( 'demo-' . $r[0] ) ) {
		continue;
	}
	$p = new WC_Product_Simple();
	$p->set_sku( 'demo-' . $r[0] );
	$p->set_slug( $r[0] );
	$p->set_name( $r[1] );
	$p->set_regular_price( $r[2] );
	$p->set_category_ids( array( $r[3] ) );
	$p->set_virtual( $r[4] );
	$p->set_downloadable( $r[5] );
	$p->save();
}

if ( ! WC_Shipping_Zones::get_zones() ) {
	$zone = new WC_Shipping_Zone();
	$zone->set_zone_name( 'Europa' );
	$zone->add_location( 'IT', 'country' );
	$zone->add_location( 'FR', 'country' );
	$zone->save();
	$zone->add_shipping_method( 'free_shipping' );
}

if ( ! get_user_by( 'login', 'cliente' ) ) {
	wc_create_new_customer( 'cliente@example.test', 'cliente', 'cliente' );
}

if ( ! Liberonda_Privacy_Consents::all() && class_exists( 'Liberonda_Privacy_Presets' ) ) {
	Liberonda_Privacy_Consents::save_all( array_map( array( 'Liberonda_Privacy_Presets', 'get' ), array( 'terms_shop', 'digital_content_waiver', 'privacy_shop', 'marketing_shop', 'privacy_register' ) ) );
}
echo "Block checkout: page $block, classic checkout: page $classic\n";
PHP
wp rewrite flush >/dev/null

# Form and newsletter plugins: one page each, named prova-<plugin>.
# Not in the context of the admin area: WooCommerce would open its welcome page there and end the command.
wp plugin activate --context=cli contact-form-7 wpforms-lite ninja-forms fluentform forminator formidable everest-forms arforms-form-builder sureforms jetpack ultimate-member mailchimp-for-wp mailpoet newsletter fluent-crm elementor wp-consent-api >/dev/null || true
docker compose exec -T cli wp eval-file - <<'PHP'
<?php
global $wpdb;
// Pages that already exist are left alone, so their forms are too.
$page = function ( $slug, $content ) {
	$p = get_page_by_path( 'prova-' . $slug );
	if ( ! $p ) {
		wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'prova-' . $slug, 'post_title' => 'Prova ' . $slug, 'post_content' => is_callable( $content ) ? $content() : $content ) );
	}
};
$code = function ( $shortcode ) {
	return '<!-- wp:shortcode -->' . $shortcode . '<!-- /wp:shortcode -->';
};
$first = function ( $type, $meta = array() ) {
	$ids = get_posts( array_merge( array( 'post_type' => $type, 'numberposts' => 1, 'order' => 'ASC', 'fields' => 'ids' ), $meta ) );
	return $ids ? $ids[0] : 0;
};

update_option( 'users_can_register', 1 );
Jetpack_Options::update_option( 'active_modules', array_values( array_unique( array_merge( (array) Jetpack_Options::get_option( 'active_modules', array() ), array( 'contact-form', 'blocks' ) ) ) ) );

$page( 'cf7', function () use ( $code ) {
	$form = WPCF7_ContactForm::get_template( array( 'title' => 'Contatti' ) );
	$form->set_properties( array(
		'form'                => "<label>Nome [text* your-name]</label>\n\n<label>Email [email* your-email]</label>\n\n[submit \"Invia\"]",
		// The test site has no mail server.
		'additional_settings' => 'skip_mail: on',
	) );
	$one = $form->save();
	$tag = WPCF7_ContactForm::get_template( array( 'title' => 'Contatti con posizione scelta' ) );
	$tag->set_properties( array(
		'form'                => "[liberonda_privacy_consents]\n\n<label>Email [email* your-email]</label>\n\n[submit \"Invia\"]",
		'additional_settings' => 'skip_mail: on',
	) );
	$two = $tag->save();
	return $code( "[contact-form-7 id=\"$one\"]" ) . $code( "[contact-form-7 id=\"$two\"]" );
} );

$page( 'wpforms', function () use ( $code ) {
	$id   = wp_insert_post( array( 'post_type' => 'wpforms', 'post_status' => 'publish', 'post_title' => 'Contatti' ) );
	$data = array(
		'id'       => (string) $id,
		'field_id' => 3,
		'fields'   => array(
			1 => array( 'id' => '1', 'type' => 'text', 'label' => 'Nome', 'required' => '1', 'size' => 'medium' ),
			2 => array( 'id' => '2', 'type' => 'email', 'label' => 'Email', 'required' => '1', 'size' => 'medium' ),
		),
		'settings' => array( 'form_title' => 'Contatti', 'submit_text' => 'Invia', 'submit_text_processing' => 'Invio...', 'ajax_submit' => '1', 'notification_enable' => '0', 'notifications' => array(), 'confirmations' => array( 1 => array( 'type' => 'message', 'message' => 'Grazie, messaggio inviato.' ) ) ),
		'meta'     => array( 'template' => 'blank' ),
	);
	wp_update_post( array( 'ID' => $id, 'post_content' => wp_slash( wp_json_encode( $data ) ) ) );
	$data['id'] = (string) wp_insert_post( array( 'post_type' => 'wpforms', 'post_status' => 'publish', 'post_title' => 'Contatti senza AJAX' ) );
	unset( $data['settings']['ajax_submit'] );
	$data['settings']['form_title'] = 'Contatti senza AJAX';
	wp_update_post( array( 'ID' => $data['id'], 'post_content' => wp_slash( wp_json_encode( $data ) ) ) );
	return $code( "[wpforms id=\"$id\"]" ) . $code( "[wpforms id=\"{$data['id']}\"]" );
} );

$page( 'ninja', $code( '[ninja_form id=1]' ) );
$page( 'fluent', $code( '[fluentform id="1"]' ) );
$page( 'formidable', $code( '[formidable id=1]' ) );
$page( 'everest', function () use ( $code, $first ) {
	return $code( '[everest_form id="' . $first( 'everest_form' ) . '"]' );
} );
$page( 'ultimate-member', function () use ( $code, $first ) {
	// It makes its forms only for an administrator.
	wp_set_current_user( 1 );
	UM()->setup()->install_default_forms();
	return $code( '[ultimatemember form_id="' . $first( 'um_form', array( 'meta_key' => '_um_mode', 'meta_value' => 'register' ) ) . '"]' );
} );

$page( 'forminator', function () use ( $code ) {
	$row  = function ( $n, $field ) {
		return array( 'wrapper_id' => "wrapper-$n", 'fields' => array( array_merge( array( 'cols' => '12' ), $field ) ) );
	};
	$name = $row( 1, array( 'element_id' => 'name-1', 'type' => 'name', 'field_label' => 'Nome', 'required' => 'true' ) );
	$mail = $row( 2, array( 'element_id' => 'email-1', 'type' => 'email', 'field_label' => 'Email', 'required' => 'true' ) );
	$set  = array( 'form-type' => 'default', 'submission-behaviour' => 'behaviour-thankyou', 'thankyou-message' => 'Grazie, messaggio inviato.', 'submitData' => array( 'custom-submit-text' => 'Invia' ), 'enable-ajax' => 'true', 'validation-inline' => true, 'form-style' => 'default' );
	$one  = Forminator_API::add_form( 'Contatti', array( $name, $mail ), $set );
	$two  = Forminator_API::add_form( 'Contatti in due pagine', array( $name, $row( 3, array( 'element_id' => 'page-break-1', 'type' => 'page-break' ) ), $mail ), $set );
	return $code( "[forminator_form id=\"$one\"]" ) . $code( "[forminator_form id=\"$two\"]" );
} );

$page( 'sureforms', function () use ( $code ) {
	$id = wp_insert_post( array( 'post_type' => 'sureforms_form', 'post_status' => 'publish', 'post_title' => 'Contatti', 'post_content' => '<!-- wp:srfm/input {"block_id":"a1b2c3d4","required":true,"label":"Nome","slug":"nome"} /--><!-- wp:srfm/email {"block_id":"b2c3d4e5","required":true,"label":"Email","slug":"email"} /-->' ) );
	return $code( "[sureforms id=\"$id\"]" );
} );

$page( 'jetpack', '<!-- wp:jetpack/contact-form {"subject":"Contatti"} --><div class="wp-block-jetpack-contact-form"><!-- wp:jetpack/field-name {"required":true} /--><!-- wp:jetpack/field-email {"required":true} /--><!-- wp:jetpack/button {"element":"button","text":"Invia","lock":{"remove":true}} /--></div><!-- /wp:jetpack/contact-form -->' );

$page( 'mc4wp', function () use ( $code ) {
	$id = wp_insert_post( array( 'post_type' => 'mc4wp-form', 'post_status' => 'publish', 'post_title' => 'Iscrizione', 'post_content' => '<p><label>Email <input type="email" name="EMAIL" required></label></p><p><input type="submit" value="Iscriviti"></p>' ) );
	return $code( "[mc4wp_form id=\"$id\"]" );
} );

$page( 'mailpoet', function () use ( $code, $wpdb ) {
	$list = $wpdb->get_var( "SELECT id FROM {$wpdb->prefix}mailpoet_segments WHERE type = 'default' ORDER BY id LIMIT 1" );
	$wpdb->insert( $wpdb->prefix . 'mailpoet_forms', array(
		'name'       => 'Iscrizione',
		'status'     => 'enabled',
		'body'       => serialize( array(
			array( 'type' => 'text', 'params' => array( 'label' => 'Email', 'required' => '1', 'label_within' => '1' ), 'id' => 'email', 'name' => 'Email', 'styles' => array() ),
			array( 'type' => 'submit', 'params' => array( 'label' => 'Iscriviti' ), 'id' => 'submit', 'name' => 'Submit', 'styles' => array() ),
		) ),
		'settings'   => serialize( array( 'segments' => array( $list ), 'on_success' => 'message', 'success_message' => 'Controlla la tua posta.', 'segments_selected_by' => 'admin', 'form_placement' => array() ) ),
		'styles'     => '',
		'created_at' => current_time( 'mysql', true ),
		'updated_at' => current_time( 'mysql', true ),
	) );
	return $code( "[mailpoet_form id=\"{$wpdb->insert_id}\"]" );
} );

$page( 'newsletter', $code( '[newsletter_form]' ) );
$page( 'modulo-html', '<!-- wp:html --><form method="post" action="/?liberonda_privacy_demo=1"><p><label>Email <input type="email" name="email" required></label></p>[liberonda_privacy_consents form="preventivo"]<p><button type="submit">Invia</button></p></form><!-- /wp:html -->' );

if ( function_exists( 'FluentCrmApi' ) && ! count( FluentCrmApi( 'lists' )->all() ) ) {
	FluentCrmApi( 'lists' )->importBulk( array( array( 'title' => 'Novità', 'slug' => 'novita' ) ) );
}
// Ask new subscribers to confirm, as a real site should.
$host = (array) get_option( 'newsletter_subscription', array() );
update_option( 'newsletter_subscription', array_merge( $host, array( 'noconfirmation' => 0 ) ) );
echo "Form pages ready\n";
PHP

# Many plugins finish their installation, or open a welcome page, the first time
# an administrator arrives. Go on until the dashboard opens by itself.
site="http://localhost:${LIBERONDA_PRIVACY_PORT:-8093}"
jar="$(mktemp)"
trap 'rm -f "$jar"' EXIT
curl -sS -o /dev/null -c "$jar" -b 'wordpress_test_cookie=WP%20Cookie%20check' -d 'log=admin&pwd=admin&testcookie=1' "$site/wp-login.php"
calm=0
for _ in $(seq 30); do
	if [ "$(curl -sS -o /dev/null -w '%{http_code}' -b "$jar" "$site/wp-admin/index.php")" = 200 ]; then calm=$((calm + 1)); else calm=0; fi
	if [ "$calm" = 3 ]; then break; fi
done
if [ "$calm" -lt 3 ]; then
	echo "The dashboard does not open" >&2
	exit 1
fi
curl -sS -o /dev/null "$site/"
echo "Site ready: $site"
