<?php
/**
 * AJAX search service.
 *
 * @package VPLens
 */

namespace VPLens\Ajax;

use VPLens\Admin\Settings;
use VPLens\Database\Repository\SearchRepository;
use VPLens\Fixes\FixRepository;
use VPLens\Fixes\FixService;

defined( 'ABSPATH' ) || exit;

/**
 * Provides live search results for published posts and pages.
 */
final class SearchService {
	private SearchRepository $repository;
	private Settings $settings;
	private FixService $fixes;

	/**
	 * Constructor.
	 *
	 * @param SearchRepository $repository Search repository instance.
	 * @param Settings         $settings   Post type settings instance.
	 * @param FixService       $fixes      Search fixes.
	 */
	public function __construct( SearchRepository $repository, Settings $settings, FixService $fixes ) {
		$this->repository = $repository;
		$this->settings   = $settings;
		$this->fixes      = $fixes;
	}

	/**
	 * Search published content, or apply the saved fix when nothing is found.
	 *
	 * @param string $search_term Search term.
	 * @param int    $limit Result limit.
	 *
	 * @return array{items: array<int, array<string, mixed>>, total: int, matched_post_types: array<int, string>, notice: string}
	 */
	public function search( string $search_term, int $limit = 10 ): array {
		$results = $this->find_content( $search_term, $limit );
		$fix     = 0 === $results['total'] ? $this->fixes->find( $search_term ) : null;

		if ( null !== $fix ) {
			$fixed = $this->apply_fix( $fix, $limit );

			if ( $fixed['total'] > 0 ) {
				return array_merge(
					$fixed,
					array(
						'notice' => FixRepository::TYPE_SEARCH === $fix['type']
							/* translators: 1: search the visitor typed, 2: search that is shown instead. */
							? sprintf( __( 'No results for “%1$s”. Showing results for “%2$s”.', 'search-analytics-insights' ), sanitize_text_field( $search_term ), $fix['replacement'] )
							: '',
					)
				);
			}
		}

		return array_merge( $results, array( 'notice' => '' ) );
	}

	/**
	 * Get the results a fix shows.
	 *
	 * @param array{type: string, target_id: int, replacement: string, label: string, kind: string, url: string} $fix   Fix.
	 * @param int                                                                                                $limit Result limit.
	 *
	 * @return array{items: array<int, array<string, mixed>>, total: int, matched_post_types: array<int, string>}
	 */
	private function apply_fix( array $fix, int $limit ): array {
		if ( FixRepository::TYPE_SEARCH === $fix['type'] ) {
			return $this->find_content( $fix['replacement'], $limit );
		}

		if ( FixRepository::TYPE_POST === $fix['type'] ) {
			$thumbnail = $this->settings->get_show_featured_images() ? get_the_post_thumbnail_url( $fix['target_id'], 'thumbnail' ) : '';
			$item      = array(
				'id'             => $fix['target_id'],
				'title'          => $fix['label'],
				'url'            => $fix['url'],
				'featured_image' => false === $thumbnail ? '' : (string) $thumbnail,
				'post_type'      => (string) get_post_type( $fix['target_id'] ),
			);

			return array(
				'items'              => array( $this->format_item( $item ) ),
				'total'              => 1,
				'matched_post_types' => array( $item['post_type'] ),
			);
		}

		// A category is not a post, so it has no ID that a click could be stored with.
		return array(
			'items'              => array(
				array(
					'id'              => 0,
					'title'           => $fix['label'],
					'url'             => esc_url_raw( $fix['url'] ),
					'featured_image'  => '',
					'post_type'       => '',
					'post_type_label' => $fix['kind'],
				),
			),
			'total'              => 1,
			'matched_post_types' => array(),
		);
	}

