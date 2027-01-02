import { h, Fragment, useState, useEffect, useRef, useId, createPortal, __, sprintf } from '../wp';
import { Icon } from './icons';

export { Icon };
export { toast, Toasts } from './toast';

const cx = ( ...names ) => names.filter( Boolean ).join( ' ' );

/* Structure */

export const Page = ( { title, intro, actions, children, wide } ) => (
	<div className={ cx( 'lbp-ui-page', wide && 'lbp-ui-page--wide' ) }>
		<div className="lbp-ui-page__head">
			<div>
				<h1>{ title }</h1>
				{ intro && <p>{ intro }</p> }
			</div>
			{ actions && <div className="lbp-ui-page__actions">{ actions }</div> }
		</div>
		{ children }
	</div>
);

export const Section = ( { title, intro, actions, children, className } ) => (
	<section className={ cx( 'lbp-ui-section', className ) }>
		{ ( title || actions ) && (
			<div className="lbp-ui-section__head">
				<div>
					{ title && <h2>{ title }</h2> }
					{ intro && <p>{ intro }</p> }
				</div>
				{ actions && <div className="lbp-ui-section__actions">{ actions }</div> }
			</div>
		) }
		{ children }
	</section>
);

// The marker: something the plugin filled in and the owner should glance at.
export const Mark = ( { children, title } ) => <mark className="lbp-ui-mark" title={ title || __( 'Filled in for you. Check that it is right.', 'liberonda-privacy' ) }>{ children }</mark>;

export function Tabs( { tabs, value, onChange, label } ) {
	const refs = useRef( {} );
	// On a phone the row scrolls: bring the open tab into view without moving the page.
	const counts = tabs.map( ( t ) => t.count ).join();
	useEffect( () => {
		const show = () => {
			const tab = refs.current[ value ];
			const row = tab && tab.parentNode;
			if ( row && row.scrollWidth > row.clientWidth ) {
				row.scrollLeft = tab.offsetLeft - row.offsetLeft - ( row.clientWidth - tab.offsetWidth ) / 2;
			}
		};
		show();
		document.fonts.ready.then( show );
	}, [ value, counts ] );
	const onKeyDown = ( e ) => {
		const step = { ArrowRight: 1, ArrowLeft: -1 }[ e.key ];
		if ( ! step ) {
			return;
		}
		const i = tabs.findIndex( ( t ) => t.id === value );
		const next = tabs[ ( i + step + tabs.length ) % tabs.length ];
		onChange( next.id );
		refs.current[ next.id ].focus();
	};
	return (
		<div className="lbp-ui-tabs" role="tablist" aria-label={ label } onKeyDown={ onKeyDown }>
			{ tabs.map( ( t ) => (
				<button key={ t.id } type="button" role="tab" ref={ ( el ) => ( refs.current[ t.id ] = el ) } aria-selected={ t.id === value } tabIndex={ t.id === value ? 0 : -1 } onClick={ () => onChange( t.id ) }>
					{ t.icon && <Icon name={ t.icon } size={ 18 } /> }
					{ t.label }
					{ t.count > 0 && <span className="lbp-ui-count">{ t.count }</span> }
				</button>
			) ) }
		</div>
	);
}

// Tab state kept in the address, so tabs can be linked and survive a reload.
export function useTab( first ) {
	const read = () => window.location.hash.slice( 1 ) || first;
	const [ tab, setTab ] = useState( read );
	useEffect( () => {
		const on = () => setTab( read() );
		window.addEventListener( 'hashchange', on );
		return () => window.removeEventListener( 'hashchange', on );
	}, [] );
	return [ tab, ( id ) => ( window.location.hash = id ) ];
}

/* Actions */

