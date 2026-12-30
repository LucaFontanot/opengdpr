import { h, Fragment, useState, useEffect, useRef, __, _n, _x, sprintf } from '../wp';
import { Page, Section, Tabs, useTab, Button, Text, Select, Badge, Notice, Empty, Icon, Loaded, Table, Pager, Modal, toast, formatDate, localeName } from '../ui';
import { get, post, downloadUrl } from '../api';
import { useLoad, errorText } from '../hooks';

const admin = window.wpogAdmin;
const adminPage = ( slug, tab ) => `${ admin.adminUrl }?page=${ slug }${ tab ? '#' + tab : '' }`;

/* Shared pieces */

const PERIODS = [
	{ value: '', label: __( 'Any time', 'opengdpr' ) },
	{ value: '7', label: __( 'Last 7 days', 'opengdpr' ) },
	{ value: '30', label: __( 'Last 30 days', 'opengdpr' ) },
	{ value: '365', label: __( 'Last 12 months', 'opengdpr' ) },
	{ value: 'custom', label: __( 'Choose dates', 'opengdpr' ) },
];

const isoDay = ( daysAgo ) => new Date( Date.now() - daysAgo * 86400000 ).toISOString().slice( 0, 10 );

function Period( { q, onChange } ) {
	const [ kind, setKind ] = useState( '' );
	useEffect( () => {
		if ( ! q.from && ! q.to && kind !== 'custom' ) {
			setKind( '' );
		}
	}, [ q.from, q.to ] );
	return (
		<Fragment>
			<Select
				label={ __( 'Period', 'opengdpr' ) }
				value={ kind }
				options={ PERIODS }
				onChange={ ( v ) => {
					setKind( v );
					if ( v !== 'custom' ) {
						onChange( { from: v ? isoDay( Number( v ) ) : '', to: '' } );
					}
				} }
			/>
			{ kind === 'custom' && <Text label={ __( 'From', 'opengdpr' ) } type="date" value={ q.from } max={ q.to || undefined } onChange={ ( from ) => onChange( { from } ) } /> }
			{ kind === 'custom' && <Text label={ __( 'To', 'opengdpr' ) } type="date" value={ q.to } min={ q.from || undefined } onChange={ ( to ) => onChange( { to } ) } /> }
		</Fragment>
	);
}

const Download = ( { path, params, total } ) => (
	<Button icon="download" href={ downloadUrl( path, params ) }>{ sprintf( _n( 'Download %d row', 'Download %d rows', total, 'opengdpr' ), total ) }</Button>
);

// Browser and system, without version numbers nobody reads.
const device = ( ua ) => {
	const find = ( list ) => ( list.find( ( [ , re ] ) => re.test( ua ) ) || [] )[ 0 ];
	const browser = find( [ [ 'Edge', /Edg/ ], [ 'Opera', /OPR/ ], [ 'Samsung Internet', /SamsungBrowser/ ], [ 'Firefox', /Firefox|FxiOS/ ], [ 'Chrome', /Chrom(e|ium)|CriOS/ ], [ 'Safari', /Safari/ ] ] );
	const system = find( [ [ 'iPhone', /iPhone/ ], [ 'iPad', /iPad/ ], [ 'Android', /Android/ ], [ 'Windows', /Windows/ ], [ 'Mac', /Mac OS/ ], [ 'Linux', /Linux/ ] ] );
	return browser && system ? sprintf( /* translators: 1: browser, 2: device or system */ __( '%1$s on %2$s', 'opengdpr' ), browser, system ) : browser || system || '';
};

// Date and time in full, with the time zone: a proof must not be ambiguous.
const fullDate = ( iso ) => new Date( iso ).toLocaleString( document.documentElement.lang || undefined, { day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZoneName: 'short' } );

function printNode( node, title ) {
	const button = document.activeElement;
	const frame = document.createElement( 'iframe' );
	frame.className = 'og-printframe';
	frame.setAttribute( 'aria-hidden', 'true' );
	document.body.append( frame );
	const doc = frame.contentDocument;
	doc.documentElement.lang = document.documentElement.lang;
	doc.title = title;
	const style = doc.createElement( 'style' );
	style.textContent = 'body{font:15px/1.6 Georgia,serif;margin:14mm;color:#000}h2{font-size:24px;margin:0 0 4px}h3{font-size:16px;margin:24px 0 6px}p{margin:0 0 12px}blockquote{margin:14px 0;padding:10px 18px;border-left:3px solid #000;font-size:18px}dl{margin:18px 0;border-top:1px solid #999}dl div{display:grid;grid-template-columns:52mm 1fr;gap:6mm;padding:6px 0;border-bottom:1px solid #ccc}dt{color:#444}dd{margin:0;overflow-wrap:anywhere}ul{padding-left:18px}svg,button{display:none}.og-proof__lead{font-size:18px}';
	doc.head.append( style );
	doc.body.append( doc.importNode( node, true ) );
	frame.contentWindow.addEventListener( 'afterprint', () => {
		frame.remove();
		button.focus();
	} );
	frame.contentWindow.focus();
	frame.contentWindow.print();
}

