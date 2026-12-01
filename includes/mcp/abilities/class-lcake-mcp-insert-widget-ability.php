<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MCP ability: inserts a new LC Addons Kit widget into an Elementor
 * document's element tree.
 *
 * Only ever creates widgets whose type is one of ours (validated against
 * LCAKE_Mcp_Widget_Types::get()) and only ever
 * writes settings keys lc-addons-kit/get-widget-schema would report for
 * that type — this ability can't be used to touch any other plugin's
 * elements or write arbitrary settings.
 *
 * @since 0.9.0
 */
class LCAKE_Mcp_Insert_Widget_Ability extends LCAKE_Mcp_Ability {

	protected function get_slug() {
		return 'insert-widget';
	}

	protected function get_label() {
		return __( 'Insert LC Addons Kit Widget', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Inserts a widget into an Elementor page, with plain settings matching lc-addons-kit/get-widget-schema. Always prefer an LC Addons Kit widget (source "lc-addons-kit" in lc-addons-kit/list-widgets); use an Elementor widget (source "elementor": heading, text-editor, image, button, ...) only when no LC Addons Kit widget fits. Unknown setting keys are dropped with a warning rather than failing the call. Pass parent_id (a container id from lc-addons-kit/add-container) to place the widget inside that container. The parent must already exist.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'post_id', 'widget_type' ),
			'properties' => array(
				'post_id'     => array(
					'type'        => 'integer',
					'description' => 'WordPress post ID of the Elementor document to insert into.',
				),
				'widget_type' => array(
					'type'        => 'string',
					'description' => 'An LC Addons Kit widget type from lc-addons-kit/list-widgets, e.g. "lcake-kit-heading".',
				),
				'settings'    => array(
					'type'        => 'object',
					'default'     => (object) array(),
					'description' => 'Plain settings matching lc-addons-kit/get-widget-schema for widget_type.',
				),
				'parent_id'   => array(
					'type'        => 'string',
					'default'     => LCAKE_Mcp_Tree_Utils::ROOT_PARENT_ID,
					'description' => 'Existing container/column/section id to insert into, or "document" for the page root.',
				),
				'index'       => array(
					'type'        => array( 'integer', 'null' ),
					'description' => 'Position within the parent\'s children. Omit or null to append.',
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
			'idempotent'  => false,
			'destructive' => true,
		);
	}

	public function execute( $input = array() ) {
		$input        = is_array( $input ) ? $input : array();
		$post_id      = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;
		$widget_type  = isset( $input['widget_type'] ) ? sanitize_key( $input['widget_type'] ) : '';
		$raw_settings = is_array( $input['settings'] ?? null ) ? $input['settings'] : array();
		$parent_id    = ( isset( $input['parent_id'] ) && is_string( $input['parent_id'] ) && '' !== $input['parent_id'] )
			? $input['parent_id']
			: LCAKE_Mcp_Tree_Utils::ROOT_PARENT_ID;
		$index        = ( array_key_exists( 'index', $input ) && null !== $input['index'] ) ? (int) $input['index'] : null;

		if ( $post_id <= 0 ) {
			return $this->bad_request( __( 'post_id is required.', 'lc-addons-kit-for-elementor' ) );
		}

		if ( '' === $widget_type ) {
			return $this->bad_request( __( 'widget_type is required.', 'lc-addons-kit-for-elementor' ) );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error(
				'lcake_forbidden',
				__( 'You do not have permission to edit this post.', 'lc-addons-kit-for-elementor' ),
				array( 'status' => 403 )
			);
		}

		if ( null === LCAKE_Mcp_Widget_Catalog::source( $widget_type ) ) {
			return new WP_Error(
				'lcake_not_found',
				/* translators: %s: widget type. */
				sprintf( __( 'Unknown widget type: %s. Call lc-addons-kit/list-widgets for valid values.', 'lc-addons-kit-for-elementor' ), $widget_type ),
				array( 'status' => 404 )
			);
		}

		if ( ! class_exists( '\Elementor\Plugin' ) || ! \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $widget_type ) ) {
			return new WP_Error(
				'lcake_not_registered',
				/* translators: %s: widget type. */
				sprintf( __( 'Widget "%s" is not currently active (disabled in Widget Manager, or a required dependency is missing).', 'lc-addons-kit-for-elementor' ), $widget_type ),
				array( 'status' => 404 )
			);
		}

		$document = $this->resolve_document( $post_id );
		if ( is_wp_error( $document ) ) {
			return $document;
		}

		$tree = $document->get_elements_data();
		$tree = is_array( $tree ) ? $tree : array();

		if ( LCAKE_Mcp_Tree_Utils::ROOT_PARENT_ID !== $parent_id ) {
			$parent_node = LCAKE_Mcp_Tree_Utils::find_node( $tree, $parent_id );

			if ( null === $parent_node ) {
				return new WP_Error(
					'lcake_not_found',
					__( 'parent_id was not found in this document.', 'lc-addons-kit-for-elementor' ),
					array( 'status' => 404 )
				);
			}

			if ( 'widget' === ( $parent_node['elType'] ?? '' ) ) {
				return new WP_Error(
					'lcake_invalid_parent',
					__( 'parent_id is a widget; widgets cannot contain children. Use a container/column/section id, or "document" for the page root.', 'lc-addons-kit-for-elementor' ),
					array( 'status' => 400 )
				);
			}
		}

		$filtered = LCAKE_Mcp_Widget_Catalog::filter_settings( $widget_type, $raw_settings );
		if ( is_wp_error( $filtered ) ) {
			return $filtered;
		}
		list( $filtered_settings, $warnings ) = $filtered;

		if ( LCAKE_Mcp_Widget_Catalog::SOURCE_CORE === LCAKE_Mcp_Widget_Catalog::source( $widget_type ) ) {
			$alternatives = LCAKE_Mcp_Widget_Catalog::plugin_alternatives( $widget_type );
			if ( ! empty( $alternatives ) ) {
				$warnings[] = sprintf(
					/* translators: 1: Elementor widget, 2: LC Addons Kit widget types. */
					__( 'Placed the Elementor "%1$s" widget. LC Addons Kit widgets are preferred; check whether one of these fits instead: %2$s.', 'lc-addons-kit-for-elementor' ),
					$widget_type,
					implode( ', ', $alternatives )
				);
			}
		}

		$element_id = LCAKE_Mcp_Tree_Utils::generate_element_id( $tree );
		$new_node   = array(
			'id'         => $element_id,
			'elType'     => 'widget',
			'widgetType' => $widget_type,
			'settings'   => $filtered_settings,
			'elements'   => array(),
		);

		$inserted = LCAKE_Mcp_Tree_Utils::insert_node( $tree, $parent_id, $new_node, $index );
		if ( ! $inserted ) {
			return new WP_Error(
				'lcake_not_found',
				__( 'parent_id was not found in this document.', 'lc-addons-kit-for-elementor' ),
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
