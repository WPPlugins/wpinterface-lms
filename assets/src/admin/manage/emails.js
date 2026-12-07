/**
 * LMS → Emails (plan G2): every email the LMS sends, each on or off, with wording staff can
 * rewrite using placeholders, a live preview and a test send. Below it, the site's own emails
 * (adoption plan R8): sent when something happens, to whom the site chooses. No tabs.
 */
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import { decodeEntities } from '@wordpress/html-entities';
import {
	Button,
	Card,
	CardBody,
	Modal,
	SelectControl,
	Spinner,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';

import { confirmAction } from './confirm';
import { NS, NoticeBar, act, useCourseElements } from './shared';

function Editor( { email, onClose, onSaved } ) {
	const [ wording, setWording ] = useState( email.wording );
	const [ preview, setPreview ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const set = ( key ) => ( value ) =>
		setWording( { ...wording, [ key ]: value } );

	// Refresh the preview a moment after typing stops.
	useEffect( () => {
		const timer = window.setTimeout( () => {
			apiFetch( {
				path: `${ NS }/emails/${ email.key }/preview`,
				method: 'POST',
				data: wording,
			} )
				.then( setPreview )
				.catch( () => {} );
		}, 400 );
		return () => window.clearTimeout( timer );
	}, [ wording, email.key ] );

	const save = async () => {
		setBusy( true );
		const result = await act(
			{
				path: `${ NS }/emails/${ email.key }`,
				method: 'PUT',
				data: wording,
			},
			setNotice
		);
		setBusy( false );
		if ( result ) {
			onSaved( result );
		}
	};
	const test = () =>
		act(
			{ path: `${ NS }/emails/${ email.key }/test`, method: 'POST' },
			setNotice,
			__(
				'Test email sent to your address (with the saved wording).',
				'wpinterface-lms'
			)
		);
	const reset = async () => {
		if (
			! ( await confirmAction(
				__(
					'Go back to the built-in email? Your wording is removed.',
					'wpinterface-lms'
				)
			) )
		) {
			return;
		}
		const result = await act(
			{ path: `${ NS }/emails/${ email.key }`, method: 'DELETE' },
			setNotice
		);
		if ( result ) {
			onSaved( result );
		}
	};

	return (
		<Modal title={ email.label } onRequestClose={ onClose } size="large">
			<div className="publms-email-editor">
				<div className="publms-email-editor__form">
					<NoticeBar
						notice={ notice }
						onRemove={ () => setNotice( null ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Subject', 'wpinterface-lms' ) }
						value={ wording.subject }
						onChange={ set( 'subject' ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Heading', 'wpinterface-lms' ) }
						value={ wording.heading }
						onChange={ set( 'heading' ) }
					/>
					<TextareaControl
						__nextHasNoMarginBottom
						label={ __( 'Text', 'wpinterface-lms' ) }
						rows={ 8 }
						value={ wording.body }
						onChange={ set( 'body' ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Button', 'wpinterface-lms' ) }
						help={ __(
							'Leave empty for no button. It links to the email’s main page.',
							'wpinterface-lms'
						) }
						value={ wording.button }
						onChange={ set( 'button' ) }
					/>
					<div className="publms-email-editor__tags">
						<p className="publms-muted">
							{ __(
								'Insert details with these placeholders:',
								'wpinterface-lms'
							) }
						</p>
						<ul>
							{ Object.entries( email.placeholders ).map(
								( [ key, label ] ) => (
									<li key={ key }>
										<code>{ `{${ key }}` }</code> { label }
									</li>
								)
							) }
						</ul>
					</div>
					<div className="publms-modal-form__actions">
						<Button
							variant="primary"
							isBusy={ busy }
							disabled={
								busy || ! wording.subject || ! wording.body
							}
							onClick={ save }
						>
							{ __( 'Save email', 'wpinterface-lms' ) }
						</Button>
						<Button variant="secondary" onClick={ test }>
							{ __( 'Send me a test', 'wpinterface-lms' ) }
						</Button>
						{ email.custom && (
							<Button
								variant="link"
								isDestructive
								onClick={ reset }
							>
								{ __(
									'Use the built-in email',
									'wpinterface-lms'
								) }
							</Button>
						) }
					</div>
				</div>
				<div className="publms-email-editor__preview">
					<p className="publms-email-editor__subject">
						{ preview
							? sprintf(
									/* translators: %s: email subject. */
									__( 'Subject: %s', 'wpinterface-lms' ),
									preview.subject
								)
							: '' }
					</p>
					{ preview ? (
						<iframe
							title={ __( 'Email preview', 'wpinterface-lms' ) }
							sandbox=""
							srcDoc={ preview.html }
						/>
					) : (
						<Spinner />
					) }
				</div>
			</div>
		</Modal>
	);
}

/**
 * The editor of one of the site's own emails.
 *
 * @param {Object}   props         Props.
 * @param {Object}   props.email   The email (empty for a new one).
 * @param {Object}   props.meta    Events and recipients.
 * @param {Function} props.onClose Close.
 * @param {Function} props.onSaved Receives the new list.
 * @return {Element} Modal.
 */
function CustomEditor( { email, meta, onClose, onSaved } ) {
	const [ draft, setDraft ] = useState( email );
	const [ preview, setPreview ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const [ categories, setCategories ] = useState( [] );
	const courses = useCourseElements();
	const set = ( key ) => ( value ) =>
		setDraft( { ...draft, [ key ]: value } );
	const event = meta.events.find( ( e ) => e.value === draft.event );

	useEffect( () => {
		apiFetch( {
			path: '/wp/v2/publms-categories?per_page=100&_fields=id,name',
		} )
			.then( setCategories )
			.catch( () => setCategories( [] ) );
	}, [] );
	useEffect( () => {
		const timer = window.setTimeout( () => {
			apiFetch( {
				path: `${ NS }/custom-emails/preview`,
				method: 'POST',
				data: draft,
			} )
				.then( setPreview )
				.catch( () => {} );
		}, 400 );
		return () => window.clearTimeout( timer );
	}, [ draft ] );

	const save = async () => {
		setBusy( true );
		const result = await act(
			{
				path: draft.id
					? `${ NS }/custom-emails/${ draft.id }`
					: `${ NS }/custom-emails`,
				method: draft.id ? 'PUT' : 'POST',
				data: draft,
			},
			setNotice
		);
		setBusy( false );
		if ( result ) {
			onSaved( result );
		}
	};
	const test = () =>
		act(
			{
				path: `${ NS }/custom-emails/test`,
				method: 'POST',
				data: draft,
			},
			setNotice,
			__( 'Test email sent to your address.', 'wpinterface-lms' )
		);

	return (
		<Modal
			title={
				draft.id
					? __( 'Edit email', 'wpinterface-lms' )
					: __( 'Add an email', 'wpinterface-lms' )
			}
			onRequestClose={ onClose }
			size="large"
		>
			<div className="publms-email-editor">
				<div className="publms-email-editor__form">
					<NoticeBar
						notice={ notice }
						onRemove={ () => setNotice( null ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __(
							'Name (only you see it)',
							'wpinterface-lms'
						) }
						value={ draft.name }
						onChange={ set( 'name' ) }
					/>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Send when', 'wpinterface-lms' ) }
						value={ draft.event }
						options={ meta.events.map( ( e ) => ( {
							value: e.value,
							label: e.label,
						} ) ) }
						onChange={ set( 'event' ) }
					/>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'For which course', 'wpinterface-lms' ) }
						value={ String( draft.course || 0 ) }
						options={ [
							{
								value: '0',
								label: __( 'Any course', 'wpinterface-lms' ),
							},
							...courses.map( ( c ) => ( {
								value: String( c.value ),
								label: c.label,
							} ) ),
						] }
						onChange={ ( v ) => set( 'course' )( Number( v ) ) }
					/>
					{ categories.length > 0 && (
						<SelectControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __(
								'Or for courses in a category',
								'wpinterface-lms'
							) }
							value={ String( draft.category || 0 ) }
							options={ [
								{
									value: '0',
									label: __(
										'Any category',
										'wpinterface-lms'
									),
								},
								...categories.map( ( c ) => ( {
									value: String( c.id ),
									// Term names come from the REST API HTML-escaped.
									label: decodeEntities( c.name ),
								} ) ),
							] }
							onChange={ ( v ) =>
								set( 'category' )( Number( v ) )
							}
						/>
					) }
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Send to', 'wpinterface-lms' ) }
						value={ draft.to }
						options={ meta.recipients }
						onChange={ set( 'to' ) }
					/>
					{ draft.to === 'address' && (
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							type="email"
							label={ __( 'Email address', 'wpinterface-lms' ) }
							value={ draft.address }
							onChange={ set( 'address' ) }
						/>
					) }
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Subject', 'wpinterface-lms' ) }
						value={ draft.subject }
						onChange={ set( 'subject' ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Heading', 'wpinterface-lms' ) }
						value={ draft.heading }
						onChange={ set( 'heading' ) }
					/>
					<TextareaControl
						__nextHasNoMarginBottom
						label={ __( 'Text', 'wpinterface-lms' ) }
						rows={ 8 }
						value={ draft.body }
						onChange={ set( 'body' ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Button', 'wpinterface-lms' ) }
						help={ __(
							'Leave empty for no button. It links to the course.',
							'wpinterface-lms'
						) }
						value={ draft.button }
						onChange={ set( 'button' ) }
					/>
					{ event && (
						<div className="publms-email-editor__tags">
							<p className="publms-muted">
								{ __(
									'Insert details with these placeholders:',
									'wpinterface-lms'
								) }
							</p>
							<ul>
								{ Object.entries( event.placeholders ).map(
									( [ key, label ] ) => (
										<li key={ key }>
											<code>{ `{${ key }}` }</code>{ ' ' }
											{ label }
										</li>
									)
								) }
							</ul>
						</div>
					) }
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Send this email', 'wpinterface-lms' ) }
						checked={ !! draft.enabled }
						onChange={ set( 'enabled' ) }
					/>
					<div className="publms-modal-form__actions">
						<Button
							variant="primary"
							isBusy={ busy }
							disabled={ busy || ! draft.subject || ! draft.body }
							onClick={ save }
						>
							{ __( 'Save email', 'wpinterface-lms' ) }
						</Button>
						<Button variant="secondary" onClick={ test }>
							{ __( 'Send me a test', 'wpinterface-lms' ) }
						</Button>
					</div>
				</div>
				<div className="publms-email-editor__preview">
					<p className="publms-email-editor__subject">
						{ preview
							? sprintf(
									/* translators: %s: email subject. */
									__( 'Subject: %s', 'wpinterface-lms' ),
									preview.subject
								)
							: '' }
					</p>
					{ preview ? (
						<iframe
							title={ __( 'Email preview', 'wpinterface-lms' ) }
							sandbox=""
							srcDoc={ preview.html }
						/>
					) : (
						<Spinner />
					) }
				</div>
			</div>
		</Modal>
	);
}

/**
 * The site's own emails.
 *
 * @return {Element} Section.
 */
function CustomEmailsSection() {
	const [ data, setData ] = useState( null );
	const [ editing, setEditing ] = useState( null );
	const [ notice, setNotice ] = useState( null );
	useEffect( () => {
		apiFetch( { path: `${ NS }/custom-emails` } )
			.then( setData )
			.catch( ( e ) =>
				setNotice( { status: 'error', text: e.message } )
			);
	}, [] );
	if ( ! data ) {
		return notice ? (
			<NoticeBar notice={ notice } onRemove={ () => setNotice( null ) } />
		) : (
			<Spinner />
		);
	}
	const label = ( list, value ) =>
		( list.find( ( e ) => e.value === value ) || {} ).label || value;
	const remove = async ( email ) => {
		if (
			! ( await confirmAction(
				sprintf(
					/* translators: %s: email name or subject. */
					__( 'Delete the email “%s”?', 'wpinterface-lms' ),
					email.name || email.subject
				)
			) )
		) {
			return;
		}
		const result = await act(
			{ path: `${ NS }/custom-emails/${ email.id }`, method: 'DELETE' },
			setNotice
		);
		if ( result ) {
			setData( result );
		}
	};
	const blank = {
		id: '',
		enabled: true,
		name: '',
		event: data.events[ 0 ]?.value || 'enrolled',
		course: 0,
		category: 0,
		to: 'student',
		address: '',
		subject: '',
		heading: '',
		body: '',
		button: '',
	};
	return (
		<section className="publms-emails__own">
			<h2>{ __( 'Your own emails', 'wpinterface-lms' ) }</h2>
			<p className="publms-muted">
				{ __(
					'Send an extra email when something happens, for one course, a category or every course, to the student, the instructors, the site or any address.',
					'wpinterface-lms'
				) }
			</p>
			<NoticeBar notice={ notice } onRemove={ () => setNotice( null ) } />
			{ data.emails.length > 0 && (
				<Card>
					<CardBody className="publms-emails__list">
						{ data.emails.map( ( email ) => (
							<div
								key={ email.id }
								className="publms-emails__row"
							>
								<div>
									<strong>
										{ email.name || email.subject }
									</strong>
									<p className="publms-muted">
										{ sprintf(
											/* translators: 1: when it is sent, 2: who receives it, 3: on or off. */
											__(
												'%1$s · To: %2$s · %3$s',
												'wpinterface-lms'
											),
											label( data.events, email.event ),
											'address' === email.to
												? email.address
												: label(
														data.recipients,
														email.to
													),
											email.enabled
												? __( 'On', 'wpinterface-lms' )
												: __( 'Off', 'wpinterface-lms' )
										) }
									</p>
								</div>
								<div>
									<Button
										variant="secondary"
										onClick={ () => setEditing( email ) }
									>
										{ __( 'Edit', 'wpinterface-lms' ) }
									</Button>{ ' ' }
									<Button
										variant="link"
										isDestructive
										onClick={ () => remove( email ) }
									>
										{ __( 'Delete', 'wpinterface-lms' ) }
									</Button>
								</div>
							</div>
						) ) }
					</CardBody>
				</Card>
			) }
			<p>
				<Button
					variant="secondary"
					disabled={ data.emails.length >= data.max }
					onClick={ () => setEditing( blank ) }
				>
					{ __( 'Add an email', 'wpinterface-lms' ) }
				</Button>
			</p>
			{ editing && (
				<CustomEditor
					email={ editing }
					meta={ data }
					onClose={ () => setEditing( null ) }
					onSaved={ ( result ) => {
						setData( result );
						setEditing( null );
						setNotice( {
							status: 'success',
							text: __( 'Email saved.', 'wpinterface-lms' ),
						} );
					} }
				/>
			) }
		</section>
	);
}

export function Emails() {
	const [ emails, setEmails ] = useState( null );
	const [ editing, setEditing ] = useState( null );
	const [ notice, setNotice ] = useState( null );
	useEffect( () => {
		apiFetch( { path: `${ NS }/emails` } )
			.then( setEmails )
			.catch( ( e ) =>
				setNotice( { status: 'error', text: e.message } )
			);
	}, [] );
	if ( ! emails ) {
		return notice ? (
			<NoticeBar notice={ notice } onRemove={ () => setNotice( null ) } />
		) : (
			<Spinner />
		);
	}
	const toggle = async ( email, enabled ) => {
		const result = await act(
			{
				path: `${ NS }/emails/${ email.key }`,
				method: 'PUT',
				data: { enabled },
			},
			setNotice
		);
		if ( result ) {
			setEmails( result );
		}
	};
	return (
		<div className="publms-emails">
			<p className="publms-muted publms-emails__intro">
				{ __(
					'Emails go out through WordPress, so an SMTP plugin applies. Students can turn off announcements, Q&A emails, reminders and the new-lessons email in their profile.',
					'wpinterface-lms'
				) }
			</p>
			<NoticeBar notice={ notice } onRemove={ () => setNotice( null ) } />
			<Card>
				<CardBody className="publms-emails__list">
					{ emails.map( ( email ) => (
						<div key={ email.key } className="publms-emails__row">
							<ToggleControl
								__nextHasNoMarginBottom
								label={ email.label }
								help={ sprintf(
									/* translators: 1: who receives the email, 2: built in or rewritten. */
									__( 'To: %1$s · %2$s', 'wpinterface-lms' ),
									email.to,
									email.custom
										? __(
												'Your wording',
												'wpinterface-lms'
											)
										: __(
												'Built-in wording',
												'wpinterface-lms'
											)
								) }
								checked={ email.enabled }
								onChange={ ( on ) => toggle( email, on ) }
							/>
							<Button
								variant="secondary"
								onClick={ () => setEditing( email ) }
							>
								{ __( 'Edit wording', 'wpinterface-lms' ) }
							</Button>
						</div>
					) ) }
				</CardBody>
			</Card>
			{ editing && (
				<Editor
					email={ editing }
					onClose={ () => setEditing( null ) }
					onSaved={ ( list ) => {
						setEmails( list );
						setEditing( null );
						setNotice( {
							status: 'success',
							text: __( 'Email saved.', 'wpinterface-lms' ),
						} );
					} }
				/>
			) }
			<CustomEmailsSection />
		</div>
	);
}
