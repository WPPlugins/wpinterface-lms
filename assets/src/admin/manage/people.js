/**
 * LMS → Students and LMS → Enrollments.
 */
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import { DataViews } from '@wordpress/dataviews';
import {
	Button,
	ComboboxControl,
	Modal,
	Spinner,
	TextControl,
} from '@wordpress/components';

import { siteDate } from '../labels';
import { confirmAction } from './confirm';
import {
	NS,
	boot,
	NoticeBar,
	Person,
	act,
	courseField,
	filterValue,
	pages,
	useCollection,
	useCourseElements,
} from './shared';

const STATUS = {
	active: __( 'Active', 'wpinterface-lms' ),
	completed: __( 'Completed', 'wpinterface-lms' ),
	expired: __( 'Expired', 'wpinterface-lms' ),
	cancelled: __( 'Cancelled', 'wpinterface-lms' ),
};

/**
 * How an enrollment was made, as people read it.
 */
const SOURCES = {
	free: __( 'Joined (free)', 'wpinterface-lms' ),
	manual: __( 'Added by staff', 'wpinterface-lms' ),
	order: __( 'Bought', 'wpinterface-lms' ),
	woocommerce: __( 'Bought (WooCommerce)', 'wpinterface-lms' ),
	edd: __( 'Bought (Easy Digital Downloads)', 'wpinterface-lms' ),
	import: __( 'Imported', 'wpinterface-lms' ),
	group: __( 'Group', 'wpinterface-lms' ),
	gift: __( 'Gift', 'wpinterface-lms' ),
	subscription: __( 'Subscription', 'wpinterface-lms' ),
};

function Progress( { value } ) {
	return (
		<span className="publms-progress-cell">
			<span className="publms-progress-cell__track" aria-hidden="true">
				<span style={ { width: `${ value || 0 }%` } } />
			</span>
			{ `${ value || 0 }%` }
		</span>
	);
}

/**
 * What happened, as people read it (adoption plan I9).
 */
const EVENTS = {
	enrolled: __( 'Enrolled', 'wpinterface-lms' ),
	enrollment_cancelled: __( 'Enrollment cancelled', 'wpinterface-lms' ),
	item_completed: __( 'Completed', 'wpinterface-lms' ),
	quiz_started: __( 'Started a quiz', 'wpinterface-lms' ),
	quiz_submitted: __( 'Submitted a quiz', 'wpinterface-lms' ),
	quiz_graded: __( 'Quiz graded', 'wpinterface-lms' ),
	assignment_submitted: __( 'Handed in an assignment', 'wpinterface-lms' ),
	assignment_graded: __( 'Assignment graded', 'wpinterface-lms' ),
	course_completed: __( 'Completed the course', 'wpinterface-lms' ),
	course_retake: __( 'Started the course again', 'wpinterface-lms' ),
	certificate_issued: __( 'Certificate issued', 'wpinterface-lms' ),
	reminder_sent: __( 'Reminder sent', 'wpinterface-lms' ),
	order_completed: __( 'Order paid', 'wpinterface-lms' ),
	order_pending: __( 'Order waiting for payment', 'wpinterface-lms' ),
	order_on_hold: __( 'Order waiting for payment', 'wpinterface-lms' ),
	order_refunded: __( 'Order refunded', 'wpinterface-lms' ),
	order_partially_refunded: __( 'Order partly refunded', 'wpinterface-lms' ),
	order_cancelled: __( 'Order cancelled', 'wpinterface-lms' ),
	order_failed: __( 'Payment failed', 'wpinterface-lms' ),
};

