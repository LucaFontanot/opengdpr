import { h, Fragment, useState, useEffect, useRef, useMemo, useId, __, _n, sprintf } from '../wp';
import { get, post, put, del } from '../api';
import { useLoad, setIn, errorText } from '../hooks';
import { Page, Section, Mark, Tabs, useTab, Button, Text, Area, Select, Switch, Check, Choice, Modal, Confirm, Badge, Notice, Empty, Loaded, Icon, LocaleSwitch, formatDate, toast } from '../ui';
import { countryName, COUNTRIES } from './settings';
import { CopyCode } from './requests';
import { pageUrl } from './setup';
import { readFrame } from '../frame';

const admin = window.liberondaPrivacyAdmin;

// What happens to the services of a category before the visitor chooses.
const GATE = {
	necessary: [ 'check', __( 'Always on', 'liberonda-privacy' ), __( 'Only what the site cannot work without, such as the cart or the login.', 'liberonda-privacy' ) ],
	functional: [ 'eyeoff', __( 'Waits for permission', 'liberonda-privacy' ), __( 'Extras that visitors would notice, such as videos, maps or chat.', 'liberonda-privacy' ) ],
	analytics: [ 'eyeoff', __( 'Waits for permission', 'liberonda-privacy' ), __( 'Counts visits and shows how the site is used.', 'liberonda-privacy' ) ],
	marketing: [ 'eyeoff', __( 'Waits for permission', 'liberonda-privacy' ), __( 'Shows adverts or follows people across websites.', 'liberonda-privacy' ) ],
};

const labelOf = ( data, id ) => ( data.categories.find( ( c ) => c.id === id ) || { label: id } ).label;
const categoryOptions = ( data ) => data.categories.map( ( c ) => ( { value: c.id, label: c.label } ) );
const slugOf = ( name ) => 'custom-' + ( name.normalize( 'NFD' ).toLowerCase().replace( /[^a-z0-9]+/g, '-' ).replace( /^-+|-+$/g, '' ) || Date.now().toString( 36 ) );
const STORES = {
	http: __( 'Cookie', 'liberonda-privacy' ),
	local: __( 'Stored in the browser', 'liberonda-privacy' ),
	session: __( 'Stored until the tab closes', 'liberonda-privacy' ),
};

/* In use */

