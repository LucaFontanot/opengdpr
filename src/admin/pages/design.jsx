import { h, Fragment, useState, useEffect, useRef, __, sprintf } from '../wp';
import { Button, Choice, Select, Switch, Range, Color, Text, Area, Sortable, SaveBar, LabelInput, LocaleSwitch, Loaded, Icon, Check, Notice, contrast, Loading } from '../ui';
import { post } from '../api';
import { useLoad, useDraft, setIn } from '../hooks';

const opt = ( value, label, extra ) => ( { value, label, ...extra } );

const panels = [
	{ id: 'presets', icon: 'palette', label: __( 'Style', 'opengdpr' ), view: 'banner' },
	{ id: 'colors', icon: 'sliders', label: __( 'Colours', 'opengdpr' ), view: 'banner' },
	{ id: 'banner', icon: 'layout', label: __( 'Banner', 'opengdpr' ), view: 'banner' },
	{ id: 'preferences', icon: 'list', label: __( 'Preferences', 'opengdpr' ), view: 'preferences' },
	{ id: 'launcher', icon: 'cookie', label: __( 'Reopen button', 'opengdpr' ), view: 'launcher' },
	{ id: 'checkbox', icon: 'form', label: __( 'Consent boxes', 'opengdpr' ), view: 'checkbox' },
	{ id: 'texts', icon: 'text', label: __( 'Texts', 'opengdpr' ), view: 'banner' },
	{ id: 'css', icon: 'code', label: __( 'Custom CSS', 'opengdpr' ), view: 'banner' },
].filter( ( p ) => p.id !== 'css' || window.wpogAdmin.css );

// Tiny drawings of a page with the banner in its place.
const Art = ( { layout, position } ) => {
	const box = {
		bar: { top: [ 4, 4, 52, 9 ], bottom: [ 4, 31, 52, 9 ] },
		box: { 'top-left': [ 5, 5, 23, 15 ], 'top-right': [ 32, 5, 23, 15 ], 'bottom-left': [ 5, 24, 23, 15 ], 'bottom-right': [ 32, 24, 23, 15 ] },
		modal: { center: [ 15, 12, 30, 20 ] },
	}[ layout ][ position ];
	return (
		<svg viewBox="0 0 60 44" width="60" height="44" aria-hidden="true">
			<rect x="1" y="1" width="58" height="42" rx="4" fill="#e2ece8" />
			<path d="M9 11h24M9 18h42M9 25h38M9 32h30" stroke="#bfd0c9" strokeWidth="3" strokeLinecap="round" />
			<rect x={ box[ 0 ] } y={ box[ 1 ] } width={ box[ 2 ] } height={ box[ 3 ] } rx="2.5" fill="#0b5c4d" />
		</svg>
	);
};

const places = [
	[ 'box', 'bottom-left', __( 'Bottom left', 'opengdpr' ) ],
	[ 'box', 'bottom-right', __( 'Bottom right', 'opengdpr' ) ],
	[ 'bar', 'bottom', __( 'Bottom bar', 'opengdpr' ) ],
	[ 'modal', 'center', __( 'Centre', 'opengdpr' ) ],
	[ 'bar', 'top', __( 'Top bar', 'opengdpr' ) ],
	[ 'box', 'top-left', __( 'Top left', 'opengdpr' ) ],
	[ 'box', 'top-right', __( 'Top right', 'opengdpr' ) ],
];

const buttonNames = {
	accept: __( 'Accept all', 'opengdpr' ),
	reject: __( 'Reject all', 'opengdpr' ),
	customize: __( 'Customise', 'opengdpr' ),
};
const linkNames = {
	cookie: __( 'Cookie policy', 'opengdpr' ),
	privacy: __( 'Privacy policy', 'opengdpr' ),
	terms: __( 'Terms and conditions', 'opengdpr' ),
};
const categoryNames = {
	necessary: __( 'Technical', 'opengdpr' ),
	functional: __( 'Features', 'opengdpr' ),
	analytics: __( 'Statistics', 'opengdpr' ),
	marketing: __( 'Marketing', 'opengdpr' ),
};

const Group = ( { title, children } ) => (
	<div className="og-ed__group">
		{ title && <h3>{ title }</h3> }
		{ children }
	</div>
);

