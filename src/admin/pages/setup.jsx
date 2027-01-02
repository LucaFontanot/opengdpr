import { h, Fragment, useState, useEffect, useRef, useMemo, __, _n, sprintf } from '../wp';
import { Button, Loaded, Responsibility, Icon, Mark, Notice, Text, Area, Select, Switch, Check, Choice, Field, toast } from '../ui';
import { useLoad, errorText, setIn } from '../hooks';
import { get, post } from '../api';

// A busy button is disabled and loses the keyboard focus: give it back when the work failed.
const holdFocus = () => {
	const from = document.activeElement;
	return () => setTimeout( () => from.isConnected && from.focus(), 50 );
};

export const pageUrl = ( page ) => `${ window.liberondaPrivacyAdmin.adminUrl }?page=${ page }`;

/* The site in a frame, scaled to the space it has */

const local = ( url ) => {
	// The admin may be served from another host name than the public site.
	const u = new URL( url, window.location.href );
	return window.location.origin + u.pathname + u.search;
};

export function SitePreview( { url, design, texts, view, phone, title, ratio = 0.66, address, onFrame } ) {
	const box = useRef();
	const frame = useRef();
	const [ width, setWidth ] = useState( 0 );
	useEffect( () => {
		const watch = new ResizeObserver( ( [ e ] ) => setWidth( e.contentRect.width ) );
		watch.observe( box.current );
		return () => watch.disconnect();
	}, [] );

	const tell = () => frame.current && frame.current.contentWindow && frame.current.contentWindow.postMessage( { type: 'liberonda_privacy:design', design, texts, view }, window.location.origin );
	useEffect( () => {
		tell();
	}, [ design, texts, view ] );
	useEffect( () => {
		const on = ( e ) => e.source === frame.current?.contentWindow && e.data && e.data.type === 'liberonda_privacy:ready' && tell();
		window.addEventListener( 'message', on );
		return () => window.removeEventListener( 'message', on );
	} );

	const inner = phone ? 390 : 1280;
	const scale = width / inner;
	const height = phone ? 560 : width * ratio;
	const src = url || local( window.liberondaPrivacyAdmin.siteUrl ) + '?liberonda_privacy_preview=1';
	return (
		<div className={ `lbp-ui-s-site${ phone ? ' lbp-ui-s-site--phone' : '' }` }>
			<div className="lbp-ui-s-site__bar">{ address !== undefined ? <span>{ address }</span> : <span>{ new URL( window.liberondaPrivacyAdmin.siteUrl ).host }</span> }</div>
			<div className="lbp-ui-s-site__glass" ref={ box } style={ { height } }>
				<iframe
					key={ src }
					ref={ ( el ) => {
						frame.current = el;
						if ( onFrame ) {
							onFrame( el );
						}
					} }
					src={ src }
					title={ title }
					tabIndex={ -1 }
					style={ { width: inner, height: scale ? height / scale : 0, transform: `scale(${ scale })` } }
					onLoad={ tell }
				/>
			</div>
		</div>
	);
}

/* Reading the site. The server analyses the text of each page while a frame
   opens it for real, because some tools only show up in a browser. */

const pause = ( ms ) => new Promise( ( done ) => setTimeout( done, ms ) );

// Longest wait for one page; a broken page must not stop the others.
const PAGE_TIMEOUT = 16000;
const LANES = [ 0, 1, 2 ];

const IDLE = { state: 'idle', urls: [], read: 0, now: [], services: [], error: null };

function useScan( onDone ) {
	const [ scan, setScan ] = useState( IDLE );
	const alive = useRef( true );
	const windows = useRef( [] );
	useEffect( () => {
		alive.current = true;
		return () => ( alive.current = false );
	}, [] );
	const change = ( next ) => alive.current && setScan( ( s ) => ( { ...s, ...( typeof next === 'function' ? next( s ) : next ) } ) );

	const start = async () => {
		setScan( { ...IDLE, state: 'running' } );
		try {
			const [ { urls, frames, token }, library ] = await Promise.all( [ post( '/scan/start' ), get( '/services' ) ] );
			const names = Object.fromEntries( [ ...library.library, ...library.active ].map( ( s ) => [ s.slug, s ] ) );
			change( { urls } );
			const queue = urls.map( ( url, i ) => ( { url, frame: frames[ i ] } ) );
			const readOne = async ( { url, frame }, lane ) => {
				const report = new Promise( ( done ) => {
					const on = ( e ) => {
						// Recognised by its frame: a redirected page reports another address.
						if ( windows.current[ lane ] && e.source === windows.current[ lane ].contentWindow && e.data && e.data.type === 'lbp-scan' && e.data.token === token ) {
							window.removeEventListener( 'message', on );
							done( e.data.items );
						}
					};
					window.addEventListener( 'message', on );
					pause( PAGE_TIMEOUT ).then( () => {
						window.removeEventListener( 'message', on );
						done( [] );
					} );
				} );
				change( ( s ) => ( { now: LANES.map( ( l ) => ( l === lane ? { url, frame } : s.now[ l ] ) ) } ) );
				const [ items ] = await Promise.all( [ report, post( '/scan/url', { url } ).catch( () => null ) ] );
				if ( items.length ) {
					await post( '/scan/ingest', { url, items } );
				}
				const { findings: found } = await get( '/scan' );
				const slugs = [ ...new Set( found.map( ( f ) => f.service ).filter( Boolean ) ) ];
				// Kept in the order they turned up, so that the list only grows.
				change( ( s ) => ( { read: s.read + 1, services: [ ...s.services, ...slugs.filter( ( x ) => names[ x ] && ! s.services.some( ( y ) => y.slug === x ) ).map( ( x ) => names[ x ] ) ] } ) );
			};
			await Promise.all( LANES.map( async ( lane ) => {
				while ( queue.length && alive.current ) {
					await readOne( queue.shift(), lane );
				}
			} ) );
			if ( ! alive.current ) {
				return;
			}
			await post( '/scan/finish' );
			await onDone();
			change( { state: 'done', now: [] } );
		} catch ( error ) {
			change( { state: 'failed', error, now: [] } );
		}
	};
	return { ...scan, start, windows };
}

/* Questions */

const COUNTRIES = 'AD AE AL AM AR AT AU AZ BA BE BG BH BR BY CA CH CL CN CO CR CY CZ DE DK DO DZ EC EE EG ES FI FR GB GE GR HK HR HU ID IE IL IN IS IT JO JP KE KR KW KZ LB LI LT LU LV MA MC MD ME MK MT MX MY NG NL NO NZ PA PE PH PK PL PT QA RO RS RU SA SE SG SI SK SM TH TN TR TW UA US UY VA VN XK ZA'.split( ' ' );

