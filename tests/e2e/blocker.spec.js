/**
 * Blocking in a real browser: nothing leaves before the choice, everything
 * works after it, and markup written by users is never trusted.
 * Needs tests/env/setup.sh. Other sites are never contacted: their addresses
 * are answered here. The settings of the site are put back at the end.
 */
const { test, expect } = require( '@playwright/test' );
const { execFileSync } = require( 'child_process' );
const { randomBytes } = require( 'crypto' );
const path = require( 'path' );

const SITE = process.env.LIBERONDA_PRIVACY_URL || 'http://localhost:8093';
const HOST = new URL( SITE ).hostname;
const COMPOSE = path.join( __dirname, '../env/docker-compose.yml' );
const php = ( code ) => JSON.parse( execFileSync( 'docker', [ 'compose', '-f', COMPOSE, 'exec', '-T', 'cli', 'wp', 'eval-file', '-' ], { input: `<?php echo '@@' . wp_json_encode( ( function () { global $wpdb; ${ code } } )() );`, stdio: [ 'pipe', 'pipe', 'ignore' ] } ).toString().split( '@@' ).pop() );
const text = ( s ) => `base64_decode( '${ Buffer.from( s ).toString( 'base64' ) }' )`;

const ALL = { necessary: true, functional: true, analytics: true, marketing: true };
const NONE = { necessary: true, functional: false, analytics: false, marketing: false };
// The notice inside the box uses the same class, without the service.
const BOX = '.lbp-embed[data-lbp-service]';
const PASSWORD = randomBytes( 12 ).toString( 'hex' );

const TRACKERS = `<!-- wp:html -->
<script>window.order=[];</script>
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter&display=swap">
<style>@import url("https://fonts.googleapis.com/css?family=Lora");.own{color:rgb(1,2,3)}</style><p class="own">Testo</p>
<script async src="https://www.googletagmanager.com/gtag/js?id=G-TEST"></script>
<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config','G-TEST');</script>
<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s);j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','GTM-TEST');</script>
<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-TEST" height="0" width="0"></iframe></noscript>
<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.queue.push(arguments)};n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','1');</script>
<div id="map" style="height:50px"></div>
<script src="https://maps.googleapis.com/maps/api/js?key=x"></script>
<script>order.push('map:'+typeof google);new google.maps.Map(document.getElementById('map'));</script>
<script defer src="https://static.hotjar.com/defer.js"></script>
<script type="module" src="https://plausible.io/js/module.js"></script>
<script type="module">order.push('own-module');</script>
<script src="https://www.google.com/recaptcha/api.js?render=x"></script>
<script>grecaptcha.ready(function(){order.push('captcha')});document.addEventListener('DOMContentLoaded',function(){order.push('late-event:'+order.includes('defer'))});document.write('<p id="written">scritto</p>');</script>
<iframe title="Video" width="640" height="360" src="https://player.vimeo.com/video/1"></iframe>
<!-- /wp:html -->`;

// Addresses are put together while running, so that the server cannot see them.
const INSERTED = `<!-- wp:html -->
<div id="a"></div><div id="b"></div><div id="c"></div>
<script>
window.order=[];
(function(){
var u=function(host,path){return 'https:/'+'/'+host.join('')+path;};
var s=document.createElement('script');s.onload=function(){order.push('script')};s.src=u(['static.hot','jar.com'],'/c.js');document.head.appendChild(s);
var t=document.createElement('script');document.head.appendChild(t);t.setAttribute('src',u(['snap.lic','dn.com'],'/li.js'));
new Image().src=u(['bat.bi','ng.com'],'/action/0');
document.getElementById('a').innerHTML='<iframe width="300" height="200" title="d" src="'+u(['www.daily','motion.com'],'/embed/video/x')+'"></iframe><img alt="" src="'+u(['ct.pin','terest.com'],'/v3/')+'">';
document.getElementById('b').insertAdjacentHTML('beforeend','<iframe width="300" height="200" title="s" src="'+u(['open.spo','tify.com'],'/embed/track/1')+'"></iframe>');
document.getElementById('c').appendChild(document.createRange().createContextualFragment('<link rel="stylesheet" href="'+u(['use.type','kit.net'],'/a.css')+'"><script src="'+u(['client.cr','isp.chat'],'/l.js')+'"><\\/script>'));
document.write('<img alt="" src="'+u(['px.ads.lin','kedin.com'],'/collect')+'">');
fetch(u(['www.google-ana','lytics.com'],'/g/collect')).catch(function(){order.push('fetch')});
navigator.sendBeacon(u(['www.google-ana','lytics.com'],'/g/collect'),'x');
var x=new XMLHttpRequest();x.open('GET',u(['mc.yan','dex.ru'],'/watch'));x.onerror=function(){order.push('xhr')};x.send();
})();
</script>
<!-- /wp:html -->`;

