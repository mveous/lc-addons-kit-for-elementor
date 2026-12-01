<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base for read-only widget knowledge abilities.
 *
 * @since 0.10.0
 */
abstract class LCAKE_Mcp_Knowledge_Ability extends LCAKE_Mcp_Ability {

	protected function get_output_schema() {
		return array( 'type' => 'object' );
	}

	/**
	 * @param array $input
	 * @return array|WP_Error [ record, instance, controls ]
	 */
	protected function widget( $input ) {
		$type = isset( $input['widget_type'] ) ? sanitize_text_field( $input['widget_type'] ) : '';

		if ( '' !== $type && false === strpos( $type, '-kit-' ) && null === LCAKE_Mcp_Widget_Knowledge::get( $type ) ) {
			$prefixed = LCAKE_Mcp_Widget_Guide::PLUGIN_PREFIX . $type;
			if ( null !== LCAKE_Mcp_Widget_Knowledge::get( $prefixed ) ) {
				$type = $prefixed;
			}
		}

		$record = LCAKE_Mcp_Widget_Knowledge::get( $type );
		if ( ! $record ) {
			return new WP_Error(
				'lcake_not_found',
				/* translators: %s: widget type name. */
				sprintf( __( 'Unknown or inactive widget "%s". Use search-widgets or list-widgets.', 'lc-addons-kit-for-elementor' ), $type ),
				array( 'status' => 404 )
			);
		}

		$instance = LCAKE_Mcp_Widget_Catalog::get_instance( $type );

		return array( $record, $instance, LCAKE_Mcp_Widget_Catalog::get_controls( $instance ) );
	}

	protected function widget_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'widget_type' ),
			'properties' => array(
				'widget_type' => array( 'type' => 'string', 'description' => 'Widget type, e.g. "lcake-pro-kit-timeline" (the "lcake-pro-kit-" prefix may be omitted) or an Elementor widget such as "heading".' ),
			),
		);
	}

	/**
	 * Controls of one tab for this widget.
	 *
	 * @param string $source
	 * @param string $type
	 * @param array  $controls
	 * @param string $tab content|style|advanced
	 * @return array
	 */
	protected function tab_controls( $source, $type, array $controls, $tab ) {
		$tabs = LCAKE_Mcp_Widget_Catalog::split_controls_by_tab( $controls );
		$set  = $tabs[ $tab ] ?? array();

		if ( 'style' === $tab && LCAKE_Mcp_Widget_Catalog::SOURCE_PLUGIN === $source ) {
			$files = LCAKE_Mcp_Widget_Types::get();
			$ids   = LCAKE_Mcp_Widget_Catalog::plugin_style_ids( $files[ $type ]['file'], $controls );
			$set   = array_intersect_key( $controls, array_flip( $ids ) );
		}

		return $set;
	}

	/**
	 * @param array $set
	 * @param array $all
	 * @return array
	 */
	protected function describe_set( array $set, array $all ) {
		$out = array();
		foreach ( $set as $id => $control ) {
			if ( preg_match( '/_(tablet|mobile|laptop|widescreen)(_extra)?$/', (string) $id ) ) {
				continue; // Listed through the base control's responsive_keys.
			}
			$out[] = LCAKE_Mcp_Widget_Knowledge::describe_control( (string) $id, $control, $all );
		}

		return $out;
	}
}

/**
 * search-widgets
 */
class LCAKE_Mcp_Search_Widgets_Ability extends LCAKE_Mcp_Knowledge_Ability {

	protected function get_slug() {
		return 'search-widgets';
	}

	protected function get_label() {
		return __( 'Search Widgets', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Searches every available widget (LC Addons Kit first, Elementor fallback) by what you need, e.g. "pricing table", "faq accordion", "customer reviews". Ranked by match on name, keywords and use; LC Addons Kit widgets win ties. Returns where each is used and what it needs. Read-only. Always search here before choosing a widget for a design component.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'query' ),
			'properties' => array(
				'query'  => array( 'type' => 'string' ),
				'source' => array( 'type' => 'string', 'enum' => array( 'lc-addons-kit', 'elementor' ), 'description' => 'Limit to one source. Omit for both.' ),
				'limit'  => array( 'type' => 'integer', 'default' => 8 ),
			),
		);
	}

	public function execute( $input = array() ) {
		$input   = is_array( $input ) ? $input : array();
		$results = LCAKE_Mcp_Widget_Knowledge::search(
			(string) ( $input['query'] ?? '' ),
			! empty( $input['source'] ) ? (string) $input['source'] : null,
			isset( $input['limit'] ) ? (int) $input['limit'] : 8
		);

		return array(
			'query'   => (string) ( $input['query'] ?? '' ),
			'count'   => count( $results ),
			'results' => array_map(
				static function ( $r ) {
					return array(
						'widget_type' => $r['widget_type'],
						'title'       => $r['title'],
						'source'      => $r['source'],
						'score'       => $r['score'],
						'matched'     => $r['matched'],
						'use_for'     => $r['use_for'],
						'needs'       => $r['needs'],
					);
				},
				$results
			),
		);
	}
}

