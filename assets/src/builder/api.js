/**
 * The builder's REST client. Every write sends the curriculum version the client holds; a
 * 409 from the server becomes a ConflictError the UI turns into a "reload" notice.
 */
import apiFetch from '@wordpress/api-fetch';

const NS = '/wpinterface-lms/v1';

export class ConflictError extends Error {
	constructor( message, version ) {
		super( message );
		this.name = 'ConflictError';
		this.conflict = true;
		this.version = version;
	}
}

async function request( options ) {
	try {
		return await apiFetch( options );
	} catch ( error ) {
		if ( error && error.code === 'publms_conflict' ) {
			throw new ConflictError( error.message, error.data?.version );
		}
		throw error;
	}
}

export const api = {
	boot: ( courseId ) =>
		request( {
			path: `${ NS }/courses/${ courseId }/curriculum?context=builder`,
		} ),
	tree: ( courseId ) =>
		request( { path: `${ NS }/courses/${ courseId }/curriculum` } ),
	reorder: ( courseId, version, sections ) =>
		request( {
			path: `${ NS }/courses/${ courseId }/curriculum`,
			method: 'PUT',
			data: { version, sections },
		} ),
	addSection: ( courseId, version, title, position ) =>
		request( {
			path: `${ NS }/courses/${ courseId }/curriculum/sections`,
			method: 'POST',
			data: { version, title, position },
		} ),
	addItem: ( courseId, version, section, type, title, position ) =>
		request( {
			path: `${ NS }/courses/${ courseId }/curriculum/items`,
			method: 'POST',
			data: { version, section, type, title, position },
		} ),
	getPost: ( courseId, postId ) =>
		request( {
			path: `${ NS }/courses/${ courseId }/curriculum/posts/${ postId }`,
		} ),
	updatePost: ( courseId, version, postId, data ) =>
		request( {
			path: `${ NS }/courses/${ courseId }/curriculum/posts/${ postId }`,
			method: 'PATCH',
			data: { version, ...data },
		} ),
	removePost: ( courseId, version, postId, withItems = false ) =>
		request( {
			path: `${ NS }/courses/${ courseId }/curriculum/posts/${ postId }?version=${ version }&with_items=${
				withItems ? 1 : 0
			}`,
			method: 'DELETE',
		} ),
	updateCourse: ( courseId, data ) =>
		request( {
			path: `${ NS }/courses/${ courseId }`,
			method: 'PATCH',
			data,
		} ),
	questions: ( quizId ) =>
		request( { path: `${ NS }/quizzes/${ quizId }/questions` } ),
	addQuestion: ( quizId, data ) =>
		request( {
			path: `${ NS }/quizzes/${ quizId }/questions`,
			method: 'POST',
			data,
		} ),
	updateQuestion: ( quizId, questionId, data ) =>
		request( {
			path: `${ NS }/quizzes/${ quizId }/questions/${ questionId }`,
			method: 'PATCH',
			data,
		} ),
	deleteQuestion: ( quizId, questionId ) =>
		request( {
			path: `${ NS }/quizzes/${ quizId }/questions/${ questionId }`,
			method: 'DELETE',
		} ),
	reorderQuestions: ( quizId, order ) =>
		request( {
			path: `${ NS }/quizzes/${ quizId }/questions`,
			method: 'PUT',
			data: { order },
		} ),
};
