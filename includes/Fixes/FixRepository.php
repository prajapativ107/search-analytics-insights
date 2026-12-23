<?php
/**
 * Storage for search fixes.
 *
 * @package VPLens
 */

namespace VPLens\Fixes;

use VPLens\Core\Constants;
use VPLens\Database\Repository\SearchRepository;
use VPLens\Tracking\TermFilter;

defined( 'ABSPATH' ) || exit;

/**
 * Stores what to show visitors for a search that finds nothing.
 *
 * Fixes are kept in one option, which is not autoloaded: it is read only when a
 * search finds nothing and on the plugin's own screens.
 */
final class FixRepository {
	public const TYPE_POST   = 'post';
	public const TYPE_TERM   = 'term';
	public const TYPE_SEARCH = 'search';
	public const MAX_FIXES   = 500;

	/**
	 * Get every fix, sorted by search term.
	 *
	 * @return array<int, array{term: string, type: string, target_id: int, replacement: string}>
	 */
	public function all(): array {
		$fixes = array_values( $this->load() );

		usort(
			$fixes,
			static function ( array $left, array $right ): int {
				return strcasecmp( $left['term'], $right['term'] );
			}
		);

		return $fixes;
	}

	/**
	 * Get the fix for a search term.
	 *
	 * @param string $term Search term, in any case and spacing.
	 *
	 * @return array{term: string, type: string, target_id: int, replacement: string}|null
	 */
	public function get( string $term ): ?array {
		$key = self::key( $term );

		if ( '' === $key ) {
			return null;
		}

		return $this->load()[ $key ] ?? null;
	}

	/**
	 * Add or replace the fix for a search term.
	 *
	 * @param string $term        Search term.
	 * @param string $type        One of the TYPE_* constants.
	 * @param int    $target_id   Post or taxonomy term ID.
	 * @param string $replacement Replacement search, for TYPE_SEARCH.
	 *
	 * @return true|\WP_Error
	 */
	public function save( string $term, string $type, int $target_id = 0, string $replacement = '' ) {
		$key         = self::key( $term );
		$replacement = self::key( $replacement );

		if ( '' === $key ) {
			return new \WP_Error( 'vplens_fix_term', __( 'Enter the search term to fix.', 'search-analytics-insights' ), array( 'status' => 400 ) );
		}

		if ( self::TYPE_SEARCH === $type ) {
			if ( '' === $replacement ) {
				return new \WP_Error( 'vplens_fix_replacement', __( 'Enter the word to search for instead.', 'search-analytics-insights' ), array( 'status' => 400 ) );
			}

			if ( $replacement === $key ) {
				return new \WP_Error( 'vplens_fix_same', __( 'The new word is the same as the original search.', 'search-analytics-insights' ), array( 'status' => 400 ) );
			}

			$target_id = 0;
		} elseif ( in_array( $type, array( self::TYPE_POST, self::TYPE_TERM ), true ) && $target_id > 0 ) {
			$replacement = '';
		} else {
			return new \WP_Error( 'vplens_fix_target', __( 'Choose where to send visitors.', 'search-analytics-insights' ), array( 'status' => 400 ) );
		}

		$fixes = $this->load();

		if ( ! isset( $fixes[ $key ] ) && count( $fixes ) >= self::MAX_FIXES ) {
			return new \WP_Error(
				'vplens_fix_limit',
				/* translators: %d: maximum number of fixes. */
				sprintf( __( 'You can save up to %d fixes. Remove one you no longer need first.', 'search-analytics-insights' ), self::MAX_FIXES ),
				array( 'status' => 400 )
			);
		}

		$fixes[ $key ] = array(
			'term'        => $key,
			'type'        => $type,
			'target_id'   => $target_id,
			'replacement' => $replacement,
		);

		update_option( Constants::OPTION_FIXES, $fixes, false );
		// Popular and Trending lists leave out fixed terms: rebuild the cached ones.
		SearchRepository::bump_data_version();

		return true;
	}

	/**
	 * Remove the fix for a search term.
	 *
	 * @param string $term Search term.
	 *
	 * @return bool True when a fix was removed.
	 */
	public function delete( string $term ): bool {
		$key   = self::key( $term );
		$fixes = $this->load();

		if ( ! isset( $fixes[ $key ] ) ) {
			return false;
		}

		unset( $fixes[ $key ] );
		update_option( Constants::OPTION_FIXES, $fixes, false );
		SearchRepository::bump_data_version();

		return true;
	}

	/**
	 * Normalize a search term, so "Blue  Kurti" and "blue kurti" share a fix.
	 *
	 * @param string $term Search term.
	 *
	 * @return string
	 */
	public static function key( string $term ): string {
		return TermFilter::normalize( sanitize_text_field( $term ) );
	}

	/**
	 * Read the stored fixes, skipping anything malformed.
	 *
	 * @return array<string, array{term: string, type: string, target_id: int, replacement: string}>
	 */
	private function load(): array {
		$stored = get_option( Constants::OPTION_FIXES, array() );
		$fixes  = array();

		foreach ( is_array( $stored ) ? $stored : array() as $fix ) {
			if ( ! is_array( $fix ) || empty( $fix['type'] ) || ! isset( $fix['term'] ) || '' === (string) $fix['term'] ) {
				continue;
			}

			$fixes[ (string) $fix['term'] ] = array(
				'term'        => (string) $fix['term'],
				'type'        => (string) $fix['type'],
				'target_id'   => absint( $fix['target_id'] ?? 0 ),
				'replacement' => (string) ( $fix['replacement'] ?? '' ),
			);
		}

		return $fixes;
	}
}