export function Button( { kind = 'secondary', icon, busy, disabled, href, children, small, className, ...rest } ) {
	const cls = cx( 'lbp-ui-btn', `lbp-ui-btn--${ kind }`, small && 'lbp-ui-btn--small', ! children && 'lbp-ui-btn--icon', className );
	const inner = (
		<Fragment>
			{ busy ? <span className="lbp-ui-spin" aria-hidden="true" /> : icon && <Icon name={ icon } size={ small ? 16 : 18 } /> }
			{ children }
		</Fragment>
	);
	return href ? <a className={ cls } href={ href } { ...rest }>{ inner }</a> : <button type="button" className={ cls } { ...rest } disabled={ busy || disabled } aria-busy={ busy || undefined }>{ inner }</button>;
}

export function SaveBar( { dirty, saving, onSave, onDiscard } ) {
	if ( ! dirty && ! saving ) {
		return null;
	}
	return (
		<div className="lbp-ui-savebar" role="region" aria-label={ __( 'Unsaved changes', 'liberonda-privacy' ) }>
			<span>{ __( 'You have unsaved changes', 'liberonda-privacy' ) }</span>
			<Button kind="ghost" onClick={ onDiscard } disabled={ saving }>{ __( 'Discard', 'liberonda-privacy' ) }</Button>
			<Button kind="primary" onClick={ onSave } busy={ saving }>{ __( 'Save changes', 'liberonda-privacy' ) }</Button>
		</div>
	);
}

/* Fields */

export function Field( { label, help, error, children, inline, optional } ) {
	const id = useId();
	const describedBy = help || error ? id + '-d' : undefined;
	return (
		<div className={ cx( 'lbp-ui-field', inline && 'lbp-ui-field--inline', error && 'lbp-ui-field--error' ) }>
			<label htmlFor={ id }>
				{ label }
				{ optional && <span className="lbp-ui-field__opt">{ __( 'optional', 'liberonda-privacy' ) }</span> }
			</label>
			{ children( { id, 'aria-describedby': describedBy, 'aria-invalid': error ? true : undefined } ) }
			{ ( error || help ) && <p id={ id + '-d' } className="lbp-ui-field__help">{ error || help }</p> }
		</div>
	);
}

export const Text = ( { label, help, error, value, onChange, optional, inline, ...rest } ) => (
	<Field { ...{ label, help, error, optional, inline } }>{ ( p ) => <input className="lbp-ui-input" type="text" value={ value ?? '' } onChange={ ( e ) => onChange( e.target.value ) } { ...p } { ...rest } /> }</Field>
);

export const Area = ( { label, help, error, value, onChange, optional, rows = 3, ...rest } ) => (
	<Field { ...{ label, help, error, optional } }>{ ( p ) => <textarea className="lbp-ui-input" rows={ rows } value={ value ?? '' } onChange={ ( e ) => onChange( e.target.value ) } { ...p } { ...rest } /> }</Field>
);

export const Select = ( { label, help, value, onChange, options, inline, ...rest } ) => (
	<Field { ...{ label, help, inline } }>
		{ ( p ) => (
			<select className="lbp-ui-input lbp-ui-select" value={ value ?? '' } onChange={ ( e ) => onChange( e.target.value ) } { ...p } { ...rest }>
				{ options.map( ( o ) => <option key={ o.value } value={ o.value }>{ o.label }</option> ) }
			</select>
		) }
	</Field>
);

export function Switch( { label, help, checked, onChange, disabled } ) {
	const id = useId();
	return (
		<div className="lbp-ui-switch">
			<input type="checkbox" role="switch" id={ id } checked={ !! checked } disabled={ disabled } onChange={ ( e ) => onChange( e.target.checked ? 1 : 0 ) } aria-describedby={ help ? id + '-d' : undefined } />
			<div>
				<label htmlFor={ id }>{ label }</label>
				{ help && <p id={ id + '-d' }>{ help }</p> }
			</div>
		</div>
	);
}

export function Check( { label, checked, onChange, disabled } ) {
	return (
		<label className="lbp-ui-check">
			<input type="checkbox" checked={ !! checked } disabled={ disabled } onChange={ ( e ) => onChange( e.target.checked ) } />
			<span>{ label }</span>
		</label>
	);
}

