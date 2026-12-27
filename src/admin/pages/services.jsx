import { h, Fragment, useState, useEffect, useRef, useMemo, useId, __, _n, sprintf } from '../wp';
import { get, post, put, del } from '../api';
import { useLoad, setIn, errorText } from '../hooks';
import { Page, Section, Mark, Tabs, useTab, Button, Text, Area, Select, Switch, Check, Choice, Modal, Confirm, Badge, Notice, Empty, Loaded, Icon, LocaleSwitch, formatDate, toast } from '../ui';
import { countryName, COUNTRIES } from './settings';
import { CopyCode } from './requests';
import { pageUrl } from './setup';
import { readFrame } from '../frame';

const admin = window.wpogAdmin;

// What happens to the services of a category before the visitor chooses.
const GATE = {
	necessary: [ 'check', __( 'Always on', 'opengdpr' ), __( 'Only what the site cannot work without, such as the cart or the login.', 'opengdpr' ) ],
	functional: [ 'eyeoff', __( 'Waits for permission', 'opengdpr' ), __( 'Extras that visitors would notice, such as videos, maps or chat.', 'opengdpr' ) ],
	analytics: [ 'eyeoff', __( 'Waits for permission', 'opengdpr' ), __( 'Counts visits and shows how the site is used.', 'opengdpr' ) ],
	marketing: [ 'eyeoff', __( 'Waits for permission', 'opengdpr' ), __( 'Shows adverts or follows people across websites.', 'opengdpr' ) ],
};

const labelOf = ( data, id ) => ( data.categories.find( ( c ) => c.id === id ) || { label: id } ).label;
const categoryOptions = ( data ) => data.categories.map( ( c ) => ( { value: c.id, label: c.label } ) );
const slugOf = ( name ) => 'custom-' + ( name.normalize( 'NFD' ).toLowerCase().replace( /[^a-z0-9]+/g, '-' ).replace( /^-+|-+$/g, '' ) || Date.now().toString( 36 ) );
const STORES = {
	http: __( 'Cookie', 'opengdpr' ),
	local: __( 'Stored in the browser', 'opengdpr' ),
	session: __( 'Stored until the tab closes', 'opengdpr' ),
};

/* In use */

