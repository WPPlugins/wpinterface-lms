/**
 * Browser events for analytics (adoption plan I12). When a page follows an enrollment or a paid
 * order, it fires `publms:enrolled` or `publms:purchase` on `document`, with the course or the
 * order's value and currency. If the site already has a `window.dataLayer` (Google Tag Manager
 * and the like), the same event is pushed there too. Nothing is loaded from anywhere else, and
 * no personal details are sent: only ids, a value and a currency.
 */

/**
 * Fire the queued events once each (a reload does not repeat them).
 *
 * @param {Array<Object>} events Events: { id, name, detail }.
 * @param {Object}        win    Window.
 * @return {number} Events fired.
 */
export function fireEvents( events, win = window ) {
	let fired = 0;
	( Array.isArray( events ) ? events : [] ).forEach( ( event ) => {
		const key = `publmsEvent:${ event.id }`;
		try {
			if ( win.sessionStorage.getItem( key ) ) {
				return;
			}
			win.sessionStorage.setItem( key, '1' );
		} catch {
			// Storage blocked: fire anyway.
		}
		win.document.dispatchEvent(
			new win.CustomEvent( `publms:${ event.name }`, {
				detail: event.detail,
			} )
		);
		if ( Array.isArray( win.dataLayer ) ) {
			win.dataLayer.push( {
				event: `publms_${ event.name }`,
				...event.detail,
			} );
		}
		fired++;
	} );
	return fired;
}

if ( typeof window !== 'undefined' && window.publmsEvents ) {
	fireEvents( window.publmsEvents );
	// The marker in the address has done its job.
	try {
		const url = new window.URL( window.location.href );
		if ( url.searchParams.has( 'publms_event' ) ) {
			url.searchParams.delete( 'publms_event' );
			url.searchParams.delete( 'publms_course' );
			window.history.replaceState( null, '', url.toString() );
		}
	} catch {
		// An old browser: leave the address as it is.
	}
}
