<?php
/**
 * Tests for the tracking policy (B1: the tracking settings are honoured).
 *
 * @package VPLens
 */

use VPLens\Admin\Settings;
use VPLens\Core\Constants;
use VPLens\Tracking\TrackingPolicy;

/**
 * TrackingPolicy tests.
 */
class Test_Tracking_Policy extends VPLens_Test_Case {
	/**
	 * Policy for the current settings.
	 *
	 * @return TrackingPolicy
	 */
	private function policy(): TrackingPolicy {
		return new TrackingPolicy( new Settings() );
	}

	/**
	 * A new install records guest searches without a cookie.
	 *
	 * @return void
	 */
	public function test_defaults_track_guests_cookie_free() {
		$policy = $this->policy();

		$this->assertSame( Constants::TRACKING_MODE_COOKIE_FREE, $policy->get_mode() );
		$this->assertTrue( $policy->should_track( 'shoes' ) );
		$this->assertNull( $policy->get_or_create_session_id() );
	}

	/**
	 * Off records nothing.
	 *
	 * @return void
	 */
	public function test_mode_off() {
		$this->set_analytics( array( 'tracking_mode' => Constants::TRACKING_MODE_OFF ) );

		$this->assertFalse( $this->policy()->should_track( 'shoes' ) );
	}

	/**
	 * B1: "Track logged-in users" off skips logged-in searches.
	 *
	 * @return void
	 */
	public function test_logged_in_users_follow_setting() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$this->assertFalse( $this->policy()->should_track( 'shoes' ), 'off by default' );

		$this->set_analytics( array( 'track_logged_in_users' => true ) );
		$this->assertTrue( $this->policy()->should_track( 'shoes' ) );
	}

	/**
	 * B1: "Track guests" off skips guest searches.
	 *
	 * @return void
	 */
	public function test_guests_follow_setting() {
		$this->set_analytics( array( 'track_guests' => false ) );

		$this->assertFalse( $this->policy()->should_track( 'shoes' ) );
	}

	/**
	 * Excluded roles are never recorded.
	 *
	 * @return void
	 */
	public function test_excluded_roles() {
		$this->set_analytics(
			array(
				'track_logged_in_users' => true,
				'excluded_roles'        => array( 'administrator' ),
			)
		);

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertFalse( $this->policy()->should_track( 'shoes' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertTrue( $this->policy()->should_track( 'shoes' ) );
	}

	/**
	 * Bots, scripts and requests without a user agent are skipped.
	 *
	 * @return void
	 */
	public function test_bots_are_skipped() {
		$policy = $this->policy();

		$this->assertFalse( $policy->should_track( 'shoes', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)' ) );
		$this->assertFalse( $policy->should_track( 'shoes', 'curl/8.4.0' ) );
		$this->assertFalse( $policy->should_track( 'shoes', '' ) );
		$this->assertTrue( $policy->should_track( 'shoes', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Firefox/133.0' ) );

		$this->set_analytics( array( 'exclude_bots' => false ) );
		$this->assertTrue( $this->policy()->should_track( 'shoes', 'curl/8.4.0' ) );
	}

	/**
	 * Web and email addresses are skipped while the option is on.
	 *
	 * @return void
	 */
	public function test_url_and_email_terms() {
		$this->assertFalse( $this->policy()->should_track( 'someone@example.com' ) );

		$this->set_analytics( array( 'exclude_url_email_terms' => false ) );
		$this->assertTrue( $this->policy()->should_track( 'someone@example.com' ) );
	}

	/**
	 * Blocked terms, including wildcards, are skipped.
	 *
	 * @return void
	 */
	public function test_blocked_terms() {
		$this->set_analytics( array( 'blocked_terms' => "casino\n*viagra*" ) );
		$policy = $this->policy();

		$this->assertFalse( $policy->should_track( 'Casino' ) );
		$this->assertFalse( $policy->should_track( 'buy viagra now' ) );
		$this->assertTrue( $policy->should_track( 'casino royale' ) );
	}

	/**
	 * Empty terms are never recorded.
	 *
	 * @return void
	 */
	public function test_empty_term() {
		$this->assertFalse( $this->policy()->should_track( '   ' ) );
	}

	/**
	 * Developers can veto a search.
	 *
	 * @return void
	 */
	public function test_filter_can_veto() {
		add_filter( 'vplens_should_track_search', '__return_false' );

		$this->assertFalse( $this->policy()->should_track( 'shoes' ) );

		remove_filter( 'vplens_should_track_search', '__return_false' );
	}

	/**
	 * Standard mode keeps a valid session cookie value and rejects junk.
	 *
	 * @return void
	 */
	public function test_standard_mode_session_id() {
		$this->set_analytics( array( 'tracking_mode' => Constants::TRACKING_MODE_STANDARD ) );

		$valid                             = str_repeat( 'ab', 32 );
		$_COOKIE[ Constants::COOKIE_NAME ] = $valid;
		$this->assertSame( $valid, $this->policy()->get_session_id() );

		$_COOKIE[ Constants::COOKIE_NAME ] = '<script>';
		$this->assertNull( $this->policy()->get_session_id() );

		unset( $_COOKIE[ Constants::COOKIE_NAME ] );
	}
}
