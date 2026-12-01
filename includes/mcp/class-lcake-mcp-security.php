<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cross-cutting safety for MCP abilities: rate limiting, audit log and the
 * publish/delete approval gate. Used from LCAKE_Mcp_Ability::execute_guarded().
 *
 * @since 0.10.0
 */
class LCAKE_Mcp_Security {

	const LOG_OPTION     = 'lcake_mcp_audit_log';
	const LOG_MAX        = 200;
	const PUBLISH_OPTION = 'lcake_mcp_allow_publish';

	/**
	 * Whether AI clients may publish at all. On by default so a customer can
	 * finish a site from the chat: everything is still built as a draft and
	 * publishing needs the user's explicit "yes" (confirm_publish). The owner
	 * can switch it off in LC Kit, MCP.
	 *
	 * @return bool
	 */
	public static function publishing_allowed() {
		return (bool) apply_filters( 'lcake/mcp/allow_publish', (bool) get_option( self::PUBLISH_OPTION, '1' ) );
	}

	/**
	 * Gate for any status change to a public status. Returns a WP_Error when
	 * the change must not happen, null when allowed.
	 *
	 * @param string $status  Requested post status.
	 * @param array  $input   Ability input (looked at for confirm_publish).
	 * @return WP_Error|null
	 */
	public static function check_publish( $status, array $input ) {
		if ( ! in_array( $status, array( 'publish', 'future', 'private' ), true ) ) {
			return null;
		}

		if ( ! self::publishing_allowed() ) {
			return new WP_Error(
				'publish_not_allowed',
				__( 'Publishing through AI is turned off. Keep the status as "draft"; the site owner publishes from the Elementor editor, or enables "Allow AI to publish" in LC Kit, MCP, Security.', 'lc-addons-kit-for-elementor' ),
				array( 'status' => 403 )
			);
		}

		if ( empty( $input['confirm_publish'] ) ) {
			return new WP_Error(
				'confirmation_required',
				__( 'Publishing needs explicit approval. Ask the user, and only after they say yes call again with confirm_publish true.', 'lc-addons-kit-for-elementor' ),
				array( 'status' => 409 )
			);
		}

		return null;
	}

	/**
	 * Gate for deletes.
	 *
	 * @param array $input
	 * @return WP_Error|null
	 */
	public static function check_delete( array $input ) {
		if ( empty( $input['confirm_delete'] ) ) {
			return new WP_Error(
				'confirmation_required',
				__( 'Deleting needs explicit approval. Tell the user exactly what will be removed, and only after they say yes call again with confirm_delete true. Items go to the trash and can be restored.', 'lc-addons-kit-for-elementor' ),
				array( 'status' => 409 )
			);
		}

		return null;
	}

	/**
	 * Per-user, per-minute rate limit. Mutations are limited harder than reads.
	 *
	 * @param bool $mutating
	 * @return WP_Error|null
	 */
	public static function rate_limit( $mutating ) {
		$limit = (int) apply_filters( 'lcake/mcp/rate_limit', $mutating ? 40 : 240, $mutating );
		if ( $limit <= 0 ) {
			return null;
		}

		$key   = 'lcake_mcp_rl_' . ( $mutating ? 'w' : 'r' ) . '_' . get_current_user_id() . '_' . gmdate( 'YmdHi' );
		$count = (int) get_transient( $key ) + 1;
		set_transient( $key, $count, 90 );

		if ( $count > $limit ) {
			return new WP_Error(
				'rate_limited',
				sprintf(
					/* translators: %d: allowed calls per minute. */
					__( 'Too many requests (limit %d per minute). Wait a minute, then continue.', 'lc-addons-kit-for-elementor' ),
					$limit
				),
				array( 'status' => 429 )
			);
		}

		return null;
	}

	/**
	 * Appends an audit entry. Records who did what and whether it worked, never
	 * the content that was sent (it can contain private text).
	 *
	 * @param string $ability
	 * @param array  $input
	 * @param mixed  $result
	 */
	public static function audit( $ability, array $input, $result ) {
		$failed = is_wp_error( $result ) || ( is_array( $result ) && 'error' === ( $result['status'] ?? '' ) );

		$entry = array(
			'time'    => gmdate( 'c' ),
			'user'    => get_current_user_id(),
			'ability' => $ability,
			'post_id' => isset( $input['post_id'] ) ? (int) $input['post_id'] : 0,
			'target'  => isset( $input['element_id'] ) ? sanitize_text_field( (string) $input['element_id'] ) : '',
			'via'     => LCAKE_Mcp_OAuth::via_label(),
			'ok'      => ! $failed,
			'error'   => is_wp_error( $result ) ? $result->get_error_code() : '',
		);

		$log   = get_option( self::LOG_OPTION, array() );
		$log   = is_array( $log ) ? $log : array();
		$log[] = $entry;
		if ( count( $log ) > self::LOG_MAX ) {
			$log = array_slice( $log, -self::LOG_MAX );
		}

		update_option( self::LOG_OPTION, $log, false );
	}

	/**
	 * @param int $limit
	 * @return array Newest first.
	 */
	public static function get_log( $limit = 50 ) {
		$log = get_option( self::LOG_OPTION, array() );
		$log = is_array( $log ) ? array_reverse( $log ) : array();

		return array_slice( $log, 0, max( 1, (int) $limit ) );
	}

	public static function clear_log() {
		delete_option( self::LOG_OPTION );
	}
}