function PresetCard( { preset, on, onPick } ) {
	const c = preset.design.colors || {};
	const s = preset.design.shape || {};
	const style = { background: c.surface, color: c.text, borderRadius: Math.min( s.radius ?? 12, 18 ), border: `${ Math.min( s.border ?? 1, 3 ) }px solid ${ c.border || 'transparent' }` };
	const btn = { background: c.button, color: c.button_text, borderRadius: Math.min( s.button_radius ?? 8, 14 ) };
	return (
		<button type="button" className={ 'og-preset' + ( on ? ' is-on' : '' ) } aria-pressed={ on } onClick={ onPick }>
			<span className="og-preset__stage">
				<span className="og-preset__banner" style={ style } aria-hidden="true">
					<b>Aa</b>
					<i style={ { background: c.muted } } /><i style={ { background: c.muted, width: '62%' } } />
					<span><em style={ btn } /><em style={ btn } /></span>
				</span>
			</span>
			<span>{ preset.name }</span>
		</button>
	);
}

function Colors( { d, set } ) {
	const [ dark, setDark ] = useState( false );
	const key = dark ? 'colors_dark' : 'colors';
	const c = d[ key ];
	const low = ( a, b ) => {
		const r = contrast( c[ a ], c[ b ] );
		return r < 4.5 ? sprintf( __( 'Hard to read on its background (contrast %s, at least 4.5 needed).', 'opengdpr' ), r.toFixed( 1 ) ) : null;
	};
	const row = ( name, label, on, alpha ) => <Color key={ name } label={ label } value={ c[ name ] } alpha={ alpha } warning={ on && low( name, on ) } onChange={ ( v ) => set( `${ key }.${ name }`, v ) } />;
	return (
		<Fragment>
			<Group>
				<Choice label={ __( 'Appearance', 'opengdpr' ) } value={ d.scheme } onChange={ ( v ) => { set( 'scheme', v ); setDark( v === 'dark' ); } } options={ [ opt( 'light', __( 'Light', 'opengdpr' ) ), opt( 'dark', __( 'Dark', 'opengdpr' ) ), opt( 'auto', __( 'Follow the visitor', 'opengdpr' ) ) ] } />
				{ d.scheme === 'auto' && <Choice label={ __( 'Colours to edit', 'opengdpr' ) } value={ dark ? 'd' : 'l' } onChange={ ( v ) => setDark( v === 'd' ) } options={ [ opt( 'l', __( 'Light version', 'opengdpr' ) ), opt( 'd', __( 'Dark version', 'opengdpr' ) ) ] } /> }
			</Group>
			<Group title={ __( 'Panel', 'opengdpr' ) }>
				{ row( 'surface', __( 'Background', 'opengdpr' ) ) }
				{ row( 'text', __( 'Text', 'opengdpr' ), 'surface' ) }
				{ row( 'muted', __( 'Secondary text', 'opengdpr' ), 'surface' ) }
				{ row( 'link', __( 'Links', 'opengdpr' ), 'surface' ) }
				{ row( 'border', __( 'Borders', 'opengdpr' ) ) }
			</Group>
			<Group title={ __( 'Accept and reject buttons', 'opengdpr' ) }>
				<p className="og-muted">{ __( 'These two always look the same. The law requires that refusing is as easy as accepting.', 'opengdpr' ) }</p>
				{ row( 'button', __( 'Background', 'opengdpr' ) ) }
				{ row( 'button_text', __( 'Text', 'opengdpr' ), 'button' ) }
			</Group>
			<Group title={ __( 'Customise button', 'opengdpr' ) }>
				{ row( 'button2', __( 'Background', 'opengdpr' ) ) }
				{ row( 'button2_text', __( 'Text', 'opengdpr' ), 'button2' ) }
			</Group>
			<Group title={ __( 'Switches and background', 'opengdpr' ) }>
				{ row( 'toggle_on', __( 'Switch on', 'opengdpr' ) ) }
				{ row( 'toggle_off', __( 'Switch off', 'opengdpr' ) ) }
				{ row( 'overlay', __( 'Page cover', 'opengdpr' ), null, true ) }
			</Group>
		</Fragment>
	);
}

