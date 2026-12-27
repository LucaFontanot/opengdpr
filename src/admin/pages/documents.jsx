import { h, Fragment, useState, useEffect, useRef, useMemo, __, _n, sprintf } from '../wp';
import { Page, Button, Loaded, Responsibility, Icon, Notice, Modal, Text, Area, Select, Choice, Sortable, SaveBar, Tabs, LabelInput, LocaleSwitch, localeName, formatDate, toast, useTab } from '../ui';
import { useLoad, useDraft, errorText, setIn } from '../hooks';
import { get, post } from '../api';
import { Question, isVisible, toProfile } from './setup';
import { Texts } from './document-texts';
import { Countries, countryName } from './document-countries';

export function Documents() {
	const list = useLoad( '/documents' );
	const editions = useLoad( '/editions' );
	const [ country, setCountry ] = useState( '' );
	const [ locale, setLocale ] = useState( window.wpogAdmin.locales[ 0 ] );
	const edition = editions.data?.items.find( ( e ) => e.code === country );
	const locales = edition ? edition.locales : list.data?.locales;
	const now = locales && ! locales.includes( locale ) ? locales[ 0 ] : locale;
	return (
		<Page
			title={ __( 'Legal documents', 'opengdpr' ) }
			intro={ __( 'Written from your details, your services and your forms. Click any sentence to change its words, or a highlighted detail to change it everywhere.', 'opengdpr' ) }
			actions={ locales && <LocaleSwitch locales={ locales } value={ now } onChange={ setLocale } /> }
		>
			<Loaded state={ list } lines={ 7 }>{ ( data ) => <Library data={ data } reload={ list.reload } locale={ now } editions={ editions } country={ country } onCountry={ setCountry } /> }</Loaded>
			<Responsibility />
		</Page>
	);
}

const state = ( d ) => {
	if ( d.missing.length ) {
		return [ 'warn', sprintf( _n( '%d detail missing', '%d details missing', d.missing.length, 'opengdpr' ), d.missing.length ) ];
	}
	if ( d.status === 'changed' && d.live && ! d.new_services ) {
		return [ 'info', __( 'Updated by itself', 'opengdpr' ) ];
	}
	return {
		published: [ 'ok', __( 'Published', 'opengdpr' ) ],
		changed: [ 'warn', __( 'Changed since published', 'opengdpr' ) ],
		external: [ 'info', __( 'Your own text', 'opengdpr' ) ],
		none: [ 'fail', __( 'Not published', 'opengdpr' ) ],
	}[ d.status ];
};

function Library( { data, reload, locale, editions, country, onCountry } ) {
	const [ hash, setHash ] = useTab( 'privacy' );
	const types = Object.entries( data.types );
	const shown = types.filter( ( [ , d ] ) => d.applies );
	const spare = types.filter( ( [ , d ] ) => ! d.applies );
	const type = shown.some( ( [ id ] ) => id === hash ) ? hash : shown[ 0 ][ 0 ];
	const here = data.types[ type ].editions[ country ] ? country : '';
	const refs = useRef( {} );
	const onKeyDown = ( e ) => {
		const step = { ArrowRight: 1, ArrowLeft: -1 }[ e.key ];
		if ( step ) {
			const [ next ] = shown[ ( shown.findIndex( ( [ id ] ) => id === type ) + step + shown.length ) % shown.length ];
			setHash( next );
			refs.current[ next ].focus();
		}
	};
	return (
		<Fragment>
			<div className="og-d-shelf" role="tablist" aria-label={ __( 'Documents', 'opengdpr' ) } onKeyDown={ onKeyDown }>
				{ shown.map( ( [ id, d ] ) => {
					const [ tone, text ] = state( d );
					return (
						<button key={ id } type="button" role="tab" ref={ ( el ) => ( refs.current[ id ] = el ) } aria-selected={ id === type } tabIndex={ id === type ? 0 : -1 } onClick={ () => setHash( id ) }>
							<strong>{ d.title }</strong>
							<span className={ `is-${ tone }` }><Icon name={ { ok: 'check', info: 'info' }[ tone ] || 'alert' } size={ 16 } />{ text }</span>
						</button>
					);
				} ) }
			</div>
			{ editions.data && <Countries type={ type } doc={ data.types[ type ] } editions={ editions.data } value={ here } onChange={ onCountry } onSaved={ () => Promise.all( [ editions.reload(), reload() ] ) } /> }
			<Desk key={ type + here + locale } type={ type } country={ here } name={ here && countryName( here, editions.data.regions ) } general={ data.types[ type ] } labels={ data.missing_labels } locale={ locale } reload={ reload } />
			{ spare.length > 0 && <p className="og-d-spare">{ sprintf( __( 'Not needed on this site: %s. They appear here when you sell online.', 'opengdpr' ), spare.map( ( [ , d ] ) => d.title ).join( ', ' ) ) }</p> }
		</Fragment>
	);
}

