/**
 * A yes/no question in the admin's own style, for the LMS screens (the course builder has its
 * own). It is a native modal dialog, drawn above everything, so it can be asked from inside an
 * open dialog (removing a group member) without closing it: a second @wordpress/components
 * Modal outside the first one's tree would dismiss the first.
 */
import { createRoot, useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button } from '@wordpress/components';

let count = 0;

/**
 * The dialog.
 *
 * @param {Object}   props               Props.
 * @param {string}   props.message       Question.
 * @param {string}   props.confirmLabel  Label of the button that says yes.
 * @param {boolean}  props.isDestructive Whether saying yes removes or undoes something.
 * @param {Function} props.onAnswer      Called with true or false.
 * @return {Element} Dialog.
 */
export function ConfirmDialog( {
	message,
	confirmLabel,
	isDestructive,
	onAnswer,
} ) {
	const ref = useRef();
	const id = useRef( `publms-confirm-${ ++count }` ).current;
	useEffect( () => {
		const dialog = ref.current;
		if ( ! dialog ) {
			return undefined;
		}
		if ( typeof dialog.showModal === 'function' ) {
			dialog.showModal();
		} else {
			dialog.setAttribute( 'open', '' );
		}
		// Escape says no.
		const cancel = ( event ) => {
			event.preventDefault();
			onAnswer( false );
		};
		dialog.addEventListener( 'cancel', cancel );
		return () => dialog.removeEventListener( 'cancel', cancel );
	}, [ onAnswer ] );
	return (
		<dialog
			ref={ ref }
			className="publms-confirm"
			aria-labelledby={ `${ id }-message` }
		>
			<p id={ `${ id }-message` } className="publms-confirm__message">
				{ message }
			</p>
			<div className="publms-confirm__actions">
				<Button variant="tertiary" onClick={ () => onAnswer( false ) }>
					{ __( 'Cancel', 'wpinterface-lms' ) }
				</Button>
				<Button
					variant="primary"
					isDestructive={ isDestructive }
					onClick={ () => onAnswer( true ) }
				>
					{ confirmLabel || __( 'Continue', 'wpinterface-lms' ) }
				</Button>
			</div>
		</dialog>
	);
}

/**
 * Ask a yes/no question.
 *
 * @param {string}  message                       Question.
 * @param {Object}  [options]                     Options.
 * @param {string}  [options.confirmLabel]        Label of the yes button ("Continue").
 * @param {boolean} [options.isDestructive=false] Whether yes removes or undoes something.
 * @return {Promise<boolean>} Whether they said yes.
 */
export function confirmAction( message, options = {} ) {
	return new Promise( ( resolve ) => {
		const node = document.createElement( 'div' );
		const returnTo = node.ownerDocument.activeElement;
		document.body.appendChild( node );
		const root = createRoot( node );
		let answered = false;
		const onAnswer = ( value ) => {
			if ( answered ) {
				return;
			}
			answered = true;
			root.unmount();
			node.remove();
			if ( returnTo && typeof returnTo.focus === 'function' ) {
				returnTo.focus();
			}
			resolve( value );
		};
		root.render(
			<ConfirmDialog
				message={ message }
				confirmLabel={ options.confirmLabel }
				isDestructive={ !! options.isDestructive }
				onAnswer={ onAnswer }
			/>
		);
	} );
}
