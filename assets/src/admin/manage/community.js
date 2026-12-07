/**
 * LMS → Questions, LMS → Reviews and LMS → Instructors.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { DataViews } from '@wordpress/dataviews';
import { Button, Modal, TextareaControl } from '@wordpress/components';

import { siteDate } from '../labels';
import { confirmAction } from './confirm';
import {
	NS,
	NoticeBar,
	Person,
	act,
	courseField,
	filterValue,
	pages,
	useCollection,
	useCourseElements,
} from './shared';

function Thread( { question, onAnswered, onClose } ) {
	const [ text, setText ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const field = useRef();
	useEffect( () => {
		field.current?.focus();
	}, [] );
	const answer = async ( event ) => {
		event.preventDefault();
		setBusy( true );
		const result = await act(
			{
				path: `${ NS }/questions/${ question.id }/answers`,
				method: 'POST',
				data: { text },
			},
			setNotice
		);
		if ( result ) {
			await act(
				{
					path: `${ NS }/questions/${ question.id }/resolve`,
					method: 'POST',
					data: { resolved: true },
				},
				setNotice
			);
			onAnswered();
		}
		setBusy( false );
	};
	return (
		<Modal
			title={ sprintf(
				/* translators: %s: student name. */
				__( 'Question from %s', 'wpinterface-lms' ),
				question.author
			) }
			onRequestClose={ onClose }
			size="medium"
		>
			<p className="description">
				{ [ question.item_name, question.course ]
					.filter( Boolean )
					.join( ', ' ) }
			</p>
			<blockquote className="publms-thread__question">
				{ question.text }
			</blockquote>
			{ ( question.answers || [] ).map( ( a ) => (
				<div key={ a.id } className="publms-thread__answer">
					<strong>{ a.author }</strong> { a.text }
				</div>
			) ) }
			<form onSubmit={ answer } className="publms-modal-form">
				<NoticeBar
					notice={ notice }
					onRemove={ () => setNotice( null ) }
				/>
				<TextareaControl
					__nextHasNoMarginBottom
					ref={ field }
					label={ __( 'Your answer', 'wpinterface-lms' ) }
					value={ text }
					onChange={ setText }
					rows={ 4 }
					required
				/>
				<Button
					variant="primary"
					type="submit"
					isBusy={ busy }
					disabled={ busy || ! text.trim() }
				>
					{ __( 'Answer and mark answered', 'wpinterface-lms' ) }
				</Button>
			</form>
		</Modal>
	);
}

