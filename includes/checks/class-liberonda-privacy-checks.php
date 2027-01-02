<?php
/**
 * Health check: what is in order, what is missing and why it matters.
 *
 * Each check is a method check_<id>() returning a row, or null when it does not
 * concern this site. A fix_<id>() method, when present, repairs it in one step.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-liberonda-privacy-order-button.php';

class Liberonda_Privacy_Checks {

	const CHECKS = array(
		// Area => checks, in the order they are listed.
		'banner'    => array( 'banner_on', 'reject', 'close', 'reopen', 'consent_duration' ),
		'services'  => array( 'blocking', 'first_visit', 'unknown_trackers', 'scan_age', 'advanced_mode', 'remote_fonts', 'avatars', 'captcha_checkout', 'payment_everywhere', 'theme_scripts' ),
		'documents' => array( 'privacy_page', 'cookie_page', 'terms_page', 'withdrawal_page', 'own_texts', 'odr_link' ),
		'profile'   => array( 'details' ),
		'consents'  => array( 'forms', 'registration', 'mandatory_consent', 'broken_links', 'newsletter' ),
		'shop'      => array( 'checkout_terms', 'withdrawal_function', 'order_button', 'guarantee_notice', 'guarantee_period', 'cancel_button', 'mediator', 'accessibility' ),
		'requests'  => array( 'requests_page', 'requests_overdue' ),
		'records'   => array( 'proof', 'retention', 'order_retention' ),
		'site'      => array( 'https', 'proxy', 'tables', 'cron', 'cache_plugin', 'other_plugins', 'processors', 'beyond_checks' ),
	);

	/** Services that show a banner of their own. The host of iubenda also serves policies, so only its plugin or its code counts. */
	const CONSENT_TOOLS = array( 'iubenda', 'cookiebot', 'usercentrics', 'cookieyes', 'onetrust', 'didomi', 'axeptio', 'osano', 'termly', 'consentmanager', 'cookie-information', 'civic-cookie-control', 'cookiehub', 'cookiefirst', 'cookie-script', 'trustcommander', 'sirdata-cmp', 'inmobi-cmp', 'sourcepoint', 'trustarc', 'complianz', 'real-cookie-banner', 'cookie-notice', 'gdpr-cookie-compliance', 'wplp-cookie-consent' );

	const PAYMENTS = array( 'paypal', 'stripe', 'klarna', 'satispay', 'nexi', 'scalapay', 'mollie', 'amazon-pay', 'google-pay', 'adyen', 'braintree', 'square', 'sumup' );
	const CAPTCHAS = array( 'recaptcha', 'hcaptcha', 'turnstile' );

	/** Without these the site breaks a basic rule for every visitor. */
	const ESSENTIAL = array( 'banner_on', 'blocking', 'privacy_page', 'cookie_page', 'https', 'mandatory_consent', 'withdrawal_function', 'terms_page', 'details' );

	/** No automatic check can see everything, so the score never reaches 100. */
	const MAX_SCORE  = 95;
	const FAIL_SCORE = 59;

	/** Days after which the list of cookies may be out of date. */
	const SCAN_DAYS = 90;

	private static $facts    = null;
	private static $findings = null;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		Liberonda_Privacy_Order_Button::init();
	}

	public static function routes() {
		Liberonda_Privacy_REST::admin( 'GET', '/checks', array( __CLASS__, 'run' ) );
		Liberonda_Privacy_REST::admin( 'POST', '/checks/(?P<id>[a-z_]+)/fix', function ( WP_REST_Request $r ) {
			return self::fix( $r['id'] );
		} );
	}

	/** { score, items }. */
	public static function run() {
		Liberonda_Privacy_Documents::flush();
		self::$facts    = new Liberonda_Privacy_Facts( Liberonda_Privacy_Languages::owner() );
		self::$findings = null;
		$items          = array();
		foreach ( self::CHECKS as $area => $ids ) {
			foreach ( $ids as $id ) {
				$row = call_user_func( array( __CLASS__, 'check_' . $id ) );
				if ( $row ) {
					$items[] = array( 'id' => $id, 'area' => $area ) + $row + array( 'law' => '', 'fix' => null );
				}
			}
		}
		/** Lets extensions add their own checks. */
		$items = apply_filters( 'liberonda_privacy_checks', $items );
		return array( 'score' => self::score( $items ), 'items' => array_values( $items ) );
	}

	/** Share of what is in order. An essential failure keeps it below the pass mark. */
	private static function score( $items ) {
		$sum    = 0;
		$total  = 0;
		$failed = false;
		foreach ( $items as $i ) {
			if ( 'info' === $i['status'] ) {
				continue;
			}
			$essential = in_array( $i['id'], self::ESSENTIAL, true );
			$weight    = $essential ? 3 : 1;
			$total    += $weight;
			$sum      += 'ok' === $i['status'] ? $weight : ( 'warn' === $i['status'] ? $weight / 2 : 0 );
			$failed    = $failed || ( $essential && 'fail' === $i['status'] );
		}
		$score = $total ? (int) floor( self::MAX_SCORE * $sum / $total ) : 0;
		return $failed ? min( $score, self::FAIL_SCORE ) : $score;
	}

	public static function fix( $id ) {
		$known  = in_array( $id, array_merge( ...array_values( self::CHECKS ) ), true );
		$method = array( __CLASS__, 'fix_' . $id );
		if ( ! $known || ! is_callable( $method ) ) {
			return new WP_Error( 'liberonda_privacy_no_fix', __( 'This one has to be done by hand.', 'liberonda-privacy' ), array( 'status' => 400 ) );
		}
		self::$facts = new Liberonda_Privacy_Facts( Liberonda_Privacy_Languages::owner() );
		$result      = call_user_func( $method );
		return is_wp_error( $result ) ? $result : self::run();
	}

	/* ----------------------------------------------------------- Helpers */

	private static function ok( $title, $why = '' ) {
		return array( 'status' => 'ok', 'title' => $title, 'why' => $why );
	}

	private static function row( $status, $title, $why, $law = '', $fix = null ) {
		return compact( 'status', 'title', 'why', 'law', 'fix' );
	}

	private static function auto( $label ) {
		return array( 'label' => $label, 'action' => 'fix' );
	}

	private static function page( $label, $page ) {
		return self::link( $label, admin_url( 'admin.php?page=' . $page ) );
	}

	private static function link( $label, $url ) {
		return array( 'label' => $label, 'url' => $url );
	}

	private static function law( $it, $eu, $uk ) {
		$r = self::$facts->regime;
		return 'IT' === $r ? $it : ( 'UK' === $r ? $uk : $eu );
	}

	private static function optional_services() {
		return self::$facts->services( array( 'functional', 'analytics', 'marketing' ) );
	}

	private static function names( $list ) {
		$list = array_values( array_unique( $list ) );
		$more = count( $list ) - 4;
		$text = implode( ', ', array_slice( $list, 0, $more > 0 ? 4 : null ) );
		/* translators: 1: list of names, 2: number of further names */
		return $more > 0 ? sprintf( __( '%1$s and %2$d more', 'liberonda-privacy' ), $text, $more ) : $text;
	}

	/** Unresolved findings of the last scan; null while no scanner is present. */
	private static function findings() {
		if ( null === self::$findings ) {
			$response       = rest_do_request( new WP_REST_Request( 'GET', '/' . Liberonda_Privacy_REST::NS . '/scan' ) );
			$data           = $response->is_error() ? array() : (array) $response->get_data();
			self::$findings = isset( $data['findings'] ) ? array_filter( array_map( 'wp_parse_args', (array) $data['findings'] ), function ( $f ) {
				return isset( $f['status'] ) && 'new' === $f['status'];
			} ) : false;
		}
		return false === self::$findings ? null : self::$findings;
	}

	/* ------------------------------------------------------------ Banner */

	private static function check_banner_on() {
		if ( Liberonda_Privacy_Settings::get( 'general', 'enabled' ) ) {
			return self::ok( __( 'The cookie banner is on', 'liberonda-privacy' ) );
		}
		$fix = self::auto( __( 'Switch it on', 'liberonda-privacy' ) );
		if ( ! self::optional_services() ) {
			return self::row( 'info', __( 'The cookie banner is off', 'liberonda-privacy' ), __( 'As far as we can see the site only uses technical cookies, which need no banner. If you add statistics, videos or advertising, switch it on.', 'liberonda-privacy' ), '', $fix );
		}
		return self::row( 'fail', __( 'The cookie banner is off', 'liberonda-privacy' ), __( 'The site uses services that need consent, but nobody is asked.', 'liberonda-privacy' ), self::law( 'Art. 122 D.Lgs. 196/2003', 'Art. 5(3) Directive 2002/58/EC', 'PECR, regulation 6' ), $fix );
	}

	private static function fix_banner_on() {
		Liberonda_Privacy_Settings::update( 'general', array( 'enabled' => 1 ) );
	}

	private static function banner( $key ) {
		$design = Liberonda_Privacy_Settings::get( 'design' );
		return $design['banner'][ $key ];
	}

	/** The button is always there and looks like the one to accept; only added styles can change that. */
	private static function check_reject() {
		if ( ! preg_match( '/reject|lbp-btn/i', (string) Liberonda_Privacy_Settings::get( 'design', 'custom_css' ) ) ) {
			return self::ok( __( 'Refusing is as easy as accepting', 'liberonda-privacy' ) );
		}
		return self::row( 'warn', __( 'Your own CSS changes the banner buttons', 'liberonda-privacy' ), __( 'Look at the banner and make sure the button to refuse is as visible as the one to accept. Otherwise the consent you collect may not be valid.', 'liberonda-privacy' ), self::law( 'Art. 7 GDPR; Garante, linee guida cookie 10/06/2021', 'Art. 4(11) and 7 GDPR', 'UK GDPR, Art. 7' ), self::page( __( 'Look at the banner', 'liberonda-privacy' ), 'liberonda-privacy-design' ) );
	}

	private static function check_close() {
		if ( self::banner( 'show_close' ) ) {
			return self::ok( __( 'The banner can be closed without accepting', 'liberonda-privacy' ) );
		}
		$it = 'IT' === self::$facts->regime;
		return self::row( $it ? 'warn' : 'info', __( 'The banner has no X to close it', 'liberonda-privacy' ), $it ? __( 'In Italy visitors must be able to close the banner and go on with technical cookies only.', 'liberonda-privacy' ) : __( 'Visitors expect to be able to close the banner and go on with technical cookies only.', 'liberonda-privacy' ), $it ? 'Garante, linee guida cookie 10/06/2021' : '', self::auto( __( 'Add the X', 'liberonda-privacy' ) ) );
	}

	private static function fix_close() {
		Liberonda_Privacy_Settings::update( 'design', array( 'banner' => array( 'show_close' => 1 ) ) );
	}

	private static function check_reopen() {
		$design = Liberonda_Privacy_Settings::get( 'design' );
		if ( 'hidden' !== $design['launcher']['style'] ) {
			return self::ok( __( 'Visitors can change their cookie choice at any time', 'liberonda-privacy' ) );
		}
		return self::row( 'warn', __( 'The button that reopens the cookie choices is hidden', 'liberonda-privacy' ), __( 'Changing one’s mind must be as easy as choosing. Keep it hidden only if every page has a link to the choices, for example in the footer.', 'liberonda-privacy' ), 'IT' === self::$facts->regime ? 'Art. 7(3) GDPR; Garante, linee guida cookie 10/06/2021' : self::law( '', 'Art. 7(3) GDPR', 'UK GDPR, Art. 7(3)' ), self::auto( __( 'Show the button', 'liberonda-privacy' ) ) );
	}

	private static function fix_reopen() {
		Liberonda_Privacy_Settings::update( 'design', array( 'launcher' => array( 'style' => 'icon' ) ) );
	}

	private static function check_consent_duration() {
		$days = (int) Liberonda_Privacy_Settings::get( 'general', 'consent_duration' );
		// Six calendar months can last 184 days.
		if ( $days >= 184 ) {
			return self::ok( __( 'Visitors are not asked again too soon', 'liberonda-privacy' ) );
		}
		$it = 'IT' === self::$facts->regime;
		return self::row(
			$it ? 'warn' : 'info',
			/* translators: %d: days */
			sprintf( __( 'Visitors are asked again after %d days', 'liberonda-privacy' ), $days ),
			$it ? __( 'In Italy someone who refused may not be asked again before six months, unless the cookies change.', 'liberonda-privacy' ) : __( 'Six months is considered a fair interval by several authorities. Asking more often annoys those who refused.', 'liberonda-privacy' ),
			$it ? 'Garante, linee guida cookie 10/06/2021' : '',
			self::auto( __( 'Wait six months', 'liberonda-privacy' ) )
		);
	}

	private static function fix_consent_duration() {
		Liberonda_Privacy_Settings::update( 'general', array( 'consent_duration' => 184 ) );
	}

	/* ---------------------------------------------------------- Services */

	private static function check_blocking() {
		if ( Liberonda_Privacy_Settings::get( 'general', 'blocking' ) ) {
			return self::ok( __( 'Services wait for consent before they start', 'liberonda-privacy' ) );
		}
		$used = self::optional_services();
		return self::row( $used ? 'fail' : 'warn', __( 'Services start before consent', 'liberonda-privacy' ), __( 'Blocking is off, so statistics, videos and advertising load even for people who refuse. The banner alone does not stop them.', 'liberonda-privacy' ), self::law( 'Art. 122 D.Lgs. 196/2003', 'Art. 5(3) Directive 2002/58/EC', 'PECR, regulation 6' ), self::auto( __( 'Switch blocking on', 'liberonda-privacy' ) ) );
	}

	private static function fix_blocking() {
		Liberonda_Privacy_Settings::update( 'general', array( 'blocking' => 1 ) );
	}

	/** What a page did before the choice or after a refusal, seen from the server and in a browser. */
	/** Blocking works on the page, so a cookie sent along with it needs the other setting. */
	private static function by_server( $items ) {
		if ( Liberonda_Privacy_Settings::get( 'general', 'server_cookies' ) || ! wp_list_filter( $items, array( 'level' => 'fail', 'type' => 'cookie', 'view' => 'server' ) ) ) {
			return '';
		}
		return ' ' . __( 'Your own server sends a cookie: switch on “Hold back cookies sent by your server” in the settings, under Advanced.', 'liberonda-privacy' );
	}

	private static function check_first_visit() {
		if ( ! Liberonda_Privacy_Settings::get( 'general', 'enabled' ) || ! Liberonda_Privacy_Settings::get( 'general', 'blocking' ) ) {
			// Other checks already say so.
			return null;
		}
		$r   = Liberonda_Privacy_First_Visit::result();
		$law = self::law( 'Art. 122 D.Lgs. 196/2003', 'Art. 5(3) Directive 2002/58/EC', 'PECR, regulation 6' );
		$try = self::link( __( 'Try a first visit', 'liberonda-privacy' ), admin_url( 'admin.php?page=liberonda-privacy#first-visit' ) );
		switch ( $r['state'] ) {
			case 'never':
				return self::row( 'info', __( 'Nobody has tried a first visit yet', 'liberonda-privacy' ), __( 'We open a few pages as somebody who has not chosen yet, then as somebody who refused, and see what leaves the site all the same.', 'liberonda-privacy' ), '', $try );
			case 'old':
				return self::row( 'info', __( 'The last trial of a first visit is old', 'liberonda-privacy' ), __( 'The plugin or the site may have changed since then.', 'liberonda-privacy' ), '', $try );
			case 'stale':
				return self::row( 'fail', __( 'Your cache serves an old copy of the pages', 'liberonda-privacy' ), __( 'Visitors get pages stored before your last changes, and the notice may not work on them. Empty the caches. If this comes back, the copy is kept by your host or by a network in front of the site.', 'liberonda-privacy' ), $law, self::auto( __( 'Empty the caches', 'liberonda-privacy' ) ) );
			case 'fail':
				$names = wp_list_pluck( wp_list_filter( $r['items'], array( 'level' => 'fail' ) ), 'name' );
				return $names
					/* translators: %s: names of services */
					? self::row( 'fail', __( 'Something starts before the choice', 'liberonda-privacy' ), sprintf( __( 'On a first visit, or after a refusal, we saw %s at work. The list below shows where.', 'liberonda-privacy' ), self::names( $names ) ) . self::by_server( $r['items'] ), $law, $try )
					: self::row( 'fail', __( 'The cookie notice does not work on some pages', 'liberonda-privacy' ), self::notice_fault( $r['faults'][0]['fault'] ), $law, $try );
			case 'info':
				/* translators: %s: hosts or names of cookies */
				return self::row( 'info', __( 'On a first visit there are things we do not know', 'liberonda-privacy' ), sprintf( __( 'They may be harmless, but only you can tell: %s.', 'liberonda-privacy' ), self::names( wp_list_pluck( $r['items'], 'value' ) ) ), '', self::page( __( 'Say what they are', 'liberonda-privacy' ), 'liberonda-privacy-services#scan' ) );
		}
		return self::ok( __( 'Nothing starts before the choice on the pages we tried', 'liberonda-privacy' ) );
	}

	private static function notice_fault( $fault ) {
		$texts = array(
			'none'    => __( 'Our script is not in the page. Another plugin or the cache may have removed it.', 'liberonda-privacy' ),
			'twice'   => __( 'Our script is in the page twice. Look for another copy of the plugin or for a cache that joins pages.', 'liberonda-privacy' ),
			'late'    => __( 'Other scripts run before ours, or a plugin delays it. Exclude “lbp-gate” from the options that delay, defer or merge scripts.', 'liberonda-privacy' ),
			'notice'  => __( 'The script that shows the notice is missing or delayed. Exclude “liberonda-privacy” from the options that delay, defer or merge scripts.', 'liberonda-privacy' ),
			'missing' => __( 'The script that shows the notice did not run. Another script may have failed before it, or a plugin delays it.', 'liberonda-privacy' ),
			'hidden'  => __( 'The notice is in the page but nobody can see it. Something covers it, or a style of the theme hides it.', 'liberonda-privacy' ),
		);
		return isset( $texts[ $fault ] ) ? $texts[ $fault ] : '';
	}

	private static function fix_first_visit() {
		Liberonda_Privacy_Caches::purge();
		foreach ( Liberonda_Privacy_First_Visit::result()['pages'] as $url ) {
			Liberonda_Privacy_First_Visit::read( $url );
		}
	}

	private static function check_unknown_trackers() {
		$found = self::findings();
		if ( null === $found || '' === Liberonda_Privacy_Settings::get( 'setup', 'last_scan' ) ) {
			return null;
		}
		if ( ! $found ) {
			return self::ok( __( 'Everything the scan found is in your list', 'liberonda-privacy' ) );
		}
		$names = array_map( function ( $f ) {
			return ! empty( $f['domain'] ) ? $f['domain'] : ( isset( $f['value'] ) ? $f['value'] : '' );
		}, $found );
		return self::row(
			'warn',
			__( 'The scan found things nobody has classified', 'liberonda-privacy' ),
			/* translators: %s: list of domains or cookies */
			sprintf( __( 'Decide what they are for, so they can wait for consent and appear in the cookie policy: %s.', 'liberonda-privacy' ), self::names( array_filter( $names ) ) ),
			self::law( 'Art. 122 D.Lgs. 196/2003; art. 13 GDPR', 'Art. 5(3) Directive 2002/58/EC; Art. 13 GDPR', 'PECR, regulation 6; UK GDPR, Art. 13' ),
			self::page( __( 'Review them', 'liberonda-privacy' ), 'liberonda-privacy-services' )
		);
	}

	private static function check_scan_age() {
		$last = strtotime( (string) Liberonda_Privacy_Settings::get( 'setup', 'last_scan' ) );
		$fix  = self::page( __( 'Scan the site', 'liberonda-privacy' ), 'liberonda-privacy-services' );
		if ( ! $last ) {
			return self::row( 'warn', __( 'The site has never been scanned', 'liberonda-privacy' ), __( 'We only know the services your plugins reveal. A scan also finds those written in the theme or in the pages.', 'liberonda-privacy' ), '', $fix );
		}
		$days = (int) floor( ( time() - $last ) / DAY_IN_SECONDS );
		if ( $days <= self::SCAN_DAYS ) {
			return self::ok( __( 'The list of cookies is recent', 'liberonda-privacy' ) );
		}
		/* translators: %d: days */
		return self::row( 'warn', sprintf( __( 'The last scan was %d days ago', 'liberonda-privacy' ), $days ), __( 'Plugins and pages change. A new scan keeps the cookie policy true.', 'liberonda-privacy' ), '', $fix );
	}

	private static function check_advanced_mode() {
		if ( ! Liberonda_Privacy_Settings::get( 'general', 'consent_mode_advanced' ) ) {
			return null;
		}
		return self::row( 'warn', __( 'Google receives data before consent', 'liberonda-privacy' ), __( 'With the advanced mode Google’s scripts load for everyone and send signals even when people refuse. Whether this is lawful is disputed. The basic mode loads them only after consent.', 'liberonda-privacy' ), self::law( 'Art. 122 D.Lgs. 196/2003', 'Art. 5(3) Directive 2002/58/EC', 'PECR, regulation 6' ), self::auto( __( 'Use the basic mode', 'liberonda-privacy' ) ) );
	}

	private static function fix_advanced_mode() {
		Liberonda_Privacy_Settings::update( 'general', array( 'consent_mode_advanced' => 0 ) );
	}

	/** Pages where the last scan met one of these services: { service: addresses }. */
	private static function met_on( $slugs ) {
		$out = array();
		foreach ( Liberonda_Privacy_Scanner::findings() as $f ) {
			if ( 'resolved' === $f['status'] && in_array( $f['service'], $slugs, true ) ) {
				$out[ $f['service'] ] = array_unique( array_merge( isset( $out[ $f['service'] ] ) ? $out[ $f['service'] ] : array(), $f['pages'] ) );
			}
		}
		return $out;
	}

	/** Who refuses must still be able to buy. */
	private static function check_captcha_checkout() {
		if ( ! function_exists( 'wc_get_page_permalink' ) || wc_get_page_id( 'checkout' ) < 1 ) {
			return null;
		}
		$path = function ( $url ) {
			return untrailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		};
		$checkout = $path( wc_get_page_permalink( 'checkout' ) );
		$waiting  = array();
		foreach ( self::met_on( self::CAPTCHAS ) as $slug => $pages ) {
			if ( Liberonda_Privacy_Services::needs_consent( $slug ) && in_array( $checkout, array_map( $path, $pages ), true ) ) {
				$waiting[] = Liberonda_Privacy_Services::get( $slug )['name'];
			}
		}
		if ( ! $waiting ) {
			return null;
		}
		/* translators: %s: names of services */
		return self::row( 'warn', __( 'Who refuses cookies may not be able to buy', 'liberonda-privacy' ), sprintf( __( 'On the checkout we met %s, which waits for permission. If the shop asks for that answer, the order of somebody who refused cannot be sent. Try it in a private window. If it fails, take this protection away from the checkout or use one that stores nothing.', 'liberonda-privacy' ), self::names( $waiting ) ), '', self::page( __( 'See the service', 'liberonda-privacy' ), 'liberonda-privacy-services' ) );
	}

	/** Paying needs the service only where something is paid. */
	private static function check_payment_everywhere() {
		if ( ! function_exists( 'wc_get_page_id' ) ) {
			return null;
		}
		$paid = array();
		foreach ( array( 'shop', 'cart', 'checkout', 'myaccount' ) as $page ) {
			$paid[] = wc_get_page_id( $page );
		}
		$names = array();
		foreach ( self::met_on( self::PAYMENTS ) as $slug => $pages ) {
			foreach ( $pages as $url ) {
				$id = url_to_postid( $url );
				// Nothing is said of archives and other pages that cannot be recognised.
				if ( $id && ! in_array( $id, $paid, true ) && in_array( get_post_type( $id ), array( 'post', 'page' ), true ) && ! has_shortcode( get_post( $id )->post_content, 'woocommerce_checkout' ) ) {
					$names[] = Liberonda_Privacy_Services::get( $slug )['name'];
					break;
				}
			}
		}
		if ( ! $names ) {
			return null;
		}
		/* translators: %s: names of payment services */
		return self::row( 'info', __( 'A payment service loads where nothing is paid', 'liberonda-privacy' ), sprintf( __( '%s loads also on pages without a cart or a checkout. It counts as necessary only for paying: look in the options of its plugin for the pages where its buttons and messages appear.', 'liberonda-privacy' ), self::names( $names ) ), self::law( 'Art. 122 D.Lgs. 196/2003', 'Art. 5(3) Directive 2002/58/EC', 'PECR, regulation 6' ) );
	}

	private static function check_theme_scripts() {
		$scripts = Liberonda_Privacy_Theme_Scripts::known();
		if ( ! $scripts ) {
			return null;
		}
		$names = array_map( function ( $slug ) {
			$s = Liberonda_Privacy_Services::get( $slug );
			return $s ? $s['name'] : $slug;
		}, $scripts );
		/* translators: 1: names of scripts, 2: names of services */
		return self::row( 'info', __( 'Your theme expects a service that waits for permission', 'liberonda-privacy' ), sprintf( __( 'The scripts %1$s of your theme run at once, so that menus work, while %2$s waits. Before the choice, look at a page with a map or similar content in a private window: if something else does not work, tell the maker of the theme.', 'liberonda-privacy' ), self::names( array_keys( $scripts ) ), self::names( $names ) ) );
	}

	private static function check_remote_fonts() {
		$fonts = array_intersect_key( self::$facts->s['services'], array_flip( array( 'google-fonts', 'adobe-fonts', 'font-awesome' ) ) );
		if ( $fonts ) {
			return self::row(
				'warn',
				__( 'Fonts are loaded from another company', 'liberonda-privacy' ),
				/* translators: %s: names of font services */
				sprintf( __( 'Each time they load, the visitor’s address goes to %s. The same fonts can be kept on your own site: look for “local fonts” in the options of your theme or page builder.', 'liberonda-privacy' ), self::names( wp_list_pluck( $fonts, 'name' ) ) ),
				self::law( 'Art. 5 e 6 GDPR', 'Art. 5 and 6 GDPR', 'UK GDPR, Art. 5 and 6' ),
				self::page( __( 'See the service', 'liberonda-privacy' ), 'liberonda-privacy-services' )
			);
		}
		if ( defined( 'ELEMENTOR_VERSION' ) && '0' !== (string) get_option( 'elementor_google_font', '1' ) && '1' !== (string) get_option( 'elementor_local_google_fonts', '0' ) ) {
			return self::row( 'info', __( 'Your page builder may load fonts from Google', 'liberonda-privacy' ), __( 'Elementor can keep them on your site instead: switch on “Load Google Fonts locally”.', 'liberonda-privacy' ), '', self::link( __( 'Open the settings', 'liberonda-privacy' ), admin_url( 'admin.php?page=elementor-settings#tab-performance' ) ) );
		}
		return '' === Liberonda_Privacy_Settings::get( 'setup', 'last_scan' ) ? null : self::ok( __( 'No fonts from other companies found', 'liberonda-privacy' ) );
	}

	private static function check_avatars() {
		if ( ! self::$facts->gravatar() ) {
			return null;
		}
		return self::row( 'info', __( 'Profile pictures come from Gravatar', 'liberonda-privacy' ), __( 'Next to comments and reviews the site shows pictures requested with a code made from the author’s email. The privacy policy says so. If you do not need them, switch avatars off.', 'liberonda-privacy' ), '', self::link( __( 'Open the settings', 'liberonda-privacy' ), admin_url( 'options-discussion.php' ) ) );
	}

	/* --------------------------------------------------------- Documents */

	private static function document( $type, $law ) {
		if ( ! Liberonda_Privacy_Documents::applies( $type ) ) {
			return null;
		}
		$d    = Liberonda_Privacy_Documents::describe( $type );
		$name = $d['title'];
		if ( 'external' === $d['status'] ) {
			/* translators: %s: document name */
			return self::row( 'info', sprintf( __( '%s: you use your own text', 'liberonda-privacy' ), $name ), __( 'We cannot check what it says. Make sure it matches the services and forms you use now.', 'liberonda-privacy' ), $law, self::page( __( 'Compare with ours', 'liberonda-privacy' ), 'liberonda-privacy-documents' ) );
		}
		if ( 'none' === $d['status'] ) {
			$fix = $d['missing'] ? self::page( __( 'Complete your details', 'liberonda-privacy' ), 'liberonda-privacy-setup' ) : self::auto( __( 'Publish it', 'liberonda-privacy' ) );
			/* translators: %s: document name */
			return self::row( 'fail', sprintf( __( '%s: not published', 'liberonda-privacy' ), $name ), __( 'Visitors must be able to read it from every page. The text is ready: publishing creates the page.', 'liberonda-privacy' ), $law, $fix );
		}
		if ( 'cookie' === $type && Liberonda_Privacy_Documents::has_new_services() ) {
			return self::row( 'warn', __( 'You use services visitors were not told about', 'liberonda-privacy' ), __( 'The cookie policy already lists them, but earlier consent does not cover them. Publish a new version and the banner will ask again.', 'liberonda-privacy' ), $law, self::auto( __( 'Publish and ask again', 'liberonda-privacy' ) ) );
		}
		if ( $d['changed'] && ! $d['live'] ) {
			/* translators: %s: document name */
			return self::row( 'warn', sprintf( __( '%s: the published version is out of date', 'liberonda-privacy' ), $name ), __( 'Your settings changed after it was published. Customers still see the old text until you publish the new one.', 'liberonda-privacy' ), $law, self::auto( __( 'Publish the new version', 'liberonda-privacy' ) ) );
		}
		/* translators: %s: document name */
		return self::ok( sprintf( __( '%s: published and up to date', 'liberonda-privacy' ), $name ) );
	}

	private static function publish( $type ) {
		$result = Liberonda_Privacy_Documents::publish( $type, array( 'reason' => __( 'Published from the checks', 'liberonda-privacy' ) ) );
		return is_wp_error( $result ) ? $result : null;
	}

	private static function check_privacy_page() {
		return self::document( 'privacy', self::law( 'Art. 13 GDPR', 'Art. 13 GDPR', 'UK GDPR, Art. 13' ) );
	}

	private static function fix_privacy_page() {
		return self::publish( 'privacy' );
	}

	private static function check_cookie_page() {
		return self::document( 'cookie', self::law( 'Art. 122 D.Lgs. 196/2003', 'Art. 5(3) Directive 2002/58/EC', 'PECR, regulation 6' ) );
	}

	private static function fix_cookie_page() {
		return self::publish( 'cookie' );
	}

	private static function check_terms_page() {
		return self::document( 'terms', self::law( 'Art. 12 D.Lgs. 70/2003; art. 49 Codice del consumo', 'Art. 10 Directive 2000/31/EC; Art. 6 Directive 2011/83/EU', 'Consumer Contracts Regulations 2013' ) );
	}

	private static function fix_terms_page() {
		return self::publish( 'terms' );
	}

	private static function check_withdrawal_page() {
		return self::document( 'withdrawal', self::law( 'Art. 49 e 52 Codice del consumo', 'Art. 6 and 9 Directive 2011/83/EU', 'Consumer Contracts Regulations 2013' ) );
	}

	private static function fix_withdrawal_page() {
		return self::publish( 'withdrawal' );
	}

	/** Sentences of the owner that stopped applying: their place may have been taken by our text without anybody noticing. */
	private static function check_own_texts() {
		$titles = array();
		foreach ( Liberonda_Privacy_Documents::TYPES as $type ) {
			if ( Liberonda_Privacy_Documents::applies( $type ) && Liberonda_Privacy_Documents::has_unused_texts( $type ) ) {
				$titles[] = Liberonda_Privacy_Documents::admin_title( $type );
			}
		}
		return $titles ? self::row(
			'warn',
			__( 'Some sentences you wrote are no longer in your documents', 'liberonda-privacy' ),
			/* translators: %s: names of documents */
			sprintf( __( 'Our text or your site has changed, so they no longer apply. Check them under “Texts” in: %s.', 'liberonda-privacy' ), implode( ', ', $titles ) ),
			'',
			self::page( __( 'Open the documents', 'liberonda-privacy' ), 'liberonda-privacy-documents' )
		) : null;
	}

	/** The European dispute platform closed in July 2025, yet many old texts still send people there. */
	private static function check_odr_link() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a search for one address in all the texts; must see a page just corrected.
		$post = $wpdb->get_row( $wpdb->prepare( "SELECT ID, post_title FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page','post','wp_template_part','wp_template','wp_block') AND post_content LIKE %s LIMIT 1", '%' . $wpdb->esc_like( 'ec.europa.eu/consumers/odr' ) . '%' ) );
		if ( ! $post ) {
			return null;
		}
		return self::row(
			'warn',
			__( 'A page links to a platform that no longer exists', 'liberonda-privacy' ),
			/* translators: %s: page title */
			sprintf( __( '“%s” sends customers to the European online dispute platform, closed on 20 July 2025. Remove the link.', 'liberonda-privacy' ), $post->post_title ),
			'Regulation (EU) 2024/3228',
			self::link( __( 'Edit the page', 'liberonda-privacy' ), (string) get_edit_post_link( $post->ID, 'raw' ) )
		);
	}

	private static function check_details() {
		$missing = array();
		foreach ( Liberonda_Privacy_Documents::TYPES as $type ) {
			if ( Liberonda_Privacy_Documents::applies( $type ) ) {
				$missing = array_merge( $missing, self::$facts->missing( $type ) );
			}
		}
		if ( ! $missing ) {
			return self::ok( __( 'Your details are complete', 'liberonda-privacy' ) );
		}
		return self::row(
			'fail',
			__( 'Some of your details are missing', 'liberonda-privacy' ),
			/* translators: %s: list of details */
			sprintf( __( 'Your documents need them: %s.', 'liberonda-privacy' ), rtrim( implode( ', ', array_map( array( 'Liberonda_Privacy_Setup', 'label' ), array_unique( $missing ) ) ), '.' ) ),
			self::law( 'Art. 13 GDPR', 'Art. 13 GDPR', 'UK GDPR, Art. 13' ) . ( self::$facts->s['shop'] ? self::law( '; art. 7 D.Lgs. 70/2003', '; Art. 5 Directive 2000/31/EC', '; Electronic Commerce Regulations 2002' ) : '' ),
			self::page( __( 'Add them', 'liberonda-privacy' ), 'liberonda-privacy-setup' )
		);
	}

	/* ---------------------------------------------------------- Consents */

	/** Places of a group where no item appears: { location: name }. */
	private static function uncovered( $group ) {
		$out = array();
		foreach ( Liberonda_Privacy_Integrations::all() as $key => $i ) {
			$in = 'forms' === $group && $i instanceof Liberonda_Privacy_Audience ? 'forms' : $i->group();
			if ( ! $i->available() || $group !== $in || 'custom' === $key ) {
				continue;
			}
			$forms  = $i->forms();
			$places = $forms ? array_keys( $forms ) : ( 'forms' === $i->group() ? array() : array( '' ) );
			foreach ( $places as $id ) {
				if ( ! array_filter( self::$facts->s['items'], function ( $item ) use ( $key, $id ) {
					return Liberonda_Privacy_Consents::is_placed( $item, $key, (string) $id );
				} ) ) {
					$out[ '' === (string) $id ? $key : $key . ':' . $id ] = $i->name() . ( $forms ? ' (' . $forms[ $id ] . ')' : '' );
				}
			}
		}
		return $out;
	}

	/** Put a ready-made item where it is missing, creating it if needed. */
	private static function place( $id, $locations ) {
		$mine = Liberonda_Privacy_Consents::get( $id );
		$item = $mine ? $mine : Liberonda_Privacy_Presets::get( $id );
		// A box that was switched off returns only where it is needed, not to its old places.
		$item = array_merge( $item, array( 'active' => true, 'locations' => array_merge( $mine && $mine['active'] ? $mine['locations'] : array(), $locations ) ) );
		Liberonda_Privacy_Consents::save( $item );
	}

	private static function check_forms() {
		if ( ! self::$facts->s['forms'] && ! self::$facts->s['newsletter'] ) {
			return null;
		}
		$open = self::uncovered( 'forms' );
		if ( ! $open ) {
			return self::ok( __( 'Every form tells people how their data is used', 'liberonda-privacy' ) );
		}
		/* translators: %s: list of forms */
		return self::row( 'warn', __( 'Some forms do not mention privacy', 'liberonda-privacy' ), sprintf( __( 'People must be told how their data is used where they enter it. A short text with the link is enough: %s.', 'liberonda-privacy' ), self::names( $open ) ), self::law( 'Art. 13 GDPR', 'Art. 13 GDPR', 'UK GDPR, Art. 13' ), self::auto( __( 'Add the text', 'liberonda-privacy' ) ) );
	}

	private static function fix_forms() {
		self::place( 'privacy_forms', array_keys( self::uncovered( 'forms' ) ) );
	}

	private static function check_registration() {
		if ( ! self::$facts->s['accounts'] ) {
			return null;
		}
		$open = self::uncovered( 'account' );
		if ( ! $open ) {
			return self::ok( __( 'New members are told how their data is used', 'liberonda-privacy' ) );
		}
		/* translators: %s: list of registration forms */
		return self::row( 'warn', __( 'Registration does not mention privacy', 'liberonda-privacy' ), sprintf( __( 'Whoever creates an account must be told how the data is used: %s.', 'liberonda-privacy' ), self::names( $open ) ), self::law( 'Art. 13 GDPR', 'Art. 13 GDPR', 'UK GDPR, Art. 13' ), self::auto( __( 'Add the text', 'liberonda-privacy' ) ) );
	}

	private static function fix_registration() {
		self::place( 'privacy_register', array_keys( self::uncovered( 'account' ) ) );
	}

	/** Items that force a choice the law wants free: a mandatory "declaration" about marketing is still a consent. */
	private static function forced() {
		return array_filter( self::$facts->s['items'], function ( $i ) {
			return $i['required'] && in_array( $i['purpose'], array( 'marketing', 'profiling', 'third_party' ), true );
		} );
	}

	private static function check_mandatory_consent() {
		if ( ! self::$facts->s['items'] ) {
			return null;
		}
		$forced = self::forced();
		if ( ! $forced ) {
			return self::ok( __( 'Nobody is forced to accept marketing', 'liberonda-privacy' ) );
		}
		/* translators: %s: names of consent boxes */
		return self::row( 'fail', __( 'A marketing box is mandatory', 'liberonda-privacy' ), sprintf( __( 'Consent that people cannot refuse is worth nothing, and you could not use those contacts: %s. The correction makes the box optional and records it as a consent.', 'liberonda-privacy' ), self::names( wp_list_pluck( $forced, 'title' ) ) ), self::law( 'Art. 7(4) GDPR; art. 130 D.Lgs. 196/2003', 'Art. 7(4) GDPR', 'UK GDPR, Art. 7(4); PECR, regulation 22' ), self::auto( __( 'Make it optional', 'liberonda-privacy' ) ) );
	}

	private static function fix_mandatory_consent() {
		foreach ( self::forced() as $item ) {
			Liberonda_Privacy_Consents::save( array_merge( $item, array( 'kind' => 'consent', 'required' => false ) ) );
		}
	}

	private static function check_broken_links() {
		$broken = array();
		foreach ( self::$facts->s['items'] as $item ) {
			preg_match_all( '/\]\(([a-z]+)\)/', implode( ' ', $item['label'] ), $m );
			foreach ( array_intersect( $m[1], Liberonda_Privacy_Label::TARGETS ) as $target ) {
				if ( ! Liberonda_Privacy_Settings::page_url( $target ) ) {
					$broken[ $item['id'] ] = $item['title'];
				}
			}
		}
		if ( ! $broken ) {
			return self::$facts->s['items'] ? self::ok( __( 'The links in your consent texts work', 'liberonda-privacy' ) ) : null;
		}
		/* translators: %s: names of consent boxes */
		return self::row( 'warn', __( 'A consent text refers to a page that does not exist', 'liberonda-privacy' ), sprintf( __( 'People cannot read what they are asked about: %s. Publish the document and the link appears by itself.', 'liberonda-privacy' ), self::names( $broken ) ), self::law( 'Art. 7(2) e 13 GDPR', 'Art. 7(2) and 13 GDPR', 'UK GDPR, Art. 7(2) and 13' ), self::page( __( 'Open the documents', 'liberonda-privacy' ), 'liberonda-privacy-documents' ) );
	}

	private static function check_newsletter() {
		if ( 'yes' !== Liberonda_Privacy_Settings::get( 'profile', 'newsletter' ) ) {
			return null;
		}
		if ( self::$facts->items( 'marketing' ) ) {
			return self::ok( __( 'People choose whether to receive your news', 'liberonda-privacy' ) );
		}
		return self::row( 'warn', __( 'You send news but never ask for consent', 'liberonda-privacy' ), __( 'You need a free, recorded yes before sending offers by email. Without it you cannot prove that someone asked for them.', 'liberonda-privacy' ), self::law( 'Art. 130 D.Lgs. 196/2003', 'Art. 13 Directive 2002/58/EC', 'PECR, regulation 22' ), self::page( __( 'Add a consent box', 'liberonda-privacy' ), 'liberonda-privacy-consents' ) );
	}

	/* -------------------------------------------------------------- Shop */

	private static function check_checkout_terms() {
		if ( ! self::$facts->s['shop'] ) {
			return null;
		}
		foreach ( self::$facts->s['items'] as $item ) {
			if ( 'terms' === $item['purpose'] && Liberonda_Privacy_Consents::is_placed( $item, 'woocommerce_checkout' ) ) {
				return self::ok( __( 'Customers accept your terms when they order', 'liberonda-privacy' ) );
			}
		}
		return self::row( 'warn', __( 'Customers do not accept your terms', 'liberonda-privacy' ), __( 'Without acceptance at checkout it is hard to rely on your terms in a dispute, and no proof is kept.', 'liberonda-privacy' ), self::law( 'Art. 12 D.Lgs. 70/2003', 'Art. 10 Directive 2000/31/EC', 'Electronic Commerce Regulations 2002' ), self::auto( __( 'Add it to the checkout', 'liberonda-privacy' ) ) );
	}

	private static function fix_checkout_terms() {
		self::place( 'terms_shop', array( 'woocommerce_checkout' ) );
	}

	private static function check_withdrawal_function() {
		if ( ! self::$facts->s['shop'] || ! self::$facts->to_consumers() || ! ( in_array( self::$facts->regime, array( 'IT', 'EU' ), true ) || self::$facts->reaches_eu() ) ) {
			return null;
		}
		$law = self::law( 'Art. 54-bis Codice del consumo', 'Art. 11a Directive 2011/83/EU', 'Art. 11a Directive 2011/83/EU' );
		if ( ! Liberonda_Privacy_Withdrawal::enabled() && ! Liberonda_Privacy_Withdrawal::shop_function_active() ) {
			return self::row( 'fail', __( 'Customers cannot withdraw online', 'liberonda-privacy' ), __( 'Since 19 June 2026 every online shop selling to consumers in the EU must offer a function to withdraw from the contract, easy to find for the whole period.', 'liberonda-privacy' ), $law, self::auto( __( 'Switch it on', 'liberonda-privacy' ) ) );
		}
		if ( Liberonda_Privacy_Withdrawal::enabled() && Liberonda_Privacy_Withdrawal::shop_function_active() ) {
			return self::row( 'warn', __( 'Two withdrawal functions are on', 'liberonda-privacy' ), __( 'WooCommerce and this plugin both offer one. Keep only one, so customers and requests do not end up in two places.', 'liberonda-privacy' ), $law, self::link( __( 'Open the WooCommerce settings', 'liberonda-privacy' ), admin_url( 'admin.php?page=wc-settings&tab=advanced&section=features' ) ) );
		}
		return self::ok( __( 'Customers can withdraw from an order online', 'liberonda-privacy' ) );
	}

	private static function fix_withdrawal_function() {
		Liberonda_Privacy_Settings::update( 'requests', array( 'withdrawal_enabled' => 1 ) );
	}

	private static function check_order_button() {
		if ( ! self::$facts->s['shop'] || ! self::$facts->to_consumers() || 'OTHER' === self::$facts->regime ) {
			return null;
		}
		$text = Liberonda_Privacy_Order_Button::current();
		if ( Liberonda_Privacy_Order_Button::is_clear( $text ) ) {
			return self::ok( __( 'The order button says that the order must be paid', 'liberonda-privacy' ) );
		}
		return self::row(
			'warn',
			/* translators: %s: button text */
			sprintf( __( 'Check the order button: it says “%s”', 'liberonda-privacy' ), $text ),
			__( 'The last button must make clear that ordering means paying, for example “Buy now” or “Order with obligation to pay”. Otherwise the customer is not bound by the order. We do not recognise this wording: if it is clear in your language, leave it.', 'liberonda-privacy' ),
			self::law( 'Art. 51(2) Codice del consumo', 'Art. 8(2) Directive 2011/83/EU', 'Consumer Contracts Regulations 2013, regulation 14' ),
			/* translators: %s: button text */
			self::auto( sprintf( __( 'Change it to “%s”', 'liberonda-privacy' ), Liberonda_Privacy_Texts::get( 'order_button', Liberonda_Privacy_Languages::owner() ) ) )
		);
	}

	private static function fix_order_button() {
		Liberonda_Privacy_Settings::update( 'general', array( 'order_button' => 1 ) );
	}

	private static function check_guarantee_notice() {
		$f = self::$facts;
		if ( ! $f->s['shop'] || ! $f->to_consumers() || ! $f->sells( 'physical' ) || ! in_array( $f->regime, array( 'IT', 'EU' ), true ) ) {
			return null;
		}
		if ( 'yes' === $f->p['guarantee_notice'] ) {
			return self::ok( __( 'Customers see the official notice on the legal guarantee', 'liberonda-privacy' ) );
		}
		$no = 'no' === $f->p['guarantee_notice'];
		return self::row(
			$no ? 'warn' : 'info',
			__( 'Show the official notice on the legal guarantee', 'liberonda-privacy' ),
			__( 'Since 27 September 2026 shops selling goods must display the European notice on the legal guarantee, in colour and with its fixed design. Download the official file in your language and put it where customers see it before they order. Two more things to show, if they apply: the official label on products the producer guarantees for more than two years, and any delivery option with a lower environmental impact.', 'liberonda-privacy' )
				. ( $no ? '' : ' ' . __( 'We cannot see whether you already did: tell us among the special cases of the terms of sale.', 'liberonda-privacy' ) ),
			self::law( 'Art. 49 Codice del consumo; Regolamento (UE) 2025/1960', 'Directive (EU) 2024/825; Regulation (EU) 2025/1960', '' ),
			self::page( __( 'Open the terms of sale', 'liberonda-privacy' ), 'liberonda-privacy-documents#terms' )
		);
	}

	private static function check_guarantee_period() {
		$f = self::$facts;
		if ( ! $f->s['shop'] || ! $f->to_consumers() || ! $f->sells( 'physical' ) || in_array( $f->country(), Liberonda_Privacy_National::GUARANTEE, true ) ) {
			return null;
		}
		return self::row( 'info', __( 'Confirm how long the legal guarantee lasts in your country', 'liberonda-privacy' ), __( 'We do not know the exact period there, so your terms describe it in general words. Ask a lawyer or a consumer association, then add the period to the section on the guarantee.', 'liberonda-privacy' ), self::law( '', 'Art. 10 Directive (EU) 2019/771', '' ), self::page( __( 'Open the terms of sale', 'liberonda-privacy' ), 'liberonda-privacy-documents#terms' ) );
	}

	/** Germany: the plugin has no such function, and a page that has it cannot always be recognised. */
	private static function check_cancel_button() {
		global $wpdb;
		$f = self::$facts;
		if ( 'DE' !== $f->country() || ! $f->to_consumers() || ! $f->sells( 'subscriptions' ) ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a search for one text in all the pages; must see a page just corrected.
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page','wp_template_part','wp_template','wp_block','nav_menu_item','wp_navigation') AND ( post_content LIKE %s OR post_title LIKE %s ) LIMIT 1", '%Verträge hier kündigen%', '%Verträge hier kündigen%' ) ) ) {
			return self::ok( __( 'Customers find the button to cancel a subscription', 'liberonda-privacy' ) );
		}
		return self::row( 'warn', __( 'Check that subscriptions can be cancelled with a button', 'liberonda-privacy' ), __( 'In Germany every shop with paid subscriptions needs a button “Verträge hier kündigen” that is always easy to reach, a page to confirm and a button “jetzt kündigen”. Liberonda Privacy does not provide it: use a subscription plugin that does. Without it customers can cancel at any time, without notice.', 'liberonda-privacy' ), '§ 312k BGB' );
	}

	private static function check_accessibility() {
		$f = self::$facts;
		if ( ! $f->s['shop'] || ! $f->to_consumers() || ! $f->reaches_eu() || 'yes' === $f->p['small_business'] ) {
			return null;
		}
		if ( '' !== $f->p['accessibility_url'] ) {
			return self::ok( __( 'Your terms link to the page on accessibility', 'liberonda-privacy' ) );
		}
		return self::row(
			'no' === $f->p['small_business'] ? 'warn' : 'info',
			__( 'Explain how accessible your shop is', 'liberonda-privacy' ),
			__( 'Since 28 June 2025 online shops must work for people with disabilities and explain how they do it. Write a page about it and enter its address among the special cases of the terms of sale. Businesses with fewer than 10 people and at most 2 million euros of turnover or total assets are exempt: if you are one, say so there.', 'liberonda-privacy' ),
			self::law( 'Art. 13 Direttiva (UE) 2019/882; D.Lgs. 82/2022', 'Art. 13 Directive (EU) 2019/882', 'Art. 13 Directive (EU) 2019/882' ),
			self::page( __( 'Open the terms of sale', 'liberonda-privacy' ), 'liberonda-privacy-documents#terms' )
		);
	}

	/** Germany only. The mediator that shops in France must name is among the missing details. */
	private static function check_mediator() {
		$f = self::$facts;
		if ( ! $f->s['shop'] || ! $f->to_consumers() || 'DE' !== $f->country() || 'unknown' !== $f->p['adr_takes_part'] ) {
			return null;
		}
		return self::row( 'info', __( 'Say whether you take part in out-of-court dispute resolution for consumers', 'liberonda-privacy' ), __( 'Shops in Germany with more than ten employees must state it in their terms and on the site, also when the answer is no.', 'liberonda-privacy' ), '§ 36 VSBG', self::page( __( 'Open the terms of sale', 'liberonda-privacy' ), 'liberonda-privacy-documents#terms' ) );
	}

	/* ------------------------------------------------ Requests and proof */

	private static function check_requests_page() {
		if ( Liberonda_Privacy_Settings::get( 'requests', 'enabled' ) ) {
			return self::ok( __( 'People can ask for their data online', 'liberonda-privacy' ) );
		}
		return self::row( 'info', __( 'The page for data requests is off', 'liberonda-privacy' ), __( 'People can still write to you, but you have to keep track of the one-month deadline yourself.', 'liberonda-privacy' ), self::law( 'Art. 12 GDPR', 'Art. 12 GDPR', 'UK GDPR, Art. 12' ), self::auto( __( 'Switch it on', 'liberonda-privacy' ) ) );
	}

	private static function fix_requests_page() {
		Liberonda_Privacy_Settings::update( 'requests', array( 'enabled' => 1 ) );
	}

	private static function check_requests_overdue() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- own table; LOOSE is a constant.
		$late = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN ('new','in_progress','extended') AND due_at < %s AND NOT " . Liberonda_Privacy_Requests::LOOSE, Liberonda_Privacy_Requests::table(), current_time( 'mysql', true ) ) );
		if ( ! $late ) {
			return self::ok( __( 'No request is past its deadline', 'liberonda-privacy' ) );
		}
		return self::row(
			'fail',
			/* translators: %d: number of requests */
			sprintf( _n( '%d request is past its deadline', '%d requests are past their deadline', $late, 'liberonda-privacy' ), $late ),
			__( 'Answer now, even briefly, and explain the delay.', 'liberonda-privacy' ),
			self::law( 'Art. 12(3) GDPR; art. 56 Codice del consumo', 'Art. 12(3) GDPR; Art. 13 Directive 2011/83/EU', 'UK GDPR, Art. 12(3)' ),
			self::page( __( 'Open the requests', 'liberonda-privacy' ), 'liberonda-privacy-requests' )
		);
	}

	private static function check_proof() {
		if ( Liberonda_Privacy_Settings::get( 'general', 'log_enabled' ) ) {
			return self::ok( __( 'Consent choices are recorded', 'liberonda-privacy' ) );
		}
		return self::row( 'warn', __( 'Cookie choices are not recorded', 'liberonda-privacy' ), __( 'If someone complains, you must be able to prove what they chose and when.', 'liberonda-privacy' ), self::law( 'Art. 7(1) GDPR', 'Art. 7(1) GDPR', 'UK GDPR, Art. 7(1)' ), self::auto( __( 'Record them', 'liberonda-privacy' ) ) );
	}

	private static function fix_proof() {
		Liberonda_Privacy_Settings::update( 'general', array( 'log_enabled' => 1 ) );
	}

	/** Fields where 0 means "keep for ever": { group: [key] }. */
	private static function endless() {
		$out = array();
		foreach ( array( 'general' => array( 'log_retention_days', 'records_retention_days' ), 'requests' => array( 'retention_days' ) ) as $group => $keys ) {
			foreach ( $keys as $key ) {
				if ( ! Liberonda_Privacy_Settings::get( $group, $key ) ) {
					$out[ $group ][] = $key;
				}
			}
		}
		return $out;
	}

	/** How many records the recommended periods would delete at once. */
	private static function expired() {
		global $wpdb;
		$rules = array(
			'log_retention_days'     => array( Liberonda_Privacy_Logger::table_name(), 'consent_date', false ),
			'records_retention_days' => array( Liberonda_Privacy_Records::table(), 'created_at', true ),
			'retention_days'         => array( Liberonda_Privacy_Requests::table(), 'closed_at', true ),
		);
		$n = 0;
		foreach ( self::endless() as $group => $keys ) {
			foreach ( $keys as $key ) {
				list( $table, $column, $utc ) = $rules[ $key ];
				$before = ( $utc ? time() : (int) current_time( 'timestamp' ) ) - Liberonda_Privacy_Schema::defaults( $group )[ $key ] * DAY_IN_SECONDS; // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp -- this log is kept in site time.
				$n += (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE %i < %s', $table, $column, gmdate( 'Y-m-d H:i:s', $before ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own tables.
			}
		}
		return $n;
	}

	private static function check_retention() {
		if ( ! self::endless() ) {
			return self::ok( __( 'Old records are deleted by themselves', 'liberonda-privacy' ) );
		}
		$n    = self::expired();
		/* translators: %s: number of records */
		$more = $n ? ' ' . sprintf( _n( 'With the recommended periods, %s older record is deleted for good within a day.', 'With the recommended periods, %s older records are deleted for good within a day.', $n, 'liberonda-privacy' ), number_format_i18n( $n ) ) : '';
		return self::row( 'warn', __( 'Some records are kept for ever', 'liberonda-privacy' ), __( 'Personal data may only be kept as long as it is needed, and the privacy policy must say for how long.', 'liberonda-privacy' ) . $more, self::law( 'Art. 5(1)(e) GDPR', 'Art. 5(1)(e) GDPR', 'UK GDPR, Art. 5(1)(e)' ), self::auto( __( 'Use the recommended periods', 'liberonda-privacy' ) ) );
	}

	private static function fix_retention() {
		foreach ( self::endless() as $group => $keys ) {
			Liberonda_Privacy_Settings::update( $group, array_intersect_key( Liberonda_Privacy_Schema::defaults( $group ), array_flip( $keys ) ) );
		}
	}

	/** How long orders are kept decides a sentence of the privacy policy, and depends on the tax law of the country. */
	private static function check_order_retention() {
		$f = self::$facts;
		if ( ! $f->s['shop'] || isset( Liberonda_Privacy_National::ORDERS[ $f->country() ] ) || ! empty( $f->p['retention']['orders'] ) ) {
			return null;
		}
		return self::row( 'info', __( 'Confirm how long you keep orders', 'liberonda-privacy' ), __( 'The law on invoices of your country decides it, and we do not know that period. Ask your accountant and enter it among the periods of the privacy policy.', 'liberonda-privacy' ), self::law( '', 'Art. 13(2)(a) GDPR', '' ), self::page( __( 'Open the privacy policy', 'liberonda-privacy' ), 'liberonda-privacy-documents#privacy' ) );
	}

	/* -------------------------------------------------------------- Site */

	private static function check_https() {
		if ( self::$facts->s['https'] ) {
			return self::ok( __( 'The connection is encrypted', 'liberonda-privacy' ) );
		}
		$fix = self::link( __( 'Open Site Health', 'liberonda-privacy' ), admin_url( 'site-health.php' ) );
		if ( in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) || preg_match( '/^(localhost|127\.|\[::1\])|\.(test|local|localhost)$/', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			return self::row( 'info', __( 'This test site has no encrypted connection', 'liberonda-privacy' ), __( 'That is fine here. The public site must use https.', 'liberonda-privacy' ), '', $fix );
		}
		return self::row( 'fail', __( 'The connection is not encrypted', 'liberonda-privacy' ), __( 'What people write in your forms can be read on the way. Ask your hosting company for a certificate: it is usually free.', 'liberonda-privacy' ), self::law( 'Art. 32 GDPR', 'Art. 32 GDPR', 'UK GDPR, Art. 32' ), $fix );
	}

	/** Judged from the administrator's own request. */
	private static function check_proxy() {
		if ( ! Liberonda_Privacy_Scanner::is_proxy_undeclared() ) {
			return null;
		}
		return self::row( 'warn', __( 'All visitors seem to have the same address', 'liberonda-privacy' ), __( 'Your site is behind a proxy, a cache or a protection service that hides who is visiting. The limits against abuse then count all visitors together and may stop real ones, and some cookie choices are not recorded. Ask your hosting company to pass the address of the visitor on to the site.', 'liberonda-privacy' ), '', self::link( __( 'Open Site Health', 'liberonda-privacy' ), admin_url( 'site-health.php' ) ) );
	}

	private static function check_tables() {
		$missing = Liberonda_Privacy_Site_Health::missing_tables();
		if ( ! $missing ) {
			return null;
		}
		/* translators: %s: names of database tables */
		return self::row( 'fail', __( 'A part of the database is missing', 'liberonda-privacy' ), sprintf( __( 'Proofs or requests cannot be stored. Missing: %s. If you moved the site, these tables were left out of the copy.', 'liberonda-privacy' ), self::names( $missing ) ), '', self::auto( __( 'Create them again', 'liberonda-privacy' ) ) );
	}

	private static function fix_tables() {
		foreach ( Liberonda_Privacy_Core::TABLE_OWNERS as $class ) {
			call_user_func( array( $class, 'install' ) );
		}
		return true;
	}

	/** Old proofs are deleted, and reminders leave, only if the tasks of WordPress run. */
	private static function check_cron() {
		$next = wp_next_scheduled( 'liberonda_privacy_daily_event' );
		if ( ! $next || $next > time() - 2 * DAY_IN_SECONDS ) {
			return null;
		}
		return self::row( 'warn', __( 'The daily maintenance does not run', 'liberonda-privacy' ), __( 'Old proofs are not deleted and reminders about requests do not leave. WordPress starts these tasks when somebody visits the site, or your host does it. Ask your hosting company to check the scheduled tasks (cron) of WordPress.', 'liberonda-privacy' ), '', self::link( __( 'Open Site Health', 'liberonda-privacy' ), admin_url( 'site-health.php' ) ) );
	}

	/** Only when a cache refused: visitors would go on getting old pages. */
	private static function check_cache_plugin() {
		$last = Liberonda_Privacy_Caches::last();
		$bad  = isset( $last['caches'] ) ? wp_list_pluck( wp_list_filter( $last['caches'], array( 'ok' => false ) ), 'name' ) : array();
		if ( ! $bad ) {
			return null;
		}
		/* translators: %s: names of cache plugins */
		return self::row( 'warn', __( 'A cache could not be emptied', 'liberonda-privacy' ), sprintf( __( 'After your last change, %s did not drop the stored pages, so visitors may still get the old ones. Empty it by hand in its own settings.', 'liberonda-privacy' ), self::names( $bad ) ), '', self::auto( __( 'Try again', 'liberonda-privacy' ) ) );
	}

	private static function fix_cache_plugin() {
		Liberonda_Privacy_Caches::purge();
		return true;
	}

	private static function check_other_plugins() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$found = array();
		foreach ( get_plugins() as $file => $data ) {
			// Judged by its own name; signalling helpers such as a shared consent API do not show banners.
			if ( LIBERONDA_PRIVACY_PLUGIN_BASENAME !== $file && is_plugin_active( $file ) && preg_match( '/cookie|gdpr|ccpa|\bconsent\b/i', $data['Name'] ) && ! preg_match( '/\bAPI\b/', $data['Name'] ) ) {
				$found[] = $data['Name'];
			}
		}
		$fix = self::link( __( 'Open the plugins', 'liberonda-privacy' ), admin_url( 'plugins.php' ) );
		// Then those known by the files or the code of their maker.
		foreach ( self::CONSENT_TOOLS as $slug ) {
			$s = Liberonda_Privacy_Services::get( $slug );
			if ( ! $s ) {
				continue;
			}
			$files = array_filter( $s['plugins'], 'is_plugin_active' );
			if ( $files ) {
				$known = get_plugins();
				$named = array_filter( $files, function ( $file ) use ( $known, $found ) {
					return isset( $known[ $file ] ) && in_array( $known[ $file ]['Name'], $found, true );
				} );
				if ( ! $named ) {
					$found[] = $s['name'];
				}
			} elseif ( $s['active'] && in_array( $s['source'], array( 'scan', 'page' ), true ) && ( 'iubenda' !== $slug || self::has_inline( $slug ) ) ) {
				$fix     = $found ? $fix : self::page( __( 'See the service', 'liberonda-privacy' ), 'liberonda-privacy-services' );
				$found[] = $s['name'];
			}
		}
		if ( ! $found ) {
			return self::ok( __( 'No other plugin manages cookies', 'liberonda-privacy' ) );
		}
		/* translators: %s: names of plugins and services */
		return self::row( 'warn', __( 'Another tool seems to manage cookies too', 'liberonda-privacy' ), sprintf( __( 'Two banners confuse visitors, and one may let through what the other blocks. Keep only one of them: %s.', 'liberonda-privacy' ), self::names( $found ) ), '', $fix );
	}

	/** Whether the scan met the code of a service written in a page, and not only its address. */
	private static function has_inline( $slug ) {
		return (bool) wp_list_filter( Liberonda_Privacy_Scanner::findings(), array( 'type' => 'script', 'value' => $slug, 'service' => $slug ) );
	}

	private static function check_processors() {
		$names = array_filter( array( self::$facts->p['hosting_name'] ) );
		foreach ( self::$facts->services() as $s ) {
			if ( ! empty( $s['country'] ) && ! empty( $s['provider'] ) ) {
				$names[] = $s['provider'];
			}
		}
		if ( ! $names ) {
			return null;
		}
		return self::row(
			'info',
			__( 'Have an agreement with those who handle data for you', 'liberonda-privacy' ),
			/* translators: %s: names of companies */
			sprintf( __( 'Companies that use personal data on your behalf need a data processing agreement with you. Most have one ready in your account or in their terms: accept it and keep a copy. Those that use the data for their own purposes need other terms. Check yours: %s.', 'liberonda-privacy' ), rtrim( self::names( $names ), '.' ) ),
			self::law( 'Art. 26 e 28 GDPR', 'Art. 26 and 28 GDPR', 'UK GDPR, Art. 26 and 28' )
		);
	}

	private static function check_beyond_checks() {
		return self::row( 'info', __( 'What only you can check', 'liberonda-privacy' ), __( 'No plugin can guarantee that you follow the law. Make sure that only the right people can open the data you keep, that you keep a register of processing where required, and that you know what to do if data is lost or stolen. For anything unusual ask a lawyer.', 'liberonda-privacy' ), self::law( 'Art. 24, 30, 32 e 33 GDPR', 'Art. 24, 30, 32 and 33 GDPR', 'UK GDPR, Art. 24, 30, 32 and 33' ) );
	}
}
