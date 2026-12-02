<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * Handles the "LC Kit" admin settings page and REST API endpoints.
 * 
 * Responsible for rendering the React-based widget manager interface in the admin
 * area, registering REST routes to save settings, and loading widget metadata.
 *
 * @since 1.0.0
 */
class LCAKE_Kit_Admin_Settings {

	private $widgets   = null;
	private $menu_slug = 'lcake_menu';
	private $page_hook = '';

	/**
	 * Constructor.
	 *
	 * Hooks into WordPress admin initialization and REST API actions.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_menu', array( $this, 'add_get_pro_link' ), 999 );
		add_action( 'admin_init', array( $this, 'remove_wordpress_notices' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_menu_styles' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
	}

	/**
	 * Maps a widget's filename (basename, no extension) to a display category.
	 * Anything from the lc-header-footer folder is always grouped separately
	 * regardless of this map (see load_widget_info()).
	 */
	private function get_category_map() {
		return array(
			// Content & Layout
			'accordion'                     => 'Content & Layout',
			'breadcrumbs'                   => 'Content & Layout',
			'button'                        => 'Content & Layout',
			'code-snippet'                  => 'Content & Layout',
			'content-ticker'                => 'Content & Layout',
			'cta-box'                       => 'Content & Layout',
			'drop-caps'                     => 'Content & Layout',
			'dual-color-header'             => 'Content & Layout',
			'fancy-text'                    => 'Content & Layout',
			'faq'                           => 'Content & Layout',
			'feature-list'                  => 'Content & Layout',
			'flip-box'                      => 'Content & Layout',
			'heading'                       => 'Content & Layout',
			'icon-box'                      => 'Content & Layout',
			'image-box'                     => 'Content & Layout',
			'interactive-circle'            => 'Content & Layout',
			'simple-menu'                   => 'Content & Layout',
			'tab'                           => 'Content & Layout',
			'tooltip'                       => 'Content & Layout',
			'svg-draw'                      => 'Content & Layout',
			// Media & Gallery
			'image-accordion'               => 'Media & Gallery',
			'image-comparison'              => 'Media & Gallery',
			'filterable-gallery'            => 'Media & Gallery',
			'nft-gallery'                   => 'Media & Gallery',
			'sticky-video'                  => 'Media & Gallery',
			'video'                         => 'Media & Gallery',
			'lottie'                        => 'Media & Gallery',
			'client-logo'                   => 'Media & Gallery',
			// Data & Stats
			'pie-chart'                     => 'Data & Stats',
			'progress-bar'                  => 'Data & Stats',
			'data-table'                    => 'Data & Stats',
			'advanced-data-table'           => 'Data & Stats',
			'business-reviews'              => 'Data & Stats',
			'post-grid'                     => 'Data & Stats',
			'post-timeline'                 => 'Data & Stats',
			'funfact'                       => 'Data & Stats',
			'countdown-timer'               => 'Data & Stats',
			'event-calendar'                => 'Data & Stats',
			// Team & Social Proof
			'team'                          => 'Team & Social Proof',
			'testimonial'                   => 'Team & Social Proof',
			'pricing-table'                 => 'Team & Social Proof',
			'business-hours'                => 'Team & Social Proof',
			'social-icons'                  => 'Team & Social Proof',
			// WooCommerce
			'product-grid'                  => 'WooCommerce',
			'woo-add-to-cart'               => 'WooCommerce',
			'woo-cart'                      => 'WooCommerce',
			'woo-checkout'                  => 'WooCommerce',
			'woo-product-carousel'          => 'WooCommerce',
			'woo-product-compare'           => 'WooCommerce',
			'woo-product-description'       => 'WooCommerce',
			'woo-product-gallery'           => 'WooCommerce',
			'woo-product-images'            => 'WooCommerce',
			'woo-product-list'              => 'WooCommerce',
			'woo-product-price'             => 'WooCommerce',
			'woo-product-rating'            => 'WooCommerce',
			'woo-product-short-description' => 'WooCommerce',
			'woo-product-tabs'              => 'WooCommerce',
			'woo-product-title'             => 'WooCommerce',
			// Forms
			'contact-form-7'                => 'Forms',
			'mailchimp'                     => 'Forms',
			'gravity-forms'                 => 'Forms',
			'ninja-forms'                   => 'Forms',
			'wp-forms'                      => 'Forms',
			'fluent-form'                   => 'Forms',
			'we-forms'                      => 'Forms',
			'formstack'                     => 'Forms',
			'type-form'                     => 'Forms',
			// Social & Integrations
			'facebook-feed'                 => 'Social & Integrations',
			'twitter-feed'                  => 'Social & Integrations',
			'login-register'                => 'Social & Integrations',
			'embed-press'                   => 'Social & Integrations',
			'betterdocs-category-box'       => 'Social & Integrations',
			'betterdocs-category-grid'      => 'Social & Integrations',
			'betterdocs-search-form'        => 'Social & Integrations',
			'better-payment'                => 'Social & Integrations',
		);
	}

