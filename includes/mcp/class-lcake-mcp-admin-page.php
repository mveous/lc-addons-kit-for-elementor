<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin page for LC Addons Kit's MCP Integration.
 *
 * Provides a user-friendly, interactive control center for managing MCP connections:
 * - Direct AI setup prompt generation and manual configuration instructions.
 * - Multi-client wizard (Claude Code, Claude Desktop, Cursor, Codex, Custom HTTP).
 * - Real-time Application Password credential generator without page reload.
 * - Active connections manager with 1-click credential revocation.
 * - Interactive connection verification with test query suggestions and response validator.
 * - Server toggle, mutation permissions toggle ("Let AI edit content"), and endpoint diagnostics.
 * - Live tools and abilities explorer with parameter inspection.
 * - Integration status with Elementor Core's MCP server.
 *
 * @since 0.8.0
 */
class LCAKE_Mcp_Admin_Page {

	const PAGE_SLUG           = 'lcake-mcp';
	const PARENT_SLUG         = 'lcake_menu';
	const MUTATIONS_OPTION    = 'lcake_mcp_mutations_enabled';
	const APP_PASSWORD_PREFIX = 'LC Addons Kit MCP';
	const TRANSIENT_PREFIX    = 'lcake_mcp_new_password_';
	const CONSENT_META_KEY    = 'lcake_mcp_consent';
	const TEST_META_KEY       = 'lcake_mcp_test_completed';
	const REST_NAMESPACE      = 'lc-addons/v1';

	private $page_hook = '';

