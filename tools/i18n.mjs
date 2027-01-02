// Translations. Needs GNU gettext and the test site (tests/env), whose WP-CLI
// reads PHP and JSX alike.
//
//   npm run i18n                    collect every text, update and check all languages
//   npm run i18n -- check de        the same, and list what is missing or wrong in one language
//   npm run i18n -- export de       write dist/i18n/de.json with everything still to translate
//   npm run i18n -- export de all   the same with the texts already translated, for a review
//   npm run i18n -- import FILE     read a completed work file back
//
// The administrator's texts live in languages/*.po, those for visitors in
// languages/visitors/*.php (see includes/core/class-liberonda-privacy-language.php).
import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';

const DOMAIN = 'liberonda-privacy';
const PLUGIN = '/var/www/html/wp-content/plugins/' + DOMAIN;
const POT = `languages/${ DOMAIN }.pot`;
const LABEL = 'Name of a text for visitors, shown to the administrator';
const ONE_MANY = 'nplurals=2; plural=(n != 1);';
// The plural rules match Liberonda_Privacy_Language::plural().
const LANGUAGES = {
	it: { locale: 'it_IT', plurals: ONE_MANY },
	de: { locale: 'de_DE', plurals: ONE_MANY },
	fr: { locale: 'fr_FR', plurals: 'nplurals=2; plural=(n > 1);' },
	es: { locale: 'es_ES', plurals: ONE_MANY },
	nl: { locale: 'nl_NL', plurals: ONE_MANY },
	pl: { locale: 'pl_PL', plurals: 'nplurals=3; plural=(n==1 ? 0 : n%10>=2 && n%10<=4 && (n%100<12 || n%100>14) ? 1 : 2);' },
	pt: { locale: 'pt_PT', plurals: ONE_MANY },
};
const FORMS = { 2: [ 'one', 'other' ], 3: [ 'one', '2-4, 22-24…', '0, 5-21, 25…' ] };
// Which script asks for which sources. The empty handle is the admin interface.
const SCRIPTS = { '': 'src/admin/', '-liberonda_privacy_checkout_block_editor': 'assets/checkout/block-editor.js' };
const GUIDE = [
	'Fill in every "translation". For a text with a number write one text per form, in the order of "forms".',
	'Keep {placeholders}, %s, %1$s, HTML tags and the target of links as they are: in [text](privacy) translate only "text".',
	'Keep spaces at the beginning and at the end. Address visitors in the way usual for shops and official notices of the country, the same way everywhere.',
	'"it" is the Italian text with the same meaning, where there is one. "fixed" is the wording set by EU law for that language: use it as it is.',
	'The language says nothing about the country of the site. Do not replace a law with the one of another country and do not add national rules. A text about Italian or British law keeps speaking of that law, named so that a foreign reader understands it.',
	'EU acts have an official name in each language: use the one of EUR-Lex. {gdpr} is filled in with the translations of "GDPR" and "UK GDPR".',
	'{reason} is filled in with the texts marked "fills {reason}", {contact} with "by writing to {address}" or "by using the contact details shown on this site", {n} in a document with a period such as "24 months": choose words that fit all of them.',
	'The model withdrawal form and the instructions follow Annex I of Directive 2011/83/EU: take their wording from the official version in this language.',
];

process.chdir( join( import.meta.dirname, '..' ) );
const FIXED = JSON.parse( readFileSync( 'tools/fixed-wording.json', 'utf8' ) );
const tmp = mkdtempSync( join( tmpdir(), 'lbp-i18n-' ) );
const run = ( cmd, ...args ) => execFileSync( cmd, args, { encoding: 'utf8', maxBuffer: 1 << 26, stdio: [ 'ignore', 'pipe', 'pipe' ] } );
const cli = ( script ) => run( 'docker', 'compose', '-f', 'tests/env/docker-compose.yml', 'exec', '-T', 'cli', 'sh', '-c', script );
const file = ( name, text ) => {
	writeFileSync( join( tmp, name ), text );
	return join( tmp, name );
};
const q = JSON.stringify;
const poPath = ( lang ) => `languages/${ DOMAIN }-${ LANGUAGES[ lang ].locale }.po`;
const visitorPath = ( lang ) => `languages/visitors/${ lang }.php`;
const forms = ( lang ) => Number( LANGUAGES[ lang ].plurals.match( /nplurals=(\d)/ )[ 1 ] );
const chars = ( list ) => list.reduce( ( n, t ) => n + [ t.en ].flat().join( '' ).length, 0 );