export const countryName = ( code ) => {
	try {
		return new Intl.DisplayNames( [ document.documentElement.lang || 'en' ], { type: 'region' } ).of( code );
	} catch ( e ) {
		return code;
	}
};
const countries = () => [ { value: '', label: __( 'Choose a country', 'liberonda-privacy' ) } ].concat(
	COUNTRIES.map( ( c ) => ( { value: c, label: countryName( c ) } ) ).sort( ( a, b ) => a.label.localeCompare( b.label ) )
);

const isEmpty = ( v ) => v === undefined || v === null || v === '' || v === 'unknown' || ( Array.isArray( v ) && ! v.some( ( x ) => String( x ).trim() ) );

export const isVisible = ( q, answers ) => Object.entries( q.show_if || {} ).every( ( [ key, wanted ] ) => [].concat( answers[ key ] ).some( ( v ) => wanted.includes( v ) ) );

const SITUATIONS = [ 'special_data', 'profiling', 'automated', 'ai_features', 'has_dpo' ];

// The five yes/no facts are asked as one list but stored one by one.
export function toProfile( { situations, ...answers } ) {
	const out = { ...answers };
	if ( situations ) {
		SITUATIONS.forEach( ( key ) => ( out[ key ] = situations.includes( key ) ? 1 : 0 ) );
	}
	return out;
}

export function Question( { q, value, onChange, error, found } ) {
	const note = found && <p className="lbp-ui-s-q__found"><Mark>{ sprintf( __( 'Found in: %s', 'liberonda-privacy' ), q.source ) }</Mark></p>;
	const props = { label: q.label, help: q.help, error, value, onChange, optional: ! q.required };
	const input = () => {
		switch ( q.type ) {
			case 'choice':
				return <Choice label={ q.label } help={ q.help } value={ value } onChange={ onChange } options={ q.options } />;
			case 'choices':
				return (
					<fieldset className="lbp-ui-s-q__list">
						<legend>{ q.label }</legend>
						{ q.help && <p className="lbp-ui-field__help">{ q.help }</p> }
						<div>
							{ q.options.map( ( o ) => (
								<Check key={ o.value } label={ o.label } checked={ ( value || [] ).includes( o.value ) } onChange={ ( on ) => onChange( on ? [ ...( value || [] ), o.value ] : value.filter( ( v ) => v !== o.value ) ) } />
							) ) }
						</div>
					</fieldset>
				);
			case 'switch':
				return <Switch label={ q.label } help={ q.help } checked={ value } onChange={ onChange } />;
			case 'country':
				return <Select label={ q.label } help={ error || q.help } value={ value } onChange={ onChange } options={ countries() } aria-invalid={ error ? true : undefined } />;
			case 'textarea':
				return <Area { ...props } />;
			case 'list':
				return <Area { ...props } value={ ( value || [] ).join( '\n' ) } onChange={ ( v ) => onChange( v.split( '\n' ) ) } />;
			case 'number':
				return <Text { ...props } optional={ false } type="number" min="0" inputMode="numeric" onChange={ ( v ) => onChange( v === '' ? '' : Number( v ) ) } />;
			default:
				return <Text { ...props } type={ q.type } />;
		}
	};
	return (
		<div className={ `lbp-ui-s-q lbp-ui-s-q--${ q.type }${ error ? ' is-wrong' : '' }` } data-key={ q.key }>
			{ input() }
			{ error && ( q.type === 'choice' || q.type === 'choices' ) && <p className="lbp-ui-s-q__error">{ error }</p> }
			{ note }
		</div>
	);
}

/* The guide */

export function Setup() {
	const state = useLoad( '/setup' );
	return <div className="lbp-ui-page lbp-ui-s-setup"><Loaded state={ state }>{ ( data ) => <Guide data={ data } setData={ state.setData } /> }</Loaded></div>;
}

// A first setup shows only the steps with something to ask; a later one shows them all.
const STEPS = () => ( {
	business: __( 'Who you are', 'liberonda-privacy' ),
	data: __( 'Your site', 'liberonda-privacy' ),
	marketing: __( 'News and offers', 'liberonda-privacy' ),
	shop: __( 'Your shop', 'liberonda-privacy' ),
} );