	/**
	 * Constructor. Registers admin page hooks, form fallbacks, and REST routes.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );

		// Completely suppress core & 3rd-party admin notices on this page
		add_action( 'admin_init', array( $this, 'suppress_all_admin_notices' ) );
		add_action( 'in_admin_header', array( $this, 'suppress_all_admin_notices' ), 1000 );
		add_action( 'admin_head', array( $this, 'suppress_all_admin_notices' ), 1000 );
		add_action( 'admin_notices', array( $this, 'suppress_all_admin_notices' ), -9999 );
		add_action( 'all_admin_notices', array( $this, 'suppress_all_admin_notices' ), -9999 );

		// Fallback handlers for standard POST submissions
		add_action( 'admin_post_lcake_mcp_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_lcake_mcp_create_app_password', array( $this, 'handle_create_app_password' ) );
		add_action( 'admin_post_lcake_mcp_revoke_app_password', array( $this, 'handle_revoke_app_password' ) );
	}

	/**
	 * Suppresses all WordPress, Elementor, and 3rd-party admin notices on the MCP page.
	 */
	public function suppress_all_admin_notices() {
		if ( isset( $_GET['page'] ) && self::PAGE_SLUG === sanitize_key( wp_unslash( $_GET['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check.
			remove_all_actions( 'admin_notices' );
			remove_all_actions( 'all_admin_notices' );
			remove_all_actions( 'user_admin_notices' );
			remove_all_actions( 'network_admin_notices' );
		}
	}

	/**
	 * Registers the MCP submenu page under the LC Kit menu.
	 */
	public function register_page() {
		$this->page_hook = add_submenu_page(
			self::PARENT_SLUG,
			__( 'LC Kit MCP', 'lc-addons-kit-for-elementor' ),
			__( 'MCP', 'lc-addons-kit-for-elementor' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Load the dashboard assets on its admin screen.
	 */
	public function enqueue_admin_assets( $hook_suffix ) {
		if ( $this->page_hook !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style( 'lcake-mcp-dashboard', LCAKE_EAK_URL . 'admin/css/mcp-dashboard.css', array( 'dashicons' ), LCAKE_EAK_VERSION );
		wp_enqueue_script( 'lcake-mcp-dashboard', LCAKE_EAK_URL . 'assets/js/lcake-mcp-dashboard.js', array(), LCAKE_EAK_VERSION, true );
	}

	/**
	 * Whether mutating MCP tools (insert/update) are allowed.
	 *
	 * @return bool
	 */
	public static function are_mutations_enabled() {
		$option_enabled = '1' === (string) get_option( self::MUTATIONS_OPTION, '0' );
		return (bool) apply_filters( LCAKE_Mcp_Module::MUTATIONS_FILTER, $option_enabled );
	}

	/**
	 * Checks whether the user has consented to MCP connections.
	 * Checks both LC Addons Kit consent and Elementor's MCP consent.
	 *
	 * @param int $user_id
	 * @return bool
	 */
	public static function has_user_consented( $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}
		if ( ! $user_id ) {
			return false;
		}

		// Check LC Addons Kit consent
		$lcake_consent = get_user_meta( $user_id, self::CONSENT_META_KEY, true );
		if ( ! empty( $lcake_consent['allowed'] ) ) {
			return true;
		}

		// Check Elementor MCP consent for synchronized behavior
		$elementor_consent = get_user_meta( $user_id, 'elementor_mcp_consent', true );
		if ( is_array( $elementor_consent ) && ! empty( $elementor_consent['allowed'] ) ) {
			return true;
		}
		if ( true === $elementor_consent || '1' === (string) $elementor_consent ) {
			return true;
		}

		return false;
	}

	/**
	 * Saves user consent across both LC Kit and Elementor MCP user meta.
	 *
	 * @param int  $user_id
	 * @param bool $allowed
	 * @return bool
	 */
	public static function save_user_consent( $user_id = 0, $allowed = true ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}
		if ( ! $user_id ) {
			return false;
		}

		$data = array(
			'allowed'   => (bool) $allowed,
			'timestamp' => time(),
		);

		update_user_meta( $user_id, self::CONSENT_META_KEY, $data );
		update_user_meta( $user_id, 'elementor_mcp_consent', $data );

		return true;
	}

	/**
	 * Checks user permission for admin actions.
	 *
	 * @param string $nonce_action
	 * @param string $nonce_field
	 */
	private function verify_access( $nonce_action, $nonce_field = '_wpnonce' ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage LC Addons Kit MCP settings.', 'lc-addons-kit-for-elementor' ), 403 );
		}

		check_admin_referer( $nonce_action, $nonce_field );
	}

	/**
	 * Redirects back to the MCP admin page with query args.
	 *
	 * @param array $query_args
	 */
	private function redirect_to_page( array $query_args = array() ) {
		$url = add_query_arg(
			array_merge( array( 'page' => self::PAGE_SLUG ), $query_args ),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Fallback POST handler for saving settings.
	 */
	public function handle_save_settings() {
		$this->verify_access( 'lcake_mcp_save_settings' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce checked by verify_access() (check_admin_referer).

		update_option( LCAKE_Mcp_Module::ENABLED_OPTION, isset( $_POST['lcake_mcp_enabled'] ) ? '1' : '0' );
		update_option( self::MUTATIONS_OPTION, isset( $_POST['lcake_mcp_mutations_enabled'] ) ? '1' : '0' );

		$this->redirect_to_page( array( 'updated' => '1' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Fallback POST handler for creating application passwords.
	 */
	public function handle_create_app_password() {
		$this->verify_access( 'lcake_mcp_create_app_password' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce checked by verify_access() (check_admin_referer).

		if ( empty( $_POST['lcake_mcp_consent'] ) ) {
			$this->redirect_to_page( array( 'mcp_error' => rawurlencode( __( 'Please confirm you understand what this connection allows before generating one.', 'lc-addons-kit-for-elementor' ) ) ) );
		}

		if ( ! class_exists( 'WP_Application_Passwords' ) ) {
			$this->redirect_to_page( array( 'mcp_error' => rawurlencode( __( 'Application passwords are not available on this site.', 'lc-addons-kit-for-elementor' ) ) ) );
		}

		$user_id = get_current_user_id();
		self::save_user_consent( $user_id, true );

		$clients = self::get_clients();
		$client  = isset( $_POST['lcake_mcp_client'] ) ? sanitize_key( wp_unslash( $_POST['lcake_mcp_client'] ) ) : 'other';
		if ( ! isset( $clients[ $client ] ) ) {
			$client = 'other';
		}

		$result = WP_Application_Passwords::create_new_application_password(
			$user_id,
			array(
				'name' => sprintf(
					'%s - %s (%s)',
					self::APP_PASSWORD_PREFIX,
					$clients[ $client ]['label'],
					date_i18n( 'Y-m-d H:i' )
				),
			)
		);

		if ( is_wp_error( $result ) ) {
			$this->redirect_to_page( array( 'mcp_error' => rawurlencode( $result->get_error_message() ) ) );
		}

		list( $password, $item ) = $result;

		set_transient(
			self::TRANSIENT_PREFIX . $user_id,
			array(
				'password' => $password,
				'uuid'     => $item['uuid'],
				'client'   => $client,
			),
			60
		);

		$this->redirect_to_page( array( 'created' => '1' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Fallback POST handler for revoking an application password.
	 */
	public function handle_revoke_app_password() {
		$this->verify_access( 'lcake_mcp_revoke_app_password' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce checked by verify_access() (check_admin_referer).

		$uuid = isset( $_POST['uuid'] ) ? sanitize_text_field( wp_unslash( $_POST['uuid'] ) ) : '';

		if ( $uuid && class_exists( 'WP_Application_Passwords' ) ) {
			WP_Application_Passwords::delete_application_password( get_current_user_id(), $uuid );
		}

		$this->redirect_to_page( array( 'revoked' => '1' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Registers REST API routes for MCP operations.
	 */
	public function register_rest_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/mcp/state',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'rest_get_state' ),
				'permission_callback' => array( $this, 'rest_check_permission' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/mcp/settings',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_update_settings' ),
				'permission_callback' => array( $this, 'rest_check_permission' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/mcp/generate-credentials',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_generate_credentials' ),
				'permission_callback' => array( $this, 'rest_check_permission' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/mcp/revoke-credential',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_revoke_credential' ),
				'permission_callback' => array( $this, 'rest_check_permission' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/mcp/validate-test',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_validate_test' ),
				'permission_callback' => array( $this, 'rest_check_permission' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/mcp/ping',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'rest_ping' ),
				'permission_callback' => array( $this, 'rest_check_permission' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/mcp/consent',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_save_consent' ),
				'permission_callback' => array( $this, 'rest_check_permission' ),
			)
		);
	}

	/**
	 * Permission callback for REST routes.
	 *
	 * @param WP_REST_Request $request
	 * @return bool|WP_Error
	 */
	public function rest_check_permission( $request ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error(
				'forbidden',
				__( 'You do not have permission to manage LC Addons Kit MCP.', 'lc-addons-kit-for-elementor' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Returns state payload via REST.
	 *
	 * @return WP_REST_Response
	 */
	/**
	 * Persists user consent via REST.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public function rest_save_consent( $request ) {
		$params  = $request->get_json_params();
		$allowed = isset( $params['consent'] ) ? (bool) $params['consent'] : true;
		$user_id = get_current_user_id();

		self::save_user_consent( $user_id, $allowed );

		return new WP_REST_Response(
			array(
				'success' => true,
				'consent' => $allowed,
				'message' => __( 'Consent saved successfully.', 'lc-addons-kit-for-elementor' ),
			),
			200
		);
	}

	public function rest_get_state() {
		$user_id   = get_current_user_id();
		$consent   = array( 'allowed' => self::has_user_consented( $user_id ) );
		$test_data = get_user_meta( $user_id, self::TEST_META_KEY, true );
		$module    = LCAKE_Mcp_Module::instance();

		$state = array(
			'is_active'             => LCAKE_Mcp_Module::is_active(),
			'is_enabled'            => LCAKE_Mcp_Module::is_enabled(),
			'mutations_enabled'     => self::are_mutations_enabled(),
			'elementor_mcp_active'  => LCAKE_Mcp_Module::is_elementor_mcp_active(),
			'endpoint'              => rest_url( LCAKE_Mcp_Module::SERVER_NAMESPACE . '/' . LCAKE_Mcp_Module::SERVER_ROUTE ),
			'server_name'           => 'lc-addons-kit',
			'consent'               => ! empty( $consent['allowed'] ),
			'test_completed'        => ! empty( $test_data['completed'] ),
			'connections'           => $this->get_connections(),
			'tools'                 => $module->get_tools_metadata(),
		);

		return new WP_REST_Response( array( 'success' => true, 'data' => $state ), 200 );
	}

	/**
	 * Updates settings via REST.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public function rest_update_settings( $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}

		if ( isset( $params['enabled'] ) ) {
			update_option( LCAKE_Mcp_Module::ENABLED_OPTION, $params['enabled'] ? '1' : '0' );
		}

		if ( isset( $params['mutations_enabled'] ) ) {
			update_option( self::MUTATIONS_OPTION, $params['mutations_enabled'] ? '1' : '0' );
		}

		if ( isset( $params['publish_allowed'] ) ) {
			update_option( LCAKE_Mcp_Security::PUBLISH_OPTION, $params['publish_allowed'] ? '1' : '0' );
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Settings updated successfully.', 'lc-addons-kit-for-elementor' ),
				'data'    => array(
					'is_enabled'        => LCAKE_Mcp_Module::is_enabled(),
					'mutations_enabled' => self::are_mutations_enabled(),
				),
			),
			200
		);
	}

	/**
	 * Generates application password credentials for a specific client via REST.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_generate_credentials( $request ) {
		if ( ! class_exists( 'WP_Application_Passwords' ) ) {
			return new WP_Error(
				'application_passwords_unavailable',
				__( 'WordPress Application Passwords are not available on this site. Please verify HTTPS or site configuration.', 'lc-addons-kit-for-elementor' ),
				array( 'status' => 400 )
			);
		}

		$user = wp_get_current_user();
		if ( ! $user || ! $user->exists() ) {
			return new WP_Error( 'invalid_user', __( 'Could not determine user.', 'lc-addons-kit-for-elementor' ), array( 'status' => 500 ) );
		}

		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}

		$client = isset( $params['client'] ) ? sanitize_key( $params['client'] ) : 'claude-desktop';
		$clients = self::get_clients();
		if ( ! isset( $clients[ $client ] ) ) {
			$client = 'claude-desktop';
		}

		// Update consent
		self::save_user_consent( $user->ID, true );

		$created = WP_Application_Passwords::create_new_application_password(
			$user->ID,
			array(
				'name' => sprintf(
					'%s - %s (%s)',
					self::APP_PASSWORD_PREFIX,
					$clients[ $client ]['label'],
					date_i18n( 'Y-m-d H:i' )
				),
			)
		);

		if ( is_wp_error( $created ) ) {
			return $created;
		}

		list( $password, $item ) = $created;

		$endpoint    = rest_url( LCAKE_Mcp_Module::SERVER_NAMESPACE . '/' . LCAKE_Mcp_Module::SERVER_ROUTE );
		$basic_token = base64_encode( $user->user_login . ':' . $password );
		$client_def  = $clients[ $client ];
		$snippet     = self::build_snippet( $client_def['format'], $endpoint, $basic_token );
		$prompt      = self::build_prompt( $client_def['format'], $client_def, $snippet, $endpoint, $basic_token );

		ob_start();
		$this->render_connect_files( $basic_token, $endpoint );
		$files_html = ob_get_clean();

		return new WP_REST_Response(
			array(
				'success' => true,
				'data'    => array(
					'password'           => WP_Application_Passwords::chunk_password( $password ),
					'raw_password'       => $password,
					'uuid'               => $item['uuid'],
					'username'           => $user->user_login,
					'encodedCredentials' => $basic_token,
					'client'             => $client,
					'endpoint'           => $endpoint,
					'snippet'            => $snippet,
					'prompt'             => $prompt,
					'files_html'         => $files_html,
					'connections'        => $this->get_connections(),
				),
			),
			200
		);
	}

	/**
	 * Revokes an application password via REST.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_revoke_credential( $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}

		$uuid = isset( $params['uuid'] ) ? sanitize_text_field( $params['uuid'] ) : '';
		if ( empty( $uuid ) ) {
			return new WP_Error( 'missing_uuid', __( 'No credential UUID provided.', 'lc-addons-kit-for-elementor' ), array( 'status' => 400 ) );
		}

		if ( class_exists( 'WP_Application_Passwords' ) ) {
			$deleted = WP_Application_Passwords::delete_application_password( get_current_user_id(), $uuid );
			if ( ! $deleted ) {
				return new WP_Error( 'delete_failed', __( 'Could not revoke the credential.', 'lc-addons-kit-for-elementor' ), array( 'status' => 500 ) );
			}
		}

		return new WP_REST_Response(
			array(
				'success'     => true,
				'message'     => __( 'Connection revoked successfully.', 'lc-addons-kit-for-elementor' ),
				'connections' => $this->get_connections(),
			),
			200
		);
	}

	/**
	 * Validates an AI client response via REST.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_validate_test( $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}

		$response_text = isset( $params['response'] ) ? trim( (string) $params['response'] ) : '';
		if ( empty( $response_text ) ) {
			return new WP_Error( 'empty_response', __( 'Please paste the response from your AI assistant.', 'lc-addons-kit-for-elementor' ), array( 'status' => 400 ) );
		}

		$user_id = get_current_user_id();
		$is_valid = $this->is_valid_test_response( $response_text );

		if ( $is_valid ) {
			$test_data = array(
				'completed' => true,
				'timestamp' => time(),
			);
			update_user_meta( $user_id, self::TEST_META_KEY, $test_data );

			return new WP_REST_Response(
				array(
					'success'  => true,
					'verified' => true,
					'message'  => __( 'Verification successful! Your AI client has connected to LC Addons Kit MCP.', 'lc-addons-kit-for-elementor' ),
				),
				200
			);
		}

		return new WP_REST_Response(
			array(
				'success'  => false,
				'verified' => false,
				'message'  => __( 'The response does not appear to contain valid MCP output or widget data. Please make sure your assistant called lc-addons-kit/list-widgets.', 'lc-addons-kit-for-elementor' ),
			),
			200
		);
	}

	/**
	 * Direct endpoint ping test.
	 *
	 * @return WP_REST_Response
	 */
	public function rest_ping() {
		$endpoint = rest_url( LCAKE_Mcp_Module::SERVER_NAMESPACE . '/' . LCAKE_Mcp_Module::SERVER_ROUTE );
		$is_active = LCAKE_Mcp_Module::is_active();
		$is_enabled = LCAKE_Mcp_Module::is_enabled();

		return new WP_REST_Response(
			array(
				'success'   => true,
				'endpoint'  => $endpoint,
				'is_active' => $is_active,
				'is_enabled'=> $is_enabled,
				'status'    => $is_enabled ? 'healthy' : 'disabled',
				'message'   => $is_enabled
					? __( 'Endpoint is active and listening for JSON-RPC MCP requests.', 'lc-addons-kit-for-elementor' )
					: __( 'Server is currently disabled in settings.', 'lc-addons-kit-for-elementor' ),
			),
			200
		);
	}

	/**
	 * Inspects whether a test response text appears to be legitimate MCP output.
	 *
	 * @param string $text
	 * @return bool
	 */
	private function is_valid_test_response( $text ) {
		// Clean code fences if present
		if ( preg_match( '/```(?:json)?\s*(.*?)```/is', $text, $matches ) ) {
			$candidate = trim( $matches[1] );
			$decoded = json_decode( $candidate, true );
			if ( JSON_ERROR_NONE === json_last_error() ) {
				return true;
			}
		}

		$decoded = json_decode( $text, true );
		if ( JSON_ERROR_NONE === json_last_error() ) {
			return true;
		}

		// Check for common widget and MCP keywords that indicate successful tool execution
		$signals = array(
			'lc-addons-kit',
			'heading',
			'button',
			'accordion',
			'widgets',
			'list-widgets',
			'get-widget-schema',
			'LC Addons',
		);

		$matched_count = 0;
		$lower = strtolower( $text );
		foreach ( $signals as $signal ) {
			if ( false !== strpos( $lower, strtolower( $signal ) ) ) {
				$matched_count++;
			}
		}

		return $matched_count >= 2;
	}

	/**
	 * Retrieves active connections for the current user.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function get_connections() {
		if ( ! class_exists( 'WP_Application_Passwords' ) ) {
			return array();
		}

		$all = WP_Application_Passwords::get_user_application_passwords( get_current_user_id() );
		$filtered = array();

		foreach ( $all as $pw ) {
			if ( 0 === strpos( $pw['name'], self::APP_PASSWORD_PREFIX ) ) {
				$client_name = 'Other';
				if ( preg_match( '/' . preg_quote( self::APP_PASSWORD_PREFIX, '/' ) . '\s*-\s*([^(]+)/i', $pw['name'], $m ) ) {
					$client_name = trim( $m[1] );
				}

				$filtered[] = array(
					'uuid'         => $pw['uuid'],
					'name'         => $pw['name'],
					'client_label' => $client_name,
					'created'      => $pw['created'],
					'created_fmt'  => date_i18n( 'Y-m-d H:i', $pw['created'] ),
					'last_used'    => $pw['last_used'],
					'last_used_fmt'=> $pw['last_used'] ? date_i18n( 'Y-m-d H:i', $pw['last_used'] ) : __( 'Never', 'lc-addons-kit-for-elementor' ),
				);
			}
		}

		return $filtered;
	}

	/**
	 * Client definitions supported by the setup wizard.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_clients() {
		return array(
			'claude-code'    => array(
				'label'       => __( 'Claude Code', 'lc-addons-kit-for-elementor' ),
				'icon'        => 'dashicons-terminal',
				'badge'       => 'CLI',
				'format'      => 'json',
				'intro'       => __( 'Claude Code is Anthropic\'s terminal agent. Add this to your project root or global Claude config.', 'lc-addons-kit-for-elementor' ),
				'paths'       => array(
					__( 'Project root', 'lc-addons-kit-for-elementor' ) => '.mcp.json',
					__( 'macOS / Linux', 'lc-addons-kit-for-elementor' ) => '~/.claude.json',
					__( 'Windows', 'lc-addons-kit-for-elementor' )       => '%USERPROFILE%\\.claude.json',
				),
			),
			'claude-desktop' => array(
				'label'       => __( 'Claude Desktop', 'lc-addons-kit-for-elementor' ),
				'icon'        => 'dashicons-desktop',
				'badge'       => 'Desktop App',
				'format'      => 'claude-desktop',
				'intro'       => __( 'Claude Desktop connects through an stdio bridge (npx mcp-remote). Paste into your Claude Desktop config.', 'lc-addons-kit-for-elementor' ),
				'paths'       => array(
					__( 'macOS', 'lc-addons-kit-for-elementor' )   => '~/Library/Application Support/Claude/claude_desktop_config.json',
					__( 'Windows', 'lc-addons-kit-for-elementor' ) => '%APPDATA%\\Claude\\claude_desktop_config.json',
				),
			),
			'cursor'         => array(
				'label'       => __( 'Cursor', 'lc-addons-kit-for-elementor' ),
				'icon'        => 'dashicons-editor-code',
				'badge'       => 'IDE / Editor',
				'format'      => 'cursor',
				'intro'       => __( 'Cursor connects natively over HTTP. Add to your project settings or global Cursor settings.', 'lc-addons-kit-for-elementor' ),
				'paths'       => array(
					__( 'Project', 'lc-addons-kit-for-elementor' ) => '.cursor/mcp.json',
					__( 'Global', 'lc-addons-kit-for-elementor' )  => '~/.cursor/mcp.json',
				),
			),
			'codex'          => array(
				'label'       => __( 'Codex CLI', 'lc-addons-kit-for-elementor' ),
				'icon'        => 'dashicons-media-code',
				'badge'       => 'TOML',
				'format'      => 'toml',
				'intro'       => __( 'Add this to your Codex configuration file. Exact keys can vary based on your Codex version.', 'lc-addons-kit-for-elementor' ),
				'paths'       => array(
					__( 'All platforms', 'lc-addons-kit-for-elementor' ) => '~/.codex/config.toml',
				),
			),
			'other'          => array(
				'label'       => __( 'Custom HTTP', 'lc-addons-kit-for-elementor' ),
				'icon'        => 'dashicons-admin-site-alt3',
				'badge'       => 'Generic',
				'format'      => 'curl',
				'intro'       => __( 'Any MCP client supporting HTTP transport with HTTP Basic Authentication can connect using this endpoint.', 'lc-addons-kit-for-elementor' ),
				'paths'       => array(),
			),
		);
	}

	/**
	 * Builds configuration snippet based on client format.
	 *
	 * @param string $format
	 * @param string $endpoint
	 * @param string $basic_token
	 * @return string
	 */
	public static function build_snippet( $format, $endpoint, $basic_token ) {
		switch ( $format ) {
			case 'toml':
				return sprintf(
					"[mcp_servers.lc-addons-kit]\nurl = \"%s\"\nheaders = { Authorization = \"Basic %s\" }",
					$endpoint,
					$basic_token
				);

			case 'claude-desktop':
				// mcp-remote rejects plain http:// URLs (except localhost) unless --allow-http is passed.
				$args = array( '-y', 'mcp-remote', $endpoint );
				if ( 0 === strpos( $endpoint, 'http://' ) ) {
					$args[] = '--allow-http';
				}
				$args[] = '--header';
				$args[] = 'Authorization: Basic ' . $basic_token;

				return wp_json_encode(
					array(
						'mcpServers' => array(
							'lc-addons-kit' => array(
								'command' => 'npx',
								'args'    => $args,
							),
						),
					),
					JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
				);

			case 'cursor':
				return wp_json_encode(
					array(
						'mcpServers' => array(
							'lc-addons-kit' => array(
								'url'     => $endpoint,
								'headers' => array(
									'Authorization' => 'Basic ' . $basic_token,
								),
							),
						),
					),
					JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
				);

			case 'curl':
				return sprintf(
					"curl -X POST \"%s\" \\\n  -H \"Authorization: Basic %s\" \\\n  -H \"Content-Type: application/json\" \\\n  -d '{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"initialize\",\"params\":{\"protocolVersion\":\"2024-11-05\",\"capabilities\":{},\"clientInfo\":{\"name\":\"test\",\"version\":\"1.0\"}}}'",
					$endpoint,
					$basic_token
				);

			case 'json':
			default:
				return wp_json_encode(
					array(
						'mcpServers' => array(
							'lc-addons-kit' => array(
								'type'    => 'http',
								'url'     => $endpoint,
								'headers' => array(
									'Authorization' => 'Basic ' . $basic_token,
								),
							),
						),
					),
					JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
				);
		}
	}

	/**
	 * Builds a ready-to-paste instruction prompt for the AI assistant.
	 *
	 * @param string $format
	 * @param array  $client
	 * @param string $snippet
	 * @param string $endpoint
	 * @param string $basic_token
	 * @return string
	 */
	public static function build_prompt( $format, array $client, $snippet, $endpoint, $basic_token ) {
		$verify = __( 'Once connected, call the "lc-addons-kit/list-widgets" tool and tell me what widgets were returned to verify our connection works.', 'lc-addons-kit-for-elementor' );

		switch ( $format ) {
			case 'toml':
				$paths = ! empty( $client['paths'] ) ? implode( ' ' . __( 'or', 'lc-addons-kit-for-elementor' ) . ' ', array_values( $client['paths'] ) ) : '~/.codex/config.toml';
				return sprintf(
					/* translators: 1: file path, 2: TOML snippet, 3: verify instruction */
					__( "Please connect to my remote MCP server for LC Addons Kit. Add this server block to my Codex config file (%1\$s), creating it if it does not exist yet:\n\n%2\$s\n\n%3\$s", 'lc-addons-kit-for-elementor' ),
					$paths,
					$snippet,
					$verify
				);

			case 'claude-desktop':
				$paths = ! empty( $client['paths'] ) ? implode( ' ' . __( 'or', 'lc-addons-kit-for-elementor' ) . ' ', array_values( $client['paths'] ) ) : 'claude_desktop_config.json';
				return sprintf(
					/* translators: 1: client name, 2: paths, 3: snippet, 4: verify instruction */
					__( "Please configure the LC Addons Kit MCP server for %1\$s. Add this server block to my %1\$s config file (%2\$s), merging it into \"mcpServers\" without removing other servers, then remind me to restart %1\$s:\n\n%3\$s\n\n%4\$s", 'lc-addons-kit-for-elementor' ),
					$client['label'],
					$paths,
					$snippet,
					$verify
				);

			case 'curl':
				return sprintf(
					/* translators: 1: endpoint URL, 2: base64 token, 3: verification instruction */
					__( "Please connect to a remote MCP server for LC Addons Kit using HTTP transport with HTTP Basic Auth.\n\nServer Name: lc-addons-kit\nEndpoint URL: %1\$s\nAuthorization Header: Basic %2\$s\n\n%3\$s", 'lc-addons-kit-for-elementor' ),
					$endpoint,
					$basic_token,
					$verify
				);

			case 'cursor':
			case 'json':
			default:
				$paths = ! empty( $client['paths'] ) ? implode( ' ' . __( 'or', 'lc-addons-kit-for-elementor' ) . ' ', array_values( $client['paths'] ) ) : __( 'your MCP config file', 'lc-addons-kit-for-elementor' );
				return sprintf(
					/* translators: 1: client name, 2: config paths, 3: JSON snippet, 4: verify instruction */
					__( "Please connect to my remote MCP server for LC Addons Kit. Add this configuration to my %1\$s MCP config file (%2\$s), merging it into \"mcpServers\" without removing other configured servers:\n\n%3\$s\n\n%4\$s", 'lc-addons-kit-for-elementor' ),
					$client['label'],
					$paths,
					$snippet,
					$verify
				);
		}
	}

	/**
	 * Messages left by the form handlers (other sites, ChatGPT disconnect).
	 */
	private function render_notices() {
		$uid = get_current_user_id();
		foreach ( array( 'lcake_tools_notice_', 'lcake_connect_notice_' ) as $prefix ) {
			$n = get_transient( $prefix . $uid );
			if ( $n ) {
				delete_transient( $prefix . $uid );
				echo '<div class="lcake-mcp-notice lcake-mcp-notice-' . ( 'error' === $n[0] ? 'error' : 'success' ) . '"><p>' . esc_html( $n[1] ) . '</p></div>';
			}
		}
	}

	/**
	 * The easy way to finish: a file to double-click (right after a connection is created).
	 *
	 * @param string $token    Basic token, empty when no connection was just created.
	 * @param string $endpoint
	 */
	private function render_connect_files( $token, $endpoint, $wrap = false ) {
		if ( $wrap ) {
			echo '<div id="lcake-connect-files">';
			$this->render_connect_files( $token, $endpoint );
			echo '</div>';
			return;
		}
		if ( '' === $token ) {
			?>
			<p class="lcake-connect-help">
				<?php esc_html_e( 'Use the Connect tab to set up Claude or ChatGPT with OAuth.', 'lc-addons-kit-for-elementor' ); ?>
			</p>
			<?php
			return;
		}

		$win  = base64_encode( LCAKE_Mcp_Connect_Files::windows_script( $endpoint, $token ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		$unix = base64_encode( LCAKE_Mcp_Connect_Files::unix_script( $endpoint, $token ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		$zip_data = LCAKE_Mcp_Connect_Files::claude_plugin_zip( home_url(), $token );
		?>
		<div class="lcake-legacy-download">
			<p class="lcake-download-title"><?php esc_html_e( 'Finish in two steps', 'lc-addons-kit-for-elementor' ); ?></p>
			<p class="lcake-download-step"><strong>1.</strong> <?php esc_html_e( 'Download the file for your computer and open it (double-click). It sets Claude up for you.', 'lc-addons-kit-for-elementor' ); ?></p>
			<p class="lcake-download-buttons">
				<a class="button button-primary" download="connect-claude.cmd" href="data:application/octet-stream;base64,<?php echo esc_attr( $win ); ?>"><?php esc_html_e( 'Download for Windows', 'lc-addons-kit-for-elementor' ); ?></a>
				<a class="button" download="connect-claude.command" href="data:application/octet-stream;base64,<?php echo esc_attr( $unix ); ?>"><?php esc_html_e( 'Download for Mac / Linux', 'lc-addons-kit-for-elementor' ); ?></a>
			</p>
			<p class="lcake-download-help"><?php esc_html_e( 'Windows may say "protected your PC": choose More info, then Run anyway. Mac: open Terminal and run  bash ~/Downloads/connect-claude.command', 'lc-addons-kit-for-elementor' ); ?></p>
			<p class="lcake-download-finish"><strong>2.</strong> <?php esc_html_e( 'Open Claude (restart it if it was open) and ask it to build a page.', 'lc-addons-kit-for-elementor' ); ?></p>
			<?php if ( '' !== $zip_data ) : ?>
				<p class="lcake-download-plugin">
					<?php esc_html_e( 'Prefer a Claude plugin? Download the connector zip. This website and the token are already inside it, so there is nothing to type. Keep it private.', 'lc-addons-kit-for-elementor' ); ?><br>
					<a class="button lcake-download-zip" download="LC-Claude-Plugin.zip" href="data:application/zip;base64,<?php echo esc_attr( base64_encode( $zip_data ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions ?>"><?php esc_html_e( 'Download connector zip', 'lc-addons-kit-for-elementor' ); ?></a>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render the recent AI activity log.
	 */
	private function render_recent_changes() {
		$log = LCAKE_Mcp_Security::get_log( 12 );
		?>
		<section class="lcake-card" aria-labelledby="lcake-changes-heading">
			<div class="lcake-card-header">
				<h2 id="lcake-changes-heading"><?php esc_html_e( 'Recent AI Changes', 'lc-addons-kit-for-elementor' ); ?></h2>
			</div>
			<?php if ( empty( $log ) ) : ?>
				<p class="lcake-log-empty"><?php esc_html_e( 'Nothing yet.', 'lc-addons-kit-for-elementor' ); ?></p>
			<?php else : ?>
				<?php foreach ( $log as $e ) : ?>
					<div class="lcake-log-entry">
						<?php echo $e['ok'] ? '&#10003;' : '&#10007;'; ?>
						<strong><?php echo esc_html( str_replace( 'lc-addons-kit/', '', $e['ability'] ) ); ?></strong>
						<?php echo $e['post_id'] ? esc_html( '#' . $e['post_id'] ) : ''; ?>
						<span class="lcake-log-meta"><?php echo esc_html( get_date_from_gmt( gmdate( 'Y-m-d H:i:s', strtotime( $e['time'] ) ), 'j M H:i' ) . ( ! empty( $e['via'] ) ? ' · ' . $e['via'] : '' ) . ( $e['ok'] || ! $e['error'] ? '' : ' · ' . $e['error'] ) ); ?></span>
					</div>
				<?php endforeach; ?>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Renders the MCP management admin page.
	 */
		public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'lc-addons-kit-for-elementor' ), 403 );
		}

		$is_active            = LCAKE_Mcp_Module::is_active();
		$is_enabled           = LCAKE_Mcp_Module::is_enabled();
		$mutations_enabled    = self::are_mutations_enabled();
		$endpoint             = rest_url( LCAKE_Mcp_Module::SERVER_NAMESPACE . '/' . LCAKE_Mcp_Module::SERVER_ROUTE );
		$connections = $this->get_connections();
		$oauth_connections = LCAKE_Mcp_OAuth::connections();
		$module               = LCAKE_Mcp_Module::instance();
		$tools                = $module->get_tools_metadata();

		$page_url = admin_url( 'admin.php?page=' . self::PAGE_SLUG );
		$tabs = array(
			'connect'        => array( __( 'Connect', 'lc-addons-kit-for-elementor' ), 'dashicons-admin-links' ),
			'abilities'      => array( __( 'Exposed Abilities', 'lc-addons-kit-for-elementor' ), 'dashicons-admin-tools' ),
			'recent-changes' => array( __( 'Recent AI Changes', 'lc-addons-kit-for-elementor' ), 'dashicons-backup' ),
			'other-sites'    => array( __( 'Other WordPress Sites', 'lc-addons-kit-for-elementor' ), 'dashicons-admin-site-alt3' ),
		);
		$view = isset( $_GET['view'] ) && is_string( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'connect'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab navigation.
		$view = isset( $tabs[ $view ] ) ? $view : 'connect';
		$config = array(
			'restUrl'           => esc_url_raw( rest_url( self::REST_NAMESPACE . '/mcp' ) ),
			'nonce'             => wp_create_nonce( 'wp_rest' ),
			'settingsUpdated'    => __( 'Settings updated successfully.', 'lc-addons-kit-for-elementor' ),
			'confirmRevoke'      => __( 'Are you sure you want to revoke this connection? Any assistant using this password will lose access immediately.', 'lc-addons-kit-for-elementor' ),
			'connectionRevoked'  => __( 'Connection revoked.', 'lc-addons-kit-for-elementor' ),
			'checking'           => __( 'Checking...', 'lc-addons-kit-for-elementor' ),
			'healthy'            => __( 'MCP Server is healthy and reachable.', 'lc-addons-kit-for-elementor' ),
			'unreachable'        => __( 'Endpoint unreachable.', 'lc-addons-kit-for-elementor' ),
			'copied'             => __( 'Copied!', 'lc-addons-kit-for-elementor' ),
			'clipboardSuccess'   => __( 'Copied to clipboard!', 'lc-addons-kit-for-elementor' ),
			'clipboardFallback'  => __( 'Copy to clipboard: Ctrl+C, Enter', 'lc-addons-kit-for-elementor' ),
		);
		?>
		<div class="wrap lcake-kit-wrap lcake-mcp-app" data-mcp-config="<?php echo esc_attr( wp_json_encode( $config ) ); ?>">
			<h1 class="screen-reader-text"><?php esc_html_e( 'LC Kit MCP', 'lc-addons-kit-for-elementor' ); ?></h1>
			<hr class="wp-header-end lcake-mcp-header-end" />
			<?php $this->render_notices(); ?>

			<!-- Header Bar - Widget Manager Header -->
			<header class="lcake-kit-header">
				<div class="lcake-kit-header-text">
					<h1><?php esc_html_e( 'LC Kit MCP', 'lc-addons-kit-for-elementor' ); ?></h1>
					<p><?php esc_html_e( 'Connect AI assistants to discover, inspect, and build with LC Kit widgets', 'lc-addons-kit-for-elementor' ); ?></p>
				</div>
			</header>

			<?php if ( ! $is_active ) : ?>
				<div class="lcake-card lcake-mcp-warning">
					<p class="lcake-mcp-warning-text"><?php esc_html_e( 'The WordPress Abilities API or MCP Adapter library was not found. Please ensure Elementor is installed and activated.', 'lc-addons-kit-for-elementor' ); ?></p>
				</div>
			<?php endif; ?>

			<!-- Main Content - Matches Widget Manager Flex -->
			<main class="lcake-kit-main-content">

				<nav class="lcake-dashboard-tabs" aria-label="<?php esc_attr_e( 'MCP dashboard', 'lc-addons-kit-for-elementor' ); ?>">
					<?php foreach ( $tabs as $key => $tab ) : ?>
						<a href="<?php echo esc_url( 'connect' === $key ? $page_url : add_query_arg( 'view', $key, $page_url ) ); ?>" <?php echo $view === $key ? 'aria-current="page"' : ''; ?>>
							<span class="dashicons <?php echo esc_attr( $tab[1] ); ?>" aria-hidden="true"></span>
							<?php echo esc_html( $tab[0] ); ?>
						</a>
					<?php endforeach; ?>
				</nav>

				<div class="lcake-main-col">
					<?php if ( 'connect' === $view ) : ?>
					<section class="lcake-card" aria-labelledby="lcake-connect-heading">
						<div class="lcake-card-header">
							<h2 id="lcake-connect-heading"><span class="dashicons dashicons-admin-links" aria-hidden="true"></span><?php esc_html_e( 'Connect an assistant', 'lc-addons-kit-for-elementor' ); ?></h2>
						</div>

						<div class="lcake-endpoint-box">
							<label for="lcake-endpoint-input"><?php esc_html_e( 'MCP server URL', 'lc-addons-kit-for-elementor' ); ?></label>
							<div class="lcake-endpoint-input-wrap">
								<input type="text" readonly value="<?php echo esc_attr( $endpoint ); ?>" id="lcake-endpoint-input" />
								<button type="button" class="button button-primary" data-mcp-copy>
									<?php esc_html_e( 'Copy URL', 'lc-addons-kit-for-elementor' ); ?>
								</button>
							</div>
						</div>

						<p class="lcake-connect-note"><?php esc_html_e( 'Enable the MCP server in Server Control. Both assistants need a publicly reachable HTTPS URL. Paste the URL into your assistant, then sign in to WordPress and approve access.', 'lc-addons-kit-for-elementor' ); ?></p>

						<div class="lcake-connect-grid">
							<section class="lcake-connect-guide">
								<h3><?php esc_html_e( 'Claude', 'lc-addons-kit-for-elementor' ); ?></h3>
								<ol>
									<li><?php esc_html_e( 'Open Customize, then Connectors. Choose Add and select the custom web connector option.', 'lc-addons-kit-for-elementor' ); ?></li>
									<li><?php esc_html_e( 'Name it LC Kit MCP and paste the server URL.', 'lc-addons-kit-for-elementor' ); ?></li>
									<li><?php esc_html_e( 'Choose Sign in now and Register automatically when asked for OAuth settings. Add the connector and approve access in WordPress.', 'lc-addons-kit-for-elementor' ); ?></li>
								</ol>
								<a href="https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Claude setup guide', 'lc-addons-kit-for-elementor' ); ?></a>
							</section>

							<section class="lcake-connect-guide">
								<h3><?php esc_html_e( 'ChatGPT', 'lc-addons-kit-for-elementor' ); ?></h3>
								<ol>
									<li><?php esc_html_e( 'On ChatGPT web, open Plugins, select the plus button, and choose Add custom MCP server.', 'lc-addons-kit-for-elementor' ); ?></li>
									<li><?php esc_html_e( 'Name it LC Kit MCP and paste the server URL.', 'lc-addons-kit-for-elementor' ); ?></li>
									<li><?php esc_html_e( 'Choose OAuth with dynamic client registration. Connect and approve access in WordPress when prompted.', 'lc-addons-kit-for-elementor' ); ?></li>
								</ol>
								<a href="https://developers.openai.com/api/docs/guides/custom-mcp-server" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'ChatGPT setup guide', 'lc-addons-kit-for-elementor' ); ?></a>
							</section>
						</div>

						<?php if ( 'https' !== wp_parse_url( $endpoint, PHP_URL_SCHEME ) ) : ?>
							<p class="lcake-connect-note"><?php esc_html_e( 'This server URL uses HTTP. Use a public HTTPS address before connecting Claude or ChatGPT.', 'lc-addons-kit-for-elementor' ); ?></p>
						<?php endif; ?>
						<?php if ( ! get_option( 'permalink_structure' ) ) : ?>
							<p class="lcake-connect-note"><?php esc_html_e( 'In WordPress Settings, open Permalinks and select Post name to enable OAuth discovery.', 'lc-addons-kit-for-elementor' ); ?></p>
						<?php endif; ?>
					</section>

					<?php if ( $oauth_connections || $connections ) : ?>
					<div class="lcake-card" id="lcake-active-connections">
						<div class="lcake-card-header">
							<h2><span class="dashicons dashicons-admin-users"></span><?php esc_html_e( 'Active MCP Connections', 'lc-addons-kit-for-elementor' ); ?></h2>
						</div>

						<div id="lcake-oauth-connections">
							<?php foreach ( $oauth_connections as $app ) : ?>
									<div class="lcake-conn-item">
										<div>
											<div class="lcake-conn-item-title"><span><?php echo esc_html( $app['name'] ); ?></span></div>
											<div class="lcake-conn-item-meta"><?php echo esc_html( ( $app['edit'] ? __( 'can edit drafts', 'lc-addons-kit-for-elementor' ) : __( 'read-only', 'lc-addons-kit-for-elementor' ) ) . ' · ' . ( $app['used'] ? sprintf( /* translators: %s: time difference. */ __( 'used %s ago', 'lc-addons-kit-for-elementor' ), human_time_diff( $app['used'] ) ) : __( 'not used yet', 'lc-addons-kit-for-elementor' ) ) ); ?></div>
										</div>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
											<input type="hidden" name="action" value="lcake_oauth_revoke">
											<input type="hidden" name="client_id" value="<?php echo esc_attr( $app['client_id'] ); ?>">
											<?php wp_nonce_field( 'lcake_oauth_revoke' ); ?>
											<button type="submit" class="lcake-btn lcake-btn-secondary lcake-btn-sm"><?php esc_html_e( 'Disconnect', 'lc-addons-kit-for-elementor' ); ?></button>
										</form>
									</div>
							<?php endforeach; ?>
						</div>
						<div id="lcake-connections-list">
							<?php foreach ( $connections as $conn ) : ?>
								<div class="lcake-conn-item" id="conn-<?php echo esc_attr( $conn['uuid'] ); ?>">
									<div>
										<div class="lcake-conn-item-title">
											<span><?php echo esc_html( $conn['name'] ); ?></span>
										</div>
										<div class="lcake-conn-item-meta">
											<?php
											/* translators: 1: date the connection was created, 2: date it was last used. */
											printf( esc_html__( 'Created: %1$s · Last used: %2$s', 'lc-addons-kit-for-elementor' ), esc_html( $conn['created_fmt'] ), esc_html( $conn['last_used_fmt'] ) );
											?>
										</div>
									</div>
									<button type="button" class="lcake-conn-revoke" title="<?php esc_attr_e( 'Revoke this connection', 'lc-addons-kit-for-elementor' ); ?>" data-mcp-revoke="<?php echo esc_attr( $conn['uuid'] ); ?>">
										<span class="dashicons dashicons-trash"></span>
									</button>
								</div>
							<?php endforeach; ?>
						</div>
					</div>
					<?php endif; ?>
					<?php elseif ( 'abilities' === $view ) : ?>
					<!-- Abilities & Tools Inspector Card -->
					<div class="lcake-card">
						<div class="lcake-card-header">
							<h2><span class="dashicons dashicons-admin-tools"></span><?php esc_html_e( 'Exposed Abilities', 'lc-addons-kit-for-elementor' ); ?></h2>
							<span class="lcake-badge lcake-badge-sync">
								<?php echo count( $tools ); ?> <?php esc_html_e( 'Tools', 'lc-addons-kit-for-elementor' ); ?>
							</span>
						</div>

						<p class="lcake-abilities-description">
							<?php esc_html_e( 'The following abilities are exposed over the MCP server for AI clients:', 'lc-addons-kit-for-elementor' ); ?>
						</p>

						<div id="lcake-tools-container">
							<?php foreach ( $tools as $tool ) : ?>
								<div class="lcake-tool-item">
									<div class="lcake-tool-header">
										<div class="lcake-tool-title-wrap">
											<span class="lcake-tool-name"><?php echo esc_html( $tool['id'] ); ?></span>
											<span class="lcake-tool-info" tabindex="0" aria-label="<?php echo esc_attr( $tool['description'] ); ?>">
												<span class="dashicons dashicons-info-outline"></span>
												<span class="lcake-tool-tooltip" role="tooltip"><?php echo esc_html( $tool['description'] ); ?></span>
											</span>
										</div>
									</div>
								</div>
							<?php endforeach; ?>
						</div>
					</div>
					<?php elseif ( 'recent-changes' === $view ) : ?>
						<?php $this->render_recent_changes(); ?>
					<?php elseif ( 'other-sites' === $view ) : ?>
						<section class="lcake-card" aria-labelledby="lcake-other-sites-heading">
							<div class="lcake-card-header">
								<h2 id="lcake-other-sites-heading"><?php esc_html_e( 'Other WordPress Sites', 'lc-addons-kit-for-elementor' ); ?></h2>
							</div>
							<?php ( new LCAKE_Mcp_Admin_Tools( false ) )->render(); ?>
						</section>
					<?php endif; ?>

				</div>

				<!-- Server settings sidebar -->
				<aside class="lcake-side-col" aria-labelledby="lcake-server-heading">

					<!-- Server Controls Card -->
					<div class="lcake-card">
						<div class="lcake-card-header">
							<h2 id="lcake-server-heading"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span><?php esc_html_e( 'Server Control', 'lc-addons-kit-for-elementor' ); ?></h2>
						</div>

						<div class="lcake-switch-row">
							<div class="lcake-switch-info">
								<strong><?php esc_html_e( 'MCP Server Active', 'lc-addons-kit-for-elementor' ); ?></strong>
								<span><?php esc_html_e( 'Enable or disable the remote MCP endpoint.', 'lc-addons-kit-for-elementor' ); ?></span>
							</div>
							<label class="lcake-toggle">
								<input type="checkbox" id="lcake-toggle-server" aria-label="<?php esc_attr_e( 'MCP Server Active', 'lc-addons-kit-for-elementor' ); ?>" <?php checked( $is_enabled ); ?> data-mcp-setting="enabled" />
								<span class="lcake-toggle-slider"></span>
							</label>
						</div>

						<div class="lcake-switch-row">
							<div class="lcake-switch-info">
								<div class="lcake-edit-heading">
									<strong><?php esc_html_e( 'Let AI Edit Content', 'lc-addons-kit-for-elementor' ); ?></strong>
									<p class="lcake-edit-requirement" id="lcake-edit-requirement"><?php esc_html_e( 'Required to edit', 'lc-addons-kit-for-elementor' ); ?></p>
								</div>
								<span><?php esc_html_e( 'Allow inserting and modifying widgets, not just reading schemas.', 'lc-addons-kit-for-elementor' ); ?></span>
							</div>
							<label class="lcake-toggle">
								<input type="checkbox" id="lcake-toggle-mutations" aria-label="<?php esc_attr_e( 'Let AI Edit Content', 'lc-addons-kit-for-elementor' ); ?>" aria-describedby="lcake-edit-requirement" <?php checked( $mutations_enabled ); ?> data-mcp-setting="mutations_enabled" />
								<span class="lcake-toggle-slider"></span>
							</label>
						</div>

						<div class="lcake-switch-row">
							<div class="lcake-switch-info">
								<strong><?php esc_html_e( 'Let AI Publish', 'lc-addons-kit-for-elementor' ); ?></strong>
								<span><?php esc_html_e( 'On: after you say yes in the chat, AI can publish what it built. It always builds drafts first and must ask you. Switch off if you want to publish yourself.', 'lc-addons-kit-for-elementor' ); ?></span>
							</div>
							<label class="lcake-toggle">
								<input type="checkbox" id="lcake-toggle-publish" aria-label="<?php esc_attr_e( 'Let AI Publish', 'lc-addons-kit-for-elementor' ); ?>" <?php checked( LCAKE_Mcp_Security::publishing_allowed() ); ?> data-mcp-setting="publish_allowed" />
								<span class="lcake-toggle-slider"></span>
							</label>
						</div>

						<div class="lcake-health-row">
								<button type="button" class="lcake-btn lcake-btn-secondary lcake-btn-sm lcake-health-button" data-mcp-ping>
									<span class="dashicons dashicons-heart lcake-health-icon"></span> <?php esc_html_e( 'Check Endpoint Health', 'lc-addons-kit-for-elementor' ); ?>
								</button>
								<span id="lcake-ping-status" class="lcake-health-status"></span>
							</div>

					</div>

				</aside>
			</main>

			<!-- Floating Toast -->
			<div class="lcake-toast" id="lcake-toast" role="status">
				<span class="dashicons dashicons-yes"></span>
				<span id="lcake-toast-msg"><?php esc_html_e( 'Copied to clipboard!', 'lc-addons-kit-for-elementor' ); ?></span>
			</div>

		</div>
		<?php
	}
}
