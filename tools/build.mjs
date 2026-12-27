// Bundles the admin interface. React comes from WordPress (wp.element).
import * as esbuild from 'esbuild';

const options = {
	entryPoints: { app: 'src/admin/index.jsx', style: 'src/admin/style.css' },
	outdir: 'assets/admin',
	bundle: true,
	minify: ! process.argv.includes( '--watch' ),
	target: [ 'es2020', 'safari15' ],
	jsxFactory: 'h',
	jsxFragment: 'Fragment',
	inject: [ 'src/admin/wp.js' ],
	external: [ '*.woff2' ],
	logLevel: 'info',
};

// What visitors download: plain scripts, only made smaller.
const visitors = {
	entryPoints: [ 'assets/public/consent.js', 'assets/public/consent.css', 'assets/public/gate.js', 'assets/public/gpp.js', 'assets/public/advertising.js', 'assets/public/tcf-stub.js', 'assets/public/tcf.js', 'assets/public/tcf.css' ],
	outdir: 'assets/public',
	outExtension: { '.js': '.min.js', '.css': '.min.css' },
	minify: true,
	target: [ 'es2020', 'safari16.4' ],
	logLevel: 'info',
};

if ( process.argv.includes( '--watch' ) ) {
	await ( await esbuild.context( options ) ).watch();
	await ( await esbuild.context( visitors ) ).watch();
} else {
	await esbuild.build( options );
	await esbuild.build( visitors );
}