function StudentDetail( { id, onClose } ) {
	const [ student, setStudent ] = useState( null );
	const [ error, setError ] = useState( null );
	useEffect( () => {
		apiFetch( { path: `${ NS }/students/${ id }` } )
			.then( setStudent )
			.catch( ( e ) => setError( e.message ) );
	}, [ id ] );
	return (
		<Modal
			title={
				student ? student.name : __( 'Student', 'wpinterface-lms' )
			}
			onRequestClose={ onClose }
			size="large"
		>
			{ error && <p>{ error }</p> }
			{ ! student && ! error && <Spinner /> }
			{ student && (
				<div className="publms-student-detail">
					<p>{ student.email }</p>
					<h3>{ __( 'Courses', 'wpinterface-lms' ) }</h3>
					<table className="widefat striped">
						<thead>
							<tr>
								<th>{ __( 'Course', 'wpinterface-lms' ) }</th>
								<th>{ __( 'Status', 'wpinterface-lms' ) }</th>
								<th>{ __( 'Progress', 'wpinterface-lms' ) }</th>
								<th>{ __( 'Enrolled', 'wpinterface-lms' ) }</th>
							</tr>
						</thead>
						<tbody>
							{ student.courses.map( ( course ) => (
								<tr key={ course.id }>
									<td>{ course.title }</td>
									<td>
										{ STATUS[ course.status ] ||
											course.status }
									</td>
									<td>
										<Progress value={ course.progress } />{ ' ' }
										{ sprintf(
											/* translators: 1: items done, 2: items in all. */
											__(
												'%1$d of %2$d',
												'wpinterface-lms'
											),
											course.done,
											course.total
										) }
									</td>
									<td>{ siteDate( course.enrolled_at ) }</td>
								</tr>
							) ) }
						</tbody>
					</table>
					{ student.timeline?.length > 0 && (
						<>
							<h3>{ __( 'Timeline', 'wpinterface-lms' ) }</h3>
							<ol className="publms-timeline">
								{ student.timeline.map( ( event, index ) => (
									<li key={ index }>
										<time>{ siteDate( event.date ) }</time>{ ' ' }
										<strong>
											{ EVENTS[ event.type ] ||
												event.type }
										</strong>
										{ [
											event.item,
											event.course,
											event.detail,
										]
											.filter( Boolean )
											.map( ( part ) => ` · ${ part }` )
											.join( '' ) }
									</li>
								) ) }
							</ol>
						</>
					) }
					{ student.attempts.length > 0 && (
						<>
							<h3>
								{ __(
									'Recent quiz attempts',
									'wpinterface-lms'
								) }
							</h3>
							<ul>
								{ student.attempts.map( ( attempt ) => (
									<li key={ attempt.id }>
										{ sprintf(
											/* translators: 1: quiz, 2: percentage, 3: date. */
											__(
												'%1$s: %2$s%%, %3$s',
												'wpinterface-lms'
											),
											attempt.quiz,
											Math.round( attempt.percent ),
											siteDate( attempt.submitted_at )
										) }
									</li>
								) ) }
							</ul>
						</>
					) }
				</div>
			) }
		</Modal>
	);
}

