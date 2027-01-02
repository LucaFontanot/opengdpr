<?php
/** wp eval-file wp-content/plugins/liberonda-privacy/tests/php/blocker-test.php */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/sandbox.php';

liberonda_privacy_sandbox( array( 'liberonda_privacy_general', 'liberonda_privacy_services', 'liberonda_privacy_scripts' ) );
update_option( 'liberonda_privacy_services', array() );
Liberonda_Privacy_Services::flush();
Liberonda_Privacy_Settings::update( 'general', array( 'enabled' => 1, 'blocking' => 1, 'placeholders' => 1, 'consent_mode' => 1, 'consent_mode_advanced' => 0, 'detections' => 1 ) );

$page = function ( $body, $head = '' ) {
	return Liberonda_Privacy_Blocker::rewrite( "<!DOCTYPE html>\n<html><head>\n<meta charset=\"utf-8\">\n<title>T</title>$head</head><body>$body</body></html>" );
};
/** Elements of the result by tag name, as attribute maps; the gate itself is left out. */
$find = function ( $html, $tag ) {
	$out = array();
	$t   = new WP_HTML_Tag_Processor( $html );
	while ( $t->next_tag( strtoupper( $tag ) ) ) {
		if ( 0 === strpos( (string) $t->get_attribute( 'id' ), 'lbp-gate' ) ) {
			continue;
		}
		$row = array( 'text' => $t->get_modifiable_text() );
		foreach ( $t->get_attribute_names_with_prefix( '' ) as $n ) {
			$row[ $n ] = $t->get_attribute( $n );
		}
		$out[] = $row;
	}
	return $out;
};

// Scripts.
$h = $page( '', '<script async src="https://www.googletagmanager.com/gtag/js?id=G-1" id="ga"></script><script>window.dataLayer=[];function gtag(){dataLayer.push(arguments)}gtag("config","G-1")</script><script src="/theme.js"></script><script type="module" src="https://plausible.io/js/x.js"></script><script type="application/json">{"u":"fbq("}</script><script>let a = "<b>";</script>' );
$s = $find( $h, 'script' );
liberonda_privacy_eq( array( 'text/plain', 'https://www.googletagmanager.com/gtag/js?id=G-1', 'google-analytics', 'analytics', true ), array( $s[0]['type'], $s[0]['data-lbp-url'], $s[0]['data-lbp-service'], $s[0]['data-lbp-category'], $s[0]['async'] ), 'external script' );
liberonda_privacy_ok( ! isset( $s[0]['src'] ), 'no address left' );
liberonda_privacy_eq( 'text/plain', $s[1]['type'], 'inline script' );
liberonda_privacy_ok( ! isset( $s[2]['type'] ) && '/theme.js' === $s[2]['src'], 'own script untouched' );
liberonda_privacy_eq( array( 'text/plain', 'module' ), array( $s[3]['type'], $s[3]['data-lbp-type'] ), 'module keeps its type' );
liberonda_privacy_ok( 'application/json' === $s[4]['type'] && ! isset( $s[5]['type'] ), 'data and plain code untouched' );
liberonda_privacy_ok( strpos( $h, 'lbp-gate' ) < strpos( $h, '<title>' ) && strpos( $h, 'charset' ) < strpos( $h, 'lbp-gate' ), 'gate follows the charset' );
liberonda_privacy_ok( isset( Liberonda_Privacy_Services::active()['google-analytics'] ), 'service discovered on the page' );

// Frames, images, links, styles.
$h = $page(
	'<iframe width="560" height="315" src="https://www.youtube.com/embed/a?x=1&amp;y=2" allowfullscreen></iframe>'
	. '<iframe data-src="https://player.vimeo.com/video/1" class="lazy"></iframe>'
	. '<iframe src="https://example.net/x"></iframe>'
	. '<noscript><img src="https://www.facebook.com/tr?id=1" width="1" height="1"><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-1"></iframe></noscript>'
	. '<img src="https://secure.gravatar.com/avatar/x" srcset="https://secure.gravatar.com/avatar/x?s=2 2x" width="40"><img src="/a.jpg">'
	. '<!-- <script src="https://www.google-analytics.com/a.js"></script> --><textarea><iframe src="https://www.youtube.com/embed/b"></iframe></textarea>',
	'<link rel="preconnect" href="https://fonts.gstatic.com"><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=A&#038;display=swap"><link rel="canonical" href="https://www.youtube.com/x">'
	. '<style>@import url("https://fonts.googleapis.com/css?family=B");body{color:red}@font-face{font-family:C;src:url(https://fonts.gstatic.com/c.woff2)}@font-face{font-family:D;src:url(/d.woff2)}</style>'
);
$f = $find( $h, 'iframe' );
liberonda_privacy_eq( array( 'https://www.youtube.com/embed/a?x=1&y=2', true, '560' ), array( $f[0]['data-lbp-url'], $f[0]['allowfullscreen'], $f[0]['width'] ), 'frame keeps its attributes' );
liberonda_privacy_ok( 1 === preg_match( '#<div class="lbp-embed"[^>]+data-lbp-service="youtube"[^>]*><iframe[^>]+></iframe><span class="lbp-words" slot="lbp-words"[^>]*>[^<]*YouTube[^<]*<a href="https://www\.youtube\.com/watch\?v=a" rel="noopener noreferrer">[^<]+</a></span></div>#', $h ), 'frame is wrapped, with words for a page without our script' );
liberonda_privacy_ok( 'https://player.vimeo.com/video/1' === $f[1]['data-lbp-url'] && ! isset( $f[1]['data-src'] ), 'lazy frame' );
liberonda_privacy_ok( isset( $f[2]['src'] ), 'unknown frame untouched' );
liberonda_privacy_ok( ! isset( $f[3]['src'] ) && 2 === substr_count( $h, 'class="lbp-embed"' ), 'no notice inside noscript' );
$i = $find( $h, 'img' );
liberonda_privacy_ok( 0 === strpos( $i[0]['src'], 'data:' ) && 0 === strpos( $i[1]['src'], 'data:' ) && ! isset( $i[1]['srcset'] ) && '/a.jpg' === $i[2]['src'], 'images' );
$l = $find( $h, 'link' );
liberonda_privacy_ok( ! isset( $l[0]['href'] ) && ! isset( $l[1]['href'] ) && isset( $l[2]['href'] ), 'links' );
$c = $find( $h, 'style' );
liberonda_privacy_ok( 'text/plain' === $c[0]['type'] && '' === $c[0]['text'] && false !== strpos( $c[0]['data-lbp-css'], '@import' ) && false !== strpos( $c[0]['data-lbp-css'], 'gstatic' ), 'remote css is set aside' );
liberonda_privacy_ok( ! isset( $c[1]['type'] ) && false === strpos( $c[1]['text'], 'googleapis' ) && false !== strpos( $c[1]['text'], 'color:red' ) && false !== strpos( $c[1]['text'], '/d.woff2' ), 'own css stays' );
liberonda_privacy_ok( false !== strpos( $h, '<!-- <script src="https://www.google-analytics.com/a.js"></script> --><textarea><iframe src=' ), 'comments and text untouched' );

