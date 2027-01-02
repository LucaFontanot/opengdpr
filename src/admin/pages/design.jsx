import { h, Fragment, useState, useEffect, useRef, __, sprintf } from '../wp';
import { Button, Choice, Select, Switch, Range, Color, Text, Area, Sortable, SaveBar, LabelInput, LocaleSwitch, Loaded, Icon, Check, Notice, contrast, Loading } from '../ui';
import { post } from '../api';
import { useLoad, useDraft, setIn } from '../hooks';

const opt = ( value, label, extra ) => ( { value, label, ...extra } );

const panels = [
	{ id: 'presets', icon: 'palette', label: __( 'Style', 'liberonda-privacy' ), view: 'banner' },
	{ id: 'colors', icon: 'sliders', label: __( 'Colours', 'liberonda-privacy' ), view: 'banner' },
	{ id: 'banner', icon: 'layout', label: __( 'Banner', 'liberonda-privacy' ), view: 'banner' },
	{ id: 'preferences', icon: 'list', label: __( 'Preferences', 'liberonda-privacy' ), view: 'preferences' },
	{ id: 'launcher', icon: 'cookie', label: __( 'Reopen button', 'liberonda-privacy' ), view: 'launcher' },
	{ id: 'checkbox', icon: 'form', label: __( 'Consent boxes', 'liberonda-privacy' ), view: 'checkbox' },
	{ id: 'texts', icon: 'text', label: __( 'Texts', 'liberonda-privacy' ), view: 'banner' },
	{ id: 'css', icon: 'code', label: __( 'Custom CSS', 'liberonda-privacy' ), view: 'banner' },
].filter( ( p ) => p.id !== 'css' || window.liberondaPrivacyAdmin.css );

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
	[ 'box', 'bottom-left', __( 'Bottom left', 'liberonda-privacy' ) ],
	[ 'box', 'bottom-right', __( 'Bottom right', 'liberonda-privacy' ) ],
	[ 'bar', 'bottom', __( 'Bottom bar', 'liberonda-privacy' ) ],
	[ 'modal', 'center', __( 'Centre', 'liberonda-privacy' ) ],
	[ 'bar', 'top', __( 'Top bar', 'liberonda-privacy' ) ],
	[ 'box', 'top-left', __( 'Top left', 'liberonda-privacy' ) ],
	[ 'box', 'top-right', __( 'Top right', 'liberonda-privacy' ) ],
];

const buttonNames = {
	accept: __( 'Accept all', 'liberonda-privacy' ),
	reject: __( 'Reject all', 'liberonda-privacy' ),
	customize: __( 'Customise', 'liberonda-privacy' ),
};
const linkNames = {
	cookie: __( 'Cookie policy', 'liberonda-privacy' ),
	privacy: __( 'Privacy policy', 'liberonda-privacy' ),
	terms: __( 'Terms and conditions', 'liberonda-privacy' ),
};
const categoryNames = {
	necessary: __( 'Technical', 'liberonda-privacy' ),
	functional: __( 'Features', 'liberonda-privacy' ),
	analytics: __( 'Statistics', 'liberonda-privacy' ),
	marketing: __( 'Marketing', 'liberonda-privacy' ),
};

