<?php
/**
 * Trending searches shortcode.
 *
 * @package VPLens
 */

namespace VPLens\Shortcodes;

use VPLens\Analytics\Service\PublicTermsService;
use VPLens\Core\Constants;

defined( 'ABSPATH' ) || exit;

/**
 * Renders trending searches from the last 7 days.
 */
final class TrendingSearches {
	private PublicTermsService $terms;

	/**
	 * Constructor.
	 *
	 * @param PublicTermsService $terms Moderated public terms.
	 */
	public function __construct( PublicTermsService $terms ) {
		$this->terms = $terms;
	}

	/**
	 * Render the shortcode output.
	 *
	 * @param array<string, mixed> $attributes Shortcode attributes.
	 *
	 * @return string
	 */
	public function render( array $attributes = array() ): string {
		$attributes = shortcode_atts(
			array(
				'limit' => 5,
				'title' => __( 'Trending Searches', 'search-analytics-insights' ),
			),
			$attributes,
			'searchlens_trending'
		);

		$limit    = max( 1, min( 50, absint( $attributes['limit'] ) ) );
		$title    = sanitize_text_field( (string) $attributes['title'] );
		$searches = $this->terms->get_trending( $limit );

		ob_start();
		?>
		<div class="vplens-shortcode vplens-trending-searches">
			<?php if ( '' !== $title ) : ?>
				<h2 class="vplens-shortcode-title"><?php echo esc_html( $title ); ?></h2>
			<?php endif; ?>

			<?php if ( empty( $searches ) ) : ?>
				<p><?php esc_html_e( 'No trending searches found for the last 7 days.', 'search-analytics-insights' ); ?></p>
			<?php else : ?>
				<ul class="vplens-trending-searches-list">
					<?php foreach ( $searches as $row ) : ?>
						<?php
						$term = isset( $row['search_term'] ) ? (string) $row['search_term'] : '';
						// The marker keeps this search from counting toward the list again.
						$search = add_query_arg(
							array(
								's'                   => rawurlencode( $term ),
								Constants::LIST_PARAM => 'trending',
							),
							home_url( '/' )
						);
						?>
						<li class="vplens-trending-searches-item">
							<a href="<?php echo esc_url( $search ); ?>"><?php echo esc_html( $term ); ?></a>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<?php

		return (string) ob_get_clean();
	}
}