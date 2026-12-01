<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decides which widgets the MCP abilities may place and edit, and how their
 * settings are validated.
 *
 * Two sources, in priority order:
 *  1. LC Addons Kit's own widgets (settings limited to their Content tab).
 *  2. A small allowlist of Elementor's own widgets (heading, text-editor, image,
 *     button, ...), used when LC Addons Kit has no widget for the job, such as
 *     when turning an HTML design into an Elementor page. Their settings are
 *     validated against the widget's live controls, so Style and Advanced
 *     controls (colors, typography, spacing) can be set as well.
 *
 * @since 1.1.0
 */
class LCAKE_Mcp_Widget_Catalog {

	const SOURCE_PLUGIN = 'lc-addons-kit';

	const SOURCE_CORE = 'elementor';

	/**
	 * Elementor widget names this plugin may place as a fallback.
	 * Filterable: lcake/mcp/core_widgets.
	 *
	 * @return string[]
	 */
	public static function core_widget_types() {
		$types = array(
			'heading',
			'text-editor',
			'image',
			'button',
			'divider',
			'spacer',
			'icon',
			'icon-box',
			'image-box',
			'icon-list',
			'counter',
			'testimonial',
			'tabs',
			'accordion',
			'toggle',
			'social-icons',
			'star-rating',
			'progress',
			'alert',
			'video',
			'html',
			'image-carousel',
			'shortcode',
		);

		$types = apply_filters( 'lcake/mcp/core_widgets', $types );

		return array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) $types ) ) ) );
	}

	/**
	 * @param string $widget_type
	 * @return string|null self::SOURCE_PLUGIN, self::SOURCE_CORE, or null when unsupported.
	 */
	public static function source( $widget_type ) {
		$ours = LCAKE_Mcp_Widget_Types::get();
		if ( isset( $ours[ $widget_type ] ) ) {
			return self::SOURCE_PLUGIN;
		}

		if ( in_array( $widget_type, self::core_widget_types(), true ) ) {
			return self::SOURCE_CORE;
		}

		return null;
	}

	/**
	 * LC Addons Kit widget types that could stand in for an Elementor widget,
	 * matched by name. Used to nudge callers back to plugin widgets.
	 *
	 * @param string $core_type Elementor widget name.
	 * @return string[]
	 */
	public static function plugin_alternatives( $core_type ) {
		$hints = array(
			'image-carousel' => array( 'carousel', 'slider', 'gallery' ),
			'social-icons'   => array( 'social' ),
			'star-rating'    => array( 'rating', 'review' ),
			'alert'          => array( 'alert', 'notice', 'notification' ),
			'text-editor'    => array(),
			'icon-list'      => array( 'list' ),
			'progress'       => array( 'progress' ),
			'counter'        => array( 'counter', 'stat', 'number' ),
		);

		$needles = $hints[ $core_type ] ?? array_filter( explode( '-', $core_type ) );
		$found   = array();

		foreach ( array_keys( LCAKE_Mcp_Widget_Types::get() ) as $type ) {
			foreach ( $needles as $needle ) {
				if ( false !== strpos( $type, $needle ) ) {
					$found[] = $type;
					break;
				}
			}
		}

		return array_slice( $found, 0, 5 );
	}

	/**
	 * Content-tab control ids for one of this plugin's widgets: controls its own
	 * file declares, plus controls added by a shared engine helper that sit in one
	 * of its Content-tab sections.
	 *
	 * @param string $file     Widget source file.
	 * @param array  $controls Live controls.
	 * @return string[]
	 */
	public static function plugin_content_ids( $file, array $controls ) {
		$ids      = LCAKE_Mcp_Source_Scanner::get_content_control_ids( $file );
		$sections = array_flip( LCAKE_Mcp_Source_Scanner::get_content_section_ids( $file ) );

		foreach ( $controls as $id => $control ) {
			if ( ! is_array( $control ) || ! is_string( $id ) ) {
				continue;
			}
			if ( in_array( $control['type'] ?? '', self::skipped_types(), true ) ) {
				continue;
			}
			if ( isset( $sections[ $control['section'] ?? '' ] ) ) {
				$ids[] = $id;
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Style-tab control ids for one of this plugin's widgets: live controls that sit
	 * in a Style/Advanced section declared by the widget's own file (colors,
	 * typography, spacing). Elementor's shared Advanced-tab controls are excluded.
	 *
	 * @param string $file
	 * @param array  $controls
	 * @return string[]
	 */
	public static function plugin_style_ids( $file, array $controls ) {
		$sections = array_flip( LCAKE_Mcp_Source_Scanner::get_style_section_ids( $file ) );
		$ids      = array();

		foreach ( $controls as $id => $control ) {
			if ( ! is_array( $control ) || ! is_string( $id ) ) {
				continue;
			}
			if ( in_array( $control['type'] ?? '', self::skipped_types(), true ) ) {
				continue;
			}
			if ( isset( $sections[ $control['section'] ?? '' ] ) ) {
				$ids[] = $id;
			}
		}

		return $ids;
	}

	/**
	 * Live Elementor widget instance, or null.
	 *
	 * @param string $widget_type
	 * @return \Elementor\Widget_Base|null
	 */
	public static function get_instance( $widget_type ) {
		if ( ! class_exists( '\Elementor\Plugin' ) || ! \Elementor\Plugin::$instance->widgets_manager ) {
			return null;
		}

		$instance = \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $widget_type );

		return $instance ? $instance : null;
	}

	/**
	 * @param \Elementor\Widget_Base $instance
	 * @return array
	 */
	public static function get_controls( $instance ) {
		$controls = $instance->get_controls();

		return is_array( $controls ) ? $controls : array();
	}

	/**
	 * Control types that hold no value.
	 *
	 * @return string[]
	 */
	private static function skipped_types() {
		return array(
			\Elementor\Controls_Manager::SECTION,
			\Elementor\Controls_Manager::TAB,
			\Elementor\Controls_Manager::DIVIDER,
			\Elementor\Controls_Manager::RAW_HTML,
			\Elementor\Controls_Manager::HEADING,
			\Elementor\Controls_Manager::HIDDEN,
		);
	}

	/**
	 * Splits an Elementor widget's value controls by tab (content / style / advanced).
	 *
	 * @param array $controls
	 * @return array{content: array, style: array, advanced: array}
	 */
	public static function split_controls_by_tab( array $controls ) {
		$section_tabs = array();
		foreach ( $controls as $id => $control ) {
			if ( is_array( $control ) && \Elementor\Controls_Manager::SECTION === ( $control['type'] ?? '' ) ) {
				$section_tabs[ $id ] = $control['tab'] ?? 'content';
			}
		}

		$out = array(
			'content'  => array(),
			'style'    => array(),
			'advanced' => array(),
		);

		foreach ( $controls as $id => $control ) {
			if ( ! is_array( $control ) || ! is_string( $id ) ) {
				continue;
			}
			if ( in_array( $control['type'] ?? '', self::skipped_types(), true ) ) {
				continue;
			}

			$tab = $control['tab'] ?? ( $section_tabs[ $control['section'] ?? '' ] ?? 'content' );
			if ( ! isset( $out[ $tab ] ) ) {
				$tab = 'content';
			}
			$out[ $tab ][ $id ] = $control;
		}

		return $out;
	}

	/**
	 * Narrows raw settings to the keys this widget type allows. Unknown keys are
	 * dropped with a warning, never written. Then normalizes values.
	 *
	 * @param string $widget_type
	 * @param array  $raw_settings
	 * @return array{0: array, 1: string[]}|WP_Error [settings, warnings]
	 */
	public static function filter_settings( $widget_type, array $raw_settings ) {
		$source   = self::source( $widget_type );
		$instance = self::get_instance( $widget_type );

		if ( null === $source || ! $instance ) {
			return new WP_Error(
				'lcake_not_found',
				/* translators: %s: widget type. */
				sprintf( __( 'Unknown or inactive widget type: %s. Call lc-addons-kit/list-widgets for valid values.', 'lc-addons-kit-for-elementor' ), $widget_type ),
				array( 'status' => 404 )
			);
		}

		$controls = self::get_controls( $instance );

		if ( self::SOURCE_PLUGIN === $source ) {
			$ours    = LCAKE_Mcp_Widget_Types::get();
			$allowed = array_flip( array_merge( self::plugin_content_ids( $ours[ $widget_type ]['file'], $controls ), self::plugin_style_ids( $ours[ $widget_type ]['file'], $controls ) ) );
		} else {
			$tabs    = self::split_controls_by_tab( $controls );
			$allowed = array_merge( $tabs['content'], $tabs['style'], $tabs['advanced'] );
		}

		$filtered = array();
		$dropped  = array();

		foreach ( $raw_settings as $key => $value ) {
			if ( is_string( $key ) && isset( $allowed[ $key ] ) ) {
				$filtered[ $key ] = $value;
			} else {
				$dropped[] = is_string( $key ) ? $key : (string) $key;
			}
		}

		$warnings = array();
		if ( ! empty( $dropped ) ) {
			$warnings[] = sprintf(
				/* translators: 1: widget type, 2: comma-separated list of rejected setting keys. */
				__( 'Ignored unknown settings for "%1$s": %2$s. Call lc-addons-kit/get-widget-schema for valid keys.', 'lc-addons-kit-for-elementor' ),
				$widget_type,
				implode( ', ', $dropped )
			);
		}

		return array( self::normalize_settings( $filtered, $controls ), $warnings );
	}

	/**
	 * Converts plain JSON values to the shapes Elementor stores:
	 *  - switcher: true/false  => "yes"/""
	 *  - dimensions: a single number => all four sides, in px
	 *  - repeater rows: each gets a stable `_id`
	 *
	 * @param array $settings
	 * @param array $controls Controls for these settings (a widget's controls, or a repeater's fields).
	 * @return array
	 */
	public static function normalize_settings( array $settings, array $controls ) {
		foreach ( $settings as $key => $value ) {
			$control = $controls[ $key ] ?? null;
			if ( ! is_array( $control ) ) {
				continue;
			}

			$type = $control['type'] ?? '';

			if ( \Elementor\Controls_Manager::SWITCHER === $type && is_bool( $value ) ) {
				$settings[ $key ] = $value ? 'yes' : '';
				continue;
			}

			if ( \Elementor\Controls_Manager::DIMENSIONS === $type && is_numeric( $value ) ) {
				$side             = (string) $value;
				$settings[ $key ] = array(
					'unit'     => 'px',
					'top'      => $side,
					'right'    => $side,
					'bottom'   => $side,
					'left'     => $side,
					'isLinked' => true,
				);
				continue;
			}

			if ( \Elementor\Controls_Manager::REPEATER === $type && is_array( $value ) ) {
				$fields = is_array( $control['fields'] ?? null ) ? $control['fields'] : array();
				$rows   = array();

				foreach ( $value as $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}
					$row = self::normalize_settings( $row, $fields );
					if ( empty( $row['_id'] ) ) {
						$row['_id'] = substr( bin2hex( random_bytes( 4 ) ), 0, 7 );
					}
					$rows[] = $row;
				}

				$settings[ $key ] = $rows;
			}
		}

		return $settings;
	}

	/**
	 * JSON Schema `properties` for Elementor's own controls. Refines the types
	 * the generic builder leaves loose (color, slider, dimensions, fonts).
	 *
	 * @param array $controls
	 * @return array<string, array>
	 */
	public static function build_core_properties( array $controls ) {
		$properties = array();

		foreach ( $controls as $id => $control ) {
			$schema = self::build_core_control_schema( $control );
			if ( null !== $schema ) {
				$properties[ $id ] = $schema;
			}
		}

		return $properties;
	}

	/**
	 * @param array $control
	 * @return array|null
	 */
	private static function build_core_control_schema( array $control ) {
		$type  = $control['type'] ?? '';
		$label = isset( $control['label'] ) && is_string( $control['label'] ) ? $control['label'] : '';

		switch ( $type ) {
			case \Elementor\Controls_Manager::COLOR:
				$schema = array(
					'type'        => 'string',
					'description' => 'CSS color, e.g. "#1f6f54" or "rgba(0,0,0,0.6)".',
				);
				break;

			case \Elementor\Controls_Manager::SLIDER:
				$schema = array(
					'type'        => 'object',
					'properties'  => array(
						'unit' => array( 'type' => 'string' ),
						'size' => array( 'type' => 'number' ),
					),
					'description' => 'Example: {"unit":"px","size":24}. Units: px, em, rem, %, vw.',
				);
				break;

			case \Elementor\Controls_Manager::DIMENSIONS:
				$schema = array(
					'type'        => 'object',
					'properties'  => array(
						'unit'     => array( 'type' => 'string' ),
						'top'      => array( 'type' => 'string' ),
						'right'    => array( 'type' => 'string' ),
						'bottom'   => array( 'type' => 'string' ),
						'left'     => array( 'type' => 'string' ),
						'isLinked' => array( 'type' => 'boolean' ),
					),
					'description' => 'A single number applies to all four sides in px, or give {"unit":"px","top":"10","right":"20","bottom":"10","left":"20","isLinked":false}.',
				);
				break;

			case \Elementor\Controls_Manager::POPOVER_TOGGLE:
				$schema = array(
					'type'        => 'string',
					'enum'        => array( 'custom', '' ),
					'description' => 'Set to "custom" to switch on the related grouped settings (for example typography_*). They have no effect until this is "custom".',
				);
				break;

			case \Elementor\Controls_Manager::FONT:
				$schema = array(
					'type'        => 'string',
					'description' => 'Font family name, e.g. "Inter".',
				);
				break;

			default:
				$schema = LCAKE_Mcp_Schema_Builder::build_control_schema( $control );
				if ( null === $schema ) {
					return null;
				}
				return $schema;
		}

		if ( '' !== $label ) {
			$schema['description'] = $label . ' — ' . $schema['description'];
		}

		return $schema;
	}
}
