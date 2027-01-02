<?php
/**
 * Everything the documents need to know, gathered in one place.
 *
 * What can be read from the site is read from the site (shop, payment methods,
 * forms, services, consent items). The rest comes from the business profile.
 * The object also carries the writing helpers used by the document classes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Facts {

	const EU  = array( 'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK' );
	const EEA = array( 'IS', 'LI', 'NO' );

	/** Countries with an adequacy decision that covers private organisations. */
	const ADEQUATE = array( 'AD', 'AR', 'BR', 'CA', 'CH', 'FO', 'GB', 'GG', 'IL', 'IM', 'JE', 'JP', 'KR', 'NZ', 'UY' );

	/** The same for the United Kingdom, which decides for itself. */
	const ADEQUATE_UK = array( 'AD', 'AR', 'CA', 'CH', 'FO', 'GG', 'GI', 'IL', 'IM', 'JE', 'JP', 'KR', 'NZ', 'UY' );

	/** Names used most often, in Italian and English, so that the text does not depend on a PHP extension. */
	const PAIRS = array(
		'AT' => 'Austria|Austria', 'AU' => 'Australia|Australia', 'BE' => 'Belgio|Belgium', 'BG' => 'Bulgaria|Bulgaria', 'BR' => 'Brasile|Brazil', 'CA' => 'Canada|Canada', 'CH' => 'Svizzera|Switzerland', 'CN' => 'Cina|China', 'CY' => 'Cipro|Cyprus', 'CZ' => 'Repubblica Ceca|Czech Republic', 'DE' => 'Germania|Germany', 'DK' => 'Danimarca|Denmark', 'EE' => 'Estonia|Estonia', 'ES' => 'Spagna|Spain', 'FI' => 'Finlandia|Finland', 'FR' => 'Francia|France', 'GB' => 'Regno Unito|United Kingdom', 'GR' => 'Grecia|Greece', 'HR' => 'Croazia|Croatia', 'HU' => 'Ungheria|Hungary', 'IE' => 'Irlanda|Ireland', 'IL' => 'Israele|Israel', 'IN' => 'India|India', 'IS' => 'Islanda|Iceland', 'IT' => 'Italia|Italy', 'JP' => 'Giappone|Japan', 'KR' => 'Corea del Sud|South Korea', 'LI' => 'Liechtenstein|Liechtenstein', 'LT' => 'Lituania|Lithuania', 'LU' => 'Lussemburgo|Luxembourg', 'LV' => 'Lettonia|Latvia', 'MT' => 'Malta|Malta', 'NL' => 'Paesi Bassi|Netherlands', 'NO' => 'Norvegia|Norway', 'NZ' => 'Nuova Zelanda|New Zealand', 'PL' => 'Polonia|Poland', 'PT' => 'Portogallo|Portugal', 'RO' => 'Romania|Romania', 'RU' => 'Russia|Russia', 'SE' => 'Svezia|Sweden', 'SG' => 'Singapore|Singapore', 'SI' => 'Slovenia|Slovenia', 'SK' => 'Slovacchia|Slovakia', 'SM' => 'San Marino|San Marino', 'US' => 'Stati Uniti|United States', 'VA' => 'Città del Vaticano|Vatican City',
	);

	/** Months; the owner can change each value in the profile. */
	const RETENTION = array(
		'logs'     => 12,
		'contact'  => 24,
		'orders'   => 120, // The usual one; Liberonda_Privacy_National::ORDERS has those of single countries.
		'jobs'     => 12,
		'bookings' => 24,
		'requests' => 60,
	);

	/** @var array Profile values. */
	public $p;

	/** @var array Facts read from the site. */
	public $s;

	/** @var string */
	public $locale;

	/** @var string Language the document is written in, such as 'it' or 'de'. */
	public $lang;

	/** @var string Law that applies to the seller: 'IT', 'EU', 'UK' or 'OTHER'. */
	public $regime;

	/** @var string Country, or state, of the readers of this edition; '' in the general document. */
	public $reader = '';

	private static $site = null;

	/** Facts written word for word in the documents, so the owner can find them in the preview. */
	const VISIBLE = array( 'company', 'address', 'postcode', 'city', 'province', 'vat', 'tax_code', 'register', 'share_capital', 'email', 'pec', 'phone', 'dpo_name', 'dpo_email', 'eu_rep', 'hosting_name', 'marketing_partners', 'returns_address', 'adr_name', 'adr_address', 'bulky_amount', 'legal_rep', 'supervisor', 'profession_title', 'profession_body' );

	/** Characters that enclose a fact until spans() turns them into elements. They never occur in real text. */
	const OPEN  = "\u{E000}";
	const NAMED = "\u{E001}";
	const CLOSE = "\u{E002}";

	/** @var bool Mark the facts: only while the preview for the administrator is written. */
	public static $mark = false;

	public static function init() {
		add_filter( 'liberonda_privacy_schema', array( __CLASS__, 'schema' ) );
	}

	public static function schema( $groups ) {
		$groups['profile'] += array(
			'newsletter'          => array( 'enum', 'auto', array( 'auto', 'yes', 'no' ) ),
			'newsletter_tracking' => array( 'enum', 'unknown', array( 'unknown', 'none', 'aggregate', 'individual' ) ),
			'marketing_partners'  => array( 'list', array() ),
			'adr_name'            => array( 'text', '' ),
			'adr_url'             => array( 'url', '' ),
			'adr_address'         => array( 'text', '' ),
			// Germany: whether the shop takes part in out-of-court dispute resolution.
			'adr_takes_part'      => array( 'enum', 'unknown', array( 'unknown', 'yes', 'no' ) ),
			// Goods that cannot go back by post: who pays, and how much.
			'bulky_goods'         => array( 'enum', 'none', array( 'none', 'amount', 'estimate', 'seller' ) ),
			'bulky_amount'        => array( 'text', '' ),
			'guarantee_notice'    => array( 'enum', 'unknown', array( 'unknown', 'yes', 'no' ) ),
			'small_business'      => array( 'enum', 'unknown', array( 'unknown', 'yes', 'no' ) ),
			'accessibility_url'   => array( 'url', '' ),
			'supervisor'          => array( 'text', '' ),
			'profession_title'    => array( 'text', '' ),
			'profession_body'     => array( 'text', '' ),
			'profession_rules'    => array( 'url', '' ),
			'uk_law'              => array( 'enum', '', array( '', 'england', 'scotland', 'ni' ) ),
			'tracking_refusal'    => array( 'enum', 'unknown', array( 'unknown', 'yes', 'no' ) ),
		);
		return $groups;
	}

	/** @var array|null { built-in text: the owner's } of the document being written; null outside of a document. */
	private $own = null;

	/** @var bool Are the texts being written set by law? The editor says so. */
	public $law = false;

	/** Facts for one of the documents, with the sentences the owner has rewritten in it. */
	public static function writing( $type, $locale, $country = '' ) {
		$f         = new self( $locale );
		$f->own    = Liberonda_Privacy_Documents::phrases( $type, $locale, $country );
		$f->reader = $country;
		return $f;
	}

	/** Has the owner rewritten anything in this document? */
	public function is_rewritten() {
		return (bool) $this->own;
	}

	public function __construct( $locale ) {
		$this->locale = $locale;
		$this->lang   = Liberonda_Privacy_Language::used( $locale );
		$this->p      = Liberonda_Privacy_Settings::get( 'profile' );
		$this->s      = self::site() + array( 'cookies' => Liberonda_Privacy_Services::cookies( null, $locale ) );
		/** Lets extensions correct or complete the facts before a document is written. */
		$facts        = apply_filters( 'liberonda_privacy_document_facts', array( 'profile' => $this->p, 'site' => $this->s ), $locale );
		$this->p      = $facts['profile'];
		$this->s      = $facts['site'];
		$country      = strtoupper( $this->p['country'] );
		// In Germany the tax number is not published: only the VAT number is asked.
		if ( $this->p['tax_code'] === $this->p['vat'] || 'DE' === $country ) {
			$this->p['tax_code'] = '';
		}
		$this->regime = 'IT' === $country ? 'IT' : ( 'GB' === $country ? 'UK' : ( in_array( $country, array_merge( self::EU, self::EEA ), true ) ? 'EU' : 'OTHER' ) );
		if ( self::$mark ) {
			foreach ( self::VISIBLE as $key ) {
				$this->p[ $key ] = is_array( $this->p[ $key ] ) ? array_map( function ( $v ) use ( $key ) {
					return self::marked( $key, $v );
				}, $this->p[ $key ] ) : self::marked( $key, $this->p[ $key ] );
			}
		}
	}

	private static function marked( $key, $value ) {
		return self::$mark && '' !== $value ? self::OPEN . $key . self::NAMED . $value . self::CLOSE : $value;
	}

	/** Turn the marks into <span data-fact="key">, or drop them where only text is allowed. */
	public static function spans( $html, $drop = false ) {
		$open = '/' . self::OPEN . '(#[0-9a-f]+|[a-z_]+)' . self::NAMED . '/iu';
		$bare = function ( $m ) use ( $open ) {
			return str_replace( self::CLOSE, '', preg_replace( $open, '', $m[0] ) );
		};
		if ( $drop ) {
			return $bare( array( $html ) );
		}
		$html = preg_replace_callback( '/<[^>]*>/u', $bare, $html );
		$html = preg_replace_callback( $open, function ( $m ) {
			return '#' === $m[1][0] ? '<span data-phrase="' . substr( strtolower( $m[1] ), 1 ) . '">' : '<span data-fact="' . strtolower( $m[1] ) . '">';
		}, $html );
		return str_replace( self::CLOSE, '</span>', $html );
	}

	/** Forget what was read, after settings change within one request. */
	public static function flush() {
		self::$site = null;
	}

	/* ---------------------------------------------------------------- Site */

	public static function site() {
		if ( null === self::$site ) {
			// What a multilingual plugin does to the name or the address of the site must not change the documents.
			self::$site = Liberonda_Privacy_Languages::in( Liberonda_Privacy_Languages::owner(), array( __CLASS__, 'read_site' ) );
		}
		return self::$site;
	}

	/** Not to be called directly: see site(). */
	public static function read_site() {
		$s = array(
			'name'       => Liberonda_Privacy_Settings::site_name(),
			'url'        => home_url( '/' ),
			'https'      => 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ),
			'shop'       => class_exists( 'WooCommerce' ),
			'accounts'   => (bool) get_option( 'users_can_register' ),
			'comments'   => self::has_comments(),
			'avatars'    => (bool) get_option( 'show_avatars' ),
			'forms'      => array(),
			'newsletter' => array(),
			'services'   => Liberonda_Privacy_Services::active(),
			'items'      => array_values( array_filter( Liberonda_Privacy_Consents::all(), function ( $i ) {
				return $i['active'] && $i['locations'];
			} ) ),
			'gateways'   => array(),
			'ships_to'   => array(),
			'sells'      => array(),
			'reviews'    => '',
			'guest'      => true,
			'currency'   => '',
			'inactive_accounts' => 0,
		);
		foreach ( Liberonda_Privacy_Integrations::all() as $key => $i ) {
			// 'custom' is a manual hook for developers, not a form that exists on the site.
			if ( ! $i->available() || 'custom' === $key ) {
				continue;
			}
			if ( 'forms' === $i->group() ) {
				$s['forms'][ $key ] = $i->name();
			} elseif ( 'newsletter' === $i->group() ) {
				$s['newsletter'][ $key ] = $i->name();
			}
		}
		if ( $s['shop'] ) {
			$s = array_merge( $s, self::shop() );
		}
		return $s;
	}

	private static function has_comments() {
		if ( 'open' !== get_option( 'default_comment_status' ) ) {
			return false;
		}
		// Shops often leave the default on without publishing any article.
		return (bool) get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'comment_status' => 'open', 'posts_per_page' => 1, 'fields' => 'ids' ) );
	}

	private static function shop() {
		$out = array(
			'accounts' => 'yes' === get_option( 'woocommerce_enable_myaccount_registration' ) || 'yes' === get_option( 'woocommerce_enable_signup_and_login_from_checkout' ) || get_option( 'users_can_register' ),
			'guest'    => 'yes' === get_option( 'woocommerce_enable_guest_checkout', 'yes' ),
			'currency' => get_woocommerce_currency(),
			'gateways' => array(),
			'sells'    => array(),
			'reviews'  => '',
		);
		if ( 'yes' === get_option( 'woocommerce_enable_reviews', 'yes' ) ) {
			$out['reviews'] = 'yes' === get_option( 'woocommerce_review_rating_verification_required' ) ? 'buyers' : ( 'yes' === get_option( 'woocommerce_review_rating_verification_label' ) ? 'labelled' : 'open' );
		}
		foreach ( WC()->payment_gateways()->payment_gateways() as $id => $g ) {
			if ( 'yes' === $g->enabled ) {
				// The saved title: the one of the object is already in the language of the request.
				$saved                  = (array) get_option( 'woocommerce_' . $id . '_settings', array() );
				$title                  = ! empty( $saved['title'] ) && is_string( $saved['title'] ) ? $saved['title'] : ( $g->get_title() ? $g->get_title() : $g->get_method_title() );
				$out['gateways'][ $id ] = wp_strip_all_tags( $title );
			}
		}
		// { number, unit } from the shop's own privacy settings; empty number means never.
		$idle = (array) get_option( 'woocommerce_delete_inactive_accounts', array() );
		if ( ! empty( $idle['number'] ) && isset( $idle['unit'] ) ) {
			$unit                     = array( 'days' => 1 / 30, 'weeks' => 7 / 30, 'months' => 1, 'years' => 12 );
			$out['inactive_accounts'] = (int) max( 1, ceil( $idle['number'] * ( isset( $unit[ $idle['unit'] ] ) ? $unit[ $idle['unit'] ] : 1 ) ) );
		}
		$out['ships_to'] = 'disabled' === get_option( 'woocommerce_ship_to_countries' ) ? array() : array_keys( WC()->countries->get_shipping_countries() );
		$some            = function ( $args ) {
			return (bool) wc_get_products( array_merge( array( 'limit' => 1, 'status' => 'publish', 'return' => 'ids' ), $args ) );
		};
		if ( $some( array( 'virtual' => false ) ) ) {
			$out['sells'][] = 'physical';
		}
		if ( $some( array( 'downloadable' => true ) ) ) {
			$out['sells'][] = 'digital';
		}
		if ( $some( array( 'virtual' => true, 'downloadable' => false ) ) ) {
			$out['sells'][] = 'services';
		}
		if ( class_exists( 'WC_Subscriptions' ) ) {
			$out['sells'][] = 'subscriptions';
		}
		return $out;
	}

	/* ------------------------------------------------------------- Queries */

	public function sells( $what ) {
		$list = $this->p['sells'] ? $this->p['sells'] : ( $this->s['sells'] ? $this->s['sells'] : array( 'physical' ) );
		return $this->s['shop'] && in_array( $what, $list, true );
	}

	public function to_consumers() {
		return 'business' !== $this->p['sells_to'];
	}

	public function ships_to() {
		return $this->p['ships_to'] ? array_map( 'strtoupper', $this->p['ships_to'] ) : $this->s['ships_to'];
	}

	/** Consumers in the EU are served, so EU consumer rules matter too. */
	public function reaches_eu() {
		return in_array( $this->regime, array( 'IT', 'EU' ), true ) || (bool) array_intersect( $this->ships_to(), array_merge( self::EU, self::EEA ) );
	}

	/** Active consent items with a purpose, e.g. 'marketing'. */
	public function items( $purpose, $kind = '' ) {
		return array_values( array_filter( $this->s['items'], function ( $i ) use ( $purpose, $kind ) {
			return $i['purpose'] === $purpose && ( '' === $kind || $i['kind'] === $kind );
		} ) );
	}

	/** External services receiving the addresses. Plugins that send from this site are not recipients. */
	public function mailers() {
		return array_diff_key( $this->s['newsletter'], array( 'mc4wp' => 1, 'newsletter' => 1, 'fluentcrm' => 1 ) )
			+ ( isset( $this->s['newsletter']['mc4wp'] ) ? array( 'mc4wp' => 'Mailchimp' ) : array() );
	}

	/** Comments and reviews show pictures requested from an external service. */
	public function gravatar() {
		return $this->s['avatars'] && ( $this->s['comments'] || $this->s['reviews'] );
	}

	/** Age from which a minor can consent alone; an age chosen by the owner wins over the national one. */
	public function digital_age() {
		$age = Liberonda_Privacy_National::digital_age( $this->p );
		// Nobody says which country's age counts across a border: the higher one is safe for both.
		$here = substr( $this->reader, 0, 2 );
		$world = Liberonda_Privacy_World::rules( $this->reader );
		if ( isset( $world['age'] ) ) {
			return max( $age, $world['age'] );
		}
		return isset( Liberonda_Privacy_National::AGE[ $here ] ) ? max( $age, Liberonda_Privacy_National::AGE[ $here ] ) : ( in_array( $here, self::EU, true ) ? max( $age, 16 ) : $age );
	}

	/** Code of the country where the owner is established. */
	public function country() {
		return strtoupper( $this->p['country'] );
	}

	/** E-mails to existing customers without consent: chosen by the owner and allowed by the law. */
	public function soft_optin() {
		return $this->s['shop'] && $this->p['soft_optin'] && Liberonda_Privacy_National::allows_soft_optin( $this->p['country'] );
	}

	public function newsletter() {
		return 'auto' === $this->p['newsletter'] ? ( $this->s['newsletter'] || $this->items( 'marketing', 'consent' ) ) : 'yes' === $this->p['newsletter'];
	}

	/** Active services, optionally of some categories. */
	public function services( $categories = array() ) {
		return array_filter( $this->s['services'], function ( $s ) use ( $categories ) {
			return ! $categories || in_array( $s['category'], (array) $categories, true );
		} );
	}

	/** Services that receive data outside the EEA (or outside the UK for a British owner). */
	public function transfers() {
		$home = 'UK' === $this->regime ? array( 'GB' ) : array_merge( self::EU, self::EEA, array( $this->country() ) );
		$out  = array();
		$used = $this->s['services'];
		foreach ( array( 'gravatar' => $this->gravatar(), 'mailchimp' => $this->newsletter() && isset( $this->s['newsletter']['mc4wp'] ) ) as $slug => $on ) {
			$service = $on && ! isset( $used[ $slug ] ) ? Liberonda_Privacy_Services::get( $slug ) : null;
			if ( $service ) {
				$used[ $slug ] = array( 'provider' => $service['name'] . ' (' . $service['provider'] . ')' ) + $service;
			}
		}
		foreach ( $used as $s ) {
			$to = ! empty( $s['transfer'] ) ? $s['transfer'] : ( isset( $s['country'] ) ? $s['country'] : '' );
			foreach ( array_filter( (array) $to ) as $country ) {
				$country = strtoupper( $country );
				if ( ! in_array( $country, $home, true ) && 'EU' !== $country ) {
					$out[] = array(
						'name'     => $s['name'],
						'provider' => ! empty( $s['provider'] ) ? $s['provider'] : $s['name'],
						'country'  => $country,
						'basis'    => $this->transfer_basis( $country, ! empty( $s['dpf'] ) ),
					);
				}
			}
		}
		$host = strtoupper( $this->p['hosting_country'] );
		if ( $host && ! in_array( $host, $home, true ) && 'EU' !== $host ) {
			$name  = $this->p['hosting_name'] ? $this->p['hosting_name'] : $this->t( 'Fornitore di hosting', 'Hosting provider' );
			$out[] = array( 'name' => $name, 'provider' => $name, 'country' => $host, 'basis' => $this->transfer_basis( $host, false ) );
		}
		return $out;
	}

	private function transfer_basis( $country, $certified ) {
		$uk = 'UK' === $this->regime;
		// EU and EEA countries are covered by the UK's own adequacy regulations.
		if ( in_array( $country, $uk ? self::ADEQUATE_UK : self::ADEQUATE, true ) || ( $uk && in_array( $country, array_merge( self::EU, self::EEA ), true ) ) ) {
			return 'adequacy';
		}
		/**
		 * Whether the EU-US Data Privacy Framework is in force. Return false to
		 * switch every document to standard contractual clauses at once.
		 */
		return 'US' === $country && $certified && apply_filters( 'liberonda_privacy_dpf_valid', true ) ? 'dpf' : 'scc';
	}

	public function months( $key ) {
		$own     = isset( $this->p['retention'][ $key ] ) ? (int) $this->p['retention'][ $key ] : 0;
		if ( 'account' === $key ) {
			return $own > 0 ? $own : $this->s['inactive_accounts'];
		}
		$default = self::RETENTION[ $key ];
		if ( 'orders' === $key && isset( Liberonda_Privacy_National::ORDERS[ $this->country() ] ) ) {
			$default = Liberonda_Privacy_National::ORDERS[ $this->country() ];
		}
		return $own > 0 ? $own : $default;
	}

	/** Mandatory facts that nobody has given yet, as profile keys. */
	public function missing( $type ) {
		$need = 'cookie' === $type ? array( 'company', 'email' ) : array( 'company', 'address', 'city', 'email' );
		if ( in_array( $type, array( 'terms', 'withdrawal' ), true ) ) {
			$need[] = 'phone';
			if ( 'terms' === $type && 'person' !== $this->p['entity'] && 'OTHER' !== $this->regime ) {
				$need[] = 'vat';
			}
			if ( 'terms' === $type && $this->to_consumers() && ( 'FR' === $this->country() || ( 'DE' === $this->country() && 'yes' === $this->p['adr_takes_part'] ) ) ) {
				array_push( $need, 'adr_name', 'adr_address', 'adr_url' );
			}
			if ( $this->to_consumers() && $this->sells( 'physical' ) && 'customer' === $this->p['returns_paid_by'] && in_array( $this->p['bulky_goods'], array( 'amount', 'estimate' ), true ) ) {
				$need[] = 'bulky_amount';
			}
		}
		if ( 'privacy' === $type ) {
			if ( $this->p['has_dpo'] ) {
				$need[] = 'dpo_email';
			}
			$need[] = 'hosting_country';
			if ( 'OTHER' === $this->regime ) {
				$need[] = 'eu_rep';
			}
			if ( $this->items( 'third_party', 'consent' ) ) {
				$need[] = 'marketing_partners';
			}
			if ( $this->newsletter() && 'unknown' === $this->p['newsletter_tracking'] ) {
				$need[] = 'newsletter_tracking';
			}
		}
		return array_values( array_filter( $need, function ( $k ) {
			return empty( $this->p[ $k ] ) || 'unknown' === $this->p[ $k ];
		} ) );
	}

	/** Marked HTML as plain text. */
	public static function plain( $html ) {
		return html_entity_decode( wp_strip_all_tags( self::spans( (string) $html, true ) ), ENT_QUOTES, 'UTF-8' );
	}

	/* ------------------------------------------------------------- Writing */

	/**
	 * The owner's version of a built-in text, or the text itself. Everything a document
	 * says goes through here, so that everything can be rewritten.
	 *
	 * @param string $text  Built-in text in the language of the document.
	 * @param array  $vars  Values of its {placeholders}, to show them in the editor.
	 * @param bool   $plain The text goes where HTML is not allowed.
	 * @param string $about What the text belongs to, when the same words mean something else elsewhere.
	 */
	public function phrase( $text, $vars = array(), $plain = false, $about = '' ) {
		// What is already marked is a fact or a text of its own.
		if ( null === $this->own || '' === trim( $text ) || ( self::$mark && false !== strpos( $text, self::OPEN ) ) ) {
			return $text;
		}
		$key = '' === $about ? $text : $text . Liberonda_Privacy_Phrases::ABOUT . $about;
		$out = isset( $this->own[ $key ] ) ? Liberonda_Privacy_Phrases::dress( $this->own[ $key ], $key, $plain ) : $text;
		if ( ! self::$mark ) {
			return $out;
		}
		$id                        = Liberonda_Privacy_Phrases::id( $key );
		Liberonda_Privacy_Phrases::$seen[ $id ] = array( 'key' => $key, 'vars' => $vars, 'law' => $this->law, 'plain' => $plain );
		return self::OPEN . '#' . $id . self::NAMED . $out . self::CLOSE;
	}

	/** A text of two languages to be put into another one. */
	public function pick( $it, $en ) {
		return $this->phrase( Liberonda_Privacy_Language::pick( $it, $en, $this->lang ), array(), true );
	}

	/**
	 * Pick the language, fill {placeholders} with escaped values and turn
	 * [text](target) into links. The two texts are written by us, not input.
	 */
	public function t( $it, $en, $vars = array() ) {
		return $this->write( Liberonda_Privacy_Language::pick( $it, $en, $this->lang ), $vars );
	}

	/** A text whose wording is set by law. Its placeholders are filled in by the caller. */
	public function fixed( $text, $vars = array() ) {
		$this->law = true;
		$text      = self::links( $this->phrase( $text, $vars ) );
		$this->law = false;
		return $text;
	}

	/** Turn [text](target) into links. */
	private static function links( $text ) {
		return preg_replace_callback( '/\[([^\]]+)\]\(([^)\s]+)\)/u', function ( $m ) {
			$own = in_array( $m[2], Liberonda_Privacy_Label::TARGETS, true );
			$url = $own ? Liberonda_Privacy_Settings::page_url( $m[2] ) : esc_url( $m[2] );
			if ( ! $url ) {
				return $m[1];
			}
			return $own ? self::page_link( $m[2], $url, $m[1] ) : '<a href="' . $url . '">' . $m[1] . '</a>';
		}, $text );
	}

	private function write( $text, $vars = array(), $html = array() ) {
		$vars += $this->common();
		$text  = self::links( $this->phrase( $text, $html + $vars ) );
		$map   = array();
		foreach ( $vars as $k => $v ) {
			$map[ '{' . $k . '}' ] = esc_html( $v );
		}
		// A company name may already end with a full stop.
		$text = preg_replace( '/(?<!\.)\.(' . self::CLOSE . '*)\.(?!\.)/u', '.$1', strtr( $text, $map ) );
		$map  = array();
		foreach ( $html as $k => $v ) {
			$map[ '{' . $k . '}' ] = $v;
		}
		return $map ? strtr( $text, $map ) : $text;
	}

	/** Link to a page of this site, recognisable so that its address can be kept up to date. */
	public static function page_link( $target, $url, $html ) {
		return '<a data-lbp-page="' . esc_attr( $target ) . '" href="' . esc_url( $url ) . '">' . $html . '</a>';
	}

	private function common() {
		return array(
			'company' => $this->company(),
			'site'    => wp_parse_url( $this->s['url'], PHP_URL_HOST ),
			'email'   => $this->p['email'],
			'gdpr'    => 'UK' === $this->regime ? Liberonda_Privacy_Language::pick( 'UK GDPR', 'UK GDPR', $this->lang ) : Liberonda_Privacy_Language::pick( 'GDPR', 'GDPR', $this->lang ),
		);
	}

	/** Like t(), for values that are already safe HTML. */
	public function h( $it, $en, $html ) {
		return $this->write( Liberonda_Privacy_Language::pick( $it, $en, $this->lang ), array(), $html );
	}

	/** Text with a number: array( one, many ) for each language, where {n} is the number. */
	private function n( $n, $it, $en ) {
		return str_replace( '{n}', $n, $this->phrase( Liberonda_Privacy_Language::plural_form( $n, $it, $en, $this->lang ), array( 'n' => $n ), true ) );
	}

	public function p( $it, $en, $vars = array() ) {
		$text = $this->t( $it, $en, $vars );
		return '' === $text ? '' : '<p>' . $text . '</p>';
	}

	/** List from ready-made HTML items; empty items are skipped. */
	public static function ul( $items, $tag = 'ul' ) {
		$items = array_filter( $items );
		return $items ? "<$tag><li>" . implode( '</li><li>', $items ) . "</li></$tag>" : '';
	}

	/** The same list with a full stop at the end of the last item instead of its semicolon. */
	public static function sentence( $items, $tag = 'ul' ) {
		$items = array_values( array_filter( $items ) );
		if ( $items ) {
			$last           = count( $items ) - 1;
			$items[ $last ] = preg_replace( '/[\s\x{00A0}\x{202F}]*[;.]?(' . self::CLOSE . '*)$/u', '.$1', $items[ $last ], 1 );
		}
		return self::ul( $items, $tag );
	}

	/** Terms and descriptions from ready-made HTML, array( term, text ); rows without a text are skipped. */
	public static function dl( $rows ) {
		$html = '';
		foreach ( $rows as list( $term, $text ) ) {
			$html .= $text ? '<div><dt>' . $term . '</dt><dd>' . $text . '</dd></div>' : '';
		}
		return $html ? '<dl>' . $html . '</dl>' : '';
	}

	/** "a, b and c" from plain strings, escaped. */
	public function join( $items, $or = false ) {
		$items = array_map( function ( $item ) {
			return esc_html( $this->phrase( $item, array(), true ) );
		}, array_values( array_unique( array_filter( $items ) ) ) );
		$items = array_filter( $items, 'strlen' );
		$last  = array_pop( $items );
		return $items ? implode( ', ', $items ) . ( $or ? $this->t( ' o ', ' or ' ) : $this->t( ' e ', ' and ' ) ) . $last : (string) $last;
	}

	public function mail( $address = '' ) {
		$address = $address ? $address : $this->p['email'];
		return $address ? '<a href="mailto:' . esc_attr( $address ) . '">' . esc_html( $address ) . '</a>' : '';
	}

	/** Where to write: the e-mail address, or a neutral reference while it is unknown. */
	public function write_to() {
		if ( $this->mail() ) {
			return $this->h( 'scrivendo a {address}', 'by writing to {address}', array( 'address' => $this->mail() ) );
		}
		return $this->t( 'usando i recapiti indicati in questo sito', 'by using the contact details shown on this site' );
	}

	public function company() {
		return $this->p['company'] ? $this->p['company'] : $this->s['name'];
	}

	public function address() {
		$city = trim( $this->p['postcode'] . ' ' . $this->p['city'] );
		if ( $city && $this->p['province'] && 'IT' === $this->regime ) {
			$city .= ' (' . strtoupper( $this->p['province'] ) . ')';
		} elseif ( $city && $this->p['province'] ) {
			$city .= ', ' . $this->p['province'];
		}
		return implode( ', ', array_filter( array( $this->p['address'], $city, $this->own_country() ) ) );
	}

	/** Close a sentence that ends with a name such as "Rossi S.p.A.". */
	public static function stop( $html ) {
		return preg_replace( '/\.(' . self::CLOSE . '*)$/u', '$1', $html ) . '.';
	}

	/** Identity table shared by all documents. */
	public function identity( $full = false ) {
		// Without terms of sale the privacy policy is where these details can be read.
		$full     = $full || ! $this->s['shop'];
		$it       = 'IT' === $this->regime;
		$company  = 'company' === $this->p['entity'];
		$rows     = array(
			array( $this->t( 'Nome', 'Name' ), esc_html( $this->company() ) ),
			array( $this->t( $company ? 'Sede legale' : 'Indirizzo', $company ? 'Registered office' : 'Address' ), $this->p['address'] ? esc_html( $this->address() ) : '' ),
			array( $this->t( 'Rappresentante legale', 'Legal representative' ), $full && 'person' !== $this->p['entity'] ? esc_html( $this->p['legal_rep'] ) : '' ),
			array( $this->t( 'Partita IVA', 'VAT number' ), esc_html( $this->p['vat'] ) ),
			array( $this->t( 'Codice fiscale', $it ? 'Italian tax code' : 'Tax number' ), esc_html( $this->p['tax_code'] ) ),
			array( $this->t( 'Registro delle imprese', 'Company registration' ), $full ? esc_html( $this->p['register'] ) : '' ),
			array( $this->t( 'Capitale sociale', 'Share capital' ), $full ? esc_html( $this->p['share_capital'] ) : '' ),
			array( $this->t( 'Email', 'Email' ), $this->mail() ),
			array( $this->t( 'PEC', 'Certified email (PEC)' ), $this->p['pec'] ? $this->mail( $this->p['pec'] ) : '' ),
			array( $this->t( 'Telefono', 'Phone' ), $this->p['phone'] ? '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $this->p['phone'] ) ) . '">' . esc_html( $this->p['phone'] ) . '</a>' : '' ),
			array( $this->t( 'Autorità che vigila sulla nostra attività', 'Authority that supervises our business' ), $full ? esc_html( $this->p['supervisor'] ) : '' ),
			array( $this->t( 'Titolo professionale e Paese che lo ha rilasciato', 'Professional title and country that granted it' ), $full ? esc_html( $this->p['profession_title'] ) : '' ),
			array( $this->t( 'Ordine o albo professionale', 'Professional body' ), $full ? esc_html( $this->p['profession_body'] ) : '' ),
			array( $this->t( 'Norme professionali', 'Professional rules' ), $full && $this->p['profession_rules'] ? '<a href="' . esc_url( $this->p['profession_rules'] ) . '">' . esc_html( preg_replace( '~^https?://(www\.)?|/$~', '', $this->p['profession_rules'] ) ) . '</a>' : '' ),
		);
		return self::dl( $rows );
	}

	public function period( $months ) {
		$months = (int) $months;
		if ( 0 === $months % 12 && 12 !== $months ) {
			return $this->n( $months / 12, array( '{n} anno', '{n} anni' ), array( '{n} year', '{n} years' ) );
		}
		return $this->n( $months, array( '{n} mese', '{n} mesi' ), array( '{n} month', '{n} months' ) );
	}

	public function period_days( $days ) {
		return $days >= 360 && $days % 365 < 6 ? $this->period( 12 * (int) round( $days / 365 ) ) : $this->n( $days, array( '{n} giorno', '{n} giorni' ), array( '{n} day', '{n} days' ) );
	}

	/** Name and link of the authority that receives complaints, by default in the country of the owner. */
	public function authority( $country = '' ) {
		$map = array(
			'AT' => array( 'Österreichische Datenschutzbehörde', 'https://www.dsb.gv.at' ),
			'BE' => array( 'Autorité de protection des données / Gegevensbeschermingsautoriteit', 'https://www.autoriteprotectiondonnees.be' ),
			'BG' => array( 'Комисия за защита на личните данни', 'https://www.cpdp.bg' ),
			'CH' => array( 'Eidgenössischer Datenschutz- und Öffentlichkeitsbeauftragter (EDÖB)', 'https://www.edoeb.admin.ch' ),
			'CY' => array( 'Γραφείο Επιτρόπου Προστασίας Δεδομένων Προσωπικού Χαρακτήρα', 'https://www.gov.cy/dataprotection/' ),
			'CZ' => array( 'Úřad pro ochranu osobních údajů', 'https://www.uoou.gov.cz' ),
			// Each Land has its own: this page lists them.
			'DE' => array( 'Datenschutzaufsichtsbehörde des Bundeslandes', 'https://www.bfdi.bund.de/EN/Service/Anschriften/Laender/Laender-node.html' ),
			'DK' => array( 'Datatilsynet', 'https://www.datatilsynet.dk' ),
			'EE' => array( 'Andmekaitse Inspektsioon', 'https://www.aki.ee' ),
			'ES' => array( 'Agencia Española de Protección de Datos', 'https://www.aepd.es' ),
			'FI' => array( 'Tietosuojavaltuutetun toimisto', 'https://tietosuoja.fi' ),
			'FR' => array( 'Commission nationale de l’informatique et des libertés (CNIL)', 'https://www.cnil.fr' ),
			'GB' => array( 'Information Commission (ICO)', 'https://ico.org.uk/make-a-complaint/' ),
			'GR' => array( 'Αρχή Προστασίας Δεδομένων Προσωπικού Χαρακτήρα', 'https://www.dpa.gr' ),
			'HR' => array( 'Agencija za zaštitu osobnih podataka', 'https://azop.hr' ),
			'HU' => array( 'Nemzeti Adatvédelmi és Információszabadság Hatóság', 'https://www.naih.hu' ),
			'IE' => array( 'Data Protection Commission', 'https://www.dataprotection.ie' ),
			'IS' => array( 'Persónuvernd', 'https://www.personuvernd.is' ),
			'IT' => array( 'Garante per la protezione dei dati personali', 'https://www.garanteprivacy.it' ),
			'LI' => array( 'Datenschutzstelle', 'https://www.datenschutzstelle.li' ),
			'LT' => array( 'Valstybinė duomenų apsaugos inspekcija', 'https://vdai.lrv.lt' ),
			'LU' => array( 'Commission nationale pour la protection des données', 'https://cnpd.public.lu' ),
			'LV' => array( 'Datu valsts inspekcija', 'https://www.dvi.gov.lv' ),
			'MT' => array( 'Information and Data Protection Commissioner', 'https://idpc.org.mt' ),
			'NL' => array( 'Autoriteit Persoonsgegevens', 'https://www.autoriteitpersoonsgegevens.nl' ),
			'NO' => array( 'Datatilsynet', 'https://www.datatilsynet.no' ),
			'PL' => array( 'Urząd Ochrony Danych Osobowych', 'https://uodo.gov.pl' ),
			'PT' => array( 'Comissão Nacional de Proteção de Dados', 'https://www.cnpd.pt' ),
			'RO' => array( 'Autoritatea Națională de Supraveghere a Prelucrării Datelor cu Caracter Personal', 'https://www.dataprotection.ro' ),
			'SE' => array( 'Integritetsskyddsmyndigheten', 'https://www.imy.se' ),
			'SI' => array( 'Informacijski pooblaščenec', 'https://www.ip-rs.si' ),
			'SK' => array( 'Úrad na ochranu osobných údajov Slovenskej republiky', 'https://dataprotection.gov.sk' ),
		);
		$c   = $country ? $country : strtoupper( $this->p['country'] );
		if ( ! isset( $map[ $c ] ) ) {
			return '';
		}
		$host = preg_replace( '/^www\./', '', wp_parse_url( $map[ $c ][1], PHP_URL_HOST ) );
		return $this->write( $map[ $c ][0] . ' ([' . $host . '](' . $map[ $c ][1] . '))' );
	}

	/** Country where the owner is established. */
	public function own_country() {
		return self::marked( 'country', $this->country_name( $this->p['country'] ) );
	}

	public function country_name( $code ) {
		return $this->phrase( $this->country_label( $code ), array(), true );
	}

	private function country_label( $code ) {
		$code  = strtoupper( $code );
		$names = self::countries( $this->lang );
		if ( isset( $names[ $code ] ) ) {
			return $names[ $code ];
		}
		if ( class_exists( 'Locale' ) ) {
			return Locale::getDisplayRegion( '-' . $code, $this->lang );
		}
		$wc = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_countries() : array();
		return isset( $wc[ $code ] ) ? html_entity_decode( $wc[ $code ] ) : $code;
	}

	/** Country names used in the documents. */
	public static function countries( $lang ) {
		$out  = array();
		foreach ( self::PAIRS as $code => $pair ) {
			list( $it, $en ) = explode( '|', $pair );
			$out[ $code ]    = Liberonda_Privacy_Language::pick( $it, $en, $lang );
		}
		return $out;
	}
}
