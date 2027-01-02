import { h, Fragment, useState, useMemo, __, _n, sprintf } from '../wp';
import { post } from '../api';
import { useLoad, useDraft, errorText } from '../hooks';
import { Page, Section, Button, SaveBar, Text, Select, Switch, Check, Choice, Modal, Confirm, Badge, Notice, Loaded, Icon, toast, formatDate } from '../ui';
import { pageUrl } from './setup';

const opt = ( value, label ) => ( { value, label } );
const on = ( label ) => ( { tone: 'ok', label: label || __( 'On', 'liberonda-privacy' ) } );
const off = { tone: 'neutral', label: __( 'Off', 'liberonda-privacy' ) };

// The four parts at a glance; each one leads to its card.
function Glance( { parts } ) {
	return (
		<ul className="lbp-ui-glance">
			{ parts.map( ( p ) => (
				<li key={ p.id } className={ 'neutral' === p.state.tone ? '' : `is-${ p.state.tone }` }>
					<a href={ `#${ p.id }` }>
						<Badge tone={ p.state.tone }>{ p.state.label }</Badge>
						<strong>{ p.title }</strong>
						<span>{ p.about }</span>
					</a>
				</li>
			) ) }
		</ul>
	);
}

const Card = ( { part, children } ) => (
	<div id={ part.id } className="lbp-ui-part">
		<Section title={ part.title } intro={ part.intro } actions={ <Badge tone={ part.state.tone }>{ part.state.label }</Badge> }>
			<div className="lbp-ui-stack">{ children }</div>
		</Section>
	</div>
);

// What a part cannot do, said where it is switched on.
const Limits = ( { children } ) => <p className="lbp-ui-limits"><strong>{ __( 'Good to know', 'liberonda-privacy' ) }</strong> { children }</p>;

function Signals( { part, data, s, set } ) {
	return (
		<Card part={ part }>
			{ data.signals.told.length > 0 && <Notice tone="ok">{ sprintf( __( 'These hear the choice of the visitor at once, also when it is withdrawn: %s.', 'liberonda-privacy' ), data.signals.told.join( ', ' ) ) }</Notice> }
			{ data.signals.quiet.length > 0 && <Notice>{ sprintf( __( 'These have no way to be told, so they are only blocked: %s.', 'liberonda-privacy' ), data.signals.quiet.join( ', ' ) ) }</Notice> }
			{ ! data.signals.told.length && ! data.signals.quiet.length && <Notice action={ <Button small href={ pageUrl( 'liberonda-privacy-connect' ) }>{ __( 'Connect a service', 'liberonda-privacy' ) }</Button> }>{ __( 'No advertising or statistics service yet. When you connect one, it hears the choices of your visitors by itself.', 'liberonda-privacy' ) }</Notice> }
			{ data.consent.on && ! data.consent.advanced && data.signals.told.length > 0 && <p className="lbp-ui-muted">{ __( 'The code of Google starts only after consent, so it needs no other setting. More choices appear here if you let it start earlier, in Settings.', 'liberonda-privacy' ) }</p> }
			{ data.consent.on && data.consent.advanced && (
				<Fragment>
					<Choice label={ __( 'Before the visitor chooses, Google hears “denied”', 'liberonda-privacy' ) } value={ s.consent_regions } onChange={ set( 'consent_regions' ) } options={ [ opt( 'everywhere', __( 'Everywhere', 'liberonda-privacy' ) ), opt( 'europe', __( 'Only in Europe', 'liberonda-privacy' ) ) ] } help={ __( 'Europe means the European Economic Area, the United Kingdom and Switzerland. Google works out where the visitor is. With “Only in Europe”, elsewhere Google uses cookies from the first page, until the visitor refuses.', 'liberonda-privacy' ) } />
					<Switch label={ __( 'Follow clicks on adverts without cookies', 'liberonda-privacy' ) } help={ __( 'When cookies are refused, Google adds a code to the links of your site to recognise the click on the advert. Ask your lawyer first: some authorities treat it like a cookie.', 'liberonda-privacy' ) } checked={ !! s.url_passthrough } onChange={ ( v ) => set( 'url_passthrough' )( v ? 1 : 0 ) } />
				</Fragment>
			) }
			{ data.adverts && (
				<Choice tiles label={ __( 'Adverts of AdSense and Ad Manager', 'liberonda-privacy' ) } value={ s.ads_mode } onChange={ set( 'ads_mode' ) } options={ [
					{ value: 'normal', label: __( 'Google decides', 'liberonda-privacy' ), help: __( 'Personalised where Google allows it.', 'liberonda-privacy' ) },
					{ value: 'plain', label: __( 'Not personalised', 'liberonda-privacy' ), help: __( 'Chosen from the page, not from the person.', 'liberonda-privacy' ) },
					{ value: 'limited', label: __( 'Limited', 'liberonda-privacy' ), help: __( 'The least data. Only for Ad Manager; AdSense shows adverts that are not personalised.', 'liberonda-privacy' ) },
				] } />
			) }
			<Limits>{ __( 'Also adverts that are not personalised use cookies, so all of them wait until the visitor agrees.', 'liberonda-privacy' ) }</Limits>
		</Card>
	);
}