function Guide( { data, setData } ) {
	// Fixed at the start: a step must not disappear because its answers were saved.
	const [ questions ] = useState( () => [ ...data.confirm.map( ( q ) => ( { ...q, known: true } ) ), ...data.questions ].filter( ( q ) => q.step !== 'pages' ) );
	const [ steps ] = useState( () => [
		{ id: 'read', title: __( 'Your site today', 'liberonda-privacy' ) },
		...Object.entries( STEPS() ).filter( ( [ id ] ) => data.steps.some( ( s ) => s.id === id ) || ( data.progress.status === 'done' && questions.some( ( q ) => q.step === id ) ) ).map( ( [ id, title ] ) => ( { id, title } ) ),
		{ id: 'look', title: __( 'The banner', 'liberonda-privacy' ) },
		{ id: 'finish', title: __( 'Put in place', 'liberonda-privacy' ) },
	] );
	const [ at, setAt ] = useState( () => Math.max( 0, steps.findIndex( ( s ) => s.id === window.liberondaPrivacyAdmin.setup.step ) ) );
	const [ answers, setAnswers ] = useState( () => Object.fromEntries( questions.map( ( q ) => [ q.key, q.value ] ) ) );
	const [ touched, setTouched ] = useState( {} );
	const [ saving, setSaving ] = useState( false );
	const [ preset, setPreset ] = useState( null );
	const [ result, setResult ] = useState( null );
	const top = useRef();
	const refresh = async () => setData( await get( '/setup' ) );
	const scan = useScan( refresh );

	const go = ( i ) => {
		setAt( i );
		window.scrollTo( 0, 0 );
		top.current.focus( { preventScroll: true } );
	};
	const next = async ( save ) => {
		const giveBack = holdFocus();
		setSaving( true );
		try {
			if ( save ) {
				await save();
			}
			// A finished setup stays finished while the owner walks through it again.
			await post( '/settings/setup', { step: steps[ at + 1 ].id, ...( data.progress.status === 'done' ? {} : { status: 'started' } ) } );
			if ( steps[ at + 1 ].id === 'finish' ) {
				await refresh();
			}
			go( at + 1 );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
			giveBack();
		}
		setSaving( false );
	};

	const step = steps[ at ];
	const answer = ( key, value ) => {
		setAnswers( ( a ) => ( { ...a, [ key ]: value } ) );
		setTouched( ( t ) => ( { ...t, [ key ]: true } ) );
	};
	const nav = { back: at > 0 ? () => go( at - 1 ) : null, next, saving };

	if ( result ) {
		return <Result result={ result } />;
	}
	return (
		<Fragment>
			<nav className="lbp-ui-s-steps" aria-label={ __( 'Setup steps', 'liberonda-privacy' ) }>
				<ol>
					{ steps.map( ( s, i ) => (
						<li key={ s.id } className={ i < at ? 'is-done' : i === at ? 'is-now' : '' }>
							<button type="button" disabled={ i >= at } aria-current={ i === at ? 'step' : undefined } onClick={ () => go( i ) }>{ i < at && <Icon name="check" size={ 16 } /> }{ s.title }</button>
						</li>
					) ) }
				</ol>
				<p>{ sprintf( __( 'Step %1$d of %2$d', 'liberonda-privacy' ), at + 1, steps.length ) }</p>
			</nav>
			<div className="lbp-ui-s-step" ref={ top } tabIndex={ -1 } role="group" aria-label={ step.title }>
				{ ( step.id === 'read' || scan.state === 'running' ) && (
					// Kept alive off screen: its frames must finish reading.
					<div key="read" className={ step.id === 'read' ? '' : 'lbp-ui-s-away' } inert={ step.id === 'read' ? undefined : '' }><Reading data={ data } scan={ scan } nav={ nav } /></div>
				) }
				{ step.id === 'look' && <Look preset={ preset } setPreset={ setPreset } done={ data.progress.status === 'done' } nav={ nav } /> }
				{ step.id === 'finish' && <Finish data={ data } nav={ nav } scan={ scan } onApplied={ ( r ) => {
					setResult( r );
					window.scrollTo( 0, 0 );
				} } /> }
				{ ! [ 'read', 'look', 'finish' ].includes( step.id ) && <Ask key={ step.id } step={ step } questions={ questions.filter( ( q ) => q.step === step.id ) } answers={ answers } answer={ answer } touched={ touched } nav={ nav } profile={ data.profile } /> }
			</div>
		</Fragment>
	);
}

const Buttons = ( { nav, label, onNext, extra, disabled } ) => (
	<div className="lbp-ui-s-step__go">
		<Button kind="primary" onClick={ onNext } busy={ nav.saving } disabled={ disabled }>{ label || __( 'Continue', 'liberonda-privacy' ) }</Button>
		{ nav.back && <Button kind="ghost" onClick={ nav.back } disabled={ nav.saving }>{ __( 'Back', 'liberonda-privacy' ) }</Button> }
		{ extra }
	</div>
);

/* First screen: what the site says about itself */

const join = ( list ) => {
	try {
		return new Intl.ListFormat( document.documentElement.lang || 'en' ).format( list );
	} catch ( e ) {
		return list.join( ', ' );
	}
};

const CATEGORY = () => ( {
	necessary: __( 'needed by the site, always on', 'liberonda-privacy' ),
	functional: __( 'will wait for consent', 'liberonda-privacy' ),
	analytics: __( 'statistics, will wait for consent', 'liberonda-privacy' ),
	marketing: __( 'marketing, will wait for consent', 'liberonda-privacy' ),
} );

// Turn "Text with %s" into text and highlighted facts.
const Fact = ( { text, children, plain } ) => {
	const [ before, after ] = text.split( '%s' );
	return <Fragment>{ before }{ plain ? <strong>{ children }</strong> : <Mark>{ children }</Mark> }{ after }</Fragment>;
};

function findings( { profile: p, detected: d } ) {
	const out = [];
	const group = ( name ) => d.integrations.filter( ( i ) => i.group === name && i.key !== 'custom' );
	const where = [ p.address, [ p.postcode, p.city ].filter( Boolean ).join( ' ' ) ].filter( Boolean ).join( ', ' );
	out.push( { icon: 'user', body: <Fact text={ __( 'The site belongs to %s', 'liberonda-privacy' ) }>{ p.company + ( where ? `, ${ where }` : '' ) }</Fact> } );
	if ( d.woocommerce ) {
		const pays = d.woocommerce.gateways;
		out.push( { icon: 'cart', body: <Fact text={ __( 'You sell with %s', 'liberonda-privacy' ) }>WooCommerce</Fact>, note: pays.length ? sprintf( __( 'Customers pay by: %s.', 'liberonda-privacy' ), join( pays ) ) : __( 'No payment method is active yet.', 'liberonda-privacy' ) } );
	}
	const forms = group( 'forms' );
	const count = forms.reduce( ( n, i ) => n + i.forms.length, 0 );
	if ( forms.length ) {
		out.push( { icon: 'form', body: <Fact text={ __( 'People write to you through %s', 'liberonda-privacy' ) }>{ count ? sprintf( _n( '%d form', '%d forms', count, 'liberonda-privacy' ), count ) : __( 'your forms', 'liberonda-privacy' ) }</Fact>, note: join( forms.map( ( i ) => i.name ) ) } );
	}
	const news = group( 'newsletter' );
	if ( news.length ) {
		out.push( { icon: 'mail', body: <Fact plain text={ __( 'You collect subscribers with %s', 'liberonda-privacy' ) }>{ join( news.map( ( i ) => i.name ) ) }</Fact> } );
	}
	const pages = Object.values( d.pages );
	out.push( pages.length
		? { icon: 'doc', body: <Fact plain text={ __( 'These pages already exist: %s', 'liberonda-privacy' ) }>{ join( pages.map( ( x ) => x.title ) ) }</Fact>, note: __( 'You decide later whether to keep them.', 'liberonda-privacy' ) }
		: { icon: 'doc', body: __( 'There are no legal pages yet. We will write them.', 'liberonda-privacy' ) } );
	return out;
}