/* One document: its text and what it is made of */

function Desk( { type, country, name, general, labels, locale, reload } ) {
	const doc = country ? { ...general, ...general.editions[ country ], url: general.editions[ country ].urls[ locale ] || '', new_services: false } : general;
	const preview = useLoad( `/documents/${ type }/preview`, { locale, country } );
	const setup = useLoad( '/setup' );
	const [ side, setSide ] = useState( 'details' );
	const [ focus, setFocus ] = useState( null );
	const [ text, setText ] = useState( null );
	const [ publishing, setPublishing ] = useState( false );
	const [ old, setOld ] = useState( null );
	const refresh = () => Promise.all( [ preview.reload(), reload() ] );
	const edit = ( key ) => {
		setSide( 'details' );
		setFocus( { key } );
	};
	const pick = ( chosen ) => {
		setSide( 'texts' );
		setText( chosen );
	};
	return (
		<div className="og-d-desk">
			<div className="og-d-main">
				<StateBar type={ type } doc={ doc } country={ name } labels={ labels } onPublish={ () => setPublishing( true ) } onEdit={ edit } />
				{ old && (
					<div className="og-d-old">
						<span>{ sprintf( __( 'You are reading version %1$s of %2$s.', 'opengdpr' ), old.version, formatDate( old.date, true ) ) } { old.intact ? __( 'It is exactly as it was saved.', 'opengdpr' ) : __( 'It has been altered in the database since it was saved.', 'opengdpr' ) }</span>
						<Button small onClick={ () => setOld( null ) }>{ __( 'Back to the current text', 'opengdpr' ) }</Button>
					</div>
				) }
				<Loaded state={ preview } lines={ 9 }>{ ( { html } ) => <Reading html={ old ? old.html : html } text={ side === 'texts' ? text : null } onEdit={ edit } onPick={ pick } /> }</Loaded>
			</div>
			<aside className="og-d-side" aria-label={ __( 'What the document is made of', 'opengdpr' ) }>
				<Tabs label={ __( 'What the document is made of', 'opengdpr' ) } value={ side } onChange={ setSide } tabs={ [
					{ id: 'details', label: __( 'Your details', 'opengdpr' ), count: doc.missing.length },
					{ id: 'texts', label: __( 'Texts', 'opengdpr' ) },
					{ id: 'sections', label: __( 'Sections', 'opengdpr' ) },
					{ id: 'history', label: __( 'History', 'opengdpr' ) },
				] } />
				{ side === 'details' && <Loaded state={ setup }>{ ( data ) => <Details type={ type } data={ data } missing={ doc.missing } labels={ { ...preview.data?.facts, ...labels } } focus={ focus } onSaved={ async () => {
					await refresh();
					setup.reload();
				} } /> }</Loaded> }
				{ side === 'texts' && <Loaded state={ preview }>{ ( data ) => <Texts type={ type } country={ country } locale={ locale } data={ data } focus={ text } onPick={ setText } onSaved={ ( next ) => {
					preview.setData( next );
					reload();
				} } /> }</Loaded> }
				{ side === 'sections' && <Loaded state={ preview }>{ ( data ) => <Sections type={ type } country={ country } locale={ locale } data={ data } onSaved={ ( next ) => {
					preview.setData( next );
					reload();
				} } /> }</Loaded> }
				{ side === 'history' && <History type={ type } country={ country } locale={ locale } doc={ doc } current={ old } onRead={ setOld } /> }
			</aside>
			{ publishing && <Publish type={ type } doc={ doc } placed={ [ 'published', 'changed' ].includes( general.status ) } labels={ labels } onClose={ () => setPublishing( false ) } onDone={ refresh } /> }
		</div>
	);
}

