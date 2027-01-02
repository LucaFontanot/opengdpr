// The menu of WordPress is often longer than a page of ours. The style keeps the page in place while
// the menu scrolls; a page higher than the window must first show its end, so its height is needed.
export function stay() {
	const body = document.getElementById( 'wpbody' );
	if ( body && window.ResizeObserver ) {
		new window.ResizeObserver( () => document.body.style.setProperty( '--lbp-ui-high', body.offsetHeight + 'px' ) ).observe( body );
	}
}
