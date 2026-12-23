<?php
/**
 * Tests for the moderated popular and trending lists.
 *
 * @package VPLens
 */

use VPLens\Admin\Settings;
use VPLens\Analytics\Service\PublicTermsService;
use VPLens\Core\Constants;
use VPLens\Database\Repository\SearchRepository;
use VPLens\Fixes\FixRepository;

/**
 * PublicTermsService tests.
 */
class Test_Public_Terms extends VPLens_Test_Case {
	/**
	 * Service for the current settings.
	 *
	 * @return PublicTermsService
	 */
	private function service(): PublicTermsService {
		return new PublicTermsService( $this->repository, new Settings(), new FixRepository() );
	}

	/**
	 * Add the same search several times.
	 *
	 * @param string $term  Term.
	 * @param int    $times Number of rows.
	 * @param int    $days  Age in days.
	 *
	 * @return void
	 */
	private function searched( string $term, int $times, int $days = 0 ) {
		for ( $i = 0; $i < $times; $i++ ) {
			$this->add_search(
				array(
					'search_term' => $term,
					'searched_at' => gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ),
				)
			);
		}
	}

	/**
	 * Clear cached lists between steps of a test.
	 *
	 * @return void
	 */
	private function flush_lists() {
		SearchRepository::bump_data_version();
	}

	/**
	 * Terms below the minimum, addresses and blocked terms stay private.
	 *
	 * @return void
	 */
	public function test_moderation() {
		$this->searched( 'shoes', 3 );
		$this->searched( 'socks', 1 );
		$this->searched( 'jane@example.com', 5 );
		$this->searched( 'casino', 4 );
		$this->set_analytics( array( 'blocked_terms' => 'casino' ) );

		$terms = wp_list_pluck( $this->service()->get_popular( 10 ), 'search_term' );

		$this->assertSame( array( 'shoes' ), $terms );
	}

	/**
	 * Approve-list mode shows approved terms only.
	 *
	 * @return void
	 */
	public function test_approved_mode() {
		$this->searched( 'shoes', 3 );
		$this->searched( 'socks', 3 );
		$this->save_settings(
			array(
				'public_lists' => array(
					'mode'           => 'approved',
					'approved_terms' => 'sock*',
				),
			)
		);

		$this->assertSame( array( 'socks' ), wp_list_pluck( $this->service()->get_popular( 10 ), 'search_term' ) );
	}

	/**
	 * Trending counts the last seven days only.
	 *
	 * @return void
	 */
	public function test_trending_window() {
		$this->searched( 'old favourite', 5, 30 );
		$this->searched( 'new thing', 2, 1 );

		$this->assertSame( array( 'new thing' ), wp_list_pluck( $this->service()->get_trending( 10 ), 'search_term' ) );
		$this->assertSame( array( 'old favourite', 'new thing' ), wp_list_pluck( $this->service()->get_popular( 10 ), 'search_term' ) );
	}

	/**
	 * Lists are cached until the data changes.
	 *
	 * @return void
	 */
	public function test_cache() {
		$this->searched( 'shoes', 2 );
		$this->assertCount( 1, $this->service()->get_popular( 10 ) );

		$this->searched( 'socks', 2 );
		$this->assertCount( 1, $this->service()->get_popular( 10 ), 'served from cache' );

		$this->flush_lists();
		$this->assertCount( 2, $this->service()->get_popular( 10 ) );
	}

	/**
	 * A term with a saved fix is left out, as soon as the fix is saved.
	 *
	 * @return void
	 */
	public function test_terms_with_a_fix_are_left_out() {
		$this->searched( 'shoes', 3 );
		$this->searched( 'Blue Kurti', 2 );
		$this->assertSame( array( 'shoes', 'Blue Kurti' ), wp_list_pluck( $this->service()->get_popular( 10 ), 'search_term' ) );

		( new FixRepository() )->save( 'blue kurti', FixRepository::TYPE_SEARCH, 0, 'kurta' );

		$this->assertSame( array( 'shoes' ), wp_list_pluck( $this->service()->get_popular( 10 ), 'search_term' ), 'saving a fix updates the cached list' );
		$this->assertSame( array( 'shoes' ), wp_list_pluck( $this->service()->get_trending( 10 ), 'search_term' ) );
	}

	/**
	 * Changing moderation settings takes effect at once.
	 *
	 * @return void
	 */
	public function test_settings_change_bypasses_cache() {
		$this->searched( 'shoes', 2 );
		$this->assertCount( 1, $this->service()->get_popular( 10 ) );

		$this->set_analytics( array( 'blocked_terms' => 'shoes' ) );
		$this->assertCount( 0, $this->service()->get_popular( 10 ) );
	}

	/**
	 * The shortcode prints escaped links to the search page.
	 *
	 * @return void
	 */
	public function test_shortcode_output() {
		$this->searched( '<b>bold</b> shoes', 2 );

		$html = do_shortcode( '[searchlens_popular show_count="true"]' );

		$this->assertStringContainsString( 'bold shoes', $html );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringContainsString( '2 searches', $html );
		$this->assertStringContainsString( Constants::LIST_PARAM . '=popular', $html );
		$this->assertStringContainsString( Constants::LIST_PARAM . '=trending', do_shortcode( '[searchlens_trending]' ) );
	}

	/**
	 * Searches started from a list link are not counted toward the lists.
	 *
	 * @return void
	 */
	public function test_list_link_searches_are_not_counted() {
		$this->searched( 'shoes', 2 );

		foreach ( array( Constants::SOURCE_POPULAR_LIST, Constants::SOURCE_TRENDING_LIST ) as $source ) {
			for ( $i = 0; $i < 3; $i++ ) {
				$this->add_search(
					array(
						'search_term' => 'socks',
						'source'      => $source,
					)
				);
			}
		}

		// One ordinary search: still below the minimum of 2.
		$this->searched( 'socks', 1 );

		$this->assertSame( array( 'shoes' ), wp_list_pluck( $this->service()->get_popular( 10 ), 'search_term' ) );
		$this->assertSame( array( 'shoes' ), wp_list_pluck( $this->service()->get_trending( 10 ), 'search_term' ) );
	}

	/**
	 * A search opened from a list link is recorded under the list's source.
	 *
	 * @return void
	 */
	public function test_list_link_search_is_recorded_with_its_source() {
		$cases = array(
			'/?s=shoes&' . Constants::LIST_PARAM . '=popular' => Constants::SOURCE_POPULAR_LIST,
			'/?s=shoes&' . Constants::LIST_PARAM . '=trending' => Constants::SOURCE_TRENDING_LIST,
			'/?s=shoes&' . Constants::LIST_PARAM . '=other' => Constants::SOURCE_WORDPRESS_SEARCH,
			'/?s=shoes' => Constants::SOURCE_WORDPRESS_SEARCH,
		);

		foreach ( $cases as $path => $source ) {
			$this->go_to( home_url( $path ) );

			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$stored = $wpdb->get_var( $wpdb->prepare( 'SELECT source FROM %i ORDER BY id DESC LIMIT 1', Constants::table_name() ) );

			$this->assertSame( $source, $stored, $path );
		}

		$this->assertSame( 4, $this->count_rows( Constants::table_name() ), 'every visit is still recorded' );
	}

	/**
	 * Shortcodes used without attributes render on every supported WordPress.
	 *
	 * Before WordPress 6.5 such a shortcode's callback gets an empty string
	 * instead of an array, so each callback is called that way here too.
	 *
	 * @return void
	 */
	public function test_shortcodes_without_attributes() {
		global $shortcode_tags;

		$this->searched( 'shoes', 2 );

		foreach ( array( 'searchlens_form', 'searchlens_ajax_form', 'searchlens_popular', 'searchlens_trending' ) as $tag ) {
			$this->assertArrayHasKey( $tag, $shortcode_tags );

			$html = call_user_func( $shortcode_tags[ $tag ], '', '', $tag );

			$this->assertIsString( $html, $tag );
			$this->assertNotSame( '', trim( $html ), $tag );
			$this->assertStringNotContainsString( '[' . $tag . ']', do_shortcode( '[' . $tag . ']' ), $tag );
		}
	}
}
