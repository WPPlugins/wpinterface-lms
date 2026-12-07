/**
 * LMS → Tools: bring courses over from another LMS plugin (plan G7).
 */
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	SelectControl,
	Spinner,
} from '@wordpress/components';

import { NS, act } from './shared';

function Summary( { job } ) {
	return (
		<p>
			{ sprintf(
				/* translators: 1: courses, 2: new courses, 3: lessons and quizzes, 4: questions, 5: students, 6: reviews. */
				__(
					'%1$d courses (%2$d new), %3$d lessons and quizzes, %4$d questions, %5$d students with their progress, %6$d reviews.',
					'wpinterface-lms'
				),
				job.courses,
				job.created,
				job.items,
				job.questions,
				job.students,
				job.reviews
			) }
		</p>
	);
}

function Warnings( { report, label } ) {
	if ( ! report.warnings.length ) {
		return null;
	}
	return (
		<details>
			<summary>{ label }</summary>
			<ul>
				{ report.warnings.map( ( warning, i ) => (
					<li key={ i }>{ warning }</li>
				) ) }
			</ul>
			{ report.unlisted > 0 && (
				<p className="description">
					{ sprintf(
						/* translators: %d: number of notes not listed. */
						_n(
							'%d more is not listed.',
							'%d more are not listed.',
							report.unlisted,
							'wpinterface-lms'
						),
						report.unlisted
					) }
				</p>
			) }
		</details>
	);
}

/**
 * What a preview (a dry run) found, in plain words.
 *
 * @param {Object} props         Props.
 * @param {Object} props.preview The preview's report.
 */
function Preview( { preview } ) {
	const rows = [
		sprintf(
			/* translators: 1: courses, 2: courses that would be new. */
			_n(
				'%1$d course, %2$d of them new',
				'%1$d courses, %2$d of them new',
				preview.courses,
				'wpinterface-lms'
			),
			preview.courses,
			preview.created
		),
		sprintf(
			/* translators: %d: sections. */
			_n(
				'%d section',
				'%d sections',
				preview.sections,
				'wpinterface-lms'
			),
			preview.sections
		),
		sprintf(
			/* translators: 1: lessons, 2: quizzes, 3: questions, 4: assignments. */
			__(
				'%1$d lessons, %2$d quizzes with %3$d questions, and %4$d assignments',
				'wpinterface-lms'
			),
			preview.lessons,
			preview.quizzes,
			preview.questions,
			preview.assignments
		),
		sprintf(
			/* translators: 1: students in courses, 2: new enrollments. */
			__(
				'%1$d students in courses, %2$d of them newly enrolled',
				'wpinterface-lms'
			),
			preview.students,
			preview.enrollments
		),
		sprintf(
			/* translators: %d: lessons, quizzes and assignments marked complete. */
			_n(
				'%d lesson, quiz or assignment marked complete for students',
				'%d lessons, quizzes and assignments marked complete for students',
				preview.progress,
				'wpinterface-lms'
			),
			preview.progress
		),
		sprintf(
			/* translators: %d: reviews. */
			_n( '%d review', '%d reviews', preview.reviews, 'wpinterface-lms' ),
			preview.reviews
		),
	];
	return (
		<div className="publms-tool__report">
			<p>
				<strong>
					{ sprintf(
						/* translators: %s: plugin name. */
						__(
							'Preview of bringing courses over from %s. Nothing has been changed yet. It would bring:',
							'wpinterface-lms'
						),
						preview.label
					) }
				</strong>
			</p>
			<ul className="publms-tool__list">
				{ rows.map( ( row ) => (
					<li key={ row }>{ row }</li>
				) ) }
			</ul>
			<p className="description">
				{ __(
					'Orders and payments are not brought over. Courses that came over before are counted but not copied again.',
					'wpinterface-lms'
				) }
			</p>
			<Warnings
				report={ preview }
				label={ sprintf(
					/* translators: %d: number of notes. */
					_n(
						'%d thing that would be skipped or changed',
						'%d things that would be skipped or changed',
						preview.warnings.length + preview.unlisted,
						'wpinterface-lms'
					),
					preview.warnings.length + preview.unlisted
				) }
			/>
		</div>
	);
}