/**
 * get-widget-details
 */
class LCAKE_Mcp_Get_Widget_Details_Ability extends LCAKE_Mcp_Knowledge_Ability {

	protected function get_slug() {
		return 'get-widget-details';
	}

	protected function get_label() {
		return __( 'Get Widget Details', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Full profile of one widget, derived from the live Elementor widget: title, icon, categories, keywords, availability, dependencies, how many Content/Style/Advanced controls it has, and capability flags (repeater items, media, dynamic tags, URLs, query settings, responsive controls). Use it to verify a widget really supports a requirement before choosing it. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return $this->widget_input_schema();
	}

	public function execute( $input = array() ) {
		$w = $this->widget( is_array( $input ) ? $input : array() );
		if ( is_wp_error( $w ) ) {
			return $w;
		}
		$record = $w[0];

		$guide = LCAKE_Mcp_Widget_Guide::get( $record['widget_type'] );
		if ( is_array( $guide ) && isset( $guide['tips'] ) ) {
			$record['tips'] = $guide['tips'];
		}

		return $record;
	}
}

/**
 * get-widget-defaults
 */
class LCAKE_Mcp_Get_Widget_Defaults_Ability extends LCAKE_Mcp_Knowledge_Ability {

	protected function get_slug() {
		return 'get-widget-defaults';
	}

	protected function get_label() {
		return __( 'Get Widget Defaults', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Returns the default value of every control that has one (by tab), so you know what a widget looks like before you change anything and which settings you can leave alone. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return $this->widget_input_schema();
	}

	public function execute( $input = array() ) {
		$w = $this->widget( is_array( $input ) ? $input : array() );
		if ( is_wp_error( $w ) ) {
			return $w;
		}
		list( $record, , $controls ) = $w;

		$tabs = LCAKE_Mcp_Widget_Catalog::split_controls_by_tab( $controls );
		$out  = array();
		foreach ( $tabs as $tab => $set ) {
			foreach ( $set as $id => $control ) {
				if ( array_key_exists( 'default', $control ) && '' !== $control['default'] && array() !== $control['default'] && 'repeater' !== ( $control['type'] ?? '' ) ) {
					$out[ $tab ][ $id ] = $control['default'];
				}
			}
		}

		return array( 'widget_type' => $record['widget_type'], 'defaults' => $out );
	}
}

/**
 * get-widget-dependencies
 */
class LCAKE_Mcp_Get_Widget_Dependencies_Ability extends LCAKE_Mcp_Knowledge_Ability {

	protected function get_slug() {
		return 'get-widget-dependencies';
	}

	protected function get_label() {
		return __( 'Get Widget Dependencies', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Lists what a widget needs to work: required plugins/features, API keys or images (from the usage guide), and the styles and scripts it loads. Also says whether it is currently active. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return $this->widget_input_schema();
	}

	public function execute( $input = array() ) {
		$w = $this->widget( is_array( $input ) ? $input : array() );
		if ( is_wp_error( $w ) ) {
			return $w;
		}
		$r = $w[0];

		return array(
			'widget_type'          => $r['widget_type'],
			'active'               => $r['active'],
			'required_dependencies' => $r['dependencies'],
			'needs'                => $r['needs'],
			'styles'               => $r['style_depends'],
			'scripts'              => $r['script_depends'],
		);
	}
}

/**
 * get-widget-styles-schema
 */
class LCAKE_Mcp_Get_Widget_Styles_Schema_Ability extends LCAKE_Mcp_Knowledge_Ability {

	protected function get_slug() {
		return 'get-widget-styles-schema';
	}

