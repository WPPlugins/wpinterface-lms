<?php
/**
 * The plugin's comment types.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Learning\Community;

defined( 'ABSPATH' ) || exit;

/**
 * Reviews, questions and answers are WordPress comments of their own types (plan Section 5.3),
 * so moderation, Akismet and the comments screen keep working. They are kept out of every
 * comment query that does not ask for them by type: the theme's comment list, widgets, feeds and
 * comment counts never show them.
 */
final class CommentTypes {

	public const REVIEW   = 'publms_review';
	public const QUESTION = 'publms_question';
	public const ANSWER   = 'publms_answer';

	/**
	 * Every type.
	 *
	 * @return list<string>
	 */
	public static function all(): array {
		return array( self::REVIEW, self::QUESTION, self::ANSWER );
	}

	/**
	 * Attach hooks.
	 */
	public static function hooks(): void {
		add_action( 'pre_get_comments', array( self::class, 'hide' ) );
		add_filter( 'comments_open', array( self::class, 'close_on_content' ), 10, 2 );
		add_filter( 'admin_comment_types_dropdown', array( self::class, 'admin_types' ) );
	}

	/**
	 * Leave the plugin's types out of queries that do not name a type.
	 *
	 * @param \WP_Comment_Query $query Query.
	 */
	public static function hide( \WP_Comment_Query $query ): void {
		$vars = $query->query_vars;
		// A query for one person's comments (the privacy exporter and eraser ask by email) must
		// see all of them.
		if ( ! empty( $vars['type'] ) || ! empty( $vars['type__in'] ) || ! empty( $vars['author_email'] ) ) {
			return;
		}
		// The comments screen lists everything unless a type is picked, so moderators see
		// reviews and questions there too.
		if ( is_admin() && function_exists( 'get_current_screen' ) && null !== get_current_screen() && 'edit-comments' === get_current_screen()->id ) {
			return;
		}
		$not                               = (array) ( $vars['type__not_in'] ?? array() );
		$query->query_vars['type__not_in'] = array_values( array_unique( array_merge( $not, self::all() ) ) );
	}

	/**
	 * Courses and their content never take ordinary comments: reviews and questions have their
	 * own forms.
	 *
	 * @param bool $open    Whether comments are open.
	 * @param int  $post_id Post.
	 */
	public static function close_on_content( bool $open, $post_id ): bool {
		return in_array( get_post_type( (int) $post_id ), \PublicLMS\Content\PostTypes::all(), true ) ? false : $open;
	}

	/**
	 * Name the types in the comments screen's filter.
	 *
	 * @param array<string, string> $types Types.
	 * @return array<string, string>
	 */
	public static function admin_types( array $types ): array {
		$types[ self::REVIEW ]   = __( 'Course reviews', 'wpinterface-lms' );
		$types[ self::QUESTION ] = __( 'Course questions', 'wpinterface-lms' );
		$types[ self::ANSWER ]   = __( 'Course answers', 'wpinterface-lms' );
		return $types;
	}
}
