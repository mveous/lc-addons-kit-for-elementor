<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared helpers for the page read/edit abilities.
 *
 * @since 0.10.0
 */
abstract class LCAKE_Mcp_Page_Ability extends LCAKE_Mcp_Ability {

	/**
	 * Loads a document and its tree after checking the current user may edit it.
	 *
	 * @param int $post_id
	 * @return array|WP_Error [ document, tree ]
	 */
	protected function load( $post_id ) {
		$post_id = (int) $post_id;

		if ( $post_id <= 0 ) {
			return $this->bad_request( __( 'post_id is required.', 'lc-addons-kit-for-elementor' ) );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'lcake_forbidden', __( 'You do not have permission to edit this post.', 'lc-addons-kit-for-elementor' ), array( 'status' => 403 ) );
		}

		$document = $this->resolve_document( $post_id );
		if ( is_wp_error( $document ) ) {
			return $document;
		}

		$tree = $document->get_elements_data();

		return array( $document, is_array( $tree ) ? $tree : array() );
	}

	/**
	 * @param \Elementor\Core\Base\Document $document
	 * @param array                         $tree
	 * @return true|WP_Error
	 */
	protected function save( $document, array $tree ) {
		if ( ! $document->save( array( 'elements' => $tree ) ) ) {
			return new WP_Error( 'lcake_save_failed', __( 'Failed to save the document.', 'lc-addons-kit-for-elementor' ), array( 'status' => 500 ) );
		}

		return true;
	}

	/**
	 * @return array
	 */
	protected function mutating_annotations( $destructive ) {
		return array(
			'readonly'    => false,
			'idempotent'  => false,
			'destructive' => (bool) $destructive,
		);
	}

	/**
	 * Per-post permission is re-checked in execute(); this only gates discovery.
	 */
	public function check_permission() {
		return current_user_can( 'edit_posts' );
	}
}

/**
 * list-pages: find pages/posts and whether they are built with Elementor.
 */
class LCAKE_Mcp_List_Pages_Ability extends LCAKE_Mcp_Page_Ability {

	protected function get_slug() {
		return 'list-pages';
	}

	protected function get_label() {
		return __( 'List Pages', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Lists pages (or another post type) with id, title, status, whether Elementor builds it, and the edit/view links. Use it to find the post_id of an existing page before get-page-tree or editing. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'post_type' => array( 'type' => 'string', 'default' => 'page', 'description' => 'Post type slug, e.g. page, post.' ),
				'search'    => array( 'type' => 'string', 'description' => 'Optional title/content search.' ),
				'status'    => array( 'type' => 'string', 'default' => 'any', 'description' => 'publish, draft, private, or any.' ),
				'limit'     => array( 'type' => 'integer', 'default' => 20, 'description' => 'Max results (1-100).' ),
			),
		);
	}

	protected function get_output_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'total' => array( 'type' => 'integer' ),
				'items' => array( 'type' => 'array' ),
			),
		);
	}

	public function execute( $input = array() ) {
		$input     = is_array( $input ) ? $input : array();
		$post_type = isset( $input['post_type'] ) ? sanitize_key( $input['post_type'] ) : 'page';
		$status    = isset( $input['status'] ) ? sanitize_key( $input['status'] ) : 'any';
		$limit     = isset( $input['limit'] ) ? max( 1, min( 100, (int) $input['limit'] ) ) : 20;

		if ( ! post_type_exists( $post_type ) ) {
			return $this->bad_request( __( 'Unknown post_type.', 'lc-addons-kit-for-elementor' ) );
		}

		$args = array(
			'post_type'      => $post_type,
			'post_status'    => $status,
			'posts_per_page' => $limit,
			'orderby'        => 'modified',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		);

		if ( ! empty( $input['search'] ) ) {
			$args['s'] = sanitize_text_field( $input['search'] );
		}

		$items = array();

		foreach ( get_posts( $args ) as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}

			$items[] = array(
				'post_id'      => $post->ID,
				'title'        => get_the_title( $post ),
				'status'       => $post->post_status,
				'is_elementor' => 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true ),
				'template'     => (string) get_post_meta( $post->ID, '_wp_page_template', true ),
				'modified'     => $post->post_modified_gmt,
				'edit_url'     => admin_url( 'post.php?post=' . $post->ID . '&action=elementor' ),
				'view_url'     => get_permalink( $post ),
			);
		}

		return array( 'total' => count( $items ), 'items' => $items );
	}
}

