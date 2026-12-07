/**
 * The learning area's Interactivity API store. Every action here enhances a plain form or link
 * that already works without JavaScript (templates/learning/*).
 *
 * - The outline opens as a drawer on narrow screens; `o` toggles it.
 * - `n` and `p` go to the next and previous item.
 * - Mark complete goes through REST, fills the station on the route and moves on.
 * - Quiz answers are kept in this browser while the attempt is open, and on the server every
 *   30 seconds and when the page is left, so a reload, a lost connection or another device does
 *   not lose them. Submitting with blank questions asks once first (an ordering question left
 *   in the order it was shown counts as blank), and the warning keeps up as answers change; a
 *   timed quiz submits itself when time runs out.
 * - Light or dark is remembered in this browser.
 */
import { store, getContext, getElement } from '@wordpress/interactivity';

import './learning.scss';

const DRAFT_PREFIX = 'publmsAttempt:';

/**
 * Whether a key press happened while typing.
 *
 * @param {KeyboardEvent} event Event.
 * @return {boolean} Typing.
 */
export function isTyping( event ) {
	const target = event.target;
	if ( ! target || ! target.tagName ) {
		return false;
	}
	return (
		[ 'INPUT', 'TEXTAREA', 'SELECT' ].includes( target.tagName ) ||
		target.isContentEditable === true
	);
}

/**
 * "m:ss" or "h:mm:ss".
 *
 * @param {number} seconds Seconds left.
 * @return {string} Clock text.
 */
export function formatClock( seconds ) {
	const s = Math.max( 0, Math.floor( seconds ) );
	const h = Math.floor( s / 3600 );
	const m = Math.floor( ( s % 3600 ) / 60 );
	const r = String( s % 60 ).padStart( 2, '0' );
	return h > 0
		? `${ h }:${ String( m ).padStart( 2, '0' ) }:${ r }`
		: `${ m }:${ r }`;
}

/**
 * The answers in a quiz form, as name/value pairs (checkboxes may repeat a name).
 *
 * @param {HTMLFormElement} form Form.
 * @return {Array<Array<string>>} Pairs.
 */
export function readAnswers( form ) {
	const pairs = [];
	new window.FormData( form ).forEach( ( value, name ) => {
		if ( name.startsWith( 'answers[' ) && typeof value === 'string' ) {
			pairs.push( [ name, value ] );
		}
	} );
	return pairs;
}

/**
 * Put saved answers back into a quiz form.
 *
 * @param {HTMLFormElement}      form  Form.
 * @param {Array<Array<string>>} pairs Pairs from readAnswers().
 */
export function writeAnswers( form, pairs ) {
	pairs.forEach( ( [ name, value ] ) => {
		const fields = Array.from(
			form.querySelectorAll( `[name="${ window.CSS.escape( name ) }"]` )
		);
		fields.forEach( ( field ) => {
			if (
				( field.type === 'radio' || field.type === 'checkbox' ) &&
				field.value === value
			) {
				field.checked = true;
			}
		} );
		// Text fields and selects: repeated names (ordering) take the saved values in order.
		const next = fields.find(
			( field ) =>
				field.type !== 'radio' &&
				field.type !== 'checkbox' &&
				! field.dataset.publmsRestored
		);
		if ( next ) {
			next.value = value;
			next.dataset.publmsRestored = '1';
		}
	} );
}

/**
 * Whether the student has done anything with an ordering question. Its lists start in the order
 * the items were shown, which can be sent as is, so that order alone is not an answer: the
 * question counts once a list was changed (even back again) or holds another order.
 *
 * @param {Element} question The question's element.
 * @return {boolean} Touched.
 */
export function orderingTouched( question ) {
	if ( question.dataset.publmsTouched === '1' ) {
		return true;
	}
	return Array.from( question.querySelectorAll( 'select' ) ).some(
		( select ) => {
			const options = Array.from( select.options );
			const first =
				options.find( ( option ) => option.defaultSelected ) ||
				options[ 0 ];
			return first ? select.value !== first.value : false;
		}
	);
}

/**
 * The numbers of the questions in a quiz form that have no answer yet.
 *
 * @param {HTMLFormElement} form Form.
 * @return {Array<string>} Question numbers, as shown.
 */
