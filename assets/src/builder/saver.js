/**
 * A debounced saver that never loses an edit.
 *
 * Each change is merged into one pending patch ({ title } then { preview } becomes
 * { title, preview }), sent once the person pauses, and sent at once on flush() (when the
 * inspector closes or another item is selected). Nested settings objects merge too.
 *
 * @param {Function} send  Receives the merged patch.
 * @param {number}   delay Milliseconds to wait after the last change.
 * @return {{ queue: Function, flush: Function, cancel: Function, pending: Function }} Saver.
 */
export function createSaver( send, delay = 700 ) {
	let patch = null;
	let timer = null;

	const flush = () => {
		clearTimeout( timer );
		timer = null;
		if ( ! patch ) {
			return undefined;
		}
		const data = patch;
		patch = null;
		return send( data );
	};

	return {
		queue( changes ) {
			const next = { ...( patch || {} ) };
			Object.entries( changes ).forEach( ( [ key, value ] ) => {
				const isObject =
					value &&
					typeof value === 'object' &&
					! Array.isArray( value );
				next[ key ] =
					isObject && next[ key ] && typeof next[ key ] === 'object'
						? { ...next[ key ], ...value }
						: value;
			} );
			patch = next;
			clearTimeout( timer );
			timer = setTimeout( flush, delay );
		},
		flush,
		cancel() {
			clearTimeout( timer );
			timer = null;
			patch = null;
		},
		pending() {
			return patch;
		},
	};
}
