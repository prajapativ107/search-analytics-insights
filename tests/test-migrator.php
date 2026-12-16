<?php
/**
 * Tests for the 1.2.0 data migration steps.
 *
 * Table changes run once when the suite boots; these tests cover the data
 * steps, which must keep every search row.
 *
 * @package VPLens
 */

use VPLens\Admin\Settings;
use VPLens\Core\Constants;
use VPLens\Database\Migrator;

/**
 * Migrator tests.
 */
class Test_Migrator extends VPLens_Test_Case {
	/**
	 * The suite's own install is current.
	 *
	 * @return void
	 */
	public function test_install_is_current() {
		$this->assertSame( Constants::DB_VERSION, get_option( Constants::OPTION_DB_VERSION ) );
		$this->assertTrue( Migrator::maybe_migrate() );
	}

	/**
	 * Orphan clicks and clicks dated before their search are removed; searches stay.
	 *
	 * @return void
	 */
	public function test_remove_invalid_clicks() {
		global $wpdb;

		$search = $this->add_search( array( 'searched_at' => '2026-01-10 12:00:00' ) );
		$table  = Constants::table_clicks_name();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			$table,
			array(
				'search_id'  => $search,
				'post_id'    => 1,
				'clicked_at' => '2026-01-10 12:01:00',
			)
		);
		$wpdb->insert(
			$table,
			array(
				'search_id'  => $search,
				'post_id'    => 2,
				'clicked_at' => '2026-01-09 08:00:00',
			)
		);
		$wpdb->insert(
			$table,
			array(
				'search_id'  => 987654,
				'post_id'    => 3,
				'clicked_at' => '2026-01-10 12:01:00',
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery

		$this->assertTrue( Migrator::step_remove_invalid_clicks( '1.1.0' ) );

		$this->assertSame( 1, $this->count_rows( $table ) );
		$this->assertSame( 1, $this->count_rows( $table, 'post_id = 1' ) );
		$this->assertSame( 1, $this->count_rows( Constants::table_name() ) );
	}

	/**
	 * Upgraded sites keep the session cookie and get the explanatory notice.
	 *
	 * @return void
	 */
	public function test_upgrade_keeps_standard_mode() {
		update_option( Constants::OPTION_SETTINGS, array( 'analytics' => array( 'track_guests' => true ) ) );
		Settings::flush_cache();

		$this->assertTrue( Migrator::step_keep_existing_behaviour( '1.1.0' ) );
		Settings::flush_cache();

		$this->assertSame( Constants::TRACKING_MODE_STANDARD, ( new Settings() )->get_tracking_mode() );
		$this->assertSame( array( 'tracking_settings_applied' ), get_option( Constants::OPTION_NOTICES ) );
	}

	/**
	 * A mode the owner already chose is not changed.
	 *
	 * @return void
	 */
	public function test_upgrade_keeps_a_chosen_mode() {
		update_option( Constants::OPTION_SETTINGS, array( 'analytics' => array( 'tracking_mode' => 'off' ) ) );
		Settings::flush_cache();

		Migrator::step_keep_existing_behaviour( '1.1.0' );
		Settings::flush_cache();

		$this->assertSame( Constants::TRACKING_MODE_OFF, ( new Settings() )->get_tracking_mode() );
	}

	/**
	 * New installs keep the cookie-free default and get no notice.
	 *
	 * @return void
	 */
	public function test_new_install_is_cookie_free() {
		delete_option( Constants::OPTION_NOTICES );

		$this->assertTrue( Migrator::step_keep_existing_behaviour( '0' ) );

		$this->assertSame( Constants::TRACKING_MODE_COOKIE_FREE, ( new Settings() )->get_tracking_mode() );
		$this->assertFalse( get_option( Constants::OPTION_NOTICES ) );
	}
}