function Purchases( { part, data, s, set, errors } ) {
	const list = data.conversions.services;
	const toggle = ( slug, yes ) => set( 'conversions' )( yes ? [ ...s.conversions, slug ] : s.conversions.filter( ( k ) => k !== slug ) );
	if ( ! data.conversions.shop || ! list.length ) {
		return (
			<Card part={ part }>
				{ data.conversions.shop
					? <Notice action={ <Button small href={ pageUrl( 'liberonda-privacy-connect' ) }>{ __( 'Connect a service', 'liberonda-privacy' ) }</Button> }>{ __( 'Connect a service first, for example Google Analytics or Meta. Then you can choose here who hears about purchases.', 'liberonda-privacy' ) }</Notice>
					: <Notice>{ __( 'This part needs WooCommerce.', 'liberonda-privacy' ) }</Notice> }
			</Card>
		);
	}
	return (
		<Card part={ part }>
			<ul className="lbp-ui-buyers">
				{ list.map( ( c ) => {
					const chosen = s.conversions.includes( c.slug );
					return (
						<li key={ c.slug }>
							<Switch label={ c.name } checked={ chosen } onChange={ ( v ) => toggle( c.slug, v ) } />
							{ chosen && c.field && <Text label={ 'google-ads' === c.slug ? __( 'Label of the conversion', 'liberonda-privacy' ) : __( 'Name of the conversion in your account', 'liberonda-privacy' ) } help={ 'google-ads' === c.slug ? __( 'You can paste the whole code that Google Ads shows for the conversion.', 'liberonda-privacy' ) : undefined } optional={ ! c.needed } error={ errors[ c.field ] || ( c.needed && ! s[ c.field ] ? __( 'Without it nothing is sent.', 'liberonda-privacy' ) : undefined ) } value={ s[ c.field ] } placeholder={ c.example } onChange={ set( c.field ) } spellCheck="false" autoComplete="off" className="lbp-ui-input lbp-ui-code" /> }
							{ chosen && c.other.length > 0 && <Notice tone="warn">{ sprintf( __( '%s may already send purchases. To avoid counting them twice we send none to this service.', 'liberonda-privacy' ), c.other.join( ', ' ) ) }</Notice> }
						</li>
					);
				} ) }
			</ul>
			{ s.conversions.length > 0 && (
				<Fragment>
					<Choice label={ __( 'Count an order', 'liberonda-privacy' ) } value={ s.conversions_when } onChange={ set( 'conversions_when' ) } options={ [ opt( 'placed', __( 'As soon as it is placed', 'liberonda-privacy' ) ), opt( 'paid', __( 'Only if it is already paid', 'liberonda-privacy' ) ) ] } />
					<Switch label={ __( 'Also send the names of the products', 'liberonda-privacy' ) } help={ __( 'Leave it off if a name can say something about health, beliefs or private life.', 'liberonda-privacy' ) } checked={ !! s.conversions_names } onChange={ ( v ) => set( 'conversions_names' )( v ? 1 : 0 ) } />
				</Fragment>
			) }
			<Limits>{ __( 'We send the number, the amounts and the products of the order. Never name, address, e-mail or telephone. Purchases of visitors who refuse are not counted, so the totals are lower than in your shop.', 'liberonda-privacy' ) }</Limits>
		</Card>
	);
}

