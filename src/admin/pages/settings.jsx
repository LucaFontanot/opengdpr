import { h, Fragment, useState, useEffect, useRef, __, _n, sprintf } from '../wp';
import { Page, Tabs, useTab, Button, SaveBar, Text, Select, Switch, Check, Choice, Notice, Badge, Icon, Loaded, Sortable, Modal, toast, formatDate } from '../ui';
import { get, post } from '../api';
import { useLoad, useDraft, errorText } from '../hooks';

const admin = window.wpogAdmin;
const pageLink = ( slug, tab ) => `${ admin.adminUrl }?page=${ slug }${ tab ? '#' + tab : '' }`;

// One subject: what it is about on the left, its controls on the right.
const Topic = ( { title, intro, children } ) => (
	<section className="og-topic">
		<header>
			<h2>{ title }</h2>
			{ intro && <p>{ intro }</p> }
		</header>
		<div className="og-stack">{ children }</div>
	</section>
);

/* Behaviour */

const DURATIONS = [
	[ 184, __( '6 months', 'opengdpr' ) ],
	[ 275, __( '9 months', 'opengdpr' ) ],
	[ 365, __( '12 months', 'opengdpr' ) ],
	[ 395, __( '13 months', 'opengdpr' ) ],
];

export const durationText = ( days ) => {
	const known = DURATIONS.find( ( d ) => d[ 0 ] === days );
	return known ? known[ 1 ] : sprintf( _n( '%d day', '%d days', days, 'opengdpr' ), days );
};

// The whole tab in three sentences that follow the switches.
function Story( { g } ) {
	if ( ! g.enabled ) {
		return (
			<div className="og-story og-story--off">
				<p>{ __( 'The banner is off. Visitors are not asked anything and nothing is held back.', 'opengdpr' ) }</p>
			</div>
		);
	}
	const steps = [
		[
			__( 'Someone arrives', 'opengdpr' ),
			g.blocking
				? __( 'They see the banner. Statistics, ads and videos wait for an answer.', 'opengdpr' )
				: __( 'They see the banner, but statistics, ads and videos start anyway.', 'opengdpr' ),
		],
		[
			__( 'They choose', 'opengdpr' ),
			g.reload_on_change
				? __( 'The page reloads and only what they allowed starts.', 'opengdpr' )
				: __( 'Only what they allowed starts, without reloading the page.', 'opengdpr' ),
		],
		[
			sprintf( __( 'After %s', 'opengdpr' ), durationText( g.consent_duration ) ),
			__( 'The banner appears again and asks once more.', 'opengdpr' ),
		],
	];
	return (
		<ol className="og-story" aria-label={ __( 'What visitors experience now', 'opengdpr' ) }>
			{ steps.map( ( [ when, what ], i ) => (
				<li key={ i } className={ i === 0 && ! g.blocking ? 'is-warn' : '' }>
					<strong>{ when }</strong>
					<p>{ what }</p>
				</li>
			) ) }
		</ol>
	);
}

function Excluded( { value, onChange, pages } ) {
	const [ typed, setTyped ] = useState( '' );
	const path = ( url ) => {
		try {
			return new URL( url, admin.siteUrl ).pathname;
		} catch ( e ) {
			return '';
		}
	};
	// Pages are remembered by number, so they survive a change of address.
	const add = () => {
		const page = pages.find( ( p ) => p.title === typed );
		const rule = page ? String( page.id ) : path( typed.trim() );
		if ( rule && ! value.includes( rule ) ) {
			onChange( [ ...value, rule ] );
		}
		setTyped( '' );
	};
	const title = ( rule ) => {
		const page = pages.find( ( p ) => String( p.id ) === rule );
		return page ? page.title : rule;
	};
	return (
		<div className="og-field">
			<label htmlFor="og-excluded">{ __( 'Pages without the banner', 'opengdpr' ) }</label>
			{ value.length > 0 && (
				<ul className="og-chips">
					{ value.map( ( v ) => (
						<li key={ v }>
							<span title={ v }>{ title( v ) }</span>
							<button type="button" onClick={ () => onChange( value.filter( ( x ) => x !== v ) ) } aria-label={ sprintf( __( 'Show the banner on %s again', 'opengdpr' ), title( v ) ) }><Icon name="close" size={ 14 } /></button>
						</li>
					) ) }
				</ul>
			) }
			<div className="og-addrow">
				<input
					id="og-excluded"
					className="og-input"
					list="og-pages"
					value={ typed }
					placeholder={ __( 'Page name or address, like /landing/', 'opengdpr' ) }
					onChange={ ( e ) => setTyped( e.target.value ) }
					onKeyDown={ ( e ) => {
						if ( e.key === 'Enter' ) {
							e.preventDefault();
							add();
						}
					} }
				/>
				<datalist id="og-pages">{ pages.map( ( p ) => <option key={ p.id } value={ p.title }>{ path( p.url ) }</option> ) }</datalist>
				<Button disabled={ ! typed.trim() } onClick={ add }>{ __( 'Add', 'opengdpr' ) }</Button>
			</div>
			<p className="og-field__help">{ __( 'Services stay blocked on these pages: only the banner is hidden. End an address with * to cover everything under it.', 'opengdpr' ) }</p>
		</div>
	);
}

function Roles( { value, onChange } ) {
	return (
		<fieldset className="og-checks">
			<legend>{ __( 'Logged-in people who do not see the banner', 'opengdpr' ) }</legend>
			<div>
				{ Object.entries( admin.roles ).map( ( [ role, name ] ) => (
					<Check key={ role } label={ name } checked={ value.includes( role ) } onChange={ ( on ) => onChange( on ? [ ...value, role ] : value.filter( ( r ) => r !== role ) ) } />
				) ) }
			</div>
			<p className="og-field__help">{ __( 'Useful for people who work on the site. They count as people who refused: services stay blocked for them.', 'opengdpr' ) }</p>
		</fieldset>
	);
}