// Necessary services and services switched off.
$h = $page( '<script src="https://js.stripe.com/v3/"></script>' );
liberonda_privacy_ok( isset( $find( $h, 'script' )[0]['src'] ), 'necessary services load' );
Liberonda_Privacy_Services::deactivate( 'youtube' );
$h = $page( '<iframe src="https://www.youtube.com/embed/a"></iframe>' );
liberonda_privacy_ok( isset( $find( $h, 'iframe' )[0]['src'] ), 'a service switched off is not blocked' );
update_option( 'liberonda_privacy_services', array() );
Liberonda_Privacy_Services::flush();

// Dependents of a blocked library.
wp_register_script( 'lbp-t-maps', 'https://maps.googleapis.com/maps/api/js', array(), null );
wp_register_script( 'lbp-t-app', home_url( '/app.js' ), array( 'lbp-t-maps' ), null );
wp_register_script( 't-widget', home_url( '/widget.js' ), array( 'jquery', 'lbp-t-app' ), null );
$h = $page( '<script src="/widget.js" id="t-widget-js"></script><script id="t-widget-js-after">start()</script><script id="t-widget-js-extra">var v=1</script><script src="/j.js" id="jquery-core-js"></script>' );
$s = $find( $h, 'script' );
liberonda_privacy_ok( 'google-maps' === $s[0]['data-lbp-service'] && 'google-maps' === $s[1]['data-lbp-service'], 'dependents wait too' );
liberonda_privacy_ok( ! isset( $s[2]['type'] ) && ! isset( $s[3]['type'] ), 'data and unrelated libraries do not' );

// Hostile content, as a contributor or commenter could write it.
$evil = '<div class="lbp-embed x" data-lbp-key="0" data-lbp-service="youtube" data-lbp-category="marketing"><p data-lbp-url="javascript:alert(1)">a</p></div>'
	. '<iframe data-lbp-url="javascript:alert(1)" data-lbp-key="0" data-lbp-service="youtube"></iframe>'
	. '<script type="text/plain" data-lbp-key="0" data-lbp-service="youtube" data-lbp-category="necessary">alert(1)</script>'
	. '<img src="/ok.png" data-lbp-url="https://evil.example/p" data-lbp-late="https://evil.example/q" onerror="alert(1)">'
	. '<script data-lbp-own="guess:snippet-1" src="/own.js"></script>'
	. '<IFRAME SRC="https://www.youtube.com/embed/z" data-lbp-category="necessary" srcdoc="&lt;img src=https://i.ytimg.com/a&gt;"></IFRAME>';
$h = $page( $evil );
$d = $find( $h, 'div' );
liberonda_privacy_ok( 'x' === trim( $d[0]['class'] ) && ! isset( $d[0]['data-lbp-key'], $d[0]['data-lbp-service'] ), 'fake wrapper is neutralised' );
liberonda_privacy_ok( ! isset( $find( $h, 'p' )[0]['data-lbp-url'] ), 'attributes on other elements are removed' );
$f = $find( $h, 'iframe' );
liberonda_privacy_ok( ! isset( $f[0]['data-lbp-url'], $f[0]['data-lbp-key'] ), 'fake frame is neutralised' );
$s = $find( $h, 'script' );
liberonda_privacy_ok( ! isset( $s[0]['data-lbp-key'] ) && 'text/plain' === $s[0]['type'], 'fake blocked script stays inert' );
liberonda_privacy_ok( ! isset( $s[1]['data-lbp-own'] ) && ! isset( $s[1]['type'] ), 'fake owner mark is removed' );
$i = $find( $h, 'img' );
liberonda_privacy_ok( ! isset( $i[0]['data-lbp-url'] ) && ! isset( $i[0]['data-lbp-late'] ) && '/ok.png' === $i[0]['src'], 'fake image is neutralised' );
liberonda_privacy_ok( 'marketing' === $f[1]['data-lbp-category'] && ! isset( $f[1]['srcdoc'] ) && isset( $f[1]['data-lbp-key'] ), 'real frame gets the real category' );

// The key follows the content and cannot be known while writing it.
preg_match( '/data-lbp-key="(\w+)"/', $h, $k );
$again = $page( $evil . '<div data-lbp-key="' . $k[1] . '" class="lbp-embed"></div>' );
liberonda_privacy_ok( false === strpos( $again, $k[1] ), 'an old key is worthless' );
liberonda_privacy_eq( $h, $page( $evil ), 'same page, same result' );

// Snippets of the administrator.
Liberonda_Privacy_Scripts::save_all( array(
	array( 'id' => 'snippet-a', 'name' => 'A', 'category' => 'functional', 'type' => 'inline', 'content' => 'window.a=1', 'position' => 'head', 'active' => 1 ),
	array( 'name' => 'B', 'category' => 'marketing', 'type' => 'inline', 'content' => '<script src="https://b.example/b.js" async></script><noscript><img src="https://b.example/p"></noscript>', 'position' => 'head', 'active' => 1 ),
	array( 'name' => 'C', 'category' => 'necessary', 'type' => 'src', 'content' => 'https://c.example/c.js', 'position' => 'head', 'active' => 1 ),
	array( 'name' => 'D', 'category' => 'x', 'type' => 'src', 'content' => 'javascript:alert(1)', 'position' => 'head', 'active' => 1 ),
) );
add_filter( 'liberonda_privacy_blocker_runs', '__return_true' );
Liberonda_Privacy_Settings::update( 'general', array( 'advanced' => 1 ) );
$out  = '';
$holds = new ReflectionProperty( 'Liberonda_Privacy_Blocker', 'holds' );
$holds->setAccessible( true );
$holds->setValue( null, true ); // As if the buffer that rewrites the page had started.
$head = new ReflectionMethod( 'Liberonda_Privacy_Scripts', 'output' );
$head->setAccessible( true );
ob_start();
$head->invoke( null, 'head' );
$out = ob_get_clean();
$h   = $page( '', $out );
$s   = $find( $h, 'script' );
liberonda_privacy_ok( 'text/plain' === $s[0]['type'] && 'snippet-a' === $s[0]['data-lbp-service'] && 'functional' === $s[0]['data-lbp-category'], 'inline snippet' );
liberonda_privacy_ok( 'https://b.example/b.js' === $s[1]['data-lbp-url'] && 'marketing' === $s[1]['data-lbp-category'] && ! isset( $s[1]['src'] ), 'complete snippet' );
liberonda_privacy_ok( 0 === strpos( $find( $h, 'img' )[0]['src'], 'data:' ), 'image of a snippet' );
liberonda_privacy_ok( 'https://c.example/c.js' === $s[2]['src'], 'necessary snippet loads at once' );
liberonda_privacy_ok( false === strpos( $h, 'data-lbp-own' ), 'the mark is not published' );
liberonda_privacy_eq( '', Liberonda_Privacy_Scripts::all()[3]['content'], 'bad address is dropped' );