function ProofWindow( { title, onClose, children } ) {
	const node = useRef();
	return (
		<Modal
			title={ title }
			onClose={ onClose }
			footer={ <Fragment><Button onClick={ onClose }>{ __( 'Close', 'opengdpr' ) }</Button><Button kind="primary" icon="doc" onClick={ () => printNode( node.current, title ) }>{ __( 'Print or save as PDF', 'opengdpr' ) }</Button></Fragment> }
		>
			<article className="og-proof" ref={ node }>
				{ children }
				<p className="og-proof__foot">{ sprintf( /* translators: 1: site name, 2: address, 3: date */ __( 'Register of consents of %1$s (%2$s). Copy made on %3$s.', 'opengdpr' ), admin.siteName, admin.siteUrl, fullDate( new Date().toISOString() ) ) }</p>
			</article>
		</Modal>
	);
}

const Facts = ( { rows } ) => <dl className="og-proof__facts">{ rows.filter( ( r ) => r[ 1 ] ).map( ( [ k, v ] ) => <div key={ k }><dt>{ k }</dt><dd>{ v }</dd></div> ) }</dl>;

/* Forms and checkout */

const ACTIONS = {
	given: [ __( 'Agreed', 'opengdpr' ), 'ok' ],
	unconfirmed: [ __( 'Not confirmed', 'opengdpr' ), 'neutral' ],
	refused: [ __( 'Did not tick', 'opengdpr' ), 'neutral' ],
	shown: [ __( 'Was informed', 'opengdpr' ), 'info' ],
	withdrawn: [ __( 'Took it back', 'opengdpr' ), 'warn' ],
	objected: [ __( 'Said no to it', 'opengdpr' ), 'warn' ],
	lifted: [ __( 'Took back their no', 'opengdpr' ), 'ok' ],
};

const OTHER_SOURCES = {
	account: __( 'Customer account', 'opengdpr' ),
	privacy_request: __( 'Privacy request', 'opengdpr' ),
	admin: __( 'Administrator', 'opengdpr' ),
};

const place = ( r ) => ( r.source_title && r.source_title !== r.source_name
	? ( r.source_name ? sprintf( /* translators: 1: form title, 2: plugin */ __( '%1$s (%2$s)', 'opengdpr' ), r.source_title, r.source_name ) : r.source_title )
	: r.source_name || __( 'this site', 'opengdpr' ) );

const sentence = ( r ) => sprintf( {
	/* translators: 1: date and time, 2: name of the box, 3: form or page */
	given: __( 'On %1$s a visitor ticked the box “%2$s” on %3$s.', 'opengdpr' ),
	unconfirmed: __( 'On %1$s a visitor ticked the box “%2$s” on %3$s with an address that had already unsubscribed or was already known. Nobody has confirmed the address, so this is no consent.', 'opengdpr' ),
	refused: __( 'On %1$s a visitor saw the box “%2$s” on %3$s and left it empty.', 'opengdpr' ),
	shown: __( 'On %1$s a visitor was shown the notice “%2$s” on %3$s.', 'opengdpr' ),
	withdrawn: __( 'On %1$s the person took back the consent “%2$s”. It was recorded from: %3$s.', 'opengdpr' ),
	objected: __( 'On %1$s the person objected to “%2$s” on %3$s.', 'opengdpr' ),
	/* translators: 1: date and time, 2: name of the consent, 3: where */
	lifted: __( 'On %1$s the person lifted their earlier objection to “%2$s” on %3$s.', 'opengdpr' ),
}[ r.action ], fullDate( r.given_at || r.created_at ), r.item_title, place( r ) );

const DOCS = {
	privacy: __( 'Privacy policy', 'opengdpr' ),
	cookie: __( 'Cookie policy', 'opengdpr' ),
	terms: __( 'Terms and conditions', 'opengdpr' ),
	withdrawal: __( 'Withdrawal information', 'opengdpr' ),
};