function Behaviour( { g, set, saved, pages } ) {
	const asking = g.policy_version !== saved.policy_version;
	const next = () => {
		const n = parseFloat( saved.policy_version );
		return n ? String( Math.floor( n ) + 1 ) + '.0' : saved.policy_version + '.1';
	};
	const known = DURATIONS.some( ( d ) => d[ 0 ] === g.consent_duration );
	return (
		<Fragment>
			<Story g={ g } />
			<div className="og-topics">
				<Topic title={ __( 'Cookie banner', 'opengdpr' ) } intro={ __( 'Turn it off only if your site uses no statistics, ads, maps or videos from other companies.', 'opengdpr' ) }>
					<Switch label={ __( 'Ask visitors for their choice', 'opengdpr' ) } checked={ g.enabled } onChange={ ( v ) => set( 'enabled', v ) } />
				</Topic>

				<Topic title={ __( 'Before they choose', 'opengdpr' ) } intro={ __( 'The law wants nothing optional to start until the visitor says yes.', 'opengdpr' ) }>
					<Switch label={ __( 'Hold back optional services', 'opengdpr' ) } help={ __( 'Statistics, ads, maps and videos start only after permission.', 'opengdpr' ) } checked={ g.blocking } onChange={ ( v ) => set( 'blocking', v ) } />
					{ ! g.blocking && <Notice tone="warn">{ __( 'Without this the banner is only decoration: services start before anyone agrees. Leave it off only while you look for a problem.', 'opengdpr' ) }</Notice> }
					<Switch label={ __( 'Show a note where a video or map is waiting', 'opengdpr' ) } help={ __( 'Visitors see why it is missing and can allow it with one click. Otherwise the space stays empty.', 'opengdpr' ) } checked={ g.placeholders } disabled={ ! g.blocking } onChange={ ( v ) => set( 'placeholders', v ) } />
				</Topic>

				<Topic title={ __( 'After they choose', 'opengdpr' ) } intro={ __( 'People can always change their mind with the button at the edge of the page.', 'opengdpr' ) }>
					<Choice
						label={ __( 'Remember the choice for', 'opengdpr' ) }
						value={ g.consent_duration }
						onChange={ ( v ) => set( 'consent_duration', v ) }
						options={ [ ...DURATIONS, ...( known ? [] : [ [ g.consent_duration, durationText( g.consent_duration ) ] ] ) ].map( ( [ value, label ] ) => ( { value, label } ) ) }
						help={ __( 'After a refusal you may not ask again for at least 6 months.', 'opengdpr' ) }
					/>
					{ g.consent_duration < 184 && <Notice tone="warn">{ __( 'Less than 6 months is not allowed after a refusal, so the banner already waits 6 months. Choose one of the durations above.', 'opengdpr' ) }</Notice> }
					<Switch label={ __( 'Reload the page after a choice', 'opengdpr' ) } help={ __( 'Turn this on only if a service does not start by itself after permission.', 'opengdpr' ) } checked={ g.reload_on_change } onChange={ ( v ) => set( 'reload_on_change', v ) } />
					<div className="og-again">
						<div>
							<strong>{ __( 'Ask everyone again', 'opengdpr' ) }</strong>
							<p>{ asking ? __( 'As soon as you save, every visitor sees the banner again.', 'opengdpr' ) : __( 'Useful when you add a new company or use data for something new. Not needed for small text changes.', 'opengdpr' ) }</p>
						</div>
						<Button small icon={ asking ? 'undo' : 'refresh' } onClick={ () => set( 'policy_version', asking ? saved.policy_version : next() ) }>
							{ asking ? __( 'Do not ask again', 'opengdpr' ) : __( 'Ask again', 'opengdpr' ) }
						</Button>
					</div>
				</Topic>

				<Topic title={ __( 'Exceptions', 'opengdpr' ) } intro={ __( 'Who does not need the banner, and where it would be in the way.', 'opengdpr' ) }>
					<Switch label={ __( 'Do not show it to search engines', 'opengdpr' ) } help={ __( 'Search engines read your page without the banner in front of it.', 'opengdpr' ) } checked={ g.hide_for_bots } onChange={ ( v ) => set( 'hide_for_bots', v ) } />
					<Switch label={ __( 'Show it even when a content blocker hides it', 'opengdpr' ) } help={ __( 'Without the banner these visitors cannot answer, and services that need consent stay off for them. If the normal banner cannot appear, a small one does. Some people hide banners on purpose: that is why this is off at first.', 'opengdpr' ) } checked={ g.persistent_notice } onChange={ ( v ) => set( 'persistent_notice', v ) } />
					<Switch label={ __( 'Listen to the privacy signal of the browser', 'opengdpr' ) } help={ __( 'Some browsers tell sites "do not sell or share my data". Marketing then stays off unless the visitor turns it on.', 'opengdpr' ) } checked={ g.respect_gpc } onChange={ ( v ) => set( 'respect_gpc', v ) } />
					<Roles value={ g.hidden_roles } onChange={ ( v ) => set( 'hidden_roles', v ) } />
					<Excluded value={ g.excluded_pages } onChange={ ( v ) => set( 'excluded_pages', v ) } pages={ pages } />
				</Topic>

				<Topic title={ __( 'Google and other plugins', 'opengdpr' ) } intro={ __( 'Pass the visitor’s choice on to the tools that ask for it.', 'opengdpr' ) }>
					<Switch label={ __( 'Tell Google what the visitor chose', 'opengdpr' ) } help={ __( 'Needed for Google Ads and Analytics in Europe (Google calls it Consent Mode). Harmless if you do not use them.', 'opengdpr' ) } checked={ g.consent_mode } onChange={ ( v ) => set( 'consent_mode', v ) } />
					{ !! g.consent_mode && (
						<div className="og-nested">
							<Switch label={ __( 'Let Google load before the choice', 'opengdpr' ) } help={ __( 'Google then receives anonymous visits even from people who refuse, and uses them to estimate your numbers.', 'opengdpr' ) } checked={ g.consent_mode_advanced } onChange={ ( v ) => set( 'consent_mode_advanced', v ) } />
							{ !! g.consent_mode_advanced && <Notice tone="warn">{ __( 'Google is contacted before anyone agrees. In Europe this is hard to defend, so ask your privacy adviser first.', 'opengdpr' ) }</Notice> }
						</div>
					) }
					<Switch label={ __( 'Share the choice with other WordPress plugins', 'opengdpr' ) } help={ __( 'Works with every plugin that supports the WP Consent API.', 'opengdpr' ) } checked={ g.wp_consent_api } onChange={ ( v ) => set( 'wp_consent_api', v ) } />
					<Switch label={ __( 'Notice new services while you browse your site', 'opengdpr' ) } help={ __( 'When you visit your own pages as administrator, anything new is added to the scan results. Visitors are not affected.', 'opengdpr' ) } checked={ g.detections } onChange={ ( v ) => set( 'detections', v ) } />
					<Switch label={ __( 'Look at your pages every week', 'opengdpr' ) } help={ __( 'After your first scan, the server reads up to 30 pages a week. You get an e-mail only if there is something new.', 'opengdpr' ) } checked={ g.scan_weekly } onChange={ ( v ) => set( 'scan_weekly', v ) } />
				</Topic>
			</div>
		</Fragment>
	);
}

/* Business details */