function America( { part, data, s, set } ) {
	const flag = ( key ) => ( v ) => set( key )( v ? 1 : 0 );
	return (
		<Card part={ part }>
			<Switch label={ __( 'Offer the opt-out', 'liberonda-privacy' ) } help={ __( 'It works for every visitor, whatever the country.', 'liberonda-privacy' ) } checked={ !! s.us_optout } onChange={ flag( 'us_optout' ) } />
			{ !! s.us_optout && (
				<Fragment>
					<Switch label={ __( 'Link at the bottom of every page', 'liberonda-privacy' ) } help={ `“${ data.optout.labels[ data.optout.icon ? s.us_label : 'sell' ] }”` } checked={ !! s.us_footer } onChange={ flag( 'us_footer' ) } />
					{ ! s.us_footer && <Notice tone="warn">{ __( 'Put the link where everybody finds it: the block “Do not sell or share”, the code [liberonda_privacy_optout], or any link to #lbp-optout.', 'liberonda-privacy' ) }</Notice> }
					{ data.optout.icon && <Choice label={ __( 'Name of the link', 'liberonda-privacy' ) } value={ s.us_label } onChange={ set( 'us_label' ) } options={ [ opt( 'sell', data.optout.labels.sell ), opt( 'choices', data.optout.labels.choices ) ] } /> }
					<Choice tiles label={ __( 'After an opt-out', 'liberonda-privacy' ) } value={ s.us_mode } onChange={ set( 'us_mode' ) } options={ [
						{ value: 'block', label: __( 'Stop advertising services', 'liberonda-privacy' ), help: __( 'The simplest and the safest.', 'liberonda-privacy' ) },
						{ value: 'limit', label: __( 'Limit those that can be limited', 'liberonda-privacy' ), help: sprintf( __( '%s go on with limited use of the data. The others stop.', 'liberonda-privacy' ), data.optout.limits.join( ', ' ) ) },
					] } />
					{ 'limit' === s.us_mode && <Notice tone="warn">{ __( 'It works only for services connected here. Check that your contract with each provider covers limited use.', 'liberonda-privacy' ) }</Notice> }
					<Switch label={ __( 'Tell the advertising exchanges too', 'liberonda-privacy' ) } help={ __( 'Sends the opt-out in the format of the Global Privacy Platform, read by Google Ad Manager and others. The country lookup of this site finds the state.', 'liberonda-privacy' ) } checked={ !! s.gpp } onChange={ flag( 'gpp' ) } />
				</Fragment>
			) }
			<Limits>{ __( 'A browser that sends Global Privacy Control counts as an opt-out, also after an earlier yes. For 13 months the banner does not come back by itself to who opted out, and a new yes needs a second confirmation. The signal for exchanges covers 16 states; Maryland, Indiana, Kentucky and Rhode Island are not included yet. Whether these laws apply to you depends on your size and your customers.', 'liberonda-privacy' ) }</Limits>
		</Card>
	);
}

