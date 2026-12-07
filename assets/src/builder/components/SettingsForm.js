/**
 * A form from the content settings schema (Meta::schema()): one control per field.
 */
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { decodeEntities } from '@wordpress/html-entities';
import {
	Button,
	FormTokenField,
	Notice,
	SelectControl,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';

const LABELS = {
	enrollment_mode: __( 'Enrollment', 'wpinterface-lms' ),
	price: __( 'Price', 'wpinterface-lms' ),
	sale_price: __( 'Sale price (optional)', 'wpinterface-lms' ),
	product_id: __(
		'WooCommerce product or Easy Digital Downloads download ID',
		'wpinterface-lms'
	),
	drip: __( 'Release content', 'wpinterface-lms' ),
	prerequisites: __( 'Courses to complete first', 'wpinterface-lms' ),
	access_days: __( 'Days of access (0 for lifetime)', 'wpinterface-lms' ),
	enroll_until: __( 'Last day to enroll (optional)', 'wpinterface-lms' ),
	unlock_date: __( 'Opens on', 'wpinterface-lms' ),
	faq: __( 'Frequently asked questions', 'wpinterface-lms' ),
	coming_soon: __(
		'Coming soon (enrollment waits for the launch)',
		'wpinterface-lms'
	),
	launch_date: __( 'Launch date', 'wpinterface-lms' ),
	attachments: __( 'Downloads', 'wpinterface-lms' ),
	download_access: __( 'Who can open the downloads', 'wpinterface-lms' ),
	live_url: __( 'Live session link (Zoom, Meet, Teams…)', 'wpinterface-lms' ),
	live_start: __( 'Live session starts', 'wpinterface-lms' ),
	live_minutes: __( 'Live session length (minutes)', 'wpinterface-lms' ),
	unlock_days: __(
		'Opens this many days after enrolling',
		'wpinterface-lms'
	),
	duration_minutes: __( 'Duration (minutes)', 'wpinterface-lms' ),
	max_students: __( 'Maximum students (0 for no limit)', 'wpinterface-lms' ),
	certificate: __( 'Issue a certificate on completion', 'wpinterface-lms' ),
	certificate_template: __( 'Certificate design', 'wpinterface-lms' ),
	certificate_valid_days: __(
		'Certificate valid for (days, 0 for always)',
		'wpinterface-lms'
	),
	live_provider: __( 'Meeting', 'wpinterface-lms' ),
	ai_tutor: __( 'Let enrolled students ask the AI tutor', 'wpinterface-lms' ),
	watch_percent: __(
		'Share of the video to watch before completing (%, 0 for none)',
		'wpinterface-lms'
	),
	zone_prices: __( 'Prices in other currencies', 'wpinterface-lms' ),
	grade_weight: __(
		'Weight in the gradebook (0 leaves it out)',
		'wpinterface-lms'
	),
	intro_video: __( 'Intro video URL', 'wpinterface-lms' ),
	requirements: __( 'Requirements', 'wpinterface-lms' ),
	outcomes: __( 'What students will learn', 'wpinterface-lms' ),
	audience: __( 'Who this course is for', 'wpinterface-lms' ),
	video_source: __( 'Video source', 'wpinterface-lms' ),
	video_url: __( 'Video URL', 'wpinterface-lms' ),
	video_id: __( 'Video file', 'wpinterface-lms' ),
	media_type: __( 'The lesson shows', 'wpinterface-lms' ),
	audio_id: __( 'Audio file', 'wpinterface-lms' ),
	audio_url: __( 'Or the audio’s address', 'wpinterface-lms' ),
	document_id: __( 'PDF document', 'wpinterface-lms' ),
	transcript: __( 'Transcript', 'wpinterface-lms' ),
	transcript_id: __( 'Transcript file (optional)', 'wpinterface-lms' ),
	attachment_id: __( 'Download (older lessons)', 'wpinterface-lms' ),
	attempts_allowed: __(
		'Attempts allowed (0 for unlimited)',
		'wpinterface-lms'
	),
	time_limit: __( 'Time limit (minutes, 0 for none)', 'wpinterface-lms' ),
	passing_grade: __( 'Passing grade (%)', 'wpinterface-lms' ),
	randomize: __( 'Shuffle questions', 'wpinterface-lms' ),
	questions_shown: __(
		'Questions shown per attempt (0 for all)',
		'wpinterface-lms'
	),
	feedback: __( 'Show feedback', 'wpinterface-lms' ),
	show_answers: __(
		'Show correct answers after submitting',
		'wpinterface-lms'
	),
	due_days: __( 'Due days after enrollment (0 for none)', 'wpinterface-lms' ),
	max_points: __( 'Maximum points', 'wpinterface-lms' ),
	passing_points: __( 'Passing points', 'wpinterface-lms' ),
	allow_text: __( 'Allow a text answer', 'wpinterface-lms' ),
	allow_files: __( 'Allow file uploads', 'wpinterface-lms' ),
	max_files: __( 'Maximum files', 'wpinterface-lms' ),
	max_file_mb: __( 'Maximum file size (MB)', 'wpinterface-lms' ),
	file_types: __( 'Allowed file types', 'wpinterface-lms' ),
	allow_resubmit: __( 'Allow resubmission', 'wpinterface-lms' ),
};

const CHOICE_LABELS = {
	video: __( 'A video', 'wpinterface-lms' ),
	audio: __( 'Audio', 'wpinterface-lms' ),
	document: __( 'A PDF document', 'wpinterface-lms' ),
	link: __( 'A link I paste', 'wpinterface-lms' ),
	zoom: __( 'Zoom (created for me)', 'wpinterface-lms' ),
	meet: __( 'Google Meet (created for me)', 'wpinterface-lms' ),
	free: __( 'Free', 'wpinterface-lms' ),
	paid: __( 'Paid (checkout)', 'wpinterface-lms' ),
	sequential: __(
		'In order: each item after the one before is complete',
		'wpinterface-lms'
	),
	schedule: __(
		'On a schedule: set dates or days on each item',
		'wpinterface-lms'
	),
	manual: __( 'Manual (by an instructor)', 'wpinterface-lms' ),
	closed: __( 'Closed', 'wpinterface-lms' ),
	store: __(
		'Sold in WooCommerce or Easy Digital Downloads',
		'wpinterface-lms'
	),
	none: __( 'None', 'wpinterface-lms' ),
	embed: __( 'Embed URL', 'wpinterface-lms' ),
	youtube: 'YouTube',
	vimeo: 'Vimeo',
	self: __( 'Media library', 'wpinterface-lms' ),
	after_submit: __( 'After submitting', 'wpinterface-lms' ),
	never: __( 'Never', 'wpinterface-lms' ),
	course: __(
		'Students of this course when it is not free (default)',
		'wpinterface-lms'
	),
	signed: __( 'Only students who can open this lesson', 'wpinterface-lms' ),
	open: __( 'Anyone with the file’s address', 'wpinterface-lms' ),
};

// Fields that only matter for some enrollment modes.
// Lessons without a type (made before 1.0.0) show a video, as they always did.
const isVideo = ( values ) => ( values?.media_type || 'video' ) === 'video';

const SHOWN_WHEN = {
	launch_date: ( values ) => !! values?.coming_soon,
	live_minutes: ( values ) => !! values?.live_start,
	price: ( values ) => values?.enrollment_mode === 'paid',
	sale_price: ( values ) => values?.enrollment_mode === 'paid',
	product_id: ( values ) => values?.enrollment_mode === 'store',
	certificate_valid_days: ( values ) => !! values?.certificate,
	live_provider: ( values ) => !! values?.live_start,
	zone_prices: ( values ) => values?.enrollment_mode === 'paid',
	video_source: ( values ) => isVideo( values ),
	video_id: ( values ) =>
		isVideo( values ) && values?.video_source === 'self',
	video_url: ( values ) =>
		isVideo( values ) &&
		!! values?.video_source &&
		! [ 'none', 'self' ].includes( values.video_source ),
	audio_id: ( values ) => values?.media_type === 'audio',
	audio_url: ( values ) =>
		values?.media_type === 'audio' && ! values?.audio_id,
	document_id: ( values ) => values?.media_type === 'document',
	// The single download of lessons made before 0.6.0; new lessons use Downloads.
	attachment_id: ( values ) => !! values?.attachment_id,
	watch_percent: ( values ) =>
		isVideo( values ) &&
		!! values?.video_source &&
		values.video_source !== 'none',
};

const HELP = {
	ai_tutor: __(
		'The tutor answers from this course’s lessons only, with a daily limit per student. Set up AI on LMS → Settings → AI.',
		'wpinterface-lms'
	),
	zone_prices: __(
		'Optional, e.g. EUR:45, GBP:39. Currencies left out are converted at the rate set on LMS → Settings → Currencies.',
		'wpinterface-lms'
	),
	live_provider: __(
		'Zoom and Google Meet create the meeting and fill in the link when you save the start time. Connect them on LMS → Settings → Meetings.',
		'wpinterface-lms'
	),
	certificate_valid_days: __(
		'Students are reminded before it expires and renew it by taking the course again.',
		'wpinterface-lms'
	),
	price: __(
		'In the store currency, e.g. 49 or 49.90. Set the currency and tax on LMS → Payments.',
		'wpinterface-lms'
	),
	sale_price: __(
		'Leave empty for no sale. Must be lower than the price.',
		'wpinterface-lms'
	),
	product_id: __(
		'Buying this product enrolls the buyer; a full refund ends the enrollment.',
		'wpinterface-lms'
	),
	drip: __(
		'Preview items and staff are never held back.',
		'wpinterface-lms'
	),
	prerequisites: __(
		'Students must finish these before they can enroll or open lessons.',
		'wpinterface-lms'
	),
	unlock_date: __(
		'Used when the course releases content on a schedule. Site time.',
		'wpinterface-lms'
	),
	unlock_days: __(
		'Used when the course releases content on a schedule. With a date too, the later one wins.',
		'wpinterface-lms'
	),
	launch_date: __(
		'Enrollment opens on this day by itself. Leave empty to open it by turning off “Coming soon”.',
		'wpinterface-lms'
	),
	live_start: __(
		'Site time. Students see a join button from 15 minutes before.',
		'wpinterface-lms'
	),
	attachments: __(
		'Listed only for students who can open this lesson. Who can download them is set below.',
		'wpinterface-lms'
	),
	download_access: __(
		'Protected downloads use links made for each student, which expire after six hours and stop working when the student loses access. Free courses and preview lessons keep plain addresses unless you choose “Only students who can open this lesson”. Files picked from the Media Library keep their Media Library address too; to keep a file fully private, upload it under “Protected files” instead.',
		'wpinterface-lms'
	),
};

/**
 * Pick courses by title; the setting stores their ids.
 *
 * @param {Object}   props          Props.
 * @param {string}   props.label    Label.
 * @param {string}   props.help     Help.
 * @param {number[]} props.value    Course ids.
 * @param {Function} props.onChange Called with ids.
 * @return {Element} Control.
 */
function CourseTokens( { label, help, value, onChange } ) {
	const [ courses, setCourses ] = useState( [] );
	useEffect( () => {
		apiFetch( {
			path: '/wpinterface-lms/v1/courses?per_page=100&orderby=title&order=asc',
		} )
			.then( ( list ) =>
				setCourses(
					list.map( ( c ) => ( {
						id: c.id,
						title: c.title || __( '(no title)', 'wpinterface-lms' ),
					} ) )
				)
			)
			.catch( () => setCourses( [] ) );
	}, [] );
	const byId = Object.fromEntries(
		courses.map( ( c ) => [ c.id, c.title ] )
	);
	const byTitle = Object.fromEntries(
		courses.map( ( c ) => [ c.title, c.id ] )
	);
	return (
		<div className="publms-course-tokens">
			<FormTokenField
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				label={ label }
				value={ value.map( ( id ) => byId[ id ] || `#${ id }` ) }
				suggestions={ courses.map( ( c ) => c.title ) }
				onChange={ ( titles ) =>
					onChange(
						titles
							.map(
								( t ) =>
									byTitle[ t ] ||
									Number( `${ t }`.replace( '#', '' ) )
							)
							.filter( Boolean )
					)
				}
				__experimentalExpandOnFocus
				__experimentalShowHowTo={ false }
			/>
			{ help && (
				<p className="components-base-control__help">{ help }</p>
			) }
		</div>
	);
}

/**
 * Choose a certificate design (LMS → Certificates).
 *
 * @param {Object}   props          Props.
 * @param {string}   props.label    Label.
 * @param {number}   props.value    Design id (0: Classic).
 * @param {Function} props.onChange Called with an id.
 * @return {Element} Control.
 */
function DesignSelect( { label, value, onChange } ) {
	const [ designs, setDesigns ] = useState( [] );
	useEffect( () => {
		apiFetch( {
			path: '/wpinterface-lms/v1/certificate-designs',
		} )
			.then( setDesigns )
			.catch( () => setDesigns( [] ) );
	}, [] );
	return (
		<SelectControl
			__nextHasNoMarginBottom
			label={ label }
			help={ __(
				'Design certificates under LMS → Certificates.',
				'wpinterface-lms'
			) }
			value={ String( value ) }
			options={ [
				{
					value: '0',
					label: __( 'Classic (built in)', 'wpinterface-lms' ),
				},
				...designs.map( ( d ) => ( {
					value: String( d.id ),
					label: d.name,
				} ) ),
			] }
			onChange={ ( v ) => onChange( Number( v ) ) }
		/>
	);
}

/**
 * Files from the media library, in order.
 *
 * @param {Object}   props          Props.
 * @param {string}   props.label    Label.
 * @param {string}   props.help     Help.
 * @param {number[]} props.value    Attachment ids.
 * @param {Function} props.onChange Called with ids.
 * @return {Element} Control.
 */
/**
 * Titles (and thumbnails) of Media Library files. The edit context gives the raw title, but only
 * to people who may edit the file; a course's instructor often may not (an administrator
 * uploaded it), so the view context is asked next, and the id is the last resort.
 *
 * @param {number[]} ids Attachment ids.
 * @return {Promise<Object>} Map of id to { title, thumb }.
 */
async function mediaDetails( ids ) {
	const fields = '_fields=id,title,media_type,media_details,source_url';
	const base = `/wp/v2/media?include=${ ids.join(
		','
	) }&per_page=100&${ fields }`;
	let items = [];
	try {
		items = await apiFetch( { path: `${ base }&context=edit` } );
	} catch {
		items = await apiFetch( { path: base } ).catch( () => [] );
	}
	return Object.fromEntries(
		items.map( ( m ) => [
			m.id,
			{
				title:
					m.title?.raw || decodeEntities( m.title?.rendered || '' ),
				thumb:
					m.media_type === 'image'
						? m.media_details?.sizes?.thumbnail?.source_url ||
							m.source_url
						: '',
			},
		] )
	);
}

/**
 * One file from the Media Library, by id: its title, and buttons to choose or clear it.
 *
 * @param {Object}   props          Props.
 * @param {string}   props.label    Label.
 * @param {string}   props.help     Help.
 * @param {number}   props.value    Attachment id (0 for none).
 * @param {string}   props.library  Media type to offer: "image", "video" or "" for any.
 * @param {Function} props.onChange Receives the new id.
 * @param {Function} props.onPick   Optional: receives the chosen file's details.
 * @return {Element} Field.
 */
export function MediaPicker( {
	label,
	help,
	value,
	library = '',
	onChange,
	onPick,
} ) {
	const [ file, setFile ] = useState( null );
	useEffect( () => {
		if ( ! value ) {
			setFile( null );
			return;
		}
		let live = true;
		mediaDetails( [ value ] ).then(
			( found ) => live && setFile( found[ value ] || null )
		);
		return () => {
			live = false;
		};
	}, [ value ] );
	const title = file?.title;
	const pick = () => {
		if ( ! window.wp?.media ) {
			return;
		}
		const frame = window.wp.media( {
			title: label,
			multiple: false,
			library: library ? { type: library } : {},
			button: {
				text: __( 'Use this file', 'wpinterface-lms' ),
			},
		} );
		frame.on( 'select', () => {
			const picked = frame.state().get( 'selection' ).first();
			if ( picked ) {
				onChange( picked.id );
				// Lets a caller reuse what the library knows, such as the alt text.
				if ( onPick ) {
					onPick( picked.toJSON() );
				}
			}
		} );
		frame.open();
	};
	return (
		<fieldset className="publms-media-list">
			<legend className="components-base-control__label">
				{ label }
			</legend>
			{ value > 0 && (
				<p className="publms-media-list__chosen">
					{ file?.thumb && (
						<img src={ file.thumb } alt="" width="48" height="48" />
					) }
					<span>{ title || `#${ value }` }</span>
				</p>
			) }
			<Button variant="secondary" onClick={ pick }>
				{ value > 0
					? __( 'Replace', 'wpinterface-lms' )
					: __( 'Choose a file', 'wpinterface-lms' ) }
			</Button>{ ' ' }
			{ value > 0 && (
				<Button
					variant="link"
					isDestructive
					onClick={ () => onChange( 0 ) }
				>
					{ __( 'Remove', 'wpinterface-lms' ) }
				</Button>
			) }
			{ help && (
				<p className="components-base-control__help">{ help }</p>
			) }
		</fieldset>
	);
}

/**
 * Settings that hold one Media Library file's id, and the kind of file they take.
 */
const MEDIA_IDS = {
	video_id: 'video',
	attachment_id: '',
	audio_id: 'audio',
	document_id: 'application/pdf',
	transcript_id: '',
};

function MediaList( { label, help, value, onChange } ) {
	const [ titles, setTitles ] = useState( {} );
	const key = value.join( ',' );
	useEffect( () => {
		if ( ! key ) {
			return;
		}
		let live = true;
		mediaDetails( key.split( ',' ).map( Number ) ).then(
			( found ) =>
				live &&
				setTitles(
					Object.fromEntries(
						Object.entries( found ).map( ( [ id, m ] ) => [
							id,
							m.title,
						] )
					)
				)
		);
		return () => {
			live = false;
		};
	}, [ key ] );
	const pick = () => {
		if ( ! window.wp?.media ) {
			return;
		}
		const frame = window.wp.media( {
			title: label,
			multiple: true,
			button: {
				text: __( 'Add to the lesson', 'wpinterface-lms' ),
			},
		} );
		frame.on( 'select', () => {
			const picked = frame
				.state()
				.get( 'selection' )
				.map( ( a ) => a.id );
			onChange( [ ...new Set( [ ...value, ...picked ] ) ] );
		} );
		frame.open();
	};
	return (
		<fieldset className="publms-media-list">
			<legend className="components-base-control__label">
				{ label }
			</legend>
			{ value.length > 0 && (
				<ul>
					{ value.map( ( id ) => (
						<li key={ id }>
							<span>{ titles[ id ] || `#${ id }` }</span>
							<Button
								variant="link"
								isDestructive
								onClick={ () =>
									onChange(
										value.filter( ( v ) => v !== id )
									)
								}
							>
								{ __( 'Remove', 'wpinterface-lms' ) }
							</Button>
						</li>
					) ) }
				</ul>
			) }
			<Button variant="secondary" onClick={ pick }>
				{ __( 'Add files', 'wpinterface-lms' ) }
			</Button>
			{ help && (
				<p className="components-base-control__help">{ help }</p>
			) }
		</fieldset>
	);
}

/**
 * Question and answer pairs.
 *
 * @param {Object}   props          Props.
 * @param {string}   props.label    Label.
 * @param {Object[]} props.value    Pairs.
 * @param {Function} props.onChange Called with pairs.
 * @return {Element} Control.
 */
function FaqList( { label, value, onChange } ) {
	const set = ( index, field, text ) =>
		onChange(
			value.map( ( pair, i ) =>
				i === index ? { ...pair, [ field ]: text } : pair
			)
		);
	return (
		<fieldset className="publms-faq-list">
			<legend className="components-base-control__label">
				{ label }
			</legend>
			{ value.map( ( pair, index ) => (
				<div className="publms-faq-list__pair" key={ index }>
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Question', 'wpinterface-lms' ) }
						value={ pair.question || '' }
						onChange={ ( v ) => set( index, 'question', v ) }
					/>
					<TextareaControl
						__nextHasNoMarginBottom
						label={ __( 'Answer', 'wpinterface-lms' ) }
						rows={ 3 }
						value={ pair.answer || '' }
						onChange={ ( v ) => set( index, 'answer', v ) }
					/>
					<Button
						variant="link"
						isDestructive
						onClick={ () =>
							onChange( value.filter( ( p, i ) => i !== index ) )
						}
					>
						{ __( 'Remove question', 'wpinterface-lms' ) }
					</Button>
				</div>
			) ) }
			<Button
				variant="secondary"
				onClick={ () =>
					onChange( [ ...value, { question: '', answer: '' } ] )
				}
			>
				{ __( 'Add a question', 'wpinterface-lms' ) }
			</Button>
		</fieldset>
	);
}

export function labelFor( key ) {
	return (
		LABELS[ key ] ||
		key
			.split( '_' )
			.map( ( w ) => w.charAt( 0 ).toUpperCase() + w.slice( 1 ) )
			.join( ' ' )
	);
}

/**
 * Settings whose Media Library files stay public at their own address.
 */
const PUBLIC_FILES = [
	'audio_id',
	'document_id',
	'transcript_id',
	'attachments',
];

/**
 * Said under a Media Library file in a lesson students pay for (demo QA S1).
 *
 * @return {Element} Notice.
 */
function PublicFileWarning() {
	return (
		<Notice status="warning" isDismissible={ false }>
			{ __(
				'This course is not free, but a Media Library file can be downloaded by anyone who finds its address. To keep it for enrolled students only, upload it under “Protected files” below and choose how the lesson shows it.',
				'wpinterface-lms'
			) }
		</Notice>
	);
}

export function SettingsForm( { schema, values, onChange, paid = false } ) {
	if ( ! schema ) {
		return null;
	}
	return (
		<div className="publms-settings-form">
			{ Object.entries( schema ).map( ( [ key, rule ] ) => {
				if ( SHOWN_WHEN[ key ] && ! SHOWN_WHEN[ key ]( values ) ) {
					return null;
				}
				const value = values?.[ key ] ?? rule.default;
				const props = {
					label: labelFor( key ),
					help: HELP[ key ],
					__nextHasNoMarginBottom: true,
				};
				switch ( rule.type ) {
					case 'bool':
						return (
							<ToggleControl
								key={ key }
								{ ...props }
								checked={ !! value }
								onChange={ ( v ) => onChange( key, v ) }
							/>
						);
					case 'choice':
						return (
							<SelectControl
								key={ key }
								{ ...props }
								value={ value }
								options={ ( rule.choices || [] ).map(
									( c ) => ( {
										value: c,
										label: CHOICE_LABELS[ c ] || c,
									} )
								) }
								onChange={ ( v ) => onChange( key, v ) }
							/>
						);
					case 'int':
						if ( key in MEDIA_IDS ) {
							return (
								<div key={ key }>
									<MediaPicker
										label={ props.label }
										help={ props.help }
										value={ value || 0 }
										library={ MEDIA_IDS[ key ] }
										onChange={ ( v ) => onChange( key, v ) }
									/>
									{ paid &&
										value > 0 &&
										PUBLIC_FILES.includes( key ) && (
											<PublicFileWarning />
										) }
								</div>
							);
						}
						return (
							<TextControl
								key={ key }
								{ ...props }
								type="number"
								min={ rule.min }
								max={ rule.max }
								value={ value ?? 0 }
								onChange={ ( v ) =>
									onChange( key, v === '' ? 0 : Number( v ) )
								}
							/>
						);
					case 'text':
						return (
							<TextareaControl
								key={ key }
								{ ...props }
								rows={ 3 }
								value={ value ?? '' }
								onChange={ ( v ) => onChange( key, v ) }
							/>
						);
					case 'date':
						return (
							<TextControl
								key={ key }
								{ ...props }
								type="date"
								value={ value ?? '' }
								onChange={ ( v ) => onChange( key, v ) }
							/>
						);
					case 'datetime':
						return (
							<TextControl
								key={ key }
								{ ...props }
								type="datetime-local"
								value={ ( value ?? '' ).replace( ' ', 'T' ) }
								onChange={ ( v ) =>
									onChange(
										key,
										( v || '' ).replace( 'T', ' ' )
									)
								}
							/>
						);
					case 'certificate':
						return (
							<DesignSelect
								key={ key }
								label={ props.label }
								value={ value || 0 }
								onChange={ ( v ) => onChange( key, v ) }
							/>
						);
					case 'media':
						return (
							<div key={ key }>
								<MediaList
									label={ props.label }
									help={ props.help }
									value={ value || [] }
									onChange={ ( v ) => onChange( key, v ) }
								/>
								{ paid &&
									( value || [] ).length > 0 &&
									PUBLIC_FILES.includes( key ) && (
										<PublicFileWarning />
									) }
							</div>
						);
					case 'faq':
						return (
							<FaqList
								key={ key }
								label={ props.label }
								value={ value || [] }
								onChange={ ( v ) => onChange( key, v ) }
							/>
						);
					case 'ids':
						return (
							<CourseTokens
								key={ key }
								label={ props.label }
								help={ props.help }
								value={ value || [] }
								onChange={ ( v ) => onChange( key, v ) }
							/>
						);
					case 'decimal':
						return (
							<TextControl
								key={ key }
								{ ...props }
								type="text"
								inputMode="decimal"
								placeholder="0.00"
								value={ value ?? '' }
								onChange={ ( v ) => onChange( key, v ) }
							/>
						);
					default:
						return (
							<TextControl
								key={ key }
								{ ...props }
								type={ rule.type === 'url' ? 'url' : 'text' }
								value={ value ?? '' }
								onChange={ ( v ) => onChange( key, v ) }
							/>
						);
				}
			} ) }
		</div>
	);
}