function BannerPanel( { d, set, setMany } ) {
	const b = d.banner;
	const pickLogo = () => {
		const frame = window.wp.media( { title: __( 'Choose a logo', 'opengdpr' ), library: { type: 'image' }, multiple: false } );
		frame.on( 'select', () => set( 'banner.logo', frame.state().get( 'selection' ).first().toJSON().url ) );
		frame.open();
	};
	return (
		<Fragment>
			<Group>
				<Choice
					tiles
					label={ __( 'Place on the page', 'opengdpr' ) }
					value={ `${ b.layout }/${ b.position }` }
					onChange={ ( v ) => {
						const [ layout, position ] = v.split( '/' );
						setMany( { 'banner.layout': layout, 'banner.position': position } );
					} }
					options={ places.map( ( [ l, p, label ] ) => opt( `${ l }/${ p }`, label, { art: <Art layout={ l } position={ p } /> } ) ) }
				/>
				<Range label={ __( 'Width', 'opengdpr' ) } min={ 280 } max={ 1400 } value={ b.width } onChange={ ( v ) => set( 'banner.width', v ) } />
				<Range label={ __( 'Distance from the edge', 'opengdpr' ) } min={ 0 } max={ 80 } value={ b.offset } onChange={ ( v ) => set( 'banner.offset', v ) } />
			</Group>
			<Group title={ __( 'Buttons', 'opengdpr' ) }>
				<Sortable label={ __( 'Button order', 'opengdpr' ) } items={ b.button_order } onChange={ ( v ) => set( 'banner.button_order', v ) } render={ ( k ) => buttonNames[ k ] } />
				<Choice label={ __( 'Arrangement', 'opengdpr' ) } value={ b.buttons } onChange={ ( v ) => set( 'banner.buttons', v ) } options={ [ opt( 'inline', __( 'In a row', 'opengdpr' ) ), opt( 'stack', __( 'Stacked', 'opengdpr' ) ), opt( 'grid', __( 'Two and one', 'opengdpr' ) ) ] } />
				<Choice label={ __( 'Show “Customise” as', 'opengdpr' ) } value={ b.customize_as } onChange={ ( v ) => set( 'banner.customize_as', v ) } options={ [ opt( 'button', __( 'Button', 'opengdpr' ) ), opt( 'link', __( 'Link', 'opengdpr' ) ) ] } />
			</Group>
			<Group title={ __( 'Content', 'opengdpr' ) }>
				<Switch label={ __( 'Title', 'opengdpr' ) } checked={ b.show_title } onChange={ ( v ) => set( 'banner.show_title', v ) } />
				<Switch label={ __( 'Categories in the banner', 'opengdpr' ) } help={ __( 'Visitors can switch categories without opening the preferences.', 'opengdpr' ) } checked={ b.show_categories } onChange={ ( v ) => set( 'banner.show_categories', v ) } />
				<Switch label={ __( 'Close button', 'opengdpr' ) } help={ __( 'Closing means continuing without optional cookies. In Italy the button is expected, so keep it on.', 'opengdpr' ) } checked={ b.show_close } onChange={ ( v ) => set( 'banner.show_close', v ) } />
				<Choice label={ __( 'Alignment', 'opengdpr' ) } value={ b.align } onChange={ ( v ) => set( 'banner.align', v ) } options={ [ opt( 'left', __( 'Left', 'opengdpr' ) ), opt( 'center', __( 'Centre', 'opengdpr' ) ) ] } />
				<div className="og-field">
					<span className="og-ed__label">{ __( 'Links', 'opengdpr' ) }</span>
					{ Object.keys( linkNames ).map( ( k ) => <Check key={ k } label={ linkNames[ k ] } checked={ b.links.includes( k ) } onChange={ ( on ) => set( 'banner.links', on ? [ ...b.links, k ] : b.links.filter( ( l ) => l !== k ) ) } /> ) }
				</div>
				<div className="og-field">
					<span className="og-ed__label">{ __( 'Logo', 'opengdpr' ) }</span>
					<div className="og-row">
						{ b.logo && <img className="og-ed__logo" src={ b.logo } alt="" /> }
						<Button small onClick={ pickLogo }>{ b.logo ? __( 'Change', 'opengdpr' ) : __( 'Choose image', 'opengdpr' ) }</Button>
						{ b.logo && <Button small kind="ghost" onClick={ () => set( 'banner.logo', '' ) }>{ __( 'Remove', 'opengdpr' ) }</Button> }
					</div>
				</div>
				{ b.logo && <Range label={ __( 'Logo width', 'opengdpr' ) } min={ 24 } max={ 320 } value={ b.logo_width } onChange={ ( v ) => set( 'banner.logo_width', v ) } /> }
			</Group>
			<Group title={ __( 'Effects', 'opengdpr' ) }>
				<Choice label={ __( 'Entrance', 'opengdpr' ) } value={ b.animation } onChange={ ( v ) => set( 'banner.animation', v ) } options={ [ opt( 'none', __( 'None', 'opengdpr' ) ), opt( 'fade', __( 'Fade', 'opengdpr' ) ), opt( 'slide', __( 'Slide', 'opengdpr' ) ), opt( 'scale', __( 'Grow', 'opengdpr' ) ) ] } />
				<Switch label={ __( 'Cover the page behind the banner', 'opengdpr' ) } checked={ b.overlay } onChange={ ( v ) => set( 'banner.overlay', v ) } />
				<Switch label={ __( 'Blur the page behind', 'opengdpr' ) } checked={ b.blur } onChange={ ( v ) => set( 'banner.blur', v ) } />
			</Group>
		</Fragment>
	);
}

