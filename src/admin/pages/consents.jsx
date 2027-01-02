import { h, Fragment, useState, __, _n, sprintf } from '../wp';
import { Page, Section, Button, Choice, Select, Switch, Check, Text, Sortable, SaveBar, LabelInput, LabelView, LocaleSwitch, Loaded, Icon, Badge, Notice, Empty, Modal, Confirm, toast, localeName, useTab } from '../ui';
import { put } from '../api';
import { useLoad, useDraft, setIn, errorText } from '../hooks';

const kinds = {
	notice: { name: __( 'Information', 'liberonda-privacy' ), help: __( 'Tells people how you use their data. Nothing to accept.', 'liberonda-privacy' ), icon: 'info' },
	consent: { name: __( 'Permission', 'liberonda-privacy' ), help: __( 'A free choice, such as a newsletter. Never compulsory.', 'liberonda-privacy' ), icon: 'check' },
	agreement: { name: __( 'Agreement', 'liberonda-privacy' ), help: __( 'Conditions someone accepts to go on, such as terms of sale.', 'liberonda-privacy' ), icon: 'doc' },
	declaration: { name: __( 'Declaration', 'liberonda-privacy' ), help: __( 'A fact people state about themselves, such as their age.', 'liberonda-privacy' ), icon: 'user' },
	objection: { name: __( 'Refusal', 'liberonda-privacy' ), help: __( 'Ticking it says no, such as “do not send me offers”. Never compulsory.', 'liberonda-privacy' ), icon: 'close' },
};

const purposes = [
	[ 'privacy', __( 'Privacy information', 'liberonda-privacy' ) ],
	[ 'terms', __( 'Terms and conditions', 'liberonda-privacy' ) ],
	[ 'marketing', __( 'Newsletter and offers', 'liberonda-privacy' ) ],
	[ 'profiling', __( 'Personalised offers', 'liberonda-privacy' ) ],
	[ 'third_party', __( 'Sharing with partners', 'liberonda-privacy' ) ],
	[ 'age', __( 'Age', 'liberonda-privacy' ) ],
	[ 'special', __( 'Sensitive data (health, beliefs…)', 'liberonda-privacy' ) ],
	[ 'custom', __( 'Something else', 'liberonda-privacy' ) ],
];

const groupNames = {
	forms: __( 'Forms', 'liberonda-privacy' ),
	shop: __( 'Shop', 'liberonda-privacy' ),
	account: __( 'Registration', 'liberonda-privacy' ),
	comments: __( 'Comments', 'liberonda-privacy' ),
	newsletter: __( 'Newsletter forms', 'liberonda-privacy' ),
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
		<div className="lbp-ui-sample" aria-label={ __( 'Preview', 'liberonda-privacy' ) }>
			<div className="lbp-ui-sample__form">
				<i /><i /><i className="is-tall" />
				<div className="lbp-ui-sample__box">
					{ item.display !== 'text' && <input type="checkbox" checked={ ticked } onChange={ ( e ) => setTicked( e.target.checked ) } aria-label={ __( 'Try it', 'liberonda-privacy' ) } /> }
					<div>
						{ label ? <LabelView value={ label } /> : <span className="lbp-ui-muted">{ __( 'Write the text to see it here.', 'liberonda-privacy' ) }</span> }
						{ item.required && <b aria-hidden="true"> *</b> }
						{ help && <small><LabelView value={ help } /></small> }
					</div>
				</div>
				<span className="lbp-ui-sample__send">{ __( 'Send', 'liberonda-privacy' ) }</span>
			</div>
			<p className="lbp-ui-muted">{ __( 'The final look follows your theme. Boxes always start empty, because a box ticked in advance is not valid.', 'liberonda-privacy' ) }</p>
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
		return <Empty icon="form" title={ __( 'No forms found yet', 'liberonda-privacy' ) }>{ __( 'Install a form plugin or WooCommerce and it will be listed here.', 'liberonda-privacy' ) }</Empty>;
	}
	return groups.map( ( g ) => (
		<div className="lbp-ui-places" key={ g }>
			<h3>{ groupNames[ g ] }</h3>
			{ usable.filter( ( i ) => i.group === g ).map( ( i ) => {
				const every = has( i.key ) || has( i.key + ':*' );
				const some = i.forms.some( ( f ) => has( `${ i.key }:${ f.id }` ) );
				const multi = i.forms.length > 0;
				return (
					<div key={ i.key } className={ 'lbp-ui-place' + ( every || some ? ' is-on' : '' ) }>
						<Check
							label={ multi ? sprintf( __( '%s, all forms', 'liberonda-privacy' ), i.name ) : i.name }
							checked={ every }
							onChange={ ( on ) => onChange( on ? [ ...without( i.key ), multi ? i.key + ':*' : i.key ] : without( i.key ) ) }
						/>
						{ multi && ! every && (
							<div className="lbp-ui-place__forms">
								{ i.forms.map( ( f ) => {
									const loc = `${ i.key }:${ f.id }`;
									return <Check key={ f.id } label={ f.title || sprintf( __( 'Form %s', 'liberonda-privacy' ), f.id ) } checked={ has( loc ) } onChange={ ( on ) => onChange( on ? [ ...item.locations, loc ] : item.locations.filter( ( l ) => l !== loc ) ) } />;
								} ) }
							</div>
						) }
						{ i.note && <p className="lbp-ui-muted">{ i.note }</p> }
					</div>
				);
			} ) }
		</div>
	) );
}

