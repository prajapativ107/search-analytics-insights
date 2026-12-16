<?php
/**
 * Admin notices: database update problems and upgrade information.
 *
 * @package VPLens
 */

namespace VPLens\Admin;

use VPLens\Core\Constants;
use VPLens\Database\Migrator;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the plugin's notices on its own screens and on the Plugins screen.
 */
final class Notices {
	private const DISMISS_ACTION = 'vplens_dismiss_notice';
	private const RETRY_ACTION   = 'vplens_retry_migration';

	/**
	 * Notices a user can dismiss, keyed by id.
	 */
	private const DISMISSIBLE = array( 'tracking_settings_applied' );

	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings service.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
		add_action( 'admin_post_' . self::DISMISS_ACTION, array( $this, 'handle_dismiss' ) );
		add_action( 'admin_post_' . self::RETRY_ACTION, array( $this, 'handle_retry' ) );
	}

	/**
	 * Print the notices that apply to the current screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( Constants::CAPABILITY ) || ! $this->is_relevant_screen() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only result flag.
		$result = isset( $_GET['vplens_migration'] ) ? sanitize_key( wp_unslash( $_GET['vplens_migration'] ) ) : '';

		if ( 'done' === $result ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'SearchLens finished updating its database.', 'search-analytics-insights' ) . '</p></div>';
		}

		$failed = get_transient( Constants::TRANSIENT_MIGRATION_FAILED );
		if ( false !== $failed ) {
			$this->render_migration_failed( (string) $failed );
		}

		$pending = get_option( Constants::OPTION_NOTICES, array() );
		if ( is_array( $pending ) && in_array( 'tracking_settings_applied', $pending, true ) ) {
			$this->render_tracking_settings_applied();
		}
	}

	/**
	 * Remove a dismissible notice for everyone, then return to the previous screen.
	 *
	 * @return void
	 */
	public function handle_dismiss(): void {
		$notice = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '';

		if ( ! current_user_can( Constants::CAPABILITY ) || ! in_array( $notice, self::DISMISSIBLE, true ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'search-analytics-insights' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::DISMISS_ACTION . '_' . $notice );

		$pending = get_option( Constants::OPTION_NOTICES, array() );
		if ( is_array( $pending ) ) {
			$pending = array_values( array_diff( $pending, array( $notice ) ) );

			if ( empty( $pending ) ) {
				delete_option( Constants::OPTION_NOTICES );
			} else {
				update_option( Constants::OPTION_NOTICES, $pending, false );
			}
		}

		wp_safe_redirect( $this->return_url() );
		exit;
	}

	/**
	 * Retry a failed database update now instead of waiting for the back-off.
	 *
	 * @return void
	 */
	public function handle_retry(): void {
		if ( ! current_user_can( Constants::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'search-analytics-insights' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::RETRY_ACTION );

		delete_transient( Constants::TRANSIENT_MIGRATION_FAILED );
		$done = Migrator::maybe_migrate();

		wp_safe_redirect( add_query_arg( 'vplens_migration', $done ? 'done' : 'failed', $this->return_url() ) );
		exit;
	}

	/**
	 * Whether notices belong on the current screen.
	 *
	 * @return bool
	 */
	private function is_relevant_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen ) {
			return false;
		}

		return 'plugins' === $screen->id || false !== strpos( (string) $screen->id, 'vplens' );
	}

	/**
	 * Print the failed database update notice.
	 *
	 * @param string $version Version whose step failed.
	 *
	 * @return void
	 */
	private function render_migration_failed( string $version ): void {
		$retry_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'   => self::RETRY_ACTION,
					'redirect' => rawurlencode( $this->current_url() ),
				),
				admin_url( 'admin-post.php' )
			),
			self::RETRY_ACTION
		);
		?>
		<div class="notice notice-error">
			<p>
				<strong><?php esc_html_e( 'SearchLens could not finish updating its database.', 'search-analytics-insights' ); ?></strong>
				<?php
				printf(
					/* translators: %s: plugin version of the failed update. */
					esc_html__( 'The update to version %s stopped. Searches may not be recorded until it finishes. It is retried automatically every hour.', 'search-analytics-insights' ),
					esc_html( $version )
				);
				?>
			</p>
			<p>
				<a class="button" href="<?php echo esc_url( $retry_url ); ?>"><?php esc_html_e( 'Try again now', 'search-analytics-insights' ); ?></a>
				<?php esc_html_e( 'If it keeps failing, check that the database user can create and alter tables.', 'search-analytics-insights' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Print the notice explaining that tracking settings now take effect.
	 *
	 * @return void
	 */
	private function render_tracking_settings_applied(): void {
		$analytics   = $this->settings->get_analytics_settings();
		$dismiss_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'   => self::DISMISS_ACTION,
					'notice'   => 'tracking_settings_applied',
					'redirect' => rawurlencode( $this->current_url() ),
				),
				admin_url( 'admin-post.php' )
			),
			self::DISMISS_ACTION . '_tracking_settings_applied'
		);
		?>
		<div class="notice notice-info vplens-upgrade-notice">
			<p><strong><?php esc_html_e( 'SearchLens now follows your tracking settings.', 'search-analytics-insights' ); ?></strong></p>
			<p><?php esc_html_e( 'Earlier versions recorded every search, whatever the settings said. From now on:', 'search-analytics-insights' ); ?></p>
			<ul class="ul-disc">
				<?php if ( empty( $analytics['track_logged_in_users'] ) ) : ?>
					<li><?php esc_html_e( 'Searches by logged-in users are not recorded, because "Track logged-in users" is off.', 'search-analytics-insights' ); ?></li>
				<?php endif; ?>
				<?php if ( empty( $analytics['track_guests'] ) ) : ?>
					<li><?php esc_html_e( 'Searches by visitors who are not logged in are not recorded, because "Track guests" is off.', 'search-analytics-insights' ); ?></li>
				<?php endif; ?>
				<li><?php esc_html_e( 'Searches by bots, and search terms that look like web addresses or email addresses, are skipped. You can change this in the settings.', 'search-analytics-insights' ); ?></li>
				<?php if ( Constants::TRACKING_MODE_STANDARD === $this->settings->get_tracking_mode() ) : ?>
					<li><?php esc_html_e( 'Your tracking mode is "Standard", as before: a session cookie groups searches. The new "Cookie-free" mode records searches without any cookie.', 'search-analytics-insights' ); ?></li>
				<?php endif; ?>
			</ul>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=vplens-settings#vplens-section-vplens_analytics' ) ); ?>"><?php esc_html_e( 'Review tracking settings', 'search-analytics-insights' ); ?></a>
				<a class="button" href="<?php echo esc_url( $dismiss_url ); ?>"><?php esc_html_e( 'Dismiss', 'search-analytics-insights' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * The admin URL of the current request, for returning after an action.
	 *
	 * @return string
	 */
	private function current_url(): string {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		return remove_query_arg( array( 'vplens_migration' ), '' !== $uri ? $uri : admin_url( 'admin.php?page=vplens' ) );
	}

	/**
	 * Where to go after an action: the screen it was started from.
	 *
	 * @return string
	 */
	private function return_url(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The caller verified the nonce.
		$redirect = isset( $_GET['redirect'] ) ? esc_url_raw( wp_unslash( $_GET['redirect'] ) ) : '';

		return wp_validate_redirect( $redirect, admin_url( 'admin.php?page=vplens' ) );
	}
}