	/**
	 * Search published content.
	 *
	 * @param string $search_term Search term.
	 * @param int    $limit Result limit.
	 *
	 * @return array{items: array<int, array<string, mixed>>, total: int, matched_post_types: array<int, string>}
	 */
	private function find_content( string $search_term, int $limit ): array {
		$search_term = sanitize_text_field( $search_term );
		$limit       = max( 1, min( \VPLens\Core\Constants::MAX_LIVE_RESULTS, absint( $limit ) ) );

		$term_length = function_exists( 'mb_strlen' ) ? mb_strlen( $search_term ) : strlen( $search_term );

		if ( $term_length < $this->settings->get_minimum_characters() ) {
			return array(
				'items'              => array(),
				'total'              => 0,
				'matched_post_types' => array(),
			);
		}

		$wc_settings = $this->settings->get_woocommerce_settings();
		$post_types  = $this->settings->get_searchable_post_types();
		if ( class_exists( 'WooCommerce' ) && ! empty( $wc_settings['enabled'] ) ) {
			if ( ! in_array( 'product', $post_types, true ) ) {
				$post_types[] = 'product';
			}
		}

		$results            = $this->repository->search_content( $search_term, $post_types, $limit, $this->settings->get_show_featured_images() );
		$matched_post_types = array_values(
			array_unique(
				array_filter(
					array_map(
						static function ( array $item ): string {
							return isset( $item['post_type'] ) ? sanitize_key( (string) $item['post_type'] ) : '';
						},
						isset( $results['items'] ) && is_array( $results['items'] ) ? $results['items'] : array()
					),
					static function ( string $post_type ): bool {
						return '' !== $post_type;
					}
				)
			)
		);

		$items = array();

		foreach ( isset( $results['items'] ) && is_array( $results['items'] ) ? $results['items'] : array() as $item ) {
			$items[] = $this->format_item( $item );
		}

		return array(
			'items'              => $items,
			'total'              => isset( $results['total'] ) ? absint( $results['total'] ) : 0,
			'matched_post_types' => $matched_post_types,
		);
	}

	/**
	 * Prepare one result for the browser, with product details when it is a product.
	 *
	 * @param array<string, mixed> $item Result from the repository.
	 *
	 * @return array<string, mixed>
	 */
	private function format_item( array $item ): array {
		$wc_settings  = $this->settings->get_woocommerce_settings();
		$product_data = array();

		if ( 'product' === $item['post_type'] && class_exists( 'WooCommerce' ) ) {
			$product = wc_get_product( $item['id'] );
			if ( $product ) {
				if ( ! empty( $wc_settings['show_price'] ) ) {
					$product_data['price_html'] = $product->get_price_html();
				}
				if ( ! empty( $wc_settings['show_sku'] ) ) {
					$product_data['sku'] = $product->get_sku();
				}
				if ( ! empty( $wc_settings['show_stock'] ) ) {
					$product_data['stock_status'] = $product->get_stock_status(); // instock or outofstock
				}
				if ( ! empty( $wc_settings['show_sale_badge'] ) ) {
					$product_data['is_on_sale'] = $product->is_on_sale();
				}
				if ( ! empty( $wc_settings['show_featured_badge'] ) ) {
					$product_data['is_featured'] = $product->is_featured();
				}

				// Product categories name list
				$cats = wp_get_post_terms( $item['id'], 'product_cat', array( 'fields' => 'names' ) );
				if ( ! empty( $cats ) && ! is_wp_error( $cats ) ) {
					$product_data['category'] = implode( ', ', $cats );
				}
			}
		}

		return array_merge(
			array(
				'id'              => isset( $item['id'] ) ? absint( $item['id'] ) : 0,
				'title'           => isset( $item['title'] ) ? sanitize_text_field( (string) $item['title'] ) : '',
				'url'             => isset( $item['url'] ) ? esc_url_raw( (string) $item['url'] ) : '',
				'featured_image'  => isset( $item['featured_image'] ) ? esc_url_raw( (string) $item['featured_image'] ) : '',
				'post_type'       => isset( $item['post_type'] ) ? sanitize_key( (string) $item['post_type'] ) : '',
				'post_type_label' => isset( $item['post_type'] ) ? $this->get_post_type_label( (string) $item['post_type'] ) : '',
			),
			$product_data
		);
	}

	/**
	 * Get the minimum search length.
	 *
	 * @return int
	 */
	public function get_minimum_characters(): int {
		return $this->settings->get_minimum_characters();
	}

	/**
	 * Get the configured maximum results.
	 *
	 * @return int
	 */
	public function get_max_results(): int {
		return $this->settings->get_max_results();
	}

	/**
	 * Get a readable post type label.
	 *
	 * @param string $post_type Post type slug.
	 *
	 * @return string
	 */
	private function get_post_type_label( string $post_type ): string {
		$post_type_object = get_post_type_object( $post_type );

		if ( $post_type_object instanceof \WP_Post_Type && ! empty( $post_type_object->labels->singular_name ) ) {
			return sanitize_text_field( (string) $post_type_object->labels->singular_name );
		}

		return sanitize_text_field( $post_type );
	}

	/**
	 * Determine whether AJAX search is enabled.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return $this->settings->is_ajax_search_enabled();
	}
}