const Group = ( { title, children } ) => (
	<div className="lbp-ui-ed__group">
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
		<button type="button" className={ 'lbp-ui-preset' + ( on ? ' is-on' : '' ) } aria-pressed={ on } onClick={ onPick }>
			<span className="lbp-ui-preset__stage">
				<span className="lbp-ui-preset__banner" style={ style } aria-hidden="true">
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
		return r < 4.5 ? sprintf( __( 'Hard to read on its background (contrast %s, at least 4.5 needed).', 'liberonda-privacy' ), r.toFixed( 1 ) ) : null;
	};
	const row = ( name, label, on, alpha ) => <Color key={ name } label={ label } value={ c[ name ] } alpha={ alpha } warning={ on && low( name, on ) } onChange={ ( v ) => set( `${ key }.${ name }`, v ) } />;
	return (
		<Fragment>
			<Group>
				<Choice label={ __( 'Appearance', 'liberonda-privacy' ) } value={ d.scheme } onChange={ ( v ) => { set( 'scheme', v ); setDark( v === 'dark' ); } } options={ [ opt( 'light', __( 'Light', 'liberonda-privacy' ) ), opt( 'dark', __( 'Dark', 'liberonda-privacy' ) ), opt( 'auto', __( 'Follow the visitor', 'liberonda-privacy' ) ) ] } />
				{ d.scheme === 'auto' && <Choice label={ __( 'Colours to edit', 'liberonda-privacy' ) } value={ dark ? 'd' : 'l' } onChange={ ( v ) => setDark( v === 'd' ) } options={ [ opt( 'l', __( 'Light version', 'liberonda-privacy' ) ), opt( 'd', __( 'Dark version', 'liberonda-privacy' ) ) ] } /> }
			</Group>
			<Group title={ __( 'Panel', 'liberonda-privacy' ) }>
				{ row( 'surface', __( 'Background', 'liberonda-privacy' ) ) }
				{ row( 'text', __( 'Text', 'liberonda-privacy' ), 'surface' ) }
				{ row( 'muted', __( 'Secondary text', 'liberonda-privacy' ), 'surface' ) }
				{ row( 'link', __( 'Links', 'liberonda-privacy' ), 'surface' ) }
				{ row( 'border', __( 'Borders', 'liberonda-privacy' ) ) }
			</Group>
			<Group title={ __( 'Accept and reject buttons', 'liberonda-privacy' ) }>
				<p className="lbp-ui-muted">{ __( 'These two always look the same. The law requires that refusing is as easy as accepting.', 'liberonda-privacy' ) }</p>
				{ row( 'button', __( 'Background', 'liberonda-privacy' ) ) }
				{ row( 'button_text', __( 'Text', 'liberonda-privacy' ), 'button' ) }
			</Group>
			<Group title={ __( 'Customise button', 'liberonda-privacy' ) }>
				{ row( 'button2', __( 'Background', 'liberonda-privacy' ) ) }
				{ row( 'button2_text', __( 'Text', 'liberonda-privacy' ), 'button2' ) }
			</Group>
			<Group title={ __( 'Switches and background', 'liberonda-privacy' ) }>
				{ row( 'toggle_on', __( 'Switch on', 'liberonda-privacy' ) ) }
				{ row( 'toggle_off', __( 'Switch off', 'liberonda-privacy' ) ) }
				{ row( 'overlay', __( 'Page cover', 'liberonda-privacy' ), null, true ) }
			</Group>
		</Fragment>
	);
}