	protected function get_label() {
		return __( 'Get Widget Styles Schema', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Lists the Style controls of a widget (colours, typography, backgrounds, borders, spacing, alignment, hover) with type, default, allowed options, conditions and which have tablet/mobile variants. Add include_advanced for the Advanced tab (margin/padding, CSS id and classes, motion effects, position, visibility). A widget with no Style controls says so. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		$schema                                 = $this->widget_input_schema();
		$schema['properties']['include_advanced'] = array( 'type' => 'boolean', 'default' => false );

		return $schema;
	}

	public function execute( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$w     = $this->widget( $input );
		if ( is_wp_error( $w ) ) {
			return $w;
		}
		list( $record, , $controls ) = $w;

		$style = $this->describe_set( $this->tab_controls( $record['source'], $record['widget_type'], $controls, 'style' ), $controls );
		$out   = array(
			'widget_type' => $record['widget_type'],
			'source'      => $record['source'],
			'style'       => $style,
		);

		if ( empty( $style ) ) {
			$out['note'] = 'This widget has no Style controls. It uses the plugin defaults; do not try to set colours or fonts on it.';
		}

		if ( ! empty( $input['include_advanced'] ) ) {
			$out['advanced'] = $this->describe_set( $this->tab_controls( $record['source'], $record['widget_type'], $controls, 'advanced' ), $controls );
		}

		return $out;
	}
}

/**
 * get-widget-responsive-schema
 */
class LCAKE_Mcp_Get_Widget_Responsive_Schema_Ability extends LCAKE_Mcp_Knowledge_Ability {

	protected function get_slug() {
		return 'get-widget-responsive-schema';
	}

	protected function get_label() {
		return __( 'Get Widget Responsive Schema', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Lists the controls that can differ per device: each base control with its tablet/mobile setting keys (e.g. align, align_tablet, align_mobile), plus the responsive visibility switches. Use the _tablet / _mobile keys in settings to tune the layout per device. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return $this->widget_input_schema();
	}

	public function execute( $input = array() ) {
		$w = $this->widget( is_array( $input ) ? $input : array() );
		if ( is_wp_error( $w ) ) {
			return $w;
		}
		list( $record, , $controls ) = $w;

		$responsive = array();
		foreach ( $controls as $id => $control ) {
			if ( ! is_array( $control ) || ! is_string( $id ) || preg_match( '/_(tablet|mobile|laptop|widescreen)(_extra)?$/', $id ) ) {
				continue;
			}
			$d = LCAKE_Mcp_Widget_Knowledge::describe_control( $id, $control, $controls );
			if ( ! empty( $d['responsive_keys'] ) ) {
				$responsive[] = array(
					'id'      => $id,
					'type'    => $d['type'],
					'label'   => $d['label'],
					'devices' => $d['responsive_keys'],
				);
			}
		}

		$visibility = array_values( array_filter( array_keys( $controls ), static function ( $id ) {
			return 0 === strpos( (string) $id, 'hide_' );
		} ) );

		return array(
			'widget_type'        => $record['widget_type'],
			'responsive_controls' => $responsive,
			'visibility_controls' => $visibility,
			'note'               => empty( $responsive ) ? 'No per-device controls on this widget; use the container layout (direction, wrap, widths) to adapt it.' : 'Set the tablet/mobile key next to the base key; unset devices inherit from the larger one.',
		);
	}
}

/**
 * map-design-to-lc-widgets / map-design-to-elementor-widgets
 */
class LCAKE_Mcp_Map_Design_Ability extends LCAKE_Mcp_Knowledge_Ability {

	/** @var bool */
	private $fallback_only;

	/**
	 * @param bool $fallback_only True for the Elementor-only variant.
	 */
	public function __construct( $fallback_only = false ) {
		$this->fallback_only = (bool) $fallback_only;
	}

	protected function get_slug() {
		return $this->fallback_only ? 'map-design-to-elementor-widgets' : 'map-design-to-lc-widgets';
	}

