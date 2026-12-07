/**
 * The builder's state: a pure reducer over the curriculum tree, so moves and edits apply at
 * once (optimistic) and the server's answer replaces the tree afterwards. No WordPress or DOM
 * here, so tests/js covers it.
 */

export const initialState = {
	loaded: false,
	course: null,
	tree: { version: 0, sections: [] },
	selected: null, // { kind: 'course' | 'section' | 'item', id }
	saving: 0,
	error: null,
	conflict: false,
	meta: {
		questionTypes: [],
		itemTypes: [],
		schema: {},
		features: {},
		canPublish: false,
		editBase: '',
	},
};

/**
 * Find a section and the index of an item inside the tree.
 *
 * @param {Object} tree   Tree.
 * @param {number} itemId Item id.
 * @return {{sectionIndex: number, itemIndex: number}|null} Position.
 */
export function locateItem( tree, itemId ) {
	for ( let s = 0; s < tree.sections.length; s++ ) {
		const i = tree.sections[ s ].items.findIndex(
			( item ) => item.id === itemId
		);
		if ( i !== -1 ) {
			return { sectionIndex: s, itemIndex: i };
		}
	}
	return null;
}

/**
 * The order payload the server expects.
 *
 * @param {Object} tree Tree.
 * @return {Array} Sections with item ids.
 */
export function orderPayload( tree ) {
	return tree.sections.map( ( section ) => ( {
		id: section.id,
		items: section.items.map( ( item ) => item.id ),
	} ) );
}

function move( list, from, to ) {
	const copy = [ ...list ];
	const [ moved ] = copy.splice( from, 1 );
	copy.splice( to, 0, moved );
	return copy;
}

export function reducer( state, action ) {
	switch ( action.type ) {
		case 'LOADED':
			return {
				...state,
				loaded: true,
				course: action.course,
				tree: action.tree,
				meta: { ...state.meta, ...action.meta },
				error: null,
				conflict: false,
			};
		case 'SET_TREE':
			return { ...state, tree: action.tree, conflict: false };
		case 'SET_COURSE':
			return { ...state, course: { ...state.course, ...action.course } };
		case 'SELECT':
			return { ...state, selected: action.selected };
		case 'SAVING':
			return { ...state, saving: state.saving + 1 };
		case 'SAVED':
			return { ...state, saving: Math.max( 0, state.saving - 1 ) };
		case 'ERROR':
			return {
				...state,
				error: action.error,
				conflict: !! action.conflict,
			};
		case 'CLEAR_ERROR':
			return { ...state, error: null };
		case 'MOVE_SECTION': {
			const { from, to } = action;
			if ( from === to ) {
				return state;
			}
			return {
				...state,
				tree: {
					...state.tree,
					sections: move( state.tree.sections, from, to ),
				},
			};
		}
		case 'MOVE_ITEM': {
			const { itemId, toSectionIndex, toIndex } = action;
			const from = locateItem( state.tree, itemId );
			if ( ! from ) {
				return state;
			}
			const sections = state.tree.sections.map( ( section ) => ( {
				...section,
				items: [ ...section.items ],
			} ) );
			const [ item ] = sections[ from.sectionIndex ].items.splice(
				from.itemIndex,
				1
			);
			const target = sections[ toSectionIndex ];
			if ( ! target ) {
				return state;
			}
			let index = Math.min( toIndex, target.items.length );
			if (
				from.sectionIndex === toSectionIndex &&
				from.itemIndex < toIndex
			) {
				index = Math.max( 0, Math.min( toIndex, target.items.length ) );
			}
			target.items.splice( index, 0, item );
			return { ...state, tree: { ...state.tree, sections } };
		}
		case 'RENAME': {
			const { id, kind, title } = action;
			const sections = state.tree.sections.map( ( section ) => {
				if ( kind === 'section' && section.id === id ) {
					return { ...section, title };
				}
				return {
					...section,
					items: section.items.map( ( item ) =>
						kind === 'item' && item.id === id
							? { ...item, title }
							: item
					),
				};
			} );
			return { ...state, tree: { ...state.tree, sections } };
		}
		case 'PATCH_ITEM': {
			const { id, changes } = action;
			const sections = state.tree.sections.map( ( section ) => ( {
				...section,
				items: section.items.map( ( item ) =>
					item.id === id ? { ...item, ...changes } : item
				),
			} ) );
			return { ...state, tree: { ...state.tree, sections } };
		}
		default:
			return state;
	}
}

/**
 * Keyboard-friendly moves: one step up or down, or to the previous or next section.
 *
 * @param {Object} tree      Tree.
 * @param {number} itemId    Item id.
 * @param {string} direction 'up', 'down', 'prev-section' or 'next-section'.
 * @return {Object|null} A MOVE_ITEM action, or null when nothing changes.
 */
export function stepItem( tree, itemId, direction ) {
	const at = locateItem( tree, itemId );
	if ( ! at ) {
		return null;
	}
	const { sectionIndex, itemIndex } = at;
	const section = tree.sections[ sectionIndex ];
	switch ( direction ) {
		case 'up':
			if ( itemIndex > 0 ) {
				return {
					type: 'MOVE_ITEM',
					itemId,
					toSectionIndex: sectionIndex,
					toIndex: itemIndex - 1,
				};
			}
			if ( sectionIndex > 0 ) {
				return {
					type: 'MOVE_ITEM',
					itemId,
					toSectionIndex: sectionIndex - 1,
					toIndex: tree.sections[ sectionIndex - 1 ].items.length,
				};
			}
			return null;
		case 'down':
			if ( itemIndex < section.items.length - 1 ) {
				return {
					type: 'MOVE_ITEM',
					itemId,
					toSectionIndex: sectionIndex,
					toIndex: itemIndex + 1,
				};
			}
			if ( sectionIndex < tree.sections.length - 1 ) {
				return {
					type: 'MOVE_ITEM',
					itemId,
					toSectionIndex: sectionIndex + 1,
					toIndex: 0,
				};
			}
			return null;
		case 'prev-section':
			return sectionIndex > 0
				? {
						type: 'MOVE_ITEM',
						itemId,
						toSectionIndex: sectionIndex - 1,
						toIndex: tree.sections[ sectionIndex - 1 ].items.length,
					}
				: null;
		case 'next-section':
			return sectionIndex < tree.sections.length - 1
				? {
						type: 'MOVE_ITEM',
						itemId,
						toSectionIndex: sectionIndex + 1,
						toIndex: 0,
					}
				: null;
		default:
			return null;
	}
}
