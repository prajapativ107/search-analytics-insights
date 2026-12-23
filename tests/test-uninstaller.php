<?php
/**
 * Tests for the uninstall clean-up.
 *
 * @package VPLens
 */

use VPLens\Core\Constants;
use VPLens\Core\Uninstaller;

/**
 * Uninstaller tests.
 *
 * The table drop is not called here: DDL would end the test transaction.
 */
class Test_Uninstaller extends VPLens_Test_Case {
	/**
	 * Call a private static step of the uninstaller.
	 *
	 * @param string $method Method name.
	 *
	 * @return void
	 */
	private function run_step( string $method ) {
		$step = new ReflectionMethod( Uninstaller::class, $method );

		if ( PHP_VERSION_ID < 80100 ) {
			$step->setAccessible( true );
		}

		$step->invoke( null );
	}

	/**
	 * Options, widget settings and cached lists are removed.
	 *
	 * @return void
	 */
	public function test_options_and_cached_lists_are_removed() {
		$widget_option = 'widget_' . Constants::WIDGET_ID_BASE;

		update_option( $widget_option, array( '_multiwidget' => 1 ) );
		update_option( Constants::OPTION_SETTINGS, array( 'analytics' => array() ) );
		update_option( Constants::OPTION_NOTICES, array( 'tracking_settings_applied' ) );
		update_option( Constants::OPTION_FIXES, array() );
		set_transient( 'vplens_terms_test', array( 'shoes' ), HOUR_IN_SECONDS );

		$this->run_step( 'delete_options' );
		$this->run_step( 'delete_transients' );

		$this->assertFalse( get_option( $widget_option ) );
		$this->assertFalse( get_option( Constants::OPTION_SETTINGS ) );
		$this->assertFalse( get_option( Constants::OPTION_NOTICES ) );
		$this->assertFalse( get_option( Constants::OPTION_FIXES ) );

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$left = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", '%' . $wpdb->esc_like( 'vplens_terms_' ) . '%' ) );
		$this->assertSame( 0, $left, 'cached lists are deleted' );
	}

	/**
	 * The widget is registered under the ID the uninstaller cleans up.
	 *
	 * @return void
	 */
	public function test_widget_uses_the_shared_id() {
		global $wp_widget_factory;

		$this->assertArrayHasKey( 'VPLens\\Widgets\\SearchWidget', $wp_widget_factory->widgets );
		$this->assertSame( Constants::WIDGET_ID_BASE, $wp_widget_factory->widgets['VPLens\\Widgets\\SearchWidget']->id_base );
	}
}
