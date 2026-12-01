<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * create-template: an Elementor library template or Theme Builder template.
 */
class LCAKE_Mcp_Create_Template_Ability extends LCAKE_Mcp_Ability {

	/** Theme Builder types need Elementor Pro. */
	const PRO_TYPES = array( 'header', 'footer', 'single-post', 'single-page', 'archive' );

	const FREE_TYPES = array( 'section', 'page', 'container' );

	protected function get_slug() {
		return 'create-template';
	}

	protected function get_label() {
		return __( 'Create Template', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Creates an empty DRAFT Elementor template ready to fill with the element tools. Types: section, page, container (always available) and header, footer, single-post, single-page, archive (Theme Builder; refused unless Elementor Pro is active). Single-post and archive templates start with dynamic title/featured image/content tags. Optional display condition: entire_site, all_posts, all_pages, archives. The owner publishes it.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'title', 'type' ),
			'properties' => array(
				'title'     => array( 'type' => 'string' ),
				'type'      => array( 'type' => 'string', 'enum' => array_merge( self::FREE_TYPES, self::PRO_TYPES ) ),
				'condition' => array( 'type' => 'string', 'enum' => array( 'entire_site', 'all_posts', 'all_pages', 'archives' ) ),
			),
		);
	}

	protected function get_output_schema() {
		return array( 'type' => 'object' );
	}

	protected function get_annotations() {
		return array( 'readonly' => false, 'idempotent' => false, 'destructive' => false );
	}

	public function check_permission() {
		return current_user_can( 'edit_pages' );
	}

	/**
	 * Dynamic-tag setting value for Elementor Pro.
	 *
	 * @param string $name Tag name, e.g. post-title.
	 * @return string
	 */
	private function tag( $name ) {
		return '[elementor-tag id="' . substr( bin2hex( random_bytes( 4 ) ), 0, 7 ) . '" name="' . $name . '" settings="%7B%7D"]';
	}

	private function starter( $type ) {
		$id = static function () {
			return substr( bin2hex( random_bytes( 4 ) ), 0, 7 );
		};

		if ( in_array( $type, array( 'single-post', 'single-page' ), true ) ) {
			return array(
				array(
					'id' => $id(), 'elType' => 'container', 'isInner' => false,
					'settings' => array( 'content_width' => 'boxed', 'flex_direction' => 'column', 'flex_gap' => array( 'unit' => 'px', 'size' => 24, 'column' => '24', 'row' => '24', 'isLinked' => true ) ),
					'elements' => array(
						array( 'id' => $id(), 'elType' => 'widget', 'widgetType' => 'heading', 'settings' => array( 'header_size' => 'h1', '__dynamic__' => array( 'title' => $this->tag( 'post-title' ) ) ), 'elements' => array() ),
						array( 'id' => $id(), 'elType' => 'widget', 'widgetType' => 'image', 'settings' => array( '__dynamic__' => array( 'image' => $this->tag( 'post-featured-image' ) ) ), 'elements' => array() ),
						array( 'id' => $id(), 'elType' => 'widget', 'widgetType' => 'theme-post-content', 'settings' => array(), 'elements' => array() ),
					),
				),
			);
		}

		if ( 'archive' === $type ) {
			return array(
				array(
					'id' => $id(), 'elType' => 'container', 'isInner' => false,
					'settings' => array( 'content_width' => 'boxed', 'flex_direction' => 'column' ),
					'elements' => array(
						array( 'id' => $id(), 'elType' => 'widget', 'widgetType' => 'theme-archive-title', 'settings' => array(), 'elements' => array() ),
						array( 'id' => $id(), 'elType' => 'widget', 'widgetType' => 'archive-posts', 'settings' => array(), 'elements' => array() ),
					),
				),
			);
		}

		return array();
	}

	public function execute( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$type  = (string) ( $input['type'] ?? '' );

		if ( ! in_array( $type, array_merge( self::FREE_TYPES, self::PRO_TYPES ), true ) ) {
			return $this->bad_request( __( 'Unknown template type.', 'lc-addons-kit-for-elementor' ) );
		}

		if ( in_array( $type, self::PRO_TYPES, true ) && ! defined( 'ELEMENTOR_PRO_VERSION' ) ) {
			return new WP_Error(
				'pro_required',
				__( 'Theme Builder templates (header, footer, single, archive) need Elementor Pro, which is not active on this site. For a site header or footer use create-header-footer instead (it does not need Elementor Pro). You can also create "section", "page" or "container" templates here.', 'lc-addons-kit-for-elementor' ),
				array( 'status' => 409 )
			);
		}

		$id = wp_insert_post(
			array(
				'post_type'   => 'elementor_library',
				'post_title'  => sanitize_text_field( $input['title'] ?? '' ),
				'post_status' => 'draft',
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		update_post_meta( $id, '_elementor_template_type', $type );
		update_post_meta( $id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $id, '_elementor_version', defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '' );
		wp_set_object_terms( $id, $type, 'elementor_library_type' );

		$starter = $this->starter( $type );
		if ( $starter ) {
			update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( $starter ) ) );
		}

		$conditions = array( 'entire_site' => 'include/general', 'all_posts' => 'include/singular/post', 'all_pages' => 'include/singular/page', 'archives' => 'include/archive' );
		if ( ! empty( $input['condition'] ) && isset( $conditions[ $input['condition'] ] ) && in_array( $type, self::PRO_TYPES, true ) ) {
			update_post_meta( $id, '_elementor_conditions', array( $conditions[ $input['condition'] ] ) );
		}

		return array(
			'status'      => 'success',
			'template_id' => $id,
			'type'        => $type,
			'draft'       => true,
			'edit_url'    => admin_url( 'post.php?post=' . $id . '&action=elementor' ),
			'note'        => 'Created as a draft. Fill it with insert-widget / add-container, then the owner publishes it from Elementor.',
		);
	}
}