function Proof( { r, onClose } ) {
	const [ others, setOthers ] = useState( [] );
	useEffect( () => {
		get( '/records', { search: r.submission, per_page: 50 } ).then( ( d ) => setOthers( d.rows.filter( ( x ) => x.id !== r.id ) ), () => {} );
	}, [ r.id ] );
	const docs = Object.entries( r.documents || {} );
	return (
		<ProofWindow title={ __( 'Proof of consent', 'opengdpr' ) } onClose={ onClose }>
			<p className="og-proof__lead">{ sentence( r ) }</p>
			<h3>{ __( 'The text they read', 'opengdpr' ) }</h3>
			<blockquote>{ r.text }</blockquote>
			<Facts
				rows={ [
					[ __( 'Recorded on', 'opengdpr' ), r.given_at && sprintf( /* translators: %s: date and time */ __( '%s, when the form was accepted', 'opengdpr' ), fullDate( r.created_at ) ) ],
					[ __( 'Version of the text', 'opengdpr' ), r.item_version ],
					...docs.map( ( [ k, d ] ) => [
						sprintf( __( 'Linked: %s', 'opengdpr' ), DOCS[ k ] || k ),
						<Fragment key={ k }>
							{ d.version ? sprintf( __( 'version %s', 'opengdpr' ), d.version ) + ', ' : '' }<a href={ d.url } target="_blank" rel="noopener">{ d.url }</a>
							{ d.hash && <small className="og-proof__hash">{ sprintf( __( 'Fingerprint of the text: %s', 'opengdpr' ), d.hash ) }</small> }
						</Fragment>,
					] ),
					[ __( 'Page', 'opengdpr' ), r.page_url ],
					[ __( 'Order', 'opengdpr' ), r.object_id && r.source.startsWith( 'woocommerce' ) ? String( r.object_id ) : '' ],
					[ __( 'Language', 'opengdpr' ), r.locale && localeName( r.locale ) ],
					[ __( 'Shortened network address', 'opengdpr' ), r.ip ],
					[ __( 'Device', 'opengdpr' ), device( r.user_agent ) ],
					[ __( 'User account', 'opengdpr' ), r.user_id ? String( r.user_id ) : '' ],
					[ __( 'Proof number', 'opengdpr' ), `${ r.id } / ${ r.submission }` ],
				] }
			/>
			{ others.length > 0 && (
				<Fragment>
					<h3>{ __( 'In the same step', 'opengdpr' ) }</h3>
					<ul className="og-proof__others">{ others.map( ( o ) => <li key={ o.id }>{ o.item_title }: { ACTIONS[ o.action ][ 0 ].toLowerCase() }</li> ) }</ul>
				</Fragment>
			) }
			<p className="og-muted">{ __( 'The e-mail address is not stored in the register: we keep a code calculated from it. That is why you can find a person by e-mail, but nobody can read addresses from here.', 'opengdpr' ) }</p>
		</ProofWindow>
	);
}

