<?php
/**
 * Search repository.
 *
 * @package VPLens
 */

namespace VPLens\Database\Repository;

use VPLens\Core\Constants;

defined( 'ABSPATH' ) || exit;

/**
 * Handles all persistence and read queries for search events.
 */
final class SearchRepository {
	/**
	 * How long a search intent row can still be updated, in seconds.
	 */
	private const INTENT_WINDOW = 30 * MINUTE_IN_SECONDS;

	/**
	 * Save a search event as a new row.
	 *
	 * @param array<string, mixed> $event Search event data.
	 *
	 * @return int|false
	 */
	public function insert( array $event ) {
		global $wpdb;

		$data = $this->prepare_event( $event );

		if ( null === $data['query_id'] ) {
			unset( $data['query_id'] );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert( Constants::table_name(), $data, $this->event_formats( $data ) );

		if ( false === $inserted ) {
			return false;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Record one search intent.
	 *
	 * A visitor typing "n", "ni", "nike" in the live search sends the same query
	 * ID with each request, so the row is updated instead of a new row being
	 * added per keystroke. The row keeps the last term and result count. A
	 * native search submitted from the live search form updates the same row.
	 *
	 * Without a valid query ID this is the same as insert(). A query ID that
	 * belongs to another visitor, or to an intent older than 30 minutes, starts
	 * a new row instead, so a shared or bookmarked URL never changes old data.
	 *
	 * @param array<string, mixed> $event Search event data, with an optional `query_id`.
	 *
	 * @return int|false Row ID, or false on failure.
	 */
	public function record_search( array $event ) {
		global $wpdb;

		$query_id = $event['query_id'] ?? null;

		if ( ! Constants::is_valid_query_id( $query_id ) ) {
			unset( $event['query_id'] );
			return $this->insert( $event );
		}

		$data  = $this->prepare_event( $event );
		$table = Constants::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT id, user_id, session_id, searched_at FROM %i WHERE query_id = %s', $table, $query_id ), ARRAY_A );

		if ( is_array( $existing ) ) {
			if ( ! $this->can_update_intent( $existing, $data ) ) {
				$data['query_id'] = null;
				return $this->insert( $data );
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$updated = $wpdb->update(
				$table,
				array(
					'search_term'        => $data['search_term'],
					'search_term_hash'   => $data['search_term_hash'],
					'source'             => $data['source'],
					'matched_post_types' => $data['matched_post_types'],
					'result_count'       => $data['result_count'],
				),
				array( 'id' => (int) $existing['id'] ),
				array( '%s', '%s', '%s', '%s', '%d' ),
				array( '%d' )
			);

			return false === $updated ? false : (int) $existing['id'];
		}

		// Two requests for a new intent can arrive together. The unique key on
		// query_id turns the second insert into an update of the first row.
		// A missing user ID is sent as 0 and a missing session ID as '', and
		// NULLIF() stores both as NULL, so the query stays one fixed string.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic upsert on the plugin's own table; nothing to cache.
		$result = $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (search_term, search_term_hash, source, matched_post_types, searched_at, result_count, user_id, session_id, blog_id, page_title, page_url, referrer, page_type, query_id)
				VALUES (%s, %s, %s, %s, %s, %d, NULLIF(%d, 0), NULLIF(%s, \'\'), %d, %s, %s, %s, %s, %s)
				ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), search_term = %s, search_term_hash = %s, source = %s, matched_post_types = %s, result_count = %d',
				$table,
				$data['search_term'],
				$data['search_term_hash'],
				$data['source'],
				$data['matched_post_types'],
				$data['searched_at'],
				$data['result_count'],
				null === $data['user_id'] ? 0 : (int) $data['user_id'],
				null === $data['session_id'] ? '' : (string) $data['session_id'],
				$data['blog_id'],
				$data['page_title'],
				$data['page_url'],
				$data['referrer'],
				$data['page_type'],
				$query_id,
				$data['search_term'],
				$data['search_term_hash'],
				$data['source'],
				$data['matched_post_types'],
				$data['result_count']
			)
		);

		if ( false === $result ) {
			return false;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Check whether an existing intent row may be updated by this event.
	 *
	 * @param array<string, mixed> $existing Stored row: id, user_id, session_id, searched_at.
	 * @param array<string, mixed> $data     Prepared event.
	 *
	 * @return bool
	 */
	private function can_update_intent( array $existing, array $data ): bool {
		if ( (int) $existing['user_id'] !== (int) $data['user_id'] ) {
			return false;
		}

		$stored_session = (string) ( $existing['session_id'] ?? '' );
		$event_session  = (string) ( $data['session_id'] ?? '' );

		if ( '' !== $stored_session && '' !== $event_session && ! hash_equals( $stored_session, $event_session ) ) {
			return false;
		}

		$started = strtotime( (string) $existing['searched_at'] . ' UTC' );

		return false !== $started && ( time() - $started ) <= self::INTENT_WINDOW;
	}

	/**
	 * Sanitize a search event into column values.
	 *
	 * @param array<string, mixed> $event Raw event.
	 *
	 * @return array<string, mixed>
	 */
	private function prepare_event( array $event ): array {
		$data = array(
			'search_term'        => isset( $event['search_term'] ) ? sanitize_text_field( (string) $event['search_term'] ) : '',
			'search_term_hash'   => isset( $event['search_term_hash'] ) ? sanitize_text_field( (string) $event['search_term_hash'] ) : '',
			'source'             => isset( $event['source'] ) ? sanitize_text_field( (string) $event['source'] ) : Constants::SOURCE_WORDPRESS_SEARCH,
			'matched_post_types' => isset( $event['matched_post_types'] ) ? sanitize_text_field( (string) $event['matched_post_types'] ) : '',
			'searched_at'        => isset( $event['searched_at'] ) ? gmdate( 'Y-m-d H:i:s', (int) strtotime( (string) $event['searched_at'] ) ) : gmdate( 'Y-m-d H:i:s' ),
			'result_count'       => isset( $event['result_count'] ) ? absint( $event['result_count'] ) : 0,
			'user_id'            => isset( $event['user_id'] ) ? absint( $event['user_id'] ) : null,
			'session_id'         => isset( $event['session_id'] ) && '' !== (string) $event['session_id'] ? sanitize_text_field( (string) $event['session_id'] ) : null,
			'blog_id'            => isset( $event['blog_id'] ) ? absint( $event['blog_id'] ) : get_current_blog_id(),
			'page_title'         => isset( $event['page_title'] ) ? sanitize_text_field( (string) $event['page_title'] ) : '',
			'page_url'           => isset( $event['page_url'] ) ? esc_url_raw( (string) $event['page_url'] ) : '',
			'referrer'           => isset( $event['referrer'] ) ? esc_url_raw( (string) $event['referrer'] ) : '',
			'page_type'          => isset( $event['page_type'] ) ? sanitize_text_field( (string) $event['page_type'] ) : '',
			'query_id'           => Constants::is_valid_query_id( $event['query_id'] ?? null ) ? (string) $event['query_id'] : null,
		);

		if ( '' === $data['search_term_hash'] ) {
			$data['search_term_hash'] = self::hash_term( $data['search_term'] );
		}

		return $data;
	}

	/**
	 * Get the wpdb formats for prepared event columns.
	 *
	 * @param array<string, mixed> $data Prepared event.
	 *
	 * @return array<int, string>
	 */
	private function event_formats( array $data ): array {
		$integer_columns = array( 'result_count', 'user_id', 'blog_id' );
		$formats         = array();

		foreach ( array_keys( $data ) as $column ) {
			$formats[] = in_array( $column, $integer_columns, true ) ? '%d' : '%s';
		}

		return $formats;
	}

	/**
	 * Hash a search term the way it is stored, so case variants group together.
	 *
	 * @param string $term Search term.
	 *
	 * @return string
	 */
	public static function hash_term( string $term ): string {
		return hash( 'sha256', mb_strtolower( $term ) );
	}

	/**
	 * Get the aggregate summary for the current filters.
	 *
	 * @param array<string, mixed> $filters Query filters.
	 *
	 * @return array<string, int>
	 */
	public function get_summary( array $filters = array() ): array {
		global $wpdb;

		$where_data   = $this->build_where_conditions( $filters );
		$table        = Constants::table_name();
		$table_clicks = Constants::table_clicks_name();

		$sql    = 'SELECT COUNT(*) AS total_searches, COUNT(DISTINCT v.search_term_hash) AS unique_searches, SUM(CASE WHEN v.result_count = 0 THEN 1 ELSE 0 END) AS no_result_searches FROM %i AS v';
		$params = array( $table );

		if ( ! empty( $where_data['conditions'] ) ) {
			$sql   .= ' WHERE ' . implode( ' AND ', $where_data['conditions'] );
			$params = array_merge( $params, $where_data['params'] );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is safe because SQL structure is constructed dynamically using safe placeholders, and all parameters are prepared.
		$row = $wpdb->get_row( $wpdb->prepare( $sql, ...$params ), ARRAY_A );

		// 1. Total eligible searches (ajax source)
		$eligible_sql          = 'SELECT COUNT(*) FROM %i AS v';
		$eligible_conditions   = $where_data['conditions'];
		$eligible_conditions[] = "v.source = 'ajax_search'";
		$eligible_sql         .= ' WHERE ' . implode( ' AND ', $eligible_conditions );
		$eligible_params       = array_merge( array( $table ), $where_data['params'] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$total_eligible = (int) $wpdb->get_var( $wpdb->prepare( $eligible_sql, ...$eligible_params ) );

		// 2. Clicked searches count (unique search_id with at least one click)
		$clicked_sql    = 'SELECT COUNT(DISTINCT c.search_id) FROM %i AS c INNER JOIN %i AS v ON c.search_id = v.id';
		$clicked_params = array_merge( array( $table_clicks, $table ), $where_data['params'] );
		$clicked_sql   .= ' WHERE ' . implode( ' AND ', $eligible_conditions );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$clicked_searches = (int) $wpdb->get_var( $wpdb->prepare( $clicked_sql, ...$clicked_params ) );

		// 3. Raw clicks count
		$raw_clicks_sql    = 'SELECT COUNT(*) FROM %i AS c INNER JOIN %i AS v ON c.search_id = v.id';
		$raw_clicks_params = array_merge( array( $table_clicks, $table ), $where_data['params'] );
		if ( ! empty( $where_data['conditions'] ) ) {
			$raw_clicks_sql .= ' WHERE ' . implode( ' AND ', $where_data['conditions'] );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$total_clicks = (int) $wpdb->get_var( $wpdb->prepare( $raw_clicks_sql, ...$raw_clicks_params ) );

		$ctr = $total_eligible > 0 ? ( $clicked_searches / $total_eligible ) * 100 : 0.0;

		return array(
			'total_searches'     => isset( $row['total_searches'] ) ? (int) $row['total_searches'] : 0,
			'unique_searches'    => isset( $row['unique_searches'] ) ? (int) $row['unique_searches'] : 0,
			'no_result_searches' => isset( $row['no_result_searches'] ) ? (int) $row['no_result_searches'] : 0,
			'total_clicks'       => $total_clicks,
			'clicked_searches'   => $clicked_searches,
			'total_eligible'     => $total_eligible,
			'ctr'                => $ctr,
		);
	}

	/**
	 * Get aggregated search activity grouped by search term and user.
	 *
	 * @param array<string, mixed> $filters Query filters.
	 * @param int                  $page    Page number.
	 * @param int                  $per_page Items per page.
	 *
	 * @return array<string, mixed>
	 */
	public function get_aggregated_search_activity( array $filters = array(), int $page = 1, int $per_page = 20 ): array {
		global $wpdb;

		$page        = max( 1, absint( $page ) );
		$per_page    = max( 1, min( 100, absint( $per_page ) ) );
		$offset      = ( $page - 1 ) * $per_page;
		$where_data  = $this->build_where_conditions( $filters );
		$table       = Constants::table_name();
		$users_table = $wpdb->users;

		$query = 'SELECT grouped.search_term, grouped.search_count, grouped.last_searched, latest.result_count, latest.page_title, latest.page_url, latest.referrer, latest.page_type, u.display_name, u.user_login FROM ( SELECT v.search_term, v.user_id, COUNT(*) AS search_count, MAX(v.searched_at) AS last_searched, MAX(v.id) AS latest_id FROM %i AS v';

		$params = array( $table );
		if ( ! empty( $where_data['conditions'] ) ) {
			$query .= ' WHERE ' . implode( ' AND ', $where_data['conditions'] );
			$params = array_merge( $params, $where_data['params'] );
		}
		$query .= ' GROUP BY v.search_term, v.user_id ) AS grouped INNER JOIN %i AS latest ON latest.id = grouped.latest_id LEFT JOIN %i AS u ON latest.user_id = u.ID ORDER BY grouped.last_searched DESC, grouped.search_term ASC, u.display_name ASC, u.user_login ASC LIMIT %d OFFSET %d';

		$params[] = $table;
		$params[] = $users_table;
		$params[] = $per_page;
		$params[] = $offset;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is safe because SQL structure is constructed dynamically using safe placeholders, and all parameters are prepared.
		$results = $wpdb->get_results( $wpdb->prepare( $query, ...$params ), ARRAY_A );

		$count_query  = 'SELECT COUNT(*) FROM ( SELECT v.search_term, v.user_id FROM %i AS v';
		$count_params = array( $table );
		if ( ! empty( $where_data['conditions'] ) ) {
			$count_query .= ' WHERE ' . implode( ' AND ', $where_data['conditions'] );
			$count_params = array_merge( $count_params, $where_data['params'] );
		}
		$count_query .= ' GROUP BY v.search_term, v.user_id ) AS grouped_count';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is safe because SQL structure is constructed dynamically using safe placeholders, and all parameters are prepared.
		$total = (int) $wpdb->get_var( $wpdb->prepare( $count_query, ...$count_params ) );

		return array(
			'items' => is_array( $results ) ? $results : array(),
			'total' => $total,
		);
	}

	/**
	 * Get the most recent raw search activity.
	 *
	 * @param array<string, mixed> $filters Query filters.
	 * @param int                  $limit Result limit.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_recent_search_activity( array $filters = array(), int $limit = 20 ): array {
		global $wpdb;

		$limit       = max( 1, min( 100, absint( $limit ) ) );
		$where_data  = $this->build_where_conditions( $filters );
		$table       = Constants::table_name();
		$users_table = $wpdb->users;

		$sql = 'SELECT v.id, v.search_term, v.searched_at, v.source, v.matched_post_types, v.result_count, v.session_id, v.page_title, v.page_url, v.referrer, v.page_type, u.display_name, u.user_login FROM %i AS v LEFT JOIN %i AS u ON v.user_id = u.ID';

		$params = array( $table, $users_table );

		if ( ! empty( $where_data['conditions'] ) ) {
			$sql   .= ' WHERE ' . implode( ' AND ', $where_data['conditions'] );
			$params = array_merge( $params, $where_data['params'] );
		}

		$allowed_orderby = array(
			'searched_at'  => 'v.searched_at',
			'search_term'  => 'v.search_term',
			'result_count' => 'v.result_count',
			'page_title'   => 'v.page_title',
			'page_type'    => 'v.page_type',
			'id'           => 'v.id',
		);

		$primary_orderby     = isset( $allowed_orderby['searched_at'] ) ? $allowed_orderby['searched_at'] : 'v.searched_at';
		$primary_direction   = 'DESC';
		$secondary_orderby   = isset( $allowed_orderby['id'] ) ? $allowed_orderby['id'] : 'v.id';
		$secondary_direction = 'DESC';

		$sql .= " ORDER BY {$primary_orderby} {$primary_direction}, {$secondary_orderby} {$secondary_direction}";
		$sql .= ' LIMIT %d';

		$params[] = $limit;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is safe because SQL structure uses dynamic orderby/direction fields mapped to whitelist values, and all parameters are prepared.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get search counts grouped by day in the site's timezone.
	 *
	 * Days with no searches are not returned; callers fill the gaps.
	 *
	 * @param array<string, mixed> $filters Query filters.
	 *
	 * @return array<int, array{search_date: string, search_count: int, no_result_count: int}>
	 */
	public function get_daily_counts( array $filters = array() ): array {
		global $wpdb;

		$where_data = $this->build_where_conditions( $filters );
		$table      = Constants::table_name();
		$range      = $this->get_range_timestamps( $filters );

		if ( null === $range ) {
			return array();
		}

		list( $local_sql, $local_params ) = $this->local_datetime_sql( 'v.searched_at', $range[0], $range[1] );

		$sql    = 'SELECT DATE(' . $local_sql . ') AS search_date, COUNT(*) AS search_count, SUM(CASE WHEN v.result_count = 0 THEN 1 ELSE 0 END) AS no_result_count FROM %i AS v';
		$params = array_merge( $local_params, array( $table ) );

		if ( ! empty( $where_data['conditions'] ) ) {
			$sql   .= ' WHERE ' . implode( ' AND ', $where_data['conditions'] );
			$params = array_merge( $params, $where_data['params'] );
		}

		$sql .= ' GROUP BY search_date ORDER BY search_date ASC';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is safe because SQL structure is constructed dynamically using safe placeholders, and all parameters are prepared.
		$results = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ), ARRAY_A );

		if ( ! is_array( $results ) ) {
			return array();
		}

		return array_map(
			static function ( array $row ): array {
				return array(
					'search_date'     => (string) $row['search_date'],
					'search_count'    => (int) $row['search_count'],
					'no_result_count' => (int) $row['no_result_count'],
				);
			},
			$results
		);
	}

	/**
	 * Get the UTC timestamps that bound the filtered date range.
	 *
	 * Without a start date, the oldest stored search is used.
	 *
	 * @param array<string, mixed> $filters Query filters.
	 *
	 * @return array{0: int, 1: int}|null Null when there is nothing to count.
	 */
	private function get_range_timestamps( array $filters ): ?array {
		global $wpdb;

		$from = self::local_date_to_utc( (string) ( $filters['date_from'] ?? '' ), false );
		$to   = self::local_date_to_utc( (string) ( $filters['date_to'] ?? '' ), true );

		if ( null === $from ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$from = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(searched_at) FROM %i', Constants::table_name() ) );

			if ( null === $from ) {
				return null;
			}
		}

		$from_ts = strtotime( $from . ' UTC' );
		$to_ts   = null === $to ? time() : strtotime( $to . ' UTC' );

		if ( false === $from_ts || false === $to_ts ) {
			return null;
		}

		return array( $from_ts, max( $from_ts, $to_ts ) );
	}

	/**
	 * Build an SQL expression that converts a UTC DATETIME column to site time.
	 *
	 * MySQL time zone tables are often missing, so CONVERT_TZ() is not used.
	 * Daylight saving changes inside the range become a CASE on the change
	 * times, so every row gets the offset that applied when it was stored.
	 *
	 * @param string $column  Trusted column expression.
	 * @param int    $from_ts Range start, UTC timestamp.
	 * @param int    $to_ts   Range end, UTC timestamp.
	 *
	 * @return array{0: string, 1: array<int, mixed>} SQL with placeholders, and its parameters.
	 */
	private function local_datetime_sql( string $column, int $from_ts, int $to_ts ): array {
		$timezone    = wp_timezone();
		$transitions = $timezone->getTransitions( $from_ts, $to_ts );

		if ( ! is_array( $transitions ) || count( $transitions ) < 2 || count( $transitions ) > 400 ) {
			$offset = $timezone->getOffset( new \DateTimeImmutable( '@' . $from_ts ) );

			if ( is_array( $transitions ) && count( $transitions ) > 400 ) {
				$offset = $timezone->getOffset( new \DateTimeImmutable( '@' . $to_ts ) );
			}

			return array( 'DATE_ADD(' . $column . ', INTERVAL %d SECOND)', array( (int) $offset ) );
		}

		$sql    = 'DATE_ADD(' . $column . ', INTERVAL CASE';
		$params = array();
		$count  = count( $transitions );

		for ( $i = 1; $i < $count; $i++ ) {
			$sql     .= ' WHEN ' . $column . ' < %s THEN %d';
			$params[] = gmdate( 'Y-m-d H:i:s', (int) $transitions[ $i ]['ts'] );
			$params[] = (int) $transitions[ $i - 1 ]['offset'];
		}

		$sql     .= ' ELSE %d END SECOND)';
		$params[] = (int) $transitions[ $count - 1 ]['offset'];

		return array( $sql, $params );
	}

	/**
	 * Convert a site-timezone date (Y-m-d) to the UTC time where that day starts.
	 *
	 * @param string $date        Date in the site's timezone.
	 * @param bool   $next_day    Return the start of the following day instead.
	 *
	 * @return string|null UTC DATETIME, or null when the date is not valid.
	 */
	public static function local_date_to_utc( string $date, bool $next_day ): ?string {
		$date = trim( $date );

		if ( '' === $date ) {
			return null;
		}

		if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			$timestamp = strtotime( $date );

			if ( false === $timestamp ) {
				return null;
			}

			$date = gmdate( 'Y-m-d', $timestamp );
		}

		$local = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );

		if ( false === $local || $local->format( 'Y-m-d' ) !== $date ) {
			return null;
		}

		if ( $next_day ) {
			$local = $local->modify( '+1 day' );
		}

		return $local->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Whether the searches table has at least one row.
	 *
	 * @return bool
	 */
	public function has_any_searches(): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return null !== $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i LIMIT 1', Constants::table_name() ) );
	}

	/**
	 * Get the distinct "searched from" page types that were recorded.
	 *
	 * @return array<int, string>
	 */
	public function get_page_types(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$types = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT page_type FROM %i WHERE page_type <> '' ORDER BY page_type ASC LIMIT %d", Constants::table_name(), 200 ) );

		return is_array( $types ) ? array_map( 'strval', $types ) : array();
	}

	/**
	 * Get terms for the public popular and trending lists.
	 *
	 * Only searches that returned results are counted, and searches started
	 * from a Popular or Trending link are not, so the lists cannot feed
	 * themselves. Terms are grouped case-insensitively. Moderation
	 * (blocklist, approve list) is applied by the caller.
	 *
	 * @param string|null $since_utc Count searches from this UTC DATETIME; null for all time.
	 * @param int         $min_count Minimum number of searches.
	 * @param int         $limit     Maximum rows.
	 *
	 * @return array<int, array{search_term: string, search_count: int}>
	 */
	public function get_public_terms( ?string $since_utc, int $min_count, int $limit ): array {
		global $wpdb;

		// For all time, compare with the earliest possible DATETIME so the query
		// stays one fixed string.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Callers cache the result (PublicTermsService).
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT MIN(v.search_term) AS search_term, COUNT(*) AS search_count FROM %i AS v
				WHERE v.result_count > 0 AND v.searched_at >= %s AND v.source NOT IN (%s, %s)
				GROUP BY v.search_term_hash HAVING search_count >= %d
				ORDER BY search_count DESC, search_term ASC LIMIT %d',
				Constants::table_name(),
				null === $since_utc ? '1000-01-01 00:00:00' : $since_utc,
				Constants::SOURCE_POPULAR_LIST,
				Constants::SOURCE_TRENDING_LIST,
				max( 1, $min_count ),
				max( 1, min( 500, $limit ) )
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map(
			static function ( array $row ): array {
				return array(
					'search_term'  => (string) $row['search_term'],
					'search_count' => (int) $row['search_count'],
				);
			},
			$rows
		);
	}

	/**
	 * Get the top search terms.
	 *
	 * @param array<string, mixed> $filters Query filters.
	 * @param int                  $limit   Result limit.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_top_terms( array $filters = array(), int $limit = 10 ): array {
		global $wpdb;

		$where_data = $this->build_where_conditions( $filters );
		$limit      = max( 1, absint( $limit ) );
		$table      = Constants::table_name();

		$sql = 'SELECT v.search_term, COUNT(*) AS search_count FROM %i AS v';

		$params = array( $table );

		if ( ! empty( $where_data['conditions'] ) ) {
			$sql   .= ' WHERE ' . implode( ' AND ', $where_data['conditions'] );
			$params = array_merge( $params, $where_data['params'] );
		}

		$sql .= ' GROUP BY v.search_term ORDER BY search_count DESC, v.search_term ASC LIMIT %d';

		$params[] = $limit;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is safe because SQL structure is constructed dynamically using safe placeholders, and all parameters are prepared.
		$results = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ), ARRAY_A );

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Get paginated search records.
	 *
	 * @param array<string, mixed> $filters Query filters.
	 * @param int                  $page    Page number.
	 * @param int                  $per_page Items per page.
	 *
	 * @return array<string, mixed>
	 */
	public function get_searches( array $filters = array(), int $page = 1, int $per_page = 20 ): array {
		global $wpdb;

		$page        = max( 1, absint( $page ) );
		$per_page    = max( 1, min( 100, absint( $per_page ) ) );
		$offset      = ( $page - 1 ) * $per_page;
		$where_data  = $this->build_where_conditions( $filters );
		$table       = Constants::table_name();
		$users_table = $wpdb->users;

		$sql = 'SELECT v.id, v.search_term, v.searched_at, v.source, v.matched_post_types, v.result_count, v.blog_id, v.page_title, v.page_url, v.referrer, v.page_type, u.display_name, u.user_login FROM %i AS v LEFT JOIN %i AS u ON v.user_id = u.ID';

		$params = array( $table, $users_table );

		if ( ! empty( $where_data['conditions'] ) ) {
			$sql   .= ' WHERE ' . implode( ' AND ', $where_data['conditions'] );
			$params = array_merge( $params, $where_data['params'] );
		}

		$allowed_orderby = array(
			'searched_at'  => 'v.searched_at',
			'search_term'  => 'v.search_term',
			'result_count' => 'v.result_count',
			'page_title'   => 'v.page_title',
			'page_type'    => 'v.page_type',
			'id'           => 'v.id',
		);

		$primary_orderby     = isset( $allowed_orderby['searched_at'] ) ? $allowed_orderby['searched_at'] : 'v.searched_at';
		$primary_direction   = 'DESC';
		$secondary_orderby   = isset( $allowed_orderby['id'] ) ? $allowed_orderby['id'] : 'v.id';
		$secondary_direction = 'DESC';

		$sql .= " ORDER BY {$primary_orderby} {$primary_direction}, {$secondary_orderby} {$secondary_direction}";
		$sql .= ' LIMIT %d OFFSET %d';

		$params[] = $per_page;
		$params[] = $offset;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is safe because SQL structure uses dynamic orderby/direction fields mapped to whitelist values, and all parameters are prepared.
		$results = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ), ARRAY_A );

		return array(
			'items' => is_array( $results ) ? $results : array(),
			'total' => $this->count( $filters ),
		);
	}

	/**
	 * Count matching search rows.
	 *
	 * @param array<string, mixed> $filters Query filters.
	 *
	 * @return int
	 */
	public function count( array $filters = array() ): int {
		global $wpdb;

		$where_data = $this->build_where_conditions( $filters );
		$table      = Constants::table_name();

		$sql = 'SELECT COUNT(*) FROM %i AS v';

		$params = array( $table );

		if ( ! empty( $where_data['conditions'] ) ) {
			$sql   .= ' WHERE ' . implode( ' AND ', $where_data['conditions'] );
			$params = array_merge( $params, $where_data['params'] );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is safe because SQL structure is constructed dynamically using safe placeholders, and all parameters are prepared.
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, ...$params ) );
	}

	/**
	 * Search published posts and pages.
	 *
	 * @param string             $search_term Search term.
	 * @param array<int, string> $post_types Post type slugs.
	 * @param int                $limit      Result limit.
	 * @param bool               $include_featured_images Whether to resolve thumbnail URLs.
	 *
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function search_content( string $search_term, array $post_types = array(), int $limit = 10, bool $include_featured_images = true ): array {
		$post_types = array_values(
			array_unique(
				array_filter(
					array_map( 'sanitize_key', $post_types ),
					static function ( string $post_type ): bool {
						return '' !== $post_type;
					}
				)
			)
		);

		if ( empty( $post_types ) ) {
			$post_types = array( 'post', 'page' );
		}

		$query_args = array(
			's'                   => $search_term,
			'post_type'           => $post_types,
			'post_status'         => 'publish',
			'posts_per_page'      => max( 1, min( Constants::MAX_LIVE_RESULTS, absint( $limit ) ) ),
			'no_found_rows'       => false,
			'ignore_sticky_posts' => true,
			'vplens_search'       => true,
		);

		$visibility_query = in_array( 'product', $post_types, true ) ? self::product_visibility_tax_query() : array();

		if ( ! empty( $visibility_query ) ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Needed to respect WooCommerce catalog visibility.
			$query_args['tax_query'] = array( $visibility_query );
		}

		add_filter( 'posts_search', array( $this, 'modify_search_sql' ), 500, 2 );
		$query = new \WP_Query( $query_args );
		remove_filter( 'posts_search', array( $this, 'modify_search_sql' ), 500 );

		$results = array();

		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}

			$featured_image = '';

			if ( $include_featured_images ) {
				$thumbnail_url  = get_the_post_thumbnail_url( $post->ID, 'thumbnail' );
				$featured_image = false === $thumbnail_url ? '' : (string) $thumbnail_url;
			}

			$results[] = array(
				'id'             => (int) $post->ID,
				'title'          => get_the_title( $post ),
				'url'            => get_permalink( $post ),
				'featured_image' => $featured_image,
				'post_type'      => $post->post_type,
			);
		}

		wp_reset_postdata();

		return array(
			'items' => $results,
			'total' => (int) $query->found_posts,
		);
	}

	/**
	 * Build a tax query that hides products WooCommerce hides from search.
	 *
	 * Products set to "Shop only" or "Hidden" visibility are excluded, and so
	 * are out-of-stock products when the store hides them. Posts and pages have
	 * no visibility terms, so they are not affected.
	 *
	 * @return array<string, mixed> Empty when WooCommerce is not active.
	 */
	public static function product_visibility_tax_query(): array {
		if ( ! function_exists( 'wc_get_product_visibility_term_ids' ) ) {
			return array();
		}

		$term_ids = wc_get_product_visibility_term_ids();
		$exclude  = array();

		if ( ! empty( $term_ids['exclude-from-search'] ) ) {
			$exclude[] = (int) $term_ids['exclude-from-search'];
		}

		if ( 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) && ! empty( $term_ids['outofstock'] ) ) {
			$exclude[] = (int) $term_ids['outofstock'];
		}

		if ( empty( $exclude ) ) {
			return array();
		}

		return array(
			'taxonomy' => 'product_visibility',
			'field'    => 'term_taxonomy_id',
			'terms'    => $exclude,
			'operator' => 'NOT IN',
		);
	}

