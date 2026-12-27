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

class WPOG_Facts {

	const EU  = array( 'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK' );
	const EEA = array( 'IS', 'LI', 'NO' );

	/** Countries with an adequacy decision that covers private organisations. */
	const ADEQUATE = array( 'AD', 'AR', 'BR', 'CA', 'CH', 'FO', 'GB', 'GG', 'IL', 'IM', 'JE', 'JP', 'KR', 'NZ', 'UY' );

	/** Names used most often, in Italian and English, so that the text does not depend on a PHP extension. */
	const PAIRS = array(
		'AT' => 'Austria|Austria', 'AU' => 'Australia|Australia', 'BE' => 'Belgio|Belgium', 'BG' => 'Bulgaria|Bulgaria', 'BR' => 'Brasile|Brazil', 'CA' => 'Canada|Canada', 'CH' => 'Svizzera|Switzerland', 'CN' => 'Cina|China', 'CY' => 'Cipro|Cyprus', 'CZ' => 'Repubblica Ceca|Czech Republic', 'DE' => 'Germania|Germany', 'DK' => 'Danimarca|Denmark', 'EE' => 'Estonia|Estonia', 'ES' => 'Spagna|Spain', 'FI' => 'Finlandia|Finland', 'FR' => 'Francia|France', 'GB' => 'Regno Unito|United Kingdom', 'GR' => 'Grecia|Greece', 'HR' => 'Croazia|Croatia', 'HU' => 'Ungheria|Hungary', 'IE' => 'Irlanda|Ireland', 'IL' => 'Israele|Israel', 'IN' => 'India|India', 'IS' => 'Islanda|Iceland', 'IT' => 'Italia|Italy', 'JP' => 'Giappone|Japan', 'KR' => 'Corea del Sud|South Korea', 'LI' => 'Liechtenstein|Liechtenstein', 'LT' => 'Lituania|Lithuania', 'LU' => 'Lussemburgo|Luxembourg', 'LV' => 'Lettonia|Latvia', 'MT' => 'Malta|Malta', 'NL' => 'Paesi Bassi|Netherlands', 'NO' => 'Norvegia|Norway', 'NZ' => 'Nuova Zelanda|New Zealand', 'PL' => 'Polonia|Poland', 'PT' => 'Portogallo|Portugal', 'RO' => 'Romania|Romania', 'RU' => 'Russia|Russia', 'SE' => 'Svezia|Sweden', 'SG' => 'Singapore|Singapore', 'SI' => 'Slovenia|Slovenia', 'SK' => 'Slovacchia|Slovakia', 'SM' => 'San Marino|San Marino', 'US' => 'Stati Uniti|United States', 'VA' => 'Città del Vaticano|Vatican City',
	);