/**
 * get-page-tree: read an existing page's element tree.
 */
class LCAKE_Mcp_Get_Page_Tree_Ability extends LCAKE_Mcp_Page_Ability {

	protected function get_slug() {
		return 'get-page-tree';
	}

	protected function get_label() {
		return __( 'Get Page Tree', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Returns the structure of an existing Elementor page: every container and widget with its element_id, type, source (lc-addons-kit / elementor), a short preview of its text, and nested children. CALL THIS before editing an existing page; the element_ids it returns are what update-element, move-element, duplicate-element, delete-element and update-widget-settings need. Set include_settings true for full settings of one element (pass element_id) to inspect it. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'post_id' ),
			'properties' => array(
				'post_id'          => array( 'type' => 'integer' ),
				'element_id'       => array( 'type' => 'string', 'description' => 'Optional: return only this element and its children.' ),
				'include_settings' => array( 'type' => 'boolean', 'default' => false, 'description' => 'Include the full settings of the returned elements (large).' ),
				'max_depth'        => array( 'type' => 'integer', 'default' => 12 ),
			),
		);
	}

	protected function get_output_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'post_id'  => array( 'type' => 'integer' ),
				'title'    => array( 'type' => 'string' ),
				'status'   => array( 'type' => 'string' ),
				'count'    => array( 'type' => 'integer' ),
				'tree'     => array( 'type' => 'array' ),
				'edit_url' => array( 'type' => 'string' ),
			),
		);
	}

	/**
	 * @param array $node
	 * @param bool  $with_settings
	 * @param int   $depth
	 * @param int   $count
	 * @return array
	 */
	private function summarize( array $node, $with_settings, $depth, &$count ) {
		$count++;
		$settings = is_array( $node['settings'] ?? null ) ? $node['settings'] : array();
		$out      = array(
			'element_id' => (string) ( $node['id'] ?? '' ),
			'type'       => (string) ( $node['elType'] ?? '' ),
		);

		if ( ! empty( $node['widgetType'] ) ) {
			$out['widget_type'] = $node['widgetType'];
			$out['source']      = LCAKE_Mcp_Widget_Catalog::source( $node['widgetType'] ) ?? 'other';
		}

		$preview = array();
		foreach ( $settings as $key => $value ) {
			if ( count( $preview ) >= 3 ) {
				break;
			}
			if ( is_string( $value ) && '' !== trim( $value ) && 0 !== strpos( (string) $key, '_' ) && ! preg_match( '/color|background|align|size|style|type|unit/i', (string) $key ) ) {
				$text            = trim( wp_strip_all_tags( $value ) );
				$preview[ $key ] = mb_strlen( $text ) > 70 ? mb_substr( $text, 0, 70 ) . '...' : $text;
			}
		}
		if ( $preview ) {
			$out['preview'] = $preview;
		}

		if ( $with_settings ) {
			$out['settings'] = $settings;
		}

		$children = is_array( $node['elements'] ?? null ) ? $node['elements'] : array();
		if ( $children ) {
			if ( $depth > 0 ) {
				$out['children'] = array();
				foreach ( $children as $child ) {
					if ( is_array( $child ) ) {
						$out['children'][] = $this->summarize( $child, $with_settings, $depth - 1, $count );
					}
				}
			} else {
				$out['children_truncated'] = count( $children );
			}
		}

		return $out;
	}

	public function execute( $input = array() ) {
		$input  = is_array( $input ) ? $input : array();
		$loaded = $this->load( $input['post_id'] ?? 0 );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		list( $document, $tree ) = $loaded;

		$with  = ! empty( $input['include_settings'] );
		$depth = isset( $input['max_depth'] ) ? max( 0, min( 30, (int) $input['max_depth'] ) ) : 12;
		$roots = $tree;

		if ( ! empty( $input['element_id'] ) ) {
			$node = LCAKE_Mcp_Tree_Utils::find_node( $tree, sanitize_text_field( $input['element_id'] ) );
			if ( null === $node ) {
				return new WP_Error( 'lcake_not_found', __( 'element_id was not found in this document.', 'lc-addons-kit-for-elementor' ), array( 'status' => 404 ) );
			}
			$roots = array( $node );
		}

		$count = 0;
		$out   = array();
		foreach ( $roots as $node ) {
			if ( is_array( $node ) ) {
				$out[] = $this->summarize( $node, $with, $depth, $count );
			}
		}

		$post = get_post( $document->get_main_id() );

		return array(
			'post_id'  => (int) $document->get_main_id(),
			'title'    => $post ? get_the_title( $post ) : '',
			'status'   => $post ? $post->post_status : '',
			'count'    => $count,
			'tree'     => $out,
			'edit_url' => $document->get_edit_url(),
		);
	}
}

