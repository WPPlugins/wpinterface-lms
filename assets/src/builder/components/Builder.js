/**
 * The builder's shell: loads the course, keeps the reducer, and wires the tree and the
 * inspector to the REST client.
 */
import {
	createContext,
	useCallback,
	useContext,
	useEffect,
	useReducer,
	useRef,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button, Notice, Spinner } from '@wordpress/components';

import { api } from '../api';
import { initialState, reducer, orderPayload } from '../store';
import { toolbarActionsList } from '../extend';
import { Tree } from './Tree';
import { statusLabel } from '../../admin/labels';
import { Inspector } from './Inspector';

export const BuilderContext = createContext( null );

export function useBuilder() {
	return useContext( BuilderContext );
}

export function Builder( { boot } ) {
	const [ state, dispatchToReact ] = useReducer( reducer, initialState );
	const stateRef = useRef( state );
	stateRef.current = state;
	// Apply each action to the ref at once as well, so code that saves right after a move
	// (persistOrder) sends the new order, not the one from before React re-renders.
	const dispatch = useCallback( ( action ) => {
		stateRef.current = reducer( stateRef.current, action );
		dispatchToReact( action );
	}, [] );
	const courseId = boot.courseId;

	const load = useCallback( async () => {
		try {
			const data = await api.boot( courseId );
			dispatch( {
				type: 'LOADED',
				course: data.course,
				tree: data.curriculum,
				meta: {
					questionTypes: data.question_types,
					itemTypes: data.item_types,
					schema: data.schema,
					features: data.features,
					canPublish: data.can_publish,
					editBase: data.edit_base,
					extra: data,
				},
			} );
			if ( ! stateRef.current.selected ) {
				dispatch( {
					type: 'SELECT',
					selected: { kind: 'course', id: courseId },
				} );
			}
		} catch ( error ) {
			dispatch( { type: 'ERROR', error: error.message } );
		}
	}, [ courseId, dispatch ] );

	useEffect( () => {
		load();
	}, [ load ] );

	/**
	 * Run a write against the server, replacing the tree with its answer. Conflicts set the
	 * reload notice; other errors show their message.
	 *
	 * @param {Function} work  Receives the current version, returns the request promise.
	 * @param {Function} after Optional: receives the response, returns the tree to apply.
	 * @return {Promise<any>} The response, or undefined on failure.
	 */
	const commit = useCallback(
		async ( work, after ) => {
			dispatch( { type: 'SAVING' } );
			try {
				const response = await work( stateRef.current.tree.version );
				const tree = after ? after( response ) : response;
				if ( tree && tree.sections ) {
					dispatch( { type: 'SET_TREE', tree } );
				}
				return response;
			} catch ( error ) {
				dispatch( {
					type: 'ERROR',
					error: error.message,
					conflict: !! error.conflict,
				} );
				return undefined;
			} finally {
				dispatch( { type: 'SAVED' } );
			}
		},
		[ dispatch ]
	);

	const persistOrder = useCallback( () => {
		const tree = stateRef.current.tree;
		return commit( ( version ) =>
			api.reorder( courseId, version, orderPayload( tree ) )
		);
	}, [ commit, courseId ] );

	const value = {
		boot,
		courseId,
		state,
		dispatch,
		commit,
		reload: load,
		persistOrder,
		getState: () => stateRef.current,
		api,
	};

	if ( ! state.loaded ) {
		return (
			<div className="publms-builder__loading">
				{ state.error ? (
					<Notice status="error" isDismissible={ false }>
						{ state.error }
					</Notice>
				) : (
					<>
						<Spinner />{ ' ' }
						{ __( 'Loading the course…', 'wpinterface-lms' ) }
					</>
				) }
			</div>
		);
	}

	return (
		<BuilderContext.Provider value={ value }>
			<div className="publms-builder">
				<header className="publms-builder__toolbar">
					<a
						href={ boot.coursesUrl }
						className="publms-builder__back"
					>
						← { __( 'Courses', 'wpinterface-lms' ) }
					</a>
					<h1 className="publms-builder__title">
						{ state.course?.title }
						<span
							className={ `publms-status-badge publms-status-badge--${ state.course?.status }` }
						>
							{ statusLabel( state.course?.status ) }
						</span>
					</h1>
					<div className="publms-builder__actions">
						{ state.saving > 0 ? (
							<span
								className="publms-builder__saving"
								role="status"
							>
								<Spinner />{ ' ' }
								{ __( 'Saving…', 'wpinterface-lms' ) }
							</span>
						) : (
							<span
								className="publms-builder__saved"
								role="status"
							>
								{ sprintf(
									/* translators: %d: curriculum version. */
									__( 'Saved (v%d)', 'wpinterface-lms' ),
									state.tree.version
								) }
							</span>
						) }
						{ toolbarActionsList().map( ( action ) => (
							<Button
								key={ action.id }
								variant="secondary"
								onClick={ () => action.onClick( value ) }
							>
								{ action.label }
							</Button>
						) ) }
						<Button
							variant="secondary"
							href={ state.course?.link }
							target="_blank"
						>
							{ __( 'View course', 'wpinterface-lms' ) }
						</Button>
						<Button
							variant="primary"
							href={ state.course?.edit_link }
						>
							{ __( 'Edit description', 'wpinterface-lms' ) }
						</Button>
					</div>
				</header>
				{ state.error && (
					<Notice
						status={ state.conflict ? 'warning' : 'error' }
						onRemove={ () => dispatch( { type: 'CLEAR_ERROR' } ) }
						actions={
							state.conflict
								? [
										{
											label: __(
												'Reload',
												'wpinterface-lms'
											),
											onClick: load,
										},
									]
								: []
						}
					>
						{ state.error }
					</Notice>
				) }
				<div className="publms-builder__body">
					<section
						className="publms-builder__tree"
						aria-label={ __( 'Curriculum', 'wpinterface-lms' ) }
					>
						<Tree />
					</section>
					<aside
						className="publms-builder__inspector"
						aria-label={ __( 'Details', 'wpinterface-lms' ) }
					>
						<Inspector />
					</aside>
				</div>
			</div>
		</BuilderContext.Provider>
	);
}
