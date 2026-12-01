<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base class for abilities exposed as MCP *prompts*. MCP clients list prompts
 * as slash commands (Claude Code: /mcp__lc-addons-kit__build-website), which is
 * how a user starts a guided build without having to know the tool names.
 *
 * A prompt ability returns a message for the model to act on; it changes
 * nothing on the site by itself.
 *
 * @since 0.9.0
 */
abstract class LCAKE_Mcp_Prompt_Ability extends LCAKE_Mcp_Ability {

	protected function get_output_schema() {
		return array( 'type' => 'object' );
	}

	/**
	 * @param string $text
	 * @return array
	 */
	protected function message( $text ) {
		return array(
			'messages' => array(
				array(
					'role'    => 'user',
					'content' => array(
						'type' => 'text',
						'text' => $text,
					),
				),
			),
		);
	}

	public function register() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		wp_register_ability(
			$this->get_id(),
			array(
				'label'               => $this->get_label(),
				'description'         => $this->get_description(),
				'category'            => LCAKE_Mcp_Module::CATEGORY,
				'input_schema'        => $this->get_input_schema(),
				'output_schema'       => $this->get_output_schema(),
				'execute_callback'    => array( $this, 'execute_guarded' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'meta'                => array(
					'annotations'  => $this->get_annotations(),
					'mcp'          => array(
						'public' => LCAKE_Mcp_Module::is_enabled(),
						'type'   => 'prompt',
					),
					'show_in_rest' => true,
				),
			)
		);
	}
}

/**
 * /build-website: guided end-to-end build.
 */
class LCAKE_Mcp_Build_Website_Prompt extends LCAKE_Mcp_Prompt_Ability {

	protected function get_slug() {
		return 'build-website';
	}

	protected function get_label() {
		return __( 'Build a website', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Describe the website you want (or paste an HTML design). Claude plans it with LC Addons Kit widgets first, checks which plugins you still need, builds the Elementor page and gives you a ready-to-use checklist.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'brief' => array(
					'type'        => 'string',
					'description' => 'What the website is for: business, audience, sections wanted, colours, tone. Example: "Landing page for a coffee shop in Austin, warm brown colours".',
				),
				'html'  => array(
					'type'        => 'string',
					'description' => 'Optional: an HTML design to reproduce exactly as an Elementor page.',
				),
			),
		);
	}

	public function execute( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$brief = isset( $input['brief'] ) ? trim( (string) $input['brief'] ) : '';
		$html  = isset( $input['html'] ) ? trim( (string) $input['html'] ) : '';

		$lines   = array();
		$lines[] = 'Build a website on this WordPress site with the lc-addons-kit tools.';
		$lines[] = '';
		$lines[] = '' !== $brief ? 'What to build: ' . $brief : 'What to build: not specified. Ask the user ONE short question about the business and the sections they want, then continue.';

		if ( '' !== $html ) {
			$lines[] = '';
			$lines[] = 'Reproduce this HTML design faithfully (same sections, order, copy and colours) as real Elementor containers and widgets, not as an HTML widget. Start with lc-addons-kit-analyze-html and lc-addons-kit-convert-html-to-elementor, then save with save-page. The design\'s header and footer go into LC Kit Header / Footer templates (create-header-footer), blog/archive listings use the live LC post widgets, and every section uses LC Addons Kit widgets first:';
			$lines[] = $html;
		}

		$lines[] = '';
		$lines[] = 'Workflow:';
		foreach ( LCAKE_Mcp_Get_Build_Guide_Ability::workflow() as $step ) {
			$lines[] = $step;
		}

		$lines[] = '';
		$lines[] = 'Rules:';
		foreach ( LCAKE_Mcp_Get_Build_Guide_Ability::rules() as $rule ) {
			$lines[] = '- ' . $rule;
		}

		$lines[] = '';
		$lines[] = 'Start now by calling lc-addons-kit-get-build-guide with a site_type that matches the request.';

		return $this->message( implode( "\n", $lines ) );
	}
}

/**
 * /check-site: what is installed / missing for a ready-to-use site.
 */
class LCAKE_Mcp_Check_Site_Prompt extends LCAKE_Mcp_Prompt_Ability {

	protected function get_slug() {
		return 'check-site';
	}

