<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * get-page: page metadata plus a short structure summary.
 */
class LCAKE_Mcp_Get_Page_Ability extends LCAKE_Mcp_Page_Ability {

	protected function get_slug() {
		return 'get-page';
	}

	protected function get_label() {
		return __( 'Get Page', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Page details: title, slug, status, template, parent, featured image, SEO fields, links, and counts of sections and widgets. Use get-page-tree for the structure. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array( 'post_id' => array( 'type' => 'integer' ) ) );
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
		list( $document, $tree ) = $loaded;
		$post = get_post( $document->get_main_id() );

		$widgets = 0;
		$walk    = function ( array $nodes ) use ( &$walk, &$widgets ) {
			foreach ( $nodes as $n ) {
				if ( is_array( $n ) ) {
					if ( 'widget' === ( $n['elType'] ?? '' ) ) {
						$widgets++;
					}
					$walk( (array) ( $n['elements'] ?? array() ) );
				}
			}
		};
		$walk( $tree );

		$out = array(
			'post_id'        => $post->ID,
			'post_type'      => $post->post_type,
			'title'          => get_the_title( $post ),
			'slug'           => $post->post_name,
			'status'         => $post->post_status,
			'template'       => (string) get_post_meta( $post->ID, '_wp_page_template', true ),
			'parent'         => (int) $post->post_parent,
			'is_front_page'  => (int) get_option( 'page_on_front' ) === $post->ID,
			'featured_image' => (int) get_post_thumbnail_id( $post->ID ),
			'sections'       => count( $tree ),
			'widgets'        => $widgets,
			'modified'       => $post->post_modified_gmt,
			'edit_url'       => $document->get_edit_url(),
			'view_url'       => get_permalink( $post ),
		);

		$seo = LCAKE_Mcp_Post_Ability::seo_keys();
		if ( $seo ) {
			$out['seo'] = array(
				'plugin'      => $seo['plugin'],
				'title'       => (string) get_post_meta( $post->ID, $seo['title'], true ),
				'description' => (string) get_post_meta( $post->ID, $seo['description'], true ),
			);
		}

		return $out;
	}
}

/**
 * update-page: title, slug, template, parent, SEO.
 */
class LCAKE_Mcp_Update_Page_Ability extends LCAKE_Mcp_Element_Mutation_Ability {

	protected function get_slug() {
		return 'update-page';
	}

	protected function get_label() {
		return __( 'Update Page', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Changes page-level fields: title, slug, template (elementor_header_footer / elementor_canvas / default), status, parent page, SEO title/description, featured image. Content is changed with the element tools. Publishing follows the same rules as create-page (the owner must allow it and confirm_publish is needed after the user approved).', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'post_id' ),
			'properties' => array(
				'post_id'           => array( 'type' => 'integer' ),
				'title'             => array( 'type' => 'string' ),
				'slug'              => array( 'type' => 'string' ),
				'template'          => array( 'type' => 'string', 'enum' => array( 'elementor_header_footer', 'elementor_canvas', 'default' ) ),
				'status'            => array( 'type' => 'string', 'enum' => array( 'draft', 'pending', 'publish' ) ),
				'confirm_publish'   => array( 'type' => 'boolean', 'default' => false ),
				'parent_id'         => array( 'type' => 'integer' ),
				'seo_title'         => array( 'type' => 'string' ),
				'seo_description'   => array( 'type' => 'string' ),
				'featured_image_id' => array( 'type' => 'integer' ),
			),
		);
	}

	protected function get_annotations() {
		return $this->mutating_annotations( true );
	}

	public function execute( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$id    = (int) ( $input['post_id'] ?? 0 );
		$post  = $id ? get_post( $id ) : null;

		if ( ! $post ) {
			return $this->not_found();
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'lcake_forbidden', __( 'You do not have permission to edit this post.', 'lc-addons-kit-for-elementor' ), array( 'status' => 403 ) );
		}

		$data = array( 'ID' => $id );
		if ( isset( $input['title'] ) ) {
			$data['post_title'] = sanitize_text_field( $input['title'] );
		}
		if ( isset( $input['slug'] ) ) {
			$data['post_name'] = sanitize_title( $input['slug'] );
		}
		if ( isset( $input['parent_id'] ) ) {
			$data['post_parent'] = max( 0, (int) $input['parent_id'] );
		}
		if ( isset( $input['status'] ) && $input['status'] !== $post->post_status ) {
			$gate = LCAKE_Mcp_Security::check_publish( $input['status'], $input );
			if ( is_wp_error( $gate ) ) {
				return $gate;
			}
			if ( 'publish' === $input['status'] && ! current_user_can( 'publish_post', $id ) ) {
				return new WP_Error( 'lcake_forbidden', __( 'You cannot publish this page.', 'lc-addons-kit-for-elementor' ), array( 'status' => 403 ) );
			}
			if ( in_array( $input['status'], array( 'draft', 'pending', 'publish' ), true ) ) {
				$data['post_status'] = $input['status'];
			}
		}

