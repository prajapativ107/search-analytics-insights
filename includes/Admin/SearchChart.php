<?php
/**
 * Searches-over-time chart for the admin reports.
 *
 * @package VPLens
 */

namespace VPLens\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the daily (or monthly) buckets and prints the chart container.
 *
 * The SVG is drawn by assets/js/admin.js at the container's real width, so
 * text and marks keep their pixel sizes. The legend and the data table are
 * printed here, so every value is available without JavaScript.
 */
final class SearchChart {
	/**
	 * Ranges longer than this many days are shown per month.
	 */
	public const MAX_DAILY_BUCKETS = 120;

	/**
	 * Group daily counts into chart buckets, filling days without searches.
	 *
	 * @param array<int, array{search_date: string, search_count: int, no_result_count: int}> $daily Daily counts in site time.
	 * @param DateRange                                                                       $range Report range.
	 *
	 * @return array{unit: string, buckets: array<int, array{key: string, label: string, title: string, total: int, zero: int}>}
	 */
	public static function build_buckets( array $daily, DateRange $range ): array {
		$by_date = array();
		foreach ( $daily as $row ) {
			$by_date[ (string) $row['search_date'] ] = $row;
		}

		$timezone = wp_timezone();
		$today    = new \DateTimeImmutable( 'today', $timezone );
		$start    = '' !== $range->date_from() ? $range->date_from() : (string) ( array_key_first( $by_date ) ?? '' );
		$end      = '' !== $range->date_to() ? $range->date_to() : $today->format( 'Y-m-d' );

		if ( '' === $start || empty( $by_date ) ) {
			return array(
				'unit'    => 'day',
				'buckets' => array(),
			);
		}

		$first = \DateTimeImmutable::createFromFormat( '!Y-m-d', $start, $timezone );
		$last  = \DateTimeImmutable::createFromFormat( '!Y-m-d', $end, $timezone );

		if ( false === $first || false === $last ) {
			return array(
				'unit'    => 'day',
				'buckets' => array(),
			);
		}

		if ( $last < $first ) {
			$last = $first;
		}

		// A custom start date long before the first search would only add empty months.
		$first_data = ! empty( $by_date ) ? \DateTimeImmutable::createFromFormat( '!Y-m-d', (string) array_key_first( $by_date ), $timezone ) : false;
		if ( false !== $first_data && $first < $first_data && (int) $first->diff( $last )->days > 3660 ) {
			$first = $first_data;
		}

		$days = (int) $first->diff( $last )->days + 1;
		$unit = $days > self::MAX_DAILY_BUCKETS ? 'month' : 'day';

		$day_label   = _x( 'M j', 'chart axis date format', 'search-analytics-insights' );
		$day_title   = (string) get_option( 'date_format', 'F j, Y' );
		$month_label = _x( 'M Y', 'chart axis month format', 'search-analytics-insights' );
		$month_title = _x( 'F Y', 'chart tooltip month format', 'search-analytics-insights' );

		$buckets = array();
		$cursor  = 'month' === $unit ? $first->modify( 'first day of this month' ) : $first;

		while ( $cursor <= $last ) {
			$noon = $cursor->setTime( 12, 0 )->getTimestamp();

			if ( 'month' === $unit ) {
				$key  = $cursor->format( 'Y-m' );
				$next = $cursor->modify( 'first day of next month' );
			} else {
				$key  = $cursor->format( 'Y-m-d' );
				$next = $cursor->modify( '+1 day' );
			}

			$buckets[ $key ] = array(
				'key'   => $key,
				'label' => (string) wp_date( 'month' === $unit ? $month_label : $day_label, $noon ),
				'title' => (string) wp_date( 'month' === $unit ? $month_title : $day_title, $noon ),
				'total' => 0,
				'zero'  => 0,
			);

			$cursor = $next;
		}

		foreach ( $by_date as $date => $row ) {
			$key = 'month' === $unit ? substr( $date, 0, 7 ) : $date;

			if ( isset( $buckets[ $key ] ) ) {
				$buckets[ $key ]['total'] += (int) $row['search_count'];
				$buckets[ $key ]['zero']  += (int) $row['no_result_count'];
			}
		}

		return array(
			'unit'    => $unit,
			'buckets' => array_values( $buckets ),
		);
	}

