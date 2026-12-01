<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * analyze-html (and its alias analyze-design): read an HTML design.
 */
class LCAKE_Mcp_Analyze_Html_Ability extends LCAKE_Mcp_Knowledge_Ability {

	/** @var string */
	private $slug;

	/**
	 * @param string $slug 'analyze-html' or 'analyze-design'.
	 */
	public function __construct( $slug = 'analyze-html' ) {
		$this->slug = $slug;
	}

	protected function get_slug() {
		return $this->slug;
	}

	protected function get_label() {
		return 'analyze-design' === $this->slug ? __( 'Analyze Design', 'lc-addons-kit-for-elementor' ) : __( 'Analyze HTML', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Reads an HTML design (nothing is executed or fetched) and reports its sections in order (tag, id, class, heading, counts of buttons/images/forms), colour palette, fonts, Google Fonts, CSS variables, responsive breakpoints, images, and what its JavaScript does. Each section lists LC Addons Kit widget candidates. Use it before building a page from an HTML design. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'html' ),
			'properties' => array( 'html' => array( 'type' => 'string', 'description' => 'Full HTML of the design (up to 600 KB), including its <style> blocks.' ) ),
		);
	}

	public function execute( $input = array() ) {
		$engine = LCAKE_Mcp_Html_Engine::from_html( is_array( $input ) ? ( $input['html'] ?? '' ) : '' );

		return is_wp_error( $engine ) ? $engine : $engine->analyze();
	}
}

/**
 * generate-page-structure: analysis turned into a build plan with widget mapping.
 */
class LCAKE_Mcp_Generate_Page_Structure_Ability extends LCAKE_Mcp_Knowledge_Ability {

	protected function get_slug() {
		return 'generate-page-structure';
	}

	protected function get_label() {
		return __( 'Generate Page Structure', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Plans a page: from a description ("agency homepage") or an HTML design, returns the ordered sections, the LC Addons Kit widget chosen for each with the reason (Elementor core only when no LC widget fits), what each needs, and the plugins to install. This is the mapping report to show the user before building. Read-only; it does not create anything.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'description' => array( 'type' => 'string', 'description' => 'What the page is, e.g. "agency homepage" or "about us page".' ),
				'html'        => array( 'type' => 'string', 'description' => 'Optional HTML design to follow instead.' ),
			),
		);
	}

	public function execute( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$map   = new LCAKE_Mcp_Map_Design_Ability( false );

		if ( ! empty( $input['html'] ) ) {
			$engine = LCAKE_Mcp_Html_Engine::from_html( $input['html'] );
			if ( is_wp_error( $engine ) ) {
				return $engine;
			}
			$analysis   = $engine->analyze();
			$components = array();
			foreach ( $analysis['sections'] as $s ) {
				$components[] = array( 'name' => trim( $s['id'] . ' ' . $s['class'] . ' ' . $s['heading'] ) );
			}
			$report = $map->execute( array( 'components' => $components ) );
			foreach ( $report['mapping'] as $i => $row ) {
				$report['mapping'][ $i ]['section'] = $analysis['sections'][ $i ]['heading'] ? $analysis['sections'][ $i ]['heading'] : $analysis['sections'][ $i ]['tag'];
			}

			return array( 'source' => 'html', 'mapping' => $report['mapping'], 'summary' => $report['summary'], 'palette' => $analysis['colors'], 'fonts' => $analysis['fonts'] );
		}

		$plan_id = LCAKE_Mcp_Site_Planner::resolve_plan_id( (string) ( $input['description'] ?? '' ) );
		$plans   = LCAKE_Mcp_Site_Planner::plans();
		$plan    = $plans[ $plan_id ];
		$rows    = array();

		foreach ( $plan['sections'] as $section ) {
			$rows[] = array(
				'section' => $section['id'],
				'widgets' => array_map(
					static function ( $k ) {
						return LCAKE_Mcp_Widget_Guide::PLUGIN_PREFIX . $k;
					},
					$section['widgets']
				),
				'note'    => $section['note'],
			);
		}

		$plugins = LCAKE_Mcp_Site_Planner::check_capabilities( $plan['capabilities'] );

		return array(
			'source'   => 'description',
			'plan'     => $plan['label'],
			'sections' => $rows,
			'plugins'  => array_values( wp_list_filter( $plugins, array( 'status' => 'active' ), 'NOT' ) ),
			'next'     => 'Show this plan to the user, then build with create-page, add-container and insert-widget.',
		);
	}
}

/**
 * convert-html-to-elementor
 */
class LCAKE_Mcp_Convert_Html_Ability extends LCAKE_Mcp_Knowledge_Ability {

	protected function get_slug() {
		return 'convert-html-to-elementor';
	}

