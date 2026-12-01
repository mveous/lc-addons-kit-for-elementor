<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * import-image: copies an image from a web address into the Media Library.
 */
class LCAKE_Mcp_Import_Image_Ability extends LCAKE_Mcp_Ability {

	protected function get_slug() {
		return 'import-image';
	}

	protected function get_label() {
		return __( 'Import Image', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Copies an image the USER gave you (a public https URL of a jpg, png, gif, webp or avif file) into the Media Library and returns its id and local URL. Use the returned "elementor" value as an Elementor image setting, e.g. image widget settings {"image": {"id": 12, "url": "..."}} or a container background_image. Never invent image URLs.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'url' ),
			'properties' => array(
				'url'     => array( 'type' => 'string', 'description' => 'Public URL of the image file.' ),
				'alt'     => array( 'type' => 'string', 'description' => 'Alt text describing the image.' ),
				'post_id' => array( 'type' => 'integer', 'description' => 'Attach to this page / post (optional).' ),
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
		return current_user_can( 'upload_files' );
	}

	public function execute( $input = array() ) {
		$input  = is_array( $input ) ? $input : array();
		$result = self::import( $input['url'] ?? '', $input['alt'] ?? '', isset( $input['post_id'] ) ? (int) $input['post_id'] : 0 );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'status'    => 'success',
			'elementor' => array( 'id' => $result['id'], 'url' => $result['url'] ),
		) + $result;
	}

	/**
	 * Downloads the image (wp_safe_remote_get: no private or local
	 * addresses) and adds it to the Media Library.
	 *
	 * @param string $url
	 * @param string $alt
	 * @param int    $post_id Attach to this post (0 = none).
	 * @return array|WP_Error { id, url, alt }
	 */
	public static function import( $url, $alt = '', $post_id = 0 ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			return new WP_Error( 'forbidden', __( 'Your role cannot add files to the site.', 'lc-addons-kit-for-elementor' ), array( 'status' => 403 ) );
		}
		$url = esc_url_raw( trim( (string) $url ), array( 'https', 'http' ) );
		if ( '' === $url ) {
			return new WP_Error( 'invalid_input', __( 'A valid image URL is required.', 'lc-addons-kit-for-elementor' ), array( 'status' => 400 ) );
		}
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( ! preg_match( '/\.(jpe?g|png|gif|webp|avif)$/i', $path ) && false === strpos( $url, 'images.unsplash.com' ) && false === strpos( $url, 'images.pexels.com' ) ) {
			return new WP_Error( 'invalid_input', __( 'The URL must point to an image file (jpg, png, gif, webp, avif). For an SVG use upload-svg.', 'lc-addons-kit-for-elementor' ), array( 'status' => 400 ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = download_url( $url, 30 );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}
		$name = sanitize_file_name( basename( $path ) );
		if ( ! preg_match( '/\.(jpe?g|png|gif|webp|avif)$/i', $name ) ) {
			$name .= '.jpg';
		}
		$check = wp_check_filetype_and_ext( $tmp, $name );
		if ( empty( $check['type'] ) || 0 !== strpos( $check['type'], 'image/' ) ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'invalid_input', __( 'That file is not an image this site accepts.', 'lc-addons-kit-for-elementor' ), array( 'status' => 400 ) );
		}
		$id = media_handle_sideload( array( 'name' => $name, 'tmp_name' => $tmp ), (int) $post_id );
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			return $id;
		}
		if ( '' !== (string) $alt ) {
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( (string) $alt ) );
		}

		return array(
			'id'  => (int) $id,
			'url' => (string) wp_get_attachment_url( $id ),
			'alt' => (string) $alt,
		);
	}
}
