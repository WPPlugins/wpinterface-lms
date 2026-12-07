/**
 * LMS → Certificates (plan C2, ADR 0003): certificate designs and their designer. The preview
 * draws the same markup and stylesheet as templates/certificate/designed.php, so what staff
 * see here is what students get.
 */
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	Card,
	CardBody,
	CardFooter,
	CheckboxControl,
	Modal,
	RangeControl,
	SelectControl,
	Spinner,
	TextControl,
	TextareaControl,
} from '@wordpress/components';

import { confirmAction } from './confirm';
import { NS, NoticeBar, act } from './shared';

const FONTS = {
	serif: __( 'Serif', 'wpinterface-lms' ),
	sans: __( 'Sans-serif', 'wpinterface-lms' ),
	display: __( 'Display serif', 'wpinterface-lms' ),
	script: __( 'Script', 'wpinterface-lms' ),
	mono: __( 'Monospace', 'wpinterface-lms' ),
};

const BORDERS = {
	none: __( 'None', 'wpinterface-lms' ),
	thin: __( 'Thin line', 'wpinterface-lms' ),
	double: __( 'Double line', 'wpinterface-lms' ),
	frame: __( 'Frame', 'wpinterface-lms' ),
};

let counter = 0;
const newId = () =>
	`e${ Date.now().toString( 36 ) }${ ( counter++ ).toString( 36 ) }`;

/**
 * Image URLs for attachment ids.
 *
 * @param {number[]} ids Attachment ids.
 * @return {Object} URL by id.
 */
function useMediaUrls( ids ) {
	const [ urls, setUrls ] = useState( {} );
	const key = ids.filter( Boolean ).sort().join( ',' );
	useEffect( () => {
		if ( ! key ) {
			return;
		}
		apiFetch( {
			path: `/wp/v2/media?include=${ key }&per_page=100&_fields=id,source_url`,
		} )
			.then( ( items ) =>
				setUrls( ( current ) => ( {
					...current,
					...Object.fromEntries(
						items.map( ( m ) => [ m.id, m.source_url ] )
					),
				} ) )
			)
			.catch( () => {} );
	}, [ key ] );
	return urls;
}

/**
 * A certificate drawn from its layout.
 *
 * @param {Object}   props          Props.
 * @param {Object}   props.layout   Layout.
 * @param {Object}   props.values   Field values.
 * @param {string}   props.selected Selected element id.
 * @param {Function} props.onPick   Called with an element id on pointer down.
 * @param {Object}   props.canvas   Ref for the page element.
 * @return {Element} Certificate.
 */
export function Certificate( { layout, values, selected, onPick, canvas } ) {
	const images = useMediaUrls( [
		layout.background.image,
		...layout.elements.map( ( el ) => el.image ),
	] );
	const style = {
		'--publms-cert-bg': layout.background.color,
		'--publms-cert-accent': layout.background.accent,
		backgroundImage:
			layout.background.image && images[ layout.background.image ]
				? `url(${ images[ layout.background.image ] })`
				: undefined,
	};
	return (
		<div
			ref={ canvas }
			className={ [
				'publms-cert',
				`publms-cert--${ layout.paper }`,
				`publms-cert--${ layout.orientation }`,
				`publms-cert--border-${ layout.background.border }`,
			].join( ' ' ) }
			style={ style }
		>
			{ layout.elements.map( ( el ) => {
				const box = {
					left: `${ el.x }%`,
					top: `${ el.y }%`,
					width: `${ el.w }%`,
				};
				const pick = onPick
					? {
							onPointerDown: ( event ) => onPick( el.id, event ),
							'data-selected': selected === el.id || undefined,
						}
					: {};
				if ( el.type === 'line' ) {
					return (
						<span
							key={ el.id }
							className="publms-cert__el publms-cert__line"
							style={ { ...box, borderColor: el.color } }
							{ ...pick }
						/>
					);
				}
				if ( el.type === 'image' ) {
					return images[ el.image ] ? (
						<img
							key={ el.id }
							className="publms-cert__el publms-cert__image"
							style={ box }
							src={ images[ el.image ] }
							alt=""
							draggable={ false }
							{ ...pick }
						/>
					) : (
						<span
							key={ el.id }
							className="publms-cert__el publms-cert__placeholder"
							style={ box }
							{ ...pick }
						>
							{ __( 'Image', 'wpinterface-lms' ) }
						</span>
					);
				}
				return (
					<p
						key={ el.id }
						className={ `publms-cert__el publms-cert__text publms-cert__font--${ el.font }` }
						style={ {
							...box,
							fontSize: `calc(${ el.size } * 1cqw)`,
							color: el.color,
							textAlign: el.align,
							fontWeight: el.weight,
							fontStyle: el.italic ? 'italic' : 'normal',
							textTransform: el.upper ? 'uppercase' : 'none',
							letterSpacing: `${ el.spacing }em`,
						} }
						{ ...pick }
					>
						{ el.type === 'field'
							? values[ el.field ] || `{${ el.field }}`
							: el.text || ' ' }
					</p>
				);
			} ) }
		</div>
	);
}

