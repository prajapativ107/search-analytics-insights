<?php
/**
 * AJAX search tracker.
 *
 * @package VPLens
 */

namespace VPLens\Ajax;

use VPLens\Core\Constants;
use VPLens\Database\Repository\SearchRepository;
use VPLens\Helpers\PageHelper;
use VPLens\Tracking\TrackingPolicy;

defined( 'ABSPATH' ) || exit;

/**
 * Records live search events and their result clicks.
 */
final class SearchTracker {
	private const SIGNATURE_LENGTH = 24;

	private SearchRepository $repository;
	private TrackingPolicy $policy;

	/**
	 * Constructor.
	 *
	 * @param SearchRepository $repository Search repository instance.
	 * @param TrackingPolicy   $policy     Tracking policy.
	 */
	public function __construct( SearchRepository $repository, TrackingPolicy $policy ) {
		$this->repository = $repository;
		$this->policy     = $policy;
	}

	/**
	 * Store a live search event, if the tracking settings allow it.
	 *
	 * @param string                $search_term        Search term.
	 * @param int                   $result_count       Result count.
	 * @param array<int, string>    $matched_post_types Matched post type slugs.
	 * @param array<string, string> $page_data          Page context: page_title, page_url, referrer, page_type.
	 * @param string|null           $query_id           Search intent ID from the browser.
	 *
	 * @return int|false Row ID, or false when not recorded.
	 */
	public function record_search( string $search_term, int $result_count, array $matched_post_types = array(), array $page_data = array(), ?string $query_id = null ) {
		$search_term = sanitize_text_field( $search_term );

		if ( '' === trim( $search_term ) || ! $this->policy->should_track( $search_term ) ) {
			return false;
		}

		$matched_post_types = array_values( array_unique( array_filter( array_map( 'sanitize_key', $matched_post_types ) ) ) );
		$page_url           = (string) ( $page_data['page_url'] ?? '' );
		$page_title         = PageHelper::resolve_page_title( $page_url, (string) ( $page_data['page_title'] ?? '' ) );

		return $this->repository->record_search(
			array(
				'search_term'        => $search_term,
				'searched_at'        => current_time( 'mysql', true ),
				'source'             => Constants::SOURCE_AJAX_SEARCH,
				'matched_post_types' => implode( ',', $matched_post_types ),
				'result_count'       => absint( $result_count ),
				'user_id'            => get_current_user_id() ? absint( get_current_user_id() ) : null,
				'session_id'         => $this->policy->get_or_create_session_id(),
				'blog_id'            => get_current_blog_id(),
				'page_title'         => sanitize_text_field( $page_title ),
				'page_url'           => esc_url_raw( $page_url ),
				'referrer'           => esc_url_raw( (string) ( $page_data['referrer'] ?? '' ) ),
				'page_type'          => sanitize_text_field( (string) ( $page_data['page_type'] ?? '' ) ),
				'query_id'           => Constants::is_valid_query_id( $query_id ) ? $query_id : null,
			)
		);
	}

	/**
	 * Record a click on a live search result.
	 *
	 * @param int $search_id Search row ID.
	 * @param int $post_id   Clicked post ID.
	 * @param int $position  1-based position in the result list; 0 when unknown.
	 *
	 * @return int|false Click row ID, or false on failure.
	 */
	public function record_click( int $search_id, int $post_id, int $position = 0 ) {
		return $this->repository->insert_click(
			$search_id,
			$post_id,
			get_current_user_id() ? absint( get_current_user_id() ) : null,
			$this->policy->get_session_id(),
			$position > 0 ? $position : null
		);
	}

	/**
	 * Check that a search row exists.
	 *
	 * @param int $search_id Search row ID.
	 *
	 * @return bool
	 */
	public function search_exists( int $search_id ): bool {
		return $this->repository->search_exists( $search_id );
	}

	/**
	 * Sign a (search, result) pair returned to the browser.
	 *
	 * A click is recorded only with a valid signature, so clicks can only be
	 * logged for results the server actually returned for that search.
	 *
	 * @param int $search_id Search row ID.
	 * @param int $post_id   Result post ID.
	 *
	 * @return string
	 */
	public static function sign_click( int $search_id, int $post_id ): string {
		return substr( hash_hmac( 'sha256', $search_id . '|' . $post_id, wp_salt( 'nonce' ) ), 0, self::SIGNATURE_LENGTH );
	}

	/**
	 * Verify a click signature.
	 *
	 * @param int    $search_id Search row ID.
	 * @param int    $post_id   Result post ID.
	 * @param string $signature Signature from the browser.
	 *
	 * @return bool
	 */
	public static function verify_click( int $search_id, int $post_id, string $signature ): bool {
		return '' !== $signature && hash_equals( self::sign_click( $search_id, $post_id ), $signature );
	}
}
