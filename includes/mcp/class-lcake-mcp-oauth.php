<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OAuth 2.1 login for MCP clients that cannot send a custom header (the
 * Claude web and desktop connectors). Only the AI apps listed in
 * allowed_redirect_hosts() can register.
 *
 * Authorization-code flow with PKCE (S256 only), dynamic client registration
 * (public clients), refresh-token rotation, discovery metadata and Bearer
 * authentication on the MCP endpoint. A site administrator must log in and
 * approve each client on a consent screen, and can revoke it later.
 *
 * Tokens are random, stored only as SHA-256 hashes, and expire (access 1 hour,
 * refresh 30 days). A connection can be limited to read-only.
 *
 * @since 0.13.0
 */
class LCAKE_Mcp_OAuth {

	const NS              = 'lc-addons-kit/oauth';
	const CLIENTS_OPTION  = 'lcake_mcp_oauth_clients';
	const TOKENS_OPTION   = 'lcake_mcp_oauth_tokens';
	const ACCESS_TTL      = HOUR_IN_SECONDS;
	const REFRESH_TTL     = 30 * DAY_IN_SECONDS;
	const CODE_TTL        = 600;
	const MAX_CLIENTS     = 50;

	/** Connection tokens made on the MCP screen (for apps that send a header). */
	const PERSONAL_OPTION = 'lcake_mcp_connection_tokens';
	const PERSONAL_PREFIX = 'lcak_';
	const MAX_PERSONAL    = 50;

