<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Statically scans a widget's own PHP source file to find which control ids
 * it declares under its Content tab.
 *
 * This exists because, on this install, Elementor's runtime `get_controls()`
 * normalizes every control's `tab` field to "content" regardless of what the
 * widget actually declared (confirmed against lcake-kit-heading: its own
 * `_section_style` section is registered with `tab => TAB_STYLE` in source,
 * but reports `tab => 'content'` at runtime) — almost certainly because the
 * unified "Editor One" panel on this site no longer distinguishes
 * Content/Style/Advanced tabs at the data layer. `get_controls()['tab']` is
 * therefore unusable for this purpose; the widget's own source is not.
 *
 * Reading source instead of runtime state also sidesteps the ~200 common
 * controls (Advanced tab, Motion Effects, Sticky, our own Popup Trigger
 * extension, ...) that Elementor/Pro/this plugin inject into every widget —
 * none of those calls exist in the widget's own file, so they're never seen.
 *
 * @since 0.8.0
 */
class LCAKE_Mcp_Source_Scanner {

	const TAB_CONTENT_MARKER = 'TAB_CONTENT';

	const NON_CONTENT_TAB_MARKERS = array( 'TAB_STYLE', 'TAB_ADVANCED', 'TAB_RESPONSIVE', 'TAB_LAYOUT', 'TAB_SETTINGS' );

	const SECTION_START = 'start_controls_section';
	const SECTION_END   = 'end_controls_section';
	const CONTROL_CALLS = array( 'add_control', 'add_responsive_control' );

	/**
	 * @var array<string, string[]>
	 */
	private static $cache = array();

	/**
	 * @var array<string, string[]>
	 */
	private static $section_cache = array();

	/**
	 * Ids of the Content-tab sections the widget's own file declares. Widgets that
	 * add controls through a shared engine helper (for example
	 * LCAKE_Pro_Toggle_Engine::add_controls) declare no add_control() call in
	 * their own file, so their controls are found through these sections instead.
	 *
	 * @param string $file
	 * @return string[]
	 */
	public static function get_content_section_ids( $file ) {
		return self::get_section_ids( $file, 'content' );
	}

	/**
	 * Ids of the Style/Advanced-tab sections the widget's own file declares.
	 *
	 * @param string $file
	 * @return string[]
	 */
	public static function get_style_section_ids( $file ) {
		return self::get_section_ids( $file, 'non-content' );
	}

	/**
	 * @param string $file
	 * @param string $which 'content' or 'non-content'.
	 * @return string[]
	 */
	private static function get_section_ids( $file, $which ) {
		$key = $file . '|' . $which;
		if ( isset( self::$section_cache[ $key ] ) ) {
			return self::$section_cache[ $key ];
		}

		$out    = array();
		$source = ( '' !== (string) $file && is_readable( $file ) ) ? file_get_contents( $file ) : false;

		if ( false !== $source ) {
			$tokens = token_get_all( $source );
			foreach ( $tokens as $i => $token ) {
				if ( is_array( $token ) && T_STRING === $token[0] && self::SECTION_START === $token[1] ) {
					$end = self::find_matching_paren_end( $tokens, $i );
					$id  = self::extract_first_string_arg( $tokens, $i );
					if ( null !== $id && $which === self::extract_tab( $tokens, $i, $end ) ) {
						$out[] = $id;
					}
				}
			}
		}

		self::$section_cache[ $key ] = $out;

		return $out;
	}

	/**
	 * Returns the set of control ids this widget's own source file declares
	 * inside a Content-tab section (defaulting to Content when a section
	 * omits 'tab', matching Elementor's own default).
	 *
	 * @param string $file Absolute path to the widget's PHP file.
	 * @return string[]
	 */
	public static function get_content_control_ids( $file ) {
		if ( isset( self::$cache[ $file ] ) ) {
			return self::$cache[ $file ];
		}

		$ids                = self::scan( (string) $file );
		self::$cache[ $file ] = $ids;

		return $ids;
	}