function Withdraw( { email: known, consents, onClose, onDone } ) {
	const [ v, setV ] = useState( { email: known, channel: 'email', notify: 1 } );
	const [ item, setItem ] = useState( '' );
	const [ error, setError ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const save = async () => {
		if ( ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( v.email ) ) {
			setError( __( 'Enter the full e-mail address.', 'opengdpr' ) );
			return;
		}
		setBusy( true );
		try {
			if ( item ) {
				await post( '/records/withdraw', { item, email: v.email } );
				toast( __( 'Consent withdrawn', 'opengdpr' ) );
				onDone( v.email );
				return;
			}
			// An empty message means "all optional consents" and is carried out at once.
			const r = await post( '/requests', { type: 'withdraw_consent', name: '', message: '', locale: admin.locales[ 0 ], ...v } );
			const hit = r.log.find( ( e ) => e.event === 'consents_withdrawn' );
			await post( '/requests/' + r.id, { status: 'done' } ).catch( () => {} );
			toast( hit ? __( 'Consents withdrawn', 'opengdpr' ) : __( 'This person has no active consent. The request was saved anyway.', 'opengdpr' ) );
			onDone( v.email );
		} catch ( e ) {
			setError( errorText( e ) );
			setBusy( false );
		}
	};
	return (
		<Modal
			size="small"
			title={ __( 'Record a withdrawal', 'opengdpr' ) }
			onClose={ onClose }
			footer={ <Fragment><Button onClick={ onClose }>{ __( 'Cancel', 'opengdpr' ) }</Button><Button kind="primary" busy={ busy } onClick={ save }>{ item ? __( 'Withdraw consent', 'opengdpr' ) : __( 'Withdraw consents', 'opengdpr' ) }</Button></Fragment> }
		>
			<div className="og-stack">
				<p>{ __( 'Someone told you that they no longer agree, for example on the phone. What you choose here ends now and connected newsletter lists are updated. The old proofs stay.', 'opengdpr' ) }</p>
				<Text label={ __( 'Their e-mail', 'opengdpr' ) } type="email" value={ v.email } error={ error } onChange={ ( email ) => { setV( { ...v, email } ); setError( '' ); } } />
				<Select
					label={ __( 'What do they take back?', 'opengdpr' ) }
					value={ item }
					onChange={ ( id ) => { setItem( id ); setError( '' ); } }
					options={ [ { value: '', label: __( 'All optional consents', 'opengdpr' ) }, ...consents ] }
				/>
				{ ! item && (
					<Select
						label={ __( 'How did they tell you?', 'opengdpr' ) }
						value={ v.channel }
						onChange={ ( channel ) => setV( { ...v, channel } ) }
						options={ [
							{ value: 'email', label: __( 'E-mail', 'opengdpr' ) },
							{ value: 'phone', label: __( 'Phone', 'opengdpr' ) },
							{ value: 'letter', label: __( 'Letter', 'opengdpr' ) },
							{ value: 'person', label: __( 'In person', 'opengdpr' ) },
							{ value: 'other', label: __( 'Other', 'opengdpr' ) },
						] }
					/>
				) }
				<p className="og-muted">{ item
					? __( 'Only this consent ends. They receive no e-mail about it.', 'opengdpr' )
					: __( 'It is saved as a privacy request, and they receive an e-mail that confirms it.', 'opengdpr' ) }</p>
			</div>
		</Modal>
	);
}

const CLEAR = { search: '', item: '', source: '', action: '', from: '', to: '', page: 1 };

function FormRecords() {
	const handed = useRef( window.sessionStorage.getItem( 'wpog-records-search' ) || '' );
	const [ q, setQ ] = useState( { ...CLEAR, search: handed.current } );
	const [ typed, setTyped ] = useState( handed.current );
	const [ open, setOpen ] = useState( null );
	const [ withdrawing, setWithdrawing ] = useState( false );
	const [ last, setLast ] = useState( null );
	const state = useLoad( '/records', { ...q, per_page: 25 } );
	const names = useLoad( '/consents' );
	useEffect( () => {
		window.sessionStorage.removeItem( 'wpog-records-search' );
	}, [] );
	useEffect( () => {
		if ( state.data ) {
			setLast( state.data );
		}
	}, [ state.data ] );
	const data = state.data || last;
	if ( ! data ) {
		return <Loaded state={ state } lines={ 6 } />;
	}
	const { page, ...filters } = q;
	const filtered = Object.values( filters ).some( Boolean );
	const patch = ( p ) => setQ( { ...q, page: 1, ...p } );
	const clear = () => {
		setTyped( '' );
		setQ( CLEAR );
	};
	const titles = { item: {}, source: {} };
	if ( names.data ) {
		// Boxes that were deleted since keep the name of the model they came from.
		names.data.presets.forEach( ( i ) => ( titles.item[ i.id ] = i.title ) );
		names.data.items.forEach( ( i ) => ( titles.item[ i.id ] = i.title ) );
		names.data.integrations.forEach( ( i ) => ( titles.source[ i.key ] = i.name ) );
	}
	const rows = data.rows.map( ( r ) => {
		const row = {
			...r,
			item_title: r.item_title === r.item ? titles.item[ r.item ] || r.item : r.item_title,
			source_name: r.source_name === r.source ? OTHER_SOURCES[ r.source ] || r.source : r.source_name,
		};
		titles.item[ r.item ] = row.item_title;
		titles.source[ r.source ] = row.source_name;
		return row;
	} );
	Object.entries( OTHER_SOURCES ).forEach( ( [ k, v ] ) => ( titles.source[ k ] = titles.source[ k ] || v ) );
	const facet = ( key, all ) => [ { value: '', label: all }, ...data.facets[ key ].filter( Boolean ).map( ( v ) => ( { value: v, label: titles[ key ][ v ] || v } ) ) ];

	if ( ! data.total && ! filtered ) {
		return (
			<Section>
				<Empty icon="shield" title={ __( 'No proofs yet', 'opengdpr' ) } action={ <Button kind="primary" href={ adminPage( 'wpog-consents' ) }>{ __( 'Set up consent boxes', 'opengdpr' ) }</Button> }>
					{ __( 'Every time someone sends a form, registers or orders, the answers to your consent boxes are saved here with the exact text they read.', 'opengdpr' ) }
				</Empty>
			</Section>
		);
	}
	// Boxes in use, and deleted ones that somebody agreed to.
	const optional = names.data ? [ ...names.data.items, ...names.data.presets ].filter( ( i ) => i.kind === 'consent' ).map( ( i ) => i.id ) : [];
	const consents = [ ...new Set( [ ...( names.data ? names.data.items.map( ( i ) => i.id ) : [] ), ...data.facets.item ] ) ]
		.filter( ( id ) => optional.includes( id ) || rows.some( ( r ) => r.item === id && r.kind === 'consent' ) )
		.map( ( value ) => ( { value, label: titles.item[ value ] || value } ) );
	const byMail = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( q.search );
	return (
		<Fragment>
			<form
				className="og-find"
				role="search"
				onSubmit={ ( e ) => {
					e.preventDefault();
					patch( { search: typed.trim() } );
				} }
			>
				<label htmlFor="og-find">{ __( 'Did this person agree?', 'opengdpr' ) }</label>
				<div>
					<Icon name="search" />
					<input id="og-find" type="search" value={ typed } placeholder={ __( 'E-mail address, form name or words of the text', 'opengdpr' ) } onChange={ ( e ) => {
						setTyped( e.target.value );
						if ( ! e.target.value && q.search ) {
							patch( { search: '' } );
						}
					} } />
					<Button kind="primary" onClick={ () => patch( { search: typed.trim() } ) }>{ __( 'Search', 'opengdpr' ) }</Button>
				</div>
			</form>
			<div className="og-filters">
				<Select label={ __( 'Box or notice', 'opengdpr' ) } value={ q.item } onChange={ ( item ) => patch( { item } ) } options={ facet( 'item', __( 'All', 'opengdpr' ) ) } />
				<Select label={ __( 'Answer', 'opengdpr' ) } value={ q.action } onChange={ ( action ) => patch( { action } ) } options={ [ { value: '', label: __( 'Every answer', 'opengdpr' ) }, ...Object.entries( ACTIONS ).map( ( [ value, [ label ] ] ) => ( { value, label } ) ) ] } />
				<Select label={ __( 'Where', 'opengdpr' ) } value={ q.source } onChange={ ( source ) => patch( { source } ) } options={ facet( 'source', __( 'Everywhere', 'opengdpr' ) ) } />
				<Period q={ q } onChange={ patch } />
			</div>
			{ state.error && <Notice tone="fail" action={ <Button small onClick={ state.reload }>{ __( 'Try again', 'opengdpr' ) }</Button> }>{ errorText( state.error ) }</Notice> }
			<Section className={ state.loading ? 'og-busy' : '' }
				title={ byMail ? sprintf( _n( '%1$d proof for %2$s', '%1$d proofs for %2$s', data.total, 'opengdpr' ), data.total, q.search ) : sprintf( _n( '%d proof', '%d proofs', data.total, 'opengdpr' ), data.total ) }
				actions={
					<Fragment>
						<Button kind="ghost" onClick={ () => setWithdrawing( true ) }>{ __( 'Record a withdrawal', 'opengdpr' ) }</Button>
						{ data.total > 0 && <Download path="/records/export" params={ filters } total={ data.total } /> }
					</Fragment>
				}
			>
				<Table
					getKey={ ( r ) => r.id }
					rows={ rows }
					onRow={ setOpen }
					empty={ <Empty icon="search" title={ byMail ? __( 'Nothing about this person', 'opengdpr' ) : __( 'Nothing found', 'opengdpr' ) } action={ <Button onClick={ clear }>{ __( 'Show all proofs', 'opengdpr' ) }</Button> }>{ byMail ? __( 'No consent was recorded with this e-mail address. Check the spelling, or try another address of the same person.', 'opengdpr' ) : __( 'Try fewer filters or other words.', 'opengdpr' ) }</Empty> }
					columns={ [
						{ key: 'answer', label: __( 'Answer', 'opengdpr' ), width: '130px', render: ( r ) => <Badge tone={ ACTIONS[ r.action ][ 1 ] }>{ ACTIONS[ r.action ][ 0 ] }</Badge> },
						{ key: 'item', label: __( 'To what', 'opengdpr' ), render: ( r ) => <div className="og-rec"><button type="button" className="og-link" onClick={ () => setOpen( r ) }>{ r.item_title }</button><p>{ r.text.replace( / \(https?:[^)]*\)/g, '' ) }</p></div> },
						{ key: 'where', label: __( 'Where', 'opengdpr' ), width: '25%', render: place },
						{ key: 'when', label: __( 'When', 'opengdpr' ), width: '170px', render: ( r ) => formatDate( r.created_at, true ) },
					] }
				/>
				<Pager page={ q.page } total={ data.total } perPage={ 25 } onChange={ ( p ) => setQ( { ...q, page: p } ) } />
			</Section>
			{ open && <Proof r={ open } onClose={ () => setOpen( null ) } /> }
			{ withdrawing && (
				<Withdraw
					email={ byMail ? q.search : '' }
					consents={ consents }
					onClose={ () => setWithdrawing( false ) }
					onDone={ ( email ) => {
						setWithdrawing( false );
						setTyped( email );
						setQ( { ...CLEAR, search: email } );
						if ( q.search === email ) {
							state.reload();
						}
					} }
				/>
			) }
		</Fragment>
	);
}