function Reading( { data, scan, nav } ) {
	const known = useMemo( () => findings( data ), [ data ] );
	const [ shown, setShown ] = useState( scan.state === 'idle' && data.progress.last_scan ? 99 : 0 );
	useEffect( () => {
		if ( shown < known.length ) {
			const t = setTimeout( () => setShown( shown + 1 ), shown ? 650 : 250 );
			return () => clearTimeout( t );
		}
	}, [ shown, known.length ] );

	const running = scan.state === 'running';
	// Reading contacts outside services, so the owner starts it.
	const fresh = scan.state === 'idle' && ! data.progress.last_scan;
	const over = ! running && ! fresh && scan.state !== 'failed';
	const services = running ? scan.services : knownServices( data );
	const optional = services.filter( ( s ) => s.category !== 'necessary' );
	const first = scan.now[ 0 ];
	return (
		<div className="lbp-ui-s-read">
			<div className="lbp-ui-s-read__text">
				<h1>{ running ? __( 'We are reading your site', 'liberonda-privacy' ) : fresh ? __( 'Your site today', 'liberonda-privacy' ) : __( 'This is what we found', 'liberonda-privacy' ) }</h1>
				<p className="lbp-ui-s-step__intro">{ __( 'Then we only ask what cannot be seen from here. What is highlighted was filled in for you, and you can correct it.', 'liberonda-privacy' ) }</p>
				<ul className="lbp-ui-s-found">
					{ known.slice( 0, shown ).map( ( f, i ) => (
						<li key={ i }>
							<Icon name={ f.icon } />
							<div>{ f.body }{ f.note && <small>{ f.note }</small> }</div>
						</li>
					) ) }
					{ ! fresh && shown >= known.length && ( over || services.length > 0 ) && (
						<li key="services">
							<Icon name="cookie" />
							<div>
								{ optional.length
									? <Fact text={ __( 'Visitors must agree before these can run: %s', 'liberonda-privacy' ) }>{ sprintf( _n( '%d service', '%d services', optional.length, 'liberonda-privacy' ), optional.length ) }</Fact>
									: running ? __( 'These tools are at work on your pages', 'liberonda-privacy' ) : __( 'Nothing on your site needs permission to run. Visitors will see no banner until you add something that does.', 'liberonda-privacy' ) }
								<ServiceList services={ services } />
							</div>
						</li>
					) }
				</ul>
				{ scan.state === 'failed' && <Notice tone="warn" action={ <Button small onClick={ scan.start }>{ __( 'Try again', 'liberonda-privacy' ) }</Button> }>{ __( 'We could not open all your pages. You can go on: the page “Cookies & services” can read them later.', 'liberonda-privacy' ) } { errorText( scan.error ) }</Notice> }
				{ fresh && <p className="lbp-ui-s-read__how">{ __( 'We open your main pages in this browser as for a visitor who accepts everything, so the outside services on them run and can set cookies in it. Your server also downloads a public list of cookies from GitHub.', 'liberonda-privacy' ) }</p> }
				<Buttons
					nav={ nav }
					onNext={ fresh ? scan.start : () => nav.next() }
					label={ running ? __( 'Go on while we read', 'liberonda-privacy' ) : fresh ? __( 'Read my site', 'liberonda-privacy' ) : __( 'Continue', 'liberonda-privacy' ) }
					extra={ fresh
						? <Button kind="ghost" onClick={ () => nav.next() } disabled={ nav.saving }>{ __( 'Continue', 'liberonda-privacy' ) }</Button>
						: over && <Button kind="ghost" icon="refresh" onClick={ scan.start }>{ __( 'Read the site again', 'liberonda-privacy' ) }</Button> }
				/>
			</div>
			<div className={ `lbp-ui-s-read__view${ running ? ' is-reading' : '' }` }>
				<SitePreview onFrame={ ( el ) => ( scan.windows.current[ 0 ] = el ) } url={ first && first.frame } address={ first && decodeURI( new URL( first.url ).pathname ) } title={ __( 'The page being read', 'liberonda-privacy' ) } />
				<div className="lbp-ui-s-away" aria-hidden="true">
					{ scan.now.slice( 1 ).filter( Boolean ).map( ( p, i ) => <iframe key={ p.url } ref={ ( el ) => ( scan.windows.current[ i + 1 ] = el ) } src={ p.frame } title="" tabIndex={ -1 } width="1280" height="800" /> ) }
				</div>
				<p role="status">
					{ running && ( scan.urls.length
						? sprintf( __( '%1$d of %2$d pages read', 'liberonda-privacy' ), scan.read, scan.urls.length )
						: __( 'Choosing the pages to read', 'liberonda-privacy' ) ) }
					{ scan.state === 'done' && sprintf( _n( '%d page read', '%d pages read', scan.urls.length, 'liberonda-privacy' ), scan.urls.length ) }
				</p>
				{ running && <progress max={ scan.urls.length || 1 } value={ scan.read } aria-label={ __( 'Pages read', 'liberonda-privacy' ) } /> }
			</div>
		</div>
	);
}

const knownServices = ( { detected: { services: s } } ) => [ ...s.active, ...s.suggested ].filter( ( x, i, all ) => all.findIndex( ( y ) => y.slug === x.slug ) === i );

const ServiceList = ( { services } ) => (
	<ul className="lbp-ui-s-found__services">
		{ [ ...services.filter( ( s ) => s.category !== 'necessary' ), ...services.filter( ( s ) => s.category === 'necessary' ) ].map( ( s ) => <li key={ s.slug }><strong>{ s.name }</strong> <span>{ CATEGORY()[ s.category ] }</span></li> ) }
	</ul>
);

/* One group of questions, beside the text it produces */

const TITLES = () => ( {
	business: [ __( 'Who is responsible for this site?', 'liberonda-privacy' ), __( 'The law wants visitors to know whom they are dealing with.', 'liberonda-privacy' ) ],
	data: [ __( 'How is your site used?', 'liberonda-privacy' ), __( 'Your privacy policy must describe what really happens, so we ask what cannot be seen from outside.', 'liberonda-privacy' ) ],
	marketing: [ __( 'Do you write to your customers?', 'liberonda-privacy' ), __( 'Advertising by email has its own rules. We set up the right box for you.', 'liberonda-privacy' ) ],
	shop: [ __( 'How do you sell?', 'liberonda-privacy' ), __( 'Your terms of sale and the return rules are written from these answers.', 'liberonda-privacy' ) ],
} );

