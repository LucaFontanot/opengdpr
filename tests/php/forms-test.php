<?php
/**
 * Adapters for forms and newsletters, without a browser.
 * wp eval-file wp-content/plugins/liberonda-privacy/tests/php/forms-test.php
 *
 * Mailchimp is replaced by canned answers, and Elementor Pro and Gravity Forms
 * by small stand-ins, because none of them can run on the test site.
 */

require __DIR__ . '/helpers.php';

$clean = function ( $email ) {
	global $wpdb;
	$wpdb->delete( Liberonda_Privacy_Records::table(), array( 'subject' => Liberonda_Privacy_Records::subject( $email ) ) );
	$wpdb->delete( NEWSLETTER_USERS_TABLE, array( 'email' => $email ) );
	$wpdb->delete( $wpdb->prefix . 'mailpoet_subscribers', array( 'email' => $email ) );
	$contact = FluentCrmApi( 'contacts' )->getContact( $email );
	if ( $contact ) {
		$contact->delete();
	}
};

$everywhere = array_map( function ( $k ) {
	return $k . ':*';
}, array_keys( Liberonda_Privacy_Integrations::all() ) );
$places     = array_merge( $everywhere, array( 'elementor:*', 'gravity_forms:*' ) );
$mp_list    = (string) key( Liberonda_Privacy_Integrations::get( 'mailpoet' )->lists() );
$fc_list    = (string) key( Liberonda_Privacy_Integrations::get( 'fluentcrm' )->lists() );

// Only this process sees these items.
$items = array(
	Liberonda_Privacy_Consents::sanitize( array( 'id' => 't_privacy', 'kind' => 'notice', 'purpose' => 'privacy', 'display' => 'checkbox', 'required' => true, 'locations' => $places, 'label' => array( 'it_IT' => 'Letta l’[informativa](privacy)', 'en_US' => 'Read the [policy](privacy)' ), 'error' => array( 'it_IT' => 'MANCA', 'en_US' => 'MANCA' ) ) ),
	Liberonda_Privacy_Consents::sanitize( array( 'id' => 't_news', 'kind' => 'consent', 'purpose' => 'marketing', 'locations' => $places, 'label' => array( 'it_IT' => 'Novità', 'en_US' => 'News' ), 'connect' => array(
		array( 'provider' => 'mailpoet', 'list' => $mp_list ),
		array( 'provider' => 'fluentcrm', 'list' => $fc_list ),
		array( 'provider' => 'newsletter', 'list' => 'all' ),
	) ) ),
	Liberonda_Privacy_Consents::sanitize( array( 'id' => 't_alone', 'kind' => 'consent', 'purpose' => 'custom', 'locations' => array(), 'label' => array( 'it_IT' => 'Da solo', 'en_US' => 'Alone' ) ) ),
);
add_filter( 'pre_option_liberonda_privacy_consents', function () use ( &$items ) {
	return $items;
} );
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$tick                   = function ( $ids ) {
	$_POST[ Liberonda_Privacy_Consent_Renderer::FIELD ] = array();
	foreach ( $ids as $id ) {
		$_POST[ Liberonda_Privacy_Consent_Renderer::FIELD ][ $id ] = Liberonda_Privacy_Consents::token( Liberonda_Privacy_Consents::get( $id ) );
	}
};
$actions                = function ( $email ) {
	$out = array();
	foreach ( array_reverse( Liberonda_Privacy_Records::for_subject( $email ) ) as $r ) {
		$out[ $r['item'] ][] = $r['action'];
	}
	return $out;
};

/* ---------- Shared helpers ---------- */

class Liberonda_Privacy_Adapter_Probe extends Liberonda_Privacy_Comments {
	public static function insert( $html, $wrapper = '' ) {
		return self::before_submit( $html, '[X]', $wrapper );
	}
	public static function mail( $data ) {
		return self::email_in( $data );
	}
}
liberonda_privacy_eq( '<p>a</p>[X]<p><input type="submit"></p>', Liberonda_Privacy_Adapter_Probe::insert( '<p>a</p><p><input type="submit"></p>' ), 'before the paragraph of the button' );
liberonda_privacy_eq( '<p>Mail <input name="m"></p>[X]<p><button type="submit">Go</button></p>', Liberonda_Privacy_Adapter_Probe::insert( '<p>Mail <input name="m"><button type="submit">Go</button></p>' ), 'a shared paragraph is split' );
liberonda_privacy_eq( '<form>a[X]</form>', Liberonda_Privacy_Adapter_Probe::insert( '<form>a</form>' ), 'no button: end of the form' );
liberonda_privacy_eq( '<i class="r"><b type="submit"></b></i>[X]<i class="r"><button type="submit"></button></i>', Liberonda_Privacy_Adapter_Probe::insert( '<i class="r"><b type="submit"></b></i><i class="r"><button type="submit"></button></i>', '/<i class="r"/' ), 'before the last wrapper' );
liberonda_privacy_eq( 'b@example.com', Liberonda_Privacy_Adapter_Probe::mail( array( 'friend' => 'a@example.com', 'your-email' => ' b@example.com ', 'other-email' => 'c@example.com' ) ), 'a field called e-mail wins' );
liberonda_privacy_eq( 'a@example.com', Liberonda_Privacy_Adapter_Probe::mail( array( 1 => array( 'value' => 'a@example.com' ) ) ), 'any address otherwise' );
liberonda_privacy_eq( '', Liberonda_Privacy_Adapter_Probe::mail( array( 'email' => 'no' ) ), 'nothing usable' );

/* ---------- Contact Form 7 tags ---------- */

