<?php
/**
 * Report date range: presets and custom dates, read from the URL.
 *
 * @package VPLens
 */

namespace VPLens\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the date range that scopes the dashboard and analytics reports.
 *
 * Dates are Y-m-d in the site's timezone. The repository converts them to
 * UTC boundaries.
 */
final class DateRange {
	public const DEFAULT_RANGE = '30d';
	public const ALL           = 'all';
	public const CUSTOM        = 'custom';

	/**
	 * Rolling presets and their length in days.
	 */
	private const PRESET_DAYS = array(
		'7d'  => 7,
		'30d' => 30,
		'90d' => 90,
	);

	private string $range;
	private string $date_from;
	private string $date_to;

	/**
	 * Constructor.
	 *
	 * @param string $range     Range key.
	 * @param string $date_from Start date (Y-m-d) or empty.
	 * @param string $date_to   End date (Y-m-d) or empty.
	 */
	private function __construct( string $range, string $date_from, string $date_to ) {
		$this->range     = $range;
		$this->date_from = $date_from;
		$this->date_to   = $date_to;
	}

	/**
	 * Read the range from the current request.
	 *
	 * A preset link carries only `range`. The filter form also sends the
	 * dates it showed: when they still match the preset, the preset is kept,
	 * so it keeps rolling forward; edited dates make the range custom. Old
	 * links with only `date_from`/`date_to` are treated as custom.
	 *
	 * @return self
	 */
	public static function from_request(): self {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only report filters.
		$range = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : '';
		$from  = isset( $_GET['date_from'] ) ? self::sanitize_date( sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) ) : '';
		$to    = isset( $_GET['date_to'] ) ? self::sanitize_date( sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return self::resolve( $range, $from, $to );
	}

	/**
	 * Resolve a range from raw parts.
	 *
	 * @param string $range Range key.
	 * @param string $from  Sanitized start date or empty.
	 * @param string $to    Sanitized end date or empty.
	 *
	 * @return self
	 */
	public static function resolve( string $range, string $from, string $to ): self {
		if ( self::is_preset( $range ) || self::ALL === $range ) {
			$preset = self::preset( $range );

			if ( ( '' === $from && '' === $to ) || ( $from === $preset->date_from && $to === $preset->date_to ) ) {
				return $preset;
			}

			$range = self::CUSTOM;
		}

		if ( self::CUSTOM !== $range ) {
			if ( '' === $from && '' === $to ) {
				return self::preset( self::DEFAULT_RANGE );
			}

			$range = self::CUSTOM;
		}

		if ( '' !== $from && '' !== $to && $from > $to ) {
			list( $from, $to ) = array( $to, $from );
		}

		return new self( self::CUSTOM, $from, $to );
	}

	/**
	 * Build a preset range ending today.
	 *
	 * @param string $range Preset key or "all".
	 *
	 * @return self
	 */
	public static function preset( string $range ): self {
		if ( ! self::is_preset( $range ) ) {
			return new self( self::ALL, '', '' );
		}

		$today = new \DateTimeImmutable( 'now', wp_timezone() );
		$start = $today->modify( '-' . ( self::PRESET_DAYS[ $range ] - 1 ) . ' days' );

		return new self( $range, $start->format( 'Y-m-d' ), $today->format( 'Y-m-d' ) );
	}

	/**
	 * Whether a key is a rolling preset.
	 *
	 * @param string $range Range key.
	 *
	 * @return bool
	 */
	public static function is_preset( string $range ): bool {
		return isset( self::PRESET_DAYS[ $range ] );
	}

	/**
	 * Validate a Y-m-d date.
	 *
	 * @param string $date Date string.
	 *
	 * @return string The date, or empty when it is not a real Y-m-d date.
	 */
	public static function sanitize_date( string $date ): string {
		$date = trim( $date );

		if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return '';
		}

		$parsed = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date );

		return ( false !== $parsed && $parsed->format( 'Y-m-d' ) === $date ) ? $date : '';
	}

	/**
	 * Preset links for the range bar.
	 *
	 * @return array<string, string> Range key => label.
	 */
	public static function choices(): array {
		return array(
			'7d'         => __( 'Last 7 days', 'search-analytics-insights' ),
			'30d'        => __( 'Last 30 days', 'search-analytics-insights' ),
			'90d'        => __( 'Last 90 days', 'search-analytics-insights' ),
			self::ALL    => __( 'All time', 'search-analytics-insights' ),
			self::CUSTOM => __( 'Custom range', 'search-analytics-insights' ),
		);
	}

	/**
	 * Range key.
	 *
	 * @return string
	 */
	public function key(): string {
		return $this->range;
	}

	/**
	 * Start date (Y-m-d) or empty for no lower bound.
	 *
	 * @return string
	 */
	public function date_from(): string {
		return $this->date_from;
	}

	/**
	 * End date (Y-m-d) or empty for no upper bound.
	 *
	 * @return string
	 */
	public function date_to(): string {
		return $this->date_to;
	}

	/**
	 * Query arguments that reproduce this range in a URL.
	 *
	 * @return array<string, string>
	 */
	public function query_args(): array {
		$args = array( 'range' => $this->range );

		if ( self::CUSTOM === $this->range ) {
			if ( '' !== $this->date_from ) {
				$args['date_from'] = $this->date_from;
			}
			if ( '' !== $this->date_to ) {
				$args['date_to'] = $this->date_to;
			}
		}

		return $args;
	}

	/**
	 * Human-readable description of the range, for headings.
	 *
	 * @return string
	 */
	public function describe(): string {
		$choices = self::choices();

		if ( self::CUSTOM !== $this->range ) {
			return $choices[ $this->range ] ?? $choices[ self::DEFAULT_RANGE ];
		}

		$format = (string) get_option( 'date_format', 'F j, Y' );
		$from   = '' !== $this->date_from ? self::format_local_date( $this->date_from, $format ) : '';
		$to     = '' !== $this->date_to ? self::format_local_date( $this->date_to, $format ) : '';

		if ( '' !== $from && '' !== $to ) {
			/* translators: 1: start date, 2: end date. */
			return sprintf( __( '%1$s – %2$s', 'search-analytics-insights' ), $from, $to );
		}

		if ( '' !== $from ) {
			/* translators: %s: start date. */
			return sprintf( __( 'Since %s', 'search-analytics-insights' ), $from );
		}

		if ( '' !== $to ) {
			/* translators: %s: end date. */
			return sprintf( __( 'Until %s', 'search-analytics-insights' ), $to );
		}

		return $choices[ self::ALL ];
	}

	/**
	 * Format a site-timezone Y-m-d date for display.
	 *
	 * @param string $date   Date (Y-m-d).
	 * @param string $format PHP date format.
	 *
	 * @return string
	 */
	public static function format_local_date( string $date, string $format ): string {
		$local = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );

		if ( false === $local ) {
			return $date;
		}

		return (string) wp_date( $format, $local->setTime( 12, 0 )->getTimestamp() );
	}

	/**
	 * Format a stored UTC DATETIME in the site's timezone.
	 *
	 * @param string $utc    UTC DATETIME from the database.
	 * @param string $format PHP date format; empty for the site's date and time formats.
	 *
	 * @return string
	 */
	public static function format_utc( string $utc, string $format = '' ): string {
		$timestamp = '' !== $utc ? strtotime( $utc . ' UTC' ) : false;

		if ( false === $timestamp ) {
			return $utc;
		}

		if ( '' === $format ) {
			$format = get_option( 'date_format', 'F j, Y' ) . ' ' . get_option( 'time_format', 'g:i a' );
		}

		return (string) wp_date( $format, $timestamp );
	}
}
