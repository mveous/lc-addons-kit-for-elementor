<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Connections to OTHER WordPress sites that the owner wants AI to work on.
 *
 * These are separate from this site's own MCP login (a local Application
 * Password): a remote connection stores a credential for a different site,
 * encrypted at rest, never returned to any AI client, scoped ("read" and/or
 * "draft"), and revocable. All traffic uses wp_safe_remote_request(), so
 * private/internal addresses are refused, and HTTPS is required.
 *
 * @since 0.10.0
 */
class LCAKE_Mcp_Remote_Sites {

	const OPTION = 'lcake_mcp_remote_sites';

	/** Paths on the remote site that may be read or written. */
	const ALLOWED_TYPES = array( 'pages', 'posts' );

	/**
	 * @return string 32-byte key derived from the site's secret salts.
	 */
	private static function key() {
		return hash( 'sha256', wp_salt( 'auth' ) . wp_salt( 'secure_auth' ) . 'lcake-remote-sites', true );
	}

	/**
	 * @param string $plain
	 * @return string base64( nonce . ciphertext )
	 */
	public static function encrypt( $plain ) {
		if ( ! function_exists( 'sodium_crypto_secretbox' ) ) {
			return '';
		}
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		return base64_encode( $nonce . sodium_crypto_secretbox( (string) $plain, $nonce, self::key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	/**
	 * @param string $blob
	 * @return string Empty string when it cannot be decrypted.
	 */
	public static function decrypt( $blob ) {
		if ( ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
			return '';
		}
		$raw = base64_decode( (string) $blob, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::key() );

		return false === $plain ? '' : $plain;
	}

	/**
	 * @return array id => record (including the encrypted secret).
	 */
	private static function all() {
		$sites = get_option( self::OPTION, array() );

		return is_array( $sites ) ? $sites : array();
	}

	/**
	 * Public view of the saved sites: never contains the credential.
	 *
	 * @return array[]
	 */
	public static function list_sites() {
		$out = array();
		foreach ( self::all() as $id => $site ) {
			$out[] = array(
				'site_id'    => $id,
				'name'       => $site['name'],
				'url'        => $site['url'],
				'user'       => $site['user'],
				'scopes'     => $site['scopes'],
				'status'     => $site['status'] ?? 'untested',
				'last_check' => $site['last_check'] ?? '',
			);
		}

		return $out;
	}

	/**
	 * @param string   $name
	 * @param string   $url          Site address, https only.
	 * @param string   $user         Username on the remote site.
	 * @param string   $app_password Application Password from the remote site.
	 * @param string[] $scopes       "read" and/or "draft".
	 * @return string|WP_Error New site id.
	 */
	public static function add( $name, $url, $user, $app_password, array $scopes ) {
		$url = esc_url_raw( trim( (string) $url ), array( 'https' ) );
		if ( '' === $url || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			return new WP_Error( 'invalid_input', __( 'The site address must start with https://', 'lc-addons-kit-for-elementor' ) );
		}
		if ( '' === trim( (string) $user ) || '' === trim( (string) $app_password ) ) {
			return new WP_Error( 'invalid_input', __( 'Username and Application Password are required.', 'lc-addons-kit-for-elementor' ) );
		}

		$scopes = array_values( array_intersect( array( 'read', 'draft' ), array_map( 'sanitize_key', $scopes ) ) );
		if ( empty( $scopes ) ) {
			$scopes = array( 'read' );
		}

		$secret = self::encrypt( preg_replace( '/\s+/', '', (string) $app_password ) );
		if ( '' === $secret ) {
			return new WP_Error( 'encryption_unavailable', __( 'This server cannot encrypt credentials (PHP sodium is missing), so none was stored.', 'lc-addons-kit-for-elementor' ) );
		}

		$sites = self::all();
		$id    = 'site_' . substr( bin2hex( random_bytes( 4 ) ), 0, 8 );

		$name         = sanitize_text_field( $name );
		$sites[ $id ] = array(
			'name'   => '' !== $name ? $name : wp_parse_url( $url, PHP_URL_HOST ),
			'url'    => untrailingslashit( $url ),
			'user'   => sanitize_user( $user ),
			'secret' => $secret,
			'scopes' => $scopes,
			'status' => 'untested',
		);
		update_option( self::OPTION, $sites, false );

		return $id;
	}

	/**
	 * @param string $id
	 * @return bool
	 */
	public static function remove( $id ) {
		$sites = self::all();
		if ( ! isset( $sites[ $id ] ) ) {
			return false;
		}
		unset( $sites[ $id ] );
		update_option( self::OPTION, $sites, false );

		return true;
	}

	/**
	 * One request to a remote site's REST API. Only the pages and posts
	 * endpoints are reachable; writes are always created as drafts.
	 *
	 * @param string $id
	 * @param string $method GET or POST.
	 * @param string $route  e.g. "pages" or "users/me".
	 * @param array  $args   Query args (GET) or body (POST).
	 * @return array|WP_Error Decoded JSON body.
	 */
	public static function request( $id, $method, $route, array $args = array() ) {
		$sites = self::all();
		if ( ! isset( $sites[ $id ] ) ) {
			return new WP_Error( 'lcake_not_found', __( 'Unknown remote site.', 'lc-addons-kit-for-elementor' ), array( 'status' => 404 ) );
		}
		$site = $sites[ $id ];

		$allowed = 'users/me' === $route || in_array( preg_replace( '#/\d+$#', '', $route ), self::ALLOWED_TYPES, true );
		if ( ! $allowed ) {
			return new WP_Error( 'lcake_forbidden', __( 'That remote route is not allowed.', 'lc-addons-kit-for-elementor' ), array( 'status' => 403 ) );
		}
		if ( 'POST' === $method && ! in_array( 'draft', $site['scopes'], true ) ) {
			return new WP_Error( 'lcake_forbidden', __( 'This connection is read-only.', 'lc-addons-kit-for-elementor' ), array( 'status' => 403 ) );
		}

		$secret = self::decrypt( $site['secret'] );
		if ( '' === $secret ) {
			return new WP_Error( 'lcake_credentials', __( 'The stored credential cannot be read. Remove the site and add it again.', 'lc-addons-kit-for-elementor' ), array( 'status' => 500 ) );
		}

		$url = $site['url'] . '/wp-json/wp/v2/' . $route;
		$req = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Basic ' . base64_encode( $site['user'] . ':' . $secret ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
				'Accept'        => 'application/json',
			),
		);

		if ( 'GET' === $method ) {
			$url = add_query_arg( array_map( 'strval', $args ), $url );
		} else {
			$req['headers']['Content-Type'] = 'application/json';
			$req['body']                    = wp_json_encode( $args );
		}

		$res = wp_safe_remote_request( $url, $req );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( wp_remote_retrieve_body( $res ), true );

		if ( $code < 200 || $code >= 300 ) {
			$message = is_array( $body ) && ! empty( $body['message'] ) ? $body['message'] : 'HTTP ' . $code;

			return new WP_Error( 'remote_error', sprintf( 'Remote site said: %s', wp_strip_all_tags( $message ) ), array( 'status' => 502 ) );
		}

		return is_array( $body ) ? $body : array();
	}

	/**
	 * Tests a saved connection and records the result.
	 *
	 * @param string $id
	 * @return array|WP_Error
	 */
	public static function test( $id ) {
		$res   = self::request( $id, 'GET', 'users/me', array( 'context' => 'edit' ) );
		$sites = self::all();

		if ( isset( $sites[ $id ] ) ) {
			$sites[ $id ]['status']     = is_wp_error( $res ) ? 'failed' : 'ok';
			$sites[ $id ]['last_check'] = gmdate( 'c' );
			update_option( self::OPTION, $sites, false );
		}

		if ( is_wp_error( $res ) ) {
			return $res;
		}

		return array( 'connected' => true, 'user' => $res['name'] ?? '', 'can' => array_keys( array_filter( (array) ( $res['capabilities'] ?? array() ) ) ) ? true : false );
	}
}