function StylePanel( { d, set, applyPreset, presetId } ) {
	const presets = window.wpogAdmin.presets || [];
	return (
		<Fragment>
			<Group>
				<div className="og-presets">
					{ presets.map( ( p ) => <PresetCard key={ p.id } preset={ p } on={ presetId === p.id } onPick={ () => applyPreset( p ) } /> ) }
				</div>
			</Group>
			<Group title={ __( 'Lettering', 'opengdpr' ) }>
				<Select label={ __( 'Font', 'opengdpr' ) } inline value={ d.type.family } onChange={ ( v ) => set( 'type.family', v ) } options={ [ opt( 'inherit', __( 'Same as the site', 'opengdpr' ) ), opt( 'system', __( 'Device font', 'opengdpr' ) ), opt( 'rounded', __( 'Rounded', 'opengdpr' ) ), opt( 'serif', __( 'With serifs', 'opengdpr' ) ), opt( 'custom', __( 'Another font', 'opengdpr' ) ) ] } />
				{ d.type.family === 'custom' && <Text label={ __( 'Font name', 'opengdpr' ) } help={ __( 'The font must already be loaded by your theme.', 'opengdpr' ) } value={ d.type.custom } onChange={ ( v ) => set( 'type.custom', v ) } /> }
				<Range label={ __( 'Text size', 'opengdpr' ) } min={ 12 } max={ 22 } value={ d.type.size } onChange={ ( v ) => set( 'type.size', v ) } />
				<Range label={ __( 'Title size', 'opengdpr' ) } min={ 14 } max={ 36 } value={ d.type.title_size } onChange={ ( v ) => set( 'type.title_size', v ) } />
				<Select label={ __( 'Title weight', 'opengdpr' ) } inline value={ d.type.title_weight } onChange={ ( v ) => set( 'type.title_weight', v ) } options={ [ opt( '400', __( 'Regular', 'opengdpr' ) ), opt( '500', __( 'Medium', 'opengdpr' ) ), opt( '600', __( 'Semibold', 'opengdpr' ) ), opt( '700', __( 'Bold', 'opengdpr' ) ), opt( '800', __( 'Extra bold', 'opengdpr' ) ) ] } />
			</Group>
			<Group title={ __( 'Shape', 'opengdpr' ) }>
				<Range label={ __( 'Panel corners', 'opengdpr' ) } min={ 0 } max={ 40 } value={ d.shape.radius } onChange={ ( v ) => set( 'shape.radius', v ) } />
				<Range label={ __( 'Button corners', 'opengdpr' ) } min={ 0 } max={ 40 } value={ d.shape.button_radius } onChange={ ( v ) => set( 'shape.button_radius', v ) } />
				<Range label={ __( 'Border', 'opengdpr' ) } min={ 0 } max={ 6 } value={ d.shape.border } onChange={ ( v ) => set( 'shape.border', v ) } />
				<Choice label={ __( 'Shadow', 'opengdpr' ) } value={ d.shape.shadow } onChange={ ( v ) => set( 'shape.shadow', v ) } options={ [ opt( 'none', __( 'None', 'opengdpr' ) ), opt( 'soft', __( 'Soft', 'opengdpr' ) ), opt( 'strong', __( 'Deep', 'opengdpr' ) ), opt( 'hard', __( 'Sharp', 'opengdpr' ) ) ] } />
				<Choice label={ __( 'Spacing', 'opengdpr' ) } value={ d.shape.spacing } onChange={ ( v ) => set( 'shape.spacing', v ) } options={ [ opt( 'compact', __( 'Tight', 'opengdpr' ) ), opt( 'regular', __( 'Normal', 'opengdpr' ) ), opt( 'roomy', __( 'Airy', 'opengdpr' ) ) ] } />
			</Group>
		</Fragment>
	);
}