function BannerPanel( { d, set, setMany } ) {
	const b = d.banner;
	const pickLogo = () => {
		const frame = window.wp.media( { title: __( 'Choose a logo', 'liberonda-privacy' ), library: { type: 'image' }, multiple: false } );
		frame.on( 'select', () => set( 'banner.logo', frame.state().get( 'selection' ).first().toJSON().url ) );
		frame.open();
	};
	return (
		<Fragment>
			<Group>
				<Choice
					tiles
					label={ __( 'Place on the page', 'liberonda-privacy' ) }
					value={ `${ b.layout }/${ b.position }` }
					onChange={ ( v ) => {
						const [ layout, position ] = v.split( '/' );
						setMany( { 'banner.layout': layout, 'banner.position': position } );
					} }
					options={ places.map( ( [ l, p, label ] ) => opt( `${ l }/${ p }`, label, { art: <Art layout={ l } position={ p } /> } ) ) }
				/>
				<Range label={ __( 'Width', 'liberonda-privacy' ) } min={ 280 } max={ 1400 } value={ b.width } onChange={ ( v ) => set( 'banner.width', v ) } />
				<Range label={ __( 'Distance from the edge', 'liberonda-privacy' ) } min={ 0 } max={ 80 } value={ b.offset } onChange={ ( v ) => set( 'banner.offset', v ) } />
			</Group>
			<Group title={ __( 'Buttons', 'liberonda-privacy' ) }>
				<Sortable label={ __( 'Button order', 'liberonda-privacy' ) } items={ b.button_order } onChange={ ( v ) => set( 'banner.button_order', v ) } render={ ( k ) => buttonNames[ k ] } />
				<Choice label={ __( 'Arrangement', 'liberonda-privacy' ) } value={ b.buttons } onChange={ ( v ) => set( 'banner.buttons', v ) } options={ [ opt( 'inline', __( 'In a row', 'liberonda-privacy' ) ), opt( 'stack', __( 'Stacked', 'liberonda-privacy' ) ), opt( 'grid', __( 'Two and one', 'liberonda-privacy' ) ) ] } />
				<Choice label={ __( 'Show “Customise” as', 'liberonda-privacy' ) } value={ b.customize_as } onChange={ ( v ) => set( 'banner.customize_as', v ) } options={ [ opt( 'button', __( 'Button', 'liberonda-privacy' ) ), opt( 'link', __( 'Link', 'liberonda-privacy' ) ) ] } />
			</Group>
			<Group title={ __( 'Content', 'liberonda-privacy' ) }>
				<Switch label={ __( 'Title', 'liberonda-privacy' ) } checked={ b.show_title } onChange={ ( v ) => set( 'banner.show_title', v ) } />
				<Switch label={ __( 'Categories in the banner', 'liberonda-privacy' ) } help={ __( 'Visitors can switch categories without opening the preferences.', 'liberonda-privacy' ) } checked={ b.show_categories } onChange={ ( v ) => set( 'banner.show_categories', v ) } />
				<Switch label={ __( 'Close button', 'liberonda-privacy' ) } help={ __( 'Closing means continuing without optional cookies. In Italy the button is expected, so keep it on.', 'liberonda-privacy' ) } checked={ b.show_close } onChange={ ( v ) => set( 'banner.show_close', v ) } />
				<Choice label={ __( 'Alignment', 'liberonda-privacy' ) } value={ b.align } onChange={ ( v ) => set( 'banner.align', v ) } options={ [ opt( 'left', __( 'Left', 'liberonda-privacy' ) ), opt( 'center', __( 'Centre', 'liberonda-privacy' ) ) ] } />
				<div className="lbp-ui-field">
					<span className="lbp-ui-ed__label">{ __( 'Links', 'liberonda-privacy' ) }</span>
					{ Object.keys( linkNames ).map( ( k ) => <Check key={ k } label={ linkNames[ k ] } checked={ b.links.includes( k ) } onChange={ ( on ) => set( 'banner.links', on ? [ ...b.links, k ] : b.links.filter( ( l ) => l !== k ) ) } /> ) }
				</div>
				<div className="lbp-ui-field">
					<span className="lbp-ui-ed__label">{ __( 'Logo', 'liberonda-privacy' ) }</span>
					<div className="lbp-ui-row">
						{ b.logo && <img className="lbp-ui-ed__logo" src={ b.logo } alt="" /> }
						<Button small onClick={ pickLogo }>{ b.logo ? __( 'Change', 'liberonda-privacy' ) : __( 'Choose image', 'liberonda-privacy' ) }</Button>
						{ b.logo && <Button small kind="ghost" onClick={ () => set( 'banner.logo', '' ) }>{ __( 'Remove', 'liberonda-privacy' ) }</Button> }
					</div>
				</div>
				{ b.logo && <Range label={ __( 'Logo width', 'liberonda-privacy' ) } min={ 24 } max={ 320 } value={ b.logo_width } onChange={ ( v ) => set( 'banner.logo_width', v ) } /> }
			</Group>
			<Group title={ __( 'Effects', 'liberonda-privacy' ) }>
				<Choice label={ __( 'Entrance', 'liberonda-privacy' ) } value={ b.animation } onChange={ ( v ) => set( 'banner.animation', v ) } options={ [ opt( 'none', __( 'None', 'liberonda-privacy' ) ), opt( 'fade', __( 'Fade', 'liberonda-privacy' ) ), opt( 'slide', __( 'Slide', 'liberonda-privacy' ) ), opt( 'scale', __( 'Grow', 'liberonda-privacy' ) ) ] } />
				<Switch label={ __( 'Cover the page behind the banner', 'liberonda-privacy' ) } checked={ b.overlay } onChange={ ( v ) => set( 'banner.overlay', v ) } />
				<Switch label={ __( 'Blur the page behind', 'liberonda-privacy' ) } checked={ b.blur } onChange={ ( v ) => set( 'banner.blur', v ) } />
			</Group>
		</Fragment>
	);
}

