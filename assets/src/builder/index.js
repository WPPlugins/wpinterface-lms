/**
 * The course builder, mounted on LMS → Course builder (plan Section 5.4).
 *
 * The tree on the left is the curriculum; the inspector on the right edits the selected
 * course, section or item. Every change goes to the REST API at once with the curriculum
 * version the builder holds, and the server's tree replaces the local one. Pro extends the
 * builder through window.publms.builder (assets/src/builder/extend.js).
 */
import { createRoot } from '@wordpress/element';

import { Builder } from './components/Builder';
import { MediaPicker } from './components/SettingsForm';
import {
	registerPanel,
	registerQuestionEditor,
	registerToolbarAction,
} from './extend';
import './builder.scss';

window.publms = window.publms || {};
window.publms.builder = {
	registerPanel,
	registerQuestionEditor,
	registerToolbarAction,
	// Shared fields for editors that extensions register.
	components: { MediaPicker },
};

const node = document.getElementById( 'publms-builder' );
const boot = window.publmsBuilder || {};
if ( node && boot.courseId ) {
	createRoot( node ).render( <Builder boot={ boot } /> );
}