// One choice out of a few, shown as adjacent buttons; options may carry an icon or a drawing.
export function Choice( { label, value, onChange, options, tiles, help } ) {
	const name = useId();
	return (
		<fieldset className={ cx( 'lbp-ui-choice', tiles && 'lbp-ui-choice--tiles' ) }>
			<legend>{ label }</legend>
			<div>
				{ options.map( ( o ) => (
					<label key={ o.value } className={ cx( value === o.value && 'is-on' ) } title={ o.title }>
						<input type="radio" name={ name } checked={ value === o.value } onChange={ () => onChange( o.value ) } />
						{ o.art }
						{ o.icon && <Icon name={ o.icon } size={ 18 } /> }
						{ o.label && <span>{ o.label }</span> }
						{ o.help && <small>{ o.help }</small> }
					</label>
				) ) }
			</div>
			{ help && <p className="lbp-ui-field__help">{ help }</p> }
		</fieldset>
	);
}

export function Range( { label, value, onChange, min, max, unit = 'px', zero } ) {
	return (
		<Field label={ label } inline>
			{ ( p ) => (
				<span className="lbp-ui-range">
					<input type="range" min={ min } max={ max } value={ value } onChange={ ( e ) => onChange( Number( e.target.value ) ) } style={ { '--p': ( ( value - min ) / ( max - min ) ) * 100 + '%' } } { ...p } />
					<output>{ zero && ! value ? zero : value + unit }</output>
				</span>
			) }
		</Field>
	);
}

// Colour with optional opacity, stored as #rrggbb or #rrggbbaa.
export function Color( { label, value, onChange, alpha, warning } ) {
	const solid = ( value || '#000000' ).slice( 0, 7 );
	const a = value && value.length === 9 ? Math.round( ( parseInt( value.slice( 7 ), 16 ) / 255 ) * 100 ) : 100;
	const [ typed, setTyped ] = useState( solid );
	useEffect( () => setTyped( solid ), [ solid ] );
	const emit = ( hex, pct ) => onChange( hex + ( pct < 100 ? Math.round( pct * 2.55 ).toString( 16 ).padStart( 2, '0' ) : '' ) );
	return (
		<div className={ cx( 'lbp-ui-color', warning && 'lbp-ui-color--warn' ) }>
			<label>
				<span className="lbp-ui-color__chip" style={ { '--c': value } }><input type="color" value={ solid } onChange={ ( e ) => emit( e.target.value, a ) } /></span>
				<span>{ label }</span>
			</label>
			<input
				className="lbp-ui-input lbp-ui-color__hex"
				value={ typed }
				aria-label={ sprintf( __( '%s, colour code', 'liberonda-privacy' ), label ) }
				onChange={ ( e ) => {
					setTyped( e.target.value );
					if ( /^#[0-9a-f]{6}$/i.test( e.target.value ) ) {
						emit( e.target.value.toLowerCase(), a );
					}
				} }
				onBlur={ () => setTyped( solid ) }
			/>
			{ alpha && <input type="range" min="0" max="100" value={ a } style={ { '--p': a + '%' } } onChange={ ( e ) => emit( solid, Number( e.target.value ) ) } aria-label={ sprintf( __( '%s, opacity', 'liberonda-privacy' ), label ) } /> }
			{ warning && <p className="lbp-ui-field__help">{ warning }</p> }
		</div>
	);
}

// WCAG contrast ratio between two hex colours.
export function contrast( a, b ) {
	const lum = ( hex ) => {
		const [ r, g, bl ] = [ 1, 3, 5 ].map( ( i ) => {
			const c = parseInt( ( hex || '#000000' ).slice( i, i + 2 ), 16 ) / 255;
			return c <= 0.03928 ? c / 12.92 : ( ( c + 0.055 ) / 1.055 ) ** 2.4;
		} );
		return 0.2126 * r + 0.7152 * g + 0.0722 * bl;
	};
	const [ x, y ] = [ lum( a ), lum( b ) ].sort( ( m, n ) => n - m );
	return ( x + 0.05 ) / ( y + 0.05 );
}