/**
 * Pick one image from the media library.
 *
 * @param {Function} onPick Called with the attachment id.
 */
function pickImage( onPick ) {
	if ( ! window.wp?.media ) {
		return;
	}
	const frame = window.wp.media( {
		title: __( 'Choose an image', 'wpinterface-lms' ),
		library: { type: 'image' },
		multiple: false,
	} );
	frame.on( 'select', () =>
		onPick( frame.state().get( 'selection' ).first().id )
	);
	frame.open();
}

function ColorField( { label, value, onChange } ) {
	return (
		<TextControl
			__nextHasNoMarginBottom
			__next40pxDefaultSize
			type="color"
			label={ label }
			value={ value }
			onChange={ onChange }
		/>
	);
}

function Inspector( { element, fields, onChange, onRemove, onDuplicate } ) {
	const set = ( key ) => ( value ) => onChange( { [ key ]: value } );
	const number = ( key, label, min, max, step = 0.5 ) => (
		<TextControl
			__nextHasNoMarginBottom
			__next40pxDefaultSize
			type="number"
			label={ label }
			min={ min }
			max={ max }
			step={ step }
			value={ element[ key ] }
			onChange={ ( v ) =>
				onChange( {
					[ key ]: Math.max( min, Math.min( max, Number( v ) || 0 ) ),
				} )
			}
		/>
	);
	const isText = element.type === 'text' || element.type === 'field';
	return (
		<div className="publms-designer__props">
			{ element.type === 'text' && (
				<TextareaControl
					__nextHasNoMarginBottom
					label={ __( 'Text', 'wpinterface-lms' ) }
					rows={ 2 }
					value={ element.text }
					onChange={ set( 'text' ) }
				/>
			) }
			{ element.type === 'field' && (
				<SelectControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Shows', 'wpinterface-lms' ) }
					value={ element.field }
					options={ Object.entries( fields ).map(
						( [ value, label ] ) => ( {
							value,
							label,
						} )
					) }
					onChange={ set( 'field' ) }
				/>
			) }
			{ element.type === 'image' && (
				<Button
					variant="secondary"
					onClick={ () => pickImage( set( 'image' ) ) }
				>
					{ element.image
						? __( 'Replace image', 'wpinterface-lms' )
						: __( 'Choose image', 'wpinterface-lms' ) }
				</Button>
			) }
			<div className="publms-designer__grid">
				{ number( 'x', __( 'Left (%)', 'wpinterface-lms' ), 0, 100 ) }
				{ number( 'y', __( 'Top (%)', 'wpinterface-lms' ), 0, 100 ) }
				{ number( 'w', __( 'Width (%)', 'wpinterface-lms' ), 1, 100 ) }
			</div>
			{ isText && (
				<>
					<RangeControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Size', 'wpinterface-lms' ) }
						min={ 0.5 }
						max={ 15 }
						step={ 0.1 }
						value={ element.size }
						onChange={ set( 'size' ) }
					/>
					<div className="publms-designer__grid">
						<SelectControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __( 'Font', 'wpinterface-lms' ) }
							value={ element.font }
							options={ Object.entries( FONTS ).map(
								( [ value, label ] ) => ( {
									value,
									label,
								} )
							) }
							onChange={ set( 'font' ) }
						/>
						<SelectControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __( 'Align', 'wpinterface-lms' ) }
							value={ element.align }
							options={ [
								{
									value: 'left',
									label: __( 'Left', 'wpinterface-lms' ),
								},
								{
									value: 'center',
									label: __( 'Center', 'wpinterface-lms' ),
								},
								{
									value: 'right',
									label: __( 'Right', 'wpinterface-lms' ),
								},
							] }
							onChange={ set( 'align' ) }
						/>
					</div>
					<div className="publms-designer__checks">
						<CheckboxControl
							__nextHasNoMarginBottom
							label={ __( 'Bold', 'wpinterface-lms' ) }
							checked={ element.weight === 700 }
							onChange={ ( on ) =>
								onChange( { weight: on ? 700 : 400 } )
							}
						/>
						<CheckboxControl
							__nextHasNoMarginBottom
							label={ __( 'Italic', 'wpinterface-lms' ) }
							checked={ element.italic }
							onChange={ set( 'italic' ) }
						/>
						<CheckboxControl
							__nextHasNoMarginBottom
							label={ __( 'Capitals', 'wpinterface-lms' ) }
							checked={ element.upper }
							onChange={ set( 'upper' ) }
						/>
					</div>
					<RangeControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Letter spacing', 'wpinterface-lms' ) }
						min={ 0 }
						max={ 1 }
						step={ 0.01 }
						value={ element.spacing }
						onChange={ set( 'spacing' ) }
					/>
				</>
			) }
			{ ( isText || element.type === 'line' ) && (
				<ColorField
					label={ __( 'Colour', 'wpinterface-lms' ) }
					value={ element.color }
					onChange={ set( 'color' ) }
				/>
			) }
			<div className="publms-designer__row">
				<Button variant="secondary" onClick={ onDuplicate }>
					{ __( 'Duplicate', 'wpinterface-lms' ) }
				</Button>
				<Button variant="secondary" isDestructive onClick={ onRemove }>
					{ __( 'Remove', 'wpinterface-lms' ) }
				</Button>
			</div>
		</div>
	);
}

