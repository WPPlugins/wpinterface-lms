/**
 * The builder's library: editors for the matching, ordering, fill-in-the-blanks and image
 * question types, the question bank and content bank panels, and course export and import.
 * Registers through window.publms.builder, like any extension.
 */
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	CheckboxControl,
	SelectControl,
	Spinner,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';

const builder = window.publms && window.publms.builder;
const MediaPicker = builder?.components?.MediaPicker || ( () => null );
const NS = '/wpinterface-lms/v1';
const boot = window.publmsBuilder || {};
const available = ( feature ) => !! boot.features?.[ feature ]?.available;

let counter = 0;
const nextId = ( prefix ) =>
	`${ prefix }${ Date.now().toString( 36 ) }${ ( counter++ ).toString( 36 ) }`;

/* ---------- Question editors ---------- */

function PairsEditor( { options, answer, onChange, withImages } ) {
	const pairs = options.pairs || [];
	const set = ( next ) => onChange( { ...options, pairs: next }, answer );
	return (
		<div>
			{ pairs.map( ( pair, i ) => (
				<div key={ pair.id } className="publms-choices__row">
					{ withImages ? (
						<MediaPicker
							label={ __( 'Image', 'wpinterface-lms' ) }
							library="image"
							value={ pair.image_id || 0 }
							onChange={ ( v ) =>
								set(
									pairs.map( ( p, j ) =>
										j === i ? { ...p, image_id: v } : p
									)
								)
							}
						/>
					) : null }
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Left', 'wpinterface-lms' ) }
						hideLabelFromVision
						placeholder={ __( 'Left', 'wpinterface-lms' ) }
						value={ pair.left }
						onChange={ ( left ) =>
							set(
								pairs.map( ( p, j ) =>
									j === i ? { ...p, left } : p
								)
							)
						}
					/>
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Right', 'wpinterface-lms' ) }
						hideLabelFromVision
						placeholder={ __( 'Matches', 'wpinterface-lms' ) }
						value={ pair.right }
						onChange={ ( right ) =>
							set(
								pairs.map( ( p, j ) =>
									j === i ? { ...p, right } : p
								)
							)
						}
					/>
					<Button
						size="small"
						isDestructive
						disabled={ pairs.length <= 2 }
						onClick={ () =>
							set( pairs.filter( ( _, j ) => j !== i ) )
						}
						aria-label={ __( 'Remove pair', 'wpinterface-lms' ) }
					>
						×
					</Button>
				</div>
			) ) }
			<Button
				variant="link"
				onClick={ () =>
					set( [
						...pairs,
						{ id: nextId( 'p' ), left: '', right: '', image_id: 0 },
					] )
				}
			>
				+ { __( 'Add pair', 'wpinterface-lms' ) }
			</Button>
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __( 'Partial credit', 'wpinterface-lms' ) }
				checked={ options.partial !== false }
				onChange={ ( partial ) =>
					onChange( { ...options, partial }, answer )
				}
			/>
		</div>
	);
}

function OrderingEditor( { options, answer, onChange } ) {
	const choices = options.choices || [];
	const set = ( next ) => onChange( { ...options, choices: next }, answer );
	return (
		<div>
			<p className="description">
				{ __(
					'List the steps in the correct order.',
					'wpinterface-lms'
				) }
			</p>
			{ choices.map( ( choice, i ) => (
				<div key={ choice.id } className="publms-choices__row">
					<span>{ i + 1 }.</span>
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Step', 'wpinterface-lms' ) }
						hideLabelFromVision
						value={ choice.text }
						onChange={ ( text ) =>
							set(
								choices.map( ( c, j ) =>
									j === i ? { ...c, text } : c
								)
							)
						}
					/>
					<Button
						size="small"
						onClick={ () =>
							i > 0 &&
							set( [
								...choices.slice( 0, i - 1 ),
								choices[ i ],
								choices[ i - 1 ],
								...choices.slice( i + 1 ),
							] )
						}
						aria-label={ __( 'Move up', 'wpinterface-lms' ) }
					>
						↑
					</Button>
					<Button
						size="small"
						isDestructive
						disabled={ choices.length <= 2 }
						onClick={ () =>
							set( choices.filter( ( _, j ) => j !== i ) )
						}
						aria-label={ __( 'Remove', 'wpinterface-lms' ) }
					>
						×
					</Button>
				</div>
			) ) }
			<Button
				variant="link"
				onClick={ () =>
					set( [ ...choices, { id: nextId( 'c' ), text: '' } ] )
				}
			>
				+ { __( 'Add step', 'wpinterface-lms' ) }
			</Button>
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __(
					'Partial credit for positions that match',
					'wpinterface-lms'
				) }
				checked={ !! options.partial }
				onChange={ ( partial ) =>
					onChange( { ...options, partial }, answer )
				}
			/>
		</div>
	);
}

