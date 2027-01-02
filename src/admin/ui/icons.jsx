import { h } from '../wp';

// 20px grid, 1.6 stroke.
const paths = {
	check: 'M4 10.5l4 4 8-9',
	alert: 'M10 6.5v4.5M10 14v.01M10 2.5l8 14.5H2z',
	info: 'M10 9v5M10 6v.01M10 2.5a7.5 7.5 0 100 15 7.5 7.5 0 000-15z',
	close: 'M5 5l10 10M15 5L5 15',
	plus: 'M10 4v12M4 10h12',
	down: 'M5 8l5 5 5-5',
	right: 'M8 5l5 5-5 5',
	left: 'M12 5l-5 5 5 5',
	drag: 'M7 5v.01M7 10v.01M7 15v.01M13 5v.01M13 10v.01M13 15v.01',
	external: 'M8 4H4v12h12v-4M11 4h5v5M16 4l-7 7',
	edit: 'M4 16l1-4 8-8 3 3-8 8zM11.5 5.5l3 3',
	trash: 'M4 6h12M8 6V4h4v2M6 6l1 10h6l1-10',
	copy: 'M7 7h9v9H7zM13 7V4H4v9h3',
	search: 'M9 3.5a5.5 5.5 0 100 11 5.5 5.5 0 000-11zM13 13l4 4',
	download: 'M10 3v9M6 9l4 4 4-4M4 16h12',
	upload: 'M10 13V4M6 7l4-4 4 4M4 16h12',
	link: 'M8.5 11.5l3-3M7 9l-2 2a2.8 2.8 0 004 4l2-2M13 11l2-2a2.8 2.8 0 00-4-4L9 7',
	eye: 'M2 10s3-5.5 8-5.5S18 10 18 10s-3 5.5-8 5.5S2 10 2 10zM10 7.7a2.3 2.3 0 100 4.6 2.3 2.3 0 000-4.6z',
	eyeoff: 'M3 3l14 14M8 5a8 8 0 012-.3c5 0 8 5.3 8 5.3a14 14 0 01-2.3 2.800M5 6.500A14 14 0 002 10s3 5.5 8 5.500a8 8 0 003-.6',
	desktop: 'M3 4h14v9H3zM7 16.500h6M10 13v3.5',
	tablet: 'M5 3h10v14H5zM10 14.700v.01',
	phone: 'M6.5 2.500h7v15h-7zM10 15v.01',
	palette: 'M10 3a7 7 0 100 14c1.5 0 1.5-1.3 1-2-.6-1 0-2 1.2-2H14a3 3 0 003-3c0-4-3-7-7-7zM7 8v.01M10 6.500v.01M13 8v.01M6.5 11.500v.01',
	layout: 'M3 4h14v12H3zM3 8h14M8 8v8',
	text: 'M4 5h12M10 5v11M7.5 16h5',
	sliders: 'M3 6h8M15 6h2M3 14h2M9 14h8M13 4v4M7 12v4',
	cookie: 'M10 3a7 7 0 107 7 3 3 0 01-3.5-3.500A3 3 0 0110 3zM7.5 9v.01M9 13v.01M13 12.500v.01',
	shield: 'M10 2.500l6 2.200v4.600c0 4-2.6 6.7-6 8.2-3.4-1.5-6-4.2-6-8.200V4.700z',
	form: 'M4 3h12v14H4zM7 7h6M7 10h6M7 13.500h3',
	doc: 'M5 2.500h7l3 3v12H5zM12 2.500v3h3M8 9.500h4M8 12.500h4',
	inbox: 'M3 11l2.5-7h9L17 11v5H3zM3 11h4l1 2h4l1-2h4',
	list: 'M7 5h10M7 10h10M7 15h10M3.5 5v.01M3.5 10v.01M3.5 15v.01',
	gear: 'M10 7.200a2.8 2.8 0 100 5.6 2.8 2.8 0 000-5.600zM10 2.500v2M10 15.500v2M2.5 10h2M15.5 10h2M4.7 4.700l1.4 1.400M13.9 13.900l1.4 1.400M15.3 4.700l-1.4 1.400M6.1 13.900l-1.4 1.4',
	scan: 'M3 7V3h4M13 3h4v4M17 13v4h-4M7 17H3v-4M3 10h14',
	undo: 'M7 5L3.5 8.5 7 12M4 8.500h7.500a4 4 0 010 8H8',
	refresh: 'M16 5v4h-4M4 15v-4h4M15.5 9A6 6 0 005 6.500M4.5 11A6 6 0 0015 13.5',
	cart: 'M2.5 3.500h2l2 9h8l2-6.500H5.200M8 16v.01M13.5 16v.01',
	mail: 'M3 5h14v10H3zM3 6l7 5 7-5',
	user: 'M10 10a3 3 0 100-6 3 3 0 000 6zM4 17c.5-3.5 3-5 6-5s5.5 1.5 6 5',
	code: 'M7 6l-4 4 4 4M13 6l4 4-4 4',
	globe: 'M10 2.500a7.5 7.5 0 100 15 7.5 7.5 0 000-15zM2.5 10h15M10 2.500c5 5 5 10 0 15M10 2.500c-5 5-5 10 0 15',
};

export const Icon = ( { name, size = 20 } ) => (
	<svg className="lbp-ui-icon" width={ size } height={ size } viewBox="0 0 20 20" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" focusable="false">
		<path d={ paths[ name ] || paths.info } />
	</svg>
);