	/**
	 * Delete all logged searches and their clicks.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function clear_all(): bool {
		global $wpdb;

		$ok = true;

		foreach ( array( Constants::table_clicks_name(), Constants::table_name() ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
			$result = $wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $table ) );

			if ( false === $result ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$result = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) );
			}

			$ok = $ok && false !== $result;
		}

		self::bump_data_version();

		return $ok;
	}

	/**
	 * Record that stored analytics changed, so cached public lists are rebuilt.
	 *
	 * @return void
	 */
	public static function bump_data_version(): void {
		update_option( Constants::OPTION_DATA_VERSION, (string) time(), true );
	}

	/**
	 * Get the top search pages by title.
	 *
	 * @param array<string, mixed> $filters Query filters.
	 * @param int                  $limit   Result limit.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_top_pages_by_title( array $filters = array(), int $limit = 10 ): array {
		global $wpdb;

		$where_data = $this->build_where_conditions( $filters );
		$limit      = max( 1, absint( $limit ) );
		$table      = Constants::table_name();

		$sql = 'SELECT v.page_title, v.page_url, COUNT(*) AS search_count FROM %i AS v';

		$params = array( $table );

		if ( ! empty( $where_data['conditions'] ) ) {
			$sql   .= ' WHERE ' . implode( ' AND ', $where_data['conditions'] );
			$params = array_merge( $params, $where_data['params'] );
		}

		$sql .= ' GROUP BY v.page_title, v.page_url ORDER BY search_count DESC, v.page_title ASC LIMIT %d';

		$params[] = $limit;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is safe because SQL structure is constructed dynamically using safe placeholders, and all parameters are prepared.
		$results = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ), ARRAY_A );

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Get the top search pages by URL.
	 *
	 * @param array<string, mixed> $filters Query filters.
	 * @param int                  $limit   Result limit.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_top_pages_by_url( array $filters = array(), int $limit = 10 ): array {
		global $wpdb;

		$where_data = $this->build_where_conditions( $filters );
		$limit      = max( 1, absint( $limit ) );
		$table      = Constants::table_name();

		$sql = 'SELECT v.page_url, COUNT(*) AS search_count FROM %i AS v';

		$params = array( $table );

		if ( ! empty( $where_data['conditions'] ) ) {
			$sql   .= ' WHERE ' . implode( ' AND ', $where_data['conditions'] );
			$params = array_merge( $params, $where_data['params'] );
		}

		$sql .= ' GROUP BY v.page_url ORDER BY search_count DESC, v.page_url ASC LIMIT %d';

		$params[] = $limit;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is safe because SQL structure is constructed dynamically using safe placeholders, and all parameters are prepared.
		$results = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ), ARRAY_A );

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Get search count grouped by page type.
	 *
	 * @param array<string, mixed> $filters Query filters.
	 * @param int                  $limit   Result limit.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_searches_by_page_type( array $filters = array(), int $limit = 10 ): array {
		global $wpdb;

		$where_data = $this->build_where_conditions( $filters );
		$limit      = max( 1, absint( $limit ) );
		$table      = Constants::table_name();

		$sql = 'SELECT v.page_type, COUNT(*) AS search_count FROM %i AS v';

		$params = array( $table );

		if ( ! empty( $where_data['conditions'] ) ) {
			$sql   .= ' WHERE ' . implode( ' AND ', $where_data['conditions'] );
			$params = array_merge( $params, $where_data['params'] );
		}

		$sql .= ' GROUP BY v.page_type ORDER BY search_count DESC, v.page_type ASC LIMIT %d';

		$params[] = $limit;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is safe because SQL structure is constructed dynamically using safe placeholders, and all parameters are prepared.
		$results = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ), ARRAY_A );

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Build the SQL where conditions and parameters.
	 *
	 * @param array<string, mixed> $filters Query filters.
	 *
	 * @return array{conditions: array<int, string>, params: array<int, mixed>}
	 */
	private function build_where_conditions( array $filters ): array {
		global $wpdb;

		$conditions = array();
		$params     = array();

		if ( ! empty( $filters['search_term'] ) ) {
			$conditions[] = 'v.search_term LIKE %s';
			$params[]     = '%' . $wpdb->esc_like( $this->normalize_term( (string) $filters['search_term'] ) ) . '%';
		}

		// Dates are days in the site's timezone; the column is UTC.
		$date_from = self::local_date_to_utc( (string) ( $filters['date_from'] ?? '' ), false );
		if ( null !== $date_from ) {
			$conditions[] = 'v.searched_at >= %s';
			$params[]     = $date_from;
		}

		$date_to = self::local_date_to_utc( (string) ( $filters['date_to'] ?? '' ), true );
		if ( null !== $date_to ) {
			$conditions[] = 'v.searched_at < %s';
			$params[]     = $date_to;
		}

		if ( ! empty( $filters['username'] ) ) {
			$username = sanitize_text_field( $filters['username'] );
			if ( 'guest' === strtolower( $username ) ) {
				$conditions[] = '(v.user_id IS NULL OR v.user_id = 0)';
			} else {
				$user_query = new \WP_User_Query(
					array(
						'search'         => '*' . $username . '*',
						'search_columns' => array( 'user_login', 'display_name' ),
						'fields'         => 'ID',
					)
				);
				$user_ids   = $user_query->get_results();
				if ( ! empty( $user_ids ) ) {
					$user_ids_placeholders = implode( ',', array_fill( 0, count( $user_ids ), '%d' ) );
					$conditions[]          = "v.user_id IN ({$user_ids_placeholders})";
					foreach ( $user_ids as $uid ) {
						$params[] = absint( $uid );
					}
				} else {
					$conditions[] = '1 = 0';
				}
			}
		}

		if ( ! empty( $filters['session_id'] ) ) {
			$conditions[] = 'v.session_id = %s';
			$params[]     = sanitize_text_field( (string) $filters['session_id'] );
		}

		if ( ! empty( $filters['no_results'] ) ) {
			$conditions[] = 'v.result_count = 0';
		}

		if ( ! empty( $filters['page_type'] ) ) {
			$conditions[] = 'v.page_type = %s';
			$params[]     = sanitize_text_field( (string) $filters['page_type'] );
		}

		if ( ! empty( $filters['page_title'] ) ) {
			$conditions[] = 'v.page_title LIKE %s';
			$params[]     = '%' . $wpdb->esc_like( sanitize_text_field( (string) $filters['page_title'] ) ) . '%';
		}

		if ( ! empty( $filters['page_url'] ) ) {
			$conditions[] = 'v.page_url LIKE %s';
			$params[]     = '%' . $wpdb->esc_like( sanitize_text_field( (string) $filters['page_url'] ) ) . '%';
		}

		return array(
			'conditions' => $conditions,
			'params'     => $params,
		);
	}