function Ask( { step, questions, answers, answer, touched, nav } ) {
	const [ errors, setErrors ] = useState( {} );
	const [ open, setOpen ] = useState( ! questions.some( ( q ) => ! q.known && isVisible( q, answers ) ) );
	const box = useRef();
	const [ title, intro ] = TITLES()[ step.id ] || [ step.title, '' ];
	const visible = questions.filter( ( q ) => isVisible( q, answers ) );
	const known = visible.filter( ( q ) => q.known );
	const asked = visible.filter( ( q ) => ! q.known );

	const save = () => post( '/settings/profile', toProfile( Object.fromEntries( visible.map( ( q ) => [ q.key, answers[ q.key ] ] ) ) ) );
	const submit = ( e ) => {
		e.preventDefault();
		const wrong = {};
		visible.forEach( ( q ) => {
			if ( q.required && isEmpty( answers[ q.key ] ) ) {
				wrong[ q.key ] = __( 'This is needed for your documents.', 'liberonda-privacy' );
			} else if ( q.type === 'email' && answers[ q.key ] && ! /^\S+@\S+\.\S+$/.test( answers[ q.key ] ) ) {
				wrong[ q.key ] = __( 'Write a complete email address, such as info@example.com.', 'liberonda-privacy' );
			}
		} );
		setErrors( wrong );
		const first = Object.keys( wrong )[ 0 ];
		if ( first ) {
			setOpen( open || known.some( ( q ) => q.key === first ) );
			window.requestAnimationFrame( () => {
				const field = box.current.querySelector( `[data-key="${ first }"] :is(input, select, textarea)` );
				if ( field ) {
					field.focus();
				}
			} );
			return;
		}
		nav.next( save );
	};
	const field = ( q ) => (
		<Question
			key={ q.key }
			q={ q }
			value={ answers[ q.key ] }
			error={ errors[ q.key ] }
			found={ q.source && ! touched[ q.key ] && ! isEmpty( answers[ q.key ] ) }
			onChange={ ( v ) => {
				answer( q.key, v );
				setErrors( ( e ) => ( { ...e, [ q.key ]: undefined } ) );
			} }
		/>
	);
	return (
		<form className="lbp-ui-s-ask" onSubmit={ submit } noValidate ref={ box }>
			<div className="lbp-ui-s-ask__form">
				<h1>{ title }</h1>
				<p className="lbp-ui-s-step__intro">{ intro }</p>
				{ known.length > 0 && (
					<div className="lbp-ui-s-known">
						<p>{ open ? __( 'What we already know', 'liberonda-privacy' ) : known.filter( ( q ) => ! isEmpty( answers[ q.key ] ) ).map( ( q, i ) => (
							<Fragment key={ q.key }>
								{ i > 0 && ( q.step === 'business' ? ', ' : <br /> ) }
								{ q.step !== 'business' && q.label + ' ' }
								{ q.source && ! touched[ q.key ] ? <Mark>{ display( q, answers[ q.key ] ) }</Mark> : <strong>{ display( q, answers[ q.key ] ) }</strong> }
							</Fragment>
						) ) }</p>
						<button type="button" className="lbp-ui-link" aria-expanded={ open } onClick={ () => setOpen( ! open ) }>{ open ? __( 'Close', 'liberonda-privacy' ) : __( 'Correct', 'liberonda-privacy' ) }</button>
					</div>
				) }
				{ open && <div className="lbp-ui-s-ask__fields">{ known.map( field ) }</div> }
				<div className="lbp-ui-s-ask__fields">{ asked.map( field ) }</div>
				<div className="lbp-ui-s-step__go">
					<Button kind="primary" type="submit" busy={ nav.saving }>{ __( 'Save and continue', 'liberonda-privacy' ) }</Button>
					<Button kind="ghost" onClick={ nav.back } disabled={ nav.saving }>{ __( 'Back', 'liberonda-privacy' ) }</Button>
					<button type="button" className="lbp-ui-link" onClick={ () => nav.next( save ) }>{ __( 'Answer the rest later', 'liberonda-privacy' ) }</button>
				</div>
			</div>
			<Paper step={ step.id } a={ answers } touched={ touched } questions={ questions } />
		</form>
	);
}

function display( q, value ) {
	if ( q.type === 'country' ) {
		return countryName( value );
	}
	if ( q.options.length ) {
		return join( q.options.filter( ( o ) => [].concat( value ).includes( o.value ) ).map( ( o ) => o.label ) );
	}
	if ( q.type === 'switch' ) {
		return value ? __( 'Yes', 'liberonda-privacy' ) : __( 'No', 'liberonda-privacy' );
	}
	return String( value );
}