function VendorPicker( { all, chosen, suggested, onChange } ) {
	const [ search, setSearch ] = useState( '' );
	const byId = useMemo( () => new Map( all.map( ( v ) => [ v.id, v ] ) ), [ all ] );
	const words = search.trim().toLowerCase();
	const found = words ? all.filter( ( v ) => ! chosen.includes( v.id ) && ( v.name.toLowerCase().includes( words ) || String( v.id ) === words ) ).slice( 0, 12 ) : [];
	const ideas = suggested.filter( ( id ) => byId.has( id ) && ! chosen.includes( id ) );
	const add = ( id ) => {
		onChange( [ ...chosen, id ] );
		setSearch( '' );
	};
	return (
		<div className="lbp-ui-vendors">
			<h3>{ sprintf( _n( '%d vendor chosen', '%d vendors chosen', chosen.length, 'liberonda-privacy' ), chosen.length ) }</h3>
			{ chosen.length > 0 && (
				<ul className="lbp-ui-picked">
					{ chosen.map( ( id ) => {
						const name = byId.has( id ) ? byId.get( id ).name : String( id );
						return <li key={ id }>{ name }<button type="button" aria-label={ sprintf( __( 'Remove %s', 'liberonda-privacy' ), name ) } onClick={ () => onChange( chosen.filter( ( v ) => v !== id ) ) }><Icon name="close" size={ 14 } /></button></li>;
					} ) }
				</ul>
			) }
			{ ideas.length > 0 && <Notice action={ <Button small icon="plus" onClick={ () => onChange( [ ...chosen, ...ideas ] ) }>{ __( 'Add them', 'liberonda-privacy' ) }</Button> }>{ sprintf( __( 'Already on your site: %s.', 'liberonda-privacy' ), ideas.map( ( id ) => byId.get( id ).name ).join( ', ' ) ) }</Notice> }
			<Text label={ __( 'Look for a vendor', 'liberonda-privacy' ) } value={ search } onChange={ setSearch } placeholder={ __( 'Name or number', 'liberonda-privacy' ) } autoComplete="off" />
			{ words && ( found.length
				? <ul className="lbp-ui-found">{ found.map( ( v ) => <li key={ v.id }><button type="button" onClick={ () => add( v.id ) }><Icon name="plus" size={ 16 } /><span>{ v.name }</span><small>{ v.id }</small></button></li> ) }</ul>
				: <p className="lbp-ui-muted">{ __( 'No vendor with this name.', 'liberonda-privacy' ) }</p> ) }
			{ chosen.length > 50 && <Notice tone="warn">{ __( 'Nobody can judge so many vendors. Keep only those that really show adverts on your site.', 'liberonda-privacy' ) }</Notice> }
		</div>
	);
}

