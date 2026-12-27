#!/usr/bin/env node
// Builds includes/geo/country.dat and region.dat, the lists of networks included in the plugin.
//
//   npm run geo            downloads the present DB-IP Lite lists, checks and builds them
//   npm run geo -- FOLDER  the same, from files already in a folder
//
// The unit is what the plugin keeps of an address: 24 bits of IPv4, 48 of IPv6 (40 for regions,
// where the small gain in accuracy is not worth the size). A unit with addresses of several
// countries becomes "unknown" (0), which means the strictest rules.
//
// File, big endian:
//   "WPOGGEO1", 4 bytes length of the head, head as JSON
//     { date, source, codes, v4: { prefix, low, prefixes, entries }, v6: … }
//   for v4 and v6 four columns (columns compress better than rows):
//     prefixes: first bytes of the unit, "prefix" bytes each, sorted
//     starts:   3 bytes each, number of the first entry with that prefix
//     lows:     rest of the unit, "low" bytes each, sorted inside a prefix
//     codes:    1 byte each, position in the list "codes"; 0 is unknown
//   An entry holds until the next one. Last 4 bytes: CRC-32 of everything before.
import { createHash } from 'node:crypto';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import readline from 'node:readline';
import zlib from 'node:zlib';
import { fileURLToPath } from 'node:url';

const RELEASES = 'https://github.com/sapics/ip-location-db/releases/download/';
const SOURCE = 'IP geolocation by DB-IP, https://db-ip.com, CC BY 4.0, shortened to networks';
const TARGET = fileURLToPath( new URL( '../includes/geo/', import.meta.url ) );
// Networks whose country does not change. A list that says otherwise is not used.
const PROBES = [ [ '8.8.8.0', 'US' ], [ '151.68.36.0', 'IT' ], [ '193.206.0.0', 'IT' ], [ '91.0.0.0', 'DE' ], [ '133.11.0.0', 'JP' ] ];

const US = 'Alabama AL Alaska AK Arizona AZ Arkansas AR California CA Colorado CO Connecticut CT Delaware DE District_of_Columbia DC Florida FL Georgia GA Hawaii HI Idaho ID Illinois IL Indiana IN Iowa IA Kansas KS Kentucky KY Louisiana LA Maine ME Maryland MD Massachusetts MA Michigan MI Minnesota MN Mississippi MS Missouri MO Montana MT Nebraska NE Nevada NV New_Hampshire NH New_Jersey NJ New_Mexico NM New_York NY North_Carolina NC North_Dakota ND Ohio OH Oklahoma OK Oregon OR Pennsylvania PA Rhode_Island RI South_Carolina SC South_Dakota SD Tennessee TN Texas TX Utah UT Vermont VT Virginia VA Washington WA West_Virginia WV Wisconsin WI Wyoming WY';
const CA = 'Alberta AB British_Columbia BC Manitoba MB New_Brunswick NB Newfoundland_and_Labrador NL Nova_Scotia NS Northwest_Territories NT Nunavut NU Ontario ON Prince_Edward_Island PE Quebec QC Saskatchewan SK Yukon YT';
const names = {};
for ( const [ c, list ] of [ [ 'US', US ], [ 'CA', CA ] ] ) {
	const w = list.split( ' ' );
	for ( let i = 0; i < w.length; i += 2 ) {
		names[ c + ',' + w[ i ].replace( /_/g, ' ' ) ] = c + '-' + w[ i + 1 ];
	}
}

/** Eight numbers of 16 bits. */
const groups = ( ip ) => {
	const [ a, b ] = ip.split( '::' );
	const h = ( s ) => ( s ? s.split( ':' ).map( ( x ) => parseInt( x, 16 ) ) : [] );
	const x = h( a );
	if ( undefined === b ) {
		return x;
	}
	const y = h( b );
	return [ ...x, ...Array( 8 - x.length - y.length ).fill( 0 ), ...y ];
};