/* Cookie choices */

// Fixed order and colours; checked for colour-blind separation on white.
const CHOICES = [
	[ 'accept_all', __( 'Accepted everything', 'opengdpr' ), '#0f8a70' ],
	[ 'reject_all', __( 'Refused everything', 'opengdpr' ), '#c7502f' ],
	[ 'custom', __( 'Chose themselves', 'opengdpr' ), '#5b6fd6' ],
];
const CATEGORIES = [
	[ 'functional', __( 'extra functions', 'opengdpr' ) ],
	[ 'analytics', __( 'statistics', 'opengdpr' ) ],
	[ 'marketing', __( 'marketing', 'opengdpr' ) ],
];
const names = ( list ) => list.map( ( s ) => s.name ).join( ', ' );
// A category counts as allowed when nothing in it was refused; services allowed in the others are named one by one.
const allowed = ( r ) => [
	...CATEGORIES.filter( ( [ k ] ) => Number( r[ k ] ) ).map( ( c ) => c[ 1 ] ),
	...r.services.filter( ( s ) => s.on && s.category !== 'necessary' && ! Number( r[ s.category ] ) ).map( ( s ) => s.name ),
];
const refused = ( r ) => CATEGORIES.filter( ( [ k ] ) => ! Number( r[ k ] ) && ! r.services.some( ( s ) => s.on && s.category === k ) ).map( ( c ) => c[ 1 ] );