	protected function get_label() {
		return __( 'Convert HTML To Elementor', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Converts an HTML design into a native Elementor element tree (containers and real widgets, never one HTML widget): headings, text, buttons, images, spacing, colours, flex/grid layout, and FAQ/pricing sections become LC Addons Kit widgets. The site header and footer are returned separately ("header", "footer") for create-header-footer; nav menus become the LC Simple Menu and post listings the live LC Post Grid. Returns the tree, a validation report and a list of everything that could not be converted (forms, scripts, svg, gradients) for you to handle. Read-only: it saves nothing. Then create-page (draft) and save-page with the returned elements; improve sections with search-widgets / update-widget-settings.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'html' ),
			'properties' => array( 'html' => array( 'type' => 'string', 'description' => 'Full HTML of the design including <style>.' ) ),
		);
	}

	public function execute( $input = array() ) {
		$engine = LCAKE_Mcp_Html_Engine::from_html( is_array( $input ) ? ( $input['html'] ?? '' ) : '' );
		if ( is_wp_error( $engine ) ) {
			return $engine;
		}

		$result = $engine->convert();
		if ( empty( $result['elements'] ) && empty( $result['header'] ) && empty( $result['footer'] ) ) {
			return $this->bad_request( __( 'No convertible content was found in the HTML.', 'lc-addons-kit-for-elementor' ) );
		}

		$validator = new LCAKE_Mcp_Validate_Tree_Ability();
		$analysis  = $engine->analyze();

		// One question per kind of form found, so the AI asks the user once.
		$questions = array();
		$kinds     = array_unique( array_column( $result['form_slots'], 'kind' ) );
		foreach ( $kinds as $kind ) {
			if ( 'contact' === $kind ) {
				$questions[] = LCAKE_Mcp_Integrations::options_for( 'contact_form' ) + array( 'applies_to' => 'contact form slots' );
			} elseif ( 'newsletter' === $kind ) {
				$questions[] = LCAKE_Mcp_Integrations::options_for( 'newsletter' ) + array( 'applies_to' => 'newsletter signup slots' );
			} elseif ( 'search' === $kind ) {
				$questions[] = array( 'need' => 'search', 'question' => 'The design has a search box. Use the LC live search widget (lcake-pro-kit-search), or leave it out?', 'applies_to' => 'search slots' );
			} elseif ( 'login' === $kind ) {
				$questions[] = array( 'need' => 'login', 'question' => 'The design has a login form. Should it use the standard WordPress login (a link to /wp-login.php) or a membership plugin you already use?', 'applies_to' => 'login slots' );
			}
		}

		$next = 'create-page (status draft), then save-page with these elements and svg_assets. ';
		if ( $result['header'] || $result['footer'] ) {
			$next .= 'HEADER/FOOTER: do NOT put header or footer inside the page. ';
			if ( $result['header'] ) {
				$next .= 'Call create-header-footer (type "header") and save-page its header_footer_id with the "header" elements. ';
			}
			if ( $result['footer'] ) {
				$next .= 'Call create-header-footer (type "footer") and save-page its header_footer_id with the "footer" elements. ';
			}
			$next .= 'Check already_existing first and update instead of duplicating. ';
		}
		$next .= 'CLONING A WHOLE SITE: every page of the original (home, about, blog/archive, single post, 404) must be rebuilt with LC Addons Kit widgets; list/archive pages use the live LC Post Grid (lcake-kit-post-grid) or lcake-pro-kit-blog-posts, never copied post cards. Do the same conversion for each page, reuse the ONE header and footer for all of them, and publish everything together. ';
		if ( $result['form_slots'] ) {
			$next .= 'FORMS: ask the user which form option they want (see questions_for_user) and, for new contact forms, the email that should receive messages; then create-form and insert-form into each form slot. ';
		}
		$next .= 'Handle not_converted with the user; use javascript.suggested_replacements instead of copying scripts; use add-custom-css only for effects no widget can do.';

		return array(
			'header'             => $result['header'],
			'footer'             => $result['footer'],
			'elements'           => $result['elements'],
			'validation'         => $validator->validate_tree( array_merge( $result['header'], $result['elements'], $result['footer'] ) ),
			'not_converted'      => $result['report'],
			'stats'              => $result['stats'],
			'svg_assets'         => $result['svg_assets'],
			'form_slots'         => $result['form_slots'],
			'questions_for_user' => $questions,
			'javascript'         => $analysis['javascript'],
			'next'               => $next,
		);
	}
}

/**
 * generate-page-preview: preview links for a saved page.
 */
class LCAKE_Mcp_Generate_Page_Preview_Ability extends LCAKE_Mcp_Preview_Page_Ability {

	protected function get_slug() {
		return 'generate-page-preview';
	}

	protected function get_label() {
		return __( 'Generate Page Preview', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Same as preview-page: returns the draft preview link, editor link and status so the user can look at the result. A rendered screenshot is not available from the server; send the user the preview_url. Read-only.', 'lc-addons-kit-for-elementor' );
	}
}
