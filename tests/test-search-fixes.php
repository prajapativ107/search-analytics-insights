<?php
/**
 * Tests for search fixes.
 *
 * @package VPLens
 */

use VPLens\Admin\Settings;
use VPLens\Ajax\SearchService;
use VPLens\Core\Constants;
use VPLens\Fixes\FixRepository;
use VPLens\Fixes\FixService;
use VPLens\Fixes\FixSuggester;
use VPLens\Tracking\Tracker;
use VPLens\Tracking\TrackingPolicy;

/**
 * Search fix tests.
 */
class Test_Search_Fixes extends VPLens_Test_Case {
	/**
	 * Fix storage.
	 *
	 * @var FixRepository
	 */
	private $fixes;

	/**
	 * Start each test without fixes.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		delete_option( Constants::OPTION_FIXES );
		$this->fixes = new FixRepository();
	}

	/**
	 * Create a published post.
	 *
	 * @param string $title  Title.
	 * @param string $status Status.
	 *
	 * @return int
	 */
	private function add_post( string $title, string $status = 'publish' ): int {
		return (int) self::factory()->post->create(
			array(
				'post_title'   => $title,
				'post_content' => '',
				'post_excerpt' => '',
				'post_status'  => $status,
			)
		);
	}

	/**
	 * Open a results page and record it as a visitor's search.
	 *
	 * @param array<string, string> $args Query arguments.
	 *
	 * @return array{url: string, count: int}|null Fix that applies.
	 */
	private function visit_search( array $args ): ?array {
		// Record through the services built here, not the running plugin's.
		remove_all_actions( 'wp' );
		$this->go_to( add_query_arg( array_map( 'rawurlencode', $args ), home_url( '/' ) ) );

		$service = new FixService( $this->fixes );
		( new Tracker( $this->repository, new TrackingPolicy( new Settings() ), $service ) )->track_search();

		return $service->get_main_query_fix();
	}

	/**
	 * Get the result count of the only recorded search.
	 *
	 * @return int
	 */
	private function recorded_count(): int {
		$rows = $this->repository->get_searches();

		$this->assertSame( 1, $rows['total'], 'one search is one row' );

		return (int) $rows['items'][0]['result_count'];
	}

	/**
	 * Terms match in any case and spacing, including numeric and non-Latin ones.
	 *
	 * @return void
	 */
	public function test_terms_are_normalized() {
		foreach ( array( 'Blue  Kurti', '2024', 'સાડી' ) as $term ) {
			$this->assertTrue( $this->fixes->save( $term, FixRepository::TYPE_SEARCH, 0, 'Dress' ) );
		}

		$this->assertSame( 'dress', $this->fixes->get( ' blue kurti ' )['replacement'] );
		$this->assertSame( '2024', $this->fixes->get( '2024' )['term'] );
		$this->assertNotNull( $this->fixes->get( 'સાડી' ) );
		$this->assertCount( 3, $this->fixes->all() );
		$this->assertTrue( $this->fixes->delete( 'BLUE KURTI' ) );
		$this->assertNull( $this->fixes->get( 'blue kurti' ) );
	}

	/**
	 * Incomplete fixes are rejected.
	 *
	 * @return void
	 */
	public function test_invalid_fixes_are_rejected() {
		$this->assertWPError( $this->fixes->save( ' ', FixRepository::TYPE_POST, 5 ) );
		$this->assertWPError( $this->fixes->save( 'shoes', FixRepository::TYPE_POST, 0 ) );
		$this->assertWPError( $this->fixes->save( 'shoes', FixRepository::TYPE_SEARCH, 0, '' ) );
		$this->assertWPError( $this->fixes->save( 'shoes', FixRepository::TYPE_SEARCH, 0, 'SHOES' ) );
		$this->assertWPError( $this->fixes->save( 'shoes', 'url', 5 ) );
		$this->assertSame( array(), $this->fixes->all() );
	}