const EUROPE = 'IT AT BE BG HR CY CZ DK EE FI FR DE GR HU IE LV LT LU MT NL PL PT RO SK SI ES SE IS LI NO'.split( ' ' );
export const COUNTRIES = [ ...EUROPE, 'CH', 'GB', 'SM', 'VA', 'US', 'CA', 'AU', 'BR', 'IN', 'JP', 'TR', 'AE' ];

export const countryName = ( code ) => {
	try {
		return new Intl.DisplayNames( [ document.documentElement.lang || 'en' ], { type: 'region' } ).of( code );
	} catch ( e ) {
		return code;
	}
};

function Business( { p, set } ) {
	const it = p.country === 'IT';
	const person = [ 'person', 'professional', 'sole' ].includes( p.entity );
	const email = ( v ) => ( v && ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( v ) ? __( 'This address is not complete. Example: info@yourshop.com', 'opengdpr' ) : undefined );
	const countries = [ ...new Set( [ p.country, ...COUNTRIES ] ) ].filter( Boolean ).map( ( c ) => ( { value: c, label: countryName( c ) } ) ).sort( ( a, b ) => a.label.localeCompare( b.label ) );
	const field = ( key, label, extra ) => <Text key={ key } label={ label } value={ p[ key ] } onChange={ ( v ) => set( key, v ) } { ...extra } />;
	return (
		<div className="og-topics">
			<Topic title={ __( 'Who runs the site', 'opengdpr' ) } intro={ __( 'These details appear in your documents and in the replies you send. Write them as they are on your invoices.', 'opengdpr' ) }>
				<div className="og-grid">
					<Select
						label={ __( 'You are', 'opengdpr' ) }
						value={ p.entity }
						onChange={ ( v ) => set( 'entity', v ) }
						options={ [
							{ value: 'company', label: __( 'A company', 'opengdpr' ) },
							{ value: 'sole', label: __( 'A sole trader', 'opengdpr' ) },
							{ value: 'professional', label: __( 'A freelancer', 'opengdpr' ) },
							{ value: 'association', label: __( 'An association or charity', 'opengdpr' ) },
							{ value: 'public', label: __( 'A public body', 'opengdpr' ) },
							{ value: 'person', label: __( 'A private person', 'opengdpr' ) },
						] }
					/>
					<Select label={ __( 'Country', 'opengdpr' ) } value={ p.country } onChange={ ( v ) => set( 'country', v ) } options={ countries } />
				</div>
				<div className="og-grid">
					{ field( 'company', person ? __( 'Name and surname, or business name', 'opengdpr' ) : __( 'Full name of the organisation', 'opengdpr' ), { autoComplete: 'organization' } ) }
					{ ! person && field( 'legal_rep', __( 'Legal representative', 'opengdpr' ), { optional: true } ) }
				</div>
			</Topic>
			<Topic title={ __( 'Where to find you', 'opengdpr' ) } intro={ __( 'Visitors use these to exercise their rights, so choose an address someone reads.', 'opengdpr' ) }>
				{ field( 'address', __( 'Street and number', 'opengdpr' ), { autoComplete: 'street-address' } ) }
				<div className="og-spot">
					{ field( 'postcode', __( 'Postcode', 'opengdpr' ), { autoComplete: 'postal-code' } ) }
					{ field( 'city', __( 'City', 'opengdpr' ), { autoComplete: 'address-level2' } ) }
					{ field( 'province', __( 'Province', 'opengdpr' ), { optional: ! it } ) }
				</div>
				<div className="og-grid">
					{ field( 'email', __( 'E-mail', 'opengdpr' ), { type: 'email', autoComplete: 'email', error: email( p.email ) } ) }
					{ field( 'phone', __( 'Phone', 'opengdpr' ), { type: 'tel', autoComplete: 'tel', optional: ! p.sells.length } ) }
					{ it && field( 'pec', __( 'PEC (certified e-mail)', 'opengdpr' ), { type: 'email', optional: true, error: email( p.pec ) } ) }
				</div>
			</Topic>
			{ p.entity !== 'person' && (
				<Topic title={ __( 'Tax and register', 'opengdpr' ) } intro={ __( 'Shops must show these numbers on the site.', 'opengdpr' ) }>
					<div className="og-grid">
						{ field( 'vat', __( 'VAT number', 'opengdpr' ), { optional: p.entity === 'association' } ) }
						{ it && field( 'tax_code', __( 'Tax code (codice fiscale)', 'opengdpr' ), { optional: true } ) }
						{ field( 'register', it ? __( 'Business register and REA number', 'opengdpr' ) : __( 'Business register number', 'opengdpr' ), { optional: true } ) }
						{ p.entity === 'company' && field( 'share_capital', __( 'Share capital', 'opengdpr' ), { optional: true } ) }
					</div>
				</Topic>
			) }
			<Topic title={ __( 'People responsible for privacy', 'opengdpr' ) } intro={ __( 'Most small businesses do not need a data protection officer. Public bodies always do.', 'opengdpr' ) }>
				<Switch label={ __( 'We appointed a data protection officer (DPO)', 'opengdpr' ) } checked={ p.has_dpo } onChange={ ( v ) => set( 'has_dpo', v ) } />
				{ !! p.has_dpo && (
					<div className="og-grid">
						{ field( 'dpo_name', __( 'Name of the officer', 'opengdpr' ), { optional: true } ) }
						{ field( 'dpo_email', __( 'E-mail of the officer', 'opengdpr' ), { type: 'email', error: email( p.dpo_email ) } ) }
					</div>
				) }
				{ ! EUROPE.includes( p.country ) && field( 'eu_rep', __( 'Your representative in the European Union', 'opengdpr' ), { help: __( 'Needed if you are outside the EU and offer goods or services to people who live there. Write name and address.', 'opengdpr' ) } ) }
			</Topic>
			<Topic title={ __( 'Where the site is hosted', 'opengdpr' ) } intro={ __( 'The hosting company stores your visitors’ data, so your privacy policy names it.', 'opengdpr' ) }>
				<div className="og-grid">
					{ field( 'hosting_name', __( 'Hosting company', 'opengdpr' ), { help: __( 'It is on the invoice for your web space.', 'opengdpr' ) } ) }
					<Select label={ __( 'Country of the servers', 'opengdpr' ) } value={ p.hosting_country } onChange={ ( v ) => set( 'hosting_country', v ) } options={ [ { value: '', label: __( 'I do not know', 'opengdpr' ) }, ...( p.hosting_country && ! COUNTRIES.includes( p.hosting_country ) ? [ { value: p.hosting_country, label: p.hosting_country } ] : [] ), ...countries.filter( ( c ) => COUNTRIES.includes( c.value ) ) ] } />
				</div>
			</Topic>
		</div>
	);
}

