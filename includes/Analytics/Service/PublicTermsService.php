<?php
/**
 * Moderated search terms for public lists.
 *
 * @package VPLens
 */

namespace VPLens\Analytics\Service;

use VPLens\Admin\Settings;
use VPLens\Core\Constants;
use VPLens\Database\Repository\SearchRepository;
use VPLens\Fixes\FixRepository;
use VPLens\Tracking\TermFilter;

defined( 'ABSPATH' ) || exit;

/**
 * Supplies the popular and trending terms that visitors can see.
 *
 * Only searches that found results count, and searches started from one of
 * these lists do not, so a listed term cannot keep itself listed. Terms
 * searched fewer times than
 * the minimum, blocked terms and terms that look like web or email
 * addresses are left out. Terms with a saved fix are left out too: their
 * recorded results can come from the fix, not from content. In
 * approve-list mode only approved terms appear.
 * Results are cached for 15 minutes.
 */
final class PublicTermsService {
	public const CACHE_TTL = 15 * MINUTE_IN_SECONDS;

	/**
	 * Candidate rows read before moderation.
	 */
	private const CANDIDATES = 200;

	/**
	 * Days that count as "trending".
	 */
	private const TRENDING_DAYS = 7;

	private SearchRepository $repository;
	private Settings $settings;
	private FixRepository $fixes;

	/**
	 * Constructor.
	 *
	 * @param SearchRepository $repository Search repository.
	 * @param Settings         $settings   Settings service.
	 * @param FixRepository    $fixes      Saved fixes.
	 */
	public function __construct( SearchRepository $repository, Settings $settings, FixRepository $fixes ) {
		$this->repository = $repository;
		$this->settings   = $settings;
		$this->fixes      = $fixes;
	}

	/**
	 * Most searched terms of all time.
	 *
	 * @param int $limit Maximum number of terms.
	 *
	 * @return array<int, array{search_term: string, search_count: int}>
	 */
	public function get_popular( int $limit ): array {
		return $this->get_terms( 'popular', null, $limit );
	}

	/**
	 * Most searched terms of the last seven days.
	 *
	 * @param int $limit Maximum number of terms.
	 *
	 * @return array<int, array{search_term: string, search_count: int}>
	 */
	public function get_trending( int $limit ): array {
		return $this->get_terms( 'trending', gmdate( 'Y-m-d H:i:s', time() - self::TRENDING_DAYS * DAY_IN_SECONDS ), $limit );
	}

	/**
	 * Read, moderate and cache a list.
	 *
	 * @param string      $kind      "popular" or "trending".
	 * @param string|null $since_utc Count searches from this UTC time; null for all time.
	 * @param int         $limit     Maximum number of terms.
	 *
	 * @return array<int, array{search_term: string, search_count: int}>
	 */
	private function get_terms( string $kind, ?string $since_utc, int $limit ): array {
		$limit     = max( 1, min( 50, $limit ) );
		$lists     = $this->settings->get_public_lists_settings();
		$analytics = $this->settings->get_analytics_settings();
		$cache_key = 'vplens_terms_' . md5(
			(string) wp_json_encode(
				array(
					$kind,
					$limit,
					$lists,
					$analytics['blocked_terms'],
					get_option( Constants::OPTION_DATA_VERSION, '0' ),
				)
			)
		);

		$cached = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$rows  = $this->repository->get_public_terms( $since_utc, (int) $lists['min_count'], self::CANDIDATES );
		$fixed = array_flip( array_column( $this->fixes->all(), 'term' ) );
		$terms = array();

		foreach ( $rows as $row ) {
			$term = trim( (string) $row['search_term'] );

			if ( '' === $term || isset( $fixed[ FixRepository::key( $term ) ] ) || ! $this->is_publishable( $term, $lists, $analytics['blocked_terms'] ) ) {
				continue;
			}

			$terms[] = array(
				'search_term'  => $term,
				'search_count' => (int) $row['search_count'],
			);
		}

		/**
		 * Filter the terms shown in the public popular or trending list.
		 *
		 * @param array<int, array{search_term: string, search_count: int}> $terms Moderated terms, most searched first.
		 * @param string                                                     $kind  "popular" or "trending".
		 */
		$terms = (array) apply_filters( 'vplens_public_search_terms', $terms, $kind );
		$terms = array_slice( array_values( $terms ), 0, $limit );

		set_transient( $cache_key, $terms, self::CACHE_TTL );

		return $terms;
	}

	/**
	 * Whether a term may be shown to visitors.
	 *
	 * @param string               $term    Search term.
	 * @param array<string, mixed> $lists   Public list settings.
	 * @param array<int, string>   $blocked Blocked term patterns.
	 *
	 * @return bool
	 */
	private function is_publishable( string $term, array $lists, array $blocked ): bool {
		if ( TermFilter::looks_like_url_or_email( $term ) || TermFilter::matches_any( $term, $blocked ) ) {
			return false;
		}

		if ( 'approved' === $lists['mode'] ) {
			return TermFilter::matches_any( $term, (array) $lists['approved_terms'] );
		}

		return true;
	}
}
