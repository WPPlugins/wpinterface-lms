/**
 * The inspector: the selected course, section or item.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	Button,
	Notice,
	Panel,
	PanelBody,
	SelectControl,
	Spinner,
	TextControl,
	ToggleControl,
} from '@wordpress/components';

import { useBuilder } from './Builder';
import { statusLabel } from '../../admin/labels';
import { SettingsForm } from './SettingsForm';
import { Questions } from './Questions';
import { ProtectedFiles } from './ProtectedFiles';
import { panelsFor } from '../extend';
import { createSaver } from '../saver';

// Fields the person edits in the inspector. The local copy is the truth for these: a save's
// answer never overwrites them, so typing during a request is never undone.
const EDITED = [ 'title', 'status', 'preview', 'content', 'settings' ];

const withoutEdited = ( data ) =>
	Object.fromEntries(
		Object.entries( data || {} ).filter(
			( [ key ] ) => ! EDITED.includes( key )
		)
	);

/**
 * A saver that merges changes made in quick succession and sends what is pending when the
 * panel closes, so no edit is ever dropped.
 *
 * @param {Function} send Receives the merged patch.
 * @return {Function} queue( changes ).
 */
function useSaver( send ) {
	const sendRef = useRef( send );
	sendRef.current = send;
	const saver = useRef( null );
	if ( ! saver.current ) {
		saver.current = createSaver( ( data ) => sendRef.current( data ) );
	}
	useEffect( () => () => saver.current.flush(), [] );
	return saver.current.queue;
}

function CoursePanel() {
	const { state, dispatch, api, courseId, boot } = useBuilder();
	const course = state.course;
	const [ settings, setSettings ] = useState( course.settings || {} );
	const [ saved, setSaved ] = useState( null );

	const save = useSaver( async ( data ) => {
		try {
			const updated = await api.updateCourse( courseId, data );
			dispatch( {
				type: 'SET_COURSE',
				course: withoutEdited( updated ),
			} );
			setSaved( __( 'Saved.', 'wpinterface-lms' ) );
		} catch ( error ) {
			setSaved( error.message );
		}
	} );

	const onSetting = ( key, value ) => {
		const next = { ...settings, [ key ]: value };
		setSettings( next );
		save( { settings: { [ key ]: value } } );
	};

	const extra = panelsFor( 'course', { course } );

	return (
		<Panel>
			<PanelBody title={ __( 'Course', 'wpinterface-lms' ) }>
				<TextControl
					__nextHasNoMarginBottom
					label={ __( 'Title', 'wpinterface-lms' ) }
					value={ course.title }
					onChange={ ( title ) => {
						dispatch( { type: 'SET_COURSE', course: { title } } );
						save( { title } );
					} }
				/>
				<SelectControl
					__nextHasNoMarginBottom
					label={ __( 'Status', 'wpinterface-lms' ) }
					value={ course.status }
					disabled={ !! boot.assistant }
					help={
						boot.assistant
							? __(
									'Teaching assistants edit content; the instructor publishes.',
									'wpinterface-lms'
								)
							: undefined
					}
					options={ [
						// The current status is always listed, so the select never misreports
						// a course someone without publishing rights is looking at.
						...( ! state.meta.canPublish &&
						! [ 'draft', 'pending' ].includes( course.status )
							? [
									{
										value: course.status,
										label: statusLabel( course.status ),
									},
								]
							: [] ),
						{
							value: 'draft',
							label: __( 'Draft', 'wpinterface-lms' ),
						},
						{
							value: 'pending',
							label: __( 'Pending review', 'wpinterface-lms' ),
						},
						...( state.meta.canPublish
							? [
									{
										value: 'publish',
										label: __(
											'Published',
											'wpinterface-lms'
										),
									},
									{
										value: 'private',
										label: __(
											'Private',
											'wpinterface-lms'
										),
									},
								]
							: [] ),
					] }
					onChange={ ( status ) => {
						dispatch( { type: 'SET_COURSE', course: { status } } );
						save( { status } );
					} }
				/>
				{ saved && <p className="description">{ saved }</p> }
			</PanelBody>
			<PanelBody
				title={ __( 'Settings', 'wpinterface-lms' ) }
				initialOpen={ false }
			>
				<SettingsForm
					schema={ state.meta.schema.publms_course }
					values={ settings }
					onChange={ onSetting }
				/>
			</PanelBody>
			{ extra.map( ( panel ) => (
				<PanelBody
					key={ panel.id }
					title={ panel.title }
					initialOpen={ false }
				>
					{ panel.render( { course, builder: useBuilder } ) }
				</PanelBody>
			) ) }
		</Panel>
	);
}