	private function get_category_meta() {
		return array(
			'Content & Layout'      => array(
				'icon'        => 'dashicons-layout',
				'description' => 'General-purpose content and layout building block.',
			),
			'Media & Gallery'       => array(
				'icon'        => 'dashicons-format-gallery',
				'description' => 'Image, video, or gallery display widget.',
			),
			'Data & Stats'          => array(
				'icon'        => 'dashicons-chart-bar',
				'description' => 'Displays dynamic data, stats, or lists.',
			),
			'Team & Social Proof'   => array(
				'icon'        => 'dashicons-groups',
				'description' => 'Showcases people, pricing, or reviews.',
			),
			'WooCommerce'           => array(
				'icon'        => 'dashicons-cart',
				'description' => 'WooCommerce store widget (requires WooCommerce).',
			),
			'Forms'                 => array(
				'icon'        => 'dashicons-email-alt',
				'description' => 'Form-plugin integration (requires the matching plugin).',
			),
			'Social & Integrations' => array(
				'icon'        => 'dashicons-share',
				'description' => 'Third-party service or social integration.',
			),
			'Header & Footer'       => array(
				'icon'        => 'dashicons-menu-alt',
				'description' => 'Building block for the Header/Footer Builder.',
			),
			'Atomic Widgets'        => array(
				'icon'        => 'dashicons-superhero',
				'description' => 'Elementor v4 atomic widget (requires Elementor atomic widgets).',
			),
			'Other'                 => array(
				'icon'        => 'dashicons-admin-generic',
				'description' => 'Control the visibility of this widget.',
			),
		);
	}

	/**
	 * Returns every widget shown in the Widget Manager, keyed by composite ID.
	 *
	 * Built on first use (not in the constructor) so add-ons that load after this
	 * plugin, such as LC Addons Kit Pro, can add their widgets through the
	 * `lcake_kit_admin_widgets` filter.
	 *
	 * @since 1.2.2
	 * @return array
	 */
	private function get_widgets() {
		if ( null === $this->widgets ) {
			$this->widgets = $this->load_widget_info();
		}

		return $this->widgets;
	}