const PreferencesPanel = ( { d, set } ) => (
	<Fragment>
		<Group>
			<Choice label={ __( 'Opens as', 'opengdpr' ) } value={ d.preferences.layout } onChange={ ( v ) => set( 'preferences.layout', v ) } options={ [ opt( 'modal', __( 'Window', 'opengdpr' ) ), opt( 'drawer-left', __( 'Left side', 'opengdpr' ) ), opt( 'drawer-right', __( 'Right side', 'opengdpr' ) ), opt( 'sheet', __( 'From below', 'opengdpr' ) ) ] } />
			<Range label={ __( 'Width', 'opengdpr' ) } min={ 320 } max={ 1200 } value={ d.preferences.width } onChange={ ( v ) => set( 'preferences.width', v ) } />
			<Choice label={ __( 'Controls', 'opengdpr' ) } value={ d.preferences.toggle } onChange={ ( v ) => set( 'preferences.toggle', v ) } options={ [ opt( 'switch', __( 'Switches', 'opengdpr' ) ), opt( 'checkbox', __( 'Tick boxes', 'opengdpr' ) ) ] } />
		</Group>
		<Group title={ __( 'Order of the categories', 'opengdpr' ) }>
			<Sortable label={ __( 'Order of the categories', 'opengdpr' ) } items={ d.preferences.order } onChange={ ( v ) => set( 'preferences.order', v ) } render={ ( k ) => categoryNames[ k ] } />
		</Group>
		<Group title={ __( 'Detail', 'opengdpr' ) }>
			<Switch label={ __( 'List the services', 'opengdpr' ) } help={ __( 'Visitors can allow or refuse each service on its own.', 'opengdpr' ) } checked={ d.preferences.show_services } onChange={ ( v ) => set( 'preferences.show_services', v ) } />
			<Switch label={ __( 'List the single cookies', 'opengdpr' ) } checked={ d.preferences.show_cookies } onChange={ ( v ) => set( 'preferences.show_cookies', v ) } />
		</Group>
	</Fragment>
);

const LauncherPanel = ( { d, set } ) => {
	const l = d.launcher;
	return (
		<Group>
			<p className="og-muted">{ __( 'Visitors must be able to change their mind at any time. This button stays on every page after they have chosen.', 'opengdpr' ) }</p>
			<Choice label={ __( 'Look', 'opengdpr' ) } value={ l.style } onChange={ ( v ) => set( 'launcher.style', v ) } options={ [ opt( 'icon', __( 'Icon', 'opengdpr' ) ), opt( 'text', __( 'Text', 'opengdpr' ) ), opt( 'icon_text', __( 'Both', 'opengdpr' ) ), opt( 'hidden', __( 'Hidden', 'opengdpr' ) ) ] } />
			{ l.style === 'hidden' ? (
				<Notice tone="warn">{ __( 'Add a link to #wpog-settings in your footer or menu, for example “Review your cookie choices”.', 'opengdpr' ) }</Notice>
			) : (
				<Fragment>
					{ l.style !== 'text' && <Select label={ __( 'Icon', 'opengdpr' ) } inline value={ l.icon } onChange={ ( v ) => set( 'launcher.icon', v ) } options={ [ opt( 'cookie', __( 'Cookie', 'opengdpr' ) ), opt( 'shield', __( 'Shield', 'opengdpr' ) ), opt( 'sliders', __( 'Sliders', 'opengdpr' ) ), opt( 'lock', __( 'Lock', 'opengdpr' ) ), opt( 'fingerprint', __( 'Fingerprint', 'opengdpr' ) ) ] } /> }
					<Select label={ __( 'Place', 'opengdpr' ) } inline value={ l.position } onChange={ ( v ) => set( 'launcher.position', v ) } options={ [ opt( 'bottom-left', __( 'Bottom left', 'opengdpr' ) ), opt( 'bottom-right', __( 'Bottom right', 'opengdpr' ) ), opt( 'middle-left', __( 'Middle left', 'opengdpr' ) ), opt( 'middle-right', __( 'Middle right', 'opengdpr' ) ) ] } />
					<Range label={ __( 'Size', 'opengdpr' ) } min={ 32 } max={ 80 } value={ l.size } onChange={ ( v ) => set( 'launcher.size', v ) } />
					<Range label={ __( 'From the side', 'opengdpr' ) } min={ 0 } max={ 200 } value={ l.offset_x } onChange={ ( v ) => set( 'launcher.offset_x', v ) } />
					<Range label={ __( 'From the bottom', 'opengdpr' ) } min={ 0 } max={ 300 } value={ l.offset_y } onChange={ ( v ) => set( 'launcher.offset_y', v ) } />
				</Fragment>
			) }
		</Group>
	);
};

