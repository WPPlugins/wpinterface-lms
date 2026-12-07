/**
 * Extends the @wordpress/scripts webpack config with the plugin's own entries.
 *
 * Blocks are described by block.json files under assets/src/blocks; one editor script
 * (blocks/editor) registers them all. The other entries are listed here. The build runs with
 * --experimental-modules, which adds a second configuration for script modules: the learning
 * area's Interactivity API store is added to that one. Entries whose source file is missing are skipped, so the free
 * edition's shipped sources (without assets/src/pro) rebuild build/ with the same command.
 */
const fs = require( 'fs' );
const path = require( 'path' );
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

const extraEntries = {
	// The settings app, mounted on LMS → Settings.
	'admin/app': path.resolve( __dirname, 'assets/src/admin/app/index.js' ),
	// The course builder (LMS → Course builder) and the courses list (LMS → Courses).
	'builder/app': path.resolve( __dirname, 'assets/src/builder/index.js' ),
	'admin/courses': path.resolve(
		__dirname,
		'assets/src/admin/courses/index.js'
	),
	// Students, enrollments, grading, Q&A, reviews, instructors, tools and the setup wizard.
	'admin/manage': path.resolve(
		__dirname,
		'assets/src/admin/manage/index.js'
	),
	// "Go to …" and "Open course: …" in WordPress's command palette (plan R14).
	'admin/commands': path.resolve(
		__dirname,
		'assets/src/admin/commands/index.js'
	),
	// The builder's library: editors for the matching, ordering, fill-in-the-blanks and image
	// question types, question banks, the content bank, and course export and import.
	'builder/library': path.resolve(
		__dirname,
		'assets/src/builder/library.js'
	),
	// The front-end script for course pages.
	'frontend/main': path.resolve( __dirname, 'assets/src/frontend/main.js' ),
	'frontend/events': path.resolve(
		__dirname,
		'assets/src/frontend/events.js'
	),
	// The editor side of every block.
	'blocks/editor': path.resolve( __dirname, 'assets/src/blocks/editor.js' ),
	// Pro, under pro/ so the free build leaves it out (bin/build-release.sh): Pro's part of the
	// admin app, which extends the free screens through the slot/fill API.
	'pro/admin/app': path.resolve(
		__dirname,
		'assets/src/pro/admin/app/index.js'
	),
	// Pro: the AI tutor in the learning area (plan G6).
	'pro/tutor': path.resolve( __dirname, 'assets/src/pro/tutor/index.js' ),
	// Pro: watch-time reporting on lessons (plan E9).
	'pro/watch': path.resolve( __dirname, 'assets/src/pro/watch/index.js' ),
	// Pro's builder panels (course instructors).
	'pro/builder': path.resolve( __dirname, 'assets/src/pro/builder/index.js' ),
	// Pro's LMS screens (Plans, Subscriptions, Bundles, Groups, Departments, Payouts, Gradebook).
	'pro/admin/manage': path.resolve(
		__dirname,
		'assets/src/pro/admin/manage/index.js'
	),
	// Pro: the printable invoice's style and print button.
	'pro/invoice': path.resolve( __dirname, 'assets/src/pro/invoice/index.js' ),
};

// Script modules (Interactivity API stores).
const moduleEntries = {
	'learning/view': path.resolve( __dirname, 'assets/src/learning/view.js' ),
};

const present = ( entries ) =>
	Object.fromEntries(
		Object.entries( entries ).filter( ( [ , file ] ) =>
			fs.existsSync( file )
		)
	);

const withEntries = ( config, entries ) => ( {
	...config,
	entry: async () => {
		const discovered =
			typeof config.entry === 'function'
				? await config.entry()
				: config.entry;
		return { ...( discovered || {} ), ...present( entries ) };
	},
} );

const configs = Array.isArray( defaultConfig )
	? defaultConfig
	: [ defaultConfig ];
const [ scriptConfig, ...otherConfigs ] = configs;

module.exports = [
	withEntries( scriptConfig, extraEntries ),
	...otherConfigs.map( ( config ) => withEntries( config, moduleEntries ) ),
];
