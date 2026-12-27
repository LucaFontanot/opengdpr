import { h, Fragment, useState, useMemo, __, _n, sprintf } from '../wp';
import { put, del } from '../api';
import { useLoad, errorText } from '../hooks';
import { Page, Section, Button, Text, Select, Switch, Choice, Modal, Confirm, Badge, Notice, Empty, Loaded, Icon, toast } from '../ui';
import { pageUrl } from './setup';

const admin = window.wpogAdmin;

const GROUPS = {
	analytics: [ __( 'Statistics', 'opengdpr' ), __( 'Count visits and show how the site is used.', 'opengdpr' ) ],
	ads: [ __( 'Advertising', 'opengdpr' ), __( 'Show adverts, or measure the ones you pay for.', 'opengdpr' ) ],
	chat: [ __( 'Chat and support', 'opengdpr' ), __( 'Let visitors write to you from any page.', 'opengdpr' ) ],
	newsletter: [ __( 'Newsletters and customers', 'opengdpr' ), __( 'Link visits to your contacts and show sign-up forms.', 'opengdpr' ) ],
	tools: [ __( 'Other tools', 'opengdpr' ), __( 'Fonts, translations, reviews and more.', 'opengdpr' ) ],
};

// When the code of a service starts.
const startsText = ( s, data ) => ( s.waits
	? sprintf( __( 'Starts only when the visitor allows “%s”.', 'opengdpr' ), data.categories[ s.category ] )
	: __( 'Starts right away, without waiting for the visitor.', 'opengdpr' ) );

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
			toast( sprintf( __( '%s connected', 'opengdpr' ), service.name ) );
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
			toast( sprintf( __( '%s disconnected', 'opengdpr' ), service.name ) );
			onSaved( next );
		} catch ( error ) {
			toast( errorText( error ), 'error' );
			setBusy( false );
			setRemoving( false );
		}
	};
	const form = 'og-connect-form';
	return (
		<Modal
			title={ service.connected ? service.name : sprintf( __( 'Connect %s', 'opengdpr' ), service.name ) }
			onClose={ onClose }
			footer={
				<Fragment>
					{ service.connected && <Button kind="ghost" icon="trash" className="og-left" onClick={ () => setRemoving( true ) }>{ __( 'Disconnect', 'opengdpr' ) }</Button> }
					<Button onClick={ onClose }>{ __( 'Cancel', 'opengdpr' ) }</Button>
					<Button kind="primary" type="submit" form={ form } busy={ busy }>{ service.connected ? __( 'Save', 'opengdpr' ) : __( 'Connect', 'opengdpr' ) }</Button>
				</Fragment>
			}
		>
			<form id={ form } className="og-stack" onSubmit={ save }>
				<p>{ service.purpose }</p>
				{ service.elsewhere.length > 0 && (
					<Notice tone="warn">{ sprintf( __( 'It may already be on your site through: %s. Keep only one, or everything counts twice.', 'opengdpr' ), service.elsewhere.join( ', ' ) ) }</Notice>
				) }
				{ service.fields.map( ( f ) => ( f.options.length
					? <Select key={ f.key } label={ f.label } help={ f.help } value={ values[ f.key ] } options={ f.options } onChange={ set( f.key ) } />
					: <Text key={ f.key } label={ f.label } help={ f.help } error={ errors[ f.key ] } optional={ f.optional } value={ values[ f.key ] } placeholder={ f.example } onChange={ set( f.key ) } spellCheck="false" autoComplete="off" className="og-input og-code" /> ) ) }
				<p className="og-muted">
					{ __( 'You can also paste the whole code the provider gave you: we find the right part.', 'opengdpr' ) }
					{ service.link && <Fragment>{ ' ' }<a href={ service.link } target="_blank" rel="noopener noreferrer">{ __( 'Where do I find it?', 'opengdpr' ) }</a></Fragment> }
				</p>
				{ service.note && <Notice tone="warn">{ service.note }</Notice> }
				<Notice tone={ service.waits ? 'ok' : 'warn' }>{ startsText( service, data ) }</Notice>
			</form>
			{ removing && (
				<Confirm title={ sprintf( __( 'Disconnect %s?', 'opengdpr' ), service.name ) } action={ __( 'Disconnect', 'opengdpr' ) } busy={ busy } onClose={ () => setRemoving( false ) } onConfirm={ remove }>
					<p>{ __( 'Its code leaves every page and what you typed here is deleted. Your account with the provider stays as it is.', 'opengdpr' ) }</p>
				</Confirm>
			) }
		</Modal>
	);
}

