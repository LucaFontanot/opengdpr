import { h, Fragment, useState, useEffect, useRef, __, _n, sprintf } from '../wp';
import { Button, Loaded, Responsibility, Icon, Section, toast, formatDate } from '../ui';
import { useLoad, errorText } from '../hooks';
import { post } from '../api';
import { SitePreview, pageUrl } from './setup';
import { readFrame } from '../frame';

const SEVERITY = { fail: 0, warn: 1, info: 2 };

export function Overview() {
	const { status } = window.liberondaPrivacyAdmin.setup;
	return status === 'done' ? <Dashboard /> : <Invitation started={ status === 'started' } />;
}

/* Before the setup */

function Invitation( { started } ) {
	const checks = useLoad( '/checks' );
	const missing = ( checks.data ? checks.data.items : [] ).filter( ( i ) => i.status === 'fail' );
	return (
		<div className="lbp-ui-page lbp-ui-o-invite">
			<div className="lbp-ui-o-invite__lead">
				<h1>{ started ? __( 'Your setup is waiting for you', 'liberonda-privacy' ) : __( 'Let us read your site and prepare the rest', 'liberonda-privacy' ) }</h1>
				<p>{ __( 'The plugin looks at your pages, your shop and your forms. You confirm a few facts, choose how the cookie banner looks, and it writes your legal documents. It takes about five minutes.', 'liberonda-privacy' ) }</p>
				<Button kind="primary" icon="scan" href={ pageUrl( 'liberonda-privacy-setup' ) }>{ started ? __( 'Continue the setup', 'liberonda-privacy' ) : __( 'Start the setup', 'liberonda-privacy' ) }</Button>
			</div>
			<section className="lbp-ui-o-invite__missing">
				<h2>{ __( 'What visitors do not find today', 'liberonda-privacy' ) }</h2>
				<Loaded state={ checks }>
					{ () => missing.length ? (
						<ul>
							{ missing.map( ( i ) => (
								<li key={ i.id }>
									<strong>{ i.title }</strong>
									<span>{ i.why }</span>
								</li>
							) ) }
						</ul>
					) : <p>{ __( 'Nothing essential is missing. The setup will still check that everything is right.', 'liberonda-privacy' ) }</p> }
				</Loaded>
			</section>
		</div>
	);
}

/* After the setup */

function headline( items ) {
	const count = ( s ) => items.filter( ( i ) => i.status === s ).length;
	const fail = count( 'fail' );
	const warn = count( 'warn' );
	if ( fail ) {
		return sprintf( _n( '%d thing needs fixing', '%d things need fixing', fail, 'liberonda-privacy' ), fail );
	}
	if ( warn ) {
		return sprintf( _n( 'The essentials are in place, %d thing can be better', 'The essentials are in place, %d things can be better', warn, 'liberonda-privacy' ), warn );
	}
	return __( 'Everything is in order', 'liberonda-privacy' );
}

function Dashboard() {
	const checks = useLoad( '/checks' );
	const items = checks.data ? checks.data.items : null;
	const [ phone, setPhone ] = useState( window.innerWidth < 600 );
	return (
		<div className="lbp-ui-page">
			<header className="lbp-ui-o-state">
				<div className="lbp-ui-o-state__view">
					<SitePreview phone={ phone } view="banner" title={ __( 'Your site as a new visitor sees it', 'liberonda-privacy' ) } />
					<div className="lbp-ui-o-state__tools">
						<span>{ __( 'As a new visitor sees it', 'liberonda-privacy' ) }</span>
						<Button small kind="ghost" icon={ phone ? 'desktop' : 'phone' } onClick={ () => setPhone( ! phone ) }>{ phone ? __( 'On a computer', 'liberonda-privacy' ) : __( 'On a phone', 'liberonda-privacy' ) }</Button>
						<Button small kind="ghost" icon="palette" href={ pageUrl( 'liberonda-privacy-design' ) }>{ __( 'Change the look', 'liberonda-privacy' ) }</Button>
					</div>
				</div>
				<div className="lbp-ui-o-state__text">
					{ items ? <h1>{ headline( items ) }</h1> : <h1>{ __( 'Checking your site', 'liberonda-privacy' ) }</h1> }
					<Loaded state={ checks } lines={ 3 }>{ ( d ) => <Areas items={ d.items } /> }</Loaded>
				</div>
			</header>
			{ items && <ToDo items={ items } reload={ checks.reload } setChecks={ checks.setData } /> }
			{ window.liberondaPrivacyAdmin.blocking && <FirstVisit onDone={ checks.reload } /> }
			<div className="lbp-ui-o-pair">
				<Choices />
				<OpenRequests />
			</div>
			<Responsibility />
		</div>
	);
}