		$res = wp_update_post( $data, true );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		if ( isset( $input['template'] ) ) {
			update_post_meta( $id, '_wp_page_template', sanitize_text_field( $input['template'] ) );
		}

		$warnings = array();
		if ( isset( $input['seo_title'] ) || isset( $input['seo_description'] ) ) {
			$seo = LCAKE_Mcp_Post_Ability::seo_keys();
			if ( $seo ) {
				if ( isset( $input['seo_title'] ) ) {
					update_post_meta( $id, $seo['title'], sanitize_text_field( $input['seo_title'] ) );
				}
				if ( isset( $input['seo_description'] ) ) {
					update_post_meta( $id, $seo['description'], sanitize_text_field( $input['seo_description'] ) );
				}
			} else {
				$warnings[] = 'No supported SEO plugin is active; SEO fields were not saved.';
			}
		}
		if ( ! empty( $input['featured_image_id'] ) ) {
			$att = (int) $input['featured_image_id'];
			if ( wp_attachment_is_image( $att ) ) {
				set_post_thumbnail( $id, $att );
			} else {
				$warnings[] = 'featured_image_id is not an image in the media library.';
			}
		}

		$out = array(
			'status'      => 'success',
			'post_id'     => $id,
			'page_status' => get_post_status( $id ),
			'edit_url'    => admin_url( 'post.php?post=' . $id . '&action=elementor' ),
		);
		if ( $warnings ) {
			$out['warnings'] = $warnings;
		}

		return $out;
	}
}

/**
 * duplicate-page
 */
class LCAKE_Mcp_Duplicate_Page_Ability extends LCAKE_Mcp_Element_Mutation_Ability {

	protected function get_slug() {
		return 'duplicate-page';
	}

	protected function get_label() {
		return __( 'Duplicate Page', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Copies an Elementor page (content, settings, template) into a NEW DRAFT page titled "<title> (copy)". Use it to try a redesign without touching the live page, then edit the copy.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'post_id' ),
			'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'title' => array( 'type' => 'string' ) ),
		);
	}

	protected function get_annotations() {
		return $this->mutating_annotations( false );
	}

	public function execute( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$id    = (int) ( $input['post_id'] ?? 0 );
		$src   = $id ? get_post( $id ) : null;

		if ( ! $src ) {
			return $this->not_found();
		}
		if ( ! current_user_can( 'edit_post', $id ) || ! current_user_can( 'edit_pages' ) ) {
			return new WP_Error( 'lcake_forbidden', __( 'You do not have permission to copy this page.', 'lc-addons-kit-for-elementor' ), array( 'status' => 403 ) );
		}

		$new = wp_insert_post(
			array(
				'post_type'    => $src->post_type,
				'post_title'   => isset( $input['title'] ) ? sanitize_text_field( $input['title'] ) : get_the_title( $src ) . ' (copy)',
				'post_status'  => 'draft',
				'post_content' => $src->post_content,
				'post_excerpt' => $src->post_excerpt,
				'post_parent'  => $src->post_parent,
			),
			true
		);
		if ( is_wp_error( $new ) ) {
			return $new;
		}

		foreach ( array( '_elementor_data', '_elementor_edit_mode', '_elementor_template_type', '_elementor_version', '_elementor_page_settings', '_wp_page_template' ) as $key ) {
			$value = get_post_meta( $id, $key, true );
			if ( '' !== $value ) {
				update_post_meta( $new, $key, wp_slash( $value ) );
			}
		}

		return array(
			'status'      => 'success',
			'post_id'     => $new,
			'copied_from' => $id,
			'page_status' => 'draft',
			'edit_url'    => admin_url( 'post.php?post=' . $new . '&action=elementor' ),
		);
	}
}

/**
 * delete-page (to trash, confirmed)
 */
class LCAKE_Mcp_Delete_Page_Ability extends LCAKE_Mcp_Element_Mutation_Ability {

	protected function get_slug() {
		return 'delete-page';
	}