	/**
	 * Parses all widget files to extract metadata for the admin interface.
	 *
	 * Scans the widget directories, reads file contents to extract icons, and
	 * maps widgets to their respective categories and third-party plugin dependencies.
	 *
	 * @since 1.0.0
	 * @return array Widget metadata keyed by composite ID, sorted by category then label.
	 */
	private function load_widget_info() {
		$widgets       = array();
		$folders       = array( 'lc-kit', 'lc-header-footer' );
		if ( LCAKE_Kit_Widget_Loader::atomic_supported() ) {
			$folders[] = 'lc-kit-atomic';
		}
		$category_map  = $this->get_category_map();
		$category_meta = $this->get_category_meta();

		foreach ( $folders as $folder ) {
			$path = LCAKE_EAK_PATH . 'includes/widgets/' . $folder . '/';
			if ( ! is_dir( $path ) ) {
				continue;
			}

			// Find PHP files inside folder and subfolders
			$files        = glob( $path . '*.php' );
			$subdir_files = glob( $path . '*/*.php' );
			$all_files    = array_merge( (array) $files, (array) $subdir_files );

			foreach ( $all_files as $file ) {
				$base  = basename( $file, '.php' ); // file name without .php
				$label = ucwords( str_replace( array( '-', '_' ), ' ', $base ) ); // convert to "Accordion" style
				if ( 'twitter-feed' === $base ) {
					$label = 'X (Twitter) Feed';
				}

				// Composite ID: matches the enable-check in LCAKE_Kit_Widget_Loader::register_widgets(),
				// and disambiguates same-named files that exist in more than one folder (e.g. "post-grid").
				$id = $folder . ':' . $base;

				if ( 'lc-kit-atomic' === $folder ) {
					$label   .= ' (Atomic)';
					$category = 'Atomic Widgets';
				} else {
					$category = 'lc-header-footer' === $folder
						? 'Header & Footer'
						: ( $category_map[ $base ] ?? 'Other' );
				}
				$meta     = $category_meta[ $category ] ?? $category_meta['Other'];

				$plugin_name = '';
				$plugin_link = '';

				if ( 'WooCommerce' === $category ) {
					$plugin_name = 'WooCommerce';
					$plugin_link = 'https://wordpress.org/plugins/woocommerce/';
				} elseif ( 'Forms' === $category ) {
					if ( 'contact-form-7' === $base ) {
						$plugin_name = 'Contact Form 7';
						$plugin_link = 'https://wordpress.org/plugins/contact-form-7/';
					} elseif ( 'mailchimp' === $base ) {
						$plugin_name = 'Mailchimp for WP';
						$plugin_link = 'https://wordpress.org/plugins/mailchimp-for-wp/';
					} elseif ( 'gravity-forms' === $base ) {
						$plugin_name = 'Gravity Forms';
						$plugin_link = 'https://www.gravityforms.com/';
					} elseif ( 'ninja-forms' === $base ) {
						$plugin_name = 'Ninja Forms';
						$plugin_link = 'https://wordpress.org/plugins/ninja-forms/';
					} elseif ( 'wp-forms' === $base ) {
						$plugin_name = 'WPForms';
						$plugin_link = 'https://wordpress.org/plugins/wpforms-lite/';
					} elseif ( 'fluent-form' === $base ) {
						$plugin_name = 'Fluent Forms';
						$plugin_link = 'https://wordpress.org/plugins/fluentform/';
					} elseif ( 'we-forms' === $base ) {
						$plugin_name = 'weForms';
						$plugin_link = 'https://wordpress.org/plugins/weforms/';
					} elseif ( 'formstack' === $base ) {
						$plugin_name = 'Formstack';
						$plugin_link = 'https://www.formstack.com/';
					} elseif ( 'type-form' === $base ) {
						$plugin_name = 'Typeform';
						$plugin_link = 'https://www.typeform.com/';
					}
				} elseif ( strpos( $base, 'betterdocs-' ) === 0 ) {
					$plugin_name = 'BetterDocs';
					$plugin_link = 'https://wordpress.org/plugins/betterdocs/';
				}

				$icon         = 'eicon-editor-list-bullet'; // default fallback icon
				$file_content = file_get_contents( $file );
				if ( false !== $file_content ) {
					if ( preg_match( '/function\s+get_icon\s*\(\s*\)\s*\{?\s*return\s+[\'"]([^\'"]+)[\'"]/i', $file_content, $matches ) ) {
						$icon = $matches[1];
					}
				}

				$widgets[ $id ] = array(
					'id'          => $id,
					'label'       => $label,
					'description' => $meta['description'],
					'icon'        => $icon,
					'category'    => $category,
					'plugin_name' => $plugin_name,
					'plugin_link' => $plugin_link,
				);
			}
		}

		/**
		 * Filters the widgets listed in the Widget Manager.
		 *
		 * Add-ons append entries with the same shape (id, label, description, icon,
		 * category, plugin_name, plugin_link; optionally 'pro' => true), keyed by
		 * the composite ID that LCAKE_Kit_Widget_Loader checks when registering.
		 *
		 * @since 1.2.2
		 * @param array $widgets Widget metadata keyed by composite ID.
		 */
		$widgets = (array) apply_filters( 'lcake_kit_admin_widgets', $widgets );

		// Sort widgets by category, then alphabetically by label within each category.
		uasort(
			$widgets,
			function ( $a, $b ) {
				$cat_cmp = strcmp( $a['category'], $b['category'] );
				return 0 !== $cat_cmp ? $cat_cmp : strcmp( $a['label'], $b['label'] );
			}
		);

		return $widgets;
	}