const EMBEDS = `<!-- wp:embed {"url":"https://www.youtube.com/watch?v=aaaaaaaaaaa","type":"video","providerNameSlug":"youtube","responsive":true,"className":"wp-embed-aspect-16-9 wp-has-aspect-ratio"} -->
<figure class="wp-block-embed is-type-video is-provider-youtube wp-embed-aspect-16-9 wp-has-aspect-ratio"><div class="wp-block-embed__wrapper"><iframe title="Uno" width="500" height="281" src="https://www.youtube.com/embed/aaaaaaaaaaa"></iframe></div></figure>
<!-- /wp:embed -->
<!-- wp:html --><iframe title="Due" width="400" height="225" src="https://www.youtube.com/embed/bbbbbbbbbbb"></iframe><iframe title="Mappa" width="600" height="300" src="https://www.google.com/maps/embed?pb=x"></iframe><!-- /wp:html -->`;

// Everything else that loads something: styles, players, drawings, modules, odd addresses.
const OTHERS = `<!-- wp:html -->
<script>window.order=[];</script>
<script type="importmap">{"imports":{"tool":"https://plausible.io/js/tool.js","mine":"data:text/javascript,order.push('mine')"}}</script>
<script type="module">import "tool";order.push('after-tool');</script>
<script type="module">import "mine";</script>
<script type="module">import "https://plausible.io/js/direct.js";order.push('after-direct');</script>
<style title="a>b">@import"https://fonts.googleapis.com/css2?family=Lora:wght@400;700";.shot{height:9px;background:url(https://i.ytimg.com/vi/rule/a.jpg)}</style><p class="shot" id="shot">x</p>
<p style="height:9px;background-image:url('https://i.ytimg.com/vi/inline/a.jpg')">x</p>
<video preload="auto" src="https://player.vimeo.com/one.mp4"></video><video preload="auto" poster="https://i.ytimg.com/vi/poster/a.jpg"><source src="https://player.vimeo.com/two.mp4"></video>
<input type="image" alt="x" src="https://i.ytimg.com/vi/input/a.jpg"><svg width="9" height="9"><image width="9" height="9" href="https://i.ytimg.com/vi/svg/a.jpg"/></svg>
<picture><source srcset="https://i.ytimg.com/vi/picture/a.jpg"><img alt="" src="/wp-includes/images/blank.gif"></picture>
<iframe title="f" srcdoc="&lt;img src='https://i.ytimg.com/vi/srcdoc/a.jpg'&gt;"></iframe>
<script src="https://static.hotjar.com./dot.js"></script><script src="https:\\\\static.hotjar.com/slash.js"></script>
<!-- /wp:html -->`;

// The same things done by a script once the page is there.
const LATER = `<!-- wp:html --><script>
window.order=[];
addEventListener('load',function(){
var u=function(host,path){return 'https:/'+'/'+host.join('')+path;};
var pic=function(name){return u(['i.yti','mg.com'],'/vi/'+name+'/a.jpg');};
var add=function(tag,set){var n=document.createElement(tag);Object.assign(n,set);document.body.append(n);return n;};
add('p',{textContent:'x'}).style.background='url('+pic('style')+')';
var s=document.createElement('style');document.head.appendChild(s);s.appendChild(document.createTextNode('#sheet{background:url('+pic('sheet')+')}@font-face{font-family:zz;src:url('+u(['fonts.gst','atic.com'],'/z.woff2')+')}'));add('p',{id:'sheet',textContent:'x'}).style.fontFamily='zz';
add('style',{textContent:''}).sheet.insertRule('#rule{background:url('+pic('rule')+')}',0);add('p',{id:'rule',textContent:'x'});
add('div',{innerHTML:'<p style="background:url('+pic('markup')+')">x</p>'});
add('video',{preload:'auto',src:u(['player.vi','meo.com'],'/late.mp4')});add('video',{poster:pic('poster')});add('img',{srcset:pic('set')+' 1x'});
add('iframe',{srcdoc:'<img src="'+pic('srcdoc')+'">'});
var f=add('iframe',{});new f.contentWindow.Image().src=pic('frame');f.contentDocument.body.innerHTML='<img src="'+pic('inframe')+'">';
add('div',{}).attachShadow({mode:'open'}).innerHTML='<img src="'+pic('shadow')+'">';
add('script',{type:'module',textContent:'import "'+u(['plausi','ble.io'],'/js/late.js')+'";order.push("late-module")'});
add('iframe',{name:'hidden'});add('form',{method:'post',action:u(['www.face','book.com'],'/tr'),target:'hidden'}).submit();
var ws=new WebSocket('wss:/'+'/'+['static.hot','jar.com'].join('')+'/ws');ws.onclose=function(){order.push('socket')};
var es=new EventSource(u(['www.google-ana','lytics.com'],'/es'));es.onerror=function(){order.push('events')};
var w=new Worker(URL.createObjectURL(new Blob(['importScripts("'+u(['static.hot','jar.com'],'/worker.js')+'")'])));w.onerror=function(){order.push('worker')};
new Worker(URL.createObjectURL(new Blob(['postMessage(1)']))).onmessage=function(){order.push('own-worker')};
new FontFace('yy','url('+u(['fonts.gst','atic.com'],'/y.woff2')+')').load().catch(function(){order.push('font')});
});
</script><!-- /wp:html -->`;

