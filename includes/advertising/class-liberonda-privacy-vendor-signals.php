<?php
/**
 * Repeats the visitor's choice to the providers that have a call for it.
 *
 * The code of a service starts only after consent, so the important moment is
 * the withdrawal: the provider hears it before the page loads again. The calls
 * are those in the documentation of each provider, or in its own script.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Vendor_Signals {

	/**
	 * { service: { name of the function, what to do } }. In the code "f" is the
	 * function of the provider, "on" says whether the service is allowed and "ads"
	 * whether marketing is.
	 */
	const CALLS = array(
		'meta-pixel'        => array( 'fbq', "f('consent',on?'grant':'revoke');" ),
		'microsoft-ads'     => array( 'uetq', "f.push('consent','update',{ad_storage:on?'granted':'denied'});" ),
		'microsoft-clarity' => array( 'clarity', "f('consentv2',{ad_Storage:on&&ads?'granted':'denied',analytics_Storage:on?'granted':'denied'});" ),
		'tiktok-pixel'      => array( 'ttq', "var c=on?'grantConsent':'revokeConsent';if(typeof f[c]==='function'){f[c]();}else{f.push([c]);}" ),
		'pinterest-tag'     => array( 'pintrk', "f('setconsent',on);" ),
		'amazon-ads'        => array( 'amznConsent', "f({countryCode:'%s',enableAdStorage:on,enableUserData:on});" ),
		'matomo'            => array( '_paq', "f.push([on?'setConsentGiven':'forgetConsentGiven']);f.push([on?'setCookieConsentGiven':'forgetCookieConsentGiven']);" ),
		'matomo-cloud'      => array( '_paq', "f.push([on?'setConsentGiven':'forgetConsentGiven']);f.push([on?'setCookieConsentGiven':'forgetCookieConsentGiven']);" ),
	);

	public static function init() {
		add_filter( 'liberonda_privacy_gate_script', array( __CLASS__, 'script' ), 20 );
	}

	public static function payload() {
		$told  = array();
		$quiet = array();
		foreach ( Liberonda_Privacy_Services::active() as $slug => $s ) {
			if ( isset( self::CALLS[ $slug ] ) || ! empty( $s['google'] ) ) {
				$told[] = $s['name'];
			} elseif ( 'marketing' === $s['category'] && empty( $s['embed'] ) ) {
				$quiet[] = $s['name'];
			}
		}
		return compact( 'told', 'quiet' );
	}

	/** Nothing on a site that uses none of these services. */
	public static function script( $js ) {
		$rows = '';
		foreach ( Liberonda_Privacy_Advertising::in_use( array_keys( self::CALLS ) ) as $slug => $s ) {
			list( $name, $call ) = self::CALLS[ $slug ];
			$rows .= "'" . $slug . "':['" . $name . "',function(f,on,ads){" . str_replace( '%s', self::country(), $call ) . '}],';
		}
		return '' === $rows ? $js : $js . str_replace( '/*rows*/', rtrim( $rows, ',' ), self::BROWSER );
	}

	/** Amazon wants a country: the one of the connection, or that of the owner. */
	private static function country() {
		$amazon  = Liberonda_Privacy_Connections::running( 'amazon-ads' );
		$country = strtoupper( $amazon && ! empty( $amazon['country'] ) ? $amazon['country'] : Liberonda_Privacy_Settings::get( 'profile', 'country' ) );
		return preg_match( '/^[A-Z]{2}$/', $country ) ? $country : 'IT';
	}

	/**
	 * A provider is told only if its function exists. When a service starts, its
	 * function appears a moment later, so the site asks again a few times.
	 */
	const BROWSER = <<<'JS'

(function(w,G){
var calls={/*rows*/},told={},turn=0;
function tell(slug,choice){
var name=calls[slug][0],f=w[name];
if(!f){return false;}
var on=G.allowed(slug)===true,ads=!!choice.categories&&choice.categories.marketing===true,state=on+' '+ads;
if(told[slug]!==state){told[slug]=state;try{calls[slug][1](f,on,ads);}catch(e){}}
return true;
}
G.on(function(choice){
var mine=++turn,left=Object.keys(calls).filter(function(slug){return !tell(slug,choice)&&G.allowed(slug);}),waits=[0,300,1000,3000,8000];
(function again(){
if(!left.length||!waits.length){return;}
setTimeout(function(){if(mine===turn){left=left.filter(function(slug){return !tell(slug,choice);});again();}},waits.shift());
}());
});
})(window,window.liberondaPrivacyGate);
JS;
}
