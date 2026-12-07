/**
 * Editors for the free question types. Each receives { options, answer, onChange(options,
 * answer) }. Pro registers its own through window.publms.builder.registerQuestionEditor.
 */
import { __ } from '@wordpress/i18n';
import {
	Button,
	CheckboxControl,
	RadioControl,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';

import { questionEditor } from '../extend';

let counter = 0;
const nextId = () =>
	`c${ Date.now().toString( 36 ) }${ ( counter++ ).toString( 36 ) }`;

export function defaultDefinition( type ) {
	switch ( type ) {
		case 'true_false':
			return { options: {}, answer: { correct: true } };
		case 'single_choice':
			return {
				options: {
					choices: [
						{ id: nextId(), text: '' },
						{ id: nextId(), text: '' },
					],
					shuffle: false,
				},
				answer: { correct: '' },
			};
		case 'multiple_choice':
			return {
				options: {
					choices: [
						{ id: nextId(), text: '' },
						{ id: nextId(), text: '' },
					],
					shuffle: false,
					partial: false,
				},
				answer: { correct: [] },
			};
		case 'short_answer':
			return {
				options: { case_sensitive: false },
				answer: { accepted: [ '' ] },
			};
		case 'open_ended':
			return {
				options: { min_words: 0, max_words: 0 },
				answer: { model: '' },
			};
		default:
			return { options: {}, answer: {} };
	}
}

export function ChoicesEditor( { options, answer, onChange, multiple } ) {
	const choices = options.choices || [];
	const setChoices = ( next ) =>
		onChange( { ...options, choices: next }, answer );
	const correct = multiple ? answer.correct || [] : answer.correct;
	return (
		<div className="publms-choices">
			{ choices.map( ( choice, i ) => (
				<div key={ choice.id } className="publms-choices__row">
					{ multiple ? (
						<CheckboxControl
							__nextHasNoMarginBottom
							label={ __( 'Correct', 'wpinterface-lms' ) }
							checked={ correct.includes( choice.id ) }
							onChange={ ( on ) =>
								onChange( options, {
									correct: on
										? [ ...correct, choice.id ]
										: correct.filter(
												( id ) => id !== choice.id
											),
								} )
							}
						/>
					) : (
						<RadioControl
							className="publms-choices__radio"
							label={ __( 'Correct', 'wpinterface-lms' ) }
							hideLabelFromVision
							selected={ correct === choice.id ? choice.id : '' }
							options={ [ { value: choice.id, label: '' } ] }
							onChange={ () =>
								onChange( options, { correct: choice.id } )
							}
						/>
					) }
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Choice', 'wpinterface-lms' ) }
						hideLabelFromVision
						value={ choice.text }
						onChange={ ( text ) =>
							setChoices(
								choices.map( ( c, j ) =>
									j === i ? { ...c, text } : c
								)
							)
						}
					/>
					<Button
						size="small"
						isDestructive
						disabled={ choices.length <= 2 }
						onClick={ () =>
							setChoices( choices.filter( ( _, j ) => j !== i ) )
						}
						aria-label={ __( 'Remove choice', 'wpinterface-lms' ) }
					>
						×
					</Button>
				</div>
			) ) }
			<Button
				variant="link"
				onClick={ () =>
					setChoices( [ ...choices, { id: nextId(), text: '' } ] )
				}
			>
				+ { __( 'Add choice', 'wpinterface-lms' ) }
			</Button>
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __( 'Shuffle choices', 'wpinterface-lms' ) }
				checked={ !! options.shuffle }
				onChange={ ( shuffle ) =>
					onChange( { ...options, shuffle }, answer )
				}
			/>
			{ multiple && (
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __( 'Partial credit', 'wpinterface-lms' ) }
					checked={ !! options.partial }
					onChange={ ( partial ) =>
						onChange( { ...options, partial }, answer )
					}
				/>
			) }
		</div>
	);
}

function TrueFalseEditor( { options, answer, onChange } ) {
	return (
		<RadioControl
			label={ __( 'Correct answer', 'wpinterface-lms' ) }
			selected={ answer.correct ? 'true' : 'false' }
			options={ [
				{
					value: 'true',
					label: __( 'True', 'wpinterface-lms' ),
				},
				{
					value: 'false',
					label: __( 'False', 'wpinterface-lms' ),
				},
			] }
			onChange={ ( v ) => onChange( options, { correct: v === 'true' } ) }
		/>
	);
}

function ShortAnswerEditor( { options, answer, onChange } ) {
	const accepted = answer.accepted || [ '' ];
	return (
		<div>
			{ accepted.map( ( text, i ) => (
				<TextControl
					key={ i }
					__nextHasNoMarginBottom
					label={
						i === 0
							? __( 'Accepted answers', 'wpinterface-lms' )
							: ''
					}
					value={ text }
					onChange={ ( v ) =>
						onChange( options, {
							accepted: accepted.map( ( t, j ) =>
								j === i ? v : t
							),
						} )
					}
				/>
			) ) }
			<Button
				variant="link"
				onClick={ () =>
					onChange( options, { accepted: [ ...accepted, '' ] } )
				}
			>
				+ { __( 'Add another accepted answer', 'wpinterface-lms' ) }
			</Button>
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __( 'Case sensitive', 'wpinterface-lms' ) }
				checked={ !! options.case_sensitive }
				onChange={ ( caseSensitive ) =>
					onChange(
						{ ...options, case_sensitive: caseSensitive },
						answer
					)
				}
			/>
		</div>
	);
}

function OpenEndedEditor( { options, answer, onChange } ) {
	return (
		<div>
			<TextareaControl
				__nextHasNoMarginBottom
				label={ __(
					'Model answer (for the grader)',
					'wpinterface-lms'
				) }
				rows={ 3 }
				value={ answer.model || '' }
				onChange={ ( model ) => onChange( options, { model } ) }
			/>
			<TextControl
				__nextHasNoMarginBottom
				type="number"
				min={ 0 }
				label={ __( 'Minimum words (0 for none)', 'wpinterface-lms' ) }
				value={ options.min_words || 0 }
				onChange={ ( v ) =>
					onChange( { ...options, min_words: Number( v ) }, answer )
				}
			/>
			<TextControl
				__nextHasNoMarginBottom
				type="number"
				min={ 0 }
				label={ __( 'Maximum words (0 for none)', 'wpinterface-lms' ) }
				value={ options.max_words || 0 }
				onChange={ ( v ) =>
					onChange( { ...options, max_words: Number( v ) }, answer )
				}
			/>
		</div>
	);
}

const FREE_EDITORS = {
	true_false: TrueFalseEditor,
	single_choice: ( props ) => (
		<ChoicesEditor { ...props } multiple={ false } />
	),
	multiple_choice: ( props ) => (
		<ChoicesEditor { ...props } multiple={ true } />
	),
	short_answer: ShortAnswerEditor,
	open_ended: OpenEndedEditor,
};

export function editorFor( type ) {
	return FREE_EDITORS[ type ] || questionEditor( type );
}
