<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin page for LC Addons Kit's MCP Integration.
 *
 * Provides a user-friendly, interactive control center for managing MCP connections:
 * - Direct AI setup prompt generation and manual configuration instructions.
 * - Multi-client wizard (Claude Code, Claude Desktop).
 * - Connection tokens that work only on this plugin's MCP server (never a WordPress password).
 * - Active connections manager with 1-click revocation (OAuth apps and tokens).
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
	const TRANSIENT_PREFIX    = 'lcake_mcp_new_token_';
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
		add_action( 'admin_post_lcake_mcp_create_token', array( $this, 'handle_create_token' ) );
		add_action( 'admin_post_lcake_mcp_revoke_token', array( $this, 'handle_revoke_token' ) );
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
	 * Creates a connection token (form post from the Connect tab). The token
	 * is shown once on the next page load and then forgotten.
	 */
	public function handle_create_token() {
		$this->verify_access( 'lcake_mcp_create_token' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce checked by verify_access() (check_admin_referer).

		$user_id = get_current_user_id();
		$label   = isset( $_POST['lcake_token_label'] ) ? sanitize_text_field( wp_unslash( $_POST['lcake_token_label'] ) ) : '';
		$created = LCAKE_Mcp_OAuth::create_personal_token( $user_id, $label, ! empty( $_POST['lcake_token_edit'] ) );

		if ( is_wp_error( $created ) ) {
			set_transient( 'lcake_connect_notice_' . $user_id, array( 'error', $created->get_error_message() ), 60 );
			$this->redirect_to_page();
		}

		self::save_user_consent( $user_id, true );
		set_transient( self::TRANSIENT_PREFIX . $user_id, $created['token'], 120 );

		$this->redirect_to_page( array( 'token' => 'new' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Revokes a connection token.
	 */
	public function handle_revoke_token() {
		$this->verify_access( 'lcake_mcp_revoke_token' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce checked by verify_access() (check_admin_referer).

		$id = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
		$this->revoke_any( $id );
		set_transient( 'lcake_connect_notice_' . get_current_user_id(), array( 'ok', __( 'Revoked. Apps using that token can no longer reach this website.', 'lc-addons-kit-for-elementor' ) ), 60 );

		$this->redirect_to_page();
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * @param string $id Connection token id.
	 * @return bool
	 */
	private function revoke_any( $id ) {
		return '' !== $id && LCAKE_Mcp_OAuth::revoke_personal_token( $id );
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
			'connections'           => LCAKE_Mcp_OAuth::personal_tokens(),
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
	 * Creates a connection token for a specific client via REST. The token
	 * works only on this plugin's MCP endpoint, never as a WordPress login.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_generate_credentials( $request ) {
		$user = wp_get_current_user();
		if ( ! $user || ! $user->exists() ) {
			return new WP_Error( 'invalid_user', __( 'Could not determine user.', 'lc-addons-kit-for-elementor' ), array( 'status' => 500 ) );
		}

		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}

		$client  = isset( $params['client'] ) ? sanitize_key( $params['client'] ) : 'claude-desktop';
		$clients = self::get_clients();
		if ( ! isset( $clients[ $client ] ) ) {
			$client = 'claude-desktop';
		}

		$created = LCAKE_Mcp_OAuth::create_personal_token(
			$user->ID,
			sprintf( '%s (%s)', $clients[ $client ]['label'], date_i18n( 'Y-m-d H:i' ) ),
			! isset( $params['edit'] ) || (bool) $params['edit']
		);
		if ( is_wp_error( $created ) ) {
			$created->add_data( array( 'status' => 400 ) );
			return $created;
		}

		self::save_user_consent( $user->ID, true );

		$token      = $created['token'];
		$endpoint   = rest_url( LCAKE_Mcp_Module::SERVER_NAMESPACE . '/' . LCAKE_Mcp_Module::SERVER_ROUTE );
		$client_def = $clients[ $client ];
		$snippet    = self::build_snippet( $client_def['format'], $endpoint, $token );
		$prompt     = self::build_prompt( $client_def['format'], $client_def, $snippet, $endpoint, $token );

		ob_start();
		$this->render_connect_files( $token, $endpoint );
		$files_html = ob_get_clean();

		return new WP_REST_Response(
			array(
				'success' => true,
				'data'    => array(
					'token'       => $token,
					'id'          => $created['id'],
					'client'      => $client,
					'endpoint'    => $endpoint,
					'snippet'     => $snippet,
					'prompt'      => $prompt,
					'files_html'  => $files_html,
					'connections' => LCAKE_Mcp_OAuth::personal_tokens(),
				),
			),
			200
		);
	}

	/**
	 * Revokes a connection token via REST.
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

		if ( ! $this->revoke_any( $uuid ) ) {
			return new WP_Error( 'delete_failed', __( 'Could not revoke the credential.', 'lc-addons-kit-for-elementor' ), array( 'status' => 404 ) );
		}

		return new WP_REST_Response(
			array(
				'success'     => true,
				'message'     => __( 'Connection revoked successfully.', 'lc-addons-kit-for-elementor' ),
				'connections' => LCAKE_Mcp_OAuth::personal_tokens(),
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
	 * Client definitions supported by the setup wizard.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_clients() {
		$clients = array(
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
		);

		/**
		 * Desktop and terminal AI apps the setup wizard knows. The free
		 * plugin ships Claude Code and Claude Desktop; LC Addons Kit Pro
		 * adds Cursor, Codex and any HTTP client.
		 *
		 * @param array $clients
		 */
		return (array) apply_filters( 'lcake/mcp/clients', $clients );
	}

	/**
	 * Web AI assistants shown on the Connect tab. They log in with OAuth,
	 * so each one must also be allowed in LCAKE_Mcp_OAuth::allowed_redirect_hosts().
	 * The free plugin ships Claude; LC Addons Kit Pro adds ChatGPT and others.
	 *
	 * @return array<string, array{label:string, steps:string[], guide_url:string, guide_label:string}>
	 */
	public static function get_providers() {
		$providers = array(
			'claude' => array(
				'label'       => __( 'Claude', 'lc-addons-kit-for-elementor' ),
				'steps'       => array(
					__( 'Open Customize, then Connectors. Choose Add and select the custom web connector option.', 'lc-addons-kit-for-elementor' ),
					__( 'Name it LC Kit MCP and paste the server URL.', 'lc-addons-kit-for-elementor' ),
					__( 'Choose Sign in now and Register automatically when asked for OAuth settings. Add the connector and approve access in WordPress.', 'lc-addons-kit-for-elementor' ),
				),
				'guide_url'   => 'https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp',
				'guide_label' => __( 'Claude setup guide', 'lc-addons-kit-for-elementor' ),
			),
		);

		/**
		 * @param array $providers
		 */
		return (array) apply_filters( 'lcake/mcp/providers', $providers );
	}

	/**
	 * Builds configuration snippet based on client format.
	 *
	 * @param string $format
	 * @param string $endpoint
	 * @param string $token
	 * @return string
	 */
	public static function build_snippet( $format, $endpoint, $token ) {
		switch ( $format ) {
			case 'toml':
				return sprintf(
					"[mcp_servers.lc-addons-kit]\nurl = \"%s\"\nheaders = { Authorization = \"Bearer %s\" }",
					$endpoint,
					$token
				);

			case 'claude-desktop':
				// mcp-remote rejects plain http:// URLs (except localhost) unless --allow-http is passed.
				$args = array( '-y', 'mcp-remote', $endpoint );
				if ( 0 === strpos( $endpoint, 'http://' ) ) {
					$args[] = '--allow-http';
				}
				$args[] = '--header';
				$args[] = 'Authorization: Bearer ' . $token;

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
									'Authorization' => 'Bearer ' . $token,
								),
							),
						),
					),
					JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
				);

			case 'curl':
				return sprintf(
					"curl -X POST \"%s\" \\\n  -H \"Authorization: Bearer %s\" \\\n  -H \"Content-Type: application/json\" \\\n  -d '{\"jsonrpc\":\"2.0\",\"id\":1,\"method\":\"initialize\",\"params\":{\"protocolVersion\":\"2024-11-05\",\"capabilities\":{},\"clientInfo\":{\"name\":\"test\",\"version\":\"1.0\"}}}'",
					$endpoint,
					$token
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
									'Authorization' => 'Bearer ' . $token,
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
	 * @param string $token
	 * @return string
	 */
	public static function build_prompt( $format, array $client, $snippet, $endpoint, $token ) {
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
					/* translators: 1: endpoint URL, 2: connection token, 3: verification instruction */
					__( "Please connect to a remote MCP server for LC Addons Kit using HTTP transport with a Bearer token.\n\nServer Name: lc-addons-kit\nEndpoint URL: %1\$s\nAuthorization Header: Bearer %2\$s\n\n%3\$s", 'lc-addons-kit-for-elementor' ),
					$endpoint,
					$token,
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
	 * Messages left by the form handlers (disconnecting an assistant).
	 */
	private function render_notices() {
		$uid = get_current_user_id();
		foreach ( array( 'lcake_connect_notice_' ) as $prefix ) {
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
	 * @param string $token    Connection token, empty when none was just created.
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
				<?php esc_html_e( 'Use the Connect tab to set up Claude with OAuth.', 'lc-addons-kit-for-elementor' ); ?>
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
	 * Connection tokens card: create one, see it once, list and revoke.
	 *
	 * A connection token works only on this plugin's MCP server. It is not a
	 * WordPress password: it cannot log in to wp-admin or use any other part
	 * of the REST API.
	 *
	 * @param string $endpoint  MCP server URL.
	 * @param string $new_token Token created on the previous request, or ''.
	 */
	private function render_tokens( $endpoint, $new_token ) {
		$tokens = LCAKE_Mcp_OAuth::personal_tokens();
		?>
		<section class="lcake-card" id="lcake-connection-tokens" aria-labelledby="lcake-tokens-heading">
			<div class="lcake-card-header">
				<h2 id="lcake-tokens-heading"><span class="dashicons dashicons-admin-network" aria-hidden="true"></span><?php esc_html_e( 'Connection tokens', 'lc-addons-kit-for-elementor' ); ?></h2>
			</div>
			<p class="lcake-connect-note"><?php esc_html_e( 'For apps that ask for a token instead of a sign-in, such as the LC Claude connector plugin or Claude Desktop. A token only works with this plugin\'s MCP server and only for the tools listed under Exposed Abilities. It cannot log in to WordPress or use any other part of the site.', 'lc-addons-kit-for-elementor' ); ?></p>

			<?php if ( '' !== $new_token ) : ?>
				<div class="lcake-endpoint-box">
					<label for="lcake-new-token"><?php esc_html_e( 'Your new token. Copy it now: it is shown only once.', 'lc-addons-kit-for-elementor' ); ?></label>
					<div class="lcake-endpoint-input-wrap">
						<input type="text" readonly value="<?php echo esc_attr( $new_token ); ?>" id="lcake-new-token" />
						<button type="button" class="button button-primary" data-mcp-copy-target="lcake-new-token"><?php esc_html_e( 'Copy token', 'lc-addons-kit-for-elementor' ); ?></button>
					</div>
				</div>
				<div class="lcake-endpoint-box">
					<label for="lcake-token-command"><?php esc_html_e( 'Claude Code: or run this command to connect with the token.', 'lc-addons-kit-for-elementor' ); ?></label>
					<div class="lcake-endpoint-input-wrap">
						<input type="text" readonly value="<?php echo esc_attr( 'claude mcp add --transport http --scope user lc-addons-kit ' . $endpoint . ' --header "Authorization: Bearer ' . $new_token . '"' ); ?>" id="lcake-token-command" />
						<button type="button" class="button" data-mcp-copy-target="lcake-token-command"><?php esc_html_e( 'Copy command', 'lc-addons-kit-for-elementor' ); ?></button>
					</div>
				</div>
				<?php $this->render_connect_files( $new_token, $endpoint ); ?>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="lcake-token-form">
				<input type="hidden" name="action" value="lcake_mcp_create_token">
				<?php wp_nonce_field( 'lcake_mcp_create_token' ); ?>
				<p>
					<label for="lcake-token-label"><?php esc_html_e( 'Name', 'lc-addons-kit-for-elementor' ); ?></label>
					<input type="text" name="lcake_token_label" id="lcake-token-label" maxlength="60" placeholder="<?php esc_attr_e( 'For example: Claude on my laptop', 'lc-addons-kit-for-elementor' ); ?>" />
				</p>
				<p><label><input type="checkbox" name="lcake_token_edit" value="1" checked> <?php esc_html_e( 'Let it create and edit draft pages and posts (otherwise read-only)', 'lc-addons-kit-for-elementor' ); ?></label></p>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Create token', 'lc-addons-kit-for-elementor' ); ?></button></p>
			</form>

			<?php foreach ( $tokens as $t ) : ?>
				<div class="lcake-conn-item" id="conn-<?php echo esc_attr( $t['id'] ); ?>">
					<div>
						<div class="lcake-conn-item-title"><span><?php echo esc_html( $t['label'] ); ?></span></div>
						<div class="lcake-conn-item-meta">
							<?php
							echo esc_html(
								implode(
									' · ',
									array_filter(
										array(
											$t['edit'] ? __( 'can edit drafts', 'lc-addons-kit-for-elementor' ) : __( 'read-only', 'lc-addons-kit-for-elementor' ),
											$t['user'] ? sprintf( /* translators: %s: user name. */ __( 'acts as %s', 'lc-addons-kit-for-elementor' ), $t['user'] ) : '',
											sprintf( /* translators: %s: date. */ __( 'created %s', 'lc-addons-kit-for-elementor' ), date_i18n( 'Y-m-d H:i', $t['created'] ) ),
											$t['used'] ? sprintf( /* translators: %s: time difference. */ __( 'used %s ago', 'lc-addons-kit-for-elementor' ), human_time_diff( $t['used'] ) ) : __( 'not used yet', 'lc-addons-kit-for-elementor' ),
										)
									)
								)
							);
							?>
						</div>
					</div>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="lcake_mcp_revoke_token">
						<input type="hidden" name="id" value="<?php echo esc_attr( $t['id'] ); ?>">
						<?php wp_nonce_field( 'lcake_mcp_revoke_token' ); ?>
						<button type="submit" class="lcake-btn lcake-btn-secondary lcake-btn-sm"><?php esc_html_e( 'Revoke', 'lc-addons-kit-for-elementor' ); ?></button>
					</form>
				</div>
			<?php endforeach; ?>
		</section>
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
		$oauth_connections = LCAKE_Mcp_OAuth::connections();
		$new_token = '';
		if ( isset( $_GET['token'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- shows a token this user just created; nothing changes.
			$new_token = (string) get_transient( self::TRANSIENT_PREFIX . get_current_user_id() );
			delete_transient( self::TRANSIENT_PREFIX . get_current_user_id() );
		}
		$module               = LCAKE_Mcp_Module::instance();
		$tools                = $module->get_tools_metadata();

		$page_url = admin_url( 'admin.php?page=' . self::PAGE_SLUG );
		$tabs = array(
			'connect'        => array( __( 'Connect', 'lc-addons-kit-for-elementor' ), 'dashicons-admin-links' ),
			'abilities'      => array( __( 'Exposed Abilities', 'lc-addons-kit-for-elementor' ), 'dashicons-admin-tools' ),
			'recent-changes' => array( __( 'Recent AI Changes', 'lc-addons-kit-for-elementor' ), 'dashicons-backup' ),
		);
		$view = isset( $_GET['view'] ) && is_string( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'connect'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab navigation.
		$view = isset( $tabs[ $view ] ) ? $view : 'connect';
		$config = array(
			'restUrl'           => esc_url_raw( rest_url( self::REST_NAMESPACE . '/mcp' ) ),
			'nonce'             => wp_create_nonce( 'wp_rest' ),
			'settingsUpdated'    => __( 'Settings updated successfully.', 'lc-addons-kit-for-elementor' ),
			'confirmRevoke'      => __( 'Are you sure you want to revoke this connection? Any assistant using it will lose access immediately.', 'lc-addons-kit-for-elementor' ),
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
					<p><?php esc_html_e( 'Connect Claude to discover, inspect, and build with LC Kit widgets', 'lc-addons-kit-for-elementor' ); ?></p>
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

						<div class="lcake-endpoint-box">
							<label for="lcake-claude-code-input"><?php esc_html_e( 'Claude Code: run this command in your terminal, then type /mcp in Claude Code and sign in to WordPress.', 'lc-addons-kit-for-elementor' ); ?></label>
							<div class="lcake-endpoint-input-wrap">
								<input type="text" readonly value="<?php echo esc_attr( 'claude mcp add --transport http --scope user lc-addons-kit ' . $endpoint ); ?>" id="lcake-claude-code-input" />
								<button type="button" class="button" data-mcp-copy-target="lcake-claude-code-input">
									<?php esc_html_e( 'Copy command', 'lc-addons-kit-for-elementor' ); ?>
								</button>
							</div>
						</div>

						<p class="lcake-connect-note"><?php esc_html_e( 'Enable the MCP server in Server Control. Web assistants need a publicly reachable HTTPS URL. Paste the URL into your assistant, then sign in to WordPress and approve access.', 'lc-addons-kit-for-elementor' ); ?></p>

						<div class="lcake-connect-grid">
							<?php foreach ( self::get_providers() as $provider ) : ?>
								<section class="lcake-connect-guide">
									<h3><?php echo esc_html( $provider['label'] ); ?></h3>
									<ol>
										<?php foreach ( (array) $provider['steps'] as $step ) : ?>
											<li><?php echo esc_html( $step ); ?></li>
										<?php endforeach; ?>
									</ol>
									<?php if ( ! empty( $provider['guide_url'] ) ) : ?>
										<a href="<?php echo esc_url( $provider['guide_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $provider['guide_label'] ); ?></a>
									<?php endif; ?>
								</section>
							<?php endforeach; ?>

							<section class="lcake-connect-guide lcake-connect-pro">
								<h3><?php esc_html_e( 'More assistants', 'lc-addons-kit-for-elementor' ); ?></h3>
								<p><?php esc_html_e( 'LC Addons Kit Pro also connects ChatGPT, Cursor, Codex and any MCP client, with more AI assistants coming.', 'lc-addons-kit-for-elementor' ); ?></p>
								<a href="<?php echo esc_url( LCAKE_EAK_PRO_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get LC Addons Kit Pro', 'lc-addons-kit-for-elementor' ); ?></a>
							</section>
						</div>

						<?php if ( 'https' !== wp_parse_url( $endpoint, PHP_URL_SCHEME ) ) : ?>
							<p class="lcake-connect-note"><?php esc_html_e( 'This server URL uses HTTP. Use a public HTTPS address before connecting Claude on the web.', 'lc-addons-kit-for-elementor' ); ?></p>
						<?php endif; ?>
						<?php if ( ! get_option( 'permalink_structure' ) ) : ?>
							<p class="lcake-connect-note"><?php esc_html_e( 'In WordPress Settings, open Permalinks and select Post name to enable OAuth discovery.', 'lc-addons-kit-for-elementor' ); ?></p>
						<?php endif; ?>
					</section>

					<?php $this->render_tokens( $endpoint, $new_token ); ?>

					<?php if ( $oauth_connections ) : ?>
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
