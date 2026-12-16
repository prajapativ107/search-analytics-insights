<?php
/**
 * Plugin settings.
 *
 * @package VPLens
 */

namespace VPLens\Admin;

use VPLens\Core\Constants;
use VPLens\Tracking\TermFilter;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and renders plugin settings.
 */
final class Settings {
	private const SETTINGS_GROUP                  = 'vplens_settings';
	private const PAGE_SLUG                       = 'vplens';
	private const SECTION_SEARCH_FORM             = 'vplens_search_form';
	private const SECTION_AJAX_SEARCH             = 'vplens_ajax_search';
	private const SECTION_SEARCH_RESULTS          = 'vplens_search_results';
	private const SECTION_SEARCH_SOURCES          = 'vplens_search_sources';
	private const SECTION_ANALYTICS               = 'vplens_analytics';
	private const SECTION_WOOCOMMERCE             = 'vplens_woocommerce';
	private const SECTION_PUBLIC_LISTS            = 'vplens_public_lists';
	private const DEFAULT_PLACEHOLDER             = 'Search posts and pages...';
	private const DEFAULT_BUTTON_TEXT             = 'Search';
	private const DEFAULT_NO_RESULTS_MESSAGE      = 'No results found.';
	private const DEFAULT_MAX_RESULTS             = 10;
	private const DEFAULT_MINIMUM_CHARACTERS      = 2;
	private const DEFAULT_DEBOUNCE_TIME           = 300;
	private const DEFAULT_SEARCH_RETENTION_PERIOD = 30;
	private const DEFAULT_PUBLIC_MIN_COUNT        = 2;

	/**
	 * Option sections, in storage order.
	 */
	public const SECTIONS = array( 'search_form', 'ajax_search', 'search_results', 'search_sources', 'analytics', 'public_lists', 'woocommerce', 'design' );

	/**
	 * Checkbox keys per section. A checkbox that is not ticked is not sent by
	 * the browser, so a submitted section without the key means "off".
	 * Design keys are "group.key".
	 */
	private const BOOLEAN_KEYS = array(
		'search_form'    => array( 'show_button' ),
		'ajax_search'    => array( 'enabled' ),
		'search_results' => array( 'show_featured_images', 'show_post_type_label' ),
		'search_sources' => array( 'load_all_public_post_types' ),
		'analytics'      => array( 'track_logged_in_users', 'track_guests', 'exclude_bots', 'exclude_url_email_terms' ),
		'public_lists'   => array(),
		'woocommerce'    => array( 'enabled', 'show_price', 'show_stock', 'show_sku', 'show_sale_badge', 'show_featured_badge', 'show_view_all', 'show_loader' ),
		'design'         => array( 'button.show_icon', 'icon.show' ),
	);

	/**
	 * Multi-checkbox keys per section. When none is ticked the key is not sent.
	 */
	private const LIST_KEYS = array(
		'search_sources' => array( 'searchable_post_types' ),
		'analytics'      => array( 'excluded_roles' ),
		'woocommerce'    => array( 'search_fields' ),
	);