function StylePanel( { d, set, applyPreset, presetId } ) {
	const presets = window.liberondaPrivacyAdmin.presets || [];
	return (
		<Fragment>
			<Group>
				<div className="lbp-ui-presets">
					{ presets.map( ( p ) => <PresetCard key={ p.id } preset={ p } on={ presetId === p.id } onPick={ () => applyPreset( p ) } /> ) }
				</div>
			</Group>
			<Group title={ __( 'Lettering', 'liberonda-privacy' ) }>
				<Select label={ __( 'Font', 'liberonda-privacy' ) } inline value={ d.type.family } onChange={ ( v ) => set( 'type.family', v ) } options={ [ opt( 'inherit', __( 'Same as the site', 'liberonda-privacy' ) ), opt( 'system', __( 'Device font', 'liberonda-privacy' ) ), opt( 'rounded', __( 'Rounded', 'liberonda-privacy' ) ), opt( 'serif', __( 'With serifs', 'liberonda-privacy' ) ), opt( 'custom', __( 'Another font', 'liberonda-privacy' ) ) ] } />
				{ d.type.family === 'custom' && <Text label={ __( 'Font name', 'liberonda-privacy' ) } help={ __( 'The font must already be loaded by your theme.', 'liberonda-privacy' ) } value={ d.type.custom } onChange={ ( v ) => set( 'type.custom', v ) } /> }
				<Range label={ __( 'Text size', 'liberonda-privacy' ) } min={ 12 } max={ 22 } value={ d.type.size } onChange={ ( v ) => set( 'type.size', v ) } />
				<Range label={ __( 'Title size', 'liberonda-privacy' ) } min={ 14 } max={ 36 } value={ d.type.title_size } onChange={ ( v ) => set( 'type.title_size', v ) } />
				<Select label={ __( 'Title weight', 'liberonda-privacy' ) } inline value={ d.type.title_weight } onChange={ ( v ) => set( 'type.title_weight', v ) } options={ [ opt( '400', __( 'Regular', 'liberonda-privacy' ) ), opt( '500', __( 'Medium', 'liberonda-privacy' ) ), opt( '600', __( 'Semibold', 'liberonda-privacy' ) ), opt( '700', __( 'Bold', 'liberonda-privacy' ) ), opt( '800', __( 'Extra bold', 'liberonda-privacy' ) ) ] } />
			</Group>
			<Group title={ __( 'Shape', 'liberonda-privacy' ) }>
				<Range label={ __( 'Panel corners', 'liberonda-privacy' ) } min={ 0 } max={ 40 } value={ d.shape.radius } onChange={ ( v ) => set( 'shape.radius', v ) } />
				<Range label={ __( 'Button corners', 'liberonda-privacy' ) } min={ 0 } max={ 40 } value={ d.shape.button_radius } onChange={ ( v ) => set( 'shape.button_radius', v ) } />
				<Range label={ __( 'Border', 'liberonda-privacy' ) } min={ 0 } max={ 6 } value={ d.shape.border } onChange={ ( v ) => set( 'shape.border', v ) } />
				<Choice label={ __( 'Shadow', 'liberonda-privacy' ) } value={ d.shape.shadow } onChange={ ( v ) => set( 'shape.shadow', v ) } options={ [ opt( 'none', __( 'None', 'liberonda-privacy' ) ), opt( 'soft', __( 'Soft', 'liberonda-privacy' ) ), opt( 'strong', __( 'Deep', 'liberonda-privacy' ) ), opt( 'hard', __( 'Sharp', 'liberonda-privacy' ) ) ] } />
				<Choice label={ __( 'Spacing', 'liberonda-privacy' ) } value={ d.shape.spacing } onChange={ ( v ) => set( 'shape.spacing', v ) } options={ [ opt( 'compact', __( 'Tight', 'liberonda-privacy' ) ), opt( 'regular', __( 'Normal', 'liberonda-privacy' ) ), opt( 'roomy', __( 'Airy', 'liberonda-privacy' ) ) ] } />
			</Group>
		</Fragment>
	);
}