export function Migration( { setNotice } ) {
	const [ data, setData ] = useState( null );
	const [ source, setSource ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ previewing, setPreviewing ] = useState( false );

	const load = () =>
		apiFetch( { path: `${ NS }/migration` } )
			.then( ( next ) => {
				setData( next );
				setSource(
					( current ) => current || next.sources[ 0 ]?.id || ''
				);
			} )
			.catch( () => setData( false ) );

	useEffect( () => {
		load();
	}, [] );
	const running = 'running' === data?.job?.status;
	useEffect( () => {
		if ( ! running ) {
			return undefined;
		}
		const timer = window.setInterval( load, 3000 );
		return () => window.clearInterval( timer );
	}, [ running ] );

	if ( false === data ) {
		return null;
	}
	const send = async ( path, body ) => {
		setBusy( true );
		const result = await act(
			{ path: `${ NS }/migration/${ path }`, method: 'POST', data: body },
			setNotice
		);
		if ( result ) {
			// Starting replaces the preview: it no longer describes what is left.
			setData( ( current ) => ( {
				...current,
				job: result.job,
				preview: 'start' === path ? null : current.preview,
			} ) );
		}
		setBusy( false );
	};
	// A preview runs in short steps; each request carries on from the last.
	const preview = async () => {
		setPreviewing( true );
		let restart = true;
		try {
			for (;;) {
				const result = await apiFetch( {
					path: `${ NS }/migration/preview`,
					method: 'POST',
					data: { source, restart },
				} );
				restart = false;
				setData( ( current ) => ( {
					...current,
					preview: result.preview,
				} ) );
				if ( 'running' !== result.preview.status ) {
					break;
				}
			}
		} catch ( error ) {
			setNotice( {
				status: 'error',
				text:
					error?.message ||
					__(
						'The preview could not be finished.',
						'wpinterface-lms'
					),
			} );
		}
		setPreviewing( false );
	};
	const job = data?.job;
	const shown = data?.preview;

	return (
		<Card className="publms-tool publms-tool--wide">
			<CardHeader>
				<h2 className="publms-tool__title">
					{ __( 'Move from another LMS', 'wpinterface-lms' ) }
				</h2>
			</CardHeader>
			<CardBody>
				<p>
					{ __(
						'Bring courses, lessons, quizzes, students with their progress, and reviews over from another LMS plugin on this site. Its data is only read, never changed, and nobody is emailed. Running it again brings only what is new.',
						'wpinterface-lms'
					) }
				</p>
				{ ! data && <Spinner /> }
				{ data && ! data.sources.length && (
					<p className="description">
						{ __(
							'No courses from Tutor LMS, LearnDash, LifterLMS, LearnPress or Masteriyo were found on this site.',
							'wpinterface-lms'
						) }
					</p>
				) }
				{ data && !! data.sources.length && ! running && (
					<div className="publms-tool__row">
						<SelectControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __( 'Bring over from', 'wpinterface-lms' ) }
							value={ source }
							onChange={ setSource }
							options={ data.sources.map( ( s ) => ( {
								value: s.id,
								label: sprintf(
									/* translators: 1: plugin name, 2: number of courses. */
									_n(
										'%1$s (%2$d course)',
										'%1$s (%2$d courses)',
										s.courses,
										'wpinterface-lms'
									),
									s.label,
									s.courses
								),
							} ) ) }
						/>
						<Button
							variant="secondary"
							__next40pxDefaultSize
							isBusy={ previewing }
							disabled={ busy || previewing || ! source }
							onClick={ preview }
						>
							{ __( 'Preview', 'wpinterface-lms' ) }
						</Button>
						<Button
							variant="primary"
							__next40pxDefaultSize
							isBusy={ busy }
							disabled={ busy || previewing || ! source }
							onClick={ () => send( 'start', { source } ) }
						>
							{ __( 'Bring courses over', 'wpinterface-lms' ) }
						</Button>
					</div>
				) }
				{ data && !! data.sources.length && ! running && (
					<p className="description">
						{ __(
							'Preview reads everything and shows what would come over and what would be skipped, without changing anything.',
							'wpinterface-lms'
						) }
					</p>
				) }
				{ shown && 'running' === shown.status && (
					<div className="publms-tool__row" role="status">
						<progress
							max={ Math.max( 1, shown.total ) }
							value={ shown.offset }
							aria-label={ __(
								'Preview progress',
								'wpinterface-lms'
							) }
						/>
						<span>
							{ sprintf(
								/* translators: 1: courses read, 2: all courses, 3: plugin name. */
								__(
									'Reading %1$d of %2$d courses from %3$s',
									'wpinterface-lms'
								),
								shown.offset,
								shown.total,
								shown.label
							) }
						</span>
					</div>
				) }
				{ shown && 'done' === shown.status && ! running && (
					<Preview preview={ shown } />
				) }
				{ running && (
					<div className="publms-tool__row" role="status">
						<progress
							max={ Math.max( 1, job.total ) }
							value={ job.offset }
							aria-label={ __(
								'Migration progress',
								'wpinterface-lms'
							) }
						/>
						<span>
							{ sprintf(
								/* translators: 1: courses done, 2: all courses, 3: plugin name. */
								__(
									'%1$d of %2$d courses from %3$s',
									'wpinterface-lms'
								),
								job.offset,
								job.total,
								job.label
							) }
						</span>
						<Button
							variant="secondary"
							isBusy={ busy }
							disabled={ busy }
							onClick={ () => send( 'cancel' ) }
						>
							{ __( 'Stop', 'wpinterface-lms' ) }
						</Button>
					</div>
				) }
				{ job && [ 'done', 'cancelled' ].includes( job.status ) && (
					<div className="publms-tool__report">
						<p>
							<strong>
								{ 'done' === job.status
									? sprintf(
											/* translators: %s: plugin name. */
											__(
												'Finished bringing courses over from %s.',
												'wpinterface-lms'
											),
											job.label
										)
									: sprintf(
											/* translators: %s: plugin name. */
											__(
												'Stopped. What came over from %s stays; start again to continue.',
												'wpinterface-lms'
											),
											job.label
										) }
							</strong>
						</p>
						<Summary job={ job } />
						<Warnings
							report={ job }
							label={ sprintf(
								/* translators: %d: number of notes. */
								_n(
									'%d thing to check',
									'%d things to check',
									job.warnings.length + job.unlisted,
									'wpinterface-lms'
								),
								job.warnings.length + job.unlisted
							) }
						/>
					</div>
				) }
			</CardBody>
		</Card>
	);
}