/* Pages */

function PageRow( { icon, name, what, id, url, hasUrl, builtIn, pages, onChange, missing } ) {
	const [ external, setExternal ] = useState( ! id && !! url );
	const page = pages.find( ( p ) => p.id === id );
	const status = page
		? ( page.status === 'publish' ? <Badge tone="ok">{ __( 'Online', 'opengdpr' ) }</Badge> : <Badge tone="warn">{ __( 'Draft, visitors cannot see it', 'opengdpr' ) }</Badge> )
		: id ? <Badge tone="fail">{ __( 'This page was deleted', 'opengdpr' ) }</Badge>
			: url ? <Badge tone="ok">{ __( 'On another address', 'opengdpr' ) }</Badge>
				: builtIn ? <Badge tone="info">{ __( 'Works, but has no page of its own', 'opengdpr' ) }</Badge> : <Badge tone="warn">{ __( 'Not chosen', 'opengdpr' ) }</Badge>;
	return (
		<li className="og-legalpage">
			<Icon name={ icon } size={ 24 } />
			<div className="og-legalpage__what">
				<h3>{ name }</h3>
				<p>{ what }</p>
				{ status }
			</div>
			<div className="og-stack og-legalpage__pick">
				{ external ? (
					<Text label={ __( 'Address', 'opengdpr' ) } type="url" placeholder="https://" value={ url } onChange={ ( v ) => onChange( { url: v, id: 0 } ) } />
				) : (
					<Select
						label={ __( 'Page', 'opengdpr' ) }
						value={ id || '' }
						onChange={ ( v ) => onChange( { id: Number( v ), url: '' } ) }
						options={ [ { value: '', label: __( 'Choose a page', 'opengdpr' ) }, ...pages.map( ( p ) => ( { value: p.id, label: p.title || p.url } ) ) ] }
					/>
				) }
				<div className="og-row og-legalpage__links">
					{ hasUrl && <button type="button" className="og-link" onClick={ () => setExternal( ! external ) }>{ external ? __( 'Choose a page of this site', 'opengdpr' ) : __( 'It is on another site', 'opengdpr' ) }</button> }
					{ page && <a href={ page.url } target="_blank" rel="noopener">{ __( 'Open the page', 'opengdpr' ) }</a> }
					{ ! page && ! url && missing }
				</div>
			</div>
		</li>
	);
}

function PagesTab( { g, setMany, pages } ) {
	const write = <a href={ pageLink( 'wpog-documents' ) }>{ __( 'Write it for me', 'opengdpr' ) }</a>;
	const list = [
		{ key: 'privacy', icon: 'shield', name: __( 'Privacy policy', 'opengdpr' ), what: __( 'What you do with people’s data. Linked from the banner, forms and checkout.', 'opengdpr' ), hasUrl: true, missing: write },
		{ key: 'cookie', icon: 'cookie', name: __( 'Cookie policy', 'opengdpr' ), what: __( 'The list of cookies. Linked from the banner.', 'opengdpr' ), hasUrl: true, missing: write },
		{ key: 'terms', icon: 'doc', name: __( 'Terms and conditions', 'opengdpr' ), what: __( 'The rules of a purchase. Linked from the checkout.', 'opengdpr' ), hasUrl: true, missing: write },
		{ key: 'withdrawal', icon: 'cart', name: __( 'Order withdrawal', 'opengdpr' ), what: __( 'Where customers cancel a purchase within 14 days. Shops need it since June 2026.', 'opengdpr' ), builtIn: true, missing: <a href={ pageLink( 'wpog-requests', 'form' ) }>{ __( 'Create it', 'opengdpr' ) }</a> },
		{ key: 'requests', icon: 'inbox', name: __( 'Privacy requests', 'opengdpr' ), what: __( 'The form where people ask for a copy of their data or for its deletion.', 'opengdpr' ), builtIn: true, missing: <a href={ pageLink( 'wpog-requests', 'form' ) }>{ __( 'Create it', 'opengdpr' ) }</a> },
	].filter( ( p ) => admin.shop || p.key !== 'withdrawal' || g.withdrawal_page_id );
	return (
		<ul className="og-legalpages">
			{ list.map( ( { key, ...p } ) => (
				<PageRow
					key={ key }
					{ ...p }
					id={ g[ key + '_page_id' ] }
					url={ g[ key + '_url' ] || '' }
					pages={ pages }
					onChange={ ( v ) => setMany( { [ key + '_page_id' ]: v.id, ...( p.hasUrl ? { [ key + '_url' ]: v.url } : {} ) } ) }
				/>
			) ) }
		</ul>
	);
}

/* Menu */

const sidebar = () => document.querySelector( '#toplevel_page_wpog .wp-submenu' );
const slugOf = ( li ) => {
	const a = li.querySelector( 'a' );
	const m = a && a.getAttribute( 'href' ).match( /[?&]page=([\w-]+)/ );
	return m && m[ 1 ];
};

// Rebuild the OpenGDPR entries of the WordPress sidebar in the given order.
function paintSidebar( sections ) {
	const ul = sidebar();
	if ( ! ul ) {
		return;
	}
	const have = {};
	[ ...ul.children ].forEach( ( li ) => {
		const slug = slugOf( li );
		if ( slug ) {
			have[ slug ] = li;
			li.remove();
		}
	} );
	sections.filter( ( s ) => ! s.hidden ).forEach( ( s, i ) => {
		let li = have[ s.slug ];
		if ( ! li ) {
			li = document.createElement( 'li' );
			const a = document.createElement( 'a' );
			a.href = 'admin.php?page=' + s.slug;
			a.textContent = s.title;
			li.append( a );
		}
		li.classList.toggle( 'wp-first-item', i === 0 );
		ul.append( li );
	} );
}

