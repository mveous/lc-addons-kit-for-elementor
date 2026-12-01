<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The LC Addons Kit widgets registered with Elementor on this site
 * (type => class and file), for the MCP server: the free plugin's "LC Kit"
 * widgets and its "LC Header & Footer Kit" widgets (site logo, nav menu,
 * copyright...). Pro runs its own MCP server with its own list.
 */
class LCAKE_Mcp_Widget_Types {

	const PREFIX = 'lcake-kit-';

	const HEADER_FOOTER_PREFIX = 'lc-header-footer-';

	/**
	 * Free widgets registered under another name (the Testimonial widget
	 * uses underscores).
	 */
	const EXTRA = array( 'lcake_kit_testimonial' );

	/**
	 * @return array<string, array{class: string, file: string}>
	 */
	public static function get() {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		if ( ! class_exists( '\Elementor\Plugin' ) || ! isset( \Elementor\Plugin::$instance ) || ! \Elementor\Plugin::$instance->widgets_manager ) {
			return array();
		}

		$out = array();
		foreach ( \Elementor\Plugin::$instance->widgets_manager->get_widget_types() as $name => $instance ) {
			$name = (string) $name;
			if ( 0 !== strpos( $name, self::PREFIX ) && 0 !== strpos( $name, self::HEADER_FOOTER_PREFIX ) && ! in_array( $name, self::EXTRA, true ) ) {
				continue;
			}
			$class = get_class( $instance );
			try {
				$file = ( new ReflectionClass( $class ) )->getFileName();
			} catch ( ReflectionException $e ) {
				$file = '';
			}
			if ( $file ) {
				$out[ $name ] = array(
					'class' => $class,
					'file'  => $file,
				);
			}
		}

		// Cache only a filled list: asked too early, Elementor may not have registered widgets yet.
		if ( $out ) {
			$cache = $out;
		}
		return $out;
	}
}
