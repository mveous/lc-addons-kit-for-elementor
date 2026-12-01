<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * create-header-footer: a site header or footer in LC Kit's own Header / Footer
 * post type (LC Kit, Header / Footer). No Elementor Pro needed.
 *
 * It creates the template with its display condition; the AI then fills it with
 * save-page (post_id = header_footer_id), like any page.
 */
class LCAKE_Mcp_Create_Header_Footer_Ability extends LCAKE_Mcp_Ability {

	const POST_TYPE = 'lcake_hf_template';

	const CONDITIONS = array( 'entire_site', 'front_page', 'blog_page', 'singular_all', 'specific_pages', 'specific_post_type', 'archive_all', 'search', 'error_404' );

	protected function get_slug() {
		return 'create-header-footer';
	}

	protected function get_label() {
		return __( 'Create Header or Footer', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Creates the site header or footer in LC Kit\'s Header / Footer post type (no Elementor Pro needed). Default display condition is entire_site. It starts empty: fill it with save-page using the returned header_footer_id (a logo, a menu and a button for a header; columns, links and copyright for a footer). It is created as a draft and only shows on the site once published, which needs the owner\'s approval (status "publish" plus confirm_publish after the user said yes). Call it once for the header and once for the footer when building a whole website.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'type' ),
			'properties' => array(
				'type'                => array( 'type' => 'string', 'enum' => array( 'header', 'footer' ) ),
				'title'               => array( 'type' => 'string', 'description' => 'Defaults to "Site Header" or "Site Footer".' ),
				'condition'           => array( 'type' => 'string', 'enum' => self::CONDITIONS, 'default' => 'entire_site' ),
				'condition_pages'     => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'description' => 'Page IDs, only for condition specific_pages.' ),
				'condition_post_type' => array( 'type' => 'string', 'description' => 'Only for condition specific_post_type, e.g. post.' ),
				'priority'            => array( 'type' => 'integer', 'default' => 10, 'description' => 'Lower runs first when several templates match.' ),
				'status'              => array( 'type' => 'string', 'enum' => array( 'draft', 'publish' ), 'default' => 'draft', 'description' => 'Publish is refused unless the owner enabled AI publishing AND confirm_publish is true after the user approved.' ),
				'confirm_publish'     => array( 'type' => 'boolean', 'description' => 'Only true after the user explicitly approved publishing.' ),
			),
		);
	}

	protected function get_output_schema() {
		return array( 'type' => 'object' );
	}

	protected function get_annotations() {
		return array( 'readonly' => false, 'idempotent' => false, 'destructive' => false );
	}

	public function check_permission() {
		return current_user_can( 'edit_pages' );
	}

	public function execute( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$type  = isset( $input['type'] ) ? (string) $input['type'] : '';

		if ( ! in_array( $type, array( 'header', 'footer' ), true ) ) {
			return $this->bad_request( __( 'type must be "header" or "footer".', 'lc-addons-kit-for-elementor' ) );
		}

		if ( ! post_type_exists( self::POST_TYPE ) ) {
			return new WP_Error(
				'header_footer_unavailable',
				__( 'The Header / Footer builder is part of the free LC Addons Kit for Elementor plugin, which is not active on this site. Ask the owner to activate it.', 'lc-addons-kit-for-elementor' ),
				array( 'status' => 409 )
			);
		}

		$status = ( isset( $input['status'] ) && 'publish' === $input['status'] ) ? 'publish' : 'draft';
		$gate   = LCAKE_Mcp_Security::check_publish( $status, $input );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}
		if ( 'publish' === $status && ! current_user_can( 'publish_pages' ) ) {
			return new WP_Error( 'lcake_forbidden', __( 'You do not have permission to publish.', 'lc-addons-kit-for-elementor' ), array( 'status' => 403 ) );
		}

		$condition = isset( $input['condition'] ) ? sanitize_key( $input['condition'] ) : 'entire_site';
		if ( ! in_array( $condition, self::CONDITIONS, true ) ) {
			$condition = 'entire_site';
		}
		$pages     = isset( $input['condition_pages'] ) && is_array( $input['condition_pages'] ) ? array_values( array_filter( array_map( 'absint', $input['condition_pages'] ) ) ) : array();
		$post_type = isset( $input['condition_post_type'] ) ? sanitize_key( $input['condition_post_type'] ) : 'post';
		if ( ! post_type_exists( $post_type ) ) {
			$post_type = 'post';
		}
		if ( 'specific_pages' === $condition && empty( $pages ) ) {
			return $this->bad_request( __( 'condition_pages is required for the specific_pages condition.', 'lc-addons-kit-for-elementor' ) );
		}

		$title = isset( $input['title'] ) ? sanitize_text_field( $input['title'] ) : '';
		if ( '' === $title ) {
			$title = 'header' === $type ? __( 'Site Header', 'lc-addons-kit-for-elementor' ) : __( 'Site Footer', 'lc-addons-kit-for-elementor' );
		}

		// Tell the AI about templates of the same type that already exist, so it does not pile up duplicates.
		$existing = array();
		foreach ( get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 20,
				'meta_key'       => '_lcake_hf_type', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $type, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		) as $p ) {
			$condition  = get_post_meta( $p->ID, '_lcake_hf_condition', true );
			$existing[] = array(
				'id'        => $p->ID,
				'title'     => $p->post_title,
				'status'    => $p->post_status,
				'condition' => $condition ? $condition : 'entire_site',
			);
		}

		$meta = array(
			'_lcake_hf_type'                => $type,
			'_lcake_hf_enabled'             => '1',
			'_lcake_hf_priority'            => isset( $input['priority'] ) ? (int) $input['priority'] : 10,
			'_lcake_hf_condition'           => $condition,
			'_lcake_hf_condition_pages'     => $pages,
			'_lcake_hf_condition_post_type' => $post_type,
			'_elementor_edit_mode'          => 'builder',
			'_elementor_template_type'      => 'wp-post',
			'_elementor_data'               => wp_slash( '[]' ),
		);
		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			$meta['_elementor_version'] = ELEMENTOR_VERSION;
		}

		$id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_title'  => $title,
				'post_status' => $status,
				'meta_input'  => $meta,
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		return array(
			'status'            => 'success',
			'header_footer_id'  => $id,
			'type'              => $type,
			'condition'         => $condition,
			'post_status'       => $status,
			'edit_url'          => admin_url( 'post.php?post=' . $id . '&action=elementor' ),
			'already_existing'  => $existing,
			'next'              => 'Fill it with save-page (post_id = header_footer_id). ' . ( 'publish' === $status ? 'It is published and shows on the site.' : 'It is a draft and will not show on the site until published: when everything is built, ask the user once in the chat "Publish the header, footer and pages now?" and, only after they say yes, call publish-content with their ids and confirm_publish true.' ),
		);
	}
}