function PostPanel( { kind, id } ) {
	const { state, dispatch, commit, api, courseId } = useBuilder();
	const [ post, setPost ] = useState( null );
	const [ error, setError ] = useState( null );

	useEffect( () => {
		let live = true;
		setPost( null );
		api.getPost( courseId, id )
			.then( ( data ) => live && setPost( data ) )
			.catch( ( e ) => live && setError( e.message ) );
		return () => {
			live = false;
		};
	}, [ api, courseId, id ] );

	const save = useSaver( ( data ) =>
		commit(
			( version ) => api.updatePost( courseId, version, id, data ),
			( response ) => {
				setPost( ( current ) => ( {
					...current,
					...withoutEdited( response ),
					curriculum: undefined,
				} ) );
				return response.curriculum;
			}
		)
	);

	if ( error ) {
		return (
			<Notice status="error" isDismissible={ false }>
				{ error }
			</Notice>
		);
	}
	if ( ! post ) {
		return <Spinner />;
	}

	const typeLabel =
		state.meta.itemTypes.find( ( t ) => t.value === post.type )?.label ||
		__( 'Section', 'wpinterface-lms' );
	const schema = state.meta.schema[ `publms_${ post.type }` ];
	const extra = panelsFor( kind, { post } );

	const general = (
		<>
			<TextControl
				__nextHasNoMarginBottom
				label={ __( 'Title', 'wpinterface-lms' ) }
				value={ post.title }
				onChange={ ( title ) => {
					setPost( ( current ) => ( { ...current, title } ) );
					dispatch( { type: 'RENAME', id, kind, title } );
					save( { title } );
				} }
			/>
			{ kind === 'item' && (
				<>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Published', 'wpinterface-lms' ) }
						help={ __(
							'Draft items are hidden from students.',
							'wpinterface-lms'
						) }
						checked={ post.status === 'publish' }
						onChange={ ( on ) => {
							const status = on ? 'publish' : 'draft';
							setPost( ( current ) => ( {
								...current,
								status,
							} ) );
							dispatch( {
								type: 'PATCH_ITEM',
								id,
								changes: { status },
							} );
							save( { status } );
						} }
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Free preview', 'wpinterface-lms' ) }
						help={ __(
							'Visitors can open it without enrolling.',
							'wpinterface-lms'
						) }
						checked={ !! post.preview }
						onChange={ ( preview ) => {
							setPost( ( current ) => ( {
								...current,
								preview,
							} ) );
							dispatch( {
								type: 'PATCH_ITEM',
								id,
								changes: { preview },
							} );
							save( { preview } );
						} }
					/>
					<p>
						<Button variant="secondary" href={ post.edit_link }>
							{ __(
								'Edit content in the editor',
								'wpinterface-lms'
							) }
						</Button>{ ' ' }
						<Button
							variant="link"
							href={ post.link }
							target="_blank"
						>
							{ __( 'View', 'wpinterface-lms' ) }
						</Button>
					</p>
				</>
			) }
		</>
	);

	// Stacked sections, not tabs: everything about the selection is on one scrolling panel.
	const sections = [
		{ name: 'general', title: typeLabel, content: general },
	];
	if ( schema ) {
		sections.push( {
			name: 'settings',
			title: __( 'Settings', 'wpinterface-lms' ),
			content: (
				<>
					<SettingsForm
						schema={ schema }
						values={ post.settings }
						paid={
							( state.course?.settings?.enrollment_mode ||
								'free' ) !== 'free'
						}
						onChange={ ( key, value ) => {
							const settings = {
								...post.settings,
								[ key ]: value,
							};
							setPost( ( current ) => ( {
								...current,
								settings,
							} ) );
							save( { settings } );
						} }
					/>
					{ post.type === 'lesson' && (
						<ProtectedFiles lessonId={ id } />
					) }
				</>
			),
		} );
	}
	if ( post.type === 'quiz' ) {
		sections.push( {
			name: 'questions',
			title: __( 'Questions', 'wpinterface-lms' ),
			content: <Questions quizId={ id } />,
		} );
	}
	extra.forEach( ( panel ) =>
		sections.push( {
			name: panel.id,
			title: panel.title,
			content: panel.render( { post, setPost, save } ),
			closed: true,
		} )
	);

	return (
		<Panel className="publms-inspector__sections">
			{ sections.map( ( section ) => (
				<PanelBody
					key={ section.name }
					title={ section.title }
					initialOpen={ ! section.closed }
				>
					{ section.content }
				</PanelBody>
			) ) }
		</Panel>
	);
}

export function Inspector() {
	const { state, dispatch, courseId } = useBuilder();
	const selected = state.selected;
	if ( ! selected || selected.kind === 'course' ) {
		return <CoursePanel />;
	}
	return (
		<>
			<Button
				className="publms-inspector__back"
				variant="link"
				onClick={ () =>
					dispatch( {
						type: 'SELECT',
						selected: { kind: 'course', id: courseId },
					} )
				}
			>
				{ __( '← Course settings', 'wpinterface-lms' ) }
			</Button>
			<PostPanel
				key={ `${ selected.kind }-${ selected.id }` }
				kind={ selected.kind }
				id={ selected.id }
			/>
		</>
	);
}