const CheckboxPanel = ( { d, set } ) => (
	<Group>
		<p className="og-muted">{ __( 'How consent boxes look on forms, registration and checkout.', 'opengdpr' ) }</p>
		<Choice label={ __( 'Follow', 'opengdpr' ) } value={ d.checkbox.style } onChange={ ( v ) => set( 'checkbox.style', v ) } options={ [ opt( 'theme', __( 'The theme', 'opengdpr' ) ), opt( 'plugin', __( 'The banner style', 'opengdpr' ) ) ] } />
		<Choice label={ __( 'Frame', 'opengdpr' ) } value={ d.checkbox.box } onChange={ ( v ) => set( 'checkbox.box', v ) } options={ [ opt( 'none', __( 'None', 'opengdpr' ) ), opt( 'outline', __( 'Outline', 'opengdpr' ) ), opt( 'filled', __( 'Filled', 'opengdpr' ) ) ] } />
		<Range label={ __( 'Box size', 'opengdpr' ) } min={ 14 } max={ 32 } value={ d.checkbox.size } onChange={ ( v ) => set( 'checkbox.size', v ) } />
		<Range label={ __( 'Space between boxes', 'opengdpr' ) } min={ 0 } max={ 40 } value={ d.checkbox.gap } onChange={ ( v ) => set( 'checkbox.gap', v ) } />
		<Range label={ __( 'Text size', 'opengdpr' ) } zero={ __( 'theme', 'opengdpr' ) } min={ 0 } max={ 24 } value={ d.checkbox.font } onChange={ ( v ) => set( 'checkbox.font', v ) } />
	</Group>
);

const sectionNames = {
	banner: __( 'Banner', 'opengdpr' ),
	preferences: __( 'Preferences', 'opengdpr' ),
	categories: __( 'Categories', 'opengdpr' ),
	launcher: __( 'Reopen button', 'opengdpr' ),
	embeds: __( 'Blocked content', 'opengdpr' ),
	forms: __( 'Forms', 'opengdpr' ),
	requests: __( 'Privacy request form', 'opengdpr' ),
	withdrawal: __( 'Withdrawal form', 'opengdpr' ),
	account: __( 'Customer account', 'opengdpr' ),
	request_emails: __( 'E-mails to customers', 'opengdpr' ),
	optout: __( 'Do not sell or share', 'opengdpr' ),
	tcf: __( 'IAB Europe window', 'opengdpr' ),
};
const sectionView = { preferences: 'preferences', categories: 'preferences', launcher: 'launcher', embeds: 'embed', forms: 'checkbox' };

