<?php
/**
 * Versioned database migrations.
 *
 * @package VPLens
 */

namespace VPLens\Database;

use VPLens\Core\Constants;

defined( 'ABSPATH' ) || exit;

/**
 * Runs versioned, idempotent upgrade steps.
 *
 * Progress is stored in the `vplens_db_version` option. Each version's steps
 * can run more than once without harm, so an interrupted upgrade resumes on the
 * next request. A short-lived lock stops two requests from migrating at once,
 * and a failed step is retried after a back-off instead of on every request.
 */
final class Migrator {
	private const LOCK_TIMEOUT    = 600;
	private const FAILURE_BACKOFF = HOUR_IN_SECONDS;

	/**
	 * Run any pending migrations.
	 *
	 * @return bool True when the database is current after the call.
	 */
	public static function maybe_migrate(): bool {
		$current = (string) get_option( Constants::OPTION_DB_VERSION, '' );

		if ( '' !== $current && version_compare( $current, Constants::DB_VERSION, '>=' ) ) {
			return true;
		}

		if ( false !== get_transient( Constants::TRANSIENT_MIGRATION_FAILED ) ) {
			return false;
		}

		if ( ! self::acquire_lock() ) {
			return false;
		}

		try {
			$from    = '' === $current ? self::detect_installed_version() : $current;
			$applied = $from;

			foreach ( self::steps() as $version => $steps ) {
				if ( '0' !== $applied && version_compare( $applied, $version, '>=' ) ) {
					continue;
				}

				foreach ( $steps as $step ) {
					if ( false === call_user_func( $step, $from ) ) {
						set_transient( Constants::TRANSIENT_MIGRATION_FAILED, $version, self::FAILURE_BACKOFF );
						return false;
					}
				}

				update_option( Constants::OPTION_DB_VERSION, $version, true );
				$applied = $version;
			}

			update_option( Constants::OPTION_SCHEMA_VERSION, Constants::DB_VERSION, true );
			update_option( Constants::OPTION_PLUGIN_VERSION, Constants::VERSION, true );
			delete_transient( Constants::TRANSIENT_MIGRATION_FAILED );

			return true;
		} finally {
			self::release_lock();
		}
	}

	/**
	 * The ordered list of migration steps, keyed by the version they bring the database to.
	 *
	 * Each step receives the version the site upgraded from ('0' for a new install)
	 * and returns false only when it failed and should be retried later.
	 *
	 * @return array<string, array<int, callable>>
	 */
	private static function steps(): array {
		return array(
			'1.2.0' => array(
				array( self::class, 'step_create_or_update_tables' ),
				array( self::class, 'step_remove_invalid_clicks' ),
				array( self::class, 'step_keep_existing_behaviour' ),
			),
		);
	}

	/**
	 * Work out which version is installed when no database version was recorded.
	 *
	 * Sites that ran 1.0.0 or 1.1.0 have `vplens_plugin_version` but no
	 * `vplens_db_version`. A site with neither is a new install ('0').
	 *
	 * @return string
	 */
	private static function detect_installed_version(): string {
		$plugin_version = (string) get_option( Constants::OPTION_PLUGIN_VERSION, '' );

		if ( '' !== $plugin_version ) {
			return $plugin_version;
		}

		if ( Schema::table_exists( Constants::table_name() ) ) {
			return '1.0.0';
		}

		return '0';
	}

	/**
	 * Step: create the tables or add the columns and indexes this version needs.
	 *
	 * @return bool
	 */
	public static function step_create_or_update_tables(): bool {
		Schema::create_table();

		return Schema::is_current();
	}

	/**
	 * Step: remove click rows that cannot belong to their search.
	 *
	 * Before 1.2.0, "Clear logs" and the retention cleanup removed searches but
	 * left their clicks. After the IDs were reused, those clicks attached to
	 * unrelated searches. This removes clicks whose search no longer exists and
	 * legacy clicks recorded before the search they point to. Search rows are
	 * never changed.
	 *
	 * @param string $from Version upgraded from.
	 *
	 * @return bool
	 */
	public static function step_remove_invalid_clicks( string $from ): bool {
		if ( '0' === $from ) {
			return true;
		}

		global $wpdb;

		$searches = Constants::table_name();
		$clicks   = Constants::table_clicks_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$orphans = $wpdb->query( $wpdb->prepare( 'DELETE c FROM %i AS c LEFT JOIN %i AS v ON v.id = c.search_id WHERE v.id IS NULL', $clicks, $searches ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$misattributed = $wpdb->query( $wpdb->prepare( 'DELETE c FROM %i AS c INNER JOIN %i AS v ON v.id = c.search_id WHERE v.query_id IS NULL AND c.clicked_at < v.searched_at', $clicks, $searches ) );

		return false !== $orphans && false !== $misattributed;
	}

	/**
	 * Step: keep the current behaviour on sites that upgrade.
	 *
	 * New installs default to cookie-free tracking. Sites upgrading from an
	 * earlier version keep the session cookie they had, until the owner changes
	 * the setting. Only missing keys are added; nothing the owner set is changed.
	 *
	 * @param string $from Version upgraded from.
	 *
	 * @return bool
	 */
	public static function step_keep_existing_behaviour( string $from ): bool {
		if ( '0' === $from ) {
			return true;
		}

		$settings = get_option( Constants::OPTION_SETTINGS, array() );
		$settings = is_array( $settings ) ? $settings : array();

		if ( ! isset( $settings['analytics'] ) || ! is_array( $settings['analytics'] ) ) {
			$settings['analytics'] = array();
		}

		// Before 1.2.0 the "Track guests" and "Track logged-in users" switches were
		// stored but never read. From 1.2.0 they apply. The stored values are kept
		// as the owner left them; an admin notice explains the change once.
		update_option( Constants::OPTION_NOTICES, array( 'tracking_settings_applied' ), false );

		if ( isset( $settings['analytics']['tracking_mode'] ) ) {
			return true;
		}

		$settings['analytics']['tracking_mode'] = Constants::TRACKING_MODE_STANDARD;

		update_option( Constants::OPTION_SETTINGS, $settings );

		$saved = get_option( Constants::OPTION_SETTINGS, array() );

		return is_array( $saved ) && isset( $saved['analytics']['tracking_mode'] );
	}

	/**
	 * Try to take the migration lock.
	 *
	 * @return bool
	 */
	private static function acquire_lock(): bool {
		if ( add_option( Constants::OPTION_MIGRATION_LOCK, time(), '', false ) ) {
			return true;
		}

		$locked_at = (int) get_option( Constants::OPTION_MIGRATION_LOCK, 0 );

		if ( $locked_at > 0 && ( time() - $locked_at ) < self::LOCK_TIMEOUT ) {
			return false;
		}

		delete_option( Constants::OPTION_MIGRATION_LOCK );

		return add_option( Constants::OPTION_MIGRATION_LOCK, time(), '', false );
	}

	/**
	 * Release the migration lock.
	 *
	 * @return void
	 */
	private static function release_lock(): void {
		delete_option( Constants::OPTION_MIGRATION_LOCK );
	}
}
