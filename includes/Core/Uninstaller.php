<?php
/**
 * Plugin uninstall handler.
 *
 * @package VPLens
 */

namespace VPLens\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Handles full plugin data cleanup on uninstall.
 */
final class Uninstaller {
	/**
	 * Remove plugin data.
	 *
	 * @return void
	 */
	public static function uninstall(): void {
		self::delete_options();
		self::delete_transients();
		self::delete_tables();

		wp_clear_scheduled_hook( 'vplens_cleanup' );
		wp_clear_scheduled_hook( 'search_analytics_insights_cleanup' );
	}

	/**
	 * Delete plugin options.
	 *
	 * @return void
	 */
	private static function delete_options(): void {
		$options = array(
			Constants::OPTION_SCHEMA_VERSION,
			Constants::OPTION_PLUGIN_VERSION,
			Constants::OPTION_DB_VERSION,
			Constants::OPTION_DATA_VERSION,
			Constants::OPTION_MIGRATION_LOCK,
			Constants::OPTION_NOTICES,
			Constants::OPTION_SETTINGS,
			Constants::OPTION_SEARCHABLE_POST_TYPES,
			Constants::OPTION_AJAX_SEARCH_SETTINGS,
			Constants::OPTION_FIXES,
			// Settings of the classic widget's instances, saved by WordPress.
			'widget_' . Constants::WIDGET_ID_BASE,
		);

		foreach ( $options as $option ) {
			delete_option( $option );
		}
	}

	/**
	 * Delete the plugin's transients, including cached public search lists.
	 *
	 * @return void
	 */
	private static function delete_transients(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_vplens_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_vplens_' ) . '%'
			)
		);
	}

	/**
	 * Drop plugin tables.
	 *
	 * @return void
	 */
	private static function delete_tables(): void {
		global $wpdb;

		foreach ( array( Constants::table_clicks_name(), Constants::table_name() ) as $table ) {
			if ( ! preg_match( '/^[a-zA-Z0-9_]+$/', $table ) ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
		}
	}
}
