<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MCP ability: the entry point for "build me a website". Returns the build
 * workflow, the widget rules, a section-by-section widget plan for the kind of
 * site requested, what each chosen widget needs, and which extra plugins the
 * site should have installed before it is considered ready.
 *
 * @since 0.9.0
 */
class LCAKE_Mcp_Get_Build_Guide_Ability extends LCAKE_Mcp_Ability {

	protected function get_slug() {
		return 'get-build-guide';
	}

	protected function get_label() {
		return __( 'Get LC Addons Kit Build Guide', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'CALL THIS FIRST when asked to build or redesign a website/page. Returns the exact build workflow and rules, a section-by-section plan that maps each section to the right LC Addons Kit widget for the requested site type (saas, business, restaurant, portfolio, blog, shop, event), what each widget needs (images, API keys, posts), and which extra WordPress plugins are installed or missing (contact form, WooCommerce, SEO, ...). Read-only.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'site_type' => array(
					'type'        => 'string',
					'description' => 'What is being built, in plain words, e.g. "SaaS landing page", "coffee shop", "photography portfolio", "online store". Optional; defaults to a local business plan.',
				),
			),
		);
	}

	protected function get_output_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'plan_id'               => array( 'type' => 'string' ),
				'plan_label'            => array( 'type' => 'string' ),
				'workflow'              => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				'rules'                 => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				'sections'              => array( 'type' => 'array' ),
				'widget_requirements'   => array( 'type' => 'array' ),
				'plugin_requirements'   => array( 'type' => 'array' ),
				'tell_the_user'         => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				'available_plans'       => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
			),
		);
	}

	/**
	 * @return string[]
	 */
	public static function workflow() {
		return array(
			'1. Call lc-addons-kit-get-build-guide with the site type, then lc-addons-kit-list-widgets.',
			'2. Tell the user in one short message which sections/widgets you will use and which plugins or details (API keys, images, phone number, form) are still missing. Do not block on optional items; build, then list them at the end.',
			'3. lc-addons-kit-create-page (status "draft" while building unless told to publish; template "elementor_canvas" for full-width landing pages, "header_footer" to keep the theme header/footer).',
			'3b. A whole website needs a header and a footer. Use lc-addons-kit-create-header-footer (type "header", then type "footer"; it uses LC Kit\'s own Header / Footer post type, not Elementor Pro) and fill each with lc-addons-kit-save-page using the returned header_footer_id. First call lc-addons-kit-save-menu with the pages you built (and the theme menu location from list-menus). Header = lc-header-footer-site-logo (or lc-header-footer-site-title), lc-header-footer-nav-menu with settings {"menu": menu_id from save-menu}, and a call-to-action button; footer = brand blurb, link columns, contact details (lc-header-footer-contact-info) and lc-header-footer-copyright-text. Check first with its already_existing list so you do not create duplicates. Both are drafts until published (step 8).',
			'4. For every section in order: lc-addons-kit-add-container (parent "document"; give each section a css_id that matches its menu/anchor link, set background_color, padding, direction, gap).',
			'5. Insert widgets into those containers with lc-addons-kit-insert-widget. Call lc-addons-kit-get-widget-schema (include_style true) before using a widget for the first time; its usage field shows where it belongs and a working example.',
			'6. Rows of cards: add a nested row container (direction "row", wrap true) and give each child widget _element_width "initial" plus _element_custom_width {"unit":"%","size":31.5} (3 per row).',
			'7. Re-check the result: fix anything off with lc-addons-kit-update-widget-settings (needs the element_id returned at insert time). Then give every page you built an SEO title (up to 60 characters) and description (up to 160) with lc-addons-kit-update-page seo_title / seo_description.',
			'7b. If the user supplied an HTML design: lc-addons-kit-analyze-html, then lc-addons-kit-convert-html-to-elementor, create-page (draft) and save-page instead of steps 4-5; then improve sections with LC widgets (search-widgets). Finish with lc-addons-kit-validate-elementor-tree.',
			'7c. CLONING / COPYING AN EXISTING WEBSITE (mandatory): (a) list the original\'s page types: home, inner pages, blog/archive, single post, 404. (b) Create ONE header and ONE footer with lc-addons-kit-create-header-footer (condition entire_site) and fill them from the original\'s header/footer (convert-html-to-elementor returns them separately as "header" and "footer"); never put the header or footer inside a page. (c) Rebuild every page with lc-addons-kit-convert-html-to-elementor then replace what is left with LC widgets (search-widgets): menus = lcake-kit-simple-menu, FAQ = lcake-kit-faq, pricing = lcake-kit-pricing-table, tabs = lcake-kit-tab, testimonials/reviews/team/features with the matching LC widget. (d) Blog / archive / category / news pages: create a page for them and use the LIVE lcake-kit-post-grid widget so real posts show, plus lcake-kit-breadcrumbs. Never copy post cards as static text. (e) Use core Elementor widgets only when no LC widget fits, and say which ones in the final summary.',
			'8. Finish: tell the user in two or three plain lines what you built and give a share-preview link for the main page (it opens without logging in, also on a phone), then ask once "Shall I publish it now?". Only after a clear yes, call lc-addons-kit-publish-content ONCE with the ids of all pages, the header and the footer and confirm_publish true, then give the live links. Then list what they still need to do (install plugins, add API keys, replace placeholder images). If publishing is switched off, give the edit links instead.',
		);
	}

	/**
	 * @return string[]
	 */
	public static function rules() {
		return array(
			'LC FIRST, ALWAYS: before placing ANY widget, check lc_widget_catalog and core_to_lc in this guide (or search-widgets). Headings = lcake-kit-heading, buttons = lcake-kit-button, menus = lcake-kit-simple-menu, cards = icon-box/image-box, lists = feature-list, counters = funfact, tabs/accordion/FAQ = LC widgets, blog/archive = post-grid. An Elementor core widget is allowed only when the catalog has no LC widget for the job.',
			'PRIORITY 1: use an LC Addons Kit widget (source "lc-addons-kit") for every section where one fits. PRIORITY 2: Elementor core widgets (source "elementor") only where no plugin widget fits.',
			'Header and footer ALWAYS go in LC Kit\'s Header / Footer templates (create-header-footer), never inside page content, also when cloning a site. Archive/blog listings ALWAYS use a live LC post widget, never static copies. A clone that uses core Elementor widgets where an LC widget fits is wrong.',
			'Never use the Elementor "html" widget for content or layout, and never paste the whole design into it. Build real containers and widgets.',
			'Match the user\'s content, section order, copy and colours. Do not invent facts, prices, phone numbers, addresses or API keys; use clearly marked placeholders and list them for the user.',
			'Set colours with each widget\'s own Style controls (see get-widget-schema with include_style true).',
			'Images: copy an image URL the user gave into the Media Library with import-image and use its "elementor" value ({"id","url"}), use files already on the site (/wp-content/uploads/...), or skip the image widget. Never invent image URLs.',
			'Widgets that need an API key must not be filled with fake keys. Use lcake_kit_testimonial for reviews, or ask the user.',
			'Forms: Elementor cannot send mail. Use the core "shortcode" widget with the shortcode of an installed form plugin; if none is active tell the user which to install.',
			'One h1 per page (the hero headline); section titles are h2.',
			'Do not place widgets inside widgets; widgets go in containers. Containers can nest.',
		);
	}

	/**
	 * Every installed LC Addons Kit widget with what it is for, so the AI knows them all.
	 *
	 * @param array $live Live Elementor widget instances.
	 * @return array[]
	 */
	private static function lc_catalog( array $live ) {
		$out = array();
		foreach ( array_keys( LCAKE_Mcp_Widget_Types::get() ) as $type ) {
			if ( ! isset( $live[ $type ] ) ) {
				continue;
			}
			$g     = LCAKE_Mcp_Widget_Guide::get( $type );
			$out[] = array(
				'type'    => $type,
				'title'   => $live[ $type ]->get_title(),
				'use_for' => is_array( $g ) ? (string) $g['use_for'] : '',
			);
		}

		return $out;
	}

	public function execute( $input = array() ) {
		$input   = is_array( $input ) ? $input : array();
		$plan_id = LCAKE_Mcp_Site_Planner::resolve_plan_id( isset( $input['site_type'] ) ? (string) $input['site_type'] : '' );
		$plans   = LCAKE_Mcp_Site_Planner::plans();
		$plan    = $plans[ $plan_id ];

		$live         = class_exists( '\Elementor\Plugin' ) && \Elementor\Plugin::$instance->widgets_manager
			? \Elementor\Plugin::$instance->widgets_manager->get_widget_types()
			: array();
		$widget_keys  = array();
		$sections_out = array();

		foreach ( $plan['sections'] as $section ) {
			$available = array();
			foreach ( $section['widgets'] as $key ) {
				$type = LCAKE_Mcp_Widget_Guide::plan_widget( $key );
				if ( $type && ! in_array( $type, $available, true ) ) {
					$available[] = $type;
					if ( LCAKE_Mcp_Widget_Guide::PLUGIN_PREFIX . $key === $type ) {
						$widget_keys[] = $key;
					}
				}
			}

			$sections_out[] = array(
				'section' => $section['id'],
				'widgets' => $available,
				'note'    => $section['note'],
			);
		}

		$plugins = LCAKE_Mcp_Site_Planner::check_capabilities( $plan['capabilities'] );
		$tell    = array();

		foreach ( $plugins as $row ) {
			if ( 'active' !== $row['status'] ) {
				$tell[] = sprintf( '%s: %s. Suggested: %s.', $row['label'], 'installed_inactive' === $row['status'] ? 'installed but not active' : 'not installed', $row['recommended'] );
			}
		}

		$widget_reqs = LCAKE_Mcp_Site_Planner::widget_needs( $widget_keys );
		foreach ( $widget_reqs as $req ) {
			$tell[] = sprintf( '%s needs %s.', $req['widget'], $req['needs'] );
		}

		return array(
			'plan_id'             => $plan_id,
			'plan_label'          => $plan['label'],
			'workflow'            => self::workflow(),
			'rules'               => self::rules(),
			'sections'            => $sections_out,
			'widget_requirements' => $widget_reqs,
			'plugin_requirements' => $plugins,
			'tell_the_user'       => $tell,
			'available_plans'     => array_keys( $plans ),
		);
	}
}