/** Unit, and whether the address is the first or the last one of it. */
const place = ( ip, v6, V6 ) => {
	if ( v6 ) {
		const g = groups( ip );
		const cut = 2 ** ( 48 - V6 );
		const rest = g.slice( 3 );
		const third = g[ 2 ] % cut;
		return {
			unit: ( g[ 0 ] * 2 ** 32 + g[ 1 ] * 65536 + g[ 2 ] - third ) / cut,
			first: ! third && rest.every( ( n ) => ! n ),
			last: cut - 1 === third && rest.every( ( n ) => 65535 === n ),
		};
	}
	const o = ip.split( '.' ).map( Number );
	return { unit: o[ 0 ] * 65536 + o[ 1 ] * 256 + o[ 2 ], first: ! o[ 3 ], last: 255 === o[ 3 ] };
};

const table = Uint32Array.from( { length: 256 }, ( _, n ) => {
	for ( let k = 0; k < 8; k++ ) {
		n = n & 1 ? ( n >>> 1 ) ^ 0xedb88320 : n >>> 1;
	}
	return n >>> 0;
} );
const crc32 = ( b ) => {
	let c = 0xffffffff;
	for ( const x of b ) {
		c = ( c >>> 8 ) ^ table[ ( c ^ x ) & 255 ];
	}
	return ( c ^ 0xffffffff ) >>> 0;
};

const bytes = ( n, size ) => {
	const b = Buffer.alloc( size );
	b.writeUIntBE( n, 0, size );
	return b;
};