function StateBar( { doc, country, labels, onPublish, onEdit } ) {
	const when = formatDate( doc.published_at );
	const text = {
		none: doc.live ? __( 'Visitors cannot read this document yet. The text is ready.', 'opengdpr' ) : __( 'Customers cannot read this document yet. The text is ready.', 'opengdpr' ),
		external: __( 'Your site shows a text you wrote. Below is the one we prepared: compare them and choose.', 'opengdpr' ),
		published: sprintf( __( 'Version %1$s, published on %2$s. The text is up to date.', 'opengdpr' ), doc.version, when ),
		changed: doc.new_services
			? sprintf( __( 'Services were added since you published it on %s. Publish the new version, so that the banner asks visitors about them too.', 'opengdpr' ), when )
			: doc.live
			? sprintf( __( 'Your site has changed since you published it on %s, and the text followed by itself. Visitors already read the new one: there is nothing you have to do.', 'opengdpr' ), when )
			: sprintf( __( 'The text has changed since you published it on %s. Customers still read the old one until you publish again.', 'opengdpr' ), when ),
	}[ doc.status ];
	return (
		<div className="og-d-state">
			<div>
				{ country && <h3>{ sprintf( __( 'Version for %s', 'opengdpr' ), country ) }</h3> }
				<p>{ text }</p>
				{ doc.missing.length > 0 && (
					<p className="og-d-state__missing">
						{ __( 'Still missing:', 'opengdpr' ) }{ ' ' }
						{ doc.missing.map( ( k, i ) => <Fragment key={ k }>{ i > 0 && ', ' }<button type="button" className="og-link" onClick={ () => onEdit( k ) }>{ labels[ k ] || k }</button></Fragment> ) }
					</p>
				) }
			</div>
			<div className="og-row">
				{ doc.url && <Button kind="ghost" icon="external" href={ doc.url } target="_blank" rel="noreferrer">{ __( 'Open the page', 'opengdpr' ) }</Button> }
				{ doc.status !== 'published' && <Button kind={ doc.status === 'changed' && doc.live && ! doc.new_services ? undefined : 'primary' } onClick={ onPublish }>{ { external: __( 'Use our text', 'opengdpr' ), changed: __( 'Publish new version', 'opengdpr' ), none: __( 'Publish', 'opengdpr' ) }[ doc.status ] }</Button> }
			</div>
		</div>
	);
}

/* The text, with the owner's facts recognisable */

function markFacts( root, onEdit ) {
	root.querySelectorAll( '[data-fact]' ).forEach( ( span ) => {
		const link = span.closest( 'a' );
		if ( link && link.textContent !== span.textContent ) {
			return;
		}
		const b = document.createElement( 'button' );
		b.type = 'button';
		b.className = 'og-mark og-d-fact';
		b.textContent = span.textContent;
		b.title = __( 'Comes from your details. Click to change it.', 'opengdpr' );
		b.addEventListener( 'click', () => onEdit( span.dataset.fact ) );
		( link || span ).replaceWith( b );
	} );
}

// A removed text keeps a mark in the preview, so that it can be found and put back.
function markRemoved( root ) {
	root.querySelectorAll( '[data-phrase]:empty' ).forEach( ( span ) => {
		span.className = 'og-d-removed';
		span.textContent = __( 'Text removed', 'opengdpr' );
	} );
}