function Chart( { days } ) {
	const [ at, setAt ] = useState( null );
	const sum = ( d ) => CHOICES.reduce( ( n, [ k ] ) => n + d[ k ], 0 );
	const max = Math.max( 1, ...days.map( sum ) );
	// A round number above the highest day keeps the scale readable.
	const step = [ 1, 2, 5, 10, 20, 50, 100, 200, 500, 1000, 2000, 5000, 10000, 50000 ].find( ( s ) => max / s <= 4 ) || 100000;
	const top = Math.ceil( max / step ) * step;
	const shown = at === null ? null : days[ at ];
	const label = ( d ) => `${ formatDate( d.date ) }: ${ CHOICES.map( ( [ k, name ] ) => `${ name } ${ d[ k ] }` ).join( ', ' ) }`;
	return (
		<figure className="og-chart">
			<div
				className="og-chart__plot"
				tabIndex={ 0 }
				role="img"
				aria-label={ shown ? label( shown ) : __( 'Choices per day in the last 30 days. Use the left and right arrow keys to read each day.', 'opengdpr' ) }
				onKeyDown={ ( e ) => {
					const move = { ArrowLeft: -1, ArrowRight: 1 }[ e.key ];
					if ( move ) {
						e.preventDefault();
						setAt( Math.max( 0, Math.min( days.length - 1, ( at === null ? days.length : at ) + move ) ) );
					}
				} }
				onMouseLeave={ () => setAt( null ) }
				onBlur={ () => setAt( null ) }
			>
				{ [ top, top / 2 ].filter( Number.isInteger ).map( ( v ) => <span key={ v } className="og-chart__grid" style={ { bottom: ( v / top ) * 100 + '%' } }>{ v }</span> ) }
				{ days.map( ( d, i ) => (
					<div key={ d.date } className={ 'og-chart__day' + ( at === i ? ' is-on' : '' ) } onMouseEnter={ () => setAt( i ) }>
						{ CHOICES.map( ( [ k, , color ] ) => d[ k ] > 0 && <i key={ k } style={ { height: ( d[ k ] / top ) * 100 + '%', background: color } } /> ) }
					</div>
				) ) }
				{ shown && (
					<div className="og-chart__tip" style={ at > days.length / 2 ? { right: ( 1 - at / days.length ) * 100 + 1 + '%' } : { left: ( ( at + 1 ) / days.length ) * 100 + 1 + '%' } }>
						<strong>{ formatDate( shown.date ) }</strong>
						{ CHOICES.map( ( [ k, name, color ] ) => <span key={ k }><i style={ { background: color } } />{ name }<b>{ shown[ k ] }</b></span> ) }
					</div>
				) }
			</div>
			<figcaption><span>{ formatDate( days[ 0 ].date ) }</span><span>{ __( 'Today', 'opengdpr' ) }</span></figcaption>
		</figure>
	);
}

function Choices( { stats } ) {
	const recent = CHOICES.map( ( [ k, name, color ] ) => ( { k, name, color, n: stats.days.reduce( ( s, d ) => s + d[ k ], 0 ) } ) );
	const total = recent.reduce( ( s, c ) => s + c.n, 0 );
	return (
		<Section
			title={ total ? sprintf( _n( '%d visitor chose in the last 30 days', '%d visitors chose in the last 30 days', total, 'opengdpr' ), total ) : __( 'No choices in the last 30 days', 'opengdpr' ) }
			intro={ stats.total > total ? sprintf( __( '%d since you started keeping proofs.', 'opengdpr' ), stats.total ) : null }
		>
			<div className="og-choices">
				<ul>
					{ recent.map( ( c ) => (
						<li key={ c.k }>
							<i style={ { background: c.color } } />
							<span>{ c.name }</span>
							<strong>{ total ? Math.round( ( c.n / total ) * 100 ) : 0 }%</strong>
							<small>{ c.n }</small>
						</li>
					) ) }
				</ul>
				<Chart days={ stats.days } />
			</div>
		</Section>
	);
}

