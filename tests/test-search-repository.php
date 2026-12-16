<?php
/**
 * Tests for the search repository (B4, B6, B12, B22).
 *
 * @package VPLens
 */

use VPLens\Core\Constants;
use VPLens\Database\Repository\SearchRepository;

/**
 * SearchRepository tests.
 */
class Test_Search_Repository extends VPLens_Test_Case {
	/**
	 * B4: one search intent is one row, however many times it is reported.
	 *
	 * @return void
	 */
	public function test_query_id_updates_the_same_row() {
		$qid   = str_repeat( 'a', 32 );
		$first = $this->repository->record_search(
			array(
				'search_term'  => 'sho',
				'result_count' => 9,
				'query_id'     => $qid,
			)
		);
		$again = $this->repository->record_search(
			array(
				'search_term'  => 'shoes',
				'result_count' => 4,
				'query_id'     => $qid,
			)
		);

		$this->assertSame( $first, $again );
		$this->assertSame( 1, $this->count_rows( Constants::table_name() ) );

		$row = $this->repository->get_recent_search_activity( array(), 1 )[0];
		$this->assertSame( 'shoes', $row['search_term'] );
		$this->assertSame( 4, (int) $row['result_count'] );
	}

	/**
	 * Another visitor's query ID never changes their row.
	 *
	 * @return void
	 */
	public function test_query_id_of_another_user_inserts_a_new_row() {
		$qid   = str_repeat( 'b', 32 );
		$owner = self::factory()->user->create();
		$other = self::factory()->user->create();

		$this->repository->record_search(
			array(
				'search_term' => 'mine',
				'user_id'     => $owner,
				'query_id'    => $qid,
			)
		);
		$this->repository->record_search(
			array(
				'search_term' => 'theirs',
				'user_id'     => $other,
				'query_id'    => $qid,
			)
		);

		$this->assertSame( 2, $this->count_rows( Constants::table_name() ) );
		$this->assertSame( 1, $this->count_rows( Constants::table_name(), "search_term = 'mine'" ) );
	}

	/**
	 * An intent older than 30 minutes is not reopened.
	 *
	 * @return void
	 */
	public function test_old_intent_is_not_reopened() {
		$qid = str_repeat( 'c', 32 );
		$this->repository->record_search(
			array(
				'search_term' => 'old',
				'searched_at' => gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ),
				'query_id'    => $qid,
			)
		);
		$this->repository->record_search(
			array(
				'search_term' => 'new',
				'query_id'    => $qid,
			)
		);

