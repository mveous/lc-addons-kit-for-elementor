<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LCAKE_Mcp_Get_Integration_Options_Ability extends LCAKE_Mcp_Knowledge_Ability {

	protected function get_slug() {
		return 'get-integration-options';
	}

	protected function get_label() {
		return __( 'Get Integration Options', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'For something the page needs to actually work (contact_form, newsletter, booking, shop, seo, analytics, email_delivery): which plugins are active, installed-but-off or missing, the existing forms, and the exact QUESTION to put to the user. Call this whenever a design has a form, signup box or booking/shop part, then ASK THE USER which option they want before building it; never pick a form plugin or invent an email address for them. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'need' ),
			'properties' => array( 'need' => array( 'type' => 'string', 'enum' => array( 'contact_form', 'newsletter', 'booking', 'shop', 'seo', 'analytics', 'email_delivery', 'cache', 'security' ) ) ),
		);
	}

	public function execute( $input = array() ) {
		return LCAKE_Mcp_Integrations::options_for( is_array( $input ) ? ( $input['need'] ?? '' ) : '' );
	}
}

class LCAKE_Mcp_List_Forms_Ability extends LCAKE_Mcp_Knowledge_Ability {

	protected function get_slug() {
		return 'list-forms';
	}

	protected function get_label() {
		return __( 'List Forms', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Lists existing forms from active form plugins (Mveous Contact Form, Contact Form 7, WPForms, Fluent Forms, Ninja Forms, Forminator) with their ids and shortcodes, and which plugins are active, installed-but-off or missing. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array( 'type' => 'object', 'properties' => new stdClass() );
	}

	public function execute( $input = array() ) {
		return array( 'plugins' => LCAKE_Mcp_Integrations::form_plugin_status(), 'forms' => LCAKE_Mcp_Integrations::list_forms() );
	}
}

class LCAKE_Mcp_Create_Form_Ability extends LCAKE_Mcp_Knowledge_Ability {

	protected function get_slug() {
		return 'create-form';
	}

	protected function get_label() {
		return __( 'Create Form', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Creates a working form (with email notification) in Mveous Contact Form or Contact Form 7, whichever the USER chose and is active. Needs the title, the fields (type: name, email, phone, text, textarea, select, checkbox; label; required) and recipient_email (the address that receives messages; ask the user, do not guess). Returns the form id and shortcode; place it with insert-form. Other plugins\' forms are created by the user in that plugin.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'plugin', 'title', 'recipient_email' ),
			'properties' => array(
				'plugin'          => array( 'type' => 'string', 'enum' => array( 'mveous', 'cf7' ) ),
				'title'           => array( 'type' => 'string' ),
				'recipient_email' => array( 'type' => 'string' ),
				'fields'          => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'type'     => array( 'type' => 'string', 'enum' => array( 'name', 'email', 'phone', 'text', 'textarea', 'select', 'checkbox' ) ),
							'label'    => array( 'type' => 'string' ),
							'required' => array( 'type' => 'boolean' ),
							'options'  => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
						),
					),
				),
			),
		);
	}

	protected function get_annotations() {
		return array( 'readonly' => false, 'idempotent' => false, 'destructive' => false );
	}

	public function check_permission() {
		return current_user_can( 'manage_options' );
	}

	public function execute( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$res   = LCAKE_Mcp_Integrations::create_form(
			sanitize_key( $input['plugin'] ?? '' ),
			sanitize_text_field( $input['title'] ?? 'Contact' ),
			is_array( $input['fields'] ?? null ) ? $input['fields'] : array(),
			sanitize_email( $input['recipient_email'] ?? '' )
		);

		return is_wp_error( $res ) ? $res : $res + array( 'status' => 'success', 'next' => 'Place it with insert-form. Tell the user messages go to ' . sanitize_email( $input['recipient_email'] ) . ' and recommend an SMTP plugin so mail is delivered.' );
	}
}

class LCAKE_Mcp_Insert_Form_Ability extends LCAKE_Mcp_Element_Mutation_Ability {

	protected function get_slug() {
		return 'insert-form';
	}

