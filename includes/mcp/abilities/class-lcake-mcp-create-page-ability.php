<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MCP ability: creates a new, empty page that is ready to build with Elementor.
 * The starting point for "turn this HTML design into a page": create the page,
 * add containers, then insert widgets into them.
 *
 * @since 1.1.0
 */
class LCAKE_Mcp_Create_Page_Ability extends LCAKE_Mcp_Ability {

	protected function get_slug() {
		return 'create-page';
	}

	protected function get_label() {
		return __( 'Create Elementor Page', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Creates a new empty WordPress page built with Elementor and returns its post_id. Next, call lc-addons-kit/add-container to lay out sections, then lc-addons-kit/insert-widget to fill them. Prefer LC Addons Kit widgets (lc-addons-kit/list-widgets); use Elementor\'s own widgets (heading, text-editor, image, button, ...) only when no LC Addons Kit widget fits.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'title' ),
			'properties' => array(
				'title'              => array(
					'type'        => 'string',
					'description' => 'Page title.',
				),
				'status'             => array(
					'type'        => 'string',
					'enum'        => array( 'draft', 'publish' ),
					'default'     => 'draft',
					'description' => 'Publish status. Defaults to draft so nothing goes live by accident. "publish" is refused unless the site owner enabled AI publishing AND confirm_publish is true after the user approved.',
				),
				'confirm_publish'    => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'Only true after the user explicitly approved publishing.',
				),
				'template'           => array(
					'type'        => 'string',
					'enum'        => array( 'elementor_header_footer', 'elementor_canvas', 'default' ),
					'default'     => 'elementor_header_footer',
					'description' => '"elementor_header_footer" keeps the theme header and footer, "elementor_canvas" is a blank canvas, "default" uses the theme page template.',
				),
				'set_as_front_page'  => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'Make this page the site home page. Needs administrator rights.',
				),
			),
		);
	}

	protected function get_output_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'status', 'post_id', 'edit_url' ),
			'properties' => array(
				'status'   => array( 'type' => 'string' ),
				'post_id'  => array( 'type' => 'integer' ),
				'edit_url' => array( 'type' => 'string' ),
				'url'      => array( 'type' => 'string' ),
			),
		);
	}

	protected function get_annotations() {
		return array(
			'readonly'    => false,
			'idempotent'  => false,
			'destructive' => false,
		);
	}

	public function check_permission() {
		return current_user_can( 'edit_pages' );
	}

	public function execute( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$title = isset( $input['title'] ) ? sanitize_text_field( $input['title'] ) : '';

		if ( '' === $title ) {
			return $this->bad_request( __( 'title is required.', 'lc-addons-kit-for-elementor' ) );
		}

		$status = ( isset( $input['status'] ) && 'publish' === $input['status'] ) ? 'publish' : 'draft';

		$gate = LCAKE_Mcp_Security::check_publish( $status, $input );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}
		if ( 'publish' === $status && ! current_user_can( 'publish_pages' ) ) {
			return new WP_Error(
				'lcake_forbidden',
				__( 'You do not have permission to publish pages.', 'lc-addons-kit-for-elementor' ),
				array( 'status' => 403 )
			);
		}

		$template = isset( $input['template'] ) ? (string) $input['template'] : 'elementor_header_footer';
		if ( ! in_array( $template, array( 'elementor_header_footer', 'elementor_canvas', 'default' ), true ) ) {
			$template = 'elementor_header_footer';
		}

		$set_front = ! empty( $input['set_as_front_page'] );
		if ( $set_front && ! current_user_can( 'manage_options' ) ) {
			return new WP_Error(
				'lcake_forbidden',
				__( 'Only administrators can change the site home page.', 'lc-addons-kit-for-elementor' ),
				array( 'status' => 403 )
			);
		}

		$meta = array(
			'_elementor_edit_mode'     => 'builder',
			'_elementor_template_type' => 'wp-page',
			'_elementor_data'          => wp_slash( '[]' ),
		);
		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			$meta['_elementor_version'] = ELEMENTOR_VERSION;
		}
		if ( 'default' !== $template ) {
			$meta['_wp_page_template'] = $template;
		}

		$post_id = wp_insert_post(
			array(
				'post_title'  => $title,
				'post_type'   => 'page',
				'post_status' => $status,
				'meta_input'  => $meta,
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		if ( $set_front ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', $post_id );
		}

		return array(
			'status'   => 'success',
			'post_id'  => (int) $post_id,
			'edit_url' => admin_url( 'post.php?post=' . (int) $post_id . '&action=elementor' ),
			'url'      => (string) get_permalink( $post_id ),
		);
	}
}