	/**
	 * Normalize search terms for filtering.
	 *
	 * @param string $term Raw term.
	 *
	 * @return string
	 */
	private function normalize_term( string $term ): string {
		return sanitize_text_field( wp_unslash( $term ) );
	}

	/**
	 * Delete searches older than a number of days, with their clicks.
	 *
	 * @param int $days Number of days of retention.
	 *
	 * @return int|false Number of deleted search rows or false on failure.
	 */
	public function delete_older_than( int $days ) {
		global $wpdb;

		if ( $days <= 0 ) {
			return false;
		}

		$searches = Constants::table_name();
		$clicks   = Constants::table_clicks_name();
		$date     = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'DELETE c FROM %i AS c INNER JOIN %i AS v ON v.id = c.search_id WHERE v.searched_at < %s', $clicks, $searches, $date ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE searched_at < %s', $searches, $date ) );

		$this->delete_orphan_clicks();

		if ( $deleted ) {
			self::bump_data_version();
		}

		return $deleted;
	}

	/**
	 * Searches recorded for a user, for the personal data exporter.
	 *
	 * @param int $user_id User ID.
	 * @param int $limit   Rows per page.
	 * @param int $offset  Rows to skip.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_user_searches( int $user_id, int $limit, int $offset ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, search_term, searched_at, result_count, page_title, page_url, page_type FROM %i WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d',
				Constants::table_name(),
				$user_id,
				max( 1, $limit ),
				max( 0, $offset )
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Result clicks recorded for a user, for the personal data exporter.
	 *
	 * A click belongs to the user when it was stored with their ID or
	 * follows one of their searches.
	 *
	 * @param int $user_id User ID.
	 * @param int $limit   Rows per page.
	 * @param int $offset  Rows to skip.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_user_clicks( int $user_id, int $limit, int $offset ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT c.id, c.post_id, c.clicked_at, c.position, v.search_term FROM %i AS c LEFT JOIN %i AS v ON v.id = c.search_id WHERE c.user_id = %d OR v.user_id = %d ORDER BY c.id ASC LIMIT %d OFFSET %d',
				Constants::table_clicks_name(),
				Constants::table_name(),
				$user_id,
				$user_id,
				max( 1, $limit ),
				max( 0, $offset )
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Delete a user's searches and clicks, for the personal data eraser.
	 *
	 * Clicks go first, so none is left pointing at a deleted search.
	 * Searches are deleted in batches.
	 *
	 * @param int $user_id User ID.
	 * @param int $batch   Maximum searches to delete in this call.
	 *
	 * @return array{searches: int, clicks: int, done: bool}
	 */
	public function delete_user_data( int $user_id, int $batch ): array {
		global $wpdb;

		$batch    = max( 1, $batch );
		$searches = Constants::table_name();
		$clicks   = Constants::table_clicks_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted_clicks = (int) $wpdb->query( $wpdb->prepare( 'DELETE c FROM %i AS c LEFT JOIN %i AS v ON v.id = c.search_id WHERE c.user_id = %d OR v.user_id = %d', $clicks, $searches, $user_id, $user_id ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted_searches = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE user_id = %d ORDER BY id ASC LIMIT %d', $searches, $user_id, $batch ) );

		if ( $deleted_searches > 0 || $deleted_clicks > 0 ) {
			self::bump_data_version();
		}

		return array(
			'searches' => $deleted_searches,
			'clicks'   => $deleted_clicks,
			'done'     => $deleted_searches < $batch,
		);
	}

	/**
	 * Delete click rows whose search no longer exists.
	 *
	 * @return int|false
	 */
	public function delete_orphan_clicks() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->query( $wpdb->prepare( 'DELETE c FROM %i AS c LEFT JOIN %i AS v ON v.id = c.search_id WHERE v.id IS NULL', Constants::table_clicks_name(), Constants::table_name() ) );
	}

	/**
	 * Modify search SQL to search additional WooCommerce fields.
	 *
	 * @param string    $search   Search clause.
	 * @param \WP_Query $wp_query Query instance.
	 *
	 * @return string
	 */
	public function modify_search_sql( string $search, \WP_Query $wp_query ): string {
		global $wpdb;

		if ( empty( $search ) || ! $wp_query->get( 'vplens_search' ) ) {
			return $search;
		}

		$post_types        = (array) $wp_query->get( 'post_type' );
		$is_product_search = in_array( 'product', $post_types, true ) && class_exists( 'WooCommerce' );

		if ( ! $is_product_search ) {
			return $search;
		}

		$search_term = $wp_query->get( 's' );
		if ( '' === trim( $search_term ) ) {
			return $search;
		}

		// Read through the settings class so missing keys fall back to their
		// defaults. Sites affected by the 1.1.0 save bug have no stored fields.
		$wc_settings = ( new \VPLens\Admin\Settings() )->get_woocommerce_settings();

		if ( empty( $wc_settings['enabled'] ) ) {
			return $search;
		}

		$search_fields = isset( $wc_settings['search_fields'] ) && is_array( $wc_settings['search_fields'] ) ? $wc_settings['search_fields'] : array( 'title', 'sku' );

		// Split search term into individual words
		$terms = preg_split( '/\s+/u', trim( $search_term ) );
		$terms = array_filter( $terms );

		if ( empty( $terms ) ) {
			return $search;
		}

		$term_clauses = array();

		foreach ( $terms as $term ) {
			$like    = '%' . $wpdb->esc_like( $term ) . '%';
			$clauses = array();

			// 1. Product Title
			if ( in_array( 'title', $search_fields, true ) ) {
				$clauses[] = $wpdb->prepare( '(%i.post_title LIKE %s)', $wpdb->posts, $like );
			}

			// 2. Full Description
			if ( in_array( 'desc', $search_fields, true ) ) {
				$clauses[] = $wpdb->prepare( '(%i.post_content LIKE %s)', $wpdb->posts, $like );
			}

			// 3. Short Description
			if ( in_array( 'short_desc', $search_fields, true ) ) {
				$clauses[] = $wpdb->prepare( '(%i.post_excerpt LIKE %s)', $wpdb->posts, $like );
			}

			// 4. SKU (Simple and Variable parent lookup)
			if ( in_array( 'sku', $search_fields, true ) ) {
				$sku_matched_ids = $this->get_product_ids_by_sku( $term );
				if ( ! empty( $sku_matched_ids ) ) {
					$placeholders = implode( ',', array_fill( 0, count( $sku_matched_ids ), '%d' ) );
					// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
					$clauses[] = $wpdb->prepare(
						'(%i.ID IN (' . $placeholders . '))',
						array_merge( array( $wpdb->posts ), $sku_matched_ids )
					);
					// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
				}
			}

			// 5. Product Category
			if ( in_array( 'category', $search_fields, true ) ) {
				$cat_matched_ids = $this->get_product_ids_by_taxonomy( 'product_cat', $term );
				if ( ! empty( $cat_matched_ids ) ) {
					$placeholders = implode( ',', array_fill( 0, count( $cat_matched_ids ), '%d' ) );
					// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
					$clauses[] = $wpdb->prepare(
						'(%i.ID IN (' . $placeholders . '))',
						array_merge( array( $wpdb->posts ), $cat_matched_ids )
					);
					// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
				}
			}

			// 6. Product Tag
			if ( in_array( 'tag', $search_fields, true ) ) {
				$tag_matched_ids = $this->get_product_ids_by_taxonomy( 'product_tag', $term );
				if ( ! empty( $tag_matched_ids ) ) {
					$placeholders = implode( ',', array_fill( 0, count( $tag_matched_ids ), '%d' ) );
					// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
					$clauses[] = $wpdb->prepare(
						'(%i.ID IN (' . $placeholders . '))',
						array_merge( array( $wpdb->posts ), $tag_matched_ids )
					);
					// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
				}
			}

			// 7. Product Attributes
			if ( in_array( 'attributes', $search_fields, true ) ) {
				$attr_matched_ids = $this->get_product_ids_by_attributes( $term );
				if ( ! empty( $attr_matched_ids ) ) {
					$placeholders = implode( ',', array_fill( 0, count( $attr_matched_ids ), '%d' ) );
					// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
					$clauses[] = $wpdb->prepare(
						'(%i.ID IN (' . $placeholders . '))',
						array_merge( array( $wpdb->posts ), $attr_matched_ids )
					);
					// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
				}
			}

			if ( ! empty( $clauses ) ) {
				$term_clauses[] = '(' . implode( ' OR ', $clauses ) . ')';
			}
		}

		if ( ! empty( $term_clauses ) ) {
			$search = ' AND (' . implode( ' AND ', $term_clauses ) . ')';
		}

		return $search;
	}

	/**
	 * Get product IDs matching SKU (both simple and variable parents).
	 *
	 * @param string $term Search term.
	 *
	 * @return array
	 */
	private function get_product_ids_by_sku( string $term ): array {
		global $wpdb;

		// Fetch all post IDs matching SKU meta
		$query = $wpdb->prepare(
			'SELECT DISTINCT post_id FROM %i WHERE meta_key = %s AND meta_value LIKE %s LIMIT %d',
			$wpdb->postmeta,
			'_sku',
			'%' . $wpdb->esc_like( $term ) . '%',
			100
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$post_ids = array_map( 'intval', $wpdb->get_col( $query ) );

		if ( empty( $post_ids ) ) {
			return array();
		}

		$product_ids = array();
		foreach ( $post_ids as $id ) {
			$post_type = get_post_type( $id );
			if ( 'product_variation' === $post_type ) {
				$parent_id = wp_get_post_parent_id( $id );
				if ( $parent_id ) {
					$product_ids[] = $parent_id;
				}
			} elseif ( 'product' === $post_type ) {
				$product_ids[] = $id;
			}
		}

		return array_values( array_unique( $product_ids ) );
	}

	/**
	 * Get product IDs matching terms of a custom taxonomy.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @param string $term     Search term.
	 *
	 * @return array
	 */
	private function get_product_ids_by_taxonomy( string $taxonomy, string $term ): array {
		global $wpdb;

		$query = $wpdb->prepare(
			'SELECT DISTINCT tr.object_id FROM %i tr 
			 INNER JOIN %i tt ON tr.term_taxonomy_id = tt.term_taxonomy_id 
			 INNER JOIN %i t ON tt.term_id = t.term_id 
			 WHERE tt.taxonomy = %s AND t.name LIKE %s LIMIT %d',
			$wpdb->term_relationships,
			$wpdb->term_taxonomy,
			$wpdb->terms,
			$taxonomy,
			'%' . $wpdb->esc_like( $term ) . '%',
			100
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return array_map( 'intval', $wpdb->get_col( $query ) );
	}

	/**
	 * Get product IDs matching terms of global product attributes.
	 *
	 * @param string $term Search term.
	 *
	 * @return array
	 */
	private function get_product_ids_by_attributes( string $term ): array {
		global $wpdb;

		if ( ! function_exists( 'wc_get_attribute_taxonomies' ) ) {
			return array();
		}

		$attribute_taxonomies = wc_get_attribute_taxonomies();
		$taxonomies           = array();
		foreach ( $attribute_taxonomies as $tax ) {
			$taxonomies[] = wc_attribute_taxonomy_name( $tax->attribute_name );
		}

		if ( empty( $taxonomies ) ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) );
		$sql          = "SELECT DISTINCT tr.object_id FROM %i tr 
			 INNER JOIN %i tt ON tr.term_taxonomy_id = tt.term_taxonomy_id 
			 INNER JOIN %i t ON tt.term_id = t.term_id 
			 WHERE tt.taxonomy IN ($placeholders) AND t.name LIKE %s LIMIT %d";

		$params = array_merge(
			array( $wpdb->term_relationships, $wpdb->term_taxonomy, $wpdb->terms ),
			$taxonomies,
			array( '%' . $wpdb->esc_like( $term ) . '%', 100 )
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$query = $wpdb->prepare( $sql, ...$params );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		return array_map( 'intval', $wpdb->get_col( $query ) );
	}

	/**
	 * Insert a click event.
	 *
	 * @param int         $search_id  Search log ID.
	 * @param int         $post_id    Clicked post/product ID.
	 * @param int|null    $user_id    User ID.
	 * @param string|null $session_id Session ID.
	 * @param int|null    $position   1-based position of the result in the list.
	 *
	 * @return int|false
	 */
	public function insert_click( int $search_id, int $post_id, ?int $user_id = null, ?string $session_id = null, ?int $position = null ) {
		global $wpdb;

		$data   = array(
			'search_id'  => $search_id,
			'post_id'    => $post_id,
			'clicked_at' => current_time( 'mysql', true ),
		);
		$format = array( '%d', '%d', '%s' );

		if ( null !== $user_id ) {
			$data['user_id'] = $user_id;
			$format[]        = '%d';
		}

		if ( null !== $session_id && '' !== $session_id ) {
			$data['session_id'] = $session_id;
			$format[]           = '%s';
		}

		if ( null !== $position && $position > 0 ) {
			$data['position'] = min( 65535, $position );
			$format[]         = '%d';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert( Constants::table_clicks_name(), $data, $format );

		if ( false === $inserted ) {
			return false;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Check if a search record exists.
	 *
	 * @param int $search_id Search log ID.
	 *
	 * @return bool
	 */
	public function search_exists( int $search_id ): bool {
		global $wpdb;

		$query = $wpdb->prepare(
			'SELECT COUNT(*) FROM %i WHERE id = %d',
			Constants::table_name(),
			$search_id
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->get_var( $query ) > 0;
	}

	/**
	 * Get most clicked products.
	 *
	 * @param array<string, mixed> $filters Query filters.
	 * @param int                  $limit   Limit.
	 *
	 * @return array
	 */
	public function get_most_clicked_products( array $filters = array(), int $limit = 10 ): array {
		global $wpdb;

		$table_searches = Constants::table_name();
		$table_clicks   = Constants::table_clicks_name();
		$limit          = max( 1, absint( $limit ) );

		// Prefix searches as v in where conditions
		$where_data = $this->build_where_conditions( $filters );

		$sql    = 'SELECT c.post_id, COUNT(*) AS click_count, COUNT(DISTINCT c.search_id) AS unique_searches FROM %i AS c INNER JOIN %i AS v ON c.search_id = v.id';
		$params = array( $table_clicks, $table_searches );

		if ( ! empty( $where_data['conditions'] ) ) {
			$sql   .= ' WHERE ' . implode( ' AND ', $where_data['conditions'] );
			$params = array_merge( $params, $where_data['params'] );
		}

		$sql     .= ' GROUP BY c.post_id ORDER BY click_count DESC LIMIT %d';
		$params[] = $limit;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$results = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ), ARRAY_A );

		$products = array();
		if ( is_array( $results ) ) {
			foreach ( $results as $row ) {
				$post_id       = (int) $row['post_id'];
				$product_title = get_the_title( $post_id );
				$products[]    = array(
					'post_id'         => $post_id,
					'title'           => $product_title ? $product_title : __( '(Deleted Product)', 'search-analytics-insights' ),
					'click_count'     => (int) $row['click_count'],
					'unique_searches' => (int) $row['unique_searches'],
				);
			}
		}

		return $products;
	}

	/**
	 * Get search performance metrics grouped by keyword.
	 *
	 * @param array<string, mixed> $filters Query filters.
	 * @param int                  $limit   Limit.
	 *
	 * @return array
	 */
	public function get_search_performance( array $filters = array(), int $limit = 10 ): array {
		global $wpdb;

		$table_searches = Constants::table_name();
		$table_clicks   = Constants::table_clicks_name();
		$limit          = max( 1, absint( $limit ) );

		$where_data = $this->build_where_conditions( $filters );

		// We select from Searches table, and do a left join with Clicks table
		$sql = 'SELECT v.search_term, COUNT(DISTINCT v.id) AS search_count, MIN(v.result_count) AS min_results, COUNT(DISTINCT c.id) AS raw_clicks, COUNT(DISTINCT c.search_id) AS clicked_searches
				FROM %i AS v
				LEFT JOIN %i AS c ON c.search_id = v.id';

		$params = array( $table_searches, $table_clicks );
		if ( ! empty( $where_data['conditions'] ) ) {
			$sql   .= ' WHERE ' . implode( ' AND ', $where_data['conditions'] );
			$params = array_merge( $params, $where_data['params'] );
		}

		$sql     .= ' GROUP BY v.search_term ORDER BY search_count DESC, v.search_term ASC LIMIT %d';
		$params[] = $limit;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$results = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ), ARRAY_A );

		$performance = array();
		if ( is_array( $results ) ) {
			foreach ( $results as $row ) {
				$search_count     = (int) $row['search_count'];
				$clicked_searches = (int) $row['clicked_searches'];
				$ctr              = $search_count > 0 ? ( $clicked_searches / $search_count ) * 100 : 0.0;

				$performance[] = array(
					'search_term'      => $row['search_term'],
					'search_count'     => $search_count,
					'min_results'      => (int) $row['min_results'],
					'raw_clicks'       => (int) $row['raw_clicks'],
					'clicked_searches' => $clicked_searches,
					'ctr'              => $ctr,
				);
			}
		}

		return $performance;
	}
}
