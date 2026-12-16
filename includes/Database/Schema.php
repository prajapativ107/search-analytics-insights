<?php
/**
 * Database schema.
 *
 * @package VPLens
 */

namespace VPLens\Database;

use VPLens\Core\Constants;

defined( 'ABSPATH' ) || exit;

/**
 * Defines and creates the plugin's custom tables.
 */
final class Schema {
	/**
	 * Create or update the custom tables.
	 *
	 * Uses dbDelta, so it only adds missing columns and indexes. It never drops
	 * or rewrites existing data, and it is safe to run more than once. Index
	 * prefixes of 191 characters keep new installs within the 767-byte limit of
	 * older MySQL versions; dbDelta ignores prefix length when comparing indexes,
	 * so existing installs keep their current indexes.
	 *
	 * @return void
	 */
	public static function create_table(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = Constants::table_name();
		$table_clicks    = Constants::table_clicks_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			search_term varchar(255) NOT NULL,
			search_term_hash char(64) NOT NULL,
			source varchar(50) NOT NULL DEFAULT 'wordpress_search',
			matched_post_types varchar(255) NOT NULL DEFAULT '',
			searched_at datetime NOT NULL,
			result_count int(11) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NULL DEFAULT NULL,
			session_id char(64) NULL DEFAULT NULL,
			blog_id bigint(20) unsigned NOT NULL DEFAULT 1,
			page_title varchar(255) NULL DEFAULT NULL,
			page_url text NULL DEFAULT NULL,
			referrer text NULL DEFAULT NULL,
			page_type varchar(50) NULL DEFAULT NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			query_id char(32) NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY search_term (search_term(191)),
			KEY search_term_hash (search_term_hash),
			KEY source (source),
			KEY matched_post_types (matched_post_types(191)),
			KEY searched_at (searched_at),
			KEY user_id (user_id),
			KEY session_id (session_id),
			KEY blog_id (blog_id),
			KEY page_type (page_type),
			UNIQUE KEY query_id (query_id),
			KEY term_hash_date (search_term_hash,searched_at),
			KEY results_date (result_count,searched_at)
		) {$charset_collate};";

		$sql_clicks = "CREATE TABLE {$table_clicks} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			search_id bigint(20) unsigned NOT NULL,
			post_id bigint(20) unsigned NOT NULL,
			clicked_at datetime NOT NULL,
			user_id bigint(20) unsigned NULL DEFAULT NULL,
			session_id char(64) NULL DEFAULT NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			position smallint(5) unsigned NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY search_id (search_id),
			KEY post_id (post_id),
			KEY clicked_at (clicked_at),
			KEY user_id (user_id),
			KEY session_id (session_id)
		) {$charset_collate};";

		dbDelta( $sql );
		dbDelta( $sql_clicks );
	}

	/**
	 * Check that the current schema has the columns this version needs.
	 *
	 * @return bool
	 */
	public static function is_current(): bool {
		return self::column_exists( Constants::table_name(), 'query_id' )
			&& self::column_exists( Constants::table_clicks_name(), 'position' );
	}

	/**
	 * Check whether a table exists.
	 *
	 * @param string $table Table name.
	 *
	 * @return bool
	 */
	public static function table_exists( string $table ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );

		return $table === $found;
	}

	/**
	 * Check whether a column exists in a table.
	 *
	 * @param string $table  Table name.
	 * @param string $column Column name.
	 *
	 * @return bool
	 */
	public static function column_exists( string $table, string $column ): bool {
		global $wpdb;

		if ( ! self::table_exists( $table ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table, $wpdb->esc_like( $column ) ) );

		return $column === $found;
	}
}
