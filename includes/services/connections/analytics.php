<?php
/**
 * Connections: services that measure visits.
 *
 * For each service, the data that the owner types and the provider's install
 * code. The code is held back until the visitor allows the service.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable PluginCheck.CodeAnalysis.Offloading.OffloadedContent, WordPress.WP.EnqueuedResources.NonEnqueuedScript -- the owner connects these services; their code waits for consent.

return array(
	'google-analytics' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Measurement ID', 'liberonda-privacy' ),
				'help'    => __( 'In Google Analytics open Admin, then Data streams, and choose your site.', 'liberonda-privacy' ),
				'example' => 'G-AB12CD34EF',
				'pattern' => 'G-[A-Z0-9]{4,20}',
				'find'    => '\b(G-[A-Z0-9]{4,20})\b',
				'case'    => 'upper',
			),
		),
		'code'   => '<script async src="https://www.googletagmanager.com/gtm.js?id={id}"></script><script>window.dataLayer = window.dataLayer || []; function gtag(){dataLayer.push(arguments);} gtag(\'js\', new Date());</script>',
		'place'  => 'head',
		'link'   => 'https://support.google.com/analytics/answer/9539598',
		'note'   => __( 'Leave this out if your Tag Manager container already loads Google Analytics, or visits are counted twice.', 'liberonda-privacy' ),
	),
	'google-tag-manager' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Container ID', 'liberonda-privacy' ),
				'help'    => __( 'In Tag Manager you find it at the top of the workspace, next to the name of the container.', 'liberonda-privacy' ),
				'example' => 'GTM-AB12CDE3',
				'pattern' => 'GTM-[A-Z0-9]{4,12}',
				'find'    => '\b(GTM-[A-Z0-9]{4,12})\b',
				'case'    => 'upper',
			),
			'server' => array(
				'label'    => __( 'Your tagging server', 'liberonda-privacy' ),
				'help'     => __( 'Only if you use server-side tagging: the address of your own server, without https://.', 'liberonda-privacy' ),
				'example'  => 'tags.example.com',
				'pattern'  => '(?:[a-z0-9-]+\.)+[a-z0-9-]+(?::\d{1,5})?(?:/[A-Za-z0-9._\~/-]*)?',
				'case'    => 'host',
				'optional' => true,
			),
		),
		'code'   => static function ( $v ) {
			$host = empty( $v['server'] ) ? 'www.googletagmanager.com' : rtrim( $v['server'], '/' );
			return '<script async src="https://' . $host . '/gtm.js?id=' . $v['id'] . '"></script><script>window.dataLayer = window.dataLayer || []; function gtag(){dataLayer.push(arguments);} gtag(\'js\', new Date());</script>';
		},
		'place'  => 'head',
		'link'   => 'https://support.google.com/tagmanager/answer/14847097',
		'note'   => __( 'The tags inside the container must respect Google’s consent signals: check the consent settings of each tag in Tag Manager.', 'liberonda-privacy' ),
	),
	'microsoft-clarity' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Project ID', 'liberonda-privacy' ),
				'help'    => __( 'In Clarity open your project, then Settings and Overview.', 'liberonda-privacy' ),
				'example' => 'ab12cd34ef',
				'pattern' => '[a-z0-9]{8,14}',
				'find'    => '"script"\s*,\s*"([a-z0-9]{8,14})"',
				'case'    => 'lower',
			),
		),
		'code'   => <<<'CODE'
			<script>
			(function(c,l,a,r,i,t,y){
			c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};
			t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;
			y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);
			})(window, document, "clarity", "script", "{id}");
			(function(g){
			var c=g&&g.choice();
			window.clarity('consentv2', { ad_Storage: c&&c.categories&&c.categories.marketing===true?"granted":"denied", analytics_Storage: "granted" });
			})(window.liberondaPrivacyGate);
			</script>
			CODE,
		'place'  => 'head',
		'link'   => 'https://learn.microsoft.com/en-us/clarity/setup-and-installation/clarity-setup',
	),
	'hotjar' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Site ID', 'liberonda-privacy' ),
				'help'    => __( 'In Hotjar open the list of your sites: the number is next to the name of the site.', 'liberonda-privacy' ),
				'example' => '1234567',
				'pattern' => '\d{2,10}',
				'find'    => '(?:hjid\s*:\s*|hotjar-)(\d{2,10})',
			),
		),
		'code'   => <<<'CODE'
			<script>
			(function(h,o,t,j,a,r){
			h.hj=h.hj||function(){(h.hj.q=h.hj.q||[]).push(arguments)};
			h._hjSettings={hjid:{id},hjsv:6};
			a=o.getElementsByTagName('head')[0];
			r=o.createElement('script');r.async=1;
			r.src=t+h._hjSettings.hjid+j+h._hjSettings.hjsv;
			a.appendChild(r);
			})(window,document,'https://static.hotjar.com/c/hotjar-','.js?sv=');
			</script>
			CODE,
		'place'  => 'head',
		'link'   => 'https://help.hotjar.com/hc/en-us/articles/36819972345105',
		'note'   => __( 'Hotjar no longer accepts new accounts and moves its customers to Contentsquare. For a new account choose Contentsquare.', 'liberonda-privacy' ),
	),
	'contentsquare' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Tag ID', 'liberonda-privacy' ),
				'help'    => __( 'It is in the code that Contentsquare gives you, after “uxa/”.', 'liberonda-privacy' ),
				'example' => '1a2b3c4d5e6f7',
				'pattern' => '[A-Za-z0-9]{8,20}',
				'find'    => 'contentsquare\.net/uxa/([A-Za-z0-9]{8,20})\.js',
			),
		),
		'code'   => <<<'CODE'
			<script>
			(function () {    window._uxa = window._uxa || [];    if (typeof CS_CONF === "undefined") {      window._uxa.push([        "setPath",        window.location.pathname +          window.location.hash.replace("#", "?__"),        { lifespan: "onNextPageviewOnly" }      ]);      var mt = document.createElement("script");      mt.type = "text/javascript";      mt.async = true;      mt.src = "//t.contentsquare.net/uxa/{id}.js";      document.getElementsByTagName("head")[0].appendChild(mt);    } else {      window._uxa.push([        "trackPageview",        window.location.pathname +          window.location.hash.replace("#", "?__"),      ]);    }  })();
			</script>
			CODE,
		'place'  => 'head',
		'link'   => 'https://docs.contentsquare.com/en/web/',
	),
	'matomo' => array(
		'group'  => 'analytics',
		'fields' => array(
			'server' => array(
				'label'   => __( 'Address of Matomo', 'liberonda-privacy' ),
				'help'    => __( 'The address where you open Matomo, without https://.', 'liberonda-privacy' ),
				'example' => 'stats.example.com',
				'pattern' => '(?:[a-z0-9-]+\.)+[a-z0-9-]+(?::\d{1,5})?(?:/[A-Za-z0-9._\~/-]*)?',
				'case'    => 'host',
				'find'    => 'var u\s*=\s*["\'](?:https?:)?//([^"\'\s]+?)/?["\']',
			),
			'site' => array(
				'label'   => __( 'Site ID', 'liberonda-privacy' ),
				'help'    => __( 'In Matomo open Administration, then Websites and Manage. The ID is next to the name of the site.', 'liberonda-privacy' ),
				'example' => '1',
				'pattern' => '\d{1,9}',
				'find'    => 'setSiteId["\']\s*,\s*["\']?(\d{1,9})',
			),
		),
		'code'   => static function ( $v ) {
			return strtr( <<<'CODE'
			<script>
			var _paq = window._paq = window._paq || [];
			_paq.push(['trackPageView']);
			_paq.push(['enableLinkTracking']);
			(function() {
			  var u="//{server}/";
			  _paq.push(['setTrackerUrl', u+'matomo.php']);
			  _paq.push(['setSiteId', '{site}']);
			  var d=document, g=d.createElement('script'), s=d.getElementsByTagName('script')[0];
			  g.type='text/javascript'; g.async=true; g.src=u+'matomo.js'; s.parentNode.insertBefore(g,s);
			})();
			</script>
			CODE, array(
				'{server}' => rtrim( $v['server'], '/' ),
				'{site}'   => $v['site'],
			) );
		},
		'place'  => 'head',
		'link'   => 'https://matomo.org/faq/general/faq_19212/',
	),
	'matomo-cloud' => array(
		'group'  => 'analytics',
		'fields' => array(
			'server' => array(
				'label'   => __( 'Address of your account', 'liberonda-privacy' ),
				'help'    => __( 'The address where you open Matomo, without https://.', 'liberonda-privacy' ),
				'example' => 'example.matomo.cloud',
				'pattern' => '[a-z0-9-]{1,63}\.matomo\.cloud',
				'find'    => '//([a-z0-9-]{1,63}\.matomo\.cloud)',
				'case'    => 'lower',
			),
			'site' => array(
				'label'   => __( 'Site ID', 'liberonda-privacy' ),
				'help'    => __( 'In Matomo open Administration, then Websites and Manage. The ID is next to the name of the site.', 'liberonda-privacy' ),
				'example' => '1',
				'pattern' => '\d{1,9}',
				'find'    => 'setSiteId["\']\s*,\s*["\']?(\d{1,9})',
			),
		),
		'code'   => <<<'CODE'
			<script>
			var _paq = window._paq = window._paq || [];
			_paq.push(['trackPageView']);
			_paq.push(['enableLinkTracking']);
			(function() {
			  var u = "https://{server}/";
			  _paq.push(['setTrackerUrl', u + 'matomo.php']);
			  _paq.push(['setSiteId', '{site}']);
			  var d = document, g = d.createElement('script'), s = d.getElementsByTagName('script')[0];
			  g.async = true;
			  g.src = "https://cdn.matomo.cloud/{server}/matomo.js";
			  s.parentNode.insertBefore(g, s);
			})();
			</script>
			CODE,
		'place'  => 'head',
		'link'   => 'https://matomo.org/faq/general/faq_19212/',
	),
	'plausible' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Script ID', 'liberonda-privacy' ),
				'help'    => __( 'In Plausible open the settings of the site, then Site installation. The ID is in the address of the script and starts with “pa-”.', 'liberonda-privacy' ),
				'example' => 'pa-AbCd1234EfGh',
				'pattern' => 'pa-[A-Za-z0-9_-]{4,60}',
				'find'    => '/js/(pa-[A-Za-z0-9_-]{4,60})\.js',
			),
		),
		'code'   => '<script async src="https://plausible.io/js/{id}.js"></script><script>window.plausible=window.plausible||function(){(plausible.q=plausible.q||[]).push(arguments)},plausible.init=plausible.init||function(i){plausible.o=i||{}};plausible.init()</script>',
		'place'  => 'head',
		'link'   => 'https://plausible.io/docs/plausible-script',
	),
	'fathom' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Site ID', 'liberonda-privacy' ),
				'help'    => __( 'In Fathom open Settings, then Sites. The ID is next to the name of the site.', 'liberonda-privacy' ),
				'example' => 'ABCDEFGH',
				'pattern' => '[A-Z0-9]{5,12}',
				'find'    => 'data-site=["\']([A-Za-z0-9]{5,12})["\']',
				'case'    => 'upper',
			),
		),
		'code'   => '<script src="https://cdn.usefathom.com/script.js" data-site="{id}" defer></script>',
		'place'  => 'head',
		'link'   => 'https://usefathom.com/docs/script/embed',
	),
	'cloudflare-analytics' => array(
		'group'  => 'analytics',
		'fields' => array(
			'token' => array(
				'label'   => __( 'Site token', 'liberonda-privacy' ),
				'help'    => __( 'In Cloudflare open Web Analytics, then Manage site. The token is in the code shown there.', 'liberonda-privacy' ),
				'example' => '0123456789abcdef0123456789abcdef',
				'pattern' => '[a-f0-9]{32}',
				'find'    => 'token["\'\s:=]{1,6}([a-f0-9]{32})',
				'case'    => 'lower',
			),
		),
		'code'   => '<script type="module" src="https://static.cloudflareinsights.com/beacon.min.js" data-cf-beacon=\'{"token": "{token}"}\'></script>',
		'place'  => 'footer',
		'link'   => 'https://developers.cloudflare.com/web-analytics/get-started/',
		'note'   => __( 'If Cloudflare adds this code to your pages by itself, turn that off in Cloudflare, or visits are counted before consent.', 'liberonda-privacy' ),
	),
	'piwik-pro' => array(
		'group'  => 'analytics',
		'fields' => array(
			'server' => array(
				'label'   => __( 'Address of your account', 'liberonda-privacy' ),
				'help'    => __( 'The address where you sign in to Piwik PRO, without https://.', 'liberonda-privacy' ),
				'example' => 'example.piwik.pro',
				'pattern' => '(?:[a-z0-9-]+\.)+[a-z0-9-]+',
				'find'    => '["\']https?://([a-z0-9.-]+\.piwik\.pro)',
				'case'    => 'lower',
			),
			'site' => array(
				'label'   => __( 'Site ID', 'liberonda-privacy' ),
				'help'    => __( 'In Piwik PRO open Administration, then Sites & apps. The ID is under the name of the site.', 'liberonda-privacy' ),
				'example' => '01234567-89ab-cdef-0123-456789abcdef',
				'pattern' => '[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}',
				'find'    => '([a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12})',
				'case'    => 'lower',
			),
		),
		'code'   => <<<'CODE'
			<script>
			var _paq = _paq || [];
			_paq.push(["trackPageView"]);
			_paq.push(["enableLinkTracking"]);
			(function() {
			  var u = "https://{server}/";
			  _paq.push(["setTrackerUrl", u + "ppms.php"]);
			  _paq.push(["setSiteId", "{site}"]);
			  var d = document,
			    g = d.createElement("script"),
			    s = d.getElementsByTagName("script")[0];
			  g.type = "text/javascript";
			  g.async = true;
			  g.defer = true;
			  g.src = u + "ppms.js";
			  s.parentNode.insertBefore(g, s);
			})();
			</script>
			CODE,
		'place'  => 'head',
		'link'   => 'https://help.piwik.pro/support/getting-started/no-piwik-pro-tag-manager-install-a-tracking-code/',
		'note'   => __( 'This measures visits only. Tags set up in Piwik PRO Tag Manager are not loaded.', 'liberonda-privacy' ),
	),
	'shinystat' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Tracking ID', 'liberonda-privacy' ),
				'help'    => __( 'It is the value after “USER=” in the code that ShinyStat gives you.', 'liberonda-privacy' ),
				'example' => 'example',
				'pattern' => '[A-Za-z0-9_-]{2,60}',
				'find'    => 'USER=([A-Za-z0-9_-]{2,60})',
			),
		),
		'code'   => '<script src="https://codicebusiness.shinystat.com/cgi-bin/getcod.cgi?USER={id}&NODW=yes" async="async"></script>',
		'place'  => 'footer',
		'link'   => 'https://www.shinystat.com/en/guida-elemento_siti_gtm.html',
	),
	'statcounter' => array(
		'group'  => 'analytics',
		'fields' => array(
			'project' => array(
				'label'   => __( 'Project ID', 'liberonda-privacy' ),
				'help'    => __( 'In Statcounter open the settings of the project. You find it at the bottom.', 'liberonda-privacy' ),
				'example' => '1234567',
				'pattern' => '\d{4,12}',
				'find'    => 'sc_project\s*=\s*(\d{4,12})',
			),
			'security' => array(
				'label'   => __( 'Security code', 'liberonda-privacy' ),
				'help'    => __( 'It is next to the project ID.', 'liberonda-privacy' ),
				'example' => 'ab12cd34',
				'pattern' => '[A-Za-z0-9]{4,20}',
				'find'    => 'sc_security\s*=\s*["\']([A-Za-z0-9]{4,20})',
			),
		),
		'code'   => '<script>var sc_project={project}; var sc_invisible=1; var sc_security="{security}"; var sc_https=1;</script><script src="https://www.statcounter.com/counter/counter.js" async></script>',
		'place'  => 'footer',
		'link'   => 'https://statcounter.com/default/',
	),
	'yandex-metrica' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Tag number', 'liberonda-privacy' ),
				'help'    => __( 'In Yandex Metrica it is next to the name of the site.', 'liberonda-privacy' ),
				'example' => '12345678',
				'pattern' => '\d{4,12}',
				'find'    => 'ym\(\s*(\d{4,12})',
			),
		),
		'code'   => <<<'CODE'
			<script>
			(function(m,e,t,r,i,k,a){m[i]=m[i]||function(){(m[i].a=m[i].a||[]).push(arguments)};
			m[i].l=1*new Date();k=e.createElement(t),a=e.getElementsByTagName(t)[0],k.async=1,k.src=r,a.parentNode.insertBefore(k,a)})
			(window, document, "script", "https://mc.yandex.ru/metrika/tag.js", "ym");
			ym({id}, "init", {});
			</script>
			CODE,
		'place'  => 'head',
		'link'   => 'https://yandex.com/support/metrica/en/code/counter-initialize',
	),
	'mixpanel' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Project token', 'liberonda-privacy' ),
				'help'    => __( 'In Mixpanel open the project settings. The token is under Access keys.', 'liberonda-privacy' ),
				'example' => '0123456789abcdef0123456789abcdef',
				'pattern' => '[a-f0-9]{32}',
				'find'    => 'mixpanel\.init\(\s*["\']([a-f0-9]{32})',
				'case'    => 'lower',
			),
			'region' => array(
				'label'   => __( 'Data region', 'liberonda-privacy' ),
				'help'    => __( 'Choose where your project keeps its data.', 'liberonda-privacy' ),
				'find'    => array( 'eu' => 'api-eu\.mixpanel', 'in' => 'api-in\.mixpanel' ),
				'options' => array( 'us' => __( 'United States', 'liberonda-privacy' ), 'eu' => __( 'European Union', 'liberonda-privacy' ), 'in' => __( 'India', 'liberonda-privacy' ) ),
				'default' => 'us',
			),
		),
		'code'   => static function ( $v ) {
			return strtr( <<<'CODE'
			<script>
			(function (f, b) { if (!b.__SV) { var e, g, i, h; window.mixpanel = b; b._i = []; b.init = function (e, f, c) { function g(a, d) { var b = d.split("."); 2 == b.length && ((a = a[b[0]]), (d = b[1])); a[d] = function () { a.push([d].concat(Array.prototype.slice.call(arguments, 0))); }; } var a = b; "undefined" !== typeof c ? (a = b[c] = []) : (c = "mixpanel"); a.people = a.people || []; a.toString = function (a) { var d = "mixpanel"; "mixpanel" !== c && (d += "." + c); a || (d += " (stub)"); return d; }; a.people.toString = function () { return a.toString(1) + ".people (stub)"; }; i = "disable time_event track track_pageview track_links track_forms track_with_groups add_group set_group remove_group register register_once alias unregister identify name_tag set_config reset opt_in_tracking opt_out_tracking has_opted_in_tracking has_opted_out_tracking clear_opt_in_out_tracking start_batch_senders people.set people.set_once people.unset people.increment people.append people.union people.track_charge people.clear_charges people.delete_user people.remove".split( " "); for (h = 0; h < i.length; h++) g(a, i[h]); var j = "set set_once union unset remove delete".split(" "); a.get_group = function () { function b(c) { d[c] = function () { call2_args = arguments; call2 = [c].concat(Array.prototype.slice.call(call2_args, 0)); a.push([e, call2]); }; } for ( var d = {}, e = ["get_group"].concat( Array.prototype.slice.call(arguments, 0)), c = 0; c < j.length; c++) b(j[c]); return d; }; b._i.push([e, f, c]); }; b.__SV = 1.2; e = f.createElement("script"); e.type = "text/javascript"; e.async = !0; e.src = "undefined" !== typeof MIXPANEL_CUSTOM_LIB_URL ? MIXPANEL_CUSTOM_LIB_URL : "file:" === f.location.protocol && "//cdn.mxpnl.com/libs/mixpanel-2-latest.min.js".match(/^\/\//) ? "https://cdn.mxpnl.com/libs/mixpanel-2-latest.min.js" : "//cdn.mxpnl.com/libs/mixpanel-2-latest.min.js"; g = f.getElementsByTagName("script")[0]; g.parentNode.insertBefore(e, g); } })(document, window.mixpanel || []);
			mixpanel.init("{id}", { track_pageview: true{host} });
			</script>
			CODE, array(
				'{id}'   => $v['id'],
				'{host}' => empty( $v['region'] ) || 'us' === $v['region'] ? '' : ', api_host: "https://api-' . $v['region'] . '.mixpanel.com"',
			) );
		},
		'place'  => 'head',
		'link'   => 'https://docs.mixpanel.com/docs/tracking-methods/sdks/javascript',
	),
	'amplitude' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'API key', 'liberonda-privacy' ),
				'help'    => __( 'In Amplitude open Settings, then Projects, and choose your project.', 'liberonda-privacy' ),
				'example' => '0123456789abcdef0123456789abcdef',
				'pattern' => '[a-f0-9]{32}',
				'find'    => 'amplitude\.init(?:All)?\(\s*["\']([a-f0-9]{32})',
				'case'    => 'lower',
			),
			'region' => array(
				'label'   => __( 'Data region', 'liberonda-privacy' ),
				'help'    => __( 'Choose where your project keeps its data.', 'liberonda-privacy' ),
				'find'    => array( 'eu' => 'serverZone["\']?\s*:\s*["\']EU|\.eu\.amplitude' ),
				'options' => array( 'us' => __( 'United States', 'liberonda-privacy' ), 'eu' => __( 'European Union', 'liberonda-privacy' ) ),
				'default' => 'us',
			),
		),
		'code'   => static function ( $v ) {
			return strtr( <<<'CODE'
			<script>
			!function(){"use strict";!function(e,t){var r=e.amplitude||{_q:[],_iq:{}};if(r.invoked)e.console&&console.error&&console.error("Amplitude snippet has been loaded.");else{var n=function(e,t){e.prototype[t]=function(){return this._q.push({name:t,args:Array.prototype.slice.call(arguments,0)}),this}},s=function(e,t,r){return function(n){e._q.push({name:t,args:Array.prototype.slice.call(r,0),resolve:n})}},o=function(e,t,r){e[t]=function(){if(r)return{promise:new Promise(s(e,t,Array.prototype.slice.call(arguments)))};!function(e,t,r){e._q.push({name:t,args:Array.prototype.slice.call(r,0)})}(e,t,Array.prototype.slice.call(arguments))}},i=function(e){for(var t=0;t<v.length;t++)o(e,v[t],!1);for(var r=0;r<g.length;r++)o(e,g[r],!0)};r.invoked=!0;var a=t.createElement("script");a.type="text/javascript",a.integrity="sha384-NsxcwctAMHV35UrmZv7z+8LMDviKOORmS8mW3WjN8SkKgiDUt7qHqzx05ELBgzDM",a.crossOrigin="anonymous",a.async=!0,a.src="https://cdn.amplitude.com/libs/analytics-browser-2.55.3-min.js.gz",a.onload=function(){e.amplitude.runQueuedFunctions||console.log("[Amplitude] Error: could not load SDK")};var c=t.getElementsByTagName("script")[0];c.parentNode.insertBefore(a,c);for(var u=function(){return this._q=[],this},p=["add","append","clearAll","prepend","set","setOnce","unset","preInsert","postInsert","remove","getUserProperties"],l=0;l<p.length;l++)n(u,p[l]);r.Identify=u;for(var d=function(){return this._q=[],this},f=["getEventProperties","setProductId","setQuantity","setPrice","setRevenue","setRevenueType","setReceipt","setReceiptSig","setCurrency","setEventProperties"],y=0;y<f.length;y++)n(d,f[y]);r.Revenue=d;var v=["getDeviceId","setDeviceId","getSessionId","setSessionId","getUserId","setUserId","setOptOut","setTransport","reset","extendSession"],g=["init","add","remove","track","logEvent","identify","groupIdentify","setGroup","revenue","flush"];i(r),r.createInstance=function(e){return r._iq[e]={_q:[]},i(r._iq[e]),r._iq[e]},e.amplitude=r}}(window,document)}();
			amplitude.init("{id}"{options});
			</script>
			CODE, array(
				'{id}'      => $v['id'],
				'{options}' => isset( $v['region'] ) && 'eu' === $v['region'] ? ', { serverZone: "EU" }' : '',
			) );
		},
		'place'  => 'head',
		'link'   => 'https://amplitude.com/docs/sdks/analytics/browser/browser-sdk-2',
	),
	'fullstory' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Org ID', 'liberonda-privacy' ),
				'help'    => __( 'In Fullstory open any page: the ID is in the address, after “/ui/”.', 'liberonda-privacy' ),
				'example' => '18PNWR',
				'pattern' => '[A-Za-z0-9-]{3,30}',
				'find'    => '(?:_fs_org["\'\]\s]{0,4}=\s*|["\']FS["\']\s*,\s*)["\']([A-Za-z0-9-]{3,30})["\']',
			),
			'region' => array(
				'label'   => __( 'Data region', 'liberonda-privacy' ),
				'help'    => __( 'Choose European Union if you sign in at app.eu1.fullstory.com.', 'liberonda-privacy' ),
				'find'    => array( 'eu' => '\beu1\.fullstory' ),
				'options' => array( 'us' => __( 'United States', 'liberonda-privacy' ), 'eu' => __( 'European Union', 'liberonda-privacy' ) ),
				'default' => 'us',
			),
		),
		'code'   => static function ( $v ) {
			return strtr( <<<'CODE'
			<script>
			!function(m,n,e,t,l,o,g,y){var u,a,f=function(h){
			return!(h in m)||(m.console&&m.console.log&&m.console.log("FullStory namespace conflict. Please use a different namespace."),!1)}(l)
			;f&&(g=m[l]=function(){var b=function(b,d,j,r){r=r||2;var i,c=/Async$/;return c.test(b)&&(b=b.replace(c,""),
			"function"==typeof Promise)?new Promise((function(i,c){h(b,d,j,i,c,r)})):h(b,d,j,i,i,r)};function h(h,d,j,r,i,c){
			return b._api?b._api(h,d,j,r,i,c):(b.q&&b.q.push([h,d,j,r,i,c]),null)}return b.q=[],b}(),y=function(b){function h(h){
			"function"==typeof h[4]&&h[4](new Error(b))}var d=g.q;if(d){for(var j=0;j<d.length;j++)h(d[j]);d.length=0,d.push=h}},function(){
			var b="script",d=n.createElement(b);d.async=!0,d.crossOrigin="anonymous",d.src="https://"+t+"?org="+o,d.setAttribute("data-fs-namespace",l),
			d.onerror=function(){y("Error loading "+t)};var c=n.getElementsByTagName(b)[0]
			;c&&c.parentNode?c.parentNode.insertBefore(d,c):n.head.appendChild(d)}(),function(){function b(){}function h(b,h,d){g(b,h,d,1)}function d(b,d,j){
			h("setProperties",{type:b,properties:d},j)}function j(b,h){d("user",b,h)}function r(b,h,d){j({uid:b},d),h&&j(h,d)}g.identify=r,g.setUserVars=j,
			g.identifyAccount=b,g.clearUserCookie=b,g.setVars=d,g.event=function(b,d,j){h("trackEvent",{name:b,properties:d},j)},g.anonymize=function(){r(!1)
			},g.shutdown=function(){h("shutdown")},g.restart=function(){h("restart")},g.log=function(b,d){h("log",{level:b,msg:d})},g.consent=function(b){
			h("setIdentity",{consent:!arguments.length||b})}}(),u="fetch",a="XMLHttpRequest",g._w={},g._w[a]=m[a],g._w[u]=m[u],m[u]&&(m[u]=function(){
			return g._w[u].apply(this,arguments)}),g("init",{env:{orgId:o,host:e,script:t}}),g._v="2.1.0")
			}(window,document,'{host}','edge.{host}/s/fs.js','FS','{id}');
			</script>
			CODE, array(
				'{id}'   => $v['id'],
				'{host}' => isset( $v['region'] ) && 'eu' === $v['region'] ? 'eu1.fullstory.com' : 'fullstory.com',
			) );
		},
		'place'  => 'head',
		'link'   => 'https://help.fullstory.com/hc/en-us/articles/360047075853',
	),
	'mouseflow' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Website ID', 'liberonda-privacy' ),
				'help'    => __( 'In the list of your websites click the “</>” icon. The ID is in the code, after “projects/”.', 'liberonda-privacy' ),
				'example' => '01234567-89ab-cdef-0123-456789abcdef',
				'pattern' => '[a-f0-9]{8}-?[a-f0-9]{4}-?[a-f0-9]{4}-?[a-f0-9]{4}-?[a-f0-9]{12}',
				'find'    => 'mouseflow\.com/projects/([a-f0-9-]{32,36})',
				'case'    => 'lower',
			),
		),
		'code'   => <<<'CODE'
			<script>
			window._mfq = window._mfq || [];
			(function() {
			  var mf = document.createElement("script");
			  mf.type = "text/javascript"; mf.defer = true;
			  mf.src = "//cdn.mouseflow.com/projects/{id}.js";
			  document.getElementsByTagName("head")[0].appendChild(mf);
			})();
			</script>
			CODE,
		'place'  => 'head',
		'link'   => 'https://help.mouseflow.com/en/articles/4264201-installation-guide',
	),
	'crazy-egg' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Account number', 'liberonda-privacy' ),
				'help'    => __( 'In Crazy Egg open Account, then Setup. The eight digits are in the address of the script.', 'liberonda-privacy' ),
				'example' => '0012/3456',
				'pattern' => '\d{4}/?\d{4}',
				'find'    => 'crazyegg\.com/pages/scripts/(\d{4}/\d{4})\.js',
			),
		),
		'code'   => static function ( $v ) {
			$id = str_replace( '/', '', $v['id'] );
			return '<script type="text/javascript" src="https://script.crazyegg.com/pages/scripts/' . substr( $id, 0, 4 ) . '/' . substr( $id, 4 ) . '.js" async="async"></script>';
		},
		'place'  => 'head',
		'link'   => 'https://support.crazyegg.com/',
	),
	'lucky-orange' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Site ID', 'liberonda-privacy' ),
				'help'    => __( 'In Lucky Orange open Settings, then Tracking code. The ID is after “site-id=”.', 'liberonda-privacy' ),
				'example' => 'ab12cd34',
				'pattern' => '[A-Za-z0-9]{4,40}',
				'find'    => 'site-id=([A-Za-z0-9]{4,40})',
			),
		),
		'code'   => '<script async defer src="https://tools.luckyorange.com/core/lo.js?site-id={id}"></script>',
		'place'  => 'head',
		'link'   => 'https://developers.luckyorange.com/libraries/browser',
	),
	'vwo' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Account ID', 'liberonda-privacy' ),
				'help'    => __( 'In VWO, now called Wingify, it is in the code of the site, after “account_id”.', 'liberonda-privacy' ),
				'example' => '123456',
				'pattern' => '\d{2,10}',
				'find'    => '(?:account_id\s*=\s*|document,i=)(\d{2,10})',
			),
		),
		'code'   => <<<'CODE'
			<script>
			window._vwo_code||function(){var e=window,t=document,i={id},n=2000,o="body";if(f=!1,v=t.querySelector("#vwoCode"),cc={},!(-1<t.URL.indexOf("__vwo_disable__")||e._vwo_code)){try{var r=JSON.parse(localStorage.getItem("_vwo_"+i+"_config"));cc=r&&"object"==typeof r?r:{}}catch(r){}var a=(()=>{var e={combination:[],combinationChoose:[],split:[],exclude:[],uuid:null,consent:null,optOut:null},i=t.cookie||"";if(i)for(var n,o,r=/(?:^|;\s*)(?:(_vis_opt_exp_(\d+)_combi=([^;]*))|(_vis_opt_exp_(\d+)_combi_choose=([^;]*))|(_vis_opt_exp_(\d+)_split=([^:;]*))|(_vis_opt_exp_(\d+)_exclude=[^;]*)|(_vis_opt_out=([^;]*))|(_vwo_global_opt_out=[^;]*)|(_vwo_uuid=([^;]*))|(_vwo_consent=([^;]*)))/g;null!==(n=r.exec(i));)try{n[1]?e.combination.push({id:n[2],value:s(n[3])}):n[4]?e.combinationChoose.push({id:n[5],value:s(n[6])}):n[7]?e.split.push({id:n[8],value:s(n[9])}):n[10]?e.exclude.push({id:n[11]}):n[12]?e.optOut=s(n[13]):n[14]?e.optOut=!0:n[15]?e.uuid=s(n[16]):n[17]&&(o=s(n[18]),e.consent=o&&3<=o.length?o.substring(0,3):null)}catch(e){}return e})();code={nonce:v&&v.nonce,hideEl:function(){return"string"==typeof cc.hE?cc.hE:o},library_tolerance:function(){return"undefined"!=typeof library_tolerance?library_tolerance:void 0},settings_tolerance:function(){return cc.sT||n},hide_element_style:function(){return"{"+(cc.hES||"opacity:0 !important;filter:alpha(opacity=0) !important;background:none !important")+"}"},hide_element:function(){return performance.getEntriesByName("first-contentful-paint")[0]?"":"string"==typeof cc.hE?cc.hE:o},getVersion:function(){return 2.2},finish:function(e){var n;f||(f=!0,(n=t.getElementById("_vis_opt_path_hides"))&&n.parentNode.removeChild(n),e&&((new Image).src="https://dev.visualwebsiteoptimizer.com/ee.gif?a="+i+e))},finished:function(){return f},addScript:function(e){var i=t.createElement("script");i.type="text/javascript",e.src?i.src=e.src:i.text=e.text,v&&i.setAttribute("nonce",v.nonce),t.getElementsByTagName("head")[0].appendChild(i)},load:function(t,i){i=i||{};var n=new XMLHttpRequest;n.open("GET",t,!0),n.withCredentials=!i.dSC,n.responseType=i.responseType||"text",n.onload=function(){if(i.onloadCb)return i.onloadCb(n,t);200===n.status?e._vwo_code.addScript({text:n.responseText}):e._vwo_code.finish("&e=loading_failure:"+t)},n.onerror=function(){if(i.onerrorCb)return i.onerrorCb(t);e._vwo_code.finish("&e=loading_failure:"+t)},n.send()},init:function(){var n,o,r=this.settings_tolerance();r=(e._vwo_settings_timer=setTimeout((function(){e._vwo_code.finish()}),r),"body"!==this.hide_element()?(n=t.createElement("style"),o=(r=this.hide_element())?r+this.hide_element_style():"",r=t.getElementsByTagName("head")[0],n.setAttribute("id","_vis_opt_path_hides"),v&&n.setAttribute("nonce",v.nonce),n.setAttribute("type","text/css"),n.styleSheet?n.styleSheet.cssText=o:n.appendChild(t.createTextNode(o)),r.appendChild(n)):(n=t.getElementsByTagName("head")[0],(o=t.createElement("div")).style.cssText="z-index: 2147483647 !important;position: fixed !important;left: 0 !important;top: 0 !important;width: 100% !important;height: 100% !important;background:white!important;",o.setAttribute("id","_vis_opt_path_hides"),o.classList.add("_vis_hide_layer"),n.parentNode.insertBefore(o,n.nextSibling)),"https://dev.visualwebsiteoptimizer.com/j.php?"+function(){var n=(()=>{if(e.VWO&&Array.isArray(e.VWO))for(var t=0;t<e.VWO.length;t++){var i=e.VWO[t];if(Array.isArray(i)&&("setVisitorId"===i[0]||"setSessionId"===i[0]))return!0}return!1})(),o="a="+i+"&u="+encodeURIComponent(e._vis_opt_url||t.URL)+"&vn=2.2&ph=1"+("undefined"!=typeof platform?"&p="+platform:"")+"&st="+e.performance.now();n=(!n&&((n=(()=>{var t,i=[],n={},o=e.VWO&&e.VWO.appliedCampaigns||{};for(t in o){var r=o[t]&&o[t].v;r&&(i.push(t+"-"+r+"-1"),n[t]=!0)}if(a&&a.combination)for(var s=0;s<a.combination.length;s++){var d=a.combination[s];n[d.id]||i.push(d.id+"-"+d.value)}return i.join("|")})())&&(o+="&c="+n),(n=(()=>{var e=[],t={};if(a&&a.combinationChoose)for(var i=0;i<a.combinationChoose.length;i++){var n=a.combinationChoose[i];e.push(n.id+"-"+n.value),t[n.id]=!0}if(a&&a.split)for(var o=0;o<a.split.length;o++)t[(n=a.split[o]).id]||e.push(n.id+"-"+n.value);return e.join("|")})())&&(o+="&cc="+n),n=(()=>{var t={},i=[];if(e.VWO&&Array.isArray(e.VWO))for(var n=0;n<e.VWO.length;n++){var o=e.VWO[n];if(Array.isArray(o)&&"setVariation"===o[0]&&o[1]&&Array.isArray(o[1]))for(var r=0;r<o[1].length;r++){var a,s=o[1][r];s&&"object"==typeof s&&(a=s.e,s=s.v,a)&&s&&(t[a]=s)}}for(a in t)i.push(a+"-"+t[a]);return i.join("|")})())&&(o+="&sv="+n),a&&a.optOut&&(o+="&o="+a.optOut),(()=>{var e=[],t={};if(a&&a.exclude)for(var i=0;i<a.exclude.length;i++){var n=a.exclude[i];t[n.id]||(e.push(n.id),t[n.id]=!0)}return e.join("|")})());return n&&(o+="&e="+n),a&&a.uuid&&(o+="&id="+a.uuid),a&&a.consent&&(o+="&consent="+a.consent),e.name&&-1<e.name.indexOf("_vis_preview")&&(o+="&pM=true"),e.VWO&&e.VWO.ed&&(o+="&ed="+e.VWO.ed),o}());-1!==e.location.search.indexOf("_vwo_xhr")?this.addScript({src:r}):this.load(r+"&x=true",{l:1})}};e._vwo_code=code;code.init()}function s(e){try{return decodeURIComponent(e)}catch(t){return e}}}();!function(){var e=window;!function t(){var i;e._vwo_code&&(i=t.hidingStyle=document.getElementById("_vis_opt_path_hides")||t.hidingStyle,e._vwo_code.finished()||e._vwo_code.libExecuted||e.VWO&&e.VWO.dNR||!e._vwo_code.hide_element()||!e._vwo_code.hideEl()||(document.getElementById("_vis_opt_path_hides")||document.getElementsByTagName("head")[0].insertAdjacentElement("afterend",i),requestAnimationFrame(t)))}()}();
			</script>
			CODE,
		'place'  => 'head',
		'link'   => 'https://help.wingify.com/hc/en-us/articles/58793814901913-Configure-the-Wingify-SmartCode-for-Your-Website',
		'note'   => __( 'The page can stay hidden for up to two seconds, so that visitors do not see the original version first.', 'liberonda-privacy' ),
	),
	'optimizely' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Project ID', 'liberonda-privacy' ),
				'help'    => __( 'In Optimizely open Settings, then Implementation. It is the number in the address of the script.', 'liberonda-privacy' ),
				'example' => '12345678',
				'pattern' => '\d{6,20}',
				'find'    => 'optimizely\.com/js/(\d{6,20})',
			),
		),
		'code'   => '<script src="https://cdn.optimizely.com/js/{id}.js"></script>',
		'place'  => 'head',
		'link'   => 'https://docs.optimizely.com/web-experimentation/docs/implement-the-one-line-javascript-snippet',
	),
	'ab-tasty' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Tag ID', 'liberonda-privacy' ),
				'help'    => __( 'It is in the code that AB Tasty gives you, after “try.abtasty.com/”.', 'liberonda-privacy' ),
				'example' => '0123456789abcdef0123456789abcdef',
				'pattern' => '[a-f0-9]{32}',
				'find'    => 'abtasty\.com/([a-f0-9]{32})',
				'case'    => 'lower',
			),
		),
		'code'   => <<<'CODE'
			<script>
			(function (i, s, o, g, r, a, m) {
			i["abtiming"] = 1 * new Date();
			a = s.createElement(o),
			m = s.getElementsByTagName(o)[0]; a.async = 1; a.src = g; m.parentNode.insertBefore(a, m)
			})(window, document, "script", "//try.abtasty.com/{id}.js");
			</script>
			CODE,
		'place'  => 'head',
		'link'   => 'https://docs.abtasty.com/client-side/tag/readme-1/tag-getting-started',
	),
	'segment' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Write key', 'liberonda-privacy' ),
				'help'    => __( 'In Segment open Connections, then Sources, choose the website and open Settings, then API keys.', 'liberonda-privacy' ),
				'example' => 'AbCdEf0123456789AbCdEf0123456789',
				'pattern' => '[A-Za-z0-9]{20,64}',
				'find'    => '(?:_writeKey\s*=\s*|analytics\.load\(\s*)["\']([A-Za-z0-9]{20,64})',
			),
		),
		'code'   => <<<'CODE'
			<script>
			!function(){var i="analytics",analytics=window[i]=window[i]||[];if(!analytics.initialize)if(analytics.invoked)window.console&&console.error&&console.error("Segment snippet included twice.");else{analytics.invoked=!0;analytics.methods=["trackSubmit","trackClick","trackLink","trackForm","pageview","identify","reset","group","track","ready","alias","debug","page","screen","once","off","on","addSourceMiddleware","addIntegrationMiddleware","setAnonymousId","addDestinationMiddleware","register"];analytics.factory=function(e){return function(){if(window[i].initialized)return window[i][e].apply(window[i],arguments);var n=Array.prototype.slice.call(arguments);if(["track","screen","alias","group","page","identify"].indexOf(e)>-1){var c=document.querySelector("link[rel='canonical']");n.push({__t:"bpc",c:c&&c.getAttribute("href")||void 0,p:location.pathname,u:location.href,s:location.search,t:document.title,r:document.referrer})}n.unshift(e);analytics.push(n);return analytics}};for(var n=0;n<analytics.methods.length;n++){var key=analytics.methods[n];analytics[key]=analytics.factory(key)}analytics.load=function(key,n){var t=document.createElement("script");t.type="text/javascript";t.async=!0;t.setAttribute("data-global-segment-analytics-key",i);t.src="https://cdn.segment.com/analytics.js/v1/" + key + "/analytics.min.js";var r=document.getElementsByTagName("script")[0];r.parentNode.insertBefore(t,r);analytics._loadOptions=n};analytics._writeKey="{id}";;analytics.SNIPPET_VERSION="5.2.1";
			analytics.load("{id}");
			analytics.page();
			}}();
			</script>
			CODE,
		'place'  => 'head',
		'link'   => 'https://www.twilio.com/docs/segment/connections/sources/catalog/libraries/website/javascript/quickstart',
		'note'   => __( 'Segment passes the data on to the tools you connect to it. Add those tools to your list of services too.', 'liberonda-privacy' ),
	),
	'sentry' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Public key', 'liberonda-privacy' ),
				'help'    => __( 'In Sentry open the project settings, then Loader script. The key is in the address of the script.', 'liberonda-privacy' ),
				'example' => '0123456789abcdef0123456789abcdef',
				'pattern' => '[a-f0-9]{32}',
				'find'    => 'sentry-cdn\.com/([a-f0-9]{32})',
				'case'    => 'lower',
			),
			'region' => array(
				'label'   => __( 'Data region', 'liberonda-privacy' ),
				'help'    => __( 'Choose European Union if the address of the script starts with “js-de”.', 'liberonda-privacy' ),
				'find'    => array( 'eu' => 'js-de\.sentry' ),
				'options' => array( 'us' => __( 'United States', 'liberonda-privacy' ), 'eu' => __( 'European Union', 'liberonda-privacy' ) ),
				'default' => 'us',
			),
		),
		'code'   => static function ( $v ) {
			$host = isset( $v['region'] ) && 'eu' === $v['region'] ? 'js-de' : 'js';
			return '<script src="https://' . $host . '.sentry-cdn.com/' . $v['id'] . '.min.js" crossorigin="anonymous"></script>';
		},
		'place'  => 'head',
		'link'   => 'https://docs.sentry.io/platforms/javascript/install/loader/',
	),
	'chartbeat' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Account ID', 'liberonda-privacy' ),
				'help'    => __( 'Chartbeat gives you this number. It is in your code, after “uid”.', 'liberonda-privacy' ),
				'example' => '12345',
				'pattern' => '\d{1,10}',
				'find'    => '_sf_async_config\.uid\s*=\s*(\d{1,10})',
			),
			'domain' => array(
				'label'   => __( 'Site ID', 'liberonda-privacy' ),
				'help'    => __( 'The name of the site in Chartbeat, usually your domain without www.', 'liberonda-privacy' ),
				'example' => 'example.com',
				'pattern' => '(?:[a-z0-9-]+\.)+[a-z0-9-]+',
				'find'    => '_sf_async_config\.domain\s*=\s*["\']([^"\'\s]+)["\']',
				'case'    => 'lower',
			),
		),
		'code'   => <<<'CODE'
			<script>
			(function() {
			        var _sf_async_config = window._sf_async_config = (window._sf_async_config || {});
			        _sf_async_config.uid = {id};
			        _sf_async_config.domain = '{domain}';
			        _sf_async_config.useCanonical = true;
			        _sf_async_config.useCanonicalDomain = true;
			        _sf_async_config.flickerControl = false;
			        _sf_async_config.sections = '';
			        _sf_async_config.authors = '';
			        function loadChartbeat() {
			            var e = document.createElement('script');
			            var n = document.getElementsByTagName('script')[0];
			            e.type = 'text/javascript';
			            e.async = true;
			            e.src = '//static.chartbeat.com/js/chartbeat.js';
			            n.parentNode.insertBefore(e, n);
			        }
			        loadChartbeat();
			     })();
			</script>
			CODE,
		'place'  => 'head',
		'link'   => 'https://docs.chartbeat.com/cbp/tracking/standard-websites/our-javascript',
	),
	'comscore' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Publisher ID', 'liberonda-privacy' ),
				'help'    => __( 'Comscore gives you this number of at least seven digits. It is in your code, after “c2”.', 'liberonda-privacy' ),
				'example' => '1234567',
				'pattern' => '\d{7,12}',
				'find'    => 'c2["\']?\s*[:=]\s*["\']?(\d{7,12})',
			),
		),
		'code'   => <<<'CODE'
			<script>
			var _comscore = _comscore || [];
			_comscore.push({
			  c1: "2", c2: "{id}", cs_ucfr: "1",
			  options: {
			    enableFirstPartyCookie: true
			  }
			});
			(function() {
			  var s = document.createElement("script"), el = document.getElementsByTagName("script")[0]; s.async = true;
			  s.src = "https://sb.scorecardresearch.com/cs/{id}/beacon.js";
			  el.parentNode.insertBefore(s, el);
			})();
			</script>
			CODE,
		'place'  => 'head',
		'link'   => 'https://mymetrix-support.comscore.com/hc/en-us/article_attachments/31260194916891',
	),
	'posthog' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Project token', 'liberonda-privacy' ),
				'help'    => __( 'In PostHog open Settings, then Project. The token starts with “phc_”.', 'liberonda-privacy' ),
				'example' => 'phc_AbCdEf0123456789AbCdEf0123456789',
				'pattern' => 'phc_[A-Za-z0-9]{20,80}',
				'find'    => '\b(phc_[A-Za-z0-9]{20,80})',
			),
			'region' => array(
				'label'   => __( 'Data region', 'liberonda-privacy' ),
				'help'    => __( 'Choose European Union if you sign in at eu.posthog.com.', 'liberonda-privacy' ),
				'find'    => array( 'eu' => '\beu(?:\.i|-assets\.i)?\.posthog' ),
				'options' => array( 'us' => __( 'United States', 'liberonda-privacy' ), 'eu' => __( 'European Union', 'liberonda-privacy' ) ),
				'default' => 'us',
			),
		),
		'code'   => <<<'CODE'
			<script>
			!function(t,e){var o,n,p,r;e.__SV||(window.posthog=e,e._i=[],e.init=function(i,s,a){function g(t,e){var o=e.split(".");2==o.length&&(t=t[o[0]],e=o[1]),t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}}(p=t.createElement("script")).type="text/javascript",p.crossOrigin="anonymous",p.async=!0,p.src=s.api_host.replace(".i.posthog.com","-assets.i.posthog.com")+"/static/array.js",(r=t.getElementsByTagName("script")[0]).parentNode.insertBefore(p,r);var u=e;for(void 0!==a?u=e[a]=[]:a="posthog",u.people=u.people||[],Object.defineProperty(u,"toString",{configurable:!0,enumerable:!0,writable:!0,value:function(t){var e="posthog";return"posthog"!==a&&(e+="."+a),t||(e+=" (stub)"),e}}),Object.defineProperty(u.people,"toString",{configurable:!0,enumerable:!0,writable:!0,value:function(){return u.toString(1)+".people (stub)"}}),o="init capture register register_once register_for_session unregister unregister_for_session getFeatureFlag getFeatureFlagResult isFeatureEnabled reloadFeatureFlags updateEarlyAccessFeatureEnrollment getEarlyAccessFeatures on onFeatureFlags onSessionId getSurveys getActiveMatchingSurveys renderSurvey canRenderSurvey getNextSurveyStep identify setPersonProperties group resetGroups setPersonPropertiesForFlags resetPersonPropertiesForFlags setGroupPropertiesForFlags resetGroupPropertiesForFlags reset get_distinct_id getGroups get_session_id get_session_replay_url alias set_config startSessionRecording stopSessionRecording sessionRecordingStarted captureException loadToolbar get_property getSessionProperty createPersonProfile opt_in_capturing opt_out_capturing has_opted_in_capturing has_opted_out_capturing clear_opt_in_out_capturing debug".split(" "),n=0;n<o.length;n++)g(u,o[n]);e._i.push([i,s,a])},e.__SV=1)}(document,window.posthog||[]);    posthog.init('{id}', {        api_host: 'https://{region}.i.posthog.com',        defaults: '2026-08-30',    })
			</script>
			CODE,
		'place'  => 'head',
		'link'   => 'https://posthog.com/docs/libraries/js',
	),
	'heap' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'App ID', 'liberonda-privacy' ),
				'help'    => __( 'In Heap open Account, then Manage and Projects. The number is next to the environment.', 'liberonda-privacy' ),
				'example' => '1234567890',
				'pattern' => '\d{4,16}',
				'find'    => 'heap\.load\(\s*["\']?(\d{4,16})',
			),
		),
		'code'   => <<<'CODE'
			<script>
			window.heapReadyCb=window.heapReadyCb||[],window.heap=window.heap||[],heap.load=function(e,t){window.heap.envId=e,window.heap.clientConfig=t=t||{},window.heap.clientConfig.shouldFetchServerConfig=!1;var a=document.createElement("script");a.type="text/javascript",a.async=!0,a.src="https://cdn.us.heap-api.com/config/"+e+"/heap_config.js";var r=document.getElementsByTagName("script")[0];r.parentNode.insertBefore(a,r);var n=["init","startTracking","stopTracking","track","resetIdentity","identify","identifyHashed","getSessionId","getUserId","getIdentity","addUserProperties","addEventProperties","removeEventProperty","clearEventProperties","addAccountProperties","addAdapter","addTransformer","addTransformerFn","onReady","addPageviewProperties","removePageviewProperty","clearPageviewProperties","trackPageview"],i=function(e){return function(){var t=Array.prototype.slice.call(arguments,0);window.heapReadyCb.push({name:e,fn:function(){heap[e]&&heap[e].apply(heap,t)}})}};for(var p=0;p<n.length;p++)heap[n[p]]=i(n[p])};
			  heap.load("{id}");
			</script>
			CODE,
		'place'  => 'head',
		'link'   => 'https://developers.heap.io/docs/web',
	),
	'umami' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Website ID', 'liberonda-privacy' ),
				'help'    => __( 'In Umami open Settings, then Websites, and choose Edit.', 'liberonda-privacy' ),
				'example' => '01234567-89ab-cdef-0123-456789abcdef',
				'pattern' => '[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}',
				'find'    => 'data-website-id=["\']([a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12})',
				'case'    => 'lower',
			),
			'script' => array(
				'label'   => __( 'Address of the script', 'liberonda-privacy' ),
				'help'    => __( 'Change it only if Umami runs on your own server. Write it without https://.', 'liberonda-privacy' ),
				'example' => 'stats.example.com/script.js',
				'pattern' => '(?:[a-z0-9-]+\.)+[a-z0-9-]+(?::\d{1,5})?/[A-Za-z0-9._\~/-]+',
				'case'    => 'host',
				'find'    => 'src=["\']https?://([^"\'\s?]+)["\']',
				'default' => 'cloud.umami.is/script.js',
			),
		),
		'code'   => '<script defer src="https://{script}" data-website-id="{id}"></script>',
		'place'  => 'head',
		'link'   => 'https://docs.umami.is/docs/collect-data',
	),
	'simple-analytics' => array(
		'group'  => 'analytics',
		'fields' => array(
			'host' => array(
				'label'    => __( 'Domain', 'liberonda-privacy' ),
				'help'     => __( 'Only if the site is registered in Simple Analytics under another domain. Otherwise leave it empty.', 'liberonda-privacy' ),
				'example'  => 'example.com',
				'pattern'  => '(?:[a-z0-9-]+\.)+[a-z0-9-]+',
				'find'     => 'data-hostname=["\']([^"\'\s]+)["\']',
				'case'     => 'lower',
				'optional' => true,
			),
		),
		'code'   => static function ( $v ) {
			$host = empty( $v['host'] ) ? '' : ' data-hostname="' . $v['host'] . '"';
			return '<script async' . $host . ' src="https://scripts.simpleanalyticscdn.com/latest.js"></script>';
		},
		'place'  => 'footer',
		'link'   => 'https://docs.simpleanalytics.com/script',
		'note'   => __( 'No ID is needed: Simple Analytics recognises the site by its domain. Add the domain in your account first.', 'liberonda-privacy' ),
	),
	'adobe-analytics' => array(
		'group'  => 'analytics',
		'fields' => array(
			'script' => array(
				'label'   => __( 'Address of the script', 'liberonda-privacy' ),
				'help'    => __( 'In Adobe Experience Platform open Tags, choose the property, then Environments and Production. Write the address without https://.', 'liberonda-privacy' ),
				'example' => 'assets.adobedtm.com/0123456789ab/0123456789ab/launch-0123456789ab.min.js',
				'pattern' => '(?:[a-z0-9-]+\.)+[a-z0-9-]+/[A-Za-z0-9._/-]+\.js',
				'case'    => 'host',
				'find'    => 'src=["\'](?:https?:)?//([^"\'\s?]+\.js)',
			),
		),
		'code'   => '<script src="https://{script}" async></script>',
		'place'  => 'head',
		'link'   => 'https://experienceleague.adobe.com/en/docs/experience-platform/tags/publish/environments/environments',
		'note'   => __( 'Everything in this Adobe property starts with this consent. Keep advertising tools out of it.', 'liberonda-privacy' ),
	),
	'marfeel' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Account ID', 'liberonda-privacy' ),
				'help'    => __( 'Marfeel gives you this number. It is at the end of your code.', 'liberonda-privacy' ),
				'example' => '1234',
				'pattern' => '\d{1,10}',
				'find'    => '\(\s*window\s*,\s*(\d{1,10})\s*,',
			),
		),
		'code'   => <<<'CODE'
			<script>
			!function(){"use strict";function e(e){var t=!(arguments.length>1&&void 0!==arguments[1])||arguments[1],c=document.createElement("script");c.src=e,t?c.type="module":(c.async=!0,c.type="text/javascript",c.setAttribute("nomodule",""));var n=document.getElementsByTagName("script")[0];n.parentNode.insertBefore(c,n)}!function(t,c){!function(t,c,n){var a,o,r;n.accountId=c,null!==(a=t.marfeel)&&void 0!==a||(t.marfeel={}),null!==(o=(r=t.marfeel).cmd)&&void 0!==o||(r.cmd=[]),t.marfeel.config=n;var i="https://sdk.mrf.io/statics";e("".concat(i,"/marfeel-sdk.js?id=").concat(c),!0),e("".concat(i,"/marfeel-sdk.es5.js?id=").concat(c),!1)}(t,c,arguments.length>2&&void 0!==arguments[2]?arguments[2]:{})}(window,{id},{})}();
			</script>
			CODE,
		'place'  => 'head',
		'link'   => 'https://www.marfeel.com/docs/analytics/sdk-integrations/adding-the-marfeel-javascript-sdk-to-your-site',
	),
	'piano-analytics' => array(
		'group'  => 'analytics',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Site ID', 'liberonda-privacy' ),
				'help'    => __( 'In Piano Analytics open the settings of the site. The ID is a number.', 'liberonda-privacy' ),
				'example' => '123456789',
				'pattern' => '\d{3,12}',
				'find'    => '\bsite["\']?\s*[:,]\s*["\']?(\d{3,12})',
			),
			'domain' => array(
				'label'   => __( 'Collection domain', 'liberonda-privacy' ),
				'help'    => __( 'The address that Piano gave you to collect data, without https://.', 'liberonda-privacy' ),
				'example' => 'abcdefg.pa-cd.com',
				'pattern' => '(?:[a-z0-9-]+\.)+[a-z0-9-]+',
				'find'    => 'collectDomain["\']?\s*[:,]\s*["\']https?://([a-z0-9.-]+)',
				'case'    => 'lower',
			),
		),
		'code'   => <<<'CODE'
			<script>
			(function (_config) {  var script = document.createElement("script");  script.src = "https://tag.aticdn.net/piano-analytics.js";  script.async = true;  script.dataset.config = JSON.stringify(_config);  document.head.appendChild(script);})({  site: {id},  collectDomain: "https://{domain}",  consentDefaultMode: "opt-in",});
			</script>
			CODE,
		'place'  => 'head',
		'link'   => 'https://developers.piano.io/analytics/data-collection/sdks/javascript/',
	),
);