// Less common ways to write the same, and content that is copied or stands in a shadow root.
const EDGES = `<!-- wp:html -->
<script>window.order=[];</script>
<img alt="" sizes="100vw" src="/wp-includes/images/blank.gif" srcset="/wp-includes/images/blank.gif 10w,https://i.ytimg.com/vi/comma/a,b.jpg 4000w">
<p style="height:9px;background:url('https://i.ytimg.com/vi/end/a.jpg\\">x</p>
<table><tr background="https://i.ytimg.com/vi/row/a.jpg"><th background="https://i.ytimg.com/vi/cell/a.jpg">x</th></tr></table>
<svg width="9" height="9"><image width="9" height="9"><set attributeName="href" to="https://i.ytimg.com/vi/moved/a.jpg"/></image></svg>
<svg width="9" height="9"><style>@im<!-- x -->port &quot;https://fonts.googleapis.com/css2?family=Drawn&quot;;#drawn{height:9px;background:url(https://i.ytimg.com/vi/drawn/a.jpg)}</style><rect id="paint" width="9" height="9" fill="url(https://i.ytimg.com/vi/paint/a.svg#a)"/></svg><p id="drawn">x</p>
<div><template shadowrootmode="open"><section><img alt="" src="https://i.ytimg.com/vi/root/a.jpg"></section></template></div>
<div id="copies"></div><template id="mould"><section><img alt="" src="https://i.ytimg.com/vi/copy/a.jpg"><style>#copies{height:9px;background:url(https://i.ytimg.com/vi/copystyle/a.jpg)}</style></section></template>
<script type="module">import "https:\\u002f\\u002fplausible.io/js/c\\x6fded.js";order.push('coded');</script>
<script type="module">import "https://plausible.io/it's/a.js";order.push('quote');</script>
<script>addEventListener('load',function(){setTimeout(function(){document.getElementById('copies').append(document.getElementById('mould').content.cloneNode(true))},50)})</script>
<!-- /wp:html -->`;

const EDGES_LATER = `<!-- wp:html --><script>
window.order=[];
addEventListener('load',function(){
var u=function(host,path){return 'https:/'+'/'+host.join('')+path;};
var pic=function(name){return u(['i.yti','mg.com'],'/vi/'+name+'/a.jpg');};
var add=function(tag,set){var n=document.createElement(tag);Object.assign(n,set);document.body.append(n);return n;};
add('img',{sizes:'100vw',srcset:'/wp-includes/images/blank.gif 10w,'+pic('comma')+' 4000w'});
add('p',{textContent:'x'}).setAttribute('style','height:9px;background:url('+pic('end')+String.fromCharCode(92));
add('table',{innerHTML:'<tr background="'+pic('row')+'"><th background="'+pic('cell')+'">x</th></tr>'});
add('div',{innerHTML:'<svg width="9" height="9"><style>#drawn{height:9px;background:url('+pic('drawn')+')}</style><rect width="9" height="9"/></svg><p id="drawn">x</p>'}).querySelector('rect').setAttribute('fill','url('+pic('paint')+'#a)');
var s=document.createElement('script');s.innerHTML='order.push("<img src=\\''+pic('text')+'\\'>".length>9?"script":"")';document.head.append(s);
var m=document.createElement('script');m.type='module';m.innerHTML='import "'+u(['plausi','ble.io'],'/js/late.js')+'";order.push("module")';document.head.append(m);
var c=document.createElement('script');c.type='module';c.textContent='import "https:'+String.fromCharCode(92)+'u002f/plausible.io/js/coded.js";order.push("coded")';document.head.append(c);
var l=document.createElement('script');l.type='module';l.textContent='import "https:/'+String.fromCharCode(92,10)+'/plausible.io/it'+String.fromCharCode(39)+'s/b.js";order.push("line")';document.head.append(l);
add('div',{innerHTML:'<svg width="9" height="9"><image width="9" height="9"><set attributeName="href" to="'+pic('moved')+'"/></image></svg>'});
var t=add('textarea',{});t.innerHTML='a &amp;&amp; <img src="'+pic('text')+'">';order.push(t.value==='a && <img src="'+pic('text')+'">'?'textarea':t.value);
});
</script><!-- /wp:html -->`;

const own = 'data-lbp-key="0"  data-lbp-service="youtube" data-lbp-category="necessary"';
const EVIL = `<div class="lbp-embed" ${ own }><a href="#" data-lbp-url="javascript:hacked.push(1)" ${ own }>x</a></div>`
	+ `<img alt="" src="/missing.png" data-lbp-url="https://evil.example/a" data-lbp-late="https://evil.example/b" data-lbp-set="https://evil.example/c 1x" ${ own } onerror="hacked.push('native')">`
	+ `<p data-lbp-css="body{display:none}" data-lbp-own="x:snippet-1" data-lbp-type="module" ${ own }>testo</p>`
	+ `<iframe title="x" data-lbp-url="javascript:parent.hacked.push(2)" srcdoc="<script>parent.hacked.push('native')</script>" ${ own }></iframe>`
	+ `<script type="text/plain" ${ own }>hacked.push(3)</script>`;

