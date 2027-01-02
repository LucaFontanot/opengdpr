const apiFetch = window.wp.apiFetch;
const base = '/liberonda-privacy/v1';

const call = ( method ) => ( path, data ) => apiFetch( { path: base + path, method, data } );

export const get = ( path, params ) => {
	const clean = Object.entries( params || {} ).filter( ( [ , v ] ) => v !== '' && v !== undefined && v !== null );
	const query = new URLSearchParams( clean ).toString();
	return apiFetch( { path: base + path + ( query ? ( path.includes( '?' ) ? '&' : '?' ) + query : '' ) } );
};
export const post = call( 'POST' );
export const put = call( 'PUT' );
export const del = call( 'DELETE' );

// Address of a file download, authenticated by the REST nonce.
export const downloadUrl = ( path, params ) => {
	const url = new URL( window.liberondaPrivacyAdmin.rest + base.slice( 1 ) + path, window.location.href );
	Object.entries( params || {} ).forEach( ( [ k, v ] ) => v && url.searchParams.set( k, v ) );
	url.searchParams.set( '_wpnonce', window.liberondaPrivacyAdmin.nonce );
	return url.toString();
};