function FillBlanksEditor( { options, answer, onChange } ) {
	const text = options.text || '';
	const ids = [
		...new Set(
			( text.match( /\{\{\s*([A-Za-z0-9_-]+)\s*\}\}/g ) || [] ).map(
				( m ) => m.replace( /[{}\s]/g, '' )
			)
		),
	];
	const blanks = answer.blanks || {};
	return (
		<div>
			<TextareaControl
				__nextHasNoMarginBottom
				label={ __(
					'Text with blanks as {{1}}, {{2}}…',
					'wpinterface-lms'
				) }
				rows={ 3 }
				value={ text }
				onChange={ ( v ) =>
					onChange( { ...options, text: v }, answer )
				}
			/>
			{ ids.map( ( id ) => (
				<TextControl
					key={ id }
					__nextHasNoMarginBottom
					label={ sprintf(
						/* translators: %s: blank id. */
						__(
							'Accepted answers for {{%s}} (comma-separated)',
							'wpinterface-lms'
						),
						id
					) }
					value={ ( blanks[ id ] || [] ).join( ', ' ) }
					onChange={ ( v ) =>
						onChange( options, {
							blanks: {
								...blanks,
								[ id ]: v.split( ',' ).map( ( s ) => s.trim() ),
							},
						} )
					}
				/>
			) ) }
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

function ImageAnsweringEditor( { options, answer, onChange } ) {
	const choices = options.choices || [];
	const answers = answer.answers || {};
	const set = ( next ) => onChange( { ...options, choices: next }, answer );
	return (
		<div>
			{ choices.map( ( choice, i ) => (
				<div key={ choice.id } className="publms-choices__row">
					<TextControl
						__nextHasNoMarginBottom
						type="number"
						label={ __( 'Image id', 'wpinterface-lms' ) }
						hideLabelFromVision
						placeholder={ __( 'Image id', 'wpinterface-lms' ) }
						value={ choice.image_id || '' }
						onChange={ ( v ) =>
							set(
								choices.map( ( c, j ) =>
									j === i
										? { ...c, image_id: Number( v ) }
										: c
								)
							)
						}
					/>
					<TextControl
						__nextHasNoMarginBottom
						label={ __(
							'Accepted answers (comma-separated)',
							'wpinterface-lms'
						) }
						hideLabelFromVision
						placeholder={ __(
							'Accepted answers',
							'wpinterface-lms'
						) }
						value={ ( answers[ choice.id ] || [] ).join( ', ' ) }
						onChange={ ( v ) =>
							onChange( options, {
								answers: {
									...answers,
									[ choice.id ]: v
										.split( ',' )
										.map( ( s ) => s.trim() ),
								},
							} )
						}
					/>
					<Button
						size="small"
						isDestructive
						disabled={ choices.length <= 1 }
						onClick={ () =>
							set( choices.filter( ( _, j ) => j !== i ) )
						}
						aria-label={ __( 'Remove', 'wpinterface-lms' ) }
					>
						×
					</Button>
				</div>
			) ) }
			<Button
				variant="link"
				onClick={ () =>
					set( [
						...choices,
						{ id: nextId( 'c' ), text: '', image_id: 0 },
					] )
				}
			>
				+ { __( 'Add image', 'wpinterface-lms' ) }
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

/* ---------- Panels ---------- */

function QuestionBankPanel( { post } ) {
	const [ banks, setBanks ] = useState( boot.banks || null );
	const [ bank, setBank ] = useState( '' );
	const [ questions, setQuestions ] = useState( [] );
	const [ picked, setPicked ] = useState( [] );
	const [ message, setMessage ] = useState( '' );
	const [ name, setName ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const manage = !! boot.canManageBanks;

	const loadBanks = () =>
		apiFetch( { path: `${ NS }/banks` } ).then( setBanks );
	const loadQuestions = ( id ) =>
		apiFetch( { path: `${ NS }/banks/${ id }/questions` } ).then(
			setQuestions
		);

	useEffect( () => {
		if ( ! banks ) {
			loadBanks();
		}
	}, [ banks ] );
	useEffect( () => {
		if ( bank ) {
			loadQuestions( bank );
		}
	}, [ bank ] );

	const fail = ( e ) => setMessage( e.message );

	const create = async () => {
		setBusy( true );
		setMessage( '' );
		try {
			const made = await apiFetch( {
				path: `${ NS }/banks`,
				method: 'POST',
				data: { name },
			} );
			setName( '' );
			await loadBanks();
			setBank( String( made.id ) );
			setMessage(
				__(
					'Bank created. Copy this quiz’s questions into it, or add questions from another quiz.',
					'wpinterface-lms'
				)
			);
		} catch ( e ) {
			fail( e );
		}
		setBusy( false );
	};

	const copyQuiz = async () => {
		setBusy( true );
		setMessage( '' );
		try {
			const own = await apiFetch( {
				path: `${ NS }/quizzes/${ post.id }/questions`,
			} );
			for ( const question of own ) {
				await apiFetch( {
					path: `${ NS }/quizzes/${ post.id }/questions/${ question.id }/to-bank`,
					method: 'POST',
					data: { bank: Number( bank ) },
				} );
			}
			await loadQuestions( bank );
			await loadBanks();
			setMessage(
				sprintf(
					/* translators: %d: number of questions. */
					__( '%d questions copied to the bank.', 'wpinterface-lms' ),
					own.length
				)
			);
		} catch ( e ) {
			fail( e );
		}
		setBusy( false );
	};

	if ( ! banks ) {
		return <Spinner />;
	}
	return (
		<div>
			{ banks.length === 0 && (
				<p className="description">
					{ manage
						? __(
								'No question banks yet. A bank keeps questions you reuse across quizzes: create one below and copy a quiz’s questions into it.',
								'wpinterface-lms'
							)
						: __(
								'No question banks yet. Someone who manages all courses can create them here.',
								'wpinterface-lms'
							) }
				</p>
			) }
			{ banks.length > 0 && (
				<SelectControl
					__nextHasNoMarginBottom
					label={ __( 'Bank', 'wpinterface-lms' ) }
					value={ bank }
					options={ [
						{
							value: '',
							label: __( 'Choose a bank', 'wpinterface-lms' ),
						},
						...banks.map( ( b ) => ( {
							value: String( b.id ),
							label: `${ b.name } (${ b.count })`,
						} ) ),
					] }
					onChange={ setBank }
				/>
			) }
			{ questions.map( ( q ) => (
				<CheckboxControl
					key={ q.id }
					__nextHasNoMarginBottom
					label={ q.title }
					checked={ picked.includes( q.id ) }
					onChange={ ( on ) =>
						setPicked(
							on
								? [ ...picked, q.id ]
								: picked.filter( ( id ) => id !== q.id )
						)
					}
				/>
			) ) }
			{ bank && (
				<p>
					<Button
						variant="primary"
						disabled={ picked.length === 0 || busy }
						onClick={ async () => {
							try {
								const result = await apiFetch( {
									path: `${ NS }/quizzes/${ post.id }/questions/from-bank`,
									method: 'POST',
									data: { questions: picked },
								} );
								setMessage(
									sprintf(
										/* translators: %d: number of questions. */
										__(
											'%d questions added. Open the Questions tab to see them.',
											'wpinterface-lms'
										),
										result.questions.length
									)
								);
								setPicked( [] );
							} catch ( e ) {
								fail( e );
							}
						} }
					>
						{ __( 'Add to quiz', 'wpinterface-lms' ) }
					</Button>{ ' ' }
					{ manage && (
						<Button
							variant="secondary"
							disabled={ busy }
							isBusy={ busy }
							onClick={ copyQuiz }
						>
							{ __(
								'Copy this quiz’s questions to the bank',
								'wpinterface-lms'
							) }
						</Button>
					) }
				</p>
			) }
			{ manage && (
				<div className="publms-bank-new">
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'New bank', 'wpinterface-lms' ) }
						value={ name }
						onChange={ setName }
					/>
					<Button
						variant="secondary"
						disabled={ ! name.trim() || busy }
						onClick={ create }
					>
						{ __( 'Create the bank', 'wpinterface-lms' ) }
					</Button>
				</div>
			) }
			{ message && <p className="description">{ message }</p> }
		</div>
	);
}

function ContentBankPanel( { post, courseId, reload, tree } ) {
	const [ items, setItems ] = useState( null );
	const [ message, setMessage ] = useState( '' );
	useEffect( () => {
		apiFetch( { path: `${ NS }/content-bank` } ).then( setItems );
	}, [] );
	if ( ! items ) {
		return <Spinner />;
	}
	return (
		<div>
			<p className="description">
				{ __(
					'Insert a copy of a bank item into this section.',
					'wpinterface-lms'
				) }
			</p>
			{ items.length === 0 && (
				<p>
					{ __(
						'The bank is empty. Save an item to it from its own Content bank tab.',
						'wpinterface-lms'
					) }
				</p>
			) }
			{ items.map( ( item ) => (
				<p key={ item.id }>
					{ item.title } <em>({ item.type })</em>{ ' ' }
					<Button
						size="small"
						variant="secondary"
						onClick={ async () => {
							await apiFetch( {
								path: `${ NS }/courses/${ courseId }/curriculum/from-bank`,
								method: 'POST',
								data: {
									item: item.id,
									section: post.id,
									version: tree.version,
								},
							} );
							setMessage( __( 'Inserted.', 'wpinterface-lms' ) );
							reload();
						} }
					>
						{ __( 'Insert', 'wpinterface-lms' ) }
					</Button>
				</p>
			) ) }
			{ message && <p className="description">{ message }</p> }
		</div>
	);
}

function SaveToBankPanel( { post } ) {
	const [ message, setMessage ] = useState( '' );
	return (
		<div>
			<p className="description">
				{ __(
					'Keep a copy of this item in the content bank to reuse in other courses.',
					'wpinterface-lms'
				) }
			</p>
			<Button
				variant="secondary"
				onClick={ async () => {
					await apiFetch( {
						path: `${ NS }/content-bank`,
						method: 'POST',
						data: { item: post.id },
					} );
					setMessage( __( 'Saved to the bank.', 'wpinterface-lms' ) );
				} }
			>
				{ __( 'Save to content bank', 'wpinterface-lms' ) }
			</Button>
			{ message && <p className="description">{ message }</p> }
		</div>
	);
}

/* ---------- Registration ---------- */

if ( builder ) {
	if ( available( 'question_types_advanced' ) ) {
		builder.registerQuestionEditor( 'matching', ( props ) => (
			<PairsEditor { ...props } withImages={ false } />
		) );
		builder.registerQuestionEditor( 'image_matching', ( props ) => (
			<PairsEditor { ...props } withImages={ true } />
		) );
		builder.registerQuestionEditor( 'ordering', OrderingEditor );
		builder.registerQuestionEditor( 'fill_blanks', FillBlanksEditor );
		builder.registerQuestionEditor(
			'image_answering',
			ImageAnsweringEditor
		);
	}
	if ( available( 'question_banks' ) ) {
		builder.registerPanel( {
			id: 'question-bank',
			kind: 'item',
			title: __( 'Question bank', 'wpinterface-lms' ),
			when: ( { post } ) => post.type === 'quiz',
			render: ( { post } ) => <QuestionBankPanel post={ post } />,
		} );
	}
	if ( available( 'content_bank' ) ) {
		builder.registerPanel( {
			id: 'content-bank-insert',
			kind: 'section',
			title: __( 'Content bank', 'wpinterface-lms' ),
			render: ( { post } ) => (
				<ContentBankPanel
					post={ post }
					courseId={ boot.courseId }
					reload={ () => window.location.reload() }
					tree={ { version: 0 } }
				/>
			),
		} );
		builder.registerPanel( {
			id: 'content-bank-save',
			kind: 'item',
			title: __( 'Content bank', 'wpinterface-lms' ),
			render: ( { post } ) => <SaveToBankPanel post={ post } />,
		} );
	}
	if ( available( 'course_import_export' ) ) {
		builder.registerToolbarAction( {
			id: 'course-export',
			label: __( 'Export JSON', 'wpinterface-lms' ),
			onClick: async ( { courseId } ) => {
				const document = await apiFetch( {
					path: `${ NS }/courses/${ courseId }/export`,
				} );
				const blob = new Blob(
					[ JSON.stringify( document, null, 2 ) ],
					{
						type: 'application/json',
					}
				);
				const link = window.document.createElement( 'a' );
				link.href = URL.createObjectURL( blob );
				link.download = `course-${ courseId }.json`;
				link.click();
				URL.revokeObjectURL( link.href );
			},
		} );
	}
	// Importing makes a new course, so only people who may start courses see it.
	if ( available( 'course_import_export' ) && boot.canCreate !== false ) {
		builder.registerToolbarAction( {
			id: 'course-import',
			label: __( 'Import JSON', 'wpinterface-lms' ),
			onClick: ( { dispatch } ) => {
				const input = window.document.createElement( 'input' );
				input.type = 'file';
				input.accept = 'application/json';
				input.onchange = async () => {
					const file = input.files && input.files[ 0 ];
					if ( ! file ) {
						return;
					}
					try {
						const text = await file.text();
						const result = await apiFetch( {
							path: `${ NS }/courses/import`,
							method: 'POST',
							data: { document: text },
						} );
						window.location.href = result.builder_url;
					} catch ( error ) {
						dispatch( {
							type: 'ERROR',
							error: sprintf(
								/* translators: %s: why the import failed. */
								__(
									'The course could not be imported: %s',
									'wpinterface-lms'
								),
								error?.message ||
									__(
										'the file is not a course export.',
										'wpinterface-lms'
									)
							),
						} );
					}
				};
				input.click();
			},
		} );
	}
}