function EuropeForm( { tcf, onClose, onSaved } ) {
	const state = useLoad( '/tcf' );
	const [ v, setV ] = useState( { cmp_id: tcf.cmp_id || '', cmp_version: tcf.cmp_version, confirmed: tcf.confirmed } );
	const [ vendors, setVendors ] = useState( null );
	const [ errors, setErrors ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const set = ( key ) => ( value ) => {
		setErrors( {} );
		setV( ( o ) => ( { ...o, [ key ]: value } ) );
	};
	const data = state.data;
	const chosen = vendors || ( data ? data.chosen : [] );
	const known = data && data.vendors.length > 0;
	const save = async ( e ) => {
		e.preventDefault();
		setBusy( true );
		try {
			const next = await post( '/tcf', { on: true, ...v, confirmed: !! v.confirmed, ...( known ? { vendors: chosen } : {} ) } );
			state.setData( next );
			onSaved( next );
			if ( known ) {
				toast( __( 'Changes saved', 'liberonda-privacy' ) );
				onClose();
				return;
			}
		} catch ( error ) {
			setErrors( ( error.data && error.data.fields ) || {} );
			toast( errorText( error ), 'error' );
		}
		setBusy( false );
	};
	return (
		<Modal title={ __( 'IAB Europe signal', 'liberonda-privacy' ) } onClose={ onClose } footer={
			<Fragment>
				<Button onClick={ onClose }>{ __( 'Cancel', 'liberonda-privacy' ) }</Button>
				<Button kind="primary" type="submit" form="lbp-ui-tcf-form" busy={ busy }>{ known ? __( 'Save', 'liberonda-privacy' ) : __( 'Verify and download the vendors', 'liberonda-privacy' ) }</Button>
			</Fragment>
		}>
			<form id="lbp-ui-tcf-form" className="lbp-ui-stack" onSubmit={ save }>
				<Text label={ __( 'Number of your consent platform (CMP ID)', 'liberonda-privacy' ) } help={ __( 'IAB Europe gives it after registration. We look it up in its public list.', 'liberonda-privacy' ) } error={ errors.cmp_id } inputMode="numeric" value={ String( v.cmp_id ) } onChange={ set( 'cmp_id' ) } autoComplete="off" />
				<Check label={ __( 'I am registered with IAB Europe with this number, and its policies allow me to use it on this site.', 'liberonda-privacy' ) } checked={ v.confirmed } onChange={ set( 'confirmed' ) } />
				{ errors.confirmed && <div className="lbp-ui-field--error"><p className="lbp-ui-field__help">{ errors.confirmed }</p></div> }
				{ known
					? <VendorPicker all={ data.vendors } chosen={ chosen } suggested={ data.suggested } onChange={ setVendors } />
					: <Notice>{ __( 'Next, your server downloads the list of vendors from IAB Europe and keeps it up to date. No data of your visitors is sent.', 'liberonda-privacy' ) }</Notice> }
			</form>
		</Modal>
	);
}

function Europe( { part, tcf, onChange } ) {
	const [ editing, setEditing ] = useState( false );
	const [ stopping, setStopping ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const run = async ( path, body, message ) => {
		setBusy( true );
		try {
			onChange( await post( path, body ) );
			toast( message );
			setStopping( false );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		setBusy( false );
	};
	return (
		<Card part={ part }>
			<Notice tone="warn">{ __( 'Leave it off unless you have registered a consent platform with IAB Europe yourself. This plugin has no registration of its own and no certification by Google, so with it alone Google does not show personalised adverts in Europe.', 'liberonda-privacy' ) }</Notice>
			{ tcf.wanted && tcf.problem && <Notice tone="fail">{ tcf.problem }</Notice> }
			{ tcf.wanted && (
				<dl className="lbp-ui-facts-row">
					<div><dt>{ __( 'Consent platform', 'liberonda-privacy' ) }</dt><dd>{ tcf.cmp_name ? `${ tcf.cmp_name } (${ tcf.cmp_id })` : '–' }</dd></div>
					<div><dt>{ __( 'Vendors', 'liberonda-privacy' ) }</dt><dd>{ tcf.count }</dd></div>
					<div><dt>{ __( 'List of vendors', 'liberonda-privacy' ) }</dt><dd>{ tcf.fetched ? sprintf( __( 'number %1$d, taken on %2$s', 'liberonda-privacy' ), tcf.version, formatDate( tcf.fetched ) ) : '–' }</dd></div>
				</dl>
			) }
			{ tcf.gone > 0 && <Notice>{ sprintf( _n( '%d vendor has left the list and is no longer asked for.', '%d vendors have left the list and are no longer asked for.', tcf.gone, 'liberonda-privacy' ), tcf.gone ) }</Notice> }
			<div className="lbp-ui-actions">
				<Button kind={ tcf.wanted ? 'secondary' : 'primary' } onClick={ () => setEditing( true ) }>{ tcf.wanted ? __( 'Change number or vendors', 'liberonda-privacy' ) : __( 'I have a number, set it up', 'liberonda-privacy' ) }</Button>
				{ tcf.wanted && <Button busy={ busy } onClick={ () => run( '/tcf/refresh', {}, __( 'List updated', 'liberonda-privacy' ) ) }>{ __( 'Update the list now', 'liberonda-privacy' ) }</Button> }
				{ tcf.wanted && <Button kind="ghost" onClick={ () => setStopping( true ) }>{ __( 'Switch the signal off', 'liberonda-privacy' ) }</Button> }
			</div>
			<Limits>{ __( 'With this signal a longer window replaces your banner: visitors choose purposes and vendors one by one, with the texts set by IAB Europe. Before you go live, have it checked by IAB Europe.', 'liberonda-privacy' ) }</Limits>
			{ editing && <EuropeForm tcf={ tcf } onClose={ () => setEditing( false ) } onSaved={ onChange } /> }
			{ stopping && (
				<Confirm title={ __( 'Switch off the signal?', 'liberonda-privacy' ) } action={ __( 'Switch the signal off', 'liberonda-privacy' ) } busy={ busy } onClose={ () => setStopping( false ) } onConfirm={ () => run( '/tcf', { on: false }, __( 'Signal switched off', 'liberonda-privacy' ) ) }>
					<p>{ __( 'Your ordinary banner comes back. The list of vendors is deleted from your site; your choice of vendors stays.', 'liberonda-privacy' ) }</p>
				</Confirm>
			) }
		</Card>
	);
}

function Board( { data, setData } ) {
	const [ errors, setErrors ] = useState( {} );
	const form = useDraft( data.settings, async ( draft ) => {
		try {
			const next = await post( '/advertising', draft );
			setData( next );
			setErrors( {} );
			return next.settings;
		} catch ( e ) {
			setErrors( ( e.data && e.data.fields ) || {} );
			throw e;
		}
	} );
	const s = form.draft;
	const set = ( key ) => ( value ) => {
		setErrors( {} );
		form.setDraft( ( o ) => ( { ...o, [ key ]: value } ) );
	};
	const tcf = data.tcf;
	const buyers = data.conversions.services.filter( ( c ) => s.conversions.includes( c.slug ) ).length;
	const told = data.signals.told.length;
	const parts = {
		signals: {
			id: 'signals', title: __( 'Signals to the providers', 'liberonda-privacy' ), about: __( 'Google, Meta and the others hear what the visitor chose.', 'liberonda-privacy' ),
			intro: __( 'Your services hear the real choice of each visitor, and hear it again when it changes. This works by itself.', 'liberonda-privacy' ),
			state: told ? on( sprintf( _n( '%d service', '%d services', told, 'liberonda-privacy' ), told ) ) : { tone: 'neutral', label: __( 'Ready', 'liberonda-privacy' ) },
		},
		purchases: {
			id: 'purchases', title: __( 'Purchases', 'liberonda-privacy' ), about: __( 'Know which advert or visit led to an order.', 'liberonda-privacy' ),
			intro: __( 'After an order, the services you choose hear how much it was. Only for visitors who allow that service.', 'liberonda-privacy' ),
			state: buyers ? on( sprintf( _n( '%d service', '%d services', buyers, 'liberonda-privacy' ), buyers ) ) : off,
		},
		america: {
			id: 'america', title: __( 'Visitors from the United States', 'liberonda-privacy' ), about: __( 'The link “Do not sell or share my personal information”.', 'liberonda-privacy' ),
			intro: __( 'Several states give people the right to stop the sale and sharing of their data for advertising.', 'liberonda-privacy' ),
			state: s.us_optout ? on() : off,
		},
		europe: {
			id: 'europe', title: __( 'IAB Europe signal (TCF)', 'liberonda-privacy' ), about: __( 'Only for publishers registered with IAB Europe.', 'liberonda-privacy' ),
			intro: __( 'The language in which advertising exchanges read consent in Europe. Few sites need it.', 'liberonda-privacy' ),
			state: tcf.on ? on() : tcf.wanted ? { tone: 'fail', label: __( 'Not running', 'liberonda-privacy' ) } : off,
		},
	};
	const props = { data, s, set, errors };
	return (
		<Fragment>
			<Glance parts={ Object.values( parts ) } />
			<Signals part={ parts.signals } { ...props } />
			<Purchases part={ parts.purchases } { ...props } />
			<America part={ parts.america } { ...props } />
			<Europe part={ parts.europe } tcf={ tcf } onChange={ ( next ) => setData( { ...data, tcf: next } ) } />
			<SaveBar dirty={ form.dirty } saving={ form.saving } onSave={ form.save } onDiscard={ form.discard } />
		</Fragment>
	);
}

export function Advertising() {
	const state = useLoad( '/advertising' );
	return (
		<Page title={ __( 'Advertising', 'liberonda-privacy' ) } intro={ __( 'What advertising companies hear from your site, and what your visitors can stop.', 'liberonda-privacy' ) }>
			<Loaded state={ state }>{ ( data ) => <Board data={ data } setData={ state.setData } /> }</Loaded>
		</Page>
	);
}
