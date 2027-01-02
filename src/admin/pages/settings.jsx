import { h, Fragment, useState, useEffect, useRef, __, _n, sprintf } from '../wp';
import { Page, Tabs, useTab, Button, SaveBar, Text, Select, Switch, Check, Choice, Notice, Badge, Icon, Loaded, Sortable, Modal, toast, formatDate } from '../ui';
import { get, post } from '../api';
import { useLoad, useDraft, errorText } from '../hooks';

const admin = window.liberondaPrivacyAdmin;
const pageLink = ( slug, tab ) => `${ admin.adminUrl }?page=${ slug }${ tab ? '#' + tab : '' }`;

// One subject: what it is about on the left, its controls on the right.
const Topic = ( { title, intro, children } ) => (
	<section className="lbp-ui-topic">
		<header>
			<h2>{ title }</h2>
			{ intro && <p>{ intro }</p> }
		</header>
		<div className="lbp-ui-stack">{ children }</div>
	</section>
);

/* Behaviour */

const DURATIONS = [
	[ 184, __( '6 months', 'liberonda-privacy' ) ],
	[ 275, __( '9 months', 'liberonda-privacy' ) ],
	[ 365, __( '12 months', 'liberonda-privacy' ) ],
	[ 395, __( '13 months', 'liberonda-privacy' ) ],
];

export const durationText = ( days ) => {
	const known = DURATIONS.find( ( d ) => d[ 0 ] === days );
	return known ? known[ 1 ] : sprintf( _n( '%d day', '%d days', days, 'liberonda-privacy' ), days );
};

// The whole tab in three sentences that follow the switches.
function Story( { g } ) {
	if ( ! g.enabled ) {
		return (
			<div className="lbp-ui-story lbp-ui-story--off">
				<p>{ __( 'The banner is off. Visitors are not asked anything and nothing is held back.', 'liberonda-privacy' ) }</p>
			</div>
		);
	}
	const steps = [
		[
			__( 'Someone arrives', 'liberonda-privacy' ),
			g.blocking
				? __( 'They see the banner. Statistics, ads and videos wait for an answer.', 'liberonda-privacy' )
				: __( 'They see the banner, but statistics, ads and videos start anyway.', 'liberonda-privacy' ),
		],
		[
			__( 'They choose', 'liberonda-privacy' ),
			g.reload_on_change
				? __( 'The page reloads and only what they allowed starts.', 'liberonda-privacy' )
				: __( 'Only what they allowed starts, without reloading the page.', 'liberonda-privacy' ),
		],
		[
			sprintf( __( 'After %s', 'liberonda-privacy' ), durationText( g.consent_duration ) ),
			__( 'The banner appears again and asks once more.', 'liberonda-privacy' ),
		],
	];
	return (
		<ol className="lbp-ui-story" aria-label={ __( 'What visitors experience now', 'liberonda-privacy' ) }>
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
		<div className="lbp-ui-field">
			<label htmlFor="lbp-ui-excluded">{ __( 'Pages without the banner', 'liberonda-privacy' ) }</label>
			{ value.length > 0 && (
				<ul className="lbp-ui-chips">
					{ value.map( ( v ) => (
						<li key={ v }>
							<span title={ v }>{ title( v ) }</span>
							<button type="button" onClick={ () => onChange( value.filter( ( x ) => x !== v ) ) } aria-label={ sprintf( __( 'Show the banner on %s again', 'liberonda-privacy' ), title( v ) ) }><Icon name="close" size={ 14 } /></button>
						</li>
					) ) }
				</ul>
			) }
			<div className="lbp-ui-addrow">
				<input
					id="lbp-ui-excluded"
					className="lbp-ui-input"
					list="lbp-ui-pages"
					value={ typed }
					placeholder={ __( 'Page name or address, like /landing/', 'liberonda-privacy' ) }
					onChange={ ( e ) => setTyped( e.target.value ) }
					onKeyDown={ ( e ) => {
						if ( e.key === 'Enter' ) {
							e.preventDefault();
							add();
						}
					} }
				/>
				<datalist id="lbp-ui-pages">{ pages.map( ( p ) => <option key={ p.id } value={ p.title }>{ path( p.url ) }</option> ) }</datalist>
				<Button disabled={ ! typed.trim() } onClick={ add }>{ __( 'Add', 'liberonda-privacy' ) }</Button>
			</div>
			<p className="lbp-ui-field__help">{ __( 'Services stay blocked on these pages: only the banner is hidden. End an address with * to cover everything under it.', 'liberonda-privacy' ) }</p>
		</div>
	);
}

