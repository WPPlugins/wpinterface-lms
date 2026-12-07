/**
 * The builder's extension points. Pro (assets/src/pro/builder) registers here; nothing in
 * this file knows about Pro.
 *
 * - registerPanel: a tab in the inspector for a kind ('course', 'section', 'item').
 * - registerQuestionEditor: the editor component of a question type.
 * - registerToolbarAction: a button in the builder's toolbar.
 */
const panels = [];
const questionEditors = {};
const toolbarActions = [];

export function registerPanel( panel ) {
	if ( ! panel?.id || panels.some( ( p ) => p.id === panel.id ) ) {
		return;
	}
	panels.push( panel );
}

export function panelsFor( kind, context ) {
	return panels.filter(
		( panel ) =>
			( ! panel.kind || panel.kind === kind ) &&
			( ! panel.when || panel.when( context ) )
	);
}

export function registerQuestionEditor( type, component ) {
	if ( type && component ) {
		questionEditors[ type ] = component;
	}
}

export function questionEditor( type ) {
	return questionEditors[ type ] || null;
}

export function registerToolbarAction( action ) {
	if ( ! action?.id || toolbarActions.some( ( a ) => a.id === action.id ) ) {
		return;
	}
	toolbarActions.push( action );
}

export function toolbarActionsList() {
	return [ ...toolbarActions ];
}