if ( defined( 'WPCF7_VERSION' ) ) {
	$make   = function ( $template ) {
		$form = WPCF7_ContactForm::get_template( array( 'title' => 'T' ) );
		$form->set_properties( array( 'form' => $template ) );
		$form->save();
		return $form;
	};
	$render = function ( $form ) {
		return do_shortcode( '[contact-form-7 id="' . $form->id() . '"]' );
	};
	$form = $make( "[email* e]\n[liberonda_privacy_consent t_alone]\n[submit \"Go\"]" );
	$html = $render( $form );
	liberonda_privacy_eq( 1, substr_count( $html, 'data-lbp-item="t_alone"' ), 'one item placed by its own tag' );
	liberonda_privacy_eq( 1, substr_count( $html, 'data-lbp-item="t_privacy"' ), 'the others are still added' );
	liberonda_privacy_eq( array( 't_privacy', 't_news', 't_alone' ), wp_list_pluck( Liberonda_Privacy_Consents::for_location( 'cf7', $form->id() ), 'id' ), 'the tagged item belongs to the form' );
	$form->delete();
}

/* ---------- Lists: subscribe, leave in the host, leave with us ---------- */

$state = function ( $email ) use ( $mp_list, $fc_list ) {
	$mp   = \MailPoet\API\API::MP( 'v1' )->getSubscriber( $email );
	$subs = array_column( $mp['subscriptions'], 'status', 'segment_id' );
	$fc   = FluentCrmApi( 'contacts' )->getContact( $email );
	$nl   = Newsletter::instance()->get_user( $email );
	return array( $mp['status'], isset( $subs[ $mp_list ] ) ? $subs[ $mp_list ] : '', in_array( (int) $fc_list, array_map( 'intval', $fc->lists()->get()->pluck( 'id' )->toArray() ), true ), $nl->status );
};
$give  = function ( $email ) use ( $tick ) {
	$tick( array( 't_privacy', 't_news' ) );
	Liberonda_Privacy_Consent_Renderer::record( 'custom', 'x', array( 'email' => $email, 'page_url' => home_url( '/' ) ) );
};

$one = 'one.' . time() . '@example.com';
$give( $one );
liberonda_privacy_eq( array( 'unconfirmed', 'subscribed', true, 'S' ), $state( $one ), 'added everywhere, waiting for confirmation' );
Liberonda_Privacy_Records::withdraw( Liberonda_Privacy_Consents::get( 't_news' ), array( 'email' => $one, 'source' => 'test' ) );
liberonda_privacy_eq( array( 'unconfirmed', 'unsubscribed', false, 'U' ), $state( $one ), 'a withdrawal reaches every list' );
liberonda_privacy_eq( array( 'given', 'withdrawn' ), $actions( $one )['t_news'], 'and is stored once' );

$two = 'two.' . time() . '@example.com';
$give( $two );
TNP::unsubscribe( array( 'email' => $two ) );
liberonda_privacy_eq( array( 'given', 'withdrawn' ), $actions( $two )['t_news'], 'leaving Newsletter is a withdrawal' );
liberonda_privacy_eq( 'unsubscribed', $state( $two )[1], 'which is passed on to the other lists' );

$three = 'three.' . time() . '@example.com';
$give( $three );
FluentCrmApi( 'contacts' )->getContact( $three )->updateStatus( 'unsubscribed' );
liberonda_privacy_eq( array( 'given', 'withdrawn' ), $actions( $three )['t_news'], 'leaving FluentCRM is a withdrawal' );

$four = 'four.' . time() . '@example.com';
$give( $four );
$person = \MailPoet\API\API::MP( 'v1' )->getSubscriber( $four );
\MailPoet\API\API::MP( 'v1' )->updateSubscriber( $person['id'], array( 'status' => 'subscribed' ) );
\MailPoet\API\API::MP( 'v1' )->unsubscribeFromList( $person['id'], (int) $mp_list );
liberonda_privacy_eq( array( 'given', 'withdrawn' ), $actions( $four )['t_news'], 'leaving the MailPoet list is a withdrawal' );
liberonda_privacy_eq( array( 'given' ), $actions( $four )['t_privacy'], 'other items are not touched' );

/* ---------- An address typed by a stranger ---------- */

// The site has no domain, and the plugin takes its sender from it.
add_filter( 'wp_mail_from', function ( $from ) {
	return strpos( $from, '@localhost' ) ? 'test@example.test' : $from;
}, 99 );
$mails = function ( $email ) {
	$r = json_decode( wp_remote_retrieve_body( wp_remote_get( 'http://mail:8025/api/v1/search?query=' . rawurlencode( 'to:"' . $email . '"' ) ) ), true );
	return is_array( $r ) ? (int) $r['messages_count'] : -1;
};
$on    = function ( $email ) use ( $state ) {
	$s = $state( $email );
	return array( 'subscribed' === $s[1], $s[2], $s[3] );
};
// Subscribed and confirmed in all three plugins, but no longer on the list.
$left  = function ( $email ) use ( $mp_list, $fc_list ) {
	global $wpdb;
	$api = \MailPoet\API\API::MP( 'v1' );
	$p   = $api->addSubscriber( array( 'email' => $email ), array(), array( 'send_confirmation_email' => false ) );
	// The interface of the host does not change the state.
	$wpdb->update( $wpdb->prefix . 'mailpoet_subscribers', array( 'status' => 'subscribed' ), array( 'email' => $email ) );
	\MailPoet\DI\ContainerWrapper::getInstance()->get( \MailPoetVendor\Doctrine\ORM\EntityManager::class )->clear();
	$api->subscribeToList( $p['id'], (int) $mp_list, array( 'send_confirmation_email' => false ) );
	$api->unsubscribeFromList( $p['id'], (int) $mp_list );
	FluentCrmApi( 'contacts' )->createOrUpdate( array( 'email' => $email, 'status' => 'subscribed' ), true );
	$wpdb->insert( NEWSLETTER_USERS_TABLE, array( 'email' => $email, 'status' => 'U', 'token' => 'x' ) );
};

