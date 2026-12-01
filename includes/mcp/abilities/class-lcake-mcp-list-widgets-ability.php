<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MCP ability: lists every LC Addons Kit widget currently registered with
 * Elementor (i.e. active in the Widget Manager and passing its dependency
 * checks), for LLM discovery.
 *
 * @since 0.8.0
 */
class LCAKE_Mcp_List_Widgets_Ability extends LCAKE_Mcp_Ability {

	protected function get_slug() {
		return 'list-widgets';
	}

	protected function get_label() {
		return __( 'List LC Addons Kit Widgets', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Lists the widgets you can place on a page. Each has a source: "lc-addons-kit" widgets are this plugin\'s own and should always be preferred; "elementor" widgets (heading, text-editor, image, button, ...) are a fallback for content no LC Addons Kit widget covers. Widgets disabled in Widget Manager, or missing a dependency like WooCommerce, are omitted. These are classic Elementor widgets, not Atomic/V4 widgets. Use lc-addons-kit/get-widget-schema to get a widget\'s settings schema.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(),
		);
	}

	protected function get_output_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'widgets' => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'type'     => array( 'type' => 'string' ),
							'source'   => array(
								'type'        => 'string',
								'description' => '"lc-addons-kit" (preferred) or "elementor" (fallback when no LC Addons Kit widget fits).',
							),
							'label'    => array( 'type' => 'string' ),
							'category' => array( 'type' => array( 'string', 'null' ) ),
							'keywords' => array(
								'type'  => 'array',
								'items' => array( 'type' => 'string' ),
							),
							'icon'     => array( 'type' => array( 'string', 'null' ) ),
							'use_for'  => array( 'type' => 'string', 'description' => 'When this widget is the right choice and where on the page it belongs.' ),
							'needs'    => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => 'What it needs from the site: images, api_key, posts, plugin.' ),
						),
					),
				),
			),
		);
	}

	public function execute( $input = array() ) {
		if ( ! class_exists( '\Elementor\Plugin' ) || ! \Elementor\Plugin::$instance->widgets_manager ) {
			return new WP_Error(
				'elementor_unavailable',
				__( 'Elementor is not available.', 'lc-addons-kit-for-elementor' ),
				array( 'status' => 500 )
			);
		}

		$our_types = LCAKE_Mcp_Widget_Types::get();
		$live      = \Elementor\Plugin::$instance->widgets_manager->get_widget_types();
		$widgets   = array();

		foreach ( $our_types as $widget_type => $class ) {
			if ( ! isset( $live[ $widget_type ] ) ) {
				continue;
			}

			$instance = $live[ $widget_type ];
			$config   = $instance->get_config();

			$widgets[] = array(
				'type'     => $widget_type,
				'source'   => LCAKE_Mcp_Widget_Catalog::SOURCE_PLUGIN,
				'label'    => $config['title'] ?? $instance->get_title(),
				'category' => $config['categories'][0] ?? null,
				'keywords' => is_array( $config['keywords'] ?? null ) ? $config['keywords'] : array(),
				'icon'     => $config['icon'] ?? null,
			) + LCAKE_Mcp_Widget_Guide::summary( $widget_type );
		}

		// Fallback: Elementor's own basic widgets, for content no LC Addons Kit widget covers.
		foreach ( LCAKE_Mcp_Widget_Catalog::core_widget_types() as $widget_type ) {
			if ( ! isset( $live[ $widget_type ] ) || isset( $our_types[ $widget_type ] ) ) {
				continue;
			}

			$instance = $live[ $widget_type ];
			$config   = $instance->get_config();

			$widgets[] = array(
				'type'     => $widget_type,
				'source'   => LCAKE_Mcp_Widget_Catalog::SOURCE_CORE,
				'label'    => $config['title'] ?? $instance->get_title(),
				'category' => $config['categories'][0] ?? null,
				'keywords' => is_array( $config['keywords'] ?? null ) ? $config['keywords'] : array(),
				'icon'     => $config['icon'] ?? null,
			) + LCAKE_Mcp_Widget_Guide::summary( $widget_type );
		}

		return array( 'widgets' => $widgets );
	}
}
