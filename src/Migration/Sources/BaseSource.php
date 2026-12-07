<?php
/**
 * Reading another plugin's data.
 *
 * @package PublicLMS
 */

declare( strict_types=1 );

namespace PublicLMS\Migration\Sources;

use PublicLMS\Migration\Source;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only helpers shared by the sources. Everything goes through direct, prepared SELECT
 * queries, because the other plugin may be deactivated (its post types and taxonomies are then
 * not registered) and must never be changed.
 */
abstract class BaseSource implements Source {

	/**
	 * Posts of a type, by id or by parent.
	 *
	 * @param string $post_type Post type.
	 * @param int    $parent_id Parent id (0 for any).
	 * @return list<\stdClass>
	 */
	protected function posts( string $post_type, int $parent_id = 0 ): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Reading another plugin's content.
		$rows = $parent_id > 0
			? $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_content, post_excerpt, post_status, post_author, post_date, post_type, post_parent, menu_order FROM {$wpdb->posts} WHERE post_type = %s AND post_parent = %d AND post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) ORDER BY menu_order, ID", $post_type, $parent_id ) )
			: $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_content, post_excerpt, post_status, post_author, post_date, post_type, post_parent, menu_order FROM {$wpdb->posts} WHERE post_type = %s AND post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) ORDER BY ID", $post_type ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * One post, or null.
	 *
	 * @param int $id Id.
	 */
	protected function post( int $id ): ?\stdClass {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT ID, post_title, post_content, post_excerpt, post_status, post_author, post_date, post_type, post_parent, menu_order FROM {$wpdb->posts} WHERE ID = %d", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reading another plugin's content.
		return $row instanceof \stdClass ? $row : null;
	}

	/**
	 * Ids of courses of a post type, oldest first.
	 *
	 * @param string $post_type Post type.
	 * @param int    $offset    Offset.
	 * @param int    $limit     Limit.
	 * @return list<int>
	 */
	protected function ids_of( string $post_type, int $offset, int $limit ): array {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ( 'publish', 'draft', 'pending', 'private', 'future' ) ORDER BY ID LIMIT %d OFFSET %d", $post_type, $limit, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reading another plugin's content.
		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * How many courses of a post type.
	 *
	 * @param string $post_type Post type.
	 */
	protected function count_of( string $post_type ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ( 'publish', 'draft', 'pending', 'private', 'future' )", $post_type ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reading another plugin's content.
	}

	/**
	 * A post's meta value (unserialised).
	 *
	 * @param int    $id  Post.
	 * @param string $key Key.
	 * @return mixed
	 */
	protected function meta( int $id, string $key ) {
		return get_post_meta( $id, $key, true );
	}

	/**
	 * Names of a post's terms in a taxonomy, read directly (the taxonomy may be unregistered).
	 *
	 * @param int    $id       Post.
	 * @param string $taxonomy Taxonomy.
	 * @return list<string>
	 */
	protected function terms( int $id, string $taxonomy ): array {
		global $wpdb;
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT t.name FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id INNER JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id WHERE tt.taxonomy = %s AND tr.object_id = %d ORDER BY t.name", $taxonomy, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reading another plugin's terms.
		return array_map( 'strval', is_array( $names ) ? $names : array() );
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $name Table name without the site prefix.
	 */
	protected function has_table( string $name ): bool {
		global $wpdb;
		$errors = $wpdb->suppress_errors( true );
		$ok     = false !== $wpdb->query( $wpdb->prepare( 'SELECT 1 FROM %i LIMIT 0', $wpdb->prefix . $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema check.
		$wpdb->suppress_errors( $errors );
		return $ok;
	}

	/**
	 * Lines of text from a string or a list.
	 *
	 * @param mixed $value Value.
	 */
	protected static function lines( $value ): string {
		if ( is_array( $value ) ) {
			$value = implode( "\n", array_map( 'strval', array_filter( $value, 'is_scalar' ) ) );
		}
		return trim( wp_strip_all_tags( (string) $value ) );
	}

	/**
	 * Choices a, b, c… with their text, and the ids of the correct ones.
	 *
	 * @param list<array{text: string, correct: bool}> $rows Answers in order.
	 * @return array{0: list<array{id: string, text: string}>, 1: list<string>}
	 */
	protected static function choices( array $rows ): array {
		$choices = array();
		$correct = array();
		foreach ( array_values( $rows ) as $i => $row ) {
			$id        = self::letter( $i );
			$choices[] = array(
				'id'   => $id,
				'text' => (string) $row['text'],
			);
			if ( $row['correct'] ) {
				$correct[] = $id;
			}
		}
		return array( $choices, $correct );
	}

	/**
	 * A choice id from a position: a…z, then aa, ab…
	 *
	 * @param int $i Position.
	 */
	protected static function letter( int $i ): string {
		return $i < 26 ? chr( 97 + $i ) : chr( 97 + intdiv( $i, 26 ) - 1 ) . chr( 97 + $i % 26 );
	}

	/**
	 * A GMT datetime from a site-time one, or null.
	 *
	 * @param mixed $local Site-time "Y-m-d H:i:s".
	 */
	protected static function gmt( $local ): ?string {
		$local = (string) $local;
		return '' === $local || str_starts_with( $local, '0000' ) ? null : get_gmt_from_date( $local );
	}
}