	/**
	 * @param string $file
	 * @return string[]
	 */
	private static function scan( $file ) {
		if ( '' === $file || ! is_readable( $file ) ) {
			return array();
		}

		$source = file_get_contents( $file );
		if ( false === $source ) {
			return array();
		}

		$tokens = token_get_all( $source );
		$count  = count( $tokens );
		$ids    = array();

		// Default to 'content': a section with no explicit 'tab' arg is
		// Content per Elementor's own default, and scanning starts outside
		// any section call, which behaves the same as being in one until
		// the file proves otherwise.
		$current_tab = 'content';

		for ( $i = 0; $i < $count; $i++ ) {
			$token = $tokens[ $i ];

			if ( ! is_array( $token ) || T_STRING !== $token[0] ) {
				continue;
			}

			$name = $token[1];

			if ( self::SECTION_START === $name ) {
				$args_end    = self::find_matching_paren_end( $tokens, $i );
				$current_tab = self::extract_tab( $tokens, $i, $args_end );
				$i           = $args_end;
				continue;
			}

			if ( self::SECTION_END === $name ) {
				$current_tab = 'content';
				continue;
			}

			if ( in_array( $name, self::CONTROL_CALLS, true ) && 'content' === $current_tab ) {
				$id = self::extract_first_string_arg( $tokens, $i );
				if ( null !== $id ) {
					$ids[ $id ] = true;
				}
			}
		}

		return array_keys( $ids );
	}

	/**
	 * Finds the index of the ')' that closes the '(' following $call_index,
	 * respecting nested parens.
	 *
	 * @param array $tokens
	 * @param int   $call_index Index of the T_STRING function-name token.
	 * @return int Index of the matching ')', or the last token index if unmatched.
	 */
	private static function find_matching_paren_end( array $tokens, $call_index ) {
		$count = count( $tokens );
		$i     = $call_index + 1;

		while ( $i < $count && '(' !== self::token_text( $tokens[ $i ] ) ) {
			++$i;
		}

		$depth = 0;
		for ( ; $i < $count; $i++ ) {
			$text = self::token_text( $tokens[ $i ] );

			if ( '(' === $text ) {
				++$depth;
			} elseif ( ')' === $text ) {
				--$depth;
				if ( 0 === $depth ) {
					return $i;
				}
			}
		}

		return $count - 1;
	}

	/**
	 * Looks for an explicit TAB_* marker inside a start_controls_section()
	 * call's argument tokens.
	 *
	 * @param array $tokens
	 * @param int   $start_index Index of the 'start_controls_section' token.
	 * @param int   $end_index   Index of its call's matching ')'.
	 * @return string 'content' or 'non-content'.
	 */
	private static function extract_tab( array $tokens, $start_index, $end_index ) {
		for ( $i = $start_index + 1; $i < $end_index; $i++ ) {
			if ( ! is_array( $tokens[ $i ] ) || T_STRING !== $tokens[ $i ][0] ) {
				continue;
			}

			$name = $tokens[ $i ][1];

			if ( self::TAB_CONTENT_MARKER === $name ) {
				return 'content';
			}

			if ( in_array( $name, self::NON_CONTENT_TAB_MARKERS, true ) ) {
				return 'non-content';
			}
		}

		return 'content';
	}

	/**
	 * Extracts a call's first argument as a plain string, if it is one.
	 *
	 * @param array $tokens
	 * @param int   $call_index Index of the T_STRING function-name token.
	 * @return string|null
	 */
	private static function extract_first_string_arg( array $tokens, $call_index ) {
		$count = count( $tokens );
		$i     = $call_index + 1;

		while ( $i < $count && '(' !== self::token_text( $tokens[ $i ] ) ) {
			++$i;
		}
		++$i;

		while ( $i < $count && is_array( $tokens[ $i ] ) && T_WHITESPACE === $tokens[ $i ][0] ) {
			++$i;
		}

		if ( $i >= $count || ! is_array( $tokens[ $i ] ) || T_CONSTANT_ENCAPSED_STRING !== $tokens[ $i ][0] ) {
			return null;
		}

		return trim( $tokens[ $i ][1], "'\"" );
	}

	/**
	 * @param array|string $token A token_get_all() entry.
	 * @return string
	 */
	private static function token_text( $token ) {
		return is_array( $token ) ? $token[1] : $token;
	}
}
