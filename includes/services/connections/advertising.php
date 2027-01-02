<?php
/**
 * Connections: advertising.
 *
 * Each entry holds the data the owner types and the provider's code for the
 * page view. The plugin prints it and holds it back until the visitor allows it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable PluginCheck.CodeAnalysis.Offloading.OffloadedContent, WordPress.WP.EnqueuedResources -- code of the providers, printed only for the services the owner connects.
return array(
	'google-ads' => array(
		'group'  => 'ads',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Google tag ID', 'liberonda-privacy' ),
				'help'    => __( 'In Google Ads open the settings of your Google tag and copy the ID that starts with AW.', 'liberonda-privacy' ),
				'example' => 'AW-123456789',
				'pattern' => 'AW-\d{6,15}',
				'find'    => '\b(AW-\d{6,15})\b',
				'case'    => 'upper',
			),
		),
		'code'   => '<script async src="https://www.googletagmanager.com/gtag/js?id={id}"></script><script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag(\'js\',new Date());gtag(\'config\',\'{id}\');</script>',
		'place'  => 'head',
		'link'   => 'https://support.google.com/google-ads/answer/7548399',
	),

	'google-adsense' => array(
		'group'  => 'ads',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Publisher ID', 'liberonda-privacy' ),
				'help'    => __( 'In AdSense open Account, then Settings, then Account information. Write "ca-" before the publisher ID.', 'liberonda-privacy' ),
				'example' => 'ca-pub-1234567890123456',
				'pattern' => 'ca-pub-\d{10,20}',
				'find'    => '\b(ca-pub-\d{10,20})\b',
				'case'    => 'lower',
			),
		),
		'code'   => '<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client={id}" crossorigin="anonymous"></script>',
		'place'  => 'head',
		'link'   => 'https://support.google.com/adsense/answer/105516',
		'note'   => __( 'With this banner Google does not show personalised ads in the European Economic Area, the United Kingdom and Switzerland, because it is not certified by Google: visitors may see non-personalised or limited ads.', 'liberonda-privacy' ),
	),

	'google-ad-manager' => array(
		'group'  => 'ads',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Network code', 'liberonda-privacy' ),
				'help'    => __( 'In Google Ad Manager open Admin, then Global settings, then Network settings.', 'liberonda-privacy' ),
				'example' => '1234567',
				'pattern' => '\d{3,20}(?:,\d{3,20})?',
				'find'    => '["\']/(\d{3,20}(?:,\d{3,20})?)/',
			),
		),
		'code'   => '<script async src="https://securepubads.g.doubleclick.net/tag/js/gpt.js" crossorigin="anonymous"></script><script>window.googletag = window.googletag || {cmd: []};googletag.cmd.push(() => { googletag.enableServices(); });</script>',
		'place'  => 'head',
		'link'   => 'https://support.google.com/admanager/answer/7674889',
		'note'   => __( 'With this banner Google does not show personalised ads in the European Economic Area, the United Kingdom and Switzerland, because it is not certified by Google: visitors may see non-personalised or limited ads.', 'liberonda-privacy' ),
	),

	'meta-pixel' => array(
		'group'  => 'ads',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Pixel ID', 'liberonda-privacy' ),
				'help'    => __( 'In Meta Events Manager open Data sources and choose your pixel. The ID is a long number.', 'liberonda-privacy' ),
				'example' => '123456789012345',
				'pattern' => '\d{10,20}',
				'find'    => 'fbq\(\s*["\']init["\']\s*,\s*["\']?(\d{10,20})\b',
			),
		),
		'code'   => '<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version=\'2.0\';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window, document,\'script\',\'https://connect.facebook.net/en_US/fbevents.js\');fbq(\'init\', \'{id}\');fbq(\'track\', \'PageView\');</script>',
		'place'  => 'head',
		'link'   => 'https://developers.facebook.com/documentation/meta-pixel/get-started',
	),

	'microsoft-ads' => array(
		'group'  => 'ads',
		'fields' => array(
			'id' => array(
				'label'   => __( 'UET tag ID', 'liberonda-privacy' ),
				'help'    => __( 'In Microsoft Advertising open the list of your UET tags. The ID is a number.', 'liberonda-privacy' ),
				'example' => '12345678',
				'pattern' => '\d{5,12}',
				'find'    => '\bti\s*:\s*["\']?(\d{5,12})\b',
			),
		),
		'code'   => '<script>window.uetq=window.uetq||[];window.uetq.push(\'consent\',\'default\',{\'ad_storage\':\'granted\'});</script><script>(function(w,d,t,r,u){var f,n,i;w[u]=w[u]||[],f=function(){var o={ti:"{id}", enableAutoSpaTracking: true};o.q=w[u],w[u]=new UET(o),w[u].push("pageLoad")},n=d.createElement(t),n.src=r,n.async=1,n.onload=n.onreadystatechange=function(){var s=this.readyState;s&&s!=="loaded"&&s!=="complete"||(f(),n.onload=n.onreadystatechange=null)},i=d.getElementsByTagName(t)[0],i.parentNode.insertBefore(n,i)})(window,document,"script","//bat.bing.com/bat.js","uetq");</script>',
		'place'  => 'head',
		'link'   => 'https://help.ads.microsoft.com/#apex/ads/en/56682/2',
	),

	'linkedin-insight' => array(
		'group'  => 'ads',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Partner ID', 'liberonda-privacy' ),
				'help'    => __( 'In LinkedIn Campaign Manager open the Insight Tag and choose to install it with a tag manager. The partner ID appears there.', 'liberonda-privacy' ),
				'example' => '1234567',
				'pattern' => '\d{3,12}',
				'find'    => '_linkedin_partner_id\s*=\s*["\']?(\d{3,12})\b',
			),
		),
		'code'   => '<script>_linkedin_partner_id = "{id}";window._linkedin_data_partner_ids = window._linkedin_data_partner_ids || [];window._linkedin_data_partner_ids.push(_linkedin_partner_id);</script><script>(function(l){if (!l){window.lintrk = function(a,b){window.lintrk.q.push([a,b])};window.lintrk.q=[]}var s = document.getElementsByTagName("script")[0];var b = document.createElement("script");b.type = "text/javascript";b.async = true;b.src = "https://snap.licdn.com/li.lms-analytics/insight.min.js";s.parentNode.insertBefore(b, s);})(window.lintrk);</script>',
		'place'  => 'footer',
		'link'   => 'https://www.linkedin.com/help/lms/answer/a415868',
	),

	'tiktok-pixel' => array(
		'group'  => 'ads',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Pixel ID', 'liberonda-privacy' ),
				'help'    => __( 'In TikTok Ads Manager open Events Manager and choose your pixel. The ID is a mix of letters and numbers.', 'liberonda-privacy' ),
				'example' => 'C1AB2CD3EF4GH5IJ6KL7',
				'pattern' => '[A-Z0-9]{15,30}',
				'find'    => 'ttq\.load\(\s*["\']([A-Z0-9]{15,30})["\']',
				'case'    => 'upper',
			),
		),
		'code'   => '<script>!function (w, d, t) {w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=["page","track","identify","instances","debug","on","off","once","ready","alias","group","enableCookie","disableCookie","holdConsent","revokeConsent","grantConsent"],ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);ttq.instance=function(t){for(var e=ttq._i[t]||[],n=0;n<ttq.methods.length;n++)ttq.setAndDefer(e,ttq.methods[n]);return e},ttq.load=function(e,n){var i="https://analytics.tiktok.com/i18n/pixel/events.js";ttq._i=ttq._i||{},ttq._i[e]=[],ttq._i[e]._u=i,ttq._t=ttq._t||{},ttq._t[e]=+new Date,ttq._o=ttq._o||{},ttq._o[e]=n||{};var o=document.createElement("script");o.type="text/javascript",o.async=!0,o.src=i+"?sdkid="+e+"&lib="+t;var a=document.getElementsByTagName("script")[0];a.parentNode.insertBefore(o,a)};ttq.load(\'{id}\');ttq.page();}(window, document, \'ttq\');</script>',
		'place'  => 'head',
		'link'   => 'https://ads.tiktok.com/help/article/get-started-pixel',
	),

	'pinterest-tag' => array(
		'group'  => 'ads',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Tag ID', 'liberonda-privacy' ),
				'help'    => __( 'In Pinterest Ads open Conversions and choose your tag. The ID is a long number.', 'liberonda-privacy' ),
				'example' => '2612345678901',
				'pattern' => '\d{10,20}',
				'find'    => 'pintrk\(\s*["\']load["\']\s*,\s*["\']?(\d{10,20})\b',
			),
		),
		'code'   => '<script>!function(e){if(!window.pintrk){window.pintrk=function(){window.pintrk.queue.push(Array.prototype.slice.call(arguments))};var n=window.pintrk;n.queue=[],n.version="3.0";var t=document.createElement("script");t.async=!0,t.src=e;var r=document.getElementsByTagName("script")[0];r.parentNode.insertBefore(t,r)}}("https://s.pinimg.com/ct/core.js");pintrk(\'load\', \'{id}\');pintrk(\'page\');</script>',
		'place'  => 'head',
		'link'   => 'https://developers.pinterest.com/docs/track-conversions/pinterest-tag/',
	),

	'x-ads' => array(
		'group'  => 'ads',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Pixel ID', 'liberonda-privacy' ),
				'help'    => __( 'In X Ads open Events manager. The ID is a short mix of letters and numbers.', 'liberonda-privacy' ),
				'example' => 'o1a2b',
				'pattern' => '[a-z0-9]{4,10}',
				'find'    => 'twq\(\s*["\'](?:config|init)["\']\s*,\s*["\']([a-z0-9]{4,10})["\']',
				'case'    => 'lower',
			),
		),
		'code'   => '<script>!function(e,t,n,s,u,a){e.twq||(s=e.twq=function(){s.exe?s.exe.apply(s,arguments):s.queue.push(arguments);},s.version=\'1.1\',s.queue=[],u=t.createElement(n),u.async=!0,u.src=\'https://static.ads-twitter.com/uwt.js\',a=t.getElementsByTagName(n)[0],a.parentNode.insertBefore(u,a))}(window,document,\'script\');twq(\'config\',\'{id}\');</script>',
		'place'  => 'head',
		'link'   => 'https://business.x.com/en/help/campaign-measurement-and-analytics/conversion-tracking-for-websites',
	),

	'snap-pixel' => array(
		'group'  => 'ads',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Pixel ID', 'liberonda-privacy' ),
				'help'    => __( 'In Snapchat Ads Manager open Events Manager and choose your pixel.', 'liberonda-privacy' ),
				'example' => '1a2b3c4d-5e6f-7a8b-9c0d-1e2f3a4b5c6d',
				'pattern' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}',
				'find'    => 'snaptr\(\s*["\']init["\']\s*,\s*["\']([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})["\']',
				'case'    => 'lower',
			),
		),
		'code'   => '<script>(function(e,t,n){if(e.snaptr)return;var a=e.snaptr=function(){a.handleRequest?a.handleRequest.apply(a,arguments):a.queue.push(arguments)};a.queue=[];var s=\'script\';r=t.createElement(s);r.async=!0;r.src=n;var u=t.getElementsByTagName(s)[0];u.parentNode.insertBefore(r,u);})(window,document,\'https://sc-static.net/scevent.min.js\');snaptr(\'init\', \'{id}\');snaptr(\'track\', \'PAGE_VIEW\');</script>',
		'place'  => 'head',
		'link'   => 'https://businesshelp.snapchat.com/s/article/pixel-direct-implementation',
	),

	'reddit-pixel' => array(
		'group'  => 'ads',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Pixel ID', 'liberonda-privacy' ),
				'help'    => __( 'In Reddit Ads open Events Manager. The ID starts with a2, t2 or p2.', 'liberonda-privacy' ),
				'example' => 'a2_ab12cd34ef56',
				'pattern' => '[atp]2_[a-z0-9]{4,24}',
				'find'    => '\b([atp]2_[a-z0-9]{4,24})\b',
				'case'    => 'lower',
			),
		),
		'code'   => '<script>!function(w,d){if(!w.rdt){var p=w.rdt=function(){p.sendEvent?p.sendEvent.apply(p,arguments):p.callQueue.push(arguments)};p.callQueue=[];var t=d.createElement("script");t.src="https://www.redditstatic.com/ads/pixel.js?pixel_id={id}",t.async=!0;var s=d.getElementsByTagName("script")[0];s.parentNode.insertBefore(t,s)}}(window,document);rdt(\'init\',\'{id}\');rdt(\'track\', \'PageVisit\');</script>',
		'place'  => 'head',
		'link'   => 'https://business.reddithelp.com/s/article/Install-the-Reddit-Pixel-on-your-website',
		'note'   => __( 'Reddit also collects e-mail addresses typed on your site unless you switch off automatic advanced matching in Events Manager.', 'liberonda-privacy' ),
	),

	'quora-pixel' => array(
		'group'  => 'ads',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Pixel ID', 'liberonda-privacy' ),
				'help'    => __( 'In Quora Ads Manager open the page of the Quora Pixel. The ID is a long mix of letters and numbers.', 'liberonda-privacy' ),
				'example' => '1a2b3c4d5e6f7a8b9c0d1e2f3a4b5c6d',
				'pattern' => '[0-9a-f]{32}',
				'find'    => 'qp\(\s*["\']init["\']\s*,\s*["\']([0-9a-f]{32})["\']',
				'case'    => 'lower',
			),
		),
		'code'   => '<script>!function(q,e,v,n,t,s){if(q.qp) return; n=q.qp=function(){n.qp?n.qp.apply(n,arguments):n.queue.push(arguments);}; n.queue=[];t=document.createElement(e);t.async=!0;t.src=v; s=document.getElementsByTagName(e)[0]; s.parentNode.insertBefore(t,s);}(window, \'script\', \'https://a.quora.com/qevents.js\');qp(\'init\', \'{id}\');qp(\'track\', \'ViewContent\');</script>',
		'place'  => 'head',
		'link'   => 'https://quoraadsupport.zendesk.com/hc/en-us/articles/115010303387',
	),

	'criteo' => array(
		'group'  => 'ads',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Partner ID', 'liberonda-privacy' ),
				'help'    => __( 'In Criteo Commerce Growth open the setup of the OneTag. The number is in the address of the page, after "partnerId=".', 'liberonda-privacy' ),
				'example' => '101269',
				'pattern' => '\d{2,10}',
				'find'    => '(?:ld\.js\?a=|partnerId=|account["\']?\s*:\s*\[?\s*["\']?)(\d{2,10})\b',
			),
		),
		'code'   => '<script src="//dynamic.criteo.com/js/ld/ld.js?a={id}" async></script><script>window.criteo_q = window.criteo_q || [];var deviceType = /iPad/.test(navigator.userAgent) ? "t" : /Mobile|iP(hone|od)|Android|BlackBerry|IEMobile|Silk/.test(navigator.userAgent) ? "m" : "d";window.criteo_q.push({ event: "setAccount", account: {id} },{ event: "setSiteType", type: deviceType },{ event: "viewPage" });</script>',
		'place'  => 'head',
		'link'   => 'https://help.criteo.com/kb/guide/en/all-criteo-onetag-events-and-parameters-vZbzbEeY86/Steps/775825',
		'note'   => __( 'Criteo needs more code on product, cart and order pages to show ads for your products.', 'liberonda-privacy' ),
	),

	'taboola' => array(
		'group'  => 'ads',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Account ID', 'liberonda-privacy' ),
				'help'    => __( 'In Taboola open Tracking and look at the code of the pixel. The ID is a number.', 'liberonda-privacy' ),
				'example' => '1234567',
				'pattern' => '\d{4,12}',
				'find'    => '(?:/unip/|\bid["\']?\s*:\s*["\']?)(\d{4,12})\b',
			),
		),
		'code'   => '<script>window._tfa = window._tfa || [];window._tfa.push({notify: \'event\', name: \'page_view\', id: {id}});!function (t, f, a, x) {if (!document.getElementById(x)) {t.async = 1;t.src = a;t.id=x;f.parentNode.insertBefore(t, f);}}(document.createElement(\'script\'),document.getElementsByTagName(\'script\')[0],\'//cdn.taboola.com/libtrc/unip/{id}/tfa.js\',\'tb_tfa_script\');</script>',
		'place'  => 'head',
		'link'   => 'https://developers.taboola.com/pixel/docs/add-the-base-pixel-manually',
	),

	'outbrain' => array(
		'group'  => 'ads',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Marketer ID', 'liberonda-privacy' ),
				'help'    => __( 'In the Outbrain dashboard open the code of the pixel and copy the value after "OB_ADV_ID".', 'liberonda-privacy' ),
				'example' => '00a1b2c3d4e5f60718293a4b5c6d7e8f90',
				'pattern' => '[0-9a-f]{20,40}',
				'find'    => 'OB_ADV_ID\s*=\s*\[?\s*["\']([0-9a-f]{20,40})["\']',
				'case'    => 'lower',
			),
		),
		'code'   => '<script>!function(_window, _document) {var OB_ADV_ID = \'{id}\';if (_window.obApi) {var toArray = function(object) {return Object.prototype.toString.call(object) === \'[object Array]\' ? object : [object];};_window.obApi.marketerId = toArray(_window.obApi.marketerId).concat(toArray(OB_ADV_ID));return;}var api = _window.obApi = function() {api.dispatch ? api.dispatch.apply(api, arguments) : api.queue.push(arguments);};api.version = \'1.1\';api.loaded = true;api.marketerId = OB_ADV_ID;api.queue = [];var tag = _document.createElement(\'script\');tag.async = true;tag.src = \'//amplify.outbrain.com/cp/obtp.js\';tag.type = \'text/javascript\';var script = _document.getElementsByTagName(\'script\')[0];script.parentNode.insertBefore(tag, script);}(window, document);obApi(\'track\', \'PAGE_VIEW\');</script>',
		'place'  => 'head',
		'link'   => 'https://www.outbrain.com/help/advertisers/install-outbrain-pixel/',
		'note'   => __( 'In Europe Outbrain counts results only when a Google tag is on the same page and Google consent mode is on in this plugin.', 'liberonda-privacy' ),
	),

	'amazon-ads' => array(
		'group'  => 'ads',
		'fields' => array(
			'id'      => array(
				'label'   => __( 'Tag ID', 'liberonda-privacy' ),
				'help'    => __( 'In Amazon Ads open your Amazon Ad Tag and copy the value after "addTag".', 'liberonda-privacy' ),
				'example' => '1a2b3c4d-5e6f-7a8b-9c0d-1e2f3a4b5c6d',
				'pattern' => '[A-Za-z0-9-]{8,64}',
				'find'    => 'addTag["\']\s*,\s*["\']([A-Za-z0-9-]{8,64})["\']',
			),
			'region'  => array(
				'label'   => __( 'Region of the account', 'liberonda-privacy' ),
				'help'    => __( 'North America is also for South America, Japan and Australia.', 'liberonda-privacy' ),
				'default' => 'EU',
				'find'    => array( 'NA' => 'setRegion["\']\s*,\s*["\']NA' ),
				'options' => array( 'EU' => __( 'Europe', 'liberonda-privacy' ), 'NA' => __( 'North America', 'liberonda-privacy' ) ),
			),
			'country' => array(
				'label'   => __( 'Country of most visitors', 'liberonda-privacy' ),
				'help'    => __( 'Amazon asks for it together with the consent. Write the two letters of the country.', 'liberonda-privacy' ),
				'example' => 'IT',
				'pattern' => '[A-Z]{2}',
				'find'    => 'countryCode["\']?\s*:\s*["\']([A-Z]{2})["\']',
				'case'    => 'upper',
			),
		),
		'code'   => '<script src="https://c.amazon-adsystem.com/aat/amzn-consent.js"></script><script>if(window.amznConsent){amznConsent({countryCode:"{country}",enableAdStorage:true,enableUserData:true});}</script><script>!function(w,d,s,t,a){if(w.amzn)return;w.amzn=a=function(){w.amzn.q.push([arguments,(new Date).getTime()])};a.q=[];a.version="0.0";s=d.createElement("script");s.src="https://c.amazon-adsystem.com/aat/amzn.js";s.id="amzn-pixel";s.async=true;t=d.getElementsByTagName("script")[0];t.parentNode.insertBefore(s,t)}(window,document);amzn("setRegion","{region}");amzn("addTag","{id}");amzn("trackEvent","PageView");</script>',
		'place'  => 'head',
		'link'   => 'https://advertising.amazon.com/resources/ad-policy/consent-signal-requirements',
	),

	'adroll' => array(
		'group'  => 'ads',
		'fields' => array(
			'id'    => array(
				'label'   => __( 'Advertiser ID', 'liberonda-privacy' ),
				'help'    => __( 'In AdRoll open the code of the pixel and copy the value after "adroll_adv_id".', 'liberonda-privacy' ),
				'example' => 'AB12CD34EF56GH78IJ90KL',
				'pattern' => '[A-Z0-9]{22}',
				'find'    => 'adroll_adv_id\s*=\s*["\']([A-Z0-9]{22})["\']',
				'case'    => 'upper',
			),
			'pixel' => array(
				'label'   => __( 'Pixel ID', 'liberonda-privacy' ),
				'help'    => __( 'In AdRoll open the code of the pixel and copy the value after "adroll_pix_id".', 'liberonda-privacy' ),
				'example' => 'MN12OP34QR56ST78UV90WX',
				'pattern' => '[A-Z0-9]{22}',
				'find'    => 'adroll_pix_id\s*=\s*["\']([A-Z0-9]{22})["\']',
				'case'    => 'upper',
			),
		),
		'code'   => '<script>adroll_adv_id = "{id}";adroll_pix_id = "{pixel}";adroll_version = "2.0";(function(w, d, e, o, a) {w.__adroll_loaded = true;w.adroll = w.adroll || [];w.adroll.f = [ \'setProperties\', \'identify\', \'track\', \'identify_email\', \'get_cookie\' ];var roundtripUrl = "https://s.adroll.com/j/" + adroll_adv_id + "/roundtrip.js";for (a = 0; a < w.adroll.f.length; a++) {w.adroll[w.adroll.f[a]] = w.adroll[w.adroll.f[a]] || (function(n) {return function() {w.adroll.push([ n, arguments ])}})(w.adroll.f[a])}e = d.createElement(\'script\');o = d.getElementsByTagName(\'script\')[0];e.async = 1;e.src = roundtripUrl;o.parentNode.insertBefore(e, o);})(window, document);adroll.track("pageView");</script>',
		'place'  => 'head',
		'link'   => 'https://help.adroll.com/hc/en-us/articles/211846018',
		'note'   => __( 'Switch off the cookie banner of AdRoll in its settings, or visitors in Europe may see two banners.', 'liberonda-privacy' ),
	),

	'awin' => array(
		'group'  => 'ads',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Advertiser ID', 'liberonda-privacy' ),
				'help'    => __( 'It is the number of your advertiser account in Awin.', 'liberonda-privacy' ),
				'example' => '12345',
				'pattern' => '\d{2,10}',
				'find'    => 'dwin1\.com/(\d{2,10})\.js',
			),
		),
		'code'   => '<script>var AWIN = AWIN || {};AWIN.Tracking = AWIN.Tracking || {};AWIN.Tracking.AdvertiserConsent = true;</script><script defer="defer" src="https://www.dwin1.com/{id}.js" type="text/javascript"></script>',
		'place'  => 'footer',
		'link'   => 'https://help.awin.com/developers/docs/advertiser-mastertag',
		'note'   => __( 'Sales are counted only with the conversion code of Awin on the order confirmation page.', 'liberonda-privacy' ),
	),

	'tradedoubler' => array(
		'group'  => 'ads',
		'fields' => array(
			'organization' => array(
				'label'   => __( 'Organization ID', 'liberonda-privacy' ),
				'help'    => __( 'Tradedoubler gives you this number with the tracking code.', 'liberonda-privacy' ),
				'example' => '1234567',
				'pattern' => '\d{3,12}',
				'find'    => 'organization["\']?\s*:\s*["\']?(\d{3,12})\b',
			),
			'id'           => array(
				'label'   => __( 'Program ID', 'liberonda-privacy' ),
				'help'    => __( 'Tradedoubler gives you this number with the tracking code.', 'liberonda-privacy' ),
				'example' => '123456',
				'pattern' => '\d{3,12}',
				'find'    => 'programId["\']?\s*:\s*["\']?(\d{3,12})\b',
			),
		),
		'code'   => '<script>!function(e,n,t){function r(e){try{return function(e){for(var n="",t=new Uint8Array(e),r=0;r<t.length;r+=1)n+=String.fromCharCode(t[r]);return btoa(n).replace(/\\+/g,"-").replace(/\\//g,"_").replace(/=+$/,"")}((new TextEncoder).encode(e).buffer)+".b"}catch(n){return e}}var o="tdclid_sn",a=function(e){var n=new RegExp("[\\\\?&]"+e+"=([^&#]*)").exec(location.search);return null===n?"":decodeURIComponent(n[1].replace(/\\+/g," "))}(o);a&&function(e,r){var o=n.location.host,a=o.substring(o.indexOf("."));(a.match(/\\./g).length<2||".co"===a.substring(0,a.indexOf(".",1)))&&(a="."+o);var c=new Date;c.setTime(c.getTime()+31536e6),t.cookie=e+"="+r+";expires="+c.toUTCString()+";domain="+a+";path=/;sameSite=none;Secure=true"}(o,a);var c,i,s="?org="+encodeURIComponent(e.organization)+"&prog="+encodeURIComponent(e.programId);n.tdfallback=function(e){var n,o=t.getElementsByTagName("script")[0],a=r("trsdk"+s),c=e.replace(/\\/trsdk(?:\\?.*)?$/i,"");(n=t.createElement("script")).src=c+"/"+a,o.parentNode.insertBefore(n,o)},i="tdconv",(c=n).TDConversionObject=i,c[i]=c[i]||function(){(c[i].q=c[i].q||[]).push(arguments)},c[i].l=1*new Date;var d,g,p,m=r("trsdk"+s);d="https://sdk.tradedoubler.com/"+m,g=t.getElementsByTagName("script")[0],(p=t.createElement("script")).async=!0,p.src=d,g.parentNode.insertBefore(p,g),n.tdconv("init",e)}({organization: \'{organization}\', programId: \'{id}\', program: false, element: \'iframe\'}, window, document);</script><script>tdconv(\'tracking-consent\', true);</script>',
		'place'  => 'footer',
		'link'   => 'https://dev.tradedoubler.com/tracking/advertiser/',
		'note'   => __( 'Sales are counted only with the conversion code of Tradedoubler on the order confirmation page.', 'liberonda-privacy' ),
	),

	'teads' => array(
		'group'  => 'ads',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Pixel ID', 'liberonda-privacy' ),
				'help'    => __( 'In Teads Ads Manager open the code of your pixel and copy the number after "teads_buyer_pixel_id".', 'liberonda-privacy' ),
				'example' => '12345',
				'pattern' => '\d{2,10}',
				'find'    => 'teads_buyer_pixel_id\s*=\s*["\']?(\d{2,10})\b',
			),
		),
		'code'   => '<script async src="https://p.teads.tv/teads-fellow.js"></script><script>window.teads_e = window.teads_e || [];window.teads_buyer_pixel_id = {id};</script>',
		'place'  => 'head',
		'link'   => 'https://help.teads.com/en/articles/6064945-teads-pixel-is-evolving',
		'note'   => __( 'Teads asks for a banner that follows the IAB TCF standard, which this one does not: ask Teads whether they accept it.', 'liberonda-privacy' ),
	),

	'the-trade-desk' => array(
		'group'  => 'ads',
		'fields' => array(
			'advertiser' => array(
				'label'   => __( 'Advertiser ID', 'liberonda-privacy' ),
				'help'    => __( 'In The Trade Desk open the code of your universal pixel and copy the value after "advertiserId".', 'liberonda-privacy' ),
				'example' => 'ab1cd2e',
				'pattern' => '[a-z0-9]{5,12}',
				'find'    => 'advertiserId["\']?\s*:\s*["\']([a-z0-9]{5,12})["\']',
				'case'    => 'lower',
			),
			'id'         => array(
				'label'   => __( 'Universal pixel ID', 'liberonda-privacy' ),
				'help'    => __( 'In the same code, copy the value after "pixelIds".', 'liberonda-privacy' ),
				'example' => 'fg3hi4j',
				'pattern' => '[a-z0-9]{5,12}',
				'find'    => 'pixelIds["\']?\s*:\s*\[\s*["\']([a-z0-9]{5,12})["\']',
				'case'    => 'lower',
			),
		),
		'code'   => '<script async src="https://js.adsrvr.org/up_loader.3.0.0.js"></script><script>window.ttdConversionEventsLayer = window.ttdConversionEventsLayer || [];function ttdConversionEvents() {window.ttdConversionEventsLayer.push(arguments);}ttdConversionEvents("init", { advertiserId: "{advertiser}", pixelIds: ["{id}"] });ttdConversionEvents("event", { advertiserId: "{advertiser}", pixelIds: ["{id}"] });</script>',
		'place'  => 'footer',
		'link'   => 'https://open.thetradedesk.com/advertiser/docsApp/GuidesAdvertiser/data/doc/TrackingTagsUniversalPixel',
		'note'   => __( 'In Europe The Trade Desk may record visits without recognising the visitor, because this banner does not send an IAB TCF signal.', 'liberonda-privacy' ),
	),

	'spotify-ads' => array(
		'group'  => 'ads',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Pixel ID', 'liberonda-privacy' ),
				'help'    => __( 'In Spotify Ad Analytics open Manage, then Your Pixels.', 'liberonda-privacy' ),
				'example' => '1a2b3c4d5e6f7a8b9c0d1e2f3a4b5c6d',
				'pattern' => '[0-9a-f]{32}',
				'find'    => '\bkey["\']?\s*:\s*["\']([0-9a-f]{32})["\']',
				'case'    => 'lower',
			),
		),
		'code'   => '<script>(function(w, d){var id=\'spdt-capture\', n=\'script\';if (!d.getElementById(id)) {w.spdt = w.spdt || function() { (w.spdt.q = w.spdt.q || []).push(arguments); };var e = d.createElement(n); e.id = id; e.async=1;e.src = \'https://pixel.byspotify.com/ping.min.js\';var s = d.getElementsByTagName(n)[0];s.parentNode.insertBefore(e, s);}w.spdt(\'conf\', { key: \'{id}\' });w.spdt(\'view\');})(window, document);</script>',
		'place'  => 'footer',
		'link'   => 'https://adshelp.spotify.com/HelpCenter/s/article/Sample-Pixel-Implementation-Guide-US',
	),
);