function MenuTab() {
	const [ items, setItems ] = useState( admin.sections );
	const [ state, setState ] = useState( '' );
	const timer = useRef();
	const first = useRef( admin.sections );
	const change = ( next ) => {
		setItems( next );
		paintSidebar( next );
		admin.sections = next;
		setState( 'saving' );
		clearTimeout( timer.current );
		timer.current = setTimeout( () => {
			post( '/menu', { order: next.map( ( s ) => s.slug ), hidden: next.filter( ( s ) => s.hidden ).map( ( s ) => s.slug ) } ).then(
				() => {
					first.current = next;
					setState( 'saved' );
				},
				( e ) => {
					setItems( first.current );
					paintSidebar( first.current );
					setState( '' );
					toast( errorText( e ), 'error' );
				}
			);
		}, 400 );
	};
	const overview = items.find( ( s ) => s.slug === 'wpog' );
	const rest = items.filter( ( s ) => s.slug !== 'wpog' );
	const usual = [ 'wpog', 'wpog-design', 'wpog-services', 'wpog-consents', 'wpog-documents', 'wpog-requests', 'wpog-records', 'wpog-settings' ];
	const changed = items.some( ( s, i ) => s.hidden || s.slug !== usual[ i ] );
	return (
		<div className="og-menu">
			<div className="og-menu__intro">
				<h2>{ __( 'Arrange the OpenGDPR menu', 'opengdpr' ) }</h2>
				<p>{ __( 'Drag the entries into the order you like and hide the ones you never use. Look at the WordPress menu on the left: it changes as you go.', 'opengdpr' ) }</p>
				<p>{ __( 'This is only for you. Other administrators keep their own order.', 'opengdpr' ) }</p>
				<div className="og-row">
					{ changed && <Button small icon="undo" onClick={ () => change( usual.map( ( slug ) => ( { ...items.find( ( s ) => s.slug === slug ), hidden: false } ) ) ) }>{ __( 'Back to the usual order', 'opengdpr' ) }</Button> }
					<span className="og-muted" role="status">{ { saving: __( 'Saving…', 'opengdpr' ), saved: __( 'Saved', 'opengdpr' ) }[ state ] }</span>
				</div>
			</div>
			<div className="og-menu__list">
				<div className="og-menu__fixed">{ overview.title }<span>{ __( 'always first', 'opengdpr' ) }</span></div>
				<Sortable
					label={ __( 'Menu entries', 'opengdpr' ) }
					items={ rest }
					getKey={ ( s ) => s.slug }
					onChange={ ( next ) => change( [ overview, ...next ] ) }
					render={ ( s ) => (
						<div className={ 'og-menu__row' + ( s.hidden ? ' is-hidden' : '' ) }>
							<span>{ s.title }</span>
							{ s.slug === 'wpog-settings' ? (
								<small>{ __( 'always visible', 'opengdpr' ) }</small>
							) : (
								<Button
									small
									kind="ghost"
									icon={ s.hidden ? 'eyeoff' : 'eye' }
									aria-pressed={ ! s.hidden }
									aria-label={ sprintf( s.hidden ? __( 'Show %s in the menu', 'opengdpr' ) : __( 'Hide %s from the menu', 'opengdpr' ), s.title ) }
									onClick={ () => change( items.map( ( x ) => ( x.slug === s.slug ? { ...x, hidden: ! x.hidden } : x ) ) ) }
								/>
							) }
						</div>
					) }
				/>
			</div>
		</div>
	);
}

/* Spam */

const PROVIDERS = {
	turnstile: {
		name: 'Cloudflare Turnstile',
		keys: 'https://dash.cloudflare.com/?to=/:account/turnstile',
		what: __( 'Usually no puzzle, at most a box to tick. Cloudflare receives technical data of the browser and also uses it to improve this service.', 'opengdpr' ),
	},
	recaptcha: {
		name: 'Google reCAPTCHA',
		keys: 'https://console.cloud.google.com/security/recaptcha',
		what: __( 'Google receives data about the browser and the use of the page, and works on your behalf under the terms of Google Cloud.', 'opengdpr' ),
	},
};

const loadCaptcha = ( src ) => window.WPOG_CAPTCHA ? Promise.resolve() : new Promise( ( done, fail ) => {
	const s = document.createElement( 'script' );
	s.src = src;
	s.onload = done;
	s.onerror = fail;
	document.head.append( s );
} );

function TryKeys( { c, info, onTried } ) {
	const box = useRef();
	const [ state, setState ] = useState( { busy: false } );
	const ready = c.site_key && ( c.secret || info.secret_set );
	const run = async () => {
		const answer = ( ok, message ) => setState( { busy: false, ok, message } );
		const noBox = __( 'The check does not appear. The site key is wrong, or is not meant for the address of this site.', 'opengdpr' );
		setState( { busy: true } );
		box.current.replaceChildren();
		const token = async ( text ) => {
			if ( ! text ) {
				return;
			}
			try {
				const r = await post( '/captcha/test', { provider: c.provider, mode: c.mode, site_key: c.site_key, secret: c.secret, token: text } );
				answer( r.ok, r.message );
				onTried();
			} catch ( e ) {
				answer( false, errorText( e ) );
			}
		};
		try {
			await loadCaptcha( info.script );
			const widget = await window.WPOG_CAPTCHA.draw( box.current, { provider: c.provider, mode: c.mode, key: c.site_key, action: 'wpog_test', lang: info.lang, theme: 'light' }, { token, fail: () => answer( false, noBox ), wait: () => {} } );
			if ( widget.fetch ) {
				await token( await widget.fetch() );
			}
		} catch ( e ) {
			answer( false, noBox );
		}
	};
	return (
		<div className="og-stack">
			<div><Button icon="check" busy={ state.busy } disabled={ ! ready } onClick={ run }>{ __( 'Try the keys', 'opengdpr' ) }</Button></div>
			<div ref={ box } />
			<div role="status">
				{ state.busy && c.provider === 'recaptcha' && c.mode === 'checkbox' && <p>{ __( 'Tick the box that appears here. If it shows an error, the site key is wrong or is for the other type.', 'opengdpr' ) }</p> }
				{ state.message && <Notice tone={ state.ok ? 'ok' : 'fail' }>{ state.message }</Notice> }
			</div>
		</div>
	);
}

