<?php
/**
 * AJAX search controller.
 *
 * @package VPLens
 */

namespace VPLens\Ajax;

use VPLens\Core\Constants;

defined( 'ABSPATH' ) || exit;

/**
 * Handles live search, click tracking and nonce refresh requests.
 */
final class SearchController {
	private SearchService $search_service;
	private SearchTracker $search_tracker;

	/**
	 * Constructor.
	 *
	 * @param SearchService $search_service Search service instance.
	 * @param SearchTracker $search_tracker Search tracker instance.
	 */
	public function __construct( SearchService $search_service, SearchTracker $search_tracker ) {
		$this->search_service = $search_service;
		$this->search_tracker = $search_tracker;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'wp_ajax_' . Constants::AJAX_ACTION_SEARCH, array( $this, 'handle_search' ) );
		add_action( 'wp_ajax_nopriv_' . Constants::AJAX_ACTION_SEARCH, array( $this, 'handle_search' ) );
		add_action( 'wp_ajax_' . Constants::AJAX_ACTION_CLICK, array( $this, 'handle_click_tracking' ) );
		add_action( 'wp_ajax_nopriv_' . Constants::AJAX_ACTION_CLICK, array( $this, 'handle_click_tracking' ) );
		add_action( 'wp_ajax_' . Constants::AJAX_ACTION_NONCE, array( $this, 'handle_refresh_nonce' ) );
		add_action( 'wp_ajax_nopriv_' . Constants::AJAX_ACTION_NONCE, array( $this, 'handle_refresh_nonce' ) );
	}

	/**
	 * Handle the AJAX search request.
	 *
	 * @return void
	 */
	public function handle_search(): void {
		$this->verify_nonce();

		if ( ! $this->search_service->is_enabled() ) {
			wp_send_json_error(
				array(
					'code'    => 'disabled',
					'message' => __( 'AJAX search is disabled.', 'search-analytics-insights' ),
				),
				403
			);
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in verify_nonce().
		$search_term = isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['term'] ) ) : '';
		$limit       = isset( $_POST['limit'] ) ? absint( $_POST['limit'] ) : 0;
		$query_id    = isset( $_POST['qid'] ) ? sanitize_key( wp_unslash( (string) $_POST['qid'] ) ) : '';
		$page_data   = array(
			'page_title' => isset( $_POST['page_title'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['page_title'] ) ) : '',
			'page_url'   => isset( $_POST['page_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['page_url'] ) ) : '',
			'referrer'   => isset( $_POST['referrer'] ) ? esc_url_raw( wp_unslash( (string) $_POST['referrer'] ) ) : '',
			'page_type'  => isset( $_POST['page_type'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['page_type'] ) ) : '',
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$minimum_characters = $this->search_service->get_minimum_characters();

		if ( mb_strlen( $search_term ) < $minimum_characters ) {
			wp_send_json_error(
				array(
					'code'    => 'too_short',
					'message' => sprintf(
						/* translators: %d: minimum character count */
						__( 'Please enter at least %d characters.', 'search-analytics-insights' ),
						$minimum_characters
					),
				),
				400
			);
		}

		// The form's "limit" attribute can ask for fewer or more results than
		// the global setting, up to the hard maximum.
		$limit     = $limit > 0 ? min( Constants::MAX_LIVE_RESULTS, $limit ) : $this->search_service->get_max_results();
		$results   = $this->search_service->search( $search_term, $limit );
		$search_id = $this->search_tracker->record_search(
			$search_term,
			(int) $results['total'],
			$results['matched_post_types'],
			$page_data,
			$query_id
		);

		$items = array();

		foreach ( $results['items'] as $index => $item ) {
			$item['position'] = $index + 1;

			if ( $search_id && $item['id'] > 0 ) {
				$item['sig'] = SearchTracker::sign_click( (int) $search_id, (int) $item['id'] );
			}

			$items[] = $item;
		}

		wp_send_json_success(
			array(
				'search_id' => $search_id ? (int) $search_id : null,
				'total'     => (int) $results['total'],
				'items'     => $items,
				'notice'    => $results['notice'],
			)
		);
	}

	/**
	 * Handle the AJAX click tracking request.
	 *
	 * @return void
	 */
	public function handle_click_tracking(): void {
		$this->verify_nonce();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in verify_nonce().
		$search_id = isset( $_POST['search_id'] ) ? absint( $_POST['search_id'] ) : 0;
		$post_id   = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$position  = isset( $_POST['position'] ) ? absint( $_POST['position'] ) : 0;
		$signature = isset( $_POST['sig'] ) ? sanitize_key( wp_unslash( (string) $_POST['sig'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( ! $search_id || ! $post_id ) {
			wp_send_json_error(
				array(
					'code'    => 'missing_parameters',
					'message' => __( 'Missing required parameters.', 'search-analytics-insights' ),
				),
				400
			);
		}

		// The signature proves this result was returned for this search, which
		// also covers matches on SKU, category, tag or attribute.
		if ( ! SearchTracker::verify_click( $search_id, $post_id, $signature ) || ! $this->search_tracker->search_exists( $search_id ) ) {
			wp_send_json_error(
				array(
					'code'    => 'invalid_reference',
					'message' => __( 'Invalid search event reference.', 'search-analytics-insights' ),
				),
				400
			);
		}

		if ( 'publish' !== get_post_status( $post_id ) ) {
			wp_send_json_error(
				array(
					'code'    => 'invalid_target',
					'message' => __( 'Invalid target content.', 'search-analytics-insights' ),
				),
				400
			);
		}

		$click_id = $this->search_tracker->record_click( $search_id, $post_id, min( Constants::MAX_LIVE_RESULTS, $position ) );

		if ( ! $click_id ) {
			wp_send_json_error(
				array(
					'code'    => 'storage_failed',
					'message' => __( 'Failed to log click event.', 'search-analytics-insights' ),
				),
				500
			);
		}

		wp_send_json_success(
			array(
				'click_id' => $click_id,
			)
		);
	}

	/**
	 * Return a fresh nonce for pages served from a cache after the nonce expired.
	 *
	 * The nonce only protects the public search and click endpoints, so it
	 * grants nothing a visitor could not get by loading any page.
	 *
	 * @return void
	 */
	public function handle_refresh_nonce(): void {
		nocache_headers();

		wp_send_json_success(
			array(
				'nonce' => wp_create_nonce( Constants::NONCE_ACTION ),
			)
		);
	}

	/**
	 * Verify the request nonce; reply with a JSON error the scripts can act on.
	 *
	 * @return void
	 */
	private function verify_nonce(): void {
		if ( false !== check_ajax_referer( Constants::NONCE_ACTION, 'nonce', false ) ) {
			return;
		}

		wp_send_json_error(
			array(
				'code'    => 'invalid_nonce',
				'message' => __( 'Search is temporarily unavailable.', 'search-analytics-insights' ),
			),
			403
		);
	}
}
