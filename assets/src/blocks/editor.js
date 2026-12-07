/**
 * Registers every WPInterface LMS block in the editor. The blocks are dynamic: the editor shows the
 * server's rendering (the same PHP as the front end) and a few settings in the sidebar.
 */
import { registerBlockType } from '@wordpress/blocks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	Disabled,
	PanelBody,
	RangeControl,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';

import certificateVerify from './certificate-verify/block.json';
import checkout from './checkout/block.json';
import courseCurriculum from './course-curriculum/block.json';
import courseGrid from './course-grid/block.json';
import courseInstructors from './course-instructors/block.json';
import courseMeta from './course-meta/block.json';
import courseProgress from './course-progress/block.json';
import courseReviews from './course-reviews/block.json';
import courseFilters from './course-filters/block.json';
import courseHero from './course-hero/block.json';
import courseOutcomes from './course-outcomes/block.json';
import courseFaq from './course-faq/block.json';
import enrollButton from './enroll-button/block.json';
import instructorDashboard from './instructor-dashboard/block.json';
import login from './login/block.json';
import profile from './profile/block.json';
import studentDashboard from './student-dashboard/block.json';

/**
 * Sidebar settings for the blocks that have any.
 *
 * @param {Object}   props               Props.
 * @param {string}   props.name          Block name.
 * @param {Object}   props.attributes    Attributes.
 * @param {Function} props.setAttributes Setter.
 * @return {Element|null} Controls.
 */
export function Settings( { name, attributes, setAttributes } ) {
	if ( name === courseGrid.name ) {
		return (
			<PanelBody title={ __( 'Courses', 'wpinterface-lms' ) }>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __(
						'Show the result count, sorting and view switch',
						'wpinterface-lms'
					) }
					checked={ attributes.toolbar }
					onChange={ ( toolbar ) => setAttributes( { toolbar } ) }
				/>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __(
						'Use the archive’s search and filters',
						'wpinterface-lms'
					) }
					help={ __(
						'On the course archive, show the courses the visitor searched for.',
						'wpinterface-lms'
					) }
					checked={ attributes.inheritQuery }
					onChange={ ( inheritQuery ) =>
						setAttributes( { inheritQuery } )
					}
				/>
				<RangeControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Courses per page', 'wpinterface-lms' ) }
					help={ __(
						'0 uses the number set in the LMS settings.',
						'wpinterface-lms'
					) }
					min={ 0 }
					max={ 100 }
					value={ attributes.perPage }
					onChange={ ( perPage ) => setAttributes( { perPage } ) }
				/>
				{ ! attributes.inheritQuery && (
					<>
						<SelectControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __( 'Order', 'wpinterface-lms' ) }
							value={ attributes.orderby }
							options={ [
								{
									value: 'date',
									label: __( 'Newest', 'wpinterface-lms' ),
								},
								{
									value: 'popular',
									label: __(
										'Most students',
										'wpinterface-lms'
									),
								},
								{
									value: 'rating',
									label: __(
										'Highest rated',
										'wpinterface-lms'
									),
								},
								{
									value: 'title',
									label: __( 'Title', 'wpinterface-lms' ),
								},
							] }
							onChange={ ( orderby ) =>
								setAttributes( { orderby } )
							}
						/>
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __( 'Category slugs', 'wpinterface-lms' ) }
							help={ __(
								'Separate several with commas. Leave empty for all.',
								'wpinterface-lms'
							) }
							value={ attributes.category }
							onChange={ ( category ) =>
								setAttributes( { category } )
							}
						/>
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __( 'Level slugs', 'wpinterface-lms' ) }
							value={ attributes.level }
							onChange={ ( level ) => setAttributes( { level } ) }
						/>
					</>
				) }
			</PanelBody>
		);
	}
	if ( name === courseReviews.name ) {
		return (
			<PanelBody title={ __( 'Reviews', 'wpinterface-lms' ) }>
				<RangeControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Reviews per page', 'wpinterface-lms' ) }
					min={ 1 }
					max={ 50 }
					value={ attributes.perPage }
					onChange={ ( perPage ) => setAttributes( { perPage } ) }
				/>
			</PanelBody>
		);
	}
	return null;
}

/**
 * What the editor shows when the server renders nothing (e.g. a course block in a template).
 *
 * @param {Object} metadata Block metadata.
 * @return {Function} Placeholder component.
 */
function emptyPlaceholder( metadata ) {
	return function Empty() {
		return (
			<div className="publms-editor-placeholder">
				<strong>{ metadata.title }</strong>
				<p>{ metadata.description }</p>
			</div>
		);
	};
}

/**
 * The editor component of a dynamic block.
 *
 * @param {Object} metadata Block metadata.
 * @return {Function} Edit component.
 */
export function makeEdit( metadata ) {
	const Empty = emptyPlaceholder( metadata );
	return function Edit( { attributes, setAttributes, context } ) {
		const blockProps = useBlockProps();
		const postId = context?.postId;
		return (
			<div { ...blockProps }>
				<InspectorControls>
					<Settings
						name={ metadata.name }
						attributes={ attributes }
						setAttributes={ setAttributes }
					/>
				</InspectorControls>
				<Disabled>
					<ServerSideRender
						block={ metadata.name }
						attributes={ attributes }
						urlQueryArgs={ postId ? { post_id: postId } : {} }
						EmptyResponsePlaceholder={ Empty }
					/>
				</Disabled>
			</div>
		);
	};
}

export const BLOCKS = [
	courseGrid,
	courseFilters,
	courseHero,
	courseOutcomes,
	courseFaq,
	enrollButton,
	courseCurriculum,
	courseProgress,
	courseMeta,
	courseInstructors,
	courseReviews,
	studentDashboard,
	instructorDashboard,
	certificateVerify,
	login,
	profile,
	checkout,
];

BLOCKS.forEach( ( metadata ) => {
	registerBlockType( metadata.name, {
		...metadata,
		edit: makeEdit( metadata ),
		save: () => null,
	} );
} );