// How the answers will read on the public pages, while they are typed.
function Paper( { step, a, touched, questions } ) {
	const source = Object.fromEntries( questions.map( ( q ) => [ q.key, q.source ] ) );
	const options = Object.fromEntries( questions.map( ( q ) => [ q.key, q.options ] ) );
	const V = ( { k, empty, children } ) => {
		if ( isEmpty( a[ k ] ) ) {
			return <span className="lbp-ui-s-paper__blank">{ empty }</span>;
		}
		const text = children || a[ k ];
		return source[ k ] && ! touched[ k ] ? <Mark>{ text }</Mark> : <strong>{ text }</strong>;
	};
	const named = ( key ) => join( ( options[ key ] || [] ).filter( ( o ) => [].concat( a[ key ] ).includes( o.value ) ).map( ( o ) => o.label.toLowerCase() ) );
	const news = a.newsletter === 'yes';
	const goods = ( a.sells || [] ).includes( 'physical' );
	const sheets = {
		business: () => (
			<Fragment>
				<h2>{ __( 'Who is responsible for your data', 'liberonda-privacy' ) }</h2>
				<p>
					<V k="company" empty={ __( 'Official name', 'liberonda-privacy' ) } /><br />
					<V k="address" empty={ __( 'Street and number', 'liberonda-privacy' ) } /><br />
					<V k="postcode" empty={ __( 'Postcode', 'liberonda-privacy' ) } /> <V k="city" empty={ __( 'City', 'liberonda-privacy' ) } />{ a.country && <Fragment>, <V k="country">{ countryName( a.country ) }</V></Fragment> }
				</p>
				{ a.entity !== 'person' && <p>{ __( 'VAT number', 'liberonda-privacy' ) }: <V k="vat" empty="…" /></p> }
				<p>{ __( 'Write to', 'liberonda-privacy' ) } <V k="email" empty={ __( 'email address', 'liberonda-privacy' ) } />{ ! isEmpty( a.phone ) && <Fragment><br />{ __( 'Phone', 'liberonda-privacy' ) } <V k="phone" /></Fragment> }</p>
			</Fragment>
		),
		data: () => (
			<Fragment>
				<h2>{ __( 'Where your data is kept', 'liberonda-privacy' ) }</h2>
				<p>{ __( 'The site is hosted by', 'liberonda-privacy' ) } <V k="hosting_name" empty={ __( 'hosting company', 'liberonda-privacy' ) } />, { __( 'on servers in', 'liberonda-privacy' ) } <V k="hosting_country" empty={ __( 'country', 'liberonda-privacy' ) }>{ a.hosting_country && countryName( a.hosting_country ) }</V>.</p>
				{ ! isEmpty( a.activities ) && <Fragment><h2>{ __( 'We also use your data for', 'liberonda-privacy' ) }</h2><p><strong>{ named( 'activities' ) }</strong></p></Fragment> }
				{ ! isEmpty( a.situations ) && <p>{ sprintf( _n( 'One special case gets its own paragraph.', '%d special cases get their own paragraphs.', a.situations.length, 'liberonda-privacy' ), a.situations.length ) }</p> }
			</Fragment>
		),
		marketing: () => (
			<Fragment>
				<h2>{ news ? __( 'The box people will see', 'liberonda-privacy' ) : __( 'No newsletter box', 'liberonda-privacy' ) }</h2>
				{ news
					? <p className="lbp-ui-s-paper__box"><i aria-hidden="true" />{ __( 'I would like to receive news and offers by email. I can withdraw my consent at any time.', 'liberonda-privacy' ) }{ a.newsletter_tracking === 'individual' && ' ' + __( 'The emails show whether and when I open them.', 'liberonda-privacy' ) }</p>
					: <p>{ __( 'Your forms will only say what happens to the message people send you.', 'liberonda-privacy' ) }</p> }
				{ news && <p>{ __( 'It is never ticked in advance and nobody has to tick it.', 'liberonda-privacy' ) }</p> }
				{ !! a.soft_optin && <p className="lbp-ui-s-paper__box"><i aria-hidden="true" />{ __( 'I do not want emails about similar products.', 'liberonda-privacy' ) }</p> }
			</Fragment>
		),
		shop: () => (
			<Fragment>
				<h2>{ __( 'Delivery and returns', 'liberonda-privacy' ) }</h2>
				{ ! isEmpty( a.sells ) && <p>{ __( 'We sell', 'liberonda-privacy' ) } <V k="sells">{ named( 'sells' ) }</V>.</p> }
				{ goods && <p>{ __( 'Orders arrive within', 'liberonda-privacy' ) } <strong>{ sprintf( _n( '%d working day', '%d working days', a.delivery_days, 'liberonda-privacy' ), a.delivery_days ) }</strong>.</p> }
				{ a.sells_to !== 'business'
					? goods && <p>{ __( 'You can change your mind within', 'liberonda-privacy' ) } <strong>{ sprintf( _n( '%d day', '%d days', a.returns_days, 'liberonda-privacy' ), a.returns_days ) }</strong>. { a.returns_paid_by === 'seller' ? __( 'We pay for the return.', 'liberonda-privacy' ) : __( 'You pay for the return.', 'liberonda-privacy' ) }</p>
					: <p>{ __( 'Business customers have no legal right to change their mind, so your terms will not promise it.', 'liberonda-privacy' ) }</p> }
				{ ! isEmpty( a.withdrawal_exceptions ) && <p>{ __( 'These cannot be returned:', 'liberonda-privacy' ) } <strong>{ named( 'withdrawal_exceptions' ) }</strong>.</p> }
			</Fragment>
		),
	};
	return sheets[ step ] ? (
		<aside className="lbp-ui-s-paper" aria-label={ __( 'How it will read on your site', 'liberonda-privacy' ) }>
			<div>{ sheets[ step ]() }</div>
			<p className="lbp-ui-s-paper__note">{ __( 'How it will read on your site, in short', 'liberonda-privacy' ) }</p>
		</aside>
	) : null;
}

/* The banner */

const same = ( a, b ) => a && b && typeof a === 'object' ? Object.keys( b ).every( ( k ) => same( a[ k ], b[ k ] ) ) : String( a ) === String( b );

// Tiny drawing of a design: colours, corners and place on the screen.
function Sketch( { design: d } ) {
	const c = d.scheme === 'dark' ? d.colors_dark : d.colors;
	const { layout, position } = d.banner;
	const w = layout === 'bar' ? 116 : layout === 'modal' ? 62 : 52;
	const x = layout === 'bar' ? 2 : /left/.test( position ) ? 6 : /right/.test( position ) ? 114 - w : ( 120 - w ) / 2;
	const height = layout === 'bar' ? 20 : 34;
	const y = /top/.test( position ) ? ( layout === 'bar' ? 2 : 6 ) : layout === 'modal' || position === 'center' ? ( 74 - height ) / 2 : 74 - height - ( layout === 'bar' ? 2 : 6 );
	const r = Math.min( 9, d.shape.radius / 2.4 );
	const br = Math.min( 4, d.shape.button_radius / 3 );
	const b = ( w - 14 ) / 2;
	return (
		<svg viewBox="0 0 120 74" aria-hidden="true" focusable="false">
			<rect width="120" height="74" rx="4" fill="#dfe8e4" />
			<path d="M10 12h36M10 20h62M10 28h54" stroke="#c4d2cc" strokeWidth="4" strokeLinecap="round" />
			{ !! d.banner.overlay && <rect width="120" height="74" rx="4" fill="#14302a" opacity=".35" /> }
			<rect x={ x } y={ y } width={ w } height={ height } rx={ r } fill={ c.surface } stroke={ c.border } strokeWidth={ d.shape.border ? Math.min( 2, d.shape.border ) : 0 } />
			<path d={ `M${ x + 6 } ${ y + 7 }h${ w * 0.4 }` } stroke={ c.text } strokeWidth="3" strokeLinecap="round" />
			{ layout !== 'bar' && <path d={ `M${ x + 6 } ${ y + 14 }h${ w - 14 }` } stroke={ c.muted } strokeWidth="2" strokeLinecap="round" /> }
			<rect x={ layout === 'bar' ? x + w - 58 : x + 6 } y={ y + height - 12 } width={ layout === 'bar' ? 25 : b } height="7" rx={ br } fill={ c.button } />
			<rect x={ layout === 'bar' ? x + w - 31 : x + 8 + b } y={ y + height - 12 } width={ layout === 'bar' ? 25 : b } height="7" rx={ br } fill={ c.button } />
		</svg>
	);
}

function Look( { preset, setPreset, done, nav } ) {
	const state = useLoad( '/settings' );
	return <Loaded state={ state }>{ ( { values } ) => <Styles saved={ values.design } { ...{ preset, setPreset, done, nav } } /> }</Loaded>;
}

