<?php
/**
 * Tests for saving settings (B2, B3, B8).
 *
 * @package VPLens
 */

use VPLens\Admin\Settings;

/**
 * Settings sanitizer tests.
 */
class Test_Settings extends VPLens_Test_Case {
	/**
	 * B3: saving the Search Settings screen keeps the design settings.
	 *
	 * @return void
	 */
	public function test_saving_one_screen_keeps_other_sections() {
		$this->save_settings(
			array(
				'_sections' => 'design',
				'design'    => array( 'button' => array( 'bg_color' => '#ff0000' ) ),
			)
		);

		$this->save_settings(
			array(
				'_sections'   => 'search_form,analytics',
				'search_form' => array(
					'placeholder' => 'Find it',
					'button_text' => 'Go',
					'show_button' => '1',
				),
				'analytics'   => array( 'track_guests' => '1' ),
			)
		);

		$settings = ( new Settings() )->get_settings();

		$this->assertSame( '#ff0000', $settings['design']['button']['bg_color'], 'design kept' );
		$this->assertSame( 'Find it', $settings['search_form']['placeholder'] );
	}

	/**
	 * A checkbox that a screen does not send is off.
	 *
	 * @return void
	 */
	public function test_unsent_checkbox_is_off() {
		$this->save_settings(
			array(
				'_sections' => 'analytics',
				'analytics' => array( 'track_guests' => '1' ),
			)
		);

		$analytics = ( new Settings() )->get_analytics_settings();

		$this->assertTrue( $analytics['track_guests'] );
		$this->assertFalse( $analytics['exclude_bots'], 'not sent, so off' );
	}

	/**
	 * B8: a saved list replaces the default list instead of merging with it.
	 *
	 * @return void
	 */
	public function test_lists_replace_defaults() {
		$this->save_settings(
			array(
				'_sections'      => 'search_sources',
				'search_sources' => array( 'searchable_post_types' => array( 'page' ) ),
			)
		);

		$this->assertSame( array( 'page' ), ( new Settings() )->get_searchable_post_types() );
	}

	/**
	 * B2: the WooCommerce section keeps all its keys after a save.
	 *
	 * @return void
	 */
	public function test_woocommerce_section_is_sanitized_in_full() {
		$this->save_settings(
			array(
				'_sections'   => 'woocommerce',
				'woocommerce' => array(
					'enabled'       => '1',
					'search_fields' => array( 'title', 'sku', 'not-a-field' ),
					'show_price'    => '1',
				),
			)
		);

		$wc = ( new Settings() )->get_woocommerce_settings();

		$this->assertTrue( $wc['enabled'] );
		$this->assertSame( array( 'title', 'sku' ), array_values( $wc['search_fields'] ) );
		$this->assertTrue( $wc['show_price'] );
		$this->assertFalse( $wc['show_stock'] );
		$this->assertArrayHasKey( 'show_view_all', $wc );
		$this->assertArrayNotHasKey( 'focus_overlay', $wc );
	}

	/**
	 * A call from code merges into the stored values.
	 *
	 * @return void
	 */
	public function test_code_update_merges() {
		$this->set_analytics( array( 'track_logged_in_users' => true ) );
		$this->set_analytics( array( 'search_retention_period' => 90 ) );

		$analytics = ( new Settings() )->get_analytics_settings();

		$this->assertTrue( $analytics['track_logged_in_users'] );
		$this->assertSame( 90, $analytics['search_retention_period'] );
		$this->assertTrue( $analytics['exclude_bots'], 'default kept' );
	}

	/**
	 * Invalid values are corrected.
	 *
	 * @return void
	 */
	public function test_invalid_values_are_corrected() {
		$this->save_settings(
			array(
				'_sections'    => 'analytics,public_lists',
				'analytics'    => array(
					'tracking_mode'  => 'spy',
					'excluded_roles' => array( 'administrator', 'not-a-role' ),
					'blocked_terms'  => "  Casino \ncasino\n*",
				),
				'public_lists' => array(
					'min_count' => '-4',
					'mode'      => 'everything',
				),
			)
		);

		$settings = ( new Settings() )->get_settings();

		$this->assertSame( 'cookie_free', $settings['analytics']['tracking_mode'] );
		$this->assertSame( array( 'administrator' ), $settings['analytics']['excluded_roles'] );
		$this->assertSame( array( 'casino' ), $settings['analytics']['blocked_terms'] );
		$this->assertSame( 1, $settings['public_lists']['min_count'] );
		$this->assertSame( 'auto', $settings['public_lists']['mode'] );
	}
}
