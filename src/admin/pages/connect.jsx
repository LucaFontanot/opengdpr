import { h, Fragment, useState, useMemo, __, _n, sprintf } from '../wp';
import { put, del } from '../api';
import { useLoad, errorText } from '../hooks';
import { Page, Section, Button, Text, Select, Switch, Choice, Modal, Confirm, Badge, Notice, Empty, Loaded, Icon, toast } from '../ui';
import { pageUrl } from './setup';

const admin = window.liberondaPrivacyAdmin;

const GROUPS = {
	analytics: [ __( 'Statistics', 'liberonda-privacy' ), __( 'Count visits and show how the site is used.', 'liberonda-privacy' ) ],
	ads: [ __( 'Advertising', 'liberonda-privacy' ), __( 'Show adverts, or measure the ones you pay for.', 'liberonda-privacy' ) ],
	chat: [ __( 'Chat and support', 'liberonda-privacy' ), __( 'Let visitors write to you from any page.', 'liberonda-privacy' ) ],
	newsletter: [ __( 'Newsletters and customers', 'liberonda-privacy' ), __( 'Link visits to your contacts and show sign-up forms.', 'liberonda-privacy' ) ],
	tools: [ __( 'Other tools', 'liberonda-privacy' ), __( 'Fonts, translations, reviews and more.', 'liberonda-privacy' ) ],
};

// When the code of a service starts.
const startsText = ( s, data ) => ( s.waits
	? sprintf( __( 'Starts only when the visitor allows “%s”.', 'liberonda-privacy' ), data.categories[ s.category ] )
	: __( 'Starts right away, without waiting for the visitor.', 'liberonda-privacy' ) );

