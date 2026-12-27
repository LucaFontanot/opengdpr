// Open a page of the site in a hidden frame and wait for the report of the
// script inside it. Resolves with null when nothing arrives in time.
export const readFrame = ( holder, { src, token, type = 'wpog-scan', name = '', title, wait = 25000 }, stop ) => new Promise( ( resolve ) => {
	const frame = document.createElement( 'iframe' );
	const origin = new URL( src ).origin;
	let timer = 0;
	const end = ( report ) => {
		window.clearTimeout( timer );
		window.removeEventListener( 'message', onMessage );
		stop.current = null;
		frame.remove();
		resolve( report );
	};
	const onMessage = ( e ) => {
		if ( e.source === frame.contentWindow && e.origin === origin && e.data && e.data.type === type && e.data.token === token ) {
			end( e.data );
		}
	};
	stop.current = () => end( null );
	timer = window.setTimeout( () => end( null ), wait );
	window.addEventListener( 'message', onMessage );
	// Pages must not be able to replace this window.
	frame.setAttribute( 'sandbox', 'allow-scripts allow-same-origin allow-forms' );
	frame.title = title;
	frame.tabIndex = -1;
	frame.name = name;
	frame.src = src;
	holder.appendChild( frame );
} );