		$this->assertSame( 2, $this->count_rows( Constants::table_name() ) );
	}

	/**
	 * B6: retention cleanup also removes the clicks of deleted searches.
	 *
	 * @return void
	 */
	public function test_retention_deletes_clicks_with_searches() {
		$old   = $this->add_search( array( 'searched_at' => gmdate( 'Y-m-d H:i:s', time() - 40 * DAY_IN_SECONDS ) ) );
		$fresh = $this->add_search();
		$this->repository->insert_click( $old, 1 );
		$this->repository->insert_click( $fresh, 1 );
		$this->repository->insert_click( 999999, 1 );

		$before = (string) get_option( Constants::OPTION_DATA_VERSION, '' );
		$this->repository->delete_older_than( 30 );

		$this->assertSame( 1, $this->count_rows( Constants::table_name() ) );
		$this->assertSame( 1, $this->count_rows( Constants::table_clicks_name() ), 'only the fresh search keeps its click' );
		$this->assertNotSame( $before, (string) get_option( Constants::OPTION_DATA_VERSION, '' ), 'cached lists are invalidated' );
	}

	/**
	 * B12: a local date filter covers the whole local day.
	 *
	 * @return void
	 */
	public function test_date_filters_use_site_timezone() {
		update_option( 'timezone_string', 'Asia/Kolkata' );

		// 2026-03-10 23:30 in Kolkata is 18:00 UTC the same day.
		$this->add_search( array( 'searched_at' => '2026-03-10 18:00:00' ) );
		// 2026-03-11 00:30 in Kolkata is 19:00 UTC on the 10th.
		$this->add_search( array( 'searched_at' => '2026-03-10 19:00:00' ) );

		$day = array(
			'date_from' => '2026-03-10',
			'date_to'   => '2026-03-10',
		);

		$this->assertSame( 1, $this->repository->get_summary( $day )['total_searches'] );
		$this->assertSame( '2026-03-10 18:30:00', SearchRepository::local_date_to_utc( '2026-03-11', false ) );
		$this->assertNull( SearchRepository::local_date_to_utc( '2026-02-31', false ) );
	}

	/**
	 * Daily counts are grouped by local day, across a daylight saving change.
	 *
	 * @return void
	 */
	public function test_daily_counts_follow_daylight_saving() {
		update_option( 'timezone_string', 'America/New_York' );

		// Saturday 2026-03-07 23:30 EST (UTC-5) and Sunday 2026-03-08 23:30 EDT (UTC-4).
		$this->add_search( array( 'searched_at' => '2026-03-08 04:30:00' ) );
		$this->add_search(
			array(
				'searched_at'  => '2026-03-09 03:30:00',
				'result_count' => 0,
			)
		);

		$rows = $this->repository->get_daily_counts(
			array(
				'date_from' => '2026-03-07',
				'date_to'   => '2026-03-08',
			)
		);

		$this->assertSame(
			array(
				array(
					'search_date'     => '2026-03-07',
					'search_count'    => 1,
					'no_result_count' => 0,
				),
				array(
					'search_date'     => '2026-03-08',
					'search_count'    => 1,
					'no_result_count' => 1,
				),
			),
			$rows
		);
	}

	/**
	 * B22: % and _ in a term filter are literal characters.
	 *
	 * @return void
	 */
	public function test_term_filter_escapes_like_wildcards() {
		$this->add_search( array( 'search_term' => '50% off' ) );
		$this->add_search( array( 'search_term' => '500 off' ) );

		$this->assertSame( 1, $this->repository->get_summary( array( 'search_term' => '50%' ) )['total_searches'] );
	}

	/**
	 * Public terms count only searches with results, grouped case-insensitively.
	 *
	 * @return void
	 */
	public function test_public_terms() {
		$this->add_search( array( 'search_term' => 'Shoes' ) );
		$this->add_search( array( 'search_term' => 'shoes' ) );
		$this->add_search( array( 'search_term' => 'socks' ) );
		$this->add_search(
			array(
				'search_term'  => 'xyzzy',
				'result_count' => 0,
			)
		);
		$this->add_search(
			array(
				'search_term'  => 'xyzzy',
				'result_count' => 0,
			)
		);

		$terms = $this->repository->get_public_terms( null, 2, 10 );

		$this->assertCount( 1, $terms );
		$this->assertSame( 'shoes', strtolower( $terms[0]['search_term'] ) );
		$this->assertSame( 2, $terms[0]['search_count'] );
	}

	/**
	 * The "searched from" filter lists recorded page types.
	 *
	 * @return void
	 */
	public function test_page_types() {
		$this->add_search( array( 'page_type' => 'Product' ) );
		$this->add_search( array( 'page_type' => 'Home' ) );
		$this->add_search( array( 'page_type' => '' ) );

		$this->assertSame( array( 'Home', 'Product' ), $this->repository->get_page_types() );
		$this->assertSame( 1, $this->repository->get_summary( array( 'page_type' => 'Product' ) )['total_searches'] );
	}

	/**
	 * The personal data eraser removes only that user's searches and clicks.
	 *
	 * @return void
	 */
	public function test_delete_user_data() {
		$user  = self::factory()->user->create();
		$mine  = $this->add_search( array( 'user_id' => $user ) );
		$other = $this->add_search();
		$this->repository->insert_click( $mine, 1 );
		$this->repository->insert_click( $other, 1 );

		$result = $this->repository->delete_user_data( $user, 100 );

		$this->assertSame( 1, $result['searches'] );
		$this->assertSame( 1, $result['clicks'] );
		$this->assertTrue( $result['done'] );
		$this->assertSame( 1, $this->count_rows( Constants::table_name() ) );
		$this->assertSame( 1, $this->count_rows( Constants::table_clicks_name() ) );
	}
}
