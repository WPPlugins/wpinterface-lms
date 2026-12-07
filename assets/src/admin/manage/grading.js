/**
 * LMS → Grading: one queue for assignment submissions and quiz answers that need a person,
 * oldest first. Grading opens in a panel that works from the keyboard alone: the first field
 * has focus, Enter saves, and "Save and next" moves down the queue.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import { DataViews } from '@wordpress/dataviews';
import {
	Button,
	Modal,
	Spinner,
	TextControl,
	TextareaControl,
} from '@wordpress/components';

import { siteDate } from '../labels';
import { setMenuCount } from './menu-count';
import {
	NS,
	NoticeBar,
	Person,
	courseField,
	filterValue,
	pages,
	useCollection,
	useCourseElements,
} from './shared';

// Images a browser shows safely in an <img> (not SVG), previewed beside their link.
const PREVIEW_TYPES = [
	'image/jpeg',
	'image/png',
	'image/gif',
	'image/webp',
	'image/avif',
];

/**
 * A submitted file: a preview for a photo, and the link that downloads it.
 *
 * @param {Object} props      Props.
 * @param {Object} props.file { name, type, url }.
 * @return {Element} Item.
 */
function SubmittedFile( { file } ) {
	const image = PREVIEW_TYPES.includes( String( file.type ).toLowerCase() );
	return (
		<li className={ image ? 'has-preview' : undefined }>
			{ image && (
				<a href={ file.url } className="publms-grading__preview">
					<img src={ file.url } alt={ file.name } loading="lazy" />
				</a>
			) }
			<a href={ file.url }>{ file.name }</a>
		</li>
	);
}

/**
 * Bring the admin menu's Grading count up to date after a grade.
 */
async function refreshMenuCount() {
	try {
		const response = await apiFetch( {
			path: `${ NS }/grading?per_page=1&graded=false`,
			parse: false,
		} );
		setMenuCount(
			'publms-grading',
			Number( response.headers.get( 'X-WP-Total' ) || 0 )
		);
	} catch {
		// The count catches up on the next page load.
	}
}

const KINDS = {
	submission: __( 'Assignment', 'wpinterface-lms' ),
	attempt: __( 'Quiz', 'wpinterface-lms' ),
};