/* Reordering, by pointer and by keyboard */

export function Sortable( { items, getKey, onChange, render, label } ) {
	const list = useRef();
	const [ drag, setDrag ] = useState( null );
	const move = ( from, to ) => {
		if ( to < 0 || to >= items.length || from === to ) {
			return;
		}
		const next = items.slice();
		next.splice( to, 0, next.splice( from, 1 )[ 0 ] );
		onChange( next );
	};
	const start = ( e, i ) => {
		e.preventDefault();
		e.currentTarget.setPointerCapture( e.pointerId );
		setDrag( i );
	};
	const over = ( e ) => {
		if ( drag === null ) {
			return;
		}
		const rows = [ ...list.current.children ];
		const to = rows.findIndex( ( r ) => {
			const b = r.getBoundingClientRect();
			return e.clientY >= b.top && e.clientY <= b.bottom;
		} );
		if ( to !== -1 && to !== drag ) {
			// Only swap past the middle, otherwise rows of different height flicker.
			const b = rows[ to ].getBoundingClientRect();
			if ( to > drag ? e.clientY > b.top + b.height / 2 : e.clientY < b.top + b.height / 2 ) {
				move( drag, to );
				setDrag( to );
			}
		}
	};
	return (
		<ul className="lbp-ui-sortable" ref={ list } aria-label={ label }>
			{ items.map( ( item, i ) => (
				<li key={ getKey ? getKey( item ) : item } className={ cx( drag === i && 'is-dragging' ) }>
					<button
						type="button"
						className="lbp-ui-grip"
						aria-label={ sprintf( __( 'Move, position %1$d of %2$d. Use the arrow keys.', 'liberonda-privacy' ), i + 1, items.length ) }
						onPointerDown={ ( e ) => start( e, i ) }
						onPointerMove={ over }
						onPointerUp={ () => setDrag( null ) }
						onPointerCancel={ () => setDrag( null ) }
						onKeyDown={ ( e ) => {
							const step = { ArrowUp: -1, ArrowDown: 1 }[ e.key ];
							if ( step ) {
								e.preventDefault();
								move( i, i + step );
							}
						} }
					>
						<Icon name="drag" size={ 18 } />
					</button>
					<div className="lbp-ui-sortable__body">{ render( item, i ) }</div>
				</li>
			) ) }
		</ul>
	);
}

/* Overlays */

export function Modal( { title, onClose, children, footer, size } ) {
	const ref = useRef();
	useEffect( () => {
		const d = ref.current;
		d.showModal();
		return () => d.close();
	}, [] );
	return createPortal(
		<dialog
			ref={ ref }
			className={ cx( 'lbp-ui-app lbp-ui-modal', size && `lbp-ui-modal--${ size }` ) }
			aria-label={ title }
			onCancel={ ( e ) => {
				e.preventDefault();
				onClose();
			} }
			onMouseDown={ ( e ) => e.target === ref.current && onClose() }
		>
			<div className="lbp-ui-modal__in">
				<header>
					<h2>{ title }</h2>
					<Button kind="ghost" icon="close" onClick={ onClose } aria-label={ __( 'Close', 'liberonda-privacy' ) } />
				</header>
				<div className="lbp-ui-modal__body">{ children }</div>
				{ footer && <footer>{ footer }</footer> }
			</div>
		</dialog>,
		document.body
	);
}

export const Confirm = ( { title, children, action, onConfirm, onClose, busy } ) => (
	<Modal
		title={ title }
		onClose={ onClose }
		size="small"
		footer={
			<Fragment>
				<Button onClick={ onClose }>{ __( 'Cancel', 'liberonda-privacy' ) }</Button>
				<Button kind="danger" busy={ busy } onClick={ onConfirm }>{ action }</Button>
			</Fragment>
		}
	>
		{ children }
	</Modal>
);

