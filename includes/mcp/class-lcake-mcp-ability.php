<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base class for LC Addons Kit MCP abilities.
 *
 * Wraps the WordPress Abilities API (wp_register_ability()) so each ability
 * only has to describe its own id, schema, and execute() logic.
 *
 * @since 0.8.0
 */
abstract class LCAKE_Mcp_Ability {

	const ABILITY_PREFIX = 'lc-addons-kit/';

	/**
	 * @var string|null
	 */
	private $cached_id = null;

	/**
	 * Short, unique slug for this ability, e.g. "list-widgets".
	 *
	 * @return string
	 */
	abstract protected function get_slug();

	/**
	 * Human-readable label shown in ability/tool listings.
	 *
	 * @return string
	 */
	abstract protected function get_label();

	/**
	 * Description shown to the LLM. Should explain exactly what the ability
	 * does and does not do.
	 *
	 * @return string
	 */
	abstract protected function get_description();

	/**
	 * JSON Schema for the ability's input.
	 *
	 * @return array
	 */
	abstract protected function get_input_schema();

	/**
	 * JSON Schema for the ability's output.
	 *
	 * @return array
	 */
	abstract protected function get_output_schema();

	/**
	 * Runs the ability.
	 *
	 * @param array $input Input matching get_input_schema().
	 * @return array|WP_Error
	 */
	abstract public function execute( $input = array() );

	/**
	 * Full ability id, namespaced under lc-addons-kit/.
	 *
	 * @return string
	 */
	public function get_id() {
		if ( null === $this->cached_id ) {
			$this->cached_id = self::ABILITY_PREFIX . $this->get_slug();
		}

		return $this->cached_id;
	}

	/**
	 * Public accessor for ability slug.
	 *
	 * @return string
	 */
	public function get_slug_name() {
		return $this->get_slug();
	}

	/**
	 * Public accessor for ability label.
	 *
	 * @return string
	 */
	public function get_label_text() {
		return $this->get_label();
	}

	/**
	 * Public accessor for ability description.
	 *
	 * @return string
	 */
	public function get_description_text() {
		return $this->get_description();
	}

	/**
	 * Public accessor for input schema.
	 *
	 * @return array
	 */
	public function get_input_schema_array() {
		return $this->get_input_schema();
	}

	/**
	 * Public accessor for output schema.
	 *
	 * @return array
	 */
	public function get_output_schema_array() {
		return $this->get_output_schema();
	}

	/**
	 * Public accessor for annotations.
	 *
	 * @return array
	 */
	public function get_annotations_array() {
		return $this->get_annotations();
	}

	/**
	 * Whether this ability mutates site content.
	 *
	 * @return bool
	 */
	public function is_mutating() {
		$annotations = $this->get_annotations();
		return empty( $annotations['readonly'] );
	}

	/**
	 * Default permission check for read-only abilities: anyone who can edit
	 * posts can discover widgets and their schemas. Mutating abilities (added
	 * in a later phase) must override this with a stricter, per-post check.
	 *
	 * @return bool
	 */
	public function check_permission() {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Annotations describing the ability's side effects. Read-only by default;
	 * override for abilities that change site state.
	 *
	 * @return array
	 */
	protected function get_annotations() {
		return array(
			'readonly'    => true,
			'idempotent'  => true,
			'destructive' => false,
		);
	}

	/**
	 * Resolves the Elementor document for a post, preferring the current
	 * user's draft/autosave over the published version — matching how
	 * Elementor's own MCP abilities resolve documents, so edits land where
	 * the user is actually looking in the editor.
	 *
	 * @param int $post_id
	 * @return \Elementor\Core\Base\Document|WP_Error
	 */
	protected function resolve_document( $post_id ) {
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			return new WP_Error(
				'elementor_unavailable',
				__( 'Elementor is not available.', 'lc-addons-kit-for-elementor' ),
				array( 'status' => 500 )
			);
		}

		$document = \Elementor\Plugin::$instance->documents->get_doc_or_auto_save( $post_id, get_current_user_id() )
			?? \Elementor\Plugin::$instance->documents->get( $post_id );

		if ( ! $document ) {
			return new WP_Error(
				'lcake_not_found',
				__( 'Post not found.', 'lc-addons-kit-for-elementor' ),
				array( 'status' => 404 )
			);
		}

		return $document;
	}