	/**
	 * Adds the "LC Kit" menu and submenu pages to the WordPress admin sidebar.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function add_settings_page() {
		// Add-ons (e.g. Pro) add their widgets via the lcake_kit_admin_widgets filter,
		// so this single page lists every widget.
		add_menu_page(
			esc_html__( 'LC Kit', 'lc-addons-kit-for-elementor' ),
			esc_html__( 'LC Kit', 'lc-addons-kit-for-elementor' ),
			'manage_options',
			$this->menu_slug,
			array( $this, 'render_settings_page' ),
			'dashicons-screenoptions',
			'4'
		);

		$this->page_hook = add_submenu_page(
			$this->menu_slug,
			esc_html__( 'LC Kit Widget Manager', 'lc-addons-kit-for-elementor' ),
			esc_html__( 'Widget Manager', 'lc-addons-kit-for-elementor' ),
			'manage_options',
			$this->menu_slug,
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Whether LC Addons Kit Pro is active.
	 *
	 * @since 1.2.2
	 * @return bool
	 */
	private function is_pro_active() {
		return defined( 'LCAKE_PRO_VERSION' );
	}

	/**
	 * Adds a "Get Pro" link as the last item of the LC Kit menu when Pro is not active.
	 *
	 * Runs late on admin_menu so it sits below every other LC Kit item
	 * (Header / Footer, etc.). A full URL as the menu slug makes WordPress
	 * output it as a plain external link.
	 *
	 * @since 1.2.2
	 * @return void
	 */
	public function add_get_pro_link() {
		if ( $this->is_pro_active() ) {
			return;
		}

		add_submenu_page(
			$this->menu_slug,
			esc_html__( 'Get LC Kit Pro', 'lc-addons-kit-for-elementor' ),
			'<span class="lcake-get-pro-link">' . esc_html__( 'Get Pro', 'lc-addons-kit-for-elementor' ) . '</span>',
			'manage_options',
			LCAKE_EAK_PRO_URL
		);
	}

