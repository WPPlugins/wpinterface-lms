/**
 * LMS → Courses: the course list as a DataViews table over the REST API (plan A2).
 */
import {
	createRoot,
	useCallback,
	useEffect,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { DataViews } from '@wordpress/dataviews';
import { Notice } from '@wordpress/components';

import './courses.scss';
import { STATUS_LABELS, curriculumSummary, siteDate } from '../labels';
import { confirmAction } from '../../builder/confirm';

const boot = window.publmsCourses || {};
const NS = '/wpinterface-lms/v1';

const DEFAULT_VIEW = {
	type: 'table',
	search: '',
	filters: [],
	page: 1,
	perPage: 20,
	sort: { field: 'modified', direction: 'desc' },
	fields: [ 'status', 'counts', 'modified' ],
	titleField: 'title',
	layout: {},
};

const fields = [
	{
		id: 'title',
		label: __( 'Title', 'wpinterface-lms' ),
		enableHiding: false,
		enableSorting: true,
		getValue: ( { item } ) => item.title,
		render: ( { item } ) => (
			<a href={ `${ boot.builderUrl }&course=${ item.id }` }>
				{ item.title || __( '(no title)', 'wpinterface-lms' ) }
			</a>
		),
	},
	{
		id: 'status',
		label: __( 'Status', 'wpinterface-lms' ),
		elements: Object.entries( STATUS_LABELS ).map(
			( [ value, label ] ) => ( { value, label } )
		),
		filterBy: { operators: [ 'is' ] },
		enableSorting: false,
		getValue: ( { item } ) => item.status,
		render: ( { item } ) => STATUS_LABELS[ item.status ] || item.status,
	},
	{
		id: 'counts',
		label: __( 'Curriculum', 'wpinterface-lms' ),
		enableSorting: false,
		getValue: ( { item } ) => item.counts?.items ?? 0,
		render: ( { item } ) => curriculumSummary( item.counts ),
	},
	{
		id: 'modified',
		label: __( 'Modified', 'wpinterface-lms' ),
		enableSorting: true,
		getValue: ( { item } ) => item.modified,
		render: ( { item } ) => siteDate( item.modified ),
	},
];

function App() {
	const [ view, setView ] = useState( DEFAULT_VIEW );
	const [ data, setData ] = useState( [] );
	const [ total, setTotal ] = useState( 0 );
	const [ isLoading, setLoading ] = useState( true );
	const [ notice, setNotice ] = useState( null );

	const load = useCallback( async () => {
		setLoading( true );
		const params = new URLSearchParams( {
			page: view.page,
			per_page: view.perPage,
			orderby: view.sort?.field || 'modified',
			order: view.sort?.direction || 'desc',
		} );
		if ( view.search ) {
			params.set( 'search', view.search );
		}
		const status = view.filters.find(
			( f ) => f.field === 'status'
		)?.value;
		if ( status ) {
			params.set( 'status', status );
		}
		try {
			const response = await apiFetch( {
				path: `${ NS }/courses?${ params.toString() }`,
				parse: false,
			} );
			setTotal( Number( response.headers.get( 'X-WP-Total' ) || 0 ) );
			setData( await response.json() );
		} catch ( error ) {
			setNotice( { status: 'error', text: error.message } );
		} finally {
			setLoading( false );
		}
	}, [ view ] );

	useEffect( () => {
		load();
	}, [ load ] );

	const actions = [
		{
			id: 'builder',
			label: __( 'Open builder', 'wpinterface-lms' ),
			isPrimary: true,
			callback: ( items ) => {
				window.location.href = `${ boot.builderUrl }&course=${ items[ 0 ].id }`;
			},
		},
		{
			id: 'edit',
			label: __( 'Edit description', 'wpinterface-lms' ),
			callback: ( items ) => {
				window.location.href = items[ 0 ].edit_link;
			},
		},
		{
			id: 'view',
			label: __( 'View', 'wpinterface-lms' ),
			callback: ( items ) => {
				window.open( items[ 0 ].link, '_blank' );
			},
		},
		{
			id: 'duplicate',
			label: __( 'Duplicate', 'wpinterface-lms' ),
			isEligible: () => boot.canCreate !== false,
			callback: async ( items ) => {
				try {
					const copy = await apiFetch( {
						path: `${ NS }/courses/${ items[ 0 ].id }/duplicate`,
						method: 'POST',
					} );
					setNotice( {
						status: 'success',
						text: sprintf(
							/* translators: %s: course title. */
							__( 'Duplicated as "%s".', 'wpinterface-lms' ),
							copy.title
						),
					} );
					load();
				} catch ( error ) {
					setNotice( { status: 'error', text: error.message } );
				}
			},
		},
		{
			id: 'trash',
			label: __( 'Trash', 'wpinterface-lms' ),
			isEligible: () => boot.canDelete !== false,
			isDestructive: true,
			supportsBulk: true,
			callback: async ( items ) => {
				if (
					! confirmAction(
						__(
							'Move the selected courses and their content to the trash?',
							'wpinterface-lms'
						)
					)
				) {
					return;
				}
				for ( const item of items ) {
					await apiFetch( {
						path: `${ NS }/courses/${ item.id }`,
						method: 'DELETE',
					} ).catch( ( error ) =>
						setNotice( { status: 'error', text: error.message } )
					);
				}
				load();
			},
		},
	];

	return (
		<div className="publms-courses-app">
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.text }
				</Notice>
			) }
			<DataViews
				data={ data }
				fields={ fields }
				view={ view }
				onChangeView={ setView }
				actions={ actions }
				isLoading={ isLoading }
				paginationInfo={ {
					totalItems: total,
					totalPages: Math.max(
						1,
						Math.ceil( total / view.perPage )
					),
				} }
				defaultLayouts={ { table: {} } }
				getItemId={ ( item ) => String( item.id ) }
			/>
			<p className="description">
				<a href={ boot.classicUrl }>
					{ __(
						'Classic list (bulk and quick edit)',
						'wpinterface-lms'
					) }
				</a>
			</p>
		</div>
	);
}

const node = document.getElementById( 'publms-courses' );
if ( node ) {
	createRoot( node ).render( <App /> );
}