// One line per area says more than a score: which part is fine and which is not.
function Areas( { items } ) {
	const areas = [];
	items.forEach( ( i ) => {
		let a = areas.find( ( x ) => x.name === i.area );
		if ( ! a ) {
			areas.push( a = { name: i.area, checks: [] } );
		}
		a.checks.push( i );
	} );
	return (
		<ul className="lbp-ui-o-areas">
			{ areas.map( ( a ) => {
				const open = a.checks.filter( ( c ) => c.status === 'fail' || c.status === 'warn' );
				const worst = open.some( ( c ) => c.status === 'fail' ) ? 'fail' : open.length ? 'warn' : 'ok';
				return (
					<li key={ a.name } className={ `is-${ worst }` }>
						<Icon name={ worst === 'ok' ? 'check' : 'alert' } />
						<span>{ AREAS()[ a.name ] || a.name }</span>
						{ open.length
							? <a href={ `#check-${ open[ 0 ].id }` }>{ sprintf( _n( '%d to do', '%d to do', open.length, 'liberonda-privacy' ), open.length ) }</a>
							: <span className="lbp-ui-muted">{ __( 'in order', 'liberonda-privacy' ) }</span> }
					</li>
				);
			} ) }
		</ul>
	);
}

const AREAS = () => ( {
	banner: __( 'Cookie banner', 'liberonda-privacy' ),
	services: __( 'Cookies and services', 'liberonda-privacy' ),
	documents: __( 'Legal documents', 'liberonda-privacy' ),
	consents: __( 'Consent boxes', 'liberonda-privacy' ),
	requests: __( 'Requests', 'liberonda-privacy' ),
	records: __( 'Proof of consent', 'liberonda-privacy' ),
	profile: __( 'Your details', 'liberonda-privacy' ),
	site: __( 'Site', 'liberonda-privacy' ),
	shop: __( 'Shop', 'liberonda-privacy' ),
} );

function ToDo( { items, reload, setChecks } ) {
	const open = items.filter( ( i ) => i.status !== 'ok' ).sort( ( a, b ) => SEVERITY[ a.status ] - SEVERITY[ b.status ] );
	const done = items.filter( ( i ) => i.status === 'ok' );
	return (
		<Section
			className="lbp-ui-o-todo"
			title={ open.length ? __( 'To do', 'liberonda-privacy' ) : __( 'Nothing to do', 'liberonda-privacy' ) }
			intro={ open.length ? __( 'The most urgent comes first.', 'liberonda-privacy' ) : __( 'The plugin keeps checking and tells you here if something changes.', 'liberonda-privacy' ) }
			actions={ <Button small kind="ghost" icon="refresh" onClick={ reload }>{ __( 'Check again', 'liberonda-privacy' ) }</Button> }
		>
			{ open.length > 0 && <ol>{ open.map( ( i ) => <Task key={ i.id } item={ i } setChecks={ setChecks } /> ) }</ol> }
			{ done.length > 0 && (
				<details>
					<summary>{ sprintf( _n( '%d thing is in order', '%d things are in order', done.length, 'liberonda-privacy' ), done.length ) }</summary>
					<ul>{ done.map( ( i ) => <li key={ i.id }><Icon name="check" size={ 16 } />{ i.title }</li> ) }</ul>
				</details>
			) }
		</Section>
	);
}