/**
 * validate-elementor-tree: structural + settings check without saving.
 */
class LCAKE_Mcp_Validate_Tree_Ability extends LCAKE_Mcp_Page_Ability {

	protected function get_slug() {
		return 'validate-elementor-tree';
	}

	protected function get_label() {
		return __( 'Validate Elementor Tree', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Checks a page\'s saved Elementor structure without changing it: duplicate or missing ids, unknown or unregistered widget types, settings keys that are not real controls of the widget, empty containers, HTML-widget usage, and multiple h1 headings. Returns errors (must fix), warnings (should review) and a summary of how many LC Addons Kit vs Elementor widgets are used. Run it after building or editing. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'post_id'  => array( 'type' => 'integer', 'description' => 'Validate this saved page.' ),
				'elements' => array( 'type' => 'array', 'description' => 'Or validate this proposed element tree (nothing is saved).' ),
			),
		);
	}

	protected function get_output_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'valid'    => array( 'type' => 'boolean' ),
				'errors'   => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				'warnings' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				'summary'  => array( 'type' => 'object' ),
			),
		);
	}

	private function strip_responsive( $key ) {
		return preg_replace( '/_(tablet|mobile|laptop|widescreen|tablet_extra|mobile_extra)$/', '', $key );
	}

	public function execute( $input = array() ) {
		$input = is_array( $input ) ? $input : array();

		if ( isset( $input['elements'] ) && is_array( $input['elements'] ) ) {
			return $this->validate_tree( $input['elements'] );
		}

		$loaded = $this->load( $input['post_id'] ?? 0 );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		list( , $tree ) = $loaded;

		return $this->validate_tree( $tree );
	}

	/**
	 * @param array $tree
	 * @return array
	 */
	public function validate_tree( array $tree ) {
		$live     = \Elementor\Plugin::$instance->widgets_manager->get_widget_types();
		$errors   = array();
		$warnings = array();
		$seen     = array();
		$stats    = array( 'containers' => 0, 'lc_widgets' => 0, 'elementor_widgets' => 0, 'other_widgets' => 0, 'html_widgets' => 0, 'h1' => 0 );
		$cache    = array();

		$walk = function ( array $nodes ) use ( &$walk, &$errors, &$warnings, &$seen, &$stats, &$cache, $live ) {
			foreach ( $nodes as $node ) {
				if ( ! is_array( $node ) ) {
					$errors[] = 'Non-array element found in the tree.';
					continue;
				}

				$id = (string) ( $node['id'] ?? '' );
				if ( '' === $id ) {
					$errors[] = 'An element has no id.';
				} elseif ( isset( $seen[ $id ] ) ) {
					$errors[] = sprintf( 'Duplicate element id "%s".', $id );
				}
				$seen[ $id ] = true;

				$el_type  = $node['elType'] ?? '';
				$children = is_array( $node['elements'] ?? null ) ? $node['elements'] : array();

				if ( 'widget' === $el_type ) {
					$type = (string) ( $node['widgetType'] ?? '' );

					if ( '' === $type || ! isset( $live[ $type ] ) ) {
						$errors[] = sprintf( 'Element %s uses widget type "%s", which is not registered (plugin inactive or widget disabled).', $id, $type );
					} else {
						$source = LCAKE_Mcp_Widget_Catalog::source( $type );
						if ( 'lc-addons-kit' === $source ) {
							$stats['lc_widgets']++;
						} elseif ( 'elementor' === $source ) {
							$stats['elementor_widgets']++;
						} else {
							$stats['other_widgets']++;
						}

						if ( 'html' === $type ) {
							$stats['html_widgets']++;
							$warnings[] = sprintf( 'Element %s is an HTML widget. Prefer a real LC Addons Kit or Elementor widget so it stays editable.', $id );
						}

						if ( 'heading' === $type && 'h1' === ( $node['settings']['header_size'] ?? '' ) ) {
							$stats['h1']++;
						}

						if ( ! isset( $cache[ $type ] ) ) {
							$controls        = $live[ $type ]->get_controls();
							$cache[ $type ] = is_array( $controls ) ? $controls : array();
						}

						$unknown = array();
						foreach ( (array) ( $node['settings'] ?? array() ) as $key => $value ) {
							$key = (string) $key;
							if ( 0 === strpos( $key, '__' ) ) {
								continue;
							}
							if ( ! isset( $cache[ $type ][ $key ] ) && ! isset( $cache[ $type ][ $this->strip_responsive( $key ) ] ) ) {
								$unknown[] = $key;
							}
						}
						if ( $unknown ) {
							$warnings[] = sprintf( 'Element %s (%s) has settings that are not controls of this widget: %s.', $id, $type, implode( ', ', array_slice( $unknown, 0, 8 ) ) );
						}
					}

					if ( $children ) {
						$errors[] = sprintf( 'Widget %s has child elements; widgets cannot contain elements.', $id );
					}
				} elseif ( in_array( $el_type, array( 'container', 'section', 'column' ), true ) ) {
					$stats['containers']++;
					if ( empty( $children ) ) {
						$warnings[] = sprintf( 'Container %s is empty.', $id );
					}
					$walk( $children );
				} else {
					$errors[] = sprintf( 'Element %s has unknown elType "%s".', $id, $el_type );
				}
			}
		};

		$walk( $tree );

		if ( $stats['h1'] > 1 ) {
			$warnings[] = sprintf( 'The page has %d h1 headings; use one h1 and h2 for section titles.', $stats['h1'] );
		}
		if ( empty( $tree ) ) {
			$warnings[] = 'The page has no elements yet.';
		}

		return array(
			'valid'    => empty( $errors ),
			'errors'   => $errors,
			'warnings' => $warnings,
			'summary'  => $stats,
		);
	}
}

