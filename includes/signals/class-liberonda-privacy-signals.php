<?php
/**
 * Tells other software about the visitor's choice: Google's consent signals and
 * the WP Consent API. Everything runs in the browser, right after the gate.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Signals {

	public static function init() {
		add_filter( 'liberonda_privacy_gate_script', array( __CLASS__, 'script' ) );
		add_action( 'plugins_loaded', array( __CLASS__, 'connect' ), 20 );
	}

	/**
	 * In advanced mode Google's own tags load before the choice, with every
	 * signal denied. In basic mode they wait like any other service.
	 */
	public static function is_free( $slug ) {
		$g = Liberonda_Privacy_Settings::get( 'general' );
		if ( ! $g['consent_mode'] || ! $g['consent_mode_advanced'] ) {
			return false;
		}
		$s = Liberonda_Privacy_Services::get( $slug );
		return $s && ! empty( $s['google'] );
	}

	public static function script( $js ) {
		$g = Liberonda_Privacy_Settings::get( 'general' );
		if ( $g['consent_mode'] ) {
			$js .= self::google();
		}
		if ( $g['wp_consent_api'] && function_exists( 'wp_has_consent' ) ) {
			$js .= self::consent_api();
		}
		return $js;
	}

	/**
	 * The page is the same for everybody, so Google applies the region: outside the
	 * countries that ask for consent first, its tags start with everything granted,
	 * except adverts for who has opted out.
	 */
	private static function google() {
		$regions = 'europe' === Liberonda_Privacy_Settings::get( 'advertising', 'consent_regions' ) ? Liberonda_Privacy_Advertising::EUROPE : array();
		$js      = str_replace(
			array( '/*regions*/null', '/*out*/false', '/*later*/' ),
			$regions ? array( wp_json_encode( $regions ), '(w.liberondaPrivacyOptout?w.liberondaPrivacyOptout.opted():navigator.globalPrivacyControl===true)', "if(w.liberondaPrivacyOptout){w.liberondaPrivacyOptout.on(function(){if(!G.choice()){send(null,'update');}});}" ) : array( 'null', 'false', '' ),
			self::GOOGLE
		);
		return Liberonda_Privacy_Settings::get( 'advertising', 'url_passthrough' ) ? str_replace( '/*passthrough*/', "w.gtag('set','url_passthrough',true);", $js ) : str_replace( '/*passthrough*/', '', $js );
	}

	const GOOGLE = <<<'JS'

(function(w,G){
w.dataLayer=w.dataLayer||[];
w.gtag=w.gtag||function(){w.dataLayer.push(arguments);};
var regions=/*regions*/null;
function send(c,command,all){
var on=function(k){return all&&!(k==='marketing'&&/*out*/false)||c&&c[k]===true?'granted':'denied';};
var s={ad_storage:on('marketing'),ad_user_data:on('marketing'),ad_personalization:on('marketing'),analytics_storage:on('analytics'),functionality_storage:on('functional'),personalization_storage:on('functional'),security_storage:'granted'};
if(command==='default'){s.wait_for_update=500;if(regions&&!all){s.region=regions;}}
w.gtag('consent',command,s);
}
send(null,'default');
if(regions){send(null,'default',true);/*later*/}
/*passthrough*/w.gtag('set','ads_data_redaction',true);
G.on(function(choice){send(choice.categories,'update');w.dataLayer.push({event:'liberonda_privacy_consent_update'});});
})(window,window.liberondaPrivacyGate);
JS;

	/** That API calls "functional" what is strictly necessary here, and "preferences" our features. */
	private static function consent_api() {
		return <<<'JS'

(function(w,d,G){
w.wp_consent_type='optin';
var ready=false,choice=null;
function send(){
if(!ready||typeof w.wp_set_consent!=='function'){return;}
var c=choice?choice.categories:{},v=function(k){return c[k]===true?'allow':'deny';};
w.wp_set_consent('functional','allow');
if(!choice){return;}
w.wp_set_consent('preferences',v('functional'));
w.wp_set_consent('statistics',v('analytics'));
w.wp_set_consent('statistics-anonymous',v('analytics'));
w.wp_set_consent('marketing',v('marketing'));
if(typeof w.wp_set_service_consent==='function'){Object.keys(choice.services||{}).forEach(function(k){w.wp_set_service_consent(k,choice.services[k]===true);});}
}
G.on(function(c){choice=c;send();});
d.addEventListener('DOMContentLoaded',function(){ready=true;d.dispatchEvent(new CustomEvent('wp_consent_type_defined'));send();});
})(window,document,window.liberondaPrivacyGate);
JS;
	}

	/** Server side of the WP Consent API. */
	public static function connect() {
		if ( ! function_exists( 'wp_has_consent' ) || ! Liberonda_Privacy_Settings::get( 'general', 'wp_consent_api' ) || ! Liberonda_Privacy_Settings::get( 'general', 'enabled' ) ) {
			return;
		}
		add_filter( 'wp_consent_api_registered_' . LIBERONDA_PRIVACY_PLUGIN_BASENAME, '__return_true' );
		add_filter( 'wp_get_consent_type', function () {
			return 'optin';
		} );
		// Otherwise its own copy of the choice would expire after a month.
		add_filter( 'wp_consent_api_cookie_expiration', array( 'Liberonda_Privacy_Consent', 'duration' ) );
	}
}
