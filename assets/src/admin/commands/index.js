/**
 * The LMS in WordPress’s command palette (plan R14): "Add new course", "Go to …" for the LMS
 * screens where WordPress does not list the menu itself, and "Open course: …" from a course
 * search. The server decides which commands the user gets (Admin\Commands); this file only
 * registers what it was given. It loads only where WordPress loaded the palette.
 */
import { dispatch } from '@wordpress/data';
import { store as commandsStore } from '@wordpress/commands';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { decodeEntities } from '@wordpress/html-entities';

const boot = window.publmsCommands || {};

const open = ( url ) => {
	document.location.href = url;
};

for ( const command of boot.commands || [] ) {
	dispatch( commandsStore ).registerCommand( {
		name: command.name,
		label: command.label,
		keywords: [ 'lms' ],
		// WordPress 7.0+ shows the category; 6.9 ignores it.
		category: 'view',
		callback: ( { close } ) => {
			close();
			open( command.url );
		},
	} );
}

/**
 * Courses matching what was typed, as commands that open the course builder.
 *
 * @param {Object} props        Loader props.
 * @param {string} props.search What was typed in the palette.
 * @return {{commands: Array, isLoading: boolean}} Commands.
 */
function useCourseCommands( { search } ) {
	const [ courses, setCourses ] = useState( [] );
	const [ isLoading, setIsLoading ] = useState( false );
	const term = ( search || '' ).trim();

	useEffect( () => {
		if ( term.length < 2 ) {
			setCourses( [] );
			setIsLoading( false );
			return;
		}
		const controller = new window.AbortController();
		// Answers to an earlier search are dropped, however the browser reports the abort.
		let live = true;
		setIsLoading( true );
		// Wait for a pause in typing before asking the server.
		const timer = setTimeout( () => {
			apiFetch( {
				path: addQueryArgs( boot.courses.path, {
					search: term,
					per_page: 10,
					orderby: 'title',
					order: 'asc',
				} ),
				signal: controller.signal,
			} )
				.then( ( items ) => {
					if ( live ) {
						setCourses( Array.isArray( items ) ? items : [] );
						setIsLoading( false );
					}
				} )
				.catch( () => {
					if ( live ) {
						setCourses( [] );
						setIsLoading( false );
					}
				} );
		}, 250 );
		return () => {
			live = false;
			clearTimeout( timer );
			controller.abort();
		};
	}, [ term ] );

	const commands = useMemo(
		() =>
			courses.map( ( course ) => {
				const title =
					decodeEntities( course.title || '' ) ||
					__( '(no title)', 'wpinterface-lms' );
				return {
					name: `publms/open-course-${ course.id }`,
					label: sprintf(
						/* translators: %s: course title. */
						__( 'Open course: %s', 'wpinterface-lms' ),
						title
					),
					// The palette filters loader results by what was typed: match the title.
					searchLabel: title,
					keywords: [ term ],
					callback: ( { close } ) => {
						close();
						open(
							addQueryArgs( boot.courses.builderUrl, {
								course: course.id,
							} )
						);
					},
				};
			} ),
		[ courses, term ]
	);

	return { commands, isLoading };
}

if ( boot.courses ) {
	dispatch( commandsStore ).registerCommandLoader( {
		name: 'publms/open-course',
		hook: useCourseCommands,
		category: 'view',
	} );
}