	/**
	 * Print the chart: legend, plot container and data table.
	 *
	 * @param array{unit: string, buckets: array<int, array{key: string, label: string, title: string, total: int, zero: int}>} $data     Output of build_buckets().
	 * @param string                                                                                                            $id_base Unique id prefix.
	 *
	 * @return void
	 */
	public static function render( array $data, string $id_base ): void {
		$buckets   = $data['buckets'];
		$is_month  = 'month' === $data['unit'];
		$has_data  = false;
		$plot_data = array();

		foreach ( $buckets as $bucket ) {
			if ( $bucket['total'] > 0 ) {
				$has_data = true;
			}

			$plot_data[] = array(
				'l' => $bucket['label'],
				't' => $bucket['title'],
				'n' => $bucket['total'],
				'z' => $bucket['zero'],
			);
		}

		$title_id = $id_base . '-title';
		$desc     = $is_month
			? __( 'Searches per month. Each column shows searches that found results stacked on searches with no results.', 'search-analytics-insights' )
			: __( 'Searches per day. Each column shows searches that found results stacked on searches with no results.', 'search-analytics-insights' );
		?>
		<figure class="vplens-chart" aria-labelledby="<?php echo esc_attr( $title_id ); ?>">
			<figcaption class="vplens-chart-header">
				<span id="<?php echo esc_attr( $title_id ); ?>" class="vplens-chart-title">
					<?php echo esc_html( $is_month ? __( 'Searches per month', 'search-analytics-insights' ) : __( 'Searches per day', 'search-analytics-insights' ) ); ?>
				</span>
				<span class="vplens-chart-legend">
					<span class="vplens-chart-legend-item"><span class="vplens-chart-swatch vplens-chart-swatch--found" aria-hidden="true"></span><?php esc_html_e( 'Found results', 'search-analytics-insights' ); ?></span>
					<span class="vplens-chart-legend-item"><span class="vplens-chart-swatch vplens-chart-swatch--zero" aria-hidden="true"></span><?php esc_html_e( 'No results', 'search-analytics-insights' ); ?></span>
				</span>
			</figcaption>

			<?php if ( ! $has_data ) : ?>
				<p class="vplens-chart-empty"><?php esc_html_e( 'No searches were recorded in this period.', 'search-analytics-insights' ); ?></p>
			<?php else : ?>
				<div
					class="vplens-chart-plot"
					data-vplens-chart="<?php echo esc_attr( (string) wp_json_encode( $plot_data ) ); ?>"
					data-label="<?php echo esc_attr( $desc . ' ' . __( 'Use the arrow keys to read each column.', 'search-analytics-insights' ) ); ?>"
				>
					<p class="description vplens-chart-nojs"><?php esc_html_e( 'The chart needs JavaScript. The same numbers are in the table below.', 'search-analytics-insights' ); ?></p>
				</div>

				<details class="vplens-chart-table">
					<summary><?php esc_html_e( 'Show as table', 'search-analytics-insights' ); ?></summary>
					<div class="vplens-chart-table-scroll">
						<table class="widefat striped">
							<thead>
								<tr>
									<th scope="col"><?php echo esc_html( $is_month ? __( 'Month', 'search-analytics-insights' ) : __( 'Date', 'search-analytics-insights' ) ); ?></th>
									<th scope="col" class="num"><?php esc_html_e( 'Searches', 'search-analytics-insights' ); ?></th>
									<th scope="col" class="num"><?php esc_html_e( 'Found results', 'search-analytics-insights' ); ?></th>
									<th scope="col" class="num"><?php esc_html_e( 'No results', 'search-analytics-insights' ); ?></th>
									<th scope="col" class="num"><?php esc_html_e( 'No-result share', 'search-analytics-insights' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( array_reverse( $buckets ) as $bucket ) : ?>
									<tr>
										<th scope="row"><?php echo esc_html( $bucket['title'] ); ?></th>
										<td class="num"><?php echo esc_html( number_format_i18n( $bucket['total'] ) ); ?></td>
										<td class="num"><?php echo esc_html( number_format_i18n( $bucket['total'] - $bucket['zero'] ) ); ?></td>
										<td class="num"><?php echo esc_html( number_format_i18n( $bucket['zero'] ) ); ?></td>
										<td class="num"><?php echo esc_html( $bucket['total'] > 0 ? number_format_i18n( $bucket['zero'] / $bucket['total'] * 100, 1 ) . '%' : '–' ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</details>
			<?php endif; ?>
		</figure>
		<?php
	}
}