const PreferencesPanel = ( { d, set } ) => (
	<Fragment>
		<Group>
			<Choice label={ __( 'Opens as', 'liberonda-privacy' ) } value={ d.preferences.layout } onChange={ ( v ) => set( 'preferences.layout', v ) } options={ [ opt( 'modal', __( 'Window', 'liberonda-privacy' ) ), opt( 'drawer-left', __( 'Left side', 'liberonda-privacy' ) ), opt( 'drawer-right', __( 'Right side', 'liberonda-privacy' ) ), opt( 'sheet', __( 'From below', 'liberonda-privacy' ) ) ] } />
			<Range label={ __( 'Width', 'liberonda-privacy' ) } min={ 320 } max={ 1200 } value={ d.preferences.width } onChange={ ( v ) => set( 'preferences.width', v ) } />
			<Choice label={ __( 'Controls', 'liberonda-privacy' ) } value={ d.preferences.toggle } onChange={ ( v ) => set( 'preferences.toggle', v ) } options={ [ opt( 'switch', __( 'Switches', 'liberonda-privacy' ) ), opt( 'checkbox', __( 'Tick boxes', 'liberonda-privacy' ) ) ] } />
		</Group>
		<Group title={ __( 'Order of the categories', 'liberonda-privacy' ) }>
			<Sortable label={ __( 'Order of the categories', 'liberonda-privacy' ) } items={ d.preferences.order } onChange={ ( v ) => set( 'preferences.order', v ) } render={ ( k ) => categoryNames[ k ] } />
		</Group>
		<Group title={ __( 'Detail', 'liberonda-privacy' ) }>
			<Switch label={ __( 'List the services', 'liberonda-privacy' ) } help={ __( 'Visitors can allow or refuse each service on its own.', 'liberonda-privacy' ) } checked={ d.preferences.show_services } onChange={ ( v ) => set( 'preferences.show_services', v ) } />
			<Switch label={ __( 'List the single cookies', 'liberonda-privacy' ) } checked={ d.preferences.show_cookies } onChange={ ( v ) => set( 'preferences.show_cookies', v ) } />
		</Group>
	</Fragment>
);

const LauncherPanel = ( { d, set } ) => {
	const l = d.launcher;
	return (
		<Group>
			<p className="lbp-ui-muted">{ __( 'Visitors must be able to change their mind at any time. This button stays on every page after they have chosen.', 'liberonda-privacy' ) }</p>
			<Choice label={ __( 'Look', 'liberonda-privacy' ) } value={ l.style } onChange={ ( v ) => set( 'launcher.style', v ) } options={ [ opt( 'icon', __( 'Icon', 'liberonda-privacy' ) ), opt( 'text', __( 'Text', 'liberonda-privacy' ) ), opt( 'icon_text', __( 'Both', 'liberonda-privacy' ) ), opt( 'hidden', __( 'Hidden', 'liberonda-privacy' ) ) ] } />
			{ l.style === 'hidden' ? (
				<Notice tone="warn">{ __( 'Add a link to #lbp-settings in your footer or menu, for example “Review your cookie choices”.', 'liberonda-privacy' ) }</Notice>
			) : (
				<Fragment>
					{ l.style !== 'text' && <Select label={ __( 'Icon', 'liberonda-privacy' ) } inline value={ l.icon } onChange={ ( v ) => set( 'launcher.icon', v ) } options={ [ opt( 'cookie', __( 'Cookie', 'liberonda-privacy' ) ), opt( 'shield', __( 'Shield', 'liberonda-privacy' ) ), opt( 'sliders', __( 'Sliders', 'liberonda-privacy' ) ), opt( 'lock', __( 'Lock', 'liberonda-privacy' ) ), opt( 'fingerprint', __( 'Fingerprint', 'liberonda-privacy' ) ) ] } /> }
					<Select label={ __( 'Place', 'liberonda-privacy' ) } inline value={ l.position } onChange={ ( v ) => set( 'launcher.position', v ) } options={ [ opt( 'bottom-left', __( 'Bottom left', 'liberonda-privacy' ) ), opt( 'bottom-right', __( 'Bottom right', 'liberonda-privacy' ) ), opt( 'middle-left', __( 'Middle left', 'liberonda-privacy' ) ), opt( 'middle-right', __( 'Middle right', 'liberonda-privacy' ) ) ] } />
					<Range label={ __( 'Size', 'liberonda-privacy' ) } min={ 32 } max={ 80 } value={ l.size } onChange={ ( v ) => set( 'launcher.size', v ) } />
					<Range label={ __( 'From the side', 'liberonda-privacy' ) } min={ 0 } max={ 200 } value={ l.offset_x } onChange={ ( v ) => set( 'launcher.offset_x', v ) } />
					<Range label={ __( 'From the bottom', 'liberonda-privacy' ) } min={ 0 } max={ 300 } value={ l.offset_y } onChange={ ( v ) => set( 'launcher.offset_y', v ) } />
				</Fragment>
			) }
		</Group>
	);
};

