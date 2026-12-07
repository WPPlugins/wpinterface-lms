/**
 * Pieces every staff screen shares: the REST namespace, loading a page of a collection for a
 * DataViews view, the course filter, and small cells.
 */
import { useCallback, useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';

export const NS = '/wpinterface-lms/v1';
export const boot = window.publmsManage || {};

/**
 * The value of a view's "is" filter on a field, or ''.
 *
 * @param {Object} view  DataViews view.
 * @param {string} field Field id.
 * @return {*} Value.
 */
export function filterValue( view, field ) {
	const filter = ( view.filters || [] ).find( ( f ) => f.field === field );
	return filter && filter.value !== undefined && filter.value !== null
		? filter.value
		: '';
}

/**
 * Load a page of a collection whenever the view changes.
 *
 * @param {string}   path   Route under the namespace.
 * @param {Object}   view   DataViews view.
 * @param {Function} params Builds extra query arguments from the view.
 * @return {Object} { data, total, isLoading, error, reload }
 */
export function useCollection( path, view, params = () => ( {} ) ) {
	const [ data, setData ] = useState( [] );
	const [ total, setTotal ] = useState( 0 );
	const [ isLoading, setLoading ] = useState( true );
	const [ error, setError ] = useState( null );
	const extra = JSON.stringify( params( view ) );

	const reload = useCallback( async () => {
		setLoading( true );
		setError( null );
		const query = new URLSearchParams( {
			page: view.page || 1,
			per_page: view.perPage || 20,
			...( view.search ? { search: view.search } : {} ),
			...JSON.parse( extra ),
		} );
		try {
			const response = await apiFetch( {
				path: `${ NS }${ path }?${ query.toString() }`,
				parse: false,
			} );
			setTotal( Number( response.headers.get( 'X-WP-Total' ) || 0 ) );
			setData( await response.json() );
		} catch ( e ) {
			setError( e.message || String( e ) );
			setData( [] );
		} finally {
			setLoading( false );
		}
	}, [ path, view.page, view.perPage, view.search, extra ] );

	useEffect( () => {
		reload();
	}, [ reload ] );

	return { data, total, isLoading, error, reload };
}

/**
 * The courses the viewer manages, as DataViews filter elements.
 *
 * @return {Array<Object>} Elements.
 */
export function useCourseElements() {
	const [ elements, setElements ] = useState( [] );
	useEffect( () => {
		apiFetch( {
			path: `${ NS }/courses?per_page=100&orderby=title&order=asc`,
		} )
			.then( ( courses ) =>
				setElements(
					courses.map( ( course ) => ( {
						value: course.id,
						label:
							course.title ||
							__( '(no title)', 'wpinterface-lms' ),
					} ) )
				)
			)
			.catch( () => setElements( [] ) );
	}, [] );
	return elements;
}

/**
 * A course filter field for DataViews.
 *
 * @param {Array<Object>} elements Courses.
 * @return {Object} Field.
 */
export function courseField( elements ) {
	return {
		id: 'course_id',
		label: __( 'Course', 'wpinterface-lms' ),
		elements,
		filterBy: { operators: [ 'is' ] },
		enableSorting: false,
		getValue: ( { item } ) => item.course_id,
		render: ( { item } ) => item.course || item.course_title || '—',
	};
}

/**
 * Pagination info for DataViews.
 *
 * @param {number} total   Items.
 * @param {number} perPage Per page.
 * @return {Object} Info.
 */
export function pages( total, perPage ) {
	return {
		totalItems: total,
		totalPages: Math.max( 1, Math.ceil( total / ( perPage || 20 ) ) ),
	};
}

/**
 * A person with their avatar and email.
 *
 * @param {Object} props      Props.
 * @param {Object} props.item Row with name, email and avatar.
 * @return {Element} Cell.
 */
export function Person( { item } ) {
	return (
		<span className="publms-person-cell">
			{ item.avatar && (
				<img src={ item.avatar } alt="" width="32" height="32" />
			) }
			<span>
				<strong>{ item.name }</strong>
				{ item.email && (
					<span className="publms-person-cell__email">
						{ item.email }
					</span>
				) }
			</span>
		</span>
	);
}

/**
 * A dismissible notice, or nothing.
 *
 * @param {Object}   props          Props.
 * @param {Object}   props.notice   { status, text } or null.
 * @param {Function} props.onRemove Called on dismiss.
 * @return {Element|null} Notice.
 */
export function NoticeBar( { notice, onRemove } ) {
	if ( ! notice ) {
		return null;
	}
	return (
		<Notice status={ notice.status } onRemove={ onRemove }>
			{ notice.text }
		</Notice>
	);
}

/**
 * Run a request and report the outcome.
 *
 * @param {Object}   request   apiFetch options.
 * @param {Function} setNotice Notice setter.
 * @param {string}   success   Message on success.
 * @return {Promise<*>} Response, or null on error.
 */
export async function act( request, setNotice, success ) {
	try {
		const result = await apiFetch( request );
		if ( success ) {
			setNotice( { status: 'success', text: success } );
		}
		return result;
	} catch ( e ) {
		setNotice( { status: 'error', text: e.message || String( e ) } );
		return null;
	}
}
