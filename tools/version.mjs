// Checks that the version is the same everywhere and prints the notes of the release.
// With a tag (v2.0.0) the tag must match too.
import { readFileSync } from 'node:fs';

const read = ( name ) => readFileSync( new URL( '../' + name, import.meta.url ), 'utf8' );
const plugin = read( 'liberonda-privacy.php' );
const readme = read( 'readme.txt' );
const tag = process.argv[ 2 ];

const version = plugin.match( /^ \* Version:\s+(\S+)$/m )?.[ 1 ];
const section = ( title ) => {
	const part = readme.split( /^== (.+) ==$/m );
	if ( ! part.includes( title ) ) {
		return '';
	}
	const text = part[ part.indexOf( title ) + 1 ].split( /^= (.+) =$/m );
	const at = text.indexOf( version );
	return at < 0 ? '' : text[ at + 1 ].trim();
};
const found = {
	'LIBERONDA_PRIVACY_VERSION in liberonda-privacy.php': plugin.match( /'LIBERONDA_PRIVACY_VERSION', '([^']+)'/ )?.[ 1 ],
	'Stable tag in readme.txt': readme.match( /^Stable tag:\s+(\S+)$/m )?.[ 1 ],
	...( tag ? { 'the tag': tag.replace( /^v/, '' ) } : {} ),
};
const wrong = Object.entries( found ).filter( ( [ , v ] ) => v !== version ).map( ( [ where, v ] ) => `${ where } is ${ v }, the plugin header says ${ version }.` );
if ( ! /^\d+\.\d+\.\d+$/.test( version ) ) {
	wrong.push( `The version ${ version } is not of the form 1.2.3.` );
}
if ( ! section( 'Changelog' ) ) {
	wrong.push( `The changelog in readme.txt has no text for ${ version }.` );
}
if ( wrong.length ) {
	console.error( wrong.join( '\n' ) );
	process.exit( 1 );
}
console.log( [ section( 'Upgrade Notice' ), section( 'Changelog' ) ].filter( Boolean ).join( '\n\n' ) );
