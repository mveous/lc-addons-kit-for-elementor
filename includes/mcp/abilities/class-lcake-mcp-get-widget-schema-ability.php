<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MCP ability: returns the plain-settings JSON Schema for one LC Addons Kit
 * widget type, built by introspecting its register_controls() output.
 *
 * @since 0.8.0
 */
class LCAKE_Mcp_Get_Widget_Schema_Ability extends LCAKE_Mcp_Ability {

	protected function get_slug() {
		return 'get-widget-schema';
	}

	protected function get_label() {
		return __( 'Get LC Addons Kit Widget Schema', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Returns the settings JSON Schema for one widget type (see lc-addons-kit/list-widgets for valid widget_type values). For LC Addons Kit widgets only Content-tab settings are included. For Elementor widgets (source "elementor") Content settings are listed, and Style/Advanced settings (color, typography, spacing, background) too when include_style is true. Read-only; apply settings with lc-addons-kit/insert-widget or lc-addons-kit/update-widget-settings.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'widget_type' ),
			'properties' => array(
				'widget_type' => array(
					'type'        => 'string',
					'description' => 'Widget type identifier from lc-addons-kit/list-widgets, e.g. "lcake-pro-kit-pricing-grid" or "heading".',
				),
				'include_style' => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'Also list Style settings such as colors, typography and spacing (all widgets).',
				),
			),
		);
	}

	protected function get_output_schema() {
		return array(
			'type' => 'object',
		);
	}

	public function execute( $input = array() ) {
		$input       = is_array( $input ) ? $input : array();
		$widget_type = isset( $input['widget_type'] ) ? sanitize_key( $input['widget_type'] ) : '';

		if ( '' === $widget_type ) {
			return new WP_Error(
				'invalid_input',
				__( 'widget_type is required.', 'lc-addons-kit-for-elementor' ),
				array( 'status' => 400 )
			);
		}

		$source = LCAKE_Mcp_Widget_Catalog::source( $widget_type );
		if ( null === $source ) {
			return new WP_Error(
				'lcake_not_found',
				/* translators: %s: widget type. */
				sprintf( __( 'Unknown widget type: %s. Call lc-addons-kit/list-widgets for valid values.', 'lc-addons-kit-for-elementor' ), $widget_type ),
				array( 'status' => 404 )
			);
		}
		$our_types = LCAKE_Mcp_Widget_Types::get();

		if ( ! class_exists( '\Elementor\Plugin' ) || ! \Elementor\Plugin::$instance->widgets_manager ) {
			return new WP_Error(
				'elementor_unavailable',
				__( 'Elementor is not available.', 'lc-addons-kit-for-elementor' ),
				array( 'status' => 500 )
			);
		}

		$instance = \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $widget_type );
		if ( ! $instance ) {
			return new WP_Error(
				'lcake_not_registered',
				/* translators: %s: widget type. */
				sprintf( __( 'Widget "%s" is not currently active (disabled in Widget Manager, or a required dependency is missing).', 'lc-addons-kit-for-elementor' ), $widget_type ),
				array( 'status' => 404 )
			);
		}

		$config       = $instance->get_config();
		$all_controls = LCAKE_Mcp_Widget_Catalog::get_controls( $instance );

		if ( LCAKE_Mcp_Widget_Catalog::SOURCE_CORE === $source ) {
			$tabs   = LCAKE_Mcp_Widget_Catalog::split_controls_by_tab( $all_controls );
			$schema = array(
				'type'                 => 'object',
				'widget_type'          => $widget_type,
				'source'               => $source,
				'label'                => $config['title'] ?? $instance->get_title(),
				'message'              => __( 'Elementor widget. "properties" are Content settings. Pass include_style=true to also list Style and Advanced settings (colors, typography, spacing, background). Typography settings only apply when typography_typography is set to "custom".', 'lc-addons-kit-for-elementor' ),
				'properties'           => LCAKE_Mcp_Widget_Catalog::build_core_properties( $tabs['content'] ),
				'additionalProperties' => false,
			);

			if ( ! empty( $input['include_style'] ) ) {
				$schema['style_properties']    = LCAKE_Mcp_Widget_Catalog::build_core_properties( $tabs['style'] );
				$schema['advanced_properties'] = LCAKE_Mcp_Widget_Catalog::build_core_properties( $tabs['advanced'] );
			}
		} else {
			$content_ids      = LCAKE_Mcp_Widget_Catalog::plugin_content_ids( $our_types[ $widget_type ]['file'], $all_controls );
			$content_controls = array_intersect_key( $all_controls, array_flip( $content_ids ) );

			$schema = array(
				'type'                 => 'object',
				'widget_type'          => $widget_type,
				'source'               => $source,
				'label'                => $config['title'] ?? $instance->get_title(),
				'message'              => __( '"properties" are Content settings. Pass include_style=true to also list Style settings (colors, typography, spacing); apply them in the same settings object. Typography settings only apply when the matching *_typography control is set to "custom".', 'lc-addons-kit-for-elementor' ),
				'properties'           => LCAKE_Mcp_Schema_Builder::build_widget_properties( $content_controls ),
				'additionalProperties' => false,
			);

			if ( ! empty( $input['include_style'] ) ) {
				$style_ids                  = LCAKE_Mcp_Widget_Catalog::plugin_style_ids( $our_types[ $widget_type ]['file'], $all_controls );
				$schema['style_properties'] = LCAKE_Mcp_Widget_Catalog::build_core_properties( array_intersect_key( $all_controls, array_flip( $style_ids ) ) );
			}
		}

		$guide = LCAKE_Mcp_Widget_Guide::get( $widget_type );
		if ( $guide ) {
			$schema['usage'] = $guide;
		}

		return array_filter(
			$schema,
			static function ( $value ) {
				return null !== $value;
			}
		);
	}
}