/* Information */

export const Badge = ( { tone = 'neutral', children } ) => <span className={ `lbp-ui-badge lbp-ui-badge--${ tone }` }>{ children }</span>;

export const Notice = ( { tone = 'info', children, action } ) => (
	<div className={ `lbp-ui-notice lbp-ui-notice--${ tone }` }>
		<Icon name={ { ok: 'check', warn: 'alert', fail: 'alert' }[ tone ] || 'info' } />
		<div>{ children }</div>
		{ action }
	</div>
);

// Shown wherever the plugin says that something is in order or writes a legal text.
export const Responsibility = () => (
	<div className="lbp-ui-responsibility">
		<Icon name="info" />
		<p><strong>{ __( 'You are responsible for your site.', 'liberonda-privacy' ) }</strong> { __( 'Data protection is a serious matter. This plugin helps you, but it can make mistakes and does not give legal advice. Check the documents it writes and that everything works on your site, with the help of a lawyer when needed. The authors of the plugin are not liable for errors or for the use you make of it.', 'liberonda-privacy' ) }</p>
	</div>
);

export const Empty = ( { icon = 'doc', title, children, action } ) => (
	<div className="lbp-ui-empty">
		<Icon name={ icon } size={ 40 } />
		<h2>{ title }</h2>
		{ children && <p>{ children }</p> }
		{ action }
	</div>
);

export const Loading = ( { lines = 4 } ) => (
	<div className="lbp-ui-loading" role="status">
		<span className="screen-reader-text">{ __( 'Loading', 'liberonda-privacy' ) }</span>
		{ Array.from( { length: lines }, ( _, i ) => <i key={ i } style={ { width: 90 - i * 13 + '%' } } /> ) }
	</div>
);

// Render a useLoad() result: placeholder, error with retry, or content.
export function Loaded( { state, children, lines } ) {
	if ( state.data ) {
		return children( state.data );
	}
	if ( state.error ) {
		return <Notice tone="fail" action={ <Button small onClick={ state.reload }>{ __( 'Try again', 'liberonda-privacy' ) }</Button> }>{ state.error.message }</Notice>;
	}
	return <Loading lines={ lines } />;
}

export function Table( { columns, rows, getKey, onRow, empty } ) {
	if ( ! rows.length ) {
		return empty || null;
	}
	return (
		<div className="lbp-ui-table">
			<table>
				<thead><tr>{ columns.map( ( c ) => <th key={ c.key } style={ c.width ? { width: c.width } : null }>{ c.label }</th> ) }</tr></thead>
				<tbody>
					{ rows.map( ( r, i ) => (
						<tr key={ getKey ? getKey( r ) : i } className={ onRow ? 'is-link' : '' } onClick={ onRow ? ( e ) => ! e.target.closest( 'a,button,input,label,select' ) && onRow( r ) : undefined }>
							{ columns.map( ( c ) => <td key={ c.key } data-label={ c.label }>{ c.render ? c.render( r ) : r[ c.key ] }</td> ) }
						</tr>
					) ) }
				</tbody>
			</table>
		</div>
	);
}

export function Pager( { page, total, perPage, onChange } ) {
	const pages = Math.ceil( total / perPage );
	if ( pages < 2 ) {
		return null;
	}
	return (
		<nav className="lbp-ui-pager" aria-label={ __( 'Pages', 'liberonda-privacy' ) }>
			<Button small icon="left" disabled={ page <= 1 } onClick={ () => onChange( page - 1 ) } aria-label={ __( 'Previous page', 'liberonda-privacy' ) } />
			<span>{ sprintf( __( 'Page %1$d of %2$d', 'liberonda-privacy' ), page, pages ) }</span>
			<Button small icon="right" disabled={ page >= pages } onClick={ () => onChange( page + 1 ) } aria-label={ __( 'Next page', 'liberonda-privacy' ) } />
		</nav>
	);
}