function Reading( { html, text, onEdit, onPick } ) {
	const ref = useRef();
	const edit = useRef( onEdit );
	edit.current = onEdit;
	useEffect( () => {
		// Escaped by the server, where the text is written.
		ref.current.innerHTML = html;
		markFacts( ref.current, ( key ) => edit.current( key ) );
		markRemoved( ref.current );
	}, [ html ] );
	useEffect( () => {
		const found = text ? [ ...ref.current.querySelectorAll( `[data-phrase="${ text.id }"]` ) ] : [];
		found.forEach( ( el ) => el.classList.add( 'is-open' ) );
		if ( found.length && text.from === 'list' ) {
			( found.find( ( el ) => ! el.closest( 'nav' ) ) || found[ 0 ] ).scrollIntoView( { block: 'center' } );
		}
		return () => found.forEach( ( el ) => el.classList.remove( 'is-open' ) );
	}, [ html, text ] );
	const onClick = ( e ) => {
		const a = e.target.closest( 'a' );
		if ( ! a ) {
			const span = e.target.closest( '[data-phrase]' );
			// Dragging over the text to copy it is not a click on a sentence.
			if ( span && ! e.target.closest( '.og-d-fact' ) && window.getSelection().isCollapsed ) {
				const title = span.closest( 'section' )?.getAttribute( 'aria-labelledby' ) || '';
				onPick( { id: span.dataset.phrase, group: title.replace( /^wpog-[a-z]+-/, '' ), from: 'page' } );
			}
			return;
		}
		e.preventDefault();
		const href = a.getAttribute( 'href' ) || '';
		if ( href.startsWith( '#' ) ) {
			const target = ref.current.querySelector( `[id="${ CSS.escape( href.slice( 1 ) ) }"]` );
			if ( target ) {
				target.scrollIntoView( { block: 'start' } );
				target.focus( { preventScroll: true } );
			}
		} else {
			window.open( a.href, '_blank', 'noopener' );
		}
	};
	return <div className="og-d-paper" ref={ ref } tabIndex={ 0 } role="region" aria-label={ __( 'Text of the document', 'opengdpr' ) } onClick={ onClick } />;
}

/* The facts the text is made of */

const GROUPS = {
	privacy: [ 'business', 'data', 'marketing', 'more' ],
	cookie: [ 'business' ],
	terms: [ 'business', 'shop', 'more' ],
	withdrawal: [ 'business', 'shop' ],
};
const groupTitle = ( id ) => ( {
	business: __( 'Who you are', 'opengdpr' ),
	data: __( 'How the site is used', 'opengdpr' ),
	marketing: __( 'News and offers', 'opengdpr' ),
	shop: __( 'How you sell', 'opengdpr' ),
	more: __( 'Special cases', 'opengdpr' ),
}[ id ] );

const PERIODS = () => ( {
	contact: __( 'Messages from forms', 'opengdpr' ),
	orders: __( 'Orders and invoices', 'opengdpr' ),
	account: __( 'Unused customer accounts', 'opengdpr' ),
	bookings: __( 'Bookings', 'opengdpr' ),
	jobs: __( 'Job applications', 'opengdpr' ),
	logs: __( 'Technical logs', 'opengdpr' ),
	requests: __( 'Privacy requests', 'opengdpr' ),
} );

// Facts that the guided setup does not ask, or not in this document.
const extraQuestion = ( key, label, value, required ) => ( { key, label: label.charAt( 0 ).toUpperCase() + label.slice( 1 ), type: Array.isArray( value ) ? 'list' : 'text', help: Array.isArray( value ) ? __( 'One for each line.', 'opengdpr' ) : '', options: [], required, source: '' } );

