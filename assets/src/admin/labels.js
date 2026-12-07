/**
 * Labels shared by the admin screens and the builder.
 */
import { _n, __, sprintf } from '@wordpress/i18n';
import { dateI18n, getSettings } from '@wordpress/date';

export const STATUS_LABELS = {
	publish: __( 'Published', 'wpinterface-lms' ),
	draft: __( 'Draft', 'wpinterface-lms' ),
	pending: __( 'Pending review', 'wpinterface-lms' ),
	private: __( 'Private', 'wpinterface-lms' ),
	future: __( 'Scheduled', 'wpinterface-lms' ),
};

export const statusLabel = ( status ) => STATUS_LABELS[ status ] || status;

/**
 * "3 sections · 1 lesson · 2 quizzes", leaving out the kinds a course has none of.
 *
 * @param {Object} counts Counts from the REST API.
 * @return {string} Summary.
 */
export function curriculumSummary( counts = {} ) {
	const parts = [
		[
			counts.sections,
			/* translators: %d: number of sections. */
			_n(
				'%d section',
				'%d sections',
				counts.sections || 0,
				'wpinterface-lms'
			),
		],
		[
			counts.lessons,
			/* translators: %d: number of lessons. */
			_n(
				'%d lesson',
				'%d lessons',
				counts.lessons || 0,
				'wpinterface-lms'
			),
		],
		[
			counts.quizzes,
			/* translators: %d: number of quizzes. */
			_n(
				'%d quiz',
				'%d quizzes',
				counts.quizzes || 0,
				'wpinterface-lms'
			),
		],
		[
			counts.assignments,
			/* translators: %d: number of assignments. */
			_n(
				'%d assignment',
				'%d assignments',
				counts.assignments || 0,
				'wpinterface-lms'
			),
		],
	]
		.filter( ( [ n ] ) => n > 0 )
		.map( ( [ n, format ] ) => sprintf( format, n ) );
	return parts.length
		? parts.join( ' · ' )
		: __( 'Empty', 'wpinterface-lms' );
}

/**
 * A GMT MySQL date in the site's date and time format.
 *
 * @param {string} gmt "2026-11-09 12:17:12".
 * @return {string} Formatted date.
 */
export function siteDate( gmt ) {
	if ( ! gmt || gmt.startsWith( '0000' ) ) {
		return '—';
	}
	const settings = getSettings();
	return dateI18n(
		`${ settings.formats.date } ${ settings.formats.time }`,
		`${ gmt.replace( ' ', 'T' ) }Z`
	);
}
