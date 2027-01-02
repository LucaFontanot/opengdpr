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
			toast( __( 'Added to the menu', 'liberonda-privacy' ) );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		setBusy( false );
	};
	return (
		<div className="lbp-ui-addrow lbp-ui-addrow--end">
			<Select label={ __( 'Menu of your site', 'liberonda-privacy' ) } value={ menu } onChange={ setMenu } options={ menus.map( ( m ) => ( { value: String( m.id ), label: m.name } ) ) } />
			<Button icon="plus" busy={ busy } onClick={ add }>{ __( 'Add to the menu', 'liberonda-privacy' ) }</Button>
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
		<section className="lbp-ui-topic">
			<header>
				<h2>{ __( 'Make a button or a link', 'liberonda-privacy' ) }</h2>
				<p>{ __( 'Choose what it opens and how it looks, then copy the code into a page, a widget or your page builder.', 'liberonda-privacy' ) }</p>
			</header>
			<div className="lbp-ui-stack">
				<Choice label={ __( 'What does it open?', 'liberonda-privacy' ) } value={ to } onChange={ setTo } options={ data.links.filter( ( l ) => l.url || data.shop || ! [ 'terms', 'withdrawal' ].includes( l.to ) ).map( ( l ) => ( { value: l.to, label: l.name } ) ) } />
				{ link.url ? (
					<Fragment>
						<div className="lbp-ui-grid">
							<Choice label={ __( 'Look', 'liberonda-privacy' ) } value={ type } onChange={ setType } options={ [ { value: 'button', label: __( 'Button', 'liberonda-privacy' ) }, { value: 'link', label: __( 'Link', 'liberonda-privacy' ) } ] } />
							<Text label={ __( 'Text', 'liberonda-privacy' ) } optional value={ label } onChange={ setLabel } placeholder={ link.text } help={ __( 'Without a text we use ours, in the language of the page.', 'liberonda-privacy' ) } />
						</div>
						<div className="lbp-ui-sample" aria-hidden="true"><span className={ 'is-' + type }>{ text || link.text }</span></div>
						<CopyCode code={ code( 'liberonda_privacy_link', { to, type: type === 'button' ? type : '', label: text } ) } label={ __( 'Copy the code of the button', 'liberonda-privacy' ) } />
						<p className="lbp-ui-muted">{ __( 'For a menu, or for a button you already have, use this address instead:', 'liberonda-privacy' ) }</p>
						<CopyCode code={ link.url } label={ __( 'Copy the address', 'liberonda-privacy' ) } />
						{ data.menus.length > 0 && ! data.block_theme && <AddToMenu menus={ data.menus } link={ link } label={ text } /> }
						{ data.block_theme && <p className="lbp-ui-muted">{ __( 'Your theme is edited with blocks: in the site editor you can also add the block “Privacy link”.', 'liberonda-privacy' ) }</p> }
					</Fragment>
				) : (
					<Notice tone="warn" action={ <Button small href={ pageUrl( [ 'withdrawal', 'requests' ].includes( to ) ? 'liberonda-privacy-requests' : 'liberonda-privacy-documents' ) }>{ __( 'Create it', 'liberonda-privacy' ) }</Button> }>
						{ __( 'This page does not exist yet, so there is nothing to open.', 'liberonda-privacy' ) }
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
			toast( value ? __( 'The links are now at the bottom of every page', 'liberonda-privacy' ) : __( 'The links were removed from the bottom of the pages', 'liberonda-privacy' ) );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		setBusy( false );
	};
	return (
		<section className="lbp-ui-topic">
			<header>
				<h2>{ __( 'All the links together', 'liberonda-privacy' ) }</h2>
				<p>{ __( 'Visitors must find your legal pages and the cookie preferences from every page.', 'liberonda-privacy' ) }</p>
			</header>
			<div className="lbp-ui-stack">
				<Switch label={ __( 'Show them at the bottom of every page', 'liberonda-privacy' ) } help={ __( 'The quickest way: nothing to copy. Pages that do not exist are left out.', 'liberonda-privacy' ) } checked={ shown } disabled={ busy } onChange={ change } />
				<p className="lbp-ui-muted">{ __( 'Or put them where you like, for example in the footer of your theme:', 'liberonda-privacy' ) }</p>
				<CopyCode code="[liberonda_privacy_links]" label={ __( 'Copy the code of all the links', 'liberonda-privacy' ) } />
			</div>
		</section>
	);
}

const CodeList = ( { title, intro, rows, id } ) => (
	<section className="lbp-ui-topic" id={ id }>
		<header><h2>{ title }</h2><p>{ intro }</p></header>
		<dl className="lbp-ui-codes">
			{ rows.map( ( [ value, name, what ] ) => (
				<div key={ value }>
					<dt>{ name }</dt>
					<dd>{ what && <p>{ what }</p> }<CopyCode code={ value } label={ sprintf( __( 'Copy the code: %s', 'liberonda-privacy' ), name ) } /></dd>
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
		<section className="lbp-ui-topic" id="ads">
			<header>
				<h2>{ __( 'Places for adverts', 'liberonda-privacy' ) }</h2>
				<p>{ __( 'The advert appears where you put the code, only for visitors who allow marketing.', 'liberonda-privacy' ) }</p>
			</header>
			<div className="lbp-ui-stack">
				{ ready[ 'google-adsense' ] && (
					<Fragment>
						<Text label={ __( 'AdSense: number of the ad unit', 'liberonda-privacy' ) } value={ slot } onChange={ setSlot } placeholder="1234567890" inputMode="numeric" />
						<CopyCode code={ code( 'liberonda_privacy_ad', { slot: quote( slot ) || '1234567890' } ) } label={ __( 'Copy the code of the AdSense place', 'liberonda-privacy' ) } />
					</Fragment>
				) }
				{ ready[ 'google-ad-manager' ] && (
					<Fragment>
						<div className="lbp-ui-grid">
							<Text label={ __( 'Ad Manager: path of the ad unit', 'liberonda-privacy' ) } value={ unit } onChange={ setUnit } placeholder={ path + 'home' } error={ unit && ! unit.startsWith( path ) ? sprintf( __( 'It must start with %s, the code of the connected network.', 'liberonda-privacy' ), path ) : '' } />
							<Text label={ __( 'Sizes', 'liberonda-privacy' ) } help={ __( 'Width and height in pixels, separated by commas.', 'liberonda-privacy' ) } value={ sizes } onChange={ setSizes } placeholder="300x250,336x280" />
						</div>
						<CopyCode code={ code( 'liberonda_privacy_ad', { unit: quote( unit ) || path + 'home', sizes: quote( sizes ) } ) } label={ __( 'Copy the code of the Ad Manager place', 'liberonda-privacy' ) } />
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
		[ '[liberonda_privacy_document type="privacy"]', __( 'Privacy policy', 'liberonda-privacy' ) ],
		[ '[liberonda_privacy_document type="cookie"]', __( 'Cookie policy', 'liberonda-privacy' ) ],
		...( data.shop ? [
			[ '[liberonda_privacy_document type="terms"]', __( 'Terms and conditions of sale', 'liberonda-privacy' ) ],
			[ '[liberonda_privacy_document type="withdrawal"]', __( 'Right of withdrawal', 'liberonda-privacy' ) ],
		] : [] ),
		[ '[liberonda_privacy_cookie_table]', __( 'Table of the cookies in use', 'liberonda-privacy' ), __( 'For one category only, add for example category="marketing".', 'liberonda-privacy' ) ],
	];
	const forms = [
		[ '[liberonda_privacy_requests]', __( 'Privacy requests form', 'liberonda-privacy' ), __( 'People ask for a copy of their data or for its deletion.', 'liberonda-privacy' ) ],
		[ '[liberonda_privacy_account]', __( 'My privacy', 'liberonda-privacy' ), __( 'Logged-in people see and change their consents.', 'liberonda-privacy' ) ],
		...( data.shop ? [ [ '[liberonda_privacy_withdrawal]', __( 'Online withdrawal from purchases', 'liberonda-privacy' ), __( 'Customers cancel a purchase within the legal period.', 'liberonda-privacy' ) ] ] : [] ),
		[ '[liberonda_privacy_consents form="contact"]', __( 'Consent boxes for a form without an integration', 'liberonda-privacy' ), __( 'Put it inside the form and give each form its own name.', 'liberonda-privacy' ) ],
	];
	return (
		<div className="lbp-ui-topics">
			<Builder data={ data } />
			<Footer on={ data.footer } />
			{ ( data.ads[ 'google-adsense' ] || data.ads[ 'google-ad-manager' ] ) && <Ads ready={ data.ads } network={ data.network } /> }
			<CodeList id="documents" title={ __( 'Whole documents', 'liberonda-privacy' ) } intro={ __( 'The full text inside a page of yours. The pages made by the plugin already have it.', 'liberonda-privacy' ) } rows={ documents } />
			<CodeList id="forms" title={ __( 'Forms', 'liberonda-privacy' ) } intro={ __( 'Ready to use in any page.', 'liberonda-privacy' ) } rows={ forms } />
		</div>
	);
}

export function Codes() {
	const state = useLoad( '/codes' );
	return (
		<Page title={ __( 'Buttons and codes', 'liberonda-privacy' ) } intro={ __( 'Everything you can place in your pages: a button for the cookie preferences, links to the legal pages, documents and forms.', 'liberonda-privacy' ) }>
			<Loaded state={ state }>{ ( data ) => <Content data={ data } /> }</Loaded>
		</Page>
	);
}