$six = 'six.' . time() . '@example.com';
$left( $six );
Liberonda_Privacy_Records::withdraw( Liberonda_Privacy_Consents::get( 't_news' ), array( 'email' => $six, 'source' => 'test' ) );
$give( $six );
liberonda_privacy_eq( array( false, false, 'U' ), $on( $six ), 'a stranger puts nobody back on a list' );
liberonda_privacy_eq( array( 'withdrawn', 'unconfirmed' ), $actions( $six )['t_news'], 'the proof says that the address was not proved' );
liberonda_privacy_eq( 'withdrawn', Liberonda_Privacy_Records::state( $six )['t_news']['action'], 'the withdrawal stays in force' );
liberonda_privacy_eq( array( 'given' ), $actions( $six )['t_privacy'], 'other boxes are recorded as before' );
$waits = $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( "SELECT unconfirmed_data FROM {$GLOBALS['wpdb']->prefix}mailpoet_subscribers WHERE email = %s", $six ) );
liberonda_privacy_eq( array( (int) $mp_list ), json_decode( (string) $waits, true )['segments_to_confirm'] ?? null, 'MailPoet keeps the list until the person confirms' );

$seven = 'seven.' . time() . '@example.com';
$left( $seven );
$give( $seven );
liberonda_privacy_eq( array( 'unconfirmed' ), $actions( $seven )['t_news'], 'the same when only the other plugins know that the person left' );
$entity = \MailPoet\DI\ContainerWrapper::getInstance()->get( \MailPoet\Subscribers\SubscribersRepository::class )->findOneBy( array( 'email' => $seven ) );
do_action( 'mailpoet_subscription_confirmed', $entity );
liberonda_privacy_eq( array( 'unconfirmed' ), $actions( $seven )['t_news'], 'confirming something else proves nothing' );
\MailPoet\API\API::MP( 'v1' )->subscribeToList( $entity->getId(), (int) $mp_list, array( 'send_confirmation_email' => false ) );
do_action( 'mailpoet_subscription_confirmed', $entity );
liberonda_privacy_eq( array( 'unconfirmed', 'given' ), $actions( $seven )['t_news'], 'the click in the e-mail is the proof' );
liberonda_privacy_ok( $on( $seven )[1], 'and counts for the other lists of the same box' );
do_action( 'mailpoet_subscription_confirmed', $entity );
liberonda_privacy_eq( array( 'unconfirmed', 'given' ), $actions( $seven )['t_news'], 'a second click adds nothing' );

// One box, five lists; then too many forms with the same address.
$api   = \MailPoet\API\API::MP( 'v1' );
$many  = array();
foreach ( range( 1, 5 ) as $n ) {
	$many[] = $api->addList( array( 'name' => "Test $n " . wp_generate_password( 6, false ) ) )['id'];
}
$news  = Liberonda_Privacy_Consents::get( 't_news' );
$wide  = 'wide.' . time() . '@example.com';
$lists = function ( $email ) use ( $api, $many ) {
	try {
		return count( array_intersect( array_column( $api->getSubscriber( $email )['subscriptions'], 'segment_id' ), $many ) );
	} catch ( \Exception $e ) {
		return 0;
	}
};
// Only in memory, like the other items of this test.
$wire  = function ( $ids ) use ( $news, &$items ) {
	$items[1] = array_merge( $news, array( 'connect' => array_map( function ( $id ) {
		return array( 'provider' => 'mailpoet', 'list' => (string) $id );
	}, $ids ) ) );
};
$wire( $many );
$give( $wide );
liberonda_privacy_eq( 5, $lists( $wide ), 'a box connected to five lists fills all five' );
$wide2 = 'wide2.' . time() . '@example.com';
foreach ( $many as $id ) {
	$wire( array( $id ) );
	$give( $wide2 );
}
liberonda_privacy_eq( 3, $lists( $wide2 ), 'but only three forms a day count for one address' );
$items[1] = $news;
foreach ( array( $wide, $wide2 ) as $e ) {
	$GLOBALS['wpdb']->delete( $GLOBALS['wpdb']->prefix . 'mailpoet_subscribers', array( 'email' => $e ) );
}
foreach ( $many as $id ) {
	$GLOBALS['wpdb']->delete( $GLOBALS['wpdb']->prefix . 'mailpoet_segments', array( 'id' => $id ) );
	$GLOBALS['wpdb']->delete( $GLOBALS['wpdb']->prefix . 'mailpoet_subscriber_segment', array( 'segment_id' => $id ) );
}

// A person who has proved the address in the privacy area.
$eight = 'eight.' . time() . '@example.com';
$left( $eight );
$member = wp_insert_user( array( 'user_login' => 't_eight_' . time(), 'user_email' => $eight, 'user_pass' => wp_generate_password() ) );
wp_set_current_user( $member );
$give( $eight );
liberonda_privacy_eq( array( 'unconfirmed' ), $actions( $eight )['t_news'], 'an account alone proves no address' );
update_user_meta( $member, Liberonda_Privacy_Account::META_EMAIL, strtolower( $eight ) );
$give( $eight );
liberonda_privacy_eq( array( 'unconfirmed', 'given' ), $actions( $eight )['t_news'], 'a proved address needs no question' );
liberonda_privacy_eq( array( true, true ), array_slice( $on( $eight ), 0, 2 ), 'and is added at once' );
wp_set_current_user( 0 );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $member );