	protected function get_label() {
		return $this->fallback_only ? __( 'Map Design To Elementor Widgets', 'lc-addons-kit-for-elementor' ) : __( 'Map Design To LC Widgets', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		if ( $this->fallback_only ) {
			return __( 'For design components with no suitable LC Addons Kit widget: finds the matching Elementor core widget for each. Read-only.', 'lc-addons-kit-for-elementor' );
		}

		return __( 'Maps each component of a design (hero, features, pricing, faq, testimonials, stats, contact...) to the best widget. LC Addons Kit widgets are searched first; an Elementor core widget is proposed only when no LC widget matches, and the HTML widget is flagged as last resort. Returns a mapping report with the reason for every choice, what each widget needs, and the capabilities you require (repeater, media, query, dynamic, responsive) checked against the widget. Read-only; then verify with get-widget-schema before building.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'components' ),
			'properties' => array(
				'components' => array(
					'type'        => 'array',
					'description' => 'Design components in page order.',
					'items'       => array(
						'type'       => array( 'object', 'string' ),
						'required'   => array( 'name' ),
						'properties' => array(
							'name'     => array( 'type' => 'string', 'description' => 'What it is, e.g. "pricing table with 3 plans".' ),
							'requires' => array(
								'type'        => 'array',
								'items'       => array( 'type' => 'string', 'enum' => array( 'repeater', 'media', 'query', 'dynamic', 'url', 'responsive', 'typography' ) ),
								'description' => 'Capabilities the component needs. A widget lacking one is not chosen.',
							),
						),
					),
				),
			),
		);
	}

	/**
	 * @param array $candidates
	 * @param array $requires
	 * @return array [ chosen|null, rejected[] ]
	 */
	private function pick( array $candidates, array $requires ) {
		$rejected = array();

		foreach ( $candidates as $c ) {
			$missing = array();
			foreach ( $requires as $need ) {
				$flag = $c['flags'][ $need ] ?? false;
				if ( ! $flag ) {
					$missing[] = $need;
				}
			}

			if ( ( $c['coverage'] ?? 1 ) < 0.5 ) {
				$missing[] = 'enough of the description (matched ' . implode( ', ', $c['matched'] ?? array() ) . ')';
			}

			if ( empty( $missing ) ) {
				return array( $c, $rejected );
			}

			$rejected[] = array( 'widget_type' => $c['widget_type'], 'reason' => 'lacks ' . implode( ', ', $missing ) );
		}

		return array( null, $rejected );
	}

	public function execute( $input = array() ) {
		$input      = is_array( $input ) ? $input : array();
		$components = is_array( $input['components'] ?? null ) ? $input['components'] : array();
		$report     = array();
		$lc_count   = 0;
		$core_count = 0;
		$gaps       = 0;

		foreach ( $components as $component ) {
			$name     = is_array( $component ) ? (string) ( $component['name'] ?? '' ) : (string) $component;
			$requires = is_array( $component ) && is_array( $component['requires'] ?? null ) ? array_map( 'sanitize_key', $component['requires'] ) : array();
			$entry    = array( 'component' => $name );
			$chosen   = null;
			$tried    = array();

			if ( ! $this->fallback_only ) {
				list( $chosen, $tried ) = $this->pick( LCAKE_Mcp_Widget_Knowledge::search( $name, 'lc-addons-kit', 5 ), $requires );
			}

			if ( ! $chosen ) {
				list( $chosen, $more ) = $this->pick( LCAKE_Mcp_Widget_Knowledge::search( $name, 'elementor', 5 ), $requires );
				$tried                 = array_merge( $tried, $more );
			}

			if ( $chosen ) {
				$is_lc = 'lc-addons-kit' === $chosen['source'];
				$is_lc ? $lc_count++ : $core_count++;

				$entry['widget_type'] = $chosen['widget_type'];
				$entry['source']      = $chosen['source'];
				$entry['priority']    = $is_lc ? 1 : 2;
				$entry['why']         = sprintf(
					'Matched "%s" on %s. %s',
					implode( ', ', $chosen['matched'] ),
					$chosen['title'],
					$chosen['use_for'] ? 'Use for: ' . $chosen['use_for'] : ''
				);
				$entry['needs']       = $chosen['needs'];
				$entry['next']        = 'Call get-widget-schema (include_style true) for ' . $chosen['widget_type'] . ' before configuring it.';
			} else {
				$gaps++;
				$entry['widget_type'] = null;
				$entry['priority']    = 4;
				$entry['why']         = 'No LC Addons Kit or Elementor widget matched' . ( $requires ? ' with the required capabilities (' . implode( ', ', $requires ) . ')' : '' ) . '. Compose it from containers plus heading/text/image widgets; use an HTML widget only for this one component if it truly cannot be built.';
			}

			if ( $tried ) {
				$entry['considered_and_rejected'] = $tried;
			}

			$report[] = $entry;
		}

		return array(
			'mapping' => $report,
			'summary' => array(
				'components'      => count( $report ),
				'lc_widgets'      => $lc_count,
				'elementor_widgets' => $core_count,
				'unmatched'       => $gaps,
			),
		);
	}
}
