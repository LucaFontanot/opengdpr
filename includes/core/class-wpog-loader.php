<?php
/**
 * Loads the plugin's classes. Integrations are discovered by file name.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPOG_Loader {

	/** Load order matters only for base classes. */
	const FILES = array(
		'core/class-wpog-schema',
		'core/class-wpog-settings',
		'core/class-wpog-language',
		'core/class-wpog-texts',
		'multilingual/class-wpog-multilingual',
		'multilingual/class-wpog-languages',
		'core/class-wpog-migrate',
		'rest/class-wpog-rest',
		'consents/class-wpog-label',
		'consents/class-wpog-consents',
		'consents/class-wpog-presets',
		'consents/class-wpog-logger',
		'consents/class-wpog-secret',
		'consents/class-wpog-records',
		'consents/class-wpog-consent-renderer',
		'consents/class-wpog-rest-consents',
		'services/class-wpog-cookie-database',
		'services/class-wpog-services',
		'blocker/class-wpog-blocker',
		'blocker/class-wpog-scripts',
		'services/class-wpog-connections',
		'services/class-wpog-ads',
		'signals/class-wpog-signals',
		'scanner/class-wpog-scanner',
		'frontend/class-wpog-consent',
		'frontend/class-wpog-design',
		'frontend/class-wpog-public',
		'frontend/class-wpog-links',
		'frontend/class-wpog-cross-domain',
		'documents/class-wpog-documents',
		'documents/class-wpog-document-instructions',
		'setup/class-wpog-setup',
		'checks/class-wpog-checks',
		'requests/class-wpog-requests',
		'requests/class-wpog-withdrawal',
		'requests/class-wpog-account',
		'requests/class-wpog-privacy-tools',
		'captcha/class-wpog-captcha',
		'integrations/class-wpog-integration',
		'integrations/class-wpog-integrations',
		'admin/class-wpog-admin',
	);

	public static function load() {
		foreach ( self::FILES as $file ) {
			require_once WPOG_PLUGIN_DIR . 'includes/' . $file . '.php';
		}
		foreach ( WPOG_Languages::ORDER as $key ) {
			require_once WPOG_PLUGIN_DIR . 'includes/multilingual/adapters/class-wpog-multilingual-' . $key . '.php';
		}
		foreach ( self::integration_files() as $path ) {
			require_once $path;
		}
	}

	/** Every adapter lives in includes/integrations/adapters/. */
	public static function integration_files() {
		$files = glob( WPOG_PLUGIN_DIR . 'includes/integrations/adapters/class-wpog-*.php' );
		return $files ? $files : array();
	}
}