function SubmissionForm( { id, max, onSaved } ) {
	const [ submission, setSubmission ] = useState( null );
	const [ grade, setGrade ] = useState( '' );
	const [ feedback, setFeedback ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	const first = useRef();
	useEffect( () => {
		setSubmission( null );
		apiFetch( { path: `${ NS }/submissions/${ id }` } )
			.then( ( data ) => {
				setSubmission( data );
				setGrade( data.grade === null ? '' : String( data.grade ) );
				setFeedback( data.feedback || '' );
			} )
			.catch( ( e ) => setError( e.message ) );
	}, [ id ] );
	useEffect( () => {
		first.current?.focus();
	}, [ submission ] );

	const save = async ( next ) => {
		setBusy( true );
		setError( null );
		try {
			await apiFetch( {
				path: `${ NS }/submissions/${ id }/grade`,
				method: 'POST',
				data: { grade: Number( grade ), feedback },
			} );
			onSaved( next );
		} catch ( e ) {
			setError( e.message );
		} finally {
			setBusy( false );
		}
	};
	if ( error && ! submission ) {
		return <p>{ error }</p>;
	}
	if ( ! submission ) {
		return <Spinner />;
	}
	return (
		<form
			className="publms-modal-form"
			onSubmit={ ( event ) => {
				event.preventDefault();
				save( true );
			} }
		>
			{ submission.content ? (
				<div className="publms-grading__answer">
					{ submission.content.replace( /<[^>]*>/g, '' ) }
				</div>
			) : (
				<p className="description">
					{ __( 'No written answer.', 'wpinterface-lms' ) }
				</p>
			) }
			{ submission.files.length > 0 && (
				<ul className="publms-grading__files">
					{ submission.files.map( ( file, index ) => (
						<SubmittedFile key={ index } file={ file } />
					) ) }
				</ul>
			) }
			{ error && <p className="publms-grading__error">{ error }</p> }
			<TextControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				ref={ first }
				type="number"
				min={ 0 }
				step="0.5"
				max={ max || undefined }
				label={
					max
						? sprintf(
								/* translators: %s: maximum points. */
								__( 'Points (out of %s)', 'wpinterface-lms' ),
								max
							)
						: __( 'Points', 'wpinterface-lms' )
				}
				value={ grade }
				onChange={ setGrade }
				required
			/>
			{
				/**
				 * Extra tools for grading a submission (Pro: an AI feedback draft). Return an
				 * element; it receives the submission and setters for the grade and feedback.
				 */
				applyFilters( 'publms.grading.submissionTools', null, {
					submission,
					max,
					setGrade,
					setFeedback,
				} )
			}
			<TextareaControl
				__nextHasNoMarginBottom
				label={ __( 'Feedback for the student', 'wpinterface-lms' ) }
				value={ feedback }
				onChange={ setFeedback }
				rows={ 4 }
			/>
			<div className="publms-modal-form__actions">
				<Button
					variant="primary"
					type="submit"
					isBusy={ busy }
					disabled={ busy || '' === grade }
				>
					{ __( 'Save and next', 'wpinterface-lms' ) }
				</Button>
				<Button
					variant="secondary"
					disabled={ busy || '' === grade }
					onClick={ () => save( false ) }
				>
					{ __( 'Save', 'wpinterface-lms' ) }
				</Button>
			</div>
		</form>
	);
}

function AttemptForm( { id, onSaved } ) {
	const [ attempt, setAttempt ] = useState( null );
	const [ points, setPoints ] = useState( {} );
	const [ notes, setNotes ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	const first = useRef();
	useEffect( () => {
		setAttempt( null );
		apiFetch( { path: `${ NS }/grading/attempts/${ id }` } )
			.then( ( data ) => {
				setAttempt( data );
				const p = {};
				const n = {};
				data.questions.forEach( ( q ) => {
					p[ q.id ] = q.needs_grade ? '' : String( q.points );
					n[ q.id ] = q.feedback || '';
				} );
				setPoints( p );
				setNotes( n );
			} )
			.catch( ( e ) => setError( e.message ) );
	}, [ id ] );
	useEffect( () => {
		first.current?.focus();
	}, [ attempt ] );

	const open = attempt
		? attempt.questions.filter( ( q ) => q.needs_grade )
		: [];
	const save = async ( next ) => {
		setBusy( true );
		setError( null );
		try {
			for ( const q of open ) {
				await apiFetch( {
					path: `${ NS }/attempts/${ id }/grade`,
					method: 'POST',
					data: {
						question: q.id,
						points: Number( points[ q.id ] ),
						feedback: notes[ q.id ] || '',
					},
				} );
			}
			onSaved( next );
		} catch ( e ) {
			setError( e.message );
		} finally {
			setBusy( false );
		}
	};
	if ( error && ! attempt ) {
		return <p>{ error }</p>;
	}
	if ( ! attempt ) {
		return <Spinner />;
	}
	const ready = open.every( ( q ) => '' !== points[ q.id ] );
	let focused = false;
	return (
		<form
			className="publms-modal-form"
			onSubmit={ ( event ) => {
				event.preventDefault();
				save( true );
			} }
		>
			<p className="description">
				{ sprintf(
					/* translators: 1: score, 2: maximum, 3: pass mark. */
					__(
						'Score so far: %1$s of %2$s. The pass mark is %3$s%%.',
						'wpinterface-lms'
					),
					attempt.score,
					attempt.max_score,
					attempt.passing_grade
				) }
			</p>
			<ol className="publms-grading__questions">
				{ attempt.questions.map( ( q ) => {
					const ref = q.needs_grade && ! focused ? first : undefined;
					if ( ref ) {
						focused = true;
					}
					return (
						<li
							key={ q.id }
							className={
								q.needs_grade ? 'is-open' : 'is-graded'
							}
						>
							<p className="publms-grading__question">
								<strong>{ q.title }</strong>{ ' ' }
								<span className="description">
									{ q.type_label }
								</span>
							</p>
							<p>
								<span className="description">
									{ __( 'Answer:', 'wpinterface-lms' ) }
								</span>{ ' ' }
								{ q.answer }
							</p>
							{ q.solution && (
								<p>
									<span className="description">
										{ __( 'Expected:', 'wpinterface-lms' ) }
									</span>{ ' ' }
									{ q.solution }
								</p>
							) }
							{ q.needs_grade ? (
								<div className="publms-grading__inputs">
									<TextControl
										__nextHasNoMarginBottom
										__next40pxDefaultSize
										ref={ ref }
										type="number"
										min={ 0 }
										max={ q.max }
										step="0.5"
										label={ sprintf(
											/* translators: %s: maximum points. */
											__(
												'Points (out of %s)',
												'wpinterface-lms'
											),
											q.max
										) }
										value={ points[ q.id ] }
										onChange={ ( v ) =>
											setPoints( {
												...points,
												[ q.id ]: v,
											} )
										}
										required
									/>
									<TextControl
										__nextHasNoMarginBottom
										__next40pxDefaultSize
										label={ __(
											'Feedback',
											'wpinterface-lms'
										) }
										value={ notes[ q.id ] }
										onChange={ ( v ) =>
											setNotes( {
												...notes,
												[ q.id ]: v,
											} )
										}
									/>
								</div>
							) : (
								<p className="description">
									{ sprintf(
										/* translators: 1: points, 2: maximum. */
										__(
											'%1$s of %2$s points',
											'wpinterface-lms'
										),
										q.points,
										q.max
									) }
								</p>
							) }
						</li>
					);
				} ) }
			</ol>
			{ error && <p className="publms-grading__error">{ error }</p> }
			{ open.length > 0 && (
				<div className="publms-modal-form__actions">
					<Button
						variant="primary"
						type="submit"
						isBusy={ busy }
						disabled={ busy || ! ready }
					>
						{ __( 'Save and next', 'wpinterface-lms' ) }
					</Button>
					<Button
						variant="secondary"
						disabled={ busy || ! ready }
						onClick={ () => save( false ) }
					>
						{ __( 'Save', 'wpinterface-lms' ) }
					</Button>
				</div>
			) }
		</form>
	);
}

export function Grading() {
	const courses = useCourseElements();
	const initialKind = new URLSearchParams( window.location.search ).get(
		'kind'
	);
	const [ view, setView ] = useState( {
		type: 'table',
		search: '',
		filters: [
			{ field: 'state', operator: 'is', value: 'waiting' },
			...( initialKind
				? [ { field: 'kind', operator: 'is', value: initialKind } ]
				: [] ),
		],
		page: 1,
		perPage: 20,
		fields: [ 'kind', 'item', 'course_id', 'date', 'score' ],
		titleField: 'name',
		layout: {},
	} );
	const [ current, setCurrent ] = useState( null );
	const [ notice, setNotice ] = useState( null );
	const graded = filterValue( view, 'state' ) === 'graded';
	const { data, total, isLoading, error, reload } = useCollection(
		'/grading',
		view,
		( v ) => ( {
			kind: filterValue( v, 'kind' ),
			course: filterValue( v, 'course_id' ) || 0,
			graded: filterValue( v, 'state' ) === 'graded' ? 'true' : 'false',
		} )
	);

	const fields = [
		{
			id: 'name',
			label: __( 'Student', 'wpinterface-lms' ),
			enableHiding: false,
			enableSorting: false,
			getValue: ( { item } ) => item.name,
			render: ( { item } ) => <Person item={ item } />,
		},
		{
			id: 'kind',
			label: __( 'Type', 'wpinterface-lms' ),
			elements: Object.entries( KINDS ).map( ( [ value, label ] ) => ( {
				value,
				label,
			} ) ),
			filterBy: { operators: [ 'is' ] },
			enableSorting: false,
			getValue: ( { item } ) => item.kind,
			render: ( { item } ) => KINDS[ item.kind ],
		},
		{
			id: 'item',
			label: __( 'Assignment or quiz', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.item,
		},
		courseField( courses ),
		{
			id: 'state',
			label: __( 'Show', 'wpinterface-lms' ),
			elements: [
				{
					value: 'waiting',
					label: __( 'Waiting for a grade', 'wpinterface-lms' ),
				},
				{
					value: 'graded',
					label: __( 'Graded', 'wpinterface-lms' ),
				},
			],
			filterBy: { operators: [ 'is' ] },
			enableHiding: false,
			enableSorting: false,
			getValue: () => ( graded ? 'graded' : 'waiting' ),
			render: () => null,
		},
		{
			id: 'date',
			label: graded
				? __( 'Graded', 'wpinterface-lms' )
				: __( 'Submitted', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.date,
			render: ( { item } ) => siteDate( item.date ),
		},
		{
			id: 'score',
			label: __( 'Score', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.score,
			render: ( { item } ) =>
				'' === item.score || null === item.score
					? '—'
					: `${ item.score }${ item.max ? ` / ${ item.max }` : '' }`,
		},
	];
	const actions = [
		{
			id: 'grade',
			label: graded
				? __( 'Review grade', 'wpinterface-lms' )
				: __( 'Grade', 'wpinterface-lms' ),
			isPrimary: true,
			callback: ( items ) => setCurrent( items[ 0 ] ),
		},
	];
	const onSaved = ( next ) => {
		setNotice( {
			status: 'success',
			text: __(
				'Grade saved. The student gets an email.',
				'wpinterface-lms'
			),
		} );
		const index = data.findIndex( ( row ) => row.key === current.key );
		const following = next && ! graded ? data[ index + 1 ] : null;
		setCurrent( following || null );
		reload();
		refreshMenuCount();
	};
	return (
		<div className="publms-manage-app">
			<NoticeBar
				notice={
					notice || ( error && { status: 'error', text: error } )
				}
				onRemove={ () => setNotice( null ) }
			/>
			<DataViews
				data={ data }
				fields={ fields }
				view={ view }
				onChangeView={ setView }
				actions={ actions }
				isLoading={ isLoading }
				paginationInfo={ pages( total, view.perPage ) }
				defaultLayouts={ { table: {} } }
				getItemId={ ( item ) => item.key }
			/>
			{ ! isLoading && 0 === data.length && ! graded && (
				<p className="publms-manage-app__empty">
					{ __(
						'Nothing is waiting for a grade. New work appears here.',
						'wpinterface-lms'
					) }
				</p>
			) }
			{ current && (
				<Modal
					title={ sprintf(
						/* translators: 1: student, 2: assignment or quiz. */
						__( '%1$s: %2$s', 'wpinterface-lms' ),
						current.name,
						current.item
					) }
					onRequestClose={ () => setCurrent( null ) }
					size="large"
				>
					{ 'submission' === current.kind ? (
						<SubmissionForm
							id={ current.id }
							max={ current.max }
							onSaved={ onSaved }
						/>
					) : (
						<AttemptForm id={ current.id } onSaved={ onSaved } />
					) }
				</Modal>
			) }
		</div>
	);
}