	/**
	 * A search with no results goes to the chosen page and is recorded as answered.
	 *
	 * @return void
	 */
	public function test_no_result_search_goes_to_the_page() {
		$post_id = $this->add_post( 'Indigo Tunic' );
		$this->fixes->save( 'blue kurti', FixRepository::TYPE_POST, $post_id );

		$fix = $this->visit_search( array( 's' => 'Blue Kurti' ) );

		$this->assertSame( get_permalink( $post_id ), $fix['url'] );
		$this->assertSame( 1, $this->recorded_count() );
	}

	/**
	 * Without a fix the search is still recorded with 0 results.
	 *
	 * @return void
	 */
	public function test_search_without_a_fix_is_unchanged() {
		$this->assertNull( $this->visit_search( array( 's' => 'blue kurti' ) ) );
		$this->assertSame( 0, $this->recorded_count() );
	}

	/**
	 * Real results always win over a fix.
	 *
	 * @return void
	 */
	public function test_fix_is_not_used_when_there_are_results() {
		$this->add_post( 'Blue Kurti' );
		$this->fixes->save( 'blue kurti', FixRepository::TYPE_POST, $this->add_post( 'Indigo Tunic' ) );

		$this->assertNull( $this->visit_search( array( 's' => 'blue kurti' ) ) );
		$this->assertSame( 1, $this->recorded_count() );
	}

	/**
	 * Visitors are not sent to drafts or deleted pages.
	 *
	 * @return void
	 */
	public function test_unavailable_page_is_ignored() {
		$post_id = $this->add_post( 'Indigo Tunic', 'draft' );
		$this->fixes->save( 'blue kurti', FixRepository::TYPE_POST, $post_id );
		$this->assertNull( $this->visit_search( array( 's' => 'blue kurti' ) ) );

		wp_delete_post( $post_id, true );
		$this->assertNull( ( new FixService( $this->fixes ) )->find( 'blue kurti' ) );
	}

	/**
	 * A replacement search keeps the original limits and is recorded once.
	 *
	 * @return void
	 */
	public function test_replacement_search_is_recorded_once() {
		$this->add_post( 'Indigo Tunic' );
		$this->add_post( 'Red Tunic' );
		$this->fixes->save( 'kurti & top', FixRepository::TYPE_SEARCH, 0, 'tunic' );

		$fix = $this->visit_search(
			array(
				's'         => 'kurti & top',
				'post_type' => 'post',
			)
		);

		wp_parse_str( (string) wp_parse_url( $fix['url'], PHP_URL_QUERY ), $args );
		$this->assertSame( 'tunic', $args['s'] );
		$this->assertSame( 'post', $args['post_type'] );
		$this->assertSame( 'kurti & top', $args[ Constants::FIXED_FROM_PARAM ] );
		$this->assertSame( 2, $this->recorded_count() );

		$this->assertNull( $this->visit_search( $args ), 'the page a fix opens is not fixed again' );
		$this->assertSame( 2, $this->recorded_count() );
	}

	/**
	 * A replacement that finds nothing is not used, and fixes cannot loop.
	 *
	 * @return void
	 */
	public function test_replacement_without_results_is_ignored() {
		$this->fixes->save( 'one', FixRepository::TYPE_SEARCH, 0, 'two' );
		$this->fixes->save( 'two', FixRepository::TYPE_SEARCH, 0, 'one' );

		$this->assertNull( $this->visit_search( array( 's' => 'one' ) ) );
		$this->assertSame( 0, $this->recorded_count() );
	}

	/**
	 * A made-up parameter does not stop a search from being recorded.
	 *
	 * @return void
	 */
	public function test_unknown_origin_is_still_recorded() {
		$this->visit_search(
			array(
				's'                         => 'shoes',
				Constants::FIXED_FROM_PARAM => 'anything',
			)
		);

		$this->assertSame( 0, $this->recorded_count() );
	}