function Details( { s, onEdit, onNote } ) {
	const [ note, setNote ] = useState( s.note );
	const explained = s.cookies.some( ( c ) => c.purpose );
	const abroad = s.transfer && s.transfer !== s.country;
	return (
		<div className="lbp-ui-svc__more">
			{ s.cookies.length > 0 ? (
				<table className="lbp-ui-cookies">
					<thead>
						<tr>
							<th>{ __( 'Name', 'liberonda-privacy' ) }</th>
							{ explained && <th>{ __( 'What it does', 'liberonda-privacy' ) }</th> }
							<th>{ __( 'Lasts', 'liberonda-privacy' ) }</th>
						</tr>
					</thead>
					<tbody>
						{ s.cookies.map( ( c ) => (
							<tr key={ c.type + c.name }>
								<td><code>{ c.name }</code>{ c.type !== 'http' && <small>{ STORES[ c.type ] }</small> }</td>
								{ explained && <td>{ c.purpose || s.purpose }</td> }
								<td>{ c.duration_label || __( 'Not known', 'liberonda-privacy' ) }</td>
							</tr>
						) ) }
					</tbody>
				</table>
			) : <p className="lbp-ui-muted">{ __( 'No cookies are listed for this service.', 'liberonda-privacy' ) }</p> }
			{ ! s.verified && ! s.custom && s.cookies.length > 0 && <p className="lbp-ui-muted">{ __( 'This list may be incomplete. A scan shows the cookies your site really sets.', 'liberonda-privacy' ) }</p> }
			<dl className="lbp-ui-svcfacts">
				{ s.country && <div><dt>{ __( 'Company based in', 'liberonda-privacy' ) }</dt><dd>{ countryName( s.country ) }</dd></div> }
				{ abroad && (
					<div>
						<dt>{ __( 'Data may also go to', 'liberonda-privacy' ) }</dt>
						<dd>
							{ countryName( s.transfer ) }
							{ s.transfer === 'US' && s.dpf !== null && <small>{ s.dpf ? __( 'Covered by the agreement between the EU and the US.', 'liberonda-privacy' ) : __( 'The company is not in the agreement between the EU and the US.', 'liberonda-privacy' ) }</small> }
						</dd>
					</div>
				) }
				{ s.domains.length > 0 && <div><dt>{ __( 'Recognised by', 'liberonda-privacy' ) }</dt><dd className="lbp-ui-hosts">{ s.domains.map( ( d ) => <code key={ d }>{ d }</code> ) }</dd></div> }
				{ s.privacy_url && <div><dt>{ __( 'Their privacy policy', 'liberonda-privacy' ) }</dt><dd><a href={ s.privacy_url } target="_blank" rel="noopener noreferrer">{ s.privacy_url.replace( /^https?:\/\//, '' ) }</a></dd></div> }
			</dl>
			<div className="lbp-ui-addrow lbp-ui-addrow--end">
				<Text label={ __( 'Your note', 'liberonda-privacy' ) } optional value={ note } onChange={ setNote } placeholder={ __( 'For example who asked for it, and why', 'liberonda-privacy' ) } />
				{ note !== s.note && <Button onClick={ () => onNote( note ) }>{ __( 'Save note', 'liberonda-privacy' ) }</Button> }
			</div>
			{ s.custom && <div><Button small icon="edit" onClick={ onEdit }>{ __( 'Edit this service', 'liberonda-privacy' ) }</Button></div> }
		</div>
	);
}

function Service( { s, data, update, busy, onEdit } ) {
	const [ open, setOpen ] = useState( false );
	const id = useId();
	const wrong = s.category === 'necessary' && s.default_category !== 'necessary';
	const own = s.slug === 'liberonda-privacy';
	return (
		<li className={ 'lbp-ui-svc' + ( busy ? ' lbp-ui-busy' : '' ) }>
			<div className="lbp-ui-svc__row">
				<button type="button" className="lbp-ui-svc__name" aria-expanded={ open } aria-controls={ id } onClick={ () => setOpen( ! open ) }>
					<Icon name={ open ? 'down' : 'right' } size={ 16 } />
					<span>
						<strong>{ s.name }</strong>
						<span>{ s.purpose }</span>
						<small>{ s.cookies.length ? sprintf( _n( '%d cookie', '%d cookies', s.cookies.length, 'liberonda-privacy' ), s.cookies.length ) : __( 'No cookies', 'liberonda-privacy' ) }</small>
					</span>
				</button>
				{ own ? <span className="lbp-ui-muted lbp-ui-svc__fixed">{ __( 'Remembers the choice, cannot be moved', 'liberonda-privacy' ) }</span> : (
					<Fragment>
						<select id={ 'lbp-ui-category-' + s.slug } className="lbp-ui-input lbp-ui-select" aria-label={ sprintf( __( 'Category of %s', 'liberonda-privacy' ), s.name ) } value={ s.category } disabled={ busy } onChange={ ( e ) => update( s, { category: e.target.value }, sprintf( __( '%1$s moved to %2$s', 'liberonda-privacy' ), s.name, labelOf( data, e.target.value ) ) ) }>
							{ data.categories.map( ( c ) => <option key={ c.id } value={ c.id }>{ c.label }</option> ) }
						</select>
						<Button kind="ghost" icon="close" disabled={ busy } onClick={ () => update( s, { active: false }, sprintf( __( '%s removed from the list', 'liberonda-privacy' ), s.name ) ) } aria-label={ sprintf( __( 'Remove %s: the site does not use it', 'liberonda-privacy' ), s.name ) } title={ __( 'The site does not use it', 'liberonda-privacy' ) } />
					</Fragment>
				) }
			</div>
			{ wrong && (
				<Notice tone="warn" action={ <Button small onClick={ () => update( s, { category: s.default_category }, sprintf( __( '%1$s moved to %2$s', 'liberonda-privacy' ), s.name, labelOf( data, s.default_category ) ) ) }>{ sprintf( __( 'Move to %s', 'liberonda-privacy' ), labelOf( data, s.default_category ) ) }</Button> }>
					{ sprintf( __( '%s now starts before the visitor has chosen. The site works without it, so the law normally asks for permission first.', 'liberonda-privacy' ), s.name ) }
				</Notice>
			) }
			<div id={ id } hidden={ ! open }>{ open && <Details s={ s } onEdit={ () => onEdit( s ) } onNote={ ( note ) => update( s, { note }, __( 'Note saved', 'liberonda-privacy' ) ) } /> }</div>
		</li>
	);
}

function InUse( { data, update, busy, onEdit, go } ) {
	const suggested = data.library.filter( ( s ) => s.suggested );
	const others = data.active.filter( ( s ) => s.category !== 'necessary' );
	return (
		<Fragment>
			{ suggested.length > 0 && (
				<div className="lbp-ui-suggest">
					<p><Mark>{ __( 'You have plugins that use these services. Are they in use on the site?', 'liberonda-privacy' ) }</Mark></p>
					<ul>
						{ suggested.map( ( s ) => (
							<li key={ s.slug }>
								<span><strong>{ s.name }</strong> { labelOf( data, s.category ) }</span>
								<Button small icon="plus" disabled={ busy === s.slug } onClick={ () => update( s, { active: true }, sprintf( __( '%s added', 'liberonda-privacy' ), s.name ) ) } aria-label={ sprintf( __( 'Add %s', 'liberonda-privacy' ), s.name ) }>{ __( 'Add', 'liberonda-privacy' ) }</Button>
							</li>
						) ) }
					</ul>
				</div>
			) }
			{ others.length === 0 && (
				<Notice action={ <Button small icon="scan" onClick={ () => go( 'scan' ) }>{ __( 'Scan the site', 'liberonda-privacy' ) }</Button> }>
					{ __( 'Only necessary services are listed. If you use statistics, videos, maps or adverts, a scan finds them.', 'liberonda-privacy' ) }
				</Notice>
			) }
			<div className="lbp-ui-shelves">
				{ data.categories.map( ( c ) => {
					const list = data.active.filter( ( s ) => s.category === c.id );
					const [ icon, state, what ] = GATE[ c.id ];
					return (
						<section key={ c.id } className={ `lbp-ui-shelf lbp-ui-shelf--${ c.id === 'necessary' ? 'open' : 'wait' }` } aria-labelledby={ 'lbp-ui-shelf-' + c.id }>
							<header>
								<h2 id={ 'lbp-ui-shelf-' + c.id }>{ c.label }</h2>
								<p className="lbp-ui-shelf__gate"><Icon name={ icon } size={ 16 } />{ state }</p>
								<p>{ what }</p>
							</header>
							{ list.length ? (
								<ul>{ list.map( ( s ) => <Service key={ s.slug } { ...{ s, data, update, onEdit } } busy={ busy === s.slug } /> ) }</ul>
							) : <p className="lbp-ui-shelf__none">{ __( 'Nothing here. Visitors do not see this category.', 'liberonda-privacy' ) }</p> }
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
		return path === new URL( admin.siteUrl ).pathname.replace( /\/?$/, '/' ) ? __( 'the home page', 'liberonda-privacy' ) : path;
	} catch ( e ) {
		return url;
	}
};

const KINDS = {
	cookie: __( 'Cookie', 'liberonda-privacy' ),
	localStorage: __( 'Stored in the browser', 'liberonda-privacy' ),
	sessionStorage: __( 'Stored until the tab closes', 'liberonda-privacy' ),
	script: __( 'Loads code from this address', 'liberonda-privacy' ),
	iframe: __( 'Shows content from this address', 'liberonda-privacy' ),
	img: __( 'Loads images from this address', 'liberonda-privacy' ),
	link: __( 'Loads styles or fonts from this address', 'liberonda-privacy' ),
	request: __( 'Exchanges data with this address', 'liberonda-privacy' ),
	indexedDB: __( 'Database in the browser', 'liberonda-privacy' ),
	cacheStorage: __( 'Files stored in the browser', 'liberonda-privacy' ),
};

const SIZES = [
	{ value: 'quick', label: __( 'The main pages', 'liberonda-privacy' ) },
	{ value: 'normal', label: __( 'Also one page of every kind', 'liberonda-privacy' ) },
	{ value: 'all', label: __( 'Every page', 'liberonda-privacy' ) },
];

const lasting = ( seconds ) => {
	const years = seconds / 31536000;
	if ( years > 0.98 && Math.abs( years - Math.round( years ) ) < 0.03 ) {
		return sprintf( _n( '%d year', '%d years', Math.round( years ), 'liberonda-privacy' ), Math.round( years ) );
	}
	const [ days, hours, minutes ] = [ 86400, 3600, 60 ].map( ( length ) => Math.round( seconds / length ) );
	if ( seconds > 84000 ) {
		return sprintf( _n( '%d day', '%d days', days, 'liberonda-privacy' ), days );
	}
	if ( seconds > 3500 ) {
		return sprintf( _n( '%d hour', '%d hours', hours, 'liberonda-privacy' ), hours );
	}
	return sprintf( _n( '%d minute', '%d minutes', Math.max( 1, minutes ), 'liberonda-privacy' ), Math.max( 1, minutes ) );
};

// What the scan saw besides the name: lifetime, writer, audience.
const About = ( { detail } ) => {
	const facts = [
		detail.seconds > 0 && sprintf( __( 'lasts %s', 'liberonda-privacy' ), lasting( detail.seconds ) ),
		detail.seconds === 0 && __( 'lasts until the browser closes', 'liberonda-privacy' ),
		detail.by === 'server' && __( 'set by your server', 'liberonda-privacy' ),
		detail.by === 'page' && __( 'written by code in the page', 'liberonda-privacy' ),
		detail.by && ! [ 'server', 'page' ].includes( detail.by ) && sprintf( __( 'written by %s', 'liberonda-privacy' ), detail.by.replace( /^https?:\/\//, '' ) ),
		detail.who === 'member' && __( 'only seen while logged in', 'liberonda-privacy' ),
	].filter( Boolean );
	return facts.length > 0 && <p className="lbp-ui-about">{ facts.join( ' · ' ) }</p>;
};

// Where an item belongs: a known service, or a new one in a category.
const Assign = ( { data, value, onChange, label, placeholder, disabled } ) => (
	<select className="lbp-ui-input lbp-ui-select" aria-label={ label } value={ value } disabled={ disabled } onChange={ ( e ) => onChange( e.target.value ) }>
		<option value="">{ placeholder }</option>
		<optgroup label={ __( 'I know the purpose', 'liberonda-privacy' ) }>
			{ data.categories.map( ( c ) => <option key={ c.id } value={ 'c:' + c.id }>{ c.label }</option> ) }
		</optgroup>
		<optgroup label={ __( 'It belongs to a service in use', 'liberonda-privacy' ) }>
			{ data.active.map( ( s ) => <option key={ s.slug } value={ 's:' + s.slug }>{ s.name }</option> ) }
		</optgroup>
		<optgroup label={ __( 'It belongs to another service', 'liberonda-privacy' ) }>
			{ data.library.filter( ( s ) => ! s.active ).map( ( s ) => <option key={ s.slug } value={ 's:' + s.slug }>{ s.name }</option> ) }
		</optgroup>
	</select>
);

const Where = ( { pages } ) => {
	const more = pages.length - 1;
	return <span title={ pages.map( pathOf ).join( '\n' ) }>{ pages[ 0 ] && sprintf( __( 'on %s', 'liberonda-privacy' ), pathOf( pages[ 0 ] ) ) }{ more > 0 && ' ' + sprintf( _n( 'and %d more page', 'and %d more pages', more, 'liberonda-privacy' ), more ) }</span>;
};

function Unknown( { list, data, decide, working } ) {
	const [ picked, setPicked ] = useState( [] );
	const on = picked.filter( ( id ) => list.some( ( f ) => f.id === id ) );
	const hinted = list.filter( ( f ) => f.category );
	const all = on.length === list.length;
	return (
		<Section
			title={ sprintf( _n( '%d thing we do not know', '%d things we do not know', list.length, 'liberonda-privacy' ), list.length ) }
			intro={ __( 'Say what each one is for. Until then, addresses of other companies stay as they are and nothing about them appears in your cookie list.', 'liberonda-privacy' ) }
			actions={ hinted.length > 1 && <Button icon="check" busy={ working } onClick={ () => decide( hinted.map( ( f ) => [ f.id, 'c:' + f.category ] ) ) }>{ sprintf( __( 'Accept our %d suggestions', 'liberonda-privacy' ), hinted.length ) }</Button> }
		>
			<div className="lbp-ui-bulk">
				<Check label={ on.length ? sprintf( __( '%d selected', 'liberonda-privacy' ), on.length ) : __( 'Select all', 'liberonda-privacy' ) } checked={ all } onChange={ () => setPicked( all ? [] : list.map( ( f ) => f.id ) ) } />
				{ on.length > 0 && (
					<Fragment>
						<Assign data={ data } value="" disabled={ working } label={ __( 'What the selected items are for', 'liberonda-privacy' ) } placeholder={ __( 'They are all…', 'liberonda-privacy' ) } onChange={ ( v ) => v && decide( on.map( ( id ) => [ id, v ] ) ) } />
						<Button kind="ghost" icon="eyeoff" busy={ working } onClick={ () => decide( on.map( ( id ) => [ id, '' ] ) ) }>{ __( 'Ignore them', 'liberonda-privacy' ) }</Button>
					</Fragment>
				) }
			</div>
			<ul className="lbp-ui-unknown">
				{ list.map( ( f ) => (
					<li key={ f.id }>
						<input type="checkbox" checked={ on.includes( f.id ) } onChange={ ( e ) => setPicked( e.target.checked ? [ ...on, f.id ] : on.filter( ( i ) => i !== f.id ) ) } aria-label={ sprintf( __( 'Select %s', 'liberonda-privacy' ), f.value ) } />
						<div>
							<code>{ f.value }</code>
							<p>{ KINDS[ f.type ] } <Where pages={ f.pages } /></p>
							<About detail={ f.detail } />
							{ ( f.category || f.hint ) && <p>{ f.category && <Mark>{ sprintf( __( 'Probably %s', 'liberonda-privacy' ), labelOf( data, f.category ) ) }</Mark> }{ f.hint && ' ' + f.hint }</p> }
						</div>
						<div className="lbp-ui-unknown__do">
							{ f.category && <Button small icon="check" disabled={ working } onClick={ () => decide( [ [ f.id, 'c:' + f.category ] ] ) } aria-label={ sprintf( __( 'Yes, %1$s is %2$s', 'liberonda-privacy' ), f.value, labelOf( data, f.category ) ) }>{ __( 'Yes', 'liberonda-privacy' ) }</Button> }
							<Assign data={ data } value="" disabled={ working } label={ sprintf( __( 'What %s is for', 'liberonda-privacy' ), f.value ) } placeholder={ __( 'What is it for?', 'liberonda-privacy' ) } onChange={ ( v ) => v && decide( [ [ f.id, v ] ] ) } />
							<Button small kind="ghost" disabled={ working } onClick={ () => decide( [ [ f.id, '' ] ] ) } aria-label={ sprintf( __( 'Ignore %s', 'liberonda-privacy' ), f.value ) }>{ __( 'Ignore', 'liberonda-privacy' ) }</Button>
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
			title={ sprintf( _n( '%d service recognised', '%d services recognised', groups.length, 'liberonda-privacy' ), groups.length ) }
			intro={ __( 'They are already in your list, and the ones that need permission now wait for it.', 'liberonda-privacy' ) }
			actions={ <Button onClick={ () => go( 'in-use' ) }>{ __( 'See the list', 'liberonda-privacy' ) }</Button> }
		>
			<ul className="lbp-ui-found">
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
		<Section title={ __( 'No longer seen', 'liberonda-privacy' ) } intro={ __( 'The last two complete scans did not meet these. If you stopped using them, remove them, so that your cookie list stays true.', 'liberonda-privacy' ) }>
			<ul className="lbp-ui-gone">
				{ groups.map( ( g ) => (
					<li key={ g.key }>
						<div>
							<strong>{ g.name }</strong>
							<p>{ sprintf( __( 'Last seen on %s', 'liberonda-privacy' ), formatDate( seen( g.items ) ) ) }{ g.items.some( ( f ) => f.value !== g.name ) && ': ' + g.items.map( ( f ) => f.value ).join( ', ' ) }</p>
						</div>
						<Button small icon="check" disabled={ working } onClick={ () => answer( g.items, 'keep', __( 'Kept in your list', 'liberonda-privacy' ) ) } aria-label={ sprintf( __( 'Keep %s', 'liberonda-privacy' ), g.name ) }>{ __( 'Still in use', 'liberonda-privacy' ) }</Button>
						<Button small kind="ghost" icon="trash" disabled={ working } onClick={ () => answer( g.items, 'remove', __( 'Removed', 'liberonda-privacy' ) ) } aria-label={ sprintf( __( 'Remove %s', 'liberonda-privacy' ), g.name ) }>{ __( 'Remove', 'liberonda-privacy' ) }</Button>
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
		? __( 'Your server cannot open its own pages, so we only saw them in your browser. What the scan found is right, but it cannot tell when something is no longer used.', 'liberonda-privacy' )
		: scan.cut
			? __( 'Your site has more kinds of pages than this scan reads. Choose a larger scan to see them all.', 'liberonda-privacy' )
			: __( 'Some pages could not be read, so the scan cannot tell when something is no longer used.', 'liberonda-privacy' );
	return (
		<Notice>
			{ text }
			{ ! scan.blind && scan.unread.length > 0 && <details><summary>{ sprintf( _n( '%d page', '%d pages', scan.unread.length, 'liberonda-privacy' ), scan.unread.length ) }</summary>{ scan.unread.slice( 0, 30 ).map( ( u ) => <div key={ u }><a href={ u } target="_blank" rel="noreferrer">{ pathOf( u ) }</a></div> ) }</details> }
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
					readFrame( holder.current, { src: plan.frames[ i ], token: plan.token, title: __( 'Page being scanned', 'liberonda-privacy' ) }, skip ),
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
				toast( unread ? sprintf( _n( 'Scan finished. %d page could not be read.', 'Scan finished. %d pages could not be read.', unread, 'liberonda-privacy' ), unread ) : __( 'Scan finished', 'liberonda-privacy' ) );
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
			toast( sprintf( _n( '%d item sorted', '%d items sorted', decisions.length, 'liberonda-privacy' ), decisions.length ) );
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
			<div ref={ holder } className="lbp-ui-probe" aria-hidden="true" />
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
							<section className={ 'lbp-ui-scan' + ( run ? ' is-running' : '' ) } aria-live="polite">
								{ run ? (
									<Fragment>
										<div className="lbp-ui-scan__text">
											<h2>{ total ? sprintf( __( 'Reading page %1$d of %2$d', 'liberonda-privacy' ), at + 1, total ) : __( 'Choosing the pages to read', 'liberonda-privacy' ) }</h2>
											<p>{ total ? pathOf( run.urls[ run.at ] ) : ' ' }</p>
										</div>
										<Button onClick={ stop }>{ __( 'Stop', 'liberonda-privacy' ) }</Button>
										<div className="lbp-ui-scan__pages" role="progressbar" aria-label={ __( 'Pages read', 'liberonda-privacy' ) } aria-valuemin="0" aria-valuemax={ total || 1 } aria-valuenow={ at }>
											{ total > 60 ? <b style={ { width: `${ ( at / total ) * 100 }%` } } /> : Array.from( { length: total }, ( unused, i ) => <i key={ i } className={ i < at ? 'is-read' : i === at ? 'is-now' : '' } /> ) }
										</div>
										<p className="lbp-ui-scan__foot">{ __( 'Keep this page open. You can work in another tab. If you stop, you can go on later.', 'liberonda-privacy' ) }</p>
									</Fragment>
								) : scan.left > 0 ? (
									<Fragment>
										<div className="lbp-ui-scan__text">
											<h2>{ sprintf( _n( 'The scan stopped with %d page left', 'The scan stopped with %d pages left', scan.left, 'liberonda-privacy' ), scan.left ) }</h2>
											<p>{ __( 'What it found so far is below. Go on, and it reads only the pages that are missing.', 'liberonda-privacy' ) }</p>
										</div>
										<div className="lbp-ui-scan__do">
											<Button kind="primary" icon="scan" onClick={ () => start( { resume: true } ) }>{ __( 'Go on', 'liberonda-privacy' ) }</Button>
											<button type="button" className="lbp-ui-scan__link" onClick={ () => start( { size: scan.size } ) }>{ __( 'Start again from the beginning', 'liberonda-privacy' ) }</button>
										</div>
									</Fragment>
								) : (
									<Fragment>
										<div className="lbp-ui-scan__text">
											<h2>{ scan.last_scan ? sprintf( __( 'Last scan on %s', 'liberonda-privacy' ), formatDate( scan.last_scan, true ) ) : __( 'Find out what your site uses', 'liberonda-privacy' ) }</h2>
											<p>{ scan.last_scan ? __( 'Scan again after you add a plugin, a video, a map or a new tool.', 'liberonda-privacy' ) : __( 'We open the most important pages one by one, like a visitor who accepts everything, and list the cookies and outside services we meet. It takes a few minutes and changes nothing for your visitors.', 'liberonda-privacy' ) }</p>
											<p className="lbp-ui-scan__how">{ __( 'We open your main pages in this browser as for a visitor who accepts everything, so the outside services on them run and can set cookies in it. Your server also downloads a public list of cookies from GitHub.', 'liberonda-privacy' ) }</p>
										</div>
										<div className="lbp-ui-scan__do">
											<label>{ __( 'Pages to read', 'liberonda-privacy' ) }
												<select className="lbp-ui-input lbp-ui-select" value={ chosen } onChange={ ( e ) => setSize( e.target.value ) }>
													{ SIZES.map( ( o ) => <option key={ o.value } value={ o.value }>{ o.label } { sprintf( __( '(at most %d)', 'liberonda-privacy' ), scan.sizes[ o.value ] ) }</option> ) }
												</select>
											</label>
											<Button kind="primary" icon="scan" onClick={ () => start( { size: chosen } ) }>{ scan.last_scan ? __( 'Scan again', 'liberonda-privacy' ) : __( 'Start the scan', 'liberonda-privacy' ) }</Button>
										</div>
									</Fragment>
								) }
							</section>
							{ ! run && <Incomplete scan={ scan } /> }
							{ ! run && scan.status === 'done' && scan.last_scan && ! unknown.length && ! gone.length && <Notice tone="ok">{ __( 'Everything we found is sorted. Nothing is left to decide.', 'liberonda-privacy' ) }</Notice> }
							{ ! run && unknown.length > 0 && <Unknown { ...{ list: unknown, data, decide, working } } /> }
							{ ! run && gone.length > 0 && <Gone { ...{ list: gone, data, answer, working } } /> }
							{ ! run && <Found { ...{ findings: scan.findings, data, go } } /> }
							{ ! run && aside.length > 0 && (
								<details className="lbp-ui-ignored">
									<summary>{ sprintf( _n( '%d item seen only in your browser', '%d items seen only in your browser', aside.length, 'liberonda-privacy' ), aside.length ) }</summary>
									<p className="lbp-ui-muted">{ __( 'They were there before the scan and no page was seen writing them. They usually come from the administration or from earlier visits. Add one only if your visitors get it too.', 'liberonda-privacy' ) }</p>
									<ul>
										{ aside.map( ( f ) => (
											<li key={ f.id }>
												<code>{ f.value }</code>
												<Button small icon="plus" disabled={ working } onClick={ () => answer( [ f ], 'declare', __( 'Added', 'liberonda-privacy' ) ) } aria-label={ sprintf( __( 'Visitors get %s too', 'liberonda-privacy' ), f.value ) }>{ __( 'Visitors get it too', 'liberonda-privacy' ) }</Button>
											</li>
										) ) }
									</ul>
								</details>
							) }
							{ ! run && ignored.length > 0 && (
								<details className="lbp-ui-ignored">
									<summary>{ sprintf( _n( '%d ignored item', '%d ignored items', ignored.length, 'liberonda-privacy' ), ignored.length ) }</summary>
									<ul>
										{ ignored.map( ( f ) => (
											<li key={ f.id }>
												<code>{ f.value }</code>
												<Assign data={ data } value="" disabled={ working } label={ sprintf( __( 'What %s is for', 'liberonda-privacy' ), f.value ) } placeholder={ __( 'What is it for?', 'liberonda-privacy' ) } onChange={ ( v ) => v && decide( [ [ f.id, v ] ] ) } />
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
			<div className="lbp-ui-filters">
				<Text label={ __( 'Search', 'liberonda-privacy' ) } type="search" value={ search } onChange={ setSearch } placeholder={ __( 'Name, company or purpose', 'liberonda-privacy' ) } />
				<Choice label={ __( 'Show', 'liberonda-privacy' ) } value={ category } onChange={ setCategory } options={ [ { value: '', label: __( 'All', 'liberonda-privacy' ) }, ...categoryOptions( data ) ] } />
				<Button icon="plus" onClick={ () => onNew( search ) }>{ __( 'Create your own', 'liberonda-privacy' ) }</Button>
			</div>
			<p className="lbp-ui-muted lbp-ui-library__count" role="status">{ sprintf( _n( '%d service', '%d services', list.length, 'liberonda-privacy' ), list.length ) }</p>
			{ list.length ? (
				<ul className="lbp-ui-library">
					{ list.map( ( s ) => (
						<li key={ s.slug }>
							<div>
								<h3>{ s.name }</h3>
								<p>{ s.purpose }</p>
								<small>{ labelOf( data, s.category ) }{ s.provider && s.provider !== s.name && <span>{ s.provider }</span> }</small>
							</div>
							{ s.active ? <Badge tone="ok">{ __( 'In use', 'liberonda-privacy' ) }</Badge> : <Button small icon="plus" busy={ busy === s.slug } onClick={ () => update( s, { active: true }, sprintf( __( '%s added', 'liberonda-privacy' ), s.name ) ) } aria-label={ sprintf( __( 'Add %s', 'liberonda-privacy' ), s.name ) }>{ __( 'Add', 'liberonda-privacy' ) }</Button> }
						</li>
					) ) }
				</ul>
			) : (
				<Empty icon="search" title={ __( 'We do not know this service yet', 'liberonda-privacy' ) } action={ <Button kind="primary" icon="plus" onClick={ () => onNew( search ) }>{ search ? sprintf( __( 'Create “%s”', 'liberonda-privacy' ), search ) : __( 'Create your own', 'liberonda-privacy' ) }</Button> }>
					{ __( 'Create it yourself: a name and the address it loads from are enough.', 'liberonda-privacy' ) }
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
		minute: __( 'minutes', 'liberonda-privacy' ),
		hour: __( 'hours', 'liberonda-privacy' ),
		day: __( 'days', 'liberonda-privacy' ),
		week: __( 'weeks', 'liberonda-privacy' ),
		month: __( 'months', 'liberonda-privacy' ),
		year: __( 'years', 'liberonda-privacy' ),
	};
	const known = [ '', 'session', 'persistent', ...UNITS ].includes( unit );
	return (
		<span className="lbp-ui-duration">
			{ m && <input className="lbp-ui-input" type="number" min="1" value={ m[ 1 ] } aria-label={ __( 'How long', 'liberonda-privacy' ) } onChange={ ( e ) => onChange( join( Math.max( 1, parseInt( e.target.value, 10 ) || 1 ), unit ) ) } /> }
			<select className="lbp-ui-input lbp-ui-select" value={ unit } aria-label={ __( 'Lasts', 'liberonda-privacy' ) } onChange={ ( e ) => onChange( UNITS.includes( e.target.value ) ? join( m ? m[ 1 ] : 1, e.target.value ) : e.target.value ) }>
				<option value="">{ __( 'Not known', 'liberonda-privacy' ) }</option>
				<option value="session">{ __( 'until the browser closes', 'liberonda-privacy' ) }</option>
				{ UNITS.map( ( u ) => <option key={ u } value={ u }>{ labels[ u ] }</option> ) }
				<option value="persistent">{ __( 'until deleted', 'liberonda-privacy' ) }</option>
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
	const countries = [ { value: '', label: __( 'Not known', 'liberonda-privacy' ) }, ...[ ...new Set( [ ...COUNTRIES, 'US', 'GB', 'CH', 'CA', 'JP', 'IN', 'AU', 'IL', 'CN', v.country, v.transfer ] ) ].filter( Boolean ).map( ( c ) => ( { value: c, label: countryName( c ) } ) ).sort( ( a, b ) => a.label.localeCompare( b.label ) ) ];

	const save = async () => {
		if ( ! v.name.trim() ) {
			setError( __( 'Give the service a name.', 'liberonda-privacy' ) );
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
				toast( __( 'Saved, but some addresses were not valid and were left out.', 'liberonda-privacy' ), 'error' );
			} else {
				toast( sprintf( __( '%s saved', 'liberonda-privacy' ), v.name ) );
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
			toast( sprintf( __( '%s deleted', 'liberonda-privacy' ), v.name ) );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
			setBusy( false );
			setRemoving( false );
		}
	};
	return (
		<Modal
			title={ isNew ? __( 'New service', 'liberonda-privacy' ) : sprintf( __( 'Edit %s', 'liberonda-privacy' ), service.name ) }
			onClose={ onClose }
			footer={
				<Fragment>
					{ ! isNew && <Button kind="ghost" icon="trash" className="lbp-ui-left" onClick={ () => setRemoving( true ) }>{ __( 'Delete', 'liberonda-privacy' ) }</Button> }
					<Button onClick={ onClose }>{ __( 'Cancel', 'liberonda-privacy' ) }</Button>
					<Button kind="primary" busy={ busy } onClick={ save }>{ __( 'Save service', 'liberonda-privacy' ) }</Button>
				</Fragment>
			}
		>
			<div className="lbp-ui-stack">
				<div className="lbp-ui-grid">
					<Text label={ __( 'Name', 'liberonda-privacy' ) } value={ v.name } error={ error } onChange={ ( n ) => { setError( '' ); set( 'name' )( n ); } } />
					<Text label={ __( 'Company', 'liberonda-privacy' ) } optional value={ v.provider } onChange={ set( 'provider' ) } />
				</div>
				<Choice label={ __( 'What is it for?', 'liberonda-privacy' ) } value={ v.category } onChange={ set( 'category' ) } options={ categoryOptions( data ) } help={ GATE[ v.category ][ 2 ] } />
				{ v.category === 'necessary' && <Notice tone="warn">{ __( 'It will start before the visitor chooses. Use this only if a function the visitor asked for stops working without it.', 'liberonda-privacy' ) }</Notice> }
				<LocaleSwitch locales={ admin.locales } value={ locale } onChange={ setLocale } />
				<Area label={ __( 'What visitors read about it', 'liberonda-privacy' ) } rows={ 2 } value={ v.purposes[ locale ] || '' } onChange={ set( [ 'purposes', locale ] ) } placeholder={ __( 'Shows the opening hours of our shops on a map.', 'liberonda-privacy' ) } />
				<Area label={ __( 'Addresses it loads from', 'liberonda-privacy' ) } rows={ 2 } value={ v.domains } onChange={ set( 'domains' ) } placeholder="widget.example.com" help={ __( 'One per line. This is how we recognise and stop it. Subdomains are included.', 'liberonda-privacy' ) } className="lbp-ui-input lbp-ui-code" />
				<Check label={ __( 'It shows content in the page, such as a video or a map. Put a notice in its place until the visitor agrees.', 'liberonda-privacy' ) } checked={ v.embed } onChange={ set( 'embed' ) } />
				<fieldset className="lbp-ui-ck">
					<legend>{ __( 'Its cookies', 'liberonda-privacy' ) }</legend>
					{ v.cookies.length > 0 && <LocaleSwitch locales={ admin.locales } value={ locale } onChange={ setLocale } /> }
					{ v.cookies.map( ( c, i ) => (
						<div key={ i } className="lbp-ui-ck__row">
							<input className="lbp-ui-input" value={ c.name } placeholder={ __( 'Name', 'liberonda-privacy' ) } aria-label={ sprintf( __( 'Name of cookie %d', 'liberonda-privacy' ), i + 1 ) } onChange={ ( e ) => set( [ 'cookies', i, 'name' ] )( e.target.value ) } />
							<select className="lbp-ui-input lbp-ui-select" value={ c.type } aria-label={ __( 'Where it is stored', 'liberonda-privacy' ) } onChange={ ( e ) => set( [ 'cookies', i, 'type' ] )( e.target.value ) }>
								{ Object.entries( STORES ).map( ( [ k, l ] ) => <option key={ k } value={ k }>{ l }</option> ) }
							</select>
							<Duration value={ c.duration || '' } onChange={ set( [ 'cookies', i, 'duration' ] ) } />
							<Button kind="ghost" icon="trash" onClick={ () => set( 'cookies' )( v.cookies.filter( ( _, j ) => j !== i ) ) } aria-label={ sprintf( __( 'Remove cookie %d', 'liberonda-privacy' ), i + 1 ) } />
							<input className="lbp-ui-input lbp-ui-ck__what" value={ c.purposes[ locale ] || '' } placeholder={ __( 'What it does, if different from the service', 'liberonda-privacy' ) } aria-label={ sprintf( __( 'What cookie %d does', 'liberonda-privacy' ), i + 1 ) } onChange={ ( e ) => set( [ 'cookies', i, 'purposes', locale ] )( e.target.value ) } />
						</div>
					) ) }
					<Button small icon="plus" onClick={ () => set( 'cookies' )( [ ...v.cookies, { name: '', type: 'http', duration: '', purposes: {} } ] ) }>{ __( 'Add a cookie', 'liberonda-privacy' ) }</Button>
				</fieldset>
				<details className="lbp-ui-extra" open={ !! ( v.country || v.transfer || v.privacy_url || v.inline ) }>
					<summary>{ __( 'More details for your cookie policy', 'liberonda-privacy' ) }</summary>
					<div className="lbp-ui-stack">
						<div className="lbp-ui-grid">
							<Select label={ __( 'Company based in', 'liberonda-privacy' ) } value={ v.country } onChange={ set( 'country' ) } options={ countries } />
							<Select label={ __( 'Data may also go to', 'liberonda-privacy' ) } value={ v.transfer } onChange={ set( 'transfer' ) } options={ countries } />
						</div>
						{ v.transfer === 'US' && <Check label={ __( 'The company is on the list of the data agreement between the EU and the US', 'liberonda-privacy' ) } checked={ v.dpf } onChange={ set( 'dpf' ) } /> }
						<Text label={ __( 'Address of their privacy policy', 'liberonda-privacy' ) } type="url" value={ v.privacy_url } onChange={ set( 'privacy_url' ) } placeholder="https://" />
						<Area label={ __( 'Words that appear in its code', 'liberonda-privacy' ) } optional rows={ 2 } value={ v.inline } onChange={ set( 'inline' ) } help={ __( 'One per line, at least four characters. Needed only when the code is written directly in the page.', 'liberonda-privacy' ) } className="lbp-ui-input lbp-ui-code" />
					</div>
				</details>
			</div>
			{ removing && (
				<Confirm title={ sprintf( __( 'Delete %s?', 'liberonda-privacy' ), service.name ) } action={ __( 'Delete', 'liberonda-privacy' ) } busy={ busy } onClose={ () => setRemoving( false ) } onConfirm={ remove }>
					<p>{ __( 'It disappears from your cookie list and we stop blocking it.', 'liberonda-privacy' ) }</p>
				</Confirm>
			) }
		</Modal>
	);
}

/* Own scripts */

const TYPES = {
	inline: [ __( 'Code', 'liberonda-privacy' ), __( 'Paste the code as the provider gave it to you, with or without its tags.', 'liberonda-privacy' ) ],
	src: [ __( 'Address of a script', 'liberonda-privacy' ), __( 'We add the script to every page.', 'liberonda-privacy' ) ],
	iframe: [ __( 'Embedded page', 'liberonda-privacy' ), __( 'We show this page inside yours.', 'liberonda-privacy' ) ],
};
const POSITIONS = {
	head: __( 'In the head of the page', 'liberonda-privacy' ),
	'body-top': __( 'At the top of the page', 'liberonda-privacy' ),
	'body-bottom': __( 'At the bottom of the page', 'liberonda-privacy' ),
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
			bad.name = __( 'Give it a name, so that you recognise it later.', 'liberonda-privacy' );
		}
		if ( ! v.content.trim() ) {
			bad.content = __( 'Paste the code or the address first.', 'liberonda-privacy' );
		} else if ( v.type !== 'inline' && ! /^https?:\/\/[^\s]+$/i.test( v.content.trim() ) ) {
			bad.content = __( 'Write the full address, starting with https://', 'liberonda-privacy' );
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
			title={ script.id ? sprintf( __( 'Edit %s', 'liberonda-privacy' ), script.name || __( 'script', 'liberonda-privacy' ) ) : __( 'New script', 'liberonda-privacy' ) }
			onClose={ onClose }
			footer={
				<Fragment>
					<Button onClick={ onClose }>{ __( 'Cancel', 'liberonda-privacy' ) }</Button>
					<Button kind="primary" busy={ busy } onClick={ save }>{ __( 'Save script', 'liberonda-privacy' ) }</Button>
				</Fragment>
			}
		>
			<div className="lbp-ui-stack">
				<Text label={ __( 'Name', 'liberonda-privacy' ) } value={ v.name } error={ errors.name } onChange={ set( 'name' ) } />
				<Choice label={ __( 'What do you have?', 'liberonda-privacy' ) } value={ v.type } onChange={ set( 'type' ) } options={ Object.entries( TYPES ).map( ( [ value, t ] ) => ( { value, label: t[ 0 ] } ) ) } help={ TYPES[ v.type ][ 1 ] } />
				{ v.type === 'inline'
					? <Area label={ __( 'Code', 'liberonda-privacy' ) } rows={ 9 } value={ v.content } error={ errors.content } onChange={ set( 'content' ) } spellCheck="false" className="lbp-ui-input lbp-ui-code" />
					: <Text label={ __( 'Address', 'liberonda-privacy' ) } type="url" value={ v.content } error={ errors.content } onChange={ set( 'content' ) } placeholder="https://" /> }
				<Choice label={ __( 'What is it for?', 'liberonda-privacy' ) } value={ v.category } onChange={ set( 'category' ) } options={ categoryOptions( data ) } help={ GATE[ v.category ][ 2 ] } />
				{ v.category === 'necessary' && <Notice tone="warn">{ __( 'It will start before the visitor chooses. Use this only if a function the visitor asked for stops working without it.', 'liberonda-privacy' ) }</Notice> }
				<Select label={ __( 'Where it goes', 'liberonda-privacy' ) } value={ v.position } onChange={ set( 'position' ) } options={ Object.entries( POSITIONS ).map( ( [ value, label ] ) => ( { value, label } ) ) } help={ __( 'If the provider does not say, leave the head of the page.', 'liberonda-privacy' ) } />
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
					title={ __( 'Your own scripts', 'liberonda-privacy' ) }
					intro={ __( 'Code that a provider asked you to paste into the site. We add it to every page and start it only when the visitor has agreed.', 'liberonda-privacy' ) }
					actions={ editable && items.length > 0 && <Button kind="primary" icon="plus" onClick={ add }>{ __( 'Add a script', 'liberonda-privacy' ) }</Button> }
				>
					{ ! editable && <Notice tone="warn">{ __( 'Your account may see these scripts but not change them. Ask the administrator of the network.', 'liberonda-privacy' ) }</Notice> }
					{ items.length ? (
						<ul className="lbp-ui-scripts">
							{ items.map( ( s, i ) => (
								<li key={ s.id }>
									<Switch label={ s.name || TYPES[ s.type ][ 0 ] } help={ `${ labelOf( data, s.category ) }. ${ POSITIONS[ s.position ] }.` } checked={ s.active } disabled={ busy || ! editable } onChange={ ( active ) => store( setIn( items, [ i, 'active' ], active ), active ? __( 'Script switched on', 'liberonda-privacy' ) : __( 'Script switched off', 'liberonda-privacy' ) ) } />
									<code>{ s.content }</code>
									{ editable && (
										<div className="lbp-ui-row">
											<Button small icon="edit" onClick={ () => setEdit( s ) } aria-label={ sprintf( __( 'Edit %s', 'liberonda-privacy' ), s.name ) }>{ __( 'Edit', 'liberonda-privacy' ) }</Button>
											<Button small kind="ghost" icon="trash" onClick={ () => setRemove( s ) } aria-label={ sprintf( __( 'Delete %s', 'liberonda-privacy' ), s.name ) } />
										</div>
									) }
								</li>
							) ) }
						</ul>
					) : (
						<Empty icon="code" title={ __( 'No scripts yet', 'liberonda-privacy' ) } action={ editable && <Button kind="primary" icon="plus" onClick={ add }>{ __( 'Add a script', 'liberonda-privacy' ) }</Button> }>
							{ __( 'Look first in “Connect services”: for the best known ones your ID is enough. This is for all the others.', 'liberonda-privacy' ) }
						</Empty>
					) }
					{ edit && <ScriptEditor script={ edit } data={ data } onClose={ () => setEdit( null ) } onSave={ ( v ) => store( v.id ? items.map( ( s ) => ( s.id === v.id ? v : s ) ) : [ ...items, v ], __( 'Script saved', 'liberonda-privacy' ) ) } /> }
					{ remove && (
						<Confirm title={ sprintf( __( 'Delete %s?', 'liberonda-privacy' ), remove.name ) } action={ __( 'Delete', 'liberonda-privacy' ) } busy={ busy } onClose={ () => setRemove( null ) } onConfirm={ () => store( items.filter( ( s ) => s.id !== remove.id ), __( 'Script deleted', 'liberonda-privacy' ) ) }>
							<p>{ __( 'The code is removed from every page and cannot be recovered. To stop it for a while, switch it off instead.', 'liberonda-privacy' ) }</p>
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
				setError( __( 'This is not a valid address, or it is already in the list.', 'liberonda-privacy' ) );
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
				<div className="lbp-ui-topics">
					<section className="lbp-ui-topic">
						<header>
							<h2>{ __( 'Sites that may use your banner', 'liberonda-privacy' ) }</h2>
							<p>{ __( 'Do you have another site that is not made with WordPress? It can show the same banner, and the choices are kept here.', 'liberonda-privacy' ) }</p>
						</header>
						<div className="lbp-ui-stack">
							<form
								className="lbp-ui-addrow lbp-ui-addrow--top"
								onSubmit={ ( e ) => {
									e.preventDefault();
									if ( name.trim() ) {
										store( [ ...domains, { domain: name.trim(), active: 1 } ], __( 'Site added', 'liberonda-privacy' ) );
									}
								} }
							>
								<Text label={ __( 'Address of the site', 'liberonda-privacy' ) } value={ name } error={ error } onChange={ ( v ) => { setName( v ); setError( '' ); } } placeholder="example.com" help={ __( 'For every subdomain write *.example.com', 'liberonda-privacy' ) } />
								<Button type="submit" kind="primary" busy={ busy } disabled={ ! name.trim() }>{ __( 'Add', 'liberonda-privacy' ) }</Button>
							</form>
							{ domains.length > 0 && (
								<ul className="lbp-ui-sites">
									{ domains.map( ( d, i ) => (
										<li key={ d.domain }>
											<Switch label={ d.domain } checked={ d.active } disabled={ busy } onChange={ ( active ) => store( setIn( domains, [ i, 'active' ], active ), active ? __( 'Site allowed', 'liberonda-privacy' ) : __( 'Site paused', 'liberonda-privacy' ) ) } />
											<Button kind="ghost" icon="trash" disabled={ busy } onClick={ () => store( domains.filter( ( x ) => x !== d ), __( 'Site removed', 'liberonda-privacy' ) ) } aria-label={ sprintf( __( 'Remove %s', 'liberonda-privacy' ), d.domain ) } />
										</li>
									) ) }
								</ul>
							) }
						</div>
					</section>
					<section className="lbp-ui-topic">
						<header>
							<h2>{ __( 'Code for the other site', 'liberonda-privacy' ) }</h2>
							<p>{ __( 'Paste it as the first thing after the opening head tag of every page, so that it acts before anything else loads.', 'liberonda-privacy' ) }</p>
						</header>
						<div className="lbp-ui-stack">
							<CopyCode code={ snippet } label={ __( 'Copy the code for the other site', 'liberonda-privacy' ) } />
							{ ! domains.some( ( d ) => d.active ) && <Notice>{ __( 'The code works only on the sites in the list above. Add one first.', 'liberonda-privacy' ) }</Notice> }
							{ /^http:/.test( admin.siteUrl ) && <Notice tone="warn">{ __( 'Your site does not use https. Sites with https will refuse to load this code.', 'liberonda-privacy' ) }</Notice> }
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
				const select = document.getElementById( 'lbp-ui-category-' + s.slug );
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
		<Page title={ __( 'Cookies and services', 'liberonda-privacy' ) } intro={ __( 'Everything your site loads from others, and what waits until the visitor agrees.', 'liberonda-privacy' ) } actions={ <Button kind="primary" icon="plus" href={ pageUrl( 'liberonda-privacy-connect' ) }>{ __( 'Connect a service', 'liberonda-privacy' ) }</Button> }>
			<Tabs
				label={ __( 'Cookies and services', 'liberonda-privacy' ) }
				value={ tabs[ tab ] ? tab : 'in-use' }
				onChange={ setTab }
				tabs={ [
					{ id: 'in-use', label: __( 'In use', 'liberonda-privacy' ), icon: 'cookie', count: state.data ? state.data.active.length : 0 },
					{ id: 'scan', label: __( 'Scan', 'liberonda-privacy' ), icon: 'scan' },
					{ id: 'library', label: __( 'Library', 'liberonda-privacy' ), icon: 'list' },
					...( admin.advanced ? [ { id: 'scripts', label: __( 'Your scripts', 'liberonda-privacy' ), icon: 'code' } ] : [] ),
					{ id: 'sites', label: __( 'Other sites', 'liberonda-privacy' ), icon: 'globe' },
				] }
			/>
			{ tab === 'scripts' && ! admin.advanced && (
				<Notice action={ <Button small icon="code" href={ pageUrl( 'liberonda-privacy-settings' ) + '#advanced' }>{ __( 'Open the setting', 'liberonda-privacy' ) }</Button> }>
					{ __( '“Your scripts” appears here after you turn on the advanced settings.', 'liberonda-privacy' ) }
				</Notice>
			) }
			<Loaded state={ state }>
				{ () => <Current { ...shared } reloadServices={ refresh } onNew={ ( name ) => setEdit( { name } ) } /> }
			</Loaded>
			{ edit && state.data && <Editor service={ edit } data={ state.data } onClose={ () => setEdit( null ) } onSaved={ ( next ) => { state.setData( next ); setEdit( null ); } } /> }
		</Page>
	);
}