function Details( { type, data, missing, labels, focus, onSaved } ) {
	const questions = useMemo( () => {
		const known = [ ...data.questions, ...data.confirm ].filter( ( q ) => GROUPS[ type ].includes( q.step ) );
		const extra = missing.filter( ( key ) => ! known.some( ( q ) => q.key === key ) ).map( ( key ) => extraQuestion( key, labels[ key ] || key, data.profile[ key ], true ) );
		return [ ...extra, ...known ];
	}, [ data, missing ] );
	const saved = useMemo( () => ( {
		...Object.fromEntries( questions.map( ( q ) => [ q.key, q.key in data.profile ? data.profile[ q.key ] : q.value ] ) ),
		retention: Array.isArray( data.profile.retention ) ? {} : data.profile.retention,
	} ), [ data ] );
	const form = useDraft( saved, async ( draft ) => {
		await post( '/settings/profile', toProfile( draft ) );
		await onSaved();
	} );
	const box = useRef();
	const groups = GROUPS[ type ].map( ( id ) => [ id, questions.filter( ( q ) => q.step === id && ! missing.includes( q.key ) && isVisible( q, form.draft ) ) ] ).filter( ( [ , qs ] ) => qs.length );
	const wanted = questions.filter( ( q ) => missing.includes( q.key ) );
	// A fact clicked in the text always gets its field, even if it belongs to another document.
	const shown = [ ...wanted, ...groups.flatMap( ( [ , qs ] ) => qs ) ];
	const single = focus && ! shown.some( ( q ) => q.key === focus.key ) && ( [ ...data.questions, ...data.confirm ].find( ( q ) => q.key === focus.key ) || extraQuestion( focus.key, labels[ focus.key ] || focus.key, data.profile[ focus.key ], false ) );

	useEffect( () => {
		const row = focus && box.current.querySelector( `[data-key="${ focus.key }"]` );
		if ( row ) {
			const group = row.closest( 'details' );
			if ( group ) {
				group.open = true;
			}
			row.scrollIntoView( { block: 'center' } );
			row.querySelector( 'input, select, textarea' ).focus( { preventScroll: true } );
		}
	}, [ focus ] );

	const field = ( q ) => <Question key={ q.key } q={ q } value={ q.key in form.draft ? form.draft[ q.key ] : data.profile[ q.key ] } onChange={ ( v ) => form.setDraft( setIn( form.draft, [ q.key ], v ) ) } />;
	return (
		<div className="og-d-details" ref={ box }>
			{ wanted.length > 0 && (
				<section className="og-d-wanted">
					<h3>{ __( 'Still missing', 'opengdpr' ) }</h3>
					{ wanted.map( field ) }
				</section>
			) }
			{ single && (
				<section className="og-d-single">
					<h3>{ __( 'From the text', 'opengdpr' ) }</h3>
					{ field( single ) }
				</section>
			) }
			{ groups.map( ( [ id, qs ], i ) => (
				<details key={ id } open={ i === 0 && ! wanted.length }>
					<summary>{ groupTitle( id ) }</summary>
					<div>{ qs.map( field ) }</div>
				</details>
			) ) }
			{ type === 'privacy' && (
				<details>
					<summary>{ __( 'How long you keep data', 'opengdpr' ) }</summary>
					<div>
						<p className="og-muted">{ __( 'In months. Leave a field empty to use the usual period.', 'opengdpr' ) }</p>
						{ Object.entries( PERIODS() ).map( ( [ key, label ] ) => <Text key={ key } inline type="number" min="0" label={ label } value={ form.draft.retention[ key ] } onChange={ ( v ) => form.setDraft( setIn( form.draft, [ 'retention', key ], v ) ) } /> ) }
					</div>
				</details>
			) }
			<SaveBar dirty={ form.dirty } saving={ form.saving } onSave={ form.save } onDiscard={ form.discard } />
		</div>
	);
}

/* Order, sections switched off and texts of one's own */

