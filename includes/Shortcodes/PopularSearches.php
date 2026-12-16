<?php
/**
 * Popular searches shortcode.
 *
 * @package VPLens
 */

namespace VPLens\Shortcodes;

use VPLens\Analytics\Service\PublicTermsService;
use VPLens\Core\Constants;

defined( 'ABSPATH' ) || exit;

/**
 * Renders a list of the most searched terms.
 */
final class PopularSearches {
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
				'limit'      => 5,
				'title'      => __( 'Popular Searches', 'search-analytics-insights' ),
				'show_count' => 'false',
			),
			$attributes,
			'searchlens_popular'
		);

		$limit      = max( 1, min( 50, absint( $attributes['limit'] ) ) );
		$title      = sanitize_text_field( (string) $attributes['title'] );
		$show_count = filter_var( $attributes['show_count'], FILTER_VALIDATE_BOOLEAN );
		$searches   = $this->terms->get_popular( $limit );

		ob_start();
		?>
		<div class="vplens-shortcode vplens-popular-searches">
			<?php if ( '' !== $title ) : ?>
				<h2 class="vplens-shortcode-title"><?php echo esc_html( $title ); ?></h2>
			<?php endif; ?>

			<?php if ( empty( $searches ) ) : ?>
				<p><?php esc_html_e( 'No popular searches found yet.', 'search-analytics-insights' ); ?></p>
			<?php else : ?>
				<ul class="vplens-popular-searches-list">
					<?php foreach ( $searches as $row ) : ?>
						<?php
						$term  = isset( $row['search_term'] ) ? (string) $row['search_term'] : '';
						$count = isset( $row['search_count'] ) ? absint( $row['search_count'] ) : 0;
						// The marker keeps this search from counting toward the list again.
						$search = add_query_arg(
							array(
								's'                   => rawurlencode( $term ),
								Constants::LIST_PARAM => 'popular',
							),
							home_url( '/' )
						);
						?>
						<li class="vplens-popular-searches-item">
							<a href="<?php echo esc_url( $search ); ?>"><?php echo esc_html( $term ); ?></a>
							<?php if ( $show_count ) : ?>
								<span class="vplens-search-count">
									<?php
									echo esc_html(
										sprintf(
										/* translators: %d: search count */
											_n( '%d search', '%d searches', $count, 'search-analytics-insights' ),
											$count
										)
									);
									?>
								</span>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<?php

		return (string) ob_get_clean();
	}
}