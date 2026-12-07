/**
 * The front-end script for course pages, the catalogue and the plugin's pages. Small on
 * purpose: every control works without it; it only adds what HTML cannot do alone.
 */
import './main.scss';

document.documentElement.classList.add( 'publms-js' );

/**
 * Show and wire the "Print or save as PDF" buttons of certificates.
 *
 * @param {Document|Element} root Where to look.
 */
export function enablePrint( root = document ) {
	root.querySelectorAll( '[data-publms-print]' ).forEach( ( button ) => {
		button.hidden = false;
		button.addEventListener( 'click', () => window.print() );
	} );
	root.querySelectorAll( '[data-publms-print-hint]' ).forEach( ( hint ) => {
		hint.hidden = false;
	} );
}

/**
 * Apply catalogue filters and sorting as soon as a choice changes. Text fields apply when the
 * visitor presses Enter or leaves the field (the change event), not on every keystroke.
 *
 * @param {Document|Element} root Where to look.
 */
export function enableAutosubmit( root = document ) {
	root.querySelectorAll( 'form[data-publms-autosubmit]' ).forEach(
		( form ) => {
			form.addEventListener( 'change', () => {
				if ( typeof form.requestSubmit === 'function' ) {
					form.requestSubmit();
				} else {
					form.submit();
				}
			} );
		}
	);
}

/**
 * On narrow screens the filter panel starts closed, unless a filter is active.
 *
 * @param {Document|Element} root Where to look.
 */
export function collapseFilters( root = document ) {
	if ( ! window.matchMedia( '(max-width: 900px)' ).matches ) {
		return;
	}
	// The dashboards' menus fold into one line on phones.
	root.querySelectorAll( 'details[data-publms-collapse]' ).forEach(
		( details ) => {
			details.open = false;
		}
	);
	root.querySelectorAll( 'details[data-publms-filters]' ).forEach(
		( details ) => {
			const active = details.querySelector(
				'input:checked:not([value="0"]), input[type="search"]:not([value=""])'
			);
			if ( ! active ) {
				details.open = false;
			}
		}
	);
}

/**
 * Forms marked data-publms-once (placing an order) send once: the button turns busy, and further
 * clicks do nothing while the payment service answers.
 *
 * @param {Document|Element} root Where to look.
 */
export function submitOnce( root = document ) {
	root.querySelectorAll( 'form[data-publms-once]' ).forEach( ( form ) => {
		form.addEventListener( 'submit', ( event ) => {
			if ( form.dataset.publmsSent ) {
				event.preventDefault();
				return;
			}
			form.dataset.publmsSent = '1';
			const buttons = document.querySelectorAll(
				`button[form="${ form.id }"], #${ form.id } button[type="submit"]`
			);
			buttons.forEach( ( button ) => {
				button.setAttribute( 'aria-busy', 'true' );
				// Disable after the browser has read the form's data.
				window.setTimeout( () => {
					button.disabled = true;
				} );
			} );
		} );
	} );
}

/**
 * Fields marked data-publms-when="{name}" with data-publms-when-value="{value}" show only while the
 * field of that name has that value. Without this script they all show and the server ignores
 * answers that do not apply. A hidden field's inputs are disabled, so they are not sent and do not
 * block the form; data-publms-required puts back "required" while it shows. Hints that explain the
 * condition (data-publms-when-hint) are hidden, since the field then appears only when it applies.
 *
 * @param {Document|Element} root Where to look.
 */
export function conditionalFields( root = document ) {
	const fields = Array.from( root.querySelectorAll( '[data-publms-when]' ) );
	if ( ! fields.length ) {
		return;
	}
	const norm = ( value ) => String( value ).trim().toLowerCase();
	const valueOf = ( name ) => {
		let value = '';
		document.getElementsByName( name ).forEach( ( input ) => {
			if ( input.disabled ) {
				return;
			}
			if ( input.type === 'checkbox' || input.type === 'radio' ) {
				if ( input.checked ) {
					value = input.value;
				}
			} else {
				value = input.value;
			}
		} );
		return value;
	};
	const update = () => {
		// In document order: a field's condition only names fields above it.
		fields.forEach( ( field ) => {
			const show =
				norm( valueOf( field.dataset.publmsWhen ) ) ===
				norm( field.dataset.publmsWhenValue || '' );
			field.hidden = ! show;
			field
				.querySelectorAll( 'input, select, textarea' )
				.forEach( ( input ) => {
					input.disabled = ! show;
					const required =
						show && input.hasAttribute( 'data-publms-required' );
					input.required = required;
					if ( input.hasAttribute( 'data-publms-required' ) ) {
						if ( required ) {
							input.setAttribute( 'aria-required', 'true' );
						} else {
							input.removeAttribute( 'aria-required' );
						}
					}
				} );
		} );
	};
	root.querySelectorAll( '[data-publms-when-hint]' ).forEach( ( hint ) => {
		hint.hidden = true;
	} );
	document.addEventListener( 'input', update );
	document.addEventListener( 'change', update );
	update();
}

/**
 * Enter in the checkout's coupon field applies the coupon, as its Apply button does, instead of
 * placing the order (the form's default button). Without this script, a code left in the field
 * is applied first when the order form is sent, so the buyer still sees the new total.
 *
 * @param {Document|Element} root Where to look.
 */
export function couponEnter( root = document ) {
	root.querySelectorAll( 'input[data-publms-coupon]' ).forEach( ( input ) => {
		input.addEventListener( 'keydown', ( event ) => {
			if ( event.key !== 'Enter' ) {
				return;
			}
			const apply = root.querySelector( '[data-publms-coupon-apply]' );
			if ( apply ) {
				event.preventDefault();
				apply.click();
			}
		} );
	} );
}

function start() {
	enablePrint();
	enableAutosubmit();
	collapseFilters();
	submitOnce();
	conditionalFields();
	couponEnter();
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', start );
} else {
	start();
}
