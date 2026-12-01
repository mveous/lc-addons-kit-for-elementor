<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared helpers for post (blog) abilities.
 *
 * @since 0.10.0
 */
abstract class LCAKE_Mcp_Post_Ability extends LCAKE_Mcp_Ability {

	protected function get_output_schema() {
		return array( 'type' => 'object' );
	}

	public function check_permission() {
		return current_user_can( 'edit_posts' );
	}

	protected function mutating( $destructive = false ) {
		return array( 'readonly' => false, 'idempotent' => false, 'destructive' => (bool) $destructive );
	}

	/**
	 * @param int $post_id
	 * @return WP_Post|WP_Error
	 */
	protected function editable_post( $post_id ) {
		$post = get_post( (int) $post_id );
		if ( ! $post ) {
			return new WP_Error( 'lcake_not_found', __( 'Post not found.', 'lc-addons-kit-for-elementor' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new WP_Error( 'lcake_forbidden', __( 'You do not have permission to edit this post.', 'lc-addons-kit-for-elementor' ), array( 'status' => 403 ) );
		}

		return $post;
	}

	/**
	 * Supported SEO plugin meta keys, when one is active.
	 *
	 * @return array{title: string, description: string, plugin: string}|null
	 */
	public static function seo_keys() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return array( 'plugin' => 'Yoast SEO', 'title' => '_yoast_wpseo_title', 'description' => '_yoast_wpseo_metadesc' );
		}
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			return array( 'plugin' => 'Rank Math', 'title' => 'rank_math_title', 'description' => 'rank_math_description' );
		}
		if ( defined( 'AIOSEO_VERSION' ) ) {
			return array( 'plugin' => 'All in One SEO', 'title' => '_aioseo_title', 'description' => '_aioseo_description' );
		}

