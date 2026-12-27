import { h, Fragment, useState, useEffect, __, sprintf } from '../wp';
import { post } from '../api';
import { useLoad, errorText } from '../hooks';
import { Page, Button, Text, Select, Switch, Choice, Notice, Loaded, toast } from '../ui';
import { CopyCode } from './requests';
import { pageUrl } from './setup';

const quote = ( v ) => v.replace( /["\[\]<>]/g, '' ).trim();
const code = ( tag, atts ) => `[${ tag }${ Object.entries( atts ).map( ( [ k, v ] ) => ( v ? ` ${ k }="${ v }"` : '' ) ).join( '' ) }]`;

function AddToMenu( { menus, link, label } ) {
	const [ menu, setMenu ] = useState( String( menus[ 0 ].id ) );
	const [ busy, setBusy ] = useState( false );
	const add = async () => {
		setBusy( true );
		try {
			await post( '/codes/menu', { menu: Number( menu ), to: link.to, label } );
			toast( __( 'Added to the menu', 'opengdpr' ) );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		setBusy( false );
	};
	return (
		<div className="og-addrow og-addrow--end">
			<Select label={ __( 'Menu of your site', 'opengdpr' ) } value={ menu } onChange={ setMenu } options={ menus.map( ( m ) => ( { value: String( m.id ), label: m.name } ) ) } />
			<Button icon="plus" busy={ busy } onClick={ add }>{ __( 'Add to the menu', 'opengdpr' ) }</Button>
		</div>
	);
}

function Builder( { data } ) {
	const [ to, setTo ] = useState( 'settings' );
	const [ type, setType ] = useState( 'button' );
	const [ label, setLabel ] = useState( '' );
	const link = data.links.find( ( l ) => l.to === to );
	const text = quote( label );
	return (
		<section className="og-topic">
			<header>
				<h2>{ __( 'Make a button or a link', 'opengdpr' ) }</h2>
				<p>{ __( 'Choose what it opens and how it looks, then copy the code into a page, a widget or your page builder.', 'opengdpr' ) }</p>
			</header>
			<div className="og-stack">
				<Choice label={ __( 'What does it open?', 'opengdpr' ) } value={ to } onChange={ setTo } options={ data.links.filter( ( l ) => l.url || data.shop || ! [ 'terms', 'withdrawal' ].includes( l.to ) ).map( ( l ) => ( { value: l.to, label: l.name } ) ) } />
				{ link.url ? (
					<Fragment>
						<div className="og-grid">
							<Choice label={ __( 'Look', 'opengdpr' ) } value={ type } onChange={ setType } options={ [ { value: 'button', label: __( 'Button', 'opengdpr' ) }, { value: 'link', label: __( 'Link', 'opengdpr' ) } ] } />
							<Text label={ __( 'Text', 'opengdpr' ) } optional value={ label } onChange={ setLabel } placeholder={ link.text } help={ __( 'Without a text we use ours, in the language of the page.', 'opengdpr' ) } />
						</div>
						<div className="og-sample" aria-hidden="true"><span className={ 'is-' + type }>{ text || link.text }</span></div>
						<CopyCode code={ code( 'wpog_link', { to, type: type === 'button' ? type : '', label: text } ) } label={ __( 'Copy the code of the button', 'opengdpr' ) } />
						<p className="og-muted">{ __( 'For a menu, or for a button you already have, use this address instead:', 'opengdpr' ) }</p>
						<CopyCode code={ link.url } label={ __( 'Copy the address', 'opengdpr' ) } />
						{ data.menus.length > 0 && ! data.block_theme && <AddToMenu menus={ data.menus } link={ link } label={ text } /> }
						{ data.block_theme && <p className="og-muted">{ __( 'Your theme is edited with blocks: in the site editor you can also add the block “Privacy link”.', 'opengdpr' ) }</p> }
					</Fragment>
				) : (
					<Notice tone="warn" action={ <Button small href={ pageUrl( [ 'withdrawal', 'requests' ].includes( to ) ? 'wpog-requests' : 'wpog-documents' ) }>{ __( 'Create it', 'opengdpr' ) }</Button> }>
						{ __( 'This page does not exist yet, so there is nothing to open.', 'opengdpr' ) }
					</Notice>
				) }
			</div>
		</section>
	);
}

function Footer( { on } ) {
	const [ shown, setShown ] = useState( on );
	const [ busy, setBusy ] = useState( false );
	const change = async ( value ) => {
		setBusy( true );
		try {
			await post( '/settings/general', { footer_links: value } );
			setShown( !! value );
			toast( value ? __( 'The links are now at the bottom of every page', 'opengdpr' ) : __( 'The links were removed from the bottom of the pages', 'opengdpr' ) );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		setBusy( false );
	};
	return (
		<section className="og-topic">
			<header>
				<h2>{ __( 'All the links together', 'opengdpr' ) }</h2>
				<p>{ __( 'Visitors must find your legal pages and the cookie preferences from every page.', 'opengdpr' ) }</p>
			</header>
			<div className="og-stack">
				<Switch label={ __( 'Show them at the bottom of every page', 'opengdpr' ) } help={ __( 'The quickest way: nothing to copy. Pages that do not exist are left out.', 'opengdpr' ) } checked={ shown } disabled={ busy } onChange={ change } />
				<p className="og-muted">{ __( 'Or put them where you like, for example in the footer of your theme:', 'opengdpr' ) }</p>
				<CopyCode code="[wpog_links]" label={ __( 'Copy the code of all the links', 'opengdpr' ) } />
			</div>
		</section>
	);
}

const CodeList = ( { title, intro, rows, id } ) => (
	<section className="og-topic" id={ id }>
		<header><h2>{ title }</h2><p>{ intro }</p></header>
		<dl className="og-codes">
			{ rows.map( ( [ value, name, what ] ) => (
				<div key={ value }>
					<dt>{ name }</dt>
					<dd>{ what && <p>{ what }</p> }<CopyCode code={ value } label={ sprintf( __( 'Copy the code: %s', 'opengdpr' ), name ) } /></dd>
				</div>
			) ) }
		</dl>
	</section>
);

function Ads( { ready, network } ) {
	const path = `/${ network }/`;
	const [ slot, setSlot ] = useState( '' );
	const [ unit, setUnit ] = useState( '' );
	const [ sizes, setSizes ] = useState( '300x250' );
	return (
		<section className="og-topic" id="ads">
			<header>
				<h2>{ __( 'Places for adverts', 'opengdpr' ) }</h2>
				<p>{ __( 'The advert appears where you put the code, only for visitors who allow marketing.', 'opengdpr' ) }</p>
			</header>
			<div className="og-stack">
				{ ready[ 'google-adsense' ] && (
					<Fragment>
						<Text label={ __( 'AdSense: number of the ad unit', 'opengdpr' ) } value={ slot } onChange={ setSlot } placeholder="1234567890" inputMode="numeric" />
						<CopyCode code={ code( 'wpog_ad', { slot: quote( slot ) || '1234567890' } ) } label={ __( 'Copy the code of the AdSense place', 'opengdpr' ) } />
					</Fragment>
				) }
				{ ready[ 'google-ad-manager' ] && (
					<Fragment>
						<div className="og-grid">
							<Text label={ __( 'Ad Manager: path of the ad unit', 'opengdpr' ) } value={ unit } onChange={ setUnit } placeholder={ path + 'home' } error={ unit && ! unit.startsWith( path ) ? sprintf( __( 'It must start with %s, the code of the connected network.', 'opengdpr' ), path ) : '' } />
							<Text label={ __( 'Sizes', 'opengdpr' ) } help={ __( 'Width and height in pixels, separated by commas.', 'opengdpr' ) } value={ sizes } onChange={ setSizes } placeholder="300x250,336x280" />
						</div>
						<CopyCode code={ code( 'wpog_ad', { unit: quote( unit ) || path + 'home', sizes: quote( sizes ) } ) } label={ __( 'Copy the code of the Ad Manager place', 'opengdpr' ) } />
					</Fragment>
				) }
			</div>
		</section>
	);
}

function Content( { data } ) {
	// The page is drawn after the browser looked for the place in the address.
	useEffect( () => {
		const at = window.location.hash && document.getElementById( window.location.hash.slice( 1 ) );
		if ( at ) {
			at.scrollIntoView();
		}
	}, [] );
	const documents = [
		[ '[wpog_document type="privacy"]', __( 'Privacy policy', 'opengdpr' ) ],
		[ '[wpog_document type="cookie"]', __( 'Cookie policy', 'opengdpr' ) ],
		...( data.shop ? [
			[ '[wpog_document type="terms"]', __( 'Terms and conditions of sale', 'opengdpr' ) ],
			[ '[wpog_document type="withdrawal"]', __( 'Right of withdrawal', 'opengdpr' ) ],
		] : [] ),
		[ '[wpog_cookie_table]', __( 'Table of the cookies in use', 'opengdpr' ), __( 'For one category only, add for example category="marketing".', 'opengdpr' ) ],
	];
	const forms = [
		[ '[wpog_requests]', __( 'Privacy requests form', 'opengdpr' ), __( 'People ask for a copy of their data or for its deletion.', 'opengdpr' ) ],
		[ '[wpog_account]', __( 'My privacy', 'opengdpr' ), __( 'Logged-in people see and change their consents.', 'opengdpr' ) ],
		...( data.shop ? [ [ '[wpog_withdrawal]', __( 'Online withdrawal from purchases', 'opengdpr' ), __( 'Customers cancel a purchase within the legal period.', 'opengdpr' ) ] ] : [] ),
		[ '[wpog_consents form="contact"]', __( 'Consent boxes for a form without an integration', 'opengdpr' ), __( 'Put it inside the form and give each form its own name.', 'opengdpr' ) ],
	];
	return (
		<div className="og-topics">
			<Builder data={ data } />
			<Footer on={ data.footer } />
			{ ( data.ads[ 'google-adsense' ] || data.ads[ 'google-ad-manager' ] ) && <Ads ready={ data.ads } network={ data.network } /> }
			<CodeList id="documents" title={ __( 'Whole documents', 'opengdpr' ) } intro={ __( 'The full text inside a page of yours. The pages made by the plugin already have it.', 'opengdpr' ) } rows={ documents } />
			<CodeList id="forms" title={ __( 'Forms', 'opengdpr' ) } intro={ __( 'Ready to use in any page.', 'opengdpr' ) } rows={ forms } />
		</div>
	);
}

export function Codes() {
	const state = useLoad( '/codes' );
	return (
		<Page title={ __( 'Buttons and codes', 'opengdpr' ) } intro={ __( 'Everything you can place in your pages: a button for the cookie preferences, links to the legal pages, documents and forms.', 'opengdpr' ) }>
			<Loaded state={ state }>{ ( data ) => <Content data={ data } /> }</Loaded>
		</Page>
	);
}
