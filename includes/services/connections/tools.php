<?php
/**
 * Connections: chat, newsletter and other tools.
 *
 * Each entry holds the data the owner types and the provider's snippet.
 * The plugin prints the code and holds it back until the visitor allows it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable PluginCheck.CodeAnalysis.Offloading.OffloadedContent, WordPress.WP.EnqueuedResources -- snippets of the providers, printed only for the services the owner connects.
return array(

	/* ───────── Chat ───────── */

	'tawk' => array(
		'group'  => 'chat',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Property ID and widget ID', 'liberonda-privacy' ),
				'help'    => __( 'In tawk.to open Administration, then Chat widget. Copy the part of the direct chat link after "tawk.to/chat/".', 'liberonda-privacy' ),
				'example' => '5f1a2b3c4d5e6f7a8b9c0d1e/default',
				'pattern' => '[0-9a-f]{24}/[A-Za-z0-9]{5,20}',
				'find'    => 'tawk\.to/(?:chat/)?([0-9a-f]{24}/[A-Za-z0-9]{5,20})',
			),
		),
		'code'   => '<script>var Tawk_API=Tawk_API||{},Tawk_LoadStart=new Date();(function(){var s1=document.createElement("script"),s0=document.getElementsByTagName("script")[0];s1.async=true;s1.src="https://embed.tawk.to/{id}";s1.charset="UTF-8";s1.setAttribute("crossorigin","*");s0.parentNode.insertBefore(s1,s0);})();</script>',
		'place'  => 'footer',
		'link'   => 'https://help.tawk.to/article/where-can-i-find-the-property-and-widget-id',
	),

	'crisp' => array(
		'group'  => 'chat',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Website ID', 'liberonda-privacy' ),
				'help'    => __( 'In Crisp open Settings, then Workspace settings, then Setup & integrations.', 'liberonda-privacy' ),
				'example' => '1a2b3c4d-5e6f-7a8b-9c0d-1e2f3a4b5c6d',
				'pattern' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}',
				'find'    => 'CRISP_WEBSITE_ID\s*=\s*["\']([0-9a-f-]{36})["\']',
				'case'    => 'lower',
			),
		),
		'code'   => '<script>window.$crisp=[];window.CRISP_WEBSITE_ID="{id}";(function(){var d=document,s=d.createElement("script");s.src="https://client.crisp.chat/l.js";s.async=1;d.getElementsByTagName("head")[0].appendChild(s);})();</script>',
		'place'  => 'footer',
		'link'   => 'https://help.crisp.chat/en/article/how-to-troubleshoot-invalid-website-errors-in-the-chatbox-8j93zr/',
	),

	'intercom' => array(
		'group'  => 'chat',
		'fields' => array(
			'id'     => array(
				'label'   => __( 'Workspace ID', 'liberonda-privacy' ),
				'help'    => __( 'It is in the address of your Intercom workspace, after "/apps/".', 'liberonda-privacy' ),
				'example' => 'ab12cd34',
				'pattern' => '[a-z0-9]{6,12}',
				'find'    => '(?:app_id["\']?\s*:\s*["\']|APP_ID\s*=\s*["\']|widget\.intercom\.io/widget/|/apps/)([a-z0-9]{6,12})\b',
				'case'    => 'lower',
			),
			'region' => array(
				'label'   => __( 'Where your data is stored', 'liberonda-privacy' ),
				'help'    => __( 'The address of your workspace starts with "app.eu" for Europe and "app.au" for Australia.', 'liberonda-privacy' ),
				'find'    => array( 'eu' => 'api-iam\.eu\.', 'au' => 'api-iam\.au\.' ),
				'options' => array(
					'us' => __( 'United States', 'liberonda-privacy' ),
					'eu' => __( 'European Union', 'liberonda-privacy' ),
					'au' => __( 'Australia', 'liberonda-privacy' ),
				),
				'default' => 'us',
			),
		),
		'code'   => static function ( $v ) {
			$hosts = array(
				'us' => 'api-iam.intercom.io',
				'eu' => 'api-iam.eu.intercom.io',
				'au' => 'api-iam.au.intercom.io',
			);
			$region = isset( $v['region'], $hosts[ $v['region'] ] ) ? $v['region'] : 'us';
			return '<script>window.intercomSettings={api_base:"https://' . $hosts[ $region ] . '",app_id:"' . $v['id'] . '"};</script>'
				. '<script>(function(){var w=window;var ic=w.Intercom;if(typeof ic==="function"){ic("reattach_activator");ic("update",w.intercomSettings);}else{var d=document;var i=function(){i.c(arguments);};i.q=[];i.c=function(args){i.q.push(args);};w.Intercom=i;var l=function(){var s=d.createElement("script");s.type="text/javascript";s.async=true;s.src="https://widget.intercom.io/widget/' . $v['id'] . '";var x=d.getElementsByTagName("script")[0];x.parentNode.insertBefore(s,x);};if(d.readyState==="complete"){l();}else{w.addEventListener("load",l,false);}}})();</script>';
		},
		'place'  => 'footer',
		'link'   => 'https://www.intercom.com/help/en/articles/167-install-intercom-for-visitors-and-leads-on-web',
	),

	'zendesk' => array(
		'group'  => 'chat',
		'fields' => array(
			'key' => array(
				'label'   => __( 'Widget key', 'liberonda-privacy' ),
				'help'    => __( 'In the Admin Center open Channels, then Messaging. Choose your widget and open Installation. The key is in the code after "key=".', 'liberonda-privacy' ),
				'example' => '1a2b3c4d-5e6f-7a8b-9c0d-1e2f3a4b5c6d',
				'pattern' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|[a-z0-9-]{2,63}\.zendesk\.com',
				'find'    => 'snippet\.js\?key=([a-z0-9.-]{8,80})',
				'case'    => 'lower',
			),
		),
		'code'   => '<script id="ze-snippet" src="https://static.zdassets.com/ekr/snippet.js?key={key}"></script>',
		'place'  => 'footer',
		'link'   => 'https://support.zendesk.com/hc/en-us/articles/4500748175258-Installing-the-Web-Widget-for-messaging',
	),

	'tidio' => array(
		'group'  => 'chat',
		'fields' => array(
			'key' => array(
				'label'   => __( 'Public key', 'liberonda-privacy' ),
				'help'    => __( 'In Tidio open Settings, then Developer, then Project data. Do not copy the private key.', 'liberonda-privacy' ),
				'example' => 'abcdefghij1234567890klmnopqrstuv',
				'pattern' => '[a-z0-9]{24,40}',
				'find'    => 'code\.tidio\.co/([a-z0-9]{24,40})\.js',
				'case'    => 'lower',
			),
		),
		'code'   => '<script src="https://code.tidio.co/{key}.js" async></script>',
		'place'  => 'footer',
		'link'   => 'https://help.tidio.com/articles/install-ai-coding-agents/',
	),

	'livechat' => array(
		'group'  => 'chat',
		'fields' => array(
			'license' => array(
				'label'   => __( 'License number', 'liberonda-privacy' ),
				'help'    => __( 'In LiveChat open Settings, then Channels, then Website. The number is in the code after "license".', 'liberonda-privacy' ),
				'example' => '12345678',
				'pattern' => '[0-9]{4,12}',
				'find'    => '__lc\.license\s*=\s*([0-9]{4,12})\b',
			),
		),
		'code'   => '<script>window.__lc=window.__lc||{};window.__lc.license={license};;(function(n,t,c){function i(n){return e._h?e._h.apply(null,n):e._q.push(n)}var e={_q:[],_h:null,_v:"2.0",on:function(){i(["on",c.call(arguments)])},once:function(){i(["once",c.call(arguments)])},off:function(){i(["off",c.call(arguments)])},get:function(){if(!e._h)throw new Error("[LiveChatWidget] You can\'t use getters before load.");return i(["get",c.call(arguments)])},call:function(){i(["call",c.call(arguments)])},init:function(){var n=t.createElement("script");n.async=!0,n.type="text/javascript",n.src="https://cdn.livechatinc.com/tracking.js",t.head.appendChild(n)}};!n.__lc.asyncInit&&e.init(),n.LiveChatWidget=n.LiveChatWidget||e}(window,document,[].slice))</script>',
		'place'  => 'footer',
		'link'   => 'https://www.livechat.com/help/livechat-for-multiple-websites/',
	),

	'smartsupp' => array(
		'group'  => 'chat',
		'fields' => array(
			'key' => array(
				'label'   => __( 'Chat key', 'liberonda-privacy' ),
				'help'    => __( 'In Smartsupp open Settings, then Chat box, then Chat code. The key is in the code after "_smartsupp.key".', 'liberonda-privacy' ),
				'example' => '0123456789abcdef0123456789abcdef01234567',
				'pattern' => '[0-9a-f]{32,64}',
				'find'    => '_smartsupp\.key\s*=\s*["\']([0-9a-f]{32,64})["\']',
				'case'    => 'lower',
			),
		),
		'code'   => '<script>var _smartsupp=_smartsupp||{};_smartsupp.key="{key}";window.smartsupp||(function(d){var s,c,o=smartsupp=function(){o._.push(arguments)};o._=[];s=d.getElementsByTagName("script")[0];c=d.createElement("script");c.type="text/javascript";c.charset="utf-8";c.async=true;c.src="https://www.smartsuppchat.com/loader.js?";s.parentNode.insertBefore(c,s);})(document);</script>',
		'place'  => 'footer',
		'link'   => 'https://docs.smartsupp.com/chat-box/installation/',
	),

	'freshchat' => array(
		'group'  => 'chat',
		'fields' => array(
			'script' => array(
				'label'   => __( 'Address of the script', 'liberonda-privacy' ),
				'help'    => __( 'In Freshchat open Admin settings, then Channels, then Web chat, and copy the embed code. You can paste the whole code here.', 'liberonda-privacy' ),
				'example' => 'eu.fw-cdn.com/12345678/123456.js',
				'pattern' => '(?:[a-z]{2,5}\.)?fw-cdn\.com/[0-9]{3,12}/[0-9]{3,12}\.js',
				'find'    => '//((?:[a-z]{2,5}\.)?fw-cdn\.com/[0-9]{3,12}/[0-9]{3,12}\.js)',
			),
		),
		'code'   => '<script src="https://{script}" chat="true"></script>',
		'place'  => 'footer',
		'link'   => 'https://developers.freshchat.com/v2/',
	),

	'jivochat' => array(
		'group'  => 'chat',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Widget ID', 'liberonda-privacy' ),
				'help'    => __( 'In JivoChat open Manage, then Channels, then Settings, then Installation. The ID is in the code after "/widget/".', 'liberonda-privacy' ),
				'example' => 'AbCdEf1234',
				'pattern' => '[A-Za-z0-9]{8,16}',
				'find'    => '(?:/widget/|widget_id\s*=\s*["\'])([A-Za-z0-9]{8,16})\b',
			),
		),
		'code'   => '<script src="https://code.jivosite.com/widget/{id}" async></script>',
		'place'  => 'footer',
		'link'   => 'https://www.jivochat.com/help/functions/cookies.html',
	),

	'userlike' => array(
		'group'  => 'chat',
		'fields' => array(
			'key' => array(
				'label'   => __( 'Widget key', 'liberonda-privacy' ),
				'help'    => __( 'In Userlike (now Lime Connect) open Channels, then Website widgets. Choose your widget and open Install. The key is the file name before ".js".', 'liberonda-privacy' ),
				'example' => '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef',
				'pattern' => '[0-9a-f]{32,128}',
				'find'    => 'amazonaws\.com/([0-9a-f]{32,128})\.js',
				'case'    => 'lower',
			),
		),
		'code'   => '<script async src="https://userlike-cdn-widgets.s3-eu-west-1.amazonaws.com/{key}.js"></script>',
		'place'  => 'footer',
		'link'   => 'https://docs.userlike.com/setup/integration/html',
	),

	'olark' => array(
		'group'  => 'chat',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Site ID', 'liberonda-privacy' ),
				'help'    => __( 'In Olark open Settings, then Chat widget.', 'liberonda-privacy' ),
				'example' => '1234-567-89-0123',
				'pattern' => '[0-9]{4}-[0-9]{3}-[0-9]{2}-[0-9]{4}',
				'find'    => 'olark\.identify\(\s*["\']([0-9-]{16})["\']',
			),
		),
		'code'   => '<script>;(function(o,l,a,r,k,y){if(o.olark)return;r="script";y=l.createElement(r);r=l.getElementsByTagName(r)[0];y.async=1;y.src="//"+a;r.parentNode.insertBefore(y,r);y=o.olark=function(){k.s.push(arguments);k.t.push(+new Date)};y.extend=function(i,j){y("extend",i,j)};y.identify=function(i){y("identify",k.i=i)};y.configure=function(i,j){y("configure",i,j);k.c[i]=j};k=y._={s:[],t:[+new Date],c:{},l:a};})(window,document,"static.olark.com/jsclient/loader.js");olark.identify("{id}");</script>',
		'place'  => 'footer',
		'link'   => 'https://www.olark.com/help/html/',
	),

	'chatwoot' => array(
		'group'  => 'chat',
		'fields' => array(
			'token' => array(
				'label'   => __( 'Website token', 'liberonda-privacy' ),
				'help'    => __( 'In Chatwoot open Settings, then Inboxes, and choose your website. The token is in the code after "websiteToken".', 'liberonda-privacy' ),
				'example' => 'aBcDeFgHiJkLmNoPqRsTuVwX',
				'pattern' => '[A-Za-z0-9_-]{16,40}',
				'find'    => 'websiteToken["\']?\s*:\s*["\']([A-Za-z0-9_-]{16,40})["\']',
			),
			'host'  => array(
				'label'    => __( 'Address of Chatwoot', 'liberonda-privacy' ),
				'help'     => __( 'Change it only if Chatwoot runs on your own server. Leave out "https://".', 'liberonda-privacy' ),
				'example'  => 'chat.example.com',
				'pattern'  => '(?:[a-z0-9-]+\.)+[a-z0-9-]+(?::[0-9]{1,5})?',
				'case'    => 'host',
				'find'     => '(?:BASE_URL|baseUrl)["\']?\s*[=:]\s*["\']https?://([a-z0-9.-]+\.[a-z]{2,}(?::[0-9]{1,5})?)',
				'case'     => 'lower',
				'optional' => true,
				'default'  => 'app.chatwoot.com',
			),
		),
		'code'   => static function ( $v ) {
			$host = empty( $v['host'] ) ? 'app.chatwoot.com' : $v['host'];
			return '<script>(function(d,t){var BASE_URL="https://' . $host . '";var g=d.createElement(t),s=d.getElementsByTagName(t)[0];g.src=BASE_URL+"/packs/js/sdk.js";g.defer=true;g.async=true;s.parentNode.insertBefore(g,s);g.onload=function(){window.chatwootSDK.run({websiteToken:"' . $v['token'] . '",baseUrl:BASE_URL});};})(document,"script");</script>';
		},
		'place'  => 'footer',
		'link'   => 'https://www.chatwoot.com/hc/user-guide/articles/1677677232-how-to-install-live_chat-on-a-vue-js-app',
	),

	'landbot' => array(
		'group'  => 'chat',
		'fields' => array(
			'config' => array(
				'label'   => __( 'Address of the bot', 'liberonda-privacy' ),
				'help'    => __( 'In Landbot open your bot, then Share, then Embed. Copy the address after "configUrl", without "https://".', 'liberonda-privacy' ),
				'example' => 'chats.landbot.io/v3/H-123456-AB12CD34EF56GH78/index.json',
				'pattern' => '(?:[a-z0-9-]+\.landbot\.io|storage\.googleapis\.com/landbot\.[a-z]+)/v3/[A-Za-z0-9-]+/index\.json',
				'find'    => 'https://((?:[a-z0-9-]+\.landbot\.io|storage\.googleapis\.com/landbot\.[a-z]+)/v3/[A-Za-z0-9-]+/index\.json)',
			),
		),
		'code'   => '<script>(function(){var s=document.createElement("script");s.type="module";s.async=true;s.addEventListener("load",function(){setTimeout(function(){var myLandbot=new Landbot.Livechat({configUrl:"https://{config}"});},500);});s.src="https://cdn.landbot.io/landbot-3/landbot-3.0.0.mjs";document.body.appendChild(s);})();</script>',
		'place'  => 'footer',
		'link'   => 'https://landbot.io/chatbot-for-website',
		'note'   => __( 'The bot appears as a chat bubble in the corner of every page.', 'liberonda-privacy' ),
	),

	'gorgias' => array(
		'group'  => 'chat',
		'fields' => array(
			'key' => array(
				'label'   => __( 'App key', 'liberonda-privacy' ),
				'help'    => __( 'In Gorgias open the settings of your chat, then Installation, then manual installation. The key is in the code after "/bundle-loader/".', 'liberonda-privacy' ),
				'example' => '01ABCDEFGHJKMNPQRSTVWXYZ12',
				'pattern' => '[0-9A-Z]{26}',
				'find'    => 'gorgias\.chat/bundle-loader/([0-9A-Za-z]{26})\b',
				'case'    => 'upper',
			),
		),
		'code'   => '<script id="gorgias-chat-widget-install-v3" src="https://config.gorgias.chat/bundle-loader/{key}"></script>',
		'place'  => 'footer',
		'link'   => 'https://docs.gorgias.com/en-US/configure-chat-for-your-gorgias-helpdesk-81789',
	),

	'brevo-conversations' => array(
		'group'  => 'chat',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Conversations ID', 'liberonda-privacy' ),
				'help'    => __( 'In Brevo open Settings, then Inbox, then Chat widget, and choose the manual installation. The ID is in the code after "BrevoConversationsID".', 'liberonda-privacy' ),
				'example' => '5f1a2b3c4d5e6f7a8b9c0d1e',
				'pattern' => '[0-9a-f]{24}',
				'find'    => 'ConversationsID\s*=\s*["\']([0-9a-f]{24})["\']',
				'case'    => 'lower',
			),
		),
		'code'   => '<script>(function(d,w,c){w.BrevoConversationsID="{id}";w[c]=w[c]||function(){(w[c].q=w[c].q||[]).push(arguments);};var s=d.createElement("script");s.async=true;s.src="https://conversations-widget.brevo.com/brevo-conversations.js";if(d.head)d.head.appendChild(s);})(document,window,"BrevoConversations");</script>',
		'place'  => 'footer',
		'link'   => 'https://help.brevo.com/hc/en-us/articles/7831106865810-Install-the-chat-widget-manually-on-any-website',
	),

	/* ───────── Newsletter ───────── */

	'hubspot' => array(
		'group'  => 'newsletter',
		'fields' => array(
			'id'     => array(
				'label'   => __( 'Hub ID', 'liberonda-privacy' ),
				'help'    => __( 'In HubSpot click your account name at the top right. The number is next to the name of the account.', 'liberonda-privacy' ),
				'example' => '12345678',
				'pattern' => '[0-9]{2,12}',
				'find'    => 'hs-scripts\.com/([0-9]{2,12})\.js',
			),
			'region' => array(
				'label'   => __( 'Where your data is stored', 'liberonda-privacy' ),
				'help'    => __( 'The address of your HubSpot account starts with "app-eu1" for Europe.', 'liberonda-privacy' ),
				'find'    => array( 'na2' => '//js-na2\.', 'na3' => '//js-na3\.', 'eu1' => '//js-eu1\.', 'ap1' => '//js-ap1\.' ),
				'options' => array(
					'na1' => __( 'United States', 'liberonda-privacy' ),
					'na2' => __( 'United States (na2)', 'liberonda-privacy' ),
					'na3' => __( 'Canada (na3)', 'liberonda-privacy' ),
					'eu1' => __( 'European Union', 'liberonda-privacy' ),
					'ap1' => __( 'Australia', 'liberonda-privacy' ),
				),
				'default' => 'na1',
			),
		),
		// The site already asks for consent, so HubSpot's own banner stays off.
		'code'   => static function ( $v ) {
			$region = isset( $v['region'] ) && in_array( $v['region'], array( 'na2', 'na3', 'eu1', 'ap1' ), true ) ? '-' . $v['region'] : '';
			return '<script>window.disableHubSpotCookieBanner=true;</script>'
				. '<script id="hs-script-loader" async defer src="https://js' . $region . '.hs-scripts.com/' . $v['id'] . '.js"></script>';
		},
		'place'  => 'footer',
		'link'   => 'https://knowledge.hubspot.com/reports/install-the-hubspot-tracking-code',
	),

	'mailchimp' => array(
		'group'  => 'newsletter',
		'fields' => array(
			'script' => array(
				'label'   => __( 'Address of the script', 'liberonda-privacy' ),
				'help'    => __( 'In Mailchimp open Integrations and connect your website. You can paste the whole code here.', 'liberonda-privacy' ),
				'example' => 'chimpstatic.com/mcjs-connected/js/users/0123456789abcdef012345678/0123456789abcdef012345678.js',
				'pattern' => 'chimpstatic\.com/mcjs-connected/js/users/[0-9a-f]{10,64}/[0-9a-f]{10,64}\.js',
				'find'    => '(chimpstatic\.com/mcjs-connected/js/users/[0-9a-f]{10,64}/[0-9a-f]{10,64}\.js)',
				'case'    => 'lower',
			),
		),
		'code'   => '<script id="mcjs">!function(c,h,i,m,p){m=c.createElement(h),p=c.getElementsByTagName(h)[0],m.async=1,m.src=i,p.parentNode.insertBefore(m,p)}(document,"script","https://{script}");</script>',
		'place'  => 'head',
		'link'   => 'https://mailchimp.com/help/about-connected-sites/',
	),

	'klaviyo' => array(
		'group'  => 'newsletter',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Public API key', 'liberonda-privacy' ),
				'help'    => __( 'In Klaviyo click the name of your account, then Settings, then API keys. The public key has 6 characters.', 'liberonda-privacy' ),
				'example' => 'AbC123',
				'pattern' => '[A-Za-z0-9]{6}',
				'find'    => 'company_id=([A-Za-z0-9]{6})\b',
			),
		),
		'code'   => '<script async src="https://static.klaviyo.com/onsite/js/klaviyo.js?company_id={id}"></script>',
		'place'  => 'footer',
		'link'   => 'https://help.klaviyo.com/hc/en-us/articles/115005076767',
	),

	'brevo' => array(
		'group'  => 'newsletter',
		'fields' => array(
			'key' => array(
				'label'   => __( 'Client key', 'liberonda-privacy' ),
				'help'    => __( 'In Brevo open Automation, then Settings. The key is in the tracking code after "client_key".', 'liberonda-privacy' ),
				'example' => 'abcdefghij1234567890klmn',
				'pattern' => '[A-Za-z0-9]{16,40}',
				'find'    => 'client_key["\']?\s*:\s*["\']([A-Za-z0-9]{16,40})["\']',
			),
		),
		'code'   => '<script src="https://cdn.brevo.com/js/sdk-loader.js" async></script><script>window.Brevo=window.Brevo||[];Brevo.push(["init",{client_key:"{key}"}]);</script>',
		'place'  => 'head',
		'link'   => 'https://developers.brevo.com/docs/getting-started-with-js-implementation',
		'note'   => __( 'The Brevo chat has a connection of its own.', 'liberonda-privacy' ),
	),

	'activecampaign' => array(
		'group'  => 'newsletter',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Account number', 'liberonda-privacy' ),
				'help'    => __( 'In ActiveCampaign open Settings, then Tracking, and turn on site tracking. The number is in the code after "setAccount".', 'liberonda-privacy' ),
				'example' => '123456789',
				'pattern' => '[0-9]{4,12}',
				'find'    => 'setAccount["\']\s*,\s*["\']?([0-9]{4,12})\b',
			),
		),
		'code'   => '<script>(function(e,t,o,n,p,r,i){e.visitorGlobalObjectAlias=n;e[e.visitorGlobalObjectAlias]=e[e.visitorGlobalObjectAlias]||function(){(e[e.visitorGlobalObjectAlias].q=e[e.visitorGlobalObjectAlias].q||[]).push(arguments)};e[e.visitorGlobalObjectAlias].l=(new Date).getTime();r=t.createElement("script");r.src=o;r.async=true;i=t.getElementsByTagName("script")[0];i.parentNode.insertBefore(r,i)})(window,document,"https://diffuser-cdn.app-us1.com/diffuser/diffuser.js","vgo");vgo("setAccount","{id}");vgo("setTrackByDefault",true);vgo("process");</script>',
		'place'  => 'footer',
		'link'   => 'https://help.activecampaign.com/hc/en-us/articles/221493708-How-to-set-up-Site-Tracking',
		'note'   => __( 'Add the address of this site to the allowed websites in ActiveCampaign.', 'liberonda-privacy' ),
	),

	'mailerlite' => array(
		'group'  => 'newsletter',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Account ID', 'liberonda-privacy' ),
				'help'    => __( 'In MailerLite open Forms and choose a form. The number is in the code to install on your site, after "account".', 'liberonda-privacy' ),
				'example' => '123456',
				'pattern' => '[0-9]{3,12}',
				'find'    => 'ml\(\s*["\']account["\']\s*,\s*["\']([0-9]{3,12})["\']',
			),
		),
		'code'   => '<script>(function(w,d,e,u,f,l,n){w[f]=w[f]||function(){(w[f].q=w[f].q||[]).push(arguments);},l=d.createElement(e),l.async=1,l.src=u,n=d.getElementsByTagName(e)[0],n.parentNode.insertBefore(l,n);})(window,document,"script","https://assets.mailerlite.com/js/universal.js","ml");ml("account","{id}");</script>',
		'place'  => 'footer',
		'link'   => 'https://www.mailerlite.com/help/how-to-add-a-form-to-your-website',
	),

	'getresponse' => array(
		'group'  => 'newsletter',
		'fields' => array(
			'script' => array(
				'label'   => __( 'Address of the script', 'liberonda-privacy' ),
				'help'    => __( 'In GetResponse open Tools, then Web Connect. You can paste the whole code here.', 'liberonda-privacy' ),
				'example' => 'an.gr-wcon.com/script/1a2b3c4d-5e6f-7a8b-9c0d-1e2f3a4b5c6d/ga.js',
				'pattern' => '[a-z0-9-]+\.(?:gr-wcon|gr-cdn|getresponse)\.com/script/[0-9a-f-]{36}/ga\.js',
				'find'    => '//([a-z0-9-]+\.(?:gr-wcon|gr-cdn|getresponse)\.com/script/[0-9a-f-]{36}/ga\.js)',
				'case'    => 'lower',
			),
		),
		'code'   => '<script>(function(m,o,n,t,e,r,_){m["__GetResponseAnalyticsObject"]=e;m[e]=m[e]||function(){(m[e].q=m[e].q||[]).push(arguments)};r=o.createElement(n);_=o.getElementsByTagName(n)[0];r.async=1;r.src=t;r.setAttribute("crossorigin","use-credentials");_.parentNode.insertBefore(r,_);})(window,document,"script","https://{script}","GrTracking");</script>',
		'place'  => 'head',
		'link'   => 'https://www.getresponse.com/help/what-is-web-connect-and-how-can-i-use-it.html',
	),

	'omnisend' => array(
		'group'  => 'newsletter',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Brand ID', 'liberonda-privacy' ),
				'help'    => __( 'In Omnisend click the name of your store at the top left, or open Store settings.', 'liberonda-privacy' ),
				'example' => '5f1a2b3c4d5e6f7a8b9c0d1e',
				'pattern' => '[0-9a-f]{24}',
				'find'    => '(?:brandID|accountID)["\']\s*,\s*["\']([0-9a-f]{24})["\']',
				'case'    => 'lower',
			),
		),
		'code'   => '<script>window.omnisend=window.omnisend||[];omnisend.push(["brandID","{id}"]);omnisend.push(["track","$pageViewed"]);!function(){var e=document.createElement("script");e.type="text/javascript",e.async=!0,e.src="https://omnisnippet1.com/inshop/launcher-v2.js";var t=document.getElementsByTagName("script")[0];t.parentNode.insertBefore(e,t)}();</script>',
		'place'  => 'footer',
		'link'   => 'https://api-docs.omnisend.com/reference/javascript-snippet',
	),

	'kit' => array(
		'group'  => 'newsletter',
		'fields' => array(
			'form' => array(
				'label'   => __( 'Address of the form', 'liberonda-privacy' ),
				'help'    => __( 'In Kit open your form, then Embed, then JavaScript. You can paste the whole code here.', 'liberonda-privacy' ),
				'example' => 'example.kit.com/0123456789',
				'pattern' => '[a-z0-9-]+\.(?:kit\.com|ck\.page|convertkit\.com)/[0-9a-f]{8,16}',
				'find'    => '//([a-z0-9-]+\.(?:kit\.com|ck\.page|convertkit\.com)/[0-9a-f]{8,16})/index\.js',
				'case'    => 'lower',
			),
		),
		'code'   => static function ( $v ) {
			$uid = substr( $v['form'], strrpos( $v['form'], '/' ) + 1 );
			return '<script async data-uid="' . $uid . '" src="https://' . $v['form'] . '/index.js"></script>';
		},
		'place'  => 'footer',
		'link'   => 'https://help.kit.com/en/articles/4009572-form-embedding-basics',
		'note'   => __( 'Choose a modal, slide-in or sticky bar form. An inline form would appear at the bottom of every page.', 'liberonda-privacy' ),
	),

	'optinmonster' => array(
		'group'  => 'newsletter',
		'fields' => array(
			'account' => array(
				'label'   => __( 'Account ID', 'liberonda-privacy' ),
				'help'    => __( 'In OptinMonster open My account, then the account-wide embed code. It is the second number at the end of the code.', 'liberonda-privacy' ),
				'example' => '12345',
				'pattern' => '[0-9]{1,10}',
				'find'    => '\(\s*document\s*,\s*[0-9]{1,10}\s*,\s*([0-9]{1,10})\s*\)',
			),
			'user'    => array(
				'label'   => __( 'User ID', 'liberonda-privacy' ),
				'help'    => __( 'It is the first number at the end of the same code.', 'liberonda-privacy' ),
				'example' => '67890',
				'pattern' => '[0-9]{1,10}',
				'find'    => '\(\s*document\s*,\s*([0-9]{1,10})\s*,\s*[0-9]{1,10}\s*\)',
			),
		),
		'code'   => '<script>(function(d,u,ac){var s=d.createElement("script");s.type="text/javascript";s.src="https://a.omappapi.com/app/js/api.min.js";s.async=true;s.dataset.user=u;s.dataset.account=ac;d.getElementsByTagName("head")[0].appendChild(s);})(document,{user},{account});</script>',
		'place'  => 'footer',
		'link'   => 'https://optinmonster.com/docs/how-to-add-optinmonster-to-any-website/',
	),

	/* ───────── Other tools ───────── */

	'userway' => array(
		'group'  => 'tools',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Account ID', 'liberonda-privacy' ),
				'help'    => __( 'In UserWay open Embed code. The ID is in the code after "data-account".', 'liberonda-privacy' ),
				'example' => 'AbCd1234eF',
				'pattern' => '[A-Za-z0-9]{6,20}',
				'find'    => 'data-account["\']?\s*[,=]\s*["\']([A-Za-z0-9]{6,20})["\']',
			),
		),
		'code'   => '<script>(function(d){var s=d.createElement("script");s.setAttribute("data-account","{id}");s.setAttribute("src","https://cdn.userway.org/widget.js");(d.body||d.head).appendChild(s);})(document)</script>',
		'place'  => 'footer',
		'link'   => 'https://help.userway.org/en/articles/15073139-userway-widget-advanced-script-attributes-guide',
	),

	'accessibe' => array(
		'group'  => 'tools',
		'fields' => array(
			'side' => array(
				'label'   => __( 'Side of the button', 'liberonda-privacy' ),
				'help'    => __( 'The side of the page where the button appears.', 'liberonda-privacy' ),
				'options' => array(
					'right' => __( 'Right', 'liberonda-privacy' ),
					'left'  => __( 'Left', 'liberonda-privacy' ),
				),
				'default' => 'right',
			),
		),
		'code'   => static function ( $v ) {
			$side = isset( $v['side'] ) && 'left' === $v['side'] ? 'left' : 'right';
			$lang = strtolower( substr( Liberonda_Privacy_Languages::current(), 0, 2 ) );
			$lang = in_array( $lang, array( 'en', 'it', 'de', 'fr', 'es', 'nl', 'pl', 'pt' ), true ) ? $lang : 'en';
			return '<script>(function(){var s=document.createElement("script"),e=!document.body?document.querySelector("head"):document.body;s.src="https://acsbapp.com/apps/app/dist/js/app.js";s.async=true;s.onload=function(){acsbJS.init({statementLink:"",feedbackLink:"",footerHtml:"",hideMobile:false,hideTrigger:false,disableBgProcess:false,language:"' . $lang . '",position:"' . $side . '",leadColor:"#146FF8",triggerColor:"#146FF8",triggerRadius:"50%",triggerPositionX:"' . $side . '",triggerPositionY:"bottom",triggerIcon:"people",triggerSize:"medium",triggerOffsetX:20,triggerOffsetY:20,mobile:{triggerSize:"small",triggerPositionX:"' . $side . '",triggerPositionY:"bottom",triggerOffsetX:10,triggerOffsetY:10,triggerRadius:"50%"}});};e.appendChild(s);})();</script>';
		},
		'place'  => 'footer',
		'link'   => 'https://support.accessibe.com/hc/en-us/articles/16531492149650-How-to-install-accessWidget-on-your-website',
		'note'   => __( 'There is no ID to copy. Add the address of this site to your accessiBe account.', 'liberonda-privacy' ),
	),

	'addtoany' => array(
		'group'  => 'tools',
		'fields' => array(
			'side' => array(
				'label'   => __( 'Side of the bar', 'liberonda-privacy' ),
				'help'    => __( 'The side of the page where the share buttons appear.', 'liberonda-privacy' ),
				'options' => array(
					'left'  => __( 'Left', 'liberonda-privacy' ),
					'right' => __( 'Right', 'liberonda-privacy' ),
				),
				'default' => 'left',
			),
		),
		// The bar is built by the script, so that no empty links stay on the page before consent.
		'code'   => static function ( $v ) {
			$side = isset( $v['side'] ) && 'right' === $v['side'] ? 'right' : 'left';
			return '<style>@media (max-width:980px){.a2a_floating_style.a2a_vertical_style{display:none}}</style>'
				. '<script>(function(d){var b=d.createElement("div");b.className="a2a_kit a2a_kit_size_32 a2a_floating_style a2a_vertical_style";b.style.cssText="' . $side . ':0px;top:150px;";["facebook","whatsapp","email"].forEach(function(n){var a=d.createElement("a");a.className="a2a_button_"+n;b.appendChild(a);});var m=d.createElement("a");m.className="a2a_dd";m.href="https://www.addtoany.com/share";b.appendChild(m);d.body.appendChild(b);})(document);</script>'
				. '<script defer src="https://static.addtoany.com/menu/page.js"></script>';
		},
		'place'  => 'footer',
		'link'   => 'https://www.addtoany.com/buttons/customize/floating_share_buttons',
		'note'   => __( 'There is no ID to copy. The bar appears only on wide screens.', 'liberonda-privacy' ),
	),

	'adobe-fonts' => array(
		'group'  => 'tools',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Project ID', 'liberonda-privacy' ),
				'help'    => __( 'In Adobe Fonts open Manage fonts, then Web projects.', 'liberonda-privacy' ),
				'example' => 'abc1def',
				'pattern' => '[a-z0-9]{7}',
				'find'    => 'use\.typekit\.(?:net|com)/([a-z0-9]{7})\b',
				'case'    => 'lower',
			),
		),
		'code'   => '<link rel="stylesheet" href="https://use.typekit.net/{id}.css">',
		'place'  => 'head',
		'link'   => 'https://helpx.adobe.com/fonts/using/embed-codes.html',
	),

	'font-awesome' => array(
		'group'  => 'tools',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Kit code', 'liberonda-privacy' ),
				'help'    => __( 'In Font Awesome open Kits and choose your kit. The code is the file name before ".js".', 'liberonda-privacy' ),
				'example' => '0123456789',
				'pattern' => '[0-9a-f]{10}',
				'find'    => 'kit\.fontawesome\.com/([0-9a-f]{10})\b',
				'case'    => 'lower',
			),
		),
		'code'   => '<script src="https://kit.fontawesome.com/{id}.js" crossorigin="anonymous"></script>',
		'place'  => 'head',
		'link'   => 'https://docs.fontawesome.com/web/setup/use-kit',
	),

	'weglot' => array(
		'group'  => 'tools',
		'fields' => array(
			'key' => array(
				'label'   => __( 'API key', 'liberonda-privacy' ),
				'help'    => __( 'In Weglot open Settings, then Setup. Use the public key.', 'liberonda-privacy' ),
				'example' => 'wg_0123456789abcdef0123456789abcdef0',
				'pattern' => '(?:wg|pk)_[A-Za-z0-9_-]{16,80}',
				'find'    => '\b((?:wg|pk)_[A-Za-z0-9_-]{16,80})',
			),
		),
		'code'   => '<script src="https://cdn.weglot.com/weglot.min.js?init={key}"></script>',
		'place'  => 'head',
		'link'   => 'https://developers.weglot.com/cms/javascript/javascript',
	),

	'elfsight' => array(
		'group'  => 'tools',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Widget ID', 'liberonda-privacy' ),
				'help'    => __( 'In Elfsight open your widget and choose Add to website. The ID is in the code after "elfsight-app-".', 'liberonda-privacy' ),
				'example' => '1a2b3c4d-5e6f-7a8b-9c0d-1e2f3a4b5c6d',
				'pattern' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}',
				'find'    => 'elfsight-app-([0-9a-f-]{36})',
				'case'    => 'lower',
			),
		),
		'code'   => '<script>(()=>{const script=document.createElement("script");script.src="https://elfsightcdn.com/platform.js";script.async=true;const widget=document.createElement("div");widget.className="elfsight-app-{id}";widget.setAttribute("data-elfsight-app-lazy","");const footer=document.querySelector("footer");if(footer){footer.before(widget);document.head.appendChild(script);}else{document.body.append(script,widget);}})();</script>',
		'place'  => 'footer',
		'link'   => 'https://help.elfsight.com/article/1611-adding-elfsight-widget-to-wordpress-website-with-wpbakery-page-builder',
		'note'   => __( 'The widget appears on every page, above the footer. Do not use it for a cookie banner.', 'liberonda-privacy' ),
	),

	'calendly' => array(
		'group'  => 'tools',
		'fields' => array(
			'page' => array(
				'label'   => __( 'Address of your booking page', 'liberonda-privacy' ),
				'help'    => __( 'In Calendly choose Copy link next to the event. Leave out "https://".', 'liberonda-privacy' ),
				'example' => 'calendly.com/your-name/30min',
				'pattern' => 'calendly\.com(?:/[A-Za-z0-9_-]+){1,4}',
				'find'    => 'https://(calendly\.com(?:/[A-Za-z0-9_-]+){1,4})',
			),
		),
		// Without "async" the library is there when the button is created.
		'code'   => static function ( $v ) {
			$text = wp_json_encode( __( 'Book an appointment', 'liberonda-privacy' ), JSON_HEX_TAG | JSON_HEX_AMP );
			return '<link href="https://assets.calendly.com/assets/external/widget.css" rel="stylesheet">'
				. '<script src="https://assets.calendly.com/assets/external/widget.js"></script>'
				. '<script>Calendly.initBadgeWidget({url:"https://' . $v['page'] . '",text:' . $text . ',color:"#0069ff",textColor:"#ffffff"});</script>';
		},
		'place'  => 'footer',
		'link'   => 'https://calendly.com/help/how-to-customize-your-embed',
		'note'   => __( 'A button to book an appointment appears in the corner of every page.', 'liberonda-privacy' ),
	),

	'trusted-shops' => array(
		'group'  => 'tools',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Trusted Shops ID', 'liberonda-privacy' ),
				'help'    => __( 'It starts with X and has 33 characters. You find it in your Trusted Shops account.', 'liberonda-privacy' ),
				'example' => 'X0123456789ABCDEF0123456789ABCDEF',
				'pattern' => 'X[0-9A-F]{32}',
				'find'    => '\b([Xx][0-9A-Fa-f]{32})\b',
				'case'    => 'upper',
			),
		),
		'code'   => '<script async data-desktop-y-offset="0" data-mobile-y-offset="0" data-desktop-disable-reviews="false" data-desktop-enable-custom="false" data-desktop-position="right" data-desktop-custom-width="156" data-desktop-enable-fadeout="false" data-disable-mobile="false" data-disable-trustbadge="false" data-mobile-custom-width="156" data-mobile-disable-reviews="false" data-mobile-enable-custom="false" data-mobile-position="left" data-mobile-enable-topbar="false" data-mobile-enable-fadeout="true" charset="UTF-8" src="https://widgets.trustedshops.com/js/{id}.js"></script>',
		'place'  => 'footer',
		'link'   => 'https://help.etrusted.com/hc/en-gb/articles/23970875894034-How-can-I-integrate-the-Trustbadge-in-my-website-without-a-plugin',
	),

	'reader-revenue' => array(
		'group'  => 'tools',
		'fields' => array(
			'id' => array(
				'label'   => __( 'Product ID', 'liberonda-privacy' ),
				'help'    => __( 'In the Google Publisher Center open Reader Revenue Manager. The ID is in the code after "isPartOfProductId".', 'liberonda-privacy' ),
				'example' => 'CAow1234567:openaccess',
				'pattern' => '[A-Za-z0-9_-]{6,40}:[A-Za-z0-9_.-]{2,60}',
				'find'    => 'isPartOfProductId["\']?\s*:\s*["\']([A-Za-z0-9_-]{6,40}:[A-Za-z0-9_.-]{2,60})["\']',
			),
		),
		'code'   => static function ( $v ) {
			$lang = strtolower( preg_replace( '/[^A-Za-z].*$/', '', Liberonda_Privacy_Languages::current() ) );
			return '<script async type="application/javascript" src="https://news.google.com/swg/js/v1/swg-basic.js"></script>'
				. '<script>(self.SWG_BASIC=self.SWG_BASIC||[]).push(basicSubscriptions=>{basicSubscriptions.init({type:"NewsArticle",isPartOfType:["Product"],isPartOfProductId:"' . $v['id'] . '",clientOptions:{theme:"light",lang:"' . $lang . '"}});});</script>';
		},
		'place'  => 'head',
		'link'   => 'https://support.google.com/news/publisher-center/answer/13062093',
		'note'   => __( 'For news sites. It invites readers to subscribe or contribute.', 'liberonda-privacy' ),
	),
);