	/**
	 * Narrows a raw settings map down to the keys lc-addons-kit/get-widget-schema
	 * would report for this widget type, so a mutating ability can never write
	 * an arbitrary/unknown key into a widget's settings. Unknown keys are
	 * dropped with a warning rather than rejected outright, so one typo
	 * doesn't fail an otherwise-valid call.
	 *
	 * @param string $widget_type
	 * @param string $file          Absolute path to the widget's source file.
	 * @param array  $raw_settings
	 * @return array{0: array, 1: string[]} [filtered settings, warnings].
	 */
	protected function filter_settings_to_schema( $widget_type, $file, array $raw_settings ) {
		$allowed  = array_flip( LCAKE_Mcp_Source_Scanner::get_content_control_ids( $file ) );
		$filtered = array();
		$dropped  = array();

		foreach ( $raw_settings as $key => $value ) {
			if ( is_string( $key ) && isset( $allowed[ $key ] ) ) {
				$filtered[ $key ] = $value;
			} else {
				$dropped[] = is_string( $key ) ? $key : (string) $key;
			}
		}

		$warnings = array();
		if ( ! empty( $dropped ) ) {
			$warnings[] = sprintf(
				/* translators: 1: widget type, 2: comma-separated list of rejected setting keys. */
				__( 'Ignored unknown settings for "%1$s": %2$s. Call lc-addons-kit/get-widget-schema for valid keys.', 'lc-addons-kit-for-elementor' ),
				$widget_type,
				implode( ', ', $dropped )
			);
		}

		return array( $filtered, $warnings );
	}

	/**
	 * @param string $message
	 * @return WP_Error
	 */
	protected function bad_request( $message ) {
		return new WP_Error( 'invalid_input', $message, array( 'status' => 400 ) );
	}

	/**
	 * Guarded execution wrapper matching Elementor Core's Abstract_Ability::execute_guarded().
	 *
	 * 1. Verifies that the MCP server is currently enabled.
	 * 2. If mutating:
	 *    - Verifies mutations are permitted by the dashboard toggle or filter.
	 *    - Passes through Elementor's `elementor/mcp/pre_execute_guard` to prevent
	 *      overwriting documents that are actively locked with unsaved changes in Elementor.
	 * 3. Executes the underlying ability.
	 * 4. If mutating, successfully completed, and post_id > 0:
	 *    - Sets the mutation marker in Elementor's `Editor_Sync_State` so the live
	 *      editor heartbeat knows an external MCP modification occurred.
	 *
	 * @param array $input Input matching get_input_schema().
	 * @return array|\WP_Error
	 */
	final public function execute_guarded( $input = array() ) {
		$input = is_array( $input ) ? $input : array();

		// Site-wide / module kill-switch
		if ( ! LCAKE_Mcp_Module::is_enabled() ) {
			return new \WP_Error(
				'mcp_disabled',
				__( 'LC Addons Kit MCP is currently disabled on this site.', 'lc-addons-kit-for-elementor' ),
				array( 'status' => 403 )
			);
		}

		$is_mutating = $this->is_mutating();

		$limited = LCAKE_Mcp_Security::rate_limit( $is_mutating );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		if ( $is_mutating ) {
			// Mutation permission gate
			if ( ! LCAKE_Mcp_Module::are_mutations_enabled() ) {
				return new \WP_Error(
					'mutations_disabled',
					__( 'Mutations are currently disabled in LC Addons Kit MCP settings. Enable "Let AI edit content" in the dashboard.', 'lc-addons-kit-for-elementor' ),
					array( 'status' => 403 )
				);
			}

			// A connection approved as read-only cannot change anything.
			if ( ! LCAKE_Mcp_OAuth::edit_allowed() ) {
				return new \WP_Error(
					'read_only_connection',
					__( 'This connection was approved as read-only. The site owner can reconnect it with editing allowed.', 'lc-addons-kit-for-elementor' ),
					array( 'status' => 403 )
				);
			}

			// Pre-execution guard from Elementor Core (protects against unsaved changes in active editor)
			$guard = apply_filters( 'elementor/mcp/pre_execute_guard', null, $input ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Elementor core's own hook, applied so its guard also covers these abilities.
			if ( is_wp_error( $guard ) ) {
				return $guard;
			}
		}

		$result  = $this->execute( $input );
		$post_id = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;

		if ( $is_mutating ) {
			LCAKE_Mcp_Security::audit( $this->get_id(), $input, $result );
		}

		$is_failed = is_wp_error( $result ) || ( is_array( $result ) && 'error' === ( $result['status'] ?? '' ) );

		if ( $is_mutating && $post_id > 0 && ! $is_failed ) {
			if ( class_exists( '\Elementor\Modules\Mcp\Utils\Editor_Sync_State' ) ) {
				\Elementor\Modules\Mcp\Utils\Editor_Sync_State::set_mcp_mutation( $post_id );
			}
		}

		if ( $is_mutating ) {
			$cleared = LCAKE_Mcp_Cache::after_change( $input, $result );
			if ( $cleared && is_array( $result ) ) {
				$result['cache_cleared'] = $cleared;
			}
		}

		return $result;
	}

	/**
	 * Registers this ability with the WordPress Abilities API.
	 */
	public function register() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		wp_register_ability(
			$this->get_id(),
			array(
				'label'               => $this->get_label(),
				'description'         => $this->get_description(),
				'category'            => LCAKE_Mcp_Module::CATEGORY,
				'input_schema'        => $this->get_input_schema(),
				'output_schema'       => $this->get_output_schema(),
				'execute_callback'    => array( $this, 'execute_guarded' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'meta'                => array(
					'annotations'  => $this->get_annotations(),
					'mcp'          => array(
						'public' => LCAKE_Mcp_Module::is_enabled(),
					),
					'show_in_rest' => true,
				),
			)
		);
	}
}
