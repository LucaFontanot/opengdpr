const { defineConfig } = require( '@playwright/test' );

module.exports = defineConfig( {
	timeout: 90000,
	testDir: 'tests/e2e',
	outputDir: 'dist/test-results',
	reporter: 'line',
	// The tests share one site.
	workers: 1,
} );
