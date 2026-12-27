import { h, Fragment, useState, __, _n, sprintf } from '../wp';
import { Page, Section, Button, Choice, Select, Switch, Check, Text, Sortable, SaveBar, LabelInput, LabelView, LocaleSwitch, Loaded, Icon, Badge, Notice, Empty, Modal, Confirm, toast, localeName, useTab } from '../ui';
import { put } from '../api';
import { useLoad, useDraft, setIn, errorText } from '../hooks';

const kinds = {
	notice: { name: __( 'Information', 'opengdpr' ), help: __( 'Tells people how you use their data. Nothing to accept.', 'opengdpr' ), icon: 'info' },
	consent: { name: __( 'Permission', 'opengdpr' ), help: __( 'A free choice, such as a newsletter. Never compulsory.', 'opengdpr' ), icon: 'check' },
	agreement: { name: __( 'Agreement', 'opengdpr' ), help: __( 'Conditions someone accepts to go on, such as terms of sale.', 'opengdpr' ), icon: 'doc' },
	declaration: { name: __( 'Declaration', 'opengdpr' ), help: __( 'A fact people state about themselves, such as their age.', 'opengdpr' ), icon: 'user' },
	objection: { name: __( 'Refusal', 'opengdpr' ), help: __( 'Ticking it says no, such as “do not send me offers”. Never compulsory.', 'opengdpr' ), icon: 'close' },
};

const purposes = [
	[ 'privacy', __( 'Privacy information', 'opengdpr' ) ],
	[ 'terms', __( 'Terms and conditions', 'opengdpr' ) ],
	[ 'marketing', __( 'Newsletter and offers', 'opengdpr' ) ],
	[ 'profiling', __( 'Personalised offers', 'opengdpr' ) ],
	[ 'third_party', __( 'Sharing with partners', 'opengdpr' ) ],
	[ 'age', __( 'Age', 'opengdpr' ) ],
	[ 'special', __( 'Sensitive data (health, beliefs…)', 'opengdpr' ) ],
	[ 'custom', __( 'Something else', 'opengdpr' ) ],
];

const groupNames = {
	forms: __( 'Forms', 'opengdpr' ),
	shop: __( 'Shop', 'opengdpr' ),
	account: __( 'Registration', 'opengdpr' ),
	comments: __( 'Comments', 'opengdpr' ),
	newsletter: __( 'Newsletter forms', 'opengdpr' ),
};

const pickText = ( map, locale ) => ( map && ( map[ locale ] || Object.entries( map ).find( ( [ k, v ] ) => v && k.slice( 0, 2 ) === locale.slice( 0, 2 ) )?.[ 1 ] || Object.values( map ).find( Boolean ) ) ) || '';

const placeNames = ( item, integrations ) =>
	item.locations.map( ( loc ) => {
		const [ key, id ] = loc.split( ':' );
		const i = integrations.find( ( x ) => x.key === key );
		if ( ! i ) {
			return null;
		}
		const form = id && id !== '*' ? i.forms.find( ( f ) => f.id === id ) : null;
		return form ? `${ i.name } (${ form.title })` : i.name;
	} ).filter( Boolean );

/* Preview: the box as a visitor meets it, at the end of a form */

function Sample( { item, locale } ) {
	const [ ticked, setTicked ] = useState( false );
	const label = pickText( item.label, locale );
	const help = pickText( item.help, locale );
	return (
		<div className="og-sample" aria-label={ __( 'Preview', 'opengdpr' ) }>
			<div className="og-sample__form">
				<i /><i /><i className="is-tall" />
				<div className="og-sample__box">
					{ item.display !== 'text' && <input type="checkbox" checked={ ticked } onChange={ ( e ) => setTicked( e.target.checked ) } aria-label={ __( 'Try it', 'opengdpr' ) } /> }
					<div>
						{ label ? <LabelView value={ label } /> : <span className="og-muted">{ __( 'Write the text to see it here.', 'opengdpr' ) }</span> }
						{ item.required && <b aria-hidden="true"> *</b> }
						{ help && <small><LabelView value={ help } /></small> }
					</div>
				</div>
				<span className="og-sample__send">{ __( 'Send', 'opengdpr' ) }</span>
			</div>
			<p className="og-muted">{ __( 'The final look follows your theme. Boxes always start empty, because a box ticked in advance is not valid.', 'opengdpr' ) }</p>
		</div>
	);
}

