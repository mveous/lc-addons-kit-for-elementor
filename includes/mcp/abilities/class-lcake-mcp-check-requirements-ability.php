<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MCP ability: reports which extra WordPress plugins a website needs to be
 * ready to use, and which of those are active, installed-but-inactive or
 * missing on this site. Never installs or activates anything.
 *
 * @since 0.9.0
 */
class LCAKE_Mcp_Check_Requirements_Ability extends LCAKE_Mcp_Ability {

	protected function get_slug() {
		return 'check-requirements';
	}

	protected function get_label() {
		return __( 'Check Site Requirements', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Checks which extra plugins the site needs for the website being built (contact form, WooCommerce, SEO, email delivery, analytics, caching, booking, newsletter, security) and whether each is active, installed but inactive, or missing, with a link and instructions for the site owner. Read-only: it never installs or activates plugins; tell the user what to install. Pass site_type for the usual set, or capabilities for specific ones.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'site_type'    => array(
					'type'        => 'string',
					'description' => 'Kind of site, e.g. "online store", "restaurant", "blog". Selects the usual capability set.',
				),
				'capabilities' => array(
					'type'        => 'array',
					'items'       => array(
						'type' => 'string',
						'enum' => array_keys( LCAKE_Mcp_Site_Planner::capabilities() ),
					),
					'description' => 'Specific capabilities to check. Overrides site_type when given.',
				),
			),
		);
	}

	protected function get_output_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'ready'        => array( 'type' => 'boolean' ),
				'checks'       => array( 'type' => 'array' ),
				'user_actions' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
			),
		);
	}

	public function execute( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$ids   = array();

		if ( ! empty( $input['capabilities'] ) && is_array( $input['capabilities'] ) ) {
			$ids = array_map( 'sanitize_key', $input['capabilities'] );
		} elseif ( ! empty( $input['site_type'] ) ) {
			$plans = LCAKE_Mcp_Site_Planner::plans();
			$id    = LCAKE_Mcp_Site_Planner::resolve_plan_id( (string) $input['site_type'] );
			$ids   = $plans[ $id ]['capabilities'];
		}

		$checks  = LCAKE_Mcp_Site_Planner::check_capabilities( $ids );
		$actions = array();

		foreach ( $checks as $row ) {
			if ( 'active' === $row['status'] ) {
				continue;
			}

			$actions[] = sprintf( '%s - %s Suggested: %s. %s', $row['label'], $row['action'], $row['recommended'], $row['action_url'] );
		}

		return array(
			'ready'        => empty( $actions ),
			'checks'       => $checks,
			'user_actions' => $actions,
		);
	}
}