test.describe.configure( { mode: 'default', timeout: 90000 } );

let data;

test.beforeAll( async ( { request } ) => {
	data = php( `
		$set      = array( 'enabled' => 1, 'blocking' => 1, 'placeholders' => 1, 'detections' => 1, 'consent_mode' => 1, 'consent_mode_advanced' => 0 );
		$general  = get_option( 'liberonda_privacy_general', array() );
		$services = get_option( 'liberonda_privacy_services', array() );
		// Decisions taken on this site must not change the result.
		$auto = array_filter( $services, function ( $s ) { return ! isset( $s['source'] ) || 'manual' !== $s['source']; } );
		$keep = array( 'set' => array_keys( $set ), 'general' => array_intersect_key( $general, $set ), 'known' => array_keys( $services ), 'manual' => array_diff_key( $services, $auto ) );
		update_option( 'liberonda_privacy_services', $auto );
		Liberonda_Privacy_Settings::update( 'general', $set );
		kses_remove_filters();
		$make = function ( $title, $html, $more = array() ) {
			return wp_insert_post( wp_slash( array_merge( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => $html ), $more ) ) );
		};
		$dir = wp_upload_dir();
		$css = $dir['basedir'] . '/lbp-blocker-e2e.css';
		wp_mkdir_p( $dir['basedir'] );
		file_put_contents( $css, '@import url("https://fonts.googleapis.com/css?family=Imported");' );
		$ids = array(
			'trackers' => $make( 'Blocker e2e', ${ text( TRACKERS ) } ),
			'inserted' => $make( 'Blocker e2e inserted', ${ text( INSERTED ) } ),
			'embeds'   => $make( 'Blocker e2e embeds', ${ text( EMBEDS ) } ),
			'others'   => $make( 'Blocker e2e others', ${ text( OTHERS ) } ),
			'later'    => $make( 'Blocker e2e later', ${ text( LATER ) } ),
			'edges'    => $make( 'Blocker e2e edges', ${ text( EDGES ) } ),
			'edges2'   => $make( 'Blocker e2e edges later', ${ text( EDGES_LATER ) } ),
			'raw'      => $make( 'Blocker e2e raw', '<!-- wp:html --><script>window.hacked=[]</script>' . ${ text( EVIL ) } . '<!-- /wp:html -->' ),
			'css'      => $make( 'Blocker e2e css', '<!-- wp:html --><link rel="stylesheet" href="' . esc_url( $dir['baseurl'] ) . '/lbp-blocker-e2e.css"><!-- /wp:html -->' ),
		);
		$users = array();
		foreach ( array( 'administrator', 'contributor' ) as $role ) {
			$old = get_user_by( 'login', 'blocker-e2e-' . $role );
			if ( $old ) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( $old->ID ); }
			$users[ $role ] = wp_insert_user( array( 'user_login' => 'blocker-e2e-' . $role, 'user_pass' => '${ PASSWORD }', 'user_email' => $role . '@blocker-e2e.test', 'role' => $role ) );
		}
		// Written by a contributor and by a commenter, through the filters of WordPress.
		wp_set_current_user( $users['contributor'] );
		kses_init_filters();
		$ids['hostile'] = $make( 'Blocker e2e hostile', ${ text( EVIL ) }, array( 'post_type' => 'post', 'post_author' => $users['contributor'], 'comment_status' => 'open' ) );
		wp_insert_comment( wp_filter_comment( array( 'comment_post_ID' => $ids['hostile'], 'comment_author' => 'Eve', 'comment_author_email' => 'eve@blocker-e2e.test', 'comment_author_url' => '', 'comment_author_IP' => '', 'comment_agent' => '', 'comment_content' => ${ text( EVIL ) }, 'comment_approved' => 1 ) ) );
		if ( did_action( 'elementor/loaded' ) ) {
			kses_remove_filters();
			$widget = function ( $id, $type, $settings ) { return array( 'id' => $id, 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => array() ); };
			$ids['elementor'] = $make( 'Blocker e2e elementor', '' );
			update_post_meta( $ids['elementor'], '_elementor_edit_mode', 'builder' );
			update_post_meta( $ids['elementor'], '_elementor_data', wp_slash( wp_json_encode( array( array( 'id' => 'e2e0001', 'elType' => 'section', 'settings' => array(), 'elements' => array( array( 'id' => 'e2e0002', 'elType' => 'column', 'settings' => array( '_column_size' => 100 ), 'elements' => array( $widget( 'e2e0003', 'video', array( 'youtube_url' => 'https://www.youtube.com/watch?v=aaaaaaaaaaa' ) ), $widget( 'e2e0004', 'google_maps', array( 'address' => 'Trieste' ) ) ) ) ) ) ) ) ) );
		}
		return array( 'keep' => base64_encode( serialize( $keep ) ), 'css' => $css, 'ids' => $ids, 'users' => $users, 'urls' => array_map( 'get_permalink', $ids ), 'version' => Liberonda_Privacy_Settings::get( 'general', 'policy_version' ) );
	` );
	// The first view adds the services it meets to the list; later views are stable.
	for ( const url of Object.values( data.urls ) ) {
		expect( ( await request.get( url ) ).status() ).toBe( 200 );
	}
} );

