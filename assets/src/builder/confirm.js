/**
 * A yes/no question to the person, through the browser's own dialog. The one place the
 * builder uses it, so the lint exception lives here.
 *
 * @param {string} message Question.
 * @return {boolean} Whether they said yes.
 */
export function confirmAction( message ) {
	// eslint-disable-next-line no-alert
	return window.confirm( message );
}