function Newsletter( { item, integrations, onChange } ) {
	const lists = integrations.filter( ( i ) => i.available ).flatMap( ( i ) => i.lists.map( ( l ) => ( { value: `${ i.key }|${ l.id }`, label: `${ i.name }: ${ l.title }` } ) ) );
	if ( ! lists.length ) {
		return <p className="lbp-ui-muted">{ __( 'Install a newsletter plugin to add people to a mailing list when they tick this box.', 'liberonda-privacy' ) }</p>;
	}
	const on = item.connect.map( ( c ) => `${ c.provider }|${ c.list }` );
	return (
		<div className="lbp-ui-stack">
			{ lists.map( ( l ) => (
				<Check key={ l.value } label={ l.label } checked={ on.includes( l.value ) } onChange={ ( yes ) => onChange( ( yes ? [ ...on, l.value ] : on.filter( ( v ) => v !== l.value ) ).map( ( v ) => ( { provider: v.split( '|' )[ 0 ], list: v.slice( v.indexOf( '|' ) + 1 ) } ) ) ) } />
			) ) }
			<p className="lbp-ui-muted">{ __( 'If they withdraw later, they are also removed from the list.', 'liberonda-privacy' ) }</p>
		</div>
	);
}

/* Editor */

function ItemEditor( { initial, data, isNew, onSave, onClose, onDelete } ) {
	const [ locale, setLocale ] = useState( data.locales[ 0 ] );
	const [ asking, setAsking ] = useState( false );
	const { draft: item, setDraft, dirty, saving, save, discard } = useDraft( initial, onSave );
	const set = ( path, v ) => setDraft( setIn( item, path, v ) );
	const setKind = ( kind ) => setDraft( { ...item, kind, required: kind === 'agreement' || kind === 'declaration' ? true : false, display: kind === 'notice' ? 'text' : 'checkbox' } );
	const shopPlaced = item.locations.some( ( l ) => l.startsWith( 'woocommerce' ) );
	const missing = data.locales.filter( ( l ) => ! item.label[ l ] );

	return (
		<Page
			title={ item.title || __( 'New item', 'liberonda-privacy' ) }
			actions={
				<Fragment>
					<Button kind="ghost" icon="left" onClick={ onClose }>{ __( 'All items', 'liberonda-privacy' ) }</Button>
					{ ! isNew && <Button kind="ghost" icon="trash" onClick={ () => setAsking( true ) }>{ __( 'Delete', 'liberonda-privacy' ) }</Button> }
				</Fragment>
			}
		>
			<div className="lbp-ui-item">
				<div>
					<Section title={ __( 'What is it?', 'liberonda-privacy' ) }>
						<div className="lbp-ui-stack">
							<div className="lbp-ui-kinds" role="radiogroup" aria-label={ __( 'What is it?', 'liberonda-privacy' ) }>
								{ Object.entries( kinds ).map( ( [ k, v ] ) => (
									<label key={ k } className={ item.kind === k ? 'is-on' : '' }>
										<input type="radio" name="lbp-ui-kind" checked={ item.kind === k } onChange={ () => setKind( k ) } />
										<Icon name={ v.icon } />
										<b>{ v.name }</b>
										<small>{ v.help }</small>
									</label>
								) ) }
							</div>
							<div className="lbp-ui-grid">
								<Text label={ __( 'Name', 'liberonda-privacy' ) } help={ __( 'Only you see it.', 'liberonda-privacy' ) } value={ item.title } onChange={ ( v ) => set( 'title', v ) } />
								<Select label={ __( 'Subject', 'liberonda-privacy' ) } value={ item.purpose } onChange={ ( v ) => set( 'purpose', v ) } options={ purposes.map( ( [ value, label ] ) => ( { value, label } ) ) } />
							</div>
							{ item.kind === 'notice' && <Choice label={ __( 'Show it as', 'liberonda-privacy' ) } value={ item.display } onChange={ ( v ) => setDraft( { ...item, display: v, required: v === 'checkbox' && item.required } ) } options={ [ { value: 'text', label: __( 'A line of text', 'liberonda-privacy' ) }, { value: 'checkbox', label: __( 'A box to tick', 'liberonda-privacy' ) } ] } help={ item.display === 'text' ? __( 'The usual and correct way: people only need to be told.', 'liberonda-privacy' ) : __( 'The law does not ask for a box here, but you can use one as confirmation of reading.', 'liberonda-privacy' ) } /> }
							{ item.kind === 'consent' && <Notice>{ __( 'People must be free to say no, so this box is never compulsory on contact forms, registration or checkout. On newsletter sign-up forms it has to be ticked, because subscribing is all they do.', 'liberonda-privacy' ) }</Notice> }
							{ ! [ 'consent', 'objection' ].includes( item.kind ) && item.display === 'checkbox' && <Switch label={ __( 'Must be ticked to go on', 'liberonda-privacy' ) } checked={ item.required } onChange={ ( v ) => set( 'required', !! v ) } /> }
						</div>
					</Section>

					<Section title={ __( 'What does it say?', 'liberonda-privacy' ) } actions={ <LocaleSwitch locales={ data.locales } value={ locale } onChange={ setLocale } /> }>
						<div className="lbp-ui-stack">
							{ item.edit && <Notice tone="warn">{ __( 'This text is a starting point: complete it with your own case before you use it.', 'liberonda-privacy' ) }</Notice> }
							<LabelInput label={ __( 'Text', 'liberonda-privacy' ) } value={ item.label[ locale ] || '' } onChange={ ( v ) => setDraft( { ...item, label: { ...item.label, [ locale ]: v } } ) } />
							<Text label={ __( 'Extra explanation', 'liberonda-privacy' ) } optional value={ item.help[ locale ] || '' } onChange={ ( v ) => setDraft( { ...item, help: { ...item.help, [ locale ]: v } } ) } />
							{ item.required && <Text label={ __( 'Message if it is not ticked', 'liberonda-privacy' ) } optional value={ item.error[ locale ] || '' } onChange={ ( v ) => setDraft( { ...item, error: { ...item.error, [ locale ]: v } } ) } /> }
							{ data.locales.length > 1 && missing.length > 0 && <Notice tone="warn">{ sprintf( __( 'Text missing in: %s', 'liberonda-privacy' ), missing.map( localeName ).join( ', ' ) ) }</Notice> }
							<Choice label={ __( 'Links to your documents open', 'liberonda-privacy' ) } value={ item.link_mode } onChange={ ( v ) => set( 'link_mode', v ) } options={ [ { value: 'tab', label: __( 'In a new tab', 'liberonda-privacy' ) }, { value: 'modal', label: __( 'In a window on the page', 'liberonda-privacy' ) } ] } />
						</div>
					</Section>

					<Section title={ __( 'Where does it appear?', 'liberonda-privacy' ) } intro={ __( 'It is placed just before the send button.', 'liberonda-privacy' ) }>
						<Places item={ item } integrations={ data.integrations } onChange={ ( v ) => set( 'locations', v ) } />
					</Section>

					<Section title={ __( 'Who sees it?', 'liberonda-privacy' ) }>
						<div className="lbp-ui-stack">
							<Choice label={ __( 'Visitors', 'liberonda-privacy' ) } value={ item.conditions.audience } onChange={ ( v ) => set( 'conditions.audience', v ) } options={ [ { value: 'all', label: __( 'Everyone', 'liberonda-privacy' ) }, { value: 'guest', label: __( 'Only guests', 'liberonda-privacy' ) }, { value: 'logged', label: __( 'Only logged-in users', 'liberonda-privacy' ) } ] } />
							{ shopPlaced && <Choice label={ __( 'Only when buying', 'liberonda-privacy' ) } value={ item.conditions.products || 'all' } onChange={ ( v ) => set( 'conditions.products', v ) } options={ [ { value: 'all', label: __( 'Anything', 'liberonda-privacy' ) }, { value: 'physical', label: __( 'Goods', 'liberonda-privacy' ) }, { value: 'digital', label: __( 'Downloads', 'liberonda-privacy' ) }, { value: 'service', label: __( 'Services', 'liberonda-privacy' ) } ] } /> }
							{ shopPlaced && data.product_cats.length > 0 && (
								<div className="lbp-ui-field">
									<span className="lbp-ui-ed__label">{ __( 'Only when the cart contains', 'liberonda-privacy' ) }</span>
									<div className="lbp-ui-row">
										{ data.product_cats.map( ( c ) => <Check key={ c.id } label={ c.name } checked={ item.conditions.product_cats.includes( c.id ) } onChange={ ( on ) => set( 'conditions.product_cats', on ? [ ...item.conditions.product_cats, c.id ] : item.conditions.product_cats.filter( ( x ) => x !== c.id ) ) } /> ) }
									</div>
									<p className="lbp-ui-field__help">{ __( 'None selected means any product.', 'liberonda-privacy' ) }</p>
								</div>
							) }
							{ shopPlaced && <Countries value={ item.conditions.countries } onChange={ ( v ) => set( 'conditions.countries', v ) } /> }
						</div>
					</Section>

					<Section title={ __( 'What happens next?', 'liberonda-privacy' ) }>
						<Switch label={ __( 'Repeat it in the confirmation e-mail', 'liberonda-privacy' ) } help={ __( 'For orders. Useful when the law wants a copy on paper or by e-mail, as with digital content delivered at once.', 'liberonda-privacy' ) } checked={ item.email } onChange={ ( v ) => set( 'email', !! v ) } />
					</Section>

					{ item.kind === 'consent' && <Section title={ __( 'Mailing list', 'liberonda-privacy' ) }><Newsletter item={ item } integrations={ data.integrations } onChange={ ( v ) => set( 'connect', v ) } /></Section> }
				</div>
				<aside><Sample item={ item } locale={ locale } /></aside>
			</div>
			<SaveBar dirty={ dirty || isNew } saving={ saving } onSave={ save } onDiscard={ isNew ? onClose : discard } />
			{ asking && (
				<Confirm title={ __( 'Delete this item?', 'liberonda-privacy' ) } action={ __( 'Delete', 'liberonda-privacy' ) } onClose={ () => setAsking( false ) } onConfirm={ onDelete }>
					{ __( 'It disappears from every form. The proofs already collected are kept.', 'liberonda-privacy' ) }
				</Confirm>
			) }
		</Page>
	);
}

