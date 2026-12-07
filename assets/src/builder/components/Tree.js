/**
 * The curriculum tree: sections with their items, sortable with a pointer or the keyboard
 * (dnd-kit), plus inline create, rename, move and remove.
 */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	DropdownMenu,
	MenuGroup,
	MenuItem,
	TextControl,
} from '@wordpress/components';
import {
	DndContext,
	KeyboardSensor,
	PointerSensor,
	closestCenter,
	useSensor,
	useSensors,
} from '@dnd-kit/core';
import {
	SortableContext,
	sortableKeyboardCoordinates,
	useSortable,
	verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';

import { useBuilder } from './Builder';
import { locateItem, stepItem } from '../store';
import { confirmAction } from '../confirm';

const sectionKey = ( id ) => `section-${ id }`;
const itemKey = ( id ) => `item-${ id }`;
const parseKey = ( key ) => {
	const [ kind, id ] = String( key ).split( '-' );
	return { kind, id: Number( id ) };
};

/**
 * Collision detection that keeps a drag at its own level: an item lands on another item (or on
 * an empty section), a section on another section. Without it, the pointer and the keyboard
 * both tend to land on the section that contains the item, and nothing moves.
 *
 * @param {Object} args dnd-kit collision arguments.
 * @return {Array} Collisions.
 */
function sameLevel( args ) {
	const kind = parseKey( args.active.id ).kind;
	const containers = args.droppableContainers.filter( ( container ) => {
		const target = parseKey( container.id ).kind;
		if ( kind === 'section' ) {
			return target === 'section';
		}
		return target === 'item' || ! container.data?.current?.hasItems;
	} );
	return closestCenter( { ...args, droppableContainers: containers } );
}

const TYPE_ICONS = { lesson: '📄', quiz: '❓', assignment: '📝' };

function InlineAdd( { label, placeholder, onAdd } ) {
	const [ open, setOpen ] = useState( false );
	const [ title, setTitle ] = useState( '' );
	if ( ! open ) {
		return (
			<Button variant="link" onClick={ () => setOpen( true ) }>
				+ { label }
			</Button>
		);
	}
	const submit = () => {
		onAdd( title );
		setTitle( '' );
		setOpen( false );
	};
	return (
		<div className="publms-tree__inline-add">
			<TextControl
				__nextHasNoMarginBottom
				label={ label }
				hideLabelFromVision
				placeholder={ placeholder }
				value={ title }
				onChange={ setTitle }
				onKeyDown={ ( event ) => {
					if ( event.key === 'Enter' ) {
						event.preventDefault();
						submit();
					}
					if ( event.key === 'Escape' ) {
						setOpen( false );
					}
				} }
				autoFocus // eslint-disable-line jsx-a11y/no-autofocus
			/>
			<Button variant="primary" size="small" onClick={ submit }>
				{ __( 'Add', 'wpinterface-lms' ) }
			</Button>
			<Button size="small" onClick={ () => setOpen( false ) }>
				{ __( 'Cancel', 'wpinterface-lms' ) }
			</Button>
		</div>
	);
}

function Item( { item, sectionId } ) {
	const { state, dispatch, commit, api, courseId, persistOrder, boot } =
		useBuilder();
	const selected =
		state.selected?.kind === 'item' && state.selected.id === item.id;
	const {
		attributes,
		listeners,
		setNodeRef,
		transform,
		transition,
		isDragging,
	} = useSortable( {
		id: itemKey( item.id ),
		data: { kind: 'item', sectionId },
	} );

	const style = {
		transform: CSS.Translate.toString( transform ),
		transition,
		opacity: isDragging ? 0.5 : 1,
	};

	const step = async ( direction ) => {
		const action = stepItem( state.tree, item.id, direction );
		if ( action ) {
			dispatch( action );
			await persistOrder();
		}
	};

	return (
		<li
			ref={ setNodeRef }
			style={ style }
			className={ `publms-tree__item publms-tree__item--${ item.type }${
				selected ? ' is-selected' : ''
			}${ item.status === 'draft' ? ' is-draft' : '' }` }
		>
			<button
				type="button"
				className="publms-tree__handle"
				aria-label={ sprintf(
					/* translators: %s: item title. */
					__( 'Drag %s', 'wpinterface-lms' ),
					item.title
				) }
				{ ...attributes }
				{ ...listeners }
			>
				⋮⋮
			</button>
			<button
				type="button"
				className="publms-tree__label"
				aria-pressed={ selected }
				onClick={ () =>
					dispatch( {
						type: 'SELECT',
						selected: { kind: 'item', id: item.id },
					} )
				}
			>
				<span className="publms-tree__icon" aria-hidden="true">
					{ TYPE_ICONS[ item.type ] }
				</span>
				<span className="publms-tree__text">{ item.title }</span>
				{ item.preview && (
					<span className="publms-tree__flag">
						{ __( 'Preview', 'wpinterface-lms' ) }
					</span>
				) }
				{ item.status === 'draft' && (
					<span className="publms-tree__flag">
						{ __( 'Draft', 'wpinterface-lms' ) }
					</span>
				) }
			</button>
			<DropdownMenu
				icon="ellipsis"
				label={ __( 'Item actions', 'wpinterface-lms' ) }
				className="publms-tree__menu"
			>
				{ () => (
					<>
						<MenuGroup label={ __( 'Move', 'wpinterface-lms' ) }>
							<MenuItem onClick={ () => step( 'up' ) }>
								{ __( 'Move up', 'wpinterface-lms' ) }
							</MenuItem>
							<MenuItem onClick={ () => step( 'down' ) }>
								{ __( 'Move down', 'wpinterface-lms' ) }
							</MenuItem>
							<MenuItem onClick={ () => step( 'prev-section' ) }>
								{ __(
									'Move to previous section',
									'wpinterface-lms'
								) }
							</MenuItem>
							<MenuItem onClick={ () => step( 'next-section' ) }>
								{ __(
									'Move to next section',
									'wpinterface-lms'
								) }
							</MenuItem>
						</MenuGroup>
						<MenuGroup>
							<MenuItem
								href={ `${ state.meta.editBase }${ item.id }` }
							>
								{ __( 'Edit content', 'wpinterface-lms' ) }
							</MenuItem>
							{ ! boot.assistant && (
								<MenuItem
									isDestructive
									onClick={ () => {
										if (
											confirmAction(
												__(
													'Move this item to the trash?',
													'wpinterface-lms'
												)
											)
										) {
											commit( ( version ) =>
												api.removePost(
													courseId,
													version,
													item.id
												)
											);
											if ( selected ) {
												dispatch( {
													type: 'SELECT',
													selected: {
														kind: 'course',
														id: courseId,
													},
												} );
											}
										}
									} }
								>
									{ __( 'Trash', 'wpinterface-lms' ) }
								</MenuItem>
							) }
						</MenuGroup>
					</>
				) }
			</DropdownMenu>
		</li>
	);
}

function Section( { section, index } ) {
	const { state, dispatch, commit, api, courseId, persistOrder, boot } =
		useBuilder();
	const selected =
		state.selected?.kind === 'section' && state.selected.id === section.id;
	const {
		attributes,
		listeners,
		setNodeRef,
		transform,
		transition,
		isDragging,
	} = useSortable( {
		id: sectionKey( section.id ),
		data: { kind: 'section', hasItems: section.items.length > 0 },
		disabled: section.id === 0,
	} );
	const style = {
		transform: CSS.Translate.toString( transform ),
		transition,
		opacity: isDragging ? 0.5 : 1,
	};

	const addItem = ( type ) => ( title ) =>
		commit(
			( version ) =>
				api.addItem( courseId, version, section.id, type, title ),
			( response ) => {
				dispatch( {
					type: 'SELECT',
					selected: { kind: 'item', id: response.id },
				} );
				return response;
			}
		);

	const moveSection = async ( to ) => {
		if ( to < 0 || to >= state.tree.sections.length ) {
			return;
		}
		dispatch( { type: 'MOVE_SECTION', from: index, to } );
		await persistOrder();
	};

	return (
		<li
			ref={ setNodeRef }
			style={ style }
			className={ `publms-tree__section${ selected ? ' is-selected' : '' }` }
		>
			<div className="publms-tree__section-head">
				{ section.id !== 0 && (
					<button
						type="button"
						className="publms-tree__handle"
						aria-label={ sprintf(
							/* translators: %s: section title. */
							__( 'Drag section %s', 'wpinterface-lms' ),
							section.title
						) }
						{ ...attributes }
						{ ...listeners }
					>
						⋮⋮
					</button>
				) }
				<button
					type="button"
					className="publms-tree__label publms-tree__label--section"
					aria-pressed={ selected }
					onClick={ () =>
						section.id !== 0 &&
						dispatch( {
							type: 'SELECT',
							selected: { kind: 'section', id: section.id },
						} )
					}
				>
					{ section.title }
					<span className="publms-tree__count">
						{ section.items.length }
					</span>
				</button>
				{ section.id !== 0 && (
					<DropdownMenu
						icon="ellipsis"
						label={ __( 'Section actions', 'wpinterface-lms' ) }
						className="publms-tree__menu"
					>
						{ () => (
							<>
								<MenuGroup>
									<MenuItem
										onClick={ () =>
											moveSection( index - 1 )
										}
									>
										{ __( 'Move up', 'wpinterface-lms' ) }
									</MenuItem>
									<MenuItem
										onClick={ () =>
											moveSection( index + 1 )
										}
									>
										{ __( 'Move down', 'wpinterface-lms' ) }
									</MenuItem>
								</MenuGroup>
								{ ! boot.assistant && (
									<MenuGroup>
										<MenuItem
											isDestructive
											onClick={ () => {
												const withItems =
													section.items.length > 0 &&
													confirmAction(
														__(
															'Also trash the items in this section? Cancel keeps them and moves them to the previous section.',
															'wpinterface-lms'
														)
													);
												commit( ( version ) =>
													api.removePost(
														courseId,
														version,
														section.id,
														withItems
													)
												);
												dispatch( {
													type: 'SELECT',
													selected: {
														kind: 'course',
														id: courseId,
													},
												} );
											} }
										>
											{ __(
												'Remove section',
												'wpinterface-lms'
											) }
										</MenuItem>
									</MenuGroup>
								) }
							</>
						) }
					</DropdownMenu>
				) }
			</div>
			<SortableContext
				items={ section.items.map( ( item ) => itemKey( item.id ) ) }
				strategy={ verticalListSortingStrategy }
			>
				<ul className="publms-tree__items">
					{ section.items.map( ( item ) => (
						<Item
							key={ item.id }
							item={ item }
							sectionId={ section.id }
						/>
					) ) }
					{ section.items.length === 0 && (
						<li className="publms-tree__empty">
							{ __( 'No items yet.', 'wpinterface-lms' ) }
						</li>
					) }
				</ul>
			</SortableContext>
			{ section.id !== 0 && (
				<div className="publms-tree__adds">
					{ state.meta.itemTypes.map( ( type ) => (
						<InlineAdd
							key={ type.value }
							label={ type.label }
							placeholder={ sprintf(
								/* translators: %s: item type label. */
								__( '%s title', 'wpinterface-lms' ),
								type.label
							) }
							onAdd={ addItem( type.value ) }
						/>
					) ) }
				</div>
			) }
		</li>
	);
}

export function Tree() {
	const { state, dispatch, commit, api, courseId, persistOrder, getState } =
		useBuilder();
	const sensors = useSensors(
		useSensor( PointerSensor, { activationConstraint: { distance: 4 } } ),
		useSensor( KeyboardSensor, {
			coordinateGetter: sortableKeyboardCoordinates,
		} )
	);

	/**
	 * The move a pointer or keyboard drag over another item or a section asks for, or null.
	 *
	 * @param {Object}  tree  Current tree.
	 * @param {Object}  a     Dragged key.
	 * @param {Object}  o     Key under the pointer.
	 * @param {boolean} final Whether the drag ended (moves within a section only then).
	 * @return {Object|null} A MOVE_ITEM or MOVE_SECTION action.
	 */
	const moveFor = ( tree, a, o, final ) => {
		if ( a.kind === 'section' ) {
			if ( ! final || o.kind !== 'section' || a.id === o.id ) {
				return null;
			}
			return {
				type: 'MOVE_SECTION',
				from: tree.sections.findIndex( ( s ) => s.id === a.id ),
				to: tree.sections.findIndex( ( s ) => s.id === o.id ),
			};
		}
		const from = locateItem( tree, a.id );
		if ( ! from || a.id === o.id ) {
			return null;
		}
		if ( o.kind === 'item' ) {
			const to = locateItem( tree, o.id );
			if (
				! to ||
				( ! final && to.sectionIndex === from.sectionIndex )
			) {
				return null;
			}
			return {
				type: 'MOVE_ITEM',
				itemId: a.id,
				toSectionIndex: to.sectionIndex,
				toIndex: to.itemIndex,
			};
		}
		const toSectionIndex = tree.sections.findIndex(
			( s ) => s.id === o.id
		);
		if ( toSectionIndex === -1 || toSectionIndex === from.sectionIndex ) {
			return null;
		}
		return {
			type: 'MOVE_ITEM',
			itemId: a.id,
			toSectionIndex,
			toIndex: tree.sections[ toSectionIndex ].items.length,
		};
	};

	// Across sections the item follows the pointer while dragging; the final position is
	// settled on drop. Both read the live state: several events can arrive between renders.
	const onDragOver = ( { active, over } ) => {
		if ( ! over ) {
			return;
		}
		const action = moveFor(
			getState().tree,
			parseKey( active.id ),
			parseKey( over.id ),
			false
		);
		if ( action ) {
			dispatch( action );
		}
	};

	const onDragEnd = async ( { active, over } ) => {
		if ( ! over ) {
			return;
		}
		const action = moveFor(
			getState().tree,
			parseKey( active.id ),
			parseKey( over.id ),
			true
		);
		if ( action ) {
			dispatch( action );
		}
		await persistOrder();
	};

	return (
		<div className="publms-tree">
			<DndContext
				sensors={ sensors }
				collisionDetection={ sameLevel }
				onDragOver={ onDragOver }
				onDragEnd={ onDragEnd }
			>
				<SortableContext
					items={ state.tree.sections.map( ( s ) =>
						sectionKey( s.id )
					) }
					strategy={ verticalListSortingStrategy }
				>
					<ul className="publms-tree__sections">
						{ state.tree.sections.map( ( section, index ) => (
							<Section
								key={ section.id }
								section={ section }
								index={ index }
							/>
						) ) }
					</ul>
				</SortableContext>
			</DndContext>
			<div className="publms-tree__add-section">
				<InlineAdd
					label={ __( 'Section', 'wpinterface-lms' ) }
					placeholder={ __( 'Section title', 'wpinterface-lms' ) }
					onAdd={ ( title ) =>
						commit(
							( version ) =>
								api.addSection( courseId, version, title ),
							( response ) => {
								dispatch( {
									type: 'SELECT',
									selected: {
										kind: 'section',
										id: response.id,
									},
								} );
								return response;
							}
						)
					}
				/>
			</div>
			<p className="publms-tree__hint">
				{ __(
					'Drag with the mouse, or focus a handle and use Space, the arrow keys and Space again. The ⋯ menu moves items too.',
					'wpinterface-lms'
				) }
			</p>
		</div>
	);
}
