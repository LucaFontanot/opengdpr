import { h, Fragment, useState, useMemo, __, sprintf } from '../wp';
import { Button, Check, Choice, Confirm, Icon, Modal, Notice, Select, Text, localeName, formatDate, toast } from '../ui';
import { errorText } from '../hooks';
import { post, put, del } from '../api';

/* Versions of the documents for single countries */

const COUNTRIES = 'AD AE AF AG AL AM AO AR AT AU AZ BA BB BD BE BF BG BH BI BJ BN BO BR BS BT BW BY BZ CA CD CF CG CH CI CL CM CN CO CR CU CV CY CZ DE DJ DK DM DO DZ EC EE EG ER ES ET FI FJ FO FR GA GB GD GE GG GH GI GL GM GN GQ GR GT GW GY HK HN HR HT HU ID IE IL IM IN IQ IR IS IT JE JM JO JP KE KG KH KM KR KW KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MG MK ML MM MN MO MR MT MU MV MW MX MY MZ NA NE NG NI NL NO NP NZ OM PA PE PG PH PK PL PS PT PY QA RO RS RU RW SA SB SC SD SE SG SI SK SL SM SN SO SR SS ST SV SY SZ TD TG TH TJ TL TM TN TO TR TT TW TZ UA UG US UY UZ VA VC VE VN VU WS XK YE ZA ZM ZW'.split( ' ' );

const names = ( () => {
	try {
		return new Intl.DisplayNames( [ document.documentElement.lang || 'en' ], { type: 'region' } );
	} catch ( e ) {
		return { of: ( code ) => code };
	}
} )();
export const countryName = ( code, regions = {} ) => ( code.length > 2 ? `${ regions[ code ] || code } (${ names.of( code.slice( 0, 2 ) ) })` : names.of( code ) );

const TONE = { published: 'check', changed: 'alert', none: 'edit' };

/** Row of countries under the documents: the general version, the others, the way to add one. */
export function Countries( { type, doc, editions, value, onChange, onSaved } ) {
	const [ open, setOpen ] = useState( '' );
	const mine = editions.items.filter( ( e ) => e.types.includes( type ) );
	const label = { published: __( 'published', 'liberonda-privacy' ), changed: __( 'changed since published', 'liberonda-privacy' ), none: __( 'not published', 'liberonda-privacy' ) };
	return (
		<div className="lbp-ui-d-countries">
			<div role="group" aria-label={ __( 'Country the text is for', 'liberonda-privacy' ) }>
				<button type="button" aria-pressed={ value === '' } onClick={ () => onChange( '' ) }><Icon name="globe" size={ 16 } />{ __( 'All countries', 'liberonda-privacy' ) }</button>
				{ mine.map( ( e ) => {
					const status = ( doc.editions[ e.code ] || { status: 'none' } ).status;
					return (
						<button key={ e.code } type="button" aria-pressed={ value === e.code } className={ `is-${ status }` } onClick={ () => onChange( e.code ) }>
							{ countryName( e.code, editions.regions ) }<Icon name={ TONE[ status ] } size={ 14 } /><span className="screen-reader-text">{ label[ status ] }</span>
						</button>
					);
				} ) }
			</div>
			<Button small kind="ghost" icon="plus" onClick={ () => setOpen( 'add' ) }>{ __( 'Add a country', 'liberonda-privacy' ) }</Button>
			{ value !== '' && <Button small kind="ghost" icon="edit" onClick={ () => setOpen( 'edit' ) }>{ __( 'This country', 'liberonda-privacy' ) }</Button> }
			{ editions.items.length > 0 && <Button small kind="ghost" icon="sliders" onClick={ () => setOpen( 'where' ) }>{ __( 'Who reads which', 'liberonda-privacy' ) }</Button> }
			{ open === 'add' && <Add editions={ editions } type={ type } onClose={ () => setOpen( '' ) } onDone={ async ( codes ) => {
				await onSaved();
				setOpen( '' );
				onChange( codes[ 0 ] );
			} } /> }
			{ open === 'edit' && <Edit edition={ editions.items.find( ( e ) => e.code === value ) } editions={ editions } onClose={ () => setOpen( '' ) } onDone={ async ( gone ) => {
				if ( gone ) {
					onChange( '' );
				}
				await onSaved();
				setOpen( '' );
			} } /> }
			{ open === 'where' && <Where editions={ editions } onClose={ () => setOpen( '' ) } onDone={ async () => {
				await onSaved();
				setOpen( '' );
			} } /> }
		</div>
	);
}