// They depend on the advanced settings.
$listed = function () {
	return count( preg_grep( '/^snippet-/', wp_list_pluck( Liberonda_Privacy_Public::config()['services'], 'slug' ) ) );
};
$print = function () use ( $head ) {
	ob_start();
	$head->invoke( null, 'head' );
	return ob_get_clean();
};
liberonda_privacy_eq( 4, $listed(), 'the banner lists them' );
Liberonda_Privacy_Settings::update( 'general', array( 'advanced' => 0 ) );
liberonda_privacy_eq( array( '', 0, 4 ), array( $print(), $listed(), count( Liberonda_Privacy_Scripts::all() ) ), 'off: not printed, not in the banner, still saved' );
Liberonda_Privacy_Settings::update( 'general', array( 'advanced' => 1 ) );
liberonda_privacy_ok( false !== strpos( $print(), 'window.a=1' ) && 4 === $listed(), 'on again: they are back' );

// Consent signals.
liberonda_privacy_ok( strpos( $h, "'consent',command" ) > 0 && false !== strpos( $h, 'ad_user_data' ), 'Google signals are printed' );
Liberonda_Privacy_Settings::update( 'general', array( 'consent_mode_advanced' => 1 ) );
$h = $page( '<script src="https://www.googletagmanager.com/gtag/js?id=G-1"></script><script src="https://connect.facebook.net/en_US/fbevents.js"></script>' );
$s = $find( $h, 'script' );
liberonda_privacy_ok( isset( $s[0]['src'] ) && ! isset( $s[1]['src'] ), 'advanced mode frees Google only' );
Liberonda_Privacy_Settings::update( 'general', array( 'consent_mode_advanced' => 0, 'blocking' => 0 ) );
$h = $page( '<iframe src="https://www.youtube.com/embed/a"></iframe><i class="lbp-embed"></i>' );
liberonda_privacy_ok( isset( $find( $h, 'iframe' )[0]['src'] ) && false === strpos( $h, 'class="lbp-embed"' ), 'blocking switched off still cleans marks' );
Liberonda_Privacy_Settings::update( 'general', array( 'blocking' => 1 ) );

// Odd pages.
foreach ( array( '', 'plain', '<p>only <b>a fragment', '<html><body><script src="https://www.google-analytics.com/x.js">' ) as $odd ) {
	liberonda_privacy_ok( is_string( Liberonda_Privacy_Blocker::rewrite( $odd ) ), 'odd page: ' . $odd );
}

$h = Liberonda_Privacy_Blocker::rewrite( '<html><head></head><body><iframe src="https://www.youtube.com/embed/a" data-lbp-key="0"><p>text</p></body></html>' );
$f = $find( $h, 'iframe' );
liberonda_privacy_ok( ! isset( $f[0]['src'] ) && '0' !== $f[0]['data-lbp-key'], 'a frame that is never closed is blocked too' );
$h = $page( '<iframe srcdoc="<b>x</b></iframe>" data-lbp-key="0" src="https://www.youtube.com/embed/a"></iframe><i>after</i>' );
$f = $find( $h, 'iframe' );
liberonda_privacy_ok( ! isset( $f[0]['src'], $f[0]['srcdoc'] ) && '0' !== $f[0]['data-lbp-key'] && 1 === preg_match( '#</iframe><span class="lbp-words".*?</span></div><i>after</i>#', $h ), 'a closing tag inside an attribute does not end the frame' );

// Only what the public sees adds services to the notice; blocking works everywhere.
$draft  = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'liberonda-privacy blocker draft' ) );
$public = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'liberonda-privacy blocker public' ) );
$reader = wp_insert_user( array( 'user_login' => 'lbp-blocker-reader', 'user_pass' => wp_generate_password(), 'role' => 'contributor' ) );
$owner  = current( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) ) );
$view   = function ( $id, $user, $preview = false ) use ( $page, $find ) {
	update_option( 'liberonda_privacy_services', array() );
	Liberonda_Privacy_Services::flush();
	wp_set_current_user( $user );
	$GLOBALS['wp_query'] = new WP_Query( array( 'page_id' => $id, 'post_status' => 'any' ) );
	$GLOBALS['wp_query']->is_preview = $preview;
	$frame = $find( $page( '<iframe src="https://www.dailymotion.com/embed/video/a"></iframe>' ), 'iframe' );
	liberonda_privacy_ok( ! isset( $frame[0]['src'] ), 'blocked in every view' );
	return Liberonda_Privacy_Services::get( 'dailymotion' )['active'];
};
liberonda_privacy_ok( $view( $public, 0 ), 'found by a visitor on a published page' );
liberonda_privacy_ok( $view( $public, $owner ), 'found by an administrator on a published page' );
liberonda_privacy_ok( ! $view( $public, $reader ), 'not by other logged-in people' );
liberonda_privacy_ok( ! $view( $draft, $reader, true ) && ! $view( $draft, $owner ), 'not in drafts' );
liberonda_privacy_ok( ! $view( $public, $owner, true ) && ! $view( $public, 0, true ), 'not in previews' );
wp_set_current_user( 0 );
wp_reset_query();
wp_delete_post( $draft, true );
wp_delete_post( $public, true );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $reader );