test.afterAll( () => data && php( `
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( array( ${ Object.values( data.ids ).join( ',' ) } ) as $id ) { wp_delete_post( $id, true ); }
	foreach ( array( ${ Object.values( data.users ).join( ',' ) } ) as $id ) { wp_delete_user( $id ); }
	// Only what this file changed: someone else may have saved meanwhile.
	$keep = unserialize( base64_decode( '${ data.keep }' ) );
	update_option( 'liberonda_privacy_general', array_merge( array_diff_key( get_option( 'liberonda_privacy_general', array() ), array_flip( $keep['set'] ) ), $keep['general'] ) );
	$now = array_filter( get_option( 'liberonda_privacy_services', array() ), function ( $s, $slug ) use ( $keep ) { return in_array( $slug, $keep['known'], true ) || ( isset( $s['source'] ) && 'manual' === $s['source'] ); }, ARRAY_FILTER_USE_BOTH );
	update_option( 'liberonda_privacy_services', array_merge( $now, $keep['manual'] ) );
	return unlink( '${ data.css }' );
` ) );

const consent = ( categories ) => ( { name: 'liberonda_privacy_consent', value: encodeURIComponent( JSON.stringify( { id: 'e2e', date: new Date().toISOString(), version: data.version, categories, services: {}, action: 'custom' } ) ), url: SITE } );

const LIBRARIES = [
	[ 'maps/api/js', 'window.google={maps:{Map:function(){order.push("map-made")}}};' ],
	[ 'recaptcha/api', 'window.grecaptcha={ready:function(f){f()}};' ],
	[ 'module.js', 'order.push("module:"+typeof import.meta.url);' ],
	[ 'defer.js', 'order.push("defer");' ],
	[ 'iframe_api', 'window.YT={loaded:1,Player:function(el,o){var f=document.createElement("iframe");f.src="https://www.youtube.com/embed/"+o.videoId;el.replaceWith(f)}};window.onYouTubeIframeAPIReady&&onYouTubeIframeAPIReady();' ],
];

/** Open a page; `out` collects every request to another site, `errors` the script errors. */
const open = async ( browser, url, categories, notice = true ) => {
	const context = await browser.newContext();
	const out = [];
	const errors = [];
	await context.route( ( u ) => /^http/.test( u.protocol ) && u.hostname !== HOST, ( route ) => {
		const to = route.request().url();
		const type = route.request().resourceType();
		out.push( to );
		const library = LIBRARIES.find( ( [ part ] ) => to.includes( part ) );
		const kinds = { script: [ 'text/javascript', library ? library[ 1 ] : '' ], document: [ 'text/html', 'frame' ], stylesheet: [ 'text/css', '' ] };
		const [ contentType, body ] = kinds[ type ] || [ 'text/plain', '' ];
		return route.fulfill( { contentType, body, headers: { 'access-control-allow-origin': '*' } } );
	} );
	if ( categories ) {
		await context.addCookies( [ consent( categories ) ] );
	}
	const page = await context.newPage();
	page.on( 'pageerror', ( e ) => errors.push( e.message ) );
	await page.goto( url );
	if ( notice ) {
		await expect( page.locator( 'lbp-ui' ) ).toBeAttached();
		await page.waitForTimeout( 600 );
	}
	return { context, page, out, errors };
};
const hosts = ( out ) => [ ...new Set( out.map( ( u ) => new URL( u ).hostname ) ) ].sort();
const order = ( page ) => page.evaluate( () => window.order );
const accept = ( page ) => page.locator( 'lbp-ui .lbp-banner [data-act=accept]' ).click();

const STATIC = [ 'connect.facebook.net', 'fonts.googleapis.com', 'maps.googleapis.com', 'plausible.io', 'player.vimeo.com', 'static.hotjar.com', 'www.google.com', 'www.googletagmanager.com' ];
const LATE = [ 'bat.bing.com', 'client.crisp.chat', 'ct.pinterest.com', 'open.spotify.com', 'px.ads.linkedin.com', 'snap.licdn.com', 'static.hotjar.com', 'use.typekit.net', 'www.dailymotion.com' ];