	/**
	 * Normalized settings for the current request, keyed on the stored value.
	 *
	 * @var array{key: mixed, value: array<string, array<string, mixed>>|null}
	 */
	private static array $cache    = array(
		'key'   => null,
		'value' => null,
	);
	private const DISALLOWED_TYPES = array(
		'revision',
		'nav_menu_item',
		'attachment',
		'custom_css',
		'customize_changeset',
		'oembed_cache',
		'wp_block',
		'wp_template',
		'wp_template_part',
		'wp_navigation',
		'wp_global_styles',
		'wp_font_family',
		'wp_font_face',
		'wp_pattern',
	);

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Register settings, sections, and fields.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		register_setting(
			self::SETTINGS_GROUP,
			Constants::OPTION_SETTINGS,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => $this->get_default_settings(),
			)
		);

		add_settings_section(
			self::SECTION_SEARCH_FORM,
			__( 'Search Form', 'search-analytics-insights' ),
			array( $this, 'render_search_form_section_description' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			'placeholder',
			__( 'Placeholder text', 'search-analytics-insights' ),
			array( $this, 'render_placeholder_field' ),
			self::PAGE_SLUG,
			self::SECTION_SEARCH_FORM,
			array( 'label_for' => $this->field_id( 'search_form', 'placeholder' ) )
		);

		add_settings_field(
			'button_text',
			__( 'Button text', 'search-analytics-insights' ),
			array( $this, 'render_button_text_field' ),
			self::PAGE_SLUG,
			self::SECTION_SEARCH_FORM,
			array( 'label_for' => $this->field_id( 'search_form', 'button_text' ) )
		);

		add_settings_field(
			'show_button',
			__( 'Show button', 'search-analytics-insights' ),
			array( $this, 'render_show_button_field' ),
			self::PAGE_SLUG,
			self::SECTION_SEARCH_FORM
		);

		add_settings_section(
			self::SECTION_AJAX_SEARCH,
			__( 'AJAX Search', 'search-analytics-insights' ),
			array( $this, 'render_ajax_search_section_description' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			'enabled',
			__( 'Enable AJAX search', 'search-analytics-insights' ),
			array( $this, 'render_ajax_enabled_field' ),
			self::PAGE_SLUG,
			self::SECTION_AJAX_SEARCH
		);

		add_settings_field(
			'minimum_characters',
			__( 'Minimum characters', 'search-analytics-insights' ),
			array( $this, 'render_minimum_characters_field' ),
			self::PAGE_SLUG,
			self::SECTION_AJAX_SEARCH,
			array( 'label_for' => $this->field_id( 'ajax_search', 'minimum_characters' ) )
		);

		add_settings_field(
			'maximum_results',
			__( 'Maximum results', 'search-analytics-insights' ),
			array( $this, 'render_maximum_results_field' ),
			self::PAGE_SLUG,
			self::SECTION_AJAX_SEARCH,
			array( 'label_for' => $this->field_id( 'ajax_search', 'maximum_results' ) )
		);

		add_settings_field(
			'debounce_time',
			__( 'Debounce time', 'search-analytics-insights' ),
			array( $this, 'render_debounce_time_field' ),
			self::PAGE_SLUG,
			self::SECTION_AJAX_SEARCH,
			array( 'label_for' => $this->field_id( 'ajax_search', 'debounce_time' ) )
		);

		add_settings_section(
			self::SECTION_SEARCH_RESULTS,
			__( 'Search Results', 'search-analytics-insights' ),
			array( $this, 'render_search_results_section_description' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			'show_featured_images',
			__( 'Show featured images', 'search-analytics-insights' ),
			array( $this, 'render_show_featured_images_field' ),
			self::PAGE_SLUG,
			self::SECTION_SEARCH_RESULTS
		);

		add_settings_field(
			'show_post_type_label',
			__( 'Show post type label', 'search-analytics-insights' ),
			array( $this, 'render_show_post_type_label_field' ),
			self::PAGE_SLUG,
			self::SECTION_SEARCH_RESULTS
		);

		add_settings_section(
			self::SECTION_SEARCH_SOURCES,
			__( 'Search Sources', 'search-analytics-insights' ),
			array( $this, 'render_search_sources_section_description' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			'load_all_public_post_types',
			__( 'Automatically load all public post types', 'search-analytics-insights' ),
			array( $this, 'render_load_all_public_post_types_field' ),
			self::PAGE_SLUG,
			self::SECTION_SEARCH_SOURCES
		);

		add_settings_field(
			'searchable_post_types',
			__( 'Allow selecting searchable post types', 'search-analytics-insights' ),
			array( $this, 'render_searchable_post_types_field' ),
			self::PAGE_SLUG,
			self::SECTION_SEARCH_SOURCES
		);

		add_settings_section(
			self::SECTION_ANALYTICS,
			__( 'Analytics', 'search-analytics-insights' ),
			array( $this, 'render_analytics_section_description' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			'tracking_mode',
			__( 'Tracking mode', 'search-analytics-insights' ),
			array( $this, 'render_tracking_mode_field' ),
			self::PAGE_SLUG,
			self::SECTION_ANALYTICS
		);

		add_settings_field(
			'track_guests',
			__( 'Track guests', 'search-analytics-insights' ),
			array( $this, 'render_track_guests_field' ),
			self::PAGE_SLUG,
			self::SECTION_ANALYTICS
		);

		add_settings_field(
			'track_logged_in_users',
			__( 'Track logged-in users', 'search-analytics-insights' ),
			array( $this, 'render_track_logged_in_users_field' ),
			self::PAGE_SLUG,
			self::SECTION_ANALYTICS
		);

		add_settings_field(
			'excluded_roles',
			__( 'Exclude roles', 'search-analytics-insights' ),
			array( $this, 'render_excluded_roles_field' ),
			self::PAGE_SLUG,
			self::SECTION_ANALYTICS
		);

		add_settings_field(
			'exclude_bots',
			__( 'Exclude bots', 'search-analytics-insights' ),
			array( $this, 'render_exclude_bots_field' ),
			self::PAGE_SLUG,
			self::SECTION_ANALYTICS
		);

		add_settings_field(
			'exclude_url_email_terms',
			__( 'Exclude links and emails', 'search-analytics-insights' ),
			array( $this, 'render_exclude_url_email_terms_field' ),
			self::PAGE_SLUG,
			self::SECTION_ANALYTICS
		);

		add_settings_field(
			'blocked_terms',
			__( 'Blocked terms', 'search-analytics-insights' ),
			array( $this, 'render_blocked_terms_field' ),
			self::PAGE_SLUG,
			self::SECTION_ANALYTICS,
			array( 'label_for' => $this->field_id( 'analytics', 'blocked_terms' ) )
		);

		add_settings_field(
			'search_retention_period',
			__( 'Search retention period', 'search-analytics-insights' ),
			array( $this, 'render_search_retention_period_field' ),
			self::PAGE_SLUG,
			self::SECTION_ANALYTICS,
			array( 'label_for' => $this->field_id( 'analytics', 'search_retention_period' ) )
		);

		add_settings_section(
			self::SECTION_PUBLIC_LISTS,
			__( 'Popular & Trending Lists', 'search-analytics-insights' ),
			array( $this, 'render_public_lists_section_description' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			'public_min_count',
			__( 'Minimum searches', 'search-analytics-insights' ),
			array( $this, 'render_public_min_count_field' ),
			self::PAGE_SLUG,
			self::SECTION_PUBLIC_LISTS,
			array( 'label_for' => $this->field_id( 'public_lists', 'min_count' ) )
		);

		add_settings_field(
			'public_mode',
			__( 'Terms to show', 'search-analytics-insights' ),
			array( $this, 'render_public_mode_field' ),
			self::PAGE_SLUG,
			self::SECTION_PUBLIC_LISTS
		);

		add_settings_field(
			'public_approved_terms',
			__( 'Approved terms', 'search-analytics-insights' ),
			array( $this, 'render_public_approved_terms_field' ),
			self::PAGE_SLUG,
			self::SECTION_PUBLIC_LISTS,
			array( 'label_for' => $this->field_id( 'public_lists', 'approved_terms' ) )
		);

		add_settings_section(
			self::SECTION_WOOCOMMERCE,
			__( 'WooCommerce Search Settings', 'search-analytics-insights' ),
			array( $this, 'render_woocommerce_section_description' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			'wc_enabled',
			__( 'Enable WooCommerce Search', 'search-analytics-insights' ),
			array( $this, 'render_wc_enabled_field' ),
			self::PAGE_SLUG,
			self::SECTION_WOOCOMMERCE
		);

		add_settings_field(
			'wc_search_fields',
			__( 'Search Fields', 'search-analytics-insights' ),
			array( $this, 'render_wc_search_fields_field' ),
			self::PAGE_SLUG,
			self::SECTION_WOOCOMMERCE
		);

		add_settings_field(
			'wc_display_options',
			__( 'Display Options', 'search-analytics-insights' ),
			array( $this, 'render_wc_display_options_field' ),
			self::PAGE_SLUG,
			self::SECTION_WOOCOMMERCE
		);
	}

	/**
	 * Render the Search Form section description.
	 *
	 * @return void
	 */
	public function render_search_form_section_description(): void {
		echo '<p>' . esc_html__( 'Set the default search form copy and visual style.', 'search-analytics-insights' ) . '</p>';
	}

	/**
	 * Render the AJAX Search section description.
	 *
	 * @return void
	 */
	public function render_ajax_search_section_description(): void {
		echo '<p>' . esc_html__( 'Control how quickly live search appears and how many results it returns.', 'search-analytics-insights' ) . '</p>';
	}

	/**
	 * Render the Search Results section description.
	 *
	 * @return void
	 */
	public function render_search_results_section_description(): void {
		echo '<p>' . esc_html__( 'Adjust what visitors see in live search result items.', 'search-analytics-insights' ) . '</p>';
	}

	/**
	 * Render the Search Sources section description.
	 *
	 * @return void
	 */
	public function render_search_sources_section_description(): void {
		echo '<p>' . esc_html__( 'Choose which public content types should be searchable.', 'search-analytics-insights' ) . '</p>';
	}

	/**
	 * Render the Analytics section description.
	 *
	 * @return void
	 */
	public function render_analytics_section_description(): void {
		echo '<p>' . esc_html__( 'Choose which searches are recorded, what is stored about the visitor, and how long records are kept.', 'search-analytics-insights' ) . '</p>';
	}

	/**
	 * Render the public lists section description.
	 *
	 * @return void
	 */
	public function render_public_lists_section_description(): void {
		echo '<p>' . esc_html__( 'Control what the [searchlens_popular] and [searchlens_trending] shortcodes show to visitors. Only searches that returned results are listed. Blocked terms, and terms that look like links or email addresses, are never shown.', 'search-analytics-insights' ) . '</p>';
	}

	/**
	 * Render the placeholder field.
	 *
	 * @return void
	 */
	public function render_placeholder_field(): void {
		$settings = $this->get_search_form_settings();
		$this->render_text_field(
			$this->field_id( 'search_form', 'placeholder' ),
			$this->field_name( 'search_form', 'placeholder' ),
			(string) $settings['placeholder'],
			__( 'Text displayed inside the search input before typing.', 'search-analytics-insights' )
		);
	}

	/**
	 * Render the button text field.
	 *
	 * @return void
	 */
	public function render_button_text_field(): void {
		$settings = $this->get_search_form_settings();
		$this->render_text_field(
			$this->field_id( 'search_form', 'button_text' ),
			$this->field_name( 'search_form', 'button_text' ),
			(string) $settings['button_text'],
			__( 'Label shown on the search submit button.', 'search-analytics-insights' )
		);
	}

	/**
	 * Render the show button toggle.
	 *
	 * @return void
	 */
	public function render_show_button_field(): void {
		$settings = $this->get_search_form_settings();
		$this->render_checkbox_field(
			$this->field_id( 'search_form', 'show_button' ),
			$this->field_name( 'search_form', 'show_button' ),
			! empty( $settings['show_button'] ),
			__( 'Show the submit button next to the input.', 'search-analytics-insights' )
		);
	}



	/**
	 * Render the AJAX enabled toggle.
	 *
	 * @return void
	 */
	public function render_ajax_enabled_field(): void {
		$settings = $this->get_ajax_search_settings();
		$this->render_checkbox_field(
			$this->field_id( 'ajax_search', 'enabled' ),
			$this->field_name( 'ajax_search', 'enabled' ),
			! empty( $settings['enabled'] ),
			__( 'Enable the live AJAX search experience on the front end.', 'search-analytics-insights' )
		);
	}

	/**
	 * Render the minimum characters field.
	 *
	 * @return void
	 */
	public function render_minimum_characters_field(): void {
		$settings = $this->get_ajax_search_settings();
		$this->render_number_field(
			$this->field_id( 'ajax_search', 'minimum_characters' ),
			$this->field_name( 'ajax_search', 'minimum_characters' ),
			(int) $settings['minimum_characters'],
			1,
			10,
			__( 'Search only starts after this many characters are entered.', 'search-analytics-insights' )
		);
	}

	/**
	 * Render the maximum results field.
	 *
	 * @return void
	 */
	public function render_maximum_results_field(): void {
		$settings = $this->get_ajax_search_settings();
		$this->render_number_field(
			$this->field_id( 'ajax_search', 'maximum_results' ),
			$this->field_name( 'ajax_search', 'maximum_results' ),
			(int) $settings['max_results'],
			1,
			20,
			__( 'Controls how many results the AJAX search returns.', 'search-analytics-insights' )
		);
	}

	/**
	 * Render the debounce time field.
	 *
	 * @return void
	 */
	public function render_debounce_time_field(): void {
		$settings = $this->get_ajax_search_settings();
		$this->render_number_field(
			$this->field_id( 'ajax_search', 'debounce_time' ),
			$this->field_name( 'ajax_search', 'debounce_time' ),
			(int) $settings['debounce_time'],
			50,
			2000,
			__( 'Delay in milliseconds before the AJAX request is sent.', 'search-analytics-insights' )
		);
	}

	/**
	 * Render the featured images toggle.
	 *
	 * @return void
	 */
	public function render_show_featured_images_field(): void {
		$settings = $this->get_search_results_settings();
		$this->render_checkbox_field(
			$this->field_id( 'search_results', 'show_featured_images' ),
			$this->field_name( 'search_results', 'show_featured_images' ),
			! empty( $settings['show_featured_images'] ),
			__( 'Display featured images in live search results.', 'search-analytics-insights' )
		);
	}

	/**
	 * Render the post type label toggle.
	 *
	 * @return void
	 */
	public function render_show_post_type_label_field(): void {
		$settings = $this->get_search_results_settings();
		$this->render_checkbox_field(
			$this->field_id( 'search_results', 'show_post_type_label' ),
			$this->field_name( 'search_results', 'show_post_type_label' ),
			! empty( $settings['show_post_type_label'] ),
			__( 'Show the post type label under each result title.', 'search-analytics-insights' )
		);
	}



	/**
	 * Render the automatic source loading toggle.
	 *
	 * @return void
	 */
	public function render_load_all_public_post_types_field(): void {
		$settings = $this->get_search_sources_settings();
		$this->render_checkbox_field(
			$this->field_id( 'search_sources', 'load_all_public_post_types' ),
			$this->field_name( 'search_sources', 'load_all_public_post_types' ),
			! empty( $settings['load_all_public_post_types'] ),
			__( 'Use every public post type as a searchable source.', 'search-analytics-insights' )
		);
	}

	/**
	 * Render the searchable post type checklist.
	 *
	 * @return void
	 */
	public function render_searchable_post_types_field(): void {
		$enabled_post_types = $this->get_enabled_post_types();
		$post_types         = $this->get_public_post_types();

		if ( empty( $post_types ) ) {
			echo '<p>' . esc_html__( 'No public post types are available.', 'search-analytics-insights' ) . '</p>';
			return;
		}

		echo '<fieldset class="vplens-post-types-fieldset">';

		foreach ( $post_types as $post_type ) {
			$checked = in_array( $post_type->name, $enabled_post_types, true );
			?>
			<label class="vplens-post-type-option" for="vplens-post-type-<?php echo esc_attr( $post_type->name ); ?>">
				<input
					id="vplens-post-type-<?php echo esc_attr( $post_type->name ); ?>"
					type="checkbox"
					name="<?php echo esc_attr( Constants::OPTION_SETTINGS ); ?>[search_sources][searchable_post_types][]"
					value="<?php echo esc_attr( $post_type->name ); ?>"
					<?php checked( $checked ); ?>
				/>
				<span><?php echo esc_html( $post_type->labels->name ); ?></span>
				<code><?php echo esc_html( $post_type->name ); ?></code>
			</label>
			<?php
		}

		echo '</fieldset>';
	}

	/**
	 * Render the tracking mode choice.
	 *
	 * @return void
	 */
	public function render_tracking_mode_field(): void {
		$current = $this->get_tracking_mode();
		$modes   = array(
			Constants::TRACKING_MODE_COOKIE_FREE => array(
				__( 'Cookie-free (recommended)', 'search-analytics-insights' ),
				__( 'Record searches without storing anything in the visitor\'s browser. Searches from the same visit are not linked.', 'search-analytics-insights' ),
			),
			Constants::TRACKING_MODE_STANDARD    => array(
				__( 'Standard', 'search-analytics-insights' ),
				__( 'Also set a first-party session cookie (vplens_session) that links searches from the same visit. When a consent plugin that supports the WP Consent API is active, the cookie is set only after the visitor allows statistics.', 'search-analytics-insights' ),
			),
			Constants::TRACKING_MODE_OFF         => array(
				__( 'Off', 'search-analytics-insights' ),
				__( 'Do not record any searches. Live search keeps working.', 'search-analytics-insights' ),
			),
		);
		?>
		<fieldset class="vplens-choice-list">
			<legend class="screen-reader-text"><?php esc_html_e( 'Tracking mode', 'search-analytics-insights' ); ?></legend>
			<?php foreach ( $modes as $mode => $labels ) : ?>
				<?php $id = $this->field_id( 'analytics', 'tracking_mode-' . $mode ); ?>
				<label class="vplens-choice" for="<?php echo esc_attr( $id ); ?>">
					<input id="<?php echo esc_attr( $id ); ?>" type="radio" name="<?php echo esc_attr( $this->field_name( 'analytics', 'tracking_mode' ) ); ?>" value="<?php echo esc_attr( $mode ); ?>" <?php checked( $current, $mode ); ?> />
					<span class="vplens-choice-text">
						<strong><?php echo esc_html( $labels[0] ); ?></strong>
						<span class="description"><?php echo esc_html( $labels[1] ); ?></span>
					</span>
				</label>
			<?php endforeach; ?>
		</fieldset>
		<?php
	}

	/**
	 * Render the excluded roles checkboxes.
	 *
	 * @return void
	 */
	public function render_excluded_roles_field(): void {
		$settings = $this->get_analytics_settings();
		$selected = $settings['excluded_roles'];
		?>
		<fieldset class="vplens-post-types-fieldset">
			<legend class="screen-reader-text"><?php esc_html_e( 'Exclude roles', 'search-analytics-insights' ); ?></legend>
			<?php foreach ( wp_roles()->get_names() as $role => $name ) : ?>
				<?php $id = $this->field_id( 'analytics', 'excluded_roles-' . $role ); ?>
				<label class="vplens-post-type-option" for="<?php echo esc_attr( $id ); ?>">
					<input id="<?php echo esc_attr( $id ); ?>" type="checkbox" name="<?php echo esc_attr( $this->field_name( 'analytics', 'excluded_roles' ) ); ?>[]" value="<?php echo esc_attr( $role ); ?>" <?php checked( in_array( $role, $selected, true ) ); ?> />
					<span><?php echo esc_html( translate_user_role( $name ) ); ?></span>
				</label>
			<?php endforeach; ?>
		</fieldset>
		<p class="description"><?php esc_html_e( 'Searches by signed-in users with a selected role are never recorded, for example your own team.', 'search-analytics-insights' ); ?></p>
		<?php
	}

	/**
	 * Render the bot exclusion toggle.
	 *
	 * @return void
	 */
	public function render_exclude_bots_field(): void {
		$settings = $this->get_analytics_settings();
		$this->render_checkbox_field(
			$this->field_id( 'analytics', 'exclude_bots' ),
			$this->field_name( 'analytics', 'exclude_bots' ),
			! empty( $settings['exclude_bots'] ),
			__( 'Do not record searches from known crawlers, monitoring services and scripts.', 'search-analytics-insights' )
		);
	}

	/**
	 * Render the URL and email exclusion toggle.
	 *
	 * @return void
	 */
	public function render_exclude_url_email_terms_field(): void {
		$settings = $this->get_analytics_settings();
		$this->render_checkbox_field(
			$this->field_id( 'analytics', 'exclude_url_email_terms' ),
			$this->field_name( 'analytics', 'exclude_url_email_terms' ),
			! empty( $settings['exclude_url_email_terms'] ),
			__( 'Do not record searches that look like a web address or an email address. These are rarely useful and may be personal data.', 'search-analytics-insights' )
		);
	}

	/**
	 * Render the blocked terms list.
	 *
	 * @return void
	 */
	public function render_blocked_terms_field(): void {
		$settings = $this->get_analytics_settings();
		$this->render_textarea_field(
			$this->field_id( 'analytics', 'blocked_terms' ),
			$this->field_name( 'analytics', 'blocked_terms' ),
			implode( "\n", $settings['blocked_terms'] ),
			__( 'One term per line. Matching searches are not recorded and never appear in public lists. Use * as a wildcard: "*casino*" blocks any search containing "casino". Matching ignores case.', 'search-analytics-insights' )
		);
	}

	/**
	 * Render the public list minimum count field.
	 *
	 * @return void
	 */
	public function render_public_min_count_field(): void {
		$settings = $this->get_public_lists_settings();
		$this->render_number_field(
			$this->field_id( 'public_lists', 'min_count' ),
			$this->field_name( 'public_lists', 'min_count' ),
			(int) $settings['min_count'],
			1,
			1000,
			__( 'A term must have been searched at least this many times to be listed. This keeps one-off searches out of public view.', 'search-analytics-insights' )
		);
	}

	/**
	 * Render the public list mode choice.
	 *
	 * @return void
	 */
	public function render_public_mode_field(): void {
		$settings = $this->get_public_lists_settings();
		$choices  = array(
			'auto'     => __( 'The most searched terms', 'search-analytics-insights' ),
			'approved' => __( 'Only terms in the approved list below', 'search-analytics-insights' ),
		);
		?>
		<fieldset class="vplens-choice-list">
			<legend class="screen-reader-text"><?php esc_html_e( 'Terms to show', 'search-analytics-insights' ); ?></legend>
			<?php foreach ( $choices as $mode => $label ) : ?>
				<?php $id = $this->field_id( 'public_lists', 'mode-' . $mode ); ?>
				<label class="vplens-choice" for="<?php echo esc_attr( $id ); ?>">
					<input id="<?php echo esc_attr( $id ); ?>" type="radio" name="<?php echo esc_attr( $this->field_name( 'public_lists', 'mode' ) ); ?>" value="<?php echo esc_attr( $mode ); ?>" <?php checked( $settings['mode'], $mode ); ?> />
					<span class="vplens-choice-text"><?php echo esc_html( $label ); ?></span>
				</label>
			<?php endforeach; ?>
		</fieldset>
		<?php
	}

	/**
	 * Render the approved public terms list.
	 *
	 * @return void
	 */
	public function render_public_approved_terms_field(): void {
		$settings = $this->get_public_lists_settings();
		$this->render_textarea_field(
			$this->field_id( 'public_lists', 'approved_terms' ),
			$this->field_name( 'public_lists', 'approved_terms' ),
			implode( "\n", $settings['approved_terms'] ),
			__( 'One term per line. Used when "Only terms in the approved list" is selected; the terms still need enough searches to be listed.', 'search-analytics-insights' )
		);
	}

	/**
	 * Render the logged-in tracking toggle.
	 *
	 * @return void
	 */
	public function render_track_logged_in_users_field(): void {
		$settings = $this->get_analytics_settings();
		$this->render_checkbox_field(
			$this->field_id( 'analytics', 'track_logged_in_users' ),
			$this->field_name( 'analytics', 'track_logged_in_users' ),
			! empty( $settings['track_logged_in_users'] ),
			__( 'Count search events from signed-in users.', 'search-analytics-insights' )
		);
	}

	/**
	 * Render the guest tracking toggle.
	 *
	 * @return void
	 */
	public function render_track_guests_field(): void {
		$settings = $this->get_analytics_settings();
		$this->render_checkbox_field(
			$this->field_id( 'analytics', 'track_guests' ),
			$this->field_name( 'analytics', 'track_guests' ),
			! empty( $settings['track_guests'] ),
			__( 'Count search events from anonymous visitors.', 'search-analytics-insights' )
		);
	}

	/**
	 * Render the retention period field.
	 *
	 * @return void
	 */
	public function render_search_retention_period_field(): void {
		$settings = $this->get_analytics_settings();
		$this->render_number_field(
			$this->field_id( 'analytics', 'search_retention_period' ),
			$this->field_name( 'analytics', 'search_retention_period' ),
			(int) $settings['search_retention_period'],
			1,
			3650,
			__( 'Number of days to keep search records before cleanup.', 'search-analytics-insights' )
		);
	}

	/**
	 * Get the consolidated settings array.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_settings(): array {
		$stored = get_option( Constants::OPTION_SETTINGS, array() );
		$stored = is_array( $stored ) ? $stored : array();

		// The post type count is part of the key because the searchable types
		// are validated against registered types, which can change during init.
		$key = array( $stored, count( get_post_types() ) );

		if ( null !== self::$cache['value'] && self::$cache['key'] === $key ) {
			return self::$cache['value'];
		}

		$value = $this->normalize_settings( $stored );

		self::$cache = array(
			'key'   => $key,
			'value' => $value,
		);

		return $value;
	}

	/**
	 * Clear the per-request settings cache.
	 *
	 * @return void
	 */
	public static function flush_cache(): void {
		self::$cache = array(
			'key'   => null,
			'value' => null,
		);
	}

	/**
	 * Get the setting sections that the Settings screen submits.
	 *
	 * WooCommerce fields are disabled, and so not submitted, when WooCommerce
	 * is not active; that section is then left as stored.
	 *
	 * @return array<int, string>
	 */
	public function get_settings_page_sections(): array {
		$sections = array( 'search_form', 'ajax_search', 'search_results', 'search_sources', 'analytics', 'public_lists' );

		if ( $this->is_woocommerce_active() ) {
			$sections[] = 'woocommerce';
		}

		return $sections;
	}

	/**
	 * Fill in defaults for missing keys and sanitize every section.
	 *
	 * Defaults are merged one level deep (per group for design), so a stored
	 * list replaces the default list instead of being merged into it.
	 *
	 * @param array<string, mixed> $settings Raw settings.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function normalize_settings( array $settings ): array {
		$defaults = $this->get_default_settings();
		$result   = array();

		foreach ( self::SECTIONS as $section ) {
			$value = isset( $settings[ $section ] ) && is_array( $settings[ $section ] ) ? $settings[ $section ] : array();

			if ( 'design' === $section ) {
				foreach ( $defaults['design'] as $group => $group_defaults ) {
					$group_value                  = isset( $value[ $group ] ) && is_array( $value[ $group ] ) ? $value[ $group ] : array();
					$defaults['design'][ $group ] = array_merge( $group_defaults, $group_value );
				}

				$result['design'] = $this->sanitize_design_settings( $defaults['design'] );
				continue;
			}

			$result[ $section ] = $this->sanitize_section( $section, array_merge( $defaults[ $section ], $value ) );
		}

		return $result;
	}

	/**
	 * Sanitize one non-design section.
	 *
	 * @param string               $section Section key.
	 * @param array<string, mixed> $value   Section value with defaults applied.
	 *
	 * @return array<string, mixed>
	 */
	private function sanitize_section( string $section, array $value ): array {
		switch ( $section ) {
			case 'search_form':
				return $this->sanitize_search_form_settings( $value );
			case 'ajax_search':
				return $this->sanitize_ajax_search_settings_section( $value );
			case 'search_results':
				return $this->sanitize_search_results_settings( $value );
			case 'search_sources':
				return $this->sanitize_search_sources_settings( $value );
			case 'analytics':
				return $this->sanitize_analytics_settings( $value );
			case 'public_lists':
				return $this->sanitize_public_lists_settings( $value );
			case 'woocommerce':
				return $this->sanitize_woocommerce_settings( $value );
		}

		return array();
	}

	/**
	 * Treat a missing checkbox or multi-checkbox in a submitted section as cleared.
	 *
	 * @param string               $section Section key.
	 * @param array<string, mixed> $value   Submitted section value.
	 *
	 * @return array<string, mixed>
	 */
	private function fill_unsent_fields( string $section, array $value ): array {
		foreach ( self::BOOLEAN_KEYS[ $section ] ?? array() as $key ) {
			if ( false !== strpos( $key, '.' ) ) {
				list( $group, $group_key ) = explode( '.', $key, 2 );

				if ( ! isset( $value[ $group ] ) || ! is_array( $value[ $group ] ) ) {
					$value[ $group ] = array();
				}

				if ( ! array_key_exists( $group_key, $value[ $group ] ) ) {
					$value[ $group ][ $group_key ] = false;
				}

				continue;
			}

			if ( ! array_key_exists( $key, $value ) ) {
				$value[ $key ] = false;
			}
		}

		foreach ( self::LIST_KEYS[ $section ] ?? array() as $key ) {
			if ( ! array_key_exists( $key, $value ) ) {
				$value[ $key ] = array();
			}
		}

		return $value;
	}

	/**
	 * Merge a partial section update into the stored section.
	 *
	 * @param string               $section Section key.
	 * @param array<string, mixed> $stored  Stored section.
	 * @param array<string, mixed> $changes New values.
	 *
	 * @return array<string, mixed>
	 */
	private function merge_section( string $section, array $stored, array $changes ): array {
		if ( 'design' !== $section ) {
			return array_merge( $stored, $changes );
		}

		foreach ( $changes as $group => $group_changes ) {
			$stored_group     = isset( $stored[ $group ] ) && is_array( $stored[ $group ] ) ? $stored[ $group ] : array();
			$stored[ $group ] = is_array( $group_changes ) ? array_merge( $stored_group, $group_changes ) : $stored_group;
		}

		return $stored;
	}

	/**
	 * Get the search form settings.
	 *
	 * @return array{placeholder: string, button_text: string, show_button: bool}
	 */
	public function get_search_form_settings(): array {
		$settings = $this->get_settings();

		return $settings['search_form'];
	}

	/**
	 * Get the saved placeholder text.
	 *
	 * @return string
	 */
	public function get_placeholder(): string {
		$settings = $this->get_search_form_settings();

		return (string) $settings['placeholder'];
	}

	/**
	 * Get the saved button text.
	 *
	 * @return string
	 */
	public function get_button_text(): string {
		$settings = $this->get_search_form_settings();

		return (string) $settings['button_text'];
	}



	/**
	 * Get the saved show button.
	 *
	 * @return bool
	 */
	public function get_show_button(): bool {
		$settings = $this->get_search_form_settings();

		return ! empty( $settings['show_button'] );
	}

	/**
	 * Get the AJAX search settings in the format existing callers expect.
	 *
	 * @return array{enabled: bool, max_results: int, minimum_characters: int, debounce_time: int, show_featured_images: bool}
	 */
	public function get_ajax_search_settings(): array {
		$settings = $this->get_settings();

		return array(
			'enabled'              => ! empty( $settings['ajax_search']['enabled'] ),
			'max_results'          => (int) $settings['ajax_search']['maximum_results'],
			'minimum_characters'   => (int) $settings['ajax_search']['minimum_characters'],
			'debounce_time'        => (int) $settings['ajax_search']['debounce_time'],
			'show_featured_images' => ! empty( $settings['search_results']['show_featured_images'] ),
		);
	}

	/**
	 * Determine whether AJAX search is enabled.
	 *
	 * @return bool
	 */
	public function is_ajax_search_enabled(): bool {
		$settings = $this->get_ajax_search_settings();

		return ! empty( $settings['enabled'] );
	}

	/**
	 * Get the maximum results setting.
	 *
	 * @return int
	 */
	public function get_maximum_results(): int {
		return $this->get_max_results();
	}

	/**
	 * Get the debounce time setting.
	 *
	 * @return int
	 */
	public function get_debounce_time(): int {
		$settings = $this->get_ajax_search_settings();

		return isset( $settings['debounce_time'] ) ? absint( $settings['debounce_time'] ) : self::DEFAULT_DEBOUNCE_TIME;
	}

	/**
	 * Get the saved enabled post types.
	 *
	 * @return array<int, string>
	 */
	public function get_enabled_post_types(): array {
		$settings = $this->get_search_sources_settings();

		if ( ! empty( $settings['load_all_public_post_types'] ) ) {
			return wp_list_pluck( $this->get_public_post_types(), 'name' );
		}

		return $this->sanitize_enabled_post_types( $settings['searchable_post_types'] );
	}

	/**
	 * Get the configured maximum results.
	 *
	 * @return int
	 */
	public function get_max_results(): int {
		$settings = $this->get_ajax_search_settings();

		return isset( $settings['max_results'] ) ? absint( $settings['max_results'] ) : self::DEFAULT_MAX_RESULTS;
	}

	/**
	 * Get the minimum search length.
	 *
	 * @return int
	 */
	public function get_minimum_characters(): int {
		$settings = $this->get_ajax_search_settings();

		return isset( $settings['minimum_characters'] ) ? absint( $settings['minimum_characters'] ) : self::DEFAULT_MINIMUM_CHARACTERS;
	}

	/**
	 * Get the search results settings.
	 *
	 * @return array{show_featured_images: bool, show_post_type_label: bool}
	 */
	public function get_search_results_settings(): array {
		$settings = $this->get_settings();

		return $settings['search_results'];
	}

	/**
	 * Get whether featured images should be shown.
	 *
	 * @return bool
	 */
	public function get_show_featured_images(): bool {
		$settings = $this->get_search_results_settings();

		return ! empty( $settings['show_featured_images'] );
	}

	/**
	 * Get whether post type label should be shown.
	 *
	 * @return bool
	 */
	public function get_show_post_type_label(): bool {
		$settings = $this->get_search_results_settings();

		return ! empty( $settings['show_post_type_label'] );
	}

	/**
	 * Get the no results message.
	 *
	 * @return string
	 */
	public function get_no_results_message(): string {
		$design = $this->get_design_settings();

		return (string) ( $design['no_results']['message'] ?? self::DEFAULT_NO_RESULTS_MESSAGE );
	}

	/**
	 * Get the search sources settings.
	 *
	 * @return array{load_all_public_post_types: bool, searchable_post_types: array<int, string>}
	 */
	public function get_search_sources_settings(): array {
		$settings = $this->get_settings();

		return $settings['search_sources'];
	}

	/**
	 * Get searchable post types.
	 *
	 * @return array<int, string>
	 */
	public function get_searchable_post_types(): array {
		return $this->get_enabled_post_types();
	}

	/**
	 * Get the analytics settings.
	 *
	 * @return array{track_logged_in_users: bool, track_guests: bool, search_retention_period: int, tracking_mode: string, excluded_roles: array<int, string>, exclude_bots: bool, exclude_url_email_terms: bool, blocked_terms: array<int, string>}
	 */
	public function get_analytics_settings(): array {
		$settings = $this->get_settings();

		return $settings['analytics'];
	}

	/**
	 * Get the tracking mode: off, cookie_free or standard.
	 *
	 * @return string
	 */
	public function get_tracking_mode(): string {
		$settings = $this->get_analytics_settings();

		return (string) $settings['tracking_mode'];
	}

	/**
	 * Get the public popular and trending list settings.
	 *
	 * @return array{min_count: int, mode: string, approved_terms: array<int, string>}
	 */
	public function get_public_lists_settings(): array {
		$settings = $this->get_settings();

		return $settings['public_lists'];
	}

	/**
	 * Determine whether featured images should be shown.
	 *
	 * @return bool
	 */
	public function show_featured_images(): bool {
		$settings = $this->get_search_results_settings();

		return ! empty( $settings['show_featured_images'] );
	}

	/**
	 * Sanitize the consolidated settings array before it is saved.
	 *
	 * Each settings screen sends `_sections`, the sections its form contains.
	 * Those sections are replaced by what was submitted; a checkbox that is not
	 * sent is off. Every other section keeps its stored value, so saving one
	 * screen never resets another. Without `_sections` (a call from code),
	 * the given keys are merged into the stored sections.
	 *
	 * @param mixed $value Raw option value.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function sanitize_settings( $value ): array {
		$value  = is_array( $value ) ? $value : array();
		$stored = get_option( Constants::OPTION_SETTINGS, array() );
		$stored = is_array( $stored ) ? $stored : array();

		$submitted = null;

		if ( array_key_exists( '_sections', $value ) ) {
			$requested = is_array( $value['_sections'] ) ? $value['_sections'] : explode( ',', (string) $value['_sections'] );
			$submitted = array_values( array_intersect( self::SECTIONS, array_map( 'sanitize_key', $requested ) ) );
			unset( $value['_sections'] );
		}

		$merged = array();

		foreach ( self::SECTIONS as $section ) {
			$old = isset( $stored[ $section ] ) && is_array( $stored[ $section ] ) ? $stored[ $section ] : array();
			$new = isset( $value[ $section ] ) && is_array( $value[ $section ] ) ? $value[ $section ] : null;

			if ( null !== $submitted ) {
				$merged[ $section ] = in_array( $section, $submitted, true ) ? $this->fill_unsent_fields( $section, $new ?? array() ) : $old;
				continue;
			}

			$merged[ $section ] = null === $new ? $old : $this->merge_section( $section, $old, $new );
		}

		self::flush_cache();

		return $this->normalize_settings( $merged );
	}

	/**
	 * Sanitize legacy enabled post types.
	 *
	 * @param mixed $value Raw option value.
	 *
	 * @return array<int, string>
	 */
	public function sanitize_enabled_post_types( $value ): array {
		$settings = $this->sanitize_search_sources_settings(
			array(
				'load_all_public_post_types' => false,
				'searchable_post_types'      => $value,
			)
		);

		return $settings['searchable_post_types'];
	}

	/**
	 * Sanitize legacy AJAX search settings.
	 *
	 * @param mixed $value Raw option value.
	 *
	 * @return array{max_results: int, minimum_characters: int, show_featured_images: bool}
	 */
	public function sanitize_ajax_search_settings( $value ): array {
		$settings = $this->sanitize_ajax_search_settings_section( is_array( $value ) ? $value : array() );

		return array(
			'max_results'          => $settings['maximum_results'],
			'minimum_characters'   => $settings['minimum_characters'],
			'show_featured_images' => ! empty( $value['show_featured_images'] ),
		);
	}

	/**
	 * Get public post type objects, excluding internal types.
	 *
	 * @return array<int, \WP_Post_Type>
	 */
	public function get_public_post_types(): array {
		$post_types = get_post_types(
			array(
				'public' => true,
			),
			'objects'
		);

		$post_types = array_filter( $post_types, array( $this, 'is_allowed_post_type' ) );

		uasort(
			$post_types,
			static function ( \WP_Post_Type $left, \WP_Post_Type $right ): int {
				return strcasecmp( $left->labels->name, $right->labels->name );
			}
		);

		return array_values( $post_types );
	}

	/**
	 * Check whether a post type should be shown.
	 *
	 * @param \WP_Post_Type $post_type Post type object.
	 *
	 * @return bool
	 */
	private function is_allowed_post_type( \WP_Post_Type $post_type ): bool {
		return ! in_array( $post_type->name, self::DISALLOWED_TYPES, true );
	}

	/**
	 * Default enabled post types.
	 *
	 * @return array<int, string>
	 */
	private function get_default_enabled_post_types(): array {
		$defaults = array( 'post', 'page' );
		$allowed  = wp_list_pluck( $this->get_public_post_types(), 'name' );

		return array_values( array_intersect( $defaults, $allowed ) );
	}



	/**
	 * Get the default consolidated settings.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function get_default_settings(): array {
		return array(
			'search_form'    => array(
				'placeholder' => self::DEFAULT_PLACEHOLDER,
				'button_text' => self::DEFAULT_BUTTON_TEXT,
				'show_button' => true,
			),
			'ajax_search'    => array(
				'enabled'            => true,
				'minimum_characters' => self::DEFAULT_MINIMUM_CHARACTERS,
				'maximum_results'    => self::DEFAULT_MAX_RESULTS,
				'debounce_time'      => self::DEFAULT_DEBOUNCE_TIME,
			),
			'search_results' => array(
				'show_featured_images' => true,
				'show_post_type_label' => true,
			),
			'search_sources' => array(
				'load_all_public_post_types' => false,
				'searchable_post_types'      => $this->get_default_enabled_post_types(),
			),
			'analytics'      => array(
				'track_logged_in_users'   => false,
				'track_guests'            => true,
				'search_retention_period' => self::DEFAULT_SEARCH_RETENTION_PERIOD,
				'tracking_mode'           => Constants::TRACKING_MODE_COOKIE_FREE,
				'excluded_roles'          => array(),
				'exclude_bots'            => true,
				'exclude_url_email_terms' => true,
				'blocked_terms'           => array(),
			),
			'public_lists'   => array(
				'min_count'      => self::DEFAULT_PUBLIC_MIN_COUNT,
				'mode'           => 'auto',
				'approved_terms' => array(),
			),
			'woocommerce'    => array(
				'enabled'             => true,
				'search_fields'       => array( 'title', 'sku', 'short_desc', 'desc', 'category', 'tag' ),
				'show_price'          => true,
				'show_stock'          => true,
				'show_sku'            => true,
				'show_sale_badge'     => true,
				'show_featured_badge' => true,
				'show_view_all'       => true,
				'show_loader'         => true,
			),
			'design'         => $this->get_default_design_settings(),
		);
	}

	/**
	 * Sanitize the Search Form settings.
	 *
	 * @param mixed $value Raw section value.
	 *
	 * @return array{placeholder: string, button_text: string, show_button: bool}
	 */
	private function sanitize_search_form_settings( $value ): array {
		$value = is_array( $value ) ? $value : array();

		return array(
			'placeholder' => $this->sanitize_text_setting( $value['placeholder'] ?? self::DEFAULT_PLACEHOLDER ),
			'button_text' => $this->sanitize_text_setting( $value['button_text'] ?? self::DEFAULT_BUTTON_TEXT ),
			'show_button' => ! empty( $value['show_button'] ),
		);
	}

	/**
	 * Sanitize the AJAX Search settings.
	 *
	 * @param mixed $value Raw section value.
	 *
	 * @return array{enabled: bool, minimum_characters: int, maximum_results: int, debounce_time: int}
	 */
	private function sanitize_ajax_search_settings_section( $value ): array {
		$value              = is_array( $value ) ? $value : array();
		$maximum_results    = isset( $value['maximum_results'] ) ? absint( $value['maximum_results'] ) : self::DEFAULT_MAX_RESULTS;
		$minimum_characters = isset( $value['minimum_characters'] ) ? absint( $value['minimum_characters'] ) : self::DEFAULT_MINIMUM_CHARACTERS;
		$debounce_time      = isset( $value['debounce_time'] ) ? absint( $value['debounce_time'] ) : self::DEFAULT_DEBOUNCE_TIME;

		$maximum_results    = max( 1, min( 20, $maximum_results ) );
		$minimum_characters = max( 1, min( 10, $minimum_characters ) );
		$debounce_time      = max( 50, min( 2000, $debounce_time ) );

		return array(
			'enabled'            => ! empty( $value['enabled'] ),
			'minimum_characters' => $minimum_characters,
			'maximum_results'    => $maximum_results,
			'debounce_time'      => $debounce_time,
		);
	}

	/**
	 * Sanitize the Search Results settings.
	 *
	 * @param mixed $value Raw section value.
	 *
	 * @return array{show_featured_images: bool, show_post_type_label: bool}
	 */
	private function sanitize_search_results_settings( $value ): array {
		$value = is_array( $value ) ? $value : array();

		return array(
			'show_featured_images' => ! empty( $value['show_featured_images'] ),
			'show_post_type_label' => ! empty( $value['show_post_type_label'] ),
		);
	}

	/**
	 * Sanitize the Search Sources settings.
	 *
	 * @param mixed $value Raw section value.
	 *
	 * @return array{load_all_public_post_types: bool, searchable_post_types: array<int, string>}
	 */
	private function sanitize_search_sources_settings( $value ): array {
		$value = is_array( $value ) ? $value : array();

		if ( ! empty( $value['load_all_public_post_types'] ) ) {
			return array(
				'load_all_public_post_types' => true,
				'searchable_post_types'      => wp_list_pluck( $this->get_public_post_types(), 'name' ),
			);
		}

		$allowed_post_types  = wp_list_pluck( $this->get_public_post_types(), 'name' );
		$selected_post_types = array();

		if ( isset( $value['searchable_post_types'] ) && is_array( $value['searchable_post_types'] ) ) {
			foreach ( $value['searchable_post_types'] as $post_type ) {
				$post_type = sanitize_key( (string) $post_type );

				if ( '' === $post_type || ! in_array( $post_type, $allowed_post_types, true ) ) {
					continue;
				}

				$selected_post_types[] = $post_type;
			}
		}

		$selected_post_types = array_values( array_unique( $selected_post_types ) );

		if ( empty( $selected_post_types ) ) {
			$selected_post_types = $this->get_default_enabled_post_types();
		}

		return array(
			'load_all_public_post_types' => ! empty( $value['load_all_public_post_types'] ),
			'searchable_post_types'      => $selected_post_types,
		);
	}

	/**
	 * Sanitize the Analytics settings.
	 *
	 * @param mixed $value Raw section value.
	 *
	 * @return array<string, mixed>
	 */
	private function sanitize_analytics_settings( $value ): array {
		$value                   = is_array( $value ) ? $value : array();
		$search_retention_period = isset( $value['search_retention_period'] ) ? absint( $value['search_retention_period'] ) : self::DEFAULT_SEARCH_RETENTION_PERIOD;
		$modes                   = array( Constants::TRACKING_MODE_OFF, Constants::TRACKING_MODE_COOKIE_FREE, Constants::TRACKING_MODE_STANDARD );
		$mode                    = isset( $value['tracking_mode'] ) ? sanitize_key( (string) $value['tracking_mode'] ) : '';
		$roles                   = array_keys( wp_roles()->get_names() );
		$excluded_roles          = array();

		if ( isset( $value['excluded_roles'] ) && is_array( $value['excluded_roles'] ) ) {
			foreach ( $value['excluded_roles'] as $role ) {
				$role = sanitize_key( (string) $role );

				if ( in_array( $role, $roles, true ) ) {
					$excluded_roles[] = $role;
				}
			}
		}

		return array(
			'track_logged_in_users'   => ! empty( $value['track_logged_in_users'] ),
			'track_guests'            => ! empty( $value['track_guests'] ),
			'search_retention_period' => max( 1, min( 3650, $search_retention_period ) ),
			'tracking_mode'           => in_array( $mode, $modes, true ) ? $mode : Constants::TRACKING_MODE_COOKIE_FREE,
			'excluded_roles'          => array_values( array_unique( $excluded_roles ) ),
			'exclude_bots'            => ! empty( $value['exclude_bots'] ),
			'exclude_url_email_terms' => ! empty( $value['exclude_url_email_terms'] ),
			'blocked_terms'           => TermFilter::parse_list( $value['blocked_terms'] ?? array() ),
		);
	}

	/**
	 * Sanitize the public popular and trending list settings.
	 *
	 * @param mixed $value Raw section value.
	 *
	 * @return array{min_count: int, mode: string, approved_terms: array<int, string>}
	 */
	private function sanitize_public_lists_settings( $value ): array {
		$value     = is_array( $value ) ? $value : array();
		$min_count = isset( $value['min_count'] ) ? (int) $value['min_count'] : self::DEFAULT_PUBLIC_MIN_COUNT;
		$mode      = isset( $value['mode'] ) ? sanitize_key( (string) $value['mode'] ) : 'auto';

		return array(
			'min_count'      => max( 1, min( 1000, $min_count ) ),
			'mode'           => in_array( $mode, array( 'auto', 'approved' ), true ) ? $mode : 'auto',
			'approved_terms' => TermFilter::parse_list( $value['approved_terms'] ?? array() ),
		);
	}

	/**
	 * Render a text field.
	 *
	 * @param string $id Field id.
	 * @param string $name Field name.
	 * @param string $value Current value.
	 * @param string $description Field description.
	 *
	 * @return void
	 */
	private function render_text_field( string $id, string $name, string $value, string $description ): void {
		?>
		<input id="<?php echo esc_attr( $id ); ?>" class="regular-text" type="text" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" />
		<p class="description"><?php echo esc_html( $description ); ?></p>
		<?php
	}

	/**
	 * Render a textarea field.
	 *
	 * @param string $id Field id.
	 * @param string $name Field name.
	 * @param string $value Current value.
	 * @param string $description Field description.
	 *
	 * @return void
	 */
	private function render_textarea_field( string $id, string $name, string $value, string $description ): void {
		?>
		<textarea id="<?php echo esc_attr( $id ); ?>" class="large-text code" name="<?php echo esc_attr( $name ); ?>" rows="5"><?php echo esc_textarea( $value ); ?></textarea>
		<p class="description"><?php echo esc_html( $description ); ?></p>
		<?php
	}

	/**
	 * Render a number field.
	 *
	 * @param string $id Field id.
	 * @param string $name Field name.
	 * @param int    $value Current value.
	 * @param int    $min Minimum value.
	 * @param int    $max Maximum value.
	 * @param string $description Field description.
	 *
	 * @return void
	 */
	private function render_number_field( string $id, string $name, int $value, int $min, int $max, string $description ): void {
		?>
		<input id="<?php echo esc_attr( $id ); ?>" class="small-text" type="number" min="<?php echo esc_attr( (string) $min ); ?>" max="<?php echo esc_attr( (string) $max ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" />
		<p class="description"><?php echo esc_html( $description ); ?></p>
		<?php
	}

	/**
	 * Render a checkbox field.
	 *
	 * @param string $id Field id.
	 * @param string $name Field name.
	 * @param bool   $checked Whether the field is checked.
	 * @param string $description Field description.
	 *
	 * @return void
	 */
	private function render_checkbox_field( string $id, string $name, bool $checked, string $description ): void {
		?>
		<label class="vplens-toggle" for="<?php echo esc_attr( $id ); ?>">
			<input id="<?php echo esc_attr( $id ); ?>" type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( $checked ); ?> />
			<span><?php echo esc_html( $description ); ?></span>
		</label>
		<?php
	}

	/**
	 * Build a nested field name.
	 *
	 * @param string $section Section key.
	 * @param string $key Setting key.
	 *
	 * @return string
	 */
	private function field_name( string $section, string $key ): string {
		return Constants::OPTION_SETTINGS . '[' . $section . '][' . $key . ']';
	}

	/**
	 * Build a field id.
	 *
	 * @param string $section Section key.
	 * @param string $key Setting key.
	 *
	 * @return string
	 */
	private function field_id( string $section, string $key ): string {
		return 'vplens-' . $section . '-' . $key;
	}

	/**
	 * Sanitize a plain text setting.
	 *
	 * @param mixed $value Value to sanitize.
	 *
	 * @return string
	 */
	private function sanitize_text_setting( $value ): string {
		return sanitize_text_field( (string) $value );
	}

	/**
	 * Get WooCommerce settings.
	 *
	 * @return array<string, mixed>
	 */
	public function get_woocommerce_settings(): array {
		$settings = $this->get_settings();

		return $settings['woocommerce'];
	}

	/**
	 * Check if WooCommerce is active.
	 *
	 * @return bool
	 */
	public function is_woocommerce_active(): bool {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * Render WooCommerce section description.
	 *
	 * @return void
	 */
	public function render_woocommerce_section_description(): void {
		echo '<p>' . esc_html__( 'Configure search behaviors and display options specifically for WooCommerce products.', 'search-analytics-insights' ) . '</p>';
		if ( ! $this->is_woocommerce_active() ) {
			echo '<div class="notice notice-warning inline" style="margin: 0 0 15px 0; padding: 8px 12px; border-left-color: #dba617; background: #fcf8e3;"><p style="margin: 0; font-weight: 600;">' . esc_html__( 'Warning: WooCommerce is currently inactive. Product search features will remain disabled on the frontend.', 'search-analytics-insights' ) . '</p></div>';
		}
	}

	/**
	 * Render WooCommerce enabled toggle.
	 *
	 * @return void
	 */
	public function render_wc_enabled_field(): void {
		$settings = $this->get_woocommerce_settings();
		$disabled = ! $this->is_woocommerce_active();
		?>
		<label class="vplens-toggle" for="vplens-wc-enabled">
			<input
				id="vplens-wc-enabled"
				type="checkbox"
				name="<?php echo esc_attr( $this->field_name( 'woocommerce', 'enabled' ) ); ?>"
				value="1"
				<?php checked( ! $disabled && ! empty( $settings['enabled'] ) ); ?>
				<?php disabled( $disabled ); ?>
			/>
			<span><?php esc_html_e( 'Enable WooCommerce product search integration.', 'search-analytics-insights' ); ?></span>
		</label>
		<?php
	}

	/**
	 * Render WooCommerce search fields checkboxes.
	 *
	 * @return void
	 */
	public function render_wc_search_fields_field(): void {
		$settings = $this->get_woocommerce_settings();
		$disabled = ! $this->is_woocommerce_active();
		$fields   = array(
			'title'      => __( 'Product Title', 'search-analytics-insights' ),
			'sku'        => __( 'Product SKU (and variation SKU)', 'search-analytics-insights' ),
			'short_desc' => __( 'Short Description', 'search-analytics-insights' ),
			'desc'       => __( 'Full Description', 'search-analytics-insights' ),
			'category'   => __( 'Product Category', 'search-analytics-insights' ),
			'tag'        => __( 'Product Tag', 'search-analytics-insights' ),
			'attributes' => __( 'Product Attributes (Global)', 'search-analytics-insights' ),
		);
		$selected = $settings['search_fields'] ?? array();

		echo '<fieldset class="vplens-post-types-fieldset">';
		foreach ( $fields as $key => $label ) {
			$checked = in_array( $key, $selected, true );
			?>
			<label class="vplens-post-type-option" for="vplens-wc-field-<?php echo esc_attr( $key ); ?>">
				<input
					id="vplens-wc-field-<?php echo esc_attr( $key ); ?>"
					type="checkbox"
					name="<?php echo esc_attr( $this->field_name( 'woocommerce', 'search_fields' ) ); ?>[]"
					value="<?php echo esc_attr( $key ); ?>"
					<?php checked( ! $disabled && $checked ); ?>
					<?php disabled( $disabled ); ?>
				/>
				<span><?php echo esc_html( $label ); ?></span>
			</label>
			<?php
		}
		echo '</fieldset>';
	}

	/**
	 * Render WooCommerce display options checkboxes.
	 *
	 * @return void
	 */
	public function render_wc_display_options_field(): void {
		$settings = $this->get_woocommerce_settings();
		$disabled = ! $this->is_woocommerce_active();

		$options = array(
			'show_price'          => __( 'Show product price', 'search-analytics-insights' ),
			'show_stock'          => __( 'Show stock status (In stock / Out of stock)', 'search-analytics-insights' ),
			'show_sku'            => __( 'Show product SKU', 'search-analytics-insights' ),
			'show_sale_badge'     => __( 'Show "Sale" badge', 'search-analytics-insights' ),
			'show_featured_badge' => __( 'Show "Featured" badge', 'search-analytics-insights' ),
			'show_loader'         => __( 'Show visual loading indicator during AJAX search requests', 'search-analytics-insights' ),
			'show_view_all'       => __( 'Show "See all results" link at the bottom of the suggestion box', 'search-analytics-insights' ),
		);

		echo '<fieldset class="vplens-post-types-fieldset">';
		foreach ( $options as $key => $label ) {
			$checked = ! empty( $settings[ $key ] );
			?>
			<label class="vplens-post-type-option vplens-option-row" for="vplens-wc-option-<?php echo esc_attr( $key ); ?>">
				<input
					id="vplens-wc-option-<?php echo esc_attr( $key ); ?>"
					type="checkbox"
					name="<?php echo esc_attr( $this->field_name( 'woocommerce', $key ) ); ?>"
					value="1"
					<?php checked( ! $disabled && $checked ); ?>
					<?php disabled( $disabled ); ?>
				/>
				<span><?php echo esc_html( $label ); ?></span>
			</label>
			<?php
		}
		echo '</fieldset>';
	}

	/**
	 * Sanitize the WooCommerce settings.
	 *
	 * @param mixed $value Raw section value.
	 *
	 * @return array<string, mixed>
	 */
	private function sanitize_woocommerce_settings( $value ): array {
		$value = is_array( $value ) ? $value : array();

		$allowed_fields = array( 'title', 'sku', 'short_desc', 'desc', 'category', 'tag', 'attributes' );
		$search_fields  = array();

		if ( isset( $value['search_fields'] ) && is_array( $value['search_fields'] ) ) {
			foreach ( $value['search_fields'] as $field ) {
				$field = sanitize_key( (string) $field );

				if ( in_array( $field, $allowed_fields, true ) ) {
					$search_fields[] = $field;
				}
			}
		}

		if ( empty( $search_fields ) ) {
			$search_fields = array( 'title', 'sku' );
		}

		return array(
			'enabled'             => ! empty( $value['enabled'] ),
			'search_fields'       => array_values( array_unique( $search_fields ) ),
			'show_price'          => ! empty( $value['show_price'] ),
			'show_stock'          => ! empty( $value['show_stock'] ),
			'show_sku'            => ! empty( $value['show_sku'] ),
			'show_sale_badge'     => ! empty( $value['show_sale_badge'] ),
			'show_featured_badge' => ! empty( $value['show_featured_badge'] ),
			'show_view_all'       => ! empty( $value['show_view_all'] ),
			'show_loader'         => ! empty( $value['show_loader'] ),
		);
	}

	/**
	 * Get consolidated design settings.
	 *
	 * @return array
	 */
	public function get_design_settings(): array {
		$settings = $this->get_settings();

		return $settings['design'];
	}

	/**
	 * Get the default design customizer settings.
	 *
	 * @return array
	 */
	public function get_default_design_settings(): array {
		return array(
			'input'      => array(
				'bg_color'          => '#ffffff',
				'text_color'        => '#102033',
				'placeholder_color' => '#5f6b7a',
				'border_color'      => '#c8d3df',
				'border_width'      => 1,
				'border_radius'     => 20,
				'height'            => 52,
				'font_size'         => 16,
				'padding'           => 16,
			),
			'button'     => array(
				'bg_color'       => '#0b7285',
				'hover_bg_color' => '#0f9bb0',
				'text_color'     => '#ffffff',
				'width'          => 'auto',
				'height'         => 52,
				'border_radius'  => 12,
				'font_size'      => 16,
				'text'           => 'Search',
				'show_icon'      => true,
			),
			'layout'     => array(
				'type'  => 'inline', // inline, full_width, or compact
				'width' => 600, // standard width in px
				'gap'   => 12,
				'align' => 'center',
			),
			'icon'       => array(
				'show'     => true,
				'size'     => 18,
				'position' => 'right',
				'color'    => '#5f6b7a',
			),
			'dropdown'   => array(
				'bg_color'       => '#ffffff',
				'border_color'   => '#d9e1ea',
				'border_radius'  => 16,
				'shadow'         => 'medium',
				'max_height'     => 400,
				'result_spacing' => 8,
				'result_padding' => 12,
			),
			'product'    => array(
				'image_size'      => 48,
				'title_color'     => '#102033',
				'title_font_size' => 15,
				'price_color'     => '#102033',
				'sku_color'       => '#5f6b7a',
				'category_color'  => '#868e96',
				'stock_color'     => '#12b886',
			),
			'hover'      => array(
				'bg_color'   => '#f8fafc',
				'text_color' => '#0b7285',
			),
			'badges'     => array(
				'sale_bg'       => '#e64980',
				'sale_text'     => '#ffffff',
				'featured_bg'   => '#0b7285',
				'featured_text' => '#ffffff',
			),
			'no_results' => array(
				'message'    => 'No results found.',
				'text_color' => '#5f6b7a',
				'font_size'  => 15,
			),
			'view_all'   => array(
				'text'        => 'See all results',
				'text_color'  => '#0b7285',
				'bg_color'    => '#f8fafc',
				'hover_color' => '#0f9bb0',
				'align'       => 'center',
			),
		);
	}

	/**
	 * Sanitize the design customizer settings.
	 *
	 * @param mixed $value Raw section value.
	 *
	 * @return array
	 */
	private function sanitize_design_settings( $value ): array {
		$value = is_array( $value ) ? $value : array();

		$defaults = $this->get_default_design_settings();

		$sanitized = array();

		// Helper to sanitize color (hex value)
		$sanitize_color = static function ( $color, $fallback ) {
			$color = trim( (string) $color );
			if ( preg_match( '/^#([A-Fa-f0-9]{3}){1,2}$/', $color ) ) {
				return $color;
			}
			return $fallback;
		};

		// 1. Input settings
		$in_val             = $value['input'] ?? array();
		$in_def             = $defaults['input'];
		$sanitized['input'] = array(
			'bg_color'          => $sanitize_color( $in_val['bg_color'] ?? '', $in_def['bg_color'] ),
			'text_color'        => $sanitize_color( $in_val['text_color'] ?? '', $in_def['text_color'] ),
			'placeholder_color' => $sanitize_color( $in_val['placeholder_color'] ?? '', $in_def['placeholder_color'] ),
			'border_color'      => $sanitize_color( $in_val['border_color'] ?? '', $in_def['border_color'] ),
			'border_width'      => max( 0, min( 20, absint( $in_val['border_width'] ?? $in_def['border_width'] ) ) ),
			'border_radius'     => max( 0, min( 100, absint( $in_val['border_radius'] ?? $in_def['border_radius'] ) ) ),
			'height'            => max( 20, min( 120, absint( $in_val['height'] ?? $in_def['height'] ) ) ),
			'font_size'         => max( 8, min( 72, absint( $in_val['font_size'] ?? $in_def['font_size'] ) ) ),
			'padding'           => max( 0, min( 100, absint( $in_val['padding'] ?? $in_def['padding'] ) ) ),
		);

		// 2. Button settings
		$btn_val   = $value['button'] ?? array();
		$btn_def   = $defaults['button'];
		$width_val = trim( (string) ( $btn_val['width'] ?? $btn_def['width'] ) );
		if ( 'auto' !== $width_val && '100%' !== $width_val ) {
			$width_val = absint( $width_val ) . 'px';
		}
		$sanitized['button'] = array(
			'bg_color'       => $sanitize_color( $btn_val['bg_color'] ?? '', $btn_def['bg_color'] ),
			'hover_bg_color' => $sanitize_color( $btn_val['hover_bg_color'] ?? '', $btn_def['hover_bg_color'] ),
			'text_color'     => $sanitize_color( $btn_val['text_color'] ?? '', $btn_def['text_color'] ),
			'width'          => $width_val,
			'height'         => max( 20, min( 120, absint( $btn_val['height'] ?? $btn_def['height'] ) ) ),
			'border_radius'  => max( 0, min( 100, absint( $btn_val['border_radius'] ?? $btn_def['border_radius'] ) ) ),
			'font_size'      => max( 8, min( 72, absint( $btn_val['font_size'] ?? $btn_def['font_size'] ) ) ),
			'text'           => sanitize_text_field( $btn_val['text'] ?? $btn_def['text'] ),
			'show_icon'      => ! empty( $btn_val['show_icon'] ),
		);

		// 3. Layout settings
		$lay_val  = $value['layout'] ?? array();
		$lay_def  = $defaults['layout'];
		$lay_type = sanitize_key( $lay_val['type'] ?? $lay_def['type'] );
		if ( ! in_array( $lay_type, array( 'inline', 'full_width', 'compact' ), true ) ) {
			$lay_type = $lay_def['type'];
		}
		$lay_align = sanitize_key( $lay_val['align'] ?? $lay_def['align'] );
		if ( ! in_array( $lay_align, array( 'left', 'center', 'right' ), true ) ) {
			$lay_align = $lay_def['align'];
		}
		$sanitized['layout'] = array(
			'type'  => $lay_type,
			'width' => max( 10, min( 2000, absint( $lay_val['width'] ?? $lay_def['width'] ) ) ),
			'gap'   => max( 0, min( 100, absint( $lay_val['gap'] ?? $lay_def['gap'] ) ) ),
			'align' => $lay_align,
		);

		// 4. Icon settings
		$icon_val = $value['icon'] ?? array();
		$icon_def = $defaults['icon'];
		$icon_pos = sanitize_key( $icon_val['position'] ?? $icon_def['position'] );
		if ( ! in_array( $icon_pos, array( 'left', 'right' ), true ) ) {
			$icon_pos = $icon_def['position'];
		}
		$sanitized['icon'] = array(
			'show'     => ! empty( $icon_val['show'] ),
			'size'     => max( 6, min( 120, absint( $icon_val['size'] ?? $icon_def['size'] ) ) ),
			'position' => $icon_pos,
			'color'    => $sanitize_color( $icon_val['color'] ?? '', $icon_def['color'] ),
		);

		// 5. Dropdown settings
		$drop_val = $value['dropdown'] ?? array();
		$drop_def = $defaults['dropdown'];
		$drop_shd = sanitize_key( $drop_val['shadow'] ?? $drop_def['shadow'] );
		if ( ! in_array( $drop_shd, array( 'none', 'low', 'medium', 'high' ), true ) ) {
			$drop_shd = $drop_def['shadow'];
		}
		$sanitized['dropdown'] = array(
			'bg_color'       => $sanitize_color( $drop_val['bg_color'] ?? '', $drop_def['bg_color'] ),
			'border_color'   => $sanitize_color( $drop_val['border_color'] ?? '', $drop_def['border_color'] ),
			'border_radius'  => max( 0, min( 100, absint( $drop_val['border_radius'] ?? $drop_def['border_radius'] ) ) ),
			'shadow'         => $drop_shd,
			'max_height'     => max( 100, min( 2000, absint( $drop_val['max_height'] ?? $drop_def['max_height'] ) ) ),
			'result_spacing' => max( 0, min( 100, absint( $drop_val['result_spacing'] ?? $drop_def['result_spacing'] ) ) ),
			'result_padding' => max( 0, min( 100, absint( $drop_val['result_padding'] ?? $drop_def['result_padding'] ) ) ),
		);

		// 6. Product results settings
		$prod_val             = $value['product'] ?? array();
		$prod_def             = $defaults['product'];
		$sanitized['product'] = array(
			'image_size'      => max( 16, min( 256, absint( $prod_val['image_size'] ?? $prod_def['image_size'] ) ) ),
			'title_color'     => $sanitize_color( $prod_val['title_color'] ?? '', $prod_def['title_color'] ),
			'title_font_size' => max( 8, min( 72, absint( $prod_val['title_font_size'] ?? $prod_def['title_font_size'] ) ) ),
			'price_color'     => $sanitize_color( $prod_val['price_color'] ?? '', $prod_def['price_color'] ),
			'sku_color'       => $sanitize_color( $prod_val['sku_color'] ?? '', $prod_def['sku_color'] ),
			'category_color'  => $sanitize_color( $prod_val['category_color'] ?? '', $prod_def['category_color'] ),
			'stock_color'     => $sanitize_color( $prod_val['stock_color'] ?? '', $prod_def['stock_color'] ),
		);

		// 7. Hover settings
		$hov_val            = $value['hover'] ?? array();
		$hov_def            = $defaults['hover'];
		$sanitized['hover'] = array(
			'bg_color'   => $sanitize_color( $hov_val['bg_color'] ?? '', $hov_def['bg_color'] ),
			'text_color' => $sanitize_color( $hov_val['text_color'] ?? '', $hov_def['text_color'] ),
		);

		// 8. Badges settings
		$bdg_val             = $value['badges'] ?? array();
		$bdg_def             = $defaults['badges'];
		$sanitized['badges'] = array(
			'sale_bg'       => $sanitize_color( $bdg_val['sale_bg'] ?? '', $bdg_def['sale_bg'] ),
			'sale_text'     => $sanitize_color( $bdg_val['sale_text'] ?? '', $bdg_def['sale_text'] ),
			'featured_bg'   => $sanitize_color( $bdg_val['featured_bg'] ?? '', $bdg_def['featured_bg'] ),
			'featured_text' => $sanitize_color( $bdg_val['featured_text'] ?? '', $bdg_def['featured_text'] ),
		);

		// 9. No Results settings
		$no_val                  = $value['no_results'] ?? array();
		$no_def                  = $defaults['no_results'];
		$sanitized['no_results'] = array(
			'message'    => sanitize_text_field( $no_val['message'] ?? $no_def['message'] ),
			'text_color' => $sanitize_color( $no_val['text_color'] ?? '', $no_def['text_color'] ),
			'font_size'  => max( 8, min( 72, absint( $no_val['font_size'] ?? $no_def['font_size'] ) ) ),
		);

		// 10. View All settings
		$va_val   = $value['view_all'] ?? array();
		$va_def   = $defaults['view_all'];
		$va_align = sanitize_key( $va_val['align'] ?? $va_def['align'] );
		if ( ! in_array( $va_align, array( 'left', 'center', 'right' ), true ) ) {
			$va_align = $va_def['align'];
		}
		$sanitized['view_all'] = array(
			'text'        => sanitize_text_field( $va_val['text'] ?? $va_def['text'] ),
			'text_color'  => $sanitize_color( $va_val['text_color'] ?? '', $va_def['text_color'] ),
			'bg_color'    => $sanitize_color( $va_val['bg_color'] ?? '', $va_def['bg_color'] ),
			'hover_color' => $sanitize_color( $va_val['hover_color'] ?? '', $va_def['hover_color'] ),
			'align'       => $va_align,
		);

		return $sanitized;
	}
}