function Task( { item, setChecks } ) {
	const [ busy, setBusy ] = useState( false );
	const label = { fail: __( 'Fix this', 'liberonda-privacy' ), warn: __( 'Can be better', 'liberonda-privacy' ), info: __( 'Good to know', 'liberonda-privacy' ) }[ item.status ];
	const fix = async () => {
		setBusy( true );
		try {
			setChecks( await post( `/checks/${ item.id }/fix` ) );
			toast( __( 'Done', 'liberonda-privacy' ) );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		setBusy( false );
	};
	return (
		<li id={ `check-${ item.id }` } className={ `is-${ item.status }` } tabIndex={ -1 }>
			<Icon name={ item.status === 'info' ? 'info' : 'alert' } />
			<div>
				<h3><span className="screen-reader-text">{ label }: </span>{ item.title }</h3>
				<p>{ item.why }</p>
				{ item.law && <small>{ item.law }</small> }
			</div>
			{ item.fix && ( item.fix.url
				? <Button small href={ item.fix.url } kind={ item.status === 'fail' ? 'primary' : 'secondary' }>{ item.fix.label }</Button>
				: <Button small onClick={ fix } busy={ busy } kind={ item.status === 'fail' ? 'primary' : 'secondary' }>{ item.fix.label }</Button> ) }
		</li>
	);
}

/* What leaves the site before the choice */

const STORED = [ 'cookie', 'localStorage', 'sessionStorage', 'indexedDB', 'cacheStorage' ];

function FirstVisit( { onDone } ) {
	const state = useLoad( '/first-visit' );
	const [ run, setRun ] = useState( null );
	const holder = useRef();
	const skip = useRef( null );
	const left = useRef( false );
	useEffect( () => () => {
		left.current = true;
		if ( skip.current ) {
			skip.current();
		}
	}, [] );

	const start = async () => {
		setRun( { at: 0, total: 0 } );
		try {
			const { pages } = await post( '/first-visit/start' );
			for ( let i = 0; i < pages.length && ! left.current; i++ ) {
				setRun( { at: i, total: pages.length } );
				const { url, first, refused } = pages[ i ];
				const open = ( view, name ) => readFrame( holder.current, { ...view, name, type: 'lbp-first', title: __( 'Page being tried', 'liberonda-privacy' ) }, skip );
				const [ , seen ] = await Promise.all( [ post( '/first-visit/server', { url } ).catch( () => null ), open( first, '' ) ] );
				if ( seen ) {
					await post( '/first-visit/browser', { url, report: seen } );
					// The next page view of somebody who refused.
					const later = seen.choice && ! left.current ? await open( refused, 'liberonda-privacy:' + seen.choice ) : null;
					if ( later ) {
						await post( '/first-visit/browser', { url, report: later } );
					}
				}
			}
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		if ( ! left.current ) {
			setRun( null );
			state.reload();
			onDone();
		}
	};

	return (
		<section id="first-visit" className="lbp-ui-o-first" aria-live="polite">
			<div ref={ holder } className="lbp-ui-probe" aria-hidden="true" />
			<Loaded state={ state }>
				{ ( d ) => <FirstVisitResult { ...{ d, run, start } } /> }
			</Loaded>
		</section>
	);
}

function FirstVisitResult( { d, run, start } ) {
	const tried = ! [ 'never', 'old' ].includes( d.state ) && ! run;
	const views = [ [ 'first', __( 'Before the choice', 'liberonda-privacy' ) ], [ 'refused', __( 'After a refusal', 'liberonda-privacy' ) ] ];
	const count = ( when, stored ) => new Set( d.items.filter( ( i ) => i.when === when && i.level === 'fail' && STORED.includes( i.type ) === stored ).map( ( i ) => i.name + ( stored ? i.value : '' ) ) ).size;
	const bad = d.items.filter( ( i ) => i.level === 'fail' );
	const unknown = d.items.filter( ( i ) => i.level === 'info' );
	const title = {
		never: __( 'See what a first visit really sends out', 'liberonda-privacy' ),
		old: __( 'Try the first visit again', 'liberonda-privacy' ),
		stale: __( 'Your cache serves an old copy', 'liberonda-privacy' ),
		fail: bad.length ? __( 'Something starts before permission', 'liberonda-privacy' ) : __( 'The notice does not work on some pages', 'liberonda-privacy' ),
		info: __( 'Nothing we know starts before permission', 'liberonda-privacy' ),
		ok: __( 'Nothing starts before permission', 'liberonda-privacy' ),
	}[ d.state ];
	return (
		<Fragment>
			<div className="lbp-ui-o-first__text">
				<h2>{ run ? ( run.total ? sprintf( __( 'Trying page %1$d of %2$d', 'liberonda-privacy' ), run.at + 1, run.total ) : __( 'Choosing the pages to try', 'liberonda-privacy' ) ) : title }</h2>
				<p>{ run
					? __( 'We open it as somebody who has not chosen yet, press “refuse”, and open it again.', 'liberonda-privacy' )
					: tried
						? sprintf( _n( 'Tried on %1$s on %2$d page.', 'Tried on %1$s on %2$d pages.', d.pages.length, 'liberonda-privacy' ), formatDate( d.at, true ), d.pages.length )
						: __( 'We open a few pages as a new visitor, then as somebody who refused, and list what leaves the site all the same. Your own cookie choice does not change.', 'liberonda-privacy' ) }</p>
			</div>
			<Button icon="eye" busy={ !! run } onClick={ start }>{ tried ? __( 'Try again', 'liberonda-privacy' ) : __( 'Try a first visit', 'liberonda-privacy' ) }</Button>
			{ tried && (
				<dl className="lbp-ui-o-first__sums">
					{ views.map( ( [ when, label ] ) => (
						<div key={ when }>
							<dt>{ label }</dt>
							{ when === 'refused' && ! d.browser
								? <dd>{ __( 'Not tried', 'liberonda-privacy' ) }</dd>
								: [ false, true ].map( ( stored ) => {
									const n = count( when, stored );
									return <dd key={ stored } className={ n ? 'is-fail' : 'is-ok' }><strong>{ n }</strong> { stored ? _n( 'cookie', 'cookies', n, 'liberonda-privacy' ) : _n( 'outside service', 'outside services', n, 'liberonda-privacy' ) }</dd>;
								} ) }
						</div>
					) ) }
				</dl>
			) }
			{ tried && bad.length > 0 && (
				<ul className="lbp-ui-o-first__list">
					{ bad.map( ( i, k ) => (
						<li key={ k }>
							<strong>{ i.name }</strong> <code>{ i.value }</code>
							<span>{ i.when === 'first' ? __( 'before the choice', 'liberonda-privacy' ) : __( 'after a refusal', 'liberonda-privacy' ) }, { i.view === 'server' ? __( 'in the page your server sends', 'liberonda-privacy' ) : __( 'in the browser', 'liberonda-privacy' ) }: <a href={ i.page } target="_blank" rel="noreferrer">{ new URL( i.page ).pathname }</a>{ i.by && ' ' + sprintf( __( '(written by %s)', 'liberonda-privacy' ), i.by.replace( /^https?:\/\//, '' ) ) }</span>
						</li>
					) ) }
				</ul>
			) }
			{ tried && unknown.length > 0 && (
				<p className="lbp-ui-o-first__more">
					{ __( 'We do not know:', 'liberonda-privacy' ) } { [ ...new Set( unknown.map( ( i ) => i.value ) ) ].slice( 0, 8 ).join( ', ' ) }. <a href={ pageUrl( 'liberonda-privacy-services' ) + '#scan' }>{ __( 'Say what they are', 'liberonda-privacy' ) }</a>
				</p>
			) }
			{ tried && d.blind && <p className="lbp-ui-o-first__more">{ __( 'Your server cannot open its own pages, so we saw them only in your browser, where you are logged in. Pages for visitors who are not logged in may differ.', 'liberonda-privacy' ) }</p> }
		</Fragment>
	);
}

/* Consent choices */

const SERIES = () => [
	{ key: 'accept_all', color: '#00846b', label: __( 'Accepted all', 'liberonda-privacy' ) },
	{ key: 'custom', color: '#bd7a12', label: __( 'Chose one by one', 'liberonda-privacy' ) },
	{ key: 'reject_all', color: '#5f74d6', label: __( 'Refused all', 'liberonda-privacy' ) },
];

// How many first visits led to an answer. Both answers have the same weight: a refusal is not a loss.
function Answers() {
	const { data: d } = useLoad( '/notice-stats' );
	if ( ! d || ! d.on || ! d.log || ! d.shown ) {
		return null;
	}
	if ( ! d.enough ) {
		return <p className="lbp-ui-muted lbp-ui-o-answers">{ sprintf( _n( 'The banner was shown to %d new visit: too few to say how many answer.', 'The banner was shown to %d new visits: too few to say how many answer.', d.visits, 'liberonda-privacy' ), d.visits ) }</p>;
	}
	const answers = Object.values( d.answers ).reduce( ( a, b ) => a + b, 0 );
	// Not every visit reaches the counter, so the answers can be more.
	const all = Math.max( d.visits, answers );
	const part = ( n ) => Math.round( ( n / all ) * 100 );
	const rows = [
		[ 'accept', '#00846b', __( 'Accepted all', 'liberonda-privacy' ) ],
		[ 'refuse', '#5f74d6', __( 'Refused all', 'liberonda-privacy' ) ],
		[ 'custom', '#bd7a12', __( 'Chose one by one', 'liberonda-privacy' ) ],
		[ 'close', '#8a9691', __( 'Closed the banner', 'liberonda-privacy' ) ],
	];
	return (
		<div className="lbp-ui-o-answers">
			<h3>{ sprintf( /* translators: 1: percentage, 2: number of visits */ __( 'About %1$d%% of %2$d new visits gave an answer', 'liberonda-privacy' ), part( answers ), all ) }</h3>
			<dl>
				{ rows.map( ( [ key, color, label ] ) => (
					<div key={ key }>
						<dt>{ label }</dt>
						<dd><i aria-hidden="true"><b style={ { width: part( d.answers[ key ] ) + '%', background: color } } /></i>{ part( d.answers[ key ] ) }%</dd>
					</div>
				) ) }
			</dl>
			<p className="lbp-ui-muted">{ sprintf( /* translators: %s: day */ __( 'Counted since %s. A person who comes back without answering counts again.', 'liberonda-privacy' ), formatDate( d.first ) ) }</p>
		</div>
	);
}

function Choices() {
	const log = useLoad( '/cookie-log', { per_page: 1 } );
	return (
		<Section title={ __( 'What visitors chose in the last 30 days', 'liberonda-privacy' ) } className="lbp-ui-o-choices">
			<Loaded state={ log }>
				{ ( { stats } ) => {
					const sum = ( key ) => stats.days.reduce( ( n, d ) => n + Number( d[ key ] ), 0 );
					const totals = SERIES().map( ( s ) => ( { ...s, n: sum( s.key ) } ) );
					const all = totals.reduce( ( n, s ) => n + s.n, 0 );
					if ( ! all ) {
						return <p className="lbp-ui-muted">{ __( 'No visitor has answered the banner yet. Open your site in a private window and make a choice: it will appear here.', 'liberonda-privacy' ) }</p>;
					}
					return (
						<Fragment>
							<ul className="lbp-ui-o-legend">
								{ totals.map( ( s ) => (
									<li key={ s.key }><i style={ { background: s.color } } />{ s.label } <strong>{ Math.round( ( s.n / all ) * 100 ) }%</strong></li>
								) ) }
							</ul>
							<DayChart days={ stats.days } />
							<details>
								<summary>{ __( 'Show as a table', 'liberonda-privacy' ) }</summary>
								<div className="lbp-ui-table lbp-ui-table--plain">
									<table>
										<thead><tr><th>{ __( 'Day', 'liberonda-privacy' ) }</th>{ totals.map( ( s ) => <th key={ s.key }>{ s.label }</th> ) }</tr></thead>
										<tbody>{ stats.days.filter( ( d ) => totals.some( ( s ) => Number( d[ s.key ] ) ) ).map( ( d ) => <tr key={ d.date }><td data-label={ __( 'Day', 'liberonda-privacy' ) }>{ formatDate( d.date ) }</td>{ totals.map( ( s ) => <td key={ s.key } data-label={ s.label }>{ d[ s.key ] }</td> ) }</tr> ) }</tbody>
									</table>
								</div>
							</details>
						</Fragment>
					);
				} }
			</Loaded>
			<Answers />
		</Section>
	);
}

function DayChart( { days } ) {
	const box = useRef();
	const [ width, setWidth ] = useState( 560 );
	const [ at, setAt ] = useState( null );
	useEffect( () => {
		const watch = new ResizeObserver( ( [ e ] ) => setWidth( Math.max( 240, e.contentRect.width ) ) );
		watch.observe( box.current );
		return () => watch.disconnect();
	}, [] );

	const series = SERIES();
	const [ top, base, left ] = [ 8, 168, 30 ];
	const sums = days.map( ( d ) => series.reduce( ( n, s ) => n + Number( d[ s.key ] ), 0 ) );
	const peak = Math.max( ...sums );
	const unit = 10 ** Math.floor( Math.log10( peak ) );
	const step = Math.max( 1, [ 0.5, 1, 2, 5 ].map( ( m ) => m * unit ).find( ( m ) => peak / m <= 4 ) || 5 * unit );
	const max = Math.ceil( peak / step ) * step;
	const slot = ( width - left ) / days.length;
	const bar = Math.min( 24, slot * 0.68 );
	const y = ( v ) => base - ( v / max ) * ( base - top );
	const ticks = Array.from( { length: Math.round( max / step ) + 1 }, ( _, i ) => i * step );
	const text = ( i ) => `${ formatDate( days[ i ].date ) }: ` + series.map( ( s ) => `${ s.label } ${ days[ i ][ s.key ] }` ).join( ', ' );

	const onKeyDown = ( e ) => {
		const to = { ArrowRight: ( at ?? -1 ) + 1, ArrowLeft: ( at ?? days.length ) - 1, Home: 0, End: days.length - 1 }[ e.key ];
		if ( to !== undefined ) {
			e.preventDefault();
			setAt( Math.max( 0, Math.min( days.length - 1, to ) ) );
		} else if ( e.key === 'Escape' ) {
			setAt( null );
		}
	};

	return (
		<div className="lbp-ui-o-chart" ref={ box }>
			<svg
				width={ width }
				height="196"
				role="img"
				tabIndex="0"
				aria-label={ __( 'Choices for each day. Use the left and right arrow keys to read each day.', 'liberonda-privacy' ) }
				onKeyDown={ onKeyDown }
				onBlur={ () => setAt( null ) }
				onPointerMove={ ( e ) => {
					const i = Math.floor( ( e.clientX - e.currentTarget.getBoundingClientRect().left - left ) / slot );
					setAt( i >= 0 && i < days.length ? i : null );
				} }
				onPointerLeave={ () => setAt( null ) }
			>
				{ ticks.map( ( t ) => (
					<g key={ t }>
						<line x1={ left } x2={ width } y1={ y( t ) + 0.5 } y2={ y( t ) + 0.5 } />
						<text x={ left - 8 } y={ y( t ) + 4 } textAnchor="end">{ t }</text>
					</g>
				) ) }
				{ at !== null && <rect className="lbp-ui-o-chart__at" x={ left + at * slot } y={ top } width={ slot } height={ base - top } /> }
				{ days.map( ( d, i ) => {
					let from = 0;
					const parts = series.filter( ( s ) => Number( d[ s.key ] ) );
					return parts.map( ( s, k ) => {
						const y1 = y( from );
						from += Number( d[ s.key ] );
						// The gap between stacked parts is the background showing through.
						const y0 = y( from );
						const height = Math.max( 1.5, y1 - y0 - ( k ? 2 : 0 ) );
						const r = k === parts.length - 1 ? Math.min( 4, height, bar / 2 ) : 0;
						const x = left + i * slot + ( slot - bar ) / 2;
						const b = y0 + height;
						return <path key={ s.key + i } fill={ s.color } d={ `M${ x } ${ b }V${ y0 + r }q0 ${ -r } ${ r } ${ -r }h${ bar - 2 * r }q${ r } 0 ${ r } ${ r }V${ b }z` } />;
					} );
				} ) }
				{ [ 0, Math.floor( days.length / 2 ), days.length - 1 ].map( ( i, k ) => (
					<text key={ i } x={ [ left, left + ( i + 0.5 ) * slot, width ][ k ] } y="188" textAnchor={ [ 'start', 'middle', 'end' ][ k ] }>
						{ new Date( days[ i ].date + 'T12:00' ).toLocaleDateString( document.documentElement.lang || undefined, { day: 'numeric', month: 'short' } ) }
					</text>
				) ) }
			</svg>
			{ at !== null && (
				<div className="lbp-ui-o-chart__tip" aria-hidden="true" style={ { left: Math.max( 85, Math.min( width - 85, left + ( at + 0.5 ) * slot ) ) } }>
					<strong>{ formatDate( days[ at ].date ) }</strong>
					{ series.map( ( s ) => <span key={ s.key }><i style={ { background: s.color } } />{ s.label }<b>{ days[ at ][ s.key ] }</b></span> ) }
				</div>
			) }
			<span className="screen-reader-text" aria-live="polite">{ at !== null && text( at ) }</span>
		</div>
	);
}

/* Requests from visitors */

function OpenRequests() {
	const state = useLoad( '/requests', { status: 'open' } );
	return (
		<Section title={ __( 'Requests waiting for you', 'liberonda-privacy' ) } className="lbp-ui-o-waiting">
			<Loaded state={ state }>
				{ ( { rows } ) => rows.length ? (
					<ul>
						{ rows.slice( 0, 5 ).map( ( r ) => {
							const days = r.days_left;
							return (
								<li key={ r.id } className={ days < 0 ? 'is-fail' : days < 8 ? 'is-warn' : '' }>
									<a href={ `${ pageUrl( 'liberonda-privacy-requests' ) }#request-${ r.id }` }>{ r.type_label }</a>
									<span>{ r.name || r.email }</span>
									<strong>{ days < 0 ? sprintf( _n( '%d day late', '%d days late', -days, 'liberonda-privacy' ), -days ) : days === 0 ? __( 'answer today', 'liberonda-privacy' ) : sprintf( _n( '%d day left', '%d days left', days, 'liberonda-privacy' ), days ) }</strong>
								</li>
							);
						} ) }
					</ul>
				) : <p className="lbp-ui-muted">{ __( 'Nobody is waiting for an answer. When someone asks for their data or for its deletion, the request appears here with its deadline.', 'liberonda-privacy' ) }</p> }
			</Loaded>
		</Section>
	);
}