function Roles( { value, onChange } ) {
	return (
		<fieldset className="lbp-ui-checks">
			<legend>{ __( 'Logged-in people who do not see the banner', 'liberonda-privacy' ) }</legend>
			<div>
				{ Object.entries( admin.roles ).map( ( [ role, name ] ) => (
					<Check key={ role } label={ name } checked={ value.includes( role ) } onChange={ ( on ) => onChange( on ? [ ...value, role ] : value.filter( ( r ) => r !== role ) ) } />
				) ) }
			</div>
			<p className="lbp-ui-field__help">{ __( 'Useful for people who work on the site. They count as people who refused: services stay blocked for them.', 'liberonda-privacy' ) }</p>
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
			<div className="lbp-ui-topics">
				<Topic title={ __( 'Cookie banner', 'liberonda-privacy' ) } intro={ __( 'Turn it off only if your site uses no statistics, ads, maps or videos from other companies.', 'liberonda-privacy' ) }>
					<Switch label={ __( 'Ask visitors for their choice', 'liberonda-privacy' ) } checked={ g.enabled } onChange={ ( v ) => set( 'enabled', v ) } />
				</Topic>

				<Topic title={ __( 'Before they choose', 'liberonda-privacy' ) } intro={ __( 'The law wants nothing optional to start until the visitor says yes.', 'liberonda-privacy' ) }>
					<Switch label={ __( 'Hold back optional services', 'liberonda-privacy' ) } help={ __( 'Statistics, ads, maps and videos start only after permission.', 'liberonda-privacy' ) } checked={ g.blocking } onChange={ ( v ) => set( 'blocking', v ) } />
					{ ! g.blocking && <Notice tone="warn">{ __( 'Without this the banner is only decoration: services start before anyone agrees. Leave it off only while you look for a problem.', 'liberonda-privacy' ) }</Notice> }
					<Switch label={ __( 'Show a note where a video or map is waiting', 'liberonda-privacy' ) } help={ __( 'Visitors see why it is missing and can allow it with one click. Otherwise the space stays empty.', 'liberonda-privacy' ) } checked={ g.placeholders } disabled={ ! g.blocking } onChange={ ( v ) => set( 'placeholders', v ) } />
				</Topic>

				<Topic title={ __( 'After they choose', 'liberonda-privacy' ) } intro={ __( 'People can always change their mind with the button at the edge of the page.', 'liberonda-privacy' ) }>
					<Choice
						label={ __( 'Remember the choice for', 'liberonda-privacy' ) }
						value={ g.consent_duration }
						onChange={ ( v ) => set( 'consent_duration', v ) }
						options={ [ ...DURATIONS, ...( known ? [] : [ [ g.consent_duration, durationText( g.consent_duration ) ] ] ) ].map( ( [ value, label ] ) => ( { value, label } ) ) }
						help={ __( 'After a refusal you may not ask again for at least 6 months.', 'liberonda-privacy' ) }
					/>
					{ g.consent_duration < 184 && <Notice tone="warn">{ __( 'Less than 6 months is not allowed after a refusal, so the banner already waits 6 months. Choose one of the durations above.', 'liberonda-privacy' ) }</Notice> }
					<Switch label={ __( 'Reload the page after a choice', 'liberonda-privacy' ) } help={ __( 'Turn this on only if a service does not start by itself after permission.', 'liberonda-privacy' ) } checked={ g.reload_on_change } onChange={ ( v ) => set( 'reload_on_change', v ) } />
					<div className="lbp-ui-again">
						<div>
							<strong>{ __( 'Ask everyone again', 'liberonda-privacy' ) }</strong>
							<p>{ asking ? __( 'As soon as you save, every visitor sees the banner again.', 'liberonda-privacy' ) : __( 'Useful when you add a new company or use data for something new. Not needed for small text changes.', 'liberonda-privacy' ) }</p>
						</div>
						<Button small icon={ asking ? 'undo' : 'refresh' } onClick={ () => set( 'policy_version', asking ? saved.policy_version : next() ) }>
							{ asking ? __( 'Do not ask again', 'liberonda-privacy' ) : __( 'Ask again', 'liberonda-privacy' ) }
						</Button>
					</div>
				</Topic>

				<Topic title={ __( 'Exceptions', 'liberonda-privacy' ) } intro={ __( 'Who does not need the banner, and where it would be in the way.', 'liberonda-privacy' ) }>
					<Switch label={ __( 'Do not show it to search engines', 'liberonda-privacy' ) } help={ __( 'Search engines read your page without the banner in front of it.', 'liberonda-privacy' ) } checked={ g.hide_for_bots } onChange={ ( v ) => set( 'hide_for_bots', v ) } />
					<Switch label={ __( 'Show it even when a content blocker hides it', 'liberonda-privacy' ) } help={ __( 'Without the banner these visitors cannot answer, and services that need consent stay off for them. If the normal banner cannot appear, a small one does. Some people hide banners on purpose: that is why this is off at first.', 'liberonda-privacy' ) } checked={ g.persistent_notice } onChange={ ( v ) => set( 'persistent_notice', v ) } />
					<Switch label={ __( 'Listen to the privacy signal of the browser', 'liberonda-privacy' ) } help={ __( 'Some browsers tell sites "do not sell or share my data". Marketing then stays off unless the visitor turns it on.', 'liberonda-privacy' ) } checked={ g.respect_gpc } onChange={ ( v ) => set( 'respect_gpc', v ) } />
					<Roles value={ g.hidden_roles } onChange={ ( v ) => set( 'hidden_roles', v ) } />
					<Excluded value={ g.excluded_pages } onChange={ ( v ) => set( 'excluded_pages', v ) } pages={ pages } />
				</Topic>

				<Topic title={ __( 'Google and other plugins', 'liberonda-privacy' ) } intro={ __( 'Pass the visitor’s choice on to the tools that ask for it.', 'liberonda-privacy' ) }>
					<Switch label={ __( 'Tell Google what the visitor chose', 'liberonda-privacy' ) } help={ __( 'Needed for Google Ads and Analytics in Europe (Google calls it Consent Mode). Harmless if you do not use them.', 'liberonda-privacy' ) } checked={ g.consent_mode } onChange={ ( v ) => set( 'consent_mode', v ) } />
					{ !! g.consent_mode && (
						<div className="lbp-ui-nested">
							<Switch label={ __( 'Let Google load before the choice', 'liberonda-privacy' ) } help={ __( 'Google then receives anonymous visits even from people who refuse, and uses them to estimate your numbers.', 'liberonda-privacy' ) } checked={ g.consent_mode_advanced } onChange={ ( v ) => set( 'consent_mode_advanced', v ) } />
							{ !! g.consent_mode_advanced && <Notice tone="warn">{ __( 'Google is contacted before anyone agrees. In Europe this is hard to defend, so ask your privacy adviser first.', 'liberonda-privacy' ) }</Notice> }
						</div>
					) }
					<Switch label={ __( 'Share the choice with other WordPress plugins', 'liberonda-privacy' ) } help={ __( 'Works with every plugin that supports the WP Consent API.', 'liberonda-privacy' ) } checked={ g.wp_consent_api } onChange={ ( v ) => set( 'wp_consent_api', v ) } />
					<Switch label={ __( 'Notice new services while you browse your site', 'liberonda-privacy' ) } help={ __( 'When you visit your own pages as administrator, anything new is added to the scan results. Visitors are not affected.', 'liberonda-privacy' ) } checked={ g.detections } onChange={ ( v ) => set( 'detections', v ) } />
					<Switch label={ __( 'Look at your pages every week', 'liberonda-privacy' ) } help={ __( 'After your first scan, the server reads up to 30 pages a week. You get an e-mail only if there is something new.', 'liberonda-privacy' ) } checked={ g.scan_weekly } onChange={ ( v ) => set( 'scan_weekly', v ) } />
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
	const email = ( v ) => ( v && ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( v ) ? __( 'This address is not complete. Example: info@yourshop.com', 'liberonda-privacy' ) : undefined );
	const countries = [ ...new Set( [ p.country, ...COUNTRIES ] ) ].filter( Boolean ).map( ( c ) => ( { value: c, label: countryName( c ) } ) ).sort( ( a, b ) => a.label.localeCompare( b.label ) );
	const field = ( key, label, extra ) => <Text key={ key } label={ label } value={ p[ key ] } onChange={ ( v ) => set( key, v ) } { ...extra } />;
	return (
		<div className="lbp-ui-topics">
			<Topic title={ __( 'Who runs the site', 'liberonda-privacy' ) } intro={ __( 'These details appear in your documents and in the replies you send. Write them as they are on your invoices.', 'liberonda-privacy' ) }>
				<div className="lbp-ui-grid">
					<Select
						label={ __( 'You are', 'liberonda-privacy' ) }
						value={ p.entity }
						onChange={ ( v ) => set( 'entity', v ) }
						options={ [
							{ value: 'company', label: __( 'A company', 'liberonda-privacy' ) },
							{ value: 'sole', label: __( 'A sole trader', 'liberonda-privacy' ) },
							{ value: 'professional', label: __( 'A freelancer', 'liberonda-privacy' ) },
							{ value: 'association', label: __( 'An association or charity', 'liberonda-privacy' ) },
							{ value: 'public', label: __( 'A public body', 'liberonda-privacy' ) },
							{ value: 'person', label: __( 'A private person', 'liberonda-privacy' ) },
						] }
					/>
					<Select label={ __( 'Country', 'liberonda-privacy' ) } value={ p.country } onChange={ ( v ) => set( 'country', v ) } options={ countries } />
				</div>
				<div className="lbp-ui-grid">
					{ field( 'company', person ? __( 'Name and surname, or business name', 'liberonda-privacy' ) : __( 'Full name of the organisation', 'liberonda-privacy' ), { autoComplete: 'organization' } ) }
					{ ! person && field( 'legal_rep', __( 'Legal representative', 'liberonda-privacy' ), { optional: true } ) }
				</div>
			</Topic>
			<Topic title={ __( 'Where to find you', 'liberonda-privacy' ) } intro={ __( 'Visitors use these to exercise their rights, so choose an address someone reads.', 'liberonda-privacy' ) }>
				{ field( 'address', __( 'Street and number', 'liberonda-privacy' ), { autoComplete: 'street-address' } ) }
				<div className="lbp-ui-spot">
					{ field( 'postcode', __( 'Postcode', 'liberonda-privacy' ), { autoComplete: 'postal-code' } ) }
					{ field( 'city', __( 'City', 'liberonda-privacy' ), { autoComplete: 'address-level2' } ) }
					{ field( 'province', __( 'Province', 'liberonda-privacy' ), { optional: ! it } ) }
				</div>
				<div className="lbp-ui-grid">
					{ field( 'email', __( 'E-mail', 'liberonda-privacy' ), { type: 'email', autoComplete: 'email', error: email( p.email ) } ) }
					{ field( 'phone', __( 'Phone', 'liberonda-privacy' ), { type: 'tel', autoComplete: 'tel', optional: ! p.sells.length } ) }
					{ it && field( 'pec', __( 'PEC (certified e-mail)', 'liberonda-privacy' ), { type: 'email', optional: true, error: email( p.pec ) } ) }
				</div>
			</Topic>
			{ p.entity !== 'person' && (
				<Topic title={ __( 'Tax and register', 'liberonda-privacy' ) } intro={ __( 'Shops must show these numbers on the site.', 'liberonda-privacy' ) }>
					<div className="lbp-ui-grid">
						{ field( 'vat', __( 'VAT number', 'liberonda-privacy' ), { optional: p.entity === 'association' } ) }
						{ it && field( 'tax_code', __( 'Tax code (codice fiscale)', 'liberonda-privacy' ), { optional: true } ) }
						{ field( 'register', it ? __( 'Business register and REA number', 'liberonda-privacy' ) : __( 'Business register number', 'liberonda-privacy' ), { optional: true } ) }
						{ p.entity === 'company' && field( 'share_capital', __( 'Share capital', 'liberonda-privacy' ), { optional: true } ) }
					</div>
				</Topic>
			) }
			<Topic title={ __( 'People responsible for privacy', 'liberonda-privacy' ) } intro={ __( 'Most small businesses do not need a data protection officer. Public bodies always do.', 'liberonda-privacy' ) }>
				<Switch label={ __( 'We appointed a data protection officer (DPO)', 'liberonda-privacy' ) } checked={ p.has_dpo } onChange={ ( v ) => set( 'has_dpo', v ) } />
				{ !! p.has_dpo && (
					<div className="lbp-ui-grid">
						{ field( 'dpo_name', __( 'Name of the officer', 'liberonda-privacy' ), { optional: true } ) }
						{ field( 'dpo_email', __( 'E-mail of the officer', 'liberonda-privacy' ), { type: 'email', error: email( p.dpo_email ) } ) }
					</div>
				) }
				{ ! EUROPE.includes( p.country ) && field( 'eu_rep', __( 'Your representative in the European Union', 'liberonda-privacy' ), { help: __( 'Needed if you are outside the EU and offer goods or services to people who live there. Write name and address.', 'liberonda-privacy' ) } ) }
			</Topic>
			<Topic title={ __( 'Where the site is hosted', 'liberonda-privacy' ) } intro={ __( 'The hosting company stores your visitors’ data, so your privacy policy names it.', 'liberonda-privacy' ) }>
				<div className="lbp-ui-grid">
					{ field( 'hosting_name', __( 'Hosting company', 'liberonda-privacy' ), { help: __( 'It is on the invoice for your web space.', 'liberonda-privacy' ) } ) }
					<Select label={ __( 'Country of the servers', 'liberonda-privacy' ) } value={ p.hosting_country } onChange={ ( v ) => set( 'hosting_country', v ) } options={ [ { value: '', label: __( 'I do not know', 'liberonda-privacy' ) }, ...( p.hosting_country && ! COUNTRIES.includes( p.hosting_country ) ? [ { value: p.hosting_country, label: p.hosting_country } ] : [] ), ...countries.filter( ( c ) => COUNTRIES.includes( c.value ) ) ] } />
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
		? ( page.status === 'publish' ? <Badge tone="ok">{ __( 'Online', 'liberonda-privacy' ) }</Badge> : <Badge tone="warn">{ __( 'Draft, visitors cannot see it', 'liberonda-privacy' ) }</Badge> )
		: id ? <Badge tone="fail">{ __( 'This page was deleted', 'liberonda-privacy' ) }</Badge>
			: url ? <Badge tone="ok">{ __( 'On another address', 'liberonda-privacy' ) }</Badge>
				: builtIn ? <Badge tone="info">{ __( 'Works, but has no page of its own', 'liberonda-privacy' ) }</Badge> : <Badge tone="warn">{ __( 'Not chosen', 'liberonda-privacy' ) }</Badge>;
	return (
		<li className="lbp-ui-legalpage">
			<Icon name={ icon } size={ 24 } />
			<div className="lbp-ui-legalpage__what">
				<h3>{ name }</h3>
				<p>{ what }</p>
				{ status }
			</div>
			<div className="lbp-ui-stack lbp-ui-legalpage__pick">
				{ external ? (
					<Text label={ __( 'Address', 'liberonda-privacy' ) } type="url" placeholder="https://" value={ url } onChange={ ( v ) => onChange( { url: v, id: 0 } ) } />
				) : (
					<Select
						label={ __( 'Page', 'liberonda-privacy' ) }
						value={ id || '' }
						onChange={ ( v ) => onChange( { id: Number( v ), url: '' } ) }
						options={ [ { value: '', label: __( 'Choose a page', 'liberonda-privacy' ) }, ...pages.map( ( p ) => ( { value: p.id, label: p.title || p.url } ) ) ] }
					/>
				) }
				<div className="lbp-ui-row lbp-ui-legalpage__links">
					{ hasUrl && <button type="button" className="lbp-ui-link" onClick={ () => setExternal( ! external ) }>{ external ? __( 'Choose a page of this site', 'liberonda-privacy' ) : __( 'It is on another site', 'liberonda-privacy' ) }</button> }
					{ page && <a href={ page.url } target="_blank" rel="noopener">{ __( 'Open the page', 'liberonda-privacy' ) }</a> }
					{ ! page && ! url && missing }
				</div>
			</div>
		</li>
	);
}

function PagesTab( { g, setMany, pages } ) {
	const write = <a href={ pageLink( 'liberonda-privacy-documents' ) }>{ __( 'Write it for me', 'liberonda-privacy' ) }</a>;
	const list = [
		{ key: 'privacy', icon: 'shield', name: __( 'Privacy policy', 'liberonda-privacy' ), what: __( 'What you do with people’s data. Linked from the banner, forms and checkout.', 'liberonda-privacy' ), hasUrl: true, missing: write },
		{ key: 'cookie', icon: 'cookie', name: __( 'Cookie policy', 'liberonda-privacy' ), what: __( 'The list of cookies. Linked from the banner.', 'liberonda-privacy' ), hasUrl: true, missing: write },
		{ key: 'terms', icon: 'doc', name: __( 'Terms and conditions', 'liberonda-privacy' ), what: __( 'The rules of a purchase. Linked from the checkout.', 'liberonda-privacy' ), hasUrl: true, missing: write },
		{ key: 'withdrawal', icon: 'cart', name: __( 'Order withdrawal', 'liberonda-privacy' ), what: __( 'Where customers cancel a purchase within 14 days. Shops need it since June 2026.', 'liberonda-privacy' ), builtIn: true, missing: <a href={ pageLink( 'liberonda-privacy-requests', 'form' ) }>{ __( 'Create it', 'liberonda-privacy' ) }</a> },
		{ key: 'requests', icon: 'inbox', name: __( 'Privacy requests', 'liberonda-privacy' ), what: __( 'The form where people ask for a copy of their data or for its deletion.', 'liberonda-privacy' ), builtIn: true, missing: <a href={ pageLink( 'liberonda-privacy-requests', 'form' ) }>{ __( 'Create it', 'liberonda-privacy' ) }</a> },
	].filter( ( p ) => admin.shop || p.key !== 'withdrawal' || g.withdrawal_page_id );
	return (
		<ul className="lbp-ui-legalpages">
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

const sidebar = () => document.querySelector( '#toplevel_page_liberonda-privacy .wp-submenu' );
const slugOf = ( li ) => {
	const a = li.querySelector( 'a' );
	const m = a && a.getAttribute( 'href' ).match( /[?&]page=([\w-]+)/ );
	return m && m[ 1 ];
};

// Rebuild the Liberonda Privacy entries of the WordPress sidebar in the given order.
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
	const overview = items.find( ( s ) => s.slug === 'liberonda-privacy' );
	const rest = items.filter( ( s ) => s.slug !== 'liberonda-privacy' );
	const usual = [ 'liberonda-privacy', 'liberonda-privacy-design', 'liberonda-privacy-services', 'liberonda-privacy-consents', 'liberonda-privacy-documents', 'liberonda-privacy-requests', 'liberonda-privacy-records', 'liberonda-privacy-settings' ];
	const changed = items.some( ( s, i ) => s.hidden || s.slug !== usual[ i ] );
	return (
		<div className="lbp-ui-menu">
			<div className="lbp-ui-menu__intro">
				<h2>{ __( 'Arrange the Liberonda Privacy menu', 'liberonda-privacy' ) }</h2>
				<p>{ __( 'Drag the entries into the order you like and hide the ones you never use. Look at the WordPress menu on the left: it changes as you go.', 'liberonda-privacy' ) }</p>
				<p>{ __( 'This is only for you. Other administrators keep their own order.', 'liberonda-privacy' ) }</p>
				<div className="lbp-ui-row">
					{ changed && <Button small icon="undo" onClick={ () => change( usual.map( ( slug ) => ( { ...items.find( ( s ) => s.slug === slug ), hidden: false } ) ) ) }>{ __( 'Back to the usual order', 'liberonda-privacy' ) }</Button> }
					<span className="lbp-ui-muted" role="status">{ { saving: __( 'Saving…', 'liberonda-privacy' ), saved: __( 'Saved', 'liberonda-privacy' ) }[ state ] }</span>
				</div>
			</div>
			<div className="lbp-ui-menu__list">
				<div className="lbp-ui-menu__fixed">{ overview.title }<span>{ __( 'always first', 'liberonda-privacy' ) }</span></div>
				<Sortable
					label={ __( 'Menu entries', 'liberonda-privacy' ) }
					items={ rest }
					getKey={ ( s ) => s.slug }
					onChange={ ( next ) => change( [ overview, ...next ] ) }
					render={ ( s ) => (
						<div className={ 'lbp-ui-menu__row' + ( s.hidden ? ' is-hidden' : '' ) }>
							<span>{ s.title }</span>
							{ s.slug === 'liberonda-privacy-settings' ? (
								<small>{ __( 'always visible', 'liberonda-privacy' ) }</small>
							) : (
								<Button
									small
									kind="ghost"
									icon={ s.hidden ? 'eyeoff' : 'eye' }
									aria-pressed={ ! s.hidden }
									aria-label={ sprintf( s.hidden ? __( 'Show %s in the menu', 'liberonda-privacy' ) : __( 'Hide %s from the menu', 'liberonda-privacy' ), s.title ) }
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
		what: __( 'Usually no puzzle, at most a box to tick. Cloudflare receives technical data of the browser and also uses it to improve this service.', 'liberonda-privacy' ),
	},
	recaptcha: {
		name: 'Google reCAPTCHA',
		keys: 'https://console.cloud.google.com/security/recaptcha',
		what: __( 'Google receives data about the browser and the use of the page, and works on your behalf under the terms of Google Cloud.', 'liberonda-privacy' ),
	},
};

const loadCaptcha = ( src ) => window.liberondaPrivacyCaptcha ? Promise.resolve() : new Promise( ( done, fail ) => {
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
		const noBox = __( 'The check does not appear. The site key is wrong, or is not meant for the address of this site.', 'liberonda-privacy' );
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
			const widget = await window.liberondaPrivacyCaptcha.draw( box.current, { provider: c.provider, mode: c.mode, key: c.site_key, action: 'liberonda_privacy_test', lang: info.lang, theme: 'light' }, { token, fail: () => answer( false, noBox ), wait: () => {} } );
			if ( widget.fetch ) {
				await token( await widget.fetch() );
			}
		} catch ( e ) {
			answer( false, noBox );
		}
	};
	return (
		<div className="lbp-ui-stack">
			<div><Button icon="check" busy={ state.busy } disabled={ ! ready } onClick={ run }>{ __( 'Try the keys', 'liberonda-privacy' ) }</Button></div>
			<div ref={ box } />
			<div role="status">
				{ state.busy && c.provider === 'recaptcha' && c.mode === 'checkbox' && <p>{ __( 'Tick the box that appears here. If it shows an error, the site key is wrong or is for the other type.', 'liberonda-privacy' ) }</p> }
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
		<div className="lbp-ui-topics">
			<Topic title={ __( 'Built-in protection', 'liberonda-privacy' ) } intro={ __( 'It is always on and most sites need nothing more.', 'liberonda-privacy' ) }>
				<p>{ __( 'A hidden field stops simple robots, and limits stop anyone who sends too much. Nothing leaves your site, nobody has to solve anything, and no consent is needed.', 'liberonda-privacy' ) }</p>
			</Topic>
			<Topic title={ __( 'Check by another company', 'liberonda-privacy' ) } intro={ __( 'Only if spam still gets through. People then have to pass the check to send the form.', 'liberonda-privacy' ) }>
				<Choice
					label={ __( 'Service', 'liberonda-privacy' ) }
					value={ c.provider }
					onChange={ ( v ) => set( 'provider', v ) }
					options={ [ { value: 'none', label: __( 'None', 'liberonda-privacy' ) }, ...Object.entries( PROVIDERS ).map( ( [ value, o ] ) => ( { value, label: o.name } ) ) ] }
					help={ p && p.what }
				/>
				{ p && <Notice>{ __( 'It asks for consent next to the form, loads only when someone starts to fill it in, and appears by itself in your cookie list and policies.', 'liberonda-privacy' ) }</Notice> }
				{ i.others.length > 0 && <Notice tone="warn">{ sprintf( __( 'Another plugin already adds a check to your forms: %s. Two checks on the same form annoy people, so use only one.', 'liberonda-privacy' ), i.others.join( ', ' ) ) }</Notice> }
			</Topic>
			{ p && (
				<Topic title={ __( 'Keys', 'liberonda-privacy' ) } intro={ __( 'The check starts working only after you try the keys, so a mistake never closes your forms.', 'liberonda-privacy' ) }>
					{ c.provider === 'recaptcha' && (
						<Choice
							label={ __( 'Type', 'liberonda-privacy' ) }
							value={ c.mode }
							onChange={ ( v ) => set( 'mode', v ) }
							options={ [ { value: 'checkbox', label: __( 'Box to tick (v2)', 'liberonda-privacy' ) }, { value: 'score', label: __( 'Invisible, with a score (v3)', 'liberonda-privacy' ) } ] }
							help={ __( 'It must be the type you chose when you created the keys.', 'liberonda-privacy' ) }
						/>
					) }
					<div className="lbp-ui-grid">
						<Text label={ __( 'Site key', 'liberonda-privacy' ) } value={ c.site_key } onChange={ ( v ) => set( 'site_key', v.trim() ) } autoComplete="off" spellCheck={ false } />
						<Text label={ __( 'Secret key', 'liberonda-privacy' ) } type="password" value={ c.secret } onChange={ ( v ) => set( 'secret', v.trim() ) } autoComplete="new-password" placeholder={ i.secret_set ? '••••••••' : '' } help={ i.secret_set ? __( 'Saved. Write here only to replace it.', 'liberonda-privacy' ) : __( 'It stays on your server and is never shown or exported.', 'liberonda-privacy' ) } />
					</div>
					<p><a href={ p.keys } target="_blank" rel="noopener">{ __( 'Get the keys', 'liberonda-privacy' ) }</a></p>
					<TryKeys key={ [ c.provider, c.mode, c.site_key, c.secret ].join() } c={ c } info={ i } onTried={ info.reload } />
					{ ! dirty && ( i.active ? <Notice tone="ok">{ __( 'The check is active.', 'liberonda-privacy' ) }</Notice> : <Notice tone="warn">{ __( 'The check is not active yet: try the keys.', 'liberonda-privacy' ) }</Notice> ) }
					{ dirty && <p className="lbp-ui-muted">{ __( 'Changes count after you save.', 'liberonda-privacy' ) }</p> }
				</Topic>
			) }
			{ p && (
				<Topic title={ __( 'Where', 'liberonda-privacy' ) } intro={ __( 'Customers with a link from an order e-mail, and accounts with a confirmed address, never see it.', 'liberonda-privacy' ) }>
					<div className="lbp-ui-stack">{ Object.entries( i.places ).map( ( [ key, label ] ) => <Check key={ key } label={ label } checked={ c.places.includes( key ) } onChange={ ( v ) => toggle( key, v ) } /> ) }</div>
					{ c.provider === 'recaptcha' && c.mode === 'score' && (
						<Select
							label={ __( 'How strict', 'liberonda-privacy' ) }
							value={ c.threshold }
							onChange={ ( v ) => set( 'threshold', Number( v ) ) }
							options={ [ [ 30, __( 'Lenient (0.3)', 'liberonda-privacy' ) ], [ 50, __( 'Normal (0.5)', 'liberonda-privacy' ) ], [ 70, __( 'Strict (0.7)', 'liberonda-privacy' ) ] ].concat( [ 30, 50, 70 ].includes( c.threshold ) ? [] : [ [ c.threshold, String( c.threshold / 100 ) ] ] ).map( ( [ value, label ] ) => ( { value, label } ) ) }
							help={ __( 'Google gives everyone a score. The stricter you are, the more real people are turned away.', 'liberonda-privacy' ) }
						/>
					) }
				</Topic>
			) }
		</div>
	);
}

/* Data */

const KEEP = [
	[ 180, __( '6 months', 'liberonda-privacy' ) ],
	[ 365, __( '1 year', 'liberonda-privacy' ) ],
	[ 730, __( '2 years', 'liberonda-privacy' ) ],
	[ 1095, __( '3 years', 'liberonda-privacy' ) ],
	[ 1825, __( '5 years', 'liberonda-privacy' ) ],
	[ 3650, __( '10 years', 'liberonda-privacy' ) ],
	[ 0, __( 'Forever', 'liberonda-privacy' ) ],
];

const Keep = ( { label, help, value, onChange } ) => (
	<Select
		label={ label }
		help={ help }
		value={ value }
		onChange={ ( v ) => onChange( Number( v ) ) }
		options={ [ ...KEEP, ...( KEEP.some( ( k ) => k[ 0 ] === value ) ? [] : [ [ value, sprintf( _n( '%d day', '%d days', value, 'liberonda-privacy' ), value ) ] ] ) ].map( ( [ v, l ] ) => ( { value: v, label: l } ) ) }
	/>
);

function Import( { file, onClose } ) {
	const [ busy, setBusy ] = useState( false );
	const o = file.data.options;
	const size = ( v ) => ( v ? Object.keys( v ).length : 0 );
	const parts = [
		size( o.liberonda_privacy_general ) && __( 'how the banner behaves', 'liberonda-privacy' ),
		size( o.liberonda_privacy_design ) && __( 'colours and layout', 'liberonda-privacy' ),
		size( o.liberonda_privacy_profile ) && __( 'business details', 'liberonda-privacy' ),
		size( o.liberonda_privacy_texts ) && __( 'your own texts', 'liberonda-privacy' ),
		size( o.liberonda_privacy_consents ) && sprintf( _n( '%d consent box', '%d consent boxes', size( o.liberonda_privacy_consents ), 'liberonda-privacy' ), size( o.liberonda_privacy_consents ) ),
		( size( o.liberonda_privacy_services ) || size( o.liberonda_privacy_custom_services ) ) && __( 'services in use', 'liberonda-privacy' ),
		admin.code && size( o.liberonda_privacy_scripts ) && __( 'your own scripts', 'liberonda-privacy' ),
		size( o.liberonda_privacy_cross_domains ) && __( 'other sites', 'liberonda-privacy' ),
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
			title={ __( 'Replace the current settings?', 'liberonda-privacy' ) }
			onClose={ onClose }
			footer={ <Fragment><Button onClick={ onClose }>{ __( 'Cancel', 'liberonda-privacy' ) }</Button><Button kind="primary" busy={ busy } onClick={ run }>{ __( 'Import settings', 'liberonda-privacy' ) }</Button></Fragment> }
		>
			<div className="lbp-ui-stack">
				<p>{ file.data.exported_at ? sprintf( __( 'This file was saved on %s. It replaces:', 'liberonda-privacy' ), formatDate( file.data.exported_at, true ) ) : __( 'This file replaces:', 'liberonda-privacy' ) }</p>
				<ul className="lbp-ui-plainlist">{ parts.map( ( p ) => <li key={ p }>{ p }</li> ) }</ul>
				<p>{ __( 'Proofs of consent and requests are not touched. Export your current settings first if you may want them back.', 'liberonda-privacy' ) }</p>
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
			a.download = `liberonda-privacy-${ window.location.hostname }-${ new Date().toISOString().slice( 0, 10 ) }.json`;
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
			if ( data.plugin !== 'liberonda-privacy' || ! data.options ) {
				throw new Error();
			}
			setFile( { data } );
		} catch ( e ) {
			toast( __( 'This is not a settings file of Liberonda Privacy 2. Choose the .json file you exported.', 'liberonda-privacy' ), 'error' );
		}
		picker.current.value = '';
	};
	return (
		<div className="lbp-ui-topics">
			<Topic title={ __( 'How long to keep proofs', 'liberonda-privacy' ) } intro={ __( 'Older proofs are deleted automatically every day. Keep them as long as someone could dispute them, not longer.', 'liberonda-privacy' ) }>
				<Switch label={ __( 'Keep a proof of cookie choices', 'liberonda-privacy' ) } help={ __( 'You must be able to show that a visitor agreed. Names are not stored and the network address is shortened.', 'liberonda-privacy' ) } checked={ g.log_enabled } onChange={ ( v ) => set( 'log_enabled', v ) } />
				<div className="lbp-ui-grid">
					{ !! g.log_enabled && <Keep label={ __( 'Cookie choices', 'liberonda-privacy' ) } value={ g.log_retention_days } onChange={ ( v ) => set( 'log_retention_days', v ) } /> }
					<Keep label={ __( 'Forms, checkout and registration', 'liberonda-privacy' ) } value={ g.records_retention_days } onChange={ ( v ) => set( 'records_retention_days', v ) } />
				</div>
				<Switch label={ __( 'Count how often the banner is shown', 'liberonda-privacy' ) } help={ __( 'Only a number per day, so that you see how many people answer. Nothing about the visitor is stored.', 'liberonda-privacy' ) } checked={ g.count_notices } onChange={ ( v ) => set( 'count_notices', v ) } />
			</Topic>
			<Topic title={ __( 'Move settings to another site', 'liberonda-privacy' ) } intro={ __( 'The file contains design, texts, services and consent boxes. It contains no visitor data.', 'liberonda-privacy' ) }>
				<div><Button icon="download" busy={ busy } onClick={ save }>{ __( 'Export settings', 'liberonda-privacy' ) }</Button></div>
				<label
					className={ 'lbp-ui-drop' + ( over ? ' is-over' : '' ) }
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
					<span><strong>{ __( 'Import a settings file', 'liberonda-privacy' ) }</strong>{ __( 'Click to choose it, or drop it here. You see what changes before anything is replaced.', 'liberonda-privacy' ) }</span>
				</label>
				{ file && <Import file={ file } onClose={ () => setFile( null ) } /> }
			</Topic>
			<Topic title={ __( 'Guided setup', 'liberonda-privacy' ) } intro={ __( 'Go through the questions again. Your answers are already filled in and nothing is lost if you stop halfway.', 'liberonda-privacy' ) }>
				<div><Button href={ pageLink( 'liberonda-privacy-setup' ) } icon="refresh">{ __( 'Run the guided setup again', 'liberonda-privacy' ) }</Button></div>
			</Topic>
			<Topic title={ __( 'If you remove the plugin', 'liberonda-privacy' ) } intro={ __( 'Turning the plugin off never deletes anything. This is about deleting it.', 'liberonda-privacy' ) }>
				<Switch label={ __( 'Delete all data together with the plugin', 'liberonda-privacy' ) } checked={ g.delete_on_uninstall } onChange={ ( v ) => set( 'delete_on_uninstall', v ) } />
				{ !! g.delete_on_uninstall && <Notice tone="warn">{ __( 'Settings, proofs of consent and requests will be gone for good. Download the proofs first: you may have to show them later.', 'liberonda-privacy' ) }</Notice> }
			</Topic>
		</div>
	);
}

/* Advanced */

function ServerCookies( { on } ) {
	const { data } = useLoad( '/server-cookies' );
	if ( ! data || ! data.length ) {
		return on ? <p className="lbp-ui-muted">{ __( 'Nothing held back so far.', 'liberonda-privacy' ) }</p> : null;
	}
	return (
		<div>
			<strong>{ __( 'Held back lately', 'liberonda-privacy' ) }</strong>
			<ul className="lbp-ui-plainlist">
				{ data.map( ( c ) => <li key={ c.name }><code>{ c.name }</code> { sprintf( /* translators: 1: service, 2: page, 3: day */ __( '%1$s, on %2$s, %3$s', 'liberonda-privacy' ), c.service, c.path, formatDate( c.day ) ) }</li> ) }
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
			toast( __( 'Report copied', 'liberonda-privacy' ) );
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
			<div><Button icon="copy" busy={ busy } onClick={ copy }>{ __( 'Copy a report for support', 'liberonda-privacy' ) }</Button></div>
			{ text && <textarea className="lbp-ui-input lbp-ui-report" readOnly rows={ 10 } value={ text } aria-label={ __( 'Report for support', 'liberonda-privacy' ) } onFocus={ ( e ) => e.target.select() } /> }
		</Fragment>
	);
}

function AdvancedTab( { g, set, saved } ) {
	return (
		<div className="lbp-ui-topics">
			<Topic title={ __( 'Code of your own', 'liberonda-privacy' ) } intro={ __( 'Adds the tab “Your scripts” to “Cookies & services”, where you paste code that goes into every page.', 'liberonda-privacy' ) }>
				<Switch label={ __( 'Enable advanced settings', 'liberonda-privacy' ) } help={ __( 'Only for people who know code: wrong code can break the site or load services without consent.', 'liberonda-privacy' ) } checked={ g.advanced } disabled={ ! admin.code } onChange={ ( v ) => set( 'advanced', v ) } />
				{ ! admin.code && <Notice tone="warn">{ __( 'Your account is not allowed to add code to this site.', 'liberonda-privacy' ) }</Notice> }
				{ admin.scripts && !! saved.advanced && ! g.advanced && <Notice tone="warn">{ __( 'When you save, your scripts stop running. They are kept and come back if you turn this on again.', 'liberonda-privacy' ) }</Notice> }
				{ admin.scripts && ! saved.advanced && !! g.advanced && <Notice tone="warn">{ __( 'When you save, the scripts you added before come back.', 'liberonda-privacy' ) }</Notice> }
				{ !! saved.advanced && !! g.advanced && <div><Button icon="code" href={ pageLink( 'liberonda-privacy-services', 'scripts' ) }>{ __( 'Open your scripts', 'liberonda-privacy' ) }</Button></div> }
			</Topic>
			<Topic title={ __( 'Cookies from your server', 'liberonda-privacy' ) } intro={ __( 'A few plugins set cookies on the server, where blocking the page does not reach. Turn this on if the trial of a first visit finds one.', 'liberonda-privacy' ) }>
				<Switch label={ __( 'Hold back cookies sent by your server', 'liberonda-privacy' ) } help={ __( 'Only cookies of services in your list that need permission. Logins, carts and payments always pass.', 'liberonda-privacy' ) } checked={ g.server_cookies } onChange={ ( v ) => set( 'server_cookies', v ) } />
				<ServerCookies on={ !! saved.server_cookies } />
			</Topic>
			<Topic title={ __( 'If you ask for help', 'liberonda-privacy' ) } intro={ __( 'Versions, settings and results of the checks, to paste in a message. No visitor data, no address, no key.', 'liberonda-privacy' ) }>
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
				label={ __( 'Settings', 'liberonda-privacy' ) }
				value={ tab }
				onChange={ setTab }
				tabs={ [
					{ id: 'general', label: __( 'Behaviour', 'liberonda-privacy' ), icon: 'sliders' },
					{ id: 'business', label: __( 'Business details', 'liberonda-privacy' ), icon: 'user' },
					{ id: 'pages', label: __( 'Pages', 'liberonda-privacy' ), icon: 'doc' },
					{ id: 'spam', label: __( 'Spam', 'liberonda-privacy' ), icon: 'shield' },
					{ id: 'menu', label: __( 'Your menu', 'liberonda-privacy' ), icon: 'list' },
					{ id: 'data', label: __( 'Data', 'liberonda-privacy' ), icon: 'download' },
					{ id: 'advanced', label: __( 'Advanced', 'liberonda-privacy' ), icon: 'code' },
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
		<Page title={ __( 'Settings', 'liberonda-privacy' ) }>
			<Loaded state={ settings } lines={ 6 }>
				{ ( s ) => <Loaded state={ pages } lines={ 6 }>{ ( p ) => <Editor values={ s.values } pages={ p } /> }</Loaded> }
			</Loaded>
		</Page>
	);
}
