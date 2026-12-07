/**
 * The settings app, mounted on LMS → Settings.
 *
 * Phase 0: reads the settings and their schema from the REST API, renders one control per
 * field with @wordpress/components, and saves on submit. Pro registers extra panels through
 * window.publms.admin.registerPanel (assets/src/pro/admin/app), so the free bundle contains no
 * Pro UI. A panel that belongs to a settings section is drawn inside it, after its fields.
 */
import { createRoot, useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import {
	Button,
	Notice,
	Panel,
	PanelBody,
	SelectControl,
	Spinner,
	TextControl,
	ToggleControl,
} from '@wordpress/components';

import {
	registerPanel,
	panels,
	placePanels,
	labelFor as label,
} from './extend';
import './app.scss';

const boot = window.publmsAdmin || {};

const SECTION_LABELS = {
	general: __( 'General', 'wpinterface-lms' ),
	learning: __( 'Learning', 'wpinterface-lms' ),
	emails: __( 'Emails', 'wpinterface-lms' ),
	advanced: __( 'Advanced', 'wpinterface-lms' ),
};

// Labels the server knows better (fields, Pro's sections), by id or "section.id".
const labelFor = ( id, section = '' ) => label( boot.labels, id, section );

function Field( { section, id, field, value, onChange } ) {
	const fieldLabel = labelFor( id, section );
	const disabled = ! field.available || !! field.managed;
	const help = field.managed
		? __(
				'Set by the network administrator for every site.',
				'wpinterface-lms'
			)
		: undefined;
	const props = {
		label: fieldLabel,
		help,
		disabled,
		__nextHasNoMarginBottom: true,
	};

	switch ( field.type ) {
		case 'boolean':
			return (
				<ToggleControl
					{ ...props }
					checked={ !! value }
					onChange={ ( next ) => onChange( section, id, next ) }
				/>
			);
		case 'integer':
		case 'number':
			return (
				<TextControl
					{ ...props }
					type="number"
					value={ value ?? '' }
					min={ field.min ?? undefined }
					max={ field.max ?? undefined }
					step={ field.type === 'integer' ? 1 : 'any' }
					onChange={ ( next ) => onChange( section, id, next ) }
				/>
			);
		case 'secret':
			return (
				<div className="publms-secret-field">
					<TextControl
						{ ...props }
						type="password"
						autoComplete="new-password"
						value={ value ?? '' }
						placeholder={
							field.set
								? __(
										'Saved. Type a new value to replace it.',
										'wpinterface-lms'
									)
								: ''
						}
						help={
							help ??
							__(
								'Stored encrypted and never shown again.',
								'wpinterface-lms'
							)
						}
						onChange={ ( next ) => onChange( section, id, next ) }
					/>
					{ field.set && ! disabled && (
						<Button
							variant="link"
							isDestructive
							onClick={ () => onChange( section, id, null ) }
						>
							{ null === value
								? __(
										'Will be removed when you save',
										'wpinterface-lms'
									)
								: __( 'Remove', 'wpinterface-lms' ) }
						</Button>
					) }
				</div>
			);
		case 'select':
			return (
				<SelectControl
					{ ...props }
					value={ value }
					options={ ( field.choices || [] ).map( ( choice ) => ( {
						label: labelFor( choice, section ),
						value: choice,
					} ) ) }
					onChange={ ( next ) => onChange( section, id, next ) }
				/>
			);
		default:
			return (
				<TextControl
					{ ...props }
					type={ field.type === 'email' ? 'email' : 'text' }
					value={ value ?? '' }
					onChange={ ( next ) => onChange( section, id, next ) }
				/>
			);
	}
}

function App() {
	const [ state, setState ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ notice, setNotice ] = useState( null );

	useEffect( () => {
		apiFetch( { path: '/wpinterface-lms/v1/settings' } )
			.then( ( data ) => setState( data ) )
			.catch( ( error ) =>
				setNotice( { status: 'error', text: error.message } )
			);
	}, [] );

	if ( ! state ) {
		return (
			<p>
				<Spinner /> { __( 'Loading settings…', 'wpinterface-lms' ) }
			</p>
		);
	}

	// The store's settings live on LMS → Payments.
	const sections = Object.entries( state.fields ).filter(
		( [ section ] ) => section !== 'store'
	);
	const { inSection, alone } = placePanels(
		sections.map( ( [ section ] ) => section ),
		panels()
	);

	const onChange = ( section, id, value ) =>
		setState( {
			...state,
			values: {
				...state.values,
				[ section ]: { ...state.values[ section ], [ id ]: value },
			},
		} );

	const save = () => {
		setSaving( true );
		apiFetch( {
			path: '/wpinterface-lms/v1/settings',
			method: 'PUT',
			data: { values: state.values },
		} )
			.then( ( data ) => {
				setState( data );
				setNotice( {
					status: 'success',
					text: __( 'Settings saved.', 'wpinterface-lms' ),
				} );
			} )
			.catch( ( error ) =>
				setNotice( { status: 'error', text: error.message } )
			)
			.finally( () => setSaving( false ) );
	};

	return (
		<div className="publms-settings-app">
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.text }
				</Notice>
			) }
			<Panel>
				{ sections.map( ( [ section, fields ] ) => (
					<PanelBody
						key={ section }
						title={
							SECTION_LABELS[ section ] || labelFor( section )
						}
						initialOpen={ section === 'general' }
					>
						{ Object.entries( fields ).map( ( [ id, field ] ) => (
							<Field
								key={ id }
								section={ section }
								id={ id }
								field={ field }
								value={ state.values[ section ]?.[ id ] }
								onChange={ onChange }
							/>
						) ) }
						{ ( inSection[ section ] || [] ).map( ( panel ) => (
							<div
								key={ panel.id }
								className="publms-settings-app__extra"
							>
								{ panel.render( { state, onChange } ) }
							</div>
						) ) }
					</PanelBody>
				) ) }
				{ alone.map( ( panel ) => (
					<PanelBody
						key={ panel.id }
						title={ panel.title }
						initialOpen={ false }
					>
						{ panel.render( { state, onChange } ) }
					</PanelBody>
				) ) }
			</Panel>
			<p>
				<Button variant="primary" isBusy={ saving } onClick={ save }>
					{ __( 'Save settings', 'wpinterface-lms' ) }
				</Button>{ ' ' }
				<Button variant="link" href={ boot.statusUrl }>
					{ __( 'Status', 'wpinterface-lms' ) }
				</Button>
			</p>
		</div>
	);
}

window.publms = window.publms || {};
window.publms.admin = { registerPanel };

const node = document.getElementById( 'publms-admin-app' );
if ( node ) {
	createRoot( node ).render( <App /> );
}