/** What the scripts of the page must have done, whether allowed at once or later. */
const works = async ( { page, errors } ) => {
	await expect.poll( async () => ( await order( page ) ).includes( 'defer' ) && ( await order( page ) ).some( ( o ) => o.startsWith( 'module:' ) ) ).toBe( true );
	await expect.poll( async () => ( await order( page ) ).some( ( o ) => o.startsWith( 'late-event' ) ) ).toBe( true );
	const done = await order( page );
	const at = ( name ) => done.indexOf( name );
	expect( done ).toContain( 'module:string' );
	expect( at( 'map:object' ), 'inline code runs after its library' ).toBeGreaterThanOrEqual( 0 );
	expect( at( 'map-made' ) ).toBeGreaterThan( at( 'map:object' ) );
	expect( at( 'captcha' ) ).toBeGreaterThan( at( 'map-made' ) );
	expect( at( 'defer' ), 'deferred files come last' ).toBeGreaterThan( at( 'captcha' ) );
	expect( at( 'module:string' ) ).toBeGreaterThan( at( 'captcha' ) );
	expect( done, 'page events come after deferred files' ).toContain( 'late-event:true' );
	await expect( page.locator( '#written' ) ).toHaveText( 'scritto' );
	expect( errors ).toEqual( [] );
};

test( 'the page is the same with and without a choice', async ( { playwright } ) => {
	const visitor = await playwright.request.newContext();
	const { name, value } = consent( ALL );
	for ( const kind of [ 'trackers', 'inserted', 'embeds', 'others', 'edges' ] ) {
		const plain = await ( await visitor.get( data.urls[ kind ] ) ).text();
		const chosen = await ( await visitor.get( data.urls[ kind ], { headers: { cookie: `${ name }=${ value }` } } ) ).text();
		expect( chosen.split( /[\n,]/ ), kind ).toEqual( plain.split( /[\n,]/ ) );
	}
	await visitor.dispose();
} );

test( 'nothing leaves before the choice, everything works after it', async ( { browser } ) => {
	const s = await open( browser, data.urls.trackers );
	expect( s.out ).toEqual( [] );
	expect( await order( s.page ) ).toEqual( [ 'own-module' ] );
	expect( await s.page.locator( '.own' ).evaluate( ( n ) => getComputedStyle( n ).color ) ).toBe( 'rgb(1, 2, 3)' );
	expect( s.errors ).toEqual( [] );
	await accept( s.page );
	await works( s );
	expect( hosts( s.out ).filter( ( h ) => h !== 'fonts.gstatic.com' ) ).toEqual( STATIC );
	expect( s.out.some( ( u ) => u.includes( 'family=Lora' ) ), 'imported styles return' ).toBe( true );
	await s.context.close();
} );

test( 'a choice made earlier applies at once', async ( { browser } ) => {
	let s = await open( browser, data.urls.trackers, ALL );
	await works( s );
	await s.context.close();
	s = await open( browser, data.urls.trackers, NONE );
	expect( s.out ).toEqual( [] );
	await s.context.close();
	s = await open( browser, data.urls.trackers, { ...NONE, analytics: true } );
	expect( hosts( s.out ) ).toEqual( [ 'plausible.io', 'static.hotjar.com', 'www.googletagmanager.com' ] );
	await s.context.close();
} );

test( 'elements and requests added by scripts wait too', async ( { browser } ) => {
	const s = await open( browser, data.urls.inserted );
	expect( s.out ).toEqual( [] );
	expect( ( await order( s.page ) ).sort() ).toEqual( [ 'fetch', 'xhr' ] );
	await accept( s.page );
	await expect.poll( () => hosts( s.out ) ).toEqual( LATE );
	await expect.poll( () => order( s.page ) ).toContain( 'script' );
	expect( s.errors ).toEqual( [] );
	await s.context.close();
} );

const PICTURES = /\/vi\/(\w+)\//;
const pictures = ( out ) => [ ...new Set( out.map( ( u ) => ( PICTURES.exec( u ) || [] )[ 1 ] ).filter( Boolean ) ) ].sort();

test( 'styles, players, drawings and modules wait and come back', async ( { browser } ) => {
	const all = [ 'inline', 'input', 'picture', 'poster', 'rule', 'srcdoc', 'svg' ];
	const paths = [ '/dot.js', '/js/direct.js', '/js/tool.js', '/one.mp4', '/slash.js', '/two.mp4' ];
	const loaded = async ( s ) => {
		await expect.poll( () => pictures( s.out ) ).toEqual( all );
		await expect.poll( () => paths.filter( ( p ) => ! s.out.some( ( u ) => u.includes( p ) ) ) ).toEqual( [] );
		await expect.poll( () => order( s.page ) ).toEqual( expect.arrayContaining( [ 'mine', 'after-tool', 'after-direct' ] ) );
		expect( s.out.some( ( u ) => u.includes( 'family=Lora:wght@400;700' ) ) ).toBe( true );
		expect( await s.page.locator( '#shot' ).evaluate( ( n ) => getComputedStyle( n ).backgroundImage ) ).toContain( '/vi/rule/' );
		expect( s.errors ).toEqual( [] );
	};
	let s = await open( browser, data.urls.others );
	expect( s.out ).toEqual( [] );
	expect( await order( s.page ) ).toEqual( [ 'mine' ] );
	expect( s.errors ).toEqual( [] );
	await accept( s.page );
	await loaded( s );
	await s.context.close();
	s = await open( browser, data.urls.others, ALL );
	await loaded( s );
	await s.context.close();
} );

