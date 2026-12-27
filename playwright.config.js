const { defineConfig } = require( '@playwright/test' );

module.exports = defineConfig( {
	timeout: 90000,
	testDir: 'tests/e2e',
	outputDir: 'dist/test-results',
	reporter: 'line',
	// The tests share one site.
	workers: 1,
	// On GitHub a slow machine gets a second chance, and a failure leaves a recording.
	retries: process.env.CI ? 1 : 0,
	use: { trace: process.env.CI ? 'retain-on-failure' : 'off' },
} );
