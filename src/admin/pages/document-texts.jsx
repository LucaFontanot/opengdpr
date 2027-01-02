import { h, Fragment, useState, useEffect, useRef, useMemo, __, _n, sprintf } from '../wp';
import { Button, Confirm, Notice, Text, LabelInput, SaveBar, localeName, toast } from '../ui';
import { useDraft, errorText, setIn } from '../hooks';
import { post } from '../api';

/* Every sentence of a document, in the owner's words */

const LINK = /\[([^\]]+)\]\([^)\s]+\)/g;
const FIELD = /\{([a-z_]+)\}/g;
const fieldsIn = ( text ) => [ ...new Set( [ ...text.matchAll( FIELD ) ].map( ( m ) => m[ 1 ] ) ) ];

// A sentence as visitors read it: no tags, no addresses, the fields filled in.
const readable = ( text, vars ) => text.replace( LINK, '$1' ).replace( /<[^>]+>/g, '' ).replace( FIELD, ( all, name ) => vars[ name ] || all );

export function Texts( { type, country = '', locale, data, focus, onPick, onSaved } ) {
	const { groups, texts, unused } = data.phrases;
	const current = ( list ) => Object.fromEntries( Object.entries( list ).map( ( [ id, t ] ) => [ id, t.own ?? t.text ] ) );
	const [ search, setSearch ] = useState( '' );
	const [ resetting, setResetting ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const box = useRef();
	const send = async ( body ) => {
		const next = await post( `/documents/${ type }/texts`, { locale, country, ...body } );
		onSaved( next );
		return next;
	};
	const form = useDraft( useMemo( () => current( texts ), [] ), async ( draft, base ) => {
		const changed = Object.keys( draft ).filter( ( id ) => draft[ id ] !== base[ id ] );
		const next = await send( { texts: Object.fromEntries( changed.map( ( id ) => [ id, draft[ id ].trim() === texts[ id ].text ? null : draft[ id ] ] ) ) } );
		return current( next.phrases.texts );
	} );
	const mine = Object.values( texts ).filter( ( t ) => t.own !== null ).length;
	const words = search.toLowerCase().split( /\s+/ ).filter( Boolean );
	const value = ( id ) => form.draft[ id ] ?? texts[ id ].own ?? texts[ id ].text;
	const matches = ( id ) => {
		const text = readable( value( id ), texts[ id ].vars ).toLowerCase();
		return words.every( ( w ) => text.includes( w ) );
	};

	useEffect( () => {
		if ( ! focus || ! texts[ focus.id ] ) {
			return;
		}
		// A sentence clicked in the text may not be among those found.
		if ( focus.from === 'page' ) {
			setSearch( '' );
		}
		const wait = window.requestAnimationFrame( () => {
			const all = [ ...box.current.querySelectorAll( `[data-text="${ focus.id }"]` ) ];
			const row = all.find( ( el ) => el.closest( 'details' ).dataset.group === focus.group ) || all[ 0 ];
			if ( ! row ) {
				return;
			}
			row.closest( 'details' ).open = true;
			row.scrollIntoView( { block: focus.from === 'page' ? 'start' : 'nearest' } );
			row.querySelector( 'textarea' )?.focus( { preventScroll: true } );
		} );
		return () => window.cancelAnimationFrame( wait );
	}, [ focus ] );

	const run = async ( body, message ) => {
		setBusy( true );
		try {
			const next = await send( body );
			form.reset( current( next.phrases.texts ) );
			toast( message );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		setBusy( false );
		setResetting( false );
	};

	return (
		<div className="lbp-ui-d-texts" ref={ box }>
			<p className="lbp-ui-muted">{ __( 'Every sentence of the document. Click one here or in the text to read it and change it. What you write is your responsibility.', 'liberonda-privacy' ) }</p>
			{ unused.length > 0 && (
				<Notice tone="warn">
					<p>{ sprintf( _n( '%d sentence you wrote is not in the document any more, because our text or your site changed. Check whether you still need it.', '%d sentences you wrote are not in the document any more, because our text or your site changed. Check whether you still need them.', unused.length, 'liberonda-privacy' ), unused.length ) }</p>
					{ unused.map( ( u ) => (
						<details key={ u.id } className="lbp-ui-d-unused">
							<summary>{ readable( u.own || u.text, {} ) }</summary>
							<p><strong>{ __( 'It replaced:', 'liberonda-privacy' ) }</strong> { readable( u.text, {} ) }</p>
							<Button small icon="trash" disabled={ busy } onClick={ () => run( { texts: { [ u.id ]: null } }, __( 'Text deleted', 'liberonda-privacy' ) ) }>{ __( 'Delete my text', 'liberonda-privacy' ) }</Button>
						</details>
					) ) }
				</Notice>
			) }
			<Text label={ __( 'Search in the texts', 'liberonda-privacy' ) } type="search" value={ search } onChange={ setSearch } />
			{ groups.map( ( g, i ) => {
				const ids = g.ids.filter( ( id ) => texts[ id ] && ( ! words.length || matches( id ) ) );
				const changed = ids.filter( ( id ) => value( id ) !== texts[ id ].text ).length;
				return ids.length > 0 && (
					<details key={ g.id } data-group={ g.id } open={ words.length > 0 || i === 0 }>
						<summary>
							{ g.title || __( 'Around the text', 'liberonda-privacy' ) }
							{ ! g.enabled && <small>{ __( 'switched off', 'liberonda-privacy' ) }</small> }
							{ changed > 0 && <small>{ sprintf( _n( '%d changed', '%d changed', changed, 'liberonda-privacy' ), changed ) }</small> }
						</summary>
						<ul>
							{ ids.map( ( id ) => {
								const open = focus && focus.id === id && focus.group === g.id;
								return (
									<li key={ id } data-text={ id } className={ value( id ) !== texts[ id ].text ? 'is-mine' : '' }>
										<button type="button" className="lbp-ui-d-text" aria-expanded={ !! open } onClick={ () => onPick( open ? null : { id, group: g.id, from: 'list' } ) }>
											<span>{ value( id ).trim() ? readable( value( id ), texts[ id ].vars ) : <em>{ __( 'Text removed', 'liberonda-privacy' ) }</em> }</span>
										</button>
										{ open && <Sentence about={ texts[ id ] } locale={ locale } value={ value( id ) } onChange={ ( v ) => form.setDraft( setIn( form.draft, [ id ], v ) ) } /> }
									</li>
								);
							} ) }
						</ul>
					</details>
				);
			} ) }
			{ words.length > 0 && ! groups.some( ( g ) => g.ids.some( ( id ) => texts[ id ] && matches( id ) ) ) && <p className="lbp-ui-muted lbp-ui-d-texts__none">{ __( 'No sentence contains these words.', 'liberonda-privacy' ) }</p> }
			{ mine > 0 && <Button kind="ghost" icon="undo" onClick={ () => setResetting( true ) }>{ __( 'Go back to our texts', 'liberonda-privacy' ) }</Button> }
			{ resetting && (
				<Confirm title={ __( 'Go back to our texts?', 'liberonda-privacy' ) } action={ __( 'Delete my sentences', 'liberonda-privacy' ) } busy={ busy } onClose={ () => setResetting( false ) } onConfirm={ () => run( { reset: true }, __( 'Document updated', 'liberonda-privacy' ) ) }>
					<p>{ sprintf( __( 'All the sentences you changed in this document are deleted, in %s. The sections you added stay.', 'liberonda-privacy' ), localeName( locale ) ) }</p>
				</Confirm>
			) }
			<SaveBar dirty={ form.dirty } saving={ form.saving } onSave={ form.save } onDiscard={ form.discard } />
		</div>
	);
}

function Sentence( { about, locale, value, onChange } ) {
	const { text, vars, times, law, head, plain } = about;
	const lost = value.trim() ? fieldsIn( text ).filter( ( name ) => ! fieldsIn( value ).includes( name ) ) : [];
	const own = fieldsIn( text );
	// The fields of this sentence first, then those that every sentence can use.
	const fields = [ ...own, ...Object.keys( vars ).filter( ( name ) => ! own.includes( name ) ) ].map( ( name ) => [ name, vars[ name ] ] );
	return (
		<div className="lbp-ui-d-sentence">
			{ law && <Notice tone="warn">{ __( 'This wording is set by law. If you change it, you can no longer say that you gave the official text.', 'liberonda-privacy' ) }</Notice> }
			<LabelInput
				label={ sprintf( __( 'Text in %s', 'liberonda-privacy' ), localeName( locale ) ) }
				help={ head || plain ? '' : __( 'For bold, write <strong>word</strong>.', 'liberonda-privacy' ) }
				rows={ Math.min( 14, Math.max( 2, Math.ceil( value.length / 38 ) + 1 ) ) }
				links={ ! head && ! plain }
				fields={ fields }
				value={ value }
				onChange={ onChange }
			/>
			{ lost.length > 0 && <p className="lbp-ui-d-sentence__lost">{ sprintf( __( 'You removed %s. From now on that detail is up to you: it no longer follows your settings.', 'liberonda-privacy' ), lost.map( ( name ) => `{${ name }}` ).join( ', ' ) ) }</p> }
			{ times > 1 && <p className="lbp-ui-muted">{ sprintf( _n( 'This text appears %d time in the document and changes everywhere.', 'This text appears %d times in the document and changes everywhere.', times, 'liberonda-privacy' ), times ) }</p> }
			{ value !== text && (
				<div className="lbp-ui-d-sentence__ours">
					<strong>{ __( 'Our text', 'liberonda-privacy' ) }</strong>
					<p>{ readable( text, vars ) }</p>
				</div>
			) }
			<div className="lbp-ui-row">
				{ value !== text && <Button small icon="undo" onClick={ () => onChange( text ) }>{ __( 'Use our text', 'liberonda-privacy' ) }</Button> }
				{ ! head && value.trim() !== '' && <Button small kind="ghost" icon="trash" onClick={ () => onChange( '' ) }>{ __( 'Remove from the document', 'liberonda-privacy' ) }</Button> }
			</div>
		</div>
	);
}
