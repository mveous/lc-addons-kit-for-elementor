<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MCP ability: adds a layout container (a section, row or column) to an
 * Elementor page, with the common layout and background settings as plain
 * parameters. Containers nest: pass a container id as parent_id to build rows
 * and columns inside a section.
 *
 * @since 1.1.0
 */
class LCAKE_Mcp_Add_Container_Ability extends LCAKE_Mcp_Ability {

	protected function get_slug() {
		return 'add-container';
	}

	protected function get_label() {
		return __( 'Add Elementor Container', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Adds a layout container to an Elementor page and returns its element_id, which you then pass as parent_id to lc-addons-kit/insert-widget or to another add-container call. Use one container per page section; nest a "row" container inside a section to place items side by side (cards, columns, pricing plans). Pass parent_id "document" (default) for a top-level section.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		$sides = array(
			'type'       => 'object',
			'properties' => array(
				'top'    => array( 'type' => 'number' ),
				'right'  => array( 'type' => 'number' ),
				'bottom' => array( 'type' => 'number' ),
				'left'   => array( 'type' => 'number' ),
			),
		);

		return array(
			'type'       => 'object',
			'required'   => array( 'post_id' ),
			'properties' => array(
				'post_id'          => array(
					'type'        => 'integer',
					'description' => 'WordPress post ID of the Elementor page.',
				),
				'parent_id'        => array(
					'type'        => 'string',
					'default'     => LCAKE_Mcp_Tree_Utils::ROOT_PARENT_ID,
					'description' => 'Existing container id to nest inside, or "document" for a top-level section.',
				),
				'index'            => array(
					'type'        => array( 'integer', 'null' ),
					'description' => 'Position within the parent. Omit or null to append.',
				),
				'direction'        => array(
					'type'        => 'string',
					'enum'        => array( 'column', 'row' ),
					'default'     => 'column',
					'description' => '"column" stacks children vertically, "row" places them side by side.',
				),
				'width'            => array(
					'type'        => 'string',
					'enum'        => array( 'boxed', 'full' ),
					'description' => '"boxed" keeps content inside the site content width (default for top-level sections), "full" uses the full width (default when nested).',
				),
				'max_width'        => array(
					'type'        => 'number',
					'description' => 'Boxed content width in px, e.g. 1140.',
				),
				'gap'              => array(
					'type'        => 'number',
					'description' => 'Space between children in px.',
				),
				'padding'          => array(
					'description' => 'Inner spacing in px: one number for all sides, or an object with top/right/bottom/left.',
					'oneOf'       => array( array( 'type' => 'number' ), $sides ),
				),
				'margin'           => array(
					'description' => 'Outer spacing in px: one number for all sides, or an object with top/right/bottom/left.',
					'oneOf'       => array( array( 'type' => 'number' ), $sides ),
				),
				'background_color' => array(
					'type'        => 'string',
					'description' => 'CSS background color, e.g. "#f5f6f4".',
				),
				'min_height'       => array(
					'type'        => 'number',
					'description' => 'Minimum height in px.',
				),
				'justify'          => array(
					'type'        => 'string',
					'enum'        => array( 'start', 'center', 'end', 'space-between', 'space-around', 'space-evenly' ),
					'description' => 'Distribution of children along the main axis.',
				),
				'align'            => array(
					'type'        => 'string',
					'enum'        => array( 'start', 'center', 'end', 'stretch' ),
					'description' => 'Alignment of children on the cross axis.',
				),
				'wrap'             => array(
					'type'        => 'boolean',
					'description' => 'Let children wrap onto new lines (useful for card grids).',
				),
				'css_id'           => array(
					'type'        => 'string',
					'description' => 'HTML id, so a button link like #pricing can scroll to this section.',
				),
				'css_classes'      => array(
					'type'        => 'string',
					'description' => 'Extra CSS classes.',
				),
				'settings'         => array(
					'type'        => 'object',
					'description' => 'Advanced: raw Elementor container settings, merged last. Only keys Elementor\'s container knows are accepted.',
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
				'edit_url'   => array( 'type' => 'string' ),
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

	/**
	 * Turns "12" or {top,right,bottom,left} into an Elementor dimensions value.
	 *
	 * @param mixed $value
	 * @return array|null
	 */
	private function to_dimensions( $value ) {
		if ( is_numeric( $value ) ) {
			$side = (string) $value;
			return array(
				'unit'     => 'px',
				'top'      => $side,
				'right'    => $side,
				'bottom'   => $side,
				'left'     => $side,
				'isLinked' => true,
			);
		}

		if ( is_array( $value ) ) {
			$get = static function ( $key ) use ( $value ) {
				return isset( $value[ $key ] ) && is_numeric( $value[ $key ] ) ? (string) $value[ $key ] : '0';
			};

			return array(
				'unit'     => 'px',
				'top'      => $get( 'top' ),
				'right'    => $get( 'right' ),
				'bottom'   => $get( 'bottom' ),
				'left'     => $get( 'left' ),
				'isLinked' => false,
			);
		}

		return null;
	}

	/**
	 * @param array $input
	 * @param bool  $nested
	 * @return array Elementor container settings.
	 */
	private function build_settings( array $input, $nested ) {
		$direction = ( isset( $input['direction'] ) && 'row' === $input['direction'] ) ? 'row' : 'column';
		$width     = isset( $input['width'] ) && in_array( $input['width'], array( 'boxed', 'full' ), true )
			? $input['width']
			: ( $nested ? 'full' : 'boxed' );

		$settings = array(
			'content_width'  => $width,
			'flex_direction' => $direction,
		);

		if ( isset( $input['max_width'] ) && is_numeric( $input['max_width'] ) ) {
			$settings['boxed_width'] = array(
				'unit' => 'px',
				'size' => (float) $input['max_width'],
			);
		}

		if ( isset( $input['gap'] ) && is_numeric( $input['gap'] ) ) {
			$gap                  = (string) $input['gap'];
			$settings['flex_gap'] = array(
				'unit'     => 'px',
				'size'     => (float) $input['gap'],
				'column'   => $gap,
				'row'      => $gap,
				'isLinked' => true,
			);
		}

		foreach ( array( 'padding', 'margin' ) as $spacing ) {
			if ( isset( $input[ $spacing ] ) ) {
				$dimensions = $this->to_dimensions( $input[ $spacing ] );
				if ( null !== $dimensions ) {
					$settings[ $spacing ] = $dimensions;
				}
			}
		}

		if ( ! empty( $input['background_color'] ) && is_string( $input['background_color'] ) ) {
			$settings['background_background'] = 'classic';
			$settings['background_color']      = $input['background_color'];
		}

		if ( isset( $input['min_height'] ) && is_numeric( $input['min_height'] ) ) {
			$settings['min_height'] = array(
				'unit' => 'px',
				'size' => (float) $input['min_height'],
			);
		}

		$map_justify = array(
			'start'         => 'flex-start',
			'center'        => 'center',
			'end'           => 'flex-end',
			'space-between' => 'space-between',
			'space-around'  => 'space-around',
			'space-evenly'  => 'space-evenly',
		);
		if ( isset( $input['justify'] ) && isset( $map_justify[ $input['justify'] ] ) ) {
			$settings['flex_justify_content'] = $map_justify[ $input['justify'] ];
		}

		$map_align = array(
			'start'   => 'flex-start',
			'center'  => 'center',
			'end'     => 'flex-end',
			'stretch' => 'stretch',
		);
		if ( isset( $input['align'] ) && isset( $map_align[ $input['align'] ] ) ) {
			$settings['flex_align_items'] = $map_align[ $input['align'] ];
		}

		if ( ! empty( $input['wrap'] ) ) {
			$settings['flex_wrap'] = 'wrap';
		}

		if ( ! empty( $input['css_id'] ) && is_string( $input['css_id'] ) ) {
			$settings['_element_id'] = sanitize_html_class( $input['css_id'] );
		}

		if ( ! empty( $input['css_classes'] ) && is_string( $input['css_classes'] ) ) {
			$settings['_css_classes'] = sanitize_text_field( $input['css_classes'] );
		}

		return $settings;
	}

	public function execute( $input = array() ) {
		$input     = is_array( $input ) ? $input : array();
		$post_id   = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;
		$parent_id = ( isset( $input['parent_id'] ) && is_string( $input['parent_id'] ) && '' !== $input['parent_id'] )
			? $input['parent_id']
			: LCAKE_Mcp_Tree_Utils::ROOT_PARENT_ID;
		$index     = ( array_key_exists( 'index', $input ) && null !== $input['index'] ) ? (int) $input['index'] : null;

		if ( $post_id <= 0 ) {
			return $this->bad_request( __( 'post_id is required.', 'lc-addons-kit-for-elementor' ) );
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

		$nested = LCAKE_Mcp_Tree_Utils::ROOT_PARENT_ID !== $parent_id;
		if ( $nested ) {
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
					__( 'parent_id is a widget; widgets cannot contain containers. Use a container id, or "document".', 'lc-addons-kit-for-elementor' ),
					array( 'status' => 400 )
				);
			}
		}

		$settings = $this->build_settings( $input, $nested );
		$warnings = array();

		// Advanced raw settings, limited to keys Elementor's container actually has.
		if ( ! empty( $input['settings'] ) && is_array( $input['settings'] ) ) {
			$known = array();
			if ( class_exists( '\Elementor\Plugin' ) && \Elementor\Plugin::$instance->elements_manager ) {
				$element = \Elementor\Plugin::$instance->elements_manager->get_element_types( 'container' );
				if ( $element ) {
					$known = $element->get_controls();
				}
			}

			$dropped = array();
			foreach ( $input['settings'] as $key => $value ) {
				if ( is_string( $key ) && isset( $known[ $key ] ) ) {
					$settings[ $key ] = $value;
				} else {
					$dropped[] = (string) $key;
				}
			}
			if ( ! empty( $dropped ) ) {
				$warnings[] = sprintf(
					/* translators: %s: comma-separated list of rejected setting keys. */
					__( 'Ignored unknown container settings: %s.', 'lc-addons-kit-for-elementor' ),
					implode( ', ', $dropped )
				);
			}
		}

		$element_id = LCAKE_Mcp_Tree_Utils::generate_element_id( $tree );
		$new_node   = array(
			'id'       => $element_id,
			'elType'   => 'container',
			'settings' => $settings,
			'elements' => array(),
			'isInner'  => $nested,
		);

		if ( ! LCAKE_Mcp_Tree_Utils::insert_node( $tree, $parent_id, $new_node, $index ) ) {
			return new WP_Error(
				'lcake_not_found',
				__( 'parent_id was not found in this document.', 'lc-addons-kit-for-elementor' ),
				array( 'status' => 404 )
			);
		}

		if ( ! $document->save( array( 'elements' => $tree ) ) ) {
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