function Sections( { type, country, locale, data, onSaved } ) {
	const [ items, setItems ] = useState( data.sections );
	const [ warnings, setWarnings ] = useState( [] );
	const [ editing, setEditing ] = useState( null );
	const timer = useRef();
	useEffect( () => setItems( data.sections ), [ data ] );
	useEffect( () => () => clearTimeout( timer.current ), [] );

	const save = async ( list, custom ) => {
		try {
			const next = await post( `/documents/${ type }/sections`, { locale, country, order: list.map( ( s ) => s.id ), disabled: list.filter( ( s ) => ! s.enabled ).map( ( s ) => s.id ), ...( custom ? { custom } : {} ) } );
			setWarnings( next.warnings );
			onSaved( next );
			toast( __( 'Document updated', 'opengdpr' ) );
			return true;
		} catch ( e ) {
			toast( errorText( e ), 'error' );
			setItems( data.sections );
			return false;
		}
	};
	const change = ( list ) => {
		setItems( list );
		// While dragging the order changes at every step; save when it settles.
		clearTimeout( timer.current );
		timer.current = setTimeout( () => save( list ), 700 );
	};
	return (
		<div className="og-d-sections">
			<p className="og-muted">{ __( 'Drag to change the order. Add your own words to a section, or a new section.', 'opengdpr' ) }</p>
			{ warnings.map( ( w ) => <Notice key={ w.id } tone="warn">{ w.text }</Notice> ) }
			<Sortable
				label={ __( 'Sections of the document', 'opengdpr' ) }
				items={ items }
				getKey={ ( s ) => s.id }
				onChange={ change }
				render={ ( s ) => (
					<div className={ `og-d-section${ s.enabled ? '' : ' is-off' }` }>
						<span>{ s.title }{ s.custom && ! s.own && <small>{ __( 'with your text', 'opengdpr' ) }</small> }{ s.own && <small>{ __( 'your section', 'opengdpr' ) }</small> }</span>
						<Button small kind="ghost" icon="edit" aria-label={ sprintf( __( 'Write in “%s”', 'opengdpr' ), s.title ) } onClick={ () => setEditing( s ) } />
						<Button small kind="ghost" icon={ s.enabled ? 'eye' : 'eyeoff' } aria-pressed={ s.enabled } aria-label={ sprintf( __( 'Show “%s”', 'opengdpr' ), s.title ) } onClick={ () => change( items.map( ( x ) => ( x.id === s.id ? { ...x, enabled: ! x.enabled } : x ) ) ) } />
					</div>
				) }
			/>
			<Button icon="plus" onClick={ () => setEditing( { id: 'custom-' + Date.now().toString( 36 ), title: '', custom: '', own: true, fresh: true } ) }>{ __( 'Add a section', 'opengdpr' ) }</Button>
			{ editing && <SectionText section={ editing } locale={ locale } onClose={ () => setEditing( null ) } onSave={ async ( value ) => {
				if ( await save( items, { [ editing.id ]: value } ) ) {
					setEditing( null );
				}
			} } /> }
		</div>
	);
}

function SectionText( { section, locale, onClose, onSave } ) {
	const [ title, setTitle ] = useState( section.title );
	const [ text, setText ] = useState( section.custom );
	const [ busy, setBusy ] = useState( false );
	const save = async ( value ) => {
		setBusy( true );
		await onSave( value );
		setBusy( false );
	};
	return (
		<Modal
			title={ section.fresh ? __( 'New section', 'opengdpr' ) : section.title }
			onClose={ onClose }
			footer={
				<Fragment>
					{ ! section.fresh && section.custom && <Button kind="ghost" icon="trash" onClick={ () => save( { text: '' } ) } disabled={ busy }>{ section.own ? __( 'Delete section', 'opengdpr' ) : __( 'Delete my text', 'opengdpr' ) }</Button> }
					<Button onClick={ onClose }>{ __( 'Cancel', 'opengdpr' ) }</Button>
					<Button kind="primary" busy={ busy } disabled={ ! text.trim() || ( section.own && ! title.trim() ) } onClick={ () => save( { title, text } ) }>{ __( 'Save text', 'opengdpr' ) }</Button>
				</Fragment>
			}
		>
			<div className="og-stack">
				{ ! section.own && <p className="og-muted">{ __( 'Your words are added at the end of this section. To change the sentences that are already there, use “Texts”.', 'opengdpr' ) }</p> }
				{ section.own && <Text label={ __( 'Title', 'opengdpr' ) } value={ title } onChange={ setTitle } /> }
				<LabelInput rows={ 8 } label={ sprintf( __( 'Text in %s', 'opengdpr' ), localeName( locale ) ) } help={ __( 'Leave an empty line between paragraphs. Start a line with a dash to make a list.', 'opengdpr' ) } value={ text } onChange={ setText } />
			</div>
		</Modal>
	);
}