function SpamTab( { c, set, info, dirty } ) {
	const p = PROVIDERS[ c.provider ];
	const i = info.data;
	const toggle = ( key, on ) => set( 'places', Object.keys( i.places ).filter( ( k ) => ( k === key ? on : c.places.includes( k ) ) ).concat( c.places.filter( ( k ) => ! i.places[ k ] ) ) );
	return (
		<div className="og-topics">
			<Topic title={ __( 'Built-in protection', 'opengdpr' ) } intro={ __( 'It is always on and most sites need nothing more.', 'opengdpr' ) }>
				<p>{ __( 'A hidden field stops simple robots, and limits stop anyone who sends too much. Nothing leaves your site, nobody has to solve anything, and no consent is needed.', 'opengdpr' ) }</p>
			</Topic>
			<Topic title={ __( 'Check by another company', 'opengdpr' ) } intro={ __( 'Only if spam still gets through. People then have to pass the check to send the form.', 'opengdpr' ) }>
				<Choice
					label={ __( 'Service', 'opengdpr' ) }
					value={ c.provider }
					onChange={ ( v ) => set( 'provider', v ) }
					options={ [ { value: 'none', label: __( 'None', 'opengdpr' ) }, ...Object.entries( PROVIDERS ).map( ( [ value, o ] ) => ( { value, label: o.name } ) ) ] }
					help={ p && p.what }
				/>
				{ p && <Notice>{ __( 'It asks for consent next to the form, loads only when someone starts to fill it in, and appears by itself in your cookie list and policies.', 'opengdpr' ) }</Notice> }
				{ i.others.length > 0 && <Notice tone="warn">{ sprintf( __( 'Another plugin already adds a check to your forms: %s. Two checks on the same form annoy people, so use only one.', 'opengdpr' ), i.others.join( ', ' ) ) }</Notice> }
			</Topic>
			{ p && (
				<Topic title={ __( 'Keys', 'opengdpr' ) } intro={ __( 'The check starts working only after you try the keys, so a mistake never closes your forms.', 'opengdpr' ) }>
					{ c.provider === 'recaptcha' && (
						<Choice
							label={ __( 'Type', 'opengdpr' ) }
							value={ c.mode }
							onChange={ ( v ) => set( 'mode', v ) }
							options={ [ { value: 'checkbox', label: __( 'Box to tick (v2)', 'opengdpr' ) }, { value: 'score', label: __( 'Invisible, with a score (v3)', 'opengdpr' ) } ] }
							help={ __( 'It must be the type you chose when you created the keys.', 'opengdpr' ) }
						/>
					) }
					<div className="og-grid">
						<Text label={ __( 'Site key', 'opengdpr' ) } value={ c.site_key } onChange={ ( v ) => set( 'site_key', v.trim() ) } autoComplete="off" spellCheck={ false } />
						<Text label={ __( 'Secret key', 'opengdpr' ) } type="password" value={ c.secret } onChange={ ( v ) => set( 'secret', v.trim() ) } autoComplete="new-password" placeholder={ i.secret_set ? '••••••••' : '' } help={ i.secret_set ? __( 'Saved. Write here only to replace it.', 'opengdpr' ) : __( 'It stays on your server and is never shown or exported.', 'opengdpr' ) } />
					</div>
					<p><a href={ p.keys } target="_blank" rel="noopener">{ __( 'Get the keys', 'opengdpr' ) }</a></p>
					<TryKeys key={ [ c.provider, c.mode, c.site_key, c.secret ].join() } c={ c } info={ i } onTried={ info.reload } />
					{ ! dirty && ( i.active ? <Notice tone="ok">{ __( 'The check is active.', 'opengdpr' ) }</Notice> : <Notice tone="warn">{ __( 'The check is not active yet: try the keys.', 'opengdpr' ) }</Notice> ) }
					{ dirty && <p className="og-muted">{ __( 'Changes count after you save.', 'opengdpr' ) }</p> }
				</Topic>
			) }
			{ p && (
				<Topic title={ __( 'Where', 'opengdpr' ) } intro={ __( 'Customers with a link from an order e-mail, and accounts with a confirmed address, never see it.', 'opengdpr' ) }>
					<div className="og-stack">{ Object.entries( i.places ).map( ( [ key, label ] ) => <Check key={ key } label={ label } checked={ c.places.includes( key ) } onChange={ ( v ) => toggle( key, v ) } /> ) }</div>
					{ c.provider === 'recaptcha' && c.mode === 'score' && (
						<Select
							label={ __( 'How strict', 'opengdpr' ) }
							value={ c.threshold }
							onChange={ ( v ) => set( 'threshold', Number( v ) ) }
							options={ [ [ 30, __( 'Lenient (0.3)', 'opengdpr' ) ], [ 50, __( 'Normal (0.5)', 'opengdpr' ) ], [ 70, __( 'Strict (0.7)', 'opengdpr' ) ] ].concat( [ 30, 50, 70 ].includes( c.threshold ) ? [] : [ [ c.threshold, String( c.threshold / 100 ) ] ] ).map( ( [ value, label ] ) => ( { value, label } ) ) }
							help={ __( 'Google gives everyone a score. The stricter you are, the more real people are turned away.', 'opengdpr' ) }
						/>
					) }
				</Topic>
			) }
		</div>
	);
}

/* Data */

const KEEP = [
	[ 180, __( '6 months', 'opengdpr' ) ],
	[ 365, __( '1 year', 'opengdpr' ) ],
	[ 730, __( '2 years', 'opengdpr' ) ],
	[ 1095, __( '3 years', 'opengdpr' ) ],
	[ 1825, __( '5 years', 'opengdpr' ) ],
	[ 3650, __( '10 years', 'opengdpr' ) ],
	[ 0, __( 'Forever', 'opengdpr' ) ],
];

const Keep = ( { label, help, value, onChange } ) => (
	<Select
		label={ label }
		help={ help }
		value={ value }
		onChange={ ( v ) => onChange( Number( v ) ) }
		options={ [ ...KEEP, ...( KEEP.some( ( k ) => k[ 0 ] === value ) ? [] : [ [ value, sprintf( _n( '%d day', '%d days', value, 'opengdpr' ), value ) ] ] ) ].map( ( [ v, l ] ) => ( { value: v, label: l } ) ) }
	/>
);

function Import( { file, onClose } ) {
	const [ busy, setBusy ] = useState( false );
	const o = file.data.options;
	const size = ( v ) => ( v ? Object.keys( v ).length : 0 );
	const parts = [
		size( o.wpog_general ) && __( 'how the banner behaves', 'opengdpr' ),
		size( o.wpog_design ) && __( 'colours and layout', 'opengdpr' ),
		size( o.wpog_profile ) && __( 'business details', 'opengdpr' ),
		size( o.wpog_texts ) && __( 'your own texts', 'opengdpr' ),
		size( o.wpog_consents ) && sprintf( _n( '%d consent box', '%d consent boxes', size( o.wpog_consents ), 'opengdpr' ), size( o.wpog_consents ) ),
		( size( o.wpog_services ) || size( o.wpog_custom_services ) ) && __( 'services in use', 'opengdpr' ),
		admin.code && size( o.wpog_scripts ) && __( 'your own scripts', 'opengdpr' ),
		size( o.wpog_cross_domains ) && __( 'other sites', 'opengdpr' ),
	].filter( Boolean );
	const run = async () => {
		setBusy( true );
		try {
			await post( '/import', file.data );
			window.location.reload();
		} catch ( e ) {
			toast( errorText( e ), 'error' );
			setBusy( false );
			onClose();
		}
	};
	return (
		<Modal
			size="small"
			title={ __( 'Replace the current settings?', 'opengdpr' ) }
			onClose={ onClose }
			footer={ <Fragment><Button onClick={ onClose }>{ __( 'Cancel', 'opengdpr' ) }</Button><Button kind="primary" busy={ busy } onClick={ run }>{ __( 'Import settings', 'opengdpr' ) }</Button></Fragment> }
		>
			<div className="og-stack">
				<p>{ file.data.exported_at ? sprintf( __( 'This file was saved on %s. It replaces:', 'opengdpr' ), formatDate( file.data.exported_at, true ) ) : __( 'This file replaces:', 'opengdpr' ) }</p>
				<ul className="og-plainlist">{ parts.map( ( p ) => <li key={ p }>{ p }</li> ) }</ul>
				<p>{ __( 'Proofs of consent and requests are not touched. Export your current settings first if you may want them back.', 'opengdpr' ) }</p>
			</div>
		</Modal>
	);
}