// Without a confirmation by e-mail nobody can be asked.
$settings = \MailPoet\Settings\SettingsController::getInstance();
$confirm  = $settings->get( 'signup_confirmation' );
$nine     = 'nine.' . time() . '@example.com';
$left( $nine );
$settings->set( 'signup_confirmation.enabled', false );
$give( $nine );
$settings->set( 'signup_confirmation', $confirm );
liberonda_privacy_eq( array( false, false ), array_slice( $on( $nine ), 0, 2 ), 'where nobody can be asked, nobody is added' );
liberonda_privacy_eq( array( 'unconfirmed' ), $actions( $nine )['t_news'], 'and the register says so' );

// MailPoet notes every new account as a subscriber who has not confirmed.
$fresh = 'eleven.' . time() . '@example.com';
$user  = wp_insert_user( array( 'user_login' => 't_eleven_' . time(), 'user_email' => $fresh, 'user_pass' => wp_generate_password() ) );
$give( $fresh );
liberonda_privacy_eq( array( 'given' ), $actions( $fresh )['t_news'], 'a new account is not somebody who left' );
liberonda_privacy_eq( array( 'unconfirmed', 'S' ), array( $state( $fresh )[0], $state( $fresh )[3] ), 'but still has to confirm' );
wp_delete_user( $user );

// The Newsletter plugin keeps its lists in one row.
$nl  = Liberonda_Privacy_Integrations::get( 'newsletter' );
$ten = 'ten.' . time() . '@example.com';
$GLOBALS['wpdb']->insert( NEWSLETTER_USERS_TABLE, array( 'email' => $ten, 'status' => 'C', 'token' => 'x', 'list_1' => 0 ) );
$nl->subscribe( $ten, '1', array() );
liberonda_privacy_eq( '0', (string) Newsletter::instance()->get_user( $ten )->list_1, 'Newsletter: a subscriber is not added to a list without being asked' );
liberonda_privacy_eq( 1, $mails( $ten ), 'Newsletter: the question is sent' );
for ( $n = 0; $n < 6; $n++ ) {
	$nl->subscribe( $ten, '1', array() );
}
liberonda_privacy_eq( 3, $mails( $ten ), 'Newsletter: but not without limit' );
foreach ( array( 'C' => 'subscriber', 'U' => 'former subscriber', '' => 'new address' ) as $was => $who ) {
	$many = 'many.' . $was . time() . '@example.com';
	if ( $was ) {
		$GLOBALS['wpdb']->insert( NEWSLETTER_USERS_TABLE, array( 'email' => $many, 'status' => $was, 'token' => 'x', 'list_1' => 0 ) );
	}
	$allow = function ( $o ) {
		return array( 'allow_unsubscribed' => 1 ) + (array) $o;
	};
	add_filter( 'option_newsletter', $allow );
	add_filter( 'option_newsletter_subscription', $allow );
	for ( $n = 0; $n < 5; $n++ ) {
		foreach ( array( '1', '2', '3', '4' ) as $list ) {
			$nl->subscribe( $many, $list, array( 'submission' => "$many-$n" ) );
		}
		if ( 0 === $n && 'U' !== $was ) {
			liberonda_privacy_eq( 1, $mails( $many ), "Newsletter, $who: one form with four lists sends one message" );
		}
	}
	if ( 'U' !== $was ) {
		liberonda_privacy_eq( 3, $mails( $many ), "Newsletter, $who: three messages a day at most, whatever the lists" );
		$open = $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT id FROM ' . NEWSLETTER_USERS_TABLE . " WHERE email = %s AND status IN ('T','S') ORDER BY id DESC LIMIT 1", $many ) );
		$host = NewsletterSubscription::instance();
		$host->confirm( $host->get_user( $open ) );
		$now  = Newsletter::instance()->get_user( $many );
		liberonda_privacy_eq( array( 'C', '1', '1', '1', '1' ), array( $now->status, (string) $now->list_1, (string) $now->list_2, (string) $now->list_3, (string) $now->list_4 ), "Newsletter, $who: the click confirms every list" );
	} else {
		liberonda_privacy_ok( $mails( $many ) <= 3, "Newsletter, $who: never more than three messages" );
	}
	remove_filter( 'option_newsletter', $allow );
	remove_filter( 'option_newsletter_subscription', $allow );
	$GLOBALS['wpdb']->delete( NEWSLETTER_USERS_TABLE, array( 'email' => $many ) );
}

/* ---------- Sign-up forms ---------- */

$need = wp_list_pluck( Liberonda_Privacy_Consents::for_location( 'mailpoet', '1' ), 'required', 'id' );
liberonda_privacy_ok( $need['t_news'], 'the newsletter consent is mandatory on a sign-up form' );
$need = wp_list_pluck( Liberonda_Privacy_Consents::for_location( 'cf7', '1' ), 'required', 'id' );
liberonda_privacy_ok( ! $need['t_news'], 'and free everywhere else' );