/**
 * preview-page: links to look at a page without publishing.
 */
class LCAKE_Mcp_Preview_Page_Ability extends LCAKE_Mcp_Page_Ability {

	protected function get_slug() {
		return 'preview-page';
	}

	protected function get_label() {
		return __( 'Preview Page', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Returns the links for reviewing a page before it is published: the Elementor editor link, the draft preview link, the public link and the current status. Read-only; it never publishes.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'post_id' ),
			'properties' => array( 'post_id' => array( 'type' => 'integer' ) ),
		);
	}

	protected function get_output_schema() {
		return array( 'type' => 'object' );
	}

	public function execute( $input = array() ) {
		$input  = is_array( $input ) ? $input : array();
		$loaded = $this->load( $input['post_id'] ?? 0 );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		list( $document ) = $loaded;

		$post_id = (int) $document->get_main_id();
		$post    = get_post( $post_id );

		return array(
			'post_id'     => $post_id,
			'title'       => get_the_title( $post ),
			'status'      => $post->post_status,
			'edit_url'    => $document->get_edit_url(),
			'preview_url' => get_preview_post_link( $post ),
			'view_url'    => get_permalink( $post ),
			'published'   => 'publish' === $post->post_status,
			'note'        => 'publish' === $post->post_status ? 'This page is live.' : 'This page is not public. The site owner publishes it from the Elementor editor.',
		);
	}
}