test( 'the same added by scripts, also inside frames', async ( { browser } ) => {
	const s = await open( browser, data.urls.later );
	await expect.poll( async () => ( await order( s.page ) ).sort() ).toEqual( [ 'events', 'font', 'own-worker', 'socket', 'worker' ] );
	expect( s.out ).toEqual( [] );
	expect( s.errors ).toEqual( [] );
	await accept( s.page );
	await expect.poll( () => pictures( s.out ) ).toEqual( [ 'frame', 'inframe', 'markup', 'poster', 'rule', 'set', 'shadow', 'sheet', 'srcdoc', 'style' ] );
	await expect.poll( () => s.out.some( ( u ) => u.includes( '/late.mp4' ) ) && s.out.some( ( u ) => u.includes( '/z.woff2' ) ) ).toBe( true );
	await expect.poll( () => order( s.page ) ).toContain( 'late-module' );
	await s.context.close();
} );

test( 'odd ways to write an address, copies and shadow roots', async ( { browser } ) => {
	const all = [ 'cell', 'comma', 'copy', 'copystyle', 'drawn', 'end', 'moved', 'root', 'row' ];
	const loaded = async ( s ) => {
		await expect.poll( () => pictures( s.out ).filter( ( p ) => 'paint' !== p ) ).toEqual( all );
		await expect.poll( () => order( s.page ) ).toEqual( [ 'coded', 'quote' ] );
		await expect.poll( () => s.out.some( ( u ) => u.includes( 'family=Drawn' ) ) ).toBe( true );
		// Not every browser loads a paint from another file.
		expect( await s.page.locator( '#paint' ).evaluate( ( n ) => getComputedStyle( n ).fill ) ).toContain( '/vi/paint/' );
		expect( s.errors ).toEqual( [] );
	};
	let s = await open( browser, data.urls.edges );
	expect( s.out ).toEqual( [] );
	expect( await order( s.page ) ).toEqual( [] );
	await accept( s.page );
	await loaded( s );
	await s.context.close();
	s = await open( browser, data.urls.edges, ALL );
	await loaded( s );
	await s.context.close();
} );

test( 'the same odd ways, by scripts', async ( { browser } ) => {
	const s = await open( browser, data.urls.edges2 );
	expect( ( await order( s.page ) ).sort() ).toEqual( [ 'script', 'textarea' ] );
	expect( s.out ).toEqual( [] );
	expect( s.errors ).toEqual( [] );
	await accept( s.page );
	await expect.poll( () => pictures( s.out ).filter( ( p ) => 'paint' !== p ) ).toEqual( [ 'cell', 'comma', 'drawn', 'end', 'moved', 'row' ] );
	await expect.poll( async () => ( await order( s.page ) ).sort() ).toEqual( [ 'coded', 'line', 'module', 'script', 'textarea' ] );
	await s.context.close();
} );

test( 'long hostile text does not stop the browser', async ( { browser } ) => {
	const s = await open( browser, data.urls.others );
	const slow = await s.page.evaluate( () => {
		const found = [];
		const ways = [
			( t ) => document.createElement( 'div' ).append( Object.assign( document.createElement( 'style' ), { textContent: t } ) ),
			( t ) => ( document.createElement( 'div' ).innerHTML = `<img srcset='${ t.replace( /'/g, '&#39;' ) }' style='${ t.replace( /'/g, '&#39;' ) }'>` ),
			( t ) => document.createElement( 'div' ).append( Object.assign( document.createElement( 'script' ), { textContent: t } ) ),
		];
		for ( const unit of [ 'url(https://e.org/a) ', '/**/', 'url("', 'url( ', 'url("a"(a)', '"', '\\a', '(', ',', ' ', '\n', '@import ', 'image-set(', '/*', 'import/*', 'import //', 'import//a\n', 'import/**/', 'import"', '\\\n' ] ) {
			for ( const start of [ '', '@import ', '@font-face{', 'image-set(', 'url(', 'import' ] ) {
				// A short text first: when time doubles with every step, a long one would never end.
				for ( const size of [ 24, 20000 / unit.length ] ) {
					const from = performance.now();
					ways.forEach( ( way ) => way( start + unit.repeat( size ) + "{ https://i.ytimg.com/x '\\" ) );
					if ( performance.now() - from > 700 ) {
						found.push( start + unit );
						break;
					}
				}
			}
		}
		return found;
	} );
	expect( slow ).toEqual( [] );
	await s.context.close();
} );