	/**
	 * Live search shows the fix for each type of target.
	 *
	 * @return void
	 */
	public function test_live_search_uses_fixes() {
		$service = new SearchService( $this->repository, new Settings(), new FixService( $this->fixes ) );
		$post_id = $this->add_post( 'Indigo Tunic' );
		$term_id = (int) self::factory()->category->create( array( 'name' => 'Ethnic wear' ) );

		$this->assertSame( 0, $service->search( 'blue kurti' )['total'] );

		$this->fixes->save( 'blue kurti', FixRepository::TYPE_POST, $post_id );
		$results = $service->search( 'blue kurti' );
		$this->assertSame( $post_id, $results['items'][0]['id'] );
		$this->assertSame( 'Indigo Tunic', $results['items'][0]['title'] );

		$this->fixes->save( 'blue kurti', FixRepository::TYPE_TERM, $term_id );
		$results = $service->search( 'blue kurti' );
		$this->assertSame( 0, $results['items'][0]['id'], 'a category ID is not a post ID' );
		$this->assertSame( get_term_link( $term_id ), $results['items'][0]['url'] );

		$this->fixes->save( 'blue kurti', FixRepository::TYPE_SEARCH, 0, 'tunic' );
		$results = $service->search( 'blue kurti' );
		$this->assertSame( $post_id, $results['items'][0]['id'] );
		$this->assertStringContainsString( 'tunic', $results['notice'] );
	}

	/**
	 * Suggestions rank the best match first and find misspelled searches.
	 *
	 * @return void
	 */
	public function test_suggestions() {
		$this->add_post( 'Blue Shirt' );
		$best = $this->add_post( 'Blue Cotton Kurta' );
		$this->add_post( 'Hidden Kurta', 'draft' );
		$this->add_search( array( 'search_term' => 'kurta' ) );
		$this->add_search(
			array(
				'search_term'  => 'kurtaa',
				'result_count' => 0,
			)
		);

		$suggester = new FixSuggester( $this->repository, new Settings(), $this->fixes );
		$targets   = $suggester->targets( 'blue kurta' );

		$this->assertSame( $best, $targets[0]['target_id'] );
		$this->assertCount( 2, $targets );
		$this->assertSame( array( 'kurta' ), $suggester->searches( 'kurti' ) );
		$this->assertSame( array( 'kurta' ), $suggester->searches( 'blue kurti' ), 'one word is close' );
		$this->assertSame( array(), $suggester->searches( 'gift card' ) );
		$this->assertSame( $best, $suggester->targets( 'kurti' )[0]['target_id'], 'similar searches find content' );
	}

	/**
	 * A similar search is suggested only when it finds content without a fix.
	 *
	 * @return void
	 */
	public function test_suggested_searches_find_content_on_their_own() {
		$post_id = $this->add_post( 'Cotton Kurta' );
		$this->add_search( array( 'search_term' => 'kurta' ) );
		// Recorded with results while its fix answered it.
		$this->add_search( array( 'search_term' => 'kurtee' ) );
		$this->fixes->save( 'kurtee', FixRepository::TYPE_POST, $post_id );

		$suggester = new FixSuggester( $this->repository, new Settings(), $this->fixes );

		$this->assertSame( array( 'kurta' ), $suggester->searches( 'kurti' ), 'a search with its own fix is not suggested' );

		$this->fixes->delete( 'kurtee' );
		$this->assertSame( array( 'kurta' ), $suggester->searches( 'kurti' ), 'its old results do not count once the fix is gone' );
	}

	/**
	 * Only administrators can use the REST routes.
	 *
	 * @return void
	 */
	public function test_rest_permissions_and_saving() {
		$request = new WP_REST_Request( 'POST', '/vplens/v1/fixes' );
		$request->set_param( 'term', 'Blue Kurti' );
		$request->set_param( 'type', 'post' );
		$request->set_param( 'target_id', $this->add_post( 'Indigo Tunic' ) );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );
		$this->assertNull( $this->fixes->get( 'blue kurti' ) );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Indigo Tunic', $response->get_data()['label'] );
		$this->assertNotNull( $this->fixes->get( 'blue kurti' ) );

		$request->set_param( 'target_id', $this->add_post( 'Secret', 'draft' ) );
		$this->assertSame( 400, rest_do_request( $request )->get_status() );

		$delete = new WP_REST_Request( 'DELETE', '/vplens/v1/fixes' );
		$delete->set_param( 'term', 'blue kurti' );
		$this->assertTrue( rest_do_request( $delete )->get_data()['deleted'] );
	}
}