/* Where the item appears */

function Places( { item, integrations, onChange } ) {
	const usable = integrations.filter( ( i ) => i.available );
	const has = ( loc ) => item.locations.includes( loc );
	const without = ( key ) => item.locations.filter( ( l ) => l !== key && ! l.startsWith( key + ':' ) );
	const groups = Object.keys( groupNames ).filter( ( g ) => usable.some( ( i ) => i.group === g ) );
	if ( ! usable.length ) {
		return <Empty icon="form" title={ __( 'No forms found yet', 'opengdpr' ) }>{ __( 'Install a form plugin or WooCommerce and it will be listed here.', 'opengdpr' ) }</Empty>;
	}
	return groups.map( ( g ) => (
		<div className="og-places" key={ g }>
			<h3>{ groupNames[ g ] }</h3>
			{ usable.filter( ( i ) => i.group === g ).map( ( i ) => {
				const every = has( i.key ) || has( i.key + ':*' );
				const some = i.forms.some( ( f ) => has( `${ i.key }:${ f.id }` ) );
				const multi = i.forms.length > 0;
				return (
					<div key={ i.key } className={ 'og-place' + ( every || some ? ' is-on' : '' ) }>
						<Check
							label={ multi ? sprintf( __( '%s, all forms', 'opengdpr' ), i.name ) : i.name }
							checked={ every }
							onChange={ ( on ) => onChange( on ? [ ...without( i.key ), multi ? i.key + ':*' : i.key ] : without( i.key ) ) }
						/>
						{ multi && ! every && (
							<div className="og-place__forms">
								{ i.forms.map( ( f ) => {
									const loc = `${ i.key }:${ f.id }`;
									return <Check key={ f.id } label={ f.title || sprintf( __( 'Form %s', 'opengdpr' ), f.id ) } checked={ has( loc ) } onChange={ ( on ) => onChange( on ? [ ...item.locations, loc ] : item.locations.filter( ( l ) => l !== loc ) ) } />;
								} ) }
							</div>
						) }
						{ i.note && <p className="og-muted">{ i.note }</p> }
					</div>
				);
			} ) }
		</div>
	) );
}

function Newsletter( { item, integrations, onChange } ) {
	const lists = integrations.filter( ( i ) => i.available ).flatMap( ( i ) => i.lists.map( ( l ) => ( { value: `${ i.key }|${ l.id }`, label: `${ i.name }: ${ l.title }` } ) ) );
	if ( ! lists.length ) {
		return <p className="og-muted">{ __( 'Install a newsletter plugin to add people to a mailing list when they tick this box.', 'opengdpr' ) }</p>;
	}
	const on = item.connect.map( ( c ) => `${ c.provider }|${ c.list }` );
	return (
		<div className="og-stack">
			{ lists.map( ( l ) => (
				<Check key={ l.value } label={ l.label } checked={ on.includes( l.value ) } onChange={ ( yes ) => onChange( ( yes ? [ ...on, l.value ] : on.filter( ( v ) => v !== l.value ) ).map( ( v ) => ( { provider: v.split( '|' )[ 0 ], list: v.slice( v.indexOf( '|' ) + 1 ) } ) ) ) } />
			) ) }
			<p className="og-muted">{ __( 'If they withdraw later, they are also removed from the list.', 'opengdpr' ) }</p>
		</div>
	);
}

/* Editor */