/**
 * Base for tree mutations that take post_id + element_id.
 */
abstract class LCAKE_Mcp_Element_Mutation_Ability extends LCAKE_Mcp_Page_Ability {

	protected function get_output_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'status'     => array( 'type' => 'string' ),
				'post_id'    => array( 'type' => 'integer' ),
				'element_id' => array( 'type' => 'string' ),
				'edit_url'   => array( 'type' => 'string' ),
			),
		);
	}

	protected function result( $document, $element_id, array $extra = array() ) {
		return array_merge(
			array(
				'status'     => 'success',
				'post_id'    => (int) $document->get_main_id(),
				'element_id' => $element_id,
				'edit_url'   => $document->get_edit_url(),
			),
			$extra
		);
	}

	protected function not_found() {
		return new WP_Error( 'lcake_not_found', __( 'element_id was not found in this document.', 'lc-addons-kit-for-elementor' ), array( 'status' => 404 ) );
	}
}

/**
 * delete-element
 */
class LCAKE_Mcp_Delete_Element_Ability extends LCAKE_Mcp_Element_Mutation_Ability {

	protected function get_slug() {
		return 'delete-element';
	}

	protected function get_label() {
		return __( 'Delete Element', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Removes one element (a widget, or a container with everything inside it) from an Elementor page by element_id. Destructive; Elementor keeps a revision so the owner can restore. Confirm with the user before deleting a container that has content. Get element_ids from get-page-tree.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'post_id', 'element_id' ),
			'properties' => array(
				'post_id'    => array( 'type' => 'integer' ),
				'element_id' => array( 'type' => 'string' ),
			),
		);
	}

	protected function get_annotations() {
		return $this->mutating_annotations( true );
	}

	public function execute( $input = array() ) {
		$input  = is_array( $input ) ? $input : array();
		$loaded = $this->load( $input['post_id'] ?? 0 );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		list( $document, $tree ) = $loaded;

		$id      = sanitize_text_field( $input['element_id'] ?? '' );
		$removed = LCAKE_Mcp_Tree_Utils::remove_node( $tree, $id );
		if ( null === $removed ) {
			return $this->not_found();
		}

		$saved = $this->save( $document, $tree );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		$count = 1;
		$walk  = function ( array $nodes ) use ( &$walk, &$count ) {
			foreach ( $nodes as $n ) {
				if ( is_array( $n ) && ! empty( $n['elements'] ) ) {
					$count += count( $n['elements'] );
					$walk( $n['elements'] );
				}
			}
		};
		$walk( array( $removed ) );

		return $this->result( $document, $id, array( 'removed_elements' => $count ) );
	}
}

/**
 * duplicate-element
 */
class LCAKE_Mcp_Duplicate_Element_Ability extends LCAKE_Mcp_Element_Mutation_Ability {

	protected function get_slug() {
		return 'duplicate-element';
	}