// Imports in every form that CSS allows, and other addresses in style rules.
$rest = function ( $h ) {
	return preg_replace( '#\n<!--noptimize-->.*?<!--/noptimize-->\n#s', '', $h, 1 );
};
$font = 'https://fonts.googleapis.com/css2?family=A:wght@400;700';
foreach ( array( "@import url($font);", "@import \"$font\"", "@import\"$font\";", "@import\n'$font'\n;", "@import/**/url( \"$font\" );", "@im\\port url($font);", "@\\69mport url($font);", "@IMPORT URL($font) layer(a) supports(display:grid) screen;", '@import "https\3a //fonts.googleapis.com/x";' ) as $rule ) {
	$last = ';' !== substr( $rule, -1 );
	$c    = $find( $page( "<style>/* a */$rule" . ( $last ? '' : 'p{color:red}' ) . '</style>' ), 'style' );
	liberonda_privacy_eq( array( 2, 'google-fonts', '/* a */ ' . ( $last ? '' : 'p{color:red}' ) ), array( count( $c ), isset( $c[0]['data-lbp-service'] ) ? $c[0]['data-lbp-service'] : '', end( $c )['text'] ), 'import: ' . $rule );
}
$shot = 'https://i.ytimg.com/vi/a/hq.jpg';
$h    = $page( "<style media=\"print\">.a{background:url($shot) no-repeat}.b{background:url(/b.png)}.c::after{content:\"url($shot)\"}.d{background:image-set(\"$shot\" 1x, url(/d.png) 2x)}</style><div style=\"color:red;background-image:url('$shot')\">x</div>" );
$c    = $find( $h, 'style' );
liberonda_privacy_ok( 1 === preg_match( '/^:root\{(--lbp-\w+):url\(' . preg_quote( $shot, '/' ) . '\);(--lbp-\w+):url\("[^"]+"\);(--lbp-\w+):url\(\'[^\']+\'\);\}$/', $c[0]['data-lbp-css'], $v ) && 'youtube' === $c[0]['data-lbp-service'], 'addresses move to variables' );
liberonda_privacy_eq( ".a{background:var($v[1],none) no-repeat}.b{background:url(/b.png)}.c::after{content:\"url($shot)\"}.d{background:image-set(var($v[2],none) 1x, url(/d.png) 2x)}", $c[1]['text'], 'the rules keep their place' );
liberonda_privacy_eq( "color:red;background-image:var($v[3],none)", $find( $h, 'div' )[0]['style'], 'style attribute' );
$h = $page( '<style title="a>b" data-x="</style ">@import url(' . $font . ');p{color:red}</style><p title="\'><img src=q onerror=alert(1)>\'">x</p>' );
$c = $find( $h, 'style' );
liberonda_privacy_ok( 'a>b' === $c[1]['title'] && '</style ' === $c[1]['data-x'] && ' p{color:red}' === $c[1]['text'] && ! $find( $h, 'img' ), 'a ">" inside an attribute does not end the tag' );
foreach ( array( '</sty@import url(' . $font . ');le>', '</st\79le>{} @import url(' . $font . ');' ) as $css ) {
	liberonda_privacy_ok( ! $find( $page( "<style>a{}$css<img src=q onerror=alert(1)></style>" ), 'img' ), 'what is cut never closes the element' );
}

// Modules and import maps.
$ga = 'https://www.google-analytics.com/a.js';
foreach ( array( "import \"$ga\"", "import x, { y } from '$ga'", "export * from \"$ga\"", "import(/* now */ `$ga`)", 'import "https:\/\/www.google-analytics.com/a.js"', 'import "https:\u002f\u002fwww.google-analytics.c\x6fm/a.js"', 'import "https://www.google-analytics.c\u{6f}m/a.js"', "import \"https://www.google-ana\\\nlytics.com/a.js\"", "import \"https://www.google-ana\\\r\nlytics.com/a.js\"", 'import "https://www.google-analytics.com/it\'s/a.js"' ) as $code ) {
	$s = $find( $page( "<script type=\"module\">$code</script>" ), 'script' );
	liberonda_privacy_ok( 'text/plain' === $s[0]['type'] && 'module' === $s[0]['data-lbp-type'] && 'google-analytics' === $s[0]['data-lbp-service'], 'module: ' . $code );
}
$h = $page( '<script type="importmap">{"imports":{"ga":"' . $ga . '","own":"/o.js","kit/":"https://www.google-analytics.com/kit/"}}</script><script type="module">import "own"</script><script type="module">import "ga"</script><script type="module">import "kit/a.js"</script>' );
$s = $find( $h, 'script' );
liberonda_privacy_ok( 0 === strpos( trim( $s[0]['text'] ), 'liberondaPrivacyGate.map({"imports":{"ga":' ), 'the gate writes the import map' );
liberonda_privacy_ok( 'module' === $s[1]['type'] && 'text/plain' === $s[2]['type'] && 'text/plain' === $s[3]['type'], 'only modules that use a blocked name wait' );

// Players, drawings and lists of images.
$h = $page( "<video src=\"https://player.vimeo.com/a.mp4\" poster=\"/p.jpg\" controls></video><video poster=\"$shot\"><source src=\"https://player.vimeo.com/b.mp4\"><source src=\"/c.mp4\"></video><audio src=\"https://player.vimeo.com/c.mp3\"></audio><input type=\"image\" src=\"$shot\"><svg><image xlink:href=\"$shot\"/><script href=\"$ga\"></script></svg><picture><source srcset=\"/a.webp 1x, $shot 2x\"><img src=\"/a.jpg\"></picture><img src=\"/own.jpg\" srcset=\"$shot 2x\"><link rel=\"preload\" as=\"image\" imagesrcset=\"$shot 1x\"><table background=\"$shot\"></table>" );
$l = array_merge( $find( $h, 'video' ), $find( $h, 'source' ), $find( $h, 'audio' ), $find( $h, 'input' ), $find( $h, 'image' ), $find( $h, 'link' ), $find( $h, 'table' ) );
liberonda_privacy_eq( array( '{"src":"https://player.vimeo.com/a.mp4"}', '{"poster":"' . $shot . '"}', '{"src":"https://player.vimeo.com/b.mp4"}', null, '{"srcset":"/a.webp 1x, ' . $shot . ' 2x"}', '{"src":"https://player.vimeo.com/c.mp3"}', '{"src":"' . $shot . '"}', '{"xlink:href":"' . $shot . '"}', '{"imagesrcset":"' . $shot . ' 1x"}', '{"background":"' . $shot . '"}' ), array_map( function ( $e ) { return isset( $e['data-lbp-rest'] ) ? $e['data-lbp-rest'] : null; }, $l ), 'what loads is set aside' );
liberonda_privacy_ok( ! isset( $find( $page( "<link rel=\"manifest\" href=\"$shot\">" ), 'link' )[0]['href'] ), 'manifest' );
liberonda_privacy_ok( '/p.jpg' === $l[0]['poster'] && '/c.mp4' === $l[3]['src'], 'own addresses of a player stay' );
$i = $find( $h, 'img' );
liberonda_privacy_ok( '/a.jpg' === $i[0]['src'] && '/own.jpg' === $i[1]['src'] && ! isset( $i[1]['srcset'] ) && "$shot 2x" === $i[1]['data-lbp-set'], 'own image with a foreign list' );
liberonda_privacy_ok( 'text/plain' === $find( $h, 'script' )[0]['type'], 'script inside a drawing' );
$f = $find( $page( '<iframe srcdoc="&lt;script src=\'' . $ga . '\'&gt;&lt;/script&gt;"></iframe><iframe srcdoc="&lt;b&gt;x&lt;/b&gt;"></iframe>' ), 'iframe' );
liberonda_privacy_ok( ! isset( $f[0]['srcdoc'] ) && 'google-analytics' === $f[0]['data-lbp-service'] && '<b>x</b>' === $f[1]['srcdoc'], 'frame with its own document' );

