<?php
/**
 * Applies search fixes.
 *
 * @package VPLens
 */

namespace VPLens\Fixes;

use VPLens\Core\Constants;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a search that finds nothing into a useful page.
 *
 * A fix applies only while the search finds nothing. When matching content is
 * published later, visitors see the real results again.
 */
final class FixService {
	private FixRepository $repository;

	/**
	 * Resolved fix for the main query: false until it has been worked out.
	 *
	 * @var array{url: string, count: int}|null|false
	 */
	private $main_query_fix = false;

	/**
	 * Constructor.
	 *
	 * @param FixRepository $repository Fix storage.
	 */
	public function __construct( FixRepository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Register hooks.
	 *
	 * The tracker records the search on `wp`, before this redirects.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ), 5 );
	}

	/**
	 * Send the visitor to the fix for the current search.
	 *
	 * @return void
	 */
	public function maybe_redirect(): void {
		$fix = $this->get_main_query_fix();

		if ( null === $fix ) {
			return;
		}

		// Temporary and uncached: the owner can change or remove the fix.
		nocache_headers();

		if ( wp_safe_redirect( $fix['url'], 302, 'SearchLens' ) ) {
			exit;
		}
	}

	/**
	 * Get where the current results page should send the visitor.
	 *
	 * @return array{url: string, count: int}|null Null when no fix applies.
	 */
	public function get_main_query_fix(): ?array {
		if ( false === $this->main_query_fix ) {
			$this->main_query_fix = $this->resolve_main_query();
		}

		return $this->main_query_fix;
	}

	/**
	 * Whether this results page was opened by a replacement search.
	 *
	 * The search the visitor typed is already recorded, so this page load must
	 * not be recorded as another search.
	 *
	 * @return bool
	 */
	public function is_replacement_page(): bool {
		$original = self::original_term();

		if ( '' === $original ) {
			return false;
		}

		$fix = $this->repository->get( $original );

		return null !== $fix
			&& FixRepository::TYPE_SEARCH === $fix['type']
			&& FixRepository::key( get_search_query( false ) ) === $fix['replacement'];
	}

	/**
	 * Get a usable fix for a search term.
	 *
	 * @param string $term Search term.
	 *
	 * @return array{type: string, target_id: int, replacement: string, label: string, kind: string, url: string}|null
	 *         Null when there is no fix, or its target is gone or not public.
	 */
	public function find( string $term ): ?array {
		$fix = $this->repository->get( $term );

		return null === $fix ? null : self::describe( $fix );
	}

	/**
	 * Add the label and link of a fix's target.
	 *
	 * @param array{type: string, target_id: int, replacement: string} $fix Fix.
	 *
	 * @return array{type: string, target_id: int, replacement: string, label: string, kind: string, url: string}|null
	 *         Null when the target is gone or not public.
	 */
	public static function describe( array $fix ): ?array {
		$details = array(
			'type'        => $fix['type'],
			'target_id'   => (int) $fix['target_id'],
			'replacement' => (string) $fix['replacement'],
			'label'       => (string) $fix['replacement'],
			'kind'        => __( 'Search', 'search-analytics-insights' ),
			'url'         => '',
		);

		if ( FixRepository::TYPE_SEARCH === $fix['type'] ) {
			$details['url'] = get_search_link( $fix['replacement'] );

			return '' === $details['replacement'] ? null : $details;
		}

		if ( FixRepository::TYPE_POST === $fix['type'] ) {
			$post = get_post( $details['target_id'] );

			if ( ! $post instanceof \WP_Post || ! is_post_publicly_viewable( $post ) ) {
				return null;
			}

			$type             = get_post_type_object( $post->post_type );
			$details['label'] = wp_strip_all_tags( html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ) );
			$details['kind']  = $type instanceof \WP_Post_Type ? (string) $type->labels->singular_name : $post->post_type;
			$details['url']   = (string) get_permalink( $post );

			return '' === $details['url'] ? null : $details;
		}

		if ( FixRepository::TYPE_TERM === $fix['type'] ) {
			$term = get_term( $details['target_id'] );

			if ( ! $term instanceof \WP_Term || ! is_taxonomy_viewable( $term->taxonomy ) ) {
				return null;
			}

			$link     = get_term_link( $term );
			$taxonomy = get_taxonomy( $term->taxonomy );

			if ( is_wp_error( $link ) ) {
				return null;
			}

			$details['label'] = wp_strip_all_tags( html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) );
			$details['kind']  = $taxonomy instanceof \WP_Taxonomy ? (string) $taxonomy->labels->singular_name : $term->taxonomy;
			$details['url']   = $link;

			return $details;
		}

		return null;
	}

	/**
	 * Work out the fix for the main query.
	 *
	 * @return array{url: string, count: int}|null
	 */
	private function resolve_main_query(): ?array {
		global $wp_query;

		if ( is_admin() || ! $wp_query instanceof \WP_Query || ! $wp_query->is_search() || is_feed() || is_paged() || is_embed() || is_customize_preview() ) {
			return null;
		}

		if ( $wp_query->have_posts() || (int) $wp_query->found_posts > 0 || '' !== self::original_term() ) {
			return null;
		}

		$term = get_search_query( false );
		$fix  = $this->find( $term );

		if ( null === $fix ) {
			return null;
		}

		if ( FixRepository::TYPE_SEARCH !== $fix['type'] ) {
			// Without this, a link WordPress does not trust would become wp-admin.
			$url = wp_validate_redirect( $fix['url'], '' );

			return '' === $url ? null : array(
				'url'   => $url,
				'count' => 1,
			);
		}

		$count = $this->count_replacement_results( $wp_query, $fix['replacement'] );

		if ( $count < 1 ) {
			return null;
		}

		// Keep what the search was limited to, such as post_type=product.
		$args = array_filter(
			array_diff_key( $wp_query->query, array( 's' => '' ) ),
			static function ( $value ): bool {
				return is_scalar( $value ) && '' !== (string) $value;
			}
		);

		$args['s']                           = $fix['replacement'];
		$args[ Constants::FIXED_FROM_PARAM ] = FixRepository::key( $term );

		return array(
			'url'   => add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $args ) ), home_url( '/' ) ),
			'count' => $count,
		);
	}

	/**
	 * Count the results the same page would show for the replacement.
	 *
	 * @param \WP_Query $query       Query that found nothing.
	 * @param string    $replacement Replacement search.
	 *
	 * @return int
	 */
	private function count_replacement_results( \WP_Query $query, string $replacement ): int {
		$search = new \WP_Query(
			array_merge(
				$query->query_vars,
				array(
					's'                      => $replacement,
					'fields'                 => 'ids',
					'posts_per_page'         => 1,
					'no_found_rows'          => false,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			)
		);

		return (int) $search->found_posts;
	}

	/**
	 * Get the search this page replaces, when it was opened by a fix.
	 *
	 * @return string
	 */
	private static function original_term(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only context on a public results page; sanitized by key().
		$raw = isset( $_GET[ Constants::FIXED_FROM_PARAM ] ) ? wp_unslash( $_GET[ Constants::FIXED_FROM_PARAM ] ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		return is_string( $raw ) ? FixRepository::key( $raw ) : '';
	}
}
