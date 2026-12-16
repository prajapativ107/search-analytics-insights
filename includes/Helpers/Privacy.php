<?php
/**
 * Privacy: policy text and personal data export and erasure.
 *
 * @package VPLens
 */

namespace VPLens\Helpers;

use VPLens\Admin\Settings;
use VPLens\Core\Constants;
use VPLens\Database\Repository\SearchRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Connects the plugin to the WordPress privacy tools.
 *
 * Searches are linked to a person only through their user account, so the
 * exporter and eraser find data by the user that owns the email address.
 */
final class Privacy {
	private const PAGE_SIZE   = 500;
	private const ERASE_BATCH = 1000;

	private SearchRepository $repository;
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param SearchRepository $repository Search repository.
	 * @param Settings         $settings   Settings service.
	 */
	public function __construct( SearchRepository $repository, Settings $settings ) {
		$this->repository = $repository;
		$this->settings   = $settings;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'admin_init', array( $this, 'add_privacy_policy_content' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_erasers' ) );
		add_action( 'deleted_user', array( $this, 'delete_user_records' ) );
	}

	/**
	 * Delete the searches and clicks of a user account that was deleted.
	 *
	 * Once the account is gone, the eraser can no longer find these rows by
	 * email address, so they are removed together with the account. This
	 * runs however the account is deleted: Users screen, REST API or WP-CLI.
	 *
	 * @param int|string $user_id ID of the deleted user.
	 *
	 * @return void
	 */
	public function delete_user_records( $user_id ): void {
		$user_id = absint( $user_id );

		if ( 0 === $user_id ) {
			return;
		}

		do {
			$result = $this->repository->delete_user_data( $user_id, self::ERASE_BATCH );
		} while ( ! $result['done'] );
	}

	/**
	 * Add the suggested privacy policy text.
	 *
	 * The text follows the current settings. Site owners copy it into their
	 * policy, so the guidance reminds them to update it after changes.
	 *
	 * @return void
	 */
	public function add_privacy_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$analytics = $this->settings->get_analytics_settings();
		$mode      = $this->settings->get_tracking_mode();
		$retention = absint( $analytics['search_retention_period'] );
		$paras     = array();

		$paras[] = '<p class="privacy-policy-tutorial">' . esc_html__( 'SearchLens records what visitors type into the site search. The suggested text below matches your current SearchLens settings. If you change the tracking mode, who is tracked or the retention period, copy the text again.', 'search-analytics-insights' ) . '</p>';
		$paras[] = '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'search-analytics-insights' ) . ' </strong>';

		if ( Constants::TRACKING_MODE_OFF === $mode ) {
			$paras[] = esc_html__( 'We do not record what you search for on this website.', 'search-analytics-insights' ) . '</p>';
			wp_add_privacy_policy_content( __( 'SearchLens – Search Analytics & Insights', 'search-analytics-insights' ), wp_kses_post( implode( "\n", $paras ) ) );
			return;
		}

		$paras[] = esc_html__( 'When you use the search on this website, we record the words you searched for, the date and time, how many results were found, the page you searched from (its title, address and type) and the address of the page that linked to it. If you pick a result from the instant search suggestions, we record which result you picked and its position in the list. We use this to improve our content and search. We do not store your IP address or browser details.', 'search-analytics-insights' ) . '</p>';

		if ( ! empty( $analytics['track_logged_in_users'] ) ) {
			$paras[] = '<p>' . esc_html__( 'If you are logged in when you search, the search is linked to your user account. If your account is deleted, the searches linked to it are deleted too.', 'search-analytics-insights' ) . '</p>';
		} else {
			$paras[] = '<p>' . esc_html__( 'Searches made while you are logged in are not recorded.', 'search-analytics-insights' ) . '</p>';
		}

		if ( ! empty( $analytics['exclude_url_email_terms'] ) ) {
			$paras[] = '<p>' . esc_html__( 'Searches that look like a web address or an email address are not recorded.', 'search-analytics-insights' ) . '</p>';
		}

		if ( Constants::TRACKING_MODE_STANDARD === $mode ) {
			$cookie = sprintf(
				/* translators: %s: cookie name. */
				__( 'Cookies: we set a cookie named %s that holds a random code. It links searches made during the same visit and expires 30 minutes after your last search.', 'search-analytics-insights' ),
				Constants::COOKIE_NAME
			);
			if ( function_exists( 'wp_has_consent' ) ) {
				$cookie .= ' ' . __( 'It is set only after you allow statistics cookies.', 'search-analytics-insights' );
			}
			$paras[] = '<p>' . esc_html( $cookie ) . '</p>';
		} else {
			$paras[] = '<p>' . esc_html__( 'Cookies: search statistics do not use cookies or any other storage in your browser.', 'search-analytics-insights' ) . '</p>';
		}

		if ( $retention > 0 ) {
			$paras[] = '<p>' . esc_html(
				sprintf(
					/* translators: %d: number of days. */
					_n( 'How long we keep it: search records are deleted automatically after %d day.', 'How long we keep it: search records are deleted automatically after %d days.', $retention, 'search-analytics-insights' ),
					$retention
				)
			) . '</p>';
		} else {
			$paras[] = '<p>' . esc_html__( 'How long we keep it: search records are kept until an administrator deletes them.', 'search-analytics-insights' ) . '</p>';
		}

		$paras[] = '<p>' . esc_html__( 'Search records are stored in this website\'s database and are not sent to the plugin author or anyone else. If you have an account, you can ask us to export or erase the searches linked to it. Searches made without logging in are not linked to you, so we cannot find them.', 'search-analytics-insights' ) . '</p>';

		wp_add_privacy_policy_content( __( 'SearchLens – Search Analytics & Insights', 'search-analytics-insights' ), wp_kses_post( implode( "\n", $paras ) ) );
	}

