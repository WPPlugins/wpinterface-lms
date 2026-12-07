/**
 * Protected lesson files (ADR 0010, option C): uploaded straight to the plugin's private
 * folder, never to the Media Library, and given to students only through links made for them.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import { Button, Notice, SelectControl, Spinner } from '@wordpress/components';

/**
 * How a protected file can be given, for its type.
 *
 * @param {string} type MIME type.
 * @return {Object[]} Options.
 */
const usesFor = ( type ) => [
	{
		value: 'download',
		label: __( 'A download', 'wpinterface-lms' ),
	},
	...( `${ type }`.startsWith( 'audio/' )
		? [
				{
					value: 'audio',
					label: __( 'The lesson’s audio', 'wpinterface-lms' ),
				},
			]
		: [] ),
	...( type === 'application/pdf'
		? [
				{
					value: 'document',
					label: __( 'The lesson’s PDF document', 'wpinterface-lms' ),
				},
			]
		: [] ),
	{
		value: 'transcript',
		label: __( 'The transcript file', 'wpinterface-lms' ),
	},
];

/**
 * A size people read: "1.2 MB".
 *
 * @param {number} bytes Bytes.
 * @return {string} Size.
 */
const size = ( bytes ) => {
	const units = [ 'B', 'KB', 'MB', 'GB' ];
	let value = bytes;
	let unit = 0;
	while ( value >= 1024 && unit < units.length - 1 ) {
		value /= 1024;
		unit++;
	}
	return `${ unit ? value.toFixed( 1 ) : value } ${ units[ unit ] }`;
};

/**
 * The list and its upload button.
 *
 * @param {Object} props          Props.
 * @param {number} props.lessonId Lesson.
 * @return {Element} Field.
 */
export function ProtectedFiles( { lessonId } ) {
	const [ files, setFiles ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const input = useRef( null );
	const path = `/wpinterface-lms/v1/lessons/${ lessonId }/private-files`;

	useEffect( () => {
		apiFetch( { path } )
			.then( setFiles )
			.catch( ( e ) => setError( e.message ) );
	}, [ path ] );

	const upload = ( event ) => {
		const file = event.target.files?.[ 0 ];
		if ( ! file ) {
			return;
		}
		const body = new window.FormData();
		body.append( 'file', file );
		setBusy( true );
		setError( '' );
		apiFetch( { path, method: 'POST', body } )
			.then( setFiles )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => {
				setBusy( false );
				if ( input.current ) {
					input.current.value = '';
				}
			} );
	};

	const setUse = ( id, use ) => {
		setBusy( true );
		setError( '' );
		apiFetch( { path: `${ path }/${ id }`, method: 'PUT', data: { use } } )
			.then( setFiles )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( false ) );
	};

	const remove = ( id ) => {
		setBusy( true );
		setError( '' );
		apiFetch( { path: `${ path }/${ id }`, method: 'DELETE' } )
			.then( setFiles )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( false ) );
	};

	const inputId = `publms-protected-files-${ lessonId }`;
	return (
		<fieldset className="publms-media-list">
			<legend className="components-base-control__label">
				{ __( 'Protected files', 'wpinterface-lms' ) }
			</legend>
			{ window.publmsBuilder?.privateExposed && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'This web server serves the private folder directly, so these files are protected only by their random names. The Status screen shows the line that closes the folder.',
						'wpinterface-lms'
					) }
				</Notice>
			) }
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ null === files && ! error && <Spinner /> }
			{ files?.length > 0 && (
				<ul>
					{ files.map( ( file ) => (
						<li key={ file.id }>
							<span>
								{ file.name }{ ' ' }
								<span className="description">
									{ size( file.size ) }
								</span>
							</span>
							<SelectControl
								__nextHasNoMarginBottom
								label={ __(
									'Students get it as',
									'wpinterface-lms'
								) }
								value={ file.use || 'download' }
								options={ usesFor( file.type ) }
								disabled={ busy }
								onChange={ ( use ) => setUse( file.id, use ) }
							/>
							<Button
								variant="link"
								isDestructive
								disabled={ busy }
								onClick={ () => remove( file.id ) }
								label={ sprintf(
									/* translators: %s: file name. */
									__( 'Delete %s', 'wpinterface-lms' ),
									file.name
								) }
							>
								{ __( 'Delete', 'wpinterface-lms' ) }
							</Button>
						</li>
					) ) }
				</ul>
			) }
			<input
				ref={ input }
				id={ inputId }
				type="file"
				className="screen-reader-text"
				onChange={ upload }
				disabled={ busy }
			/>
			<Button
				variant="secondary"
				isBusy={ busy }
				disabled={ busy }
				onClick={ () => input.current?.click() }
			>
				{ busy
					? __( 'Uploading…', 'wpinterface-lms' )
					: __( 'Upload a file', 'wpinterface-lms' ) }
			</Button>
			<p className="components-base-control__help">
				{ __(
					'Files uploaded here never go to the Media Library and have no public address. Only students who can open this lesson get them, through links made for each of them. A file can be a download, or the lesson’s audio, PDF or transcript, which then replaces the Media Library file chosen above. Deleting the lesson deletes them.',
					'wpinterface-lms'
				) }
			</p>
		</fieldset>
	);
}