function Countries( { value, onChange } ) {
	const [ text, setText ] = useState( value.join( ', ' ) );
	return <Text label={ __( 'Only for these countries', 'liberonda-privacy' ) } optional help={ __( 'Two-letter codes separated by commas, for example IT, SM.', 'liberonda-privacy' ) } value={ text } onChange={ ( v ) => { setText( v ); onChange( v.toUpperCase().split( /[^A-Z]+/ ).filter( ( c ) => c.length === 2 ) ); } } />;
}

/* List */

const blank = { id: '', title: '', kind: 'consent', purpose: 'custom', display: 'checkbox', required: false, label: {}, help: {}, error: {}, locations: [], conditions: { audience: 'all', product_cats: [], products: 'all', countries: [] }, connect: [], email: false, link_mode: 'tab', active: true, version: 1 };

function PresetPicker( { data, onPick, onClose } ) {
	const locale = document.documentElement.lang.replace( '-', '_' ) || 'en_US';
	const used = data.items.map( ( i ) => i.id );
	return (
		<Modal title={ __( 'Add an item', 'liberonda-privacy' ) } onClose={ onClose } size="large">
			<p className="lbp-ui-muted">{ __( 'Start from a ready text and change what you like, or write your own.', 'liberonda-privacy' ) }</p>
			<div className="lbp-ui-picks">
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
					<b>{ __( 'Write your own', 'liberonda-privacy' ) }</b>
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
					const titled = { ...item, title: item.title || pickText( item.label, locale ).slice( 0, 40 ) || __( 'Untitled', 'liberonda-privacy' ) };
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
			title={ __( 'Consent boxes', 'liberonda-privacy' ) }
			intro={ __( 'Everything people read or tick before they send a form, register or buy. One item can appear in many places.', 'liberonda-privacy' ) }
			actions={ <Button kind="primary" icon="plus" onClick={ () => setPicking( true ) }>{ __( 'Add an item', 'liberonda-privacy' ) }</Button> }
		>
			{ uncovered.length > 0 && data.items.length > 0 && (
				<Notice tone="warn">{ sprintf( _n( 'This place has no privacy information yet: %s.', 'These places have no privacy information yet: %s.', uncovered.length, 'liberonda-privacy' ), uncovered.map( ( i ) => i.name ).join( ', ' ) ) }</Notice>
			) }
			{ data.items.length === 0 ? (
				<Section>
					<Empty icon="form" title={ __( 'No items yet', 'liberonda-privacy' ) } action={ <Button kind="primary" href={ `${ window.liberondaPrivacyAdmin.adminUrl }?page=liberonda-privacy-setup` }>{ __( 'Start the guided setup', 'liberonda-privacy' ) }</Button> }>
						{ __( 'The guided setup finds your forms and creates the right texts. You can also add them one at a time.', 'liberonda-privacy' ) }
					</Empty>
				</Section>
			) : (
				<Section className="lbp-ui-items">
					<Sortable
						label={ __( 'Order in which items appear', 'liberonda-privacy' ) }
						items={ data.items }
						getKey={ ( i ) => i.id }
						onChange={ quick }
						render={ ( item ) => {
							const where = placeNames( item, data.integrations );
							return (
								<div className={ 'lbp-ui-itemrow' + ( item.active ? '' : ' is-off' ) }>
									<button type="button" className="lbp-ui-itemrow__main" onClick={ () => setHash( item.id ) }>
										<b>{ item.title }</b>
										<span><LabelView value={ pickText( item.label, locale ) } /></span>
									</button>
									<div className="lbp-ui-itemrow__meta">
										<Badge tone={ item.kind === 'consent' ? 'info' : 'neutral' }>{ kinds[ item.kind ].name }</Badge>
										{ item.required && <Badge>{ __( 'Compulsory', 'liberonda-privacy' ) }</Badge> }
									</div>
									<div className="lbp-ui-itemrow__where">{ where.length ? where.join( ', ' ) : <Badge tone="warn">{ __( 'Not placed anywhere', 'liberonda-privacy' ) }</Badge> }</div>
									<label className="lbp-ui-itemrow__on" title={ __( 'Active', 'liberonda-privacy' ) }>
										<span className="screen-reader-text">{ sprintf( __( 'Show “%s”', 'liberonda-privacy' ), item.title ) }</span>
										<span className="lbp-ui-switch"><input type="checkbox" role="switch" checked={ item.active } onChange={ ( e ) => quick( data.items.map( ( i ) => ( i.id === item.id ? { ...i, active: e.target.checked } : i ) ) ) } /></span>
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
	return state.data ? <List data={ state.data } setData={ state.setData } /> : <Page title={ __( 'Consent boxes', 'liberonda-privacy' ) }><Loaded state={ state } lines={ 6 } /></Page>;
}
