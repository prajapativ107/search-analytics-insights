<?php
/**
 * Suggests fixes for searches that find nothing.
 *
 * @package VPLens
 */

namespace VPLens\Fixes;

use VPLens\Admin\Settings;
use VPLens\Database\Repository\SearchRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Finds pages, products, categories and working searches close to a term.
 */
final class FixSuggester {
	private const MAX_WORDS       = 5;
	private const MIN_WORD_LENGTH = 2;
	private const MIN_SIMILARITY  = 65;
	private const PER_WORD        = 10;
	private const MAX_CHECKED     = 15;

	private SearchRepository $searches;
	private Settings $settings;
	private FixRepository $fixes;

	/**
	 * Constructor.
	 *
	 * @param SearchRepository $searches Recorded searches.
	 * @param Settings         $settings Settings.
	 * @param FixRepository    $fixes    Saved fixes.
	 */
	public function __construct( SearchRepository $searches, Settings $settings, FixRepository $fixes ) {
		$this->searches = $searches;
		$this->settings = $settings;
		$this->fixes    = $fixes;
	}

	/**
	 * Find places to send visitors.
	 *
	 * The full text ranks first, then the places that match the most words.
	 * Similar searches that work are tried too, so "kurti" finds "kurta".
	 *
	 * @param string $text  Search term, or what the owner typed.
	 * @param int    $limit Maximum suggestions.
	 *
	 * @return array<int, array{type: string, target_id: int, label: string, kind: string, url: string}>
	 */
	public function targets( string $text, int $limit = 8 ): array {
		$text  = FixRepository::key( $text );
		$words = $this->words( $text );
		$found = array();

		if ( '' === $text ) {
			return array();
		}

		foreach ( array_unique( array_merge( array( $text ), $words, $this->searches( $text, 2 ) ) ) as $needle ) {
			$weight = $needle === $text ? self::MAX_WORDS + 1 : 1;

			foreach ( $this->matches( (string) $needle ) as $match ) {
				$id = $match['type'] . ':' . $match['target_id'];

				$found[ $id ]           = $found[ $id ] ?? array_merge( $match, array( 'score' => 0 ) );
				$found[ $id ]['score'] += $weight;
			}
		}

		uasort(
			$found,
			static function ( array $left, array $right ): int {
				return $right['score'] <=> $left['score'];
			}
		);

		$targets = array();

		foreach ( $found as $match ) {
			$details = FixService::describe( $match );

			if ( null === $details ) {
				continue;
			}

			unset( $details['replacement'] );
			$targets[] = $details;

			if ( count( $targets ) >= $limit ) {
				break;
			}
		}

		return $targets;
	}

	/**
	 * Find recorded searches that work and are spelled like this one.
	 *
	 * A recorded result count is not enough: a search answered by a fix is
	 * recorded with results, and keeps them after the fix is removed. So a
	 * search with a fix of its own is skipped, and the others must find
	 * content now. The most similar are checked first, up to MAX_CHECKED.
	 *
	 * @param string $text  Search term.
	 * @param int    $limit Maximum suggestions.
	 *
	 * @return array<int, string>
	 */
	public function searches( string $text, int $limit = 5 ): array {
		$text   = FixRepository::key( $text );
		$scores = array();

		if ( '' === $text ) {
			return array();
		}

		$fixed = array_flip( array_column( $this->fixes->all(), 'term' ) );

		foreach ( $this->searches->get_public_terms( null, 1, 500 ) as $row ) {
			$candidate = FixRepository::key( $row['search_term'] );

			if ( '' === $candidate || $candidate === $text || isset( $fixed[ $candidate ] ) ) {
				continue;
			}

			$percent = $this->similarity( $text, $candidate );

			if ( $percent >= self::MIN_SIMILARITY ) {
				$scores[ $candidate ] = $percent;
			}
		}

		arsort( $scores );

		$found      = array();
		$post_types = $this->post_types();

		// PHP turns numeric keys into integers, so cast them back.
		foreach ( array_slice( array_map( 'strval', array_keys( $scores ) ), 0, self::MAX_CHECKED ) as $candidate ) {
			if ( count( $found ) >= $limit ) {
				break;
			}

			$content = $this->searches->search_content( $candidate, $post_types, 1, false );

			if ( $content['total'] > 0 ) {
				$found[] = $candidate;
			}
		}

		return $found;
	}

	/**
	 * Compare two terms, as a whole and word by word.
	 *
	 * Word by word, every word of the candidate must be close to a word of the
	 * text, so "blue kurti" is close to "kurta" but not to "blue jeans".
	 *
	 * @param string $text      Normalized text.
	 * @param string $candidate Normalized candidate.
	 *
	 * @return float Percentage.
	 */
	private function similarity( string $text, string $candidate ): float {
		similar_text( $text, $candidate, $whole );

		$weakest = 100.0;

		foreach ( explode( ' ', $candidate ) as $candidate_word ) {
			$best = 0.0;

			foreach ( $this->words( $text ) as $word ) {
				similar_text( $word, $candidate_word, $percent );
				$best = max( $best, $percent );
			}

			$weakest = min( $weakest, $best );
		}

		return max( $whole, $weakest );
	}

	/**
	 * Find content and categories that match one piece of text.
	 *
	 * @param string $needle Text.
	 *
	 * @return array<int, array{type: string, target_id: int, replacement: string}>
	 */
	private function matches( string $needle ): array {
		$post_types = $this->post_types();
		$taxonomies = array( 'category', 'post_tag' );

		if ( class_exists( 'WooCommerce' ) ) {
			$taxonomies = array( 'product_cat', 'product_tag', 'category', 'post_tag' );
		}

		$matches = array();
		$terms   = get_terms(
			array(
				'taxonomy'   => array_filter( $taxonomies, 'taxonomy_exists' ),
				'name__like' => $needle,
				'hide_empty' => true,
				'number'     => self::PER_WORD,
				'orderby'    => 'count',
				'order'      => 'DESC',
				'fields'     => 'ids',
			)
		);

		foreach ( is_array( $terms ) ? $terms : array() as $term_id ) {
			$matches[] = array(
				'type'        => FixRepository::TYPE_TERM,
				'target_id'   => (int) $term_id,
				'replacement' => '',
			);
		}

		$content = $this->searches->search_content( $needle, $post_types, self::PER_WORD, false );

		foreach ( $content['items'] as $item ) {
			$matches[] = array(
				'type'        => FixRepository::TYPE_POST,
				'target_id'   => (int) $item['id'],
				'replacement' => '',
			);
		}

		return $matches;
	}

	/**
	 * Get the post types to look in: the searchable ones, and products when
	 * WooCommerce is active.
	 *
	 * @return array<int, string>
	 */
	private function post_types(): array {
		$post_types = $this->settings->get_searchable_post_types();

		if ( class_exists( 'WooCommerce' ) ) {
			$post_types[] = 'product';
		}

		return array_values( array_unique( $post_types ) );
	}

	/**
	 * Split a term into the words worth searching for.
	 *
	 * @param string $text Normalized text.
	 *
	 * @return array<int, string>
	 */
	private function words( string $text ): array {
		$words = array_filter(
			explode( ' ', $text ),
			static function ( string $word ): bool {
				return mb_strlen( $word ) >= self::MIN_WORD_LENGTH;
			}
		);

		return array_slice( array_values( $words ), 0, self::MAX_WORDS );
	}
}