$mail_form = new class() {
	public function getId() {
		return 1;
	}
	public function getName() {
		return 'Iscriviti';
	}
};
$five      = 'five.' . time() . '@example.com';
$mailpoet  = Liberonda_Privacy_Integrations::get( 'mailpoet' );
$refusal   = '';
$_POST     = array( 'data' => array( 'form_id' => 1, 'liberonda_privacy_consent' => array( 't_privacy' => Liberonda_Privacy_Consents::token( Liberonda_Privacy_Consents::get( 't_privacy' ) ) ) ) );
try {
	$mailpoet->validate( array( 'email' => $five ), array(), $mail_form );
} catch ( \MailPoet\Exception $e ) {
	$refusal = $e->getMessage();
}
liberonda_privacy_ok( '' !== $refusal, 'MailPoet: refused without the newsletter consent' );
$_POST['data']['liberonda_privacy_consent']['t_news'] = Liberonda_Privacy_Consents::token( Liberonda_Privacy_Consents::get( 't_news' ) );
$mailpoet->validate( array( 'email' => $five ), array(), $mail_form );
$mailpoet->save( new class( $five ) {
	private $email;
	public function __construct( $email ) {
		$this->email = $email;
	}
	public function getEmail() {
		return $this->email;
	}
}, array(), array(), $mail_form );
$mailpoet->save_unconfirmed();
liberonda_privacy_eq( array( 't_privacy' => array( 'given' ), 't_news' => array( 'given' ) ), $actions( $five ), 'MailPoet: recorded once' );

// A visitor sent to the separate CAPTCHA page posts only the answer.
$session = \MailPoet\DI\ContainerWrapper::getInstance()->get( \MailPoet\Captcha\CaptchaSession::class );
$sid     = $session->generateSessionId();
$session->setSubscriptionFormData( $sid, $_POST['data'] );
$_POST   = array( 'data' => array( 'captcha_session_id' => $sid, 'captcha' => 'x' ) );
$refusal = '';
try {
	$mailpoet->validate( array( 'email' => '' ), array(), $mail_form );
} catch ( \MailPoet\Exception $e ) {
	$refusal = $e->getMessage();
}
liberonda_privacy_eq( '', $refusal, 'MailPoet: ticks survive the CAPTCHA page' );
$session->reset( $sid );
$_POST = array();

$html = $mailpoet->fill( '<form class="mailpoet_form"><input type="hidden" name="data[form_id]" value="1"><div class="mailpoet_paragraph"><input type="submit"></div></form>' );
liberonda_privacy_ok( strpos( $html, 'name="data[liberonda_privacy_consent][_seen][]"' ) && ! strpos( $html, 'name="liberonda_privacy_consent' ), 'MailPoet: every field of ours is among its data' );

$html = Liberonda_Privacy_Integrations::get( 'newsletter' )->fill( '<form action="/?na=s"><div class="tnp-field tnp-field-button"><input type="submit"></div></form>' );
liberonda_privacy_ok( (bool) strpos( $html, 'name="liberonda_privacy_consent[_seen]"' ), 'Newsletter: no list inside a list, its anti-spam page cannot repeat it' );

/* ---------- Mailchimp, with canned answers ---------- */

if ( defined( 'MC4WP_VERSION' ) ) {
	$calls = array();
	$gone  = 'gone.' . time() . '@example.com';
	$mc_mail = 'm.' . time() . '@example.com';
	add_filter( 'pre_option_mc4wp', function () {
		return array( 'api_key' => 'test-us1' );
	} );
	add_filter( 'pre_transient_mc4wp_mailchimp_lists', function () {
		return array( (object) array( 'id' => 'aud1', 'name' => 'Clienti', 'web_id' => 1, 'stats' => (object) array( 'member_count' => 0 ), 'marketing_permissions' => false ) );
	} );
	add_filter( 'pre_http_request', function ( $pre, $args, $url ) use ( &$calls, $gone ) {
		if ( false === strpos( $url, 'api.mailchimp.com' ) ) {
			return $pre;
		}
		$body    = isset( $args['body'] ) ? json_decode( $args['body'], true ) : null;
		$calls[] = array( $args['method'], $url, $body );
		$member  = 'GET' === $args['method'] && strpos( $url, md5( $gone ) );
		$found   = $member || 'GET' !== $args['method'];
		if ( $member ) {
			return array( 'headers' => array(), 'cookies' => array(), 'response' => array( 'code' => 200, 'message' => '' ), 'body' => '{"id":"m1","status":"unsubscribed"}' );
		}
		return array( 'headers' => array(), 'cookies' => array(), 'response' => array( 'code' => $found ? 200 : 404, 'message' => '' ), 'body' => $found ? '{"id":"m1","status":"pending"}' : '{"title":"Resource Not Found","status":404,"detail":""}' );
	}, 10, 3 );

	$mc = Liberonda_Privacy_Integrations::get( 'mc4wp' );
	liberonda_privacy_eq( array( 'aud1' => 'Clienti' ), $mc->lists(), 'audiences' );
	liberonda_privacy_ok( $mc->subscribe( $mc_mail, 'aud1' ), 'added to the audience' );
	$last = end( $calls );
	liberonda_privacy_eq( array( 'pending', $mc_mail ), array( $last[2]['status'], $last[2]['email_address'] ), 'with confirmation by e-mail' );
	liberonda_privacy_ok( $mc->unsubscribe( $mc_mail, 'aud1' ), 'taken off the audience' );
	liberonda_privacy_eq( 'unsubscribed', end( $calls )[2]['status'], 'the member is unsubscribed, not deleted' );

	$count = count( $calls );
	for ( $n = 0; $n < 6; $n++ ) {
		$mc->subscribe( $gone, 'aud1' );
	}
	$asked = count( array_filter( array_slice( $calls, $count ), function ( $c ) {
		return 'GET' !== $c[0] && 'pending' === $c[2]['status'];
	} ) );
	liberonda_privacy_ok( $asked > 0 && $asked <= 3, "Mailchimp is not asked for a confirmation without limit ($asked)" );

	add_filter( 'mc4wp_form_settings', function ( $settings ) {
		return array_merge( $settings, array( 'lists' => array( 'aud1' ), 'double_optin' => 0 ) );
	} );
	$ids  = get_posts( array( 'post_type' => 'mc4wp-form', 'numberposts' => 1, 'fields' => 'ids' ) );
	$html = $ids ? do_shortcode( '[mc4wp_form id="' . $ids[0] . '"]' ) : '';
	liberonda_privacy_ok( strpos( $html, 'data-lbp-item="t_privacy"' ) && strpos( $html, 'data-lbp-item="t_privacy"' ) < strpos( $html, 'type="submit"' ), 'boxes before the button of the Mailchimp form' );
	$send = function ( $ids_ticked, $email ) use ( $ids, $tick ) {
		$_POST = array( '_mc4wp_form_id' => $ids[0], '_mc4wp_timestamp' => time() - 30, '_mc4wp_honeypot' => '', '_mc4wp_form_element_id' => 'mc4wp-form-1', 'EMAIL' => $email );
		$tick( $ids_ticked );
		$_SERVER['REQUEST_METHOD']  = 'POST';
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (X11; Linux x86_64) Firefox/140.0';
		( new MC4WP_Form_Listener() )->action_init();
		return mc4wp_get_form( $ids[0] );
	};
	$mail  = 'mc.' . time() . '@example.com';
	$count = count( $calls );
	$form  = $send( array( 't_news' ), $mail );
	liberonda_privacy_eq( array( 'liberonda_privacy_consent' ), array_values( $form->errors ), 'refused without the mandatory tick' );
	liberonda_privacy_eq( $count, count( $calls ), 'nothing was sent to Mailchimp' );
	liberonda_privacy_ok( false !== strpos( do_shortcode( '[mc4wp_form id="' . $ids[0] . '"]' ), 'MANCA' ), 'the reason is shown' );
	$form->errors = array();
	$form         = $send( array( 't_privacy', 't_news' ), $mail );
	liberonda_privacy_eq( array(), $form->errors, 'accepted with both ticks' );
	liberonda_privacy_eq( array( 't_privacy' => array( 'given' ), 't_news' => array( 'given' ) ), $actions( $mail ), 'and recorded' );
	liberonda_privacy_ok( false === stripos( wp_json_encode( end( $calls ) ), 'liberonda_privacy_consent' ), 'our field is not sent to Mailchimp' );
	$clean( $mail );
	$form = $send( array( 't_privacy', 't_news' ), $gone );
	liberonda_privacy_eq( 'pending', end( $calls )[2]['status'], 'its form asks a person who left to confirm, whatever its settings' );
	liberonda_privacy_eq( array( 'unconfirmed' ), $actions( $gone )['t_news'], 'and the proof says so' );
	$clean( $gone );
}