	protected function get_label() {
		return __( 'Delete Page', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Moves a page to the trash (restorable). Requires confirm_delete true after the user approved deleting that exact page. The home page cannot be deleted.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'post_id' ),
			'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'confirm_delete' => array( 'type' => 'boolean', 'default' => false ) ),
		);
	}

	protected function get_annotations() {
		return $this->mutating_annotations( true );
	}

	public function execute( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$id    = (int) ( $input['post_id'] ?? 0 );
		$post  = $id ? get_post( $id ) : null;

		if ( ! $post || 'page' !== $post->post_type ) {
			return $this->not_found();
		}
		if ( ! current_user_can( 'delete_post', $id ) ) {
			return new WP_Error( 'lcake_forbidden', __( 'You cannot delete this page.', 'lc-addons-kit-for-elementor' ), array( 'status' => 403 ) );
		}
		if ( (int) get_option( 'page_on_front' ) === $id ) {
			return $this->bad_request( __( 'This is the home page. Set another home page first.', 'lc-addons-kit-for-elementor' ) );
		}
		$gate = LCAKE_Mcp_Security::check_delete( $input );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}

		$title = get_the_title( $post );
		wp_trash_post( $id );

		return array( 'status' => 'success', 'post_id' => $id, 'title' => $title, 'trashed' => true, 'note' => 'Moved to Trash; restore it from WordPress, Pages, Trash.' );
	}
}

/**
 * save-page: validate and write a full element tree.
 */
class LCAKE_Mcp_Save_Page_Ability extends LCAKE_Mcp_Element_Mutation_Ability {

	protected function get_slug() {
		return 'save-page';
	}

	protected function get_label() {
		return __( 'Save Page Elements', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Validates a complete element tree and saves it as the page content (for example the tree from convert-html-to-elementor). Refuses a tree with errors. If the page already has content you must pass replace_existing true, only after the user agreed; Elementor keeps a revision (list-revisions / restore-revision). Never changes the publish status.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'post_id', 'elements' ),
			'properties' => array(
				'post_id'          => array( 'type' => 'integer' ),
				'elements'         => array( 'type' => 'array' ),
				'replace_existing' => array( 'type' => 'boolean', 'default' => false ),
				'svg_assets'       => array( 'type' => 'object', 'description' => 'The svg_assets map from convert-html-to-elementor; each SVG is cleaned and saved as a file and its image URL filled in.' ),
			),
		);
	}

	protected function get_annotations() {
		return $this->mutating_annotations( true );
	}

	/**
	 * Replaces lcake-svg://hash placeholders with the URL of the saved file.
	 *
	 * @param array $nodes
	 * @param array $urls  hash => url
	 * @param array $left  Unresolved hashes (by reference).
	 * @return array
	 */
	private function resolve_svg( array $nodes, array $urls, array &$left ) {
		foreach ( $nodes as $i => $n ) {
			if ( ! is_array( $n ) ) {
				continue;
			}
			$url = $n['settings']['image']['url'] ?? '';
			if ( is_string( $url ) && 0 === strpos( $url, 'lcake-svg://' ) ) {
				$hash = substr( $url, 12 );
				if ( isset( $urls[ $hash ] ) ) {
					$nodes[ $i ]['settings']['image']['url'] = $urls[ $hash ];
				} else {
					$left[] = $hash;
				}
			}
			if ( ! empty( $n['elements'] ) && is_array( $n['elements'] ) ) {
				$nodes[ $i ]['elements'] = $this->resolve_svg( $n['elements'], $urls, $left );
			}
		}

		return $nodes;
	}

	public function execute( $input = array() ) {
		$input  = is_array( $input ) ? $input : array();
		$loaded = $this->load( $input['post_id'] ?? 0 );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		list( $document, $current ) = $loaded;

		$tree = is_array( $input['elements'] ?? null ) ? $input['elements'] : array();
		if ( empty( $tree ) ) {
			return $this->bad_request( __( 'elements must not be empty.', 'lc-addons-kit-for-elementor' ) );
		}
		if ( ! empty( $current ) && empty( $input['replace_existing'] ) ) {
			return new WP_Error( 'confirmation_required', __( 'This page already has content. Ask the user, then call again with replace_existing true.', 'lc-addons-kit-for-elementor' ), array( 'status' => 409 ) );
		}

		if ( ! current_user_can( 'unfiltered_html' ) ) {
			$blocked = $this->find_unsafe( $tree );
			if ( $blocked ) {
				/* translators: %s: the element or setting that contains raw HTML/script. */
				return new WP_Error( 'lcake_forbidden', sprintf( __( 'Your role cannot save raw HTML/script content (%s).', 'lc-addons-kit-for-elementor' ), $blocked ), array( 'status' => 403 ) );
			}
		}

		$urls = array();
		foreach ( (array) ( $input['svg_assets'] ?? array() ) as $hash => $markup ) {
			$saved_svg = LCAKE_Mcp_Integrations::save_svg( $markup );
			if ( is_wp_error( $saved_svg ) ) {
				return $saved_svg;
			}
			$urls[ sanitize_key( $hash ) ] = $saved_svg['url'];
		}
		$left = array();
		$tree = $this->resolve_svg( $tree, $urls, $left );
		if ( $left ) {
			/* translators: %s: comma-separated list of SVG file references. */
			return $this->bad_request( sprintf( __( 'The tree refers to SVG files that were not supplied in svg_assets: %s.', 'lc-addons-kit-for-elementor' ), implode( ', ', array_unique( $left ) ) ) );
		}

		$validator = new LCAKE_Mcp_Validate_Tree_Ability();
		$report    = $validator->validate_tree( $tree );
		if ( ! $report['valid'] ) {
			return new WP_Error( 'invalid_tree', 'The tree has errors: ' . implode( ' ', array_slice( $report['errors'], 0, 5 ) ), array( 'status' => 400 ) );
		}

		$saved = $this->save( $document, $tree );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return $this->result( $document, '', array( 'validation' => $report ) );
	}

	/**
	 * @param array $nodes
	 * @return string
	 */
	private function find_unsafe( array $nodes ) {
		foreach ( $nodes as $n ) {
			if ( ! is_array( $n ) ) {
				continue;
			}
			if ( 'html' === ( $n['widgetType'] ?? '' ) ) {
				return 'HTML widget';
			}
			foreach ( (array) ( $n['settings'] ?? array() ) as $key => $value ) {
				if ( is_string( $value ) && ( 'custom_css' === $key || preg_match( '/<\s*script/i', $value ) ) ) {
					return $key;
				}
			}
			$found = $this->find_unsafe( (array) ( $n['elements'] ?? array() ) );
			if ( $found ) {
				return $found;
			}
		}

		return '';
	}
}

