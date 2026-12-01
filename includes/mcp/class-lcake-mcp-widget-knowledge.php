<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Widget knowledge engine. Derives what each widget is and can do from the
 * live Elementor widget instances and control definitions (the source of
 * truth), so nothing here is a hardcoded widget list. The hand-written
 * LCAKE_Mcp_Widget_Guide is only layered on top as optional "where to use
 * it" advice.
 *
 * The index is cached and rebuilt automatically when the plugin, Elementor or
 * the set of registered widgets changes; flush() forces a rebuild.
 *
 * @since 0.10.0
 */
class LCAKE_Mcp_Widget_Knowledge {

	const TRANSIENT = 'lcake_mcp_widget_index';

	/** @var array|null */
	private static $index = null;

	/**
	 * Every supported widget (plugin + fallback core), keyed by widget type.
	 *
	 * @return array
	 */
	public static function index() {
		if ( null !== self::$index ) {
			return self::$index;
		}

		$types = array_merge(
			array_keys( LCAKE_Mcp_Widget_Types::get() ),
			LCAKE_Mcp_Widget_Catalog::core_widget_types()
		);
		$types = array_values( array_unique( $types ) );
		sort( $types );

		$fingerprint = md5(
			wp_json_encode( $types ) .
			( defined( 'LCAKE_EAK_VERSION' ) ? LCAKE_EAK_VERSION : '' ) .
			( defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '' )
		);

		$cached = get_transient( self::TRANSIENT );
		if ( is_array( $cached ) && ( $cached['fingerprint'] ?? '' ) === $fingerprint ) {
			self::$index = $cached['widgets'];
			return self::$index;
		}

		$widgets = array();
		foreach ( $types as $type ) {
			$record = self::describe( $type );
			if ( $record ) {
				$widgets[ $type ] = $record;
			}
		}

		set_transient( self::TRANSIENT, array( 'fingerprint' => $fingerprint, 'widgets' => $widgets ), 12 * HOUR_IN_SECONDS );
		self::$index = $widgets;

		return self::$index;
	}

	/**
	 * Drops the cached index.
	 */
	public static function flush() {
		self::$index = null;
		delete_transient( self::TRANSIENT );
	}

	/**
	 * @param string $widget_type
	 * @return array|null Index record, or null when unknown/inactive.
	 */
	public static function get( $widget_type ) {
		$index = self::index();

		return $index[ $widget_type ] ?? null;
	}

	/**
	 * Builds one index record from the live widget instance.
	 *
	 * @param string $type
	 * @return array|null
	 */
	private static function describe( $type ) {
		$source = LCAKE_Mcp_Widget_Catalog::source( $type );
		$widget = LCAKE_Mcp_Widget_Catalog::get_instance( $type );

		if ( ! $source || ! $widget ) {
			return null;
		}

		$controls = LCAKE_Mcp_Widget_Catalog::get_controls( $widget );
		$tabs     = LCAKE_Mcp_Widget_Catalog::split_controls_by_tab( $controls );

		$flags = array(
			'repeater'  => false,
			'media'     => false,
			'dynamic'   => false,
			'url'       => false,
			'query'     => false,
			'typography' => false,
			'responsive' => 0,
		);

		foreach ( $controls as $id => $control ) {
			if ( ! is_array( $control ) ) {
				continue;
			}
			$ctype = $control['type'] ?? '';
			if ( 'repeater' === $ctype ) {
				$flags['repeater'] = true;
			}
			if ( in_array( $ctype, array( 'media', 'gallery' ), true ) ) {
				$flags['media'] = true;
			}
			if ( 'url' === $ctype ) {
				$flags['url'] = true;
			}
			if ( ! empty( $control['dynamic']['active'] ) ) {
				$flags['dynamic'] = true;
			}
			if ( false !== strpos( (string) $id, 'typography_typography' ) ) {
				$flags['typography'] = true;
			}
			if ( preg_match( '/(posts_per_page|post_type|query|orderby)/', (string) $id ) ) {
				$flags['query'] = true;
			}
			if ( is_string( $id ) && preg_match( '/_(tablet|mobile)$/', $id ) ) {
				$flags['responsive']++;
			}
		}

		$deps = array();
		if ( method_exists( $widget, 'get_required_dependencies' ) ) {
			$deps = (array) $widget->get_required_dependencies();
		}

		$config = $widget->get_config();
		$guide  = LCAKE_Mcp_Widget_Guide::get( $type );

		return array(
			'widget_type'   => $type,
			'name'          => method_exists( $widget, 'get_name' ) ? $widget->get_name() : $type,
			'title'         => $config['title'] ?? $widget->get_title(),
			'icon'          => $config['icon'] ?? '',
			'categories'    => array_values( (array) ( $config['categories'] ?? array() ) ),
			'keywords'      => array_values( (array) ( $config['keywords'] ?? array() ) ),
			'source'        => $source,
			'active'        => true,
			'dependencies'  => $deps,
			'style_depends' => method_exists( $widget, 'get_style_depends' ) ? array_values( (array) $widget->get_style_depends() ) : array(),
			'script_depends' => method_exists( $widget, 'get_script_depends' ) ? array_values( (array) $widget->get_script_depends() ) : array(),
			'controls'      => array(
				'content'  => count( $tabs['content'] ),
				'style'    => count( $tabs['style'] ),
				'advanced' => count( $tabs['advanced'] ),
			),
			'flags'         => $flags,
			'use_for'       => is_array( $guide ) ? (string) ( $guide['use_for'] ?? '' ) : '',
			'section'       => is_array( $guide ) ? (string) ( $guide['section'] ?? '' ) : '',
			'needs'         => is_array( $guide ) ? (array) ( $guide['needs'] ?? array() ) : array(),
		);
	}