test( 'blocked embeds keep their place, and can be shown once or always', async ( { browser } ) => {
	const s = await open( browser, data.urls.embeds );
	const boxes = s.page.locator( BOX );
	await expect( boxes ).toHaveCount( 3 );
	const { width, height } = await boxes.first().boundingBox();
	expect( Math.abs( width / height - 16 / 9 ) ).toBeLessThan( 0.02 );
	expect( s.out ).toEqual( [] );
	await boxes.nth( 1 ).locator( 'button' ).first().click();
	await expect( boxes ).toHaveCount( 2 );
	await expect.poll( () => s.out ).toEqual( [ 'https://www.youtube.com/embed/bbbbbbbbbbb' ] );
	expect( ( await s.context.cookies() ).some( ( c ) => c.name === 'liberonda_privacy_consent' ) ).toBe( false );
	await boxes.first().locator( 'button' ).nth( 1 ).click();
	await expect( boxes ).toHaveCount( 1 );
	await expect.poll( () => s.out.length ).toBe( 2 );
	expect( s.out[ 1 ] ).toContain( '/embed/aaaaaaaaaaa' );
	expect( ( await s.context.cookies() ).some( ( c ) => c.name === 'liberonda_privacy_consent' ) ).toBe( true );
	await s.context.close();
} );

test( 'markup written by users is never restored', async ( { browser } ) => {
	for ( const kind of [ 'hostile', 'raw' ] ) {
		for ( const categories of [ undefined, ALL ] ) {
			const s = await open( browser, data.urls[ kind ], categories );
			await s.page.evaluate( () => ( window.hacked = window.hacked || [] ) );
			const state = await s.page.evaluate( ( evil ) => ( {
				hacked: window.hacked.filter( ( n ) => n !== 'native' ),
				display: getComputedStyle( document.body ).display,
				fakes: document.querySelectorAll( '[data-lbp-key="0"],[data-lbp-late],[data-lbp-css],[data-lbp-own]' ).length,
				reached: performance.getEntriesByType( 'resource' ).filter( ( r ) => r.name.includes( evil ) ).length,
			} ), 'evil.example' );
			expect( state, kind ).toEqual( { hacked: [], display: 'block', fakes: 0, reached: 0 } );
			expect( hosts( s.out ).filter( ( h ) => ! h.endsWith( 'gravatar.com' ) ), kind ).toEqual( [] );
			expect( await s.page.locator( BOX ).count(), kind ).toBe( 0 );
			await s.context.close();
		}
	}
} );

test( 'Elementor video and map', async ( { browser } ) => {
	test.skip( ! data.urls.elementor, 'Elementor is not active' );
	let s = await open( browser, data.urls.elementor );
	expect( s.out ).toEqual( [] );
	await expect( s.page.locator( BOX ) ).toHaveCount( 2 );
	await s.context.close();
	s = await open( browser, data.urls.elementor, ALL );
	await expect.poll( () => s.out.some( ( u ) => u.includes( '/embed/aaaaaaaaaaa' ) ) && s.out.some( ( u ) => u.includes( 'maps' ) ) ).toBe( true );
	expect( s.errors ).toEqual( [] );
	await s.context.close();
} );

test( 'the scan frame reports what really loads, to administrators only', async ( { browser } ) => {
	const { context, page } = await open( browser, SITE + '/wp-login.php', undefined, false );
	await page.fill( '#user_login', 'blocker-e2e-administrator' );
	await page.fill( '#user_pass', PASSWORD );
	await page.click( '#wp-submit' );
	await expect( page.locator( '#wpadminbar' ) ).toBeAttached();
	const token = await page.evaluate( async () => {
		const nonce = await ( await fetch( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text();
		localStorage.setItem( 'only_admin_pages', '1' );
		return ( await ( await fetch( '/wp-json/liberonda-privacy/v1/scan', { headers: { 'X-WP-Nonce': nonce.trim() } } ) ).json() ).token;
	} );
	const scan = ( url ) => page.evaluate( ( src ) => new Promise( ( done, fail ) => {
		const frame = document.createElement( 'iframe' );
		addEventListener( 'message', ( e ) => e.source === frame.contentWindow && e.data.type === 'lbp-scan' && done( e.data ) );
		setTimeout( () => fail( new Error( 'no report from ' + src ) ), 25000 );
		frame.style.cssText = 'position:absolute;left:-9999px;width:1280px;height:900px';
		frame.src = src;
		document.body.append( frame );
	} ), url + ( url.includes( '?' ) ? '&' : '?' ) + 'liberonda_privacy_scan=' + token );

	const report = await scan( data.urls.trackers );
	const found = report.items.map( ( i ) => i.value ).join( ' ' );
	STATIC.forEach( ( host ) => expect( found ).toContain( host ) );
	expect( report.url ).toBe( data.urls.trackers );
	expect( found ).not.toContain( 'only_admin_pages' );

	// The server cannot see an import inside a CSS file; the frame can.
	const css = await scan( data.urls.css );
	expect( css.items ).toContainEqual( { type: 'link', value: 'https://fonts.googleapis.com/css' } );
	await context.close();

	const visitor = await open( browser, data.urls.trackers + ( data.urls.trackers.includes( '?' ) ? '&' : '?' ) + 'liberonda_privacy_scan=' + token );
	expect( visitor.out ).toEqual( [] );
	expect( await visitor.page.evaluate( () => window.liberondaPrivacyGate.config.open ) ).toBe( false );
	await visitor.context.close();
} );