// Lists of images: a comma ends an entry only after a space, a size may contain brackets.
foreach ( array( "/a.jpg 100w,$shot 3000w", "/a.jpg 1x,$shot 2x", ",$shot 2x", "/a,b.jpg 1x (x,y),$shot 2x", "/a.jpg, $shot" ) as $list ) {
	$h = $page( "<img src=\"/a.jpg\" srcset=\"$list\"><link rel=\"preload\" as=\"image\" imagesrcset=\"$list\">" );
	liberonda_privacy_ok( ! isset( $find( $h, 'img' )[0]['srcset'] ) && ! isset( $find( $h, 'link' )[0]['imagesrcset'] ), 'list of images: ' . $list );
}
liberonda_privacy_eq( "/a.jpg,$shot 2x", $find( $page( "<img srcset=\"/a.jpg,$shot 2x\">" ), 'img' )[0]['srcset'], 'a comma without a space is part of the address' );

// A style that ends with a backslash, tables, framesets, drawings, elements never closed.
foreach ( array( "background:url($shot\\", "background:url('$shot\\" ) as $css ) {
	$h = $page( '<p style="' . $css . '">x</p>' );
	liberonda_privacy_ok( 0 === strpos( $find( $h, 'p' )[0]['style'], 'background:var(--lbp-' ) && 1 === preg_match( '/:url\((\'?)' . preg_quote( $shot, '/' ) . '\1\);\}$/', $find( $h, 'style' )[0]['data-lbp-css'] ), 'backslash at the end: ' . $css );
}
$h = $page( "<table><tbody background=\"$shot\"><tr background=\"$shot\"><th background=\"$shot\">x</th></tr></tbody><colgroup background=\"$shot\"><col background=\"$shot\"></colgroup></table><frame src=\"https://www.youtube.com/embed/a\">" );
foreach ( array( 'tbody', 'tr', 'th', 'colgroup', 'col', 'frame' ) as $tag ) {
	$e = $find( $h, $tag )[0];
	liberonda_privacy_ok( ! isset( $e['background'] ) && ! isset( $e['src'] ) && 'youtube' === $e['data-lbp-service'], 'address in ' . $tag );
}
$h = $page( "<svg><rect fill=\"url(#own)\" stroke=\"red\"/><g mask=\"url('$shot#m')\" clip-path=\"url($shot#c)\"/></svg>" );
$g = $find( $h, 'g' )[0];
liberonda_privacy_ok( 0 === strpos( $g['mask'], 'var(--lbp-' ) && 0 === strpos( $g['clip-path'], 'var(--lbp-' ) && 'url(#own)' === $find( $h, 'rect' )[0]['fill'], 'paint of a drawing' );
foreach ( array( "<rect mask=\"/*'*/url($shot#m)\"/>", "<rect mask='/*>\"*/url($shot#m)'/>", "<foreignObject><p></svg></p></foreignObject><rect mask=\"url($shot#m)\"/>", "<set attributeName=\"mask\" to=\"url($shot#m)\"/>", "<animate attributeName=\"href\" values=\"/a.jpg; $shot\"/>", "<animate attributeName=\"href\" from=\"/a.jpg\" to=\"$shot\"/>" ) as $part ) {
	$h = $page( "<svg>$part</svg>" );
	liberonda_privacy_ok( ! preg_match( '#(?:mask|to|values)=("|\')[^"]*https://i#', $rest( $h ) ) && preg_match( '/(data-|var\(--)lbp-/', $rest( $h ) ), 'drawing: ' . $part );
}
liberonda_privacy_ok( isset( $find( $page( '<svg><set attributeName="href" to="/b.jpg"/></svg>' ), 'set' )[0]['to'] ), 'own address in an animation' );
foreach ( array( "@im<!-- x -->port \"$font\";", "@im<!-->port \"$font\";", "@im<g a=\">\">x</g>port \"$font\";", "&#64;import <![CDATA[\"$font\"]]>;", "@im<![CDATA[port \"$font\";]]>", "<![CDATA[]]>@import &quot;$font&quot;;" ) as $css ) {
	$c = $find( $page( "<svg><style>$css.a{color:red}</style></svg>" ), 'style' );
	liberonda_privacy_eq( array( 'google-fonts', ' .a{color:red}' ), array( isset( $c[0]['data-lbp-service'] ) ? $c[0]['data-lbp-service'] : '', end( $c )['text'] ), 'style of a drawing: ' . $css );
}
$h = $page( "<svg><style>.a{background:url($shot)}</svg><p>rest &amp; more</p><style>b{}</style>" );
liberonda_privacy_ok( false !== strpos( $h, '</svg><p>rest &amp; more</p><style>b{}</style>' ), 'a style without an end does not swallow the page' );
$c = $find( $page( "<svg></svg><style>.a>.b{content:\"&lt;<b>\"}.c{background:url($shot)}</style>" ), 'style' );
liberonda_privacy_ok( 0 === strpos( end( $c )['text'], '.a>.b{content:"&lt;<b>"}.c{background:var(' ), 'a style after a drawing is read as a style' );

// When a rule is too long for the regular expressions, the whole style waits.
$long = '@font-face{' . str_repeat( 'a:url(a);"b"/**/', 200000 ) . "}p{background:url($shot)}";
$c    = $find( $page( "<style>$long</style>" ), 'style' );
liberonda_privacy_ok( 'youtube' === $c[0]['data-lbp-service'] && $long === $c[0]['data-lbp-css'] && '' === $c[1]['text'], 'a style that cannot be read is held back whole' );
liberonda_privacy_ok( false === strpos( $find( $page( '<p style="' . esc_attr( $long ) . '">x</p>' ), 'p' )[0]['style'], 'ytimg' ), 'the same in an attribute' );
$long = str_replace( $shot, 'https://example.org/a.jpg', $long );
liberonda_privacy_eq( $long, end( $find( $page( "<style>$long</style>" ), 'style' ) )['text'], 'without a known service it stays' );
$h = $page( "<svg><style>@import &quot;$font&quot;;a::after{content:&quot;&lt;b&gt; &amp;&quot;}</style></svg>" );
$c = $find( $h, 'style' );
liberonda_privacy_eq( array( 'google-fonts', ' a::after{content:"&lt;b> &amp;"}' ), array( isset( $c[0]['data-lbp-service'] ) ? $c[0]['data-lbp-service'] : '', end( $c )['text'] ), 'style of a drawing with coded characters' );
foreach ( array( "<style>@import url($font);", "<svg><style>.a{background:url($shot)}</svg><p>x", "<style>a{}</style><iframe src=\"https://www.youtube.com/embed/a\">", "<iframe src=\"/own\"></iframe><style>.a{background:url($shot)}" ) as $open ) {
	$h = Liberonda_Privacy_Blocker::rewrite( '<!DOCTYPE html><html><head><title>T</title></head><body>' . $open );
	liberonda_privacy_ok( 1 === preg_match( '/data-lbp-service="(google-fonts|youtube)"/', $h ) && ! preg_match( '#(url\(|src=")https://#', preg_replace( '/data-lbp-css="[^"]*"/', '', $rest( $h ) ) ), 'never closed: ' . $open );
}

