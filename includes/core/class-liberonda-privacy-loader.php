<?php
/**
 * Loads the plugin's classes. Integrations are discovered by file name.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Loader {

	/** Load order matters only for base classes. */
	const FILES = array(
		'core/class-liberonda-privacy-schema',
		'core/class-liberonda-privacy-settings',
		'core/class-liberonda-privacy-language',
		'core/class-liberonda-privacy-texts',
		'multilingual/class-liberonda-privacy-multilingual',
		'multilingual/class-liberonda-privacy-languages',
		'core/class-liberonda-privacy-lock',
		'rest/class-liberonda-privacy-rest',
		'consents/class-liberonda-privacy-label',
		'consents/class-liberonda-privacy-consents',
		'consents/class-liberonda-privacy-presets',
		'consents/class-liberonda-privacy-logger',
		'consents/class-liberonda-privacy-secret',
		'consents/class-liberonda-privacy-records',
		'consents/class-liberonda-privacy-consent-renderer',
		'consents/class-liberonda-privacy-rest-consents',
		'services/class-liberonda-privacy-cookie-database',
		'services/class-liberonda-privacy-services',
		'blocker/class-liberonda-privacy-blocker',
		'blocker/class-liberonda-privacy-caches',
		'blocker/class-liberonda-privacy-theme-scripts',
		'blocker/class-liberonda-privacy-server-cookies',
		'blocker/class-liberonda-privacy-scripts',
		'services/class-liberonda-privacy-connections',
		'services/class-liberonda-privacy-ads',
		'signals/class-liberonda-privacy-signals',
		'advertising/class-liberonda-privacy-conversions',
		'advertising/class-liberonda-privacy-advertising',
		'advertising/class-liberonda-privacy-vendor-signals',
		'advertising/class-liberonda-privacy-opt-out',
		'advertising/class-liberonda-privacy-gpp',
		'advertising/class-liberonda-privacy-gvl',
		'advertising/class-liberonda-privacy-tcf',
		'scanner/class-liberonda-privacy-set-cookie',
		'scanner/class-liberonda-privacy-scan-plan',
		'scanner/class-liberonda-privacy-scanner',
		'scanner/class-liberonda-privacy-scan-weekly',
		'frontend/class-liberonda-privacy-consent',
		'frontend/class-liberonda-privacy-design',
		'frontend/class-liberonda-privacy-notices',
		'frontend/class-liberonda-privacy-public',
		'frontend/class-liberonda-privacy-links',
		'frontend/class-liberonda-privacy-cross-domain',
		'consents/class-liberonda-privacy-notice-stats',
		'consents/class-liberonda-privacy-evidence',
		'geo/class-liberonda-privacy-geo',
		'documents/class-liberonda-privacy-documents',
		'documents/class-liberonda-privacy-document-instructions',
		'documents/class-liberonda-privacy-document-reader',
		'documents/class-liberonda-privacy-world',
		'setup/class-liberonda-privacy-setup',
		'checks/class-liberonda-privacy-first-visit',
		'checks/class-liberonda-privacy-checks',
		'checks/class-liberonda-privacy-site-health',
		'requests/class-liberonda-privacy-requests',
		'requests/class-liberonda-privacy-withdrawal',
		'requests/class-liberonda-privacy-account',
		'requests/class-liberonda-privacy-privacy-tools',
		'captcha/class-liberonda-privacy-captcha',
		'integrations/class-liberonda-privacy-integration',
		'integrations/class-liberonda-privacy-integrations',
		'admin/class-liberonda-privacy-admin',
	);

	public static function load() {
		foreach ( self::FILES as $file ) {
			require_once LIBERONDA_PRIVACY_PLUGIN_DIR . 'includes/' . $file . '.php';
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			require_once LIBERONDA_PRIVACY_PLUGIN_DIR . 'includes/core/class-liberonda-privacy-cli.php';
		}
		foreach ( Liberonda_Privacy_Languages::ORDER as $key ) {
			require_once LIBERONDA_PRIVACY_PLUGIN_DIR . 'includes/multilingual/adapters/class-liberonda-privacy-multilingual-' . $key . '.php';
		}
		foreach ( self::integration_files() as $path ) {
			require_once $path;
		}
	}

	/** Every adapter lives in includes/integrations/adapters/. */
	public static function integration_files() {
		$files = glob( LIBERONDA_PRIVACY_PLUGIN_DIR . 'includes/integrations/adapters/class-liberonda-privacy-*.php' );
		return $files ? $files : array();
	}
}