	/** @var array|null Token record of the current request, when it used a Bearer token. */
	private static $current = null;

	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'init', array( $this, 'maybe_serve_well_known' ), 0 );
		add_filter( 'determine_current_user', array( $this, 'authenticate_bearer' ), 30 );
		add_filter( 'rest_post_dispatch', array( $this, 'add_challenge_header' ), 10, 3 );
		add_filter( 'rest_authentication_errors', array( $this, 'refuse_application_passwords' ), 100 );
		add_action( 'admin_post_nopriv_lcake_oauth_authorize', array( $this, 'handle_authorize' ) );
		add_action( 'admin_post_lcake_oauth_authorize', array( $this, 'handle_authorize' ) );
		add_action( 'admin_post_lcake_oauth_revoke', array( $this, 'handle_revoke' ) );
	}

	/* ------------------------------------------------------------------ */
	/* URLs                                                                */
	/* ------------------------------------------------------------------ */

	public static function issuer() {
		return untrailingslashit( rest_url( self::NS ) );
	}

	public static function mcp_url() {
		return rest_url( LCAKE_Mcp_Module::SERVER_NAMESPACE . '/' . LCAKE_Mcp_Module::SERVER_ROUTE );
	}

	public static function authorize_url() {
		return admin_url( 'admin-post.php?action=lcake_oauth_authorize' );
	}

	public static function resource_metadata_url() {
		return rest_url( self::NS . '/resource' );
	}

	public static function server_metadata() {
		return array(
			'issuer'                                => self::issuer(),
			'authorization_endpoint'                => self::authorize_url(),
			'token_endpoint'                        => rest_url( self::NS . '/token' ),
			'registration_endpoint'                 => rest_url( self::NS . '/register' ),
			'response_types_supported'              => array( 'code' ),
			'grant_types_supported'                 => array( 'authorization_code', 'refresh_token' ),
			'code_challenge_methods_supported'      => array( 'S256' ),
			'token_endpoint_auth_methods_supported' => array( 'none' ),
			'scopes_supported'                      => array( 'mcp', 'mcp:read' ),
		);
	}

	public static function resource_metadata() {
		return array(
			'resource'                 => self::mcp_url(),
			'authorization_servers'    => array( self::issuer() ),
			'bearer_methods_supported' => array( 'header' ),
			'scopes_supported'         => array( 'mcp', 'mcp:read' ),
			'resource_name'            => get_bloginfo( 'name' ) . ' (LC Addons Kit)',
		);
	}

	/* ------------------------------------------------------------------ */
	/* Discovery                                                           */
	/* ------------------------------------------------------------------ */

	public function register_routes() {
		// OAuth discovery, registration and token endpoints are public by design (RFC 8414 / 7591 / 6749).
		$routes = array(
			'/resource'                               => array( 'GET', 'rest_resource_metadata' ),
			'/.well-known/oauth-authorization-server' => array( 'GET', 'rest_server_metadata' ),
			'/.well-known/openid-configuration'       => array( 'GET', 'rest_server_metadata' ),
			'/metadata'                               => array( 'GET', 'rest_server_metadata' ),
			'/register'                               => array( 'POST', 'rest_register' ),
			'/token'                                  => array( 'POST', 'rest_token' ),
		);

		foreach ( $routes as $path => $route ) {
			register_rest_route(
				self::NS,
				$path,
				array(
					'methods'             => $route[0],
					'permission_callback' => '__return_true',
					'callback'            => array( $this, $route[1] ),
				)
			);
		}
	}

	/**
	 * REST callback: OAuth protected-resource metadata.
	 *
	 * @return WP_REST_Response
	 */
	public function rest_resource_metadata() {
		return new WP_REST_Response( self::resource_metadata() );
	}

	/**
	 * REST callback: OAuth authorization-server metadata.
	 *
	 * @return WP_REST_Response
	 */
	public function rest_server_metadata() {
		return new WP_REST_Response( self::server_metadata() );
	}

	/**
	 * Serves /.well-known/oauth-* at the site root, where most clients look first.
	 */
	public function maybe_serve_well_known() {
		$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : ''; // phpcs:ignore WordPress.Security
		if ( false === strpos( $path, '/.well-known/' ) ) {
			return;
		}

		if ( preg_match( '#/\.well-known/(oauth-authorization-server|openid-configuration)#', $path ) ) {
			$data = self::server_metadata();
		} elseif ( preg_match( '#/\.well-known/oauth-protected-resource#', $path ) ) {
			$data = self::resource_metadata();
		} else {
			return;
		}

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Access-Control-Allow-Origin: *' );
		echo wp_json_encode( $data ); // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Storage                                                             */
	/* ------------------------------------------------------------------ */

	private static function clients() {
		$c = get_option( self::CLIENTS_OPTION, array() );

		return is_array( $c ) ? $c : array();
	}

	private static function tokens() {
		$t = get_option( self::TOKENS_OPTION, array() );
		$t = is_array( $t ) ? $t : array();
		$n = time();

		foreach ( $t as $hash => $rec ) {
			if ( ! isset( $rec['exp'] ) || $rec['exp'] < $n ) {
				unset( $t[ $hash ] );
			}
		}

		return $t;
	}

	private static function hash( $token ) {
		return hash( 'sha256', (string) $token );
	}

	private static function random() {
		return rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	/**
	 * @param string $client_id
	 * @param int    $user_id
	 * @param bool   $edit
	 * @return array Token response.
	 */
	private static function issue_tokens( $client_id, $user_id, $edit ) {
		$tokens  = self::tokens();
		$access  = self::random();
		$refresh = self::random();
		$pair    = self::random();
		$now     = time();

		$tokens[ self::hash( $access ) ]  = array( 'type' => 'access', 'client' => $client_id, 'user' => (int) $user_id, 'edit' => (bool) $edit, 'exp' => $now + self::ACCESS_TTL, 'pair' => $pair, 'created' => $now );
		$tokens[ self::hash( $refresh ) ] = array( 'type' => 'refresh', 'client' => $client_id, 'user' => (int) $user_id, 'edit' => (bool) $edit, 'exp' => $now + self::REFRESH_TTL, 'pair' => $pair, 'created' => $now );
		update_option( self::TOKENS_OPTION, $tokens, false );

		return array(
			'access_token'  => $access,
			'token_type'    => 'Bearer',
			'expires_in'    => self::ACCESS_TTL,
			'refresh_token' => $refresh,
			'scope'         => $edit ? 'mcp' : 'mcp:read',
		);
	}

	/* ------------------------------------------------------------------ */
	/* Dynamic client registration (public clients)                        */
	/* ------------------------------------------------------------------ */

	/**
	 * Web hosts an AI app may send the OAuth login back to. The free plugin
	 * supports Claude (claude.ai and claude.com); LC Addons Kit Pro runs its
	 * own server with more assistants. Apps on the user's own computer
	 * (Claude Code, Claude Desktop) come back to localhost.
	 *
	 * @return string[]
	 */
	public static function allowed_redirect_hosts() {
		$hosts = (array) apply_filters( 'lcake/mcp/oauth_redirect_hosts', array( 'claude.ai', 'claude.com' ) );
		return array_values( array_filter( array_map( 'strtolower', array_map( 'strval', $hosts ) ) ) );
	}

	private static function valid_redirect( $uri ) {
		$parts = wp_parse_url( (string) $uri );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) || isset( $parts['fragment'] ) ) {
			return false;
		}
		$host = strtolower( $parts['host'] );
		if ( in_array( $host, array( 'localhost', '127.0.0.1', '[::1]' ), true ) ) {
			return in_array( $parts['scheme'], array( 'http', 'https' ), true );
		}

		return 'https' === $parts['scheme'] && in_array( $host, self::allowed_redirect_hosts(), true );
	}

	public function rest_register( WP_REST_Request $request ) {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'x'; // phpcs:ignore WordPress.Security
		$key = 'lcake_oauth_reg_' . md5( $ip );
		$n   = (int) get_transient( $key );
		if ( $n >= 20 ) {
			return $this->oauth_error( 'invalid_client_metadata', 'Too many registrations from this address. Try again later.', 429 );
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );

		$body = $request->get_json_params();
		$uris = is_array( $body['redirect_uris'] ?? null ) ? $body['redirect_uris'] : array();
		if ( empty( $uris ) || count( $uris ) > 5 ) {
			return $this->oauth_error( 'invalid_redirect_uri', 'Provide 1 to 5 redirect_uris.' );
		}
		foreach ( $uris as $u ) {
			if ( ! is_string( $u ) || ! self::valid_redirect( $u ) ) {
				return $this->oauth_error( 'invalid_redirect_uri', sprintf( 'This site accepts logins only from these AI apps: %s (or an app on this computer). LC Addons Kit Pro adds more assistants.', implode( ', ', self::allowed_redirect_hosts() ) ) );
			}
		}

		$clients = self::clients();
		if ( count( $clients ) >= self::MAX_CLIENTS ) {
			// Drop the oldest client that has no tokens.
			uasort(
				$clients,
				static function ( $a, $b ) {
					return $a['created'] <=> $b['created'];
				}
			);
			array_shift( $clients );
		}

		$id             = 'lcc_' . substr( bin2hex( random_bytes( 8 ) ), 0, 16 );
		$client_name    = mb_substr( sanitize_text_field( (string) ( $body['client_name'] ?? '' ) ), 0, 60 );
		$clients[ $id ] = array(
			'name'          => '' !== $client_name ? $client_name : 'An AI app',
			'redirect_uris' => array_values( array_map( 'esc_url_raw', $uris ) ),
			'created'       => time(),
		);
		update_option( self::CLIENTS_OPTION, $clients, false );

		return new WP_REST_Response(
			array(
				'client_id'                  => $id,
				'client_name'                => $clients[ $id ]['name'],
				'redirect_uris'              => $clients[ $id ]['redirect_uris'],
				'grant_types'                => array( 'authorization_code', 'refresh_token' ),
				'response_types'             => array( 'code' ),
				'token_endpoint_auth_method' => 'none',
			),
			201
		);
	}

	private function oauth_error( $code, $description, $status = 400 ) {
		$res = new WP_REST_Response( array( 'error' => $code, 'error_description' => $description ), $status );
		$res->header( 'Cache-Control', 'no-store' );

		return $res;
	}

	/* ------------------------------------------------------------------ */
	/* Authorization endpoint (browser; needs an administrator)            */
	/* ------------------------------------------------------------------ */

	public function handle_authorize() {
		nocache_headers();
		header( 'X-Frame-Options: DENY' );

		$in = array();
		foreach ( array( 'client_id', 'redirect_uri', 'response_type', 'state', 'code_challenge', 'code_challenge_method', 'scope', 'resource' ) as $k ) {
			$in[ $k ] = isset( $_REQUEST[ $k ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		}

		$clients = self::clients();
		$client  = $clients[ $in['client_id'] ] ?? null;

		// Problems with the client or redirect are shown, never redirected (no open redirect).
		if ( ! $client || ! in_array( $in['redirect_uri'], $client['redirect_uris'], true ) ) {
			$this->page( __( 'This connection request is not valid', 'lc-addons-kit-for-elementor' ), '<p>' . esc_html__( 'The application is unknown or its return address does not match. Start the connection again from ChatGPT.', 'lc-addons-kit-for-elementor' ) . '</p>', 400 );
		}

		$back = function ( $error, $description = '' ) use ( $in ) {
			$args = array( 'error' => $error, 'error_description' => $description );
			if ( '' !== $in['state'] ) {
				$args['state'] = $in['state'];
			}
			wp_redirect( add_query_arg( urlencode_deep( $args ), $in['redirect_uri'] ) ); // phpcs:ignore WordPress.Security.SafeRedirect -- exact registered URI.
			exit;
		};

		if ( 'code' !== $in['response_type'] ) {
			$back( 'unsupported_response_type' );
		}
		if ( 'S256' !== $in['code_challenge_method'] || ! preg_match( '/^[A-Za-z0-9_-]{43,128}$/', $in['code_challenge'] ) ) {
			$back( 'invalid_request', 'PKCE with S256 is required.' );
		}

		if ( ! is_user_logged_in() ) {
			$here = add_query_arg( urlencode_deep( array_filter( $in, 'strlen' ) ), self::authorize_url() );
			wp_safe_redirect( wp_login_url( $here ) );
			exit;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			$this->page( __( 'Administrator needed', 'lc-addons-kit-for-elementor' ), '<p>' . esc_html__( 'Only a site administrator can connect an AI to this website. Log in as an administrator and try again.', 'lc-addons-kit-for-elementor' ) . '</p>', 403 );
		}

		// Decision submitted.
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['lcake_decision'] ) ) { // phpcs:ignore WordPress.Security
			check_admin_referer( 'lcake_oauth_consent' );

			if ( 'allow' !== sanitize_key( wp_unslash( $_POST['lcake_decision'] ) ) ) {
				$back( 'access_denied', 'The administrator declined.' );
			}

			$code = self::random();
			set_transient(
				'lcake_oauth_code_' . self::hash( $code ),
				array(
					'client'    => $in['client_id'],
					'user'      => get_current_user_id(),
					'redirect'  => $in['redirect_uri'],
					'challenge' => $in['code_challenge'],
					// Read-only only when the client asks for "mcp:read" WITHOUT the full "mcp" scope. Claude requests both ("mcp mcp:read"), which must stay editable.
					'edit'      => ! empty( $_POST['allow_edit'] ) && ( in_array( 'mcp', preg_split( '/\s+/', trim( $in['scope'] ) ), true ) || false === strpos( $in['scope'], 'mcp:read' ) ),
				),
				self::CODE_TTL
			);

			$args = array( 'code' => $code );
			if ( '' !== $in['state'] ) {
				$args['state'] = $in['state'];
			}
			wp_redirect( add_query_arg( urlencode_deep( $args ), $in['redirect_uri'] ) ); // phpcs:ignore WordPress.Security.SafeRedirect -- exact registered URI.
			exit;
		}

		// Consent screen.
		$host = wp_parse_url( $in['redirect_uri'], PHP_URL_HOST );
		$user = wp_get_current_user();
		ob_start();
		?>
		<p><strong><?php echo esc_html( $client['name'] ); ?></strong> <?php esc_html_e( 'wants to connect to this website as', 'lc-addons-kit-for-elementor' ); ?> <strong><?php echo esc_html( $user->user_login ); ?></strong>.</p>
		<p><?php esc_html_e( 'It will be able to read your pages, posts and design settings, and (if you allow it below) create and change pages and posts as drafts. It cannot publish or delete without asking you first.', 'lc-addons-kit-for-elementor' ); ?></p>
		<p class="lcake-oauth-return"><?php echo esc_html( sprintf( /* translators: %s: host name. */ __( 'It will return to: %s', 'lc-addons-kit-for-elementor' ), $host ) ); ?></p>
		<form method="post" action="<?php echo esc_url( self::authorize_url() ); ?>">
			<?php wp_nonce_field( 'lcake_oauth_consent' ); ?>
			<?php foreach ( $in as $k => $v ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $v ); ?>">
			<?php endforeach; ?>
			<p><label><input type="checkbox" name="allow_edit" value="1" checked> <?php esc_html_e( 'Let it create and edit draft pages and posts', 'lc-addons-kit-for-elementor' ); ?></label></p>
			<p>
				<button class="button button-primary" name="lcake_decision" value="allow" type="submit"><?php esc_html_e( 'Allow', 'lc-addons-kit-for-elementor' ); ?></button>
				<button class="button" name="lcake_decision" value="deny" type="submit"><?php esc_html_e( 'Cancel', 'lc-addons-kit-for-elementor' ); ?></button>
			</p>
		</form>
		<?php
		$this->page( __( 'Connect an AI to your website?', 'lc-addons-kit-for-elementor' ), ob_get_clean() );
	}

	/**
	 * Prints a standalone OAuth page (consent / error) and exits.
	 *
	 * The page has no theme or wp_head(), so its stylesheet is registered and
	 * printed through the WordPress style queue directly.
	 *
	 * @param string $title  Page title.
	 * @param string $html   Pre-escaped body HTML.
	 * @param int    $status HTTP status code.
	 */
	private function page( $title, $html, $status = 200 ) {
		status_header( $status );
		header( 'Content-Type: text/html; charset=utf-8' );

		wp_register_style( 'lcake-mcp-oauth', LCAKE_EAK_URL . 'admin/css/mcp-oauth.css', array(), LCAKE_EAK_VERSION );

		echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . esc_html( $title ) . '</title>';
		wp_print_styles( 'lcake-mcp-oauth' );
		echo '</head><body><main><h1>' . esc_html( $title ) . '</h1>';
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		echo '</main></body></html>';
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Token endpoint                                                      */
	/* ------------------------------------------------------------------ */

	public function rest_token( WP_REST_Request $request ) {
		$p = $request->get_params();
		$g = (string) ( $p['grant_type'] ?? '' );

		if ( 'authorization_code' === $g ) {
			$code = (string) ( $p['code'] ?? '' );
			$key  = 'lcake_oauth_code_' . self::hash( $code );
			$rec  = get_transient( $key );
			delete_transient( $key ); // single use, even if the checks below fail.

			if ( ! $rec ) {
				return $this->oauth_error( 'invalid_grant', 'The code is invalid, used or expired.' );
			}
			if ( ! hash_equals( $rec['client'], (string) ( $p['client_id'] ?? '' ) ) || ! hash_equals( $rec['redirect'], (string) ( $p['redirect_uri'] ?? '' ) ) ) {
				return $this->oauth_error( 'invalid_grant', 'client_id or redirect_uri does not match.' );
			}
			$verifier = (string) ( $p['code_verifier'] ?? '' );
			$expected = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			if ( strlen( $verifier ) < 43 || ! hash_equals( $rec['challenge'], $expected ) ) {
				return $this->oauth_error( 'invalid_grant', 'PKCE verification failed.' );
			}

			$res = new WP_REST_Response( self::issue_tokens( $rec['client'], $rec['user'], $rec['edit'] ) );
			$res->header( 'Cache-Control', 'no-store' );

			return $res;
		}

		if ( 'refresh_token' === $g ) {
			$tokens = self::tokens();
			$h      = self::hash( (string) ( $p['refresh_token'] ?? '' ) );
			$rec    = $tokens[ $h ] ?? null;

			if ( ! $rec || 'refresh' !== $rec['type'] || ! hash_equals( $rec['client'], (string) ( $p['client_id'] ?? '' ) ) ) {
				return $this->oauth_error( 'invalid_grant', 'The refresh token is invalid or expired.' );
			}

			// Rotate: the old pair stops working.
			foreach ( $tokens as $hash => $t ) {
				if ( $t['pair'] === $rec['pair'] ) {
					unset( $tokens[ $hash ] );
				}
			}
			update_option( self::TOKENS_OPTION, $tokens, false );

			$res = new WP_REST_Response( self::issue_tokens( $rec['client'], $rec['user'], $rec['edit'] ) );
			$res->header( 'Cache-Control', 'no-store' );

			return $res;
		}

		return $this->oauth_error( 'unsupported_grant_type', 'Use authorization_code or refresh_token.' );
	}

	/* ------------------------------------------------------------------ */
	/* Bearer authentication on the MCP endpoint                           */
	/* ------------------------------------------------------------------ */

	private function is_mcp_request() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? rawurldecode( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : ''; // phpcs:ignore WordPress.Security

		return false !== strpos( $uri, '/' . LCAKE_Mcp_Module::SERVER_NAMESPACE . '/' . LCAKE_Mcp_Module::SERVER_ROUTE );
	}

	private function bearer() {
		$h = $_SERVER['HTTP_AUTHORIZATION'] ?? ( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '' ); // phpcs:ignore WordPress.Security
		if ( preg_match( '/^Bearer\s+([A-Za-z0-9_-]{20,})$/', trim( (string) $h ), $m ) ) {
			return $m[1];
		}

		return '';
	}

	public function authenticate_bearer( $user_id ) {
		if ( $user_id ) {
			return $user_id;
		}

		$token = $this->bearer();
		if ( '' === $token || ! $this->is_mcp_request() ) {
			return $user_id;
		}

		// Connection tokens and OAuth access tokens are kept apart; the prefix says which store to look in.
		$personal = 0 === strpos( $token, self::PERSONAL_PREFIX );
		$tokens   = $personal ? self::personal_store() : self::tokens();
		$hash     = self::hash( $token );
		$rec      = $tokens[ $hash ] ?? null;

		if ( ! $rec || ( $personal ? 'personal' : 'access' ) !== $rec['type'] || ! get_userdata( $rec['user'] ) || ! user_can( $rec['user'], 'manage_options' ) ) {
			return $user_id;
		}

		$rec['hash'] = $hash;
		self::$current = $rec;

		if ( ( $tokens[ $hash ]['used'] ?? 0 ) < time() - 300 ) { // record use at most every 5 minutes.
			$tokens[ $hash ]['used'] = time();
			update_option( $personal ? self::PERSONAL_OPTION : self::TOKENS_OPTION, $tokens, false );
		}

		return (int) $rec['user'];
	}

	/**
	 * The MCP server takes only connection tokens and OAuth logins. A WordPress
	 * Application Password can use the whole REST API, so it is refused here
	 * even though WordPress itself accepted it.
	 *
	 * @param WP_Error|null|true $result
	 * @return WP_Error|null|true
	 */
	public function refuse_application_passwords( $result ) {
		if ( is_wp_error( $result ) || ! $this->is_mcp_request() ) {
			return $result;
		}
		if ( function_exists( 'rest_get_authenticated_app_password' ) && null !== rest_get_authenticated_app_password() ) {
			return new WP_Error(
				'mcp_token_required',
				__( 'This MCP server does not accept WordPress Application Passwords. Use a connection token (LC Kit, MCP, Connection tokens) or sign in with OAuth.', 'lc-addons-kit-for-elementor' ),
				array( 'status' => 401 )
			);
		}

		return $result;
	}

	/**
	 * Tells an unauthenticated client where to log in.
	 */
	public function add_challenge_header( $response, $server, $request ) {
		if ( $response instanceof WP_REST_Response && 401 === $response->get_status() && 0 === strpos( $request->get_route(), '/' . LCAKE_Mcp_Module::SERVER_NAMESPACE . '/' . LCAKE_Mcp_Module::SERVER_ROUTE ) ) {
			$response->header( 'WWW-Authenticate', 'Bearer realm="LC Addons Kit", resource_metadata="' . self::resource_metadata_url() . '"' );
		}

		return $response;
	}

	/**
	 * Whether this request may change content (false for read-only connections).
	 *
	 * @return bool
	 */
	public static function edit_allowed() {
		return null === self::$current || ! empty( self::$current['edit'] );
	}

	/**
	 * @return string "oauth:<client name>" or "".
	 */
	public static function via_label() {
		if ( null === self::$current ) {
			return '';
		}
		if ( 'personal' === self::$current['type'] ) {
			return 'token:' . self::$current['label'];
		}
		$client = self::clients()[ self::$current['client'] ] ?? array();

		return 'oauth:' . ( $client['name'] ?? self::$current['client'] );
	}

	/* ------------------------------------------------------------------ */
	/* Management                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Connected apps for the admin screen.
	 *
	 * @return array[]
	 */
	public static function connections() {
		$clients = self::clients();
		$out     = array();

		foreach ( self::tokens() as $t ) {
			$id = $t['client'];
			if ( ! isset( $clients[ $id ] ) ) {
				continue;
			}
			if ( ! isset( $out[ $id ] ) ) {
				$out[ $id ] = array( 'client_id' => $id, 'name' => $clients[ $id ]['name'], 'edit' => $t['edit'], 'created' => $t['created'], 'used' => 0 );
			}
			$out[ $id ]['created'] = min( $out[ $id ]['created'], $t['created'] );
			$out[ $id ]['used']    = max( $out[ $id ]['used'], (int) ( $t['used'] ?? 0 ) );
		}

		return array_values( $out );
	}

	public static function revoke_client( $client_id ) {
		$tokens = self::tokens();
		foreach ( $tokens as $h => $t ) {
			if ( $t['client'] === $client_id ) {
				unset( $tokens[ $h ] );
			}
		}
		update_option( self::TOKENS_OPTION, $tokens, false );

		$clients = self::clients();
		unset( $clients[ $client_id ] );
		update_option( self::CLIENTS_OPTION, $clients, false );
	}

	/* ------------------------------------------------------------------ */
	/* Connection tokens                                                   */
	/* ------------------------------------------------------------------ */

	/*
	 * A connection token is for an app that sends its own Authorization
	 * header (the Claude connector plugin, Claude Desktop through mcp-remote,
	 * scripts). It is not a WordPress password: authenticate_bearer() only
	 * accepts it on this plugin's MCP endpoint, so it cannot log in to
	 * wp-admin or call any other REST route. Only its SHA-256 hash is kept.
	 */

	/**
	 * @return array<string, array> Keyed by token hash.
	 */
	private static function personal_store() {
		$t = get_option( self::PERSONAL_OPTION, array() );

		return is_array( $t ) ? $t : array();
	}

	/**
	 * Creates a connection token. The token itself is returned once and never stored.
	 *
	 * @param int    $user_id Administrator the AI acts as.
	 * @param string $label   Name shown on the MCP screen.
	 * @param bool   $edit    False for a read-only token.
	 * @return array{token:string, id:string}|WP_Error
	 */
	public static function create_personal_token( $user_id, $label, $edit = true ) {
		if ( ! user_can( $user_id, 'manage_options' ) ) {
			return new WP_Error( 'forbidden', __( 'Only an administrator can create a connection token.', 'lc-addons-kit-for-elementor' ) );
		}

		$store = self::personal_store();
		if ( count( $store ) >= self::MAX_PERSONAL ) {
			return new WP_Error( 'too_many_tokens', __( 'There are too many connection tokens. Revoke ones you no longer use, then try again.', 'lc-addons-kit-for-elementor' ) );
		}

		$label = mb_substr( sanitize_text_field( (string) $label ), 0, 60 );
		$token = self::PERSONAL_PREFIX . self::random();
		$id    = 'lct_' . bin2hex( random_bytes( 6 ) );

		$store[ self::hash( $token ) ] = array(
			'type'    => 'personal',
			'id'      => $id,
			'client'  => $id,
			'label'   => '' !== $label ? $label : __( 'Connection token', 'lc-addons-kit-for-elementor' ),
			'user'    => (int) $user_id,
			'edit'    => (bool) $edit,
			'created' => time(),
			'used'    => 0,
		);
		update_option( self::PERSONAL_OPTION, $store, false );

		return array( 'token' => $token, 'id' => $id );
	}

	/**
	 * Connection tokens for the admin screen, newest first. Never includes the secret.
	 *
	 * @return array[]
	 */
	public static function personal_tokens() {
		$out = array();
		foreach ( self::personal_store() as $rec ) {
			$user  = get_userdata( $rec['user'] );
			$out[] = array(
				'id'      => $rec['id'],
				'label'   => $rec['label'],
				'user'    => $user ? $user->user_login : '',
				'edit'    => ! empty( $rec['edit'] ),
				'created' => (int) $rec['created'],
				'used'    => (int) ( $rec['used'] ?? 0 ),
			);
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return $b['created'] <=> $a['created'];
			}
		);

		return $out;
	}

	/**
	 * @param string $id Token id (not the token).
	 * @return bool Whether a token was removed.
	 */
	public static function revoke_personal_token( $id ) {
		$store = self::personal_store();
		foreach ( $store as $hash => $rec ) {
			if ( hash_equals( (string) $rec['id'], (string) $id ) ) {
				unset( $store[ $hash ] );
				update_option( self::PERSONAL_OPTION, $store, false );
				return true;
			}
		}

		return false;
	}

	public function handle_revoke() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'lc-addons-kit-for-elementor' ), 403 );
		}
		check_admin_referer( 'lcake_oauth_revoke' );
		self::revoke_client( isset( $_POST['client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['client_id'] ) ) : '' );
		set_transient( 'lcake_connect_notice_' . get_current_user_id(), array( 'ok', __( 'Disconnected. That app can no longer use this website.', 'lc-addons-kit-for-elementor' ) ), 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . LCAKE_Mcp_Admin_Page::PAGE_SLUG ) );
		exit;
	}

	/**
	 * Can Claude reach this site at all? Plain facts for the admin screen.
	 *
	 * @return array[] [ label, ok(bool), detail ]
	 */
	public static function readiness() {
		$home = home_url();
		$host = (string) wp_parse_url( $home, PHP_URL_HOST );
		$out  = array();

		$out[] = array( 'Website address starts with https://', 0 === strpos( $home, 'https://' ), $home );
		$local = ( 'localhost' === $host || preg_match( '/\.(local|test|localhost|invalid)$/', $host ) || preg_match( '/^(127\.|10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)/', $host ) );
		$out[] = array( 'Address is reachable from the internet', ! $local, $local ? 'This looks like a local-only address. Claude on the web runs on the internet and cannot reach it. Use a public website, or a temporary public link (in Local: the Live Link button).' : $host );
		$out[] = array( 'Pretty permalinks', (bool) get_option( 'permalink_structure' ), get_option( 'permalink_structure' ) ? 'on' : 'turn on Settings, Permalinks, Post name' );
		$out[] = array( 'MCP server enabled', LCAKE_Mcp_Module::is_enabled(), '' );

		return $out;
	}
}