	protected function get_label() {
		return __( 'Duplicate Element', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Copies an element (with all children, new unique ids) and places the copy right after the original. Returns the new element_id. Useful for repeating a card, a section or a row, then changing the copy with update-widget-settings.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'post_id', 'element_id' ),
			'properties' => array(
				'post_id'    => array( 'type' => 'integer' ),
				'element_id' => array( 'type' => 'string' ),
			),
		);
	}

	protected function get_annotations() {
		return $this->mutating_annotations( false );
	}

	public function execute( $input = array() ) {
		$input  = is_array( $input ) ? $input : array();
		$loaded = $this->load( $input['post_id'] ?? 0 );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		list( $document, $tree ) = $loaded;

		$id   = sanitize_text_field( $input['element_id'] ?? '' );
		$node = LCAKE_Mcp_Tree_Utils::find_node( $tree, $id );
		$loc  = LCAKE_Mcp_Tree_Utils::locate( $tree, $id );
		if ( null === $node || null === $loc ) {
			return $this->not_found();
		}

		$copy = LCAKE_Mcp_Tree_Utils::clone_with_new_ids( $node, $tree );
		LCAKE_Mcp_Tree_Utils::insert_node( $tree, $loc[0], $copy, $loc[1] + 1 );

		$saved = $this->save( $document, $tree );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return $this->result( $document, $copy['id'], array( 'duplicated_from' => $id ) );
	}
}

/**
 * move-element
 */
class LCAKE_Mcp_Move_Element_Ability extends LCAKE_Mcp_Element_Mutation_Ability {

	protected function get_slug() {
		return 'move-element';
	}

	protected function get_label() {
		return __( 'Move Element', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Moves an element to a new position: into another container (parent_id, or "document" for top level) at index (omit to append). Use it to reorder sections ("put testimonials before pricing"). A container cannot be moved inside itself.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'post_id', 'element_id', 'parent_id' ),
			'properties' => array(
				'post_id'    => array( 'type' => 'integer' ),
				'element_id' => array( 'type' => 'string' ),
				'parent_id'  => array( 'type' => 'string', 'description' => 'Target container id, or "document".' ),
				'index'      => array( 'type' => array( 'integer', 'null' ), 'description' => 'Position in the parent; omit to append.' ),
			),
		);
	}

	protected function get_annotations() {
		return $this->mutating_annotations( false );
	}

	public function execute( $input = array() ) {
		$input  = is_array( $input ) ? $input : array();
		$loaded = $this->load( $input['post_id'] ?? 0 );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		list( $document, $tree ) = $loaded;

		$id     = sanitize_text_field( $input['element_id'] ?? '' );
		$parent = sanitize_text_field( $input['parent_id'] ?? '' );
		$index  = isset( $input['index'] ) && null !== $input['index'] ? (int) $input['index'] : null;
		$node   = LCAKE_Mcp_Tree_Utils::find_node( $tree, $id );

		if ( null === $node ) {
			return $this->not_found();
		}

		if ( $parent === $id || ( LCAKE_Mcp_Tree_Utils::ROOT_PARENT_ID !== $parent && null !== LCAKE_Mcp_Tree_Utils::find_node( array( $node ), $parent ) ) ) {
			return $this->bad_request( __( 'An element cannot be moved inside itself.', 'lc-addons-kit-for-elementor' ) );
		}

		if ( LCAKE_Mcp_Tree_Utils::ROOT_PARENT_ID !== $parent ) {
			$target = LCAKE_Mcp_Tree_Utils::find_node( $tree, $parent );
			if ( null === $target ) {
				return new WP_Error( 'lcake_not_found', __( 'parent_id was not found in this document.', 'lc-addons-kit-for-elementor' ), array( 'status' => 404 ) );
			}
			if ( 'widget' === ( $target['elType'] ?? '' ) ) {
				return $this->bad_request( __( 'parent_id is a widget; widgets cannot contain elements.', 'lc-addons-kit-for-elementor' ) );
			}
		}

		// Adjust the index when moving later within the same parent.
		$from = LCAKE_Mcp_Tree_Utils::locate( $tree, $id );
		LCAKE_Mcp_Tree_Utils::remove_node( $tree, $id );
		if ( null !== $index && $from && $from[0] === $parent && $from[1] < $index ) {
			$index--;
		}
		LCAKE_Mcp_Tree_Utils::insert_node( $tree, $parent, $node, $index );

		$saved = $this->save( $document, $tree );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return $this->result( $document, $id, array( 'parent_id' => $parent ) );
	}
}