function ItemEditor( { initial, data, isNew, onSave, onClose, onDelete } ) {
	const [ locale, setLocale ] = useState( data.locales[ data.locales.length - 1 ] );
	const [ asking, setAsking ] = useState( false );
	const { draft: item, setDraft, dirty, saving, save, discard } = useDraft( initial, onSave );
	const set = ( path, v ) => setDraft( setIn( item, path, v ) );
	const setKind = ( kind ) => setDraft( { ...item, kind, required: kind === 'agreement' || kind === 'declaration' ? true : false, display: kind === 'notice' ? 'text' : 'checkbox' } );
	const shopPlaced = item.locations.some( ( l ) => l.startsWith( 'woocommerce' ) );
	const missing = data.locales.filter( ( l ) => ! item.label[ l ] );

	return (
		<Page
			title={ item.title || __( 'New item', 'opengdpr' ) }
			actions={
				<Fragment>
					<Button kind="ghost" icon="left" onClick={ onClose }>{ __( 'All items', 'opengdpr' ) }</Button>
					{ ! isNew && <Button kind="ghost" icon="trash" onClick={ () => setAsking( true ) }>{ __( 'Delete', 'opengdpr' ) }</Button> }
				</Fragment>
			}
		>
			<div className="og-item">
				<div>
					<Section title={ __( 'What is it?', 'opengdpr' ) }>
						<div className="og-stack">
							<div className="og-kinds" role="radiogroup" aria-label={ __( 'What is it?', 'opengdpr' ) }>
								{ Object.entries( kinds ).map( ( [ k, v ] ) => (
									<label key={ k } className={ item.kind === k ? 'is-on' : '' }>
										<input type="radio" name="og-kind" checked={ item.kind === k } onChange={ () => setKind( k ) } />
										<Icon name={ v.icon } />
										<b>{ v.name }</b>
										<small>{ v.help }</small>
									</label>
								) ) }
							</div>
							<div className="og-grid">
								<Text label={ __( 'Name', 'opengdpr' ) } help={ __( 'Only you see it.', 'opengdpr' ) } value={ item.title } onChange={ ( v ) => set( 'title', v ) } />
								<Select label={ __( 'Subject', 'opengdpr' ) } value={ item.purpose } onChange={ ( v ) => set( 'purpose', v ) } options={ purposes.map( ( [ value, label ] ) => ( { value, label } ) ) } />
							</div>
							{ item.kind === 'notice' && <Choice label={ __( 'Show it as', 'opengdpr' ) } value={ item.display } onChange={ ( v ) => setDraft( { ...item, display: v, required: v === 'checkbox' && item.required } ) } options={ [ { value: 'text', label: __( 'A line of text', 'opengdpr' ) }, { value: 'checkbox', label: __( 'A box to tick', 'opengdpr' ) } ] } help={ item.display === 'text' ? __( 'The usual and correct way: people only need to be told.', 'opengdpr' ) : __( 'The law does not ask for a box here, but you can use one as confirmation of reading.', 'opengdpr' ) } /> }
							{ item.kind === 'consent' && <Notice>{ __( 'People must be free to say no, so this box is never compulsory on contact forms, registration or checkout. On newsletter sign-up forms it has to be ticked, because subscribing is all they do.', 'opengdpr' ) }</Notice> }
							{ ! [ 'consent', 'objection' ].includes( item.kind ) && item.display === 'checkbox' && <Switch label={ __( 'Must be ticked to go on', 'opengdpr' ) } checked={ item.required } onChange={ ( v ) => set( 'required', !! v ) } /> }
						</div>
					</Section>

					<Section title={ __( 'What does it say?', 'opengdpr' ) } actions={ <LocaleSwitch locales={ data.locales } value={ locale } onChange={ setLocale } /> }>
						<div className="og-stack">
							{ item.edit && <Notice tone="warn">{ __( 'This text is a starting point: complete it with your own case before you use it.', 'opengdpr' ) }</Notice> }
							<LabelInput label={ __( 'Text', 'opengdpr' ) } value={ item.label[ locale ] || '' } onChange={ ( v ) => setDraft( { ...item, label: { ...item.label, [ locale ]: v } } ) } />
							<Text label={ __( 'Extra explanation', 'opengdpr' ) } optional value={ item.help[ locale ] || '' } onChange={ ( v ) => setDraft( { ...item, help: { ...item.help, [ locale ]: v } } ) } />
							{ item.required && <Text label={ __( 'Message if it is not ticked', 'opengdpr' ) } optional value={ item.error[ locale ] || '' } onChange={ ( v ) => setDraft( { ...item, error: { ...item.error, [ locale ]: v } } ) } /> }
							{ data.locales.length > 1 && missing.length > 0 && <Notice tone="warn">{ sprintf( __( 'Text missing in: %s', 'opengdpr' ), missing.map( localeName ).join( ', ' ) ) }</Notice> }
							<Choice label={ __( 'Links to your documents open', 'opengdpr' ) } value={ item.link_mode } onChange={ ( v ) => set( 'link_mode', v ) } options={ [ { value: 'tab', label: __( 'In a new tab', 'opengdpr' ) }, { value: 'modal', label: __( 'In a window on the page', 'opengdpr' ) } ] } />
						</div>
					</Section>

					<Section title={ __( 'Where does it appear?', 'opengdpr' ) } intro={ __( 'It is placed just before the send button.', 'opengdpr' ) }>
						<Places item={ item } integrations={ data.integrations } onChange={ ( v ) => set( 'locations', v ) } />
					</Section>

					<Section title={ __( 'Who sees it?', 'opengdpr' ) }>
						<div className="og-stack">
							<Choice label={ __( 'Visitors', 'opengdpr' ) } value={ item.conditions.audience } onChange={ ( v ) => set( 'conditions.audience', v ) } options={ [ { value: 'all', label: __( 'Everyone', 'opengdpr' ) }, { value: 'guest', label: __( 'Only guests', 'opengdpr' ) }, { value: 'logged', label: __( 'Only logged-in users', 'opengdpr' ) } ] } />
							{ shopPlaced && <Choice label={ __( 'Only when buying', 'opengdpr' ) } value={ item.conditions.products || 'all' } onChange={ ( v ) => set( 'conditions.products', v ) } options={ [ { value: 'all', label: __( 'Anything', 'opengdpr' ) }, { value: 'physical', label: __( 'Goods', 'opengdpr' ) }, { value: 'digital', label: __( 'Downloads', 'opengdpr' ) }, { value: 'service', label: __( 'Services', 'opengdpr' ) } ] } /> }
							{ shopPlaced && data.product_cats.length > 0 && (
								<div className="og-field">
									<span className="og-ed__label">{ __( 'Only when the cart contains', 'opengdpr' ) }</span>
									<div className="og-row">
										{ data.product_cats.map( ( c ) => <Check key={ c.id } label={ c.name } checked={ item.conditions.product_cats.includes( c.id ) } onChange={ ( on ) => set( 'conditions.product_cats', on ? [ ...item.conditions.product_cats, c.id ] : item.conditions.product_cats.filter( ( x ) => x !== c.id ) ) } /> ) }
									</div>
									<p className="og-field__help">{ __( 'None selected means any product.', 'opengdpr' ) }</p>
								</div>
							) }
							{ shopPlaced && <Countries value={ item.conditions.countries } onChange={ ( v ) => set( 'conditions.countries', v ) } /> }
						</div>
					</Section>

					<Section title={ __( 'What happens next?', 'opengdpr' ) }>
						<Switch label={ __( 'Repeat it in the confirmation e-mail', 'opengdpr' ) } help={ __( 'For orders. Useful when the law wants a copy on paper or by e-mail, as with digital content delivered at once.', 'opengdpr' ) } checked={ item.email } onChange={ ( v ) => set( 'email', !! v ) } />
					</Section>

					{ item.kind === 'consent' && <Section title={ __( 'Mailing list', 'opengdpr' ) }><Newsletter item={ item } integrations={ data.integrations } onChange={ ( v ) => set( 'connect', v ) } /></Section> }
				</div>
				<aside><Sample item={ item } locale={ locale } /></aside>
			</div>
			<SaveBar dirty={ dirty || isNew } saving={ saving } onSave={ save } onDiscard={ isNew ? onClose : discard } />
			{ asking && (
				<Confirm title={ __( 'Delete this item?', 'opengdpr' ) } action={ __( 'Delete', 'opengdpr' ) } onClose={ () => setAsking( false ) } onConfirm={ onDelete }>
					{ __( 'It disappears from every form. The proofs already collected are kept.', 'opengdpr' ) }
				</Confirm>
			) }
		</Page>
	);
}

