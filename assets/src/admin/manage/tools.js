/**
 * LMS → Tools and the setup wizard.
 */
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Spinner,
	TextareaControl,
	ToggleControl,
	SelectControl,
} from '@wordpress/components';

import { NS, boot, NoticeBar, act } from './shared';
import { Migration } from './migration';

function ToolCard( { title, description, children } ) {
	return (
		<Card className="publms-tool">
			<CardHeader>
				<h2 className="publms-tool__title">{ title }</h2>
			</CardHeader>
			<CardBody>
				<p>{ description }</p>
				{ children }
			</CardBody>
		</Card>
	);
}

export function Tools() {
	const [ notice, setNotice ] = useState( null );
	const [ busy, setBusy ] = useState( '' );
	const [ progress, setProgress ] = useState( null );
	const [ json, setJson ] = useState( '' );

	const run = async ( tool, message ) => {
		setBusy( tool );
		await act(
			{ path: `${ NS }/tools/${ tool }`, method: 'POST' },
			setNotice,
			message
		);
		setBusy( '' );
	};
	// The sample course is made once: say so when it was there already.
	const addSample = async () => {
		setBusy( 'sample' );
		const result = await act(
			{ path: `${ NS }/tools/sample`, method: 'POST' },
			setNotice
		);
		setBusy( '' );
		if ( result ) {
			setNotice( {
				status: result.existed ? 'info' : 'success',
				text: result.existed
					? __(
							'The sample course is already in Courses, so no second copy was made.',
							'wpinterface-lms'
						)
					: __(
							'The sample course is ready in Courses.',
							'wpinterface-lms'
						),
			} );
		}
	};
	const recount = async () => {
		setBusy( 'recount' );
		let offset = 0;
		try {
			for (;;) {
				const step = await apiFetch( {
					path: `${ NS }/tools/recount`,
					method: 'POST',
					data: { offset },
				} );
				setProgress( step );
				if ( null === step.next ) {
					break;
				}
				offset = step.next;
			}
			setNotice( {
				status: 'success',
				text: __(
					'Progress recounted for every enrollment.',
					'wpinterface-lms'
				),
			} );
		} catch ( e ) {
			setNotice( { status: 'error', text: e.message } );
		}
		setBusy( '' );
	};
	const exportSettings = async () => {
		const data = await act(
			{ path: `${ NS }/settings/export` },
			setNotice
		);
		if ( ! data ) {
			return;
		}
		const blob = new window.Blob( [ JSON.stringify( data, null, 2 ) ], {
			type: 'application/json',
		} );
		const link = document.createElement( 'a' );
		link.href = window.URL.createObjectURL( blob );
		link.download = 'public-lms-settings.json';
		link.click();
		window.URL.revokeObjectURL( link.href );
	};
	const importSettings = async ( event ) => {
		event.preventDefault();
		setBusy( 'import' );
		const done = await act(
			{ path: `${ NS }/settings/import`, method: 'POST', data: { json } },
			setNotice,
			__( 'Settings imported.', 'wpinterface-lms' )
		);
		if ( done ) {
			setJson( '' );
		}
		setBusy( '' );
	};
	const readFile = ( event ) => {
		const file = event.target.files?.[ 0 ];
		if ( file ) {
			file.text().then( setJson );
		}
	};

	return (
		<div className="publms-tools">
			<NoticeBar notice={ notice } onRemove={ () => setNotice( null ) } />
			<div className="publms-tools__grid">
				<Migration setNotice={ setNotice } />
				<ToolCard
					title={ __( 'Recount progress', 'wpinterface-lms' ) }
					description={ __(
						'Work out every student’s progress again from what they completed, and every course’s student count and rating. Run it after importing data or changing a curriculum a lot.',
						'wpinterface-lms'
					) }
				>
					<Button
						variant="secondary"
						isBusy={ 'recount' === busy }
						disabled={ !! busy }
						onClick={ recount }
					>
						{ __( 'Recount progress', 'wpinterface-lms' ) }
					</Button>
					{ progress && (
						<p className="description" role="status">
							{ sprintf(
								/* translators: 1: done, 2: total. */
								__(
									'%1$d of %2$d enrollments',
									'wpinterface-lms'
								),
								progress.done,
								progress.total
							) }
						</p>
					) }
				</ToolCard>
				<ToolCard
					title={ __( 'Rebuild course outlines', 'wpinterface-lms' ) }
					description={ __(
						'Courses keep a copy of their outline for fast pages. Rebuild it if lessons were moved outside the course builder.',
						'wpinterface-lms'
					) }
				>
					<Button
						variant="secondary"
						isBusy={ 'rebuild' === busy }
						disabled={ !! busy }
						onClick={ () =>
							run(
								'rebuild',
								__(
									'Course outlines rebuilt.',
									'wpinterface-lms'
								)
							)
						}
					>
						{ __( 'Rebuild outlines', 'wpinterface-lms' ) }
					</Button>
				</ToolCard>
				<ToolCard
					title={ __( 'Clear caches', 'wpinterface-lms' ) }
					description={ __(
						'Empty the LMS’s cached data. Safe to run at any time.',
						'wpinterface-lms'
					) }
				>
					<Button
						variant="secondary"
						isBusy={ 'caches' === busy }
						disabled={ !! busy }
						onClick={ () =>
							run(
								'caches',
								__( 'Caches cleared.', 'wpinterface-lms' )
							)
						}
					>
						{ __( 'Clear caches', 'wpinterface-lms' ) }
					</Button>
				</ToolCard>
				<ToolCard
					title={ __( 'Student pages', 'wpinterface-lms' ) }
					description={ __(
						'Create any missing page: My Learning, the instructor area, certificate verification and checkout.',
						'wpinterface-lms'
					) }
				>
					<Button
						variant="secondary"
						isBusy={ 'pages' === busy }
						disabled={ !! busy }
						onClick={ () =>
							run(
								'pages',
								__( 'Pages are in place.', 'wpinterface-lms' )
							)
						}
					>
						{ __( 'Create missing pages', 'wpinterface-lms' ) }
					</Button>
				</ToolCard>
				<ToolCard
					title={ __( 'Sample course', 'wpinterface-lms' ) }
					description={ __(
						'Add a short course with lessons, a quiz and an assignment to try things out. It is created once.',
						'wpinterface-lms'
					) }
				>
					<Button
						variant="secondary"
						isBusy={ 'sample' === busy }
						disabled={ !! busy }
						onClick={ addSample }
					>
						{ __( 'Add the sample course', 'wpinterface-lms' ) }
					</Button>
				</ToolCard>
				<ToolCard
					title={ __(
						'Settings export and import',
						'wpinterface-lms'
					) }
					description={ __(
						'Copy this site’s LMS settings to another site. Secrets such as license keys are never exported.',
						'wpinterface-lms'
					) }
				>
					<p>
						<Button variant="secondary" onClick={ exportSettings }>
							{ __( 'Download settings', 'wpinterface-lms' ) }
						</Button>
					</p>
					<form
						onSubmit={ importSettings }
						className="publms-modal-form"
					>
						<input
							type="file"
							accept="application/json,.json"
							onChange={ readFile }
							aria-label={ __(
								'Settings file',
								'wpinterface-lms'
							) }
						/>
						<TextareaControl
							__nextHasNoMarginBottom
							label={ __(
								'Or paste the settings',
								'wpinterface-lms'
							) }
							value={ json }
							onChange={ setJson }
							rows={ 4 }
						/>
						<Button
							variant="secondary"
							type="submit"
							isBusy={ 'import' === busy }
							disabled={ !! busy || ! json.trim() }
						>
							{ __( 'Import settings', 'wpinterface-lms' ) }
						</Button>
					</form>
				</ToolCard>
			</div>
			<p>
				<a href={ boot.urls.status }>
					{ __( 'Status report and log', 'wpinterface-lms' ) }
				</a>
				{ ' · ' }
				<a href={ boot.urls.setup }>
					{ __( 'Run the setup again', 'wpinterface-lms' ) }
				</a>
			</p>
		</div>
	);
}

