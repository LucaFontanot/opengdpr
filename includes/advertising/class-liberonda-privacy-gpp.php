<?php
/**
 * Global Privacy Platform: the signal with which Google Ad Manager and the
 * exchanges read the opt-out of a visitor from the United States. The work is
 * done by gpp.js in the browser, because the page is the same for everybody.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_GPP {

	public static function init() {
		// After the opt-out, before the signals to the providers.
		add_filter( 'liberonda_privacy_gate_script', array( __CLASS__, 'script' ), 6 );
		add_filter( 'liberonda_privacy_geo_needed', function ( $needed ) {
			return $needed || self::on();
		} );
	}

	/** Without a way to opt out the signal would say nothing true. */
	public static function on() {
		return Liberonda_Privacy_Opt_Out::on() && Liberonda_Privacy_Advertising::get( 'gpp' );
	}

	public static function script( $js ) {
		return self::on() && Liberonda_Privacy_Blocker::runs() ? $js . str_replace( '"%where%"', Liberonda_Privacy_Public::json( rest_url( Liberonda_Privacy_REST::NS . '/where' ) ), self::WHERE ) . Liberonda_Privacy_Advertising::inline( 'gpp.js' ) : $js;
	}

	/**
	 * Asks for the state once in a visit. A cache could repeat the answer given to
	 * somebody else, so only the one with our random word counts.
	 */
	const WHERE = <<<'JS'

window.liberondaPrivacyGppConfig={where:function(done){
var key='liberonda_privacy_region',known=null,word=Math.random().toString(36).slice(2,12)+Date.now().toString(36);
try{known=sessionStorage.getItem(key);}catch(e){}
if(known!==null){setTimeout(function(){done(known);});return;}
fetch("%where%",{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({n:word})}).then(function(r){return r.json();}).then(function(a){
var region=a&&a.n===word&&a.by!=='unknown'?String(a.region||a.country||''):'';
if(region){try{sessionStorage.setItem(key,region);}catch(e){}}
done(region);
}).catch(function(){done('');});
}};
JS;
}