function Editor( { service, data, onClose, onSaved } ) {
	const [ values, setValues ] = useState( () => Object.fromEntries( service.fields.map( ( f ) => [ f.key, service.values[ f.key ] ?? f.default ] ) ) );
	const [ errors, setErrors ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const [ removing, setRemoving ] = useState( false );
	const set = ( key ) => ( value ) => {
		setErrors( {} );
		setValues( ( o ) => ( { ...o, [ key ]: value } ) );
	};
	const save = async ( e ) => {
		e.preventDefault();
		setBusy( true );
		try {
			const next = await put( '/connections/' + service.slug, { values, active: ! service.connected || service.active } );
			toast( sprintf( __( '%s connected', 'liberonda-privacy' ), service.name ) );
			onSaved( next );
		} catch ( error ) {
			const fields = error.data && error.data.fields;
			setErrors( fields || {} );
			if ( ! fields ) {
				toast( errorText( error ), 'error' );
			}
			setBusy( false );
		}
	};
	const remove = async () => {
		setBusy( true );
		try {
			const next = await del( '/connections/' + service.slug );
			toast( sprintf( __( '%s disconnected', 'liberonda-privacy' ), service.name ) );
			onSaved( next );
		} catch ( error ) {
			toast( errorText( error ), 'error' );
			setBusy( false );
			setRemoving( false );
		}
	};
	const form = 'lbp-ui-connect-form';
	return (
		<Modal
			title={ service.connected ? service.name : sprintf( __( 'Connect %s', 'liberonda-privacy' ), service.name ) }
			onClose={ onClose }
			footer={
				<Fragment>
					{ service.connected && <Button kind="ghost" icon="trash" className="lbp-ui-left" onClick={ () => setRemoving( true ) }>{ __( 'Disconnect', 'liberonda-privacy' ) }</Button> }
					<Button onClick={ onClose }>{ __( 'Cancel', 'liberonda-privacy' ) }</Button>
					<Button kind="primary" type="submit" form={ form } busy={ busy }>{ service.connected ? __( 'Save', 'liberonda-privacy' ) : __( 'Connect', 'liberonda-privacy' ) }</Button>
				</Fragment>
			}
		>
			<form id={ form } className="lbp-ui-stack" onSubmit={ save }>
				<p>{ service.purpose }</p>
				{ service.elsewhere.length > 0 && (
					<Notice tone="warn">{ sprintf( __( 'It may already be on your site through: %s. Keep only one, or everything counts twice.', 'liberonda-privacy' ), service.elsewhere.join( ', ' ) ) }</Notice>
				) }
				{ service.fields.map( ( f ) => ( f.options.length
					? <Select key={ f.key } label={ f.label } help={ f.help } value={ values[ f.key ] } options={ f.options } onChange={ set( f.key ) } />
					: <Text key={ f.key } label={ f.label } help={ f.help } error={ errors[ f.key ] } optional={ f.optional } value={ values[ f.key ] } placeholder={ f.example } onChange={ set( f.key ) } spellCheck="false" autoComplete="off" className="lbp-ui-input lbp-ui-code" /> ) ) }
				<p className="lbp-ui-muted">
					{ __( 'You can also paste the whole code the provider gave you: we find the right part.', 'liberonda-privacy' ) }
					{ service.link && <Fragment>{ ' ' }<a href={ service.link } target="_blank" rel="noopener noreferrer">{ __( 'Where do I find it?', 'liberonda-privacy' ) }</a></Fragment> }
				</p>
				{ service.note && <Notice tone="warn">{ service.note }</Notice> }
				<Notice tone={ service.waits ? 'ok' : 'warn' }>{ startsText( service, data ) }</Notice>
			</form>
			{ removing && (
				<Confirm title={ sprintf( __( 'Disconnect %s?', 'liberonda-privacy' ), service.name ) } action={ __( 'Disconnect', 'liberonda-privacy' ) } busy={ busy } onClose={ () => setRemoving( false ) } onConfirm={ remove }>
					<p>{ __( 'Its code leaves every page and what you typed here is deleted. Your account with the provider stays as it is.', 'liberonda-privacy' ) }</p>
				</Confirm>
			) }
		</Modal>
	);
}

function Connected( { list, data, onEdit, onSwitch, busy } ) {
	return (
		<Section title={ sprintf( _n( '%d service connected', '%d services connected', list.length, 'liberonda-privacy' ), list.length ) } intro={ __( 'They are already in your cookie banner and in your cookie policy.', 'liberonda-privacy' ) }>
			<ul className="lbp-ui-linked">
				{ list.map( ( s ) => {
					const shown = s.fields.filter( ( f ) => ! f.options.length && s.values[ f.key ] );
					return (
						<li key={ s.slug }>
							<Switch label={ s.name } help={ s.active ? startsText( s, data ) : __( 'Paused: its code is not in your pages.', 'liberonda-privacy' ) } checked={ s.active } disabled={ busy || ! data.editable } onChange={ ( on ) => onSwitch( s, on ) } />
							<code>{ shown.map( ( f ) => s.values[ f.key ] ).join( ', ' ) }</code>
							<Button small icon="edit" disabled={ ! data.editable } onClick={ () => onEdit( s ) } aria-label={ sprintf( __( 'Edit %s', 'liberonda-privacy' ), s.name ) }>{ __( 'Edit', 'liberonda-privacy' ) }</Button>
							{ s.active && s.twice && <Notice tone="warn">{ sprintf( __( 'The page %s also loads it in another way, so visits may count twice. Look for it in your theme or in another plugin.', 'liberonda-privacy' ), s.twice ) }</Notice> }
						</li>
					);
				} ) }
			</ul>
			{ [ 'google-adsense', 'google-ad-manager' ].some( ( slug ) => data.adsense[ slug ] ) && (
				<Notice action={ <Button small href={ pageUrl( 'liberonda-privacy-codes' ) + '#ads' }>{ __( 'Get the code', 'liberonda-privacy' ) }</Button> }>{ __( 'To show an advert in a precise place, add its code to the page.', 'liberonda-privacy' ) }</Notice>
			) }
		</Section>
	);
}

export function Connect() {
	const state = useLoad( '/connections' );
	const [ search, setSearch ] = useState( '' );
	const [ group, setGroup ] = useState( '' );
	const [ edit, setEdit ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const items = state.data ? state.data.items : [];
	const free = useMemo( () => {
		const words = search.toLowerCase().split( /\s+/ ).filter( Boolean );
		return items.filter( ( s ) => ! s.connected && ( ! group || s.group === group ) && words.every( ( w ) => `${ s.name } ${ s.provider } ${ s.purpose }`.toLowerCase().includes( w ) ) );
	}, [ items, search, group ] );
	const onSwitch = async ( s, active ) => {
		setBusy( true );
		try {
			state.setData( await put( '/connections/' + s.slug, { values: s.values, active: !! active } ) );
			toast( active ? sprintf( __( '%s switched on', 'liberonda-privacy' ), s.name ) : sprintf( __( '%s paused', 'liberonda-privacy' ), s.name ) );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		setBusy( false );
	};
	return (
		<Page title={ __( 'Connect services', 'liberonda-privacy' ) } intro={ __( 'Type your ID. We add the code to the site and start it only for the visitors who agree.', 'liberonda-privacy' ) }>
			<Loaded state={ state }>
				{ ( data ) => {
					const linked = data.items.filter( ( s ) => s.connected );
					return (
						<Fragment>
							{ ! data.editable && <Notice tone="warn">{ __( 'Your account may see the services but not connect them. Ask an administrator who may add code to the site.', 'liberonda-privacy' ) }</Notice> }
							{ linked.length > 0 && <Connected { ...{ list: linked, data, busy, onSwitch } } onEdit={ setEdit } /> }
							<div className="lbp-ui-filters">
								<Text label={ __( 'Search', 'liberonda-privacy' ) } type="search" value={ search } onChange={ setSearch } placeholder={ __( 'Name, company or purpose', 'liberonda-privacy' ) } />
								<Choice label={ __( 'Show', 'liberonda-privacy' ) } value={ group } onChange={ setGroup } options={ [ { value: '', label: __( 'All', 'liberonda-privacy' ) }, ...Object.entries( GROUPS ).map( ( [ value, [ label ] ] ) => ( { value, label } ) ) ] } />
							</div>
							<p className="screen-reader-text" role="status">{ sprintf( _n( '%d service', '%d services', free.length, 'liberonda-privacy' ), free.length ) }</p>
							{ Object.entries( GROUPS ).map( ( [ id, [ label, what ] ] ) => {
								const list = free.filter( ( s ) => s.group === id );
								return list.length > 0 && (
									<section key={ id } className="lbp-ui-kind" aria-labelledby={ 'lbp-ui-kind-' + id }>
										<header>
											<h2 id={ 'lbp-ui-kind-' + id }>{ label }</h2>
											<p>{ what }</p>
										</header>
										<ul>
											{ list.map( ( s ) => (
												<li key={ s.slug }>
													<button type="button" disabled={ ! data.editable } onClick={ () => setEdit( s ) }>
														<span><strong>{ s.name }</strong><small>{ s.purpose }</small></span>
														{ s.elsewhere.length > 0 && <Badge tone="warn">{ __( 'Already on the site', 'liberonda-privacy' ) }</Badge> }
														<Icon name="plus" size={ 18 } />
													</button>
												</li>
											) ) }
										</ul>
									</section>
								);
							} ) }
							{ free.length === 0 && ( search || group ) && <Empty icon="search" title={ __( 'No service with this name', 'liberonda-privacy' ) } /> }
							{ admin.advanced && (
								<Notice action={ <Button small icon="code" href={ pageUrl( 'liberonda-privacy-services' ) + '#scripts' }>{ __( 'Paste its code', 'liberonda-privacy' ) }</Button> }>
									{ __( 'Is yours missing? Paste the code the provider gave you and choose its category. It waits for the visitor in the same way.', 'liberonda-privacy' ) }
								</Notice>
							) }
							{ edit && <Editor key={ edit.slug } service={ edit } data={ data } onClose={ () => setEdit( null ) } onSaved={ ( next ) => { state.setData( next ); setEdit( null ); } } /> }
						</Fragment>
					);
				} }
			</Loaded>
		</Page>
	);
}