	/**
	 * Ranks widgets against free text. LC Addons Kit widgets get a bonus so
	 * they win ties, but only widgets that actually match are returned.
	 *
	 * @param string      $query
	 * @param string|null $source  'lc-addons-kit', 'elementor' or null for both.
	 * @param int         $limit
	 * @return array[] Each: record + score + matched.
	 */
	public static function search( $query, $source = null, $limit = 8 ) {
		$words = array_values(
			array_filter(
				preg_split( '/[^a-z0-9]+/', strtolower( (string) $query ) ),
				static function ( $w ) {
					return strlen( $w ) > 2 && ! in_array( $w, array( 'the', 'and', 'for', 'with', 'section', 'block', 'our', 'your', 'page', 'animated', 'modern', 'beautiful', 'plans', 'items' ), true );
				}
			)
		);

		if ( empty( $words ) ) {
			return array();
		}

		$index = self::index();

		// Rare words say more than common ones ("pricing" beats "table").
		$weights = array();
		foreach ( $words as $word ) {
			$stem = strlen( $word ) > 4 ? rtrim( $word, 's' ) : $word;
			$df   = 0;
			foreach ( $index as $record ) {
				$haystack = strtolower( implode( ' ', array( $record['widget_type'], $record['title'], implode( ' ', $record['keywords'] ), $record['use_for'] ) ) );
				if ( false !== strpos( $haystack, $stem ) ) {
					$df++;
				}
			}
			$weights[ $word ] = 1 + log( max( 1, count( $index ) ) / max( 1, $df ) );
		}

		$results = array();

		foreach ( $index as $record ) {
			if ( $source && $record['source'] !== $source ) {
				continue;
			}

			$fields = array(
				array( strtolower( $record['widget_type'] . ' ' . $record['name'] ), 5 ),
				array( strtolower( $record['title'] ), 5 ),
				array( strtolower( implode( ' ', $record['keywords'] ) ), 4 ),
				array( strtolower( $record['use_for'] . ' ' . $record['section'] ), 3 ),
				array( strtolower( implode( ' ', $record['categories'] ) ), 1 ),
			);

			$score   = 0;
			$matched = array();

			foreach ( $words as $word ) {
				$stem = strlen( $word ) > 4 ? rtrim( $word, 's' ) : $word;
				foreach ( $fields as $field ) {
					if ( false !== strpos( $field[0], $stem ) ) {
						$score    += $field[1] * $weights[ $word ];
						$matched[] = $word;
						break;
					}
				}
			}

			if ( $score <= 0 ) {
				continue;
			}

			// A widget that needs an API key is only a candidate when the
			// request names that service.
			if ( in_array( 'api_key', $record['needs'], true ) && ! preg_grep( '/google|yelp|map|maps/', $words ) ) {
				$score *= 0.4;
			}

			if ( 'lc-addons-kit' === $record['source'] ) {
				$score += 2;
			}

			$matched            = array_values( array_unique( $matched ) );
			$record['score']    = round( $score, 1 );
			$record['matched']  = $matched;
			$record['coverage'] = round( count( $matched ) / count( $words ), 2 );
			$results[]          = $record;
		}

		usort(
			$results,
			static function ( $a, $b ) {
				return $b['score'] <=> $a['score'];
			}
		);

		return array_slice( $results, 0, max( 1, (int) $limit ) );
	}

	/**
	 * Light descriptor of one control for schema-style tools.
	 *
	 * @param string $id
	 * @param array  $control
	 * @param array  $all
	 * @return array
	 */
	public static function describe_control( $id, array $control, array $all ) {
		$out = array(
			'id'    => $id,
			'type'  => $control['type'] ?? '',
			'label' => isset( $control['label'] ) ? wp_strip_all_tags( (string) $control['label'] ) : '',
		);

		if ( array_key_exists( 'default', $control ) && '' !== $control['default'] && array() !== $control['default'] ) {
			$out['default'] = $control['default'];
		}

		if ( ! empty( $control['options'] ) && is_array( $control['options'] ) ) {
			$out['options'] = array_keys( $control['options'] );
		}

		if ( ! empty( $control['condition'] ) ) {
			$out['condition'] = $control['condition'];
		}

		if ( ! empty( $control['dynamic']['active'] ) ) {
			$out['dynamic'] = true;
		}

		$devices = array();
		foreach ( array( 'tablet', 'mobile' ) as $device ) {
			if ( isset( $all[ $id . '_' . $device ] ) ) {
				$devices[] = $id . '_' . $device;
			}
		}
		if ( $devices ) {
			$out['responsive_keys'] = $devices;
		}

		if ( 'repeater' === ( $out['type'] ) && ! empty( $control['fields'] ) && is_array( $control['fields'] ) ) {
			$out['fields'] = array_keys( $control['fields'] );
		}

		return $out;
	}
}