function useBusy() {
	const [ busy, setBusy ] = useState( false );
	return [ busy, async ( job ) => {
		setBusy( true );
		try {
			await job();
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		setBusy( false );
	} ];
}

// The language people expect in a country, when we can write it.
const usual = ( code, languages ) => {
	const found = { DE: 'de_DE', AT: 'de_DE', CH: 'de_DE', LI: 'de_DE', FR: 'fr_FR', BE: 'nl_NL', LU: 'fr_FR', MC: 'fr_FR', ES: 'es_ES', MX: 'es_ES', AR: 'es_ES', CO: 'es_ES', CL: 'es_ES', PE: 'es_ES', UY: 'es_ES', NL: 'nl_NL', PL: 'pl_PL', PT: 'pt_PT', BR: 'pt_PT', IT: 'it_IT', SM: 'it_IT', GB: 'en_GB', IE: 'en_GB', US: 'en_US', CA: 'en_US', AU: 'en_US', NZ: 'en_US' }[ code.slice( 0, 2 ) ] || 'en_US';
	return languages[ found ] ? found : '';
};
const covered = ( locale, site ) => site.some( ( l ) => l.slice( 0, 2 ) === locale.slice( 0, 2 ) );

function Add( { editions, type, onClose, onDone } ) {
	const [ search, setSearch ] = useState( '' );
	const [ chosen, setChosen ] = useState( [] );
	const [ language, setLanguage ] = useState( true );
	const [ busy, run ] = useBusy();
	const taken = editions.items.filter( ( e ) => e.types.includes( type ) ).map( ( e ) => e.code );
	const all = useMemo( () => [ ...COUNTRIES, ...Object.keys( editions.regions ) ]
		.filter( ( code ) => ! taken.includes( code ) )
		.map( ( code ) => ( { code, name: countryName( code, editions.regions ) } ) )
		.sort( ( a, b ) => a.name.localeCompare( b.name ) ), [] );
	const words = search.trim().toLowerCase();
	const found = words ? all.filter( ( c ) => c.name.toLowerCase().includes( words ) ).slice( 0, 40 ) : all.filter( ( c ) => editions.suggested.includes( c.code ) || chosen.includes( c.code ) );
	const extra = [ ...new Set( chosen.map( ( code ) => usual( code, editions.languages ) ).filter( ( l ) => l && ! covered( l, editions.site ) ) ) ];
	const save = () => run( async () => {
		for ( const code of chosen ) {
			const known = editions.items.find( ( e ) => e.code === code );
			const wanted = usual( code, editions.languages );
			await put( `/editions/${ code }`, {
				types: [ ...new Set( [ ...( known ? known.types : editions.types ), type ] ) ],
				languages: [ ...( known ? known.languages : [] ), ...( language && wanted && ! covered( wanted, editions.site ) ? [ wanted ] : [] ) ],
			} );
		}
		toast( __( 'Country added. Read the text, then publish it.', 'liberonda-privacy' ) );
		await onDone( chosen );
	} );
	return (
		<Modal title={ __( 'Add a country', 'liberonda-privacy' ) } onClose={ onClose } footer={
			<Fragment>
				<Button onClick={ onClose }>{ __( 'Cancel', 'liberonda-privacy' ) }</Button>
				<Button kind="primary" busy={ busy } disabled={ ! chosen.length } onClick={ save }>{ __( 'Prepare the texts', 'liberonda-privacy' ) }</Button>
			</Fragment>
		}>
			<div className="lbp-ui-stack">
				<p>{ __( 'The general document already covers everybody. A version for a country adds what people there have to know: their authority, their rights, their rules. You can then change its words without touching the others.', 'liberonda-privacy' ) }</p>
				<p className="lbp-ui-muted">{ __( 'For a shop, a version for a country also shows that you address people there: their consumer law then protects them, whatever your terms say.', 'liberonda-privacy' ) }</p>
				<Text type="search" label={ __( 'Search for a country or a state', 'liberonda-privacy' ) } value={ search } onChange={ setSearch } />
				{ ! words && editions.suggested.length > 0 && <p className="lbp-ui-muted">{ __( 'You deliver to these countries:', 'liberonda-privacy' ) }</p> }
				{ found.length > 0 && <div className="lbp-ui-d-pick">{ found.map( ( c ) => <Check key={ c.code } label={ c.name } checked={ chosen.includes( c.code ) } onChange={ ( on ) => setChosen( on ? [ ...chosen, c.code ] : chosen.filter( ( x ) => x !== c.code ) ) } /> ) }</div> }
				{ words && ! found.length && <p className="lbp-ui-muted">{ __( 'No country has this name.', 'liberonda-privacy' ) }</p> }
				{ extra.length > 0 && <Check label={ sprintf( __( 'Write them also in: %s', 'liberonda-privacy' ), extra.map( localeName ).join( ', ' ) ) } checked={ language } onChange={ setLanguage } /> }
			</div>
		</Modal>
	);
}

function Edit( { edition, editions, onClose, onDone } ) {
	const [ types, setTypes ] = useState( edition.types );
	const [ languages, setLanguages ] = useState( edition.languages );
	const [ removing, setRemoving ] = useState( false );
	const [ busy, run ] = useBusy();
	const name = countryName( edition.code, editions.regions );
	const toggle = ( list, set ) => ( key ) => ( on ) => set( on ? [ ...list, key ] : list.filter( ( x ) => x !== key ) );
	const title = { privacy: __( 'Privacy policy', 'liberonda-privacy' ), cookie: __( 'Cookie policy', 'liberonda-privacy' ), terms: __( 'Terms and conditions of sale', 'liberonda-privacy' ), withdrawal: __( 'Right of withdrawal', 'liberonda-privacy' ) };
	if ( removing ) {
		return (
			<Confirm title={ sprintf( __( 'Remove the version for %s?', 'liberonda-privacy' ), name ) } action={ __( 'Remove', 'liberonda-privacy' ) } busy={ busy } onClose={ () => setRemoving( false ) } onConfirm={ () => run( async () => {
				await del( `/editions/${ edition.code }` );
				await onDone( true );
			} ) }>
				<p>{ __( 'People there will read the general document. The versions already published stay in the history, because a proof may refer to them. Your words for this country come back if you add it again.', 'liberonda-privacy' ) }</p>
			</Confirm>
		);
	}
	return (
		<Modal title={ name } onClose={ onClose } footer={
			<Fragment>
				<Button kind="ghost" icon="trash" onClick={ () => setRemoving( true ) }>{ __( 'Remove', 'liberonda-privacy' ) }</Button>
				<Button onClick={ onClose }>{ __( 'Cancel', 'liberonda-privacy' ) }</Button>
				<Button kind="primary" busy={ busy } disabled={ ! types.length } onClick={ () => run( async () => {
					await put( `/editions/${ edition.code }`, { types, languages } );
					await onDone( false );
				} ) }>{ __( 'Save', 'liberonda-privacy' ) }</Button>
			</Fragment>
		}>
			<div className="lbp-ui-stack">
				<fieldset className="lbp-ui-d-pick">
					<legend>{ __( 'Documents with a version of their own', 'liberonda-privacy' ) }</legend>
					{ editions.types.map( ( t ) => <Check key={ t } label={ title[ t ] } checked={ types.includes( t ) } onChange={ toggle( types, setTypes )( t ) } /> ) }
				</fieldset>
				<fieldset className="lbp-ui-d-pick">
					<legend>{ __( 'Languages', 'liberonda-privacy' ) }</legend>
					{ editions.site.map( ( l ) => <Check key={ l } label={ localeName( l ) } checked disabled onChange={ () => {} } /> ) }
					{ Object.keys( editions.languages ).filter( ( l ) => ! covered( l, editions.site ) ).map( ( l ) => <Check key={ l } label={ localeName( l ) } checked={ languages.includes( l ) } onChange={ toggle( languages, setLanguages )( l ) } /> ) }
				</fieldset>
			</div>
		</Modal>
	);
}

function Where( { editions, onClose, onDone } ) {
	const { geo } = editions;
	const [ suggest, setSuggest ] = useState( geo.settings.suggest );
	const [ source, setSource ] = useState( geo.settings.source );
	const [ busy, run ] = useBusy();
	const sources = {
		database: __( 'The list of networks in the plugin', 'liberonda-privacy' ),
		cloudflare: 'Cloudflare',
		cloudfront: 'Amazon CloudFront',
		vercel: 'Vercel',
		server: __( 'The web server (GeoIP module)', 'liberonda-privacy' ),
		server_mm: __( 'The web server (MaxMind module)', 'liberonda-privacy' ),
	};
	return (
		<Modal title={ __( 'Who reads which version', 'liberonda-privacy' ) } onClose={ onClose } footer={
			<Fragment>
				<Button onClick={ onClose }>{ __( 'Cancel', 'liberonda-privacy' ) }</Button>
				<Button kind="primary" busy={ busy } onClick={ () => run( async () => {
					await post( '/settings/geo', { suggest, source } );
					await onDone();
				} ) }>{ __( 'Save', 'liberonda-privacy' ) }</Button>
			</Fragment>
		}>
			<div className="lbp-ui-stack">
				<Choice label={ __( 'Somebody connects from a country with its own version', 'liberonda-privacy' ) } value={ suggest } onChange={ setSuggest } options={ [
					{ value: 'show', label: __( 'Show it at once', 'liberonda-privacy' ), help: __( 'They can always choose another one. In the checkout the country of the order decides.', 'liberonda-privacy' ) },
					{ value: 'offer', label: __( 'Show the general document and offer it', 'liberonda-privacy' ) },
					{ value: 'off', label: __( 'Only list the versions', 'liberonda-privacy' ), help: __( 'Nobody asks where visitors are.', 'liberonda-privacy' ) },
				] } />
				<Select label={ __( 'Where the country comes from', 'liberonda-privacy' ) } value={ source } onChange={ setSource } options={ editions.geo.sources.map( ( value ) => ( { value, label: sources[ value ] } ) ) } help={ __( 'Choose a content network only if your site can be reached through it alone.', 'liberonda-privacy' ) } />
				{ geo.here.country
					? <Notice tone="ok">{ sprintf( __( 'We see you in: %s.', 'liberonda-privacy' ), geo.name ) }</Notice>
					: <Notice tone={ geo.proxy.length && source === 'database' ? 'warn' : 'info' }>{ geo.proxy.length && source === 'database'
						? __( 'Your site is behind a proxy or a content network, so the address of visitors is hidden. Choose which one above, otherwise everybody reads the general document.', 'liberonda-privacy' )
						: __( 'Your own country cannot be found. On a test site or in an office network this is normal.', 'liberonda-privacy' ) }</Notice> }
				<p className="lbp-ui-muted">
					{ sprintf( __( 'The address is shortened and looked up on your own site, in a list of %s. Nothing is sent to others. Only the country stays, beside a choice or a request.', 'liberonda-privacy' ), formatDate( geo.date ) ) }{ ' ' }
					<a href={ geo.credit } target="_blank" rel="noreferrer">{ __( 'IP geolocation by DB-IP', 'liberonda-privacy' ) }</a>
				</p>
			</div>
		</Modal>
	);
}
