<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MCP ability: merges partial settings onto an existing LC Addons Kit widget
 * already placed in an Elementor document.
 *
 * Only ever touches an element if it's one of our widget types, and only
 * ever writes settings keys lc-addons-kit/get-widget-schema would report for
 * that type — this ability can't be used to touch any other plugin's
 * elements or write arbitrary settings.
 *
 * @since 0.9.0
 */
class LCAKE_Mcp_Update_Widget_Settings_Ability extends LCAKE_Mcp_Ability {

	protected function get_slug() {
		return 'update-widget-settings';
	}

	protected function get_label() {
		return __( 'Update LC Addons Kit Widget Settings', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Merges partial settings onto an existing LC Addons Kit widget already on the page (get element_id from lc-addons-kit/insert-widget, or from the page structure). Only keys matching lc-addons-kit/get-widget-schema for that widget are applied; unknown keys are dropped with a warning. Set a key to null to remove it. Fails if element_id is not an LC Addons Kit widget.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'post_id', 'element_id', 'settings' ),
			'properties' => array(
				'post_id'    => array(
					'type'        => 'integer',
					'description' => 'WordPress post ID of the Elementor document containing the element.',
				),
				'element_id' => array(
					'type'        => 'string',
					'description' => 'Target element id.',
				),
				'settings'   => array(
					'type'        => 'object',
					'description' => 'Partial plain settings, matching lc-addons-kit/get-widget-schema, merged onto the element\'s existing settings. A null value removes that key.',
				),
			),
		);
	}

	protected function get_output_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'status', 'element_id', 'post_id', 'edit_url' ),
			'properties' => array(
				'status'     => array( 'type' => 'string' ),
				'element_id' => array( 'type' => 'string' ),
				'post_id'    => array( 'type' => 'integer' ),
				'edit_url'   => array( 'type' => 'string', 'format' => 'uri' ),
				'warnings'   => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
			),
		);
	}

	protected function get_annotations() {
		return array(
			'readonly'    => false,
			'idempotent'  => true,
			'destructive' => true,
		);
	}

	public function execute( $input = array() ) {
		$input        = is_array( $input ) ? $input : array();
		$post_id      = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;
		$element_id   = isset( $input['element_id'] ) ? sanitize_text_field( $input['element_id'] ) : '';
		$raw_settings = is_array( $input['settings'] ?? null ) ? $input['settings'] : array();

		if ( $post_id <= 0 ) {
			return $this->bad_request( __( 'post_id is required.', 'lc-addons-kit-for-elementor' ) );
		}

		if ( '' === $element_id ) {
			return $this->bad_request( __( 'element_id is required.', 'lc-addons-kit-for-elementor' ) );
		}

		if ( empty( $raw_settings ) ) {
			return $this->bad_request( __( 'settings must include at least one key.', 'lc-addons-kit-for-elementor' ) );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error(
				'lcake_forbidden',
				__( 'You do not have permission to edit this post.', 'lc-addons-kit-for-elementor' ),
				array( 'status' => 403 )
			);
		}

		$document = $this->resolve_document( $post_id );
		if ( is_wp_error( $document ) ) {
			return $document;
		}

		$tree = $document->get_elements_data();
		$tree = is_array( $tree ) ? $tree : array();

		$node = LCAKE_Mcp_Tree_Utils::find_node( $tree, $element_id );
		if ( null === $node ) {
			return new WP_Error(
				'lcake_not_found',
				__( 'element_id was not found in this document.', 'lc-addons-kit-for-elementor' ),
				array( 'status' => 404 )
			);
		}

		$widget_type = $node['widgetType'] ?? null;

		if ( ! $widget_type || null === LCAKE_Mcp_Widget_Catalog::source( $widget_type ) ) {
			return new WP_Error(
				'lcake_not_supported',
				__( 'This element is not a supported widget (an LC Addons Kit widget or an allowed Elementor widget); it cannot be modified through this ability.', 'lc-addons-kit-for-elementor' ),
				array( 'status' => 400 )
			);
		}

		$filtered = LCAKE_Mcp_Widget_Catalog::filter_settings( $widget_type, $raw_settings );
		if ( is_wp_error( $filtered ) ) {
			return $filtered;
		}
		list( $filtered_settings, $warnings ) = $filtered;

		if ( empty( $filtered_settings ) ) {
			return new WP_Error(
				'invalid_input',
				__( 'None of the given settings keys are valid for this widget. Call lc-addons-kit/get-widget-schema.', 'lc-addons-kit-for-elementor' ),
				array( 'status' => 400 )
			);
		}

		$existing = is_array( $node['settings'] ?? null ) ? $node['settings'] : array();
		$merged   = $existing;

		foreach ( $filtered_settings as $key => $value ) {
			if ( null === $value ) {
				unset( $merged[ $key ] );
			} else {
				$merged[ $key ] = $value;
			}
		}

		$set = LCAKE_Mcp_Tree_Utils::set_node_settings( $tree, $element_id, $merged );
		if ( ! $set ) {
			return new WP_Error(
				'lcake_not_found',
				__( 'element_id was not found in this document.', 'lc-addons-kit-for-elementor' ),
				array( 'status' => 404 )
			);
		}

		$saved = $document->save( array( 'elements' => $tree ) );
		if ( ! $saved ) {
			return new WP_Error(
				'lcake_save_failed',
				__( 'Failed to save the document. Check that the current user can edit this post.', 'lc-addons-kit-for-elementor' ),
				array( 'status' => 500 )
			);
		}

		$response = array(
			'status'     => 'success',
			'element_id' => $element_id,
			'post_id'    => (int) $document->get_main_id(),
			'edit_url'   => $document->get_edit_url(),
		);

		if ( ! empty( $warnings ) ) {
			$response['warnings'] = $warnings;
		}

		return $response;
	}
}