/* ---------- Elementor Pro and Gravity Forms, with stand-ins ---------- */

$_POST = array();
$ele   = new Liberonda_Privacy_Elementor_Forms();
$html  = $ele->inject(
	'<form><div class="elementor-field-group elementor-field-type-email"><input type="email"></div><div class="elementor-field-group elementor-column elementor-field-type-submit"><button type="submit">Go</button></div></form>',
	new class() {
		public function get_name() {
			return 'form';
		}
		public function get_id() {
			return 'ab12';
		}
	}
);
liberonda_privacy_ok( strpos( $html, 'form-field-liberonda_privacy_t_privacy' ) && strpos( $html, 't_news' ) < strpos( $html, 'elementor-field-type-submit' ), 'Elementor: boxes before the button group' );
$record  = new class() {
	public function get_form_settings( $k ) {
		return 'id' === $k ? 'ab12' : 'Contatti';
	}
	public function get( $k ) {
		return array( 'f1' => array( 'type' => 'email', 'value' => 'ele@example.com' ) );
	}
};
$handler = new class() {
	public $errors = array();
	public function add_error( $id, $m ) {
		$this->errors[ $id ] = $m;
	}
};
$ele->validate( $record, $handler );
liberonda_privacy_eq( array( 'liberonda_privacy_t_privacy' => 'MANCA' ), $handler->errors, 'Elementor: refused at the box' );
$tick( array( 't_privacy' ) );
$ele->save( $record );
liberonda_privacy_eq( array( 't_privacy' => array( 'given' ), 't_news' => array( 'refused' ) ), $actions( 'ele@example.com' ), 'Elementor: recorded' );
$clean( 'ele@example.com' );

$_POST = array( 'gform_target_page_number_7' => '2', 'gform_source_page_number_7' => '1' );
$gf    = new Liberonda_Privacy_Gravity_Forms();
$in    = array( 'is_valid' => true, 'form' => array( 'id' => 7, 'fields' => array( (object) array( 'pageNumber' => 2 ) ) ) );
liberonda_privacy_eq( $in, $gf->validate( $in ), 'Gravity Forms: the next page needs no tick' );
$_POST = array( 'gform_target_page_number_7' => '9', 'gform_source_page_number_7' => '1' );
liberonda_privacy_ok( ! $gf->validate( $in )['is_valid'], 'Gravity Forms: a page that does not exist is the end of the form' );
$_POST = array( 'gform_target_page_number_7' => '0', 'gform_source_page_number_7' => '2' );
$out   = $gf->validate( $in );
liberonda_privacy_eq( array( false, 2 ), array( $out['is_valid'], $out['failed_validation_page'] ), 'Gravity Forms: refused on the last page' );
liberonda_privacy_ok( false === strpos( strstr( $gf->inject( '<input type="submit">', array( 'id' => 7 ) ), 'lbp-consent__error' ), 'hidden>MANCA' ), 'Gravity Forms: message shown when the form comes back' );
$clean( 'gf@example.com' );
$tick( array( 't_privacy', 't_news' ) );
$gf->save( array( 'id' => 5, '3' => 'gf@example.com', 'source_url' => home_url( '/x/' ) ), array( 'id' => 7, 'title' => 'G', 'fields' => array( (object) array( 'type' => 'email', 'id' => 3 ) ) ) );
liberonda_privacy_eq( array( 't_privacy' => array( 'given' ), 't_news' => array( 'given' ) ), $actions( 'gf@example.com' ), 'Gravity Forms: recorded' );
$clean( 'gf@example.com' );