function Countries( { value, onChange } ) {
	const [ text, setText ] = useState( value.join( ', ' ) );
	return <Text label={ __( 'Only for these countries', 'opengdpr' ) } optional help={ __( 'Two-letter codes separated by commas, for example IT, SM.', 'opengdpr' ) } value={ text } onChange={ ( v ) => { setText( v ); onChange( v.toUpperCase().split( /[^A-Z]+/ ).filter( ( c ) => c.length === 2 ) ); } } />;
}

/* List */

const blank = { id: '', title: '', kind: 'consent', purpose: 'custom', display: 'checkbox', required: false, label: {}, help: {}, error: {}, locations: [], conditions: { audience: 'all', product_cats: [], products: 'all', countries: [] }, connect: [], email: false, link_mode: 'tab', active: true, version: 1 };

function PresetPicker( { data, onPick, onClose } ) {
	const locale = document.documentElement.lang.replace( '-', '_' ) || 'en_US';
	const used = data.items.map( ( i ) => i.id );
	return (
		<Modal title={ __( 'Add an item', 'opengdpr' ) } onClose={ onClose } size="large">
			<p className="og-muted">{ __( 'Start from a ready text and change what you like, or write your own.', 'opengdpr' ) }</p>
			<div className="og-picks">
				{ data.presets.map( ( p ) => (
					<button key={ p.id } type="button" onClick={ () => onPick( { ...blank, ...p, id: used.includes( p.id ) ? '' : p.id } ) }>
						<b>{ p.title }</b>
						<Badge>{ kinds[ p.kind ].name }</Badge>
						{ p.when && <small>{ p.when }</small> }
						<span><LabelView value={ pickText( p.label, locale ) } /></span>
					</button>
				) ) }
				<button type="button" className="is-blank" onClick={ () => onPick( { ...blank } ) }>
					<Icon name="plus" size={ 26 } />
					<b>{ __( 'Write your own', 'opengdpr' ) }</b>
				</button>
			</div>
		</Modal>
	);
}

