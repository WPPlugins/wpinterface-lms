/**
 * LMS → Announcements (plan L9): post news to a course's students; instructors see their own
 * courses only.
 */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { DataViews } from '@wordpress/dataviews';
import {
	Button,
	ComboboxControl,
	Modal,
	TextControl,
	TextareaControl,
} from '@wordpress/components';

import { siteDate } from '../labels';
import { confirmAction } from './confirm';
import {
	NS,
	NoticeBar,
	act,
	courseField,
	filterValue,
	pages,
	useCollection,
	useCourseElements,
} from './shared';

function PostForm( { courses, onClose, onDone } ) {
	const [ course, setCourse ] = useState( null );
	const [ title, setTitle ] = useState( '' );
	const [ content, setContent ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const submit = async ( event ) => {
		event.preventDefault();
		setBusy( true );
		const result = await act(
			{
				path: `${ NS }/announcements`,
				method: 'POST',
				data: { course, title, content },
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
			title={ __( 'New announcement', 'wpinterface-lms' ) }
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
					label={ __( 'Title', 'wpinterface-lms' ) }
					value={ title }
					onChange={ setTitle }
					required
				/>
				<TextareaControl
					__nextHasNoMarginBottom
					label={ __( 'Message', 'wpinterface-lms' ) }
					help={ __(
						'Every enrolled student gets a notification, and an email when announcement emails are on.',
						'wpinterface-lms'
					) }
					rows={ 6 }
					value={ content }
					onChange={ setContent }
				/>
				<div className="publms-modal-form__actions">
					<Button
						variant="primary"
						type="submit"
						isBusy={ busy }
						disabled={ busy || ! course || ! title }
					>
						{ __( 'Post to students', 'wpinterface-lms' ) }
					</Button>
				</div>
			</form>
		</Modal>
	);
}

export function Announcements() {
	const courses = useCourseElements();
	const [ view, setView ] = useState( {
		type: 'table',
		search: '',
		filters: [],
		page: 1,
		perPage: 20,
		fields: [ 'course_id', 'author', 'created_at' ],
		titleField: 'title',
		layout: {},
	} );
	const [ notice, setNotice ] = useState( null );
	const [ posting, setPosting ] = useState( false );
	const { data, total, isLoading, error, reload } = useCollection(
		'/announcements',
		view,
		( v ) => ( { course: filterValue( v, 'course_id' ) || 0 } )
	);
	const fields = [
		{
			id: 'title',
			label: __( 'Announcement', 'wpinterface-lms' ),
			enableHiding: false,
			enableSorting: false,
			getValue: ( { item } ) => item.title,
			render: ( { item } ) => (
				<span>
					<strong>{ item.title }</strong>
					<span className="publms-clip publms-muted">
						{ item.content.replace( /<[^>]+>/g, '' ) }
					</span>
				</span>
			),
		},
		courseField( courses ),
		{
			id: 'author',
			label: __( 'By', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.author,
		},
		{
			id: 'created_at',
			label: __( 'Posted', 'wpinterface-lms' ),
			enableSorting: false,
			getValue: ( { item } ) => item.created_at,
			render: ( { item } ) => siteDate( item.created_at ),
		},
	];
	const actions = [
		{
			id: 'delete',
			label: __( 'Delete', 'wpinterface-lms' ),
			isDestructive: true,
			supportsBulk: true,
			callback: async ( items ) => {
				if (
					! ( await confirmAction(
						__(
							'Delete the selected announcements? Notifications already sent stay with students.',
							'wpinterface-lms'
						)
					) )
				) {
					return;
				}
				for ( const item of items ) {
					await act(
						{
							path: `${ NS }/announcements/${ item.id }`,
							method: 'DELETE',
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
			<div className="publms-manage-app__bar">
				<Button variant="primary" onClick={ () => setPosting( true ) }>
					{ __( 'New announcement', 'wpinterface-lms' ) }
				</Button>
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
			{ posting && (
				<PostForm
					courses={ courses }
					onClose={ () => setPosting( false ) }
					onDone={ () => {
						setPosting( false );
						setNotice( {
							status: 'success',
							text: __(
								'Posted. Students will see it in their notifications.',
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
