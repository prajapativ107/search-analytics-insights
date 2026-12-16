<?php
/**
 * Tests for privacy tools, signed clicks, report ranges and chart buckets.
 *
 * @package VPLens
 */

use VPLens\Admin\DateRange;
use VPLens\Admin\SearchChart;
use VPLens\Admin\Settings;
use VPLens\Ajax\SearchTracker;
use VPLens\Core\Constants;
use VPLens\Helpers\Privacy;

/**
 * Privacy, click signature, DateRange and SearchChart tests.
 */
class Test_Privacy_And_Reports extends VPLens_Test_Case {
	/**
	 * The exporter returns the user's searches and nobody else's.
	 *
	 * @return void
	 */
	public function test_exporter() {
		$user = self::factory()->user->create( array( 'user_email' => 'reader@example.org' ) );
		$this->add_search(
			array(
				'search_term' => 'my search',
				'user_id'     => $user,
			)
		);
		$this->add_search( array( 'search_term' => 'guest search' ) );

		$privacy = new Privacy( $this->repository, new Settings() );
		$export  = $privacy->export_searches( 'reader@example.org', 1 );

		$this->assertTrue( $export['done'] );
		$this->assertCount( 1, $export['data'] );
		$this->assertSame( 'my search', $export['data'][0]['data'][0]['value'] );

		$this->assertSame( array(), $privacy->export_searches( 'nobody@example.org', 1 )['data'] );
	}

	/**
	 * The eraser deletes the user's data and reports it.
	 *
	 * @return void
	 */
	public function test_eraser() {
		$user = self::factory()->user->create( array( 'user_email' => 'leaver@example.org' ) );
		$this->add_search( array( 'user_id' => $user ) );
		$this->add_search();

		$result = ( new Privacy( $this->repository, new Settings() ) )->erase( 'leaver@example.org', 1 );

		$this->assertTrue( $result['items_removed'] );
		$this->assertTrue( $result['done'] );
		$this->assertSame( 1, $this->count_rows( Constants::table_name() ) );
	}

	/**
	 * Deleting a user account deletes the searches and clicks linked to it.
	 *
	 * @return void
	 */
	public function test_deleting_a_user_deletes_their_records() {
		require_once ABSPATH . 'wp-admin/includes/user.php';

		$user  = self::factory()->user->create();
		$other = self::factory()->user->create();
		$mine  = $this->add_search( array( 'user_id' => $user ) );
		$guest = $this->add_search();
		$this->add_search( array( 'user_id' => $other ) );

		$this->repository->insert_click( $mine, 1 );
		$this->repository->insert_click( $guest, 1, $user );
		$this->repository->insert_click( $guest, 2 );

		$this->assertTrue( wp_delete_user( $user ) );

		$this->assertSame( 0, $this->count_rows( Constants::table_name(), 'user_id = ' . (int) $user ) );
		$this->assertSame( 2, $this->count_rows( Constants::table_name() ), 'other searches are kept' );
		$this->assertSame( 1, $this->count_rows( Constants::table_clicks_name() ), 'only the anonymous click on the guest search is kept' );
	}

	/**
	 * The exporter and eraser are registered with WordPress.
	 *
	 * @return void
	 */
	public function test_privacy_tools_registered() {
		$this->assertArrayHasKey( 'search-analytics-insights-searches', apply_filters( 'wp_privacy_personal_data_exporters', array() ) );
		$this->assertArrayHasKey( 'search-analytics-insights', apply_filters( 'wp_privacy_personal_data_erasers', array() ) );
	}

	/**
	 * A click must carry the signature issued with its result.
	 *
	 * @return void
	 */
	public function test_click_signature() {
		$sig = SearchTracker::sign_click( 12, 34 );

		$this->assertTrue( SearchTracker::verify_click( 12, 34, $sig ) );
		$this->assertFalse( SearchTracker::verify_click( 12, 35, $sig ) );
		$this->assertFalse( SearchTracker::verify_click( 13, 34, $sig ) );
		$this->assertFalse( SearchTracker::verify_click( 12, 34, '' ) );
	}

	/**
	 * Presets, custom ranges and old links resolve as expected.
	 *
	 * @return void
	 */
	public function test_date_range_resolution() {
		$default = DateRange::resolve( '', '', '' );
		$this->assertSame( '30d', $default->key() );
		$this->assertSame( wp_date( 'Y-m-d' ), $default->date_to() );

		$preset = DateRange::preset( '7d' );
		$kept   = DateRange::resolve( '7d', $preset->date_from(), $preset->date_to() );
		$this->assertSame( '7d', $kept->key(), 'unchanged form dates keep the preset' );

		$edited = DateRange::resolve( '7d', '2026-01-01', $preset->date_to() );
		$this->assertSame( 'custom', $edited->key() );

		$swapped = DateRange::resolve( 'custom', '2026-02-10', '2026-02-01' );
		$this->assertSame( array( '2026-02-01', '2026-02-10' ), array( $swapped->date_from(), $swapped->date_to() ) );

		$old_link = DateRange::resolve( '', '2026-02-01', '' );
		$this->assertSame( 'custom', $old_link->key() );

		$all = DateRange::resolve( 'all', '', '' );
		$this->assertSame( array( '', '' ), array( $all->date_from(), $all->date_to() ) );

		$this->assertSame( '', DateRange::sanitize_date( '2026-02-30' ) );
		$this->assertSame( '', DateRange::sanitize_date( "2026-02-01' OR 1=1" ) );
	}

	/**
	 * Days without searches are filled; long ranges group by month.
	 *
	 * @return void
	 */
	public function test_chart_buckets() {
		$daily = array(
			array(
				'search_date'     => '2026-01-02',
				'search_count'    => 5,
				'no_result_count' => 1,
			),
			array(
				'search_date'     => '2026-03-15',
				'search_count'    => 2,
				'no_result_count' => 2,
			),
		);

		$short = SearchChart::build_buckets( array_slice( $daily, 0, 1 ), DateRange::resolve( 'custom', '2026-01-01', '2026-01-03' ) );
		$this->assertSame( 'day', $short['unit'] );
		$this->assertSame( array( 0, 5, 0 ), wp_list_pluck( $short['buckets'], 'total' ) );

		$long = SearchChart::build_buckets( $daily, DateRange::resolve( 'custom', '2025-10-01', '2026-03-31' ) );
		$this->assertSame( 'month', $long['unit'] );
		$this->assertCount( 6, $long['buckets'] );
		$this->assertSame( array( 0, 0, 0, 5, 0, 2 ), wp_list_pluck( $long['buckets'], 'total' ) );
		$this->assertSame( 2, $long['buckets'][5]['zero'] );

		$empty = SearchChart::build_buckets( array(), DateRange::resolve( 'custom', '0001-01-01', '2026-03-31' ) );
		$this->assertSame( array(), $empty['buckets'], 'no data, no buckets' );
	}
}