/* Versions */

function History( { type, country, locale, doc, current, onRead } ) {
	const versions = useLoad( `/documents/${ type }/versions` );
	const [ busy, setBusy ] = useState( 0 );
	const previous = useRef( doc.version );
	useEffect( () => {
		if ( previous.current !== doc.version ) {
			previous.current = doc.version;
			versions.reload();
		}
	}, [ doc.version ] );
	const read = async ( v ) => {
		setBusy( v.id );
		try {
			onRead( await get( `/documents/${ type }/versions/${ v.id }` ) );
			window.scrollTo( 0, 0 );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		setBusy( 0 );
	};
	return (
		<Loaded state={ versions }>
			{ ( all ) => {
				const list = all.filter( ( v ) => v.locale === locale && v.country === country );
				if ( ! list.length ) {
					return <p className="og-muted">{ __( 'No version yet. Each time you publish, the exact text is kept here, so you can always show what a visitor agreed to.', 'opengdpr' ) }</p>;
				}
				return (
					<ol className="og-d-history">
						{ list.map( ( v ) => (
							<li key={ v.id } className={ current && current.id === v.id ? 'is-now' : '' }>
								<div>
									<strong>{ sprintf( __( 'Version %s', 'opengdpr' ), v.version ) }</strong>
									<span>{ formatDate( v.date, true ) }{ v.author && ', ' + v.author }</span>
									<p>{ v.automatic ? __( 'Updated by itself after a change in the site.', 'opengdpr' ) : v.reason }</p>
									<Changes changes={ v.changes } />
								</div>
								<Button small kind="ghost" busy={ busy === v.id } onClick={ () => read( v ) } aria-label={ sprintf( __( 'Read version %s', 'opengdpr' ), v.version ) }>{ __( 'Read', 'opengdpr' ) }</Button>
							</li>
						) ) }
					</ol>
				);
			} }
		</Loaded>
	);
}

const plain = ( html ) => new DOMParser().parseFromString( html, 'text/html' ).body.textContent;

function Changes( { changes } ) {
	const rows = changes ? [ [ __( 'Added', 'opengdpr' ), changes.added ], [ __( 'Changed', 'opengdpr' ), changes.changed ], [ __( 'Removed', 'opengdpr' ), changes.removed ] ].filter( ( [ , list ] ) => list.length ) : [];
	return rows.length ? <ul>{ rows.map( ( [ label, list ] ) => <li key={ label }>{ label }: { list.map( plain ).join( ', ' ) }</li> ) }</ul> : null;
}

/* Publishing */

function Publish( { type, doc, placed, labels, onClose, onDone } ) {
	const replace = placed;
	const [ mode, setMode ] = useState( 'create' );
	const [ page, setPage ] = useState( doc.page_id ? String( doc.page_id ) : '' );
	const [ reason, setReason ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ done, setDone ] = useState( null );
	const pages = useLoad( '/pages' );
	const effect = {
		privacy: __( 'Visitors read the new version from now on. Nobody has to accept anything again.', 'opengdpr' ),
		cookie: __( 'If new services or purposes were added, the banner asks every visitor again: an earlier yes does not cover them. Otherwise their choice stays.', 'opengdpr' ),
		terms: __( 'New orders follow the new terms. Orders already placed keep the version accepted then.', 'opengdpr' ),
		withdrawal: __( 'New orders follow the new rules. Orders already placed keep the version shown then.', 'opengdpr' ),
	}[ type ];

	const first = {
		privacy: __( 'The banner, the forms and the checkout link to this page from now on.', 'opengdpr' ),
		cookie: __( 'The banner links to this page from now on.', 'opengdpr' ),
		terms: __( 'The checkout links to this page from now on.', 'opengdpr' ),
		withdrawal: __( 'Customers can read how to return what they bought.', 'opengdpr' ),
	}[ type ];

	const publish = async () => {
		setBusy( true );
		try {
			setDone( await post( `/documents/${ type }/publish`, { reason, ...( replace ? {} : { mode, page_id: mode === 'existing' ? Number( page ) : 0 } ) } ) );
			await onDone();
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		setBusy( false );
	};

	if ( done ) {
		return (
			<Modal title={ __( 'Published', 'opengdpr' ) } onClose={ onClose } size="small" footer={ <Fragment><Button icon="external" href={ done.url } target="_blank" rel="noreferrer">{ __( 'Open the page', 'opengdpr' ) }</Button><Button kind="primary" onClick={ onClose }>{ __( 'Done', 'opengdpr' ) }</Button></Fragment> }>
				<div className="og-stack">
					<p>{ done.message || sprintf( __( 'Version %s is on your site.', 'opengdpr' ), done.version ) }</p>
					<div className="og-d-changes"><Changes changes={ done.changes } /></div>
				</div>
			</Modal>
		);
	}
	return (
		<Modal title={ sprintf( __( 'Publish: %s', 'opengdpr' ), doc.title ) } onClose={ onClose } footer={ <Fragment><Button onClick={ onClose }>{ __( 'Cancel', 'opengdpr' ) }</Button><Button kind="primary" busy={ busy } disabled={ ! replace && mode === 'existing' && ! page } onClick={ publish }>{ __( 'Publish', 'opengdpr' ) }</Button></Fragment> }>
			<div className="og-stack">
				{ doc.missing.length > 0 && <Notice tone="warn">{ sprintf( __( 'Some details are still missing: %s. You can publish now and complete them later.', 'opengdpr' ), doc.missing.map( ( k ) => labels[ k ] || k ).join( ', ' ) ) }</Notice> }
				{ ! replace && (
					<Fragment>
						<Choice label={ __( 'Where should it go?', 'opengdpr' ) } value={ mode } onChange={ setMode } options={ [ { value: 'create', label: __( 'On a new page', 'opengdpr' ) }, { value: 'existing', label: __( 'On a page I already have', 'opengdpr' ) } ] } />
						{ mode === 'existing' && (
							<Loaded state={ pages } lines={ 1 }>
								{ ( list ) => <Select label={ __( 'Page', 'opengdpr' ) } help={ __( 'Our text takes the place of what the page contains. The old text stays in the page history.', 'opengdpr' ) } value={ page } onChange={ setPage } options={ [ { value: '', label: __( 'Choose a page', 'opengdpr' ) }, ...list.map( ( p ) => ( { value: String( p.id ), label: p.title || `#${ p.id }` } ) ) ] } /> }
							</Loaded>
						) }
					</Fragment>
				) }
				{ replace && <Area label={ __( 'What changed?', 'opengdpr' ) } optional help={ __( 'For your own history, for example “New courier” or “Longer return period”.', 'opengdpr' ) } value={ reason } onChange={ setReason } rows={ 2 } /> }
				<div className="og-d-effect">
					<h3>{ __( 'What it means for visitors', 'opengdpr' ) }</h3>
					<p>{ replace ? effect : [ first, __( 'Put a link in the footer as well, so that it can be reached from every page.', 'opengdpr' ) ].join( ' ' ) }</p>
				</div>
				<Responsibility />
			</div>
		</Modal>
	);
}
