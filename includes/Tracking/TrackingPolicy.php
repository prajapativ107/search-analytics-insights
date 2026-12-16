<?php
/**
 * Tracking policy.
 *
 * @package VPLens
 */

namespace VPLens\Tracking;

use VPLens\Admin\Settings;
use VPLens\Core\Constants;

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether a search may be recorded and manages the optional session cookie.
 *
 * Every recording path (native search, live search, clicks) asks this class,
 * so the tracking settings apply everywhere.
 */
final class TrackingPolicy {
	private const COOKIE_LIFETIME = 30 * MINUTE_IN_SECONDS;

	/**
	 * User agent fragments of crawlers, monitors and scripted clients.
	 */
	private const BOT_PATTERN = '/bot|crawl|spider|slurp|bingpreview|facebookexternalhit|headless|lighthouse|pingdom|uptime|curl|wget|python-requests|python-urllib|aiohttp|httpclient|scrapy|go-http-client|okhttp|libwww-perl|node-fetch|axios|phantomjs|java\//i';

	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings instance.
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
		// Tell the WP Consent API that this plugin checks consent before setting its cookie.
		add_filter( 'wp_consent_api_registered_' . Constants::plugin_basename(), '__return_true' );
	}

	/**
	 * Get the active tracking mode.
	 *
	 * @return string
	 */
	public function get_mode(): string {
		return $this->settings->get_tracking_mode();
	}

	/**
	 * Check whether a search for this term, by the current visitor, may be recorded.
	 *
	 * @param string      $term       Search term.
	 * @param string|null $user_agent User agent; the current request's when null.
	 *
	 * @return bool
	 */
	public function should_track( string $term, ?string $user_agent = null ): bool {
		$settings = $this->settings->get_analytics_settings();
		$allowed  = $this->is_allowed( $term, $settings, $user_agent );

		/**
		 * Filters whether a search is recorded.
		 *
		 * @param bool   $allowed Whether the search is recorded.
		 * @param string $term    Search term.
		 */
		return (bool) apply_filters( 'vplens_should_track_search', $allowed, $term );
	}

	/**
	 * Apply the tracking settings.
	 *
	 * @param string               $term       Search term.
	 * @param array<string, mixed> $settings   Analytics settings.
	 * @param string|null          $user_agent User agent.
	 *
	 * @return bool
	 */
	private function is_allowed( string $term, array $settings, ?string $user_agent ): bool {
		if ( Constants::TRACKING_MODE_OFF === $settings['tracking_mode'] ) {
			return false;
		}

		if ( '' === trim( $term ) ) {
			return false;
		}

		if ( is_user_logged_in() ) {
			if ( empty( $settings['track_logged_in_users'] ) ) {
				return false;
			}

			$roles = (array) wp_get_current_user()->roles;

			if ( array_intersect( $roles, (array) $settings['excluded_roles'] ) ) {
				return false;
			}
		} elseif ( empty( $settings['track_guests'] ) ) {
			return false;
		}

		if ( ! empty( $settings['exclude_bots'] ) && self::is_bot( null === $user_agent ? self::current_user_agent() : $user_agent ) ) {
			return false;
		}

		if ( ! empty( $settings['exclude_url_email_terms'] ) && TermFilter::looks_like_url_or_email( $term ) ) {
			return false;
		}

		return ! TermFilter::matches_any( $term, (array) $settings['blocked_terms'] );
	}

	/**
	 * Check whether a user agent belongs to a bot or script.
	 *
	 * An empty user agent is treated as a bot: browsers always send one.
	 *
	 * @param string $user_agent User agent.
	 *
	 * @return bool
	 */
	public static function is_bot( string $user_agent ): bool {
		$user_agent = trim( $user_agent );

		return '' === $user_agent || 1 === preg_match( self::BOT_PATTERN, $user_agent );
	}

	/**
	 * Get the current request's user agent.
	 *
	 * @return string
	 */
	private static function current_user_agent(): string {
		return isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	}

	/**
	 * Get the visitor's session ID for a new search event, setting the cookie if needed.
	 *
	 * Only Standard mode uses a session ID, and only with statistics consent
	 * when a WP Consent API plugin is active. Cookie-free mode always
	 * returns null and never reads or writes a cookie.
	 *
	 * The cookie expires 30 minutes after the visitor's last recorded search,
	 * so it links the searches of one visit, not visits over weeks.
	 *
	 * @return string|null
	 */
	public function get_or_create_session_id(): ?string {
		if ( Constants::TRACKING_MODE_STANDARD !== $this->get_mode() || ! self::has_statistics_consent() ) {
			return null;
		}

		$existing   = $this->get_session_id();
		$session_id = null === $existing ? hash( 'sha256', wp_generate_uuid4() . wp_rand() . microtime( true ) ) : $existing;

		if ( headers_sent() ) {
			return $existing;
		}

		setcookie(
			Constants::COOKIE_NAME,
			$session_id,
			array(
				'expires'  => time() + self::COOKIE_LIFETIME,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);

		$_COOKIE[ Constants::COOKIE_NAME ] = $session_id;

		return $session_id;
	}

	/**
	 * Get the visitor's existing session ID, without setting a cookie.
	 *
	 * @return string|null
	 */
	public function get_session_id(): ?string {
		if ( Constants::TRACKING_MODE_STANDARD !== $this->get_mode() || ! self::has_statistics_consent() ) {
			return null;
		}

		foreach ( array( Constants::COOKIE_NAME, Constants::LEGACY_COOKIE_NAME ) as $name ) {
			if ( empty( $_COOKIE[ $name ] ) ) {
				continue;
			}

			$value = sanitize_text_field( wp_unslash( (string) $_COOKIE[ $name ] ) );

			if ( 1 === preg_match( '/^[a-f0-9]{64}$/', $value ) ) {
				return $value;
			}
		}

		return null;
	}

	/**
	 * Check statistics consent through the WP Consent API, when it is installed.
	 *
	 * @return bool True when consent is given or no consent API is active.
	 */
	public static function has_statistics_consent(): bool {
		if ( ! function_exists( 'wp_has_consent' ) ) {
			return true;
		}

		return (bool) wp_has_consent( 'statistics' );
	}
}
