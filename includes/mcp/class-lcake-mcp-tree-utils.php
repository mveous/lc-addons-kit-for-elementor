<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Recursive helpers for reading and mutating a classic Elementor document's
 * element tree (the array returned by Document::get_elements_data() /
 * accepted by Document::save(['elements' => $tree])).
 *
 * @since 0.9.0
 */
class LCAKE_Mcp_Tree_Utils {

	/**
	 * Sentinel parent_id meaning "the document root", matching Elementor
	 * core's own build-composition convention.
	 */
	const ROOT_PARENT_ID = 'document';

	/**
	 * Finds a node anywhere in the tree by id.
	 *
	 * @param array  $tree
	 * @param string $id
	 * @return array|null
	 */
	public static function find_node( array $tree, $id ) {
		foreach ( $tree as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}

			if ( ( $node['id'] ?? null ) === $id ) {
				return $node;
			}

			if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
				$found = self::find_node( $node['elements'], $id );
				if ( null !== $found ) {
					return $found;
				}
			}
		}

		return null;
	}

	/**
	 * Inserts $new_node under $parent_id (or at the document root, when
	 * $parent_id is self::ROOT_PARENT_ID), at $index (append when null).
	 *
	 * @param array       $tree      Passed by reference; mutated in place.
	 * @param string      $parent_id
	 * @param array       $new_node
	 * @param int|null    $index
	 * @return bool True if inserted, false if $parent_id wasn't found.
	 */
	public static function insert_node( array &$tree, $parent_id, array $new_node, $index = null ) {
		if ( self::ROOT_PARENT_ID === $parent_id ) {
			self::splice_in( $tree, $new_node, $index );
			return true;
		}

		foreach ( $tree as &$node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}

			if ( ( $node['id'] ?? null ) === $parent_id ) {
				if ( ! isset( $node['elements'] ) || ! is_array( $node['elements'] ) ) {
					$node['elements'] = array();
				}

				self::splice_in( $node['elements'], $new_node, $index );

				return true;
			}

			if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
				if ( self::insert_node( $node['elements'], $parent_id, $new_node, $index ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Overwrites a node's 'settings' by id.
	 *
	 * @param array  $tree     Passed by reference; mutated in place.
	 * @param string $id
	 * @param array  $settings
	 * @return bool True if found and set, false otherwise.
	 */
	public static function set_node_settings( array &$tree, $id, array $settings ) {
		foreach ( $tree as &$node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}

			if ( ( $node['id'] ?? null ) === $id ) {
				$node['settings'] = $settings;
				return true;
			}

			if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
				if ( self::set_node_settings( $node['elements'], $id, $settings ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Generates an element id that doesn't collide with any id already in
	 * the tree. Matches Elementor's own classic-element id shape (7 lowercase
	 * hex characters).
	 *
	 * @param array $tree
	 * @return string
	 */
	public static function generate_element_id( array $tree ) {
		$existing = array_flip( self::collect_ids( $tree ) );

		do {
			$id = substr( bin2hex( random_bytes( 4 ) ), 0, 7 );
		} while ( isset( $existing[ $id ] ) );

		return $id;
	}

	/**
	 * Removes a node by id and returns it (null when not found).
	 *
	 * @param array  $tree Passed by reference; mutated in place.
	 * @param string $id
	 * @return array|null
	 */
	public static function remove_node( array &$tree, $id ) {
		foreach ( $tree as $i => &$node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}

			if ( ( $node['id'] ?? null ) === $id ) {
				$removed = $node;
				unset( $tree[ $i ] );
				$tree = array_values( $tree );
				return $removed;
			}

			if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
				$removed = self::remove_node( $node['elements'], $id );
				if ( null !== $removed ) {
					return $removed;
				}
			}
		}

		return null;
	}

	/**
	 * Deep-copies a node, giving it and every descendant a fresh unique id.
	 *
	 * @param array $node
	 * @param array $tree Existing tree (ids to avoid).
	 * @return array
	 */
	public static function clone_with_new_ids( array $node, array $tree ) {
		$used = array_flip( self::collect_ids( $tree ) );

		return self::reid( $node, $used );
	}

	/**
	 * @param array $node
	 * @param array $used Passed by reference: id => index map of taken ids.
	 * @return array
	 */
	private static function reid( array $node, array &$used ) {
		do {
			$id = substr( bin2hex( random_bytes( 4 ) ), 0, 7 );
		} while ( isset( $used[ $id ] ) );

		$used[ $id ] = true;
		$node['id']  = $id;

		if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
			foreach ( $node['elements'] as $i => $child ) {
				if ( is_array( $child ) ) {
					$node['elements'][ $i ] = self::reid( $child, $used );
				}
			}
		}

		return $node;
	}

	/**
	 * Position of a node among its siblings plus its parent id.
	 *
	 * @param array  $tree
	 * @param string $id
	 * @param string $parent
	 * @return array|null [ parent_id, index ]
	 */
	public static function locate( array $tree, $id, $parent = self::ROOT_PARENT_ID ) {
		foreach ( array_values( $tree ) as $i => $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}

			if ( ( $node['id'] ?? null ) === $id ) {
				return array( $parent, $i );
			}

			if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
				$found = self::locate( $node['elements'], $id, (string) ( $node['id'] ?? '' ) );
				if ( null !== $found ) {
					return $found;
				}
			}
		}

		return null;
	}

	/**
	 * @param array $tree
	 * @return string[]
	 */
	private static function collect_ids( array $tree ) {
		$ids = array();

		foreach ( $tree as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}

			if ( isset( $node['id'] ) ) {
				$ids[] = $node['id'];
			}

			if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
				$ids = array_merge( $ids, self::collect_ids( $node['elements'] ) );
			}
		}

		return $ids;
	}

	/**
	 * @param array    $children Passed by reference; mutated in place.
	 * @param array    $new_node
	 * @param int|null $index
	 */
	private static function splice_in( array &$children, array $new_node, $index ) {
		if ( null === $index || $index < 0 || $index > count( $children ) ) {
			$children[] = $new_node;
			return;
		}

		array_splice( $children, $index, 0, array( $new_node ) );
	}
}