/* Texts with links, in several languages */

export const localeName = ( locale ) => {
	try {
		const name = new Intl.DisplayNames( [ document.documentElement.lang || 'en' ], { type: 'language' } ).of( locale.replace( '_', '-' ).slice( 0, 2 ) );
		return name.charAt( 0 ).toUpperCase() + name.slice( 1 );
	} catch ( e ) {
		return locale;
	}
};

export const LocaleSwitch = ( { locales, value, onChange } ) =>
	locales.length > 1 ? <Choice label={ __( 'Language', 'liberonda-privacy' ) } value={ value } onChange={ onChange } options={ locales.map( ( l ) => ( { value: l, label: localeName( l ) } ) ) } /> : null;

// Text area for labels in the [text](target) format, with a button for each link and for each { field: value } the site fills in.
export function LabelInput( { label, help, value = '', onChange, rows = 3, links = true, fields = [] } ) {
	const ref = useRef();
	const targets = [
		[ 'privacy', __( 'privacy policy', 'liberonda-privacy' ) ],
		[ 'cookie', __( 'cookie policy', 'liberonda-privacy' ) ],
		[ 'terms', __( 'terms and conditions', 'liberonda-privacy' ) ],
	];
	// Put a text where the cursor is and select a part of it.
	const put = ( make, from, to ) => {
		const { selectionStart: s, selectionEnd: e } = ref.current;
		const text = make( value.slice( s, e ) );
		onChange( value.slice( 0, s ) + text + value.slice( e ) );
		window.requestAnimationFrame( () => {
			ref.current.focus();
			ref.current.setSelectionRange( s + from( text ), s + to( text ) );
		} );
	};
	const insert = ( target, name ) => put( ( chosen ) => `[${ chosen || name }](${ target })`, () => 1, ( text ) => text.indexOf( ']' ) );
	const fill = ( name ) => put( () => `{${ name }}`, ( text ) => text.length, ( text ) => text.length );
	return (
		<div className="lbp-ui-label">
			<Field label={ label } help={ help }>{ ( p ) => <textarea ref={ ref } className="lbp-ui-input" rows={ rows } value={ value } onChange={ ( e ) => onChange( e.target.value ) } { ...p } /> }</Field>
			{ links && (
				<div className="lbp-ui-label__links">
					<span>{ __( 'Insert a link to the', 'liberonda-privacy' ) }</span>
					{ targets.map( ( [ t, name ] ) => <button key={ t } type="button" onClick={ () => insert( t, name ) }><Icon name="link" size={ 15 } />{ name }</button> ) }
				</div>
			) }
			{ fields.length > 0 && (
				<div className="lbp-ui-label__links">
					<span>{ __( 'Filled in by the site:', 'liberonda-privacy' ) }</span>
					{ fields.map( ( [ name, sample ] ) => <button key={ name } type="button" title={ sample } onClick={ () => fill( name ) }><code>{ `{${ name }}` }</code>{ sample && <span className="lbp-ui-label__sample">{ sample }</span> }</button> ) }
				</div>
			) }
		</div>
	);
}

// The same format shown as the visitor will read it.
export const LabelView = ( { value = '' } ) => (
	<Fragment>
		{ value.split( /(\[[^\]\[]+\]\([^()\s]+\))/ ).map( ( part, i ) => {
			const m = part.match( /^\[([^\]]+)\]\(([^)]+)\)$/ );
			return m ? <span key={ i } className="lbp-ui-fakelink">{ m[ 1 ] }</span> : part;
		} ) }
	</Fragment>
);

export const formatDate = ( value, time ) => {
	if ( ! value ) {
		return '';
	}
	const d = new Date( /[TZ]/.test( value ) ? value : value.replace( ' ', 'T' ) + ( value.length > 10 ? 'Z' : '' ) );
	return d.toLocaleString( document.documentElement.lang || undefined, time ? { dateStyle: 'medium', timeStyle: 'short' } : { dateStyle: 'medium' } );
};