	protected function get_label() {
		return __( 'Check what the site needs', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Checks which plugins your kind of website needs (contact form, shop, SEO, email, analytics) and tells you what to install or activate.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'site_type' => array(
					'type'        => 'string',
					'description' => 'Kind of website, e.g. "online store", "restaurant", "SaaS landing page".',
				),
			),
		);
	}

	public function execute( $input = array() ) {
		$input     = is_array( $input ) ? $input : array();
		$site_type = isset( $input['site_type'] ) ? trim( (string) $input['site_type'] ) : '';

		return $this->message(
			'Call lc-addons-kit-check-requirements' . ( '' !== $site_type ? ' with site_type "' . $site_type . '"' : '' ) . '. ' .
			'Then explain in plain, non-technical language: (1) what is ready, (2) each plugin the site owner still needs to install or activate and why, with the link from the result, (3) the order to do it in. ' .
			'You cannot install plugins yourself; do not claim you did. Offer to build the website once the essentials are in place.'
		);
	}
}

/**
 * /widget-guide: explains the widgets and where to use them.
 */
class LCAKE_Mcp_Widget_Guide_Prompt extends LCAKE_Mcp_Prompt_Ability {

	protected function get_slug() {
		return 'widget-guide';
	}

	protected function get_label() {
		return __( 'Widget guide', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Explains what each LC Addons Kit widget is for, where on a page to use it, and what it needs (images, API keys).', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'widget' => array(
					'type'        => 'string',
					'description' => 'Optional widget name, e.g. "timeline" or "pricing-grid". Leave empty for an overview of all widgets.',
				),
			),
		);
	}

	public function execute( $input = array() ) {
		$input  = is_array( $input ) ? $input : array();
		$widget = isset( $input['widget'] ) ? sanitize_key( $input['widget'] ) : '';

		if ( '' !== $widget ) {
			$type = 0 === strpos( $widget, LCAKE_Mcp_Widget_Guide::PLUGIN_PREFIX ) ? $widget : LCAKE_Mcp_Widget_Guide::PLUGIN_PREFIX . $widget;

			return $this->message(
				'Call lc-addons-kit-get-widget-schema for "' . $type . '" with include_style true and explain it to the user: what it is for, where on a page to put it, what it needs, its main settings, and show one example. Keep it short and practical.'
			);
		}

		return $this->message(
			'Call lc-addons-kit-list-widgets. Present the LC Addons Kit widgets (source "lc-addons-kit") grouped by page section (top bar, hero, features, stats, process, pricing, FAQ, social proof, contact, blog, floating), one line each from use_for, and flag the ones that need images, an API key or posts. Then list the Elementor fallback widgets briefly. Offer to build a page with them.'
		);
	}
}

/**
 * /make-it-work: connect forms and integrations so the page really functions.
 */
class LCAKE_Mcp_Make_It_Work_Prompt extends LCAKE_Mcp_Prompt_Ability {

	protected function get_slug() {
		return 'make-it-work';
	}

	protected function get_label() {
		return __( 'Make the site work', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Finds the forms, signup boxes, bookings and shop parts on a page that still need a plugin behind them, asks you which plugin and email address to use, and connects them.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'page' => array( 'type' => 'string', 'description' => 'Page title or id to wire up. Leave empty to ask.' ),
			),
		);
	}

	public function execute( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$page  = isset( $input['page'] ) ? trim( (string) $input['page'] ) : '';

		return $this->message(
			'Make the ' . ( '' !== $page ? 'page "' . $page . '"' : 'page the user means (use lc-addons-kit-list-pages and ask if unclear)' ) . ' fully functional. ' .
			'1) lc-addons-kit-get-page-tree to find form slots (containers with css class lc-form-slot), shortcode widgets, and parts that need a plugin. ' .
			'2) For each need call lc-addons-kit-get-integration-options (contact_form, newsletter, booking, shop, analytics, email_delivery) and ask the user ONE grouped question: which option for each, and the email address that should receive messages. Never choose a plugin or an email address for them. ' .
			'3) Act on the answers: lc-addons-kit-create-form (Mveous or Contact Form 7) or lc-addons-kit-list-forms, then lc-addons-kit-insert-form into each slot. For plugins you cannot create forms in, tell the user exactly what to create and what to send you (form id or shortcode). ' .
			'4) You cannot install plugins: tell the user what to install and wait. ' .
			'5) Finish with lc-addons-kit-validate-elementor-tree and a short checklist of what is working and what still needs the user (SMTP so mail is delivered, API keys, a test submission).'
		);
	}
}
