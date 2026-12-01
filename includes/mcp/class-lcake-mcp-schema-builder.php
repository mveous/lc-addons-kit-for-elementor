<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Converts a set of classic Elementor controls (as returned by a widget's
 * get_controls(), already narrowed to the ids the caller wants exposed) into
 * a plain JSON Schema for LLM consumption.
 *
 * This class only maps control type => JSON Schema fragment. Deciding WHICH
 * control ids belong in that set (a widget's own Content-tab fields, not the
 * ~200 common Advanced/Style/injected controls every widget also carries) is
 * the caller's job — see LCAKE_Mcp_Source_Scanner, which that filtering
 * actually requires on this install (get_controls()['tab'] is not reliable
 * here; see that class's docblock).
 *
 * @since 0.8.0
 */
class LCAKE_Mcp_Schema_Builder {

	/**
	 * Control types that are purely structural/presentational in the controls
	 * panel and never hold a real settings value.
	 *
	 * @return string[]
	 */
	private static function get_skipped_control_types() {
		return array(
			\Elementor\Controls_Manager::SECTION,
			\Elementor\Controls_Manager::TAB,
			\Elementor\Controls_Manager::DIVIDER,
			\Elementor\Controls_Manager::RAW_HTML,
			\Elementor\Controls_Manager::HEADING,
			\Elementor\Controls_Manager::POPOVER_TOGGLE,
			\Elementor\Controls_Manager::HIDDEN,
		);
	}

	/**
	 * Builds a JSON Schema `properties` map from a set of controls (a
	 * widget's own controls already narrowed to the ids in scope, or a
	 * repeater control's 'fields' entry, which needs no narrowing).
	 *
	 * @param array $controls Controls as returned by Widget_Base::get_controls()
	 *                         (or a repeater control's 'fields' entry).
	 * @return array<string, array>
	 */
	public static function build_widget_properties( array $controls ) {
		$properties = array();

		foreach ( $controls as $id => $control ) {
			if ( ! is_array( $control ) || ! is_string( $id ) ) {
				continue;
			}

			$schema = self::build_control_schema( $control );
			if ( null === $schema ) {
				continue;
			}

			$properties[ $id ] = $schema;
		}

		return $properties;
	}

	/**
	 * Builds a JSON Schema fragment for a single control, or null if the
	 * control type doesn't represent a configurable value.
	 *
	 * @param array $control Single control definition.
	 * @return array|null
	 */
	public static function build_control_schema( array $control ) {
		$type = $control['type'] ?? '';

		if ( in_array( $type, self::get_skipped_control_types(), true ) ) {
			return null;
		}

		$schema = self::build_schema_for_type( $type, $control );

		$label = $control['label'] ?? '';
		if ( is_string( $label ) && '' !== $label ) {
			$schema['description'] = isset( $schema['description'] )
				? $label . ' — ' . $schema['description']
				: $label;
		}

		return $schema;
	}

	/**
	 * @param string $type    Control type constant value.
	 * @param array  $control Full control definition.
	 * @return array
	 */
	private static function build_schema_for_type( $type, array $control ) {
		switch ( $type ) {
			case \Elementor\Controls_Manager::NUMBER:
			case \Elementor\Controls_Manager::SLIDER:
				return array( 'type' => 'number' );

			case \Elementor\Controls_Manager::SWITCHER:
				return array(
					'type'        => 'boolean',
					'description' => 'Stored internally as "yes" when on, "" when off.',
				);

			case \Elementor\Controls_Manager::SELECT:
			case \Elementor\Controls_Manager::SELECT2:
			case \Elementor\Controls_Manager::CHOOSE:
				return self::build_choice_schema( $control );

			case \Elementor\Controls_Manager::MEDIA:
				return self::media_object_schema();

			case \Elementor\Controls_Manager::GALLERY:
				return array(
					'type'  => 'array',
					'items' => self::media_object_schema(),
				);

			case \Elementor\Controls_Manager::ICONS:
			case 'icon':
				return array(
					'type'        => 'object',
					'description' => 'Icon reference, e.g. { "value": "fas fa-star", "library": "fa-solid" }.',
				);

			case \Elementor\Controls_Manager::URL:
				return array(
					'type'       => 'object',
					'properties' => array(
						'url'         => array( 'type' => 'string' ),
						'is_external' => array( 'type' => 'boolean' ),
						'nofollow'    => array( 'type' => 'boolean' ),
					),
				);

			case \Elementor\Controls_Manager::REPEATER:
				$fields = is_array( $control['fields'] ?? null ) ? $control['fields'] : array();

				return array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => self::build_widget_properties( $fields ),
					),
				);

			case \Elementor\Controls_Manager::WYSIWYG:
			case \Elementor\Controls_Manager::CODE:
			case \Elementor\Controls_Manager::TEXTAREA:
			case \Elementor\Controls_Manager::TEXT:
				return array( 'type' => 'string' );

			default:
				return array(
					/* translators: %s: Elementor control type, e.g. "color". */
					'description' => sprintf( 'Unmapped control type "%s" — raw value, unschematized.', $type ),
					'type'        => 'string',
				);
		}
	}

	/**
	 * @param array $control Control definition with an 'options' map.
	 * @return array
	 */
	private static function build_choice_schema( array $control ) {
		$options = is_array( $control['options'] ?? null ) ? $control['options'] : array();
		$schema  = array( 'type' => 'string' );

		// The option KEY is always the stored value, whether the option's
		// display VALUE is a plain label (SELECT) or a {title, icon} array
		// (CHOOSE's icon-button style) — so the enum always comes from keys.
		if ( ! empty( $options ) ) {
			$schema['enum'] = array_keys( $options );
		}

		if ( ! empty( $control['multiple'] ) ) {
			return array(
				'type'  => 'array',
				'items' => $schema,
			);
		}

		return $schema;
	}

	/**
	 * @return array
	 */
	private static function media_object_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'url' => array( 'type' => 'string' ),
				'id'  => array( 'type' => array( 'integer', 'null' ) ),
			),
		);
	}
}