export function unanswered( form ) {
	return Array.from( form.querySelectorAll( '.publms-question' ) )
		.filter( ( question ) => {
			const fields = Array.from(
				question.querySelectorAll( 'input, select, textarea' )
			).filter( ( field ) => field.name.startsWith( 'answers[' ) );
			if ( fields.length === 0 ) {
				return false;
			}
			if ( question.classList.contains( 'publms-question--ordering' ) ) {
				return ! orderingTouched( question );
			}
			return ! fields.some( ( field ) =>
				field.type === 'radio' || field.type === 'checkbox'
					? field.checked
					: String( field.value ).trim() !== ''
			);
		} )
		.map( ( question ) => question.dataset.number );
}

/**
 * The warning about blank questions, or '' when every question has an answer.
 *
 * @param {Array<string>} blank Numbers of blank questions.
 * @param {Object}        words { unansweredOne, unansweredMany, and } from the quiz's context.
 * @return {string} Warning.
 */
export function warningText( blank, words ) {
	if ( blank.length === 0 ) {
		return '';
	}
	return (
		blank.length === 1 ? words.unansweredOne : words.unansweredMany
	).replace( '%s', listNumbers( blank, words.and ) );
}

/**
 * "2", "2 and 5", "2, 5 and 7".
 *
 * @param {Array<string>} numbers Numbers.
 * @param {string}        and     The word "and".
 * @return {string} List.
 */
export function listNumbers( numbers, and ) {
	if ( numbers.length < 2 ) {
		return numbers.join( '' );
	}
	return `${ numbers.slice( 0, -1 ).join( ', ' ) } ${ and } ${
		numbers[ numbers.length - 1 ]
	}`;
}

// The server copy of a draft: at most every 30 seconds, and when the page is left.
const SERVER_EVERY = 30000;
const serverSaved = {};

function saveOnServer( attempt, form, keepalive = false ) {
	if ( ! state.root || ! attempt || ! form ) {
		return;
	}
	serverSaved[ attempt ] = Date.now();
	window
		.fetch( `${ state.root }attempts/${ attempt }/draft`, {
			method: 'POST',
			credentials: 'same-origin',
			keepalive,
			headers: {
				'X-WP-Nonce': state.nonce,
				'Content-Type': 'application/json',
				Accept: 'application/json',
			},
			body: JSON.stringify( { answers: readAnswers( form ) } ),
		} )
		.catch( () => {} );
}

function isNarrow() {
	return window.matchMedia( '(max-width: 900px)' ).matches;
}

function storage() {
	try {
		return window.localStorage;
	} catch {
		return null;
	}
}

