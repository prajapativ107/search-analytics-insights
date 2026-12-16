<?php
/**
 * Shared helpers for the plugin tests.
 *
 * @package VPLens
 */

use VPLens\Admin\Settings;
use VPLens\Core\Constants;
use VPLens\Database\Repository\SearchRepository;

/**
 * Base test case: clean tables, fresh settings and quick row builders.
 */
abstract class VPLens_Test_Case extends WP_UnitTestCase {
	/**
	 * Repository under test.
	 *
	 * @var SearchRepository
	 */
	protected $repository;

	/**
	 * Start each test with empty tables and default settings.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', Constants::table_clicks_name() ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', Constants::table_name() ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery

		delete_option( Constants::OPTION_SETTINGS );
		Settings::flush_cache();

		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

		$this->repository = new SearchRepository();
	}

	/**
	 * Reset globals changed by a test.
	 *
	 * @return void
	 */
	public function tear_down() {
		unset( $_SERVER['HTTP_USER_AGENT'] );
		Settings::flush_cache();
		parent::tear_down();
	}

	/**
	 * Save settings through the plugin's sanitizer, as WordPress does on save.
	 *
	 * Pass `_sections` to act like a settings screen; leave it out to act
	 * like a call from code.
	 *
	 * @param array<string, mixed> $input Raw option value.
	 *
	 * @return array<string, mixed> Stored value.
	 */
	protected function save_settings( array $input ): array {
		$clean = ( new Settings() )->sanitize_settings( $input );
		update_option( Constants::OPTION_SETTINGS, $clean );
		Settings::flush_cache();

		return $clean;
	}

	/**
	 * Change analytics settings, keeping the others.
	 *
	 * @param array<string, mixed> $changes Changed keys.
	 *
	 * @return void
	 */
	protected function set_analytics( array $changes ): void {
		$this->save_settings( array( 'analytics' => $changes ) );
	}

	/**
	 * Insert a search row.
	 *
	 * @param array<string, mixed> $overrides Column values.
	 *
	 * @return int Row ID.
	 */
	protected function add_search( array $overrides = array() ): int {
		$id = $this->repository->insert(
			array_merge(
				array(
					'search_term'        => 'shoes',
					'source'             => 'wordpress_search',
					'matched_post_types' => 'post',
					'searched_at'        => gmdate( 'Y-m-d H:i:s' ),
					'result_count'       => 3,
					'user_id'            => null,
					'session_id'         => null,
					'page_title'         => 'Home',
					'page_url'           => home_url( '/' ),
					'referrer'           => '',
					'page_type'          => 'Home',
				),
				$overrides
			)
		);

		$this->assertIsInt( $id, 'search row inserted' );

		return (int) $id;
	}

	/**
	 * Count rows in a plugin table.
	 *
	 * @param string $table Table name.
	 * @param string $where Optional trusted WHERE clause.
	 *
	 * @return int
	 */
	protected function count_rows( string $table, string $where = '1=1' ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", $table ) );
	}
}