function DataTab( { g, set } ) {
	const [ file, setFile ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ over, setOver ] = useState( false );
	const picker = useRef();
	const save = async () => {
		setBusy( true );
		try {
			const data = await get( '/export' );
			const a = document.createElement( 'a' );
			a.href = URL.createObjectURL( new Blob( [ JSON.stringify( data, null, 2 ) ], { type: 'application/json' } ) );
			a.download = `opengdpr-${ window.location.hostname }-${ new Date().toISOString().slice( 0, 10 ) }.json`;
			a.click();
			setTimeout( () => URL.revokeObjectURL( a.href ), 1000 );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		setBusy( false );
	};
	const read = async ( f ) => {
		if ( ! f ) {
			return;
		}
		try {
			const data = JSON.parse( await f.text() );
			if ( data.plugin !== 'opengdpr' || ! data.options ) {
				throw new Error();
			}
			setFile( { data } );
		} catch ( e ) {
			toast( __( 'This is not a settings file of OpenGDPR 2. Choose the .json file you exported.', 'opengdpr' ), 'error' );
		}
		picker.current.value = '';
	};
	return (
		<div className="og-topics">
			<Topic title={ __( 'How long to keep proofs', 'opengdpr' ) } intro={ __( 'Older proofs are deleted automatically every day. Keep them as long as someone could dispute them, not longer.', 'opengdpr' ) }>
				<Switch label={ __( 'Keep a proof of cookie choices', 'opengdpr' ) } help={ __( 'You must be able to show that a visitor agreed. Names are not stored and the network address is shortened.', 'opengdpr' ) } checked={ g.log_enabled } onChange={ ( v ) => set( 'log_enabled', v ) } />
				<div className="og-grid">
					{ !! g.log_enabled && <Keep label={ __( 'Cookie choices', 'opengdpr' ) } value={ g.log_retention_days } onChange={ ( v ) => set( 'log_retention_days', v ) } /> }
					<Keep label={ __( 'Forms, checkout and registration', 'opengdpr' ) } value={ g.records_retention_days } onChange={ ( v ) => set( 'records_retention_days', v ) } />
				</div>
				<Switch label={ __( 'Count how often the banner is shown', 'opengdpr' ) } help={ __( 'Only a number per day, so that you see how many people answer. Nothing about the visitor is stored.', 'opengdpr' ) } checked={ g.count_notices } onChange={ ( v ) => set( 'count_notices', v ) } />
			</Topic>
			<Topic title={ __( 'Move settings to another site', 'opengdpr' ) } intro={ __( 'The file contains design, texts, services and consent boxes. It contains no visitor data.', 'opengdpr' ) }>
				<div><Button icon="download" busy={ busy } onClick={ save }>{ __( 'Export settings', 'opengdpr' ) }</Button></div>
				<label
					className={ 'og-drop' + ( over ? ' is-over' : '' ) }
					onDragOver={ ( e ) => {
						e.preventDefault();
						setOver( true );
					} }
					onDragLeave={ () => setOver( false ) }
					onDrop={ ( e ) => {
						e.preventDefault();
						setOver( false );
						read( e.dataTransfer.files[ 0 ] );
					} }
				>
					<input ref={ picker } type="file" accept=".json,application/json" onChange={ ( e ) => read( e.target.files[ 0 ] ) } />
					<Icon name="upload" size={ 24 } />
					<span><strong>{ __( 'Import a settings file', 'opengdpr' ) }</strong>{ __( 'Click to choose it, or drop it here. You see what changes before anything is replaced.', 'opengdpr' ) }</span>
				</label>
				{ file && <Import file={ file } onClose={ () => setFile( null ) } /> }
			</Topic>
			<Topic title={ __( 'Guided setup', 'opengdpr' ) } intro={ __( 'Go through the questions again. Your answers are already filled in and nothing is lost if you stop halfway.', 'opengdpr' ) }>
				<div><Button href={ pageLink( 'wpog-setup' ) } icon="refresh">{ __( 'Run the guided setup again', 'opengdpr' ) }</Button></div>
			</Topic>
			<Topic title={ __( 'If you remove the plugin', 'opengdpr' ) } intro={ __( 'Turning the plugin off never deletes anything. This is about deleting it.', 'opengdpr' ) }>
				<Switch label={ __( 'Delete all data together with the plugin', 'opengdpr' ) } checked={ g.delete_on_uninstall } onChange={ ( v ) => set( 'delete_on_uninstall', v ) } />
				{ !! g.delete_on_uninstall && <Notice tone="warn">{ __( 'Settings, proofs of consent and requests will be gone for good. Download the proofs first: you may have to show them later.', 'opengdpr' ) }</Notice> }
			</Topic>
		</div>
	);
}

/* Advanced */

function ServerCookies( { on } ) {
	const { data } = useLoad( '/server-cookies' );
	if ( ! data || ! data.length ) {
		return on ? <p className="og-muted">{ __( 'Nothing held back so far.', 'opengdpr' ) }</p> : null;
	}
	return (
		<div>
			<strong>{ __( 'Held back lately', 'opengdpr' ) }</strong>
			<ul className="og-plainlist">
				{ data.map( ( c ) => <li key={ c.name }><code>{ c.name }</code> { sprintf( /* translators: 1: service, 2: page, 3: day */ __( '%1$s, on %2$s, %3$s', 'opengdpr' ), c.service, c.path, formatDate( c.day ) ) }</li> ) }
			</ul>
		</div>
	);
}

function Report() {
	const [ busy, setBusy ] = useState( false );
	const [ text, setText ] = useState( '' );
	const copy = async () => {
		setBusy( true );
		try {
			const r = await get( '/report' );
			setText( r.text );
			await window.navigator.clipboard.writeText( r.text );
			toast( __( 'Report copied', 'opengdpr' ) );
		} catch ( e ) {
			// Browsers allow copying only on https: the text is below in any case.
			if ( e.code ) {
				toast( errorText( e ), 'error' );
			}
		}
		setBusy( false );
	};
	return (
		<Fragment>
			<div><Button icon="copy" busy={ busy } onClick={ copy }>{ __( 'Copy a report for support', 'opengdpr' ) }</Button></div>
			{ text && <textarea className="og-input og-report" readOnly rows={ 10 } value={ text } aria-label={ __( 'Report for support', 'opengdpr' ) } onFocus={ ( e ) => e.target.select() } /> }
		</Fragment>
	);
}

function AdvancedTab( { g, set, saved } ) {
	return (
		<div className="og-topics">
			<Topic title={ __( 'Code of your own', 'opengdpr' ) } intro={ __( 'Adds the tab “Your scripts” to “Cookies & services”, where you paste code that goes into every page.', 'opengdpr' ) }>
				<Switch label={ __( 'Enable advanced settings', 'opengdpr' ) } help={ __( 'Only for people who know code: wrong code can break the site or load services without consent.', 'opengdpr' ) } checked={ g.advanced } disabled={ ! admin.code } onChange={ ( v ) => set( 'advanced', v ) } />
				{ ! admin.code && <Notice tone="warn">{ __( 'Your account is not allowed to add code to this site.', 'opengdpr' ) }</Notice> }
				{ admin.scripts && !! saved.advanced && ! g.advanced && <Notice tone="warn">{ __( 'When you save, your scripts stop running. They are kept and come back if you turn this on again.', 'opengdpr' ) }</Notice> }
				{ admin.scripts && ! saved.advanced && !! g.advanced && <Notice tone="warn">{ __( 'When you save, the scripts you added before come back.', 'opengdpr' ) }</Notice> }
				{ !! saved.advanced && !! g.advanced && <div><Button icon="code" href={ pageLink( 'wpog-services', 'scripts' ) }>{ __( 'Open your scripts', 'opengdpr' ) }</Button></div> }
			</Topic>
			<Topic title={ __( 'Cookies from your server', 'opengdpr' ) } intro={ __( 'A few plugins set cookies on the server, where blocking the page does not reach. Turn this on if the trial of a first visit finds one.', 'opengdpr' ) }>
				<Switch label={ __( 'Hold back cookies sent by your server', 'opengdpr' ) } help={ __( 'Only cookies of services in your list that need permission. Logins, carts and payments always pass.', 'opengdpr' ) } checked={ g.server_cookies } onChange={ ( v ) => set( 'server_cookies', v ) } />
				<ServerCookies on={ !! saved.server_cookies } />
			</Topic>
			<Topic title={ __( 'If you ask for help', 'opengdpr' ) } intro={ __( 'Versions, settings and results of the checks, to paste in a message. No visitor data, no address, no key.', 'opengdpr' ) }>
				<Report />
			</Topic>
		</div>
	);
}

/* Page */

function Editor( { values, pages } ) {
	const [ tab, setTab ] = useTab( 'general' );
	const info = useLoad( '/captcha' );
	const d = useDraft( { general: values.general, profile: values.profile, captcha: { ...values.captcha, secret: '' } }, async ( draft, base ) => {
		const out = { ...draft };
		for ( const group of Object.keys( draft ) ) {
			// Only what changed here, so pages open elsewhere are not overwritten.
			const diff = Object.fromEntries( Object.entries( draft[ group ] ).filter( ( [ k, v ] ) => JSON.stringify( v ) !== JSON.stringify( base[ group ][ k ] ) ) );
			if ( Object.keys( diff ).length && group === 'captcha' ) {
				const saved = await post( '/captcha', diff );
				info.setData( saved );
				out[ group ] = { ...saved.values, secret: '' };
			} else if ( Object.keys( diff ).length ) {
				out[ group ] = await post( '/settings/' + group, diff );
			}
		}
		return out;
	} );
	const setMany = ( group ) => ( patch ) => d.setDraft( ( s ) => ( { ...s, [ group ]: { ...s[ group ], ...patch } } ) );
	const set = ( group ) => ( key, value ) => setMany( group )( { [ key ]: value } );
	const saved = useRef( values.general );
	useEffect( () => {
		if ( ! d.dirty ) {
			saved.current = d.draft.general;
		}
	}, [ d.dirty, d.draft ] );
	const g = d.draft.general;
	return (
		<Fragment>
			<Tabs
				label={ __( 'Settings', 'opengdpr' ) }
				value={ tab }
				onChange={ setTab }
				tabs={ [
					{ id: 'general', label: __( 'Behaviour', 'opengdpr' ), icon: 'sliders' },
					{ id: 'business', label: __( 'Business details', 'opengdpr' ), icon: 'user' },
					{ id: 'pages', label: __( 'Pages', 'opengdpr' ), icon: 'doc' },
					{ id: 'spam', label: __( 'Spam', 'opengdpr' ), icon: 'shield' },
					{ id: 'menu', label: __( 'Your menu', 'opengdpr' ), icon: 'list' },
					{ id: 'data', label: __( 'Data', 'opengdpr' ), icon: 'download' },
					{ id: 'advanced', label: __( 'Advanced', 'opengdpr' ), icon: 'code' },
				] }
			/>
			{ tab === 'business' ? <Business p={ d.draft.profile } set={ set( 'profile' ) } />
				: tab === 'pages' ? <PagesTab g={ g } setMany={ setMany( 'general' ) } pages={ pages } />
					: tab === 'spam' ? <Loaded state={ info } lines={ 6 }>{ () => <SpamTab c={ d.draft.captcha } set={ set( 'captcha' ) } info={ info } dirty={ d.dirty } /> }</Loaded>
					: tab === 'menu' ? <MenuTab />
						: tab === 'data' ? <DataTab g={ g } set={ set( 'general' ) } />
						: tab === 'advanced' ? <AdvancedTab g={ g } set={ set( 'general' ) } saved={ d.dirty ? saved.current : g } />
							: <Behaviour g={ g } set={ set( 'general' ) } saved={ saved.current } pages={ pages } /> }
			<SaveBar dirty={ d.dirty } saving={ d.saving } onSave={ d.save } onDiscard={ d.discard } />
		</Fragment>
	);
}

export function Settings() {
	const settings = useLoad( '/settings' );
	const pages = useLoad( '/pages' );
	return (
		<Page title={ __( 'Settings', 'opengdpr' ) }>
			<Loaded state={ settings } lines={ 6 }>
				{ ( s ) => <Loaded state={ pages } lines={ 6 }>{ ( p ) => <Editor values={ s.values } pages={ p } /> }</Loaded> }
			</Loaded>
		</Page>
	);
}