function TextsPanel( { texts, catalog, locales, locale, setLocale, setText, setView } ) {
	const [ section, setSection ] = useState( 'banner' );
	const keys = Object.keys( catalog ).filter( ( k ) => catalog[ k ].section === section );
	return (
		<Group>
			<LocaleSwitch locales={ locales } value={ locale } onChange={ setLocale } />
			<Select label={ __( 'Part', 'opengdpr' ) } inline value={ section } onChange={ ( v ) => { setSection( v ); setView( sectionView[ v ] || 'banner' ); } } options={ Object.keys( sectionNames ).map( ( k ) => opt( k, sectionNames[ k ] ) ) } />
			{ keys.map( ( k ) => {
				const value = texts[ locale ][ k ] || '';
				// eslint-disable-next-line @wordpress/i18n-no-variables -- labels are extracted from the PHP catalogue.
				const props = { label: __( catalog[ k ].label, 'opengdpr' ), value, onChange: ( v ) => setText( k, v ) };
				return k === 'banner_message' ? <LabelInput key={ k } { ...props } rows={ 7 } /> : value.length > 60 ? <Area key={ k } { ...props } rows={ 4 } /> : <Text key={ k } { ...props } />;
			} ) }
			<p className="og-muted">{ __( 'Empty a field to go back to the original text.', 'opengdpr' ) }</p>
		</Group>
	);
}

// The real front page in a frame; the same script visitors get draws the banner.
export function Preview( { design, texts, view, device = 'desktop', url = '' } ) {
	const frame = useRef();
	const stage = useRef();
	const [ ready, setReady ] = useState( false );
	const [ scale, setScale ] = useState( 1 );
	const width = { desktop: 1280, tablet: 768, phone: 390 }[ device ];

	useEffect( () => {
		const on = ( e ) => {
			if ( e.origin === window.location.origin && e.source === frame.current?.contentWindow && e.data?.type === 'wpog:ready' ) {
				setReady( true );
			}
		};
		window.addEventListener( 'message', on );
		return () => window.removeEventListener( 'message', on );
	}, [] );
	useEffect( () => {
		const fit = () => setScale( Math.min( 1, stage.current.clientWidth / width ) );
		const observer = new window.ResizeObserver( fit );
		observer.observe( stage.current );
		fit();
		return () => observer.disconnect();
	}, [ width ] );
	useEffect( () => {
		if ( ready ) {
			frame.current.contentWindow.postMessage( { type: 'wpog:design', design, texts, view }, window.location.origin );
		}
	}, [ ready, design, texts, view ] );

	const src = new URL( url || window.wpogAdmin.siteUrl );
	src.searchParams.set( 'wpog_preview', '1' );
	return (
		<div className={ `og-stage og-stage--${ device }` } ref={ stage }>
			{ ! ready && <div className="og-stage__wait"><Loading lines={ 3 } /></div> }
			<iframe ref={ frame } title={ __( 'Preview of your site', 'opengdpr' ) } src={ src.toString() } style={ { width, height: `${ 100 / scale }%`, transform: `scale(${ scale })` } } />
		</div>
	);
}