	/**
	 * Loads styles for LC Kit admin links and controls.
	 *
	 * The LC Kit menu is visible across wp-admin.
	 *
	 * @since 1.2.2
	 * @return void
	 */
	public function enqueue_menu_styles() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_enqueue_style(
			'lcake-kit-admin-menu',
			LCAKE_EAK_URL . 'admin/css/admin-menu.css',
			array(),
			LCAKE_EAK_VERSION
		);
	}

	public function remove_wordpress_notices() {
		if ( isset( $_GET['page'] ) && sanitize_key( wp_unslash( $_GET['page'] ) ) === $this->menu_slug ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check to conditionally suppress admin notices; no data is saved or processed.
			remove_all_actions( 'admin_notices' );
			remove_all_actions( 'all_admin_notices' );
		}
	}

	public function register_settings() {
		register_setting(
			'lcake_kit_settings_group',
			'lcake_kit_enabled_widgets',
			array(
				'type'    => 'array',
				'default' => array(),
			)
		);
	}

	/**
	 * Registers REST API routes for the admin React app.
	 * 
	 * Adds the `/lcake-kit/v1/save-settings` endpoint to save enabled/disabled widgets.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_rest_routes() {
		register_rest_route(
			'lcake-kit/v1',
			'/save-settings',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_save_settings_rest' ),
				'permission_callback' => fn() => current_user_can( 'manage_options' ),
			)
		);
	}

	/**
	 * Callback for the REST API to save widget settings.
	 * 
	 * Receives an array of enabled widget IDs, validates them against known widgets,
	 * and updates the `lcake_kit_enabled_widgets` option in the database.
	 *
	 * @since 1.0.0
	 * @param \WP_REST_Request $request The incoming REST API request.
	 * @return \WP_REST_Response Response object indicating success or failure.
	 */
	public function handle_save_settings_rest( $request ) {
		$enabled_widgets   = $request->get_param( 'enabled_widgets' );
		$sanitized_enabled = array();
		if ( is_array( $enabled_widgets ) ) {
			$all_widget_keys = array_keys( $this->get_widgets() );
			foreach ( $enabled_widgets as $widget_id ) {
				$widget_id = trim( (string) $widget_id );
				if ( in_array( $widget_id, $all_widget_keys, true ) ) {
					$sanitized_enabled[] = $widget_id;
				}
			}
		}
		update_option( 'lcake_kit_enabled_widgets', $sanitized_enabled );
		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Settings saved successfully.', 'lc-addons-kit-for-elementor' ),
			),
			200
		);
	}

	/**
	 * Enqueues the React app scripts and styles for the admin settings page.
	 * 
	 * Passes localized settings, all widget metadata, and a REST nonce to the frontend app.
	 *
	 * @since 1.0.0
	 * @param string $hook The current admin page hook.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( $this->page_hook !== $hook ) {
			return;
		}

		$script_path       = 'admin/build/index.js';
		$script_asset_path = __DIR__ . '/build/index.asset.php';
		$script_asset      = file_exists( $script_asset_path ) ? require $script_asset_path : array(
			'dependencies' => array( 'wp-element' ),
			'version'      => filemtime( LCAKE_EAK_PATH . $script_path ),
		);

		wp_enqueue_script(
			'lcake-kit-react-app',
			LCAKE_EAK_URL . $script_path,
			$script_asset['dependencies'],
			$script_asset['version'],
			true
		);

		wp_enqueue_style(
			'lcake-kit-admin-styles',
			LCAKE_EAK_URL . 'admin/css/admin-styles.css',
			array(),
			filemtime( LCAKE_EAK_PATH . 'admin/css/admin-styles.css' )
		);

		wp_enqueue_style( 'elementor-icons' );

		$widgets         = $this->get_widgets();
		$enabled_widgets = get_option( 'lcake_kit_enabled_widgets', null );
		if ( null === $enabled_widgets ) {
			$enabled_widgets = array_keys( $widgets );
		}

		wp_localize_script(
			'lcake-kit-react-app',
			'LCAKE_SETTINGS',
			array(
				'all_widgets'     => array_values( $widgets ),
				'enabled_widgets' => $enabled_widgets,
				'api_url'         => rest_url( 'lcake-kit/v1/save-settings' ),
				'nonce'           => wp_create_nonce( 'wp_rest' ),
			)
		);
	}

	public function render_settings_page() {
		?>
		<div class="wrap" id="lcake-kit-react-root">
			<div class="lcake-kit-loading">
				<span class="lcake-kit-spinner"></span>
				<p><?php esc_html_e( 'Loading Widget Manager…', 'lc-addons-kit-for-elementor' ); ?></p>
			</div>
		</div>
		<?php
	}
}
