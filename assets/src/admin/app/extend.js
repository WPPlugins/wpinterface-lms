/**
 * The admin app's extension points. Pro (assets/src/pro/admin/app) registers panels here;
 * nothing in this file knows about Pro.
 */
const registry = [];

/**
 * Register a panel the settings app renders.
 *
 * A panel with a `section` is drawn inside that settings section, after its fields (help
 * text and buttons that belong with them), so a topic has one section. A panel without one,
 * or whose section is not on the screen, gets a section of its own after the settings.
 *
 * @param {Object}   panel           Panel.
 * @param {string}   panel.id        Unique id.
 * @param {string}   panel.title     Panel title, for a section of its own.
 * @param {string}   [panel.section] Settings section to join.
 * @param {Function} panel.render    Renders the panel body; receives { state, onChange }.
 */
export function registerPanel( panel ) {
	if (
		! panel ||
		! panel.id ||
		registry.some( ( p ) => p.id === panel.id )
	) {
		return;
	}
	registry.push( panel );
}

/**
 * Registered panels, in registration order.
 *
 * @return {Array} Panels.
 */
export function panels() {
	return [ ...registry ];
}

/**
 * Sort panels into the sections they join and those that stand alone.
 *
 * @param {string[]} sections Section ids on the screen.
 * @param {Array}    list     Panels.
 * @return {{inSection: Object<string, Array>, alone: Array}} Panels by section, and the rest.
 */
export function placePanels( sections, list ) {
	const inSection = {};
	const alone = [];
	list.forEach( ( panel ) => {
		if ( panel.section && sections.includes( panel.section ) ) {
			inSection[ panel.section ] = [
				...( inSection[ panel.section ] || [] ),
				panel,
			];
		} else {
			alone.push( panel );
		}
	} );
	return { inSection, alone };
}

/**
 * A field's, section's or choice's label: the server's for the field in its section, then
 * the server's for the id, else the id in sentence case.
 *
 * @param {Object} labels    Labels from the server, by id or "section.id".
 * @param {string} id        Field, section or choice id.
 * @param {string} [section] Section the field is in.
 * @return {string} Label.
 */
export function labelFor( labels, id, section = '' ) {
	const known = labels || {};
	if ( section && known[ `${ section }.${ id }` ] ) {
		return known[ `${ section }.${ id }` ];
	}
	if ( known[ id ] ) {
		return known[ id ];
	}
	const words = String( id ).split( '_' ).join( ' ' );
	return words.charAt( 0 ).toUpperCase() + words.slice( 1 );
}