export function Questions() {
	const courses = useCourseElements();
	const [ view, setView ] = useState( {
		type: 'table',
		search: '',
		filters: [ { field: 'status', operator: 'is', value: 'open' } ],
		page: 1,
		perPage: 20,
		fields: [ 'text', 'course_id', 'answers', 'date' ],
		titleField: 'author',
		layout: {},
	} );
	const [ notice, setNotice ] = useState( null );
	const [ open, setOpen ] = useState( null );
	const { data, total, isLoading, error, reload } = useCollection(
		'/staff/questions',
		view,
		( v ) => ( {
			status: filterValue( v, 'status' ) || 'all',
			course: filterValue( v, 'course_id' ) || 0,
		} )
	);
	const fields = [
		{
			id: 'author',
			label: __( 'Student', 'wpinterface-lms' ),
			enableHiding: false,
			enableSorting: false,
			getValue: ( { item } ) => item.author,
		},
		{
			id: 'text',
			label: __( 'Question', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.text,
			render: ( { item } ) => (
				<span className="publms-clip">{ item.text }</span>
			),
		},
		{
			...courseField( courses ),
			render: ( { item } ) =>
				[ item.item_name, item.course ].filter( Boolean ).join( ', ' ),
		},
		{
			id: 'status',
			label: __( 'Status', 'wpinterface-lms' ),
			elements: [
				{
					value: 'open',
					label: __( 'Waiting for an answer', 'wpinterface-lms' ),
				},
				{
					value: 'answered',
					label: __( 'Answered', 'wpinterface-lms' ),
				},
			],
			filterBy: { operators: [ 'is' ] },
			enableSorting: false,
			getValue: ( { item } ) => ( item.resolved ? 'answered' : 'open' ),
			render: ( { item } ) =>
				item.resolved
					? __( 'Answered', 'wpinterface-lms' )
					: __( 'Waiting', 'wpinterface-lms' ),
		},
		{
			id: 'answers',
			label: __( 'Replies', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => ( item.answers || [] ).length,
		},
		{
			id: 'date',
			label: __( 'Asked', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.date,
			render: ( { item } ) => siteDate( item.date ),
		},
	];
	const actions = [
		{
			id: 'answer',
			label: __( 'Answer', 'wpinterface-lms' ),
			isPrimary: true,
			callback: ( items ) => setOpen( items[ 0 ] ),
		},
		{
			id: 'resolve',
			label: __( 'Mark answered', 'wpinterface-lms' ),
			supportsBulk: true,
			isEligible: ( item ) => ! item.resolved,
			callback: async ( items ) => {
				for ( const item of items ) {
					await act(
						{
							path: `${ NS }/questions/${ item.id }/resolve`,
							method: 'POST',
							data: { resolved: true },
						},
						setNotice
					);
				}
				reload();
			},
		},
		{
			id: 'reopen',
			label: __( 'Open again', 'wpinterface-lms' ),
			isEligible: ( item ) => item.resolved,
			callback: async ( items ) => {
				await act(
					{
						path: `${ NS }/questions/${ items[ 0 ].id }/resolve`,
						method: 'POST',
						data: { resolved: false },
					},
					setNotice
				);
				reload();
			},
		},
		{
			id: 'view',
			label: __( 'View on the site', 'wpinterface-lms' ),
			callback: ( items ) => window.open( items[ 0 ].link, '_blank' ),
		},
		{
			id: 'trash',
			label: __( 'Trash', 'wpinterface-lms' ),
			isDestructive: true,
			supportsBulk: true,
			callback: async ( items ) => {
				if (
					! ( await confirmAction(
						__(
							'Move the selected questions to the trash?',
							'wpinterface-lms'
						)
					) )
				) {
					return;
				}
				for ( const item of items ) {
					await act(
						{
							path: `${ NS }/questions/${ item.id }/trash`,
							method: 'POST',
						},
						setNotice
					);
				}
				reload();
			},
		},
	];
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
				getItemId={ ( item ) => String( item.id ) }
			/>
			{ open && (
				<Thread
					question={ open }
					onClose={ () => setOpen( null ) }
					onAnswered={ () => {
						setOpen( null );
						setNotice( {
							status: 'success',
							text: __(
								'Answer posted. The student gets an email.',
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

const REVIEW_STATUS = {
	approved: __( 'Approved', 'wpinterface-lms' ),
	unapproved: __( 'Waiting for approval', 'wpinterface-lms' ),
	spam: __( 'Spam', 'wpinterface-lms' ),
};

export function Reviews() {
	const courses = useCourseElements();
	const [ view, setView ] = useState( {
		type: 'table',
		search: '',
		filters: [],
		page: 1,
		perPage: 20,
		fields: [ 'rating', 'text', 'course_id', 'status', 'date' ],
		titleField: 'author',
		layout: {},
	} );
	const [ notice, setNotice ] = useState( null );
	const { data, total, isLoading, error, reload } = useCollection(
		'/staff/reviews',
		view,
		( v ) => ( {
			status:
				{ approved: 'approve', unapproved: 'hold', spam: 'spam' }[
					filterValue( v, 'status' )
				] || 'all',
			course: filterValue( v, 'course_id' ) || 0,
		} )
	);
	const moderate = ( action, message ) => async ( items ) => {
		for ( const item of items ) {
			await act(
				{
					path: `${ NS }/reviews/${ item.id }/moderate`,
					method: 'POST',
					data: { action },
				},
				setNotice
			);
		}
		setNotice( { status: 'success', text: message } );
		reload();
	};
	const fields = [
		{
			id: 'author',
			label: __( 'Student', 'wpinterface-lms' ),
			enableHiding: false,
			enableSorting: false,
			getValue: ( { item } ) => item.author,
		},
		{
			id: 'rating',
			label: __( 'Rating', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.rating,
			render: ( { item } ) => (
				<span
					className="publms-rating-cell"
					aria-label={ sprintf(
						/* translators: %d: stars. */
						__( '%d out of 5', 'wpinterface-lms' ),
						item.rating
					) }
				>
					{ '★'.repeat( item.rating ) }
					<span aria-hidden="true">
						{ '★'.repeat( 5 - item.rating ) }
					</span>
				</span>
			),
		},
		{
			id: 'text',
			label: __( 'Review', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.text,
			render: ( { item } ) => (
				<span className="publms-clip">{ item.text || '—' }</span>
			),
		},
		{
			...courseField( courses ),
			render: ( { item } ) => item.course_title,
		},
		{
			id: 'status',
			label: __( 'Status', 'wpinterface-lms' ),
			elements: Object.entries( REVIEW_STATUS ).map(
				( [ value, label ] ) => ( { value, label } )
			),
			filterBy: { operators: [ 'is' ] },
			enableSorting: false,
			getValue: ( { item } ) => item.status,
			render: ( { item } ) => REVIEW_STATUS[ item.status ] || item.status,
		},
		{
			id: 'date',
			label: __( 'Date', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.date,
			render: ( { item } ) => siteDate( item.date ),
		},
	];
	const actions = [
		{
			id: 'approve',
			label: __( 'Approve', 'wpinterface-lms' ),
			isPrimary: true,
			supportsBulk: true,
			isEligible: ( item ) => item.status !== 'approved',
			callback: moderate(
				'approve',
				__( 'Approved.', 'wpinterface-lms' )
			),
		},
		{
			id: 'hold',
			label: __( 'Unapprove', 'wpinterface-lms' ),
			supportsBulk: true,
			isEligible: ( item ) => item.status === 'approved',
			callback: moderate(
				'hold',
				__( 'Unapproved.', 'wpinterface-lms' )
			),
		},
		{
			id: 'spam',
			label: __( 'Mark as spam', 'wpinterface-lms' ),
			supportsBulk: true,
			callback: moderate(
				'spam',
				__( 'Marked as spam.', 'wpinterface-lms' )
			),
		},
		{
			id: 'trash',
			label: __( 'Trash', 'wpinterface-lms' ),
			isDestructive: true,
			supportsBulk: true,
			callback: moderate(
				'trash',
				__( 'Moved to the trash.', 'wpinterface-lms' )
			),
		},
	];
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
				getItemId={ ( item ) => String( item.id ) }
			/>
		</div>
	);
}

const INSTRUCTOR_STATUS = {
	pending: __( 'Applied', 'wpinterface-lms' ),
	approved: __( 'Instructor', 'wpinterface-lms' ),
	declined: __( 'Declined', 'wpinterface-lms' ),
};

function Decline( { person, onDone, onClose } ) {
	const [ note, setNote ] = useState( '' );
	const [ notice, setNotice ] = useState( null );
	const submit = async ( event ) => {
		event.preventDefault();
		const result = await act(
			{
				path: `${ NS }/instructors/${ person.id }/decline`,
				method: 'POST',
				data: { note },
			},
			setNotice
		);
		if ( result ) {
			onDone();
		}
	};
	return (
		<Modal
			title={ sprintf(
				/* translators: %s: name. */
				__( 'Decline %s', 'wpinterface-lms' ),
				person.name
			) }
			onRequestClose={ onClose }
		>
			<form onSubmit={ submit } className="publms-modal-form">
				<NoticeBar
					notice={ notice }
					onRemove={ () => setNotice( null ) }
				/>
				<TextareaControl
					__nextHasNoMarginBottom
					label={ __(
						'A note for the applicant (optional)',
						'wpinterface-lms'
					) }
					value={ note }
					onChange={ setNote }
					rows={ 3 }
				/>
				<Button variant="primary" type="submit" isDestructive>
					{ __( 'Decline application', 'wpinterface-lms' ) }
				</Button>
			</form>
		</Modal>
	);
}

export function Instructors() {
	const [ view, setView ] = useState( {
		type: 'table',
		search: '',
		filters: [],
		page: 1,
		perPage: 20,
		fields: [ 'status', 'message', 'courses', 'applied_at' ],
		titleField: 'name',
		layout: {},
	} );
	const [ notice, setNotice ] = useState( null );
	const [ declining, setDeclining ] = useState( null );
	const { data, total, isLoading, error, reload } = useCollection(
		'/instructors',
		view,
		( v ) => ( { status: filterValue( v, 'status' ) } )
	);
	const decide = ( action, message ) => async ( items ) => {
		for ( const item of items ) {
			await act(
				{
					path: `${ NS }/instructors/${ item.id }/${ action }`,
					method: 'POST',
				},
				setNotice
			);
		}
		setNotice( { status: 'success', text: message } );
		reload();
	};
	const fields = [
		{
			id: 'name',
			label: __( 'Person', 'wpinterface-lms' ),
			enableHiding: false,
			enableSorting: false,
			getValue: ( { item } ) => item.name,
			render: ( { item } ) => <Person item={ item } />,
		},
		{
			id: 'status',
			label: __( 'Status', 'wpinterface-lms' ),
			elements: Object.entries( INSTRUCTOR_STATUS ).map(
				( [ value, label ] ) => ( { value, label } )
			),
			filterBy: { operators: [ 'is' ] },
			enableSorting: false,
			getValue: ( { item } ) => item.status,
			render: ( { item } ) => INSTRUCTOR_STATUS[ item.status ] || '—',
		},
		{
			id: 'message',
			label: __( 'Application', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.message,
			render: ( { item } ) => (
				<span className="publms-clip">{ item.message || '—' }</span>
			),
		},
		{
			id: 'courses',
			label: __( 'Published courses', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.courses,
		},
		{
			id: 'applied_at',
			label: __( 'Applied', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.applied_at,
			render: ( { item } ) => siteDate( item.applied_at ),
		},
	];
	const actions = [
		{
			id: 'approve',
			label: __( 'Approve', 'wpinterface-lms' ),
			isPrimary: true,
			supportsBulk: true,
			isEligible: ( item ) => item.status !== 'approved',
			callback: decide(
				'approve',
				__(
					'Approved. They got an email and can create courses now.',
					'wpinterface-lms'
				)
			),
		},
		{
			id: 'decline',
			label: __( 'Decline', 'wpinterface-lms' ),
			isEligible: ( item ) => item.status === 'pending',
			callback: ( items ) => setDeclining( items[ 0 ] ),
		},
		{
			id: 'revoke',
			label: __( 'Remove instructor role', 'wpinterface-lms' ),
			isDestructive: true,
			isEligible: ( item ) => item.status === 'approved',
			callback: async ( items ) => {
				if (
					! ( await confirmAction(
						__(
							'Remove the instructor role? Their courses stay.',
							'wpinterface-lms'
						)
					) )
				) {
					return;
				}
				await decide(
					'revoke',
					__( 'Instructor role removed.', 'wpinterface-lms' )
				)( items );
			},
		},
	];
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
				getItemId={ ( item ) => String( item.id ) }
			/>
			{ declining && (
				<Decline
					person={ declining }
					onClose={ () => setDeclining( null ) }
					onDone={ () => {
						setDeclining( null );
						setNotice( {
							status: 'success',
							text: __(
								'Application declined. They got an email.',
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
