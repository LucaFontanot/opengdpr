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

	$add( 'opengdpr', 'OpenGDPR', '', array( '', '' ), 'necessary', '',
		'Ricorda le scelte sui cookie.', 'Remembers the cookie choices.',
		array(), array( 'wpog_consent' => '6 months' ),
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
		array(), array( 'wp_consent_*' => WPOG_Consent::duration() . ' days' ),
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
			'plugins' => array( 'google-site-kit/google-site-kit.php', 'google-analytics-for-wordpress/googleanalytics.php', 'ga-google-analytics/ga-google-analytics.php', 'woocommerce-google-analytics-integration/woocommerce-google-analytics-integration.php', 'google-analytics-dashboard-for-wp/gadwp.php' ),
			'google'  => true, 'verified' => true,
		) );

	$add( 'google-tag-manager', 'Google Tag Manager', 'Google Ireland Ltd.', $ie_us, 'analytics', $google,
		'Carica gli altri strumenti di misurazione e pubblicità configurati dal sito.', 'Loads the other measurement and advertising tools configured by the site.',
		array( 'googletagmanager.com' ), array(),
		array(
			'inline'  => array( 'gtm.start' ),
			'plugins' => array( 'duracelltomi-google-tag-manager/duracelltomi-google-tag-manager-for-wordpress.php', 'gtm-kit/gtm-kit.php' ),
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
		'Misura le visite al sito.', 'Measures visits to the site.', array( 'shinystat.com' ), array( 'SN_*' => '1 year' ) );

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

	// phpcs:enable
	return $list;
} )();