const CheckboxPanel = ( { d, set } ) => (
	<Group>
		<p className="lbp-ui-muted">{ __( 'How consent boxes look on forms, registration and checkout.', 'liberonda-privacy' ) }</p>
		<Choice label={ __( 'Follow', 'liberonda-privacy' ) } value={ d.checkbox.style } onChange={ ( v ) => set( 'checkbox.style', v ) } options={ [ opt( 'theme', __( 'The theme', 'liberonda-privacy' ) ), opt( 'plugin', __( 'The banner style', 'liberonda-privacy' ) ) ] } />
		<Choice label={ __( 'Frame', 'liberonda-privacy' ) } value={ d.checkbox.box } onChange={ ( v ) => set( 'checkbox.box', v ) } options={ [ opt( 'none', __( 'None', 'liberonda-privacy' ) ), opt( 'outline', __( 'Outline', 'liberonda-privacy' ) ), opt( 'filled', __( 'Filled', 'liberonda-privacy' ) ) ] } />
		<Range label={ __( 'Box size', 'liberonda-privacy' ) } min={ 14 } max={ 32 } value={ d.checkbox.size } onChange={ ( v ) => set( 'checkbox.size', v ) } />
		<Range label={ __( 'Space between boxes', 'liberonda-privacy' ) } min={ 0 } max={ 40 } value={ d.checkbox.gap } onChange={ ( v ) => set( 'checkbox.gap', v ) } />
		<Range label={ __( 'Text size', 'liberonda-privacy' ) } zero={ __( 'theme', 'liberonda-privacy' ) } min={ 0 } max={ 24 } value={ d.checkbox.font } onChange={ ( v ) => set( 'checkbox.font', v ) } />
	</Group>
);

const sectionNames = {
	banner: __( 'Banner', 'liberonda-privacy' ),
	preferences: __( 'Preferences', 'liberonda-privacy' ),
	categories: __( 'Categories', 'liberonda-privacy' ),
	launcher: __( 'Reopen button', 'liberonda-privacy' ),
	embeds: __( 'Blocked content', 'liberonda-privacy' ),
	forms: __( 'Forms', 'liberonda-privacy' ),
	requests: __( 'Privacy request form', 'liberonda-privacy' ),
	withdrawal: __( 'Withdrawal form', 'liberonda-privacy' ),
	account: __( 'Customer account', 'liberonda-privacy' ),
	request_emails: __( 'E-mails to customers', 'liberonda-privacy' ),
	optout: __( 'Do not sell or share', 'liberonda-privacy' ),
	tcf: __( 'IAB Europe window', 'liberonda-privacy' ),
};
const sectionView = { preferences: 'preferences', categories: 'preferences', launcher: 'launcher', embeds: 'embed', forms: 'checkbox' };