/**
 * publish-content: publishes drafts the AI built (pages, posts, header/footer)
 * after the user said yes in the chat. Works from any MCP client, including
 * Claude chat, with no admin screen involved.
 */
class LCAKE_Mcp_Publish_Content_Ability extends LCAKE_Mcp_Ability {

	const ALLOWED_TYPES = array( 'page', 'post', 'lcake_hf_template' );

	protected function get_slug() {
		return 'publish-content';
	}

	protected function get_label() {
		return __( 'Publish Content', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Publishes drafts you built: pages, posts and the header/footer (ids from create-page, create-header-footer, create-post). IMPORTANT: ask the user in the chat first ("Publish the header, footer and pages now?"); call this only after they clearly say yes, with confirm_publish true. Publish everything in ONE call (ids array) so the header and footer go live together with the pages. Returns the live link for each page. It does not delete or change content.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'ids', 'confirm_publish' ),
			'properties' => array(
				'ids'             => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'minItems' => 1, 'maxItems' => 30, 'description' => 'Post ids of drafts to publish (pages, posts, header/footer templates).' ),
				'confirm_publish' => array( 'type' => 'boolean', 'description' => 'Only true after the user explicitly said yes to publishing in the chat.' ),
			),
		);
	}

	protected function get_output_schema() {
		return array( 'type' => 'object' );
	}

	protected function get_annotations() {
		return array( 'readonly' => false, 'idempotent' => true, 'destructive' => false );
	}

	public function check_permission() {
		return current_user_can( 'publish_pages' );
	}

	public function execute( $input = array() ) {
		$input = is_array( $input ) ? $input : array();

		$gate = LCAKE_Mcp_Security::check_publish( 'publish', $input );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}

		$ids = isset( $input['ids'] ) && is_array( $input['ids'] ) ? array_values( array_unique( array_filter( array_map( 'absint', $input['ids'] ) ) ) ) : array();
		if ( empty( $ids ) ) {
			return $this->bad_request( __( 'ids is required.', 'lc-addons-kit-for-elementor' ) );
		}
		$ids = array_slice( $ids, 0, 30 );

		$results = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post || ! in_array( $post->post_type, self::ALLOWED_TYPES, true ) ) {
				$results[] = array( 'id' => $id, 'status' => 'skipped', 'reason' => 'Not a page, post or header/footer template.' );
				continue;
			}
			if ( ! current_user_can( 'publish_post', $id ) ) {
				$results[] = array( 'id' => $id, 'status' => 'skipped', 'reason' => 'No permission to publish this item.' );
				continue;
			}

			$row = array( 'id' => $id, 'title' => $post->post_title, 'type' => $post->post_type );
			if ( 'publish' === $post->post_status ) {
				$row['status'] = 'already_published';
			} else {
				$done = wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ), true );
				if ( is_wp_error( $done ) ) {
					$row['status'] = 'failed';
					$row['reason'] = $done->get_error_message();
					$results[] = $row;
					continue;
				}
				$row['status'] = 'published';
			}

			$data = (string) get_post_meta( $id, '_elementor_data', true );
			if ( '' === $data || '[]' === $data ) {
				$row['warning'] = 'It has no content yet: fill it with save-page.';
			}
			if ( 'lcake_hf_template' === $post->post_type ) {
				$condition       = get_post_meta( $id, '_lcake_hf_condition', true );
				$row['shows_as'] = get_post_meta( $id, '_lcake_hf_type', true ) . ' on ' . ( $condition ? $condition : 'entire_site' );
			} else {
				$row['url'] = get_permalink( $id );
			}
			$results[] = $row;
		}

		return array(
			'status'  => 'success',
			'results' => $results,
			'home'    => home_url( '/' ),
		);
	}
}
