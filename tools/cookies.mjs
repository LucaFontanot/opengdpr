// Builds includes/services/cookies.json, the list of cookies included in the plugin.
//
//   npm run cookies                            the present Open Cookie Database, from its repository
//   npm run cookies -- open.json               the same, from a file
//   npm run cookies -- open.json more.json …   also adds names from other lists
//
// The Open Cookie Database is copied as it is. The other lists only add names that are missing
// there; what they added stays in cookies.json from one build to the next, so their files are
// needed once. A list can be an array of cookies with a service, or a fork of the Open Cookie
// Database in its own format.
import { createHash } from 'node:crypto';
import { readFileSync, statSync, writeFileSync, existsSync } from 'node:fs';

const SOURCE = 'https://raw.githubusercontent.com/jkwakman/Open-Cookie-Database/master/open-cookie-database.json';
const TARGET = new URL( '../includes/services/cookies.json', import.meta.url );
// Keep in step with Liberonda_Privacy_Cookie_Database::EXTRA.
const EXTRA = 'local-';
const FIELDS = [ 'id', 'category', 'cookie', 'description', 'retentionPeriod', 'dataController', 'privacyLink', 'wildcardMatch' ];

const read = ( file ) => JSON.parse( readFileSync( file, 'utf8' ) );
const flat = ( list ) => Object.entries( list ).flatMap( ( [ platform, cookies ] ) => cookies.map( ( c ) => ( { platform, ...c } ) ) );
const text = ( value ) => String( value ?? '' ).replace( /\s+/g, ' ' ).trim();
const known = ( value ) => ( /^no description/i.test( text( value ) ) ? '' : text( value ) );

const [ openFile, ...extraFiles ] = process.argv.slice( 2 );

let open;
let date = new Date();
if ( openFile ) {
	open = read( openFile );
	date = statSync( openFile ).mtime;
} else {
	const answer = await fetch( SOURCE );
	if ( ! answer.ok ) {
		throw new Error( `${ SOURCE }: HTTP ${ answer.status }` );
	}
	open = await answer.json();
}
open = flat( open ).filter( ( c ) => text( c.id ) && text( c.cookie ) );
if ( open.length < 1000 ) {
	throw new Error( `Only ${ open.length } cookies in the Open Cookie Database: is it the right file?` );
}

// An array of cookies: { id, name, displayName, category, description, expiration, service }.
const fromServices = ( list ) => list.map( ( c ) => ( {
	platform: text( c.service?.name ),
	id: EXTRA + c.id,
	category: 'Uncategorized' === c.category ? '' : text( c.category ),
	cookie: text( c.name ),
	description: known( c.description ),
	retentionPeriod: text( c.expiration ),
	dataController: text( c.service?.vendor?.name ),
	privacyLink: '',
	wildcardMatch: text( c.displayName ).endsWith( '*' ) ? '1' : '0',
} ) );

// A fork. Where it knows only the service, its description is a filled-in sentence, and so is
// the category that goes with it: both are left out. Very short names would match by chance.
const FILLER = /^(Retains user settings|Records session details|Stores configuration|Preserves visitor preferences|Maintains session information) for |^Pending$/;
const fromFork = ( list ) => flat( list ).map( ( c ) => {
	const full = text( c.cookie );
	const cookie = full.replace( /\*+$/, '' );
	const wildcard = full !== cookie || '1' === String( c.wildcardMatch );
	const vague = 'Uncategorized' === c.category || FILLER.test( text( c.description ) );
	const platform = /^(unknown|several)$/i.test( text( c.platform ) ) ? '' : text( c.platform );
	return {
		platform,
		id: EXTRA + createHash( 'md5' ).update( cookie.toLowerCase() ).digest( 'hex' ),
		category: vague ? '' : text( c.category ),
		cookie: cookie.length < ( wildcard ? 4 : 3 ) ? '' : cookie,
		description: vague ? '' : text( c.description ).replace( /(visit )+session/g, 'session' ).replace( /is employed to/g, 'is used to' ),
		retentionPeriod: /^at least/i.test( text( c.retentionPeriod ) ) ? '' : text( c.retentionPeriod ),
		dataController: platform ? text( c.dataController ) : '',
		privacyLink: text( c.privacyLink ),
		wildcardMatch: wildcard ? '1' : '0',
	};
} );

// The database compares names without looking at capital letters.
const key = ( c ) => c.cookie.toLowerCase().replace( /\*+$/, '' );
const names = new Set( open.map( key ) );
const starts = open.filter( ( c ) => '1' === String( c.wildcardMatch ) && c.cookie.length > 3 ).map( key );
const added = new Map();
const add = ( list ) => {
	const count = { added: 0, present: 0, empty: 0 };
	// Of two entries with the same name, the one that says more comes first.
	list.sort( ( a, b ) => !! b.description - !! a.description || !! b.platform - !! a.platform );
	for ( const c of list ) {
		const name = key( c );
		if ( ! name || ! ( c.category || c.description || c.platform ) ) {
			count.empty++;
		} else if ( names.has( name ) || ( ! c.description && starts.some( ( s ) => name.startsWith( s ) ) ) ) {
			count.present++;
		} else if ( added.has( name ) ) {
			count.present++;
			const old = added.get( name );
			if ( ! old.platform && c.platform ) {
				Object.assign( old, { platform: c.platform, dataController: old.dataController || c.dataController } );
			}
		} else {
			added.set( name, c );
			count.added++;
		}
	}
	return `${ count.added } added, ${ count.present } already present, ${ count.empty } without information`;
};
if ( existsSync( TARGET ) ) {
	console.log( 'Entries of the last build:', add( flat( read( TARGET ).cookies ).filter( ( c ) => c.id.startsWith( EXTRA ) ) ) );
}
for ( const file of extraFiles ) {
	const list = read( file );
	console.log( file + ':', add( Array.isArray( list ) ? fromServices( list ) : fromFork( list ) ) );
}
const extra = [ ...added.values() ].sort( ( a, b ) => a.platform.localeCompare( b.platform, 'en' ) || a.id.localeCompare( b.id, 'en', { numeric: true } ) );

const groups = new Map();
for ( const c of [ ...open, ...extra ] ) {
	const row = Object.fromEntries( FIELDS.map( ( f ) => [ f, text( c[ f ] ) ] ) );
	groups.set( c.platform, [ ...( groups.get( c.platform ) || [] ), row ] );
}
// One cookie per line, so that a change is easy to read.
const body = [ ...groups ].map( ( [ platform, rows ] ) => `${ JSON.stringify( platform ) }:[\n${ rows.map( ( r ) => JSON.stringify( r ) ).join( ',\n' ) }\n]` ).join( ',\n' );
writeFileSync( TARGET, `{"date":"${ date.toISOString().slice( 0, 10 ) }","cookies":{\n${ body }\n}}\n` );

console.log( `Total: ${ open.length } from the Open Cookie Database, ${ extra.length } from other lists.` );