function Designer( { design, meta, onBack, onSaved } ) {
	const [ name, setName ] = useState( design.name );
	const [ layout, setLayout ] = useState( design.layout );
	const [ selected, setSelected ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ dirty, setDirty ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const canvas = useRef();
	const drag = useRef( null );

	const element = layout.elements.find( ( el ) => el.id === selected );
	const update = ( next ) => {
		setLayout( next );
		setDirty( true );
	};
	const patch = ( id, changes ) =>
		update( {
			...layout,
			elements: layout.elements.map( ( el ) =>
				el.id === id ? { ...el, ...changes } : el
			),
		} );
	const page = ( changes ) =>
		update( {
			...layout,
			...changes,
			background: {
				...layout.background,
				...( changes.background || {} ),
			},
		} );

	const add = ( type ) => {
		const base = {
			id: newId(),
			type,
			x: 20,
			y: 45,
			w: 60,
			text: '',
			field: 'student',
			image: 0,
			size: 2.5,
			font: 'serif',
			weight: 400,
			italic: false,
			upper: false,
			spacing: 0,
			color: '#1e1e1e',
			align: 'center',
		};
		const extra = {
			text: {
				text: __( 'Your text', 'wpinterface-lms' ),
			},
			image: { w: 16, x: 42 },
			line: { w: 30, x: 35, color: layout.background.accent },
		};
		const el = { ...base, ...( extra[ type ] || {} ) };
		update( { ...layout, elements: [ ...layout.elements, el ] } );
		setSelected( el.id );
	};

	const onPick = useCallback(
		( id, event ) => {
			event.preventDefault();
			setSelected( id );
			const target = layout.elements.find( ( el ) => el.id === id );
			const rect = canvas.current.getBoundingClientRect();
			drag.current = {
				id,
				startX: event.clientX,
				startY: event.clientY,
				x: target.x,
				y: target.y,
				width: rect.width,
				height: rect.height,
			};
			canvas.current.setPointerCapture?.( event.pointerId );
		},
		[ layout ]
	);

	useEffect( () => {
		const node = canvas.current;
		if ( ! node ) {
			return;
		}
		const move = ( event ) => {
			const d = drag.current;
			if ( ! d ) {
				return;
			}
			const x = d.x + ( ( event.clientX - d.startX ) / d.width ) * 100;
			const y = d.y + ( ( event.clientY - d.startY ) / d.height ) * 100;
			setLayout( ( current ) => ( {
				...current,
				elements: current.elements.map( ( el ) =>
					el.id === d.id
						? {
								...el,
								x:
									Math.round(
										Math.max( 0, Math.min( 100, x ) ) * 10
									) / 10,
								y:
									Math.round(
										Math.max( 0, Math.min( 100, y ) ) * 10
									) / 10,
							}
						: el
				),
			} ) );
			setDirty( true );
		};
		const end = () => {
			drag.current = null;
		};
		node.addEventListener( 'pointermove', move );
		node.addEventListener( 'pointerup', end );
		node.addEventListener( 'pointercancel', end );
		return () => {
			node.removeEventListener( 'pointermove', move );
			node.removeEventListener( 'pointerup', end );
			node.removeEventListener( 'pointercancel', end );
		};
	}, [] );

	// Arrow keys move the selected element; Shift moves further.
	const keys = ( event ) => {
		if ( ! element ) {
			return;
		}
		const step = event.shiftKey ? 2 : 0.5;
		const moves = {
			ArrowLeft: { x: element.x - step },
			ArrowRight: { x: element.x + step },
			ArrowUp: { y: element.y - step },
			ArrowDown: { y: element.y + step },
		};
		if ( moves[ event.key ] ) {
			event.preventDefault();
			const change = moves[ event.key ];
			Object.keys( change ).forEach( ( k ) => {
				change[ k ] = Math.max( 0, Math.min( 100, change[ k ] ) );
			} );
			patch( element.id, change );
		} else if ( event.key === 'Delete' || event.key === 'Backspace' ) {
			event.preventDefault();
			update( {
				...layout,
				elements: layout.elements.filter(
					( el ) => el.id !== element.id
				),
			} );
			setSelected( null );
		}
	};

	const save = async () => {
		setBusy( true );
		const result = await act(
			{
				path: `${ NS }/certificate-designs/${ design.id }`,
				method: 'PUT',
				data: { name, layout },
			},
			setNotice,
			__( 'Design saved.', 'wpinterface-lms' )
		);
		setBusy( false );
		if ( result ) {
			setLayout( result.layout );
			setDirty( false );
			onSaved( result );
		}
	};

	return (
		<div className="publms-designer">
			<div className="publms-designer__bar">
				<Button
					variant="tertiary"
					onClick={ async () => {
						if (
							! dirty ||
							( await confirmAction(
								__(
									'Leave without saving your changes?',
									'wpinterface-lms'
								)
							) )
						) {
							onBack();
						}
					} }
				>
					{ __( '← All designs', 'wpinterface-lms' ) }
				</Button>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					hideLabelFromVision
					label={ __( 'Design name', 'wpinterface-lms' ) }
					value={ name }
					onChange={ ( v ) => {
						setName( v );
						setDirty( true );
					} }
				/>
				<div className="publms-designer__add">
					<Button variant="secondary" onClick={ () => add( 'text' ) }>
						{ __( 'Add text', 'wpinterface-lms' ) }
					</Button>
					<Button
						variant="secondary"
						onClick={ () => add( 'field' ) }
					>
						{ __( 'Add field', 'wpinterface-lms' ) }
					</Button>
					<Button
						variant="secondary"
						onClick={ () => add( 'image' ) }
					>
						{ __( 'Add image', 'wpinterface-lms' ) }
					</Button>
					<Button variant="secondary" onClick={ () => add( 'line' ) }>
						{ __( 'Add line', 'wpinterface-lms' ) }
					</Button>
				</div>
				<Button
					variant="primary"
					isBusy={ busy }
					disabled={ busy }
					onClick={ save }
				>
					{ __( 'Save design', 'wpinterface-lms' ) }
				</Button>
			</div>
			<NoticeBar notice={ notice } onRemove={ () => setNotice( null ) } />
			<div className="publms-designer__body">
				{ /* eslint-disable-next-line jsx-a11y/no-noninteractive-element-interactions -- A drawing surface driven by pointer and arrow keys. */ }
				<div
					className="publms-designer__stage"
					tabIndex={ 0 }
					role="application"
					aria-label={ __(
						'Certificate canvas. Select an element, then move it with the arrow keys; Shift moves further, Delete removes it.',
						'wpinterface-lms'
					) }
					onKeyDown={ keys }
					onPointerDown={ ( event ) => {
						if ( event.target === event.currentTarget ) {
							setSelected( null );
						}
					} }
				>
					<Certificate
						layout={ layout }
						values={ meta.sample }
						selected={ selected }
						onPick={ onPick }
						canvas={ canvas }
					/>
				</div>
				<aside className="publms-designer__panel">
					{ element ? (
						<>
							<h2>
								{ element.type === 'field'
									? meta.fields[ element.field ]
									: {
											text: __(
												'Text',
												'wpinterface-lms'
											),
											image: __(
												'Image',
												'wpinterface-lms'
											),
											line: __(
												'Line',
												'wpinterface-lms'
											),
										}[ element.type ] }
							</h2>
							<Inspector
								element={ element }
								fields={ meta.fields }
								onChange={ ( changes ) =>
									patch( element.id, changes )
								}
								onRemove={ () => {
									update( {
										...layout,
										elements: layout.elements.filter(
											( el ) => el.id !== element.id
										),
									} );
									setSelected( null );
								} }
								onDuplicate={ () => {
									const copy = {
										...element,
										id: newId(),
										y: Math.min( 95, element.y + 4 ),
									};
									update( {
										...layout,
										elements: [ ...layout.elements, copy ],
									} );
									setSelected( copy.id );
								} }
							/>
							<Button
								variant="link"
								onClick={ () => setSelected( null ) }
							>
								{ __( 'Page settings', 'wpinterface-lms' ) }
							</Button>
						</>
					) : (
						<>
							<h2>{ __( 'Page', 'wpinterface-lms' ) }</h2>
							<p className="publms-muted">
								{ __(
									'Select an element on the certificate to change it, or drag it into place.',
									'wpinterface-lms'
								) }
							</p>
							<div className="publms-designer__grid">
								<SelectControl
									__nextHasNoMarginBottom
									__next40pxDefaultSize
									label={ __( 'Paper', 'wpinterface-lms' ) }
									value={ layout.paper }
									options={ [
										{ value: 'a4', label: 'A4' },
										{
											value: 'letter',
											label: __(
												'US Letter',
												'wpinterface-lms'
											),
										},
									] }
									onChange={ ( paper ) => page( { paper } ) }
								/>
								<SelectControl
									__nextHasNoMarginBottom
									__next40pxDefaultSize
									label={ __(
										'Orientation',
										'wpinterface-lms'
									) }
									value={ layout.orientation }
									options={ [
										{
											value: 'landscape',
											label: __(
												'Landscape',
												'wpinterface-lms'
											),
										},
										{
											value: 'portrait',
											label: __(
												'Portrait',
												'wpinterface-lms'
											),
										},
									] }
									onChange={ ( orientation ) =>
										page( { orientation } )
									}
								/>
							</div>
							<SelectControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								label={ __( 'Border', 'wpinterface-lms' ) }
								value={ layout.background.border }
								options={ Object.entries( BORDERS ).map(
									( [ value, label ] ) => ( {
										value,
										label,
									} )
								) }
								onChange={ ( border ) =>
									page( { background: { border } } )
								}
							/>
							<div className="publms-designer__grid">
								<ColorField
									label={ __(
										'Background',
										'wpinterface-lms'
									) }
									value={ layout.background.color }
									onChange={ ( color ) =>
										page( { background: { color } } )
									}
								/>
								<ColorField
									label={ __( 'Accent', 'wpinterface-lms' ) }
									value={ layout.background.accent }
									onChange={ ( accent ) =>
										page( { background: { accent } } )
									}
								/>
							</div>
							<div className="publms-designer__row">
								<Button
									variant="secondary"
									onClick={ () =>
										pickImage( ( image ) =>
											page( { background: { image } } )
										)
									}
								>
									{ layout.background.image
										? __(
												'Replace background image',
												'wpinterface-lms'
											)
										: __(
												'Background image',
												'wpinterface-lms'
											) }
								</Button>
								{ !! layout.background.image && (
									<Button
										variant="link"
										isDestructive
										onClick={ () =>
											page( { background: { image: 0 } } )
										}
									>
										{ __( 'Remove', 'wpinterface-lms' ) }
									</Button>
								) }
							</div>
							<p className="publms-muted">
								{ __(
									'Students download the certificate as a PDF from their browser; it fills this paper size edge to edge.',
									'wpinterface-lms'
								) }
							</p>
						</>
					) }
				</aside>
			</div>
		</div>
	);
}

function NewDesign( { meta, onClose, onCreated } ) {
	const [ name, setName ] = useState( '' );
	const [ preset, setPreset ] = useState( 'classic' );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const submit = async ( event ) => {
		event.preventDefault();
		setBusy( true );
		const result = await act(
			{
				path: `${ NS }/certificate-designs`,
				method: 'POST',
				data: { name, preset },
			},
			setNotice
		);
		setBusy( false );
		if ( result ) {
			onCreated( result );
		}
	};
	return (
		<Modal
			title={ __( 'New certificate design', 'wpinterface-lms' ) }
			onRequestClose={ onClose }
			size="large"
		>
			<form onSubmit={ submit } className="publms-modal-form">
				<NoticeBar
					notice={ notice }
					onRemove={ () => setNotice( null ) }
				/>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Name', 'wpinterface-lms' ) }
					value={ name }
					onChange={ setName }
					required
				/>
				<fieldset className="publms-presets">
					<legend>{ __( 'Start from', 'wpinterface-lms' ) }</legend>
					{ Object.entries( meta.presets ).map( ( [ key, item ] ) => (
						<label
							key={ key }
							htmlFor={ `publms-preset-${ key }` }
							className={ `publms-presets__item${ preset === key ? ' is-selected' : '' }` }
						>
							<input
								id={ `publms-preset-${ key }` }
								type="radio"
								name="preset"
								value={ key }
								checked={ preset === key }
								onChange={ () => setPreset( key ) }
							/>
							<Certificate
								layout={ item.layout }
								values={ meta.sample }
							/>
							<span>{ item.name }</span>
						</label>
					) ) }
				</fieldset>
				<div className="publms-modal-form__actions">
					<Button
						variant="primary"
						type="submit"
						isBusy={ busy }
						disabled={ busy || ! name }
					>
						{ __( 'Create and edit', 'wpinterface-lms' ) }
					</Button>
				</div>
			</form>
		</Modal>
	);
}

export function Certificates() {
	const [ designs, setDesigns ] = useState( null );
	const [ meta, setMeta ] = useState( null );
	const [ editing, setEditing ] = useState( null );
	const [ creating, setCreating ] = useState( false );
	const [ notice, setNotice ] = useState( null );

	const load = () =>
		apiFetch( { path: `${ NS }/certificate-designs` } )
			.then( setDesigns )
			.catch( ( e ) =>
				setNotice( { status: 'error', text: e.message } )
			);
	useEffect( () => {
		load();
		apiFetch( { path: `${ NS }/certificate-designs/presets` } )
			.then( setMeta )
			.catch( ( e ) =>
				setNotice( { status: 'error', text: e.message } )
			);
	}, [] );

	if ( ! designs || ! meta ) {
		return notice ? (
			<NoticeBar notice={ notice } onRemove={ () => setNotice( null ) } />
		) : (
			<Spinner />
		);
	}
	if ( editing ) {
		return (
			<Designer
				design={ editing }
				meta={ meta }
				onBack={ () => {
					setEditing( null );
					load();
				} }
				onSaved={ ( saved ) => setEditing( saved ) }
			/>
		);
	}
	const duplicate = async ( design ) => {
		const copy = await act(
			{
				path: `${ NS }/certificate-designs`,
				method: 'POST',
				data: {
					name: sprintf(
						/* translators: %s: design name. */
						__( '%s (copy)', 'wpinterface-lms' ),
						design.name
					),
					layout: design.layout,
				},
			},
			setNotice,
			__( 'Design copied.', 'wpinterface-lms' )
		);
		if ( copy ) {
			load();
		}
	};
	const remove = async ( design ) => {
		if (
			! ( await confirmAction(
				__(
					'Delete this design? Courses that use it switch to the Classic design.',
					'wpinterface-lms'
				)
			) )
		) {
			return;
		}
		await act(
			{
				path: `${ NS }/certificate-designs/${ design.id }`,
				method: 'DELETE',
			},
			setNotice,
			__( 'Design deleted.', 'wpinterface-lms' )
		);
		load();
	};
	return (
		<div className="publms-designs">
			<div className="publms-designs__bar">
				<p className="publms-muted">
					{ __(
						'Choose a design for each course in the course builder (Settings → Certificate design). Courses without one use Classic.',
						'wpinterface-lms'
					) }
				</p>
				<Button variant="primary" onClick={ () => setCreating( true ) }>
					{ __( 'New design', 'wpinterface-lms' ) }
				</Button>
			</div>
			<NoticeBar notice={ notice } onRemove={ () => setNotice( null ) } />
			<div className="publms-designs__grid">
				<Card className="publms-designs__card">
					<CardBody>
						<Certificate
							layout={ meta.presets.classic.layout }
							values={ meta.sample }
						/>
					</CardBody>
					<CardFooter>
						<strong>
							{ __( 'Classic (built in)', 'wpinterface-lms' ) }
						</strong>
						<span className="publms-muted">
							{ __(
								'Used when a course has no design',
								'wpinterface-lms'
							) }
						</span>
					</CardFooter>
				</Card>
				{ designs.map( ( design ) => (
					<Card key={ design.id } className="publms-designs__card">
						<CardBody>
							<button
								type="button"
								className="publms-designs__open"
								onClick={ () => setEditing( design ) }
							>
								<Certificate
									layout={ design.layout }
									values={ meta.sample }
								/>
								<span className="screen-reader-text">
									{ sprintf(
										/* translators: %s: design name. */
										__( 'Edit %s', 'wpinterface-lms' ),
										design.name
									) }
								</span>
							</button>
						</CardBody>
						<CardFooter>
							<strong>{ design.name }</strong>
							<span className="publms-designs__actions">
								<Button
									variant="link"
									onClick={ () => setEditing( design ) }
								>
									{ __( 'Edit', 'wpinterface-lms' ) }
								</Button>
								<Button
									variant="link"
									onClick={ () => duplicate( design ) }
								>
									{ __( 'Duplicate', 'wpinterface-lms' ) }
								</Button>
								<Button
									variant="link"
									isDestructive
									onClick={ () => remove( design ) }
								>
									{ __( 'Delete', 'wpinterface-lms' ) }
								</Button>
							</span>
						</CardFooter>
					</Card>
				) ) }
			</div>
			{ creating && (
				<NewDesign
					meta={ meta }
					onClose={ () => setCreating( false ) }
					onCreated={ ( design ) => {
						setCreating( false );
						setEditing( design );
					} }
				/>
			) }
		</div>
	);
}
