<?php
/**
 * "Do not sell or share my personal information", for sites with visitors from
 * the United States.
 *
 *   [liberonda_privacy_optout label="" type="link|button" class=""]   the same as the block liberonda-privacy/optout
 *   <a href="#lbp-optout"> or the class lbp-optout     any link of the owner
 *   liberondaPrivacyOptout.open(), .set( true ), .opted()           for scripts
 *
 * It works for everybody and never asks where the visitor is. Who opted out has
 * a cookie for 13 months, renewed at each visit; a browser that sends Global
 * Privacy Control gets the same one. In that time the notice does not come back
 * by itself, and a new yes counts only after a second, separate confirmation.
 *
 * Nothing starts without consent on this site, so opting out means that the
 * advertising services are refused. With the mode "limit" those that have a
 * documented call for it go on, but are told to limit the use of the data.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Opt_Out {

	const COOKIE = 'liberonda_privacy_optout';
	const DAYS   = 395;

	/** Official icon of California, from https://oag.ca.gov/privacy/ccpa/icons-download. Not included yet. */
	const ICON = 'assets/public/optout-icon.svg';

	/** Connected services that can go on in limited mode: { service: { part of its code, the call to put in front of it } }. For Google Ads it is one more argument. */
	const LIMITS = array(
		'meta-pixel'        => array( "fbq('init'", "fbq('dataProcessingOptions',['LDU'],0,0);" ),
		'pinterest-tag'     => array( "pintrk('load'", "pintrk('set',{opt_out_type:'LDP'});" ),
		'google-ads'        => array( "gtag('config','{id}'", '{restricted_data_processing:true}' ),
		'google-ad-manager' => array( 'googletag.enableServices()', 'googletag.pubads().setPrivacySettings({restrictDataProcessing:true});' ),
	);

	public static function init() {
		add_filter( 'liberonda_privacy_texts_catalog', array( __CLASS__, 'texts' ) );
		// After the settings for adverts, so that this call comes last.
		add_filter( 'liberonda_privacy_connections_catalogue', array( __CLASS__, 'limited' ), 20 );
		add_filter( 'liberonda_privacy_gate_script', array( __CLASS__, 'script' ), 5 );
		add_shortcode( 'liberonda_privacy_optout', array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'wp_footer', array( __CLASS__, 'footer' ), 6 );
		add_action( 'rest_api_init', function () {
			// Public: visitors opt out without an account. Same origin, three possible values, limited; stores nothing.
			Liberonda_Privacy_REST::open( 'POST', '/opt-out', array( __CLASS__, 'rest_store' ) );
		} );
	}

	public static function on() {
		return (bool) Liberonda_Privacy_Advertising::get( 'us_optout' );
	}

	public static function texts( $c ) {
		$t = function ( $label, $en, $it ) {
			return array( 'section' => 'optout', 'label' => $label, 'en' => $en, 'it' => $it );
		};
		return $c + array(
			// The words of the law of California (11 CCR 7013 and 7015).
			'optout_link'      => $t( 'Link', 'Do Not Sell or Share My Personal Information', 'Non vendere e non condividere i miei dati personali' ),
			'optout_choices'   => $t( 'Link, with the other name', 'Your Privacy Choices', 'Le tue scelte sulla privacy' ),
			'optout_title'     => $t( 'Title of the window', 'Your personal information', 'I tuoi dati personali' ),
			'optout_text'      => $t( 'Text of the window', 'If you accept cookies, this site lets advertising companies receive information about your visit. Some laws call this a sale or sharing of personal information. You can opt out at any time, without a reason and without an account.', 'Se accetti i cookie, questo sito permette ad aziende pubblicitarie di ricevere informazioni sulla tua visita. Alcune leggi lo chiamano vendita o condivisione di dati personali. Puoi opporti in ogni momento, senza spiegazioni e senza un account.' ),
			'optout_switch'    => $t( 'Switch', 'Opt out of sale and sharing', 'Mi oppongo a vendita e condivisione' ),
			'optout_is_out'    => $t( 'State: opted out', 'Opt-Out Request Honored. You have opted out in this browser.', 'Opposizione rispettata. Ti sei opposto in questo browser.' ),
			'optout_is_in'     => $t( 'State: not opted out', 'You have not opted out.', 'Non ti sei opposto.' ),
			'optout_gpc'       => $t( 'State: the browser asked for it by itself', 'Opt-Out Request Honored. Your browser sends the Global Privacy Control signal.', 'Opposizione rispettata. Il tuo browser invia il segnale Global Privacy Control.' ),
			'optout_sure'      => $t( 'Title when somebody wants to undo the opt-out', 'Allow sale and sharing again?', 'Vuoi permettere di nuovo vendita e condivisione?' ),
			'optout_sure_text' => $t( 'Text when somebody wants to undo the opt-out', 'You have opted out of the sale and sharing of your personal information. If you confirm, advertising companies can receive information about your visits again, within your choice about cookies.', 'Ti sei opposto alla vendita e alla condivisione dei tuoi dati personali. Se confermi, le aziende pubblicitarie possono ricevere di nuovo informazioni sulle tue visite, nei limiti della tua scelta sui cookie.' ),
			'optout_confirm'   => $t( 'Button: undo the opt-out', 'Yes, allow it', 'Sì, lo permetto' ),
			'optout_keep'      => $t( 'Button: stay opted out', 'Stay opted out', 'Resto opposto' ),
			'optout_close'     => $t( 'Button: close', 'Close', 'Chiudi' ),
		);
	}

	/* ------------------------------------------------------- Limited use */

	/** Services that go on after an opt-out. The code must be ours, or nobody would pass the call. */
	public static function limits() {
		return self::on() && 'limit' === Liberonda_Privacy_Advertising::get( 'us_mode' ) ? array_values( array_filter( array_keys( self::LIMITS ), function ( $slug ) {
			return null !== Liberonda_Privacy_Connections::running( $slug );
		} ) ) : array();
	}

	/** The call is in the code for everybody; the browser decides whether to run it. */
	public static function limited( $catalogue ) {
		if ( ! self::on() || 'limit' !== Liberonda_Privacy_Advertising::get( 'us_mode' ) ) {
			return $catalogue;
		}
		foreach ( self::LIMITS as $slug => $l ) {
			if ( isset( $catalogue[ $slug ] ) && is_string( $catalogue[ $slug ]['code'] ) ) {
				$code = $catalogue[ $slug ]['code'];
				$when = 'window.liberondaPrivacyOptout&&liberondaPrivacyOptout.opted()';
				$catalogue[ $slug ]['code'] = 'google-ads' === $slug
					? str_replace( $l[0], $l[0] . ',' . $when . '?' . $l[1] . ':{}', $code )
					: Liberonda_Privacy_Advertising::before( $code, $l[0], 'if(' . $when . '){' . $l[1] . '}' );
			}
		}
		return $catalogue;
	}

	/* ------------------------------------------------------- In the page */

	/** Right after the gate and before anything starts, because the code of the services asks for it. */
	public static function script( $js ) {
		// Not on the owner's other sites, which have no window to undo it.
		return self::on() && Liberonda_Privacy_Blocker::runs() ? $js . strtr( self::BROWSER, array( '%cookie%' => self::COOKIE, '%age%' => self::DAYS * DAY_IN_SECONDS, '"%limited%"' => wp_json_encode( self::limits() ) ) ) : $js;
	}

	/**
	 * The cookie is 1 after an opt-out and 0 after somebody confirmed that they
	 * want to undo it, which also counts more than the signal of their browser.
	 * The signal alone writes 1: if one day it is missing, that is not a yes.
	 */
	const BROWSER = <<<'JS'