function Details( { s, onEdit, onNote } ) {
	const [ note, setNote ] = useState( s.note );
	const explained = s.cookies.some( ( c ) => c.purpose );
	const abroad = s.transfer && s.transfer !== s.country;
	return (
		<div className="og-svc__more">
			{ s.cookies.length > 0 ? (
				<table className="og-cookies">
					<thead>
						<tr>
							<th>{ __( 'Name', 'opengdpr' ) }</th>
							{ explained && <th>{ __( 'What it does', 'opengdpr' ) }</th> }
							<th>{ __( 'Lasts', 'opengdpr' ) }</th>
						</tr>
					</thead>
					<tbody>
						{ s.cookies.map( ( c ) => (
							<tr key={ c.type + c.name }>
								<td><code>{ c.name }</code>{ c.type !== 'http' && <small>{ STORES[ c.type ] }</small> }</td>
								{ explained && <td>{ c.purpose || s.purpose }</td> }
								<td>{ c.duration_label || __( 'Not known', 'opengdpr' ) }</td>
							</tr>
						) ) }
					</tbody>
				</table>
			) : <p className="og-muted">{ __( 'No cookies are listed for this service.', 'opengdpr' ) }</p> }
			{ ! s.verified && ! s.custom && s.cookies.length > 0 && <p className="og-muted">{ __( 'This list may be incomplete. A scan shows the cookies your site really sets.', 'opengdpr' ) }</p> }
			<dl className="og-svcfacts">
				{ s.country && <div><dt>{ __( 'Company based in', 'opengdpr' ) }</dt><dd>{ countryName( s.country ) }</dd></div> }
				{ abroad && (
					<div>
						<dt>{ __( 'Data may also go to', 'opengdpr' ) }</dt>
						<dd>
							{ countryName( s.transfer ) }
							{ s.transfer === 'US' && s.dpf !== null && <small>{ s.dpf ? __( 'Covered by the agreement between the EU and the US.', 'opengdpr' ) : __( 'The company is not in the agreement between the EU and the US.', 'opengdpr' ) }</small> }
						</dd>
					</div>
				) }
				{ s.domains.length > 0 && <div><dt>{ __( 'Recognised by', 'opengdpr' ) }</dt><dd className="og-hosts">{ s.domains.map( ( d ) => <code key={ d }>{ d }</code> ) }</dd></div> }
				{ s.privacy_url && <div><dt>{ __( 'Their privacy policy', 'opengdpr' ) }</dt><dd><a href={ s.privacy_url } target="_blank" rel="noopener noreferrer">{ s.privacy_url.replace( /^https?:\/\//, '' ) }</a></dd></div> }
			</dl>
			<div className="og-addrow og-addrow--end">
				<Text label={ __( 'Your note', 'opengdpr' ) } optional value={ note } onChange={ setNote } placeholder={ __( 'For example who asked for it, and why', 'opengdpr' ) } />
				{ note !== s.note && <Button onClick={ () => onNote( note ) }>{ __( 'Save note', 'opengdpr' ) }</Button> }
			</div>
			{ s.custom && <div><Button small icon="edit" onClick={ onEdit }>{ __( 'Edit this service', 'opengdpr' ) }</Button></div> }
		</div>
	);
}

function Service( { s, data, update, busy, onEdit } ) {
	const [ open, setOpen ] = useState( false );
	const id = useId();
	const wrong = s.category === 'necessary' && s.default_category !== 'necessary';
	const own = s.slug === 'opengdpr';
	return (
		<li className={ 'og-svc' + ( busy ? ' og-busy' : '' ) }>
			<div className="og-svc__row">
				<button type="button" className="og-svc__name" aria-expanded={ open } aria-controls={ id } onClick={ () => setOpen( ! open ) }>
					<Icon name={ open ? 'down' : 'right' } size={ 16 } />
					<span>
						<strong>{ s.name }</strong>
						<span>{ s.purpose }</span>
						<small>{ s.cookies.length ? sprintf( _n( '%d cookie', '%d cookies', s.cookies.length, 'opengdpr' ), s.cookies.length ) : __( 'No cookies', 'opengdpr' ) }</small>
					</span>
				</button>
				{ own ? <span className="og-muted og-svc__fixed">{ __( 'Remembers the choice, cannot be moved', 'opengdpr' ) }</span> : (
					<Fragment>
						<select id={ 'og-category-' + s.slug } className="og-input og-select" aria-label={ sprintf( __( 'Category of %s', 'opengdpr' ), s.name ) } value={ s.category } disabled={ busy } onChange={ ( e ) => update( s, { category: e.target.value }, sprintf( __( '%1$s moved to %2$s', 'opengdpr' ), s.name, labelOf( data, e.target.value ) ) ) }>
							{ data.categories.map( ( c ) => <option key={ c.id } value={ c.id }>{ c.label }</option> ) }
						</select>
						<Button kind="ghost" icon="close" disabled={ busy } onClick={ () => update( s, { active: false }, sprintf( __( '%s removed from the list', 'opengdpr' ), s.name ) ) } aria-label={ sprintf( __( 'Remove %s: the site does not use it', 'opengdpr' ), s.name ) } title={ __( 'The site does not use it', 'opengdpr' ) } />
					</Fragment>
				) }
			</div>
			{ wrong && (
				<Notice tone="warn" action={ <Button small onClick={ () => update( s, { category: s.default_category }, sprintf( __( '%1$s moved to %2$s', 'opengdpr' ), s.name, labelOf( data, s.default_category ) ) ) }>{ sprintf( __( 'Move to %s', 'opengdpr' ), labelOf( data, s.default_category ) ) }</Button> }>
					{ sprintf( __( '%s now starts before the visitor has chosen. The site works without it, so the law normally asks for permission first.', 'opengdpr' ), s.name ) }
				</Notice>
			) }
			<div id={ id } hidden={ ! open }>{ open && <Details s={ s } onEdit={ () => onEdit( s ) } onNote={ ( note ) => update( s, { note }, __( 'Note saved', 'opengdpr' ) ) } /> }</div>
		</li>
	);
}

function InUse( { data, update, busy, onEdit, go } ) {
	const suggested = data.library.filter( ( s ) => s.suggested );
	const others = data.active.filter( ( s ) => s.category !== 'necessary' );
	return (
		<Fragment>
			{ suggested.length > 0 && (
				<div className="og-suggest">
					<p><Mark>{ __( 'You have plugins that use these services. Are they in use on the site?', 'opengdpr' ) }</Mark></p>
					<ul>
						{ suggested.map( ( s ) => (
							<li key={ s.slug }>
								<span><strong>{ s.name }</strong> { labelOf( data, s.category ) }</span>
								<Button small icon="plus" disabled={ busy === s.slug } onClick={ () => update( s, { active: true }, sprintf( __( '%s added', 'opengdpr' ), s.name ) ) } aria-label={ sprintf( __( 'Add %s', 'opengdpr' ), s.name ) }>{ __( 'Add', 'opengdpr' ) }</Button>
							</li>
						) ) }
					</ul>
				</div>
			) }
			{ others.length === 0 && (
				<Notice action={ <Button small icon="scan" onClick={ () => go( 'scan' ) }>{ __( 'Scan the site', 'opengdpr' ) }</Button> }>
					{ __( 'Only necessary services are listed. If you use statistics, videos, maps or adverts, a scan finds them.', 'opengdpr' ) }
				</Notice>
			) }
			<div className="og-shelves">
				{ data.categories.map( ( c ) => {
					const list = data.active.filter( ( s ) => s.category === c.id );
					const [ icon, state, what ] = GATE[ c.id ];
					return (
						<section key={ c.id } className={ `og-shelf og-shelf--${ c.id === 'necessary' ? 'open' : 'wait' }` } aria-labelledby={ 'og-shelf-' + c.id }>
							<header>
								<h2 id={ 'og-shelf-' + c.id }>{ c.label }</h2>
								<p className="og-shelf__gate"><Icon name={ icon } size={ 16 } />{ state }</p>
								<p>{ what }</p>
							</header>
							{ list.length ? (
								<ul>{ list.map( ( s ) => <Service key={ s.slug } { ...{ s, data, update, onEdit } } busy={ busy === s.slug } /> ) }</ul>
							) : <p className="og-shelf__none">{ __( 'Nothing here. Visitors do not see this category.', 'opengdpr' ) }</p> }
						</section>
					);
				} ) }
			</div>
		</Fragment>
	);
}

/* Scan */

const pathOf = ( url ) => {
	try {
		const u = new URL( url );
		const path = decodeURI( u.pathname + u.search );
		return path === new URL( admin.siteUrl ).pathname.replace( /\/?$/, '/' ) ? __( 'the home page', 'opengdpr' ) : path;
	} catch ( e ) {
		return url;
	}
};

const KINDS = {
	cookie: __( 'Cookie', 'opengdpr' ),
	localStorage: __( 'Stored in the browser', 'opengdpr' ),
	sessionStorage: __( 'Stored until the tab closes', 'opengdpr' ),
	script: __( 'Loads code from this address', 'opengdpr' ),
	iframe: __( 'Shows content from this address', 'opengdpr' ),
	img: __( 'Loads images from this address', 'opengdpr' ),
	link: __( 'Loads styles or fonts from this address', 'opengdpr' ),
	request: __( 'Exchanges data with this address', 'opengdpr' ),
	indexedDB: __( 'Database in the browser', 'opengdpr' ),
	cacheStorage: __( 'Files stored in the browser', 'opengdpr' ),
};

const SIZES = [
	{ value: 'quick', label: __( 'The main pages', 'opengdpr' ) },
	{ value: 'normal', label: __( 'Also one page of every kind', 'opengdpr' ) },
	{ value: 'all', label: __( 'Every page', 'opengdpr' ) },
];

const lasting = ( seconds ) => {
	const years = seconds / 31536000;
	if ( years > 0.98 && Math.abs( years - Math.round( years ) ) < 0.03 ) {
		return sprintf( _n( '%d year', '%d years', Math.round( years ), 'opengdpr' ), Math.round( years ) );
	}
	const [ days, hours, minutes ] = [ 86400, 3600, 60 ].map( ( length ) => Math.round( seconds / length ) );
	if ( seconds > 84000 ) {
		return sprintf( _n( '%d day', '%d days', days, 'opengdpr' ), days );
	}
	if ( seconds > 3500 ) {
		return sprintf( _n( '%d hour', '%d hours', hours, 'opengdpr' ), hours );
	}
	return sprintf( _n( '%d minute', '%d minutes', Math.max( 1, minutes ), 'opengdpr' ), Math.max( 1, minutes ) );
};

// What the scan saw besides the name: lifetime, writer, audience.
const About = ( { detail } ) => {
	const facts = [
		detail.seconds > 0 && sprintf( __( 'lasts %s', 'opengdpr' ), lasting( detail.seconds ) ),
		detail.seconds === 0 && __( 'lasts until the browser closes', 'opengdpr' ),
		detail.by === 'server' && __( 'set by your server', 'opengdpr' ),
		detail.by === 'page' && __( 'written by code in the page', 'opengdpr' ),
		detail.by && ! [ 'server', 'page' ].includes( detail.by ) && sprintf( __( 'written by %s', 'opengdpr' ), detail.by.replace( /^https?:\/\//, '' ) ),
		detail.who === 'member' && __( 'only seen while logged in', 'opengdpr' ),
	].filter( Boolean );
	return facts.length > 0 && <p className="og-about">{ facts.join( ' · ' ) }</p>;
};

// Where an item belongs: a known service, or a new one in a category.
const Assign = ( { data, value, onChange, label, placeholder, disabled } ) => (
	<select className="og-input og-select" aria-label={ label } value={ value } disabled={ disabled } onChange={ ( e ) => onChange( e.target.value ) }>
		<option value="">{ placeholder }</option>
		<optgroup label={ __( 'I know the purpose', 'opengdpr' ) }>
			{ data.categories.map( ( c ) => <option key={ c.id } value={ 'c:' + c.id }>{ c.label }</option> ) }
		</optgroup>
		<optgroup label={ __( 'It belongs to a service in use', 'opengdpr' ) }>
			{ data.active.map( ( s ) => <option key={ s.slug } value={ 's:' + s.slug }>{ s.name }</option> ) }
		</optgroup>
		<optgroup label={ __( 'It belongs to another service', 'opengdpr' ) }>
			{ data.library.filter( ( s ) => ! s.active ).map( ( s ) => <option key={ s.slug } value={ 's:' + s.slug }>{ s.name }</option> ) }
		</optgroup>
	</select>
);

const Where = ( { pages } ) => {
	const more = pages.length - 1;
	return <span title={ pages.map( pathOf ).join( '\n' ) }>{ pages[ 0 ] && sprintf( __( 'on %s', 'opengdpr' ), pathOf( pages[ 0 ] ) ) }{ more > 0 && ' ' + sprintf( _n( 'and %d more page', 'and %d more pages', more, 'opengdpr' ), more ) }</span>;
};

function Unknown( { list, data, decide, working } ) {
	const [ picked, setPicked ] = useState( [] );
	const on = picked.filter( ( id ) => list.some( ( f ) => f.id === id ) );
	const hinted = list.filter( ( f ) => f.category );
	const all = on.length === list.length;
	return (
		<Section
			title={ sprintf( _n( '%d thing we do not know', '%d things we do not know', list.length, 'opengdpr' ), list.length ) }
			intro={ __( 'Say what each one is for. Until then, addresses of other companies stay as they are and nothing about them appears in your cookie list.', 'opengdpr' ) }
			actions={ hinted.length > 1 && <Button icon="check" busy={ working } onClick={ () => decide( hinted.map( ( f ) => [ f.id, 'c:' + f.category ] ) ) }>{ sprintf( __( 'Accept our %d suggestions', 'opengdpr' ), hinted.length ) }</Button> }
		>
			<div className="og-bulk">
				<Check label={ on.length ? sprintf( __( '%d selected', 'opengdpr' ), on.length ) : __( 'Select all', 'opengdpr' ) } checked={ all } onChange={ () => setPicked( all ? [] : list.map( ( f ) => f.id ) ) } />
				{ on.length > 0 && (
					<Fragment>
						<Assign data={ data } value="" disabled={ working } label={ __( 'What the selected items are for', 'opengdpr' ) } placeholder={ __( 'They are all…', 'opengdpr' ) } onChange={ ( v ) => v && decide( on.map( ( id ) => [ id, v ] ) ) } />
						<Button kind="ghost" icon="eyeoff" busy={ working } onClick={ () => decide( on.map( ( id ) => [ id, '' ] ) ) }>{ __( 'Ignore them', 'opengdpr' ) }</Button>
					</Fragment>
				) }
			</div>
			<ul className="og-unknown">
				{ list.map( ( f ) => (
					<li key={ f.id }>
						<input type="checkbox" checked={ on.includes( f.id ) } onChange={ ( e ) => setPicked( e.target.checked ? [ ...on, f.id ] : on.filter( ( i ) => i !== f.id ) ) } aria-label={ sprintf( __( 'Select %s', 'opengdpr' ), f.value ) } />
						<div>
							<code>{ f.value }</code>
							<p>{ KINDS[ f.type ] } <Where pages={ f.pages } /></p>
							<About detail={ f.detail } />
							{ ( f.category || f.hint ) && <p>{ f.category && <Mark>{ sprintf( __( 'Probably %s', 'opengdpr' ), labelOf( data, f.category ) ) }</Mark> }{ f.hint && ' ' + f.hint }</p> }
						</div>
						<div className="og-unknown__do">
							{ f.category && <Button small icon="check" disabled={ working } onClick={ () => decide( [ [ f.id, 'c:' + f.category ] ] ) } aria-label={ sprintf( __( 'Yes, %1$s is %2$s', 'opengdpr' ), f.value, labelOf( data, f.category ) ) }>{ __( 'Yes', 'opengdpr' ) }</Button> }
							<Assign data={ data } value="" disabled={ working } label={ sprintf( __( 'What %s is for', 'opengdpr' ), f.value ) } placeholder={ __( 'What is it for?', 'opengdpr' ) } onChange={ ( v ) => v && decide( [ [ f.id, v ] ] ) } />
							<Button small kind="ghost" disabled={ working } onClick={ () => decide( [ [ f.id, '' ] ] ) } aria-label={ sprintf( __( 'Ignore %s', 'opengdpr' ), f.value ) }>{ __( 'Ignore', 'opengdpr' ) }</Button>
						</div>
					</li>
				) ) }
			</ul>
		</Section>
	);
}

function Found( { findings, data, go } ) {
	const groups = data.active.map( ( s ) => ( { s, items: findings.filter( ( f ) => f.service === s.slug && [ 'resolved', 'kept' ].includes( f.status ) ) } ) ).filter( ( g ) => g.items.length );
	if ( ! groups.length ) {
		return null;
	}
	return (
		<Section
			title={ sprintf( _n( '%d service recognised', '%d services recognised', groups.length, 'opengdpr' ), groups.length ) }
			intro={ __( 'They are already in your list, and the ones that need permission now wait for it.', 'opengdpr' ) }
			actions={ <Button onClick={ () => go( 'in-use' ) }>{ __( 'See the list', 'opengdpr' ) }</Button> }
		>
			<ul className="og-found">
				{ groups.map( ( { s, items } ) => (
					<li key={ s.slug }>
						<details>
							<summary><strong>{ s.name }</strong><span>{ labelOf( data, s.category ) }</span></summary>
							<ul>{ items.map( ( f ) => <li key={ f.id }><code>{ f.value }</code> <Where pages={ f.pages } /><About detail={ f.detail } /></li> ) }</ul>
						</details>
					</li>
				) ) }
			</ul>
		</Section>
	);
}

// Not met in the last two complete scans. Nothing leaves the list by itself.
function Gone( { list, data, answer, working } ) {
	const groups = [];
	list.forEach( ( f ) => {
		const key = f.service || 'item-' + f.id;
		const group = groups.find( ( g ) => g.key === key );
		if ( group ) {
			group.items.push( f );
		} else {
			const s = data.active.concat( data.library ).find( ( x ) => x.slug === f.service );
			groups.push( { key, name: s ? s.name : f.value, items: [ f ] } );
		}
	} );
	const seen = ( items ) => items.map( ( f ) => f.last_seen ).sort().pop();
	return (
		<Section title={ __( 'No longer seen', 'opengdpr' ) } intro={ __( 'The last two complete scans did not meet these. If you stopped using them, remove them, so that your cookie list stays true.', 'opengdpr' ) }>
			<ul className="og-gone">
				{ groups.map( ( g ) => (
					<li key={ g.key }>
						<div>
							<strong>{ g.name }</strong>
							<p>{ sprintf( __( 'Last seen on %s', 'opengdpr' ), formatDate( seen( g.items ) ) ) }{ g.items.some( ( f ) => f.value !== g.name ) && ': ' + g.items.map( ( f ) => f.value ).join( ', ' ) }</p>
						</div>
						<Button small icon="check" disabled={ working } onClick={ () => answer( g.items, 'keep', __( 'Kept in your list', 'opengdpr' ) ) } aria-label={ sprintf( __( 'Keep %s', 'opengdpr' ), g.name ) }>{ __( 'Still in use', 'opengdpr' ) }</Button>
						<Button small kind="ghost" icon="trash" disabled={ working } onClick={ () => answer( g.items, 'remove', __( 'Removed', 'opengdpr' ) ) } aria-label={ sprintf( __( 'Remove %s', 'opengdpr' ), g.name ) }>{ __( 'Remove', 'opengdpr' ) }</Button>
					</li>
				) ) }
			</ul>
		</Section>
	);
}

// Why this scan cannot tell that something is gone.
function Incomplete( { scan } ) {
	if ( scan.status !== 'done' || scan.complete || ! scan.urls.length ) {
		return null;
	}
	const text = scan.blind
		? __( 'Your server cannot open its own pages, so we only saw them in your browser. What the scan found is right, but it cannot tell when something is no longer used.', 'opengdpr' )
		: scan.cut
			? __( 'Your site has more kinds of pages than this scan reads. Choose a larger scan to see them all.', 'opengdpr' )
			: __( 'Some pages could not be read, so the scan cannot tell when something is no longer used.', 'opengdpr' );
	return (
		<Notice>
			{ text }
			{ ! scan.blind && scan.unread.length > 0 && <details><summary>{ sprintf( _n( '%d page', '%d pages', scan.unread.length, 'opengdpr' ), scan.unread.length ) }</summary>{ scan.unread.slice( 0, 30 ).map( ( u ) => <div key={ u }><a href={ u } target="_blank" rel="noreferrer">{ pathOf( u ) }</a></div> ) }</details> }
		</Notice>
	);
}

function Scan( { data, reloadServices, go } ) {
	const state = useLoad( '/scan' );
	const [ run, setRun ] = useState( null );
	const [ working, setWorking ] = useState( false );
	const [ size, setSize ] = useState( null );
	const holder = useRef();
	const skip = useRef( null );
	const stopped = useRef( false );

	useEffect( () => () => {
		stopped.current = true;
		if ( skip.current ) {
			skip.current();
		}
	}, [] );
	useEffect( () => {
		if ( ! run ) {
			return undefined;
		}
		const warn = ( e ) => e.preventDefault();
		window.addEventListener( 'beforeunload', warn );
		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ ! run ] );

	const start = async ( options ) => {
		stopped.current = false;
		setRun( { urls: [], at: 0, done: 0 } );
		try {
			const plan = await post( '/scan/start', options );
			let unread = 0;
			for ( let i = 0; i < plan.urls.length && ! stopped.current; i++ ) {
				setRun( { urls: plan.urls, at: i, done: plan.done } );
				const [ page, report ] = await Promise.all( [
					post( '/scan/url', { url: plan.urls[ i ] } ),
					readFrame( holder.current, { src: plan.frames[ i ], token: plan.token, title: __( 'Page being scanned', 'opengdpr' ) }, skip ),
				] );
				if ( stopped.current && ! report ) {
					break;
				}
				await post( '/scan/ingest', { url: plan.urls[ i ], ...( report ? { items: report.items } : {} ) } );
				unread += page.read || report ? 0 : 1;
			}
			if ( stopped.current ) {
				// What was found stays, and the scan can go on later from here.
				state.reload();
			} else {
				state.setData( await post( '/scan/finish' ) );
				toast( unread ? sprintf( _n( 'Scan finished. %d page could not be read.', 'Scan finished. %d pages could not be read.', unread, 'opengdpr' ), unread ) : __( 'Scan finished', 'opengdpr' ) );
			}
			reloadServices();
		} catch ( e ) {
			toast( errorText( e ), 'error' );
			state.reload();
		}
		setRun( null );
	};
	const stop = () => {
		stopped.current = true;
		if ( skip.current ) {
			skip.current();
		}
	};
	// decisions: [ [ id, 'c:category' | 's:service' | '' to ignore ] ]
	const decide = async ( decisions ) => {
		setWorking( true );
		try {
			let next;
			for ( const [ id, to ] of decisions ) {
				next = await post( '/scan/findings/' + id, to ? { action: 'assign', [ to[ 0 ] === 'c' ? 'category' : 'service' ]: to.slice( 2 ) } : { action: 'ignore' } );
			}
			state.setData( next );
			toast( sprintf( _n( '%d item sorted', '%d items sorted', decisions.length, 'opengdpr' ), decisions.length ) );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
			state.reload();
		}
		await reloadServices();
		setWorking( false );
	};

	const answer = async ( items, action, done ) => {
		setWorking( true );
		try {
			let next;
			for ( const f of items ) {
				next = await post( '/scan/findings/' + f.id, { action } );
			}
			state.setData( next );
			toast( done );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
			state.reload();
		}
		await reloadServices();
		setWorking( false );
	};

	return (
		<Fragment>
			<div ref={ holder } className="og-probe" aria-hidden="true" />
			<Loaded state={ state }>
				{ ( scan ) => {
					const unknown = scan.findings.filter( ( f ) => f.status === 'new' );
					const ignored = scan.findings.filter( ( f ) => f.status === 'ignored' );
					const gone = scan.findings.filter( ( f ) => f.status === 'gone' );
					const aside = scan.findings.filter( ( f ) => f.status === 'aside' );
					const total = run && run.urls.length ? run.urls.length + run.done : 0;
					const at = run ? run.done + run.at : 0;
					const chosen = size || ( scan.last_scan ? scan.size : 'quick' );
					return (
						<Fragment>
							<section className={ 'og-scan' + ( run ? ' is-running' : '' ) } aria-live="polite">
								{ run ? (
									<Fragment>
										<div className="og-scan__text">
											<h2>{ total ? sprintf( __( 'Reading page %1$d of %2$d', 'opengdpr' ), at + 1, total ) : __( 'Choosing the pages to read', 'opengdpr' ) }</h2>
											<p>{ total ? pathOf( run.urls[ run.at ] ) : ' ' }</p>
										</div>
										<Button onClick={ stop }>{ __( 'Stop', 'opengdpr' ) }</Button>
										<div className="og-scan__pages" role="progressbar" aria-label={ __( 'Pages read', 'opengdpr' ) } aria-valuemin="0" aria-valuemax={ total || 1 } aria-valuenow={ at }>
											{ total > 60 ? <b style={ { width: `${ ( at / total ) * 100 }%` } } /> : Array.from( { length: total }, ( unused, i ) => <i key={ i } className={ i < at ? 'is-read' : i === at ? 'is-now' : '' } /> ) }
										</div>
										<p className="og-scan__foot">{ __( 'Keep this page open. You can work in another tab. If you stop, you can go on later.', 'opengdpr' ) }</p>
									</Fragment>
								) : scan.left > 0 ? (
									<Fragment>
										<div className="og-scan__text">
											<h2>{ sprintf( _n( 'The scan stopped with %d page left', 'The scan stopped with %d pages left', scan.left, 'opengdpr' ), scan.left ) }</h2>
											<p>{ __( 'What it found so far is below. Go on, and it reads only the pages that are missing.', 'opengdpr' ) }</p>
										</div>
										<div className="og-scan__do">
											<Button kind="primary" icon="scan" onClick={ () => start( { resume: true } ) }>{ __( 'Go on', 'opengdpr' ) }</Button>
											<button type="button" className="og-scan__link" onClick={ () => start( { size: scan.size } ) }>{ __( 'Start again from the beginning', 'opengdpr' ) }</button>
										</div>
									</Fragment>
								) : (
									<Fragment>
										<div className="og-scan__text">
											<h2>{ scan.last_scan ? sprintf( __( 'Last scan on %s', 'opengdpr' ), formatDate( scan.last_scan, true ) ) : __( 'Find out what your site uses', 'opengdpr' ) }</h2>
											<p>{ scan.last_scan ? __( 'Scan again after you add a plugin, a video, a map or a new tool.', 'opengdpr' ) : __( 'We open the most important pages one by one, like a visitor who accepts everything, and list the cookies and outside services we meet. It takes a few minutes and changes nothing for your visitors.', 'opengdpr' ) }</p>
											<p className="og-scan__how">{ __( 'We open your main pages in this browser as for a visitor who accepts everything, so the outside services on them run and can set cookies in it. Your server also downloads a public list of cookies from GitHub.', 'opengdpr' ) }</p>
										</div>
										<div className="og-scan__do">
											<label>{ __( 'Pages to read', 'opengdpr' ) }
												<select className="og-input og-select" value={ chosen } onChange={ ( e ) => setSize( e.target.value ) }>
													{ SIZES.map( ( o ) => <option key={ o.value } value={ o.value }>{ o.label } { sprintf( __( '(at most %d)', 'opengdpr' ), scan.sizes[ o.value ] ) }</option> ) }
												</select>
											</label>
											<Button kind="primary" icon="scan" onClick={ () => start( { size: chosen } ) }>{ scan.last_scan ? __( 'Scan again', 'opengdpr' ) : __( 'Start the scan', 'opengdpr' ) }</Button>
										</div>
									</Fragment>
								) }
							</section>
							{ ! run && <Incomplete scan={ scan } /> }
							{ ! run && scan.status === 'done' && scan.last_scan && ! unknown.length && ! gone.length && <Notice tone="ok">{ __( 'Everything we found is sorted. Nothing is left to decide.', 'opengdpr' ) }</Notice> }
							{ ! run && unknown.length > 0 && <Unknown { ...{ list: unknown, data, decide, working } } /> }
							{ ! run && gone.length > 0 && <Gone { ...{ list: gone, data, answer, working } } /> }
							{ ! run && <Found { ...{ findings: scan.findings, data, go } } /> }
							{ ! run && aside.length > 0 && (
								<details className="og-ignored">
									<summary>{ sprintf( _n( '%d item seen only in your browser', '%d items seen only in your browser', aside.length, 'opengdpr' ), aside.length ) }</summary>
									<p className="og-muted">{ __( 'They were there before the scan and no page was seen writing them. They usually come from the administration or from earlier visits. Add one only if your visitors get it too.', 'opengdpr' ) }</p>
									<ul>
										{ aside.map( ( f ) => (
											<li key={ f.id }>
												<code>{ f.value }</code>
												<Button small icon="plus" disabled={ working } onClick={ () => answer( [ f ], 'declare', __( 'Added', 'opengdpr' ) ) } aria-label={ sprintf( __( 'Visitors get %s too', 'opengdpr' ), f.value ) }>{ __( 'Visitors get it too', 'opengdpr' ) }</Button>
											</li>
										) ) }
									</ul>
								</details>
							) }
							{ ! run && ignored.length > 0 && (
								<details className="og-ignored">
									<summary>{ sprintf( _n( '%d ignored item', '%d ignored items', ignored.length, 'opengdpr' ), ignored.length ) }</summary>
									<ul>
										{ ignored.map( ( f ) => (
											<li key={ f.id }>
												<code>{ f.value }</code>
												<Assign data={ data } value="" disabled={ working } label={ sprintf( __( 'What %s is for', 'opengdpr' ), f.value ) } placeholder={ __( 'What is it for?', 'opengdpr' ) } onChange={ ( v ) => v && decide( [ [ f.id, v ] ] ) } />
											</li>
										) ) }
									</ul>
								</details>
							) }
						</Fragment>
					);
				} }
			</Loaded>
		</Fragment>
	);
}

/* Library */

function Library( { data, update, busy, onNew } ) {
	const [ search, setSearch ] = useState( '' );
	const [ category, setCategory ] = useState( '' );
	const list = useMemo( () => {
		const words = search.toLowerCase().split( /\s+/ ).filter( Boolean );
		return data.library
			.filter( ( s ) => ( ! category || s.category === category ) && words.every( ( w ) => `${ s.name } ${ s.provider } ${ s.purpose }`.toLowerCase().includes( w ) ) )
			.sort( ( a, b ) => a.name.localeCompare( b.name ) );
	}, [ data, search, category ] );
	return (
		<Fragment>
			<div className="og-filters">
				<Text label={ __( 'Search', 'opengdpr' ) } type="search" value={ search } onChange={ setSearch } placeholder={ __( 'Name, company or purpose', 'opengdpr' ) } />
				<Choice label={ __( 'Show', 'opengdpr' ) } value={ category } onChange={ setCategory } options={ [ { value: '', label: __( 'All', 'opengdpr' ) }, ...categoryOptions( data ) ] } />
				<Button icon="plus" onClick={ () => onNew( search ) }>{ __( 'Create your own', 'opengdpr' ) }</Button>
			</div>
			<p className="og-muted og-library__count" role="status">{ sprintf( _n( '%d service', '%d services', list.length, 'opengdpr' ), list.length ) }</p>
			{ list.length ? (
				<ul className="og-library">
					{ list.map( ( s ) => (
						<li key={ s.slug }>
							<div>
								<h3>{ s.name }</h3>
								<p>{ s.purpose }</p>
								<small>{ labelOf( data, s.category ) }{ s.provider && s.provider !== s.name && <span>{ s.provider }</span> }</small>
							</div>
							{ s.active ? <Badge tone="ok">{ __( 'In use', 'opengdpr' ) }</Badge> : <Button small icon="plus" busy={ busy === s.slug } onClick={ () => update( s, { active: true }, sprintf( __( '%s added', 'opengdpr' ), s.name ) ) } aria-label={ sprintf( __( 'Add %s', 'opengdpr' ), s.name ) }>{ __( 'Add', 'opengdpr' ) }</Button> }
						</li>
					) ) }
				</ul>
			) : (
				<Empty icon="search" title={ __( 'We do not know this service yet', 'opengdpr' ) } action={ <Button kind="primary" icon="plus" onClick={ () => onNew( search ) }>{ search ? sprintf( __( 'Create “%s”', 'opengdpr' ), search ) : __( 'Create your own', 'opengdpr' ) }</Button> }>
					{ __( 'Create it yourself: a name and the address it loads from are enough.', 'opengdpr' ) }
				</Empty>
			) }
		</Fragment>
	);
}

/* Custom service editor */

const UNITS = [ 'minute', 'hour', 'day', 'week', 'month', 'year' ];

// Durations are stored as "session", "persistent" or "6 months".
function Duration( { value, onChange } ) {
	const m = /^(\d+) (\w+?)s?$/.exec( value );
	const unit = m && UNITS.includes( m[ 2 ] ) ? m[ 2 ] : value;
	const join = ( n, u ) => `${ n } ${ u }${ Number( n ) === 1 ? '' : 's' }`;
	const labels = {
		minute: __( 'minutes', 'opengdpr' ),
		hour: __( 'hours', 'opengdpr' ),
		day: __( 'days', 'opengdpr' ),
		week: __( 'weeks', 'opengdpr' ),
		month: __( 'months', 'opengdpr' ),
		year: __( 'years', 'opengdpr' ),
	};
	const known = [ '', 'session', 'persistent', ...UNITS ].includes( unit );
	return (
		<span className="og-duration">
			{ m && <input className="og-input" type="number" min="1" value={ m[ 1 ] } aria-label={ __( 'How long', 'opengdpr' ) } onChange={ ( e ) => onChange( join( Math.max( 1, parseInt( e.target.value, 10 ) || 1 ), unit ) ) } /> }
			<select className="og-input og-select" value={ unit } aria-label={ __( 'Lasts', 'opengdpr' ) } onChange={ ( e ) => onChange( UNITS.includes( e.target.value ) ? join( m ? m[ 1 ] : 1, e.target.value ) : e.target.value ) }>
				<option value="">{ __( 'Not known', 'opengdpr' ) }</option>
				<option value="session">{ __( 'until the browser closes', 'opengdpr' ) }</option>
				{ UNITS.map( ( u ) => <option key={ u } value={ u }>{ labels[ u ] }</option> ) }
				<option value="persistent">{ __( 'until deleted', 'opengdpr' ) }</option>
				{ ! known && <option value={ value }>{ value }</option> }
			</select>
		</span>
	);
}

const lines = ( v ) => v.split( '\n' ).map( ( l ) => l.trim() ).filter( Boolean );

function Editor( { service, data, onClose, onSaved } ) {
	const isNew = ! service.slug;
	const [ v, setV ] = useState( () => ( {
		name: '', provider: '', category: 'marketing', purposes: {}, privacy_url: '', country: '', transfer: '', dpf: null, embed: false, cookies: [], ...service,
		domains: ( service.domains || [] ).join( '\n' ), inline: ( service.inline || [] ).join( '\n' ),
	} ) );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ removing, setRemoving ] = useState( false );
	const [ locale, setLocale ] = useState( admin.locales[ 0 ] );
	const set = ( path ) => ( value ) => setV( ( o ) => setIn( o, path, value ) );
	const countries = [ { value: '', label: __( 'Not known', 'opengdpr' ) }, ...[ ...new Set( [ ...COUNTRIES, 'US', 'GB', 'CH', 'CA', 'JP', 'IN', 'AU', 'IL', 'CN', v.country, v.transfer ] ) ].filter( Boolean ).map( ( c ) => ( { value: c, label: countryName( c ) } ) ).sort( ( a, b ) => a.label.localeCompare( b.label ) ) ];

	const save = async () => {
		if ( ! v.name.trim() ) {
			setError( __( 'Give the service a name.', 'opengdpr' ) );
			return;
		}
		let slug = service.slug;
		if ( isNew ) {
			slug = slugOf( v.name );
			for ( let i = 2; data.library.some( ( s ) => s.slug === slug ); i++ ) {
				slug = slugOf( v.name ) + '-' + i;
			}
		}
		setBusy( true );
		try {
			const next = await put( '/custom-services/' + slug, {
				name: v.name, provider: v.provider, category: v.category, purposes: v.purposes, privacy_url: v.privacy_url, country: v.country, transfer: v.transfer, embed: v.embed, active: true,
				...( v.transfer === 'US' && v.dpf !== null ? { dpf: v.dpf } : {} ),
				domains: lines( v.domains ), inline: lines( v.inline ),
				cookies: v.cookies.filter( ( c ) => c.name.trim() ).map( ( { name, duration, type, purposes } ) => ( { name, duration, type, purposes } ) ),
			} );
			const saved = next.active.find( ( s ) => s.slug === slug );
			if ( saved && saved.domains.length < lines( v.domains ).length ) {
				toast( __( 'Saved, but some addresses were not valid and were left out.', 'opengdpr' ), 'error' );
			} else {
				toast( sprintf( __( '%s saved', 'opengdpr' ), v.name ) );
			}
			onSaved( next );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
			setBusy( false );
		}
	};
	const remove = async () => {
		setBusy( true );
		try {
			onSaved( await del( '/custom-services/' + service.slug ) );
			toast( sprintf( __( '%s deleted', 'opengdpr' ), v.name ) );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
			setBusy( false );
			setRemoving( false );
		}
	};
	return (
		<Modal
			title={ isNew ? __( 'New service', 'opengdpr' ) : sprintf( __( 'Edit %s', 'opengdpr' ), service.name ) }
			onClose={ onClose }
			footer={
				<Fragment>
					{ ! isNew && <Button kind="ghost" icon="trash" className="og-left" onClick={ () => setRemoving( true ) }>{ __( 'Delete', 'opengdpr' ) }</Button> }
					<Button onClick={ onClose }>{ __( 'Cancel', 'opengdpr' ) }</Button>
					<Button kind="primary" busy={ busy } onClick={ save }>{ __( 'Save service', 'opengdpr' ) }</Button>
				</Fragment>
			}
		>
			<div className="og-stack">
				<div className="og-grid">
					<Text label={ __( 'Name', 'opengdpr' ) } value={ v.name } error={ error } onChange={ ( n ) => { setError( '' ); set( 'name' )( n ); } } />
					<Text label={ __( 'Company', 'opengdpr' ) } optional value={ v.provider } onChange={ set( 'provider' ) } />
				</div>
				<Choice label={ __( 'What is it for?', 'opengdpr' ) } value={ v.category } onChange={ set( 'category' ) } options={ categoryOptions( data ) } help={ GATE[ v.category ][ 2 ] } />
				{ v.category === 'necessary' && <Notice tone="warn">{ __( 'It will start before the visitor chooses. Use this only if a function the visitor asked for stops working without it.', 'opengdpr' ) }</Notice> }
				<LocaleSwitch locales={ admin.locales } value={ locale } onChange={ setLocale } />
				<Area label={ __( 'What visitors read about it', 'opengdpr' ) } rows={ 2 } value={ v.purposes[ locale ] || '' } onChange={ set( [ 'purposes', locale ] ) } placeholder={ __( 'Shows the opening hours of our shops on a map.', 'opengdpr' ) } />
				<Area label={ __( 'Addresses it loads from', 'opengdpr' ) } rows={ 2 } value={ v.domains } onChange={ set( 'domains' ) } placeholder="widget.example.com" help={ __( 'One per line. This is how we recognise and stop it. Subdomains are included.', 'opengdpr' ) } className="og-input og-code" />
				<Check label={ __( 'It shows content in the page, such as a video or a map. Put a notice in its place until the visitor agrees.', 'opengdpr' ) } checked={ v.embed } onChange={ set( 'embed' ) } />
				<fieldset className="og-ck">
					<legend>{ __( 'Its cookies', 'opengdpr' ) }</legend>
					{ v.cookies.length > 0 && <LocaleSwitch locales={ admin.locales } value={ locale } onChange={ setLocale } /> }
					{ v.cookies.map( ( c, i ) => (
						<div key={ i } className="og-ck__row">
							<input className="og-input" value={ c.name } placeholder={ __( 'Name', 'opengdpr' ) } aria-label={ sprintf( __( 'Name of cookie %d', 'opengdpr' ), i + 1 ) } onChange={ ( e ) => set( [ 'cookies', i, 'name' ] )( e.target.value ) } />
							<select className="og-input og-select" value={ c.type } aria-label={ __( 'Where it is stored', 'opengdpr' ) } onChange={ ( e ) => set( [ 'cookies', i, 'type' ] )( e.target.value ) }>
								{ Object.entries( STORES ).map( ( [ k, l ] ) => <option key={ k } value={ k }>{ l }</option> ) }
							</select>
							<Duration value={ c.duration || '' } onChange={ set( [ 'cookies', i, 'duration' ] ) } />
							<Button kind="ghost" icon="trash" onClick={ () => set( 'cookies' )( v.cookies.filter( ( _, j ) => j !== i ) ) } aria-label={ sprintf( __( 'Remove cookie %d', 'opengdpr' ), i + 1 ) } />
							<input className="og-input og-ck__what" value={ c.purposes[ locale ] || '' } placeholder={ __( 'What it does, if different from the service', 'opengdpr' ) } aria-label={ sprintf( __( 'What cookie %d does', 'opengdpr' ), i + 1 ) } onChange={ ( e ) => set( [ 'cookies', i, 'purposes', locale ] )( e.target.value ) } />
						</div>
					) ) }
					<Button small icon="plus" onClick={ () => set( 'cookies' )( [ ...v.cookies, { name: '', type: 'http', duration: '', purposes: {} } ] ) }>{ __( 'Add a cookie', 'opengdpr' ) }</Button>
				</fieldset>
				<details className="og-extra" open={ !! ( v.country || v.transfer || v.privacy_url || v.inline ) }>
					<summary>{ __( 'More details for your cookie policy', 'opengdpr' ) }</summary>
					<div className="og-stack">
						<div className="og-grid">
							<Select label={ __( 'Company based in', 'opengdpr' ) } value={ v.country } onChange={ set( 'country' ) } options={ countries } />
							<Select label={ __( 'Data may also go to', 'opengdpr' ) } value={ v.transfer } onChange={ set( 'transfer' ) } options={ countries } />
						</div>
						{ v.transfer === 'US' && <Check label={ __( 'The company is on the list of the data agreement between the EU and the US', 'opengdpr' ) } checked={ v.dpf } onChange={ set( 'dpf' ) } /> }
						<Text label={ __( 'Address of their privacy policy', 'opengdpr' ) } type="url" value={ v.privacy_url } onChange={ set( 'privacy_url' ) } placeholder="https://" />
						<Area label={ __( 'Words that appear in its code', 'opengdpr' ) } optional rows={ 2 } value={ v.inline } onChange={ set( 'inline' ) } help={ __( 'One per line, at least four characters. Needed only when the code is written directly in the page.', 'opengdpr' ) } className="og-input og-code" />
					</div>
				</details>
			</div>
			{ removing && (
				<Confirm title={ sprintf( __( 'Delete %s?', 'opengdpr' ), service.name ) } action={ __( 'Delete', 'opengdpr' ) } busy={ busy } onClose={ () => setRemoving( false ) } onConfirm={ remove }>
					<p>{ __( 'It disappears from your cookie list and we stop blocking it.', 'opengdpr' ) }</p>
				</Confirm>
			) }
		</Modal>
	);
}

/* Own scripts */

const TYPES = {
	inline: [ __( 'Code', 'opengdpr' ), __( 'Paste the code as the provider gave it to you, with or without its tags.', 'opengdpr' ) ],
	src: [ __( 'Address of a script', 'opengdpr' ), __( 'We add the script to every page.', 'opengdpr' ) ],
	iframe: [ __( 'Embedded page', 'opengdpr' ), __( 'We show this page inside yours.', 'opengdpr' ) ],
};
const POSITIONS = {
	head: __( 'In the head of the page', 'opengdpr' ),
	'body-top': __( 'At the top of the page', 'opengdpr' ),
	'body-bottom': __( 'At the bottom of the page', 'opengdpr' ),
};

function ScriptEditor( { script, data, onClose, onSave } ) {
	const [ v, setV ] = useState( script );
	const [ busy, setBusy ] = useState( false );
	const [ errors, setErrors ] = useState( {} );
	const set = ( key ) => ( value ) => {
		setErrors( {} );
		setV( ( o ) => ( { ...o, [ key ]: value } ) );
	};
	const save = async () => {
		const bad = {};
		if ( ! v.name.trim() ) {
			bad.name = __( 'Give it a name, so that you recognise it later.', 'opengdpr' );
		}
		if ( ! v.content.trim() ) {
			bad.content = __( 'Paste the code or the address first.', 'opengdpr' );
		} else if ( v.type !== 'inline' && ! /^https?:\/\/[^\s]+$/i.test( v.content.trim() ) ) {
			bad.content = __( 'Write the full address, starting with https://', 'opengdpr' );
		}
		setErrors( bad );
		if ( Object.keys( bad ).length ) {
			return;
		}
		setBusy( true );
		if ( ! await onSave( v ) ) {
			setBusy( false );
		}
	};
	return (
		<Modal
			title={ script.id ? sprintf( __( 'Edit %s', 'opengdpr' ), script.name || __( 'script', 'opengdpr' ) ) : __( 'New script', 'opengdpr' ) }
			onClose={ onClose }
			footer={
				<Fragment>
					<Button onClick={ onClose }>{ __( 'Cancel', 'opengdpr' ) }</Button>
					<Button kind="primary" busy={ busy } onClick={ save }>{ __( 'Save script', 'opengdpr' ) }</Button>
				</Fragment>
			}
		>
			<div className="og-stack">
				<Text label={ __( 'Name', 'opengdpr' ) } value={ v.name } error={ errors.name } onChange={ set( 'name' ) } />
				<Choice label={ __( 'What do you have?', 'opengdpr' ) } value={ v.type } onChange={ set( 'type' ) } options={ Object.entries( TYPES ).map( ( [ value, t ] ) => ( { value, label: t[ 0 ] } ) ) } help={ TYPES[ v.type ][ 1 ] } />
				{ v.type === 'inline'
					? <Area label={ __( 'Code', 'opengdpr' ) } rows={ 9 } value={ v.content } error={ errors.content } onChange={ set( 'content' ) } spellCheck="false" className="og-input og-code" />
					: <Text label={ __( 'Address', 'opengdpr' ) } type="url" value={ v.content } error={ errors.content } onChange={ set( 'content' ) } placeholder="https://" /> }
				<Choice label={ __( 'What is it for?', 'opengdpr' ) } value={ v.category } onChange={ set( 'category' ) } options={ categoryOptions( data ) } help={ GATE[ v.category ][ 2 ] } />
				{ v.category === 'necessary' && <Notice tone="warn">{ __( 'It will start before the visitor chooses. Use this only if a function the visitor asked for stops working without it.', 'opengdpr' ) }</Notice> }
				<Select label={ __( 'Where it goes', 'opengdpr' ) } value={ v.position } onChange={ set( 'position' ) } options={ Object.entries( POSITIONS ).map( ( [ value, label ] ) => ( { value, label } ) ) } help={ __( 'If the provider does not say, leave the head of the page.', 'opengdpr' ) } />
			</div>
		</Modal>
	);
}

function Scripts( { data } ) {
	const state = useLoad( '/scripts' );
	const [ edit, setEdit ] = useState( null );
	const [ remove, setRemove ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const store = async ( items, message ) => {
		setBusy( true );
		try {
			state.setData( await put( '/scripts', { items } ) );
			toast( message );
			setEdit( null );
			setRemove( null );
			return true;
		} catch ( e ) {
			toast( errorText( e ), 'error' );
			return false;
		} finally {
			setBusy( false );
		}
	};
	const add = () => setEdit( { name: '', category: 'analytics', type: 'inline', content: '', position: 'head', active: 1 } );
	return (
		<Loaded state={ state }>
			{ ( { items, editable } ) => (
				<Section
					title={ __( 'Your own scripts', 'opengdpr' ) }
					intro={ __( 'Code that a provider asked you to paste into the site. We add it to every page and start it only when the visitor has agreed.', 'opengdpr' ) }
					actions={ editable && items.length > 0 && <Button kind="primary" icon="plus" onClick={ add }>{ __( 'Add a script', 'opengdpr' ) }</Button> }
				>
					{ ! editable && <Notice tone="warn">{ __( 'Your account may see these scripts but not change them. Ask the administrator of the network.', 'opengdpr' ) }</Notice> }
					{ items.length ? (
						<ul className="og-scripts">
							{ items.map( ( s, i ) => (
								<li key={ s.id }>
									<Switch label={ s.name || TYPES[ s.type ][ 0 ] } help={ `${ labelOf( data, s.category ) }. ${ POSITIONS[ s.position ] }.` } checked={ s.active } disabled={ busy || ! editable } onChange={ ( active ) => store( setIn( items, [ i, 'active' ], active ), active ? __( 'Script switched on', 'opengdpr' ) : __( 'Script switched off', 'opengdpr' ) ) } />
									<code>{ s.content }</code>
									{ editable && (
										<div className="og-row">
											<Button small icon="edit" onClick={ () => setEdit( s ) } aria-label={ sprintf( __( 'Edit %s', 'opengdpr' ), s.name ) }>{ __( 'Edit', 'opengdpr' ) }</Button>
											<Button small kind="ghost" icon="trash" onClick={ () => setRemove( s ) } aria-label={ sprintf( __( 'Delete %s', 'opengdpr' ), s.name ) } />
										</div>
									) }
								</li>
							) ) }
						</ul>
					) : (
						<Empty icon="code" title={ __( 'No scripts yet', 'opengdpr' ) } action={ editable && <Button kind="primary" icon="plus" onClick={ add }>{ __( 'Add a script', 'opengdpr' ) }</Button> }>
							{ __( 'Look first in “Connect services”: for the best known ones your ID is enough. This is for all the others.', 'opengdpr' ) }
						</Empty>
					) }
					{ edit && <ScriptEditor script={ edit } data={ data } onClose={ () => setEdit( null ) } onSave={ ( v ) => store( v.id ? items.map( ( s ) => ( s.id === v.id ? v : s ) ) : [ ...items, v ], __( 'Script saved', 'opengdpr' ) ) } /> }
					{ remove && (
						<Confirm title={ sprintf( __( 'Delete %s?', 'opengdpr' ), remove.name ) } action={ __( 'Delete', 'opengdpr' ) } busy={ busy } onClose={ () => setRemove( null ) } onConfirm={ () => store( items.filter( ( s ) => s.id !== remove.id ), __( 'Script deleted', 'opengdpr' ) ) }>
							<p>{ __( 'The code is removed from every page and cannot be recovered. To stop it for a while, switch it off instead.', 'opengdpr' ) }</p>
						</Confirm>
					) }
				</Section>
			) }
		</Loaded>
	);
}

/* Other sites */

function OtherSites() {
	const state = useLoad( '/cross-domains' );
	const [ name, setName ] = useState( '' );
	const [ error, setError ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const store = async ( domains, message ) => {
		setBusy( true );
		try {
			const next = await put( '/cross-domains', { domains } );
			state.setData( next );
			if ( next.domains.length < domains.length ) {
				setError( __( 'This is not a valid address, or it is already in the list.', 'opengdpr' ) );
			} else {
				setName( '' );
				toast( message );
			}
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		setBusy( false );
	};
	return (
		<Loaded state={ state }>
			{ ( { domains, snippet } ) => (
				<div className="og-topics">
					<section className="og-topic">
						<header>
							<h2>{ __( 'Sites that may use your banner', 'opengdpr' ) }</h2>
							<p>{ __( 'Do you have another site that is not made with WordPress? It can show the same banner, and the choices are kept here.', 'opengdpr' ) }</p>
						</header>
						<div className="og-stack">
							<form
								className="og-addrow og-addrow--top"
								onSubmit={ ( e ) => {
									e.preventDefault();
									if ( name.trim() ) {
										store( [ ...domains, { domain: name.trim(), active: 1 } ], __( 'Site added', 'opengdpr' ) );
									}
								} }
							>
								<Text label={ __( 'Address of the site', 'opengdpr' ) } value={ name } error={ error } onChange={ ( v ) => { setName( v ); setError( '' ); } } placeholder="example.com" help={ __( 'For every subdomain write *.example.com', 'opengdpr' ) } />
								<Button type="submit" kind="primary" busy={ busy } disabled={ ! name.trim() }>{ __( 'Add', 'opengdpr' ) }</Button>
							</form>
							{ domains.length > 0 && (
								<ul className="og-sites">
									{ domains.map( ( d, i ) => (
										<li key={ d.domain }>
											<Switch label={ d.domain } checked={ d.active } disabled={ busy } onChange={ ( active ) => store( setIn( domains, [ i, 'active' ], active ), active ? __( 'Site allowed', 'opengdpr' ) : __( 'Site paused', 'opengdpr' ) ) } />
											<Button kind="ghost" icon="trash" disabled={ busy } onClick={ () => store( domains.filter( ( x ) => x !== d ), __( 'Site removed', 'opengdpr' ) ) } aria-label={ sprintf( __( 'Remove %s', 'opengdpr' ), d.domain ) } />
										</li>
									) ) }
								</ul>
							) }
						</div>
					</section>
					<section className="og-topic">
						<header>
							<h2>{ __( 'Code for the other site', 'opengdpr' ) }</h2>
							<p>{ __( 'Paste it as the first thing after the opening head tag of every page, so that it acts before anything else loads.', 'opengdpr' ) }</p>
						</header>
						<div className="og-stack">
							<CopyCode code={ snippet } label={ __( 'Copy the code for the other site', 'opengdpr' ) } />
							{ ! domains.some( ( d ) => d.active ) && <Notice>{ __( 'The code works only on the sites in the list above. Add one first.', 'opengdpr' ) }</Notice> }
							{ /^http:/.test( admin.siteUrl ) && <Notice tone="warn">{ __( 'Your site does not use https. Sites with https will refuse to load this code.', 'opengdpr' ) }</Notice> }
						</div>
					</section>
				</div>
			) }
		</Loaded>
	);
}

export function Services() {
	const [ tab, setTab ] = useTab( 'in-use' );
	const state = useLoad( '/services' );
	const [ busy, setBusy ] = useState( '' );
	const [ edit, setEdit ] = useState( null );
	const update = async ( s, change, message ) => {
		setBusy( s.slug );
		try {
			state.setData( await post( '/services/' + s.slug, change ) );
			toast( message );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		setBusy( '' );
		if ( change.category ) {
			// The row moved to another list: keep keyboard users on it.
			window.setTimeout( () => {
				const select = document.getElementById( 'og-category-' + s.slug );
				if ( select && document.activeElement === document.body ) {
					select.focus();
				}
			} );
		}
	};
	const refresh = () => get( '/services' ).then( state.setData, ( e ) => toast( errorText( e ), 'error' ) );
	const shared = { data: state.data, update, busy, onEdit: setEdit, go: setTab };
	const tabs = {
		'in-use': InUse,
		scan: Scan,
		library: Library,
		...( admin.advanced ? { scripts: Scripts } : {} ),
		sites: OtherSites,
	};
	const Current = tabs[ tab ] || InUse;
	return (
		<Page title={ __( 'Cookies and services', 'opengdpr' ) } intro={ __( 'Everything your site loads from others, and what waits until the visitor agrees.', 'opengdpr' ) } actions={ <Button kind="primary" icon="plus" href={ pageUrl( 'wpog-connect' ) }>{ __( 'Connect a service', 'opengdpr' ) }</Button> }>
			<Tabs
				label={ __( 'Cookies and services', 'opengdpr' ) }
				value={ tabs[ tab ] ? tab : 'in-use' }
				onChange={ setTab }
				tabs={ [
					{ id: 'in-use', label: __( 'In use', 'opengdpr' ), icon: 'cookie', count: state.data ? state.data.active.length : 0 },
					{ id: 'scan', label: __( 'Scan', 'opengdpr' ), icon: 'scan' },
					{ id: 'library', label: __( 'Library', 'opengdpr' ), icon: 'list' },
					...( admin.advanced ? [ { id: 'scripts', label: __( 'Your scripts', 'opengdpr' ), icon: 'code' } ] : [] ),
					{ id: 'sites', label: __( 'Other sites', 'opengdpr' ), icon: 'globe' },
				] }
			/>
			{ tab === 'scripts' && ! admin.advanced && (
				<Notice action={ <Button small icon="code" href={ pageUrl( 'wpog-settings' ) + '#advanced' }>{ __( 'Open the setting', 'opengdpr' ) }</Button> }>
					{ __( '“Your scripts” appears here after you turn on the advanced settings.', 'opengdpr' ) }
				</Notice>
			) }
			<Loaded state={ state }>
				{ () => <Current { ...shared } reloadServices={ refresh } onNew={ ( name ) => setEdit( { name } ) } /> }
			</Loaded>
			{ edit && state.data && <Editor service={ edit } data={ state.data } onClose={ () => setEdit( null ) } onSaved={ ( next ) => { state.setData( next ); setEdit( null ); } } /> }
		</Page>
	);
}