	protected function get_label() {
		return __( 'Insert Form', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Places a form (or any plugin shortcode the user gave you, e.g. a newsletter or booking widget) into a container using Elementor\'s shortcode widget. Pass plugin + form_id for a form from list-forms, OR shortcode for a plain registered shortcode like [mc4wp_form id="5"]. parent_id is a container id (for example a form slot returned by convert-html-to-elementor).', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'post_id', 'parent_id' ),
			'properties' => array(
				'post_id'   => array( 'type' => 'integer' ),
				'parent_id' => array( 'type' => 'string', 'description' => 'Container id to place it in.' ),
				'plugin'    => array( 'type' => 'string', 'enum' => array( 'mveous', 'cf7', 'wpforms', 'fluent', 'ninja', 'forminator' ) ),
				'form_id'   => array( 'type' => 'integer' ),
				'shortcode' => array( 'type' => 'string', 'description' => 'Alternative: a plain shortcode such as [name id="5"].' ),
				'index'     => array( 'type' => array( 'integer', 'null' ) ),
			),
		);
	}

	protected function get_annotations() {
		return $this->mutating_annotations( false );
	}

	public function execute( $input = array() ) {
		$input  = is_array( $input ) ? $input : array();
		$loaded = $this->load( $input['post_id'] ?? 0 );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		list( $document, $tree ) = $loaded;

		$code = ! empty( $input['shortcode'] )
			? LCAKE_Mcp_Integrations::safe_shortcode( $input['shortcode'] )
			: LCAKE_Mcp_Integrations::shortcode_for( sanitize_key( $input['plugin'] ?? '' ), (int) ( $input['form_id'] ?? 0 ) );
		if ( is_wp_error( $code ) ) {
			return $code;
		}

		$parent = sanitize_text_field( $input['parent_id'] ?? '' );
		$target = LCAKE_Mcp_Tree_Utils::find_node( $tree, $parent );
		if ( null === $target || 'container' !== ( $target['elType'] ?? '' ) ) {
			return new WP_Error( 'lcake_not_found', __( 'parent_id must be an existing container.', 'lc-addons-kit-for-elementor' ), array( 'status' => 404 ) );
		}

		$node = array(
			'id'         => LCAKE_Mcp_Tree_Utils::generate_element_id( $tree ),
			'elType'     => 'widget',
			'widgetType' => 'shortcode',
			'settings'   => array( 'shortcode' => $code ),
			'elements'   => array(),
		);
		LCAKE_Mcp_Tree_Utils::insert_node( $tree, $parent, $node, isset( $input['index'] ) && null !== $input['index'] ? (int) $input['index'] : null );

		$saved = $this->save( $document, $tree );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return $this->result( $document, $node['id'], array( 'shortcode' => $code ) );
	}
}

class LCAKE_Mcp_Upload_Svg_Ability extends LCAKE_Mcp_Knowledge_Ability {

	protected function get_slug() {
		return 'upload-svg';
	}

	protected function get_label() {
		return __( 'Upload SVG', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Cleans an inline SVG (scripts, event handlers, external links and unknown tags are removed) and saves it as a file on the site, returning its URL for use in an image widget (insert-widget image, settings image {"url": ...}). Use it for logos, icons and illustrations from an HTML design.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array( 'type' => 'object', 'required' => array( 'svg' ), 'properties' => array( 'svg' => array( 'type' => 'string', 'description' => 'The full <svg ...>...</svg> markup.' ) ) );
	}

	protected function get_annotations() {
		return array( 'readonly' => false, 'idempotent' => true, 'destructive' => false );
	}

	public function check_permission() {
		return current_user_can( 'upload_files' );
	}

	public function execute( $input = array() ) {
		$res = LCAKE_Mcp_Integrations::save_svg( is_array( $input ) ? ( $input['svg'] ?? '' ) : '' );

		return is_wp_error( $res ) ? $res : $res + array( 'status' => 'success' );
	}
}

class LCAKE_Mcp_Add_Custom_Css_Ability extends LCAKE_Mcp_Knowledge_Ability {

	protected function get_slug() {
		return 'add-custom-css';
	}

	protected function get_label() {
		return __( 'Add Custom CSS', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Adds a small named block of CSS to the site\'s Additional CSS for effects no widget control can do (a text gradient, a hover animation, a clip-path). Use it only after the widgets and container settings cannot do the job. Calling it again with the same key replaces that block. Tags, @import, scripts and unsafe url() are rejected; 20 KB limit. Scope selectors with the element\'s css_id or class so other pages are not affected.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'key', 'css' ),
			'properties' => array(
				'key' => array( 'type' => 'string', 'description' => 'Short name for this block, letters/numbers/dashes, e.g. "home-hero".' ),
				'css' => array( 'type' => 'string' ),
			),
		);
	}

	protected function get_annotations() {
		return array( 'readonly' => false, 'idempotent' => true, 'destructive' => false );
	}

	public function check_permission() {
		return current_user_can( 'edit_css' );
	}

	public function execute( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$key   = preg_replace( '/[^a-z0-9-]/', '', strtolower( (string) ( $input['key'] ?? '' ) ) );
		$css   = LCAKE_Mcp_Integrations::sanitize_css( $input['css'] ?? '' );

		if ( '' === $key ) {
			return $this->bad_request( __( 'key is required.', 'lc-addons-kit-for-elementor' ) );
		}
		if ( is_wp_error( $css ) ) {
			return $css;
		}

		$current = (string) wp_get_custom_css();
		$block   = "/* lc-ai:{$key} start */\n{$css}\n/* lc-ai:{$key} end */";
		$pattern = '#/\* lc-ai:' . preg_quote( $key, '#' ) . ' start \*/.*?/\* lc-ai:' . preg_quote( $key, '#' ) . ' end \*/#s';

		$new = preg_match( $pattern, $current ) ? preg_replace( $pattern, str_replace( array( '\\', '$' ), array( '\\\\', '\\$' ), $block ), $current ) : rtrim( $current ) . "\n\n" . $block . "\n";

		$res = wp_update_custom_css_post( $new, array( 'stylesheet' => get_stylesheet() ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		return array( 'status' => 'success', 'key' => $key, 'note' => 'Saved to Appearance, Customize, Additional CSS (previous versions are kept as revisions).' );
	}
}