function TextsPanel( { texts, catalog, locales, locale, setLocale, setText, setView } ) {
	const [ section, setSection ] = useState( 'banner' );
	const keys = Object.keys( catalog ).filter( ( k ) => catalog[ k ].section === section );
	return (
		<Group>
			<LocaleSwitch locales={ locales } value={ locale } onChange={ setLocale } />
			<Select label={ __( 'Part', 'liberonda-privacy' ) } inline value={ section } onChange={ ( v ) => { setSection( v ); setView( sectionView[ v ] || 'banner' ); } } options={ Object.keys( sectionNames ).map( ( k ) => opt( k, sectionNames[ k ] ) ) } />
			{ keys.map( ( k ) => {
				const value = texts[ locale ][ k ] || '';
				// eslint-disable-next-line @wordpress/i18n-no-variables -- labels are extracted from the PHP catalogue.
				const props = { label: __( catalog[ k ].label, 'liberonda-privacy' ), value, onChange: ( v ) => setText( k, v ) };
				return k === 'banner_message' ? <LabelInput key={ k } { ...props } rows={ 7 } /> : value.length > 60 ? <Area key={ k } { ...props } rows={ 4 } /> : <Text key={ k } { ...props } />;
			} ) }
			<p className="lbp-ui-muted">{ __( 'Empty a field to go back to the original text.', 'liberonda-privacy' ) }</p>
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
			if ( e.origin === window.location.origin && e.source === frame.current?.contentWindow && e.data?.type === 'liberonda_privacy:ready' ) {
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
			frame.current.contentWindow.postMessage( { type: 'liberonda_privacy:design', design, texts, view }, window.location.origin );
		}
	}, [ ready, design, texts, view ] );

	const src = new URL( url || window.liberondaPrivacyAdmin.siteUrl );
	src.searchParams.set( 'liberonda_privacy_preview', '1' );
	return (
		<div className={ `lbp-ui-stage lbp-ui-stage--${ device }` } ref={ stage }>
			{ ! ready && <div className="lbp-ui-stage__wait"><Loading lines={ 3 } /></div> }
			<iframe ref={ frame } title={ __( 'Preview of your site', 'liberonda-privacy' ) } src={ src.toString() } style={ { width, height: `${ 100 / scale }%`, transform: `scale(${ scale })` } } />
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
	const presetId = ( ( window.liberondaPrivacyAdmin.presets || [] ).find( ( p ) => matches( d, p.design ) ) || {} ).id;

	const open = ( p ) => {
		setPanel( p.id );
		setView( p.view );
	};
	const props = { d, set, setMany };

	return (
		<div className="lbp-ui-ed">
			<nav className="lbp-ui-ed__rail" aria-label={ __( 'What to change', 'liberonda-privacy' ) }>
				{ panels.map( ( p ) => (
					<button key={ p.id } type="button" aria-current={ p.id === panel ? 'true' : undefined } onClick={ () => open( p ) }>
						<Icon name={ p.icon } size={ 22 } />
						<span>{ p.label }</span>
					</button>
				) ) }
			</nav>
			<div className="lbp-ui-ed__panel">
				<h1>{ panels.find( ( p ) => p.id === panel ).label }</h1>
				{ panel === 'presets' && <StylePanel { ...props } presetId={ presetId } applyPreset={ ( p ) => change( ( all ) => ( { ...all, design: merge( all.design, p.design ) } ) ) } /> }
				{ panel === 'colors' && <Colors { ...props } /> }
				{ panel === 'banner' && <BannerPanel { ...props } /> }
				{ panel === 'preferences' && <PreferencesPanel { ...props } /> }
				{ panel === 'launcher' && <LauncherPanel { ...props } /> }
				{ panel === 'checkbox' && <CheckboxPanel { ...props } /> }
				{ panel === 'texts' && <TextsPanel texts={ draft.texts } catalog={ textsData.catalog } locales={ textsData.locales } locale={ locale } setLocale={ setLocale } setView={ setView } setText={ ( k, v ) => change( ( all ) => ( { ...all, texts: { ...all.texts, [ locale ]: { ...all.texts[ locale ], [ k ]: v } } } ) ) } /> }
				{ panel === 'css' && <Group><Area label={ __( 'Your CSS', 'liberonda-privacy' ) } rows={ 18 } spellCheck={ false } className="lbp-ui-input lbp-ui-code" help={ __( 'Added after the plugin styles. Start selectors with .lbp-banner, .lbp-prefs, .lbp-launcher or .lbp-consent.', 'liberonda-privacy' ) } value={ d.custom_css } onChange={ ( v ) => set( 'custom_css', v ) } /></Group> }
			</div>
			<div className="lbp-ui-ed__view">
				<div className="lbp-ui-ed__bar">
					<Choice label={ __( 'Show', 'liberonda-privacy' ) } value={ view } onChange={ setView } options={ [ opt( 'banner', __( 'Banner', 'liberonda-privacy' ) ), opt( 'preferences', __( 'Preferences', 'liberonda-privacy' ) ), opt( 'launcher', __( 'Button', 'liberonda-privacy' ) ), opt( 'embed', __( 'Blocked video', 'liberonda-privacy' ) ), opt( 'checkbox', __( 'Boxes', 'liberonda-privacy' ) ) ] } />
					<Choice label={ __( 'Screen', 'liberonda-privacy' ) } value={ device } onChange={ setDevice } options={ [ opt( 'desktop', '', { icon: 'desktop', title: __( 'Computer', 'liberonda-privacy' ) } ), opt( 'tablet', '', { icon: 'tablet', title: __( 'Tablet', 'liberonda-privacy' ) } ), opt( 'phone', '', { icon: 'phone', title: __( 'Phone', 'liberonda-privacy' ) } ) ] } />
					<Button kind="ghost" icon="undo" disabled={ ! history.length } onClick={ undo }>{ __( 'Undo', 'liberonda-privacy' ) }</Button>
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