/**
 * list-revisions
 */
class LCAKE_Mcp_List_Revisions_Ability extends LCAKE_Mcp_Page_Ability {

	protected function get_slug() {
		return 'list-revisions';
	}

	protected function get_label() {
		return __( 'List Revisions', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Lists saved revisions of a page or post (newest first) so a bad change can be undone with restore-revision. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array( 'post_id' => array( 'type' => 'integer' ) ) );
	}

	protected function get_output_schema() {
		return array( 'type' => 'object' );
	}

	public function execute( $input = array() ) {
		$id = (int) ( $input['post_id'] ?? 0 );
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'lcake_forbidden', __( 'You do not have permission to edit this post.', 'lc-addons-kit-for-elementor' ), array( 'status' => 403 ) );
		}

		$out = array();
		foreach ( array_slice( array_values( wp_get_post_revisions( $id ) ), 0, 20 ) as $rev ) {
			$out[] = array(
				'revision_id' => $rev->ID,
				'date'        => $rev->post_modified_gmt,
				'author'      => (int) $rev->post_author,
			);
		}

		return array( 'post_id' => $id, 'revisions' => $out );
	}
}

/**
 * restore-revision
 */
class LCAKE_Mcp_Restore_Revision_Ability extends LCAKE_Mcp_Element_Mutation_Ability {

	protected function get_slug() {
		return 'restore-revision';
	}

	protected function get_label() {
		return __( 'Restore Revision', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Restores a page or post to an earlier revision (id from list-revisions). The current version is kept as a new revision first, so this can itself be undone.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array( 'type' => 'object', 'required' => array( 'post_id', 'revision_id' ), 'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'revision_id' => array( 'type' => 'integer' ) ) );
	}

	protected function get_annotations() {
		return $this->mutating_annotations( true );
	}

	public function execute( $input = array() ) {
		$id  = (int) ( $input['post_id'] ?? 0 );
		$rev = (int) ( $input['revision_id'] ?? 0 );

		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'lcake_forbidden', __( 'You do not have permission to edit this post.', 'lc-addons-kit-for-elementor' ), array( 'status' => 403 ) );
		}
		$revision = get_post( $rev );
		if ( ! $revision || 'revision' !== $revision->post_type || (int) $revision->post_parent !== $id ) {
			return new WP_Error( 'lcake_not_found', __( 'That revision does not belong to this post.', 'lc-addons-kit-for-elementor' ), array( 'status' => 404 ) );
		}

		wp_save_post_revision( $id );
		if ( ! wp_restore_post_revision( $rev ) ) {
			return new WP_Error( 'lcake_restore_failed', __( 'Could not restore that revision.', 'lc-addons-kit-for-elementor' ), array( 'status' => 500 ) );
		}

		return array( 'status' => 'success', 'post_id' => $id, 'restored_revision' => $rev, 'edit_url' => admin_url( 'post.php?post=' . $id . '&action=elementor' ) );
	}
}
