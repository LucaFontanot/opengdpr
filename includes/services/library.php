<?php
/**
 * Third-party services and first-party cookies known to the plugin.
 *
 * domains   host, or host plus the start of path and query. 'name.*' matches any
 *           country domain. A rule starting with '/' matches a file of this site.
 * inline    code fragments that identify an inline snippet.
 * plugins   WordPress plugins that load the service.
 * cookies   name => duration, or name => array( duration, it, en ) when the
 *           cookie has a purpose of its own. '*' is a wildcard, 'local:' and
 *           'session:' mark browser storage.
 * embed     the service shows visible content in the page.
 * notice    that content comes from a script, so the notice goes next to it.
 * shares    addresses it needs that belong to other services. They follow this
 *           service when the other one is not in use.
 * google    the service understands Google's consent signals.
 * dpf       the vendor's US company was active on the official Data Privacy
 *           Framework list on the date below; null when no US transfer applies.
 * verified  cookies and durations were checked against the vendor's own
 *           documentation. False means commonly observed values.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return ( static function () {
	$list = array();
	$add  = function ( $slug, $name, $provider, $where, $category, $privacy_url, $it, $en, $domains, $cookies = array(), $extra = array() ) use ( &$list ) {
		$rows = array();
		foreach ( $cookies as $cookie => $about ) {
			$about = (array) $about;
			$type  = 'http';
			if ( preg_match( '/^(local|session):(.+)$/', $cookie, $m ) ) {
				$type   = $m[1];
				$cookie = $m[2];
			}
			$row = array( 'name' => $cookie, 'duration' => $about[0], 'type' => $type );
			if ( isset( $about[2] ) ) {
				$row['purpose'] = array( 'it' => $about[1], 'en' => $about[2] );
			}
			$rows[] = $row;
		}
		$list[ $slug ] = array_merge( array(
			'name'        => $name,
			'provider'    => $provider,
			'country'     => $where[0],
			'transfer'    => $where[1],
			'dpf'         => 'US' === $where[1] || 'US' === $where[0] ? ! empty( $where[2] ) : null,
			'dpf_checked' => '2026-12-25',
			'category'    => $category,
			'purpose'     => array( 'it' => $it, 'en' => $en ),
			'privacy_url' => $privacy_url,
			'domains'     => $domains,
			'inline'      => array(),
			'plugins'     => array(),
			'cookies'     => $rows,
			'embed'       => false,
			'verified'    => false,
		), $extra );
	};

	$google = 'https://policies.google.com/privacy';
	$meta   = 'https://www.facebook.com/privacy/policy/';
	$ms     = 'https://privacy.microsoft.com/privacystatement';
	$ie_us  = array( 'IE', 'US', true );
	$us     = array( 'US', 'US', false );
	$us_dpf = array( 'US', 'US', true );

	// phpcs:disable PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- host names to recognise, nothing is loaded from them.

	/* ───────── This site ───────── */

	$add( 'liberonda-privacy', 'Liberonda Privacy', '', array( '', '' ), 'necessary', '',
		'Ricorda le scelte sui cookie.', 'Remembers the cookie choices.',
		array(), array( Liberonda_Privacy_Consent::cookie_name() => '6 months', 'local:' . str_replace( 'consent', 'unsent', Liberonda_Privacy_Consent::cookie_name() ) => '7 days' ),
		array( 'first_party' => true, 'auto' => true, 'verified' => true ) );

	$add( 'wordpress', 'WordPress', '', array( '', '' ), 'necessary', '',
		'Gestisce l’accesso degli utenti registrati, la sicurezza delle sessioni e le preferenze della loro area personale.',
		'Handles login for registered users, session security and the preferences of their account area.',
		array( 's.w.org' ),
		array(
			'wordpress_logged_in_*' => 'session',
			'wordpress_sec_*'       => 'session',
			'wordpress_test_cookie' => array( 'session', 'Verifica se il browser accetta i cookie.', 'Checks whether the browser accepts cookies.' ),
			'wp-settings-*'         => '1 year',
			'wp-settings-time-*'    => '1 year',
			'wp-postpass_*'         => array( '10 days', 'Ricorda la password inserita per un contenuto protetto.', 'Remembers the password entered for protected content.' ),
			'wp_lang'               => 'session',
			'session:wpEmojiSettingsSupports' => array( 'session', 'Ricorda se il browser sa mostrare le emoji.', 'Remembers whether the browser can display emoji.' ),
		),
		array( 'first_party' => true, 'auto' => true ) );

	$add( 'wordpress-comments', 'Commenti di WordPress', '', array( '', '' ), 'functional', '',
		'Ricorda nome, email e sito di chi commenta, solo se lo chiede con l’apposita casella.',
		'Remembers the name, email and website of people who comment, only if they ask for it with the dedicated checkbox.',
		array(), array( 'comment_author_*' => '1 year', 'comment_author_email_*' => '1 year', 'comment_author_url_*' => '1 year' ),
		array( 'first_party' => true, 'name_en' => 'WordPress comments' ) );

	$add( 'woocommerce', 'WooCommerce', '', array( '', '' ), 'necessary', '',
		'Fa funzionare carrello, cassa e area cliente.', 'Makes the cart, checkout and customer account work.',
		array(),
		array(
			'woocommerce_cart_hash'      => array( 'session', 'Rileva le modifiche al carrello.', 'Detects changes to the cart.' ),
			'local:storeApiCartData'     => array( 'persistent', 'Conserva una copia del carrello nel browser.', 'Keeps a copy of the cart in the browser.' ),
			'local:storeApiNonce'        => array( 'persistent', 'Protegge le operazioni sul carrello.', 'Protects changes to the cart.' ),
			'woocommerce_items_in_cart'  => array( 'session', 'Rileva se il carrello contiene prodotti.', 'Detects whether the cart contains products.' ),
			'wp_woocommerce_session_*'   => array( '2 days', 'Collega il visitatore al suo carrello.', 'Links visitors to their cart.' ),
			'woocommerce_recently_viewed' => array( 'session', 'Mostra i prodotti visti di recente.', 'Shows recently viewed products.' ),
			'store_notice*'              => array( 'session', 'Ricorda che l’avviso del negozio è stato chiuso.', 'Remembers that the store notice was dismissed.' ),
			'session:wc_cart_hash_*'     => 'session',
			'session:wc_fragments_*'     => 'session',
			'session:wc_cart_created'    => 'session',
			'local:wc_cart_hash_*'       => 'persistent',
		),
		array( 'first_party' => true, 'auto' => true, 'plugins' => array( 'woocommerce/woocommerce.php' ), 'verified' => true ) );

	$add( 'woocommerce-attribution', 'WooCommerce: origine degli ordini', '', array( '', '' ), 'marketing', '',
		'Registra da quale sito o campagna arriva il visitatore e lo collega all’ordine.',
		'Records which site or campaign a visitor came from and links it to the order.',
		array( '/wp-content/plugins/woocommerce/assets/js/sourcebuster/', '/wp-content/plugins/woocommerce/assets/js/frontend/order-attribution' ),
		array( 'sbjs_session' => '30 minutes', 'sbjs_*' => 'session' ),
		array( 'first_party' => true, 'name_en' => 'WooCommerce: order attribution' ) );

	$add( 'wpml', 'WPML', '', array( '', '' ), 'necessary', '',
		'Ricorda la lingua scelta dal visitatore.', 'Remembers the language chosen by the visitor.',
		array(), array( 'wp-wpml_current_language' => '1 day', '_icl_visitor_lang_js' => '1 day', 'wpml_browser_redirect_test' => 'session' ),
		array( 'first_party' => true, 'auto' => true, 'plugins' => array( 'sitepress-multilingual-cms/sitepress.php' ) ) );

	$add( 'polylang', 'Polylang', '', array( '', '' ), 'necessary', '',
		'Ricorda la lingua scelta dal visitatore.', 'Remembers the language chosen by the visitor.',
		array(), array( 'pll_language' => '1 year' ),
		array( 'first_party' => true, 'auto' => true, 'plugins' => array( 'polylang/polylang.php', 'polylang-pro/polylang.php' ), 'verified' => true ) );

	$add( 'wp-consent-api', 'WP Consent API', '', array( '', '' ), 'necessary', '',
		'Comunica la scelta sui cookie agli altri plugin del sito.', 'Passes the cookie choice on to the other plugins of the site.',
		array(), array( 'wp_consent_*' => Liberonda_Privacy_Consent::duration() . ' days' ),
		array( 'first_party' => true, 'auto' => true, 'plugins' => array( 'wp-consent-api/wp-consent-api.php' ), 'verified' => true ) );

	$add( 'elementor', 'Elementor', '', array( '', '' ), 'necessary', '',
		'Ricorda se un popup o un elemento animato è già stato mostrato.', 'Remembers whether a popup or animated element was already shown.',
		array(), array( 'local:elementor' => 'persistent', 'session:elementor' => 'session' ),
		array( 'first_party' => true, 'auto' => true, 'plugins' => array( 'elementor/elementor.php' ) ) );

	$add( 'mailpoet', 'MailPoet', '', array( '', '' ), 'marketing', '',
		'Collega visite e acquisti agli iscritti alla newsletter per misurarne i risultati.',
		'Links visits and purchases to newsletter subscribers to measure results.',
		array(), array( 'mailpoet_page_view' => '10 years', 'mailpoet_revenue_tracking' => '14 days', 'mailpoet_subscriber' => '10 years' ),
		array( 'first_party' => true, 'plugins' => array( 'mailpoet/mailpoet.php' ) ) );

	$add( 'php-session', 'Sessione PHP', '', array( '', '' ), 'necessary', '',
		'Mantiene i dati della visita tra una pagina e l’altra.', 'Keeps data of the visit from one page to the next.',
		array(), array( 'PHPSESSID' => 'session' ), array( 'first_party' => true, 'name_en' => 'PHP session' ) );

	$add( 'wordfence', 'Wordfence', 'Defiant, Inc.', array( '', '' ), 'necessary', 'https://www.wordfence.com/privacy-policy/',
		'Protegge il sito da accessi non autorizzati.', 'Protects the site from unauthorised access.',
		array(), array( 'wfwaf-authcookie-*' => '12 hours', 'wf_loginalerted_*' => '1 year', 'wfCBLBypass' => '1 day' ),
		array( 'first_party' => true, 'auto' => true, 'plugins' => array( 'wordfence/wordfence.php' ) ) );

	$add( 'litespeed-cache', 'LiteSpeed Cache', '', array( '', '' ), 'necessary', '',
		'Mostra la versione della pagina adatta al visitatore (accesso, carrello, lingua).', 'Serves the right version of a page to each visitor (login, cart, language).',
		array(), array( '_lscache_vary*' => '2 days' ), array( 'first_party' => true, 'auto' => true, 'plugins' => array( 'litespeed-cache/litespeed-cache.php' ) ) );

	/* ───────── Analytics ───────── */

	$add( 'google-analytics', 'Google Analytics 4', 'Google Ireland Ltd.', $ie_us, 'analytics', $google,
		'Misura le visite e il modo in cui vengono usate le pagine.', 'Measures visits and how pages are used.',
		array( 'google-analytics.com', 'analytics.google.com', 'googletagmanager.com/gtag/js', 'googletagmanager.com/gtag/destination', 'googletagmanager.com/gtm.js?id=G-' ),
		array(
			'_ga'   => array( '2 years', 'Distingue un visitatore dall’altro.', 'Tells visitors apart.' ),
			'_ga_*' => array( '2 years', 'Mantiene lo stato della sessione.', 'Keeps the session state.' ),
			'_gid'  => array( '24 hours', 'Distingue un visitatore dall’altro.', 'Tells visitors apart.' ),
			'_gat*' => array( '1 minute', 'Limita la frequenza delle richieste.', 'Limits the request rate.' ),
		),
		array(
			'inline'  => array( "gtag('config'", 'gtag("config"', 'gtag( \'config\'', "gtag('js'", 'gtag("js"', 'GoogleAnalyticsObject', "ga('create'", 'ga("create"', "_gaq.push" ),
			'plugins' => array( 'woocommerce-google-adwords-conversion-tracking-tag/wgact.php', 'enhanced-e-commerce-for-woocommerce-store/enhanced-ecommerce-google-analytics.php', 'beehive-analytics/beehive-analytics.php', 'google-site-kit/google-site-kit.php', 'google-analytics-for-wordpress/googleanalytics.php', 'ga-google-analytics/ga-google-analytics.php', 'woocommerce-google-analytics-integration/woocommerce-google-analytics-integration.php', 'google-analytics-dashboard-for-wp/gadwp.php' ),
			'google'  => true, 'verified' => true,
		) );

	$add( 'google-tag-manager', 'Google Tag Manager', 'Google Ireland Ltd.', $ie_us, 'analytics', $google,
		'Carica gli altri strumenti di misurazione e pubblicità configurati dal sito.', 'Loads the other measurement and advertising tools configured by the site.',
		array( 'googletagmanager.com' ), array(),
		array(
			'inline'  => array( 'gtm.start' ),
			'plugins' => array( 'gtm-server-side/gtm-server-side.php', 'duracelltomi-google-tag-manager/duracelltomi-google-tag-manager-for-wordpress.php', 'gtm-kit/gtm-kit.php' ),
			'google'  => true,
		) );

	$add( 'microsoft-clarity', 'Microsoft Clarity', 'Microsoft Ireland Operations Ltd.', $ie_us, 'analytics', $ms,
		'Registra clic, scorrimento e movimenti sulla pagina per capire come viene usata.', 'Records clicks, scrolling and movements to understand how pages are used.',
		array( 'clarity.ms' ),
		array( '_clck' => '1 year', '_clsk' => '1 day', 'CLID' => '1 year', 'MUID' => '13 months', 'ANONCHK' => '10 minutes', 'MR' => '7 days', 'SM' => 'session' ),
		array( 'inline' => array( 'clarity.ms/tag', '"clarity", "script"' ), 'plugins' => array( 'microsoft-clarity/clarity.php' ) ) );

	$add( 'hotjar', 'Hotjar', 'Hotjar Ltd. (Contentsquare)', array( 'MT', 'US', true ), 'analytics', 'https://www.hotjar.com/legal/policies/privacy/',
		'Crea mappe di calore, registra le sessioni e raccoglie sondaggi.', 'Creates heatmaps, records sessions and collects surveys.',
		array( 'hotjar.com', 'hotjar.io' ),
		array( '_hjSessionUser_*' => '1 year', '_hjSession_*' => '30 minutes', '_hjCookieTest' => 'session', '_hjTLDTest' => 'session' ),
		array( 'inline' => array( '_hjSettings', 'static.hotjar.com' ), 'plugins' => array( 'hotjar/hotjar.php' ) ) );

	$add( 'contentsquare', 'Contentsquare', 'Contentsquare SAS', array( 'FR', 'US', true ), 'analytics', 'https://contentsquare.com/privacy-center/',
		'Analizza i percorsi dei visitatori sulle pagine.', 'Analyses how visitors move through pages.',
		array( 'contentsquare.net', 'contentsquare.com' ),
		array( '_cs_id' => '13 months', '_cs_s' => '30 minutes', '_cs_c' => '13 months', '_cs_cvars' => 'session', '_cs_ex' => '30 days', '_cs_optout' => '13 months', '_hjClosedSurveyInvites' => '1 year', '_hjDonePolls' => '1 year', '_hjMinimizedPolls' => '1 year' ),
		array( 'inline' => array( '_uxa' ), 'verified' => true ) );

	$add( 'matomo', 'Matomo', '', array( '', '' ), 'analytics', '',
		'Misura le visite con uno strumento installato dal gestore del sito.', 'Measures visits with a tool run by the site owner.',
		array( '/matomo.js', '/piwik.js', '/wp-content/uploads/matomo/', '/wp-content/plugins/matomo/app/matomo.js' ),
		array( '_pk_id*' => '13 months', '_pk_ses*' => '30 minutes', '_pk_ref*' => '6 months', '_pk_cvar*' => '30 minutes', '_pk_hsr*' => '30 minutes', 'mtm_consent*' => '30 years', 'mtm_cookie_consent' => '30 years' ),
		array( 'inline' => array( '_paq.push', '_mtm.push', '_paq =' ), 'plugins' => array( 'matomo/matomo.php', 'wp-piwik/wp-piwik.php' ), 'first_party' => true, 'verified' => true ) );

	$add( 'matomo-cloud', 'Matomo Cloud', 'InnoCraft Ltd.', array( 'NZ', '' ), 'analytics', 'https://matomo.org/matomo-cloud-privacy-policy/',
		'Misura le visite e il modo in cui vengono usate le pagine.', 'Measures visits and how pages are used.',
		array( 'matomo.cloud' ), array( '_pk_id*' => '13 months', '_pk_ses*' => '30 minutes', '_pk_ref*' => '6 months' ), array( 'verified' => true ) );

	$add( 'jetpack-stats', 'Jetpack Stats', 'Aut O’Mattic A8C Ireland Ltd.', $ie_us, 'analytics', 'https://automattic.com/privacy/',
		'Conta le visite e le pagine più lette.', 'Counts visits and the most read pages.',
		array( 'stats.wp.com', 'pixel.wp.com' ), array( 'tk_ai' => 'session', 'tk_lr' => '1 year', 'tk_or' => '5 years' ),
		array( 'plugins' => array( 'jetpack/jetpack.php' ), 'inline' => array( '_stq =', '_stq.push' ) ) );

	$add( 'plausible', 'Plausible Analytics', 'Plausible Insights OÜ', array( 'EE', '' ), 'analytics', 'https://plausible.io/data-policy',
		'Conta le visite in forma aggregata, senza cookie.', 'Counts visits in aggregate, without cookies.',
		array( 'plausible.io' ), array(), array( 'plugins' => array( 'plausible-analytics/plausible-analytics.php' ) ) );

	$add( 'fathom', 'Fathom Analytics', 'Conva Ventures Inc.', array( 'CA', '' ), 'analytics', 'https://usefathom.com/privacy',
		'Conta le visite in forma aggregata, senza cookie.', 'Counts visits in aggregate, without cookies.',
		array( 'cdn.usefathom.com' ), array(), array( 'plugins' => array( 'fathom-analytics/fathom-analytics.php' ) ) );

	$add( 'cloudflare-analytics', 'Cloudflare Web Analytics', 'Cloudflare, Inc.', $us_dpf, 'analytics', 'https://www.cloudflare.com/privacypolicy/',
		'Misura visite e velocità delle pagine, senza cookie.', 'Measures visits and page speed, without cookies.',
		array( 'static.cloudflareinsights.com', 'cloudflareinsights.com' ), array() );

	$add( 'piwik-pro', 'Piwik PRO', 'Piwik PRO GmbH', array( 'DE', '' ), 'analytics', 'https://piwik.pro/privacy-policy/',
		'Misura le visite e il modo in cui vengono usate le pagine.', 'Measures visits and how pages are used.',
		array( 'piwik.pro' ), array( '_pk_id*' => '13 months', '_pk_ses*' => '30 minutes', 'stg_*' => '1 year' ) );

	$add( 'shinystat', 'ShinyStat', 'Triboo Data Analytics S.r.l.', array( 'IT', '' ), 'analytics', 'https://www.shinystat.com/it/informativa_privacy_generale.html',
		'Misura le visite al sito.', 'Measures visits to the site.', array( 'shinystat.com' ), array( 'SN_*' => '1 year' ), array( 'plugins' => array( 'shinystat-analytics/shinystat-analytics.php' ) ) );

	$add( 'statcounter', 'Statcounter', 'StatCounter Ltd.', array( 'IE', '' ), 'analytics', 'https://statcounter.com/about/legal/',
		'Conta le visite e riconosce chi ritorna.', 'Counts visits and recognises returning visitors.',
		array( 'statcounter.com' ), array( 'is_unique' => '2 years', 'sc_is_visitor_unique' => '2 years' ), array( 'inline' => array( 'sc_project' ) ) );

	$add( 'yandex-metrica', 'Yandex Metrica', 'Yandex LLC', array( 'RU', 'RU' ), 'analytics', 'https://yandex.com/legal/confidential/',
		'Misura le visite e registra le sessioni.', 'Measures visits and records sessions.',
		array( 'mc.yandex.ru', 'mc.yandex.com', 'mc.webvisor.org' ), array( '_ym_uid' => '1 year', '_ym_d' => '1 year', '_ym_isad' => '20 hours', '_ym_visorc' => '30 minutes' ), array( 'inline' => array( 'mc.yandex.ru/metrika' ) ) );

	$add( 'mixpanel', 'Mixpanel', 'Mixpanel, Inc.', $us_dpf, 'analytics', 'https://mixpanel.com/legal/privacy-policy/',
		'Analizza le azioni compiute nelle pagine.', 'Analyses actions taken on pages.',
		array( 'mxpnl.com', 'mixpanel.com' ), array( 'mp_*_mixpanel' => '1 year' ), array( 'inline' => array( 'mixpanel.init' ) ) );

	$add( 'amplitude', 'Amplitude', 'Amplitude, Inc.', $us_dpf, 'analytics', 'https://amplitude.com/privacy',
		'Analizza le azioni compiute nelle pagine.', 'Analyses actions taken on pages.',
		array( 'amplitude.com' ), array( 'AMP_*' => '1 year', 'amp_*' => '1 year' ), array( 'inline' => array( 'amplitude.init', 'amplitude.getInstance' ) ) );

	$add( 'fullstory', 'Fullstory', 'FullStory, Inc.', $us_dpf, 'analytics', 'https://www.fullstory.com/legal/privacy-policy/',
		'Registra le sessioni di navigazione.', 'Records browsing sessions.',
		array( 'fullstory.com' ), array( 'fs_uid' => '1 year', 'fs_lua' => '30 minutes' ), array( 'inline' => array( '_fs_org' ) ) );

	$add( 'mouseflow', 'Mouseflow', 'Mouseflow ApS', array( 'DK', 'US', true ), 'analytics', 'https://mouseflow.com/legal/visitor/privacy-policy/',
		'Crea mappe di calore e registra le sessioni.', 'Creates heatmaps and records sessions.',
		array( 'mouseflow.com' ), array( 'mf_*' => '90 days', 'mf_user' => '90 days' ), array( 'inline' => array( '_mfq' ) ) );

	$add( 'crazy-egg', 'Crazy Egg', 'Crazy Egg, Inc.', $us, 'analytics', 'https://www.crazyegg.com/privacy',
		'Crea mappe di calore e prova versioni diverse delle pagine.', 'Creates heatmaps and tests page variants.',
		array( 'script.crazyegg.com', 'crazyegg.com' ), array( '_ce.s' => '1 year', '_CEFT' => '1 year', 'cebs' => 'session', 'cebsp_' => 'session' ) );

	$add( 'lucky-orange', 'Lucky Orange', 'Lucky Orange LLC', $us, 'analytics', 'https://www.luckyorange.com/legal/privacy-policy',
		'Crea mappe di calore e registra le sessioni.', 'Creates heatmaps and records sessions.',
		array( 'luckyorange.com', 'luckyorange.net' ), array( '_lo_uid' => '2 years', '_lo_v' => '1 year', '__lotl' => '180 days' ) );

	$add( 'smartlook', 'Smartlook', 'Smartlook.com, s.r.o. (Cisco)', array( 'CZ', '' ), 'analytics', 'https://help.smartlook.com/docs/privacy-policy',
		'Registra le sessioni di navigazione.', 'Records browsing sessions.',
		array( 'smartlook.com', 'smartlook.cloud' ), array( 'SL_C_*' => '13 months', 'local:SL_*' => 'persistent' ), array( 'inline' => array( 'smartlook(' ) ) );

	$add( 'vwo', 'VWO', 'Wingify Software Pvt. Ltd.', array( 'IN', 'US', true ), 'analytics', 'https://vwo.com/privacy-policy/',
		'Prova versioni diverse delle pagine e ne misura i risultati.', 'Tests page variants and measures results.',
		array( 'visualwebsiteoptimizer.com' ), array( '_vwo_uuid*' => '1 year', '_vis_opt_*' => '100 days', '_vwo_ds' => '30 days', '_vwo_sn' => '30 minutes' ), array( 'inline' => array( '_vwo_code' ) ) );

	$add( 'optimizely', 'Optimizely', 'Optimizely North America Inc.', $us_dpf, 'analytics', 'https://www.optimizely.com/legal/privacy-policy/',
		'Prova versioni diverse delle pagine e ne misura i risultati.', 'Tests page variants and measures results.',
		array( 'optimizely.com' ), array( 'optimizelyEndUserId' => '6 months', 'optimizelySession' => 'session' ) );

	$add( 'ab-tasty', 'AB Tasty', 'AB Tasty SAS', array( 'FR', '' ), 'analytics', 'https://www.abtasty.com/privacy-policy/',
		'Prova versioni diverse delle pagine e ne misura i risultati.', 'Tests page variants and measures results.',
		array( 'abtasty.com' ), array( 'ABTasty' => '13 months', 'ABTastySession' => '30 minutes' ) );

	$add( 'segment', 'Segment', 'Twilio Ireland Ltd.', $ie_us, 'analytics', 'https://www.twilio.com/en-us/legal/privacy',
		'Raccoglie i dati di navigazione e li invia agli strumenti collegati.', 'Collects browsing data and forwards it to connected tools.',
		array( 'cdn.segment.com', 'api.segment.io', 'segmentapis.com' ), array( 'ajs_anonymous_id' => '1 year', 'ajs_user_id' => '1 year' ), array( 'inline' => array( 'analytics.SNIPPET_VERSION' ) ) );

	$add( 'new-relic', 'New Relic', 'New Relic, Inc.', $us_dpf, 'analytics', 'https://newrelic.com/termsandconditions/privacy',
		'Controlla velocità ed errori delle pagine.', 'Monitors page speed and errors.',
		array( 'js-agent.newrelic.com', 'bam.nr-data.net', 'bam.eu01.nr-data.net' ), array( 'JSESSIONID' => 'session', 'local:NRBA_SESSION' => '4 hours' ), array( 'inline' => array( 'NREUM' ) ) );

	$add( 'sentry', 'Sentry', 'Functional Software, Inc.', $us_dpf, 'analytics', 'https://sentry.io/privacy/',
		'Segnala gli errori tecnici delle pagine.', 'Reports technical errors on pages.',
		array( 'sentry-cdn.com', 'sentry.io' ), array( 'session:sentryReplaySession' => 'session' ) );

	$add( 'chartbeat', 'Chartbeat', 'Chartbeat, Inc.', $us_dpf, 'analytics', 'https://chartbeat.com/privacy/',
		'Misura in tempo reale quali articoli vengono letti e per quanto tempo.', 'Measures in real time which articles are read and for how long.',
		array( 'chartbeat.com', 'chartbeat.net' ),
		array( '_cb' => '13 months', '_chartbeat2' => '13 months', '_cb_svref' => '30 minutes' ),
		array( 'inline' => array( '_sf_async_config' ) ) );

	$add( 'comscore', 'Comscore', 'Comscore, Inc.', $us_dpf, 'analytics', 'https://www.comscore.com/privacy-policy',
		'Misura il pubblico del sito e lo confronta con quello di altri siti.', 'Measures the audience of the site and compares it with other sites.',
		array( 'scorecardresearch.com' ),
		array( '_scor_uid' => '13 months', 'UID' => '13 months', 'XID' => '13 months' ),
		array( 'inline' => array( '_comscore' ) ) );

	$add( 'posthog', 'PostHog', 'PostHog, Inc.', $us_dpf, 'analytics', 'https://posthog.com/privacy',
		'Analizza le azioni compiute nelle pagine e può registrare le sessioni.', 'Analyses actions taken on pages and can record sessions.',
		array( 'posthog.com' ),
		array( 'ph_*_posthog' => '1 year', 'local:ph_*_posthog' => 'persistent' ),
		array( 'inline' => array( 'posthog.init' ), 'verified' => true ) );

	$add( 'heap', 'Heap', 'Heap Inc. (Contentsquare)', $us, 'analytics', 'https://www.heap.io/privacy',
		'Analizza le azioni compiute nelle pagine.', 'Analyses actions taken on pages.',
		array( 'heap-api.com', 'heapanalytics.com' ),
		array( '_hp5_event_props.*' => '13 months', '_hp5_let.*' => '13 months', '_hp5_meta.*' => '13 months', '_hp2_id.*' => '13 months', '_hp2_ses_props.*' => '30 minutes' ),
		array( 'inline' => array( 'heap.load' ) ) );

	$add( 'umami', 'Umami', 'Umami Software, Inc.', $us, 'analytics', 'https://umami.is/privacy',
		'Conta le visite in forma aggregata, senza cookie.', 'Counts visits in aggregate, without cookies.',
		array( 'cloud.umami.is', 'gateway.umami.is' ), array(), array( 'verified' => true ) );

	$add( 'simple-analytics', 'Simple Analytics', 'Simple Analytics B.V.', array( 'NL', '' ), 'analytics', 'https://www.simpleanalytics.com/privacy-policy',
		'Conta le visite in forma aggregata, senza cookie.', 'Counts visits in aggregate, without cookies.',
		array( 'simpleanalyticscdn.com' ), array(), array( 'inline' => array( 'sa_settings' ) ) );

	$add( 'adobe-analytics', 'Adobe Analytics', 'Adobe Systems Software Ireland Ltd.', $ie_us, 'analytics', 'https://www.adobe.com/privacy/policy.html',
		'Misura le visite e il modo in cui vengono usate le pagine.', 'Measures visits and how pages are used.',
		array( 'assets.adobedtm.com', 'omtrdc.net', '2o7.net', 'demdex.net', 'adobedc.net' ),
		array( 's_ecid' => '13 months', 's_cc' => 'session', 's_sq' => 'session', 's_vi' => '2 years', 's_fid' => '2 years', 'AMCV_*' => '13 months', 'AMCVS_*' => 'session', 'demdex' => '180 days' ) );

	$add( 'marfeel', 'Marfeel', 'Marfeel Solutions, S.L.', array( 'ES', '' ), 'analytics', 'https://www.marfeel.com/privacy/marfeel-and-data-protection',
		'Misura quali articoli vengono letti e quanto spesso tornano i lettori.', 'Measures which articles are read and how often readers return.',
		array( 'mrf.io', 'newsroom.bi' ),
		array( 'compass_uid' => '180 days', 'compass_sid' => 'session', 'compass_rfv_*' => '180 days', '_nrbi' => '180 days', '_nrbic' => 'session', '___m_rec' => 'session', 'local:marfeel-sdk-*' => 'persistent' ),
		array( 'inline' => array( 'sdk.mrf.io' ) ) );

	$add( 'piano-analytics', 'Piano Analytics', 'Piano Software Inc.', $us, 'analytics', 'https://www.piano.io/legal/privacy-policy',
		'Misura le visite e il modo in cui vengono usate le pagine.', 'Measures visits and how pages are used.',
		array( 'aticdn.net', 'pa-cd.com' ),
		array( '_pcid' => '13 months', '_pctx' => '13 months', '_pprv' => '13 months', 'pa_user' => '13 months', 'atid' => '13 months', 'atidx' => '13 months', 'idrxvr' => '13 months' ),
		array( 'inline' => array( 'piano-analytics.js' ), 'verified' => true ) );

	/* ───────── Advertising ───────── */

	$add( 'google-ads', 'Google Ads', 'Google Ireland Ltd.', $ie_us, 'marketing', 'https://policies.google.com/technologies/ads',
		'Mostra annunci in base agli interessi e misura gli acquisti che ne derivano.', 'Shows interest-based ads and measures resulting purchases.',
		array( 'googletagmanager.com/gtag/js?id=AW-', 'googletagmanager.com/gtm.js?id=AW-', 'googletagmanager.com/gtm.js?id=DC-', 'googletagmanager.com/gtag/js?id=DC-', 'googleadservices.com', 'googleads.g.doubleclick.net', 'doubleclick.net', 'google.*/pagead', 'google.*/ads/ga-audiences', 'google.*/ccm/' ),
		array( '_gcl_*' => '90 days', 'IDE' => '13 months', 'NID' => '6 months', 'test_cookie' => '15 minutes' ),
		array( 'inline' => array( "gtag('config', 'AW-", "gtag('config','AW-", 'gtag("config", "AW-', 'gtag("config","AW-', 'google_conversion_id', "gtag('event', 'conversion'", "gtag('event','conversion'" ), 'plugins' => array( 'google-listings-and-ads/google-listings-and-ads.php' ), 'google' => true, 'verified' => true ) );

	$add( 'google-adsense', 'Google AdSense', 'Google Ireland Ltd.', $ie_us, 'marketing', 'https://policies.google.com/technologies/ads',
		'Mostra annunci pubblicitari nelle pagine.', 'Displays ads on pages.',
		array( 'pagead2.googlesyndication.com/pagead/js', 'googlesyndication.com', 'adservice.google.*', 'googletagservices.com', 'fundingchoicesmessages.google.com' ),
		array( '__gads' => '13 months', '__gpi' => '13 months', '__eoi' => '6 months', 'IDE' => '13 months' ),
		array( 'inline' => array( 'adsbygoogle' ), 'plugins' => array( 'advanced-ads/advanced-ads.php', 'ad-inserter/ad-inserter.php' ), 'shares' => array( 'google-ads' => array( 'googleads.g.doubleclick.net', 'doubleclick.net' ) ), 'google' => true ) );

	$add( 'google-ad-manager', 'Google Ad Manager', 'Google Ireland Ltd.', $ie_us, 'marketing', 'https://policies.google.com/technologies/ads',
		'Mostra annunci pubblicitari nelle pagine e ne misura i risultati.', 'Displays ads on pages and measures results.',
		array( 'securepubads.g.doubleclick.net', 'googletagservices.com/tag/js', 'pagead2.googlesyndication.com/tag/js/gpt.js' ),
		array( '__gads' => '13 months', '__gpi' => '13 months', '__eoi' => '6 months', 'test_cookie' => '15 minutes' ),
		array( 'inline' => array( 'googletag.cmd' ), 'google' => true,
			'shares' => array(
				'google-adsense' => array( 'googlesyndication.com', 'googletagservices.com', 'adservice.google.*' ),
				'google-ads'     => array( 'googleads.g.doubleclick.net', 'doubleclick.net' ),
			), 'verified' => true ) );

	$add( 'meta-pixel', 'Pixel di Meta', 'Meta Platforms Ireland Ltd.', $ie_us, 'marketing', $meta,
		'Misura gli annunci su Facebook e Instagram e li mostra a chi ha visitato il sito.', 'Measures ads on Facebook and Instagram and shows them to people who visited the site.',
		array( 'connect.facebook.net/signals', 'connect.facebook.net/*/fbevents.js', 'facebook.com/tr' ),
		array( '_fbp' => '90 days', '_fbc' => '90 days', 'fr' => '90 days', 'local:lastExternalReferrer*' => 'persistent' ),
		array( 'name_en' => 'Meta pixel', 'inline' => array( 'fbq(', 'fbevents.js' ), 'plugins' => array( 'official-facebook-pixel/facebook-for-wordpress.php', 'facebook-for-woocommerce/facebook-for-woocommerce.php', 'pixelyoursite/facebook-pixel-master.php' ) ) );

	$add( 'microsoft-ads', 'Microsoft Advertising', 'Microsoft Ireland Operations Ltd.', $ie_us, 'marketing', $ms,
		'Misura gli annunci sulla rete Microsoft e li mostra a chi ha visitato il sito.', 'Measures ads on the Microsoft network and shows them to people who visited the site.',
		array( 'bat.bing.com', 'bat.bing.net' ), array( '_uetsid' => '1 day', '_uetvid' => '13 months', 'MUID' => '13 months' ), array( 'inline' => array( 'bat.bing.com', 'window.uetq' ) ) );

	$add( 'linkedin-insight', 'LinkedIn Insight Tag', 'LinkedIn Ireland Unlimited Company', $ie_us, 'marketing', 'https://www.linkedin.com/legal/privacy-policy',
		'Misura gli annunci su LinkedIn e li mostra a chi ha visitato il sito.', 'Measures ads on LinkedIn and shows them to people who visited the site.',
		array( 'snap.licdn.com', 'px.ads.linkedin.com', 'dc.ads.linkedin.com' ),
		array( 'bcookie' => '1 year', 'li_gc' => '6 months', 'lidc' => '24 hours', 'li_fat_id' => '30 days', 'li_sugr' => '90 days', 'UserMatchHistory' => '30 days', 'AnalyticsSyncHistory' => '30 days' ),
		array( 'inline' => array( '_linkedin_partner_id', '_linkedin_data_partner_ids' ), 'verified' => true ) );

	$add( 'tiktok-pixel', 'Pixel di TikTok', 'TikTok Technology Ltd.', array( 'IE', 'CN' ), 'marketing', 'https://www.tiktok.com/legal/page/eea/privacy-policy/it',
		'Misura gli annunci su TikTok e li mostra a chi ha visitato il sito.', 'Measures ads on TikTok and shows them to people who visited the site.',
		array( 'analytics.tiktok.com' ), array( '_ttp' => '13 months', 'ttcsid*' => '13 months', 'ttclid' => '13 months' ),
		array( 'name_en' => 'TikTok pixel', 'inline' => array( 'TiktokAnalyticsObject', 'ttq.load' ), 'plugins' => array( 'tiktok-for-business/tiktok-for-woocommerce.php' ), 'verified' => true ) );

	$add( 'pinterest-tag', 'Tag di Pinterest', 'Pinterest Europe Ltd.', $ie_us, 'marketing', 'https://policy.pinterest.com/privacy-policy',
		'Misura gli annunci su Pinterest e li mostra a chi ha visitato il sito.', 'Measures ads on Pinterest and shows them to people who visited the site.',
		array( 's.pinimg.com/ct', 'ct.pinterest.com' ), array( '_pin_unauth' => '1 year', '_pinterest_ct*' => '1 year', '_epik' => '1 year', '_derived_epik' => '1 year', '_routing_id' => '1 year' ),
		array( 'name_en' => 'Pinterest tag', 'inline' => array( 'pintrk(' ), 'plugins' => array( 'pinterest-for-woocommerce/pinterest-for-woocommerce.php' ), 'verified' => true ) );

	$add( 'x-ads', 'Pixel di X', 'X Internet Unlimited Company', $ie_us, 'marketing', 'https://x.com/privacy',
		'Misura gli annunci su X e li mostra a chi ha visitato il sito.', 'Measures ads on X and shows them to people who visited the site.',
		array( 'static.ads-twitter.com', 'analytics.twitter.com', 't.co/i/adsct', 't.co/1/i/adsct' ), array( 'muc_ads' => '2 years', 'guest_id_ads' => '2 years', 'personalization_id' => '2 years', '_twclid' => '30 days' ), array( 'name_en' => 'X pixel', 'inline' => array( 'twq(' ) ) );

	$add( 'snap-pixel', 'Snap Pixel', 'Snap B.V.', array( 'NL', 'US', true ), 'marketing', 'https://values.snap.com/privacy/privacy-policy',
		'Misura gli annunci su Snapchat e li mostra a chi ha visitato il sito.', 'Measures ads on Snapchat and shows them to people who visited the site.',
		array( 'sc-static.net', 'tr.snapchat.com' ), array( '_scid' => '13 months', '_scid_r' => '13 months', 'sc_at' => '1 year' ), array( 'inline' => array( 'snaptr(' ) ) );

	$add( 'reddit-pixel', 'Reddit Pixel', 'Reddit Netherlands B.V.', array( 'NL', 'US', true ), 'marketing', 'https://www.reddit.com/policies/privacy-policy',
		'Misura gli annunci su Reddit.', 'Measures ads on Reddit.', array( 'redditstatic.com/ads', 'alb.reddit.com', 'pixel-config.reddit.com', 'ads.reddit.com' ), array( '_rdt_uuid' => '90 days' ), array( 'inline' => array( 'rdt(' ) ) );

	$add( 'quora-pixel', 'Quora Pixel', 'Quora, Inc.', $us, 'marketing', 'https://www.quora.com/about/privacy',
		'Misura gli annunci su Quora.', 'Measures ads on Quora.', array( 'a.quora.com', 'q.quora.com' ), array( 'm-b' => '2 years' ), array( 'inline' => array( 'qp(\'init\'' ) ) );

	$add( 'criteo', 'Criteo', 'Criteo S.A.', array( 'FR', '' ), 'marketing', 'https://www.criteo.com/privacy/',
		'Mostra annunci personalizzati a chi ha visitato il sito.', 'Shows personalised ads to people who visited the site.',
		array( 'criteo.com', 'criteo.net' ), array( 'cto_bundle' => '13 months', 'uid' => '13 months', 'cto_*' => '13 months' ), array( 'inline' => array( 'criteo_q' ) ) );

	$add( 'taboola', 'Taboola', 'Taboola, Inc.', $us_dpf, 'marketing', 'https://www.taboola.com/policies/privacy-policy',
		'Mostra contenuti sponsorizzati e ne misura i risultati.', 'Shows sponsored content and measures results.',
		array( 'taboola.com' ), array( 't_gid' => '1 year', 't_pt_gid' => '1 year', 'local:taboola*' => 'persistent' ), array( 'inline' => array( '_taboola', '_tfa.push' ) ) );

	$add( 'outbrain', 'Outbrain', 'Outbrain Inc.', $us, 'marketing', 'https://www.outbrain.com/privacy/',
		'Mostra contenuti sponsorizzati e ne misura i risultati.', 'Shows sponsored content and measures results.',
		array( 'outbrain.com' ), array( 'obuid' => '3 months', 'outbrain_cid_fetch' => '5 minutes' ), array( 'inline' => array( 'obApi(' ) ) );

	$add( 'amazon-ads', 'Amazon Ads', 'Amazon Europe Core S.à r.l.', array( 'LU', 'US', true ), 'marketing', 'https://www.amazon.it/gp/help/customer/display.html?nodeId=GX7NJQ4ZB8MHFRNJ',
		'Mostra annunci di Amazon e ne misura i risultati.', 'Shows Amazon ads and measures results.',
		array( 'amazon-adsystem.com' ), array( 'ad-id' => '9 months', 'ad-privacy' => '5 years', 'amzn_consent' => '28 days' ), array( 'inline' => array( 'amzn("addTag"', 'amznConsent(' ) ) );

	$add( 'adroll', 'AdRoll', 'NextRoll, Inc.', $us, 'marketing', 'https://www.nextroll.com/privacy',
		'Mostra annunci personalizzati a chi ha visitato il sito.', 'Shows personalised ads to people who visited the site.',
		array( 'adroll.com' ), array( '__adroll*' => '13 months', '__ar_v4' => '1 year' ), array( 'inline' => array( 'adroll_adv_id' ) ) );

	$add( 'awin', 'Awin', 'Awin AG', array( 'DE', '' ), 'marketing', 'https://www.awin.com/gb/privacy',
		'Riconosce gli acquisti arrivati da un sito affiliato.', 'Recognises purchases that come from an affiliate site.',
		array( 'dwin1.com', 'awin1.com', 'zenaps.com' ), array( '_aw_m_*' => '30 days', '_aw_sn_*' => '1 year', 'bId' => '1 year' ), array( 'inline' => array( 'AWIN.Tracking' ), 'plugins' => array( 'awin-advertiser-tracking/awin-advertiser-tracking.php' ) ) );

	$add( 'tradedoubler', 'Tradedoubler', 'Tradedoubler AB', array( 'SE', '' ), 'marketing', 'https://www.tradedoubler.com/en/privacy-policy/',
		'Riconosce gli acquisti arrivati da un sito affiliato.', 'Recognises purchases that come from an affiliate site.',
		array( 'tradedoubler.com' ), array( 'tduid' => '1 year', 'TD_*' => '1 year' ), array( 'inline' => array( 'TDConversionObject', 'tdconv(' ) ) );

	$add( 'teads', 'Teads', 'Teads UK Limited', array( 'GB', 'US', true ), 'marketing', 'https://privacy-policy.teads.com/',
		'Misura gli annunci di Teads.', 'Measures Teads ads.',
		array( 'teads.tv' ), array( 'tfpvi' => '90 days', 'tfpai' => '30 days', 'tfpsi' => '30 minutes' ), array( 'inline' => array( 'teads_buyer_pixel_id', 'teads_adv_id' ) ) );

	$add( 'the-trade-desk', 'The Trade Desk', 'The Trade Desk, Inc.', $us_dpf, 'marketing', 'https://www.thetradedesk.com/legal/privacy',
		'Mostra annunci in base agli interessi e ne misura i risultati.', 'Shows interest-based ads and measures results.',
		array( 'adsrvr.org' ), array( 'TDID' => '1 year' ), array( 'inline' => array( 'ttdConversionEvents' ) ) );

	$add( 'spotify-ads', 'Spotify Ad Analytics', 'Spotify AB', array( 'SE', 'US' ), 'marketing', 'https://www.spotify.com/legal/privacy-policy/',
		'Misura gli annunci su Spotify.', 'Measures ads on Spotify.',
		array( 'pixel.byspotify.com', 'pixels.spotify.com' ), array( '__spdt' => '1 year' ), array( 'inline' => array( 'spdt-capture' ) ) );

	$add( 'addtoany', 'AddToAny', 'AddToAny LLC', $us, 'functional', 'https://www.addtoany.com/privacy',
		'Mostra i pulsanti per condividere le pagine.', 'Shows buttons for sharing pages.',
		array( 'static.addtoany.com', 'addtoany.com' ), array( '__cf_bm' => '30 minutes' ), array( 'plugins' => array( 'add-to-any/add-to-any.php' ) ) );

	$add( 'sharethis', 'ShareThis', 'Predactiv, Inc.', $us_dpf, 'marketing', 'https://sharethis.com/privacy/',
		'Mostra pulsanti di condivisione e raccoglie dati per la pubblicità.', 'Shows share buttons and collects data for advertising.',
		array( 'sharethis.com' ), array( '__stid' => '13 months', '__stidv' => '13 months', 'fpestid' => '13 months' ), array( 'plugins' => array( 'sharethis-share-buttons/sharethis-share-buttons.php' ) ) );

	/* ───────── Video and audio ───────── */

	$add( 'youtube', 'YouTube', 'Google Ireland Ltd.', $ie_us, 'marketing', $google,
		'Mostra video ospitati su YouTube, che può usare i dati anche per la pubblicità.', 'Shows videos hosted on YouTube, which may also use the data for advertising.',
		array( 'youtube.com', 'youtube-nocookie.com', 'youtu.be', 'ytimg.com', 'googlevideo.com' ),
		array( 'YSC' => 'session', 'VISITOR_INFO1_LIVE' => '6 months', '__Secure-YNID' => '6 months', 'VISITOR_PRIVACY_METADATA' => '6 months', 'local:yt-*' => 'persistent', 'local:yt.*' => 'persistent' ),
		array( 'embed' => true, 'verified' => true ) );

	$add( 'vimeo', 'Vimeo', 'Vimeo.com, Inc.', $us_dpf, 'functional', 'https://vimeo.com/legal/privacy',
		'Mostra video ospitati su Vimeo.', 'Shows videos hosted on Vimeo.',
		array( 'player.vimeo.com', 'vimeo.com', 'vimeocdn.com' ),
		array( 'vuid' => '2 years', 'player' => '1 year', 'flags' => '1 year', '__cf_bm' => '30 minutes', '_cfuvid' => 'session', 'player_clearance' => '7 days', 'cf_clearance' => '1 year' ),
		array( 'embed' => true, 'verified' => true ) );

	$add( 'dailymotion', 'Dailymotion', 'Dailymotion S.A.', array( 'FR', 'US', true ), 'marketing', 'https://legal.dailymotion.com/en/privacy-policy/',
		'Mostra video ospitati su Dailymotion, anche con pubblicità.', 'Shows videos hosted on Dailymotion, which may include ads.',
		array( 'dailymotion.com', 'dai.ly', 'dmcdn.net' ), array( 'v1st' => '13 months', 'dmvk' => 'session', 'ts' => '13 months' ), array( 'embed' => true ) );

	$add( 'wistia', 'Wistia', 'Wistia, Inc.', $us_dpf, 'functional', 'https://wistia.com/privacy',
		'Mostra video e ne misura le visualizzazioni.', 'Shows videos and measures views.',
		array( 'wistia.com', 'wistia.net' ), array( 'local:wistia*' => 'persistent' ), array( 'embed' => true ) );

	$add( 'twitch', 'Twitch', 'Twitch Interactive, Inc.', $us, 'marketing', 'https://www.twitch.tv/p/legal/privacy-notice/',
		'Mostra dirette e video ospitati su Twitch.', 'Shows live streams and videos hosted on Twitch.',
		array( 'player.twitch.tv', 'embed.twitch.tv', 'clips.twitch.tv' ), array( 'unique_id' => '1 year', 'server_session_id' => 'session' ), array( 'embed' => true ) );

	$add( 'spotify', 'Spotify', 'Spotify AB', array( 'SE', 'US' ), 'functional', 'https://www.spotify.com/privacy',
		'Riproduce musica e podcast ospitati su Spotify.', 'Plays music and podcasts hosted on Spotify.',
		array( 'open.spotify.com', 'embed.spotify.com', 'spotifycdn.com' ), array( 'sp_t' => '1 year', 'sp_landing' => '1 day' ), array( 'embed' => true ) );

	$add( 'soundcloud', 'SoundCloud', 'SoundCloud Global Ltd. & Co. KG', array( 'DE', 'US' ), 'functional', 'https://soundcloud.com/pages/privacy',
		'Riproduce brani ospitati su SoundCloud.', 'Plays tracks hosted on SoundCloud.',
		array( 'w.soundcloud.com', 'soundcloud.com', 'sndcdn.com' ), array( 'sc_anonymous_id' => '10 years' ), array( 'embed' => true ) );

	$add( 'mixcloud', 'Mixcloud', 'Mixcloud Ltd.', array( 'GB', '' ), 'functional', 'https://www.mixcloud.com/privacy/',
		'Riproduce audio ospitato su Mixcloud.', 'Plays audio hosted on Mixcloud.', array( 'mixcloud.com' ), array(), array( 'embed' => true ) );

	/* ───────── Maps ───────── */

	$add( 'google-maps', 'Google Maps', 'Google Ireland Ltd.', $ie_us, 'functional', $google,
		'Mostra mappe interattive.', 'Shows interactive maps.',
		array( 'maps.google.*', 'google.*/maps', 'maps.googleapis.com', 'maps.gstatic.com' ),
		array( 'NID' => '6 months', 'local:_c;;i' => 'persistent' ),
		array( 'embed' => true, 'inline' => array( 'new google.maps.', 'google.maps.event' ), 'plugins' => array( 'wp-google-maps/wpGoogleMaps.php', 'wp-google-map-plugin/wp-google-map-plugin.php' ) ) );

	$add( 'openstreetmap', 'OpenStreetMap', 'OpenStreetMap Foundation', array( 'GB', '' ), 'functional', 'https://osmfoundation.org/wiki/Privacy_Policy',
		'Mostra mappe interattive.', 'Shows interactive maps.', array( 'openstreetmap.org', 'openstreetmap.fr' ), array( '_osm_*' => '10 years' ), array( 'embed' => true ) );

	$add( 'mapbox', 'Mapbox', 'Mapbox, Inc.', $us_dpf, 'functional', 'https://www.mapbox.com/legal/privacy',
		'Mostra mappe interattive.', 'Shows interactive maps.', array( 'mapbox.com' ), array( 'local:mapbox.eventData*' => 'persistent' ), array( 'embed' => true, 'inline' => array( 'mapboxgl.accessToken' ) ) );

	$add( 'bing-maps', 'Bing Maps', 'Microsoft Ireland Operations Ltd.', $ie_us, 'functional', $ms,
		'Mostra mappe interattive.', 'Shows interactive maps.', array( 'bing.com/maps', 'dev.virtualearth.net' ), array( 'MUID' => '13 months' ), array( 'embed' => true ) );

	/* ───────── Fonts, icons and code libraries ───────── */

	$add( 'google-fonts', 'Google Fonts', 'Google Ireland Ltd.', $ie_us, 'functional', 'https://developers.google.com/fonts/faq/privacy',
		'Mostra i caratteri tipografici scaricandoli dai server di Google, che riceve l’indirizzo IP.', 'Displays typefaces downloaded from Google’s servers, which receive the IP address.',
		array( 'fonts.googleapis.com', 'fonts.gstatic.com' ), array() );

	$add( 'google-libraries', 'Google Hosted Libraries', 'Google Ireland Ltd.', $ie_us, 'necessary', $google,
		'Fornisce librerie di codice necessarie alle pagine. Non usa cookie, ma riceve l’indirizzo IP.', 'Provides code libraries that pages need. It uses no cookies, but receives the IP address.',
		array( 'ajax.googleapis.com' ), array() );

	$add( 'adobe-fonts', 'Adobe Fonts', 'Adobe Systems Software Ireland Ltd.', $ie_us, 'functional', 'https://www.adobe.com/privacy/policies/adobe-fonts.html',
		'Mostra i caratteri tipografici scaricandoli dai server di Adobe.', 'Displays typefaces downloaded from Adobe’s servers.',
		array( 'use.typekit.net', 'use.typekit.com', 'p.typekit.net' ), array(), array( 'inline' => array( 'Typekit.load' ) ) );

	$add( 'font-awesome', 'Font Awesome', 'Fonticons, Inc.', $us_dpf, 'functional', 'https://fontawesome.com/privacy',
		'Mostra le icone scaricandole dai server del fornitore.', 'Displays icons downloaded from the provider’s servers.',
		array( 'use.fontawesome.com', 'kit.fontawesome.com', 'ka-f.fontawesome.com', 'ka-p.fontawesome.com' ), array(), array( 'plugins' => array( 'font-awesome/index.php' ) ) );

	$add( 'bunny-fonts', 'Bunny Fonts', 'BunnyWay d.o.o.', array( 'SI', '' ), 'necessary', 'https://bunny.net/privacy',
		'Mostra i caratteri tipografici da server europei, senza cookie e senza conservare dati.', 'Displays typefaces from European servers, without cookies or data retention.',
		array( 'fonts.bunny.net' ), array() );

	$add( 'jsdelivr', 'jsDelivr', 'Volentio JSD Ltd.', array( 'GB', '' ), 'necessary', 'https://www.jsdelivr.com/terms/privacy-policy-jsdelivr-net',
		'Fornisce librerie di codice necessarie alle pagine. Non usa cookie, ma riceve l’indirizzo IP.', 'Provides code libraries that pages need. It uses no cookies, but receives the IP address.',
		array( 'cdn.jsdelivr.net' ), array() );

	$add( 'cdnjs', 'cdnjs', 'Cloudflare, Inc.', $us_dpf, 'necessary', 'https://www.cloudflare.com/privacypolicy/',
		'Fornisce librerie di codice necessarie alle pagine. Non usa cookie, ma riceve l’indirizzo IP.', 'Provides code libraries that pages need. It uses no cookies, but receives the IP address.',
		array( 'cdnjs.cloudflare.com' ), array() );

	$add( 'unpkg', 'UNPKG', 'UNPKG', $us, 'necessary', 'https://unpkg.com/',
		'Fornisce librerie di codice necessarie alle pagine. Non usa cookie, ma riceve l’indirizzo IP.', 'Provides code libraries that pages need. It uses no cookies, but receives the IP address.',
		array( 'unpkg.com' ), array() );

	$add( 'jquery-cdn', 'jQuery CDN', 'OpenJS Foundation', $us, 'necessary', 'https://openjsf.org/privacy',
		'Fornisce librerie di codice necessarie alle pagine. Non usa cookie, ma riceve l’indirizzo IP.', 'Provides code libraries that pages need. It uses no cookies, but receives the IP address.',
		array( 'code.jquery.com' ), array() );

	$add( 'cloudflare', 'Cloudflare', 'Cloudflare, Inc.', $us_dpf, 'necessary', 'https://www.cloudflare.com/privacypolicy/',
		'Protegge il sito dal traffico automatico e dagli attacchi.', 'Protects the site from automated traffic and attacks.',
		array( '/cdn-cgi/challenge-platform/' ), array( '__cf_bm' => '30 minutes', 'cf_clearance' => '1 year', '_cfuvid' => 'session', '__cflb' => '24 hours', '__cfruid' => 'session' ), array( 'verified' => true ) );

	/* ───────── Protection against spam ───────── */

	$add( 'recaptcha', 'Google reCAPTCHA', 'Google Ireland Ltd.', $ie_us, 'functional', $google,
		'Distingue le persone dai programmi automatici nei moduli, analizzando il comportamento sulla pagina.', 'Tells people from automated programs in forms by analysing behaviour on the page.',
		array( 'google.*/recaptcha', 'recaptcha.net', 'gstatic.com/recaptcha' ),
		array( '_GRECAPTCHA' => '6 months', 'local:_grecaptcha' => 'persistent', 'session:rc::*' => 'session', 'local:rc::*' => 'persistent' ),
		array( 'inline' => array( 'grecaptcha.ready', 'grecaptcha.execute', 'grecaptcha.render' ) ) );

	$add( 'hcaptcha', 'hCaptcha', 'Intuition Machines, Inc.', $us_dpf, 'functional', 'https://www.hcaptcha.com/privacy',
		'Distingue le persone dai programmi automatici nei moduli.', 'Tells people from automated programs in forms.',
		array( 'hcaptcha.com' ), array( 'hmt_id' => '30 days', '__cflb' => '30 minutes' ), array( 'plugins' => array( 'hcaptcha-for-forms-and-more/hcaptcha.php' ) ) );

	$add( 'turnstile', 'Cloudflare Turnstile', 'Cloudflare, Inc.', $us_dpf, 'functional', 'https://www.cloudflare.com/turnstile-privacy-policy/',
		'Distingue le persone dai programmi automatici nei moduli, da dati tecnici del browser. Cloudflare li usa anche per migliorare questo controllo.', 'Tells people from automated programs in forms, from technical data of the browser. Cloudflare also uses them to improve this check.',
		array( 'challenges.cloudflare.com' ), array( 'cf_clearance' => '30 minutes' ), array( 'plugins' => array( 'simple-cloudflare-turnstile/simple-cloudflare-turnstile.php' ) ) );

	$add( 'friendly-captcha', 'Friendly Captcha', 'Friendly Captcha GmbH', array( 'DE', '' ), 'necessary', 'https://friendlycaptcha.com/legal/privacy-end-users/',
		'Protegge i moduli dallo spam, senza cookie.', 'Protects forms from spam, without cookies.', array( 'friendlycaptcha.com', 'friendlycaptcha.eu' ), array() );

	$add( 'akismet', 'Akismet', 'Aut O’Mattic A8C Ireland Ltd.', $ie_us, 'necessary', 'https://automattic.com/privacy/',
		'Controlla che commenti e messaggi non siano spam.', 'Checks that comments and messages are not spam.', array(), array(),
		array( 'auto' => true, 'plugins' => array( 'akismet/akismet.php' ) ) );

	/* ───────── Chat and support ───────── */

	$add( 'tawk', 'tawk.to', 'tawk.to, Inc.', $us_dpf, 'functional', 'https://www.tawk.to/privacy-policy/',
		'Permette di chattare con chi gestisce il sito.', 'Lets visitors chat with the site’s staff.',
		array( 'embed.tawk.to', 'tawk.to' ), array( 'twk_idm_key' => 'session', 'TawkConnectionTime' => 'session', 'twk_uuid_*' => '6 months', 'local:twk_*' => 'persistent' ), array( 'inline' => array( 'Tawk_API' ), 'plugins' => array( 'tawkto-live-chat/tawkto.php' ) ) );

	$add( 'crisp', 'Crisp', 'Crisp IM SAS', array( 'FR', '' ), 'functional', 'https://crisp.chat/en/privacy/',
		'Permette di chattare con chi gestisce il sito.', 'Lets visitors chat with the site’s staff.',
		array( 'client.crisp.chat', 'crisp.chat' ), array( 'crisp-client*' => '6 months' ), array( 'inline' => array( 'CRISP_WEBSITE_ID' ), 'plugins' => array( 'crisp/crisp.php' ) ) );

	$add( 'intercom', 'Intercom', 'Intercom R&D Unlimited Company', $ie_us, 'functional', 'https://www.intercom.com/legal/privacy',
		'Permette di chattare con chi gestisce il sito.', 'Lets visitors chat with the site’s staff.',
		array( 'widget.intercom.io', 'intercom.io', 'intercomcdn.com' ), array( 'intercom-id-*' => '9 months', 'intercom-session-*' => '7 days', 'intercom-device-id-*' => '9 months' ), array( 'inline' => array( 'intercomSettings' ) ) );

	$add( 'zendesk', 'Zendesk', 'Zendesk, Inc.', $us_dpf, 'functional', 'https://www.zendesk.com/company/agreements-and-terms/privacy-notice/',
		'Permette di chattare e chiedere assistenza.', 'Lets visitors chat and ask for support.',
		array( 'static.zdassets.com', 'zopim.com', 'ekr.zdassets.com' ), array( '__zlcmid' => '1 year', 'local:ZD-*' => 'persistent' ), array( 'inline' => array( '$zopim' ) ) );

	$add( 'tidio', 'Tidio', 'Tidio LLC', $us_dpf, 'functional', 'https://www.tidio.com/privacy-policy/',
		'Permette di chattare con chi gestisce il sito.', 'Lets visitors chat with the site’s staff.',
		array( 'code.tidio.co', 'tidio.co', 'tidiochat.com' ), array( 'local:tidio_state_*' => 'persistent' ), array( 'plugins' => array( 'tidio-live-chat/tidio-elements.php' ) ) );

	$add( 'livechat', 'LiveChat', 'Text, Inc.', $us, 'functional', 'https://www.livechat.com/legal/privacy-policy/',
		'Permette di chattare con chi gestisce il sito.', 'Lets visitors chat with the site’s staff.',
		array( 'cdn.livechatinc.com', 'livechatinc.com' ), array( '__lc_cid' => '2 years', '__lc_cst' => '2 years' ), array( 'inline' => array( '__lc.license' ), 'plugins' => array( 'wp-live-chat-software-for-wordpress/livechat.php' ) ) );

	$add( 'smartsupp', 'Smartsupp', 'Smartsupp.com, s.r.o.', array( 'CZ', '' ), 'functional', 'https://www.smartsupp.com/help/privacy/',
		'Permette di chattare con chi gestisce il sito.', 'Lets visitors chat with the site’s staff.',
		array( 'smartsuppchat.com', 'smartsupp.com', 'smartsuppcdn.com' ), array( 'ssupp.*' => '6 months' ), array( 'inline' => array( '_smartsupp' ), 'plugins' => array( 'smartsupp-live-chat/smartsupp.php' ) ) );

	$add( 'drift', 'Drift', 'Salesloft, Inc.', $us_dpf, 'functional', 'https://www.salesloft.com/legal/privacy-notice',
		'Permette di chattare con chi gestisce il sito.', 'Lets visitors chat with the site’s staff.',
		array( 'js.driftt.com', 'driftt.com' ), array( 'driftt_aid' => '2 years', 'drift_aid' => '2 years' ) );

	$add( 'freshchat', 'Freshchat', 'Freshworks, Inc.', $us_dpf, 'functional', 'https://www.freshworks.com/privacy/',
		'Permette di chattare e chiedere assistenza.', 'Lets visitors chat and ask for support.',
		array( 'fw-cdn.com', 'wchat.freshchat.com', 'freshchat.com', 'widget.freshworks.com' ), array( '_fw_crm_v' => '1 year' ), array( 'inline' => array( 'fcWidget' ) ) );

	$add( 'jivochat', 'JivoChat', 'JivoSite Inc.', $us, 'functional', 'https://www.jivochat.com/',
		'Permette di chattare con chi gestisce il sito.', 'Lets visitors chat with the site’s staff.',
		array( 'code.jivosite.com', 'jivosite.com', 'jivochat.com' ), array( 'jv_*' => 'persistent' ) );

	$add( 'userlike', 'Userlike', 'Userlike UG', array( 'DE', '' ), 'functional', 'https://www.userlike.com/en/terms',
		'Permette di chattare con chi gestisce il sito.', 'Lets visitors chat with the site’s staff.',
		array( 'userlike.com', 'userlike-cdn-widgets.s3-eu-west-1.amazonaws.com' ), array( 'uslk_*' => '1 year' ) );

	$add( 'olark', 'Olark', 'Habla, Inc.', $us, 'functional', 'https://www.olark.com/privacy-policy',
		'Permette di chattare con chi gestisce il sito.', 'Lets visitors chat with the site’s staff.',
		array( 'olark.com' ), array( 'hblid' => '2 years', 'olfsk' => '2 years', 'wcsid' => 'session', '_okdetect' => 'session', '_okbk' => 'session', '_ok' => 'session', '_oklv' => 'session', '_okla' => 'session', '_okgid' => 'session', '_okac' => 'session', '_okck' => 'session' ), array( 'inline' => array( 'olark.identify' ) ) );

	$add( 'chatwoot', 'Chatwoot', 'Chatwoot Inc.', $us, 'functional', 'https://www.chatwoot.com/privacy-policy',
		'Permette di chattare con chi gestisce il sito.', 'Lets visitors chat with the site’s staff.',
		array( 'app.chatwoot.com', 'chatwoot.com' ), array( 'cw_conversation' => '1 year', 'cw_user_*' => '1 year', 'cw_snooze_campaigns_till' => '1 hour' ), array( 'inline' => array( 'chatwootSDK' ) ) );

	$add( 'landbot', 'Landbot', 'HELLO UMI, S.L.', array( 'ES', '' ), 'functional', 'https://landbot.io/privacy-policy',
		'Mostra un assistente che risponde ai visitatori.', 'Shows an assistant that answers visitors.',
		array( 'landbot.io', 'storage.googleapis.com/landbot.' ), array(), array( 'inline' => array( 'new Landbot.' ) ) );

	$add( 'gorgias', 'Gorgias', 'Gorgias Inc.', $us, 'functional', 'https://www.gorgias.com/legal/privacy',
		'Permette di chattare e chiedere assistenza.', 'Lets visitors chat and ask for support.',
		array( 'gorgias.chat', 'gorgias.io', 'gorgias.work' ), array( 'local:gorgias*' => 'persistent' ), array( 'inline' => array( 'GorgiasChat' ) ) );

	$add( 'brevo-conversations', 'Brevo Conversations', 'Sendinblue SAS', array( 'FR', '' ), 'functional', 'https://www.brevo.com/legal/privacypolicy/',
		'Permette di chattare con chi gestisce il sito.', 'Lets visitors chat with the site’s staff.',
		array( 'conversations-widget.brevo.com', 'conversations-widget.sendinblue.com' ), array( 'local:BrevoConversations.*' => 'persistent' ), array( 'inline' => array( 'BrevoConversations', 'SibConversations' ) ) );

	/* ───────── Newsletter and marketing automation ───────── */

	$add( 'hubspot', 'HubSpot', 'HubSpot Ireland Ltd.', $ie_us, 'marketing', 'https://legal.hubspot.com/privacy-policy',
		'Collega le visite ai contatti raccolti con moduli e newsletter.', 'Links visits to contacts collected with forms and newsletters.',
		array( 'hs-scripts.com', 'hs-analytics.net', 'hsforms.net', 'hsforms.com', 'hscollectedforms.net', 'hsadspixel.net', 'hs-banner.com', 'hubspot.com', 'usemessages.com', 'hubspotfeedback.com' ),
		array( '__hstc' => '6 months', 'hubspotutk' => '6 months', '__hssc' => '30 minutes', '__hssrc' => 'session', 'messagesUtk' => '6 months', '__hs_*' => '6 months' ),
		array( 'plugins' => array( 'leadin/leadin.php' ), 'inline' => array( 'hbspt.forms.create', '_hsq.push' ), 'verified' => true ) );

	$add( 'mailchimp', 'Mailchimp', 'The Rocket Science Group LLC (Intuit)', $us_dpf, 'marketing', 'https://www.intuit.com/privacy/statement/',
		'Mostra moduli di iscrizione e collega le visite agli iscritti.', 'Shows sign-up forms and links visits to subscribers.',
		array( 'chimpstatic.com', 'list-manage.com', 'cdn-images.mailchimp.com' ), array( 'mc_landing_site' => '1 month', 'mailchimp_*' => '1 month', 'mcforms-*' => '1 year', 'MCPopupClosed' => '1 year', 'MCPopupSubscribed' => '1 year' ),
		array( 'plugins' => array( 'mailchimp-for-woocommerce/mailchimp-woocommerce.php' ), 'inline' => array( 'chimpstatic.com/mcjs-connected' ) ) );

	$add( 'klaviyo', 'Klaviyo', 'Klaviyo, Inc.', $us_dpf, 'marketing', 'https://www.klaviyo.com/legal/privacy/privacy-notice',
		'Collega visite e acquisti ai contatti della newsletter e mostra moduli di iscrizione.', 'Links visits and purchases to newsletter contacts and shows sign-up forms.',
		array( 'static.klaviyo.com', 'static-tracking.klaviyo.com', 'klaviyo.com' ), array( '__kla_id' => '2 years', '__kle_id' => '1 year', 'local:klaviyo*' => 'persistent' ), array( 'plugins' => array( 'klaviyo/klaviyo.php' ), 'inline' => array( '_learnq', 'klaviyo.push' ) ) );

	$add( 'brevo', 'Brevo', 'Sendinblue SAS', array( 'FR', '' ), 'marketing', 'https://www.brevo.com/legal/privacypolicy/',
		'Collega le visite ai contatti della newsletter e mostra moduli di iscrizione.', 'Links visits to newsletter contacts and shows sign-up forms.',
		array( 'sibautomation.com', 'cdn.brevo.com', 'sibforms.com' ), array( 'sib_cuid' => '6 months', 'uuid' => '6 months' ), array( 'plugins' => array( 'mailin/sendinblue.php', 'woocommerce-sendinblue-newsletter-subscription/woocommerce-sendinblue.php' ), 'inline' => array( 'sendinblue.track', 'window.Brevo' ) ) );

	$add( 'activecampaign', 'ActiveCampaign', 'ActiveCampaign, LLC', $us_dpf, 'marketing', 'https://www.activecampaign.com/legal/privacy-policy',
		'Collega le visite ai contatti della newsletter.', 'Links visits to newsletter contacts.',
		array( 'trackcmp.net', 'prism.app-us1.com', 'diffuser-cdn.app-us1.com', 'activehosted.com' ), array( 'prism_*' => '30 days', '_ac_*' => '30 days' ), array( 'plugins' => array( 'activecampaign-subscription-forms/activecampaign.php' ), 'inline' => array( 'visitorGlobalObjectAlias' ) ) );

	$add( 'mailerlite', 'MailerLite', 'MailerLite Ltd.', array( 'IE', '' ), 'marketing', 'https://www.mailerlite.com/legal/privacy-policy',
		'Mostra moduli di iscrizione alla newsletter e ne misura i risultati.', 'Shows newsletter sign-up forms and measures results.',
		array( 'mailerlite.com', 'mlcdn.com' ), array( 'mailerlite:*' => '1 year', 'local:mailerlite*' => 'persistent' ), array( 'plugins' => array( 'official-mailerlite-sign-up-forms/mailerlite.php' ) ) );

	$add( 'getresponse', 'GetResponse', 'GetResponse S.A.', array( 'PL', 'US', true ), 'marketing', 'https://www.getresponse.com/legal/privacy',
		'Mostra moduli di iscrizione e collega le visite agli iscritti.', 'Shows sign-up forms and links visits to subscribers.',
		array( 'getresponse.com', 'gr-cdn.com', 'gr-wcon.com' ), array( 'gaVisitorUuid' => '1 year', 'gr_*' => '1 year' ), array( 'plugins' => array( 'getresponse-integration/getresponse.php' ) ) );

	$add( 'omnisend', 'Omnisend', 'Omnisend UAB', array( 'LT', '' ), 'marketing', 'https://www.omnisend.com/privacy/',
		'Collega visite e acquisti ai contatti della newsletter.', 'Links visits and purchases to newsletter contacts.',
		array( 'omnisnippet1.com', 'omnisend.com', 'omnisrc.com', 'omnisendlink.com', 'soundestlink.com' ), array( 'omnisendSessionID' => '30 minutes', 'omnisendContactID' => '1 year', 'soundest*' => 'session' ), array( 'plugins' => array( 'omnisend/class-omnisend-core-bootstrap.php' ) ) );

	$add( 'kit', 'Kit', 'Kit, Inc.', $us_dpf, 'marketing', 'https://kit.com/privacy',
		'Mostra moduli di iscrizione alla newsletter.', 'Shows newsletter sign-up forms.',
		array( 'convertkit.com', 'ck.page', 'kit.com' ), array( 'ck_subscriber_id' => '1 year', 'ckid' => '1 year' ), array( 'plugins' => array( 'convertkit/wp-convertkit.php' ) ) );

	$add( 'mailup', 'MailUp', 'MailUp S.p.A.', array( 'IT', '' ), 'marketing', 'https://www.mailup.it/informativa-privacy/',
		'Collega le visite ai contatti della newsletter.', 'Links visits to newsletter contacts.', array( 'mailup.com', 'mailupclient.com' ), array() );

	$add( 'optinmonster', 'OptinMonster', 'Retyp, LLC', $us, 'marketing', 'https://optinmonster.com/privacy/',
		'Mostra popup e moduli di iscrizione.', 'Shows popups and sign-up forms.',
		array( 'a.optinmonster.com', 'omappapi.com', 'a.opmnstr.com', 'optnmstr.com' ), array( '_omappvp' => '11 years', '_omappvs' => '20 minutes', 'om-*' => '1 month' ), array( 'plugins' => array( 'optinmonster/optin-monster-wp-api.php' ) ) );

	$add( 'onesignal', 'OneSignal', 'OneSignal, Inc.', $us_dpf, 'marketing', 'https://onesignal.com/privacy_policy',
		'Invia notifiche al browser di chi le ha richieste.', 'Sends notifications to browsers that asked for them.',
		array( 'cdn.onesignal.com', 'onesignal.com' ), array( 'local:onesignal*' => 'persistent' ), array( 'plugins' => array( 'onesignal-free-web-push-notifications/onesignal.php' ), 'inline' => array( 'OneSignalDeferred', 'OneSignal.push' ) ) );

	/* ───────── Social content ───────── */

	$add( 'facebook', 'Facebook', 'Meta Platforms Ireland Ltd.', $ie_us, 'marketing', $meta,
		'Mostra post, video e pulsanti di Facebook.', 'Shows Facebook posts, videos and buttons.',
		array( 'connect.facebook.net', 'facebook.com', 'fbcdn.net' ), array( 'fr' => '90 days', 'datr' => '13 months', 'sb' => '13 months' ), array( 'embed' => true, 'inline' => array( 'FB.init', 'FB.XFBML' ) ) );

	$add( 'instagram', 'Instagram', 'Meta Platforms Ireland Ltd.', $ie_us, 'marketing', 'https://privacycenter.instagram.com/policy',
		'Mostra post e video di Instagram.', 'Shows Instagram posts and videos.',
		array( 'instagram.com', 'cdninstagram.com' ), array( 'mid' => '13 months', 'ig_did' => '13 months', 'csrftoken' => '13 months' ), array( 'embed' => true, 'notice' => true ) );

	$add( 'x', 'X (Twitter)', 'X Internet Unlimited Company', $ie_us, 'marketing', 'https://x.com/privacy',
		'Mostra post e pulsanti di X.', 'Shows X posts and buttons.',
		array( 'platform.twitter.com', 'platform.x.com', 'syndication.twitter.com', 'twimg.com' ), array( 'guest_id' => '13 months', 'local:__widgetsettings' => 'persistent' ), array( 'embed' => true, 'notice' => true ) );

	$add( 'tiktok', 'TikTok', 'TikTok Technology Ltd.', array( 'IE', 'CN' ), 'marketing', 'https://www.tiktok.com/legal/page/eea/privacy-policy/it',
		'Mostra video di TikTok.', 'Shows TikTok videos.', array( 'tiktok.com', 'tiktokcdn.com', 'ttwstatic.com' ), array( 'tt_webid*' => '1 year', 'ttwid' => '1 year', 'msToken' => '10 days' ), array( 'embed' => true, 'notice' => true ) );

	$add( 'pinterest', 'Pinterest', 'Pinterest Europe Ltd.', $ie_us, 'marketing', 'https://policy.pinterest.com/privacy-policy',
		'Mostra Pin e pulsanti di Pinterest.', 'Shows Pins and Pinterest buttons.', array( 'assets.pinterest.com', 'widgets.pinterest.com', 'pinimg.com', 'log.pinterest.com' ), array( '_pinterest_sess' => '1 year' ), array( 'embed' => true ) );

	$add( 'linkedin', 'LinkedIn', 'LinkedIn Ireland Unlimited Company', $ie_us, 'marketing', 'https://www.linkedin.com/legal/privacy-policy',
		'Mostra post e pulsanti di LinkedIn.', 'Shows LinkedIn posts and buttons.', array( 'platform.linkedin.com', 'linkedin.com/embed', 'badges.linkedin.com' ), array( 'bcookie' => '1 year', 'lidc' => '24 hours', 'li_gc' => '6 months' ), array( 'embed' => true, 'verified' => true ) );

	$add( 'reddit', 'Reddit', 'Reddit Netherlands B.V.', array( 'NL', 'US', true ), 'marketing', 'https://www.reddit.com/policies/privacy-policy',
		'Mostra discussioni di Reddit.', 'Shows Reddit threads.', array( 'embed.reddit.com', 'redditmedia.com' ), array( 'token_v2' => '1 day', 'loid' => '1 year' ), array( 'embed' => true, 'notice' => true ) );

	$add( 'disqus', 'Disqus', 'Disqus, Inc.', $us, 'marketing', 'https://help.disqus.com/en/articles/1717103-disqus-privacy-policy',
		'Gestisce i commenti e può usare i dati per la pubblicità.', 'Handles comments and may use the data for advertising.',
		array( 'disqus.com', 'disquscdn.com' ), array( 'disqus_unique' => '1 year', '__jid' => '30 minutes' ), array( 'embed' => true, 'inline' => array( 'disqus_config', 'disqus_shortname' ), 'plugins' => array( 'disqus-comment-system/disqus.php' ) ) );

	$add( 'gravatar', 'Gravatar', 'Aut O’Mattic A8C Ireland Ltd.', $ie_us, 'functional', 'https://automattic.com/privacy/',
		'Mostra l’immagine del profilo di chi commenta, ricavata da un codice calcolato sulla sua email.', 'Shows the profile picture of people who comment, based on a code calculated from their email.',
		array( 'gravatar.com' ), array() );

	/* ───────── Payments ───────── */

	$add( 'stripe', 'Stripe', 'Stripe Payments Europe, Ltd.', $ie_us, 'necessary', 'https://stripe.com/privacy',
		'Elabora i pagamenti con carta e previene le frodi.', 'Processes card payments and prevents fraud.',
		array( 'js.stripe.com', 'm.stripe.com', 'm.stripe.network', 'stripe.com' ), array( '__stripe_mid' => '1 year', '__stripe_sid' => '30 minutes', 'm' => '13 months' ), array( 'plugins' => array( 'woocommerce-gateway-stripe/woocommerce-gateway-stripe.php', 'woocommerce-payments/woocommerce-payments.php' ) ) );

	$add( 'paypal', 'PayPal', 'PayPal (Europe) S.à r.l. et Cie, S.C.A.', array( 'LU', 'US' ), 'necessary', 'https://www.paypal.com/webapps/mpp/ua/privacy-full',
		'Elabora i pagamenti e previene le frodi.', 'Processes payments and prevents fraud.',
		array( 'paypal.com', 'paypalobjects.com' ), array( 'ts' => '3 years', 'ts_c' => '3 years', 'tsrce' => '3 days', 'x-pp-s' => 'session', 'nsid' => 'session', 'l7_az' => '30 minutes', 'local:__paypal_storage__' => 'persistent' ), array( 'plugins' => array( 'woocommerce-paypal-payments/woocommerce-paypal-payments.php' ) ) );

	// Longer than the rule above, so paying still works: these only measure and advertise.
	$add( 'paypal-marketing', 'PayPal Marketing', 'PayPal (Europe) S.à r.l. et Cie, S.C.A.', array( 'LU', 'US' ), 'marketing', 'https://www.paypal.com/webapps/mpp/ua/privacy-full',
		'Misura le visite e mostra messaggi e offerte di PayPal.', 'Measures visits and shows messages and offers of PayPal.',
		array( 'paypal.com/tagmanager', 'paypalobjects.com/muse' ), array() );

	$add( 'klarna', 'Klarna', 'Klarna Bank AB', array( 'SE', '' ), 'necessary', 'https://www.klarna.com/international/privacy-policy/',
		'Gestisce i pagamenti a rate o posticipati.', 'Handles instalment and deferred payments.', array( 'klarna.com', 'klarnacdn.net', 'klarnaservices.com' ), array( 'local:__klarna*' => 'persistent' ), array( 'plugins' => array( 'klarna-payments-for-woocommerce/klarna-payments-for-woocommerce.php' ) ) );

	$add( 'satispay', 'Satispay', 'Satispay Europe S.A.', array( 'LU', '' ), 'necessary', 'https://www.satispay.com/it-it/legal/privacy/',
		'Elabora i pagamenti con Satispay.', 'Processes Satispay payments.', array( 'satispay.com' ), array(), array( 'plugins' => array( 'woo-satispay/woo-satispay.php' ) ) );

	$add( 'nexi', 'Nexi XPay', 'Nexi Payments S.p.A.', array( 'IT', '' ), 'necessary', 'https://www.nexi.it/it/privacy',
		'Elabora i pagamenti con carta.', 'Processes card payments.', array( 'nexi.it' ), array(), array( 'plugins' => array( 'cartasi-x-pay/index.php' ) ) );

	$add( 'scalapay', 'Scalapay', 'Scalapay S.r.l.', array( 'IT', '' ), 'necessary', 'https://www.scalapay.com/it/privacy',
		'Gestisce i pagamenti a rate.', 'Handles instalment payments.', array( 'scalapay.com' ), array(), array( 'plugins' => array( 'scalapay-payment-gateway-for-woocommerce/woocommerce-scalapay-gateway.php' ) ) );

	$add( 'mollie', 'Mollie', 'Mollie B.V.', array( 'NL', '' ), 'necessary', 'https://www.mollie.com/privacy',
		'Elabora i pagamenti.', 'Processes payments.', array( 'js.mollie.com', 'mollie.com' ), array( '_mollie_*' => 'session' ), array( 'plugins' => array( 'mollie-payments-for-woocommerce/mollie-payments-for-woocommerce.php' ) ) );

	$add( 'amazon-pay', 'Amazon Pay', 'Amazon Payments Europe s.c.a.', array( 'LU', 'US', true ), 'necessary', 'https://pay.amazon.it/help/201751600',
		'Elabora i pagamenti con l’account Amazon.', 'Processes payments with an Amazon account.', array( 'static-eu.payments-amazon.com', 'payments-amazon.com', 'payments-eu.amazon.com' ), array( 'amazon-pay-*' => 'session', 'apay-session-set' => 'session' ), array( 'plugins' => array( 'woocommerce-gateway-amazon-payments-advanced/woocommerce-gateway-amazon-payments-advanced.php' ) ) );

	$add( 'google-pay', 'Google Pay', 'Google Ireland Ltd.', $ie_us, 'necessary', $google,
		'Elabora i pagamenti con Google Pay.', 'Processes Google Pay payments.', array( 'pay.google.com' ), array() );

	$add( 'apple-pay', 'Apple Pay', 'Apple Distribution International Ltd.', array( 'IE', 'US' ), 'necessary', 'https://www.apple.com/legal/privacy/',
		'Elabora i pagamenti con Apple Pay.', 'Processes Apple Pay payments.', array( 'applepay.cdn-apple.com' ), array() );

	/* ───────── Reviews, booking and other content ───────── */

	$add( 'trustpilot', 'Trustpilot', 'Trustpilot A/S', array( 'DK', '' ), 'functional', 'https://legal.trustpilot.com/for-everyone/privacy-policy',
		'Mostra le recensioni raccolte su Trustpilot.', 'Shows reviews collected on Trustpilot.', array( 'widget.trustpilot.com', 'invitejs.trustpilot.com' ), array(), array( 'plugins' => array( 'trustpilot-reviews/wc_trustpilot.php' ) ) );

	$add( 'feedaty', 'Feedaty', 'Zoorate S.r.l.', array( 'IT', '' ), 'functional', 'https://www.feedaty.com/privacy/',
		'Mostra le recensioni raccolte su Feedaty.', 'Shows reviews collected on Feedaty.', array( 'widget.feedaty.com', 'feedaty.com', 'zoorate.com' ), array() );

	$add( 'yotpo', 'Yotpo', 'Yotpo Ltd.', array( 'IL', 'US', true ), 'marketing', 'https://www.yotpo.com/privacy-policy/',
		'Mostra recensioni e misura il comportamento d’acquisto.', 'Shows reviews and measures shopping behaviour.', array( 'staticw2.yotpo.com', 'yotpo.com' ), array( 'yotpo_pixel' => '30 minutes', 'pixel' => '1 year', '_sp_id*' => '2 years', '_sp_ses*' => '30 minutes' ), array( 'plugins' => array( 'yotpo-social-reviews-for-woocommerce/wc_yotpo.php' ) ) );

	$add( 'tripadvisor', 'Tripadvisor', 'Tripadvisor LLC', $us, 'marketing', 'https://tripadvisor.mediaroom.com/us-privacy-policy',
		'Mostra recensioni e valutazioni di Tripadvisor.', 'Shows Tripadvisor reviews and ratings.', array( 'jscache.com', 'tripadvisor.*' ), array( 'TAUnique' => '2 years', 'TASession' => 'session' ) );

	$add( 'calendly', 'Calendly', 'Calendly LLC', $us_dpf, 'functional', 'https://calendly.com/legal/privacy-notice',
		'Permette di prenotare un appuntamento.', 'Lets visitors book an appointment.', array( 'calendly.com' ), array( '_calendly_session' => '21 days', '__cf_bm' => '30 minutes' ), array( 'embed' => true, 'notice' => true, 'inline' => array( 'Calendly.init' ) ) );

	$add( 'weglot', 'Weglot', 'Weglot SAS', array( 'FR', '' ), 'functional', 'https://www.weglot.com/privacy',
		'Traduce le pagine e ricorda la lingua scelta.', 'Translates pages and remembers the chosen language.',
		array( 'weglot.com' ), array( 'local:wglang' => 'persistent' ), array( 'inline' => array( 'Weglot.initialize' ) ) );

	$add( 'elfsight', 'Elfsight', 'Elfsight, SL', array( 'AD', '' ), 'functional', 'https://elfsight.com/privacy-policy/',
		'Mostra contenuti e funzioni aggiuntive nella pagina.', 'Shows additional content and features on the page.',
		array( 'elfsight.com', 'elfsightcdn.com' ), array( 'elfsight_viewed_recently' => array( '1 minute', 'Evita di contare più volte la stessa visita.', 'Avoids counting the same view more than once.' ) ), array( 'verified' => true ) );

	$add( 'trusted-shops', 'Trusted Shops', 'Trusted Shops SE', array( 'DE', '' ), 'functional', 'https://business.trustedshops.com/imprint',
		'Mostra il marchio di qualità e le recensioni del negozio.', 'Shows the trustmark and the reviews of the shop.',
		array( 'widgets.trustedshops.com', 'trustedshops.com' ), array( 'session:TRSTD_ID_TOKEN' => 'session', 'TRSTD_CC' => 'session', 'TRSTD_CV' => 'session' ), array( 'verified' => true ) );

	$add( 'reader-revenue', 'Google Reader Revenue Manager', 'Google Ireland Ltd.', $ie_us, 'functional', $google,
		'Propone ai lettori di abbonarsi o di sostenere il giornale.', 'Invites readers to subscribe to or support the publication.',
		array( 'news.google.com/swg' ), array(), array( 'inline' => array( 'SWG_BASIC' ) ) );

	$add( 'typeform', 'Typeform', 'Typeform S.L.', array( 'ES', 'US' ), 'functional', 'https://admin.typeform.com/to/dwk6gt',
		'Mostra moduli e questionari.', 'Shows forms and surveys.', array( 'embed.typeform.com', 'typeform.com' ), array( 'attribution_user_id' => '1 year', '__cf_bm' => '30 minutes' ), array( 'embed' => true, 'notice' => true ) );

	$add( 'google-docs', 'Moduli, documenti e calendari di Google', 'Google Ireland Ltd.', $ie_us, 'functional', $google,
		'Mostra moduli, documenti e calendari di Google nella pagina.', 'Shows Google forms, documents and calendars on the page.', array( 'docs.google.com', 'drive.google.com', 'calendar.google.com', 'lookerstudio.google.com' ), array( 'NID' => '6 months' ), array( 'embed' => true, 'name_en' => 'Google Forms, Docs and Calendar' ) );

	$add( 'google-translate', 'Google Translate', 'Google Ireland Ltd.', $ie_us, 'functional', $google,
		'Traduce automaticamente le pagine.', 'Translates pages automatically.', array( 'translate.google.com', 'translate.googleapis.com', 'translate-pa.googleapis.com', 'translate.google.*' ), array( 'googtrans' => 'session' ), array( 'inline' => array( 'google.translate.TranslateElement' ), 'plugins' => array( 'gtranslate/gtranslate.php', 'google-language-translator/google-language-translator.php' ) ) );

	$add( 'google-signin', 'Accedi con Google', 'Google Ireland Ltd.', $ie_us, 'functional', $google,
		'Permette di accedere con il proprio account Google.', 'Lets users sign in with their Google account.', array( 'accounts.google.com', 'apis.google.com' ), array( 'g_state' => '6 months' ), array( 'name_en' => 'Sign in with Google' ) );

	$add( 'eventbrite', 'Eventbrite', 'Eventbrite, Inc.', $us_dpf, 'functional', 'https://support.eventbrite.com/hc/en-us/articles/34860965420818-Eventbrite-Privacy-Policy',
		'Permette di acquistare biglietti per eventi.', 'Lets visitors buy event tickets.', array( 'eventbrite.*' ), array( 'SP' => '1 year', 'G' => '1 year' ), array( 'embed' => true ) );

	$add( 'booking', 'Booking.com', 'Booking.com B.V.', array( 'NL', '' ), 'marketing', 'https://www.booking.com/content/privacy.html',
		'Mostra ricerca e disponibilità di alloggi.', 'Shows accommodation search and availability.', array( 'booking.com', 'bstatic.com' ), array( 'bkng' => '5 years' ), array( 'embed' => true ) );

	$add( 'issuu', 'Issuu', 'Issuu, Inc.', $us, 'functional', 'https://issuu.com/legal/privacy',
		'Mostra cataloghi e riviste da sfogliare.', 'Shows catalogues and magazines.', array( 'e.issuu.com', 'issuu.com' ), array( 'iutk' => '10 years' ), array( 'embed' => true, 'notice' => true ) );

	$add( 'canva', 'Canva', 'Canva Pty Ltd.', array( 'AU', 'AU' ), 'functional', 'https://www.canva.com/policies/privacy-policy/',
		'Mostra progetti grafici e presentazioni.', 'Shows designs and presentations.', array( 'canva.com' ), array( '_cfuvid' => 'session', '__cf_bm' => '30 minutes' ), array( 'embed' => true ) );

	$add( 'codepen', 'CodePen', 'CodePen, Inc.', $us, 'functional', 'https://blog.codepen.io/documentation/privacy/',
		'Mostra esempi di codice.', 'Shows code examples.', array( 'codepen.io', 'cpwebassets.codepen.io' ), array( '__cf_bm' => '30 minutes' ), array( 'embed' => true, 'notice' => true ) );

	$add( 'userway', 'UserWay', 'UserWay, Inc.', $us, 'functional', 'https://userway.org/privacy/',
		'Offre comandi per adattare la visualizzazione delle pagine.', 'Offers controls to adjust how pages are displayed.', array( 'cdn.userway.org', 'userway.org' ), array( 'local:userway-*' => 'persistent' ), array( 'plugins' => array( 'userway-accessibility-widget/userway.php' ) ) );

	$add( 'accessibe', 'accessiBe', 'accessiBe Ltd.', array( 'IL', '' ), 'functional', 'https://accessibe.com/privacy-policy',
		'Offre comandi per adattare la visualizzazione delle pagine.', 'Offers controls to adjust how pages are displayed.', array( 'acsbapp.com', 'acsbap.com' ), array( 'local:acsb*' => 'persistent' ) );

	/* ───────── Video and audio ───────── */

	$add( 'brightcove', 'Brightcove', 'Brightcove Inc.', $us_dpf, 'functional', 'https://www.brightcove.com/legal/privacy-policy',
		'Mostra video ospitati su Brightcove.', 'Shows videos hosted on Brightcove.',
		array( 'players.brightcove.net', 'edge.api.brightcove.com', 'bcove.video' ), array(),
		array( 'embed' => true, 'plugins' => array( 'brightcove-video-connect/brightcove-video-connect.php' ) ) );

	$add( 'jwplayer', 'JW Player', 'JWP, Inc.', $us_dpf, 'functional', 'https://jwx.com/legal/privacy/',
		'Mostra video ospitati su JW Player.', 'Shows videos hosted on JW Player.',
		array( 'cdn.jwplayer.com', 'content.jwplatform.com', 'jwpcdn.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'cloudflare-stream', 'Cloudflare Stream', 'Cloudflare, Inc.', $us_dpf, 'functional', 'https://www.cloudflare.com/privacypolicy/',
		'Mostra video ospitati su Cloudflare Stream.', 'Shows videos hosted on Cloudflare Stream.',
		array( 'cloudflarestream.com', 'videodelivery.net' ), array(),
		array( 'embed' => true ) );

	$add( 'bunny-stream', 'Bunny Stream', 'BunnyWay d.o.o.', array( 'SI', '' ), 'functional', 'https://bunny.net/privacy/',
		'Mostra video ospitati su Bunny Stream.', 'Shows videos hosted on Bunny Stream.',
		array( 'iframe.mediadelivery.net', 'player.mediadelivery.net' ), array(),
		array( 'embed' => true ) );

	$add( 'videopress', 'VideoPress', 'Aut O’Mattic A8C Ireland Ltd.', $ie_us, 'functional', 'https://automattic.com/privacy/',
		'Mostra video ospitati su VideoPress.', 'Shows videos hosted on VideoPress.',
		array( 'videopress.com', 'video.wordpress.com', 'videos.files.wordpress.com' ), array(),
		array( 'embed' => true, 'plugins' => array( 'jetpack-videopress/jetpack-videopress.php' ) ) );

	$add( 'ted', 'TED', 'TED Conferences, LLC', $us, 'functional', 'https://www.ted.com/about/our-organization/our-policies-terms/privacy-policy',
		'Mostra le conferenze di TED.', 'Shows TED talks.',
		array( 'embed.ted.com' ), array(),
		array( 'embed' => true ) );

	$add( 'loom', 'Loom', 'Atlassian Pty Ltd', array( 'AU', 'US', true ), 'functional', 'https://www.atlassian.com/legal/privacy-policy',
		'Mostra video ospitati su Loom.', 'Shows videos hosted on Loom.',
		array( 'loom.com' ), array( 'loom_anon_comment' => '1 year', 'ajs_anonymous_id' => '1 year' ),
		array( 'embed' => true ) );

	$add( 'spreaker', 'Spreaker', 'Spreaker, Inc.', $us, 'functional', 'https://www.spreaker.com/privacy',
		'Riproduce podcast ospitati su Spreaker.', 'Plays podcasts hosted on Spreaker.',
		array( 'widget.spreaker.com' ), array(),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'spreaker-shortcode/spreaker_shortcode.php' ) ) );

	$add( 'buzzsprout', 'Buzzsprout', 'Higher Pixels, Inc.', $us_dpf, 'functional', 'https://www.buzzsprout.com/privacy',
		'Riproduce podcast ospitati su Buzzsprout.', 'Plays podcasts hosted on Buzzsprout.',
		array( 'buzzsprout.com' ), array(),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'buzzsprout-podcasting/buzzsprout-podcasting.php' ) ) );

	$add( 'apple-music', 'Apple Music e Podcast', 'Apple Distribution International Ltd.', array( 'IE', 'US', false ), 'functional', 'https://www.apple.com/legal/privacy/data/en/apple-podcasts-web/',
		'Riproduce musica e podcast dai servizi di Apple.', 'Plays music and podcasts from Apple’s services.',
		array( 'embed.music.apple.com', 'embed.podcasts.apple.com' ), array( 'geo' => 'session' ),
		array( 'embed' => true, 'name_en' => 'Apple Music and Podcasts' ) );

	$add( 'deezer', 'Deezer', 'Deezer S.A.', array( 'FR', '' ), 'functional', 'https://www.deezer.com/legal/personal-datas',
		'Riproduce musica e podcast ospitati su Deezer.', 'Plays music and podcasts hosted on Deezer.',
		array( 'widget.deezer.com' ), array( '_abck' => '1 year', 'bm_sz' => '4 hours' ),
		array( 'embed' => true ) );

	$add( 'bandcamp', 'Bandcamp', 'Bandcamp Ventures, LLC', $us, 'functional', 'https://bandcamp.com/privacy',
		'Riproduce musica ospitata su Bandcamp.', 'Plays music hosted on Bandcamp.',
		array( 'bandcamp.com/EmbeddedPlayer' ), array(),
		array( 'embed' => true ) );

	/* ───────── Social networks and feeds ───────── */

	$add( 'threads', 'Threads', 'Meta Platforms Ireland Ltd.', $ie_us, 'marketing', 'https://privacycenter.instagram.com/policy',
		'Mostra post di Threads.', 'Shows Threads posts.',
		array( 'threads.net', 'threads.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'bluesky', 'Bluesky', 'Bluesky Social, PBC', $us, 'functional', 'https://bsky.social/about/support/privacy-policy',
		'Mostra post di Bluesky.', 'Shows Bluesky posts.',
		array( 'embed.bsky.app' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'telegram', 'Telegram', 'Telegram Messenger Inc.', array( 'VG', 'VG' ), 'functional', 'https://telegram.org/privacy/eu',
		'Mostra post di Telegram e permette di accedere con il proprio account.', 'Shows Telegram posts and lets users sign in with their account.',
		array( 'telegram.org/js/telegram-widget.js', 't.me', 'oauth.telegram.org' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'discord', 'Discord', 'Discord Netherlands B.V.', array( 'NL', 'US', true ), 'functional', 'https://discord.com/privacy',
		'Mostra chi è collegato a un server Discord e permette di entrare.', 'Shows who is online on a Discord server and lets visitors join.',
		array( 'discord.com/widget', 'discordapp.com/widget' ), array( '__dcfduid' => '5 years', '__sdcfduid' => '5 years' ),
		array( 'embed' => true ) );

	$add( 'flickr', 'Flickr', 'Flickr, Inc.', $us_dpf, 'functional', 'https://www.flickr.com/help/privacy',
		'Mostra foto ospitate su Flickr.', 'Shows photos hosted on Flickr.',
		array( 'embedr.flickr.com', 'live.staticflickr.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'tenor', 'Tenor', 'Google Ireland Ltd.', $ie_us, 'functional', $google,
		'Mostra immagini animate.', 'Shows animated images.',
		array( 'tenor.com' ), array( 'countryCode' => 'session' ),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'shareaholic', 'Shareaholic', 'Shareaholic, Inc.', $us, 'marketing', 'https://www.shareaholic.com/privacy/',
		'Mostra pulsanti di condivisione e contenuti consigliati, e raccoglie dati per la pubblicità.', 'Shows share buttons and recommended content, and collects data for advertising.',
		array( 'shareaholic.com', 'shareaholic.net' ), array(),
		array( 'plugins' => array( 'shareaholic/shareaholic.php' ) ) );

	$add( 'juicer', 'Juicer', 'saas.group LLC', $us, 'functional', 'https://www.juicer.io/privacy',
		'Mostra una raccolta di post dai social network.', 'Shows a collection of posts from social networks.',
		array( 'juicer.io' ), array(),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'juicer/juicer.php' ) ) );

	$add( 'tagembed', 'Taggbox e Tagembed', 'Social Scape Tech LLP', array( 'IN', 'IN' ), 'functional', 'https://taggbox.com/privacy-policy/',
		'Mostra una raccolta di post dai social network.', 'Shows a collection of posts from social networks.',
		array( 'widget.taggbox.com', 'widget.tagembed.com' ), array(),
		array( 'embed' => true, 'notice' => true, 'name_en' => 'Taggbox and Tagembed', 'plugins' => array( 'taggbox-widget/taggbox.php', 'tagembed-widget/tagembed.php' ) ) );

	$add( 'walls-io', 'Walls.io', 'Walls.io GmbH', array( 'AT', '' ), 'functional', 'https://walls.io/privacy',
		'Mostra una raccolta di post dai social network.', 'Shows a collection of posts from social networks.',
		array( 'walls.io' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'snapwidget', 'SnapWidget', 'Espresso Dev (Pty) Ltd', array( 'ZA', 'ZA' ), 'functional', 'https://snapwidget.com/privacy',
		'Mostra foto e video di Instagram.', 'Shows Instagram photos and videos.',
		array( 'snapwidget.com' ), array(),
		array( 'embed' => true ) );

	$add( 'lightwidget', 'LightWidget', 'Black Sail Division', array( 'PL', '' ), 'functional', 'https://lightwidget.com/privacy',
		'Mostra foto e video di Instagram.', 'Shows Instagram photos and videos.',
		array( 'lightwidget.com' ), array(),
		array( 'embed' => true ) );

	$add( 'embedsocial', 'EmbedSocial', 'EmbedSocial PLTD', array( 'BG', '' ), 'functional', 'https://embedsocial.com/privacy-policy/',
		'Mostra recensioni e post dai social network.', 'Shows reviews and posts from social networks.',
		array( 'embedsocial.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'powr', 'POWR', 'POWR Inc.', $us, 'functional', 'https://www.powr.io/privacy',
		'Aggiunge alla pagina riquadri come moduli, gallerie e finestre.', 'Adds boxes to the page such as forms, galleries and pop-ups.',
		array( 'powr.io' ), array(),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'powr-pack/powr-pack.php' ) ) );

	/* ───────── Documents, slides and data ───────── */

	$add( 'slideshare', 'SlideShare', 'Scribd, Inc.', $us, 'functional', 'https://support.scribd.com/hc/en-us/articles/210129366-Global-Privacy-Policy',
		'Mostra presentazioni.', 'Shows presentations.',
		array( 'slideshare.net' ), array( 'browser_id' => '5 years' ),
		array( 'embed' => true ) );

	$add( 'figma', 'Figma', 'Figma, Inc.', $us_dpf, 'functional', 'https://www.figma.com/legal/privacy/',
		'Mostra progetti grafici e prototipi.', 'Shows designs and prototypes.',
		array( 'embed.figma.com', 'figma.com/embed' ), array( '__Host-figma.did' => '1 year', 'product_locale' => '1 year' ),
		array( 'embed' => true ) );

	$add( 'prezi', 'Prezi', 'Prezi Inc.', $us_dpf, 'functional', 'https://prezi.com/legal/privacy-policy/',
		'Mostra presentazioni.', 'Shows presentations.',
		array( 'prezi.com' ), array( '__putma' => '20 years', 'csrftoken' => '1 year' ),
		array( 'embed' => true ) );

	$add( 'infogram', 'Infogram', 'Prezi Inc.', $us_dpf, 'functional', 'https://infogram.com/privacy',
		'Mostra grafici e infografiche.', 'Shows charts and infographics.',
		array( 'e.infogram.com', 'infogram.com' ), array(),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'infogram/infogram.php' ) ) );

	$add( 'calameo', 'Calaméo', 'Calaméo SAS', array( 'FR', '' ), 'functional', 'https://www.calameo.com/en/privacy',
		'Mostra cataloghi e riviste da sfogliare.', 'Shows catalogues and magazines.',
		array( 'v.calameo.com', 'calameo.com' ), array(),
		array( 'embed' => true ) );

	$add( 'genially', 'Genially', 'Genially Web, S.L.', array( 'ES', '' ), 'functional', 'https://genially.com/privacy/',
		'Mostra presentazioni e contenuti interattivi.', 'Shows presentations and interactive content.',
		array( 'view.genially.com', 'view.genial.ly' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'datawrapper', 'Datawrapper', 'Datawrapper GmbH', array( 'DE', '' ), 'functional', 'https://www.datawrapper.de/privacy',
		'Mostra grafici, mappe e tabelle.', 'Shows charts, maps and tables.',
		array( 'datawrapper.dwcdn.net' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'sketchfab', 'Sketchfab', 'KitBash SF Operations LLC', $us, 'functional', 'https://sketchfab.com/privacy',
		'Mostra modelli tridimensionali.', 'Shows three-dimensional models.',
		array( 'sketchfab.com' ), array(),
		array( 'embed' => true ) );

	$add( 'matterport', 'Matterport', 'CoStar Realty Information, Inc.', $us, 'functional', 'https://www.costar.com/about/privacy-notice',
		'Mostra visite virtuali di immobili e ambienti.', 'Shows virtual tours of properties and places.',
		array( 'my.matterport.com' ), array(),
		array( 'embed' => true ) );

	$add( 'thinglink', 'ThingLink', 'Thinglink Oy', array( 'FI', '' ), 'functional', 'https://www.thinglink.com/en/privacy',
		'Mostra immagini e video interattivi.', 'Shows interactive images and videos.',
		array( 'thinglink.com', 'thinglink.me' ), array( 'local:tl-*' => 'persistent', 'local:tlJsUserId' => 'persistent' ),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'github-gist', 'GitHub Gist', 'GitHub B.V.', array( 'NL', 'US', true ), 'functional', 'https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement',
		'Mostra esempi di codice.', 'Shows code examples.',
		array( 'gist.github.com', 'github.githubassets.com' ), array( '_gh_sess' => 'session', '_octo' => '1 year', 'logged_in' => '1 year' ),
		array( 'embed' => true, 'notice' => true, 'verified' => true ) );

	$add( 'microsoft-office', 'Moduli e documenti di Microsoft', 'Microsoft Ireland Operations Ltd.', $ie_us, 'functional', $ms,
		'Mostra moduli, documenti e rapporti di Microsoft nella pagina.', 'Shows Microsoft forms, documents and reports on the page.',
		array( 'forms.office.com', 'forms.cloud.microsoft', 'view.officeapps.live.com', 'app.powerbi.com' ), array( 'FormsWebSessionId' => '30 days', 'MUID' => '13 months', '__RequestVerificationToken' => 'session', 'WFESessionId' => 'session' ),
		array( 'embed' => true, 'name_en' => 'Microsoft Forms, Office and Power BI' ) );

	/* ───────── Forms and surveys ───────── */

	$add( 'jotform', 'Jotform', 'Jotform Inc.', $us_dpf, 'functional', 'https://www.jotform.com/privacy/',
		'Mostra moduli e questionari.', 'Shows forms and surveys.',
		array( 'jotform.com', 'jotfor.ms', 'jotform.eu' ), array( 'guest' => '31 days' ),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'embed-form/jotform-wp-embed.php', 'jotform-ai-chatbot/jotform-ai-chatbot.php' ) ) );

	$add( 'surveymonkey', 'SurveyMonkey', 'SurveyMonkey Europe UC', array( 'IE', 'US', true ), 'functional', 'https://www.surveymonkey.com/mp/legal/privacy/',
		'Mostra moduli e questionari.', 'Shows forms and surveys.',
		array( 'surveymonkey.com' ), array( 'ep203' => '90 days' ),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'tally', 'Tally', 'Tally BV', array( 'BE', '' ), 'functional', 'https://tally.so/help/privacy-policy',
		'Mostra moduli e questionari.', 'Shows forms and surveys.',
		array( 'tally.so' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'zoho-forms', 'Zoho Forms', 'Zoho Corporation B.V.', array( 'NL', 'IN' ), 'functional', 'https://www.zoho.com/privacy.html',
		'Mostra moduli e questionari.', 'Shows forms and surveys.',
		array( 'forms.zohopublic.*', 'forms.zoho.*' ), array(),
		array( 'embed' => true, 'plugins' => array( 'zoho-forms/zohoForms.php' ) ) );

	$add( 'survicate', 'Survicate', 'Survicate S.A.', array( 'PL', '' ), 'functional', 'https://survicate.com/privacy-policy/',
		'Mostra sondaggi e raccoglie opinioni.', 'Shows surveys and collects feedback.',
		array( 'survicate.com' ), array(),
		array( 'plugins' => array( 'survicate/survicate.php' ) ) );

	$add( 'qualtrics', 'Qualtrics', 'Qualtrics, LLC', $us_dpf, 'functional', 'https://www.qualtrics.com/privacy-statement/',
		'Mostra sondaggi e raccoglie opinioni.', 'Shows surveys and collects feedback.',
		array( 'qualtrics.com' ), array( 'QST' => '6 months', 'SFA' => '6 months', 'ak_bmsc' => '2 hours', 'XSRF-TOKEN' => 'session', 'local:localId' => 'persistent' ),
		array( 'embed' => true, 'verified' => true ) );

	/* ───────── Booking, hotels, restaurants and tickets ───────── */

	$add( 'thefork', 'TheFork', 'La Fourchette', array( 'FR', '' ), 'functional', 'https://www.thefork.it/legal',
		'Permette di prenotare un tavolo.', 'Lets visitors book a table.',
		array( 'widget.thefork.com', 'module.lafourchette.com' ), array( 'datadome' => '1 year' ),
		array( 'embed' => true ) );

	$add( 'opentable', 'OpenTable', 'OpenTable, Inc.', $us_dpf, 'functional', 'https://www.opentable.com/c/legal/privacy-policy/',
		'Permette di prenotare un tavolo.', 'Lets visitors book a table.',
		array( 'opentable.*' ), array(),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'open-table-widget/open-table-widget.php' ) ) );

	$add( 'zenchef', 'Zenchef', 'Zenchef SAS', array( 'FR', '' ), 'functional', 'https://www.zenchef.com/privacy-policy',
		'Permette di prenotare un tavolo.', 'Lets visitors book a table.',
		array( 'zenchef.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'plateform', 'Plateform', 'Plateform S.r.l.', array( 'IT', '' ), 'functional', 'https://plateform.app/privacy-policy',
		'Permette di prenotare un tavolo.', 'Lets visitors book a table.',
		array( 'widget.plateform.app' ), array( 'frontpage' => '1 day', 'session:plateform_*' => 'session' ),
		array( 'embed' => true ) );

	$add( 'simplybook', 'SimplyBook.me', 'SimplyBook.me Ltd', array( 'CY', '' ), 'functional', 'https://simplybook.me/en/policy',
		'Permette di prenotare un appuntamento.', 'Lets visitors book an appointment.',
		array( 'simplybook.me', 'simplybook.it' ), array(),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'simplybook/simplybook.php' ) ) );

	$add( 'acuity', 'Acuity Scheduling', 'Squarespace Ireland Ltd.', $ie_us, 'functional', 'https://www.squarespace.com/privacy',
		'Permette di prenotare un appuntamento.', 'Lets visitors book an appointment.',
		array( 'acuityscheduling.com' ), array( 'PHPSESSID' => '30 days', 'AWSALBTG*' => '7 days' ),
		array( 'embed' => true ) );

	$add( 'cal-com', 'Cal.com', 'Cal.com, Inc.', $us_dpf, 'functional', 'https://cal.com/privacy',
		'Permette di prenotare un appuntamento.', 'Lets visitors book an appointment.',
		array( 'cal.com', 'cal.eu' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'doctolib', 'Doctolib', 'Doctolib S.r.l.', array( 'IT', '' ), 'functional', 'https://landing.doctolib.fr/pp-it-B2C',
		'Permette di prenotare una visita medica.', 'Lets visitors book a medical appointment.',
		array( 'doctolib.*' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'miodottore', 'MioDottore', 'ZnanyLekarz Sp. z o.o.', array( 'PL', '' ), 'functional', 'https://www.miodottore.it/privacy',
		'Permette di prenotare una visita medica e mostra le recensioni.', 'Lets visitors book a medical appointment and shows reviews.',
		array( 'platform.docplanner.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'octorate', 'Octorate', 'Octorate S.r.l.', array( 'IT', '' ), 'functional', 'https://www.octorate.com/it/privacy-octorate/',
		'Mostra disponibilità e prezzi delle camere e permette di prenotare.', 'Shows room availability and prices and lets visitors book.',
		array( 'octorate.com' ), array( 'octobooksessionid' => 'session', 'csfcfc' => 'session' ),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'simple-booking', 'Simple Booking', 'QNT S.r.l.', array( 'IT', '' ), 'functional', 'https://www.simplebooking.travel/it/privacy-policy/',
		'Mostra disponibilità e prezzi delle camere e permette di prenotare.', 'Shows room availability and prices and lets visitors book.',
		array( 'simplebooking.it', 'simplebooking.travel' ), array( 'ASP.NET_SessionId' => 'session' ),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'zucchetti-hospitality', 'Zucchetti Hospitality', 'Zucchetti Hospitality S.r.l.', array( 'IT', '' ), 'functional', 'https://account.bedzzle.com/services/doc/pms/privacy/it',
		'Mostra disponibilità e prezzi delle camere e permette di prenotare.', 'Shows room availability and prices and lets visitors book.',
		array( 'bedzzle.com', 'booking.ericsoft.com' ), array( 'XSRF-TOKEN' => 'session' ),
		array( 'embed' => true ) );

	$add( 'blastness', 'Blastness', 'Blastness S.p.A.', array( 'IT', '' ), 'functional', 'https://www.blastness.com/it/privacy',
		'Mostra disponibilità e prezzi delle camere e permette di prenotare.', 'Shows room availability and prices and lets visitors book.',
		array( 'blastnessbooking.com', 'blastness.biz' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'slope', 'Slope', 'Slope S.r.l.', array( 'IT', '' ), 'functional', 'https://www.slope.it/privacy/',
		'Mostra disponibilità e prezzi delle camere e permette di prenotare.', 'Shows room availability and prices and lets visitors book.',
		array( 'booking.slope.it' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'beds24', 'Beds24', 'Beds24 GmbH', array( 'DE', '' ), 'functional', 'https://beds24.com/en/company/privacypolicy',
		'Mostra disponibilità e prezzi delle camere e permette di prenotare.', 'Shows room availability and prices and lets visitors book.',
		array( 'beds24.com', 'media.xmlcal.com' ), array( 'booking' => 'session' ),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'beds24-online-booking/beds24-online-booking.php' ) ) );

	$add( 'smoobu', 'Smoobu', 'Smoobu GmbH', array( 'DE', '' ), 'functional', 'https://www.smoobu.com/en/privacy-policy/',
		'Mostra la disponibilità degli alloggi e permette di prenotare.', 'Shows the availability of accommodation and lets visitors book.',
		array( 'login.smoobu.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'mews', 'Mews', 'Mews Systems B.V.', array( 'NL', '' ), 'functional', 'https://www.mews.com/en/legal/privacy-policy',
		'Mostra disponibilità e prezzi delle camere e permette di prenotare.', 'Shows room availability and prices and lets visitors book.',
		array( 'api.mews.com', 'app.mews.com', 'apps.mews.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'airbnb', 'Airbnb', 'Airbnb Ireland UC', array( 'IE', 'US', false ), 'marketing', 'https://www.airbnb.com/help/article/2855',
		'Mostra annunci di Airbnb.', 'Shows Airbnb listings.',
		array( 'airbnb.*' ), array( 'bev' => '2 years', 'everest_cookie' => '3 years' ),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'getyourguide', 'GetYourGuide', 'GetYourGuide AG', array( 'CH', '' ), 'marketing', 'https://www.getyourguide.it/c/privacy-policy',
		'Mostra visite ed escursioni e riconosce chi arriva dal sito.', 'Shows tours and trips and recognises who comes from the site.',
		array( 'widget.getyourguide.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'regiondo', 'Regiondo', 'Regiondo GmbH', array( 'DE', '' ), 'functional', 'https://pro.regiondo.com/privacy-policy/',
		'Permette di prenotare visite, escursioni e attività.', 'Lets visitors book tours, trips and activities.',
		array( 'widgets.regiondo.net', 'regiondo.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'fareharbor', 'FareHarbor', 'FareHarbor B.V.', array( 'NL', '' ), 'functional', 'https://fareharbor.com/legal/privacy/',
		'Permette di prenotare visite, escursioni e attività.', 'Lets visitors book tours, trips and activities.',
		array( 'fareharbor.com' ), array(),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'fareharbor/fareharbor.php' ) ) );

	$add( 'weezevent', 'Weezevent', 'Weezevent', array( 'FR', '' ), 'functional', 'https://weezevent.com/en-gb/privacy-policy/',
		'Permette di acquistare biglietti per eventi.', 'Lets visitors buy event tickets.',
		array( 'widget.weezevent.com' ), array(),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'weezevent/weezevent.php' ) ) );

	/* ───────── Chat and support ───────── */

	$add( 'help-scout', 'Help Scout', 'Help Scout PBC', $us_dpf, 'functional', 'https://www.helpscout.com/company/legal/privacy/',
		'Permette di chattare con chi gestisce il sito.', 'Lets visitors chat with the site’s staff.',
		array( 'beacon-v2.helpscout.net' ), array(),
		array( 'inline' => array( 'window.Beacon(' ), 'plugins' => array( 'help-scout/help-scout.php' ) ) );

	$add( 'zoho-salesiq', 'Zoho SalesIQ', 'Zoho Corporation B.V.', array( 'NL', 'IN' ), 'functional', 'https://www.zoho.com/privacy.html',
		'Permette di chattare con chi gestisce il sito e mostra a quest’ultimo le pagine visitate.', 'Lets visitors chat with the site’s staff, who can see the pages visited.',
		array( 'salesiq.zoho.*', 'salesiq.zohopublic.*' ), array( '*_zldp' => '2 years', '*_siqid' => '2 years', '*_zldt' => '1 day', 'zld*state' => '5 minutes', 'LS_CSRF_TOKEN' => 'session' ),
		array( 'inline' => array( '$zoho.salesiq' ), 'plugins' => array( 'zoho-salesiq/index.php' ) ) );

	$add( 'trengo', 'Trengo', 'Trengo B.V.', array( 'NL', '' ), 'functional', 'https://trengo.com/privacy-statement',
		'Permette di chattare con chi gestisce il sito.', 'Lets visitors chat with the site’s staff.',
		array( 'widget.trengo.eu' ), array(),
		array( 'inline' => array( 'window.Trengo' ) ) );

	$add( 'chatra', 'Chatra', 'Roger Wilco LLC', $us, 'functional', 'https://chatra.com/privacy-policy/',
		'Permette di chattare con chi gestisce il sito.', 'Lets visitors chat with the site’s staff.',
		array( 'call.chatra.io' ), array(),
		array( 'inline' => array( 'ChatraID' ), 'plugins' => array( 'chatra-live-chat/chatra.php' ) ) );

	$add( 'liveagent', 'LiveAgent', 'Quality Unit', array( 'SK', '' ), 'functional', 'https://www.liveagent.com/privacy-policy/',
		'Permette di chattare con chi gestisce il sito.', 'Lets visitors chat with the site’s staff.',
		array( 'ladesk.com' ), array(),
		array( 'inline' => array( 'LiveAgentTracker' ), 'plugins' => array( 'liveagent/liveagent.php' ) ) );

	$add( 'customerly', 'Customerly', 'Customerly Ltd', array( 'IE', '' ), 'functional', 'https://www.customerly.io/privacy/',
		'Permette di chattare con chi gestisce il sito.', 'Lets visitors chat with the site’s staff.',
		array( 'messenger.customerly.io' ), array(),
		array( 'plugins' => array( 'customerly/customerly-plugin.php' ) ) );

	$add( 'helpcrunch', 'HelpCrunch', 'HelpCrunch Corporation', $us, 'functional', 'https://helpcrunch.com/privacy-policy.html',
		'Permette di chattare con chi gestisce il sito.', 'Lets visitors chat with the site’s staff.',
		array( 'widget.helpcrunch.com', 'embed.helpcrunch.com' ), array( 'device-source' => '1 year', 'device-referrer' => '1 year', 'hc-visitor-hash' => '1 year', '*-helpcrunch-device' => '1 year', '*-device-id' => '1 year', '*-chat-id' => '1 year' ),
		array( 'plugins' => array( 'helpcrunch-live-chat/helpcrunch.php' ), 'verified' => true ) );

	$add( 'tiledesk', 'Tiledesk', 'Tiledesk S.r.l.', array( 'IT', '' ), 'functional', 'https://tiledesk.com/privacy-html/',
		'Permette di chattare con chi gestisce il sito.', 'Lets visitors chat with the site’s staff.',
		array( 'widget.tiledesk.com' ), array(),
		array( 'inline' => array( 'tiledeskSettings' ), 'plugins' => array( 'tiledesk-live-chat/tiledesk-live-chat.php' ) ) );

	$add( 'getbutton', 'GetButton', 'GetButton Apps Oy', array( 'FI', '' ), 'functional', 'https://getbutton.io/privacy-policy',
		'Mostra pulsanti per scrivere con WhatsApp e altre app.', 'Shows buttons to write through WhatsApp and other apps.',
		array( 'static.getbutton.io' ), array(),
		array( 'plugins' => array( 'whatshelp-chat-button/whatshelp.php' ) ) );

	$add( 'botpress', 'Botpress', 'Botpress', $us_dpf, 'functional', 'https://botpress.com/legal/privacy-statement',
		'Permette di chattare con un assistente automatico.', 'Lets visitors chat with an automated assistant.',
		array( 'cdn.botpress.cloud' ), array(),
		array( 'inline' => array( 'botpress.init' ) ) );

	$add( 'elevenlabs', 'ElevenLabs', 'Eleven Labs Inc.', $us_dpf, 'functional', 'https://elevenlabs.io/privacy-policy',
		'Permette di parlare con un assistente vocale automatico.', 'Lets visitors talk to an automated voice assistant.',
		array( 'elevenlabs.io' ) );

	/* ───────── Newsletters, pop-ups and notifications ───────── */

	$add( 'constant-contact', 'Constant Contact', 'Constant Contact, Inc.', $us_dpf, 'marketing', 'https://www.constantcontact.com/legal/privacy-notice',
		'Mostra moduli di iscrizione alla newsletter e ne misura i risultati.', 'Shows newsletter sign-up forms and measures results.',
		array( 'static.ctctcdn.com' ), array(),
		array( 'plugins' => array( 'constant-contact-forms/constant-contact-forms.php', 'constant-contact-woocommerce/plugin.php' ) ) );

	$add( 'aweber', 'AWeber', 'AWeber Systems, Inc.', $us_dpf, 'marketing', 'https://www.aweber.com/privacy.htm',
		'Mostra moduli di iscrizione alla newsletter e ne misura i risultati.', 'Shows newsletter sign-up forms and measures results.',
		array( 'aweber.com' ), array(),
		array( 'plugins' => array( 'aweber-web-form-widget/aweber.php' ) ) );

	$add( 'sendpulse', 'SendPulse', 'SendPulse Inc.', $us, 'marketing', 'https://sendpulse.com/legal/pp',
		'Mostra moduli di iscrizione e invia notifiche al browser.', 'Shows sign-up forms and sends notifications to browsers.',
		array( 'webformscr.com', 'webpushs.com' ), array(),
		array( 'plugins' => array( 'sendpulse-web-push/init.php', 'sendpulse-email-marketing-newsletter/sendpulse-newsletter.php' ) ) );

	$add( 'moosend', 'Moosend', 'Sitecore Holding II A/S', array( 'DK', '' ), 'marketing', 'https://www.sitecore.com/legal/privacy-policy',
		'Segue le visite per inviare e-mail mirate.', 'Tracks visits to send targeted e-mails.',
		array( 'cdn.stat-track.com' ), array(),
		array( 'plugins' => array( 'moosend-email-marketing/index.php' ) ) );

	$add( 'mailjet', 'Mailjet', 'Sinch AB', array( 'SE', 'US', true ), 'marketing', 'https://www.mailjet.com/legal/privacy-policy/',
		'Mostra moduli di iscrizione alla newsletter e ne misura i risultati.', 'Shows newsletter sign-up forms and measures results.',
		array( 'app.mailjet.com' ), array(),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'mailjet-for-wordpress/wp-mailjet.php' ) ) );

	$add( 'acumbamail', 'Acumbamail', 'Acumbamail, S.L.U.', array( 'ES', '' ), 'marketing', 'https://acumbamail.com/en/privacy-policy/',
		'Mostra moduli di iscrizione alla newsletter e ne misura i risultati.', 'Shows newsletter sign-up forms and measures results.',
		array( 'acumbamail.com' ), array( 'csrftoken' => '1 year' ),
		array( 'plugins' => array( 'acumbamail-signup-forms/acumbamail.php' ) ) );

	$add( 'cleverreach', 'CleverReach', 'CleverReach GmbH & Co. KG', array( 'DE', '' ), 'marketing', 'https://www.cleverreach.com/en/privacy-policy/',
		'Mostra moduli di iscrizione alla newsletter e ne misura i risultati.', 'Shows newsletter sign-up forms and measures results.',
		array( 'cleverreach.com', 'crsend.com' ), array( 'PHPSESSID' => 'session' ),
		array( 'plugins' => array( 'cleverreach-wp/cleverreach-wp.php', 'cleverreach-wc/cleverreach-wc.php' ) ) );

	$add( 'emailchef', 'eMailChef', 'Edisplay S.r.l.', array( 'IT', '' ), 'marketing', 'https://emailchef.com/trust-center/#privacy-policy',
		'Mostra moduli di iscrizione alla newsletter e ne misura i risultati.', 'Shows newsletter sign-up forms and measures results.',
		array( 'app.emailchef.com' ), array(),
		array( 'plugins' => array( 'emailchef/emailchef.php' ) ) );

	$add( 'sender-net', 'Sender', 'UAB Sender.lt', array( 'LT', '' ), 'marketing', 'https://www.sender.net/privacy-policy/',
		'Mostra moduli di iscrizione alla newsletter e ne misura i risultati.', 'Shows newsletter sign-up forms and measures results.',
		array( 'cdn.sender.net' ), array( 'sender_subscriber_id' => '30 days', 'local:sender_ecommerce_params' => 'persistent' ),
		array( 'plugins' => array( 'sender-net-automated-emails/sender.php' ) ) );

	$add( 'substack', 'Substack', 'Substack Inc.', $us_dpf, 'marketing', 'https://substack.com/privacy',
		'Mostra moduli di iscrizione alla newsletter e ne misura i risultati.', 'Shows newsletter sign-up forms and measures results.',
		array( 'substack.com', 'substackcdn.com' ), array( 'ab_testing_id' => '1 year', 'ab_experiment_sampled' => '1 year' ),
		array( 'embed' => true, 'verified' => true ) );

	$add( 'salesmanago', 'Manago AI (SALESmanago)', 'Manago AI', array( 'PL', '' ), 'marketing', 'https://manago.ai/cookies',
		'Segue le visite per inviare e-mail e notifiche mirate e mostra finestre di iscrizione.', 'Tracks visits to send targeted e-mails and notifications, and shows sign-up pop-ups.',
		array( 'salesmanago.com', 'salesmanago.pl' ), array( 'smuuid' => '10 years', 'smclient' => '10 years', 'smg' => '10 years', 'smforms' => '10 years', 'smvr' => '1 day', 'smevent' => '12 hours', '_smvs' => '10 years', 'smwp' => '10 years' ),
		array( 'inline' => array( '_smid' ), 'plugins' => array( 'salesmanago/salesmanago.php' ), 'verified' => true ) );

	$add( 'edrone', 'edrone', 'edrone sp. z o.o.', array( 'PL', '' ), 'marketing', 'https://edrone.me/privacy-policy/',
		'Segue le visite al negozio per inviare e-mail mirate e mostra finestre di iscrizione.', 'Tracks visits to the shop to send targeted e-mails, and shows sign-up pop-ups.',
		array( 'd3bo67muzbfgtl.cloudfront.net', 'edrone.me' ), array(),
		array( 'inline' => array( '_edrone' ) ) );

	$add( 'pushengage', 'PushEngage', 'Push Engage LLC', $us_dpf, 'marketing', 'https://www.pushengage.com/privacy/',
		'Invia notifiche al browser di chi le ha richieste.', 'Sends notifications to browsers that asked for them.',
		array( 'pushengage.com' ), array(),
		array( 'plugins' => array( 'pushengage/main.php' ) ) );

	$add( 'poptin', 'Poptin', 'Poptin Ltd.', array( 'IL', '' ), 'marketing', 'https://www.poptin.com/privacy-policy/',
		'Mostra finestre e moduli di iscrizione e ne misura i risultati.', 'Shows pop-ups and sign-up forms and measures results.',
		array( 'cdn.popt.in' ), array( 'local:poptin_*' => 'persistent', 'session:poptin_*' => 'session' ),
		array( 'plugins' => array( 'poptin/poptin.php' ) ) );

	/* ───────── Reviews ───────── */

	$add( 'trustindex', 'Trustindex', 'Trustindex Ltd', array( 'HU', '' ), 'functional', 'https://www.trustindex.io/privacy-policy/',
		'Mostra recensioni raccolte da Google e altri siti.', 'Shows reviews collected from Google and other sites.',
		array( 'cdn.trustindex.io' ), array( 'session:ti-widget-closed-*' => 'session' ),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'wp-reviews-plugin-for-google/wp-reviews-plugin-for-google.php', 'customer-reviews-collector-for-woocommerce/customer-reviews-collector-for-woocommerce.php' ) ) );

	$add( 'google-customer-reviews', 'Recensioni dei clienti Google', 'Google Ireland Ltd.', $ie_us, 'functional', $google,
		'Mostra la valutazione del negozio su Google e chiede un’opinione dopo l’acquisto.', 'Shows the shop’s rating on Google and asks for an opinion after a purchase.',
		array( 'gstatic.com/shopping/merchant' ), array(),
		array( 'name_en' => 'Google Customer Reviews', 'inline' => array( 'gapi.surveyoptin', 'gapi.ratingbadge', 'merchantwidget.start' ), 'shares' => array( 'google-signin' => array( 'apis.google.com' ) ) ) );

	$add( 'judge-me', 'Judge.me', 'Judge.me Ltd', array( 'GB', '' ), 'functional', 'https://judge.me/privacy',
		'Mostra le recensioni raccolte con Judge.me.', 'Shows reviews collected with Judge.me.',
		array( 'judge.me' ), array(),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'judgeme-product-reviews-woocommerce/judgeme.php' ) ) );

	$add( 'loox', 'Loox', 'Loox Online Ltd.', array( 'IL', '' ), 'functional', 'https://loox.app/legal/privacy-policy-merchants',
		'Mostra le recensioni raccolte con Loox.', 'Shows reviews collected with Loox.',
		array( 'loox.io' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'ekomi', 'eKomi', 'eKomi Holding GmbH', array( 'DE', '' ), 'functional', 'https://www.ekomi.de/de/datenschutz/',
		'Mostra le recensioni raccolte con eKomi.', 'Shows reviews collected with eKomi.',
		array( 'ekomiapps.de', 'ekomi.de', 'ekomi.com', 'ekomi.it' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'provenexpert', 'ProvenExpert', 'Expert Systems AG', array( 'DE', '' ), 'functional', 'https://www.provenexpert.com/en-us/privacy-policy/',
		'Mostra le recensioni raccolte con ProvenExpert.', 'Shows reviews collected with ProvenExpert.',
		array( 'provenexpert.com', 'provenexpert.net' ), array( 'PE_SESSION' => 'session' ),
		array( 'embed' => true, 'notice' => true ) );

	/* ───────── Payments and shops ───────── */

	$add( 'alma', 'Alma', 'Alma SAS', array( 'FR', '' ), 'necessary', 'https://almapay.com/fr-FR/legal/politique-de-confidentialite',
		'Gestisce i pagamenti a rate.', 'Handles instalment payments.',
		array( 'almapay.com', 'getalma.eu' ), array(),
		array( 'plugins' => array( 'alma-gateway-for-woocommerce/alma-gateway-for-woocommerce.php' ) ) );

	$add( 'clearpay', 'Clearpay e Afterpay', 'Clearpay Finance Ltd', array( 'GB', '' ), 'necessary', 'https://www.clearpay.co.uk/en-GB/privacy-policy',
		'Gestisce i pagamenti a rate.', 'Handles instalment payments.',
		array( 'afterpay.com', 'clearpay.co.uk', 'js.squarecdn.com/square-marketplace.js' ), array( 'apt-visitor-id' => '7 days', '__cf_bm' => '30 minutes' ),
		array( 'name_en' => 'Clearpay and Afterpay', 'plugins' => array( 'clearpay-gateway-for-woocommerce/clearpay-gateway-for-woocommerce.php', 'afterpay-gateway-for-woocommerce/afterpay-gateway-for-woocommerce.php' ) ) );

	$add( 'heylight', 'HeyLight', 'Compass Banca S.p.A.', array( 'IT', '' ), 'necessary', 'https://heylight.com/it/it/privacy-policy',
		'Gestisce i pagamenti a rate.', 'Handles instalment payments.',
		array( 'heidipay.com' ) );

	$add( 'oney', 'Oney', 'Oney Bank S.A.', array( 'FR', '' ), 'necessary', 'https://oney.it/informativa-privacy/',
		'Gestisce i pagamenti a rate.', 'Handles instalment payments.',
		array( 'assets.oney.io' ) );

	$add( 'adyen', 'Adyen', 'Adyen N.V.', array( 'NL', '' ), 'necessary', 'https://www.adyen.com/privacy-policy',
		'Elabora i pagamenti e previene le frodi.', 'Processes payments and prevents fraud.',
		array( 'adyen.com' ), array( '__cf_bm' => '30 minutes' ) );

	$add( 'braintree', 'Braintree', 'PayPal (Europe) S.à r.l. et Cie, S.C.A.', array( 'LU', 'US', false ), 'necessary', 'https://www.paypal.com/webapps/mpp/ua/privacy-full',
		'Elabora i pagamenti e previene le frodi.', 'Processes payments and prevents fraud.',
		array( 'braintreegateway.com', 'braintree-api.com' ), array(),
		array( 'plugins' => array( 'woocommerce-gateway-paypal-powered-by-braintree/woocommerce-gateway-paypal-powered-by-braintree.php' ) ) );

	$add( 'square', 'Square', 'Squareup International Ltd.', array( 'IE', 'US', false ), 'necessary', 'https://squareup.com/ie/en/legal/general/privacy',
		'Elabora i pagamenti e previene le frodi.', 'Processes payments and prevents fraud.',
		array( 'web.squarecdn.com', 'sandbox.web.squarecdn.com', 'squareup.com' ), array(),
		array( 'plugins' => array( 'woocommerce-square/woocommerce-square.php' ) ) );

	$add( 'sumup', 'SumUp', 'SumUp Ltd.', array( 'IE', '' ), 'necessary', 'https://www.sumup.com/it-it/tutela-privacy/',
		'Elabora i pagamenti e previene le frodi.', 'Processes payments and prevents fraud.',
		array( 'gateway.sumup.com' ), array(),
		array( 'plugins' => array( 'sumup-payment-gateway-for-woocommerce/sumup-payment-gateway-for-woocommerce.php' ) ) );

	$add( 'checkout-com', 'Checkout.com', 'Checkout Ltd', array( 'GB', '' ), 'necessary', 'https://www.checkout.com/legal/privacy-notice',
		'Elabora i pagamenti e previene le frodi.', 'Processes payments and prevents fraud.',
		array( 'cdn.checkout.com', 'api.checkout.com', 'checkout-web-components.checkout.com' ), array(),
		array( 'plugins' => array( 'checkout-com-unified-payments-api/woocommerce-gateway-checkout-com.php' ) ) );

	$add( 'axerve', 'Axerve', 'Fabrick S.p.A.', array( 'IT', '' ), 'necessary', 'https://www.axerve.com/privacy-e-cookie/',
		'Elabora i pagamenti e previene le frodi.', 'Processes payments and prevents fraud.',
		array( 'ecomm.sella.it', 'gestpay.it', 'gestpay.net' ), array(),
		array( 'plugins' => array( 'gestpay-for-woocommerce/gestpay-for-woocommerce.php' ) ) );

	$add( 'viva-wallet', 'Viva.com', 'Viva Bank S.A.', array( 'GR', '' ), 'necessary', 'https://www.viva.com/it-it/privacy-notice',
		'Elabora i pagamenti e previene le frodi.', 'Processes payments and prevents fraud.',
		array( 'vivapayments.com' ), array( '_abck' => '1 year', 'bm_sz' => '4 hours' ),
		array( 'plugins' => array( 'viva-com-smart-for-woocommerce/wc-vivacom-smart.php' ) ) );

	$add( 'payplug', 'PayPlug', 'PayPlug Enterprise SAS', array( 'FR', '' ), 'necessary', 'https://www.payplug.com/it/condizioni-legali/',
		'Elabora i pagamenti e previene le frodi.', 'Processes payments and prevents fraud.',
		array( 'payplug.com' ), array(),
		array( 'plugins' => array( 'payplug/payplug.php' ) ) );

	$add( 'paddle', 'Paddle', 'Paddle.com Market Ltd', array( 'GB', '' ), 'necessary', 'https://www.paddle.com/legal/privacy',
		'Elabora i pagamenti e previene le frodi.', 'Processes payments and prevents fraud.',
		array( 'paddle.com' ), array( '__cf_bm' => '30 minutes' ),
		array( 'inline' => array( 'Paddle.Setup', 'Paddle.Initialize' ) ) );

	$add( 'shopify-buy', 'Shopify Buy Button', 'Shopify International Ltd.', array( 'IE', 'CA' ), 'functional', 'https://www.shopify.com/legal/privacy',
		'Mostra i prodotti di un negozio Shopify e permette di acquistarli.', 'Shows the products of a Shopify shop and lets visitors buy them.',
		array( 'sdks.shopifycdn.com', 'myshopify.com' ), array(),
		array( 'embed' => true, 'notice' => true, 'inline' => array( 'ShopifyBuy' ), 'plugins' => array( 'wp-shopify/index.php' ) ) );

	$add( 'ecwid', 'Ecwid', 'Ecwid Inc.', $us_dpf, 'functional', 'https://www.lightspeedhq.com/legal/privacy-policy/',
		'Mostra i prodotti di un negozio e permette di acquistarli.', 'Shows the products of a shop and lets visitors buy them.',
		array( 'app.ecwid.com' ), array( '__cf_bm' => '30 minutes' ),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'ecwid-shopping-cart/ecwid-shopping-cart.php' ) ) );

	/* ───────── Maps ───────── */

	$add( 'here-maps', 'HERE', 'HERE Global B.V.', array( 'NL', '' ), 'functional', 'https://www.here.com/en-gb/privacy',
		'Mostra mappe interattive.', 'Shows interactive maps.',
		array( 'js.api.here.com', 'hereapi.com' ), array(),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'here-maps/here-maps.php' ) ) );

	$add( 'tomtom', 'TomTom', 'TomTom International B.V.', array( 'NL', '' ), 'functional', 'https://www.tomtom.com/en-gb/privacy/',
		'Mostra mappe interattive.', 'Shows interactive maps.',
		array( 'api.tomtom.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'arcgis', 'ArcGIS', 'Environmental Systems Research Institute, Inc.', $us_dpf, 'functional', 'https://www.esri.com/en-us/privacy/privacy-statements/privacy-statement',
		'Mostra mappe interattive.', 'Shows interactive maps.',
		array( 'arcgis.com', 'arcgisonline.com' ), array(),
		array( 'embed' => true ) );

	$add( 'carto', 'CARTO', 'CartoDB Inc.', $us_dpf, 'functional', 'https://carto.com/privacy/',
		'Mostra mappe interattive.', 'Shows interactive maps.',
		array( 'cartocdn.com', 'carto.com', 'cartodb.com' ), array(),
		array( 'embed' => true ) );

	$add( 'maptiler', 'MapTiler', 'MapTiler AG', array( 'CH', '' ), 'functional', 'https://www.maptiler.com/privacy-policy/',
		'Mostra mappe interattive.', 'Shows interactive maps.',
		array( 'api.maptiler.com', 'cdn.maptiler.com' ), array( '_cfuvid' => 'session' ),
		array( 'embed' => true ) );

	$add( 'komoot', 'komoot', 'komoot GmbH', array( 'DE', '' ), 'functional', 'https://www.komoot.com/privacy',
		'Mostra percorsi a piedi e in bicicletta.', 'Shows hiking and cycling routes.',
		array( 'komoot.*' ), array( 'cookie_id' => '400 days', 'kmt_sess' => 'session' ),
		array( 'embed' => true ) );

	$add( 'wikiloc', 'Wikiloc', 'Wikiloc Outdoor SL', array( 'ES', '' ), 'functional', 'https://www.wikiloc.com/wikiloc/privacy.html',
		'Mostra percorsi a piedi e in bicicletta.', 'Shows hiking and cycling routes.',
		array( 'wikiloc.com' ), array( '__cf_bm' => '30 minutes' ),
		array( 'embed' => true ) );

	$add( 'strava', 'Strava', 'Strava Ireland Ltd', array( 'IE', 'US', false ), 'functional', 'https://www.strava.com/legal/privacy',
		'Mostra percorsi e attività sportive.', 'Shows routes and sports activities.',
		array( 'strava-embeds.com', 'strava.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'apple-maps', 'Mappe di Apple', 'Apple Distribution International Ltd.', array( 'IE', 'US', false ), 'functional', 'https://www.apple.com/legal/privacy/data/en/apple-maps/',
		'Mostra mappe interattive.', 'Shows interactive maps.',
		array( 'cdn.apple-mapkit.com' ), array(),
		array( 'embed' => true, 'notice' => true, 'name_en' => 'Apple Maps', 'inline' => array( 'mapkit.init' ) ) );

	$add( 'yandex-maps', 'Yandex Maps', 'Yandex LLC', array( 'RU', 'RU' ), 'functional', 'https://yandex.com/legal/confidential/',
		'Mostra mappe interattive.', 'Shows interactive maps.',
		array( 'api-maps.yandex.*', 'yandex.*/map-widget' ), array( 'yandexuid' => '2 years', 'i' => '2 years', 'yashr' => '1 year', '_yasc' => '10 years' ),
		array( 'embed' => true ) );

	/* ───────── Fonts, images and libraries ───────── */

	$add( 'monotype', 'Fonts.com e Cloud.typography', 'Monotype Imaging Inc.', $us_dpf, 'functional', 'https://www.monotype.com/legal/privacy-policy',
		'Mostra i caratteri tipografici e conta le pagine viste per la licenza.', 'Displays typefaces and counts page views for the licence.',
		array( 'fast.fonts.net', 'cloud.typography.com' ), array(),
		array( 'name_en' => 'Fonts.com and Cloud.typography' ) );

	$add( 'iconify', 'Iconify', 'Iconify OÜ', array( 'EE', '' ), 'functional', 'https://iconify.design/privacy/',
		'Mostra le icone scaricandole dai server del fornitore.', 'Displays icons downloaded from the provider’s servers.',
		array( 'api.iconify.design', 'code.iconify.design' ), array( 'local:iconify*' => 'persistent' ) );

	$add( 'flaticon', 'Flaticon', 'Magnific AI, S.L.U.', array( 'ES', '' ), 'functional', 'https://www.magnific.com/legal/privacy',
		'Mostra le icone scaricandole dai server del fornitore.', 'Displays icons downloaded from the provider’s servers.',
		array( 'cdn-uicons.flaticon.com' ) );

	$add( 'bootstrapcdn', 'BootstrapCDN', 'Volentio JSD Ltd.', array( 'GB', '' ), 'necessary', 'https://www.jsdelivr.com/terms/privacy-policy-jsdelivr-net',
		'Fornisce librerie di codice necessarie alle pagine. Non usa cookie, ma riceve l’indirizzo IP.', 'Provides code libraries that pages need. It uses no cookies, but receives the IP address.',
		array( 'bootstrapcdn.com' ) );

	$add( 'microsoft-ajax', 'Microsoft Ajax CDN', 'Microsoft Ireland Operations Ltd.', $ie_us, 'necessary', $ms,
		'Fornisce librerie di codice necessarie alle pagine.', 'Provides code libraries that pages need.',
		array( 'ajax.aspnetcdn.com' ) );

	$add( 'jetpack-cdn', 'CDN di Jetpack', 'Aut O’Mattic A8C Ireland Ltd.', $ie_us, 'necessary', 'https://automattic.com/privacy/',
		'Fornisce le immagini delle pagine. Riceve l’indirizzo IP.', 'Delivers the images of the pages. It receives the IP address.',
		array( 'i0.wp.com', 'i1.wp.com', 'i2.wp.com', 'i3.wp.com', 'c0.wp.com', 's0.wp.com' ), array(),
		array( 'name_en' => 'Jetpack CDN' ) );

	$add( 'cloudinary', 'Cloudinary', 'Cloudinary Ltd.', array( 'IL', 'US', true ), 'necessary', 'https://cloudinary.com/privacy',
		'Fornisce le immagini delle pagine. Riceve l’indirizzo IP.', 'Delivers the images of the pages. It receives the IP address.',
		array( 'res.cloudinary.com' ) );

	$add( 'imgix', 'imgix', 'Imgix, Inc.', $us_dpf, 'necessary', 'https://www.imgix.com/privacy',
		'Fornisce le immagini delle pagine. Riceve l’indirizzo IP.', 'Delivers the images of the pages. It receives the IP address.',
		array( 'imgix.net' ) );

	$add( 'imagekit', 'ImageKit', 'ImageKit Private Limited', array( 'IN', 'US', true ), 'necessary', 'https://imagekit.io/privacy-policy-new/',
		'Fornisce le immagini delle pagine. Riceve l’indirizzo IP.', 'Delivers the images of the pages. It receives the IP address.',
		array( 'ik.imagekit.io' ) );

	/* ───────── Accessibility and translation ───────── */

	$add( 'equalweb', 'EqualWeb', 'EqualWeb Ltd.', array( 'IL', '' ), 'functional', 'https://www.equalweb.com/legal/privacy/',
		'Offre comandi per adattare la visualizzazione delle pagine.', 'Offers controls to adjust how pages are displayed.',
		array( 'equalweb.com' ), array(),
		array( 'plugins' => array( 'equalweb/equalweb.php' ) ) );

	$add( 'readspeaker', 'ReadSpeaker', 'ReadSpeaker AB', array( 'SE', '' ), 'functional', 'https://www.readspeaker.com/privacy/',
		'Legge le pagine ad alta voce.', 'Reads pages aloud.',
		array( 'readspeaker.com' ) );

	$add( 'eye-able', 'Eye-Able', 'Web Inclusion GmbH', array( 'DE', '' ), 'functional', 'https://eye-able.com/privacy-policy-eye-able',
		'Offre comandi per adattare la visualizzazione delle pagine.', 'Offers controls to adjust how pages are displayed.',
		array( 'cdn.eye-able.com' ), array( 'local:eyeAbleHideIcon' => 'persistent' ) );

	$add( 'gtranslate', 'GTranslate', 'GTranslate Inc.', $us, 'functional', 'https://gtranslate.io/privacy-policy',
		'Traduce le pagine e ricorda la lingua scelta.', 'Translates pages and remembers the chosen language.',
		array( 'gtranslate.net', 'gtranslate.io' ), array( 'local:gt_autoswitch' => 'persistent' ),
		array( 'inline' => array( 'gtranslateSettings' ) ) );

	$add( 'conveythis', 'ConveyThis', 'ConveyThis LLC', $us, 'functional', 'https://www.conveythis.com/legal/privacy-policy',
		'Traduce le pagine e ricorda la lingua scelta.', 'Translates pages and remembers the chosen language.',
		array( 'conveythis.com' ), array(),
		array( 'plugins' => array( 'conveythis-translate/index.php' ) ) );

	$add( 'linguise', 'Linguise', 'DXT ONE LLC', $us, 'functional', 'https://www.linguise.com/privacy-policy/',
		'Traduce le pagine e ricorda la lingua scelta.', 'Translates pages and remembers the chosen language.',
		array( 'linguise.com' ), array(),
		array( 'plugins' => array( 'linguise/linguise.php' ) ) );

	/* ───────── Weather, markets and other boxes ───────── */

	$add( 'ilmeteo', 'iLMeteo.it', 'IlMeteo S.r.l.', array( 'IT', '' ), 'functional', 'https://www.ilmeteo.it/portale/privacy',
		'Mostra le previsioni del tempo.', 'Shows the weather forecast.',
		array( 'ilmeteo.it/box', 'ilmeteo.it/script' ), array(),
		array( 'embed' => true ) );

	$add( '3bmeteo', '3BMeteo', '3BMeteo S.r.l.', array( 'IT', '' ), 'functional', 'https://www.3bmeteo.com/privacy-policy/it',
		'Mostra le previsioni del tempo.', 'Shows the weather forecast.',
		array( 'portali.3bmeteo.com', '3bmeteo.com/moduli_esterni' ), array( 'ci_session' => '2 hours', '__cflb' => '1 day' ),
		array( 'embed' => true ) );

	$add( 'meteoblue', 'meteoblue', 'meteoblue AG', array( 'CH', '' ), 'functional', 'https://content.meteoblue.com/en/about-us/legal/privacy',
		'Mostra le previsioni del tempo.', 'Shows the weather forecast.',
		array( 'meteoblue.com' ), array( 'mb' => 'session', 'locale' => '1 year', 'widget_last_location' => '1 year', 'ab' => '1 year' ),
		array( 'embed' => true ) );

	$add( 'windy', 'Windy', 'Windyty, SE', array( 'CZ', '' ), 'functional', 'https://account.windy.com/agreements/windy-privacy-policy',
		'Mostra mappe del vento e del tempo.', 'Shows wind and weather maps.',
		array( 'embed.windy.com', 'api.windy.com' ), array(),
		array( 'embed' => true ) );

	$add( 'openweather', 'OpenWeather', 'OpenWeather Ltd', array( 'GB', '' ), 'functional', 'https://openweather.co.uk/privacy-policy',
		'Mostra le previsioni del tempo.', 'Shows the weather forecast.',
		array( 'openweathermap.org' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'tradingview', 'TradingView', 'TradingView, Inc.', $us, 'functional', 'https://www.tradingview.com/privacy-policy/',
		'Mostra grafici e quotazioni di borsa.', 'Shows market charts and prices.',
		array( 's3.tradingview.com', 's.tradingview.com', 'tradingview-widget.com' ), array(),
		array( 'embed' => true, 'notice' => true, 'inline' => array( 'TradingView.widget' ) ) );

	$add( 'kahoot', 'Kahoot!', 'Kahoot! AS', array( 'NO', '' ), 'functional', 'https://trust.kahoot.com/privacy-policy/',
		'Mostra quiz e giochi didattici.', 'Shows quizzes and learning games.',
		array( 'kahoot.it' ), array(),
		array( 'embed' => true ) );

	/* ───────── Jobs ───────── */

	$add( 'in-recruiting', 'In-recruiting', 'Intervieweb S.r.l.', array( 'IT', '' ), 'functional', 'https://www.in-recruiting.com/en/privacy-policy/',
		'Mostra le offerte di lavoro e raccoglie le candidature.', 'Shows job openings and collects applications.',
		array( 'intervieweb.it' ), array( 'PHPSESSID' => '1 year' ),
		array( 'embed' => true ) );

	/* ───────── Donations and support ───────── */

	$add( 'donorbox', 'Donorbox', 'Rebel Idealist Inc.', $us, 'functional', 'https://donorbox.org/explore/privacy',
		'Permette di fare una donazione.', 'Lets visitors make a donation.',
		array( 'donorbox.org' ), array( '__cf_bm' => '30 minutes' ),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'donorbox-donation-form/donorbox_embed_campaign.php' ) ) );

	$add( 'fundraise-up', 'Fundraise Up', 'Fundraise Up Inc.', $us_dpf, 'functional', 'https://fundraiseup.com/privacy/',
		'Permette di fare una donazione.', 'Lets visitors make a donation.',
		array( 'fundraiseup.com' ), array( 'fundraiseup_cid' => array( '400 days', 'Aiuta a riconoscere le frodi.', 'Helps to recognise fraud.' ), 'fundraiseup_consent' => '400 days', 'fundraiseup_func' => 'session', 'fundraiseup_stat' => 'session', 'fundraiseup_mark' => 'session', 'fundraiseup_tld_probe' => 'session' ),
		array( 'embed' => true, 'notice' => true, 'inline' => array( 'FundraiseUp' ), 'verified' => true ) );

	$add( 'gofundme', 'GoFundMe', 'GoFundMe Ireland, Ltd', array( 'IE', 'US', false ), 'functional', 'https://www.gofundme.com/c/privacy',
		'Mostra una raccolta fondi e permette di donare.', 'Shows a fundraiser and lets visitors donate.',
		array( 'gofundme.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'rete-del-dono', 'Rete del Dono', 'Fondazione Rete del Dono ETS', array( 'IT', '' ), 'functional', 'https://www.retedeldono.it/it/informativa-sulla-privacy',
		'Permette di fare una donazione.', 'Lets visitors make a donation.',
		array( 'retedeldono.it' ), array(),
		array( 'embed' => true ) );

	$add( 'produzioni-dal-basso', 'Produzioni dal Basso', 'FolkFunding S.r.l. Benefit', array( 'IT', '' ), 'functional', 'https://www.produzionidalbasso.com/info/privacy/',
		'Mostra una raccolta fondi e permette di donare.', 'Shows a fundraiser and lets visitors donate.',
		array( 'produzionidalbasso.com' ), array( 'csrftoken' => '1 year' ),
		array( 'embed' => true ) );

	$add( 'ko-fi', 'Ko-fi', 'Ko-fi Labs Ltd', array( 'GB', '' ), 'functional', 'https://more.ko-fi.com/privacy',
		'Mostra un pulsante per sostenere chi gestisce il sito.', 'Shows a button to support the people behind the site.',
		array( 'ko-fi.com' ), array(),
		array( 'embed' => true, 'notice' => true, 'inline' => array( 'kofiwidget2', 'kofiWidgetOverlay' ), 'plugins' => array( 'ko-fi-button/Ko_fi.php' ) ) );

	$add( 'buy-me-a-coffee', 'Buy Me a Coffee', 'Publisherr, Inc.', $us, 'functional', 'https://buymeacoffee.com/privacy-policy',
		'Mostra un pulsante per sostenere chi gestisce il sito.', 'Shows a button to support the people behind the site.',
		array( 'buymeacoffee.com' ), array(),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'buymeacoffee/buy-me-a-coffee.php' ) ) );

	$add( 'patreon', 'Patreon', 'Patreon, Inc.', $us_dpf, 'functional', 'https://www.patreon.com/policy/privacy',
		'Mostra un pulsante per sostenere chi gestisce il sito.', 'Shows a button to support the people behind the site.',
		array( 'patreon.com', 'patreonusercontent.com' ), array( '__cf_bm' => '30 minutes' ),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'patreon-connect/patreon.php' ) ) );

	/* ───────── Bot protection ───────── */

	$add( 'mtcaptcha', 'MTCaptcha', 'Sun Spray Technology LLC', $us_dpf, 'functional', 'https://www.mtcaptcha.com/legal-privacy-captcha',
		'Distingue le persone dai programmi automatici nei moduli.', 'Tells people from automated programs in forms.',
		array( 'service.mtcaptcha.com', 'service2.mtcaptcha.com' ), array(),
		array( 'inline' => array( 'mtcaptchaConfig' ), 'plugins' => array( 'mtcaptcha/mt-captcha.php' ) ) );

	$add( 'cleantalk', 'CleanTalk', 'CleanTalk Inc.', $us_dpf, 'functional', 'https://cleantalk.org/privacy',
		'Riconosce lo spam nei moduli, anche dal comportamento sulla pagina.', 'Recognises spam in forms, also from behaviour on the page.',
		array( 'cleantalk.org' ), array(),
		array( 'plugins' => array( 'cleantalk-spam-protect/cleantalk.php' ) ) );

	$add( 'captcha-eu', 'captcha.eu', 'captcha.eu', array( 'AT', '' ), 'necessary', 'https://www.captcha.eu/privacy/',
		'Protegge i moduli dallo spam, senza cookie.', 'Protects forms from spam, without cookies.',
		array( 'captcha.eu' ), array(),
		array( 'plugins' => array( 'captcha-eu/wp-captcha.php' ) ) );

	$add( 'trustcaptcha', 'TrustCaptcha', 'Trustcaptcha GmbH', array( 'DE', '' ), 'necessary', 'https://www.trustcomponent.com/en/legal/privacy-policy',
		'Protegge i moduli dallo spam, senza cookie.', 'Protects forms from spam, without cookies.',
		array( 'trustcomponent.com', 'trustcaptcha.com' ), array(),
		array( 'plugins' => array( 'trustcaptcha/trustcaptcha.php' ) ) );

	$add( 'prosopo', 'Prosopo Procaptcha', 'Prosopo Ltd', array( 'GB', '' ), 'functional', 'https://prosopo.io/legal/',
		'Distingue le persone dai programmi automatici nei moduli.', 'Tells people from automated programs in forms.',
		array( 'prosopo.io' ) );

	$add( 'datadome', 'DataDome', 'DataDome', array( 'FR', '' ), 'necessary', 'https://datadome.co/privacy-policy/',
		'Protegge il sito dal traffico automatico e dagli attacchi.', 'Protects the site from automated traffic and attacks.',
		array( 'js.datadome.co', 'api-js.datadome.co', 'captcha-delivery.com' ), array( 'datadome' => '1 year', 'dd_testcookie' => 'session', 'local:ddSession' => 'persistent', 'session:ddOriginalReferrer' => 'session' ),
		array( 'plugins' => array( 'datadome/datadome.php' ), 'verified' => true ) );

	/* ───────── Video and audio ───────── */

	$add( 'vidyard', 'Vidyard', 'Buildscale, Inc.', array( 'CA', '' ), 'functional', 'https://www.vidyard.com/privacy/',
		'Mostra video ospitati su Vidyard.', 'Shows videos hosted on Vidyard.',
		array( 'play.vidyard.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'kaltura', 'Kaltura', 'Kaltura, Inc.', $us_dpf, 'functional', 'https://corp.kaltura.com/legal/privacy/privacy-policy/',
		'Mostra video ospitati su Kaltura.', 'Shows videos hosted on Kaltura.',
		array( 'cdnapisec.kaltura.com', 'cdnapi.kaltura.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'streamable', 'Streamable', 'Bending Spoons US Inc.', $us, 'functional', 'https://streamable-support.zendesk.com/hc/en-us/articles/44623215636372-Streamable-Privacy-Policy',
		'Mostra video ospitati su Streamable.', 'Shows videos hosted on Streamable.',
		array( 'streamable.com' ), array(),
		array( 'embed' => true ) );

	$add( 'sproutvideo', 'SproutVideo', 'SproutVideo, LLC', $us, 'functional', 'https://sproutvideo.com/privacy',
		'Mostra video ospitati su SproutVideo.', 'Shows videos hosted on SproutVideo.',
		array( 'videos.sproutvideo.com' ), array(),
		array( 'embed' => true ) );

	$add( 'gumlet', 'Gumlet', 'Gumlet Pte. Ltd.', array( 'SG', 'SG' ), 'functional', 'https://www.gumlet.com/privacy/',
		'Mostra video ospitati su Gumlet.', 'Shows videos hosted on Gumlet.',
		array( 'play.gumlet.io' ), array(),
		array( 'embed' => true ) );

	$add( 'mux', 'Mux', 'Mux, Inc.', $us_dpf, 'functional', 'https://www.mux.com/privacy',
		'Mostra video ospitati su Mux e misura la qualità della riproduzione.', 'Shows videos hosted on Mux and measures playback quality.',
		array( 'player.mux.com', 'stream.mux.com', 'image.mux.com', 'litix.io' ), array(),
		array( 'embed' => true ) );

	$add( 'rumble', 'Rumble', 'Rumble Inc.', $us, 'marketing', 'https://rumble.com/s/privacy',
		'Mostra video ospitati su Rumble, che può usare i dati anche per la pubblicità.', 'Shows videos hosted on Rumble, which may also use the data for advertising.',
		array( 'rumble.com/embed' ), array( '__cf_bm' => '30 minutes' ),
		array( 'embed' => true ) );

	$add( 'internet-archive', 'Internet Archive', 'Internet Archive', $us, 'functional', 'https://archive.org/about/terms',
		'Mostra video, audio e libri dell’Internet Archive.', 'Shows videos, audio and books from the Internet Archive.',
		array( 'archive.org/embed' ), array(),
		array( 'embed' => true ) );

	$add( 'podbean', 'Podbean', 'Podbean Inc.', $us, 'functional', 'https://www.podbean.com/privacy',
		'Riproduce podcast ospitati su Podbean.', 'Plays podcasts hosted on Podbean.',
		array( 'podbean.com/player-v2', 'podbean.com/media/player' ), array(),
		array( 'embed' => true ) );

	$add( 'transistor', 'Transistor', 'Transistor Inc.', $us, 'functional', 'https://transistor.fm/privacy/',
		'Riproduce podcast ospitati su Transistor.', 'Plays podcasts hosted on Transistor.',
		array( 'share.transistor.fm' ), array(),
		array( 'embed' => true ) );

	$add( 'libsyn', 'Libsyn', 'Liberated Syndication', $us, 'functional', 'https://libsyn.com/tos-policies/privacy-policy/',
		'Riproduce podcast ospitati su Libsyn.', 'Plays podcasts hosted on Libsyn.',
		array( 'html5-player.libsyn.com', 'play.libsyn.com' ), array( 'libsyn-paywall-s' => '1 day' ),
		array( 'embed' => true ) );

	/* ───────── Social networks and feeds ───────── */

	$add( 'tumblr', 'Tumblr', 'Tumblr, Inc.', $us, 'marketing', 'https://www.tumblr.com/privacy/en',
		'Mostra post di Tumblr.', 'Shows Tumblr posts.',
		array( 'embed.tumblr.com', 'assets.tumblr.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'vk', 'VK', 'V Kontakte LLC', array( 'RU', 'RU' ), 'marketing', 'https://vk.com/privacy/eu',
		'Mostra contenuti e pulsanti di VK.', 'Shows VK content and buttons.',
		array( 'vk.com', 'vk.ru' ), array( 'remixlang' => '1 year', 'remixstlid' => '1 year' ),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'imgur', 'Imgur', 'Imgur, Inc.', $us, 'marketing', 'https://imgur.com/privacy',
		'Mostra immagini ospitate su Imgur, che può usare i dati anche per la pubblicità.', 'Shows images hosted on Imgur, which may also use the data for advertising.',
		array( 'imgur.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'flockler', 'Flockler', 'Flockler Commerce, Inc.', $us_dpf, 'functional', 'https://flockler.com/privacy-policy',
		'Mostra una raccolta di post dai social network.', 'Shows a collection of posts from social networks.',
		array( 'plugins.flockler.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'common-ninja', 'Common Ninja', 'Common Ninja Ltd.', array( 'IL', '' ), 'functional', 'https://www.commoninja.com/privacy',
		'Aggiunge alla pagina riquadri come gallerie, recensioni e conti alla rovescia.', 'Adds boxes to the page such as galleries, reviews and countdowns.',
		array( 'cdn.commoninja.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	/* ───────── Documents, slides and data ───────── */

	$add( 'scribd', 'Scribd', 'Scribd, Inc.', $us, 'functional', 'https://support.scribd.com/hc/en-us/articles/210129366-Global-Privacy-Policy',
		'Mostra documenti ospitati su Scribd.', 'Shows documents hosted on Scribd.',
		array( 'scribd.com/embeds', 'scribd.com/javascripts' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'speaker-deck', 'Speaker Deck', 'Speaker Deck LLC', $us, 'functional', 'https://speakerdeck.com/privacy',
		'Mostra presentazioni.', 'Shows presentations.',
		array( 'speakerdeck.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'flipsnack', 'Flipsnack', 'Flipsnack LLC', $us_dpf, 'functional', 'https://legal.flipsnack.com/privacy-policy',
		'Mostra cataloghi e riviste da sfogliare.', 'Shows catalogues and magazines.',
		array( 'player.flipsnack.com', 'cdn.flipsnack.com' ), array(),
		array( 'embed' => true ) );

	$add( 'miro', 'Miro', 'RealtimeBoard, Inc.', $us_dpf, 'functional', 'https://miro.com/legal/privacy-policy/',
		'Mostra lavagne condivise.', 'Shows shared whiteboards.',
		array( 'miro.com/app' ), array(),
		array( 'embed' => true ) );

	$add( 'padlet', 'Padlet', 'Wallwisher, Inc.', $us_dpf, 'functional', 'https://padlet.com/about/privacy',
		'Mostra bacheche condivise.', 'Shows shared boards.',
		array( 'padlet.com' ), array( '__cf_bm' => '30 minutes' ),
		array( 'embed' => true ) );

	$add( 'airtable', 'Airtable', 'Formagrid Inc', $us, 'functional', 'https://www.airtable.com/company/privacy',
		'Mostra tabelle e moduli.', 'Shows tables and forms.',
		array( 'airtable.com' ), array( 'brw' => '1 year' ),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'flourish', 'Flourish', 'Canva UK Operations Ltd', array( 'GB', '' ), 'functional', 'https://flourish.studio/privacy/',
		'Mostra grafici e dati interattivi.', 'Shows interactive charts and data.',
		array( 'public.flourish.studio', 'flo.uri.sh' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'tableau', 'Tableau Public', 'Salesforce, Inc.', $us_dpf, 'functional', 'https://www.salesforce.com/company/legal/privacy/',
		'Mostra grafici e dati interattivi.', 'Shows interactive charts and data.',
		array( 'public.tableau.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	/* ───────── Forms and surveys ───────── */

	$add( 'wufoo', 'Wufoo', 'SurveyMonkey Europe UC', array( 'IE', 'US', true ), 'functional', 'https://www.surveymonkey.com/mp/legal/privacy/',
		'Mostra moduli e questionari.', 'Shows forms and surveys.',
		array( 'wufoo.com' ), array(),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'wufoo-shortcode/wufoo.php' ) ) );

	$add( 'paperform', 'Paperform', 'Paperform Pty. Ltd.', array( 'AU', 'AU' ), 'functional', 'https://paperform.com/privacy/',
		'Mostra moduli e questionari.', 'Shows forms and surveys.',
		array( 'paperform.co' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'formstack', 'Formstack', 'Intellistack', $us_dpf, 'functional', 'https://www.intellistack.com/legal',
		'Mostra moduli e questionari.', 'Shows forms and surveys.',
		array( 'formstack.com' ), array(),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'formstack/plugin.php' ) ) );

	$add( 'cognito-forms', 'Cognito Forms', 'Cognito, LLC', $us_dpf, 'functional', 'https://www.cognitoforms.com/legal/privacy',
		'Mostra moduli e questionari.', 'Shows forms and surveys.',
		array( 'cognitoforms.com' ), array(),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'cognito-forms/cognito-forms.php' ) ) );

	$add( 'fillout', 'Fillout', 'Restly, Inc.', $us, 'functional', 'https://www.fillout.com/privacy',
		'Mostra moduli e questionari.', 'Shows forms and surveys.',
		array( 'fillout.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'formspree', 'Formspree', 'Formspree, Inc.', $us, 'functional', 'https://formspree.io/legal/privacy-policy/',
		'Riceve i messaggi inviati dai moduli del sito.', 'Receives the messages sent through the site’s forms.',
		array( 'formspree.io' ) );

	$add( 'heyflow', 'Heyflow', 'Heyflow GmbH', array( 'DE', '' ), 'functional', 'https://heyflow.com/legal/data-privacy/',
		'Mostra moduli e questionari.', 'Shows forms and surveys.',
		array( 'heyflow.com', 'heyflow.app' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'riddle', 'Riddle', 'Riddle Technologies AG', array( 'DE', '' ), 'functional', 'https://www.riddle.com/legal/privacy',
		'Mostra quiz e sondaggi.', 'Shows quizzes and polls.',
		array( 'riddle.com' ), array( 'local:riddleStorage' => 'persistent' ),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'opinary', 'Opinary', 'Affinity Global GmbH', array( 'DE', '' ), 'marketing', 'https://opinary.com/privacy-policy/',
		'Mostra sondaggi negli articoli, anche con contenuti pubblicitari.', 'Shows polls in articles, also with advertising content.',
		array( 'widgets.opinary.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'mentimeter', 'Mentimeter', 'Mentimeter AB', array( 'SE', '' ), 'functional', 'https://www.mentimeter.com/legal/privacy-policy',
		'Mostra sondaggi e presentazioni interattive.', 'Shows polls and interactive presentations.',
		array( 'mentimeter.com' ), array( 'visitorToken' => '30 days' ),
		array( 'embed' => true ) );

	/* ───────── Booking, hotels, restaurants and tickets ───────── */

	$add( 'sevenrooms', 'SevenRooms', 'SevenRooms LLC', $us, 'functional', 'https://sevenrooms.com/privacy-policy/',
		'Permette di prenotare un tavolo.', 'Lets visitors book a table.',
		array( 'sevenrooms.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'youcanbookme', 'YouCanBookMe', 'AI Software (Capacity) UK Ltd', array( 'GB', '' ), 'functional', 'https://youcanbook.me/privacy',
		'Permette di prenotare un appuntamento.', 'Lets visitors book an appointment.',
		array( 'youcanbook.me', 'ycb.me' ), array( 'browser-id' => '1 year', 'session-id' => 'session' ),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'bookeo', 'Bookeo', 'Bookeo Pty Ltd', array( 'AU', 'AU' ), 'functional', 'https://www.bookeo.com/privacy/',
		'Permette di prenotare un appuntamento.', 'Lets visitors book an appointment.',
		array( 'bookeo.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'lodgify', 'Lodgify', 'Codebay Solutions Ltd', array( 'GB', '' ), 'functional', 'https://www.lodgify.com/privacy/',
		'Mostra la disponibilità degli alloggi e permette di prenotare.', 'Shows the availability of accommodation and lets visitors book.',
		array( 'lodgify.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'cloudbeds', 'Cloudbeds', 'Digital Arbitrage, Inc.', $us, 'functional', 'https://www.cloudbeds.com/privacy-policy/',
		'Mostra disponibilità e prezzi delle camere e permette di prenotare.', 'Shows room availability and prices and lets visitors book.',
		array( 'hotels.cloudbeds.com', 'static1.cloudbeds.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'bokun', 'Bókun', 'Tripadvisor LLC', $us, 'functional', 'https://www.bokun.io/privacy-policy',
		'Permette di prenotare visite, escursioni e attività.', 'Lets visitors book tours, trips and activities.',
		array( 'widgets.bokun.io' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'ticket-tailor', 'Ticket Tailor', 'Zimma Ltd', array( 'GB', '' ), 'functional', 'https://www.tickettailor.com/legal/privacy-policy',
		'Permette di acquistare biglietti per eventi.', 'Lets visitors buy event tickets.',
		array( 'tickettailor.com' ), array(),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'ticket-tailor/ticket-tailor-sell-tickets-online.php' ) ) );

	/* ───────── Chat and support ───────── */

	$add( 'chaport', 'Chaport', 'Chaport Inc.', $us, 'functional', 'https://www.chaport.com/privacy',
		'Permette di chattare con chi gestisce il sito.', 'Lets visitors chat with the site’s staff.',
		array( 'app.chaport.com' ), array(),
		array( 'plugins' => array( 'chaport/chaport.php' ) ) );

	$add( 'callbell', 'Callbell', 'Callbell S.A.S.', array( 'FR', '' ), 'functional', 'https://www.callbell.eu/en/privacy-policy/',
		'Permette di chattare con chi gestisce il sito.', 'Lets visitors chat with the site’s staff.',
		array( 'dash.callbell.eu' ) );

	$add( 'reamaze', 'Re:amaze', 'Lantirn, Inc.', $us_dpf, 'functional', 'https://www.reamaze.com/privacy',
		'Permette di chattare con chi gestisce il sito.', 'Lets visitors chat with the site’s staff.',
		array( 'cdn.reamaze.com' ), array(),
		array( 'plugins' => array( 'reamaze/reamaze.php' ) ) );

	$add( 'front', 'Front', 'FrontApp, Inc.', $us_dpf, 'functional', 'https://front.com/legal/privacy-notice',
		'Permette di chattare con chi gestisce il sito.', 'Lets visitors chat with the site’s staff.',
		array( 'chat-assets.frontapp.com' ), array(),
		array( 'inline' => array( 'FrontChat(' ) ) );

	$add( 'voiceflow', 'Voiceflow', 'Voiceflow, Inc.', array( 'CA', '' ), 'functional', 'https://www.voiceflow.com/privacy',
		'Permette di chattare con un assistente automatico.', 'Lets visitors chat with an automated assistant.',
		array( 'cdn.voiceflow.com' ) );

	$add( 'chatbase', 'Chatbase', 'Chatbase Inc.', $us, 'functional', 'https://www.chatbase.com/legal/privacy',
		'Permette di chattare con un assistente automatico.', 'Lets visitors chat with an automated assistant.',
		array( 'chatbase.co' ), array(),
		array( 'inline' => array( 'chatbaseConfig', 'window.chatbase' ) ) );

	$add( 'usersnap', 'Usersnap', 'Usersnap GmbH', array( 'AT', '' ), 'functional', 'https://usersnap.com/privacy-policy',
		'Permette di inviare segnalazioni e opinioni sulle pagine.', 'Lets visitors send reports and feedback about the pages.',
		array( 'widget.usersnap.com' ) );

	/* ───────── Newsletters, pop-ups and notifications ───────── */

	$add( 'drip', 'Drip', 'Drip Software LLC', $us, 'marketing', 'https://www.drip.com/privacy',
		'Mostra moduli di iscrizione e segue le visite per inviare e-mail mirate.', 'Shows sign-up forms and tracks visits to send targeted e-mails.',
		array( 'tag.getdrip.com', 'api.getdrip.com' ), array(),
		array( 'inline' => array( '_dcq' ) ) );

	$add( 'benchmark-email', 'Benchmark Email', 'Polaris Software, LLC', $us, 'marketing', 'https://www.benchmarkemail.com/privacy-policy/',
		'Mostra moduli di iscrizione alla newsletter e ne misura i risultati.', 'Shows newsletter sign-up forms and measures results.',
		array( 'lb.benchmarkemail.com' ), array( 'ASP.NET_SessionId' => 'session', 'AWSALB*' => '7 days', 'sourcetracking' => '4 months' ),
		array( 'plugins' => array( 'benchmark-email-lite/benchmark-email-lite.php' ) ) );

	$add( 'beehiiv', 'beehiiv', 'beehiiv Inc.', $us, 'marketing', 'https://www.beehiiv.com/privacy',
		'Mostra moduli di iscrizione alla newsletter e ne misura i risultati.', 'Shows newsletter sign-up forms and measures results.',
		array( 'embeds.beehiiv.com', 'subscribe-forms.beehiiv.com' ), array( '__cf_bm' => '30 minutes' ),
		array( 'embed' => true ) );

	$add( 'customer-io', 'Customer.io', 'Peaberry Software Inc.', $us_dpf, 'marketing', 'https://customer.io/legal/privacy-policy',
		'Segue le visite per inviare messaggi mirati.', 'Tracks visits to send targeted messages.',
		array( 'assets.customer.io', 'cdp.customer.io', 'track.customer.io' ), array(),
		array( 'inline' => array( '_cio.' ) ) );

	$add( 'webpushr', 'Webpushr', 'Webpushr Inc.', $us, 'marketing', 'https://www.webpushr.com/privacy-policy',
		'Invia notifiche al browser di chi le ha richieste.', 'Sends notifications to browsers that asked for them.',
		array( 'cdn.webpushr.com' ), array( 'local:_webpushr*' => 'persistent' ),
		array( 'plugins' => array( 'webpushr-web-push-notifications/push.php' ) ) );

	$add( 'wonderpush', 'WonderPush', 'WonderPush', array( 'FR', '' ), 'marketing', 'https://www.wonderpush.com/policies/privacy/',
		'Invia notifiche al browser di chi le ha richieste.', 'Sends notifications to browsers that asked for them.',
		array( 'wonderpush.com' ), array(),
		array( 'plugins' => array( 'wonderpush-web-push-notifications/wonderpush.php' ) ) );

	$add( 'izooto', 'iZooto', 'Datability Technologies Pvt. Ltd.', array( 'IN', 'IN' ), 'marketing', 'https://izooto.com/privacy-policy',
		'Invia notifiche al browser di chi le ha richieste.', 'Sends notifications to browsers that asked for them.',
		array( 'cdn.izooto.com' ) );

	$add( 'privy', 'Privy', 'Privy Operations, LLC', $us, 'marketing', 'https://www.privy.com/privacy',
		'Mostra finestre e moduli di iscrizione e ne misura i risultati.', 'Shows pop-ups and sign-up forms and measures results.',
		array( 'widget.privy.com' ) );

	$add( 'justuno', 'Justuno', 'Justuno, Inc', $us, 'marketing', 'https://www.justuno.com/legal/privacy-policy',
		'Mostra finestre e moduli di iscrizione e ne misura i risultati.', 'Shows pop-ups and sign-up forms and measures results.',
		array( 'cdn.jst.ai', 'justuno.com' ), array( 'local:ju*' => 'persistent' ),
		array( 'inline' => array( 'ju_num' ), 'plugins' => array( 'justuno/justuno.php' ) ) );

	$add( 'wisepops', 'Wisepops', 'Wisepops SAS', array( 'FR', '' ), 'marketing', 'https://wisepops.com/privacy-policy',
		'Mostra finestre e moduli di iscrizione e ne misura i risultati.', 'Shows pop-ups and sign-up forms and measures results.',
		array( 'wisepops.net', 'loader.wisepops.com' ) );

	$add( 'hello-bar', 'Hello Bar', 'Hello Bar LLC', $us, 'marketing', 'https://www.hellobar.com/privacy-policy/',
		'Mostra finestre e moduli di iscrizione e ne misura i risultati.', 'Shows pop-ups and sign-up forms and measures results.',
		array( 'my.hellobar.com' ), array(),
		array( 'plugins' => array( 'hellobar/hellobar.php' ) ) );

	$add( 'getsitecontrol', 'Getsitecontrol', 'Getwebcraft Ltd', array( 'CY', '' ), 'marketing', 'https://getsitecontrol.com/privacy/',
		'Mostra finestre e moduli di iscrizione e ne misura i risultati.', 'Shows pop-ups and sign-up forms and measures results.',
		array( 'getsitecontrol.com' ), array(),
		array( 'plugins' => array( 'getsitecontrol/get-site-control.php' ) ) );

	/* ───────── Reviews ───────── */

	$add( 'feefo', 'Feefo', 'Feefo Holdings Ltd', array( 'GB', '' ), 'functional', 'https://business.feefo.com/privacy-policy',
		'Mostra le recensioni raccolte con Feefo.', 'Shows reviews collected with Feefo.',
		array( 'api.feefo.com' ), array( '__cf_bm' => '30 minutes' ),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'okendo', 'Okendo', 'Okendo Pty Ltd', array( 'AU', 'AU' ), 'functional', 'https://okendo.io/legal-end-users/privacy/',
		'Mostra le recensioni raccolte con Okendo.', 'Shows reviews collected with Okendo.',
		array( 'okendo.io' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'stamped', 'Stamped', 'WeCommerce Holdings Limited Partnership', array( 'CA', '' ), 'functional', 'https://website.stamped.io/privacy-policy/',
		'Mostra le recensioni raccolte con Stamped.', 'Shows reviews collected with Stamped.',
		array( 'stamped.io' ), array(),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'stampedio-product-reviews/stampedio-product-reviews.php' ) ) );

	$add( 'reviews-io', 'REVIEWS.io', 'REVIEWS.io Limited', array( 'GB', '' ), 'functional', 'https://www.reviews.io/legal/user-privacy-policy',
		'Mostra le recensioni raccolte con REVIEWS.io.', 'Shows reviews collected with REVIEWS.io.',
		array( 'widget.reviews.io', 'widget.reviews.co.uk' ), array( '__cf_bm' => '30 minutes' ),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'reviewscouk-for-woocommerce/woocommerce-reviews.php' ) ) );

	$add( 'bazaarvoice', 'Bazaarvoice', 'Bazaarvoice, Inc.', $us_dpf, 'functional', 'https://www.bazaarvoice.com/legal/privacy-policy',
		'Mostra le recensioni raccolte con Bazaarvoice.', 'Shows reviews collected with Bazaarvoice.',
		array( 'bazaarvoice.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'kiyoh', 'Kiyoh', 'Klantenvertellen B.V.', array( 'NL', '' ), 'functional', 'https://www.kiyoh.com/privacybeleid/',
		'Mostra le recensioni raccolte con Kiyoh.', 'Shows reviews collected with Kiyoh.',
		array( 'kiyoh.com' ), array( 'kvcookie' => '2 days' ),
		array( 'embed' => true ) );

	$add( 'webwinkelkeur', 'WebwinkelKeur', 'WebwinkelKeur B.V.', array( 'NL', '' ), 'functional', 'https://www.webwinkelkeur.nl/page/privacybeleid',
		'Mostra il marchio di fiducia e le recensioni del negozio.', 'Shows the trust mark and the reviews of the shop.',
		array( 'dashboard.webwinkelkeur.nl' ), array(),
		array( 'plugins' => array( 'webwinkelkeur/webwinkelkeur.php' ) ) );

	/* ───────── Payments and shops ───────── */

	$add( 'redsys', 'Redsys', 'Redsys Servicios de Procesamiento, S.L.', array( 'ES', '' ), 'necessary', 'https://redsys.es/politica-de-privacidad',
		'Elabora i pagamenti e previene le frodi.', 'Processes payments and prevents fraud.',
		array( 'sis.redsys.es' ), array(),
		array( 'plugins' => array( 'woo-redsys-gateway-light/woocommerce-redsys.php' ) ) );

	$add( 'multisafepay', 'MultiSafepay', 'MultiSafepay B.V.', array( 'NL', '' ), 'necessary', 'https://www.multisafepay.com/privacy-cookies',
		'Elabora i pagamenti e previene le frodi.', 'Processes payments and prevents fraud.',
		array( 'multisafepay.com' ), array(),
		array( 'plugins' => array( 'multisafepay/multisafepay.php' ) ) );

	$add( 'trustly', 'Trustly', 'Trustly Group AB', array( 'SE', '' ), 'necessary', 'https://www.trustly.com/legal-hub',
		'Elabora i pagamenti con bonifico.', 'Processes payments by bank transfer.',
		array( 'trustly.com' ) );

	$add( 'gocardless', 'GoCardless', 'GoCardless Ltd', array( 'GB', '' ), 'necessary', 'https://gocardless.com/privacy',
		'Elabora i pagamenti con addebito sul conto.', 'Processes payments by direct debit.',
		array( 'pay.gocardless.com' ), array( '__cf_bm' => '30 minutes' ),
		array( 'plugins' => array( 'woocommerce-gateway-gocardless/woocommerce-gateway-gocardless.php' ) ) );

	$add( 'twint', 'TWINT', 'TWINT AG', array( 'CH', '' ), 'necessary', 'https://www.twint.ch/en/data-privacy/',
		'Elabora i pagamenti e previene le frodi.', 'Processes payments and prevents fraud.',
		array( 'pay.twint.ch' ) );

	$add( 'lemon-squeezy', 'Lemon Squeezy', 'Sold through Link, LLC', $us, 'necessary', 'https://www.lemonsqueezy.com/privacy',
		'Permette di acquistare prodotti digitali.', 'Lets visitors buy digital products.',
		array( 'lemonsqueezy.com' ), array(),
		array( 'plugins' => array( 'lemon-squeezy/lemonsqueezy.php' ) ) );

	$add( 'gumroad', 'Gumroad', 'Gumroad, Inc.', $us, 'functional', 'https://gumroad.com/privacy',
		'Permette di acquistare prodotti digitali.', 'Lets visitors buy digital products.',
		array( 'gumroad.com' ), array(),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'gumroad/gumroad.php' ) ) );

	/* ───────── Maps ───────── */

	$add( 'stadia-maps', 'Stadia Maps', 'Stadia Maps, Inc.', $us, 'functional', 'https://stadiamaps.com/privacy/privacy-policy/',
		'Mostra mappe interattive.', 'Shows interactive maps.',
		array( 'tiles.stadiamaps.com' ), array(),
		array( 'embed' => true ) );

	$add( 'thunderforest', 'Thunderforest', 'Gravitystorm Ltd', array( 'GB', '' ), 'functional', 'https://www.thunderforest.com/privacy/',
		'Mostra mappe interattive.', 'Shows interactive maps.',
		array( 'tile.thunderforest.com' ), array(),
		array( 'embed' => true ) );

	/* ───────── Fonts, images and libraries ───────── */

	$add( 'icons8', 'Icons8', 'Icons8 LLC', $us, 'functional', 'https://icons8.com/privacy-policy',
		'Mostra le icone scaricandole dai server del fornitore.', 'Displays icons downloaded from the provider’s servers.',
		array( 'img.icons8.com', 'maxst.icons8.com' ) );

	/* ───────── Accessibility and translation ───────── */

	$add( 'recite-me', 'Recite Me', 'Recite Me Ltd', array( 'GB', '' ), 'functional', 'https://reciteme.com/policies/privacy-policy/',
		'Legge le pagine ad alta voce e ne adatta la visualizzazione.', 'Reads pages aloud and adjusts how they are displayed.',
		array( 'api.reciteme.com' ) );

	$add( 'localize', 'Localize', 'Localize Corporation', $us_dpf, 'functional', 'https://localizejs.com/legal/privacy-notice',
		'Traduce le pagine e ricorda la lingua scelta.', 'Translates pages and remembers the chosen language.',
		array( 'global.localizecdn.com', 'localizejs.com' ), array(),
		array( 'plugins' => array( 'localize/localize.php' ) ) );

	/* ───────── Weather, markets and other boxes ───────── */

	$add( 'accuweather', 'AccuWeather', 'AccuWeather, Inc.', $us, 'marketing', 'https://legal.accuweather.com/privacy-policy/',
		'Mostra le previsioni del tempo e può usare i dati per la pubblicità.', 'Shows the weather forecast and may use the data for advertising.',
		array( 'oap.accuweather.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'bandsintown', 'Bandsintown', 'Bandsintown Group Inc.', $us, 'functional', 'https://corp.bandsintown.com/privacy',
		'Mostra le date dei concerti.', 'Shows concert dates.',
		array( 'widgetv3.bandsintown.com', 'widget.bandsintown.com', 'rest.bandsintown.com' ), array(),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'bandsintown/bandsintown.php' ) ) );

	$add( 'wordwall', 'Wordwall', 'Visual Education Ltd', array( 'GB', '' ), 'functional', 'https://wordwall.net/privacy',
		'Mostra quiz e giochi didattici.', 'Shows quizzes and learning games.',
		array( 'wordwall.net' ), array( '_cfuvid' => 'session' ),
		array( 'embed' => true ) );

	/* ───────── Jobs ───────── */

	$add( 'greenhouse', 'Greenhouse', 'Greenhouse Software, Inc.', $us_dpf, 'functional', 'https://www.greenhouse.com/privacy-policy',
		'Mostra le offerte di lavoro e raccoglie le candidature.', 'Shows job openings and collects applications.',
		array( 'greenhouse.io' ), array(),
		array( 'embed' => true, 'notice' => true, 'plugins' => array( 'greenhouse-job-board/greenhouse-job-board.php' ) ) );

	$add( 'workable', 'Workable', 'Workable Software Ltd', array( 'GB', 'US', true ), 'functional', 'https://www.workable.com/privacy',
		'Mostra le offerte di lavoro e raccoglie le candidature.', 'Shows job openings and collects applications.',
		array( 'workable.com', 'dcvxs6ggqztsa.cloudfront.net' ), array( '__cf_bm' => '30 minutes' ),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'lever', 'Lever', 'Employ Inc.', $us_dpf, 'functional', 'https://www.employinc.com/privacy',
		'Mostra le offerte di lavoro e raccoglie le candidature.', 'Shows job openings and collects applications.',
		array( 'jobs.lever.co', 'api.lever.co' ), array( '__cf_bm' => '30 minutes' ),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'recruitee', 'Recruitee', 'Recruitee B.V.', array( 'NL', '' ), 'functional', 'https://tellent.com/privacy-policy',
		'Mostra le offerte di lavoro e raccoglie le candidature.', 'Shows job openings and collects applications.',
		array( 'recruitee.com', 'd10zminp1cyta8.cloudfront.net' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'teamtailor', 'Teamtailor', 'Teamtailor AB', array( 'SE', '' ), 'functional', 'https://www.teamtailor.com/en/privacy-policy/',
		'Mostra le offerte di lavoro e raccoglie le candidature.', 'Shows job openings and collects applications.',
		array( 'teamtailor-cdn.com', 'teamtailor.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'smartrecruiters', 'SmartRecruiters', 'SmartRecruiters, Inc.', $us_dpf, 'functional', 'https://www.smartrecruiters.com/legal/general-privacy-policy/',
		'Mostra le offerte di lavoro e raccoglie le candidature.', 'Shows job openings and collects applications.',
		array( 'smartrecruiters.com' ), array( 'AWSALB*' => '7 days' ),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'bamboohr', 'BambooHR', 'Bamboo HR LLC', $us_dpf, 'functional', 'https://www.bamboohr.com/legal/privacy-policy',
		'Mostra le offerte di lavoro e raccoglie le candidature.', 'Shows job openings and collects applications.',
		array( 'bamboohr.com' ), array( '_cfuvid' => 'session' ),
		array( 'embed' => true, 'notice' => true ) );

	/* ───────── Donations and support ───────── */

	$add( 'raisenow', 'RaiseNow', 'RaiseNow AG', array( 'CH', '' ), 'functional', 'https://www.raisenow.com/en/privacy-policy',
		'Permette di fare una donazione.', 'Lets visitors make a donation.',
		array( 'tamaro.raisenow.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'iraiser', 'iRaiser', 'iRaiser', array( 'FR', '' ), 'functional', 'https://www.iraiser.com/privacy-data-policy',
		'Permette di fare una donazione.', 'Lets visitors make a donation.',
		array( 'iraiser.eu' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'helloasso', 'HelloAsso', 'HelloAsso SAS', array( 'FR', '' ), 'functional', 'https://info.helloasso.com/mentions-legales',
		'Permette di fare una donazione.', 'Lets visitors make a donation.',
		array( 'helloasso.com' ), array( '__cf_bm' => '30 minutes' ),
		array( 'embed' => true, 'plugins' => array( 'helloasso/hello-asso.php' ) ) );

	$add( 'justgiving', 'JustGiving', 'Giving.com Ltd', array( 'GB', '' ), 'functional', 'https://www.justgiving.com/about/info/privacy-policy',
		'Permette di fare una donazione.', 'Lets visitors make a donation.',
		array( 'justgiving.com' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	$add( 'betterplace', 'betterplace.org', 'betterplace.org gGmbH', array( 'DE', '' ), 'functional', 'https://www.betterplace.org/c/regeln/datenschutz',
		'Permette di fare una donazione.', 'Lets visitors make a donation.',
		array( 'betterplace.org' ), array(),
		array( 'embed' => true, 'notice' => true ) );

	/* ───────── Bot protection ───────── */

	$add( 'geetest', 'GeeTest', 'Wuhan Jiyi Network Technology Co., Ltd.', array( 'CN', 'CN' ), 'functional', 'https://www.geetest.com/en/legal/privacy-policy',
		'Distingue le persone dai programmi automatici nei moduli.', 'Tells people from automated programs in forms.',
		array( 'geetest.com' ), array(),
		array( 'inline' => array( 'initGeetest' ), 'plugins' => array( 'geetest/geetest.php' ) ) );

	$add( 'arkose', 'Arkose Labs', 'Arkose Labs, Inc.', $us_dpf, 'functional', 'https://www.arkoselabs.com/privacy-policy',
		'Distingue le persone dai programmi automatici nei moduli.', 'Tells people from automated programs in forms.',
		array( 'arkoselabs.com', 'funcaptcha.com' ) );

	$add( 'human-security', 'HUMAN', 'Human Security, Inc.', $us, 'necessary', 'https://www.humansecurity.com/privacy-policy/',
		'Protegge il sito dal traffico automatico e dagli attacchi.', 'Protects the site from automated traffic and attacks.',
		array( 'px-cloud.net', 'px-cdn.net', 'perimeterx.net' ), array( '_px*' => '6 minutes', '_pxhd' => '1 year', '_pxvid' => '1 year', '_pxff_*' => '1 day', '_pxde' => '5 days', 'pxcts' => 'session' ),
		array( 'verified' => true ) );

	$add( 'aws-waf', 'AWS WAF', 'Amazon Web Services EMEA SARL', array( 'LU', 'US', true ), 'necessary', 'https://aws.amazon.com/privacy/',
		'Protegge il sito dal traffico automatico e dagli attacchi.', 'Protects the site from automated traffic and attacks.',
		array( 'awswaf.com' ) );

	/* ───────── Statistics ───────── */

	$add( 'clicky', 'Clicky', 'Roxr Software Ltd', $us_dpf, 'analytics', 'https://clicky.com/terms/privacy',
		'Conta le visite e mostra quali pagine sono più lette.', 'Counts visits and shows which pages are read most.',
		array( 'getclicky.com' ), array( '_jsuid' => '1 year', '_first_pageview' => '10 minutes', '_heatmaps_g2g_*' => '10 minutes', '_referrer_og' => '30 days', '_utm_og' => '30 days', '_custom_data_*' => '30 days', '_no_tracky_*' => '1 hour' ),
		array( 'inline' => array( 'clicky_site_ids' ), 'plugins' => array( 'clicky/clicky.php' ), 'verified' => true ) );

	$add( 'parsely', 'Parse.ly', 'WPVIP Inc.', $us_dpf, 'analytics', 'https://wpvip.com/privacy/',
		'Conta le visite e mostra quali pagine sono più lette.', 'Counts visits and shows which pages are read most.',
		array( 'cdn.parsely.com', 'pixel.parsely.com' ), array( '_parsely_visitor' => '13 months', '_parsely_session' => '30 minutes', '_parsely_tpa_blocked' => '12 hours' ),
		array( 'plugins' => array( 'wp-parsely/wp-parsely.php' ), 'verified' => true ) );

	$add( 'countly', 'Countly', 'Countly Ltd.', array( 'GB', '' ), 'analytics', 'https://countly.com/privacy',
		'Conta le visite e mostra quali pagine sono più lette.', 'Counts visits and shows which pages are read most.',
		array( 'count.ly' ), array( 'local:cly_*' => 'persistent' ),
		array( 'inline' => array( 'Countly.init' ) ) );

	$add( 'kissmetrics', 'Kissmetrics', 'Kissmetrics Holdings Inc.', $us, 'analytics', 'https://kissmetrics.io/privacy',
		'Conta le visite e mostra quali pagine sono più lette.', 'Counts visits and shows which pages are read most.',
		array( 'scripts.kissmetrics.com', 'scripts.kissmetrics.io', 'i.kissmetrics.com', 'i.kissmetrics.io', 'trk.kissmetrics.io' ), array(),
		array( 'inline' => array( '_kmq' ) ) );

	$add( 'woopra', 'Woopra', 'Woopra, Inc.', $us_dpf, 'analytics', 'https://www.woopra.com/privacy',
		'Conta le visite e mostra quali pagine sono più lette.', 'Counts visits and shows which pages are read most.',
		array( 'woopra.com' ), array( 'wooTracker' => '2 years' ),
		array( 'inline' => array( 'woopra.track(' ), 'plugins' => array( 'woopra/woopra.php' ), 'verified' => true ) );

	$add( 'histats', 'Histats', 'Histats', array( '', '' ), 'analytics', 'https://www.histats.com/',
		'Conta le visite e mostra quali pagine sono più lette.', 'Counts visits and shows which pages are read most.',
		array( 'histats.com' ), array( 'HstCfa*' => '1 year', 'HstCla*' => '1 year', 'HstCmu*' => '1 year', 'HstPn*' => '1 year', 'HstPt*' => '1 year', 'HstCnv*' => '1 year', 'HstCns*' => '1 year' ),
		array( 'inline' => array( '_Hasync' ) ) );

	$add( 'gosquared', 'GoSquared', 'Go Squared Ltd', array( 'GB', '' ), 'analytics', 'https://www.gosquared.com/legal/privacy/',
		'Conta le visite e mostra quali pagine sono più lette.', 'Counts visits and shows which pages are read most.',
		array( 'gosquared.com', 'd1l6p2sc9645hc.cloudfront.net' ), array( 'gs_u_*' => '2 years', 'gs_v_*' => 'session', 'gs_p_*' => 'session' ) );

	$add( 'etracker', 'etracker', 'etracker GmbH', array( 'DE', '' ), 'analytics', 'https://www.etracker.com/en/data-protection-by-etracker/',
		'Conta le visite e mostra quali pagine sono più lette.', 'Counts visits and shows which pages are read most.',
		array( 'etracker.com', 'etracker.de' ), array( '_et_coid' => '720 days', 'et_oi_v2' => '720 days', 'session:et_scroll_depth' => 'session', 'isSdEnabled' => '1 day' ),
		array( 'plugins' => array( 'etracker/etracker.php' ), 'verified' => true ) );

	$add( 'mapp-intelligence', 'Mapp Intelligence (Webtrekk)', 'Mapp Digital Germany GmbH', array( 'DE', '' ), 'analytics', 'https://mapp.com/privacy/',
		'Conta le visite e mostra quali pagine sono più lette.', 'Counts visits and shows which pages are read most.',
		array( 'webtrekk.net', 'wt-eu02.net' ), array( 'wt3_eid' => '6 months', 'wteid_*' => '6 months', 'wt3_sid' => 'session', 'wtsid_*' => 'session', 'wt_rla' => 'session' ),
		array( 'verified' => true ) );

	$add( 'siteimprove', 'Siteimprove Analytics', 'Siteimprove A/S', array( 'DK', '' ), 'analytics', 'https://www.siteimprove.com/privacy/',
		'Conta le visite e mostra quali pagine sono più lette.', 'Counts visits and shows which pages are read most.',
		array( 'siteimproveanalytics.com', 'siteimproveanalytics.io' ), array( 'nmstat' => '1000 days' ),
		array( 'verified' => true ) );

	$add( 'inspectlet', 'Inspectlet', 'Inspectlet, Inc.', $us, 'analytics', 'https://www.inspectlet.com/legal',
		'Registra clic, scorrimento e percorsi nelle pagine per capire come migliorarle.', 'Records clicks, scrolling and paths through the pages to see how to improve them.',
		array( 'inspectlet.com' ), array( '__insp_*' => '1 year' ),
		array( 'inline' => array( 'window.__insp' ) ) );

	$add( 'logrocket', 'LogRocket', 'LogRocket, Inc.', $us_dpf, 'analytics', 'https://logrocket.com/privacy',
		'Registra clic, scorrimento e percorsi nelle pagine per capire come migliorarle.', 'Records clicks, scrolling and paths through the pages to see how to improve them.',
		array( 'logrocket.io', 'logrocket.com', 'lr-ingest.io', 'lr-ingest.com', 'lr-in.com', 'lr-in-prod.com' ), array( '_lr_tabs_*' => '1 day', '_lr_hb_*' => '1 day', 'local:_lr_*' => 'persistent' ),
		array( 'inline' => array( 'LogRocket.init' ) ) );

	$add( 'quantum-metric', 'Quantum Metric', 'Quantum Metric, Inc.', $us_dpf, 'analytics', 'https://www.quantummetric.com/legal/privacy-policy',
		'Registra clic, scorrimento e percorsi nelle pagine per capire come migliorarle.', 'Records clicks, scrolling and paths through the pages to see how to improve them.',
		array( 'quantummetric.com' ), array( 'QuantumMetricUserID' => '1 year', 'QuantumMetricSessionID' => '30 minutes' ) );

	$add( 'pendo', 'Pendo', 'Pendo.io, Inc.', $us_dpf, 'analytics', 'https://www.pendo.io/legal/privacy-policy/',
		'Registra l’uso delle pagine e mostra guide e messaggi.', 'Records how the pages are used and shows guides and messages.',
		array( 'pendo.io' ), array( 'local:_pendo_*' => 'persistent' ),
		array( 'inline' => array( 'pendo.initialize' ), 'verified' => true ) );

	$add( 'userpilot', 'Userpilot', 'Userpilot, Inc.', $us_dpf, 'analytics', 'https://userpilot.com/privacy-policy/',
		'Registra l’uso delle pagine e mostra guide e messaggi.', 'Records how the pages are used and shows guides and messages.',
		array( 'js.userpilot.io' ), array( 'local:userpilot*' => 'persistent' ),
		array( 'inline' => array( 'userpilot.initialize' ) ) );

	$add( 'datadog-rum', 'Datadog RUM', 'Datadog, Inc.', $us_dpf, 'analytics', 'https://www.datadoghq.com/legal/privacy/',
		'Controlla velocità ed errori delle pagine.', 'Monitors page speed and errors.',
		array( 'datadoghq-browser-agent.com', 'browser-intake-datadoghq.com', 'browser-intake-datadoghq.eu' ), array( '_dd_s' => '15 minutes' ),
		array( 'inline' => array( 'DD_RUM' ) ) );

	$add( 'dynatrace', 'Dynatrace', 'Dynatrace, LLC', $us_dpf, 'analytics', 'https://www.dynatrace.com/company/trust-center/privacy/',
		'Controlla velocità ed errori delle pagine.', 'Monitors page speed and errors.',
		array( 'js-cdn.dynatrace.com', 'live.dynatrace.com' ), array( 'dtCookie*' => 'session', 'dtPC*' => 'session', 'dtSa*' => 'session', 'rxvt*' => 'session', 'rxVisitor*' => 'session', 'dtUSR_*' => '2 years' ),
		array( 'verified' => true ) );

	$add( 'akamai-mpulse', 'Akamai mPulse', 'Akamai Technologies, Inc.', $us_dpf, 'analytics', 'https://www.akamai.com/legal/privacy-statement',
		'Controlla velocità ed errori delle pagine.', 'Monitors page speed and errors.',
		array( 'go-mpulse.net', 'mpstat.us' ), array( 'RT' => '7 days', 'BOOMR_CONSENT' => '1 year' ),
		array( 'verified' => true ) );

	$add( 'pingdom', 'Pingdom', 'SolarWinds Worldwide, LLC', $us, 'analytics', 'https://www.solarwinds.com/legal/privacy',
		'Controlla velocità ed errori delle pagine.', 'Monitors page speed and errors.',
		array( 'rum-static.pingdom.net', 'rum-collector.pingdom.net', 'rum-collector-2.pingdom.net' ), array(),
		array( 'inline' => array( '_prum' ) ) );

	$add( 'raygun', 'Raygun', 'Raygun Limited', array( 'NZ', 'NZ' ), 'analytics', 'https://raygun.com/privacy',
		'Segnala gli errori tecnici delle pagine.', 'Reports technical errors on pages.',
		array( 'cdn.raygun.io', 'api.raygun.io' ), array( 'raygun4js-*' => '1 year' ),
		array( 'inline' => array( 'rg4js(' ) ) );

	$add( 'bugsnag', 'BugSnag', 'SmartBear Software Inc.', $us, 'analytics', 'https://smartbear.com/privacy/',
		'Segnala gli errori tecnici delle pagine.', 'Reports technical errors on pages.',
		array( 'notify.bugsnag.com', 'sessions.bugsnag.com', 'd2wy8f7a9ursnm.cloudfront.net' ), array( 'local:bugsnag-anonymous-id' => 'persistent' ),
		array( 'inline' => array( 'Bugsnag.start' ) ) );

	$add( 'pirsch', 'Pirsch', 'Emvi Software GmbH', array( 'DE', '' ), 'analytics', 'https://pirsch.io/privacy',
		'Conta le visite e mostra quali pagine sono più lette.', 'Counts visits and shows which pages are read most.',
		array( 'api.pirsch.io' ), array(),
		array( 'verified' => true ) );

	$add( 'publytics', 'Publytics', 'Money.it S.r.l.', array( 'IT', '' ), 'analytics', 'https://publytics.net/privacy-policy',
		'Conta le visite e mostra quali pagine sono più lette.', 'Counts visits and shows which pages are read most.',
		array( 'api.publytics.net' ), array(),
		array( 'plugins' => array( 'publytics/publytics.php' ), 'verified' => true ) );

	$add( 'twipla', 'TWIPLA (Visitor Analytics)', 'Visitor Analytics GmbH', array( 'DE', '' ), 'analytics', 'https://www.twipla.com/en/privacy',
		'Conta le visite e mostra quali pagine sono più lette.', 'Counts visits and shows which pages are read most.',
		array( 'visitor-analytics.io' ) );

	$add( 'metricool', 'Metricool', 'Metricool Software, S.L.', array( 'ES', '' ), 'analytics', 'https://metricool.com/privacy-policy/',
		'Conta le visite e mostra quali pagine sono più lette.', 'Counts visits and shows which pages are read most.',
		array( 'tracker.metricool.com' ), array(),
		array( 'inline' => array( 'beTracker.t(' ), 'plugins' => array( 'metricool/metricool.php' ) ) );

	$add( 'gemius', 'Gemius', 'Gemius S.A.', array( 'PL', '' ), 'analytics', 'https://gemius.com/privacy-policy/',
		'Misura il pubblico del sito per le ricerche di mercato.', 'Measures the audience of the site for market research.',
		array( 'gemius.pl' ), array( '__gfp_64b' => '13 months' ),
		array( 'inline' => array( 'gemius_identifier' ) ) );

	$add( 'infonline', 'INFOnline (IVW)', 'INFOnline GmbH', array( 'DE', '' ), 'analytics', 'https://www.infonline.de/datenschutz/',
		'Misura il pubblico del sito per le ricerche di mercato.', 'Measures the audience of the site for market research.',
		array( 'ioam.de', 'iocnt.net' ), array( 'ioam2018' => '1 year', 'local:ioam2018' => 'persistent' ) );

	$add( 'nielsen-digital', 'Nielsen Digital', 'The Nielsen Company (US), LLC', $us_dpf, 'analytics', 'https://www.nielsen.com/legal/privacy-principles/digital-measurement-privacy-statement/',
		'Misura il pubblico del sito per le ricerche di mercato.', 'Measures the audience of the site for market research.',
		array( 'imrworldwide.com', 'nmrodam.com' ), array( 'IMRID' => '13 months', 'nol_fpid' => '180 days', 'local:nol_*' => 'persistent' ),
		array( 'verified' => true ) );

	$add( 'baidu-tongji', 'Baidu Analytics', 'Beijing Baidu Netcom Science Technology Co., Ltd.', array( 'CN', 'CN' ), 'analytics', 'https://privacy.baidu.com/',
		'Conta le visite e mostra quali pagine sono più lette.', 'Counts visits and shows which pages are read most.',
		array( 'hm.baidu.com' ), array( 'Hm_lvt_*' => '1 year', 'Hm_lpvt_*' => 'session' ),
		array( 'inline' => array( '_hmt.push' ) ) );

	/* ───────── Statistics plugins that store cookies ───────── */

	$add( 'slimstat', 'Slimstat Analytics', '', array( '', '' ), 'analytics', '',
		'Conta le visite e mostra quali pagine sono più lette.', 'Counts visits and shows which pages are read most.',
		array( '/wp-content/plugins/wp-slimstat/wp-slimstat' ), array( 'slimstat_tracking_code' => '30 minutes', 'slimstat_gdpr_consent' => '1 year' ),
		array( 'first_party' => true, 'plugins' => array( 'wp-slimstat/wp-slimstat.php' ), 'verified' => true ) );

	$add( 'burst', 'Burst Statistics', '', array( '', '' ), 'analytics', '',
		'Conta le visite e mostra quali pagine sono più lette.', 'Counts visits and shows which pages are read most.',
		array( '/wp-content/plugins/burst-statistics/assets/js/build/burst.', '/wp-content/plugins/burst-statistics/assets/js/build/burst-essentials.' ), array( 'burst_uid' => '30 days' ),
		array( 'first_party' => true, 'plugins' => array( 'burst-statistics/burst.php' ), 'verified' => true ) );

	$add( 'post-views-counter', 'Post Views Counter', '', array( '', '' ), 'analytics', '',
		'Conta quante volte un articolo viene letto, senza contare due volte la stessa visita.', 'Counts how often a post is read without counting the same visit twice.',
		array( '/wp-content/plugins/post-views-counter/js/frontend' ), array( 'pvc_visits*' => '1 day' ),
		array( 'first_party' => true, 'plugins' => array( 'post-views-counter/post-views-counter.php' ), 'verified' => true ) );

	/* ───────── Tests and personalisation ───────── */

	$add( 'kameleoon', 'Kameleoon', 'Kameleoon SAS', array( 'FR', '' ), 'analytics', 'https://www.kameleoon.com/privacy-policy',
		'Mostra versioni diverse delle pagine e misura quale funziona meglio.', 'Shows different versions of the pages and measures which works better.',
		array( 'kameleoon.eu', 'kameleoon.io', 'kameleoon.com' ), array( 'kameleoonVisitorCode' => '1 year', 'local:kameleoonData' => '1 year', 'local:kameleoonExperiment-*' => '30 days', 'local:kameleoonPersonalization-*' => '30 days' ),
		array( 'inline' => array( 'kameleoonQueue' ), 'verified' => true ) );

	$add( 'convert', 'Convert Experiences', 'Convert Insights Inc.', $us_dpf, 'analytics', 'https://www.convert.com/privacy-notice/',
		'Mostra versioni diverse delle pagine e misura quale funziona meglio.', 'Shows different versions of the pages and measures which works better.',
		array( 'convertexperiments.com' ), array( '_conv_v' => '6 months', '_conv_s' => '20 minutes', '_conv_r' => '6 months' ),
		array( 'plugins' => array( 'convert-experiments/convert-experiments.php' ), 'verified' => true ) );

	$add( 'nelio-ab-testing', 'Nelio A/B Testing', 'Nelio Software, S.L.', array( 'ES', '' ), 'analytics', 'https://neliosoftware.com/privacy-policy-cookies/',
		'Mostra versioni diverse delle pagine e misura quale funziona meglio.', 'Shows different versions of the pages and measures which works better.',
		array( 'nelioabtesting.com' ), array( 'nabAlternative' => '3 months', 'nabExperimentsWithPageViews' => '120 days', 'nabUniqueViews' => '120 days', 'nabSegmentation' => '120 days' ),
		array( 'plugins' => array( 'nelio-ab-testing/nelio-ab-testing.php' ), 'verified' => true ) );

	$add( 'growthbook', 'GrowthBook', 'GrowthBook, Inc.', $us, 'analytics', 'https://www.growthbook.io/legal',
		'Mostra versioni diverse delle pagine e misura quale funziona meglio.', 'Shows different versions of the pages and measures which works better.',
		array( 'cdn.growthbook.io' ), array( 'gbuuid' => '400 days', 'local:gbFeaturesCache' => 'persistent' ),
		array( 'inline' => array( 'growthbook_config' ), 'verified' => true ) );

	$add( 'statsig', 'Statsig', 'Statsig, LLC', $us, 'analytics', 'https://amplitude.com/privacy',
		'Mostra versioni diverse delle pagine e misura quale funziona meglio.', 'Shows different versions of the pages and measures which works better.',
		array( 'statsigapi.net', 'statsigcdn.com' ), array( 'local:statsig.*' => 'persistent' ) );

	$add( 'dynamic-yield', 'Dynamic Yield', 'Mastercard Europe SA', array( 'BE', 'US', false ), 'marketing', 'https://www.mastercard.com/us/en/global-privacy-notice.html',
		'Adatta contenuti e proposte al comportamento del visitatore.', 'Adapts content and offers to the visitor’s behaviour.',
		array( 'dynamicyield.com' ), array( '_dyid' => '30 days', '_dyjsession' => 'session', '_dycnst' => '30 days', '_dyid_server' => '1 year', 'DYID' => '1 year' ),
		array( 'inline' => array( 'DY.recommendationContext' ), 'verified' => true ) );

	$add( 'monetate', 'Monetate', 'Monetate, Inc.', $us_dpf, 'marketing', 'https://monetate.com/website-privacy/',
		'Adatta contenuti e proposte al comportamento del visitatore.', 'Adapts content and offers to the visitor’s behaviour.',
		array( 'monetate.net' ), array( 'mt.v' => '5 years' ),
		array( 'verified' => true ) );

	$add( 'bloomreach', 'Bloomreach Engagement', 'Bloomreach, Inc.', $us_dpf, 'marketing', 'https://www.bloomreach.com/en/legal/privacy',
		'Adatta contenuti e proposte al comportamento del visitatore.', 'Adapts content and offers to the visitor’s behaviour.',
		array( 'exponea.com' ), array( '__exponea_etc__' => '3 years', 'xnpe_*' => '3 years', '__exponea_time2__' => '60 minutes', '__exponea_ab_*' => '3 years' ),
		array( 'inline' => array( 'exponea.start' ), 'verified' => true ) );

	$add( 'insider', 'Insider', 'Insider SG Pte. Ltd.', array( 'SG', 'SG' ), 'marketing', 'https://insiderone.com/privacy-policy/',
		'Adatta contenuti e proposte al comportamento del visitatore.', 'Adapts content and offers to the visitor’s behaviour.',
		array( 'useinsider.com' ), array( 'ins-test-cookie' => 'session', 'local:spUID' => '1 year', 'local:insUserInfoHash' => '1 year', 'local:lastVisitTime' => '1 year', 'local:ins-cart-product-list' => '12 hours', 'local:sp-camp-*' => '14 days' ),
		array( 'verified' => true ) );

	/* ───────── Tag managers and customer data ───────── */

	$add( 'tealium', 'Tealium', 'Tealium Inc.', $us_dpf, 'analytics', 'https://tealium.com/privacy/',
		'Raccoglie i dati di navigazione e li invia agli strumenti collegati.', 'Collects browsing data and forwards it to connected tools.',
		array( 'tiqcdn.com', 'tealiumiq.com' ), array( 'utag_main*' => '1 year', 'CONSENTMGR' => '1 year' ),
		array( 'inline' => array( 'utag_data' ) ) );

	$add( 'commanders-act', 'Commanders Act', 'Fjord Technologies SAS', array( 'FR', '' ), 'analytics', 'https://www.commandersact.com/en/privacy/',
		'Raccoglie i dati di navigazione e li invia agli strumenti collegati.', 'Collects browsing data and forwards it to connected tools.',
		array( 'tagcommander.com', 'commander1.com' ), array( 'TCID' => '1 year', 'CAID' => '1 year', 'tc_cj_v2*' => '1 year', 'TCSESSION' => 'session', 'TCREDIRECT*' => 'session', 'WID' => 'session', 'TCLANDINGURL' => 'session' ),
		array( 'inline' => array( 'tc_vars' ), 'verified' => true ) );

	$add( 'rudderstack', 'RudderStack', 'RudderStack, Inc.', $us_dpf, 'analytics', 'https://www.rudderstack.com/privacy-policy/',
		'Raccoglie i dati di navigazione e li invia agli strumenti collegati.', 'Collects browsing data and forwards it to connected tools.',
		array( 'rudderlabs.com', 'rudderstack.com' ), array( 'rl_*' => '1 year' ),
		array( 'inline' => array( 'rudderanalytics.load' ) ) );

	$add( 'mparticle', 'mParticle', 'mParticle, Inc.', $us_dpf, 'analytics', 'https://www.rokt.com/policies/privacy-policy',
		'Raccoglie i dati di navigazione e li invia agli strumenti collegati.', 'Collects browsing data and forwards it to connected tools.',
		array( 'mparticle.com' ), array( 'local:mprtcl-*' => 'persistent' ),
		array( 'inline' => array( 'mParticle.config' ) ) );

	$add( 'blueconic', 'BlueConic', 'BlueConic, Inc.', $us_dpf, 'marketing', 'https://www.blueconic.com/legal/privacy-policy',
		'Adatta contenuti e proposte al comportamento del visitatore.', 'Adapts content and offers to the visitor’s behaviour.',
		array( 'blueconic.net' ) );

	$add( 'eulerian', 'Eulerian', 'Eulerian Technologies SAS', array( 'FR', '' ), 'marketing', 'https://www.eulerian.com/en/privacy/',
		'Misura da quali campagne arrivano visite e acquisti.', 'Measures which campaigns bring visits and purchases.',
		array( 'ew3.io', 'eulerian.io', 'eulerian.net' ), array( 'etuix' => '13 months', 'et0' => '13 months', 'local:etuix' => 'persistent' ),
		array( 'inline' => array( 'EA_push(' ), 'verified' => true ) );

	$add( 'permutive', 'Permutive', 'Permutive Limited', array( 'GB', 'US', false ), 'marketing', 'https://permutive.com/privacy/',
		'Raccoglie gli interessi dei visitatori per creare gruppi di pubblico a cui mostrare annunci.', 'Collects visitors’ interests to build audiences for advertising.',
		array( 'permutive.com', 'permutive.app', 'prmutv.co' ), array( 'local:permutive-*' => 'persistent', 'local:_psegs' => 'persistent', 'local:_pdfps' => 'persistent' ),
		array( 'inline' => array( 'permutive.addon' ), 'verified' => true ) );

	$add( 'piano-cxense', 'Piano DMP (Cxense)', 'Piano Software Inc.', $us, 'marketing', 'https://www.piano.io/privacy-policy',
		'Raccoglie gli interessi dei visitatori per creare gruppi di pubblico a cui mostrare annunci.', 'Collects visitors’ interests to build audiences for advertising.',
		array( 'cxense.com' ), array( 'cX_P' => '13 months', 'cX_G' => '13 months', 'gckp' => '1 year', '_pcid' => '2 years', '_pctx' => '2 years', '_pprv' => '2 years', 'local:_cX_*' => 'persistent' ),
		array( 'inline' => array( 'cX.callQueue' ), 'verified' => true ) );

	$add( 'zeotap', 'Zeotap', 'zeotap Data GmbH', array( 'DE', '' ), 'marketing', 'https://zeotapdata.net/privacy-policy/',
		'Raccoglie gli interessi dei visitatori per creare gruppi di pubblico a cui mostrare annunci.', 'Collects visitors’ interests to build audiences for advertising.',
		array( 'rqtrk.eu', 'zeotap.com' ), array( 'zc' => '1 year', 'zc1' => '1 year', 'zuc' => '1 year', 'zsc' => '1 day' ),
		array( 'verified' => true ) );

	/* ───────── Company identification ───────── */

	$add( 'leadfeeder', 'Leadfeeder (Dealfront)', 'Dealfront Group GmbH', array( 'DE', '' ), 'marketing', 'https://www.leadfeeder.com/privacy/',
		'Riconosce le aziende da cui arrivano le visite e le pagine che hanno letto.', 'Recognises the companies behind the visits and the pages they read.',
		array( 'lfeeder.com' ), array( '_lfa' => '1 year', '_lfa_consent' => '1 year', 'local:_lfa*' => '1 year' ),
		array( 'inline' => array( 'window.ldfdr' ), 'verified' => true ) );

	$add( 'leadinfo', 'Leadinfo', 'Leadinfo B.V.', array( 'NL', '' ), 'marketing', 'https://www.leadinfo.com/en/legal/privacy/',
		'Riconosce le aziende da cui arrivano le visite e le pagine che hanno letto.', 'Recognises the companies behind the visits and the pages they read.',
		array( 'leadinfo.net' ), array( '_li_id.*' => '2 years', '_li_ses.*' => 'session' ),
		array( 'inline' => array( 'GlobalLeadinfoNamespace' ), 'plugins' => array( 'leadinfo/leadinfo.php' ), 'verified' => true ) );

	$add( 'albacross', 'Albacross', 'Albacross Nordic AB', array( 'SE', '' ), 'marketing', 'https://www.albacross.com/privacy-policy',
		'Riconosce le aziende da cui arrivano le visite e le pagine che hanno letto.', 'Recognises the companies behind the visits and the pages they read.',
		array( 'albacross.com' ), array( 'nQ_cookieId' => '1 year', 'nQ_userVisitId' => '30 minutes' ),
		array( 'inline' => array( 'window._nQc' ), 'verified' => true ) );

	$add( 'salesviewer', 'SalesViewer', 'SalesViewer GmbH', array( 'DE', '' ), 'marketing', 'https://www.salesviewer.com/en/privacy-policy/',
		'Riconosce le aziende da cui arrivano le visite e le pagine che hanno letto.', 'Recognises the companies behind the visits and the pages they read.',
		array( 'slgnt.eu', 'salesviewer.org' ), array(),
		array( 'verified' => true ) );

	$add( 'snitcher', 'Snitcher', 'Snitcher B.V.', array( 'NL', '' ), 'marketing', 'https://www.snitcher.com/privacy-policy',
		'Riconosce le aziende da cui arrivano le visite e le pagine che hanno letto.', 'Recognises the companies behind the visits and the pages they read.',
		array( 'cdn.snitcher.com', 'radar.snitcher.com' ), array( 'snitcher_device_id' => '1 year', 'local:snitcher_session' => '30 minutes', 'local:snitcher_user_traits' => '1 year' ),
		array( 'verified' => true ) );

	$add( 'wiredminds', 'WiredMinds LeadLab', 'WiredMinds GmbH', array( 'DE', '' ), 'marketing', 'https://wiredminds.de/en/privacy/',
		'Riconosce le aziende da cui arrivano le visite e le pagine che hanno letto.', 'Recognises the companies behind the visits and the pages they read.',
		array( 'wiredminds.de' ), array(),
		array( 'plugins' => array( 'wiredminds-leadlab/leadlab.php' ) ) );

	$add( 'lead-forensics', 'Lead Forensics', 'Lead Forensics Ltd', array( 'GB', '' ), 'marketing', 'https://www.leadforensics.com/compliance/privacy-policy/',
		'Riconosce le aziende da cui arrivano le visite e le pagine che hanno letto.', 'Recognises the companies behind the visits and the pages they read.',
		array( 'secure.leadforensics.com' ), array( 'ifuuid' => '1 year' ),
		array( 'plugins' => array( 'lead-forensics-roi/lead-forensics-roi.php' ) ) );

	$add( 'clearbit', 'Clearbit', 'HubSpot, Inc.', $us_dpf, 'marketing', 'https://clearbit.com/privacy-policy',
		'Riconosce le aziende da cui arrivano le visite e le pagine che hanno letto.', 'Recognises the companies behind the visits and the pages they read.',
		array( 'clearbitscripts.com', 'clearbitjs.com', 'reveal.clearbit.com' ), array( 'cb_user_id' => '1 year', 'cb_group_id' => '1 year', 'cb_anonymous_id' => '1 year' ) );

	$add( 'zoominfo', 'ZoomInfo WebSights', 'ZoomInfo Technologies LLC', $us_dpf, 'marketing', 'https://www.zoominfo.com/legal/privacy-policy',
		'Riconosce le aziende da cui arrivano le visite e le pagine che hanno letto.', 'Recognises the companies behind the visits and the pages they read.',
		array( 'ws.zoominfo.com', 'ws-assets.zoominfo.com', 'zi-scripts.com', 'clickagy.com' ), array( '_zitok' => '1 year', 'visitorid' => '2 years', 'cb' => '2 years', 'chs' => '2 years', 'cehm' => '30 days', 'coo' => '5 years' ) );

	$add( '6sense', '6sense', '6Sense Insights, Inc.', $us_dpf, 'marketing', 'https://6sense.com/privacy-policy/',
		'Riconosce le aziende da cui arrivano le visite e le pagine che hanno letto.', 'Recognises the companies behind the visits and the pages they read.',
		array( '6sc.co' ), array( '6suuid' => '2 years' ),
		array( 'inline' => array( 'window._6si' ), 'verified' => true ) );

	$add( 'demandbase', 'Demandbase', 'Demandbase, Inc.', $us, 'marketing', 'https://www.demandbase.com/privacy/',
		'Riconosce le aziende da cui arrivano le visite e le pagine che hanno letto.', 'Recognises the companies behind the visits and the pages they read.',
		array( 'company-target.com', 'demandbase.com' ), array( 'tuuid' => '13 months', 'tuuid_lu' => '13 months' ),
		array( 'verified' => true ) );

	$add( 'bombora', 'Bombora', 'Bombora Inc.', $us, 'marketing', 'https://bombora.com/privacy-policy/',
		'Riconosce le aziende da cui arrivano le visite e le pagine che hanno letto.', 'Recognises the companies behind the visits and the pages they read.',
		array( 'ml314.com' ), array( 'pi' => '1 year', 'td' => '1 day', 'local:_ccmaid' => 'persistent' ),
		array( 'verified' => true ) );

	$add( 'callrail', 'CallRail', 'CallRail Inc.', $us, 'marketing', 'https://www.callrail.com/privacy',
		'Mostra un numero di telefono diverso per ogni campagna, per capire da dove arrivano le chiamate.', 'Shows a different phone number for each campaign, to see where calls come from.',
		array( 'cdn.callrail.com', 'js.callrail.com' ), array( 'calltrk*' => '6 months' ),
		array( 'plugins' => array( 'callrail-phone-call-tracking/callrail.php' ) ) );

	/* ───────── Advertising exchanges and networks ───────── */

	$add( 'xandr', 'Xandr (Microsoft)', 'Xandr, Inc.', $us_dpf, 'marketing', $ms,
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( 'adnxs.com', 'adnxs-simple.com' ), array( 'uuid2' => '90 days', 'uids' => '90 days', 'icu' => '90 days', 'anj' => '90 days', 'usersync' => '90 days', 'sess' => 'session', 'pses' => 'session' ),
		array( 'inline' => array( 'apntag' ), 'verified' => true ) );

	$add( 'pubmatic', 'PubMatic', 'PubMatic, Inc.', $us_dpf, 'marketing', 'https://pubmatic.com/legal/privacy/',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( 'pubmatic.com' ), array( 'KADUSERCOOKIE' => '1 year', 'KRTBCOOKIE_*' => '90 days', 'PUBRETARGET' => '90 days', 'SyncRTB*' => '90 days', 'DPSync*' => '90 days', 'KTPCACOOKIE' => '90 days', 'PugT' => '30 days', 'FPtrust' => 'session' ),
		array( 'verified' => true ) );

	$add( 'magnite', 'Magnite (Rubicon Project)', 'Magnite, Inc.', $us_dpf, 'marketing', 'https://www.magnite.com/legal/advertising-technology-privacy-policy/',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( 'rubiconproject.com', 'ccgateway.net' ), array( 'khaos' => '1 year', 'khaos_p' => '1 year', 'audit' => '1 year', 'audit_p' => '1 year', 'uids' => '90 days', 'cd' => 'session', 'FPTrust' => 'session', 'ccuid' => '89 days', 'ccsid' => '30 minutes' ),
		array( 'verified' => true ) );

	$add( 'openx', 'OpenX', 'OpenX Technologies, Inc.', $us_dpf, 'marketing', 'https://www.openx.com/privacy-center/openx-ad-exchange-privacy-policy/',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( 'openx.net', 'servedbyopenx.com' ), array( 'i' => '1 year' ) );

	$add( 'index-exchange', 'Index Exchange', 'Index Exchange Inc.', array( 'CA', 'CA' ), 'marketing', 'https://www.indexexchange.com/privacy',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( 'casalemedia.com', 'indexww.com' ), array( 'CMID' => '1 year', 'CMPS' => '90 days', 'CMPRO' => '90 days', 'CMTEST' => '1 hour', 'local:IXWRAPPER*' => 'persistent' ),
		array( 'verified' => true ) );

	$add( 'equativ', 'Equativ (Smart AdServer)', 'Smart AdServer SAS', array( 'FR', '' ), 'marketing', 'https://equativ.com/privacy-policy/',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( 'smartadserver.com', 'sascdn.com' ), array( 'pid' => '90 days', 'pdomid' => '1 year', 'pbw' => '2 days', 'sasd' => '1 day', 'sasd2' => '1 day', 'comp' => '1 year', 'partner-*' => '1 year', 'gid' => '1 year', 'csync' => '30 days', 'Trk*' => '30 days', 'vs' => '30 minutes', 'csfq' => '6 hours', 'cnfq' => '6 hours', 'TestIfCookie' => 'session' ),
		array( 'inline' => array( 'sas.setup' ), 'verified' => true ) );

	$add( 'adform', 'Adform', 'Adform A/S', array( 'DK', '' ), 'marketing', 'https://site.adform.com/privacy-center/platform-privacy/product-and-services-privacy-policy/',
		'Mostra annunci personalizzati a chi ha visitato il sito e ne misura i risultati.', 'Shows personalised ads to people who visited the site and measures results.',
		array( 'adform.net', 'seadform.net', 'adformdsp.net' ), array( 'C' => '2 years', 'otsid' => '2 years', 'uid' => '60 days', 'TPC' => '14 days', 'CM14' => '14 days', 'CM' => '1 day', 'GCM' => '1 day' ),
		array( 'inline' => array( '_adftrack' ), 'verified' => true ) );

	$add( 'improve-digital', 'Improve Digital (Azerion)', 'Azerion Technology B.V.', array( 'NL', '' ), 'marketing', 'https://www.improvedigital.com/platform-privacy-policy',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( '360yield.com' ), array( 'tuuid' => '90 days', 'tuuid_lu' => '90 days', 'um' => '90 days', 'umeh' => '90 days', 'ih' => '90 days', 'uids' => '90 days', 'sh' => 'session', 'fh' => '1 day' ),
		array( 'verified' => true ) );

	$add( 'sovrn', 'Sovrn', 'Sovrn, Inc.', $us, 'marketing', 'https://www.sovrn.com/privacy-policy/',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( 'lijit.com', 'sovrn.com', 'sovrn.co', 'viglink.com' ), array( 'ljt_reader' => '1 year', 'lijrtb' => '1 year', 'lijrtb_refresh' => '14 days', 'lijrtbexp' => '1 year', '3pids' => '1 year', 'vglnk.*' => '1 year' ),
		array( 'inline' => array( 'vglnk' ), 'verified' => true ) );

	$add( 'sharethrough', 'Sharethrough', 'Sharethrough Inc.', $us, 'marketing', 'https://www.sharethrough.com/privacy-center/consumer-privacy-notice',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( 'sharethrough.com' ), array( 'stx_user_id' => '30 days' ),
		array( 'verified' => true ) );

	$add( '33across', '33Across', '33Across, Inc.', $us, 'marketing', 'https://www.33across.co.uk/privacy-policy/',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( '33across.com', 'tynt.com' ), array( '33x_ps' => '1 year', 'ps_pid' => '1 year', 'uid' => '1 year', 'pids' => '90 days' ),
		array( 'inline' => array( 'Tynt.push' ), 'verified' => true ) );

	$add( 'gumgum', 'GumGum', 'GumGum, Inc.', $us, 'marketing', 'https://www.gumgum.com/terms-and-policies/privacy-policy',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( 'gumgum.com' ), array( 'vst' => '1 year', 'cs' => '1 year', 'loc' => '30 days', 'yoctoken' => 'session', 'ggiscac' => '2 hours', 'ggishcac' => '2 hours' ),
		array( 'verified' => true ) );

	$add( 'media-net', 'Media.net', 'Media.net Advertising FZ-LLC', array( 'AE', 'AE' ), 'marketing', 'https://www.media.net/privacy-policy/',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( 'media.net', 'mnetads.net', 'mnet-ad.net', 'keywordblocks.com' ), array( 'visitor-id' => '1 year', 'data-*' => '1 year', 'client-id' => '1 year', '_mN*' => '7 days' ),
		array( 'inline' => array( '_mNHandle' ), 'verified' => true ) );

	$add( 'nexxen', 'Nexxen (Turn, Unruly)', 'Nexxen Group LLC', $us, 'marketing', 'https://nexxen.com/services-privacy-policy/',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( '1rx.io', 'unrulymedia.com', 'turn.com' ), array( '_rxuuid' => '1 year', 'uid' => '180 days' ),
		array( 'verified' => true ) );

	$add( 'onetag', 'OneTag', 'OneTag Limited', array( 'GB', '' ), 'marketing', 'https://www.onetag.com/privacy/',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( 'onetag-sys.com' ), array( 'OTP' => '13 months', 'local:onetag_sid' => 'persistent' ),
		array( 'verified' => true ) );

	$add( 'yieldlab', 'Yieldlab', 'Virtual Minds GmbH', array( 'DE', '' ), 'marketing', 'https://virtualminds.com/de/plattform-datenschutzerklaerung/',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( 'yieldlab.net' ), array( 'id' => '90 days' ),
		array( 'verified' => true ) );

	$add( 'adition', 'ADITION', 'Virtual Minds GmbH', array( 'DE', '' ), 'marketing', 'https://virtualminds.com/platform-privacy-policy/',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( 'adition.com' ), array( 'UserID1' => '90 days', 'LogID1_*' => 'session', 'lv_*' => '30 minutes', 'lc_*' => '30 minutes', '_autuserid2' => '90 days' ),
		array( 'verified' => true ) );

	$add( 'yieldlove', 'Yieldlove', 'Yieldlove GmbH', array( 'DE', '' ), 'marketing', 'https://www.yieldlove.com/de-de/datenschutz/',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( 'yieldlove.com', 'yieldlove-ad-serving.net' ), array( 'session_id' => 'session', 'uids' => '30 days' ),
		array( 'verified' => true ) );

	$add( 'traffective', 'Traffective', 'ShowHeroes SE', array( 'DE', '' ), 'marketing', 'https://www.iubenda.com/privacy-policy/70389320',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( 'cdntrf.com' ), array( 'trfrefext' => '1 year', 'trfrefint' => '1 year' ),
		array( 'inline' => array( 'traffectiveConf' ), 'verified' => true ) );

	$add( 'refinery89', 'Refinery89', 'Refinery89 B.V.', array( 'NL', '' ), 'marketing', 'https://refinery89.com/privacy-policy/',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( 'refinery89.com' ), array( 'r89_sid' => '90 days' ),
		array( 'verified' => true ) );

	$add( 'seedtag', 'Seedtag', 'Seedtag Advertising, S.L.', array( 'ES', '' ), 'marketing', 'https://www.seedtag.com/privacy',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( 'seedtag.com' ), array( 'st_uid' => '1 year', 'st_cs' => '1 year', 'st_csd' => '1 year', 'st_ssp' => '1 year', 'gv' => '1 year' ),
		array( 'inline' => array( '_seedtagq' ), 'verified' => true ) );

	$add( 'adyoulike', 'Adyoulike', 'Adyoulike SA', array( 'FR', '' ), 'marketing', 'https://www.adyoulike.com/pages/privacy',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( 'omnitagjs.com' ), array( 'ayl_visitor' => '30 days', 'ayl_cc_*' => '12 hours' ),
		array( 'verified' => true ) );

	$add( 'adagio', 'Adagio', 'Onfocus SAS', array( 'FR', '' ), 'marketing', 'https://adagio.io/legal/advertising-services-privacy-policy',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( '4dex.io', '4dex.tech' ), array( 'uids' => '60 days', 'ooc' => '13 months', 'local:adagio' => 'persistent' ),
		array( 'verified' => true ) );

	$add( 'missena', 'Missena', 'Missena SAS', array( 'FR', '' ), 'marketing', 'https://missena.com/privacy',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( 'missena.io' ), array( 'msna' => '360 days', 'msna*' => '30 days', 'local:missena.*' => 'persistent' ),
		array( 'verified' => true ) );

	$add( 'ogury', 'Ogury', 'Ogury Ltd', array( 'GB', '' ), 'marketing', 'https://privacy.ogury.com/',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( 'presage.io' ), array( 'presage-ssp' => '6 months', 'presage-freshness' => '7 days', 'presage' => '30 minutes' ),
		array( 'verified' => true ) );

	$add( 'vdx-tv', 'VDX.tv', 'Exponential Interactive, Inc.', $us, 'marketing', 'https://vdx.tv/privacy/',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( 'tribalfusion.com', 'exponential.com' ), array( 'ANON_ID' => '90 days' ),
		array( 'verified' => true ) );

	$add( 'primis', 'Primis', 'M.D. Primis Technologies Ltd.', array( 'IL', 'IL' ), 'marketing', 'https://www.primis.tech/privacy-policy/',
		'Mostra video con annunci e ne misura i risultati.', 'Shows videos with ads and measures results.',
		array( 'primis.tech' ), array( 'csuuid' => '25 days' ),
		array( 'verified' => true ) );

	$add( 'connatix', 'Connatix', 'Connatix Native Exchange Inc.', $us_dpf, 'marketing', 'https://connatix.com/privacy-policy/',
		'Mostra video con annunci e ne misura i risultati.', 'Shows videos with ads and measures results.',
		array( 'connatix.com', 'elements.video' ), array( 'cnx_userId' => '30 days' ),
		array( 'inline' => array( 'cnx.cmd' ), 'verified' => true ) );

	$add( 'ezoic', 'Ezoic', 'Ezoic Inc.', $us_dpf, 'marketing', 'https://www.ezoic.com/privacy/',
		'Gestisce gli annunci del sito e ne prova posizioni diverse.', 'Manages the ads of the site and tests different positions.',
		array( 'ezoic.net', 'ezodn.com', 'ezojs.com' ), array( 'ezosuigeneris*' => '1 day', 'ezoab_*' => '2 hours', 'ezoadgid_*' => '30 minutes', 'ezopvc_*' => '30 minutes', 'ezoref_*' => '2 hours', 'ezostid_*' => '30 minutes', 'ezds' => '1 day', 'ezohw' => '1 day', 'ezepvv' => '1 day', 'active_template::*' => '2 days' ),
		array( 'inline' => array( 'ezstandalone' ), 'plugins' => array( 'ezoic-integration/ezoic-integration.php' ), 'verified' => true ) );

	$add( 'mediavine', 'Mediavine', 'Mediavine, Inc.', $us, 'marketing', 'https://www.mediavine.com/privacy-policy',
		'Gestisce gli annunci del sito e ne misura i risultati.', 'Manages the ads of the site and measures results.',
		array( 'scripts.mediavine.com', 'exchange.mediavine.com' ), array( 'mediavine_session' => '30 minutes', 'mv_cmp_version' => '1 year', 'criteo' => '14 days', 'centro' => '14 days', 'local:mv_tokens*' => 'persistent' ),
		array( 'plugins' => array( 'mediavine-control-panel/mediavine-control-panel.php' ), 'verified' => true ) );

	$add( 'raptive', 'Raptive (AdThrive)', 'CMI Marketing, Inc.', $us, 'marketing', 'https://cafemedia.com/publisher-advertising-privacy-policy/',
		'Gestisce gli annunci del sito e ne misura i risultati.', 'Manages the ads of the site and measures results.',
		array( 'ads.adthrive.com' ), array( '__adblocker' => 'session', 'local:adthrive_*' => 'persistent' ),
		array( 'inline' => array( 'window.adthrive' ), 'verified' => true ) );

	$add( 'freestar', 'Freestar', 'Publisher First, Inc.', $us, 'marketing', 'https://freestar.com/privacy-policy/',
		'Gestisce gli annunci del sito e ne misura i risultati.', 'Manages the ads of the site and measures results.',
		array( 'pub.network' ), array( 'fssts' => '30 minutes', 'local:_fsuid' => 'persistent', 'local:_fssid' => 'persistent', 'local:_fs_*' => 'persistent' ),
		array( 'inline' => array( 'freestar.config' ), 'verified' => true ) );

	$add( 'revcontent', 'Revcontent', 'Revcontent, LLC', $us_dpf, 'marketing', 'https://www.revcontent.com/privacy-policies/',
		'Mostra contenuti sponsorizzati e ne misura i risultati.', 'Shows sponsored content and measures results.',
		array( 'revcontent.com' ), array( '__ID' => '13 months', 'tsvm_rv' => '2 hours', 'adb_blk' => '7 days', 'rc_all' => '4 days' ),
		array( 'verified' => true ) );

	$add( 'mgid', 'MGID', 'MGID Inc.', $us_dpf, 'marketing', 'https://www.mgid.com/privacy-policy',
		'Mostra contenuti sponsorizzati e ne misura i risultati.', 'Shows sponsored content and measures results.',
		array( 'mgid.com' ), array( 'muidn' => '1 year', 'mg_sync' => '30 days', 'local:_mg*' => 'persistent' ),
		array( 'verified' => true ) );

	$add( 'exoclick', 'ExoClick', 'ExoClick, S.L.', array( 'ES', '' ), 'marketing', 'https://www.exoclick.com/privacy-and-cookies-policy/',
		'Vende gli spazi pubblicitari del sito e sceglie gli annunci in base agli interessi del visitatore.', 'Sells the ad space of the site and chooses the ads according to the visitor’s interests.',
		array( 'exosrv.com', 'exdynsrv.com' ), array( '__uvt' => '2 years', '__suvt' => '2 years', '__nuvt' => '2 years', 'goals' => '1 year', 'impressions' => '1 day' ),
		array( 'verified' => true ) );

	/* ───────── Advertising campaigns and identifiers ───────── */

	$add( 'quantcast', 'Quantcast', 'Quantcast International Limited', array( 'IE', 'US', false ), 'marketing', 'https://www.quantcast.com/privacy',
		'Raccoglie gli interessi dei visitatori per creare gruppi di pubblico a cui mostrare annunci.', 'Collects visitors’ interests to build audiences for advertising.',
		array( 'quantserve.com', 'quantcount.com' ), array( '__qca' => '13 months', 'mc' => '13 months', 'd' => '90 days', 'sp' => '90 days', 'qoo' => '5 years', 'qor' => '5 years' ),
		array( 'inline' => array( '_qevents' ), 'verified' => true ) );

	$add( 'rtb-house', 'RTB House', 'RTB House S.A.', array( 'PL', '' ), 'marketing', 'https://www.rtbhouse.com/privacy-center',
		'Mostra annunci personalizzati a chi ha visitato il sito e ne misura i risultati.', 'Shows personalised ads to people who visited the site and measures results.',
		array( 'creativecdn.com' ), array( 'ts' => '1 year', 'u' => '1 year', 'g' => '1 year', 'c' => '1 year', '__rtbh.*' => '1 year', 'local:_rtbh.*' => 'persistent' ),
		array( 'verified' => true ) );

	$add( 'epsilon', 'Epsilon (Conversant)', 'Epsilon International UK Ltd', array( 'GB', 'US', false ), 'marketing', 'https://www.epsilon.com/emea/privacy-policy',
		'Mostra annunci personalizzati a chi ha visitato il sito e ne misura i risultati.', 'Shows personalised ads to people who visited the site and measures results.',
		array( 'dotomi.com', 'fastclick.net', 'mediaplex.com' ), array( 'DotomiUser' => '13 months', 'DotomiStatus' => '13 months', 'DotomiSync' => '10 days', 'DotomiSession_*' => 'session', 'dtm_*' => '13 months' ),
		array( 'verified' => true ) );

	$add( 'flashtalking', 'Flashtalking', 'Innovid LLC', $us_dpf, 'marketing', 'https://www.innovid.com/privacy-policy',
		'Mostra annunci personalizzati a chi ha visitato il sito e ne misura i risultati.', 'Shows personalised ads to people who visited the site and measures results.',
		array( 'flashtalking.com', 'ftstatic.com', 'servedby.innovid.com' ), array( 'flashtalkingad1' => '13 months', '_D9J' => '1 year' ),
		array( 'verified' => true ) );

	$add( 'basis', 'Basis (SiteScout)', 'Basis Global Technologies, Inc.', $us_dpf, 'marketing', 'https://privacy.basis.com/',
		'Mostra annunci personalizzati a chi ha visitato il sito e ne misura i risultati.', 'Shows personalised ads to people who visited the site and measures results.',
		array( 'sitescout.com' ), array( 'ssi' => '1 year' ),
		array( 'verified' => true ) );

	$add( 'stackadapt', 'StackAdapt', 'StackAdapt Inc.', array( 'CA', 'CA' ), 'marketing', 'https://www.stackadapt.com/privacy-policy',
		'Mostra annunci personalizzati a chi ha visitato il sito e ne misura i risultati.', 'Shows personalised ads to people who visited the site and measures results.',
		array( 'srv.stackadapt.com' ), array( 'sa-user-id*' => '1 year', 'sa-camp-*' => '90 days', 'sa_aid_pv' => '1 hour', 'local:sa-user-id*' => 'persistent' ),
		array( 'inline' => array( 'saq(\'ts\'' ), 'verified' => true ) );

	$add( 'weborama', 'Weborama', 'Weborama SAS', array( 'FR', '' ), 'marketing', 'https://www.weborama.com/privacy-fr',
		'Mostra annunci personalizzati a chi ha visitato il sito e ne misura i risultati.', 'Shows personalised ads to people who visited the site and measures results.',
		array( 'weborama.fr', 'weborama.com' ), array( 'AFFICHE_W' => '13 months', 'wui' => '13 months', 'wam-sync' => '7 days', '_xttrk2*' => '3 days' ),
		array( 'verified' => true ) );

	$add( 'sojern', 'Sojern', 'Sojern, Inc.', $us_dpf, 'marketing', 'https://www.sojern.com/privacy/privacy-policy',
		'Mostra annunci personalizzati a chi ha visitato il sito e ne misura i risultati.', 'Shows personalised ads to people who visited the site and measures results.',
		array( 'sojern.com' ), array( 'cid' => '1 year', 'local:ccid' => 'persistent' ),
		array( 'verified' => true ) );

	$add( 'zeta-global', 'Zeta Global (Rocket Fuel)', 'Zeta Global Corp.', $us, 'marketing', 'https://zetaglobal.com/privacy-policy/',
		'Mostra annunci personalizzati a chi ha visitato il sito e ne misura i risultati.', 'Shows personalised ads to people who visited the site and measures results.',
		array( 'rfihub.com', 'rezync.com', 'boomtrain.com' ), array( 'rud' => '13 months', 'ruds' => '13 months', 'eud' => '13 months', 'euds' => '13 months', 'zync' => '1 year', 'p13n' => '1 year' ),
		array( 'verified' => true ) );

	$add( 'viant', 'Viant (Adelphic)', 'Viant Technology Inc.', $us_dpf, 'marketing', 'https://www.viantinc.com/privacy-center/',
		'Mostra annunci personalizzati a chi ha visitato il sito e ne misura i risultati.', 'Shows personalised ads to people who visited the site and measures results.',
		array( 'ipredictive.com' ), array( 'cu' => '1 year' ),
		array( 'verified' => true ) );

	$add( 'bidswitch', 'BidSwitch', 'BidSwitch GmbH', array( 'CH', 'CH' ), 'marketing', 'https://www.bidswitch.com/privacy-policy/',
		'Riconosce il browser su siti diversi per mostrare annunci personalizzati.', 'Recognises the browser across different sites to show personalised ads.',
		array( 'bidswitch.net' ), array( 'tuuid' => '1 year', 'tuuid_lu' => '1 year', 'c' => '1 year' ),
		array( 'verified' => true ) );

	$add( 'id5', 'ID5', 'ID5 Technology SAS', array( 'FR', '' ), 'marketing', 'https://id5.io/platform-privacy-policy/',
		'Riconosce il browser su siti diversi per mostrare annunci personalizzati.', 'Recognises the browser across different sites to show personalised ads.',
		array( 'id5-sync.com', 'eu-1-id5-sync.com', 'eu-4-id5-sync.com' ), array( 'id5' => '90 days', '3pi' => '90 days', 'gdpr' => '5 minutes', 'local:id5id*' => '90 days' ),
		array( 'inline' => array( 'ID5.init' ), 'verified' => true ) );

	$add( 'liveramp', 'LiveRamp', 'LiveRamp, Inc.', $us_dpf, 'marketing', 'https://liveramp.com/privacy/',
		'Riconosce il browser su siti diversi per mostrare annunci personalizzati.', 'Recognises the browser across different sites to show personalised ads.',
		array( 'rlcdn.com' ), array( 'rlas3' => '1 year', 'pxrc' => '60 days', 'idl_env' => '30 days', '_lr_env' => '1 year', '_lr_env_src_ats' => '30 days', '_lr_geo_location' => '1 day', '_lr_drop_match_pixel' => '1 day', '_lr_retry_request' => '1 hour' ),
		array( 'verified' => true ) );

	$add( 'lotame', 'Lotame', 'Lotame Solutions, Inc.', $us, 'marketing', 'https://www.lotame.com/privacy/services-privacy-notice/',
		'Raccoglie gli interessi dei visitatori per creare gruppi di pubblico a cui mostrare annunci.', 'Collects visitors’ interests to build audiences for advertising.',
		array( 'crwdcntrl.net', 'ltmsphrcl.net' ), array( '_cc_id' => '9 months', '_cc_cc' => '9 months', '_cc_aud' => '9 months', '_cc_dc' => '9 months', '_cc_domain' => '9 months', 'local:panoramaId*' => 'persistent', 'local:lotame_*' => 'persistent' ),
		array( 'verified' => true ) );

	$add( 'eyeota', 'Eyeota', 'Eyeota Pte Ltd', array( 'SG', 'SG' ), 'marketing', 'https://www.eyeota.com/privacy-center',
		'Raccoglie gli interessi dei visitatori per creare gruppi di pubblico a cui mostrare annunci.', 'Collects visitors’ interests to build audiences for advertising.',
		array( 'eyeota.net' ), array( 'mako_uid' => '1 year', 'mako_fpc_id' => '1 year', 'SERVERID' => '10 minutes' ),
		array( 'verified' => true ) );

	$add( 'sirdata', 'Sirdata', 'Sirdata SAS', array( 'FR', '' ), 'marketing', 'https://www.sirdata.com/en/Privacy',
		'Raccoglie gli interessi dei visitatori per creare gruppi di pubblico a cui mostrare annunci.', 'Collects visitors’ interests to build audiences for advertising.',
		array( 'sddan.com' ), array( 'SDDAN' => '1 year', 'map_*' => '15 days' ),
		array( 'verified' => true ) );

	$add( 'emetriq', 'emetriq', 'emetriq GmbH', array( 'DE', '' ), 'marketing', 'https://www.emetriq.com/datenschutz/',
		'Raccoglie gli interessi dei visitatori per creare gruppi di pubblico a cui mostrare annunci.', 'Collects visitors’ interests to build audiences for advertising.',
		array( 'xplosion.de', 'xdn-ttp.de' ), array( 'pid' => '1 year', 'ep' => '1 year' ),
		array( 'verified' => true ) );

	$add( 'nielsen-marketing-cloud', 'Nielsen Marketing Cloud', 'The Nielsen Company (US), LLC', $us_dpf, 'marketing', 'https://www.nielsen.com/us/en/legal/privacy-statement/nielsen-marketing-cloud-privacy-notice/',
		'Raccoglie gli interessi dei visitatori per creare gruppi di pubblico a cui mostrare annunci.', 'Collects visitors’ interests to build audiences for advertising.',
		array( 'exelator.com' ), array( 'EE' => '4 months', 'ud' => '4 months', 'udo' => '4 months', 'NDID' => '4 months' ),
		array( 'verified' => true ) );

	$add( 'audigent', 'Audigent', 'Audigent, LLC', $us_dpf, 'marketing', 'https://audigent.com/platform-privacy-policy',
		'Raccoglie gli interessi dei visitatori per creare gruppi di pubblico a cui mostrare annunci.', 'Collects visitors’ interests to build audiences for advertising.',
		array( 'ad.gt' ), array( 'au_id' => '1 year', 'au_idmatch' => '1 year', '_au_1d' => '1 year', '_au_last_seen*' => '1 year' ),
		array( 'verified' => true ) );

	$add( 'utiq', 'Utiq', 'Utiq SA/NV', array( 'BE', '' ), 'marketing', 'https://consenthub.utiq.com/pages/privacy-statement',
		'Riconosce il browser su siti diversi per mostrare annunci personalizzati.', 'Recognises the browser across different sites to show personalised ads.',
		array( 'mno.link' ), array( 'connectId' => '90 days', 'utiq_consent_status' => '180 days', 'local:utiq*' => 'persistent' ),
		array( 'verified' => true ) );

	$add( 'liveintent', 'LiveIntent', 'LiveIntent, Inc.', $us, 'marketing', 'https://www.liveintent.com/privacy-policy/',
		'Riconosce il browser su siti diversi per mostrare annunci personalizzati.', 'Recognises the browser across different sites to show personalised ads.',
		array( 'liadm.com' ) );

	$add( 'doubleverify', 'DoubleVerify', 'DoubleVerify Inc.', $us_dpf, 'marketing', 'https://doubleverify.com/privacy-notice',
		'Controlla se gli annunci sono stati visti da persone reali e su pagine adatte.', 'Checks whether ads were seen by real people and on suitable pages.',
		array( 'doubleverify.com', 'dvtps.com', 'iqfp1.com' ), array(),
		array( 'verified' => true ) );

	$add( 'integral-ad-science', 'Integral Ad Science', 'Integral Ad Science, Inc.', $us_dpf, 'marketing', 'https://integralads.com/ias-privacy-data-management/policies/',
		'Controlla se gli annunci sono stati visti da persone reali e su pagine adatte.', 'Checks whether ads were seen by real people and on suitable pages.',
		array( 'adsafeprotected.com' ), array(),
		array( 'verified' => true ) );

	$add( 'nextdoor-ads', 'Nextdoor Ads', 'Nextdoor, Inc.', $us_dpf, 'marketing', 'https://help.nextdoor.com/us-privacy-policy/',
		'Misura i risultati della pubblicità su Nextdoor.', 'Measures the results of ads on Nextdoor.',
		array( 'ads.nextdoor.com' ), array( 'ndp_session_id' => 'session', 'ndclid' => '90 days' ),
		array( 'inline' => array( 'ndp(\'init\'' ) ) );

	$add( 'yahoo-ads', 'Yahoo Ads', 'Yahoo EMEA Limited', array( 'IE', 'US', true ), 'marketing', 'https://legal.yahoo.com/ie/en/yahoo/privacy/index.html',
		'Misura i risultati della pubblicità su Yahoo e crea gruppi di pubblico.', 'Measures the results of ads on Yahoo and builds audiences.',
		array( 's.yimg.com/wi/ytc.js', 'sp.analytics.yahoo.com' ), array(),
		array( 'inline' => array( 'window.dotq' ) ) );

	$add( 'mntn', 'MNTN', 'MNTN, Inc.', $us, 'marketing', 'https://mountain.com/privacy-policy/',
		'Mostra annunci personalizzati a chi ha visitato il sito e ne misura i risultati.', 'Shows personalised ads to people who visited the site and measures results.',
		array( 'dx.mountain.com', 'px.mountain.com' ) );

	$add( 'triple-whale', 'Triple Whale', 'Triple Whale Inc.', $us_dpf, 'marketing', 'https://www.triplewhale.com/pages/privacy-notice',
		'Misura da quali campagne arrivano visite e acquisti.', 'Measures which campaigns bring visits and purchases.',
		array( 'config-security.com' ), array(),
		array( 'inline' => array( 'TriplePixelData' ) ) );

	$add( 'pixelyoursite', 'PixelYourSite', '', array( '', '' ), 'marketing', '',
		'Ricorda da quale sito o campagna arriva il visitatore e lo comunica ai servizi pubblicitari collegati.', 'Remembers which site or campaign a visitor came from and passes it to the connected advertising services.',
		array( '/wp-content/plugins/pixelyoursite/dist/scripts/public' ), array( 'pys_first_visit' => '7 days', 'pysTrafficSource' => '7 days', 'pys_landing_page' => '7 days', 'last_pys*' => '7 days', 'pys_utm_*' => '7 days', 'pbid' => '180 days', 'pys_session_limit' => '60 minutes', 'pys_start_session' => 'session', 'pys_session_entry_referrer' => 'session', 'pys_event_referrer' => 'session', 'pys_fb_event_id' => 'session', 'pys_consent' => '1 year', 'pys_cd' => '1 year' ),
		array( 'first_party' => true, 'plugins' => array( 'pixelyoursite/facebook-pixel-master.php' ), 'verified' => true ) );

	/* ───────── Affiliate programmes ───────── */

	$add( 'impact', 'impact.com', 'Impact Tech, Inc.', $us, 'marketing', 'https://impact.com/privacy-policy/',
		'Riconosce gli acquisti arrivati da un sito affiliato.', 'Recognises purchases that come from an affiliate site.',
		array( 'impactcdn.com', 'impactradius-event.com', 'sjv.io', 'pxf.io' ), array( 'brwsr' => '1 year', 'IR_PI' => '1 year', 'IRLD' => '180 days', 'IR_*' => 'session' ),
		array( 'inline' => array( 'impactStat' ), 'plugins' => array( 'impact-partnership-cloud/impact.php' ), 'verified' => true ) );

	$add( 'cj-affiliate', 'CJ Affiliate', 'Commission Junction LLC', $us, 'marketing', 'https://www.cj.com/legal/privacy-policy-services',
		'Riconosce gli acquisti arrivati da un sito affiliato.', 'Recognises purchases that come from an affiliate site.',
		array( 'mczbf.com', 'emjcd.com' ), array( 'cje' => '13 months', 'cjevent*' => '13 months', 'cjUser' => '13 months', 'cjConsent' => '13 months' ) );

	$add( 'rakuten-advertising', 'Rakuten Advertising', 'Rakuten Marketing LLC', $us, 'marketing', 'https://rakutenadvertising.com/legal-notices/services-privacy-policy/',
		'Riconosce gli acquisti arrivati da un sito affiliato.', 'Recognises purchases that come from an affiliate site.',
		array( 'tag.rmp.rakuten.com', 'linksynergy.com' ) );

	$add( 'partnerize', 'Partnerize', 'Performance Horizon Group Limited', array( 'GB', '' ), 'marketing', 'https://partnerize.com/privacy-policy',
		'Riconosce gli acquisti arrivati da un sito affiliato.', 'Recognises purchases that come from an affiliate site.',
		array( 'prf.hn' ) );

	$add( 'tradetracker', 'TradeTracker', 'TradeTracker International B.V.', array( 'NL', '' ), 'marketing', 'https://tradetracker.com/privacy-policy/',
		'Riconosce gli acquisti arrivati da un sito affiliato.', 'Recognises purchases that come from an affiliate site.',
		array( 'tradetracker.net' ) );

	$add( 'webgains', 'Webgains', 'Webgains Ltd', array( 'GB', '' ), 'marketing', 'https://webgains.com/privacy-2/',
		'Riconosce gli acquisti arrivati da un sito affiliato.', 'Recognises purchases that come from an affiliate site.',
		array( 'webgains.io', 'track.webgains.com' ), array( '_CK_WG_*' => '30 days' ) );

	$add( 'daisycon', 'Daisycon', 'Daisycon B.V.', array( 'NL', '' ), 'marketing', 'https://daisycon.com/en/legal-information/privacy-policy/',
		'Riconosce gli acquisti arrivati da un sito affiliato.', 'Recognises purchases that come from an affiliate site.',
		array( 'ds1.nl' ), array(),
		array( 'plugins' => array( 'daisycon-woocommerce-pixel/daisycon-woocommerce.php' ) ) );

	$add( 'kwanko', 'Kwanko', 'Kwanko SAS', array( 'FR', '' ), 'marketing', 'https://www.kwanko.com/gdpr/privacy-policy/',
		'Riconosce gli acquisti arrivati da un sito affiliato.', 'Recognises purchases that come from an affiliate site.',
		array( 'metaffiliation.com' ) );

	$add( 'effiliation', 'Effiliation (Effinity)', 'Effinity SAS', array( 'FR', '' ), 'marketing', 'https://www.effinity.fr/politique-de-confidentialite/',
		'Riconosce gli acquisti arrivati da un sito affiliato.', 'Recognises purchases that come from an affiliate site.',
		array( 'track.effiliation.com' ) );

	$add( 'adcell', 'ADCELL', 'Firstlead GmbH', array( 'DE', '' ), 'marketing', 'https://www.adcell.de/datenschutz',
		'Riconosce gli acquisti arrivati da un sito affiliato.', 'Recognises purchases that come from an affiliate site.',
		array( 't.adcell.com' ) );

	$add( 'admitad', 'Admitad', 'Admitad GmbH', array( 'DE', '' ), 'marketing', 'https://www.admitad.com/privacy/',
		'Riconosce gli acquisti arrivati da un sito affiliato.', 'Recognises purchases that come from an affiliate site.',
		array( 'artfut.com' ) );

	$add( '2performant', '2Performant', '2Performant Network S.A.', array( 'RO', '' ), 'marketing', 'https://2performant.com/privacy-policy/',
		'Riconosce gli acquisti arrivati da un sito affiliato.', 'Recognises purchases that come from an affiliate site.',
		array( 'event.2performant.com', 'attr-2p.com' ) );

	$add( 'skimlinks', 'Skimlinks', 'Skimbit Ltd', array( 'GB', 'US', false ), 'marketing', 'https://www.skimlinks.com/privacy-policies/',
		'Trasforma i link ai negozi in link di affiliazione e riconosce gli acquisti.', 'Turns links to shops into affiliate links and recognises purchases.',
		array( 'skimresources.com' ), array(),
		array( 'plugins' => array( 'skimlinks/plugin.php' ) ) );

	$add( 'tapfiliate', 'Tapfiliate', 'Tapfiliate B.V.', array( 'NL', '' ), 'marketing', 'https://tapfiliate.com/privacy/',
		'Riconosce gli acquisti arrivati da un sito affiliato.', 'Recognises purchases that come from an affiliate site.',
		array( 'script.tapfiliate.com' ), array( 'tap_vid' => '1 year' ),
		array( 'inline' => array( 'TapfiliateObject' ), 'verified' => true ) );

	$add( 'partnerstack', 'PartnerStack', 'PartnerStack LLC', $us, 'marketing', 'https://partnerstack.com/legal/privacy-policy',
		'Riconosce gli acquisti arrivati da un sito affiliato.', 'Recognises purchases that come from an affiliate site.',
		array( 'js.partnerstack.com', 'grsm.io' ), array( 'ps_xid' => '90 days', 'ps_partner_key' => '90 days' ) );

	$add( 'refersion', 'Refersion', 'Refersion, Inc.', $us, 'marketing', 'https://www.refersion.com/privacy/',
		'Riconosce gli acquisti arrivati da un sito affiliato.', 'Recognises purchases that come from an affiliate site.',
		array( 'refersion.com' ), array( 'local:rfsn_*' => 'persistent' ) );

	$add( 'firstpromoter', 'FirstPromoter', 'FirstPromoter LLC', $us, 'marketing', 'https://firstpromoter.com/privacy',
		'Riconosce gli acquisti arrivati da un sito affiliato.', 'Recognises purchases that come from an affiliate site.',
		array( 'cdn.firstpromoter.com', 't.firstpromoter.com' ), array( '_fprom_*' => '60 days' ) );

	$add( 'kelkoo', 'Kelkoo', 'Kelkoo SAS', array( 'FR', '' ), 'marketing', 'https://www.kelkoogroup.com/en/privacy-policy/',
		'Riconosce gli acquisti arrivati da un comparatore di prezzi.', 'Recognises purchases that come from a price comparison site.',
		array( 's.kk-resources.com' ), array( 'kk_leadtag' => '1 year' ) );

	$add( 'affiliatewp', 'AffiliateWP', '', array( '', '' ), 'marketing', '',
		'Riconosce gli acquisti arrivati da un sito affiliato.', 'Recognises purchases that come from an affiliate site.',
		array( '/wp-content/plugins/affiliate-wp/assets/js/tracking' ), array( 'affwp_ref' => '1 day', 'affwp_ref_visit_id' => '1 day', 'affwp_campaign' => '1 day' ),
		array( 'first_party' => true, 'plugins' => array( 'affiliate-wp/affiliate-wp.php' ), 'verified' => true ) );

	/* ───────── Other consent tools ───────── */

	$add( 'iubenda', 'iubenda', 'iubenda s.r.l.', array( 'IT', '' ), 'necessary', 'https://www.iubenda.com/privacy-policy/252372',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array( 'iubenda.com' ), array( '_iub_cs-*' => '1 year', 'usprivacy' => '1 year' ),
		array( 'inline' => array( '_iub.csConfiguration' ), 'plugins' => array( 'iubenda-cookie-law-solution/iubenda_cookie_solution.php' ), 'verified' => true ) );

	$add( 'cookiebot', 'Cookiebot', 'Usercentrics A/S', array( 'DK', '' ), 'necessary', 'https://www.cookiebot.com/en/privacy-policy/',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array( 'cookiebot.com', 'cookiebot.eu' ), array( 'CookieConsent' => '1 year' ),
		array( 'plugins' => array( 'cookiebot/cookiebot.php' ) ) );

	$add( 'usercentrics', 'Usercentrics', 'Usercentrics GmbH', array( 'DE', '' ), 'necessary', 'https://usercentrics.com/privacy-policy/',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array( 'usercentrics.eu' ), array( 'ucString' => '1 year', 'local:ucString' => 'persistent', 'local:ucData' => 'persistent' ),
		array( 'plugins' => array( 'usercentrics-consent-management-platform/usercentrics.php' ), 'verified' => true ) );

	$add( 'cookieyes', 'CookieYes', 'CookieYes Limited', array( 'GB', '' ), 'necessary', 'https://www.cookieyes.com/privacy-policy/',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array( 'cdn-cookieyes.com' ), array( 'cookieyes-consent' => '1 year' ),
		array( 'plugins' => array( 'cookie-law-info/cookie-law-info.php' ), 'verified' => true ) );

	$add( 'onetrust', 'OneTrust', 'OneTrust LLC', $us_dpf, 'necessary', 'https://www.onetrust.com/privacy-notice/',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array( 'cookielaw.org', 'onetrust.com', 'cookiepro.com' ), array( 'OptanonConsent' => '1 year', 'OptanonAlertBoxClosed' => '1 year', 'eupubconsent-v2' => '1 year' ),
		array( 'inline' => array( 'OptanonWrapper' ), 'verified' => true ) );

	$add( 'didomi', 'Didomi', 'Didomi SAS', array( 'FR', '' ), 'necessary', 'https://www.didomi.io/privacy-policy',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array( 'privacy-center.org' ), array( 'didomi_token' => '1 year', 'didomi_dcs' => '1 year' ),
		array( 'inline' => array( 'didomiOnReady' ) ) );

	$add( 'axeptio', 'Axeptio', 'Axeptio SAS', array( 'FR', '' ), 'necessary', 'https://www.axept.io/privacy-policy',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array( 'axept.io', 'axeptio.eu' ), array( 'axeptio_cookies' => '1 year', 'axeptio_all_vendors' => '1 year', 'axeptio_authorized_vendors' => '1 year' ),
		array( 'inline' => array( 'axeptioSettings' ), 'plugins' => array( 'axeptio-sdk-integration/axeptio-wordpress-plugin.php' ) ) );

	$add( 'osano', 'Osano', 'Osano, Inc.', $us_dpf, 'necessary', 'https://osano.trusthub.com/privacy',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array( 'cmp.osano.com' ), array( 'osano_consentmanager' => '1 year', 'osano_consentmanager_uuid' => '1 year' ) );

	$add( 'termly', 'Termly', 'Termly Inc.', $us_dpf, 'necessary', 'https://termly.io/our-privacy-policy/',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array( 'app.termly.io' ), array( 'local:TERMLY_*' => 'persistent' ),
		array( 'plugins' => array( 'uk-cookie-consent/uk-cookie-consent.php' ) ) );

	$add( 'consentmanager', 'consentmanager', 'consentmanager AB', array( 'SE', '' ), 'necessary', 'https://www.consentmanager.net/en/privacy/',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array( 'consentmanager.net', 'consentmanager.mgr.consensu.org' ), array( '__cmpconsent*' => '1 year', '__cmpcvc*' => '1 year', '__cmpcpc*' => '1 year', '__cmpcc*' => '1 year', '__cmpiab*' => '1 year' ),
		array( 'plugins' => array( 'consent-manager/consentmanager.php' ) ) );

	$add( 'cookie-information', 'Cookie Information', 'Cookie Information A/S', array( 'DK', '' ), 'necessary', 'https://cookieinformation.com/privacy-policy/',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array( 'policy.app.cookieinformation.com' ), array( 'CookieInformationConsent' => '1 year' ) );

	$add( 'civic-cookie-control', 'Civic Cookie Control', 'Civic Computing Limited', array( 'GB', '' ), 'necessary', 'https://www.civicuk.com/privacy',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array( 'cc.cdn.civiccomputing.com' ), array( 'CookieControl' => '90 days' ),
		array( 'inline' => array( 'CookieControl.load' ), 'verified' => true ) );

	$add( 'cookiehub', 'CookieHub', 'CookieHub ehf.', array( 'IS', '' ), 'necessary', 'https://www.cookiehub.com/privacy-policy',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array( 'cookiehub.net', 'cookiehub.eu', 'cookiehub.com' ), array( 'cookiehub' => '1 year' ),
		array( 'plugins' => array( 'cookiehub/cookiehub.php' ) ) );

	$add( 'cookiefirst', 'CookieFirst', 'Digital Data Solutions B.V.', array( 'NL', '' ), 'necessary', 'https://cookiefirst.com/legal/privacy-policy/',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array( 'consent.cookiefirst.com' ), array( 'cookiefirst-consent' => '1 year', 'local:cookiefirst-id' => 'persistent' ),
		array( 'plugins' => array( 'cookiefirst-gdpr-cookie-consent-banner/cookiefirst-plugin.php' ) ) );

	$add( 'cookie-script', 'Cookie-Script', 'Objectis Ltd', array( 'LT', '' ), 'necessary', 'https://cookie-script.com/legal/privacy-policy',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array( 'cookie-script.com' ), array( 'CookieScriptConsent' => '1 month' ),
		array( 'plugins' => array( 'cookie-script-com/index.php' ) ) );

	$add( 'trustcommander', 'TrustCommander', 'Fjord Technologies SAS', array( 'FR', '' ), 'necessary', 'https://www.commandersact.com/privacy/',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array( 'trustcommander.net' ), array( 'local:TC_PRIVACY_TCF' => 'persistent' ) );

	$add( 'sirdata-cmp', 'Sirdata CMP', 'Sirdata SAS', array( 'FR', '' ), 'necessary', 'https://www.sirdata.com/en/Privacy',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array( 'consentframework.com' ) );

	$add( 'inmobi-cmp', 'InMobi Choice', 'InMobi Pte. Ltd.', array( 'SG', 'SG' ), 'necessary', 'https://www.inmobi.com/privacy-policy',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array( 'cmp.inmobi.com', 'quantcast.mgr.consensu.org' ) );

	$add( 'sourcepoint', 'Sourcepoint', 'Sourcepoint Technologies, Inc.', $us, 'necessary', 'https://sourcepoint.com/privacy-policy/',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array( 'sp-prod.net', 'privacy-mgmt.com' ), array( 'consentUUID' => '1 year', '_sp_su' => '1 year', 'local:_sp_user_consent_*' => 'persistent' ) );

	$add( 'trustarc', 'TrustArc', 'TrustArc Inc', $us_dpf, 'necessary', 'https://trust.trustarc.com/en-US/policies/trustarc-privacy-notice',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array( 'consent.trustarc.com', 'consent-pref.trustarc.com' ), array( 'notice_preferences' => '13 months', 'notice_gdpr_prefs' => '13 months' ) );

	$add( 'complianz', 'Complianz', '', array( '', '' ), 'necessary', '',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array(), array( 'cmplz_*' => '1 year' ),
		array( 'first_party' => true, 'auto' => true, 'plugins' => array( 'complianz-gdpr/complianz-gpdr.php', 'complianz-gdpr-premium/complianz-gpdr-premium.php' ), 'verified' => true ) );

	$add( 'real-cookie-banner', 'Real Cookie Banner', '', array( '', '' ), 'necessary', '',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array(), array( 'real_cookie_banner*' => '1 year', 'local:real_cookie_banner*' => 'persistent' ),
		array( 'first_party' => true, 'auto' => true, 'plugins' => array( 'real-cookie-banner/index.php', 'real-cookie-banner-pro/index.php' ), 'verified' => true ) );

	$add( 'cookie-notice', 'Cookie Notice', '', array( '', '' ), 'necessary', '',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array(), array( 'cookie_notice_accepted' => '1 month', 'hu-form' => '5 minutes' ),
		array( 'first_party' => true, 'auto' => true, 'plugins' => array( 'cookie-notice/cookie-notice.php' ), 'verified' => true ) );

	$add( 'gdpr-cookie-compliance', 'GDPR Cookie Compliance', '', array( '', '' ), 'necessary', '',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array(), array( 'moove_gdpr_popup' => '1 year' ),
		array( 'first_party' => true, 'auto' => true, 'plugins' => array( 'gdpr-cookie-compliance/moove-gdpr.php' ) ) );

	$add( 'wplp-cookie-consent', 'WPLP Cookie Consent', '', array( '', '' ), 'necessary', '',
		'Ricorda le scelte sui cookie fatte in un altro banner del sito.', 'Remembers the cookie choices made in another banner of the site.',
		array(), array( 'wpl_viewed_cookie' => '1 year', 'wpl_user_preference' => '1 year' ),
		array( 'first_party' => true, 'auto' => true, 'plugins' => array( 'gdpr-cookie-consent/gdpr-cookie-consent.php' ) ) );

	// phpcs:enable
	return $list;
} )();