/** The words of the banner as they were on the page of that visitor. */
function ShownNotice( { id, small } ) {
	const { data } = useLoad( '/cookie-log/notice/' + id );
	if ( ! data ) {
		return null;
	}
	const { texts, categories, small: other } = data.content;
	const vars = { ...data.content.vars, '{purposes}': categories.map( ( c ) => texts[ 'purpose_' + c ] ).filter( Boolean ).join( ', ' ) };
	const fill = ( s ) => Object.keys( vars ).reduce( ( all, k ) => all.split( k ).join( vars[ k ] ), s || '' ).replace( /\[([^\][]+)\]\([^()\s]+\)/g, '$1' );
	return (
		<Fragment>
			<h3>{ __( 'What the visitor read', 'opengdpr' ) }</h3>
			<blockquote>{ small && other ? other.text : fill( texts.banner_message ) }</blockquote>
		</Fragment>
	);
}

function CookieProof( { r, onClose } ) {
	const list = allowed( r );
	const when = fullDate( r.consent_date.replace( ' ', 'T' ) );
	return (
		<ProofWindow title={ __( 'Proof of a cookie choice', 'opengdpr' ) } onClose={ onClose }>
			<p className="og-proof__lead">
				{ sprintf( {
					/* translators: %s: date and time */
					accept_all: __( 'On %s a visitor accepted all cookies in the banner.', 'opengdpr' ),
					reject_all: __( 'On %s a visitor refused all optional cookies in the banner.', 'opengdpr' ),
					custom: __( 'On %s a visitor chose one by one which cookies to allow.', 'opengdpr' ),
					/* translators: %s: date and time */
					close: __( 'On %s a visitor closed the banner without accepting. Only what the site needs to work was used.', 'opengdpr' ),
				}[ 'close' === r.method ? 'close' : r.action ], when ) }
			</p>
			<Facts
				rows={ [
					[ __( 'Allowed', 'opengdpr' ), list.length ? list.join( ', ' ) : __( 'only what the site needs to work', 'opengdpr' ) ],
					[ _x( 'Refused', 'cookie categories', 'opengdpr' ), refused( r ).join( ', ' ) ],
					[ __( 'Services allowed', 'opengdpr' ), names( r.services.filter( ( s ) => s.on ) ) ],
					[ __( 'Services refused', 'opengdpr' ), names( r.services.filter( ( s ) => ! s.on ) ) ],
					[ __( 'Version of the question', 'opengdpr' ), r.policy_version ],
					[ __( 'Page', 'opengdpr' ), ( r.site || '' ) + ( r.page || '' ) ],
					[ __( 'Country', 'opengdpr' ), r.region || r.country ],
					[ __( 'Privacy signal of the browser', 'opengdpr' ), '1' === String( r.gpc ) && __( 'on (Global Privacy Control)', 'opengdpr' ) ],
					[ __( 'Shortened network address', 'opengdpr' ), r.ip_address ],
					[ __( 'Device', 'opengdpr' ), device( r.user_agent || '' ) ],
					[ __( 'Proof number', 'opengdpr' ), r.consent_id ],
				] }
			/>
			{ '1' === String( r.late ) && <p className="og-muted">{ __( 'This proof arrived later than the choice, because the first attempt to send it failed.', 'opengdpr' ) }</p> }
			{ Number( r.notice ) > 0 && <ShownNotice id={ r.notice } small={ 'small' === r.method } /> }
			<p className="og-muted">{ __( 'The visitor finds the same proof number in the cookie wpog_consent of their browser. No name is stored.', 'opengdpr' ) }</p>
		</ProofWindow>
	);
}

