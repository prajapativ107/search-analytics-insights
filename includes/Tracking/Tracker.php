<?php
/**
 * Search tracker.
 *
 * @package VPLens
 */

namespace VPLens\Tracking;

use VPLens\Core\Constants;
use VPLens\Database\Repository\SearchRepository;
use VPLens\Fixes\FixService;
use VPLens\Helpers\PageHelper;

defined( 'ABSPATH' ) || exit;

/**
 * Captures WordPress search requests and stores analytics events.
 */
final class Tracker {
	private SearchRepository $repository;
	private TrackingPolicy $policy;
	private FixService $fixes;

	/**
	 * Constructor.
	 *
	 * @param SearchRepository $repository Search repository instance.
	 * @param TrackingPolicy   $policy     Tracking policy.
	 * @param FixService       $fixes      Search fixes.
	 */
	public function __construct( SearchRepository $repository, TrackingPolicy $policy, FixService $fixes ) {
		$this->repository = $repository;
		$this->policy     = $policy;
		$this->fixes      = $fixes;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'wp', array( $this, 'track_search' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_scripts' ) );
	}

	/**
	 * Enqueue the shared front-end script.
	 *
	 * It adds the page context and the search intent ID to search forms, and
	 * provides the request helpers the live search scripts use.
	 *
	 * @return void
	 */
	public function enqueue_frontend_scripts(): void {
		wp_register_script(
			'vplens-frontend',
			VPLENS_URL . 'assets/js/frontend.js',
			array(),
			Constants::VERSION,
			true
		);

		wp_localize_script(
			'vplens-frontend',
			'vplens_data',
			array(
				'page_title'   => PageHelper::get_current_page_title(),
				'page_url'     => PageHelper::get_current_page_url(),
				'page_type'    => PageHelper::get_current_page_type(),
				'ajax_url'     => admin_url( 'admin-ajax.php' ),
				'nonce_action' => Constants::AJAX_ACTION_NONCE,
				'qid_param'    => Constants::QUERY_ID_PARAM,
				'tracking'     => Constants::TRACKING_MODE_OFF !== $this->policy->get_mode(),
			)
		);

		wp_enqueue_script( 'vplens-frontend' );
	}

	/**
	 * Track the current WordPress search request.
	 *
	 * Only the first results page is recorded; moving to page 2 is the same
	 * search. A search submitted from a live search form carries the intent
	 * ID, so it updates the row the live search started instead of adding one.
	 * A search opened from a Popular or Trending link is stored with a list
	 * source, so it is reported but not counted toward the lists. A search that
	 * a fix answers is stored with what the visitor gets, not with 0 results,
	 * and the page the fix opens is not recorded as another search.
	 *
	 * @return void
	 */
	public function track_search(): void {
		if ( is_admin() || ! is_search() || is_feed() || is_paged() || $this->fixes->is_replacement_page() ) {
			return;
		}

		$search_term = get_search_query( false );

		if ( '' === trim( $search_term ) || ! $this->policy->should_track( $search_term ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only analytics context on a public search page.
		$raw_title  = isset( $_GET['vplens_page_title'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['vplens_page_title'] ) ) : '';
		$page_url   = isset( $_GET['vplens_page_url'] ) ? esc_url_raw( wp_unslash( (string) $_GET['vplens_page_url'] ) ) : '';
		$page_type  = isset( $_GET['vplens_page_type'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['vplens_page_type'] ) ) : '';
		$referrer   = isset( $_GET['vplens_referrer'] ) ? esc_url_raw( wp_unslash( (string) $_GET['vplens_referrer'] ) ) : esc_url_raw( (string) wp_get_raw_referer() );
		$query_id   = isset( $_GET[ Constants::QUERY_ID_PARAM ] ) ? sanitize_key( wp_unslash( (string) $_GET[ Constants::QUERY_ID_PARAM ] ) ) : '';
		$list       = isset( $_GET[ Constants::LIST_PARAM ] ) ? sanitize_key( wp_unslash( (string) $_GET[ Constants::LIST_PARAM ] ) ) : '';
		$page_title = PageHelper::resolve_page_title( $page_url, $raw_title );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// A search started from a Popular or Trending link is recorded under its
		// own source, which the public lists do not count.
		$list_sources = Constants::list_sources();

		$result_count = isset( $GLOBALS['wp_query']->found_posts ) ? absint( $GLOBALS['wp_query']->found_posts ) : 0;
		$fix          = 0 === $result_count ? $this->fixes->get_main_query_fix() : null;

		$this->repository->record_search(
			array(
				'search_term'  => sanitize_text_field( $search_term ),
				'source'       => $list_sources[ $list ] ?? Constants::SOURCE_WORDPRESS_SEARCH,
				'searched_at'  => current_time( 'mysql', true ),
				'result_count' => null === $fix ? $result_count : $fix['count'],
				'user_id'      => get_current_user_id() ? absint( get_current_user_id() ) : null,
				'session_id'   => $this->policy->get_or_create_session_id(),
				'blog_id'      => get_current_blog_id(),
				'page_title'   => sanitize_text_field( $page_title ),
				'page_url'     => $page_url,
				'referrer'     => $referrer,
				'page_type'    => $page_type,
				// A shared or bookmarked results URL comes from another site or
				// none; only a form submitted on this site continues an intent.
				'query_id'     => Constants::is_valid_query_id( $query_id ) && self::is_same_site_referer() ? $query_id : null,
			)
		);
	}

	/**
	 * Check whether the request came from a page on this site.
	 *
	 * @return bool
	 */
	private static function is_same_site_referer(): bool {
		$referer = wp_get_raw_referer();

		if ( ! $referer ) {
			return false;
		}

		$referer_host = wp_parse_url( $referer, PHP_URL_HOST );
		$home_host    = wp_parse_url( home_url(), PHP_URL_HOST );

		return is_string( $referer_host ) && is_string( $home_host ) && strtolower( $referer_host ) === strtolower( $home_host );
	}
}
