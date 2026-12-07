/**
 * A quiz's questions: list, add, edit, delete and reorder.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	Button,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
	TextareaControl,
} from '@wordpress/components';

import { useBuilder } from './Builder';
import { editorFor, defaultDefinition } from './QuestionEditors';
import { MediaPicker } from './SettingsForm';
import { confirmAction } from '../confirm';

function QuestionForm( { types, question, onSave, onCancel } ) {
	const [ draft, setDraft ] = useState( question );
	const [ error, setError ] = useState( null );
	// The description of an image is checked next to its field, where the person is looking.
	const [ altError, setAltError ] = useState( '' );
	const [ isImage, setIsImage ] = useState( false );
	const altField = useRef( null );
	const Editor = editorFor( draft.type );
	const update = ( changes ) => setDraft( { ...draft, ...changes } );
	const altMessage = __(
		'Describe the image for people who cannot see it.',
		'wpinterface-lms'
	);
	const flagAlt = ( message ) => {
		setAltError( message );
		window.requestAnimationFrame( () => altField.current?.focus() );
	};

	return (
		<div className="publms-question-form">
			{ error && (
				<Notice status="error" onRemove={ () => setError( null ) }>
					{ error }
				</Notice>
			) }
			<SelectControl
				__nextHasNoMarginBottom
				label={ __( 'Type', 'wpinterface-lms' ) }
				value={ draft.type }
				options={ types.map( ( t ) => ( {
					value: t.value,
					label: t.label,
				} ) ) }
				onChange={ ( type ) => {
					// A new type starts its answers again but keeps the question's media.
					const fresh = defaultDefinition( type );
					update( {
						type,
						...fresh,
						options: {
							...( fresh.options || {} ),
							...( draft.options?.media
								? { media: draft.options.media }
								: {} ),
						},
					} );
				} }
			/>
			<TextareaControl
				__nextHasNoMarginBottom
				label={ __( 'Question', 'wpinterface-lms' ) }
				rows={ 2 }
				value={ draft.title }
				onChange={ ( title ) => update( { title } ) }
			/>
			{ Editor ? (
				<Editor
					options={ draft.options }
					answer={ draft.answer }
					onChange={ ( options, answer ) =>
						update( { options, answer } )
					}
				/>
			) : (
				<p>
					{ __(
						'This question type has no editor.',
						'wpinterface-lms'
					) }
				</p>
			) }
			<MediaPicker
				label={ __( 'Image or sound (optional)', 'wpinterface-lms' ) }
				help={ __(
					'Shown between the question and the answers.',
					'wpinterface-lms'
				) }
				library={ [ 'image', 'audio' ] }
				value={ draft.options?.media?.attachment_id || 0 }
				onChange={ ( id ) => {
					setAltError( '' );
					update( {
						options: {
							...draft.options,
							media: id
								? {
										...( draft.options?.media || {} ),
										attachment_id: id,
									}
								: undefined,
						},
					} );
				} }
				onPick={ ( picked ) => {
					setIsImage( picked.type === 'image' );
					// The Media Library's own description, when the question has none yet.
					setDraft( ( current ) =>
						current.options?.media && ! current.options.media.alt
							? {
									...current,
									options: {
										...current.options,
										media: {
											...current.options.media,
											alt: picked.alt || '',
										},
									},
								}
							: current
					);
				} }
			/>
			{ !! draft.options?.media?.attachment_id && (
				<TextControl
					__nextHasNoMarginBottom
					label={ __(
						'Describe it for people who cannot see or hear it',
						'wpinterface-lms'
					) }
					help={ __( 'Needed for images.', 'wpinterface-lms' ) }
					ref={ altField }
					aria-invalid={ altError ? 'true' : undefined }
					aria-describedby={
						altError ? 'publms-question-alt-error' : undefined
					}
					className={ altError ? 'is-invalid' : undefined }
					value={ draft.options.media.alt || '' }
					onChange={ ( alt ) => {
						setAltError( '' );
						update( {
							options: {
								...draft.options,
								media: { ...draft.options.media, alt },
							},
						} );
					} }
				/>
			) }
			{ altError && (
				<p
					id="publms-question-alt-error"
					className="publms-field-error"
					role="alert"
				>
					{ altError }
				</p>
			) }
			<TextControl
				__nextHasNoMarginBottom
				type="number"
				min={ 0 }
				step="0.5"
				label={ __( 'Points', 'wpinterface-lms' ) }
				value={ draft.points }
				onChange={ ( points ) =>
					update( { points: Number( points ) } )
				}
			/>
			<TextareaControl
				__nextHasNoMarginBottom
				label={ __(
					'Explanation (shown after answering)',
					'wpinterface-lms'
				) }
				rows={ 2 }
				value={ draft.explanation || '' }
				onChange={ ( explanation ) => update( { explanation } ) }
			/>
			<p>
				<Button
					variant="primary"
					onClick={ async () => {
						const media = draft.options?.media;
						if (
							isImage &&
							media?.attachment_id &&
							! `${ media.alt || '' }`.trim()
						) {
							flagAlt( altMessage );
							return;
						}
						try {
							await onSave( draft );
						} catch ( e ) {
							if ( e.code === 'publms_question_alt' ) {
								flagAlt( e.message );
							} else {
								setError( e.message );
							}
						}
					} }
				>
					{ __( 'Save question', 'wpinterface-lms' ) }
				</Button>{ ' ' }
				<Button onClick={ onCancel }>
					{ __( 'Cancel', 'wpinterface-lms' ) }
				</Button>
			</p>
		</div>
	);
}

export function Questions( { quizId } ) {
	const { api, state } = useBuilder();
	const [ data, setData ] = useState( null );
	const [ editing, setEditing ] = useState( null ); // null | 'new' | question
	const [ error, setError ] = useState( null );

	const load = () =>
		api
			.questions( quizId )
			.then( setData )
			.catch( ( e ) => setError( e.message ) );

	useEffect( () => {
		load();
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ quizId ] );

	if ( error ) {
		return (
			<Notice status="error" isDismissible={ false }>
				{ error }
			</Notice>
		);
	}
	if ( ! data ) {
		return <Spinner />;
	}

	const types = data.types || state.meta.questionTypes;

	const save = async ( draft ) => {
		if ( draft.id ) {
			await api.updateQuestion( quizId, draft.id, draft );
		} else {
			await api.addQuestion( quizId, draft );
		}
		setEditing( null );
		await load();
	};

	const move = async ( index, to ) => {
		if ( to < 0 || to >= data.questions.length ) {
			return;
		}
		const order = data.questions.map( ( q ) => q.id );
		const [ id ] = order.splice( index, 1 );
		order.splice( to, 0, id );
		await api.reorderQuestions( quizId, order );
		await load();
	};

	return (
		<div className="publms-questions">
			<p className="description">
				{ sprintf(
					/* translators: 1: "3 questions", 2: "5 points". */
					__( '%1$s, %2$s.', 'wpinterface-lms' ),
					sprintf(
						/* translators: %d: number of questions. */
						_n(
							'%d question',
							'%d questions',
							Number( data.totals.count ),
							'wpinterface-lms'
						),
						data.totals.count
					),
					sprintf(
						/* translators: %s: total points. */
						_n(
							'%s point',
							'%s points',
							Number( data.totals.points ),
							'wpinterface-lms'
						),
						data.totals.points
					)
				) }
			</p>
			<ol className="publms-questions__list">
				{ data.questions.map( ( question, index ) => (
					<li key={ question.id } className="publms-questions__item">
						{ editing && editing.id === question.id ? (
							<QuestionForm
								types={ types }
								question={ editing }
								onSave={ save }
								onCancel={ () => setEditing( null ) }
							/>
						) : (
							<>
								<span className="publms-questions__title">
									{ question.title }
								</span>
								<span className="publms-questions__meta">
									{ types.find(
										( t ) => t.value === question.type
									)?.label || question.type }
									{ ' · ' }
									{ sprintf(
										/* translators: %s: points. */
										_n(
											'%s point',
											'%s points',
											Number( question.points ),
											'wpinterface-lms'
										),
										question.points
									) }
								</span>
								<span className="publms-questions__actions">
									<Button
										size="small"
										onClick={ () =>
											move( index, index - 1 )
										}
										aria-label={ __(
											'Move up',
											'wpinterface-lms'
										) }
									>
										↑
									</Button>
									<Button
										size="small"
										onClick={ () =>
											move( index, index + 1 )
										}
										aria-label={ __(
											'Move down',
											'wpinterface-lms'
										) }
									>
										↓
									</Button>
									<Button
										size="small"
										variant="secondary"
										onClick={ () => setEditing( question ) }
									>
										{ __( 'Edit', 'wpinterface-lms' ) }
									</Button>
									<Button
										size="small"
										isDestructive
										onClick={ async () => {
											if (
												confirmAction(
													__(
														'Delete this question?',
														'wpinterface-lms'
													)
												)
											) {
												await api.deleteQuestion(
													quizId,
													question.id
												);
												await load();
											}
										} }
									>
										{ __( 'Delete', 'wpinterface-lms' ) }
									</Button>
								</span>
							</>
						) }
					</li>
				) ) }
			</ol>
			{ editing === 'new' ? (
				<QuestionForm
					types={ types }
					question={ {
						type: types[ 0 ]?.value || 'single_choice',
						title: '',
						points: 1,
						explanation: '',
						...defaultDefinition(
							types[ 0 ]?.value || 'single_choice'
						),
					} }
					onSave={ save }
					onCancel={ () => setEditing( null ) }
				/>
			) : (
				<Button variant="primary" onClick={ () => setEditing( 'new' ) }>
					{ __( 'Add question', 'wpinterface-lms' ) }
				</Button>
			) }
		</div>
	);
}