/* ---------- ARForms ---------- */

if ( defined( 'ARFLITE_FORMPATH' ) ) {
	global $wpdb;
	// A form of its own, removed at the end.
	$wpdb->insert( $wpdb->prefix . 'arf_forms', array( 'form_key' => 'lbptest', 'name' => 'Prova &amp; altro', 'is_template' => 0, 'status' => 'published', 'arf_is_lite_form' => 1 ) );
	$id = (int) $wpdb->insert_id;
	$wpdb->insert( $wpdb->prefix . 'arf_fields', array( 'field_key' => 'lbpt1', 'name' => 'Friend', 'type' => 'text', 'form_id' => $id ) );
	$friend = (int) $wpdb->insert_id;
	$wpdb->insert( $wpdb->prefix . 'arf_fields', array( 'field_key' => 'lbpt2', 'name' => 'Email', 'type' => 'email', 'form_id' => $id ) );
	$field = (int) $wpdb->insert_id;

	$arf = Liberonda_Privacy_Integrations::get( 'arforms' );
	liberonda_privacy_eq( 'Prova & altro', $arf->forms()[ $id ], 'ARForms: the form is listed' );
	// The paid plugin has the same hooks under a shorter name.
	foreach ( array( 'arflite', 'arf' ) as $prefix ) {
		$_POST = array();
		$form  = '<div id="page_0">fields</div><div class="arfsubmitbutton x"><button class="arf_submit_btn">';
		$html  = apply_filters( $prefix . '_additional_form_content_outside', $form, (object) array( 'id' => $id ), 'u1' );
		liberonda_privacy_ok( strpos( $html, 'fields<' ) < strpos( $html, 't_privacy' ) && strpos( $html, 't_news' ) < strpos( $html, '</div><div class="arfsubmitbutton' ), "$prefix: boxes at the end of the last page" );
		liberonda_privacy_ok( strpos( $html, 'id="arf_field_liberonda_privacy_t_privacy_u1_container"' ), "$prefix: each row has the id the script of the host needs" );
	}

	$at = 30;
	foreach ( array( 'arflite', 'arf' ) as $prefix ) {
		$mail = $prefix . '.arf@example.com';
		$clean( $mail );
		$clean( 'friend@example.com' );
		$_POST = array( 'form_id' => $id );
		$next = new Liberonda_Privacy_ARForms();
		liberonda_privacy_eq( array( 'arf_message_error' => 'MANCA' ), $next->validate( array(), $id ), "$prefix: refused with a message" );
		liberonda_privacy_ok( ! $next->allow( true, $id ), "$prefix: no entry, however the form was sent" );
		$_POST['item_meta'] = array( $friend => 'friend@example.com', $field => $mail );
		$tick( array( 't_privacy', 't_news' ) );
		$next = new Liberonda_Privacy_ARForms();
		liberonda_privacy_eq( array(), $next->validate( array(), $id ), "$prefix: accepted with the tick" );
		liberonda_privacy_ok( $next->allow( true, $id ) && ! $next->allow( false, $id ), "$prefix: a refusal of somebody else stays" );
		do_action( $prefix . 'aftercreateentry', ++$at, $id );
		liberonda_privacy_eq( array( 't_privacy' => array( 'given' ), 't_news' => array( 'given' ) ), $actions( $mail ), "$prefix: recorded once" );
		liberonda_privacy_eq( array(), $actions( 'friend@example.com' ), "$prefix: for the address in the e-mail field" );
		$clean( $mail );
	}
	$wpdb->delete( $wpdb->prefix . 'arf_fields', array( 'form_id' => $id ) );
	$wpdb->delete( $wpdb->prefix . 'arf_forms', array( 'id' => $id ) );
	$_POST = array();
}

/* ---------- Custom forms ---------- */

$html = do_shortcode( '[liberonda_privacy_consents form="quote" items="t_alone"]' );
liberonda_privacy_ok( strpos( $html, 't_alone' ) && ! strpos( $html, 't_privacy' ) && strpos( $html, 'name="liberonda_privacy_form"' ), 'the shortcode can choose items' );
$_POST = array();
liberonda_privacy_eq( array( 't_privacy' => 'MANCA' ), liberonda_privacy_consents_errors( 'other' ), 'errors for code' );
liberonda_privacy_eq( array(), liberonda_privacy_consents_errors( 'other', array( 't_privacy' => true ) ), 'none when ticked' );
$clean( 'api@example.com' );
liberonda_privacy_consents_record( 'other', array( 'email' => 'api@example.com' ), array( 't_privacy' => true ) );
liberonda_privacy_eq( array( 't_privacy' => array( 'given' ), 't_news' => array( 'refused' ) ), $actions( 'api@example.com' ), 'recorded by code' );

