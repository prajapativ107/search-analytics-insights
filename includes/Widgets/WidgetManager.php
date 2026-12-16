<?php
/**
 * Widget manager.
 *
 * @package VPLens
 */

namespace VPLens\Widgets;

use VPLens\Admin\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Registers plugin widgets.
 */
final class WidgetManager {
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings helper.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Register hooks.
	 *
	 * The widget itself is registered by register(), which the plugin hooks to
	 * `widgets_init` before `init`. This method is kept for compatibility.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		if ( ! did_action( 'widgets_init' ) ) {
			add_action( 'widgets_init', array( $this, 'register_widgets' ) );
		}
	}

	/**
	 * Register the plugin widgets.
	 *
	 * @return void
	 */
	public function register_widgets(): void {
		SearchWidget::set_settings( $this->settings );
		register_widget( SearchWidget::class );
	}

	/**
	 * Register the plugin widgets on `widgets_init`.
	 *
	 * WordPress fires `widgets_init` during `init` at priority 1, before the
	 * plugin boots its modules at priority 5, so this runs from a hook added
	 * when the plugin loads.
	 *
	 * @return void
	 */
	public static function register(): void {
		( new self( new Settings() ) )->register_widgets();
	}
}