	/** Months; the owner can change each value in the profile. */
	const RETENTION = array(
		'logs'     => 12,
		'contact'  => 24,
		'orders'   => 120,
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

	private static $site = null;

	/** Facts written word for word in the documents, so the owner can find them in the preview. */
	const VISIBLE = array( 'company', 'address', 'postcode', 'city', 'province', 'vat', 'tax_code', 'register', 'share_capital', 'email', 'pec', 'phone', 'dpo_name', 'dpo_email', 'eu_rep', 'hosting_name', 'marketing_partners', 'returns_address', 'adr_name' );

	/** Characters that enclose a fact until spans() turns them into elements. They never occur in real text. */
	const OPEN  = "\u{E000}";
	const NAMED = "\u{E001}";
	const CLOSE = "\u{E002}";

	/** @var bool Mark the facts: only while the preview for the administrator is written. */
	public static $mark = false;

	public static function init() {
		add_filter( 'wpog_schema', array( __CLASS__, 'schema' ) );
	}

	public static function schema( $groups ) {
		$groups['profile'] += array(
			'newsletter'          => array( 'enum', 'auto', array( 'auto', 'yes', 'no' ) ),
			'newsletter_tracking' => array( 'enum', 'unknown', array( 'unknown', 'none', 'aggregate', 'individual' ) ),
			'marketing_partners'  => array( 'list', array() ),
			'adr_name'            => array( 'text', '' ),
			'adr_url'             => array( 'url', '' ),
		);
		return $groups;
	}

	public function __construct( $locale ) {
		$this->locale = $locale;
		$this->lang   = WPOG_Language::used( $locale );
		$this->p      = WPOG_Settings::get( 'profile' );
		$this->s      = self::site() + array( 'cookies' => WPOG_Services::cookies( null, $locale ) );
		/** Lets extensions correct or complete the facts before a document is written. */
		$facts        = apply_filters( 'wpog_document_facts', array( 'profile' => $this->p, 'site' => $this->s ), $locale );
		$this->p      = $facts['profile'];
		$this->s      = $facts['site'];
		$country      = strtoupper( $this->p['country'] );
		if ( $this->p['tax_code'] === $this->p['vat'] ) {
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
		$open = '/' . self::OPEN . '([a-z_]+)' . self::NAMED . '/iu';
		$bare = function ( $m ) use ( $open ) {
			return str_replace( self::CLOSE, '', preg_replace( $open, '', $m[0] ) );
		};
		if ( $drop ) {
			return $bare( array( $html ) );
		}
		$html = preg_replace_callback( '/<[^>]*>/u', $bare, $html );
		$html = preg_replace_callback( $open, function ( $m ) {
			return '<span data-fact="' . strtolower( $m[1] ) . '">';
		}, $html );
		return str_replace( self::CLOSE, '</span>', $html );
	}

	/** Forget what was read, after settings change within one request. */
	public static function flush() {
		self::$site = null;
	}

	/* ---------------------------------------------------------------- Site */

	public static function site() {
		if ( null !== self::$site ) {
			return self::$site;
		}
		$s = array(
			'name'       => WPOG_Settings::site_name(),
			'url'        => home_url( '/' ),
			'https'      => 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ),
			'shop'       => class_exists( 'WooCommerce' ),
			'accounts'   => (bool) get_option( 'users_can_register' ),
			'comments'   => self::has_comments(),
			'avatars'    => (bool) get_option( 'show_avatars' ),
			'forms'      => array(),
			'newsletter' => array(),
			'services'   => WPOG_Services::active(),
			'items'      => array_values( array_filter( WPOG_Consents::all(), function ( $i ) {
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
		foreach ( WPOG_Integrations::all() as $key => $i ) {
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
		self::$site = $s;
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
				$out['gateways'][ $id ] = wp_strip_all_tags( $g->get_title() ? $g->get_title() : $g->get_method_title() );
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
		return in_array( $this->regime, array( 'IT', 'EU' ), true ) || (bool) array_intersect( $this->ships_to(), self::EU );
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
		$age = (int) $this->p['min_age'];
		// 14 is the default setting; it is kept only where the law of the country says 14.
		if ( 14 !== $age || in_array( strtoupper( $this->p['country'] ), array( 'IT', 'AT', 'BG', 'CY', 'ES', 'LT' ), true ) ) {
			return $age;
		}
		return 'UK' === $this->regime ? 13 : 16;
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
		$home = 'UK' === $this->regime ? array( 'GB' ) : array_merge( self::EU, self::EEA );
		$out  = array();
		$used = $this->s['services'];
		foreach ( array( 'gravatar' => $this->gravatar(), 'mailchimp' => $this->newsletter() && isset( $this->s['newsletter']['mc4wp'] ) ) as $slug => $on ) {
			$service = $on && ! isset( $used[ $slug ] ) ? WPOG_Services::get( $slug ) : null;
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
		if ( in_array( $country, self::ADEQUATE, true ) || ( $uk && in_array( $country, array_merge( self::EU, self::EEA ), true ) ) ) {
			return 'adequacy';
		}
		/**
		 * Whether the EU-US Data Privacy Framework is in force. Return false to
		 * switch every document to standard contractual clauses at once.
		 */
		return 'US' === $country && $certified && apply_filters( 'wpog_dpf_valid', true ) ? 'dpf' : 'scc';
	}

	public function months( $key ) {
		$own     = isset( $this->p['retention'][ $key ] ) ? (int) $this->p['retention'][ $key ] : 0;
		if ( 'account' === $key ) {
			return $own > 0 ? $own : $this->s['inactive_accounts'];
		}
		$default = self::RETENTION[ $key ];
		if ( 'orders' === $key && 'UK' === $this->regime ) {
			$default = 72;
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

	/* ------------------------------------------------------------- Writing */

	/**
	 * Pick the language, fill {placeholders} with escaped values and turn
	 * [text](target) into links. The two texts are written by us, not input.
	 */
	public function t( $it, $en, $vars = array() ) {
		$text = WPOG_Language::pick( $it, $en, $this->lang );
		$text = preg_replace_callback( '/\[([^\]]+)\]\(([^)\s]+)\)/u', function ( $m ) {
			$url = in_array( $m[2], WPOG_Label::TARGETS, true ) ? WPOG_Settings::page_url( $m[2] ) : $m[2];
			if ( ! $url ) {
				return $m[1];
			}
			return $url === $m[2] ? '<a href="' . esc_url( $url ) . '">' . $m[1] . '</a>' : self::page_link( $m[2], $url, $m[1] );
		}, $text );
		$map  = array();
		foreach ( $vars + $this->common() as $k => $v ) {
			$map[ '{' . $k . '}' ] = esc_html( $v );
		}
		// A company name may already end with a full stop.
		return preg_replace( '/(?<!\.)\.(' . self::CLOSE . '?)\.(?!\.)/u', '.$1', strtr( $text, $map ) );
	}

	/** Link to a page of this site, recognisable so that its address can be kept up to date. */
	public static function page_link( $target, $url, $html ) {
		return '<a data-wpog-page="' . esc_attr( $target ) . '" href="' . esc_url( $url ) . '">' . $html . '</a>';
	}

	private function common() {
		return array(
			'company' => $this->company(),
			'site'    => wp_parse_url( $this->s['url'], PHP_URL_HOST ),
			'email'   => $this->p['email'],
			'gdpr'    => 'UK' === $this->regime ? WPOG_Language::pick( 'UK GDPR', 'UK GDPR', $this->lang ) : WPOG_Language::pick( 'GDPR', 'GDPR', $this->lang ),
		);
	}

	/** Like t(), for values that are already safe HTML. */
	public function h( $it, $en, $html ) {
		$map = array();
		foreach ( $html as $k => $v ) {
			$map[ '{' . $k . '}' ] = $v;
		}
		return strtr( $this->t( $it, $en ), $map );
	}

	/** Text with a number: array( one, many ) for each language, where {n} is the number. */
	private function n( $n, $it, $en ) {
		return WPOG_Language::plural( $n, $it, $en, $this->lang );
	}

	public function p( $it, $en, $vars = array() ) {
		return '<p>' . $this->t( $it, $en, $vars ) . '</p>';
	}

	/** List from ready-made HTML items; empty items are skipped. */
	public static function ul( $items, $tag = 'ul' ) {
		$items = array_filter( $items );
		return $items ? "<$tag><li>" . implode( '</li><li>', $items ) . "</li></$tag>" : '';
	}

	/** Terms and descriptions from ready-made HTML; empty descriptions are skipped. */
	public static function dl( $rows ) {
		$html = '';
		foreach ( array_filter( $rows ) as $term => $text ) {
			$html .= '<div><dt>' . $term . '</dt><dd>' . $text . '</dd></div>';
		}
		return $html ? '<dl>' . $html . '</dl>' : '';
	}

	/** "a, b and c" from plain strings, escaped. */
	public function join( $items, $or = false ) {
		$items = array_map( 'esc_html', array_values( array_unique( array_filter( $items ) ) ) );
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

	/** Identity table shared by all documents. */
	public function identity( $full = false ) {
		$it       = 'IT' === $this->regime;
		$company  = 'company' === $this->p['entity'];
		$rows     = array(
			$this->t( 'Nome', 'Name' )                                    => esc_html( $this->company() ),
			$this->t( $company ? 'Sede legale' : 'Indirizzo', $company ? 'Registered office' : 'Address' ) => $this->p['address'] ? esc_html( $this->address() ) : '',
			$this->t( 'Partita IVA', 'VAT number' )                       => esc_html( $this->p['vat'] ),
			$this->t( 'Codice fiscale', $it ? 'Italian tax code' : 'Tax number' ) => esc_html( $this->p['tax_code'] ),
			$this->t( 'Registro delle imprese', 'Company registration' )  => $full ? esc_html( $this->p['register'] ) : '',
			$this->t( 'Capitale sociale', 'Share capital' )               => $full ? esc_html( $this->p['share_capital'] ) : '',
			$this->t( 'Email', 'Email' )                                  => $this->mail(),
			$this->t( 'PEC', 'Certified email (PEC)' )                    => $this->p['pec'] ? $this->mail( $this->p['pec'] ) : '',
			$this->t( 'Telefono', 'Phone' )                               => $this->p['phone'] ? '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $this->p['phone'] ) ) . '">' . esc_html( $this->p['phone'] ) . '</a>' : '',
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

	/** Name and link of the authority that receives complaints. */
	public function authority() {
		$map = array(
			'AT' => array( 'Österreichische Datenschutzbehörde', 'https://www.dsb.gv.at' ),
			'BE' => array( 'Autorité de protection des données / Gegevensbeschermingsautoriteit', 'https://www.dataprotectionauthority.be' ),
			'BG' => array( 'Commission for Personal Data Protection', 'https://www.cpdp.bg' ),
			'CH' => array( 'Federal Data Protection and Information Commissioner (FDPIC)', 'https://www.edoeb.admin.ch' ),
			'CY' => array( 'Office of the Commissioner for Personal Data Protection', 'https://www.dataprotection.gov.cy' ),
			'CZ' => array( 'Úřad pro ochranu osobních údajů', 'https://www.uoou.gov.cz' ),
			'DK' => array( 'Datatilsynet', 'https://www.datatilsynet.dk' ),
			'EE' => array( 'Andmekaitse Inspektsioon', 'https://www.aki.ee' ),
			'ES' => array( 'Agencia Española de Protección de Datos', 'https://www.aepd.es' ),
			'FI' => array( 'Tietosuojavaltuutetun toimisto', 'https://tietosuoja.fi' ),
			'FR' => array( 'Commission nationale de l’informatique et des libertés (CNIL)', 'https://www.cnil.fr' ),
			'GB' => array( 'Information Commissioner’s Office (ICO)', 'https://ico.org.uk/make-a-complaint/' ),
			'GR' => array( 'Hellenic Data Protection Authority', 'https://www.dpa.gr' ),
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
		$c   = strtoupper( $this->p['country'] );
		if ( ! isset( $map[ $c ] ) ) {
			return '';
		}
		$host = preg_replace( '/^www\./', '', wp_parse_url( $map[ $c ][1], PHP_URL_HOST ) );
		return esc_html( $map[ $c ][0] ) . ' (<a href="' . esc_url( $map[ $c ][1] ) . '">' . esc_html( $host ) . '</a>)';
	}

	/** Country where the owner is established. */
	public function own_country() {
		return self::marked( 'country', $this->country_name( $this->p['country'] ) );
	}

	public function country_name( $code ) {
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
			$out[ $code ]    = WPOG_Language::pick( $it, $en, $lang );
		}
		return $out;
	}
}