function List( { data, setData } ) {
	const [ hash, setHash ] = useTab( '' );
	const [ adding, setAdding ] = useState( null );
	const [ picking, setPicking ] = useState( false );
	const locale = document.documentElement.lang.replace( '-', '_' ) || 'en_US';

	const store = async ( items ) => {
		const result = await put( '/consents', { items } );
		setData( result );
		return result;
	};
	// Lists save at once; the previous state comes back if the site refuses.
	const quick = ( items ) => {
		setData( { ...data, items } );
		store( items ).catch( ( e ) => {
			setData( data );
			toast( errorText( e ), 'error' );
		} );
	};

	const editing = adding || data.items.find( ( i ) => i.id === hash );
	if ( editing ) {
		return (
			<ItemEditor
				key={ adding ? 'new' : editing.id }
				initial={ editing }
				isNew={ !! adding }
				data={ data }
				onClose={ () => { setAdding( null ); setHash( '' ); } }
				onDelete={ () => store( data.items.filter( ( i ) => i.id !== editing.id ) ).then( () => setHash( '' ), ( e ) => toast( errorText( e ), 'error' ) ) }
				onSave={ async ( item ) => {
					const titled = { ...item, title: item.title || pickText( item.label, locale ).slice( 0, 40 ) || __( 'Untitled', 'opengdpr' ) };
					const known = data.items.map( ( i ) => i.id );
					const result = await store( adding ? [ ...data.items, titled ] : data.items.map( ( i ) => ( i.id === item.id ? titled : i ) ) );
					if ( adding ) {
						const created = result.items.find( ( i ) => ! known.includes( i.id ) );
						setAdding( null );
						setHash( created ? created.id : '' );
						return created;
					}
					return result.items.find( ( i ) => i.id === item.id );
				} }
			/>
		);
	}

	const uncovered = data.integrations.filter( ( i ) => i.available && i.group !== 'comments' && ! data.items.some( ( item ) => item.active && item.locations.some( ( l ) => l.split( ':' )[ 0 ] === i.key ) ) );

	return (
		<Page
			title={ __( 'Consent boxes', 'opengdpr' ) }
			intro={ __( 'Everything people read or tick before they send a form, register or buy. One item can appear in many places.', 'opengdpr' ) }
			actions={ <Button kind="primary" icon="plus" onClick={ () => setPicking( true ) }>{ __( 'Add an item', 'opengdpr' ) }</Button> }
		>
			{ uncovered.length > 0 && data.items.length > 0 && (
				<Notice tone="warn">{ sprintf( _n( 'This place has no privacy information yet: %s.', 'These places have no privacy information yet: %s.', uncovered.length, 'opengdpr' ), uncovered.map( ( i ) => i.name ).join( ', ' ) ) }</Notice>
			) }
			{ data.items.length === 0 ? (
				<Section>
					<Empty icon="form" title={ __( 'No items yet', 'opengdpr' ) } action={ <Button kind="primary" href={ `${ window.wpogAdmin.adminUrl }?page=wpog-setup` }>{ __( 'Start the guided setup', 'opengdpr' ) }</Button> }>
						{ __( 'The guided setup finds your forms and creates the right texts. You can also add them one at a time.', 'opengdpr' ) }
					</Empty>
				</Section>
			) : (
				<Section className="og-items">
					<Sortable
						label={ __( 'Order in which items appear', 'opengdpr' ) }
						items={ data.items }
						getKey={ ( i ) => i.id }
						onChange={ quick }
						render={ ( item ) => {
							const where = placeNames( item, data.integrations );
							return (
								<div className={ 'og-itemrow' + ( item.active ? '' : ' is-off' ) }>
									<button type="button" className="og-itemrow__main" onClick={ () => setHash( item.id ) }>
										<b>{ item.title }</b>
										<span><LabelView value={ pickText( item.label, locale ) } /></span>
									</button>
									<div className="og-itemrow__meta">
										<Badge tone={ item.kind === 'consent' ? 'info' : 'neutral' }>{ kinds[ item.kind ].name }</Badge>
										{ item.required && <Badge>{ __( 'Compulsory', 'opengdpr' ) }</Badge> }
									</div>
									<div className="og-itemrow__where">{ where.length ? where.join( ', ' ) : <Badge tone="warn">{ __( 'Not placed anywhere', 'opengdpr' ) }</Badge> }</div>
									<label className="og-itemrow__on" title={ __( 'Active', 'opengdpr' ) }>
										<span className="screen-reader-text">{ sprintf( __( 'Show “%s”', 'opengdpr' ), item.title ) }</span>
										<span className="og-switch"><input type="checkbox" role="switch" checked={ item.active } onChange={ ( e ) => quick( data.items.map( ( i ) => ( i.id === item.id ? { ...i, active: e.target.checked } : i ) ) ) } /></span>
									</label>
								</div>
							);
						} }
					/>
				</Section>
			) }
			{ picking && <PresetPicker data={ data } onClose={ () => setPicking( false ) } onPick={ ( p ) => { setPicking( false ); setAdding( p ); } } /> }
		</Page>
	);
}

export function Consents() {
	const state = useLoad( '/consents' );
	return state.data ? <List data={ state.data } setData={ state.setData } /> : <Page title={ __( 'Consent boxes', 'opengdpr' ) }><Loaded state={ state } lines={ 6 } /></Page>;
}
