<?php
/**
 * Guided setup: find out what the site already says about itself, ask only the
 * rest, then put everything in place. It can be run again at any time: nothing
 * the owner changed in the meantime is touched.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPOG_Setup {

	/** What the setup already added once: { items: { id: [locations] }, services: [slugs] }. */
	const OFFERED = 'wpog_setup_offered';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		WPOG_REST::admin( 'GET', '/setup', array( __CLASS__, 'detect' ) );
		WPOG_REST::admin( 'POST', '/setup/apply', function ( WP_REST_Request $r ) {
			return self::apply( (array) $r['profile'], (array) $r['choices'] );
		} );
	}

	/* ---------------------------------------------------------- Questions */

	public static function steps() {
		return array(
			'business'  => __( 'Who you are', 'opengdpr' ),
			'data'      => __( 'Your site', 'opengdpr' ),
			'marketing' => __( 'News and offers', 'opengdpr' ),
			'shop'      => __( 'Your shop', 'opengdpr' ),
			'pages'     => __( 'Your legal pages', 'opengdpr' ),
		);
	}

	/**
	 * Every question the setup may ask, keyed by profile field.
	 * 'when' decides from the known answers whether the question makes sense;
	 * 'show_if' lets the app do the same while the owner is typing.
	 */
	private static function questions( $p, $f ) {
		$shop     = $f->s['shop'];
		$consumer = 'business' !== $p['sells_to'];
		$q        = array();
		$add      = function ( $step, $key, $type, $label, $help, $extra = array() ) use ( &$q ) {
			$q[ $key ] = array_merge( array( 'step' => $step, 'key' => $key, 'type' => $type, 'label' => $label, 'help' => $help, 'options' => array(), 'required' => false, 'when' => true ), $extra );
		};
		$opts     = function ( $map ) {
			$out = array();
			foreach ( $map as $value => $label ) {
				$out[] = array( 'value' => (string) $value, 'label' => $label );
			}
			return $out;
		};

		$add( 'business', 'entity', 'choice', __( 'Who runs this site?', 'opengdpr' ), __( 'The law asks different details of a company and of a person.', 'opengdpr' ), array(
			'required' => true,
			'options'  => $opts( array(
				'company'      => __( 'A company', 'opengdpr' ),
				'sole'         => __( 'A sole trader', 'opengdpr' ),
				'professional' => __( 'A freelance professional', 'opengdpr' ),
				'association'  => __( 'An association or charity', 'opengdpr' ),
				'public'       => __( 'A public body', 'opengdpr' ),
				'person'       => __( 'A private person', 'opengdpr' ),
			) ),
		) );
		$add( 'business', 'company', 'text', __( 'Full official name', 'opengdpr' ), __( 'As written on your invoices, for example “Rossi S.r.l.” or your first and last name. Visitors must be able to know who is responsible for their data.', 'opengdpr' ), array( 'required' => true ) );
		$add( 'business', 'country', 'country', __( 'Country', 'opengdpr' ), __( 'It decides which law your documents refer to and which authority people can complain to.', 'opengdpr' ), array( 'required' => true ) );
		$add( 'business', 'address', 'text', __( 'Street and number', 'opengdpr' ), __( 'The registered office, or the address where you receive post. It must appear in the privacy policy.', 'opengdpr' ), array( 'required' => true ) );
		$add( 'business', 'postcode', 'text', __( 'Postcode', 'opengdpr' ), '', array( 'required' => true ) );
		$add( 'business', 'city', 'text', __( 'City', 'opengdpr' ), '', array( 'required' => true ) );
		$add( 'business', 'province', 'text', __( 'Province', 'opengdpr' ), '', array( 'when' => 'IT' === $p['country'], 'show_if' => array( 'country' => array( 'IT' ) ) ) );
		$add( 'business', 'vat', 'text', __( 'VAT number', 'opengdpr' ), __( 'Anyone doing business online must show it on the site.', 'opengdpr' ), array( 'required' => $shop, 'when' => 'person' !== $p['entity'], 'show_if' => array( 'entity' => array( 'company', 'sole', 'professional', 'association', 'public' ) ) ) );
		$add( 'business', 'register', 'text', __( 'Business register and number', 'opengdpr' ), 'IT' === $p['country'] ? __( 'For example “REA MI-1234567”. You find it on your chamber of commerce certificate.', 'opengdpr' ) : __( 'For example your company registration number.', 'opengdpr' ), array( 'when' => in_array( $p['entity'], array( 'company', 'sole' ), true ), 'show_if' => array( 'entity' => array( 'company', 'sole' ) ) ) );
		$add( 'business', 'email', 'email', __( 'Email for privacy questions', 'opengdpr' ), __( 'It is published in your documents. People write here to see or delete their data, so choose an address someone reads.', 'opengdpr' ), array( 'required' => true ) );
		$add( 'business', 'phone', 'text', __( 'Phone number for customers', 'opengdpr' ), __( 'Online shops must give customers a phone number before they buy.', 'opengdpr' ), array( 'required' => true, 'when' => $shop ) );
		$add( 'business', 'pec', 'email', __( 'Certified email (PEC)', 'opengdpr' ), __( 'Useful for formal requests. Leave empty if you prefer not to publish it.', 'opengdpr' ), array( 'when' => 'IT' === $p['country'] && 'person' !== $p['entity'], 'show_if' => array( 'country' => array( 'IT' ) ) ) );
		$add( 'business', 'eu_rep', 'text', __( 'Your representative in the European Union', 'opengdpr' ), __( 'Businesses outside Europe that sell to people in the EU usually have to name one. Write name and contact details.', 'opengdpr' ), array( 'when' => 'OTHER' === $f->regime ) );

		$add( 'data', 'hosting_name', 'text', __( 'Which company hosts your site?', 'opengdpr' ), __( 'The company you pay for the web space. All data entered on the site passes through it, so the privacy policy must mention it.', 'opengdpr' ) );
		$add( 'data', 'hosting_country', 'country', __( 'In which country are its servers?', 'opengdpr' ), __( 'Outside Europe special rules apply. If you are not sure, check your hosting contract.', 'opengdpr' ), array( 'required' => true ) );
		$add( 'data', 'minors', 'choice', __( 'Who is the site for?', 'opengdpr' ), __( 'Children need extra protection, and some products can be sold to adults only.', 'opengdpr' ), array(
			'options' => $opts( array(
				'no'          => __( 'Everyone, but not aimed at children', 'opengdpr' ),
				'yes'         => __( 'Also children and teenagers', 'opengdpr' ),
				'only_adults' => __( 'Adults only', 'opengdpr' ),
			) ),
		) );
		$add( 'data', 'activities', 'choices', __( 'Do you also use the site or its contacts for any of these?', 'opengdpr' ), __( 'We cannot see these from here, and each one needs a paragraph in the privacy policy.', 'opengdpr' ), array(
			'options' => $opts( array(
				'jobs'       => __( 'Receiving CVs and job applications', 'opengdpr' ),
				'bookings'   => __( 'Bookings and appointments', 'opengdpr' ),
				'donations'  => __( 'Donations', 'opengdpr' ),
				'membership' => __( 'Memberships', 'opengdpr' ),
				'phone'      => __( 'Customers contacting you by phone or chat app', 'opengdpr' ),
				'external'   => __( 'Contacts received from marketplaces, partners or lists', 'opengdpr' ),
			) ),
		) );
		$add( 'data', 'situations', 'choices', __( 'Does any of this apply to you?', 'opengdpr' ), __( 'Most small sites leave all of these empty.', 'opengdpr' ), array(
			'options' => $opts( array(
				'special_data' => __( 'We ask for sensitive data, such as health information', 'opengdpr' ),
				'profiling'    => __( 'We study each customer’s purchases to send personal offers', 'opengdpr' ),
				'automated'    => __( 'A computer alone decides on prices, credit or refusals', 'opengdpr' ),
				'ai_features'  => __( 'An AI assistant or chatbot answers visitors', 'opengdpr' ),
				'has_dpo'      => __( 'We have formally appointed a data protection officer', 'opengdpr' ),
			) ),
		) );
		$add( 'data', 'dpo_email', 'email', __( 'Email of your data protection officer', 'opengdpr' ), __( 'People must be able to contact them directly.', 'opengdpr' ), array( 'required' => true, 'when' => (bool) $p['has_dpo'], 'show_if' => array( 'situations' => array( 'has_dpo' ) ) ) );

		$add( 'marketing', 'newsletter', 'choice', __( 'Do you send news or offers by email?', 'opengdpr' ), __( 'If you do, we add an optional box to your forms and explain it in the privacy policy. People must be free to say no.', 'opengdpr' )
			. ( WPOG_National::allows_soft_optin( $p['country'] ) ? '' : ' ' . __( 'In your country existing customers must agree too.', 'opengdpr' ) ), array(
			'options' => $opts( array( 'yes' => __( 'Yes, or I plan to', 'opengdpr' ), 'no' => __( 'No', 'opengdpr' ) ) ),
		) );
		$add( 'marketing', 'newsletter_tracking', 'choice', __( 'Does your newsletter tool show who opened each email?', 'opengdpr' ), __( 'Many tools do this by default. Following each person’s opens needs their consent, so the box must say it.', 'opengdpr' ), array(
			'required' => true,
			'when'     => 'no' !== $p['newsletter'],
			'show_if'  => array( 'newsletter' => array( 'yes', 'auto' ) ),
			'options'  => $opts( array(
				'individual' => __( 'Yes, person by person', 'opengdpr' ),
				'aggregate'  => __( 'Only a total, without names', 'opengdpr' ),
				'none'       => __( 'No, tracking is switched off', 'opengdpr' ),
			) ),
		) );
		$add( 'marketing', 'marketing_partners', 'list', __( 'Which companies receive contacts for their own marketing?', 'opengdpr' ), __( 'One of your boxes asks permission to pass contacts on. That permission is valid only if people can read to whom. Write one company for each line.', 'opengdpr' ), array(
			'required' => true,
			'when'     => (bool) $f->items( 'third_party', 'consent' ),
		) );
		$add( 'marketing', 'soft_optin', 'switch', __( 'Email customers about products similar to those they bought?', 'opengdpr' ), __( 'The law allows it without prior consent, but only by email, only for your own similar products and only if people can refuse at once. We add the refusal box to the checkout in place of the newsletter box.', 'opengdpr' ), array( 'when' => $shop && $consumer && WPOG_National::allows_soft_optin( $p['country'] ) ) );

		$add( 'shop', 'sells', 'choices', __( 'What do you sell?', 'opengdpr' ), __( 'Returns and guarantees work differently for goods, downloads and services.', 'opengdpr' ), array(
			'required' => true,
			'when'     => $shop,
			'options'  => $opts( array(
				'physical'      => __( 'Physical products', 'opengdpr' ),
				'digital'       => __( 'Downloads and digital content', 'opengdpr' ),
				'services'      => __( 'Services', 'opengdpr' ),
				'subscriptions' => __( 'Subscriptions', 'opengdpr' ),
			) ),
		) );
		$add( 'shop', 'sells_to', 'choice', __( 'Who are your customers?', 'opengdpr' ), __( 'Private customers have extra rights, such as changing their mind within 14 days.', 'opengdpr' ), array(
			'when'    => $shop,
			'options' => $opts( array( 'consumers' => __( 'Private customers', 'opengdpr' ), 'business' => __( 'Only businesses', 'opengdpr' ), 'both' => __( 'Both', 'opengdpr' ) ) ),
		) );
		$physical = $shop && $f->sells( 'physical' );
		$add( 'shop', 'delivery_days', 'number', __( 'Within how many working days do you deliver?', 'opengdpr' ), __( 'Give the longest usual time. It goes in your terms of sale.', 'opengdpr' ), array( 'when' => $physical, 'show_if' => array( 'sells' => array( 'physical' ) ) ) );
		$add( 'shop', 'returns_days', 'number', __( 'How many days do customers have to return products?', 'opengdpr' ), __( 'The law gives at least 14. You can offer more.', 'opengdpr' ), array( 'when' => $physical && $consumer, 'show_if' => array( 'sells' => array( 'physical' ) ) ) );
		$add( 'shop', 'returns_paid_by', 'choice', __( 'Who pays for shipping returned products?', 'opengdpr' ), __( 'If your terms do not say that the customer pays, you have to.', 'opengdpr' ), array(
			'when'    => $physical && $consumer,
			'show_if' => array( 'sells' => array( 'physical' ) ),
			'options' => $opts( array( 'customer' => __( 'The customer', 'opengdpr' ), 'seller' => __( 'We do', 'opengdpr' ) ) ),
		) );
		$add( 'shop', 'bulky_goods', 'choice', __( 'Do you sell things too large to send back by post?', 'opengdpr' ), __( 'Such as furniture or large appliances. The customer pays for their return only if you state the cost before the order.', 'opengdpr' ), array(
			'when'    => $physical && $consumer && 'customer' === $p['returns_paid_by'],
			'show_if' => array( 'sells' => array( 'physical' ), 'returns_paid_by' => array( 'customer' ) ),
			'options' => $opts( array(
				'none'     => __( 'No', 'opengdpr' ),
				'amount'   => __( 'Yes, their return costs a fixed amount', 'opengdpr' ),
				'estimate' => __( 'Yes, and we can estimate the highest cost', 'opengdpr' ),
				'seller'   => __( 'Yes, and we pay for their return', 'opengdpr' ),
			) ),
		) );
		$add( 'shop', 'bulky_amount', 'text', __( 'Cost of returning large products', 'opengdpr' ), __( 'With the currency, for example “40 euros”.', 'opengdpr' ), array(
			'required' => true,
			'when'     => $physical && $consumer && 'customer' === $p['returns_paid_by'] && in_array( $p['bulky_goods'], array( 'amount', 'estimate' ), true ),
			'show_if'  => array( 'sells' => array( 'physical' ), 'returns_paid_by' => array( 'customer' ), 'bulky_goods' => array( 'amount', 'estimate' ) ),
		) );
		$add( 'shop', 'returns_address', 'textarea', __( 'Address for returns, if different', 'opengdpr' ), __( 'Leave empty to use your main address.', 'opengdpr' ), array( 'when' => $physical && $consumer, 'show_if' => array( 'sells' => array( 'physical' ) ) ) );
		$add( 'shop', 'withdrawal_exceptions', 'choices', __( 'Do you sell any of these?', 'opengdpr' ), __( 'Customers cannot return them, but only if you say so before they buy.', 'opengdpr' ), array(
			'when'    => $shop && $consumer,
			'options' => $opts( array(
				'custom_made'    => __( 'Made-to-measure or personalised items', 'opengdpr' ),
				'perishable'     => __( 'Fresh food, flowers and other perishables', 'opengdpr' ),
				'sealed_hygiene' => __( 'Sealed hygiene or health products, such as cosmetics or underwear', 'opengdpr' ),
				'sealed_media'   => __( 'Sealed music, films or software', 'opengdpr' ),
				'periodicals'    => __( 'Newspapers and magazines', 'opengdpr' ),
				'dated_services' => __( 'Accommodation, events or bookings for a set date', 'opengdpr' ),
				'mixed'          => __( 'Products that mix with others after delivery, such as fuel', 'opengdpr' ),
				'urgent_repairs' => __( 'Urgent repairs at the customer’s home', 'opengdpr' ),
				'price_fluctuation' => __( 'Things whose price follows the financial markets, such as gold', 'opengdpr' ),
				'alcohol'        => __( 'Wines and spirits sold long before delivery at a price set by the market', 'opengdpr' ),
				'auction'        => __( 'Items sold at a public auction', 'opengdpr' ),
			) ),
		) );
		self::national_questions( $add, $opts, $p, $f );
		return $q;
	}

	/** Questions of single countries, and rarer ones that only the documents page shows (step 'more'). */
	private static function national_questions( $add, $opts, $p, WPOG_Facts $f ) {
		$shop     = $f->s['shop'] && 'business' !== $p['sells_to'];
		$goods    = $shop && $f->sells( 'physical' );
		$country  = strtoupper( $p['country'] );
		$yes_no   = $opts( array( 'yes' => __( 'Yes', 'opengdpr' ), 'no' => __( 'No', 'opengdpr' ) ) );
		$german   = 'DE' === $country;
		$french   = 'FR' === $country;
		$adr_when = $shop && ( $french || ( $german && 'yes' === $p['adr_takes_part'] ) );
		$adr_show = $german ? array( 'country' => array( 'DE' ), 'adr_takes_part' => array( 'yes' ) ) : array( 'country' => array( 'FR' ) );
		$adr_must = $french || ( $german && 'yes' === $p['adr_takes_part'] );
		$adr_help = $german ? '' : __( 'Shops in France must belong to a mediation service and name it here.', 'opengdpr' );
		$add( 'shop', 'adr_takes_part', 'choice', __( 'Do you take part in out-of-court dispute resolution for consumers?', 'opengdpr' ), __( 'Shops in Germany with more than ten employees must say it. Most answer no.', 'opengdpr' ), array( 'when' => $shop && $german, 'show_if' => array( 'country' => array( 'DE' ) ), 'options' => $yes_no ) );
		$add( $adr_when ? 'shop' : 'more', 'adr_name', 'text', __( 'Mediation or dispute resolution body', 'opengdpr' ), $adr_when ? $adr_help : __( 'Only if you belong to one.', 'opengdpr' ), array( 'required' => $shop && $adr_must, 'when' => $shop && ! ( $german && ! $adr_when ), 'show_if' => $adr_when ? $adr_show : array() ) );
		$add( $adr_when ? 'shop' : 'more', 'adr_address', 'text', __( 'Address of that body', 'opengdpr' ), '', array( 'required' => $shop && $adr_must, 'when' => $adr_when || ( $shop && '' !== $p['adr_name'] ), 'show_if' => $adr_when ? $adr_show : array() ) );
		$add( $adr_when ? 'shop' : 'more', 'adr_url', 'text', __( 'Website of that body', 'opengdpr' ), '', array( 'required' => $shop && $adr_must, 'when' => $adr_when || ( $shop && '' !== $p['adr_name'] ), 'show_if' => $adr_when ? $adr_show : array() ) );

		$add( 'more', 'uk_law', 'choice', __( 'Where in the United Kingdom are you based?', 'opengdpr' ), __( 'It decides the law of your terms.', 'opengdpr' ), array( 'when' => $f->s['shop'] && 'GB' === $country, 'options' => $opts( array( 'england' => __( 'England or Wales', 'opengdpr' ), 'scotland' => __( 'Scotland', 'opengdpr' ), 'ni' => __( 'Northern Ireland', 'opengdpr' ) ) ) ) );
		$add( 'more', 'guarantee_notice', 'choice', __( 'Do you show the official EU notice on the legal guarantee before the order?', 'opengdpr' ), __( 'Shops that sell products to consumers in the EU need it since 27 September 2026.', 'opengdpr' ), array( 'when' => $goods && in_array( $f->regime, array( 'IT', 'EU' ), true ), 'options' => $yes_no ) );
		$add( 'more', 'small_business', 'choice', __( 'Are you fewer than 10 people, with at most 2 million euros of turnover or total assets?', 'opengdpr' ), __( 'Larger shops must explain how they make the site accessible to people with disabilities.', 'opengdpr' ), array( 'when' => $shop && in_array( $f->regime, array( 'IT', 'EU' ), true ), 'options' => $yes_no ) );
		$add( 'more', 'accessibility_url', 'text', __( 'Address of your accessibility page', 'opengdpr' ), __( 'If you have one, the terms of sale link to it.', 'opengdpr' ), array( 'when' => $f->s['shop'] ) );
		$add( 'more', 'tracking_refusal', 'choice', __( 'Can readers refuse the tracking of opens and still get your newsletter?', 'opengdpr' ), __( 'Look in the options of your newsletter tool. If you answer no, the text does not promise it.', 'opengdpr' ), array( 'when' => 'individual' === $p['newsletter_tracking'], 'options' => $yes_no ) );
		$business = 'person' !== $p['entity'];
		$add( 'more', 'legal_rep', 'text', __( 'Legal representative', 'opengdpr' ), $german ? __( 'Companies in Germany must name their legal representative on the site.', 'opengdpr' ) : __( 'Leave empty if it does not apply.', 'opengdpr' ), array( 'when' => in_array( $p['entity'], array( 'company', 'association', 'public' ), true ) ) );
		$add( 'more', 'supervisor', 'text', __( 'Authority that supervises or authorised your business', 'opengdpr' ), __( 'Only for activities that need a permit, such as insurance, travel or gambling.', 'opengdpr' ), array( 'when' => $business ) );
		$add( 'more', 'profession_title', 'text', __( 'Professional title and country that granted it', 'opengdpr' ), __( 'Only for regulated professions, such as lawyers, doctors or architects.', 'opengdpr' ), array( 'when' => $business ) );
		$add( 'more', 'profession_body', 'text', __( 'Professional body and registration number', 'opengdpr' ), '', array( 'when' => $business && '' !== $p['profession_title'] ) );
		$add( 'more', 'profession_rules', 'text', __( 'Address of the rules of your profession', 'opengdpr' ), '', array( 'when' => $business && '' !== $p['profession_title'] ) );
	}

	/** Short name of a profile field, used wherever a missing detail is mentioned. */
	public static function label( $key ) {
		$own = array(
			'company'             => __( 'official name', 'opengdpr' ),
			'address'             => __( 'address', 'opengdpr' ),
			'city'                => __( 'city', 'opengdpr' ),
			'email'               => __( 'contact email', 'opengdpr' ),
			'phone'               => __( 'phone number', 'opengdpr' ),
			'postcode'            => __( 'postcode', 'opengdpr' ),
			'province'            => __( 'province', 'opengdpr' ),
			'country'             => __( 'country', 'opengdpr' ),
			'tax_code'            => __( 'tax code', 'opengdpr' ),
			'register'            => __( 'business register and number', 'opengdpr' ),
			'share_capital'       => __( 'share capital', 'opengdpr' ),
			'pec'                 => __( 'certified email (PEC)', 'opengdpr' ),
			'dpo_name'            => __( 'name of the data protection officer', 'opengdpr' ),
			'hosting_name'        => __( 'company that hosts the site', 'opengdpr' ),
			'returns_address'     => __( 'address for returns', 'opengdpr' ),
			'adr_name'            => __( 'dispute resolution body', 'opengdpr' ),
			'adr_address'         => __( 'address of the dispute resolution body', 'opengdpr' ),
			'adr_url'             => __( 'website of the dispute resolution body', 'opengdpr' ),
			'bulky_amount'        => __( 'cost of returning large products', 'opengdpr' ),
			'legal_rep'           => __( 'legal representative', 'opengdpr' ),
			'supervisor'          => __( 'supervisory authority', 'opengdpr' ),
			'profession_title'    => __( 'professional title', 'opengdpr' ),
			'profession_body'     => __( 'professional body', 'opengdpr' ),
			'vat'                 => __( 'VAT number', 'opengdpr' ),
			'dpo_email'           => __( 'email of the data protection officer', 'opengdpr' ),
			'eu_rep'              => __( 'representative in the European Union', 'opengdpr' ),
			'hosting_country'     => __( 'country of the hosting servers', 'opengdpr' ),
			'marketing_partners'  => __( 'companies that receive contacts for their marketing', 'opengdpr' ),
			'newsletter_tracking' => __( 'whether the newsletter tracks who opens it', 'opengdpr' ),
		);
		return isset( $own[ $key ] ) ? $own[ $key ] : $key;
	}

	/* ---------------------------------------------------------- Detection */

	/** Values the owner saved, without the defaults: a default is not an answer. */
	private static function answers() {
		$saved = get_option( 'wpog_profile', array() );
		return is_array( $saved ) ? $saved : array();
	}

	/** Profile facts that can be read from the site: { key: { value, source, sure } }. */
	public static function read_site() {
		$out  = array();
		$site = WPOG_Facts::site();
		$set  = function ( $key, $value, $source, $sure = true ) use ( &$out ) {
			if ( '' !== $value && array() !== $value && null !== $value ) {
				$out[ $key ] = array( 'value' => $value, 'source' => $source, 'sure' => $sure );
			}
		};
		$wp   = __( 'WordPress settings', 'opengdpr' );
		$set( 'company', WPOG_Settings::site_name(), $wp, false );
		$set( 'email', sanitize_email( get_option( 'admin_email' ) ), $wp, false );
		$locale = WPOG_Languages::owner();
		$region = strtoupper( substr( $locale, 3, 2 ) );
		$known  = array( 'it' => 'IT', 'de' => 'DE', 'fr' => 'FR', 'es' => 'ES', 'nl' => 'NL', 'pl' => 'PL', 'pt' => 'PT', 'el' => 'GR', 'fi' => 'FI' );
		$guess  = 'en' === substr( $locale, 0, 2 ) ? ( 'GB' === $region ? 'GB' : '' ) : ( $region ? $region : ( isset( $known[ $locale ] ) ? $known[ $locale ] : '' ) );
		$set( 'country', $guess, $wp, 'IT' === $guess );

		if ( $site['shop'] ) {
			$wc   = __( 'WooCommerce settings', 'opengdpr' );
			$base = wc_get_base_location();
			$addr = trim( WC()->countries->get_base_address() . ' ' . WC()->countries->get_base_address_2() );
			// A new shop has a default country but no address: that country is not an answer.
			$set( 'country', $base['country'], $wc, '' !== $addr );
			$set( 'address', $addr, $wc );
			$set( 'city', WC()->countries->get_base_city(), $wc );
			$set( 'postcode', WC()->countries->get_base_postcode(), $wc );
			$set( 'province', 'IT' === $base['country'] ? $base['state'] : '', $wc );
			$set( 'email', sanitize_email( get_option( 'woocommerce_email_reply_to_address' ) ), $wc, false );
			$set( 'sells', $site['sells'], __( 'your products', 'opengdpr' ) );
		}
		if ( $site['newsletter'] ) {
			$set( 'newsletter', 'yes', implode( ', ', $site['newsletter'] ) );
		}
		$host = self::hosting();
		if ( $host ) {
			$set( 'hosting_name', $host[0], __( 'server', 'opengdpr' ) );
			$set( 'hosting_country', $host[1], __( 'server', 'opengdpr' ), false );
		}
		return $out;
	}

	/** Hosting company, only when the server itself says so. The country is where it usually keeps sites. */
	private static function hosting() {
		$signs = array(
			array( defined( 'WPE_APIKEY' ), 'WP Engine', '' ),
			array( defined( 'KINSTAMU_VERSION' ), 'Kinsta', '' ),
			array( defined( 'FLYWHEEL_CONFIG_DIR' ), 'Flywheel', '' ),
			array( isset( $_ENV['PANTHEON_ENVIRONMENT'] ), 'Pantheon', '' ),
			array( defined( 'IS_ATOMIC' ) && IS_ATOMIC, 'Automattic (WordPress.com)', '' ),
		);
		foreach ( $signs as $s ) {
			if ( $s[0] ) {
				return array( $s[1], $s[2] );
			}
		}
		$name  = strtolower( (string) gethostname() );
		$hosts = array( 'aruba.it' => array( 'Aruba S.p.A.', 'IT' ), 'register.it' => array( 'Register S.p.A.', 'IT' ), 'keliweb.it' => array( 'Keliweb S.r.l.', 'IT' ), 'serverplan.com' => array( 'Serverplan S.r.l.', 'IT' ), 'netsons.net' => array( 'Netsons S.r.l.', 'IT' ), 'siteground.eu' => array( 'SiteGround', '' ), 'siteground.biz' => array( 'SiteGround', '' ), 'kundenserver.de' => array( 'IONOS SE', 'DE' ), 'your-server.de' => array( 'Hetzner Online GmbH', 'DE' ), 'ovh.net' => array( 'OVH SAS', 'FR' ), 'one.com' => array( 'one.com', 'DK' ) );
		foreach ( $hosts as $suffix => $host ) {
			if ( substr( $name, -strlen( $suffix ) - 1 ) === '.' . $suffix ) {
				return $host;
			}
		}
		return null;
	}

	/** Existing legal pages the documents could use: { type: { page_id, title, url, status, own_text, generated } }. */
	public static function pages() {
		$words = array(
			'withdrawal' => '/recess|withdrawal|right to cancel|\bresi\b|returns? (policy|and)|refund/i',
			'cookie'     => '/cookie/i',
			'terms'      => '/termini|condizioni|terms|conditions/i',
			'privacy'    => '/privacy|protezione dei dati|data protection/i',
		);
		$pages = null;
		$out   = array();
		$taken = array();
		foreach ( $words as $type => $pattern ) {
			$id = WPOG_Documents::page_id( $type );
			if ( ! $id ) {
				$pages = null === $pages ? get_pages( array( 'post_status' => 'publish,draft', 'number' => 300, 'sort_column' => 'post_status,post_modified' ) ) : $pages;
				foreach ( $pages as $p ) {
					if ( ! isset( $taken[ $p->ID ] ) && preg_match( $pattern, $p->post_title . ' ' . str_replace( '-', ' ', $p->post_name ) ) ) {
						$id = $p->ID;
						break;
					}
				}
			}
			if ( $id ) {
				$taken[ $id ] = true;
				$generated    = WPOG_Documents::contains( $id, $type );
				$out[ $type ] = array(
					'page_id'   => $id,
					'title'     => WPOG_Settings::title( $id ),
					'url'       => get_permalink( $id ),
					'status'    => get_post_status( $id ),
					'own_text'  => ! $generated && ! WPOG_Documents::is_stub( $id ),
					'generated' => $generated,
				);
			}
		}
		return $out;
	}

	/** Services implied by plugins or found by the scan and not yet decided by the owner. */
	private static function suggested_services() {
		$slugs = WPOG_Services::for_plugins();
		/** Lets extensions suggest services to the owner. */
		$slugs   = apply_filters( 'wpog_setup_services', $slugs );
		$offered = self::offered()['services'];
		return array_values( array_filter( array_unique( $slugs ), function ( $slug ) use ( $offered ) {
			$s = WPOG_Services::get( $slug );
			return $s && ! $s['active'] && ! $s['decided'] && ! in_array( $slug, $offered, true );
		} ) );
	}

	private static function offered() {
		$saved = get_option( self::OFFERED, array() );
		return array_merge( array( 'items' => array(), 'services' => array() ), is_array( $saved ) ? $saved : array() );
	}

	/** Everything the setup screen needs. */
	public static function detect() {
		WPOG_Documents::flush();
		$answers = self::answers();
		$read    = self::read_site();
		$profile = WPOG_Settings::get( 'profile' );
		foreach ( $read as $key => $fact ) {
			if ( ! isset( $answers[ $key ] ) || '' === $answers[ $key ] || array() === $answers[ $key ] ) {
				$profile[ $key ] = $fact['value'];
			}
		}
		if ( 'auto' === $profile['newsletter'] ) {
			$profile['newsletter'] = 'no';
		}
		$site    = WPOG_Facts::site();
		$use     = function ( $facts ) use ( $profile ) {
			return array( 'profile' => $profile, 'site' => $facts['site'] );
		};
		add_filter( 'wpog_document_facts', $use, 99 );
		$f = new WPOG_Facts( WPOG_Languages::owner() );
		remove_filter( 'wpog_document_facts', $use, 99 );

		$situations = array_values( array_filter( array( 'special_data', 'profiling', 'automated', 'ai_features', 'has_dpo' ), function ( $k ) use ( $profile ) {
			return ! empty( $profile[ $k ] );
		} ) );
		$ask        = array();
		$confirm    = array();
		foreach ( self::questions( $profile, $f ) as $key => $q ) {
			$raw  = 'situations' === $key ? 'special_data' : $key;
			$done = isset( $answers[ $raw ] ) && ! ( $q['required'] && in_array( $answers[ $raw ], array( '', array(), 'unknown' ), true ) );
			$sure = isset( $read[ $key ] ) && $read[ $key ]['sure'];
			$q['value']    = 'situations' === $key ? $situations : $profile[ $key ];
			$q['source']   = ! $done && isset( $read[ $key ] ) ? $read[ $key ]['source'] : '';
			$q['required'] = (bool) $q['required'];
			$relevant      = $q['when'];
			unset( $q['when'] );
			// Hidden follow-up questions travel along: the app shows them when the answer above calls for it.
			if ( ! $relevant && empty( $q['show_if'] ) ) {
				continue;
			}
			if ( $done || $sure ) {
				if ( $relevant ) {
					$confirm[] = $q;
				}
			} elseif ( $relevant || in_array( $q['step'], array( 'business', 'data', 'marketing' ), true ) || $site['shop'] ) {
				$q['relevant'] = (bool) $relevant;
				$ask[]         = $q;
			}
		}

		$pages = self::pages();
		foreach ( $pages as $type => $page ) {
			if ( $page['own_text'] && WPOG_Documents::applies( $type ) ) {
				$linked = (int) WPOG_Settings::get( 'general', $type . '_page_id' ) === $page['page_id'];
				$row    = array(
					'step'     => 'pages',
					'key'      => 'documents.' . $type,
					'type'     => 'choice',
					/* translators: 1: page title, 2: document name */
					'label'    => sprintf( __( 'You already have the page “%1$s”. Which text should it show? (%2$s)', 'opengdpr' ), $page['title'], WPOG_Documents::admin_title( $type ) ),
					'help'     => __( 'Our text follows your settings and updates itself. If you replace yours, the old text stays in the page history.', 'opengdpr' ),
					'options'  => array(
						array( 'value' => 'keep', 'label' => __( 'Keep my text', 'opengdpr' ) ),
						array( 'value' => 'replace', 'label' => __( 'Replace it with the generated document', 'opengdpr' ) ),
						array( 'value' => 'create', 'label' => __( 'Create a separate page', 'opengdpr' ) ),
					),
					'required' => false,
					'value'    => 'keep',
					'source'   => '',
					'relevant' => true,
				);
				if ( $linked ) {
					$confirm[] = $row;
				} else {
					$ask[] = $row;
				}
			}
		}

		$needed  = array_filter( $ask, function ( $q ) {
			return $q['relevant'];
		} );
		$counted = function ( $q ) {
			return 'more' !== $q['step'];
		};
		$needed  = array_filter( $needed, $counted );
		$known   = array_filter( $confirm, $counted );
		$total   = count( $needed ) + count( $known );
		$setup   = WPOG_Settings::get( 'setup' );
		$name    = function ( $slug ) {
			$s = WPOG_Services::get( $slug );
			return array( 'slug' => $slug, 'name' => $s['name'], 'category' => $s['category'] );
		};
		$steps   = array();
		foreach ( self::steps() as $id => $title ) {
			if ( in_array( $id, wp_list_pluck( $needed, 'step' ), true ) ) {
				$steps[] = array( 'id' => $id, 'title' => $title );
			}
		}
		return array(
			'profile'   => $profile,
			'detected'  => array(
				'plugins'      => array_values( array_merge( $site['shop'] ? array( 'WooCommerce' ) : array(), $site['forms'], $site['newsletter'] ) ),
				'integrations' => array_values( array_filter( WPOG_Integrations::describe(), function ( $i ) {
					return $i['available'];
				} ) ),
				'services'     => array(
					'active'    => array_map( $name, array_keys( $site['services'] ) ),
					'suggested' => array_map( $name, self::suggested_services() ),
				),
				'pages'        => (object) $pages,
				'woocommerce'  => $site['shop'] ? array( 'currency' => $site['currency'], 'gateways' => array_values( $site['gateways'] ), 'ships_to' => $site['ships_to'], 'guest_checkout' => $site['guest'], 'reviews' => $site['reviews'] ) : null,
				'language'     => WPOG_Languages::owner(),
				'languages'    => WPOG_Texts::locales(),
				'hosting'      => isset( $read['hosting_name'] ) ? $read['hosting_name']['value'] : '',
			),
			'steps'     => $steps,
			'questions' => array_values( $ask ),
			'confirm'   => $confirm,
			'plan'      => array_values( array_map( function ( $i ) {
				return array( 'id' => $i['id'], 'title' => $i['title'], 'locations' => $i['locations'] );
			}, self::planned_items( $f ) ) ),
			'progress'  => array(
				'status'       => $setup['status'],
				'completed_at' => $setup['completed_at'],
				'last_scan'    => $setup['last_scan'],
				'answered'     => count( $known ),
				'total'        => $total,
				'percent'      => $total ? (int) round( 100 * count( $known ) / $total ) : 100,
			),
		);
	}

	/* ------------------------------------------------------------- Apply */

	/**
	 * Put everything in place.
	 *
	 * @param array $profile Answers, as profile fields plus 'situations'.
	 * @param array $choices { services: [slug], documents: { type: keep|replace|create|skip }, consents: bool, banner: bool }.
	 *                       Anything not given gets the recommended value, except that existing texts are kept.
	 */
	public static function apply( $profile = array(), $choices = array() ) {
		$done = array( 'services' => array(), 'items' => array(), 'documents' => array() );

		self::save_profile( $profile );
		if ( isset( $choices['banner'] ) ) {
			WPOG_Settings::update( 'general', array( 'enabled' => $choices['banner'] ? 1 : 0 ) );
		}

		$suggested = self::suggested_services();
		$wanted    = isset( $choices['services'] ) ? array_intersect( array_map( 'sanitize_key', array_filter( (array) $choices['services'], 'is_string' ) ), array_keys( WPOG_Services::library() ) ) : $suggested;
		foreach ( $wanted as $slug ) {
			WPOG_Services::activate( $slug, isset( $choices['services'] ) ? 'manual' : 'setup' );
			$done['services'][] = $slug;
		}
		// What the owner left out is not proposed again.
		$offered             = self::offered();
		$offered['services'] = array_values( array_unique( array_merge( $offered['services'], $suggested ) ) );
		update_option( self::OFFERED, $offered, false );

		WPOG_Documents::flush();
		$f = new WPOG_Facts( WPOG_Languages::owner() );
		if ( ! isset( $choices['consents'] ) || $choices['consents'] ) {
			$done['items'] = self::add_items( $f );
		}
		WPOG_Documents::flush();
		$done['documents'] = self::publish( isset( $choices['documents'] ) ? (array) $choices['documents'] : array() );

		WPOG_Settings::update( 'setup', array( 'status' => 'done', 'completed_at' => gmdate( 'c' ) ) );
		/** Fires when the guided setup has been applied. */
		do_action( 'wpog_setup_done', $done );
		return $done + array( 'next' => self::next_steps(), 'setup' => self::detect() );
	}

	private static function save_profile( $in ) {
		$groups = array( 'special_data', 'profiling', 'automated', 'ai_features', 'has_dpo' );
		if ( isset( $in['situations'] ) ) {
			foreach ( $groups as $key ) {
				$in[ $key ] = in_array( $key, (array) $in['situations'], true ) ? 1 : 0;
			}
		}
		$saved = self::answers();
		foreach ( self::read_site() as $key => $fact ) {
			// Only facts the site states clearly are stored without the owner confirming them.
			if ( $fact['sure'] && ! isset( $in[ $key ] ) && empty( $saved[ $key ] ) ) {
				$in[ $key ] = $fact['value'];
			}
		}
		if ( ! empty( $in['country'] ) && is_string( $in['country'] ) ) {
			$in['country'] = strtoupper( $in['country'] );
		}
		if ( $in ) {
			WPOG_Settings::update( 'profile', $in );
		}
	}

	/** Consent items that suit this site, with the places where they belong. */
	private static function planned_items( WPOG_Facts $f ) {
		$at = array( 'forms' => array(), 'shop' => array(), 'account' => array(), 'comments' => array(), 'forms_news' => array() );
		foreach ( WPOG_Integrations::all() as $key => $i ) {
			if ( $i->available() && 'custom' !== $key && isset( $at[ $i->group() ] ) ) {
				$at[ $i->group() ][] = 'forms' === $i->group() || $i->forms() ? $key . ':*' : $key;
				// Sign-up forms collect data too; list managers without a form of their own do not.
				if ( $i instanceof WPOG_Audience ) {
					$at['forms_news'][] = $key . ':*';
				}
			}
		}
		$news   = $f->newsletter();
		$shop   = $f->s['shop'] ? $at['shop'] : array();
		$b2c    = $f->to_consumers();
		$adults = 'only_adults' === $f->p['minors'];
		$plan   = array(
			'privacy_forms'          => array_merge( $at['forms'], $at['forms_news'] ),
			'marketing_forms'        => $news ? $at['forms'] : array(),
			'privacy_shop'           => $shop,
			'digital_content_waiver' => $b2c && $f->sells( 'digital' ) ? $shop : array(),
			'age_shop'               => $adults ? $shop : array(),
			'terms_shop'             => $shop,
			'soft_optin_shop'        => $f->soft_optin() ? $shop : array(),
			// Never both on the same page: one asks for consent, the other for an objection.
			'marketing_shop'         => $news ? array_merge( $f->soft_optin() ? array() : $shop, $at['account'] ) : array(),
			'profiling'              => $f->p['profiling'] ? array_merge( $shop, $at['account'] ) : array(),
			'privacy_register'       => $f->s['accounts'] ? $at['account'] : array(),
			'minors'                 => 'yes' === $f->p['minors'] ? $at['account'] : array(),
			'privacy_comments'       => $f->s['comments'] || $f->s['reviews'] ? $at['comments'] : array(),
		);
		$out    = array();
		foreach ( array_filter( $plan ) as $id => $locations ) {
			$item = WPOG_Presets::get( $id );
			if ( $item ) {
				$item['locations'] = $locations;
				if ( 'marketing' === $item['purpose'] && 'consent' === $item['kind'] ) {
					$item = self::complete_marketing( $item, $f );
				}
				$out[ $id ] = $item;
			}
		}
		return $out;
	}

	private static function complete_marketing( $item, WPOG_Facts $f ) {
		if ( 'individual' === $f->p['newsletter_tracking'] ) {
			$more = 'yes' === $f->p['tracking_refusal']
				? WPOG_Language::each(
					'Le email contengono strumenti che rilevano se e quando le apro, per capire quali contenuti mi interessano; posso disattivare solo questo rilevamento.',
					'The emails contain tools that detect whether and when I open them, to understand which content interests me; I can switch off this detection alone.'
				)
				: WPOG_Language::each(
					'Le email contengono strumenti che rilevano se e quando le apro, per capire quali contenuti mi interessano.',
					'The emails contain tools that detect whether and when I open them, to understand which content interests me.'
				);
			foreach ( $more as $locale => $text ) {
				if ( ! empty( $item['label'][ $locale ] ) ) {
					$item['label'][ $locale ] .= ' ' . $text;
				}
			}
		}
		// With one list there is nothing to choose, so connect it.
		$lists = array();
		foreach ( WPOG_Integrations::all() as $key => $i ) {
			if ( $i->available() && 'newsletter' === $i->group() ) {
				foreach ( array_keys( $i->lists() ) as $list ) {
					$lists[] = array( 'provider' => $key, 'list' => (string) $list );
				}
			}
		}
		$item['connect'] = 1 === count( $lists ) ? $lists : array();
		return $item;
	}

	/** Add missing items and new places. What was offered before and removed by the owner stays removed. */
	private static function add_items( WPOG_Facts $f ) {
		$offered = self::offered();
		$items   = array();
		foreach ( WPOG_Consents::all() as $item ) {
			$items[ $item['id'] ] = $item;
		}
		$added = array();
		foreach ( self::planned_items( $f ) as $id => $item ) {
			$before = isset( $offered['items'][ $id ] ) ? $offered['items'][ $id ] : array();
			$new    = array_values( array_diff( $item['locations'], $before ) );
			if ( ! $new ) {
				continue;
			}
			$offered['items'][ $id ] = array_values( array_unique( array_merge( $before, $item['locations'] ) ) );
			if ( isset( $items[ $id ] ) ) {
				$places = array_filter( $new, function ( $loc ) use ( $items, $id ) {
					// Placed by hand on single forms: the owner has already chosen.
					$prefix = strtok( $loc, ':' );
					foreach ( $items[ $id ]['locations'] as $have ) {
						if ( strtok( $have, ':' ) === $prefix ) {
							return false;
						}
					}
					return true;
				} );
				if ( ! $places ) {
					continue;
				}
				$items[ $id ]['locations'] = array_merge( $items[ $id ]['locations'], $places );
			} elseif ( $before ) {
				continue;
			} else {
				// An equivalent item the owner made for the same place is enough.
				$free = array_filter( $new, function ( $loc ) use ( $items, $item ) {
					$parts = explode( ':', $loc );
					foreach ( $items as $have ) {
						if ( $have['purpose'] === $item['purpose'] && 'custom' !== $item['purpose'] && $have['active'] && preg_grep( '/^' . preg_quote( $parts[0], '/' ) . '(:|$)/', $have['locations'] ) ) {
							return false;
						}
					}
					return true;
				} );
				if ( ! $free ) {
					continue;
				}
				$item['locations'] = array_values( $free );
				$items[ $id ]      = $item;
			}
			$added[] = $id;
		}
		if ( $added ) {
			WPOG_Consents::save_all( array_values( $items ) );
		}
		update_option( self::OFFERED, $offered, false );
		return $added;
	}

	private static function publish( $choices ) {
		$pages = self::pages();
		$out   = array();
		$ready = array();
		// First all the pages, then the versions: the documents link to each other.
		foreach ( WPOG_Documents::TYPES as $type ) {
			$choice = isset( $choices[ $type ] ) ? $choices[ $type ] : '';
			if ( ! WPOG_Documents::applies( $type ) || 'skip' === $choice ) {
				continue;
			}
			$page = isset( $pages[ $type ] ) ? $pages[ $type ] : null;
			if ( $page && $page['own_text'] && ! in_array( $choice, array( 'replace', 'create' ), true ) ) {
				if ( 'publish' === $page['status'] ) {
					WPOG_Documents::link_page( $type, $page['page_id'] );
				}
				$out[ $type ] = array( 'kept' => true, 'page_id' => $page['page_id'], 'url' => $page['url'] );
				continue;
			}
			$ready[ $type ] = $page && 'create' !== $choice ? WPOG_Documents::place( $type, 'existing', $page['page_id'] ) : WPOG_Documents::place( $type, 'create' );
		}
		foreach ( $ready as $type => $page_id ) {
			$result       = is_wp_error( $page_id ) ? $page_id : WPOG_Documents::publish( $type, array( 'mode' => 'existing', 'page_id' => $page_id, 'reason' => __( 'Guided setup', 'opengdpr' ) ) );
			$out[ $type ] = is_wp_error( $result ) ? array( 'error' => $result->get_error_message() ) : $result;
		}
		return $out;
	}

	/** What remains to be done by hand. */
	private static function next_steps() {
		$out   = array();
		$links = array();
		foreach ( WPOG_Documents::TYPES as $type ) {
			$url = WPOG_Documents::applies( $type ) ? WPOG_Settings::page_url( $type ) : '';
			if ( $url ) {
				$links[] = array( 'title' => WPOG_Documents::admin_title( $type ), 'url' => $url );
			}
		}
		$out[] = array(
			'id'        => 'footer',
			'title'     => __( 'Put the links in the footer', 'opengdpr' ),
			'text'      => __( 'Visitors must find these pages from every page of the site. Add them to your footer menu, together with the link that reopens the cookie choices.', 'opengdpr' ),
			'links'     => $links,
			'shortcode' => '[wpog_settings type="link"]',
			'url'       => wp_is_block_theme() ? admin_url( 'site-editor.php' ) : admin_url( 'nav-menus.php' ),
		);
		if ( '' === WPOG_Settings::get( 'setup', 'last_scan' ) ) {
			$out[] = array(
				'id'    => 'scan',
				'title' => __( 'Check which cookies the site uses', 'opengdpr' ),
				'text'  => __( 'The scan visits your pages and completes the cookie policy.', 'opengdpr' ),
				'url'   => admin_url( 'admin.php?page=wpog-services' ),
			);
		}
		return $out;
	}
}