function Connected( { list, data, onEdit, onSwitch, busy } ) {
	return (
		<Section title={ sprintf( _n( '%d service connected', '%d services connected', list.length, 'opengdpr' ), list.length ) } intro={ __( 'They are already in your cookie banner and in your cookie policy.', 'opengdpr' ) }>
			<ul className="og-linked">
				{ list.map( ( s ) => {
					const shown = s.fields.filter( ( f ) => ! f.options.length && s.values[ f.key ] );
					return (
						<li key={ s.slug }>
							<Switch label={ s.name } help={ s.active ? startsText( s, data ) : __( 'Paused: its code is not in your pages.', 'opengdpr' ) } checked={ s.active } disabled={ busy || ! data.editable } onChange={ ( on ) => onSwitch( s, on ) } />
							<code>{ shown.map( ( f ) => s.values[ f.key ] ).join( ', ' ) }</code>
							<Button small icon="edit" disabled={ ! data.editable } onClick={ () => onEdit( s ) } aria-label={ sprintf( __( 'Edit %s', 'opengdpr' ), s.name ) }>{ __( 'Edit', 'opengdpr' ) }</Button>
							{ s.active && s.twice && <Notice tone="warn">{ sprintf( __( 'The page %s also loads it in another way, so visits may count twice. Look for it in your theme or in another plugin.', 'opengdpr' ), s.twice ) }</Notice> }
						</li>
					);
				} ) }
			</ul>
			{ [ 'google-adsense', 'google-ad-manager' ].some( ( slug ) => data.adsense[ slug ] ) && (
				<Notice action={ <Button small href={ pageUrl( 'wpog-codes' ) + '#ads' }>{ __( 'Get the code', 'opengdpr' ) }</Button> }>{ __( 'To show an advert in a precise place, add its code to the page.', 'opengdpr' ) }</Notice>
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
			toast( active ? sprintf( __( '%s switched on', 'opengdpr' ), s.name ) : sprintf( __( '%s paused', 'opengdpr' ), s.name ) );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		setBusy( false );
	};
	return (
		<Page title={ __( 'Connect services', 'opengdpr' ) } intro={ __( 'Type your ID. We add the code to the site and start it only for the visitors who agree.', 'opengdpr' ) }>
			<Loaded state={ state }>
				{ ( data ) => {
					const linked = data.items.filter( ( s ) => s.connected );
					return (
						<Fragment>
							{ ! data.editable && <Notice tone="warn">{ __( 'Your account may see the services but not connect them. Ask an administrator who may add code to the site.', 'opengdpr' ) }</Notice> }
							{ linked.length > 0 && <Connected { ...{ list: linked, data, busy, onSwitch } } onEdit={ setEdit } /> }
							<div className="og-filters">
								<Text label={ __( 'Search', 'opengdpr' ) } type="search" value={ search } onChange={ setSearch } placeholder={ __( 'Name, company or purpose', 'opengdpr' ) } />
								<Choice label={ __( 'Show', 'opengdpr' ) } value={ group } onChange={ setGroup } options={ [ { value: '', label: __( 'All', 'opengdpr' ) }, ...Object.entries( GROUPS ).map( ( [ value, [ label ] ] ) => ( { value, label } ) ) ] } />
							</div>
							<p className="screen-reader-text" role="status">{ sprintf( _n( '%d service', '%d services', free.length, 'opengdpr' ), free.length ) }</p>
							{ Object.entries( GROUPS ).map( ( [ id, [ label, what ] ] ) => {
								const list = free.filter( ( s ) => s.group === id );
								return list.length > 0 && (
									<section key={ id } className="og-kind" aria-labelledby={ 'og-kind-' + id }>
										<header>
											<h2 id={ 'og-kind-' + id }>{ label }</h2>
											<p>{ what }</p>
										</header>
										<ul>
											{ list.map( ( s ) => (
												<li key={ s.slug }>
													<button type="button" disabled={ ! data.editable } onClick={ () => setEdit( s ) }>
														<span><strong>{ s.name }</strong><small>{ s.purpose }</small></span>
														{ s.elsewhere.length > 0 && <Badge tone="warn">{ __( 'Already on the site', 'opengdpr' ) }</Badge> }
														<Icon name="plus" size={ 18 } />
													</button>
												</li>
											) ) }
										</ul>
									</section>
								);
							} ) }
							{ free.length === 0 && ( search || group ) && <Empty icon="search" title={ __( 'No service with this name', 'opengdpr' ) } /> }
							{ admin.advanced && (
								<Notice action={ <Button small icon="code" href={ pageUrl( 'wpog-services' ) + '#scripts' }>{ __( 'Paste its code', 'opengdpr' ) }</Button> }>
									{ __( 'Is yours missing? Paste the code the provider gave you and choose its category. It waits for the visitor in the same way.', 'opengdpr' ) }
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