// The text of a closing tag inside an attribute closes nothing: the frame stays open to the end of the page.
$h = Liberonda_Privacy_Blocker::rewrite( '<!DOCTYPE html><html><head><title>T</title></head><body><iframe title="x" data-lbp-key="0" srcdoc="</iframe>" src="https://www.youtube.com/embed/a"><p>x' );
liberonda_privacy_ok( false === strpos( $rest( $h ), 'data-lbp-key="0"' ) && false === strpos( $rest( $h ), ' src="https://www.youtube' ), 'a closing tag in an attribute does not hide an open frame' );

// Text of strangers must not take the server long, whatever it repeats.
$slow = '';
foreach ( array( 'url(https://e.org/a) ', '/**/', 'url("', 'url( ', 'url("a"(a)', '"', '\\a', '(', ',', ' ', "\n", '@import ', '@font-face{', 'image-set(', '/*', 'import/*', 'import //', "import//a\n", '<!---->', 'fill=', 'fill="', '<a"', '<g>', '<![CDATA[', 'import"', "\\\n" ) as $unit ) {
	foreach ( array( '', '@import ', '@font-face{', 'image-set(' ) as $start ) {
		$text = esc_attr( $start . str_repeat( $unit, (int) ( 40000 / strlen( $unit ) ) ) . "{ $shot '\\" );
		$t    = microtime( true );
		$h    = $page( "<img srcset=\"$text\" style=\"$text\"><style>$text</style><script type=\"module\">$text</script>" );
		$slow .= microtime( true ) - $t > 1 || preg_last_error() || false === strpos( $h, 'liberondaPrivacyGate' ) ? "$start$unit " : '';
	}
}
liberonda_privacy_eq( '', $slow, 'long hostile text is read quickly' );

// Hosts written in other ways.
foreach ( array( 'https://www.google-analytics.com./a.js', 'https:\\\\www.google-analytics.com/a.js', '\\\\www.google-analytics.com/a.js', '/\\www.google-analytics.com/a.js', '///www.google-analytics.com/a.js', 'https:www.google-analytics.com/a.js', "https://www.google-\nanalytics.com/a.js", 'https://www.google%2Danalytics.com/a.js', 'https://a:b@www.google-analytics.com:443/a.js', 'HTTPS://WWW.Google-Analytics.COM/a.js' ) as $url ) {
	liberonda_privacy_ok( ! isset( $find( $page( '<script src="' . esc_attr( $url ) . '"></script>' ), 'script' )[0]['src'] ), 'host: ' . $url );
}
$s = $find( $page( '<script src="a.js"></script>', '<base href="//www.google-analytics.com/x/">' ), 'script' );
liberonda_privacy_ok( ! isset( $s[0]['src'] ) && 'a.js' === $s[0]['data-lbp-url'], 'base address' );
liberonda_privacy_ok( isset( $find( $page( '<script src="a.js"></script>', '<base href="' . home_url( '/x/' ) . '">' ), 'script' )[0]['src'] ), 'base address of this site' );

// Pages without known services come out as they went in, whatever they contain.
$parts = array( '<p>', '</p>', '<div class="a" style="background:url(/a.png) no-repeat">', '</div>', "<div style='background-image: URL( \"/b\\29 .jpg\" )'>", '<style>', '</style>', '<style media="print" title="a>b">', '@import url("/x.css");', "@import 'y.css' layer(a);", '@font-face{font-family:x;src:url(/f.woff2)}', '.md\:flex{color:red}', 'a{content:"\f101";background:url(data:image/svg+xml;charset=utf8,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27%3E)}', "/* it's https://example.org */", '/*', '*/', '{', '}', ';', '"', "'", '\\', 'url(', 'image-set("/a.png" 1x)', '<script>', '</script>', '<script type="module">', 'import x from "/a.js";', 'var a="<!--<script>";', 'https://example.org/a.js', '<script src="//example.net/x.js"></script>', '<img src=/a.jpg srcset="/a.jpg 1x, https://example.org/b,c.jpg 2x">', '<IMG alt=">" data-src=/x>', '<svg><image xlink:href="/x"/><use href="#a"/></svg>', '<video src=/v.mp4 poster="https://example.org/p.jpg"><source src="/w.webm"></video>', '<input type=image src="/i.png">', '<iframe srcdoc="<p style=\'background:url(/x)\'>a</p>"></iframe>', '<iframe>', '<link rel=preload as=image imagesrcset="/a 1x">', '<base href="https://example.org/">', '<object data="/o"></object>', '<noscript>', '</noscript>', '<!-- ', '-->', '<textarea>', '</textarea>', '&#58;', '<', '>', '</', "\0", "\n", ' ', '=', '<script type="importmap">{"imports":{"a":"/a.js"}}</script>' );
mt_srand( 11 );
$changed = 0;
for ( $n = 0; $n < 1500; $n++ ) {
	$body = '';
	for ( $i = mt_rand( 1, 30 ); $i; $i-- ) {
		$body .= $parts[ mt_rand( 0, count( $parts ) - 1 ) ];
	}
	$in       = '<!DOCTYPE html><html><head><title>x</title></head><body>' . $body . ( $n % 2 ? '</body></html>' : '' );
	$changed += $in === $rest( Liberonda_Privacy_Blocker::rewrite( $in ) ) ? 0 : 1;
}
liberonda_privacy_eq( 0, $changed, 'pages without known services are left as they are' );

// Tools that shorten or merge inline code, and policies with a nonce.
$own = function ( $a ) { return array( 'nonce' => 'abc' ) + $a; };
add_filter( 'wp_inline_script_attributes', $own );
$h = $page( '<iframe src="https://www.google.com/maps/embed?pb=x"></iframe>' );
remove_filter( 'wp_inline_script_attributes', $own );
preg_match( '/liberondaPrivacyGate=\{config:(.*)\};$/m', $h, $m );
liberonda_privacy_ok( ! empty( $m[1] ) && false === strpos( $m[1], '/*' ) && in_array( 'google.*/maps', array_merge( ...array_column( json_decode( $m[1], true )['services'], 'domains' ) ), true ), 'patterns do not look like comments' );
liberonda_privacy_ok( false !== strpos( $h, '<style id="lbp-gate-css" nonce="abc">' ), 'the style takes the nonce of the scripts' );