function Styles( { saved, preset, setPreset, done, nav } ) {
	const [ phone, setPhone ] = useState( window.innerWidth < 600 );
	const [ view, setView ] = useState( 'banner' );
	const list = useMemo( () => {
		const presets = window.liberondaPrivacyAdmin.presets;
		// A look the owner drew by hand must not be lost by walking through the setup.
		const own = done && ! presets.some( ( p ) => same( saved, p.design ) );
		return own ? [ { id: 'own', name: __( 'As it is now', 'liberonda-privacy' ), description: __( 'The design you already have. Nothing changes.', 'liberonda-privacy' ), design: saved }, ...presets ] : presets;
	}, [] );
	const current = list.find( ( p ) => p.id === preset ) || list.find( ( p ) => same( saved, p.design ) ) || list[ 0 ];
	const save = () => ( current.id === 'own' ? null : post( '/settings/design', current.design ) );
	return (
		<div className="lbp-ui-s-look">
			<div className="lbp-ui-s-look__side">
				<h1>{ __( 'How should the banner look?', 'liberonda-privacy' ) }</h1>
				<p className="lbp-ui-s-step__intro">{ __( 'Pick a starting point. Colours, texts and position can all be changed later.', 'liberonda-privacy' ) }</p>
				<Choice tiles label={ __( 'Style', 'liberonda-privacy' ) } value={ current.id } onChange={ setPreset } options={ list.map( ( p ) => ( { value: p.id, label: p.name, art: <Sketch design={ p.design } />, title: p.description } ) ) } />
				<p className="lbp-ui-s-look__about">{ current.description }</p>
				<Buttons nav={ nav } onNext={ () => nav.next( save ) } label={ __( 'Use this style', 'liberonda-privacy' ) } />
			</div>
			<div className="lbp-ui-s-look__view">
				<SitePreview design={ current.design } view={ view } phone={ phone } title={ __( 'Preview of the banner on your site', 'liberonda-privacy' ) } />
				<div className="lbp-ui-row">
					<Choice label={ __( 'What to show', 'liberonda-privacy' ) } value={ view } onChange={ setView } options={ [ { value: 'banner', label: __( 'First visit', 'liberonda-privacy' ) }, { value: 'preferences', label: __( 'Detailed choices', 'liberonda-privacy' ) } ] } />
					<Choice label={ __( 'Screen', 'liberonda-privacy' ) } value={ phone } onChange={ setPhone } options={ [ { value: false, icon: 'desktop', title: __( 'Computer', 'liberonda-privacy' ), label: __( 'Computer', 'liberonda-privacy' ) }, { value: true, icon: 'phone', title: __( 'Phone', 'liberonda-privacy' ), label: __( 'Phone', 'liberonda-privacy' ) } ] } />
				</div>
			</div>
		</div>
	);
}

/* Last screen: say it, then do it */

const DOCS = () => ( {
	privacy: __( 'Privacy policy', 'liberonda-privacy' ),
	cookie: __( 'Cookie policy', 'liberonda-privacy' ),
	terms: __( 'Terms and conditions of sale', 'liberonda-privacy' ),
	withdrawal: __( 'Right of withdrawal', 'liberonda-privacy' ),
} );