function Editor( { settings, textsData } ) {
	const [ panel, setPanel ] = useState( 'presets' );
	const [ view, setView ] = useState( 'banner' );
	const [ device, setDevice ] = useState( 'desktop' );
	const [ locale, setLocale ] = useState( textsData.locales[ 0 ] );
	const { draft, setDraft, dirty, saving, save, discard } = useDraft( { design: settings.values.design, texts: textsData.values }, async ( next, base ) => {
		const design = await post( '/settings/design', next.design );
		const texts = JSON.stringify( next.texts ) === JSON.stringify( base.texts ) ? next.texts : ( await post( '/texts', next.texts ) ).values;
		return { design, texts };
	} );
	const [ history, setHistory ] = useState( [] );
	const d = draft.design;

	const change = ( fn ) => {
		setHistory( ( list ) => [ ...list.slice( -49 ), draft ] );
		setDraft( fn( draft ) );
	};
	const setMany = ( map ) => change( ( all ) => ( { ...all, design: Object.entries( map ).reduce( ( acc, [ k, v ] ) => setIn( acc, k, v ), all.design ) } ) );
	const set = ( path, v ) => setMany( { [ path ]: v } );
	const undo = () => {
		setDraft( history[ history.length - 1 ] );
		setHistory( ( list ) => list.slice( 0, -1 ) );
	};
	const merge = ( base, over ) => Object.keys( over ).reduce( ( acc, k ) => ( { ...acc, [ k ]: over[ k ] && typeof over[ k ] === 'object' && ! Array.isArray( over[ k ] ) ? merge( acc[ k ] || {}, over[ k ] ) : over[ k ] } ), base );
	const matches = ( value, preset ) => Object.keys( preset ).every( ( k ) => ( preset[ k ] && typeof preset[ k ] === 'object' && ! Array.isArray( preset[ k ] ) ? matches( value[ k ] || {}, preset[ k ] ) : JSON.stringify( value[ k ] ) === JSON.stringify( preset[ k ] ) ) );
	const presetId = ( ( window.wpogAdmin.presets || [] ).find( ( p ) => matches( d, p.design ) ) || {} ).id;

	const open = ( p ) => {
		setPanel( p.id );
		setView( p.view );
	};
	const props = { d, set, setMany };

	return (
		<div className="og-ed">
			<nav className="og-ed__rail" aria-label={ __( 'What to change', 'opengdpr' ) }>
				{ panels.map( ( p ) => (
					<button key={ p.id } type="button" aria-current={ p.id === panel ? 'true' : undefined } onClick={ () => open( p ) }>
						<Icon name={ p.icon } size={ 22 } />
						<span>{ p.label }</span>
					</button>
				) ) }
			</nav>
			<div className="og-ed__panel">
				<h1>{ panels.find( ( p ) => p.id === panel ).label }</h1>
				{ panel === 'presets' && <StylePanel { ...props } presetId={ presetId } applyPreset={ ( p ) => change( ( all ) => ( { ...all, design: merge( all.design, p.design ) } ) ) } /> }
				{ panel === 'colors' && <Colors { ...props } /> }
				{ panel === 'banner' && <BannerPanel { ...props } /> }
				{ panel === 'preferences' && <PreferencesPanel { ...props } /> }
				{ panel === 'launcher' && <LauncherPanel { ...props } /> }
				{ panel === 'checkbox' && <CheckboxPanel { ...props } /> }
				{ panel === 'texts' && <TextsPanel texts={ draft.texts } catalog={ textsData.catalog } locales={ textsData.locales } locale={ locale } setLocale={ setLocale } setView={ setView } setText={ ( k, v ) => change( ( all ) => ( { ...all, texts: { ...all.texts, [ locale ]: { ...all.texts[ locale ], [ k ]: v } } } ) ) } /> }
				{ panel === 'css' && <Group><Area label={ __( 'Your CSS', 'opengdpr' ) } rows={ 18 } spellCheck={ false } className="og-input og-code" help={ __( 'Added after the plugin styles. Start selectors with .wpog-banner, .wpog-prefs, .wpog-launcher or .wpog-consent.', 'opengdpr' ) } value={ d.custom_css } onChange={ ( v ) => set( 'custom_css', v ) } /></Group> }
			</div>
			<div className="og-ed__view">
				<div className="og-ed__bar">
					<Choice label={ __( 'Show', 'opengdpr' ) } value={ view } onChange={ setView } options={ [ opt( 'banner', __( 'Banner', 'opengdpr' ) ), opt( 'preferences', __( 'Preferences', 'opengdpr' ) ), opt( 'launcher', __( 'Button', 'opengdpr' ) ), opt( 'embed', __( 'Blocked video', 'opengdpr' ) ), opt( 'checkbox', __( 'Boxes', 'opengdpr' ) ) ] } />
					<Choice label={ __( 'Screen', 'opengdpr' ) } value={ device } onChange={ setDevice } options={ [ opt( 'desktop', '', { icon: 'desktop', title: __( 'Computer', 'opengdpr' ) } ), opt( 'tablet', '', { icon: 'tablet', title: __( 'Tablet', 'opengdpr' ) } ), opt( 'phone', '', { icon: 'phone', title: __( 'Phone', 'opengdpr' ) } ) ] } />
					<Button kind="ghost" icon="undo" disabled={ ! history.length } onClick={ undo }>{ __( 'Undo', 'opengdpr' ) }</Button>
				</div>
				<Preview design={ d } texts={ draft.texts[ locale ] } view={ view } device={ device } />
			</div>
			<SaveBar { ...{ dirty, saving } } onSave={ save } onDiscard={ () => { discard(); setHistory( [] ); } } />
		</div>
	);
}

export function Design() {
	const state = useLoad( '/settings' );
	const texts = useLoad( '/texts' );
	return <Loaded state={ state }>{ ( settings ) => <Loaded state={ texts }>{ ( t ) => <Editor settings={ settings } textsData={ t } /> }</Loaded> }</Loaded>;
}