function CookieLog() {
	const [ q, setQ ] = useState( { action: '', from: '', to: '', page: 1 } );
	const [ open, setOpen ] = useState( null );
	const [ last, setLast ] = useState( null );
	const state = useLoad( '/cookie-log', { ...q, per_page: 25 } );
	useEffect( () => {
		if ( state.data ) {
			setLast( state.data );
		}
	}, [ state.data ] );
	const data = state.data || last;
	if ( ! data ) {
		return <Loaded state={ state } lines={ 6 } />;
	}
	const { page, ...filters } = q;
	const patch = ( p ) => setQ( { ...q, page: 1, ...p } );
	if ( ! data.stats.total ) {
		return (
			<Section>
				<Empty icon="cookie" title={ __( 'No cookie choices yet', 'opengdpr' ) } action={ <Button href={ admin.siteUrl } target="_blank">{ __( 'Open your site', 'opengdpr' ) }</Button> }>
					{ __( 'As soon as a visitor uses the banner, their choice appears here. Try it yourself in a private window.', 'opengdpr' ) }
				</Empty>
			</Section>
		);
	}
	return (
		<Fragment>
			<Choices stats={ data.stats } />
			<div className="og-filters">
				<Select label={ __( 'Choice', 'opengdpr' ) } value={ q.action } onChange={ ( action ) => patch( { action } ) } options={ [ { value: '', label: __( 'Every choice', 'opengdpr' ) }, ...CHOICES.map( ( [ value, label ] ) => ( { value, label } ) ) ] } />
				<Period q={ q } onChange={ patch } />
			</div>
			{ state.error && <Notice tone="fail" action={ <Button small onClick={ state.reload }>{ __( 'Try again', 'opengdpr' ) }</Button> }>{ errorText( state.error ) }</Notice> }
			<Section
				className={ state.loading ? 'og-busy' : '' }
				title={ sprintf( _n( '%d proof', '%d proofs', data.total, 'opengdpr' ), data.total ) }
				actions={ data.total > 0 && <Download path="/cookie-log/export" params={ filters } total={ data.total } /> }
			>
				<Table
					getKey={ ( r ) => r.id }
					rows={ data.rows }
					onRow={ setOpen }
					empty={ <Empty icon="search" title={ __( 'Nothing found', 'opengdpr' ) } action={ <Button onClick={ () => setQ( { action: '', from: '', to: '', page: 1 } ) }>{ __( 'Show all proofs', 'opengdpr' ) }</Button> }>{ __( 'No choice matches these filters.', 'opengdpr' ) }</Empty> }
					columns={ [
						{ key: 'action', label: __( 'Choice', 'opengdpr' ), render: ( r ) => {
							const c = CHOICES.find( ( x ) => x[ 0 ] === r.action );
							return <button type="button" className="og-link og-choicelink" onClick={ () => setOpen( r ) }><i style={ { background: c[ 2 ] } } />{ c[ 1 ] }</button>;
						} },
						{ key: 'allowed', label: __( 'Allowed', 'opengdpr' ), render: ( r ) => allowed( r ).join( ', ' ) || __( 'only the necessary ones', 'opengdpr' ) },
						{ key: 'device', label: __( 'Device', 'opengdpr' ), render: ( r ) => device( r.user_agent || '' ) },
						{ key: 'when', label: __( 'When', 'opengdpr' ), width: '180px', render: ( r ) => new Date( r.consent_date.replace( ' ', 'T' ) ).toLocaleString( document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' } ) },
					] }
				/>
				<Pager page={ q.page } total={ data.total } perPage={ 25 } onChange={ ( p ) => setQ( { ...q, page: p } ) } />
			</Section>
			{ open && <CookieProof r={ open } onClose={ () => setOpen( null ) } /> }
		</Fragment>
	);
}

function Evidence() {
	const [ open, setOpen ] = useState( false );
	const [ q, setQ ] = useState( { from: '', to: '' } );
	return (
		<Fragment>
			<Button icon="download" onClick={ () => setOpen( true ) }>{ __( 'Evidence for an authority', 'opengdpr' ) }</Button>
			{ open && (
				<Modal
					size="small"
					title={ __( 'Evidence for an authority', 'opengdpr' ) }
					onClose={ () => setOpen( false ) }
					footer={ <Fragment><Button onClick={ () => setOpen( false ) }>{ __( 'Cancel', 'opengdpr' ) }</Button><Button kind="primary" icon="download" href={ downloadUrl( '/evidence', q ) }>{ __( 'Download the ZIP file', 'opengdpr' ) }</Button></Fragment> }
				>
					<div className="og-stack">
						<p>{ __( 'One file with everything about consent: cookie choices, the banner as people saw it, consents from forms, your services today, and a fingerprint of each file.', 'opengdpr' ) }</p>
						<Period q={ q } onChange={ ( p ) => setQ( { ...q, ...p } ) } />
						<p className="og-muted">{ __( 'It holds data about people, without names. Send it only to those who may ask for it.', 'opengdpr' ) }</p>
					</div>
				</Modal>
			) }
		</Fragment>
	);
}

export function Records() {
	const [ tab, setTab ] = useTab( 'forms' );
	return (
		<Page title={ __( 'Proof of consent', 'opengdpr' ) } intro={ __( 'If anyone asks whether a person agreed, the answer is here: what they read, when and where.', 'opengdpr' ) } actions={ <Evidence /> }>
			<Tabs
				label={ __( 'Proof of consent', 'opengdpr' ) }
				value={ tab }
				onChange={ setTab }
				tabs={ [
					{ id: 'forms', label: admin.shop ? __( 'Forms and checkout', 'opengdpr' ) : __( 'Forms', 'opengdpr' ), icon: 'form' },
					{ id: 'cookies', label: __( 'Cookie choices', 'opengdpr' ), icon: 'cookie' },
				] }
			/>
			{ tab === 'cookies' ? <CookieLog /> : <FormRecords /> }
		</Page>
	);
}