function Finish( { data, nav, scan, onApplied } ) {
	const docs = useLoad( '/documents' );
	const { services, integrations, pages } = data.detected;
	const suggested = services.suggested.filter( ( s ) => ! services.active.some( ( x ) => x.slug === s.slug ) );
	const asked = services.active.filter( ( s ) => s.category !== 'necessary' );
	const [ off, setOff ] = useState( [] );
	const [ banner, setBanner ] = useState( 1 );
	const [ boxes, setBoxes ] = useState( 1 );
	const [ texts, setTexts ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const place = ( loc ) => ( integrations.find( ( i ) => i.key === loc.split( ':' )[ 0 ] ) || { name: loc } ).name;
	const waiting = scan.state === 'running';
	const [ agreed, setAgreed ] = useState( false );

	const apply = async () => {
		const giveBack = holdFocus();
		setBusy( true );
		try {
			onApplied( await post( '/setup/apply', { profile: {}, choices: {
				banner: !! banner,
				consents: !! boxes,
				services: suggested.map( ( s ) => s.slug ).filter( ( s ) => ! off.includes( s ) ),
				documents: texts,
			} } ) );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
			setBusy( false );
			giveBack();
		}
	};

	return (
		<div className="lbp-ui-s-finish">
			<h1>{ __( 'This is what we are about to do', 'liberonda-privacy' ) }</h1>
			<p className="lbp-ui-s-step__intro">{ __( 'Look through the list, then put it in place. You can change every point later.', 'liberonda-privacy' ) }</p>
			<Loaded state={ docs }>
				{ ( { types, missing_labels: labels } ) => {
					const wanted = Object.entries( types ).filter( ( [ , d ] ) => d.applies );
					const missing = [ ...new Set( wanted.flatMap( ( [ , d ] ) => d.missing ) ) ];
					return (
						<Fragment>
							<ol className="lbp-ui-s-plan">
								<li>
									<h2>{ __( 'Publish your legal documents', 'liberonda-privacy' ) }</h2>
									<ul>
										{ wanted.map( ( [ type, d ] ) => {
											const page = pages[ type ];
											return (
												<li key={ type }>
													<strong>{ d.title }</strong>
													{ page && page.own_text ? (
														<Fragment>
															<p>{ sprintf( __( 'You already have the page “%s” with your own text.', 'liberonda-privacy' ), page.title ) }</p>
															<Choice label={ __( 'What to do with it', 'liberonda-privacy' ) } value={ texts[ type ] || 'keep' } onChange={ ( v ) => setTexts( setIn( texts, [ type ], v ) ) } options={ [
																{ value: 'keep', label: __( 'Keep my text', 'liberonda-privacy' ) },
																{ value: 'replace', label: __( 'Replace it', 'liberonda-privacy' ) },
																{ value: 'create', label: __( 'Make a new page', 'liberonda-privacy' ) },
															] } />
															{ texts[ type ] === 'replace' && <small>{ __( 'Your old text stays in the page history.', 'liberonda-privacy' ) }</small> }
														</Fragment>
													) : <p>{ page && page.generated ? __( 'The page is updated with your answers.', 'liberonda-privacy' ) : page ? sprintf( __( 'Goes on your page “%s”, which has no text of its own yet.', 'liberonda-privacy' ), page.title ) : __( 'A new page is created.', 'liberonda-privacy' ) }</p> }
												</li>
											);
										} ) }
									</ul>
									{ missing.length > 0 && <Notice tone="warn">{ sprintf( __( 'Still missing: %s. The documents are published anyway and we remind you in the overview.', 'liberonda-privacy' ), join( missing.map( ( k ) => labels[ k ] || k ) ) ) }</Notice> }
								</li>
								<li>
									<h2>{ __( 'Ask visitors before using cookies', 'liberonda-privacy' ) }</h2>
									<Switch label={ __( 'Show the banner on the site', 'liberonda-privacy' ) } checked={ banner } onChange={ setBanner } />
									{ waiting && <p>{ __( 'We are still reading your pages. Wait a moment to see every service.', 'liberonda-privacy' ) }</p> }
									{ ! waiting && asked.length > 0 && <p className="lbp-ui-s-plan__names">{ sprintf( _n( '%d service stays off until the visitor agrees:', '%d services stay off until the visitor agrees:', asked.length, 'liberonda-privacy' ), asked.length ) } <strong>{ join( asked.map( ( s ) => s.name ) ) }</strong>.</p> }
									{ suggested.length > 0 && (
										<div className="lbp-ui-s-plan__checks">
											{ suggested.map( ( s ) => <Check key={ s.slug } checked={ ! off.includes( s.slug ) } onChange={ ( on ) => setOff( on ? off.filter( ( x ) => x !== s.slug ) : [ ...off, s.slug ] ) } label={ <Fragment><strong>{ s.name }</strong> { CATEGORY()[ s.category ] }</Fragment> } /> ) }
										</div>
									) }
								</li>
								{ data.plan.length > 0 && (
									<li>
										<h2>{ __( 'Add the right boxes and notices to your forms', 'liberonda-privacy' ) }</h2>
										<Switch label={ __( 'Add them for me', 'liberonda-privacy' ) } checked={ boxes } onChange={ setBoxes } />
										{ !! boxes && <ul className="lbp-ui-s-plan__boxes">{ data.plan.map( ( i ) => <li key={ i.id }><strong>{ i.title }</strong><p>{ join( [ ...new Set( i.locations.map( place ) ) ] ) }</p></li> ) }</ul> }
									</li>
								) }
							</ol>
							<div className="lbp-ui-s-agree">
								<Responsibility />
								<Check checked={ agreed } onChange={ setAgreed } label={ __( 'I have understood: it is up to me to check the documents and how the site works.', 'liberonda-privacy' ) } />
							</div>
							<Buttons nav={ { ...nav, saving: busy } } onNext={ apply } disabled={ waiting || ! agreed } label={ __( 'Put everything in place', 'liberonda-privacy' ) } />
						</Fragment>
					);
				} }
			</Loaded>
		</div>
	);
}

function Result( { result } ) {
	const { setup, next } = result;
	const documents = Object.entries( result.documents );
	const failed = documents.filter( ( [ , d ] ) => d.error );
	const names = Object.fromEntries( setup.plan.map( ( i ) => [ i.id, i.title ] ) );
	const heading = useRef();
	useEffect( () => heading.current.focus(), [] );
	const copy = ( text ) => navigator.clipboard.writeText( text ).then( () => toast( __( 'Copied', 'liberonda-privacy' ) ), () => toast( __( 'Select the text and copy it by hand.', 'liberonda-privacy' ), 'error' ) );
	return (
		<div className="lbp-ui-s-result">
			<div className="lbp-ui-s-result__lead">
				<h1 ref={ heading } tabIndex={ -1 }>{ failed.length ? __( 'Almost everything is in place', 'liberonda-privacy' ) : __( 'Your site is set up', 'liberonda-privacy' ) }</h1>
				<ul className="lbp-ui-s-result__done">
					{ documents.map( ( [ type, d ] ) => (
						<li key={ type } className={ d.error ? 'is-fail' : '' }>
							<Icon name={ d.error ? 'alert' : 'check' } />
							<div>
								{ d.error ? <strong>{ DOCS()[ type ] }</strong> : <a href={ d.url } target="_blank" rel="noreferrer">{ DOCS()[ type ] }</a> }
								<span>{ d.error && <Fragment>{ d.error } <a href={ pageUrl( 'liberonda-privacy-documents' ) + '#' + type }>{ __( 'Try again from the documents page', 'liberonda-privacy' ) }</a></Fragment> }{ ! d.error && ( d.kept ? __( 'your own text, unchanged', 'liberonda-privacy' ) : d.unchanged ? __( 'already up to date', 'liberonda-privacy' ) : __( 'published', 'liberonda-privacy' ) ) }</span>
							</div>
						</li>
					) ) }
					{ result.services.length > 0 && <li><Icon name="check" /><div><a href={ pageUrl( 'liberonda-privacy-services' ) }>{ __( 'Cookies & services', 'liberonda-privacy' ) }</a><span>{ sprintf( _n( '%d service added', '%d services added', result.services.length, 'liberonda-privacy' ), result.services.length ) }</span></div></li> }
					{ result.items.length > 0 && <li><Icon name="check" /><div><a href={ pageUrl( 'liberonda-privacy-consents' ) }>{ __( 'Consent boxes', 'liberonda-privacy' ) }</a><span>{ join( result.items.map( ( id ) => names[ id ] || id ) ) }</span></div></li> }
				</ul>
				<div className="lbp-ui-s-step__go">
					<Button kind="primary" href={ pageUrl( 'liberonda-privacy' ) }>{ __( 'Go to the overview', 'liberonda-privacy' ) }</Button>
					<Button icon="external" href={ window.liberondaPrivacyAdmin.siteUrl } target="_blank" rel="noreferrer">{ __( 'Open the site', 'liberonda-privacy' ) }</Button>
				</div>
				{ next.length > 0 && (
					<section className="lbp-ui-s-result__next">
						<h2>{ __( 'One thing only you can do', 'liberonda-privacy' ) }</h2>
						{ next.map( ( n ) => (
							<div key={ n.id }>
								<h3>{ n.title }</h3>
								<p>{ n.text }</p>
								{ n.shortcode && <p><code>{ n.shortcode }</code> <Button small kind="ghost" icon="copy" onClick={ () => copy( n.shortcode ) }>{ __( 'Copy', 'liberonda-privacy' ) }</Button></p> }
								<Button small href={ n.url }>{ n.id === 'footer' ? __( 'Open the menus', 'liberonda-privacy' ) : __( 'Do it now', 'liberonda-privacy' ) }</Button>
							</div>
						) ) }
					</section>
				) }
			</div>
			<SitePreview view="banner" title={ __( 'Your site with the banner', 'liberonda-privacy' ) } />
		</div>
	);
}
