<?php
/**
 * Plugin constants.
 *
 * @package VPLens
 */

namespace VPLens\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Central plugin constants and shared keys.
 */
final class Constants {
	public const VERSION                      = '1.3.0';
	public const DB_VERSION                   = '1.2.0';
	public const TEXT_DOMAIN                  = 'search-analytics-insights';
	public const OPTION_SCHEMA_VERSION        = 'vplens_schema_version';
	public const OPTION_PLUGIN_VERSION        = 'vplens_plugin_version';
	public const OPTION_DB_VERSION            = 'vplens_db_version';
	public const OPTION_DATA_VERSION          = 'vplens_data_version';
	public const OPTION_MIGRATION_LOCK        = 'vplens_migration_lock';
	public const OPTION_NOTICES               = 'vplens_admin_notices';
	public const OPTION_SETTINGS              = 'vplens_settings';
	public const OPTION_SEARCHABLE_POST_TYPES = 'vplens_post_types';
	public const OPTION_AJAX_SEARCH_SETTINGS  = 'vplens_ajax_search_settings';
	public const OPTION_FIXES                 = 'vplens_search_fixes';
	public const TRANSIENT_MIGRATION_FAILED   = 'vplens_migration_failed';
	public const NONCE_ACTION                 = 'vplens_action';
	public const NONCE_NAME                   = 'vplens_nonce';
	public const AJAX_ACTION_SEARCH           = 'vplens_search';
	public const AJAX_ACTION_CLICK            = 'vplens_click';
	public const AJAX_ACTION_NONCE            = 'vplens_refresh_nonce';
	public const SOURCE_AJAX_SEARCH           = 'ajax_search';
	public const SOURCE_WORDPRESS_SEARCH      = 'wordpress_search';
	public const SOURCE_POPULAR_LIST          = 'popular_list';
	public const SOURCE_TRENDING_LIST         = 'trending_list';
	public const LIST_PARAM                   = 'vplens_list';
	public const WIDGET_ID_BASE               = 'vplens_search_widget';
	public const CAPABILITY                   = 'manage_options';
	public const TABLE_SUFFIX                 = 'vplens_searches';
	public const TABLE_CLICKS_SUFFIX          = 'vplens_search_clicks';
	public const COOKIE_NAME                  = 'vplens_session';
	public const LEGACY_COOKIE_NAME           = 'search_analytics_insights_session';
	public const QUERY_ID_PARAM               = 'vplens_qid';
	public const FIXED_FROM_PARAM             = 'vplens_fixed_from';
	public const TRACKING_MODE_OFF            = 'off';
	public const TRACKING_MODE_COOKIE_FREE    = 'cookie_free';
	public const TRACKING_MODE_STANDARD       = 'standard';
	public const MAX_LIVE_RESULTS             = 20;

	/**
	 * Sources for searches started from a Popular or Trending list link.
	 *
	 * These are real searches and appear in the reports, but they are not
	 * counted toward the public lists, so a listed term cannot keep itself
	 * listed just by being clicked.
	 *
	 * @return array<string, string> List name in the link => stored source.
	 */
	public static function list_sources(): array {
		return array(
			'popular'  => self::SOURCE_POPULAR_LIST,
			'trending' => self::SOURCE_TRENDING_LIST,
		);
	}

	/**
	 * Check whether a value is a valid search intent (query) ID.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return bool
	 */
	public static function is_valid_query_id( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{32}$/', $value );
	}

	/**
	 * Get the full database table name.
	 *
	 * @global \wpdb $wpdb WordPress database abstraction object.
	 *
	 * @return string
	 */
	public static function table_name(): string {
		global $wpdb;

		return $wpdb->prefix . self::TABLE_SUFFIX;
	}

	/**
	 * Get the full database clicks table name.
	 *
	 * @global \wpdb $wpdb WordPress database abstraction object.
	 *
	 * @return string
	 */
	public static function table_clicks_name(): string {
		global $wpdb;

		return $wpdb->prefix . self::TABLE_CLICKS_SUFFIX;
	}

	/**
	 * Get the plugin basename.
	 *
	 * @return string
	 */
	public static function plugin_basename(): string {
		return plugin_basename( VPLENS_FILE );
	}
}