/** Entries of a .po file: { key, id, plural, context, text: [], used, notes, fuzzy }. */
function entries( path ) {
	return run( 'msgattrib', '--no-wrap', '--no-obsolete', path ).split( '\n\n' ).slice( 1 ).filter( Boolean ).map( ( block ) => {
		const one = ( name ) => {
			const line = block.match( new RegExp( `^${ name } (".*")$`, 'm' ) );
			if ( ! line ) {
				return undefined;
			}
			// A text with line breaks goes on in the following lines.
			const more = block.slice( line.index + line[ 0 ].length ).match( /^(?:\n".*")*/ )[ 0 ];
			return ( line[ 1 ] + more ).split( '\n' ).map( ( s ) => JSON.parse( s ) ).join( '' );
		};
		const id = one( 'msgid' );
		const context = one( 'msgctxt' );
		const plural = one( 'msgid_plural' );
		const text = [];
		for ( let i = 0, form; ( form = one( `msgstr\\[${ i }\\]` ) ) !== undefined; i++ ) {
			text.push( form );
		}
		return {
			key: context === undefined ? id : context + '\u0004' + id,
			id,
			plural,
			context,
			en: plural === undefined ? id : [ id, plural ],
			text: plural === undefined ? [ one( 'msgstr' ) ] : text,
			used: ( block.match( /^#: .*$/gm ) || [] ).map( ( l ) => l.slice( 3 ) ).join( ' ' ),
			notes: ( block.match( /^#\. .*$/gm ) || [] ).map( ( l ) => l.slice( 3 ) ).join( ' ' ),
			fuzzy: /^#,.*\bfuzzy\b/m.test( block ),
		};
	} );
}

/** What is wrong with a translation; an empty list when nothing is. */
function problems( en, translation, lang ) {
	const source = [ en ].flat();
	const plural = source.length > 1;
	const out = [];
	if ( translation.length !== ( plural ? forms( lang ) : 1 ) ) {
		return [ `needs ${ plural ? forms( lang ) : 1 } forms` ];
	}
	const list = ( text, pattern ) => ( text.match( pattern ) || [] ).sort().join( ' ' );
	const rules = {
		placeholders: /\{[a-z_]+\}|%(?:\d+\$)?[sdf]/g,
		'link targets': /\]\([^)\s]*\)/g,
		'HTML tags': /<\/?[a-z][^>]*>/gi,
		'spaces at the ends': /^\s+|\s+$/g,
	};
	translation.forEach( ( text, i ) => {
		for ( const [ name, pattern ] of Object.entries( rules ) ) {
			const wanted = list( source[ source.length - 1 ], pattern );
			// The form for one may do without the number.
			const single = plural && i === 0 && [ '', list( source[ 0 ], pattern ) ].includes( list( text, pattern ) );
			if ( list( text, pattern ) !== wanted && ! single ) {
				out.push( `${ name }: expected "${ wanted }", found "${ list( text, pattern ) }"` );
			}
		}
	} );
	const fixed = ! plural && FIXED[ en ]?.[ lang ];
	if ( fixed && translation[ 0 ] !== fixed ) {
		out.push( `the law sets the wording "${ fixed }"` );
	}
	return out;
}

/** Collect the texts of the code: { admin (written to the .pot), visitors, plurals, files }. */
function collect() {
	const code = file( 'code.pot', cli( `wp i18n make-pot ${ PLUGIN } /tmp/${ DOMAIN }.pot --domain=${ DOMAIN } --slug=${ DOMAIN } --include=${ DOMAIN }.php,includes,src,assets/checkout,assets/public --exclude='*.min.js' --skip-audit --skip-theme-json --skip-block-json >&2 && cat /tmp/${ DOMAIN }.pot` ) );
	const found = JSON.parse( cli( `wp eval-file ${ PLUGIN }/tools/visitor-texts.php 2>/dev/null` ) );
	if ( found.errors.length ) {
		throw new Error( 'Texts for visitors must be literals:\n  ' + found.errors.join( '\n  ' ) );
	}
	const labels = file( 'labels.pot', header( '' ) + found.labels.map( ( l ) => `#. ${ LABEL }\n#: includes/i18n/texts.php\nmsgid ${ q( l ) }\nmsgstr ""\n` ).join( '\n' ) );
	const pot = run( 'msgcat', '--use-first', '--add-location=file', code, labels );
	const undated = ( text ) => text.replace( /^"POT-Creation-Date.*$/m, '' );
	if ( ! existsSync( POT ) || undated( pot ) !== undated( readFileSync( POT, 'utf8' ) ) ) {
		writeFileSync( POT, pot );
	}
	return found;
}

function header( lang ) {
	const own = LANGUAGES[ lang ];
	return `msgid ""\nmsgstr ""\n"MIME-Version: 1.0\\n"\n"Content-Type: text/plain; charset=UTF-8\\n"\n"Content-Transfer-Encoding: 8bit\\n"\n` + ( own ? `"Language: ${ own.locale }\\n"\n"Plural-Forms: ${ own.plurals }\\n"\n` : '' ) + '\n';
}

/** Bring one language up to date; returns { admin, visitors } as { all, left, wrong }. */
function update( lang, found ) {
	const path = poPath( lang );
	const base = path.slice( 0, -3 );
	if ( ! existsSync( path ) ) {
		writeFileSync( path, header( lang ) );
	}
	const merged = file( 'merged.po', run( 'msgmerge', '--quiet', '--previous', '--add-location=file', path, POT ) );
	writeFileSync( path, run( 'msgattrib', '--no-obsolete', merged ) );
	run( 'msgfmt', '--check', '-o', base + '.mo', path );

	const all = entries( path ).filter( ( e ) => ! /^https?:\S+$/.test( e.id ) );
	const done = all.filter( ( e ) => ! e.fuzzy && e.text.every( Boolean ) );
	const known = new Map( done.map( ( e ) => [ e.key, e ] ) );
	for ( const [ handle, from ] of Object.entries( SCRIPTS ) ) {
		const own = done.filter( ( e ) => e.used.includes( from ) || ( ! handle && e.notes.includes( LABEL ) ) );
		const messages = { '': { domain: DOMAIN, lang: LANGUAGES[ lang ].locale, 'plural-forms': LANGUAGES[ lang ].plurals }, ...Object.fromEntries( own.map( ( e ) => [ e.key, e.text ] ) ) };
		writeFileSync( `${ base }${ handle }.json`, JSON.stringify( { domain: DOMAIN, locale_data: { [ DOMAIN ]: messages } } ) + '\n' );
	}

	// WordPress reads this file instead of the .mo, many times faster.
	const php = ( s ) => "'" + s.replace( /[\\']/g, '\\$&' ).replace( /[\0\u0004]/g, ( c ) => `' . "\\${ c === '\0' ? '0' : '4' }" . '` ) + "'";
	writeFileSync( base + '.l10n.php', `<?php\nreturn array( 'domain' => '${ DOMAIN }', 'language' => '${ LANGUAGES[ lang ].locale }', 'plural-forms' => ${ php( LANGUAGES[ lang ].plurals ) }, 'messages' => array(\n` + done.map( ( e ) => `${ php( e.key ) } => ${ php( e.text.join( '\0' ) ) },\n` ).join( '' ) + ') );\n' );

	const own = found.translations[ lang ] || {};
	const visitors = [ ...found.texts, ...found.plurals ].map( ( t ) => {
		const text = lang === 'it' ? t.it : own[ [ t.en ].flat().at( -1 ) ];
		return { ...t, text: [ text || [] ].flat() };
	} );
	const wrong = ( list ) => list.filter( ( e ) => e.text.length && e.text.every( Boolean ) ).map( ( e ) => ( { ...e, problems: problems( e.en, e.text, lang ) } ) ).filter( ( e ) => e.problems.length );
	return {
		admin: { all, left: all.filter( ( e ) => ! known.has( e.key ) ), wrong: wrong( done ) },
		visitors: { all: visitors, left: visitors.filter( ( t ) => ! t.text.length ), wrong: wrong( visitors ) },
	};
}

function line( lang, { admin, visitors } ) {
	const part = ( name, p ) => `${ name } ${ p.all.length - p.left.length }/${ p.all.length }` + ( p.left.length ? ` (${ chars( p.left ) } characters to do)` : '' );
	const wrong = admin.wrong.length + visitors.wrong.length;
	return `${ lang }  ${ part( 'administrator', admin ) }, ${ part( 'visitors', visitors ) }${ wrong ? `, ${ wrong } to correct` : '' }`;
}

function exportFile( lang, state, everything ) {
	const row = ( t, extra ) => {
		const empty = [ t.en ].flat().length > 1 ? Array( forms( lang ) ).fill( '' ) : '';
		const filled = t.text.length && t.text.every( Boolean ) && ! t.fuzzy;
		const fixed = typeof t.en === 'string' && FIXED[ t.en ]?.[ lang ];
		return { en: t.en, ...extra, used: t.used, ...( fixed ? { fixed } : {} ), translation: filled ? ( Array.isArray( empty ) ? t.text : t.text[ 0 ] ) : ( fixed || empty ) };
	};
	const pick = ( p ) => ( everything ? p.all : p.left );
	const work = {
		language: lang,
		locale: LANGUAGES[ lang ].locale,
		forms: FORMS[ forms( lang ) ],
		guide: GUIDE,
		visitors: pick( state.visitors ).map( ( t ) => row( t, t.it.length ? { it: t.it } : {} ) ),
		administrator: pick( state.admin ).map( ( e ) => row( e, { ...( e.context === undefined ? {} : { context: e.context } ), ...( e.notes ? { note: e.notes } : {} ) } ) ),
	};
	mkdirSync( 'dist/i18n', { recursive: true } );
	const path = `dist/i18n/${ lang }.json`;
	writeFileSync( path, JSON.stringify( work, null, '\t' ) + '\n' );
	console.log( `${ path }: ${ work.visitors.length } texts for visitors (${ chars( work.visitors ) } characters), ${ work.administrator.length } for the administrator (${ chars( work.administrator ) } characters)` );
}

function importFile( path, found ) {
	const work = JSON.parse( readFileSync( path, 'utf8' ) );
	const lang = work.language;
	if ( ! LANGUAGES[ lang ] ) {
		throw new Error( `${ path }: unknown language "${ lang }"` );
	}
	if ( lang === 'it' ) {
		work.visitors = []; // They are written in the code, beside the English ones.
	}
	let refused = 0;
	const good = ( list ) => list.map( ( t ) => ( { ...t, text: [ t.translation ].flat() } ) ).filter( ( t ) => {
		if ( ! t.text.every( Boolean ) ) {
			return false;
		}
		const found = problems( t.en, t.text, lang );
		if ( found.length ) {
			refused++;
			console.log( `  not imported ${ q( t.en ) }: ${ found.join( '; ' ) }` );
		}
		return ! found.length;
	} );

	const admin = good( work.administrator || [] );
	if ( admin.length ) {
		const added = file( 'added.po', header( lang ) + admin.map( ( t ) => {
			const [ id, plural ] = [ t.en ].flat();
			return ( t.context === undefined ? '' : `msgctxt ${ q( t.context ) }\n` ) + `msgid ${ q( id ) }\n`
				+ ( plural === undefined ? `msgstr ${ q( t.text[ 0 ] ) }\n` : `msgid_plural ${ q( plural ) }\n` + t.text.map( ( s, i ) => `msgstr[${ i }] ${ q( s ) }\n` ).join( '' ) );
		} ).join( '\n' ) );
		const target = poPath( lang );
		writeFileSync( target, existsSync( target ) ? run( 'msgcat', '--use-first', added, target ) : readFileSync( added, 'utf8' ) );
	}

	const texts = { ...found.translations[ lang ] };
	good( work.visitors || [] ).forEach( ( t ) => {
		texts[ [ t.en ].flat().at( -1 ) ] = t.text.length > 1 ? t.text : t.text[ 0 ];
	} );
	const php = ( s ) => `'${ s.replace( /[\\']/g, '\\$&' ) }'`;
	const rows = [ ...found.texts, ...found.plurals ].map( ( t ) => [ t.en ].flat().at( -1 ) ).filter( ( en ) => texts[ en ] )
		.map( ( en ) => `\t${ php( en ) } => ${ Array.isArray( texts[ en ] ) ? `array( ${ texts[ en ].map( php ).join( ', ' ) } )` : php( texts[ en ] ) },\n` );
	if ( rows.length ) {
		writeFileSync( visitorPath( lang ), `<?php\n// Texts for visitors, written by tools/i18n.mjs.\n\nif ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n\nreturn array(\n${ rows.join( '' ) });\n` );
		found.translations[ lang ] = texts;
	}
	if ( refused ) {
		process.exitCode = 1;
	}
	return lang;
}

try {
	const [ command = '', what = '', extra = '' ] = process.argv.slice( 2 );
	const file = command === 'import' ? resolve( process.env.INIT_CWD || '.', what ) : '';
	if ( ! [ '', 'check', 'export', 'import' ].includes( command ) || ( [ 'check', 'export' ].includes( command ) && ! LANGUAGES[ what ] ) ) {
		throw new Error( `Use: npm run i18n -- check|export ${ Object.keys( LANGUAGES ).join( '|' ) }, or import FILE` );
	}
	const found = collect();
	const only = command === 'import' ? importFile( file, found ) : what;
	for ( const lang of only ? [ only ] : Object.keys( LANGUAGES ) ) {
		const state = update( lang, found );
		console.log( line( lang, state ) );
		if ( command === 'export' ) {
			exportFile( lang, state, extra === 'all' );
		} else if ( command ) {
			[ state.visitors, state.admin ].forEach( ( p ) => {
				p.left.forEach( ( t ) => console.log( `  missing ${ q( t.en ) }  ${ [ t.used ].flat().join( ' ' ) }` ) );
				p.wrong.forEach( ( t ) => console.log( `  wrong   ${ q( t.en ) }: ${ t.problems.join( '; ' ) }` ) );
			} );
		}
	}
} catch ( e ) {
	console.error( e.stderr || e.message || e );
	process.exitCode = 1;
} finally {
	rmSync( tmp, { recursive: true } );
}