export function Students() {
	const courses = useCourseElements();
	const [ view, setView ] = useState( {
		type: 'table',
		search: '',
		filters: [],
		page: 1,
		perPage: 20,
		fields: [ 'courses', 'completed', 'progress', 'last_enrolled' ],
		titleField: 'name',
		layout: {},
	} );
	const [ open, setOpen ] = useState( null );
	const { data, total, isLoading, error } = useCollection(
		'/students',
		view,
		( v ) => ( { course: filterValue( v, 'course_id' ) || 0 } )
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
		{ ...courseField( courses ), render: () => '' },
		{
			id: 'courses',
			label: __( 'Courses', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.courses,
		},
		{
			id: 'completed',
			label: __( 'Completed', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.completed,
		},
		{
			id: 'progress',
			label: __( 'Average progress', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.progress,
			render: ( { item } ) => <Progress value={ item.progress } />,
		},
		{
			id: 'last_enrolled',
			label: __( 'Last enrolled', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.last_enrolled,
			render: ( { item } ) => siteDate( item.last_enrolled ),
		},
	];
	const actions = [
		{
			id: 'view',
			label: __( 'View courses', 'wpinterface-lms' ),
			isPrimary: true,
			callback: ( items ) => setOpen( items[ 0 ].user_id ),
		},
		{
			id: 'enrollments',
			label: __( 'Enrollments', 'wpinterface-lms' ),
			callback: ( items ) => {
				window.location.href = `${ boot.urls.enrollments }&user=${ items[ 0 ].user_id }`;
			},
		},
	];
	return (
		<div className="publms-manage-app">
			{ error && (
				<NoticeBar notice={ { status: 'error', text: error } } />
			) }
			<DataViews
				data={ data }
				fields={ fields }
				view={ view }
				onChangeView={ setView }
				actions={ actions }
				isLoading={ isLoading }
				paginationInfo={ pages( total, view.perPage ) }
				defaultLayouts={ { table: {} } }
				getItemId={ ( item ) => String( item.user_id ) }
			/>
			{ open && (
				<StudentDetail id={ open } onClose={ () => setOpen( null ) } />
			) }
		</div>
	);
}

function EnrollForm( { courses, onDone, onClose } ) {
	const [ course, setCourse ] = useState( null );
	const [ email, setEmail ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const submit = async ( event ) => {
		event.preventDefault();
		setBusy( true );
		const result = await act(
			{
				path: `${ NS }/enrollments`,
				method: 'POST',
				data: { course, email },
			},
			setNotice
		);
		setBusy( false );
		if ( result ) {
			onDone();
		}
	};
	return (
		<Modal
			title={ __( 'Enroll a student', 'wpinterface-lms' ) }
			onRequestClose={ onClose }
		>
			<form onSubmit={ submit } className="publms-modal-form">
				<NoticeBar
					notice={ notice }
					onRemove={ () => setNotice( null ) }
				/>
				<ComboboxControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Course', 'wpinterface-lms' ) }
					value={ course }
					options={ courses }
					onChange={ setCourse }
				/>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					type="email"
					label={ __( 'Student’s email address', 'wpinterface-lms' ) }
					help={ __(
						'The student needs an account on this site.',
						'wpinterface-lms'
					) }
					value={ email }
					onChange={ setEmail }
					required
				/>
				<Button
					variant="primary"
					type="submit"
					isBusy={ busy }
					disabled={ busy || ! course || ! email }
				>
					{ __( 'Enroll', 'wpinterface-lms' ) }
				</Button>
			</form>
		</Modal>
	);
}

export function Enrollments() {
	const courses = useCourseElements();
	const params = new URLSearchParams( window.location.search );
	const [ view, setView ] = useState( {
		type: 'table',
		search: '',
		filters: [],
		page: 1,
		perPage: 20,
		fields: [ 'course_id', 'status', 'progress', 'enrolled_at', 'source' ],
		titleField: 'name',
		layout: {},
	} );
	const [ notice, setNotice ] = useState( null );
	const [ adding, setAdding ] = useState( false );
	const { data, total, isLoading, error, reload } = useCollection(
		'/staff/enrollments',
		view,
		( v ) => ( {
			course: filterValue( v, 'course_id' ) || 0,
			status: filterValue( v, 'status' ),
			user: params.get( 'user' ) || 0,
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
		courseField( courses ),
		{
			id: 'status',
			label: __( 'Status', 'wpinterface-lms' ),
			elements: Object.entries( STATUS ).map( ( [ value, label ] ) => ( {
				value,
				label,
			} ) ),
			filterBy: { operators: [ 'is' ] },
			enableSorting: false,
			getValue: ( { item } ) => item.status,
			render: ( { item } ) => STATUS[ item.status ] || item.status,
		},
		{
			id: 'progress',
			label: __( 'Progress', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.progress,
			render: ( { item } ) => <Progress value={ item.progress } />,
		},
		{
			id: 'enrolled_at',
			label: __( 'Enrolled', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.enrolled_at,
			render: ( { item } ) => siteDate( item.enrolled_at ),
		},
		{
			id: 'source',
			label: __( 'How', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.source,
			render: ( { item } ) => SOURCES[ item.source ] || item.source,
		},
	];
	const actions = [
		{
			id: 'cancel',
			label: __( 'Cancel enrollment', 'wpinterface-lms' ),
			isDestructive: true,
			supportsBulk: true,
			isEligible: ( item ) => item.status !== 'cancelled',
			callback: async ( items ) => {
				if (
					! ( await confirmAction(
						__(
							'Cancel the selected enrollments? Students keep their progress but lose access.',
							'wpinterface-lms'
						)
					) )
				) {
					return;
				}
				for ( const item of items ) {
					await act(
						{
							path: `${ NS }/enrollments/${ item.id }`,
							method: 'DELETE',
						},
						setNotice
					);
				}
				setNotice( {
					status: 'success',
					text: __( 'Enrollments cancelled.', 'wpinterface-lms' ),
				} );
				reload();
			},
		},
	];
	return (
		<div className="publms-manage-app">
			<div className="publms-manage-app__bar">
				{ boot.canEnroll && (
					<Button
						variant="primary"
						onClick={ () => setAdding( true ) }
					>
						{ __( 'Enroll a student', 'wpinterface-lms' ) }
					</Button>
				) }
			</div>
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
				getItemId={ ( item ) => String( item.id ) }
			/>
			{ adding && (
				<EnrollForm
					courses={ courses }
					onClose={ () => setAdding( false ) }
					onDone={ () => {
						setAdding( false );
						setNotice( {
							status: 'success',
							text: __(
								'Student enrolled. They got a welcome email.',
								'wpinterface-lms'
							),
						} );
						reload();
					} }
				/>
			) }
		</div>
	);
}
