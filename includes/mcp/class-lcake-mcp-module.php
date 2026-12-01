<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bootstraps LC Addons Kit's own, standalone MCP server.
 *
 * This does NOT ride on Elementor's own "elementor-mcp-server" (its shared
 * tool registry, its `elementor_mcp_enabled` toggle, or its admin UI) — it
 * creates a second, independent MCP server at its own REST route, gated by
 * its own toggle. Elementor's widget-facing MCP tools are also unusable for
 * LC Addons Kit widgets regardless (they only support Atomic/V4 widgets plus
 * a small hardcoded legacy allowlist; every LC Addons Kit widget is a classic
 * widget outside that allowlist), so there was never a good reason to depend
 * on that server beyond convenience — and convenience isn't worth coupling to
 * a toggle and UI this plugin doesn't control.
 *
 * The one thing this still needs from Elementor is the `wordpress/mcp-adapter`
 * PHP library (`WP\MCP\Core\McpAdapter`) and the WordPress Abilities API
 * (`wp_register_ability()`) — both are bundled in Elementor core, which this
 * plugin already requires outright (LC Addons Kit widgets are Elementor
 * widgets; that dependency isn't optional). Nothing here touches Elementor
 * Pro, Elementor's MCP settings, or Elementor's own server/registry.
 *
 * Server: POST to /wp-json/lc-addons-kit/mcp (see self::is_enabled()).
 *
 * Discovery abilities (list-widgets, get-widget-schema) are read-only and on
 * whenever the server itself is on. Mutating abilities (insert-widget,
 * update-widget-settings) additionally require their own explicit opt-in —
 * off by default even when the server is on — via:
 *
 *     add_filter( 'lcake/mcp/mutations_enabled', '__return_true' );
 *
 * @since 0.8.0
 */
class LCAKE_Mcp_Module {

	const CATEGORY = 'lc-addons-kit';

	const MUTATIONS_FILTER = 'lcake/mcp/mutations_enabled';

	const ENABLED_OPTION = 'lcake_mcp_enabled';

	const ENABLED_FILTER = 'lcake/mcp/enabled';

	const SERVER_ID = 'lc-addons-kit-mcp-server';

	const SERVER_NAMESPACE = 'lc-addons-kit';

	const SERVER_ROUTE = 'mcp';

	/**
	 * @var LCAKE_Mcp_Module|null
	 */
	private static $instance = null;

	/**
	 * @var LCAKE_Mcp_Ability[]
	 */
	private $abilities = array();

	/**
	 * @var LCAKE_Mcp_Ability[]
	 */
	private $prompt_abilities = array();

	/**
	 * Get the singleton instance.
	 *
	 * @return LCAKE_Mcp_Module
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor. Registers the ability category, the abilities themselves,
	 * integrates with Elementor's unified MCP server if present,
	 * and initializes this plugin's own MCP server.
	 */
	public function __construct() {
		self::$instance = $this;

		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
		add_action( 'upgrader_process_complete', array( 'LCAKE_Mcp_Widget_Knowledge', 'flush' ) );
		add_action( 'activated_plugin', array( 'LCAKE_Mcp_Widget_Knowledge', 'flush' ) );
		add_action( 'deactivated_plugin', array( 'LCAKE_Mcp_Widget_Knowledge', 'flush' ) );

		// Hook into Elementor's MCP tools filter so Elementor's unified MCP server exposes our tools
		add_filter( 'elementor/mcp/server/tools', array( $this, 'filter_elementor_tools' ) );
		add_action( 'init', array( $this, 'register_with_elementor_registry' ), 5 );

		if ( self::is_active() ) {
			\WP\MCP\Core\McpAdapter::instance();
			add_action( 'mcp_adapter_init', array( $this, 'register_server' ) );
			add_filter( 'mcp_adapter_prompt_name', array( $this, 'filter_prompt_name' ), 10, 2 );
		}
	}

	/**
	 * Whether the WordPress Abilities API and the MCP adapter library are
	 * both present. Both ship in Elementor core (a hard requirement of this
	 * plugin already); this module is otherwise a no-op.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return function_exists( 'wp_register_ability' ) && class_exists( '\WP\MCP\Core\McpAdapter' );
	}

	/**
	 * Whether LC Addons Kit's own MCP server should exist at all. On by
	 * default; a site owner can turn it off via the lcake_mcp_enabled
	 * option or the lcake/mcp/enabled filter.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$option_enabled = '1' === (string) get_option( self::ENABLED_OPTION, '1' );

		return (bool) apply_filters( self::ENABLED_FILTER, $option_enabled ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- constant is the prefixed hook 'lcake/mcp/enabled'.
	}

	/**
	 * Whether the mutating abilities (insert-widget, update-widget-settings)
	 * should be registered at all. Off by default: a site owner must opt in
	 * via the admin page's "Let AI edit content" checkbox, or the
	 * lcake/mcp/mutations_enabled filter for headless/dev use.
	 *
	 * @return bool
	 */
	public static function are_mutations_enabled() {
		if ( class_exists( 'LCAKE_Mcp_Admin_Page' ) ) {
			return LCAKE_Mcp_Admin_Page::are_mutations_enabled();
		}

		return (bool) apply_filters( self::MUTATIONS_FILTER, false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- constant is the prefixed hook 'lcake/mcp/mutations_enabled'.
	}

	/**
	 * Lazily instantiates this module's abilities.
	 *
	 * @return LCAKE_Mcp_Ability[]
	 */
	public function get_abilities() {
		if ( empty( $this->abilities ) ) {
			$this->abilities = array(
				new LCAKE_Mcp_List_Widgets_Ability(),
				new LCAKE_Mcp_Get_Widget_Schema_Ability(),
				new LCAKE_Mcp_Get_Build_Guide_Ability(),
				new LCAKE_Mcp_Check_Requirements_Ability(),
				new LCAKE_Mcp_Search_Widgets_Ability(),
				new LCAKE_Mcp_Get_Widget_Details_Ability(),
				new LCAKE_Mcp_Get_Widget_Defaults_Ability(),
				new LCAKE_Mcp_Get_Widget_Dependencies_Ability(),
				new LCAKE_Mcp_Get_Widget_Styles_Schema_Ability(),
				new LCAKE_Mcp_Get_Widget_Responsive_Schema_Ability(),
				new LCAKE_Mcp_Map_Design_Ability( false ),
				new LCAKE_Mcp_Map_Design_Ability( true ),
				new LCAKE_Mcp_Get_Page_Ability(),
				new LCAKE_Mcp_List_Revisions_Ability(),
				new LCAKE_Mcp_Get_Site_Information_Ability(),
				new LCAKE_Mcp_Get_Active_Theme_Ability(),
				new LCAKE_Mcp_Get_Active_Plugins_Ability(),
				new LCAKE_Mcp_Get_Post_Types_Ability(),
				new LCAKE_Mcp_Get_Taxonomies_Ability(),
				new LCAKE_Mcp_Get_Website_Capabilities_Ability(),
				new LCAKE_Mcp_List_Elementor_Widgets_Ability(),
				new LCAKE_Mcp_Get_Elementor_Widget_Schema_Ability(),
				new LCAKE_Mcp_Get_Global_Settings_Ability(),
				new LCAKE_Mcp_Get_Global_Colors_Ability(),
				new LCAKE_Mcp_Get_Global_Typography_Ability(),
				new LCAKE_Mcp_Get_Templates_Ability(),
				new LCAKE_Mcp_List_Posts_Ability(),
				new LCAKE_Mcp_Get_Post_Ability(),
				new LCAKE_Mcp_Analyze_Html_Ability( 'analyze-html' ),
				new LCAKE_Mcp_Analyze_Html_Ability( 'analyze-design' ),
				new LCAKE_Mcp_Generate_Page_Structure_Ability(),
				new LCAKE_Mcp_Convert_Html_Ability(),
				new LCAKE_Mcp_Generate_Page_Preview_Ability(),
				new LCAKE_Mcp_Get_Integration_Options_Ability(),
				new LCAKE_Mcp_List_Forms_Ability(),
				new LCAKE_Mcp_List_Pages_Ability(),
				new LCAKE_Mcp_Get_Page_Tree_Ability(),
				new LCAKE_Mcp_Validate_Tree_Ability(),
				new LCAKE_Mcp_Preview_Page_Ability(),
				new LCAKE_Mcp_List_Menus_Ability(),
			);

			if ( static::are_mutations_enabled() ) {
				$this->abilities[] = new LCAKE_Mcp_Create_Page_Ability();
				$this->abilities[] = new LCAKE_Mcp_Add_Container_Ability();
				$this->abilities[] = new LCAKE_Mcp_Insert_Widget_Ability();
				$this->abilities[] = new LCAKE_Mcp_Update_Widget_Settings_Ability();
				$this->abilities[] = new LCAKE_Mcp_Update_Element_Ability();
				$this->abilities[] = new LCAKE_Mcp_Move_Element_Ability();
				$this->abilities[] = new LCAKE_Mcp_Duplicate_Element_Ability();
				$this->abilities[] = new LCAKE_Mcp_Delete_Element_Ability();
				$this->abilities[] = new LCAKE_Mcp_Update_Page_Ability();
				$this->abilities[] = new LCAKE_Mcp_Duplicate_Page_Ability();
				$this->abilities[] = new LCAKE_Mcp_Delete_Page_Ability();
				$this->abilities[] = new LCAKE_Mcp_Save_Page_Ability();
				$this->abilities[] = new LCAKE_Mcp_Restore_Revision_Ability();
				$this->abilities[] = new LCAKE_Mcp_Create_Template_Ability();
				$this->abilities[] = new LCAKE_Mcp_Create_Header_Footer_Ability();
				$this->abilities[] = new LCAKE_Mcp_Publish_Content_Ability();
				$this->abilities[] = new LCAKE_Mcp_Create_Form_Ability();
				$this->abilities[] = new LCAKE_Mcp_Insert_Form_Ability();
				$this->abilities[] = new LCAKE_Mcp_Upload_Svg_Ability();
				$this->abilities[] = new LCAKE_Mcp_Add_Custom_Css_Ability();
				$this->abilities[] = new LCAKE_Mcp_Create_Post_Ability();
				$this->abilities[] = new LCAKE_Mcp_Update_Post_Ability();
				$this->abilities[] = new LCAKE_Mcp_Delete_Post_Ability();
				$this->abilities[] = new LCAKE_Mcp_Assign_Category_Ability();
				$this->abilities[] = new LCAKE_Mcp_Assign_Tags_Ability();
				$this->abilities[] = new LCAKE_Mcp_Set_Featured_Image_Ability();
				$this->abilities[] = new LCAKE_Mcp_Save_Menu_Ability();
				$this->abilities[] = new LCAKE_Mcp_Import_Image_Ability();
				$this->abilities[] = new LCAKE_Mcp_Share_Preview_Ability();
			}
		}

		return $this->abilities;
	}

	/**
	 * Prompt abilities (MCP prompts = slash commands in clients such as
	 * Claude Code). Read-only guidance; they never change site content.
	 *
	 * @return LCAKE_Mcp_Ability[]
	 */
	public function get_prompt_abilities() {
		if ( empty( $this->prompt_abilities ) ) {
			$this->prompt_abilities = array(
				new LCAKE_Mcp_Build_Website_Prompt(),
				new LCAKE_Mcp_Check_Site_Prompt(),
				new LCAKE_Mcp_Widget_Guide_Prompt(),
				new LCAKE_Mcp_Make_It_Work_Prompt(),
			);
		}

		return $this->prompt_abilities;
	}

	/**
	 * Gives our prompts short names ("build-website" instead of
	 * "lc-addons-kit-build-website"), so clients show /mcp__lc-addons-kit__build-website.
	 *
	 * @param string       $name    Sanitized prompt name.
	 * @param \WP_Ability $ability Source ability.
	 * @return string
	 */
	public function filter_prompt_name( $name, $ability ) {
		$prefix = LCAKE_Mcp_Ability::ABILITY_PREFIX;

		if ( is_object( $ability ) && method_exists( $ability, 'get_name' ) && 0 === strpos( $ability->get_name(), $prefix ) ) {
			return substr( $ability->get_name(), strlen( $prefix ) );
		}

		return $name;
	}

	/**
	 * Instructions sent to the MCP client when it connects (the MCP
	 * "instructions" field). Keep short: the full rules come from
	 * lc-addons-kit/get-build-guide.
	 *
	 * @return string
	 */
	public static function get_server_instructions() {
		return implode(
			"
",
			array(
				'LC Addons Kit builds Elementor pages with the LC Addons Kit widget set.',
				'To build or redesign a website/page: FIRST call lc-addons-kit-get-build-guide (pass the site type) and follow its workflow. It also reports which extra plugins (contact form, WooCommerce, SEO, ...) are missing so you can tell the user what to install.',
				'Widget priority: LC Addons Kit widgets (source "lc-addons-kit") first, Elementor core widgets only where none fits. Never use the HTML widget for content or layout.',
				'Use lc-addons-kit-list-widgets to see every widget with use_for/needs, and lc-addons-kit-get-widget-schema before using a widget (its usage field shows where it belongs and a working example).',
				'For each design component: lc-addons-kit-map-design-to-lc-widgets (or search-widgets) to pick the widget, then get-widget-details / get-widget-styles-schema / get-widget-responsive-schema to verify it can do what the design needs. Show the user the mapping and why.',
				'To rebuild an HTML design: lc-addons-kit-analyze-html, then lc-addons-kit-convert-html-to-elementor (native containers and widgets, FAQ/pricing become LC widgets), create-page as draft, save-page with the returned elements, then validate-elementor-tree and preview-page. Tell the user what not_converted lists (forms, scripts, svg, gradients).',
				'Make it WORK, not just look right: forms, signups, bookings and shops need a plugin behind them. For every form/signup/booking/shop part, call lc-addons-kit-get-integration-options, then ASK THE USER which option they want (and which email receives messages); never pick a plugin, form or email address yourself. Then create-form (Mveous or Contact Form 7) or list-forms, and place it with insert-form. For gradients, SVG, video and icons use the converter and upload-svg; for effects no widget can do use add-custom-css; never copy scripts, use LC widgets (see javascript.suggested_replacements).',
				'A WHOLE WEBSITE always includes a header and a footer: build them with lc-addons-kit-create-header-footer (type "header", then "footer"; LC Kit\'s own Header / Footer post type, no Elementor Pro needed) and fill each with save-page using the returned header_footer_id. First save-menu with the pages you built. Header = lc-header-footer-site-logo, lc-header-footer-nav-menu {"menu": menu_id}, a call-to-action button. Footer = short about text, link columns, contact details, lc-header-footer-copyright-text.',
				'Everything you build starts as a draft, so nothing is public by accident. The user may be chatting with you in a plain chat window with no admin access, so do it all from here: when the pages, header and footer are built, tell the user what you made in two or three lines and ask once: "Shall I publish it now?" Only after they clearly say yes call lc-addons-kit-publish-content ONCE with every id (pages, header, footer) and confirm_publish true, then give them the live links. If publishing is switched off by the site owner the tool says so: then give the edit links instead. Deleting also needs the user\'s yes (confirm_delete). Call lc-addons-kit-get-website-capabilities to see what is allowed.',
				'Talk to the user in plain words: no tool names, no JSON. Ask only what changes the result (for example which form plugin to use).',
				'To EDIT an existing page: lc-addons-kit-list-pages to find the post_id, lc-addons-kit-get-page-tree for element_ids, then update-widget-settings / update-element / move-element / duplicate-element / delete-element, and finish with lc-addons-kit-validate-elementor-tree and lc-addons-kit-preview-page. Change only what was asked; leave other sections untouched.',
				'Never invent image URLs, API keys, phone numbers or prices. You cannot install plugins: tell the user what to install.',
				'Slash commands: build-website, check-site, make-it-work, widget-guide.',
			)
		);
	}

	/**
	 * Returns structured metadata about all currently exposed abilities.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_tools_metadata() {
		$items = array();
		foreach ( $this->get_abilities() as $ability ) {
			$items[] = array(
				'id'           => $ability->get_id(),
				'slug'         => $ability->get_slug_name(),
				'label'        => $ability->get_label_text(),
				'description'  => $ability->get_description_text(),
				'input_schema' => $ability->get_input_schema_array(),
				'mutating'     => $ability->is_mutating(),
				'annotations'  => $ability->get_annotations_array(),
			);
		}
		return $items;
	}

	/**
	 * Appends LC Addons Kit tools to Elementor's unified MCP server tools filter.
	 *
	 * @param array $tools
	 * @return array
	 */
	public function filter_elementor_tools( $tools ) {
		$tools = is_array( $tools ) ? $tools : array();

		if ( ! self::is_enabled() ) {
			return $tools;
		}

		foreach ( $this->get_abilities() as $ability ) {
			$tools[] = $ability->get_id();
		}

		return array_values( array_unique( $tools ) );
	}

	/**
	 * Contributes tools to Elementor MCP Composer's shared registry if available.
	 */
	public function register_with_elementor_registry() {
		if ( ! self::is_enabled() ) {
			return;
		}

		if ( class_exists( '\Elementor\MCP\Composer\Mcp\Registry' ) ) {
			$tools = array();
			foreach ( $this->get_abilities() as $ability ) {
				$tools[] = $ability->get_id();
			}
			\Elementor\MCP\Composer\Mcp\Registry::instance()->register_tools( $tools );
		}
	}

	/**
	 * Checks whether Elementor Core's own MCP server is active.
	 *
	 * @return bool
	 */
	public static function is_elementor_mcp_active() {
		if ( class_exists( '\Elementor\MCP\Composer\Admin\McpSettingsController' ) ) {
			return \Elementor\MCP\Composer\Admin\McpSettingsController::is_enabled();
		}

		$val = get_option( 'elementor_mcp_enabled', null );
		return null !== $val ? (bool) $val : false;
	}

	/**
	 * Registers the "lc-addons-kit" ability category.
	 */
	public function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'LC Addons Kit', 'lc-addons-kit-for-elementor' ),
				'description' => __( 'Build and edit Elementor pages with LC Addons Kit widgets.', 'lc-addons-kit-for-elementor' ),
			)
		);
	}

	/**
	 * Registers each ability with the WordPress Abilities API. Abilities are
	 * always registered (each still enforces its own capability check on
	 * every call); only the server that exposes them over MCP is gated by
	 * self::is_enabled().
	 */
	public function register_abilities() {
		if ( ! self::is_active() ) {
			return;
		}

		foreach ( $this->get_abilities() as $ability ) {
			$ability->register();
		}

		foreach ( $this->get_prompt_abilities() as $ability ) {
			$ability->register();
		}
	}

	/**
	 * Creates LC Addons Kit's own MCP server. Runs on the `mcp_adapter_init`
	 * action, as required by McpAdapter::create_server().
	 *
	 * @param \WP\MCP\Core\McpAdapter $adapter
	 */
	public function register_server( $adapter ) {
		if ( ! self::is_enabled() ) {
			return;
		}

		if ( ! ( $adapter instanceof \WP\MCP\Core\McpAdapter ) ) {
			return;
		}

		$tools = array();
		foreach ( $this->get_abilities() as $ability ) {
			$tools[] = $ability->get_id();
		}

		if ( empty( $tools ) ) {
			return;
		}

		$prompts = array();
		foreach ( $this->get_prompt_abilities() as $ability ) {
			$prompts[] = $ability->get_id();
		}

		$result = $adapter->create_server(
			self::SERVER_ID,
			self::SERVER_NAMESPACE,
			self::SERVER_ROUTE,
			__( 'LC Addons Kit MCP', 'lc-addons-kit-for-elementor' ),
			self::get_server_instructions(),
			defined( 'LCAKE_EAK_VERSION' ) ? LCAKE_EAK_VERSION : '0.0.0',
			array( \WP\MCP\Transport\HttpTransport::class ),
			\WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler::class,
			\WP\MCP\Infrastructure\Observability\NullMcpObservabilityHandler::class,
			$tools,
			array(),
			$prompts
		);

		if ( is_wp_error( $result ) && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- debug-only diagnostics.
			error_log( sprintf( '[LC Addons Kit MCP] Server registration failed: %s', $result->get_error_message() ) );
		}
	}
}