// What the plugin does with a form sent to the site: '' or 'refused'.
$html  = do_shortcode( '[liberonda_privacy_consents form="quote"]' );
$mark  = preg_match( '/name="liberonda_privacy_form" value="([^"]+)"/', $html, $m ) ? $m[1] : '';
$check = function ( $mark, $ids ) use ( $tick ) {
	$_POST              = array( 'liberonda_privacy_form' => $mark, 'email' => 'form@example.com' );
	$_SERVER['HTTP_ACCEPT'] = 'application/json';
	$tick( $ids );
	http_response_code( 200 );
	$stop = function () {
		return function ( $message ) {
			throw new Exception( is_string( $message ) ? $message : 'refused' );
		};
	};
	add_filter( 'wp_doing_ajax', '__return_true' );
	add_filter( 'wp_die_ajax_handler', $stop );
	$said = '';
	ob_start();
	try {
		Liberonda_Privacy_Integrations::get( 'custom' )->intercept();
	} catch ( Exception $e ) {
		$said = 'refused';
	}
	ob_end_clean();
	remove_filter( 'wp_die_ajax_handler', $stop );
	remove_filter( 'wp_doing_ajax', '__return_true' );
	return $said;
};
liberonda_privacy_eq( 'refused', $check( $mark, array() ), 'custom form: refused without the mandatory box' );
liberonda_privacy_eq( 'refused', $check( $mark . 'x', array( 't_privacy' ) ), 'custom form: refused with an altered signature' );
liberonda_privacy_eq( 'refused', $check( array( $mark ), array( 't_privacy' ) ), 'custom form: refused with a list instead of the mark' );
liberonda_privacy_eq( 'refused', $check( '', array( 't_privacy' ) ), 'custom form: refused with an empty mark' );
global $wp_filter;
$proofs = 0;
// A new address each time, or the hourly limit would count the earlier runs too.
$_SERVER['REMOTE_ADDR'] = long2ip( wp_rand( 167772160, 184549375 ) );
// Proofs stored by code replace the automatic one.
unset( $GLOBALS['wp_actions']['liberonda_privacy_custom_form_recorded'] );
for ( $n = 0; $n < 70; $n++ ) {
	$known = isset( $wp_filter['shutdown'] ) ? count( $wp_filter['shutdown']->callbacks[1] ?? array() ) : 0;
	if ( '' === $check( $mark, array( 't_privacy' ) ) ) {
		$late = array_slice( $wp_filter['shutdown']->callbacks[1], $known );
		foreach ( $late as $key => $cb ) {
			call_user_func( $cb['function'] );
			unset( $wp_filter['shutdown']->callbacks[1][ $key ] );
		}
		$proofs++;
	}
}
liberonda_privacy_eq( 70, $proofs, 'custom form: accepted seventy times' );
liberonda_privacy_eq( 70, count( $actions( 'form@example.com' )['t_privacy'] ), 'custom form: every accepted form has its proof' );
$clean( 'form@example.com' );

/* ---------- Requests that claim to be something else ---------- */

$_POST   = array( 'save_draft' => 'true' );
$form_id = Forminator_API::add_form( 'T', array(), array() );
$fm      = Liberonda_Privacy_Integrations::get( 'forminator' );
liberonda_privacy_ok( (bool) $fm->validate( array(), $form_id ), 'Forminator: no draft in a form without drafts' );
$fm_form = Forminator_API::get_form( $form_id );
Forminator_API::update_form( $form_id, array(), array_merge( $fm_form->settings, array( 'use_save_and_continue' => 'true' ) ) );
liberonda_privacy_eq( array(), $fm->validate( array(), $form_id ), 'Forminator: a draft needs no tick' );
$_POST['email-1'] = 'draft@example.com';
$fm->save( $form_id, array( 'success' => true ) );
liberonda_privacy_eq( array(), $actions( 'draft@example.com' ), 'Forminator: a draft is no proof' );
$_POST['save_draft'] = 'false';
liberonda_privacy_ok( (bool) $fm->validate( array(), $form_id ), 'Forminator: the final sending needs it' );
wp_delete_post( $form_id, true );

$_POST = array();
$frm   = Liberonda_Privacy_Integrations::get( 'formidable' );
liberonda_privacy_ok( (bool) $frm->validate( array(), array( 'form_id' => 1, 'frm_action' => 'Create' ) ), 'Formidable: the action is read as the plugin reads it' );
liberonda_privacy_eq( array(), $frm->validate( array(), array( 'form_id' => 1, 'frm_action' => 'update' ) ), 'Formidable: changing an entry needs no tick' );

$items[0]['locations'] = array( 'ninja_forms:1', 'jetpack_forms:5' );
$nf                    = Liberonda_Privacy_Integrations::get( 'ninja_forms' );
foreach ( array( '1', '01', '1_2', '1.0' ) as $id ) {
	liberonda_privacy_ok( ! empty( $nf->validate( array( 'id' => $id, 'fields' => array() ) )['errors'] ), "Ninja Forms: the box belongs to the form, also when it is called $id" );
}
$jp = Liberonda_Privacy_Integrations::get( 'jetpack_forms' );
foreach ( array( '5', '5-2', '05', '5x' ) as $id ) {
	$_POST['contact-form-id'] = $id;
	liberonda_privacy_ok( is_wp_error( $jp->validate( false ) ), "Jetpack: the box belongs to the page, also when it is called $id" );
}
$items[0]['locations'] = $places;
$_POST['contact-form-id'] = '';
liberonda_privacy_ok( is_wp_error( $jp->validate( false ) ), 'Jetpack: an empty id is no way out' );
$_POST = array();

foreach ( array( $one, $two, $three, $four, $five, $six, $seven, $eight, $nine, $ten, $fresh, 'api@example.com' ) as $e ) {
	$clean( $e );
}
liberonda_privacy_done();
