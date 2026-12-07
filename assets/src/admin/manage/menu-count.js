/**
 * The count beside an LMS screen in the admin menu ("Grading 3"), kept in step with the screen
 * so it does not wait for the next page load.
 */

/**
 * Set the count beside a screen's menu entry; 0 removes it.
 *
 * @param {string}   slug  Page slug, such as "publms-grading".
 * @param {number}   count What waits.
 * @param {Document} doc   Document (for tests).
 */
export function setMenuCount( slug, count, doc = document ) {
	const value = Math.max( 0, Number( count ) || 0 );
	doc.querySelectorAll( '#adminmenu a[href*="page="]' ).forEach( ( link ) => {
		const href = link.getAttribute( 'href' ) || '';
		const page = new URLSearchParams( href.split( '?' )[ 1 ] || '' ).get(
			'page'
		);
		if ( page !== slug ) {
			return;
		}
		let badge = link.querySelector( '.awaiting-mod' );
		if ( 0 === value ) {
			badge?.remove();
			return;
		}
		if ( ! badge ) {
			badge = doc.createElement( 'span' );
			const inner = doc.createElement( 'span' );
			inner.className = 'pending-count';
			badge.appendChild( inner );
			link.append( ' ', badge );
		}
		badge.className = `awaiting-mod count-${ value }`;
		const inner = badge.querySelector( '.pending-count' );
		if ( inner ) {
			inner.textContent = value.toLocaleString();
		}
	} );
}