const { state, actions } = store( 'publms/learning', {
	state: {
		get doneText() {
			return state.doneLabel
				.replace( '%1$s', String( state.done ) )
				.replace( '%2$s', String( state.total ) );
		},
		get percentWidth() {
			return `${ state.percent }%`;
		},
		get outlineExpanded() {
			return isNarrow() ? state.outlineOpen : ! state.outlineCollapsed;
		},
	},
	actions: {
		toggleOutline() {
			// Narrow screens open a drawer; wide screens put the outline away for focus.
			state.touched = true;
			if ( isNarrow() ) {
				state.outlineOpen = ! state.outlineOpen;
				if ( state.outlineOpen ) {
					window.requestAnimationFrame( () => {
						document
							.querySelector(
								'#publms-outline [aria-current="page"], #publms-outline a'
							)
							?.focus();
					} );
				}
				return;
			}
			state.outlineCollapsed = ! state.outlineCollapsed;
			storage()?.setItem(
				'publmsOutline',
				state.outlineCollapsed ? 'collapsed' : 'open'
			);
		},
		toggleTheme() {
			const root = document.documentElement;
			const current =
				root.dataset.publmsTheme ||
				( window.matchMedia( '(prefers-color-scheme: dark)' ).matches
					? 'dark'
					: 'light' );
			const next = current === 'dark' ? 'light' : 'dark';
			root.dataset.publmsTheme = next;
			storage()?.setItem( 'publmsTheme', next );
		},
		keys( event ) {
			if (
				event.defaultPrevented ||
				event.altKey ||
				event.ctrlKey ||
				event.metaKey ||
				isTyping( event )
			) {
				return;
			}
			if ( event.key === 'Escape' && state.outlineOpen ) {
				state.outlineOpen = false;
				return;
			}
			if ( event.key === 'o' ) {
				actions.toggleOutline();
			} else if ( event.key === 'n' && state.nextUrl ) {
				window.location.assign( state.nextUrl );
			} else if ( event.key === 'p' && state.previousUrl ) {
				window.location.assign( state.previousUrl );
			}
		},
		*complete( event ) {
			event.preventDefault();
			const context = getContext();
			state.busy = true;
			state.error = '';
			try {
				const response = yield window.fetch(
					`${ state.root }items/${ context.item }/complete`,
					{
						method: 'POST',
						credentials: 'same-origin',
						headers: {
							'X-WP-Nonce': state.nonce,
							Accept: 'application/json',
						},
					}
				);
				const body = yield response.json();
				if ( ! response.ok ) {
					throw new Error( body?.message || response.statusText );
				}
				state.percent = body.percent;
				state.done = body.done;
				state.total = body.total;
				if ( ! state.completed.includes( context.item ) ) {
					state.completed = [ ...state.completed, context.item ];
				}
				if ( state.nextUrl ) {
					window.location.assign( state.nextUrl );
					return;
				}
				// The last item: reload so the page shows the completed course.
				window.location.reload();
			} catch ( error ) {
				state.error = error.message;
				state.busy = false;
			}
		},
		saveDraft( event ) {
			const { ref } = getElement();
			const context = getContext();
			const form = ref?.closest ? ref.closest( 'form' ) || ref : ref;
			if ( ! form || ! context.attempt ) {
				return;
			}
			// The student worked on this question (an ordering question then counts as answered).
			const question = event?.target?.closest?.( '.publms-question' );
			if ( question ) {
				question.dataset.publmsTouched = '1';
			}
			// A warning about blank questions keeps up with the answers, and goes once none is blank.
			if ( context.warning ) {
				context.warning = warningText( unanswered( form ), context );
			}
			storage()?.setItem(
				DRAFT_PREFIX + context.attempt,
				JSON.stringify( readAnswers( form ) )
			);
			if (
				Date.now() - ( serverSaved[ context.attempt ] || 0 ) >=
				SERVER_EVERY
			) {
				saveOnServer( context.attempt, form );
			}
		},
		submitQuiz( event ) {
			const context = getContext();
			const form = event?.target;
			// Questions left blank: say which, once, unless time ran out or the student confirmed.
			if ( form && ! form.dataset.publmsConfirmed ) {
				const blank = unanswered( form );
				if ( blank.length > 0 ) {
					event.preventDefault();
					context.warning = warningText( blank, context );
					form.querySelector(
						`#publms-question-${ blank[ 0 ] } input, #publms-question-${ blank[ 0 ] } textarea, #publms-question-${ blank[ 0 ] } select`
					)?.focus();
					return;
				}
			}
			state.busy = true;
			storage()?.removeItem( DRAFT_PREFIX + context.attempt );
		},
		confirmSubmit() {
			const { ref } = getElement();
			const form = ref?.closest( 'form' );
			if ( form ) {
				form.dataset.publmsConfirmed = '1';
				form.requestSubmit();
			}
		},
	},
	callbacks: {
		init() {
			state.enhanced = true;
			state.outlineCollapsed =
				storage()?.getItem( 'publmsOutline' ) === 'collapsed';
		},
		syncDone() {
			const context = getContext();
			context.done = state.completed.includes( context.id );
		},
		restoreDraft() {
			const { ref } = getElement();
			if ( ! ref ) {
				return;
			}
			const context = getContext();
			// Leaving the page keeps the answers on the server too.
			window.addEventListener( 'pagehide', () => {
				if ( ! state.busy ) {
					saveOnServer( context.attempt, ref, true );
				}
			} );
			const saved = storage()?.getItem( DRAFT_PREFIX + context.attempt );
			if ( ! saved ) {
				// Another browser or device: the server's copy.
				if ( Array.isArray( context.draft ) && context.draft.length ) {
					writeAnswers( ref, context.draft );
				}
				return;
			}
			try {
				writeAnswers( ref, JSON.parse( saved ) );
			} catch {
				storage()?.removeItem( DRAFT_PREFIX + context.attempt );
			}
		},
		timer() {
			const context = getContext();
			if ( ! context.timed ) {
				return;
			}
			const { ref } = getElement();
			const ends = Date.now() + context.remaining * 1000;
			const form = ref?.closest( 'form' );
			const tick = () => {
				const left = ( ends - Date.now() ) / 1000;
				context.clock = formatClock( left );
				if ( left <= 0 ) {
					window.clearInterval( id );
					// The server allows a short grace period; submit what is there.
					if ( form ) {
						form.dataset.publmsConfirmed = '1';
						form.requestSubmit();
					}
				}
			};
			const id = window.setInterval( tick, 1000 );
			tick();
			return () => window.clearInterval( id );
		},
	},
} );