// Optimisers leave the two scripts alone.
$tag = apply_filters( 'script_loader_tag', '<script id="liberonda_privacy_consent-js-before">window.liberondaPrivacyConfig={}</script><script src="/consent.min.js" id="liberonda_privacy_consent-js" defer></script>', 'liberonda_privacy_consent', '/consent.min.js' );
liberonda_privacy_eq( array( 2, 2, 2, 2 ), array( substr_count( $tag, ' nowprocket' ), substr_count( $tag, 'data-cfasync="false"' ), substr_count( $tag, 'data-no-defer="1"' ), substr_count( $tag, 'data-noptimize="1"' ) ), 'the notice and its configuration ask not to be delayed' );
foreach ( array( 'rocket_delay_js_exclusions', 'rocket_excluded_inline_js_content', 'rocket_defer_inline_exclusions', 'sgo_javascript_combine_excluded_inline_content', 'litespeed_optm_js_defer_exc', 'litespeed_optimize_js_excludes', 'wp_meteor_exclude' ) as $filter ) {
	$list = apply_filters( $filter, array( 'x' ) );
	liberonda_privacy_ok( in_array( 'x', $list, true ) && ! array_diff( array( 'liberondaPrivacyGate', 'liberondaPrivacyConfig', 'liberonda_privacy_consent' ), $list ), $filter );
}
liberonda_privacy_ok( false !== strpos( apply_filters( 'autoptimize_filter_js_exclude', 'a.js' ), 'a.js, liberondaPrivacyGate' ) && isset( apply_filters( 'autoptimize_filter_js_exclude', array() )['liberondaPrivacyConfig'] ), 'the same for lists as text and as keys' );

// Pages without a head, and pieces of a page.
$tracker = '<script src="https://www.google-analytics.com/a.js"></script>';
foreach ( array(
	'no head tag'         => '<!DOCTYPE html><html lang="it"><meta charset="utf-8"><title>T</title>' . $tracker . '<body>x</body></html>',
	'no html, no head'    => '<!doctype html><title>T</title>' . $tracker . '<p>x</p>',
	'a script first'      => '<!doctype html><html>' . $tracker . '<p>x</p></html>',
	'a noscript first'    => '<!doctype html><html><noscript><img src="https://www.facebook.com/tr?id=1"></noscript>' . $tracker . '</html>',
	'only a body'         => '<html><body>' . $tracker . '</body></html>',
	'a byte order mark'   => "\xEF\xBB\xBF<!DOCTYPE html><html><head><title>T</title></head><body>$tracker</body></html>",
	'an XML declaration'  => '<?xml version="1.0" encoding="UTF-8"?><!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN" "x"><html><head><title>T</title></head><body>' . $tracker . '</body></html>',
	'a warning of PHP'    => "<br />\n<b>Notice</b>:  x in <b>/a.php</b> on line <b>1</b><br />\n<!DOCTYPE html><html><head><title>T</title></head><body>$tracker</body></html>",
) as $name => $in ) {
	$h = Liberonda_Privacy_Blocker::rewrite( $in );
	liberonda_privacy_ok( 1 === substr_count( $h, 'id="lbp-gate"' ) && strpos( $h, 'id="lbp-gate"' ) < strpos( $h, 'google-analytics.com/a.js' ) && ! preg_match( '# src="https://www\.google-analytics#', $h ), "$name: gate first, tracker blocked" );
}
$h = Liberonda_Privacy_Blocker::rewrite( '<!DOCTYPE html><meta charset="utf-8"><title>T</title><p>x</p>' );
liberonda_privacy_ok( strpos( $h, 'charset' ) < strpos( $h, 'lbp-gate' ), 'the charset stays in front, also without a head tag' );
$h = Liberonda_Privacy_Blocker::rewrite( '<div class="post">' . $tracker . '<iframe src="https://www.youtube.com/embed/a"></iframe></div>' );
liberonda_privacy_ok( false === strpos( $h, 'lbp-gate' ) && 2 === substr_count( $h, 'data-lbp-url=' ), 'a piece of a page is blocked and gets no gate of its own' );

// Code written in an address.
$code = "import 'https://plausible.io/js/x.js'";
$h    = $page( '<script src="data:text/javascript;base64,' . base64_encode( "!function(){fbq('init','1')}()" ) . '"></script><script type="module" src="data:text/javascript,' . rawurlencode( $code ) . '"></script><script src="data:text/javascript,alert(1)"></script>' );
$s    = $find( $h, 'script' );
liberonda_privacy_eq( array( 'meta-pixel', 'plausible', null ), array( isset( $s[0]['data-lbp-service'] ) ? $s[0]['data-lbp-service'] : '', isset( $s[1]['data-lbp-service'] ) ? $s[1]['data-lbp-service'] : '', isset( $s[2]['data-lbp-service'] ) ? '' : null ), 'scripts in data: addresses' );

// A failure while rewriting: the page waits all the same, and the owner hears of it.
liberonda_privacy_sandbox( array( Liberonda_Privacy_Blocker::ERRORS ), array( Liberonda_Privacy_Blocker::ERRORS ) );
$call = function ( $method ) {
	$m = new ReflectionMethod( 'Liberonda_Privacy_Blocker', $method );
	$m->setAccessible( true );
	return $m->invokeArgs( null, array_slice( func_get_args(), 1 ) );
};
$in = '<!DOCTYPE html><html><head><title>T</title><link rel="stylesheet" href="https://fonts.googleapis.com/css?family=A"><style>@import url(https://fonts.googleapis.com/css?family=B);</style></head><body>' . $tracker
	. "<script>fbq('init','1')</script><script src='/own.js'></script><iframe title=\"a>b\" src=https://www.youtube.com/embed/a></iframe><img srcset='https://i.ytimg.com/vi/x/a.jpg 2x' src='/a.jpg'></body></html>";