/**
 * update-element: change settings of a container (widgets keep using
 * update-widget-settings, which validates against the widget's controls).
 */
class LCAKE_Mcp_Update_Element_Ability extends LCAKE_Mcp_Element_Mutation_Ability {

	/** Container setting keys that are safe to write. */
	const ALLOWED_PATTERN = '/^(background_|flex_|boxed_width|content_width|min_height|padding|margin|border_|box_shadow|overflow|_element_id|_css_classes|html_tag|z_index|_z_index|css_filters_)/';

	protected function get_slug() {
		return 'update-element';
	}

	protected function get_label() {
		return __( 'Update Container Settings', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Changes settings of an existing CONTAINER (background, padding, gap, direction, min height, border, css id/classes). Keys follow Elementor container controls, e.g. background_background "classic", background_color "#0f172a", padding {"top":"60","right":"20","bottom":"60","left":"20","unit":"px","isLinked":false}, flex_direction "row". Null removes a key. For widgets use update-widget-settings instead.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'post_id', 'element_id', 'settings' ),
			'properties' => array(
				'post_id'    => array( 'type' => 'integer' ),
				'element_id' => array( 'type' => 'string' ),
				'settings'   => array( 'type' => 'object' ),
			),
		);
	}

	protected function get_annotations() {
		return $this->mutating_annotations( true );
	}

	public function execute( $input = array() ) {
		$input  = is_array( $input ) ? $input : array();
		$loaded = $this->load( $input['post_id'] ?? 0 );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		list( $document, $tree ) = $loaded;

		$id   = sanitize_text_field( $input['element_id'] ?? '' );
		$node = LCAKE_Mcp_Tree_Utils::find_node( $tree, $id );
		if ( null === $node ) {
			return $this->not_found();
		}
		if ( 'container' !== ( $node['elType'] ?? '' ) ) {
			return $this->bad_request( __( 'update-element only changes containers. Use update-widget-settings for widgets.', 'lc-addons-kit-for-elementor' ) );
		}

		$raw = is_array( $input['settings'] ?? null ) ? $input['settings'] : array();
		if ( empty( $raw ) ) {
			return $this->bad_request( __( 'settings must include at least one key.', 'lc-addons-kit-for-elementor' ) );
		}

		$merged  = is_array( $node['settings'] ?? null ) ? $node['settings'] : array();
		$dropped = array();
		$applied = 0;

		foreach ( $raw as $key => $value ) {
			$base = preg_replace( '/_(tablet|mobile|laptop|widescreen|tablet_extra|mobile_extra)$/', '', (string) $key );
			if ( ! is_string( $key ) || ! preg_match( self::ALLOWED_PATTERN, $base ) ) {
				$dropped[] = (string) $key;
				continue;
			}
			if ( null === $value ) {
				unset( $merged[ $key ] );
			} else {
				$merged[ $key ] = is_string( $value ) ? sanitize_text_field( $value ) : $value;
			}
			$applied++;
		}

		if ( 0 === $applied ) {
			return $this->bad_request( __( 'None of the given keys are supported container settings.', 'lc-addons-kit-for-elementor' ) );
		}

		LCAKE_Mcp_Tree_Utils::set_node_settings( $tree, $id, $merged );

		$saved = $this->save( $document, $tree );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return $this->result( $document, $id, $dropped ? array( 'warnings' => array( 'Ignored unsupported keys: ' . implode( ', ', $dropped ) ) ) : array() );
	}
}