const STEPS = [
	__( 'Pages', 'wpinterface-lms' ),
	__( 'How learning works', 'wpinterface-lms' ),
	__( 'Sample course', 'wpinterface-lms' ),
	__( 'Done', 'wpinterface-lms' ),
];

export function Setup() {
	const [ state, setState ] = useState( null );
	const [ step, setStep ] = useState( 0 );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const [ values, setValues ] = useState( {
		learning: {
			complete_mode: 'manual',
			allow_retake: true,
			reviews_moderation: false,
		},
		general: { instructor_registration: false, public_profiles: false },
	} );
	useEffect( () => {
		apiFetch( { path: `${ NS }/setup` } )
			.then( setState )
			.catch( ( e ) =>
				setNotice( { status: 'error', text: e.message } )
			);
		apiFetch( { path: `${ NS }/settings` } )
			.then( ( settings ) =>
				setValues( ( current ) => ( {
					learning: {
						...current.learning,
						...pick( settings.values.learning, current.learning ),
					},
					general: {
						...current.general,
						...pick( settings.values.general, current.general ),
					},
				} ) )
			)
			.catch( () => {} );
	}, [] );
	useEffect( () => {
		document.querySelector( '.publms-setup__step h2' )?.focus();
	}, [ step ] );

	const send = async ( name, data = {} ) => {
		setBusy( true );
		const result = await act(
			{
				path: `${ NS }/setup`,
				method: 'POST',
				data: { step: name, ...data },
			},
			setNotice
		);
		setBusy( false );
		if ( result ) {
			setState( result );
			setNotice( null );
		}
		return result;
	};
	const set = ( section, field, value ) =>
		setValues( {
			...values,
			[ section ]: { ...values[ section ], [ field ]: value },
		} );

	if ( ! state ) {
		return notice ? <NoticeBar notice={ notice } /> : <Spinner />;
	}
	const missing = Object.values( state.pages ).filter( ( p ) => ! p.url );
	return (
		<div className="publms-setup">
			<ol
				className="publms-setup__progress"
				aria-label={ __( 'Setup steps', 'wpinterface-lms' ) }
			>
				{ STEPS.map( ( label, index ) => (
					<li
						key={ label }
						className={ stepClass( index, step ) }
						aria-current={ index === step ? 'step' : undefined }
					>
						{ label }
					</li>
				) ) }
			</ol>
			<NoticeBar notice={ notice } onRemove={ () => setNotice( null ) } />
			<section className="publms-setup__step">
				{ 0 === step && (
					<>
						<h2 tabIndex="-1">
							{ __(
								'Pages for your students',
								'wpinterface-lms'
							) }
						</h2>
						<p>
							{ __(
								'Students need a place to see their courses, instructors need theirs, and anyone should be able to check a certificate. These pages hold them.',
								'wpinterface-lms'
							) }
						</p>
						<ul className="publms-setup__list">
							{ Object.entries( state.pages ).map(
								( [ key, page ] ) => (
									<li key={ key }>
										{ page.title }{ ' ' }
										{ page.url ? (
											<a
												href={ page.url }
												target="_blank"
												rel="noreferrer"
											>
												{ __(
													'exists',
													'wpinterface-lms'
												) }
											</a>
										) : (
											<span className="description">
												{ __(
													'will be created',
													'wpinterface-lms'
												) }
											</span>
										) }
									</li>
								)
							) }
						</ul>
						<Button
							variant="primary"
							isBusy={ busy }
							disabled={ busy }
							onClick={ async () =>
								( missing.length === 0 ||
									( await send( 'pages' ) ) ) &&
								setStep( 1 )
							}
						>
							{ missing.length
								? __(
										'Create the pages and continue',
										'wpinterface-lms'
									)
								: __( 'Continue', 'wpinterface-lms' ) }
						</Button>
					</>
				) }
				{ 1 === step && (
					<>
						<h2 tabIndex="-1">
							{ __( 'How learning works', 'wpinterface-lms' ) }
						</h2>
						<SelectControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __(
								'When is a lesson complete?',
								'wpinterface-lms'
							) }
							value={ values.learning.complete_mode }
							options={ [
								{
									value: 'manual',
									label: __(
										'When the student presses "Mark complete"',
										'wpinterface-lms'
									),
								},
								{
									value: 'automatic',
									label: __(
										'As soon as the student opens it',
										'wpinterface-lms'
									),
								},
							] }
							onChange={ ( v ) =>
								set( 'learning', 'complete_mode', v )
							}
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Students may take a finished course again',
								'wpinterface-lms'
							) }
							checked={ !! values.learning.allow_retake }
							onChange={ ( v ) =>
								set( 'learning', 'allow_retake', v )
							}
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Approve reviews before they appear',
								'wpinterface-lms'
							) }
							checked={ !! values.learning.reviews_moderation }
							onChange={ ( v ) =>
								set( 'learning', 'reviews_moderation', v )
							}
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Let people apply to teach on this site',
								'wpinterface-lms'
							) }
							checked={
								!! values.general.instructor_registration
							}
							onChange={ ( v ) =>
								set( 'general', 'instructor_registration', v )
							}
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Public profiles for instructors (and students who opt in)',
								'wpinterface-lms'
							) }
							checked={ !! values.general.public_profiles }
							onChange={ ( v ) =>
								set( 'general', 'public_profiles', v )
							}
						/>
						<div className="publms-modal-form__actions">
							<Button
								variant="primary"
								isBusy={ busy }
								disabled={ busy }
								onClick={ async () =>
									( await send( 'settings', { values } ) ) &&
									setStep( 2 )
								}
							>
								{ __( 'Save and continue', 'wpinterface-lms' ) }
							</Button>
							<Button
								variant="tertiary"
								onClick={ () => setStep( 0 ) }
							>
								{ __( 'Back', 'wpinterface-lms' ) }
							</Button>
						</div>
					</>
				) }
				{ 2 === step && (
					<>
						<h2 tabIndex="-1">
							{ __(
								'Start with a sample course?',
								'wpinterface-lms'
							) }
						</h2>
						<p>
							{ __(
								'A short course with two lessons, a quiz and an assignment, published so you can see it the way students do. Edit or delete it any time.',
								'wpinterface-lms'
							) }
						</p>
						<div className="publms-modal-form__actions">
							{ state.sample ? (
								<Button
									variant="primary"
									onClick={ () => setStep( 3 ) }
								>
									{ __(
										'The sample course exists; continue',
										'wpinterface-lms'
									) }
								</Button>
							) : (
								<Button
									variant="primary"
									isBusy={ busy }
									disabled={ busy }
									onClick={ async () =>
										( await send( 'sample' ) ) &&
										setStep( 3 )
									}
								>
									{ __(
										'Add the sample course',
										'wpinterface-lms'
									) }
								</Button>
							) }
							<Button
								variant="secondary"
								onClick={ () => setStep( 3 ) }
							>
								{ __( 'Skip', 'wpinterface-lms' ) }
							</Button>
							<Button
								variant="tertiary"
								onClick={ () => setStep( 1 ) }
							>
								{ __( 'Back', 'wpinterface-lms' ) }
							</Button>
						</div>
					</>
				) }
				{ 3 === step && (
					<>
						<h2 tabIndex="-1">
							{ __( 'You are ready', 'wpinterface-lms' ) }
						</h2>
						<ul className="publms-setup__list">
							<li>
								<a href={ boot.urls.courses }>
									{ __(
										'Create or edit courses',
										'wpinterface-lms'
									) }
								</a>
							</li>
							{ state.sample_url && (
								<li>
									<a
										href={ state.sample_url }
										target="_blank"
										rel="noreferrer"
									>
										{ __(
											'See the sample course as students do',
											'wpinterface-lms'
										) }
									</a>
								</li>
							) }
							<li>
								<a href={ boot.urls.settings }>
									{ __(
										'Review every setting',
										'wpinterface-lms'
									) }
								</a>
							</li>
						</ul>
						<Button
							variant="primary"
							isBusy={ busy }
							onClick={ async () => {
								await send( 'finish' );
								window.location.href = boot.urls.courses;
							} }
						>
							{ __( 'Finish', 'wpinterface-lms' ) }
						</Button>
					</>
				) }
			</section>
		</div>
	);
}

/**
 * The class of a step in the progress list.
 *
 * @param {number} index   Step.
 * @param {number} current Current step.
 * @return {string} Class.
 */
function stepClass( index, current ) {
	if ( index === current ) {
		return 'is-current';
	}
	return index < current ? 'is-done' : '';
}

/**
 * Values from settings for the keys we show.
 *
 * @param {Object} source Settings section.
 * @param {Object} keys   Keys to take.
 * @return {Object} Picked values.
 */
function pick( source = {}, keys = {} ) {
	const out = {};
	Object.keys( keys ).forEach( ( key ) => {
		if ( key in source ) {
			out[ key ] = source[ key ];
		}
	} );
	return out;
}
