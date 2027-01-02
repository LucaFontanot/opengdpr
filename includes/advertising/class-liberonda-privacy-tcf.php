<?php
/**
 * Signal of IAB Europe (Transparency and Consent Framework 2.4).
 *
 * Only a registered consent platform may send it. So it is off, and starts only
 * with the number of a platform that is in the public list and that the owner
 * declares to be theirs. With it a window of its own replaces the notice: the
 * visitor chooses purposes, vendors and special features, and nothing is
 * deduced from the four categories.
 *
 * The page carries the stub and the numbers; tcf.js does the rest.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_TCF {

	const FIELDS = array( 'tcf', 'tcf_cmp_id', 'tcf_cmp_version', 'tcf_confirmed', 'tcf_vendors' );

	/** Read on every page: { cmp_id, cmp_name, version, policy, fetched, set, vendors, gone }. */
	const STATE = 'liberonda_privacy_tcf_state';

	/** Services of the library that are also vendors of the list. */
	const VENDORS = array(
		'google-ads'        => 755,
		'google-adsense'    => 755,
		'google-ad-manager' => 755,
		'microsoft-ads'     => 1126,
		'amazon-ads'        => 793,
		'criteo'            => 91,
		'taboola'           => 42,
		'outbrain'          => 164,
		'linkedin-insight'  => 804,
		'tiktok-pixel'      => 986,
		'teads'             => 132,
		'adroll'            => 130,
		'awin'              => 907,
		'the-trade-desk'    => 21,
	);

	public static function init() {
		add_filter( 'liberonda_privacy_texts_catalog', array( __CLASS__, 'texts' ) );
		add_filter( 'liberonda_privacy_gate_script', array( __CLASS__, 'stub' ), 4 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 4 );
		add_filter( 'liberonda_privacy_document_sections', array( __CLASS__, 'section' ), 10, 3 );
		add_action( 'liberonda_privacy_daily_event', array( __CLASS__, 'daily' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/* ------------------------------------------------------------ State */

	private static function state() {
		$s = get_option( self::STATE, array() );
		return ( is_array( $s ) ? $s : array() ) + array( 'cmp_id' => 0, 'cmp_name' => '', 'version' => 0, 'policy' => 0, 'fetched' => 0, 'set' => '', 'vendors' => array(), 'gone' => array() );
	}

	/** Why the signal does not run although the owner wants it; '' when it does. */
	private static function problem() {
		$a = Liberonda_Privacy_Settings::get( 'advertising' );
		$s = self::state();
		if ( ! $a['tcf_confirmed'] || $a['tcf_cmp_id'] < 2 || (int) $s['cmp_id'] !== $a['tcf_cmp_id'] ) {
			return __( 'The number of the consent platform has not been verified. Save it again.', 'liberonda-privacy' );
		}
		if ( $s['fetched'] < time() - Liberonda_Privacy_GVL::TOO_OLD ) {
			return __( 'The list of vendors is too old. Until it can be downloaded, visitors see the ordinary notice.', 'liberonda-privacy' );
		}
		return $s['vendors'] ? '' : __( 'No vendor has been chosen.', 'liberonda-privacy' );
	}

	public static function on() {
		return Liberonda_Privacy_Advertising::get( 'tcf' ) && Liberonda_Privacy_Settings::get( 'general', 'enabled' ) && '' === self::problem();
	}

	/** Write what the pages need, after a change of the list or of the choice. */
	private static function settle( $cmp_name = null ) {
		$a      = Liberonda_Privacy_Settings::get( 'advertising' );
		$old    = self::state();
		$stored = Liberonda_Privacy_GVL::stored();
		$list   = Liberonda_Privacy_GVL::vendors( $a['tcf_vendors'] );
		$new    = array(
			'cmp_id'   => null === $cmp_name ? $old['cmp_id'] : $a['tcf_cmp_id'],
			'cmp_name' => null === $cmp_name ? $old['cmp_name'] : $cmp_name,
			'version'  => $stored ? $stored['version'] : 0,
			'policy'   => $stored ? $stored['policy'] : 0,
			'fetched'  => $stored ? $stored['fetched'] : 0,
			'set'      => Liberonda_Privacy_GVL::mark( $list ),
			'vendors'  => array_map( 'intval', array_keys( $list ) ),
			'gone'     => array_values( array_diff( array_map( 'absint', $a['tcf_vendors'] ), array_keys( $list ) ) ),
		);
		update_option( self::STATE, $new );
		// Pages in a cache carry the old mark.
		if ( $new['set'] !== $old['set'] || $new['cmp_id'] !== $old['cmp_id'] ) {
			Liberonda_Privacy_Blocker::schedule_purge();
		}
	}

	public static function daily() {
		if ( Liberonda_Privacy_Advertising::get( 'tcf' ) ) {
			$stored = Liberonda_Privacy_GVL::stored();
			if ( ! $stored || $stored['until'] <= time() ) {
				Liberonda_Privacy_GVL::refresh();
				self::settle();
			}
		}
	}

	/* ------------------------------------------------------- In the page */

	private static function shown() {
		return self::on() && Liberonda_Privacy_Blocker::runs() && ! Liberonda_Privacy_Public::is_preview() && ! Liberonda_Privacy_Scanner::is_probe();
	}

	/** Scripts of adverts may ask before anything else has loaded: the stub keeps their questions. */
	public static function stub( $js ) {
		return self::shown() ? $js . Liberonda_Privacy_Advertising::inline( 'tcf-stub.js' ) : $js;
	}

	/** Before consent.js, which leaves its windows to this script. */
	public static function enqueue() {
		if ( ! self::shown() ) {
			return;
		}
		$a      = Liberonda_Privacy_Settings::get( 'advertising' );
		$s      = self::state();
		$locale = Liberonda_Privacy_Languages::current();
		$lang   = Liberonda_Privacy_Language::code( $locale );
		$texts  = array();
		foreach ( array_keys( self::texts( array() ) ) as $key ) {
			$texts[ $key ] = Liberonda_Privacy_Texts::get( $key, $locale );
		}
		$country = strtoupper( (string) Liberonda_Privacy_Settings::get( 'profile', 'country' ) );
		wp_enqueue_script( 'liberonda_privacy_tcf', Liberonda_Privacy_Advertising::asset( 'tcf.js' ), array(), LIBERONDA_PRIVACY_VERSION, array( 'strategy' => 'defer', 'in_footer' => false ) );
		wp_add_inline_script( 'liberonda_privacy_tcf', 'window.liberondaPrivacyTcf=' . Liberonda_Privacy_Public::json( array(
			'cmp'     => $a['tcf_cmp_id'],
			'release' => $a['tcf_cmp_version'],
			// Country of the site; AA is the code for unknown.
			'country' => preg_match( '/^[A-Z]{2}$/', $country ) ? $country : 'AA',
			'set'     => $s['set'],
			'count'   => count( $s['vendors'] ),
			'list'    => add_query_arg( array( 'v' => $s['set'], 'lang' => $lang ), rest_url( Liberonda_Privacy_REST::NS . '/tcf/vendors' ) ),
			'links'   => (object) array_filter( array_intersect_key( self::VENDORS, Liberonda_Privacy_Services::active() ), function ( $id ) use ( $s ) {
				return in_array( $id, $s['vendors'], true );
			} ),
			'css'     => add_query_arg( 'ver', LIBERONDA_PRIVACY_VERSION, Liberonda_Privacy_Advertising::asset( 'tcf.css' ) ),
			'texts'   => $texts,
		) ) . ';', 'before' );
	}

	public static function texts( $c ) {
		$t = function ( $label, $en, $it ) {
			return array( 'section' => 'tcf', 'label' => $label, 'en' => $en, 'it' => $it );
		};
		return $c + array(
			'tcf_title'        => $t( 'Title', 'We ask for your consent', 'Chiediamo il tuo consenso' ),
			'tcf_intro'        => $t( 'First screen: who and what', 'We and {vendors} store information on your device, such as cookies, or read it there. We process personal data, such as unique identifiers, your IP address and the pages you visit, for these purposes:', 'Noi e {vendors} archiviamo informazioni sul tuo dispositivo, come i cookie, o le leggiamo. Trattiamo dati personali, come identificativi univoci, il tuo indirizzo IP e le pagine che visiti, per queste finalità:' ),
			'tcf_vendor_link'  => $t( 'First screen: link to the vendors', '{n} vendors', '{n} fornitori' ),
			'tcf_interest_note' => $t( 'First screen: legitimate interest', 'Some vendors do not ask for consent and rely on their legitimate interest. You can object:', 'Alcuni fornitori non chiedono il consenso e si basano sul loro legittimo interesse. Puoi opporti:' ),
			'tcf_object_link'  => $t( 'First screen: link to object', 'choose or object', 'scegli od opponiti' ),
			'tcf_scope'        => $t( 'First screen: where it counts', 'Your choice counts only for this site. You can change it or withdraw your consent at any time with the button or the link “{link}” on every page.', 'La tua scelta vale solo per questo sito. Puoi cambiarla o ritirare il consenso quando vuoi con il pulsante o il link “{link}” presente in ogni pagina.' ),
			'tcf_details'      => $t( 'Title of the second screen', 'Purposes and vendors', 'Finalità e fornitori' ),
			'tcf_purposes'     => $t( 'Purposes', 'Purposes', 'Finalità' ),
			'tcf_special_features' => $t( 'Special features', 'Special features, only if you agree', 'Funzioni particolari, solo se accetti' ),
			'tcf_special_purposes' => $t( 'Special purposes', 'Special purposes, always active', 'Finalità particolari, sempre attive' ),
			'tcf_features'     => $t( 'Features', 'Features they use', 'Funzioni che usano' ),
			'tcf_vendors'      => $t( 'Vendors', 'Vendors', 'Fornitori' ),
			'tcf_others'       => $t( 'Services outside the framework', 'Other services of this site', 'Altri servizi di questo sito' ),
			'tcf_others_note'  => $t( 'Services outside the framework: note', 'These services do not take part in the framework of IAB Europe.', 'Questi servizi non partecipano al sistema di IAB Europe.' ),
			'tcf_consent'      => $t( 'Switch: consent', 'Consent', 'Consenso' ),
			'tcf_interest'     => $t( 'Switch: legitimate interest', 'Legitimate interest', 'Legittimo interesse' ),
			'tcf_used_by'      => $t( 'Vendors of a purpose', 'Vendors: {n}', 'Fornitori: {n}' ),
			'tcf_more'         => $t( 'Open the details', 'More details', 'Più dettagli' ),
			'tcf_examples'     => $t( 'Examples', 'Examples', 'Esempi' ),
			'tcf_kept'         => $t( 'How long the choice is kept', 'We remember your choice for {days} days in this browser. It does not cover the special purposes, which need no consent.', 'Ricordiamo la tua scelta per {days} giorni in questo browser. Non riguarda le finalità particolari, che non richiedono consenso.' ),
			'tcf_data'         => $t( 'Vendor: data', 'Data it uses', 'Dati che usa' ),
			'tcf_days'         => $t( 'Vendor: retention', 'days: {days}', 'giorni: {days}' ),
			'tcf_retention'    => $t( 'Vendor: retention, title', 'Keeps the data for', 'Conserva i dati per' ),
			'tcf_cookies'      => $t( 'Vendor: cookies', 'Cookies last up to {days} days.', 'I cookie durano al massimo {days} giorni.' ),
			'tcf_renews'       => $t( 'Vendor: cookies are renewed', 'The time starts again when you come back.', 'La durata riparte quando torni.' ),
			'tcf_storage'      => $t( 'Vendor: other storage', 'It also stores information in other ways.', 'Archivia informazioni anche in altri modi.' ),
			'tcf_claim'        => $t( 'Vendor: link on legitimate interest', 'Its legitimate interest', 'Il suo legittimo interesse' ),
			'tcf_storage_link' => $t( 'Vendor: link on storage', 'Details on storage', 'Dettagli sull’archiviazione' ),
			'tcf_back'         => $t( 'Button: back', 'Back', 'Indietro' ),
		);
	}

	/** The policies ask to name the consent platform. */
	public static function section( $sections, $type, $locale ) {
		if ( 'cookie' !== $type || ! self::on() ) {
			return $sections;
		}
		$s          = self::state();
		$it         = 'it' === Liberonda_Privacy_Language::code( $locale );
		$sections[] = array(
			'id'       => 'tcf',
			'title'    => $it ? 'Pubblicità e IAB Europe' : 'Advertising and IAB Europe',
			'body'     => '<p>' . esc_html( sprintf( $it
				? 'Questo sito partecipa al Transparency & Consent Framework di IAB Europe e ne applica specifiche e regole. La piattaforma di consenso è %1$s, numero %2$d. L’elenco dei fornitori e delle finalità è nella finestra delle preferenze.'
				: 'This site takes part in the Transparency & Consent Framework of IAB Europe and applies its specifications and policies. The consent platform is %1$s, number %2$d. The list of vendors and purposes is in the preferences window.', $s['cmp_name'], $s['cmp_id'] ) ) . '</p>',
			'required' => true,
			'enabled'  => true,
		);
		return $sections;
	}

	/* -------------------------------------------------------------- REST */

	public static function routes() {
		// Public: the window of every visitor asks for it. Only the public list of the chosen vendors, limited per address.
		Liberonda_Privacy_REST::open( 'GET', '/tcf/vendors', array( __CLASS__, 'rest_vendors' ) );
		Liberonda_Privacy_REST::admin( 'GET', '/tcf', array( __CLASS__, 'rest_state' ) );
		Liberonda_Privacy_REST::admin( 'POST', '/tcf', array( __CLASS__, 'rest_save' ) );
		Liberonda_Privacy_REST::admin( 'POST', '/tcf/refresh', array( __CLASS__, 'rest_refresh' ) );
	}

	/** The chosen vendors for the window. The same for everybody, so caches may keep it. */
	public static function rest_vendors( WP_REST_Request $r ) {
		if ( ! Liberonda_Privacy_REST::throttle( 'vendors', 1000 ) ) {
			return new WP_Error( 'liberonda_privacy_slow_down', 'Too many requests.', array( 'status' => 429 ) );
		}
		if ( ! self::on() ) {
			return new WP_Error( 'liberonda_privacy_tcf_off', 'Not available.', array( 'status' => 404 ) );
		}
		$s    = self::state();
		$lang = is_string( $r['lang'] ) && preg_match( '/^[a-z]{2,3}$/', $r['lang'] ) ? $r['lang'] : 'en';
		$lang = in_array( $lang, array_map( array( 'Liberonda_Privacy_Language', 'code' ), Liberonda_Privacy_Texts::locales() ), true ) ? $lang : 'en';
		$key  = 'liberonda_privacy_tcf_' . md5( $s['set'] . $s['version'] . $lang );
		$data = get_transient( $key );
		if ( ! is_array( $data ) ) {
			$data = Liberonda_Privacy_GVL::reduced( $s['vendors'], $lang );
			if ( ! $data ) {
				return new WP_Error( 'liberonda_privacy_tcf_off', 'Not available.', array( 'status' => 404 ) );
			}
			set_transient( $key, $data, DAY_IN_SECONDS );
		}
		$answer = new WP_REST_Response( array( 'set' => $s['set'] ) + $data );
		$answer->header( 'Cache-Control', $r['v'] === $s['set'] ? 'public, max-age=86400' : 'no-store' );
		return $answer;
	}

	/** Short version for the page "Advertising". */
	public static function payload() {
		$a = Liberonda_Privacy_Settings::get( 'advertising' );
		$s = self::state();
		return array(
			'wanted'      => (bool) $a['tcf'],
			'on'          => self::on(),
			'problem'     => $a['tcf'] ? self::problem() : '',
			'cmp_id'      => $a['tcf_cmp_id'],
			'cmp_name'    => $s['cmp_name'],
			'cmp_version' => $a['tcf_cmp_version'],
			'confirmed'   => (bool) $a['tcf_confirmed'],
			'count'       => count( $s['vendors'] ),
			'version'     => $s['version'],
			'fetched'     => $s['fetched'] ? wp_date( 'c', $s['fetched'] ) : '',
			'gone'        => count( $s['gone'] ),
		);
	}

	/** With all the names of the list, for choosing. */
	public static function rest_state() {
		$all  = Liberonda_Privacy_Advertising::get( 'tcf' ) ? Liberonda_Privacy_GVL::all() : array();
		$rows = array();
		foreach ( $all ? $all['vendors'] : array() as $v ) {
			$rows[] = array( 'id' => $v['id'], 'name' => $v['name'] );
		}
		usort( $rows, function ( $x, $y ) {
			return strcasecmp( $x['name'], $y['name'] );
		} );
		return self::payload() + array(
			'vendors'   => $rows,
			'chosen'    => self::state()['vendors'],
			'suggested' => array_values( array_unique( array_intersect_key( self::VENDORS, Liberonda_Privacy_Services::active() ) ) ),
		);
	}

	public static function rest_save( WP_REST_Request $r ) {
		$in = (array) $r->get_json_params();
		if ( empty( $in['on'] ) ) {
			Liberonda_Privacy_Settings::update( 'advertising', array( 'tcf' => 0, 'tcf_confirmed' => 0 ) );
			Liberonda_Privacy_GVL::forget();
			update_option( self::STATE, array() );
			Liberonda_Privacy_Blocker::schedule_purge();
			return self::rest_state();
		}
		$a  = Liberonda_Privacy_Settings::get( 'advertising' );
		$id = isset( $in['cmp_id'] ) && is_scalar( $in['cmp_id'] ) && preg_match( '/^\d{1,4}$/', trim( (string) $in['cmp_id'] ) ) ? (int) $in['cmp_id'] : 0;
		// 0 is nobody and 1 belongs to platforms without registration.
		if ( $id < 2 || $id > 4095 ) {
			return new WP_Error( 'liberonda_privacy_cmp', __( 'Check the highlighted fields.', 'liberonda-privacy' ), array( 'status' => 400, 'fields' => array( 'cmp_id' => __( 'Type the number that IAB Europe gave you.', 'liberonda-privacy' ) ) ) );
		}
		if ( empty( $in['confirmed'] ) ) {
			return new WP_Error( 'liberonda_privacy_cmp', __( 'Confirm that the registration is yours.', 'liberonda-privacy' ), array( 'status' => 400, 'fields' => array( 'confirmed' => __( 'Confirm that the registration is yours.', 'liberonda-privacy' ) ) ) );
		}
		$name = null;
		if ( (int) self::state()['cmp_id'] !== $id || ! $a['tcf'] ) {
			$name = Liberonda_Privacy_GVL::platform( $id );
			if ( is_wp_error( $name ) ) {
				return $name;
			}
		}
		$stored = Liberonda_Privacy_GVL::stored();
		if ( ! $stored || $stored['until'] <= time() ) {
			$got = Liberonda_Privacy_GVL::refresh();
			if ( is_wp_error( $got ) && ! $stored ) {
				return $got;
			}
		}
		$vendors = isset( $in['vendors'] ) && is_array( $in['vendors'] ) ? $in['vendors'] : $a['tcf_vendors'];
		Liberonda_Privacy_Settings::update( 'advertising', array(
			'tcf'             => 1,
			'tcf_cmp_id'      => $id,
			'tcf_cmp_version' => isset( $in['cmp_version'] ) ? $in['cmp_version'] : $a['tcf_cmp_version'],
			'tcf_confirmed'   => 1,
			'tcf_vendors'     => array_map( 'strval', array_filter( array_map( 'absint', array_filter( $vendors, 'is_scalar' ) ) ) ),
		) );
		self::settle( $name );
		return self::rest_state();
	}

	public static function rest_refresh() {
		if ( ! Liberonda_Privacy_Advertising::get( 'tcf' ) ) {
			return new WP_Error( 'liberonda_privacy_tcf_off', __( 'Switch the signal on first.', 'liberonda-privacy' ), array( 'status' => 400 ) );
		}
		$got = Liberonda_Privacy_GVL::refresh();
		self::settle();
		return is_wp_error( $got ) ? $got : self::rest_state();
	}
}