const build = async ( kind, V6, date, files ) => {
const codes = [ '' ];
const number = new Map( [ [ '', 0 ] ] );
const code = ( c ) => {
	if ( ! number.has( c ) ) {
		number.set( c, codes.push( c ) - 1 );
	}
	return number.get( c );
};
const stats = { rows: 0, skipped: 0, mixed: { v4: 0, v6: 0 }, unnamed: new Map() };
const sets = { v4: { ranges: [], parts: new Map() }, v6: { ranges: [], parts: new Map() } };

for ( const file of files ) {
	let input = fs.createReadStream( file );
	if ( file.endsWith( '.gz' ) ) {
		input = input.pipe( zlib.createGunzip() );
	}
	for await ( const line of readline.createInterface( { input } ) ) {
		const f = line.split( ',' );
		const v6 = f[ 0 ].includes( ':' );
		let c = /^[A-Z]{2}$/.test( f[ 2 ] ) ? f[ 2 ] : '';
		if ( 'region' === kind ) {
			if ( 'US' !== c && 'CA' !== c ) {
				continue;
			}
			const name = c + ',' + ( f[ 3 ] || '' ).replace( /"/g, '' ).replace( 'Québec', 'Quebec' );
			c = names[ name ] || '';
			if ( ! c ) {
				stats.unnamed.set( name, ( stats.unnamed.get( name ) || 0 ) + 1 );
			}
		}
		if ( ! c ) {
			stats.skipped++;
			continue;
		}
		stats.rows++;
		const n = code( c );
		const set = sets[ v6 ? 'v6' : 'v4' ];
		const a = place( f[ 0 ], v6, V6 );
		const b = place( f[ 1 ], v6, V6 );
		const part = ( unit ) => {
			const m = set.parts.get( unit ) || new Set();
			m.add( n );
			set.parts.set( unit, m );
		};
		let from = a.unit;
		let to = b.unit;
		if ( from === to && ! ( a.first && b.last ) ) {
			part( from );
			continue;
		}
		if ( ! a.first ) {
			part( from++ );
		}
		if ( ! b.last ) {
			part( to-- );
		}
		if ( from <= to ) {
			set.ranges.push( [ from, to, n ] );
		}
	}
}
if ( codes.length > 256 ) {
	throw new Error( 'More than 255 codes.' );
}

const pack = ( name, P, L ) => {
	const { ranges, parts } = sets[ name ];
	for ( const [ unit, set ] of parts ) {
		if ( set.size > 1 ) {
			stats.mixed[ name ]++;
		}
		ranges.push( [ unit, unit, set.size > 1 ? 0 : [ ...set ][ 0 ] ] );
	}
	ranges.sort( ( a, b ) => a[ 0 ] - b[ 0 ] );
	const list = [];
	let last = 0;
	const add = ( unit, n ) => {
		if ( n !== last ) {
			list.push( [ unit, n ] );
			last = n;
		}
	};
	let next = 0;
	for ( const [ from, to, n ] of ranges ) {
		if ( from < next ) {
			throw new Error( `Overlapping ranges in ${ name } at ${ from.toString( 16 ) }` );
		}
		if ( from > next ) {
			add( next, 0 );
		}
		add( from, n );
		next = to + 1;
	}
	if ( next < 256 ** ( P + L ) ) {
		add( next, 0 );
	}
	const size = 256 ** L;
	const col = { prefixes: [], starts: [], lows: [], codes: [] };
	let prefix = -1;
	list.forEach( ( [ unit, n ], i ) => {
		const p = Math.floor( unit / size );
		if ( p !== prefix ) {
			col.prefixes.push( bytes( p, P ) );
			col.starts.push( bytes( i, 3 ) );
			prefix = p;
		}
		col.lows.push( bytes( unit % size, L ) );
		col.codes.push( bytes( n, 1 ) );
	} );
	return { list, info: { prefix: P, low: L, prefixes: col.prefixes.length, entries: list.length }, data: Buffer.concat( Object.values( col ).flat() ) };
};

const v4 = pack( 'v4', 2, 1 );
const v6 = pack( 'v6', 4, V6 / 8 - 4 );
const head = Buffer.from( JSON.stringify( { date, source: SOURCE, codes, v4: v4.info, v6: v6.info } ) );
const body = Buffer.concat( [ Buffer.from( 'WPOGGEO1' ), bytes( head.length, 4 ), head, v4.data, v6.data ] );
console.log( kind, { ...stats, unnamed: [ ...stats.unnamed ].slice( 0, 8 ), codes: codes.length - 1, bytes: body.length + 4 } );
return { data: Buffer.concat( [ body, bytes( crc32( body ), 4 ) ] ), codes, find: ( ip ) => {
	const { unit } = place( ip, false );
	let found = 0;
	for ( const [ from, n ] of v4.list ) {
		if ( from > unit ) {
			break;
		}
		found = n;
	}
	return codes[ found ];
} };
};

const FILES = [ 'dbip-country.csv', 'dbip-city-ipv4.csv.gz', 'dbip-city-ipv6.csv.gz' ];
let folder = process.argv[ 2 ];
let date = '';
if ( ! folder ) {
	folder = fs.mkdtempSync( path.join( os.tmpdir(), 'geo-' ) );
	for ( const name of FILES ) {
		const [ file, sum ] = await Promise.all( [ RELEASES + 'latest/' + name, RELEASES + 'checksum/' + name + '.sha256' ].map( async ( url ) => {
			const answer = await fetch( url );
			if ( ! answer.ok ) {
				throw new Error( url + ': HTTP ' + answer.status );
			}
			date = new Date( answer.headers.get( 'last-modified' ) || Date.now() ).toISOString().slice( 0, 10 );
			return Buffer.from( await answer.arrayBuffer() );
		} ) );
		if ( createHash( 'sha256' ).update( file ).digest( 'hex' ) !== sum.toString().split( /\s/ )[ 0 ] ) {
			throw new Error( name + ' does not match its checksum.' );
		}
		fs.writeFileSync( path.join( folder, name ), file );
	}
} else {
	date = fs.statSync( path.join( folder, FILES[ 0 ] ) ).mtime.toISOString().slice( 0, 10 );
}
const [ country, ...city ] = FILES.map( ( name ) => path.join( folder, name ) );
const countries = await build( 'country', 48, date, [ country ] );
const regions = await build( 'region', 40, date, city );
for ( const [ ip, code ] of PROBES ) {
	if ( countries.find( ip ) !== code ) {
		throw new Error( ip + ' should be in ' + code + ', not ' + countries.find( ip ) );
	}
}
for ( const [ name, list ] of [ [ 'country.dat', countries ], [ 'region.dat', regions ] ] ) {
	const before = fs.existsSync( TARGET + name ) ? fs.statSync( TARGET + name ).size : 0;
	if ( before && Math.abs( list.data.length - before ) > before / 5 ) {
		throw new Error( name + ' would change by more than a fifth: look at the source first.' );
	}
	fs.writeFileSync( TARGET + name, list.data );
}
