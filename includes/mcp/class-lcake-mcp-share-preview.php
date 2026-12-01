<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Share links for drafts: a secret link that lets anyone see one draft page
 * or post until the link expires, without logging in. The AI hands it to the
 * user in the chat so they can check a page on any device before publishing.
 *
 * Only a hash of the secret is stored. A shared view is marked noindex and
 * not cached, and the link stops working when it expires, is revoked, or the
 * post is published (the normal address works then).
 */
final class LCAKE_Mcp_Share_Preview {

	const QUERY_VAR    = 'lcake_share';
	const META_HASH    = '_lcake_mcp_share_hash';
	const META_EXPIRES = '_lcake_mcp_share_expires';

	const DEFAULT_HOURS = 48;
	const MAX_HOURS     = 168;

	/**
	 * Statuses a share link can show (never trash or auto-draft).
	 */
	const STATUSES = array( 'draft', 'pending', 'future', 'private' );

	public static function init() {
		add_action( 'pre_get_posts', array( __CLASS__, 'allow_shared_post' ) );
	}

	/**
	 * Creates (or replaces) the share link of a post.
	 *
	 * @param WP_Post $post
	 * @param int     $hours
	 * @return array{url: string, expires: string}
	 */
	public static function create( WP_Post $post, $hours = self::DEFAULT_HOURS ) {
		$hours   = max( 1, min( self::MAX_HOURS, (int) $hours ) );
		$key     = wp_generate_password( 32, false, false );
		$expires = time() + $hours * HOUR_IN_SECONDS;

		update_post_meta( $post->ID, self::META_HASH, hash( 'sha256', $key ) );
		update_post_meta( $post->ID, self::META_EXPIRES, $expires );

		$id_var = 'page' === $post->post_type ? 'page_id' : 'p';
		$args   = array(
			$id_var         => $post->ID,
			self::QUERY_VAR => $key,
		);
		if ( ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
			$args['post_type'] = $post->post_type;
		}

		return array(
			'url'     => add_query_arg( $args, home_url( '/' ) ),
			'expires' => gmdate( 'c', $expires ),
		);
	}

	/**
	 * @param int $post_id
	 */
	public static function revoke( $post_id ) {
		delete_post_meta( $post_id, self::META_HASH );
		delete_post_meta( $post_id, self::META_EXPIRES );
	}

	/**
	 * Front end: when the main query asks for one post with a valid share
	 * key, let it include that post's unpublished statuses.
	 *
	 * @param WP_Query $query
	 */
	public static function allow_shared_post( $query ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a share link is opened by visitors; the secret key is the check.
		if ( is_admin() || ! $query->is_main_query() || empty( $_GET[ self::QUERY_VAR ] ) ) {
			return;
		}
		$key     = sanitize_text_field( wp_unslash( $_GET[ self::QUERY_VAR ] ) );
		$post_id = isset( $_GET['page_id'] ) ? absint( $_GET['page_id'] ) : ( isset( $_GET['p'] ) ? absint( $_GET['p'] ) : 0 );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! $post_id || '' === $key || ! self::is_valid( $post_id, $key ) ) {
			return;
		}

		$query->set( 'post_status', array_merge( array( 'publish' ), self::STATUSES ) );

		// A shared draft must never land in a page cache or a search index.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard constant page cache plugins read.
		}
		nocache_headers();
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
	}

	/**
	 * @param int    $post_id
	 * @param string $key
	 * @return bool
	 */
	private static function is_valid( $post_id, $key ) {
		$post = get_post( $post_id );
		if ( ! $post || ! in_array( $post->post_status, self::STATUSES, true ) || ! is_post_type_viewable( $post->post_type ) ) {
			return false;
		}
		$hash    = (string) get_post_meta( $post_id, self::META_HASH, true );
		$expires = (int) get_post_meta( $post_id, self::META_EXPIRES, true );

		return '' !== $hash && $expires > time() && hash_equals( $hash, hash( 'sha256', $key ) );
	}
}

/**
 * share-preview: a link anyone can open to see a draft before it is published.
 */
class LCAKE_Mcp_Share_Preview_Ability extends LCAKE_Mcp_Ability {

	protected function get_slug() {
		return 'share-preview';
	}

	protected function get_label() {
		return __( 'Share Draft Preview', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Makes a secret link that lets anyone see a DRAFT page or post without logging in, until it expires (default 48 hours, at most 7 days). Give it to the user so they can check the page on their phone or send it to a colleague before you publish. Making a new link replaces the old one; revoke true turns it off. Published pages do not need it.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'post_id' ),
			'properties' => array(
				'post_id' => array( 'type' => 'integer' ),
				'hours'   => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => LCAKE_Mcp_Share_Preview::MAX_HOURS, 'default' => LCAKE_Mcp_Share_Preview::DEFAULT_HOURS ),
				'revoke'  => array( 'type' => 'boolean', 'description' => 'Turn the link off instead of making one.' ),
			),
		);
	}

	protected function get_output_schema() {
		return array( 'type' => 'object' );
	}

	protected function get_annotations() {
		return array( 'readonly' => false, 'idempotent' => false, 'destructive' => false );
	}

	public function execute( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$post  = get_post( isset( $input['post_id'] ) ? (int) $input['post_id'] : 0 );
		if ( ! $post || 'trash' === $post->post_status ) {
			return new WP_Error( 'not_found', __( 'Post not found. Use list-pages for valid ids.', 'lc-addons-kit-for-elementor' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new WP_Error( 'forbidden', __( 'You are not allowed to edit this item.', 'lc-addons-kit-for-elementor' ), array( 'status' => 403 ) );
		}

		if ( ! empty( $input['revoke'] ) ) {
			LCAKE_Mcp_Share_Preview::revoke( $post->ID );
			return array( 'status' => 'success', 'post_id' => $post->ID, 'revoked' => true );
		}

		if ( 'publish' === $post->post_status ) {
			return array( 'status' => 'success', 'post_id' => $post->ID, 'url' => get_permalink( $post ), 'note' => 'This page is already published; its normal address works for everyone.' );
		}
		if ( ! in_array( $post->post_status, LCAKE_Mcp_Share_Preview::STATUSES, true ) || ! is_post_type_viewable( $post->post_type ) ) {
			return $this->bad_request( __( 'Only draft, pending, scheduled or private pages and posts can be shared.', 'lc-addons-kit-for-elementor' ) );
		}

		$link = LCAKE_Mcp_Share_Preview::create( $post, isset( $input['hours'] ) ? (int) $input['hours'] : LCAKE_Mcp_Share_Preview::DEFAULT_HOURS );

		return array(
			'status'  => 'success',
			'post_id' => $post->ID,
			'url'     => $link['url'],
			'expires' => $link['expires'],
			'note'    => 'Anyone with this link can see the draft until it expires. It is not indexed by search engines.',
		);
	}
}