		return null;
	}

	/**
	 * @param WP_Post $post
	 * @param bool    $with_content
	 * @return array
	 */
	protected function present( WP_Post $post, $with_content = false ) {
		$out = array(
			'post_id'        => $post->ID,
			'post_type'      => $post->post_type,
			'title'          => get_the_title( $post ),
			'slug'           => $post->post_name,
			'status'         => $post->post_status,
			'excerpt'        => $post->post_excerpt,
			'date'           => $post->post_date_gmt,
			'modified'       => $post->post_modified_gmt,
			'author'         => (int) $post->post_author,
			'categories'     => wp_get_post_categories( $post->ID, array( 'fields' => 'names' ) ),
			'tags'           => wp_get_post_tags( $post->ID, array( 'fields' => 'names' ) ),
			'featured_image' => (int) get_post_thumbnail_id( $post->ID ),
			'edit_url'       => get_edit_post_link( $post->ID, 'raw' ),
			'view_url'       => get_permalink( $post ),
		);

		$seo = self::seo_keys();
		if ( $seo ) {
			$out['seo'] = array(
				'plugin'      => $seo['plugin'],
				'title'       => (string) get_post_meta( $post->ID, $seo['title'], true ),
				'description' => (string) get_post_meta( $post->ID, $seo['description'], true ),
			);
		}

		if ( $with_content ) {
			$out['content'] = $post->post_content;
		}

		return $out;
	}

	/**
	 * Applies categories, tags, featured image and SEO meta from input.
	 *
	 * @param int   $post_id
	 * @param array $input
	 * @return string[] Warnings.
	 */
	protected function apply_extras( $post_id, array $input ) {
		$warnings = array();

		if ( isset( $input['categories'] ) && is_array( $input['categories'] ) ) {
			wp_set_post_categories( $post_id, $this->term_ids( $input['categories'], 'category' ) );
		}

		if ( isset( $input['tags'] ) && is_array( $input['tags'] ) ) {
			wp_set_post_tags( $post_id, array_map( 'sanitize_text_field', $input['tags'] ) );
		}

		if ( ! empty( $input['featured_image_id'] ) ) {
			$err = $this->set_thumbnail( $post_id, (int) $input['featured_image_id'] );
			if ( is_wp_error( $err ) ) {
				$warnings[] = $err->get_error_message();
			}
		}

		if ( isset( $input['seo_title'] ) || isset( $input['seo_description'] ) ) {
			$seo = self::seo_keys();
			if ( ! $seo ) {
				$warnings[] = 'No supported SEO plugin is active, so seo_title / seo_description were not saved. Install Yoast SEO, Rank Math or All in One SEO.';
			} else {
				if ( isset( $input['seo_title'] ) ) {
					update_post_meta( $post_id, $seo['title'], sanitize_text_field( $input['seo_title'] ) );
				}
				if ( isset( $input['seo_description'] ) ) {
					update_post_meta( $post_id, $seo['description'], sanitize_text_field( $input['seo_description'] ) );
				}
			}
		}

		return $warnings;
	}

	/**
	 * Accepts term ids or names; creates missing categories by name.
	 *
	 * @param array  $items
	 * @param string $taxonomy
	 * @return int[]
	 */
	protected function term_ids( array $items, $taxonomy ) {
		$ids = array();

		foreach ( $items as $item ) {
			if ( is_numeric( $item ) ) {
				$ids[] = (int) $item;
				continue;
			}
			$name = sanitize_text_field( (string) $item );
			if ( '' === $name ) {
				continue;
			}
			$term = term_exists( $name, $taxonomy );
			if ( ! $term && current_user_can( 'manage_categories' ) ) {
				$term = wp_insert_term( $name, $taxonomy );
			}
			if ( is_array( $term ) ) {
				$ids[] = (int) $term['term_id'];
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Featured image must be an existing image in the media library.
	 *
	 * @param int $post_id
	 * @param int $attachment_id
	 * @return true|WP_Error
	 */
	protected function set_thumbnail( $post_id, $attachment_id ) {
		if ( 'attachment' !== get_post_type( $attachment_id ) || ! wp_attachment_is_image( $attachment_id ) ) {
			return new WP_Error( 'invalid_input', __( 'featured_image_id must be the ID of an image already in the media library.', 'lc-addons-kit-for-elementor' ), array( 'status' => 400 ) );
		}
		if ( ! current_user_can( 'read_post', $attachment_id ) ) {
			return new WP_Error( 'lcake_forbidden', __( 'You cannot use that image.', 'lc-addons-kit-for-elementor' ), array( 'status' => 403 ) );
		}

		set_post_thumbnail( $post_id, $attachment_id );

		return true;
	}

	/**
	 * Input fields shared by create/update.
	 *
	 * @return array
	 */
	protected function content_properties() {
		return array(
			'title'             => array( 'type' => 'string' ),
			'content'           => array( 'type' => 'string', 'description' => 'Post body as HTML (paragraphs, headings, lists, links). Scripts are removed.' ),
			'excerpt'           => array( 'type' => 'string' ),
			'slug'              => array( 'type' => 'string' ),
			'status'            => array( 'type' => 'string', 'enum' => array( 'draft', 'pending', 'publish' ), 'default' => 'draft', 'description' => '"publish" is refused unless the owner enabled AI publishing and confirm_publish is true after the user approved.' ),
			'confirm_publish'   => array( 'type' => 'boolean', 'default' => false ),
			'categories'        => array( 'type' => 'array', 'items' => array( 'type' => array( 'string', 'integer' ) ), 'description' => 'Category names or ids. Missing names are created.' ),
			'tags'              => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
			'featured_image_id' => array( 'type' => 'integer', 'description' => 'Media library image id.' ),
			'seo_title'         => array( 'type' => 'string' ),
			'seo_description'   => array( 'type' => 'string' ),
		);
	}
}

class LCAKE_Mcp_List_Posts_Ability extends LCAKE_Mcp_Post_Ability {

	protected function get_slug() {
		return 'list-posts';
	}

	protected function get_label() {
		return __( 'List Posts', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Lists blog posts (or another post type) with id, title, status, categories and links. Filter by search, status or category. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'post_type' => array( 'type' => 'string', 'default' => 'post' ),
				'search'    => array( 'type' => 'string' ),
				'status'    => array( 'type' => 'string', 'default' => 'any' ),
				'category'  => array( 'type' => 'string', 'description' => 'Category slug.' ),
				'limit'     => array( 'type' => 'integer', 'default' => 20 ),
			),
		);
	}

	public function execute( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$type  = sanitize_key( $input['post_type'] ?? 'post' );
		if ( ! post_type_exists( $type ) ) {
			return $this->bad_request( __( 'Unknown post_type.', 'lc-addons-kit-for-elementor' ) );
		}

		$args = array(
			'post_type'      => $type,
			'post_status'    => sanitize_key( $input['status'] ?? 'any' ),
			'posts_per_page' => max( 1, min( 100, (int) ( $input['limit'] ?? 20 ) ) ),
			'orderby'        => 'modified',
			'no_found_rows'  => true,
		);
		if ( ! empty( $input['search'] ) ) {
			$args['s'] = sanitize_text_field( $input['search'] );
		}
		if ( ! empty( $input['category'] ) ) {
			$args['category_name'] = sanitize_title( $input['category'] );
		}

		$items = array();
		foreach ( get_posts( $args ) as $post ) {
			if ( current_user_can( 'edit_post', $post->ID ) ) {
				$items[] = $this->present( $post );
			}
		}

		return array( 'count' => count( $items ), 'items' => $items );
	}
}

class LCAKE_Mcp_Get_Post_Ability extends LCAKE_Mcp_Post_Ability {

	protected function get_slug() {
		return 'get-post';
	}

	protected function get_label() {
		return __( 'Get Post', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'One post with its full content, categories, tags, featured image id, SEO fields (if an SEO plugin is active) and links. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => array( 'post_id' => array( 'type' => 'integer' ) ) );
	}

	public function execute( $input = array() ) {
		$post = $this->editable_post( $input['post_id'] ?? 0 );

		return is_wp_error( $post ) ? $post : $this->present( $post, true );
	}
}

class LCAKE_Mcp_Create_Post_Ability extends LCAKE_Mcp_Post_Ability {

	protected function get_slug() {
		return 'create-post';
	}

	protected function get_label() {
		return __( 'Create Post', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Creates a blog post as a DRAFT with title, HTML content, excerpt, categories, tags, featured image (media library id) and SEO title/description. Publishing is refused unless the owner allowed it and the user approved (confirm_publish). Do not invent facts; write from what the user gave you.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array( 'type' => 'object', 'required' => array( 'title' ), 'properties' => $this->content_properties() );
	}

	protected function get_annotations() {
		return $this->mutating();
	}

	public function execute( $input = array() ) {
		$input  = is_array( $input ) ? $input : array();
		$status = in_array( $input['status'] ?? 'draft', array( 'draft', 'pending', 'publish' ), true ) ? $input['status'] : 'draft';

		if ( ! current_user_can( 'edit_posts' ) ) {
			return new WP_Error( 'lcake_forbidden', __( 'You cannot create posts.', 'lc-addons-kit-for-elementor' ), array( 'status' => 403 ) );
		}
		$gate = LCAKE_Mcp_Security::check_publish( $status, $input );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}
		if ( 'publish' === $status && ! current_user_can( 'publish_posts' ) ) {
			return new WP_Error( 'lcake_forbidden', __( 'You cannot publish posts.', 'lc-addons-kit-for-elementor' ), array( 'status' => 403 ) );
		}

		$id = wp_insert_post(
			array(
				'post_type'    => 'post',
				'post_title'   => sanitize_text_field( $input['title'] ?? '' ),
				'post_content' => wp_kses_post( $input['content'] ?? '' ),
				'post_excerpt' => sanitize_textarea_field( $input['excerpt'] ?? '' ),
				'post_name'    => sanitize_title( $input['slug'] ?? '' ),
				'post_status'  => $status,
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$warnings = $this->apply_extras( $id, $input );
		$out      = $this->present( get_post( $id ) );
		if ( $warnings ) {
			$out['warnings'] = $warnings;
		}

		return $out;
	}
}

class LCAKE_Mcp_Update_Post_Ability extends LCAKE_Mcp_Post_Ability {

	protected function get_slug() {
		return 'update-post';
	}

	protected function get_label() {
		return __( 'Update Post', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Changes fields of an existing post; only the fields you pass change. Same publishing rules as create-post. WordPress keeps revisions.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		$props = array( 'post_id' => array( 'type' => 'integer' ) ) + $this->content_properties();

		return array( 'type' => 'object', 'required' => array( 'post_id' ), 'properties' => $props );
	}

	protected function get_annotations() {
		return $this->mutating( true );
	}

	public function execute( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$post  = $this->editable_post( $input['post_id'] ?? 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$data = array( 'ID' => $post->ID );
		if ( isset( $input['title'] ) ) {
			$data['post_title'] = sanitize_text_field( $input['title'] );
		}
		if ( isset( $input['content'] ) ) {
			$data['post_content'] = wp_kses_post( $input['content'] );
		}
		if ( isset( $input['excerpt'] ) ) {
			$data['post_excerpt'] = sanitize_textarea_field( $input['excerpt'] );
		}
		if ( isset( $input['slug'] ) ) {
			$data['post_name'] = sanitize_title( $input['slug'] );
		}
		if ( isset( $input['status'] ) ) {
			$status = in_array( $input['status'], array( 'draft', 'pending', 'publish' ), true ) ? $input['status'] : $post->post_status;
			if ( $status !== $post->post_status ) {
				$gate = LCAKE_Mcp_Security::check_publish( $status, $input );
				if ( is_wp_error( $gate ) ) {
					return $gate;
				}
				if ( 'publish' === $status && ! current_user_can( 'publish_post', $post->ID ) ) {
					return new WP_Error( 'lcake_forbidden', __( 'You cannot publish this post.', 'lc-addons-kit-for-elementor' ), array( 'status' => 403 ) );
				}
				$data['post_status'] = $status;
			}
		}

		$res = wp_update_post( $data, true );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$warnings = $this->apply_extras( $post->ID, $input );
		$out      = $this->present( get_post( $post->ID ) );
		if ( $warnings ) {
			$out['warnings'] = $warnings;
		}

		return $out;
	}
}

class LCAKE_Mcp_Delete_Post_Ability extends LCAKE_Mcp_Post_Ability {

	protected function get_slug() {
		return 'delete-post';
	}

	protected function get_label() {
		return __( 'Delete Post', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Moves a post or page to the trash (never permanent; the owner can restore it from Trash). Requires confirm_delete true, which you may only set after the user approved deleting that exact item.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'post_id' ),
			'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'confirm_delete' => array( 'type' => 'boolean', 'default' => false ) ),
		);
	}

	protected function get_annotations() {
		return $this->mutating( true );
	}

	public function execute( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$post  = $this->editable_post( $input['post_id'] ?? 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( ! current_user_can( 'delete_post', $post->ID ) ) {
			return new WP_Error( 'lcake_forbidden', __( 'You cannot delete this item.', 'lc-addons-kit-for-elementor' ), array( 'status' => 403 ) );
		}
		$gate = LCAKE_Mcp_Security::check_delete( $input );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}

		$title = get_the_title( $post );
		if ( ! wp_trash_post( $post->ID ) ) {
			return new WP_Error( 'lcake_delete_failed', __( 'Could not move the item to the trash.', 'lc-addons-kit-for-elementor' ), array( 'status' => 500 ) );
		}

		return array( 'status' => 'success', 'post_id' => $post->ID, 'title' => $title, 'trashed' => true, 'note' => 'Moved to Trash; restore it from WordPress, Trash.' );
	}
}

class LCAKE_Mcp_Assign_Category_Ability extends LCAKE_Mcp_Post_Ability {

	protected function get_slug() {
		return 'assign-category';
	}

	protected function get_label() {
		return __( 'Assign Category', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Sets or adds categories on a post (names or ids; missing names are created). mode "add" keeps existing categories, "replace" overwrites them.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'post_id', 'categories' ),
			'properties' => array(
				'post_id'    => array( 'type' => 'integer' ),
				'categories' => array( 'type' => 'array', 'items' => array( 'type' => array( 'string', 'integer' ) ) ),
				'mode'       => array( 'type' => 'string', 'enum' => array( 'add', 'replace' ), 'default' => 'add' ),
			),
		);
	}

	protected function get_annotations() {
		return $this->mutating();
	}

	public function execute( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$post  = $this->editable_post( $input['post_id'] ?? 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$ids = $this->term_ids( (array) ( $input['categories'] ?? array() ), 'category' );
		if ( empty( $ids ) ) {
			return $this->bad_request( __( 'No valid categories given.', 'lc-addons-kit-for-elementor' ) );
		}

		wp_set_post_categories( $post->ID, $ids, 'replace' !== ( $input['mode'] ?? 'add' ) );

		return array( 'status' => 'success', 'post_id' => $post->ID, 'categories' => wp_get_post_categories( $post->ID, array( 'fields' => 'names' ) ) );
	}
}

class LCAKE_Mcp_Assign_Tags_Ability extends LCAKE_Mcp_Post_Ability {

	protected function get_slug() {
		return 'assign-tags';
	}

	protected function get_label() {
		return __( 'Assign Tags', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Sets or adds tags (by name) on a post. mode "add" keeps existing tags, "replace" overwrites them.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'post_id', 'tags' ),
			'properties' => array(
				'post_id' => array( 'type' => 'integer' ),
				'tags'    => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				'mode'    => array( 'type' => 'string', 'enum' => array( 'add', 'replace' ), 'default' => 'add' ),
			),
		);
	}

	protected function get_annotations() {
		return $this->mutating();
	}

	public function execute( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$post  = $this->editable_post( $input['post_id'] ?? 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$tags = array_filter( array_map( 'sanitize_text_field', (array) ( $input['tags'] ?? array() ) ) );
		if ( empty( $tags ) ) {
			return $this->bad_request( __( 'No tags given.', 'lc-addons-kit-for-elementor' ) );
		}

		wp_set_post_tags( $post->ID, $tags, 'replace' !== ( $input['mode'] ?? 'add' ) );

		return array( 'status' => 'success', 'post_id' => $post->ID, 'tags' => wp_get_post_tags( $post->ID, array( 'fields' => 'names' ) ) );
	}
}

class LCAKE_Mcp_Set_Featured_Image_Ability extends LCAKE_Mcp_Post_Ability {

	protected function get_slug() {
		return 'set-featured-image';
	}

	protected function get_label() {
		return __( 'Set Featured Image', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Sets the featured image of a post or page to an image that is already in the media library (attachment id). It cannot upload or download images. Pass attachment_id 0 to remove it.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'post_id', 'attachment_id' ),
			'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'attachment_id' => array( 'type' => 'integer' ) ),
		);
	}

	protected function get_annotations() {
		return $this->mutating();
	}

	public function execute( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$post  = $this->editable_post( $input['post_id'] ?? 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$att = (int) ( $input['attachment_id'] ?? 0 );
		if ( 0 === $att ) {
			delete_post_thumbnail( $post->ID );
		} else {
			$res = $this->set_thumbnail( $post->ID, $att );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		}

		return array( 'status' => 'success', 'post_id' => $post->ID, 'featured_image' => (int) get_post_thumbnail_id( $post->ID ) );
	}
}