(function(w,d,G){
var name='%cookie%',limited="%limited%",found=d.cookie.match(new RegExp('(?:^|; *)'+name+'=([01])')),mark=found?found[1]:'',told=[],gpc=navigator.globalPrivacyControl===true;
function write(v){d.cookie=name+'='+v+';path=/;max-age='+(v===''?0:%age%)+';SameSite=Lax'+(location.protocol==='https:'?';Secure':'');mark=v;}
var O=w.liberondaPrivacyOptout={
gpc:gpc,
wanted:[],
opted:function(){return mark==='1';},
state:function(){return mark;},
on:function(f){told.push(f);},
mark:function(v){write(v);told.forEach(function(f){f(mark);});},
denies:function(slug,category,now){
if(mark!=='1'||category!=='marketing'||(slug?limited.indexOf(slug)>-1:limited.length)){return false;}
if(now===true&&O.wanted.indexOf(slug)<0){O.wanted.push(slug);}
return true;
}
};
if(gpc&&mark===''){write('1');}
var c=G&&G.choice();
if(c&&mark==='1'){
var each={},cats={},k;
for(k in c.categories){cats[k]=c.categories[k];}
for(k in c.services){each[k]=c.services[k];}
((G.config&&G.config.services)||[]).forEach(function(s){if(O.denies(s.slug,s.category)){each[s.slug]=false;cats.marketing=false;}});
if(!limited.length){cats.marketing=false;}
G.restore(cats,each);
}
})(window,document,window.liberondaPrivacyGate);
JS;

	public static function config() {
		$texts = array();
		foreach ( array( 'title', 'text', 'switch', 'is_out', 'is_in', 'gpc', 'sure', 'sure_text', 'confirm', 'keep', 'close' ) as $key ) {
			$texts[ $key ] = Liberonda_Privacy_Texts::get( 'optout_' . $key );
		}
		return array(
			'texts'    => $texts,
			'limited'  => self::limits(),
			'endpoint' => rest_url( Liberonda_Privacy_REST::NS . '/opt-out' ),
		);
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'label' => '', 'type' => 'link', 'class' => '' ), $atts, 'liberonda_privacy_optout' );
		if ( ! self::on() ) {
			return '';
		}
		$class = implode( ' ', array_map( 'sanitize_html_class', explode( ' ', $atts['class'] ) ) );
		$class = trim( 'lbp-optout ' . ( 'button' === $atts['type'] ? 'wp-element-button button ' : '' ) . $class );
		return '<a href="#lbp-optout" class="' . esc_attr( $class ) . '">' . esc_html( $atts['label'] ? $atts['label'] : self::label() ) . ( $atts['label'] ? '' : self::icon() ) . '</a>';
	}

	/** "Your Privacy Choices" is allowed only with the official icon beside it. */
	private static function has_icon() {
		return is_readable( LIBERONDA_PRIVACY_PLUGIN_DIR . self::ICON );
	}

	private static function choices() {
		return 'choices' === Liberonda_Privacy_Advertising::get( 'us_label' ) && self::has_icon();
	}

	public static function label( $locale = null ) {
		return Liberonda_Privacy_Texts::get( self::choices() ? 'optout_choices' : 'optout_link', $locale );
	}

	private static function icon() {
		return self::choices() ? ' <img src="' . esc_url( LIBERONDA_PRIVACY_PLUGIN_URL . self::ICON ) . '" alt="" style="display:inline-block;width:auto;height:1em;vertical-align:-.12em">' : '';
	}

	public static function register() {
		if ( ! self::on() ) {
			return;
		}
		wp_register_script( 'liberonda_privacy_optout_block', LIBERONDA_PRIVACY_PLUGIN_URL . 'assets/public/optout-block.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-server-side-render' ), LIBERONDA_PRIVACY_VERSION, true );
		wp_localize_script( 'liberonda_privacy_optout_block', 'liberondaPrivacyOptoutBlock', array( 'title' => __( 'Do not sell or share', 'liberonda-privacy' ) ) );
		register_block_type( 'liberonda-privacy/optout', array(
			'api_version'           => 3,
			'title'                 => __( 'Do not sell or share', 'liberonda-privacy' ),
			'category'              => 'widgets',
			'supports'              => array( 'html' => false ),
			'editor_script_handles' => array( 'liberonda_privacy_optout_block' ),
			'render_callback'       => function () {
				return '<div class="wp-block-liberonda-privacy-optout">' . self::shortcode( array() ) . '</div>';
			},
		) );
	}

	public static function footer() {
		if ( self::on() && Liberonda_Privacy_Advertising::get( 'us_footer' ) && Liberonda_Privacy_Blocker::runs() ) {
			echo '<div style="padding:10px 20px;font-size:.9em;text-align:center">' . self::shortcode( array() ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in shortcode().
		}
	}

	public static function payload() {
		$names = array();
		foreach ( array_keys( self::LIMITS ) as $slug ) {
			$s       = Liberonda_Privacy_Services::get( $slug );
			$names[] = $s ? $s['name'] : $slug;
		}
		$owner = Liberonda_Privacy_Languages::owner();
		return array(
			'labels' => array( 'sell' => Liberonda_Privacy_Texts::get( 'optout_link', $owner ), 'choices' => Liberonda_Privacy_Texts::get( 'optout_choices', $owner ) ),
			'icon'   => self::has_icon(),
			'limits' => $names,
		);
	}

	/* -------------------------------------------------------------- REST */

	/** Sets the cookie again: browsers shorten the life of those that scripts write. Nothing is stored here. */
	public static function rest_store( WP_REST_Request $r ) {
		$origin = $r->get_header( 'origin' );
		if ( ! self::on() || ( $origin && ! in_array( wp_parse_url( $origin, PHP_URL_HOST ), Liberonda_Privacy_Services::own_hosts(), true ) ) || ! Liberonda_Privacy_REST::throttle( 'opt-out', 60 ) ) {
			return new WP_Error( 'liberonda_privacy_refused', 'Refused.', array( 'status' => 403 ) );
		}
		// Sent as plain text, so that it can leave while the page is closing.
		$body  = json_decode( $r->get_body(), true );
		$state = is_array( $body ) && isset( $body['state'] ) && in_array( $body['state'], array( '', '0', '1' ), true ) ? $body['state'] : null;
		if ( null === $state ) {
			return new WP_Error( 'liberonda_privacy_payload', 'Invalid choice.', array( 'status' => 400 ) );
		}
		if ( ! headers_sent() ) {
			setcookie( self::COOKIE, $state, array( 'expires' => '' === $state ? 1 : time() + self::DAYS * DAY_IN_SECONDS, 'path' => '/', 'secure' => is_ssl(), 'samesite' => 'Lax' ) );
		}
		$answer = new WP_REST_Response( array( 'state' => $state ) );
		$answer->header( 'Cache-Control', 'no-store, private, max-age=0' );
		return $answer;
	}
}