	/**
	 * Register the personal data exporters.
	 *
	 * @param array<string, array<string, mixed>> $exporters Registered exporters.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function register_exporters( array $exporters ): array {
		$exporters['search-analytics-insights-searches'] = array(
			'exporter_friendly_name' => __( 'SearchLens site searches', 'search-analytics-insights' ),
			'callback'               => array( $this, 'export_searches' ),
		);
		$exporters['search-analytics-insights-clicks']   = array(
			'exporter_friendly_name' => __( 'SearchLens search result clicks', 'search-analytics-insights' ),
			'callback'               => array( $this, 'export_clicks' ),
		);

		return $exporters;
	}

	/**
	 * Register the personal data eraser.
	 *
	 * @param array<string, array<string, mixed>> $erasers Registered erasers.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function register_erasers( array $erasers ): array {
		$erasers['search-analytics-insights'] = array(
			'eraser_friendly_name' => __( 'SearchLens site searches', 'search-analytics-insights' ),
			'callback'             => array( $this, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Export the searches linked to an email address.
	 *
	 * @param string $email_address Email address.
	 * @param int    $page          Page, from 1.
	 *
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public function export_searches( string $email_address, int $page = 1 ): array {
		$user = get_user_by( 'email', $email_address );

		if ( ! $user ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		$rows = $this->repository->get_user_searches( (int) $user->ID, self::PAGE_SIZE, ( max( 1, $page ) - 1 ) * self::PAGE_SIZE );
		$data = array();

		foreach ( $rows as $row ) {
			$data[] = array(
				'group_id'    => 'vplens-searches',
				'group_label' => __( 'Site searches', 'search-analytics-insights' ),
				'item_id'     => 'vplens-search-' . absint( $row['id'] ),
				'data'        => array(
					array(
						'name'  => __( 'Search term', 'search-analytics-insights' ),
						'value' => (string) $row['search_term'],
					),
					array(
						'name'  => __( 'Searched at (UTC)', 'search-analytics-insights' ),
						'value' => (string) $row['searched_at'],
					),
					array(
						'name'  => __( 'Results found', 'search-analytics-insights' ),
						'value' => (string) absint( $row['result_count'] ),
					),
					array(
						'name'  => __( 'Searched from', 'search-analytics-insights' ),
						'value' => trim( (string) $row['page_title'] . ' ' . (string) $row['page_url'] ),
					),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => count( $rows ) < self::PAGE_SIZE,
		);
	}

	/**
	 * Export the search result clicks linked to an email address.
	 *
	 * @param string $email_address Email address.
	 * @param int    $page          Page, from 1.
	 *
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public function export_clicks( string $email_address, int $page = 1 ): array {
		$user = get_user_by( 'email', $email_address );

		if ( ! $user ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		$rows = $this->repository->get_user_clicks( (int) $user->ID, self::PAGE_SIZE, ( max( 1, $page ) - 1 ) * self::PAGE_SIZE );
		$data = array();

		foreach ( $rows as $row ) {
			$post_id = absint( $row['post_id'] );
			$data[]  = array(
				'group_id'    => 'vplens-clicks',
				'group_label' => __( 'Search result clicks', 'search-analytics-insights' ),
				'item_id'     => 'vplens-click-' . absint( $row['id'] ),
				'data'        => array(
					array(
						'name'  => __( 'Search term', 'search-analytics-insights' ),
						'value' => (string) $row['search_term'],
					),
					array(
						'name'  => __( 'Result picked', 'search-analytics-insights' ),
						'value' => $post_id > 0 && get_post( $post_id ) ? get_the_title( $post_id ) . ' (' . get_permalink( $post_id ) . ')' : (string) $post_id,
					),
					array(
						'name'  => __( 'Clicked at (UTC)', 'search-analytics-insights' ),
						'value' => (string) $row['clicked_at'],
					),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => count( $rows ) < self::PAGE_SIZE,
		);
	}

	/**
	 * Erase the searches and clicks linked to an email address.
	 *
	 * @param string $email_address Email address.
	 * @param int    $page          Page, from 1 (unused: each call deletes the next batch).
	 *
	 * @return array{items_removed: bool, items_retained: bool, messages: array<int, string>, done: bool}
	 */
	public function erase( string $email_address, int $page = 1 ): array {
		unset( $page );

		$user = get_user_by( 'email', $email_address );

		if ( ! $user ) {
			return array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		}

		$result = $this->repository->delete_user_data( (int) $user->ID, self::ERASE_BATCH );

		return array(
			'items_removed'  => ( $result['searches'] + $result['clicks'] ) > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => $result['done'],
		);
	}
}
