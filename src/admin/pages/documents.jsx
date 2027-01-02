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
	const [ locale, setLocale ] = useState( window.liberondaPrivacyAdmin.locales[ 0 ] );
	const edition = editions.data?.items.find( ( e ) => e.code === country );
	const locales = edition ? edition.locales : list.data?.locales;
	const now = locales && ! locales.includes( locale ) ? locales[ 0 ] : locale;
	return (
		<Page
			title={ __( 'Legal documents', 'liberonda-privacy' ) }
			intro={ __( 'Written from your details, your services and your forms. Click any sentence to change its words, or a highlighted detail to change it everywhere.', 'liberonda-privacy' ) }
			actions={ locales && <LocaleSwitch locales={ locales } value={ now } onChange={ setLocale } /> }
		>
			<Loaded state={ list } lines={ 7 }>{ ( data ) => <Library data={ data } reload={ list.reload } locale={ now } editions={ editions } country={ country } onCountry={ setCountry } /> }</Loaded>
			<Responsibility />
		</Page>
	);
}

const state = ( d ) => {
	if ( d.missing.length ) {
		return [ 'warn', sprintf( _n( '%d detail missing', '%d details missing', d.missing.length, 'liberonda-privacy' ), d.missing.length ) ];
	}
	if ( d.status === 'changed' && d.live && ! d.new_services ) {
		return [ 'info', __( 'Updated by itself', 'liberonda-privacy' ) ];
	}
	return {
		published: [ 'ok', __( 'Published', 'liberonda-privacy' ) ],
		changed: [ 'warn', __( 'Changed since published', 'liberonda-privacy' ) ],
		external: [ 'info', __( 'Your own text', 'liberonda-privacy' ) ],
		none: [ 'fail', __( 'Not published', 'liberonda-privacy' ) ],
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
			<div className="lbp-ui-d-shelf" role="tablist" aria-label={ __( 'Documents', 'liberonda-privacy' ) } onKeyDown={ onKeyDown }>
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
			{ spare.length > 0 && <p className="lbp-ui-d-spare">{ sprintf( __( 'Not needed on this site: %s. They appear here when you sell online.', 'liberonda-privacy' ), spare.map( ( [ , d ] ) => d.title ).join( ', ' ) ) }</p> }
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
		<div className="lbp-ui-d-desk">
			<div className="lbp-ui-d-main">
				<StateBar type={ type } doc={ doc } country={ name } labels={ labels } onPublish={ () => setPublishing( true ) } onEdit={ edit } />
				{ old && (
					<div className="lbp-ui-d-old">
						<span>{ sprintf( __( 'You are reading version %1$s of %2$s.', 'liberonda-privacy' ), old.version, formatDate( old.date, true ) ) } { old.intact ? __( 'It is exactly as it was saved.', 'liberonda-privacy' ) : __( 'It has been altered in the database since it was saved.', 'liberonda-privacy' ) }</span>
						<Button small onClick={ () => setOld( null ) }>{ __( 'Back to the current text', 'liberonda-privacy' ) }</Button>
					</div>
				) }
				<Loaded state={ preview } lines={ 9 }>{ ( { html } ) => <Reading html={ old ? old.html : html } text={ side === 'texts' ? text : null } onEdit={ edit } onPick={ pick } /> }</Loaded>
			</div>
			<aside className="lbp-ui-d-side" aria-label={ __( 'What the document is made of', 'liberonda-privacy' ) }>
				<Tabs label={ __( 'What the document is made of', 'liberonda-privacy' ) } value={ side } onChange={ setSide } tabs={ [
					{ id: 'details', label: __( 'Your details', 'liberonda-privacy' ), count: doc.missing.length },
					{ id: 'texts', label: __( 'Texts', 'liberonda-privacy' ) },
					{ id: 'sections', label: __( 'Sections', 'liberonda-privacy' ) },
					{ id: 'history', label: __( 'History', 'liberonda-privacy' ) },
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
		none: doc.live ? __( 'Visitors cannot read this document yet. The text is ready.', 'liberonda-privacy' ) : __( 'Customers cannot read this document yet. The text is ready.', 'liberonda-privacy' ),
		external: __( 'Your site shows a text you wrote. Below is the one we prepared: compare them and choose.', 'liberonda-privacy' ),
		published: sprintf( __( 'Version %1$s, published on %2$s. The text is up to date.', 'liberonda-privacy' ), doc.version, when ),
		changed: doc.new_services
			? sprintf( __( 'Services were added since you published it on %s. Publish the new version, so that the banner asks visitors about them too.', 'liberonda-privacy' ), when )
			: doc.live
			? sprintf( __( 'Your site has changed since you published it on %s, and the text followed by itself. Visitors already read the new one: there is nothing you have to do.', 'liberonda-privacy' ), when )
			: sprintf( __( 'The text has changed since you published it on %s. Customers still read the old one until you publish again.', 'liberonda-privacy' ), when ),
	}[ doc.status ];
	return (
		<div className="lbp-ui-d-state">
			<div>
				{ country && <h3>{ sprintf( __( 'Version for %s', 'liberonda-privacy' ), country ) }</h3> }
				<p>{ text }</p>
				{ doc.missing.length > 0 && (
					<p className="lbp-ui-d-state__missing">
						{ __( 'Still missing:', 'liberonda-privacy' ) }{ ' ' }
						{ doc.missing.map( ( k, i ) => <Fragment key={ k }>{ i > 0 && ', ' }<button type="button" className="lbp-ui-link" onClick={ () => onEdit( k ) }>{ labels[ k ] || k }</button></Fragment> ) }
					</p>
				) }
			</div>
			<div className="lbp-ui-row">
				{ doc.url && <Button kind="ghost" icon="external" href={ doc.url } target="_blank" rel="noreferrer">{ __( 'Open the page', 'liberonda-privacy' ) }</Button> }
				{ doc.status !== 'published' && <Button kind={ doc.status === 'changed' && doc.live && ! doc.new_services ? undefined : 'primary' } onClick={ onPublish }>{ { external: __( 'Use our text', 'liberonda-privacy' ), changed: __( 'Publish new version', 'liberonda-privacy' ), none: __( 'Publish', 'liberonda-privacy' ) }[ doc.status ] }</Button> }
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
		b.className = 'lbp-ui-mark lbp-ui-d-fact';
		b.textContent = span.textContent;
		b.title = __( 'Comes from your details. Click to change it.', 'liberonda-privacy' );
		b.addEventListener( 'click', () => onEdit( span.dataset.fact ) );
		( link || span ).replaceWith( b );
	} );
}

// A removed text keeps a mark in the preview, so that it can be found and put back.
function markRemoved( root ) {
	root.querySelectorAll( '[data-phrase]:empty' ).forEach( ( span ) => {
		span.className = 'lbp-ui-d-removed';
		span.textContent = __( 'Text removed', 'liberonda-privacy' );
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
			if ( span && ! e.target.closest( '.lbp-ui-d-fact' ) && window.getSelection().isCollapsed ) {
				const title = span.closest( 'section' )?.getAttribute( 'aria-labelledby' ) || '';
				onPick( { id: span.dataset.phrase, group: title.replace( /^lbp-[a-z]+-/, '' ), from: 'page' } );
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
	return <div className="lbp-ui-d-paper" ref={ ref } tabIndex={ 0 } role="region" aria-label={ __( 'Text of the document', 'liberonda-privacy' ) } onClick={ onClick } />;
}

/* The facts the text is made of */

const GROUPS = {
	privacy: [ 'business', 'data', 'marketing', 'more' ],
	cookie: [ 'business' ],
	terms: [ 'business', 'shop', 'more' ],
	withdrawal: [ 'business', 'shop' ],
};
const groupTitle = ( id ) => ( {
	business: __( 'Who you are', 'liberonda-privacy' ),
	data: __( 'How the site is used', 'liberonda-privacy' ),
	marketing: __( 'News and offers', 'liberonda-privacy' ),
	shop: __( 'How you sell', 'liberonda-privacy' ),
	more: __( 'Special cases', 'liberonda-privacy' ),
}[ id ] );

const PERIODS = () => ( {
	contact: __( 'Messages from forms', 'liberonda-privacy' ),
	orders: __( 'Orders and invoices', 'liberonda-privacy' ),
	account: __( 'Unused customer accounts', 'liberonda-privacy' ),
	bookings: __( 'Bookings', 'liberonda-privacy' ),
	jobs: __( 'Job applications', 'liberonda-privacy' ),
	logs: __( 'Technical logs', 'liberonda-privacy' ),
	requests: __( 'Privacy requests', 'liberonda-privacy' ),
} );

// Facts that the guided setup does not ask, or not in this document.
const extraQuestion = ( key, label, value, required ) => ( { key, label: label.charAt( 0 ).toUpperCase() + label.slice( 1 ), type: Array.isArray( value ) ? 'list' : 'text', help: Array.isArray( value ) ? __( 'One for each line.', 'liberonda-privacy' ) : '', options: [], required, source: '' } );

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
		<div className="lbp-ui-d-details" ref={ box }>
			{ wanted.length > 0 && (
				<section className="lbp-ui-d-wanted">
					<h3>{ __( 'Still missing', 'liberonda-privacy' ) }</h3>
					{ wanted.map( field ) }
				</section>
			) }
			{ single && (
				<section className="lbp-ui-d-single">
					<h3>{ __( 'From the text', 'liberonda-privacy' ) }</h3>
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
					<summary>{ __( 'How long you keep data', 'liberonda-privacy' ) }</summary>
					<div>
						<p className="lbp-ui-muted">{ __( 'In months. Leave a field empty to use the usual period.', 'liberonda-privacy' ) }</p>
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
			toast( __( 'Document updated', 'liberonda-privacy' ) );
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
		<div className="lbp-ui-d-sections">
			<p className="lbp-ui-muted">{ __( 'Drag to change the order. Add your own words to a section, or a new section.', 'liberonda-privacy' ) }</p>
			{ warnings.map( ( w ) => <Notice key={ w.id } tone="warn">{ w.text }</Notice> ) }
			<Sortable
				label={ __( 'Sections of the document', 'liberonda-privacy' ) }
				items={ items }
				getKey={ ( s ) => s.id }
				onChange={ change }
				render={ ( s ) => (
					<div className={ `lbp-ui-d-section${ s.enabled ? '' : ' is-off' }` }>
						<span>{ s.title }{ s.custom && ! s.own && <small>{ __( 'with your text', 'liberonda-privacy' ) }</small> }{ s.own && <small>{ __( 'your section', 'liberonda-privacy' ) }</small> }</span>
						<Button small kind="ghost" icon="edit" aria-label={ sprintf( __( 'Write in “%s”', 'liberonda-privacy' ), s.title ) } onClick={ () => setEditing( s ) } />
						<Button small kind="ghost" icon={ s.enabled ? 'eye' : 'eyeoff' } aria-pressed={ s.enabled } aria-label={ sprintf( __( 'Show “%s”', 'liberonda-privacy' ), s.title ) } onClick={ () => change( items.map( ( x ) => ( x.id === s.id ? { ...x, enabled: ! x.enabled } : x ) ) ) } />
					</div>
				) }
			/>
			<Button icon="plus" onClick={ () => setEditing( { id: 'custom-' + Date.now().toString( 36 ), title: '', custom: '', own: true, fresh: true } ) }>{ __( 'Add a section', 'liberonda-privacy' ) }</Button>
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
			title={ section.fresh ? __( 'New section', 'liberonda-privacy' ) : section.title }
			onClose={ onClose }
			footer={
				<Fragment>
					{ ! section.fresh && section.custom && <Button kind="ghost" icon="trash" onClick={ () => save( { text: '' } ) } disabled={ busy }>{ section.own ? __( 'Delete section', 'liberonda-privacy' ) : __( 'Delete my text', 'liberonda-privacy' ) }</Button> }
					<Button onClick={ onClose }>{ __( 'Cancel', 'liberonda-privacy' ) }</Button>
					<Button kind="primary" busy={ busy } disabled={ ! text.trim() || ( section.own && ! title.trim() ) } onClick={ () => save( { title, text } ) }>{ __( 'Save text', 'liberonda-privacy' ) }</Button>
				</Fragment>
			}
		>
			<div className="lbp-ui-stack">
				{ ! section.own && <p className="lbp-ui-muted">{ __( 'Your words are added at the end of this section. To change the sentences that are already there, use “Texts”.', 'liberonda-privacy' ) }</p> }
				{ section.own && <Text label={ __( 'Title', 'liberonda-privacy' ) } value={ title } onChange={ setTitle } /> }
				<LabelInput rows={ 8 } label={ sprintf( __( 'Text in %s', 'liberonda-privacy' ), localeName( locale ) ) } help={ __( 'Leave an empty line between paragraphs. Start a line with a dash to make a list.', 'liberonda-privacy' ) } value={ text } onChange={ setText } />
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
					return <p className="lbp-ui-muted">{ __( 'No version yet. Each time you publish, the exact text is kept here, so you can always show what a visitor agreed to.', 'liberonda-privacy' ) }</p>;
				}
				return (
					<ol className="lbp-ui-d-history">
						{ list.map( ( v ) => (
							<li key={ v.id } className={ current && current.id === v.id ? 'is-now' : '' }>
								<div>
									<strong>{ sprintf( __( 'Version %s', 'liberonda-privacy' ), v.version ) }</strong>
									<span>{ formatDate( v.date, true ) }{ v.author && ', ' + v.author }</span>
									<p>{ v.automatic ? __( 'Updated by itself after a change in the site.', 'liberonda-privacy' ) : v.reason }</p>
									<Changes changes={ v.changes } />
								</div>
								<Button small kind="ghost" busy={ busy === v.id } onClick={ () => read( v ) } aria-label={ sprintf( __( 'Read version %s', 'liberonda-privacy' ), v.version ) }>{ __( 'Read', 'liberonda-privacy' ) }</Button>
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
	const rows = changes ? [ [ __( 'Added', 'liberonda-privacy' ), changes.added ], [ __( 'Changed', 'liberonda-privacy' ), changes.changed ], [ __( 'Removed', 'liberonda-privacy' ), changes.removed ] ].filter( ( [ , list ] ) => list.length ) : [];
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
		privacy: __( 'Visitors read the new version from now on. Nobody has to accept anything again.', 'liberonda-privacy' ),
		cookie: __( 'If new services or purposes were added, the banner asks every visitor again: an earlier yes does not cover them. Otherwise their choice stays.', 'liberonda-privacy' ),
		terms: __( 'New orders follow the new terms. Orders already placed keep the version accepted then.', 'liberonda-privacy' ),
		withdrawal: __( 'New orders follow the new rules. Orders already placed keep the version shown then.', 'liberonda-privacy' ),
	}[ type ];

	const first = {
		privacy: __( 'The banner, the forms and the checkout link to this page from now on.', 'liberonda-privacy' ),
		cookie: __( 'The banner links to this page from now on.', 'liberonda-privacy' ),
		terms: __( 'The checkout links to this page from now on.', 'liberonda-privacy' ),
		withdrawal: __( 'Customers can read how to return what they bought.', 'liberonda-privacy' ),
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
			<Modal title={ __( 'Published', 'liberonda-privacy' ) } onClose={ onClose } size="small" footer={ <Fragment><Button icon="external" href={ done.url } target="_blank" rel="noreferrer">{ __( 'Open the page', 'liberonda-privacy' ) }</Button><Button kind="primary" onClick={ onClose }>{ __( 'Done', 'liberonda-privacy' ) }</Button></Fragment> }>
				<div className="lbp-ui-stack">
					<p>{ done.message || sprintf( __( 'Version %s is on your site.', 'liberonda-privacy' ), done.version ) }</p>
					<div className="lbp-ui-d-changes"><Changes changes={ done.changes } /></div>
				</div>
			</Modal>
		);
	}
	return (
		<Modal title={ sprintf( __( 'Publish: %s', 'liberonda-privacy' ), doc.title ) } onClose={ onClose } footer={ <Fragment><Button onClick={ onClose }>{ __( 'Cancel', 'liberonda-privacy' ) }</Button><Button kind="primary" busy={ busy } disabled={ ! replace && mode === 'existing' && ! page } onClick={ publish }>{ __( 'Publish', 'liberonda-privacy' ) }</Button></Fragment> }>
			<div className="lbp-ui-stack">
				{ doc.missing.length > 0 && <Notice tone="warn">{ sprintf( __( 'Some details are still missing: %s. You can publish now and complete them later.', 'liberonda-privacy' ), doc.missing.map( ( k ) => labels[ k ] || k ).join( ', ' ) ) }</Notice> }
				{ ! replace && (
					<Fragment>
						<Choice label={ __( 'Where should it go?', 'liberonda-privacy' ) } value={ mode } onChange={ setMode } options={ [ { value: 'create', label: __( 'On a new page', 'liberonda-privacy' ) }, { value: 'existing', label: __( 'On a page I already have', 'liberonda-privacy' ) } ] } />
						{ mode === 'existing' && (
							<Loaded state={ pages } lines={ 1 }>
								{ ( list ) => <Select label={ __( 'Page', 'liberonda-privacy' ) } help={ __( 'Our text takes the place of what the page contains. The old text stays in the page history.', 'liberonda-privacy' ) } value={ page } onChange={ setPage } options={ [ { value: '', label: __( 'Choose a page', 'liberonda-privacy' ) }, ...list.map( ( p ) => ( { value: String( p.id ), label: p.title || `#${ p.id }` } ) ) ] } /> }
							</Loaded>
						) }
					</Fragment>
				) }
				{ replace && <Area label={ __( 'What changed?', 'liberonda-privacy' ) } optional help={ __( 'For your own history, for example “New courier” or “Longer return period”.', 'liberonda-privacy' ) } value={ reason } onChange={ setReason } rows={ 2 } /> }
				<div className="lbp-ui-d-effect">
					<h3>{ __( 'What it means for visitors', 'liberonda-privacy' ) }</h3>
					<p>{ replace ? effect : [ first, __( 'Put a link in the footer as well, so that it can be reached from every page.', 'liberonda-privacy' ) ].join( ' ' ) }</p>
				</div>
				<Responsibility />
			</div>
		</Modal>
	);
}