$h  = $call( 'minimal', $in );
liberonda_privacy_ok( ! preg_match( '#\s(src|href|srcset)=["\']?https://#', $h ) && false !== strpos( $h, "src='/own.js'" ) && false !== strpos( $h, "src='/a.jpg'" ), 'simple pass: known addresses wait, own files stay' );
liberonda_privacy_ok( 1 === substr_count( $h, 'id="lbp-gate"' ) && strpos( $h, 'id="lbp-gate"' ) < strpos( $h, '<title>' ), 'simple pass: with the gate' );
liberonda_privacy_eq( array( 'google-fonts', 'google-fonts', 'google-analytics', 'meta-pixel', 'youtube', 'youtube' ), preg_match_all( '/<\w+[^>]*? data-lbp-key="[0-9a-f]{20}" data-lbp-service="([^"]+)"/', $h, $m ) ? $m[1] : array(), 'simple pass: the usual marks' );
// Texts of strangers inside attributes: what was a value stays a value.
$yt = 'https://www.youtube.com/embed/a';
foreach ( array(
	'an address in a title, across its end'   => "<img title='x src=\"$yt ' alt=\" onerror=alert(1) x=\"\" src=\"$yt\">",
	'a tag in a title'                        => "<div title=\"<img src=$yt onerror=alert(1) x=\">x</div>",
	'a tag in a title, with the other quotes' => "<div title='<iframe src=\"$yt\" onload=alert(1) >'>x</div>",
	'entities written twice'                  => "<iframe srcdoc=\"&lt;iframe src=$yt title=&amp;quot;onload=alert(1)&amp;quot;>\" src=\"$yt?a=&amp;quot; onload=alert(1)\"></iframe>",
	'marks written by hand'                   => "<iframe src=\"$yt\" data-lbp-rest='{\"onload\":\"alert(1)\"}' data-lbp-type=\"x\"></iframe>",
	'a name that starts with an equals sign'  => "<img x src=\"$yt\" =\"a onerror=alert(1) b\">",
	'the same after an own address'           => "<iframe title src=$yt ='a onload=alert(1) b'></iframe>",
	'a comment and a field'                   => "<!-- <img src=$yt> --><textarea><img src=$yt onerror=alert(1)></textarea><p title=\"-->\">x</p>",
) as $what => $piece ) {
	$names = function ( $html ) {
		$list = array();
		$tags = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			$list[] = $tags->get_tag() . ' ' . implode( ' ', array_filter( (array) $tags->get_attribute_names_with_prefix( 'on' ) ) );
		}
		return $list;
	};
	$done = $call( 'minimal', "<p>$piece</p>" );
	$tags = new WP_HTML_Tag_Processor( $done );
	$rest = $tags->next_tag( 'iframe' ) ? (string) $tags->get_attribute( 'data-lbp-rest' ) : '';
	liberonda_privacy_eq( $names( "<p>$piece</p>" ), $names( $done ), "simple pass, $what: no new tag and no new event" );
	liberonda_privacy_ok( '' === $rest || ( is_array( json_decode( $rest, true ) ) && false === strpos( $rest, '"onload"' ) ), "simple pass, $what: the marks are ours" );
}
$t = microtime( true );
foreach ( array( '<iframe a="', "<img '", '<script ' . str_repeat( 'src=', 9 ), '<!DOCTYPE html><', '<style>', '<textarea>', '<!--', '<a b=', '</a "' ) as $piece ) {
	try {
		$call( 'minimal', '<html>' . str_repeat( $piece, 40000 ) );
	} catch ( RuntimeException $e ) {
		liberonda_privacy_ok( true, 'given up' );
	}
}
liberonda_privacy_ok( microtime( true ) - $t < 6, sprintf( 'simple pass on hostile pages: %.1f s', microtime( true ) - $t ) );
$_SERVER['REQUEST_URI'] = '/pagina/?email=a@b.it';
$error = new Exception( 'Prova' );
$call( 'failed', $error );
$call( 'failed', $error );
$rows = Liberonda_Privacy_Blocker::errors();
liberonda_privacy_eq( array( 1, 1, '/pagina/' ), array( count( $rows ), $rows[0]['n'], $rows[0]['path'] ), 'a failure is counted once a minute, without what follows the path' );
unset( $_SERVER['REQUEST_URI'] );

// Places where a script draws a map: only for services in use.
update_option( 'liberonda_privacy_services', array() );
Liberonda_Privacy_Services::flush();
liberonda_privacy_eq( array(), Liberonda_Privacy_Blocker::containers(), 'no places for services that are not in use' );
$page( '<script src="https://api.mapbox.com/mapbox-gl-js/v3/mapbox-gl.js"></script>' );
liberonda_privacy_eq( array( array( 'mapbox', 'div.wp-block-jetpack-map' ) ), Liberonda_Privacy_Blocker::containers(), 'the place of a map in use' );

// AMP: nothing can wait there, so it goes.
$amp = $call( 'rewrite_amp', '<!doctype html><html amp><head><link rel="canonical" href="https://sito.test/articolo/"><script async src="https://cdn.ampproject.org/v0.js"></script><script async custom-element="amp-youtube" src="https://cdn.ampproject.org/v0/amp-youtube-0.1.js"></script><style amp-custom>p{color:red}</style></head><body><amp-youtube data-videoid="x" layout="responsive"><div placeholder></div></amp-youtube><amp-iframe src="https://www.google.com/maps/embed?pb=1"><p>x</p></amp-iframe><amp-iframe src="https://sito.test/a"></amp-iframe><amp-analytics type="gtag"><script type="application/json">{"a":1}</script></amp-analytics><amp-ad type="adsense"></amp-ad><amp-img src="/a.jpg"></amp-img><p>fine</p></body></html>' );
liberonda_privacy_ok( ! preg_match( '/<amp-(youtube|analytics|ad)\b|maps\/embed/', $amp ) && 2 === substr_count( $amp, '<a href="https://sito.test/articolo/">' ), 'AMP: services that need consent become a link to the normal page' );
liberonda_privacy_ok( false !== strpos( $amp, 'v0.js' ) && false !== strpos( $amp, 'amp-custom>p{color:red}' ) && false !== strpos( $amp, '<amp-iframe src="https://sito.test/a">' ) && false !== strpos( $amp, '<amp-img src="/a.jpg">' ) && false !== strpos( $amp, '<p>fine</p>' ) && false === strpos( $amp, 'liberondaPrivacyGate' ), 'AMP: the rest stays, without our script' );

// Speed on a large page.
$big = str_repeat( '<div class="card"><h2>Title</h2><p>Some <a href="/x">text</a> here.</p><img src="/a.jpg" alt=""><script>var x = { a: 1 };</script></div>', 7000 );
$big = "<!DOCTYPE html><html><head><title>x</title></head><body>$big<iframe src=\"https://www.youtube.com/embed/a\"></iframe></body></html>";
$t   = microtime( true );
Liberonda_Privacy_Blocker::rewrite( $big );
$one   = microtime( true ) - $t;
$small = substr( $big, 0, 80000 );
$t     = microtime( true );
Liberonda_Privacy_Blocker::rewrite( $small );
printf( "rewrite: %.0f ms for %d KB, %.1f ms for %d KB\n", $one * 1000, strlen( $big ) / 1024, ( microtime( true ) - $t ) * 1000, strlen( $small ) / 1024 );

// The plugin's own inline scripts are not held back for the names they mention.
$code = "<script id=\"%s\">gtag('js', new Date()); gtag('config', 'G-1');</script>";
foreach ( array( 'liberonda_privacy_consent-js-extra', 'lbp-config' ) as $id ) {
	$h = Liberonda_Privacy_Blocker::rewrite( '<!DOCTYPE html><html><head><title>T</title></head><body>' . sprintf( $code, $id ) . '</body></html>' );
	liberonda_privacy_ok( false !== strpos( $h, sprintf( $code, $id ) ), "own script $id stays" );
}
$h = Liberonda_Privacy_Blocker::rewrite( '<!DOCTYPE html><html><head><title>T</title></head><body>' . sprintf( $code, 'theme-analytics' ) . '</body></html>' );
liberonda_privacy_ok( false !== strpos( $h, 'text/plain' ), 'and the same code of others waits' );

liberonda_privacy_done();
