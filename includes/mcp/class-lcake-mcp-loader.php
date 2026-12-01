<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads LC Addons Kit's MCP server (Claude only) for the free plugin.
 *
 * The `wordpress/mcp-adapter` library and the Abilities API come from
 * Elementor and WordPress core, so nothing is bundled here.
 *
 * LC Addons Kit Pro ships its own, fuller MCP server on the same address
 * (/wp-json/lc-addons-kit/mcp). When Pro has loaded it, this one stays off
 * so there is only ever one server. boot() runs on `plugins_loaded` at a
 * later priority than Pro (20) so that check is reliable.
 */
final class LCAKE_Mcp_Loader {

	/**
	 * @var bool
	 */
	private static $booted = false;

	public static function boot() {
		if ( self::$booted || class_exists( 'LCAKE_Pro_Mcp_Module' ) ) {
			return;
		}
		self::$booted = true;

		foreach ( self::files() as $file ) {
			require_once __DIR__ . '/' . $file;
		}

		new LCAKE_Mcp_Module();
		new LCAKE_Mcp_Admin_Page();
		new LCAKE_Mcp_OAuth();
		LCAKE_Mcp_Share_Preview::init();
	}

	/**
	 * Every MCP class file, in dependency order.
	 *
	 * @return string[]
	 */
	private static function files() {
		return array(
			'class-lcake-mcp-widget-types.php',
			'class-lcake-mcp-security.php',
			'class-lcake-mcp-cache.php',
			'class-lcake-mcp-oauth.php',
			'class-lcake-mcp-ability.php',
			'class-lcake-mcp-schema-builder.php',
			'class-lcake-mcp-source-scanner.php',
			'class-lcake-mcp-tree-utils.php',
			'class-lcake-mcp-widget-catalog.php',
			'class-lcake-mcp-widget-guide.php',
			'class-lcake-mcp-site-planner.php',
			'class-lcake-mcp-widget-knowledge.php',
			'abilities/class-lcake-mcp-get-build-guide-ability.php',
			'abilities/class-lcake-mcp-check-requirements-ability.php',
			'abilities/class-lcake-mcp-prompt-abilities.php',
			'abilities/class-lcake-mcp-page-abilities.php',
			'abilities/class-lcake-mcp-knowledge-abilities.php',
			'abilities/class-lcake-mcp-page-manage-abilities.php',
			'abilities/class-lcake-mcp-site-abilities.php',
			'abilities/class-lcake-mcp-post-abilities.php',
			'abilities/class-lcake-mcp-menu-abilities.php',
			'abilities/class-lcake-mcp-media-abilities.php',
			'class-lcake-mcp-share-preview.php',
			'class-lcake-mcp-html-engine.php',
			'abilities/class-lcake-mcp-design-abilities.php',
			'class-lcake-mcp-integrations.php',
			'abilities/class-lcake-mcp-integration-abilities.php',
			'abilities/class-lcake-mcp-template-abilities.php',
			'abilities/class-lcake-mcp-header-footer-ability.php',
			'abilities/class-lcake-mcp-list-widgets-ability.php',
			'abilities/class-lcake-mcp-get-widget-schema-ability.php',
			'abilities/class-lcake-mcp-insert-widget-ability.php',
			'abilities/class-lcake-mcp-update-widget-settings-ability.php',
			'abilities/class-lcake-mcp-create-page-ability.php',
			'abilities/class-lcake-mcp-add-container-ability.php',
			'class-lcake-mcp-module.php',
			'class-lcake-mcp-admin-page.php',
			'class-lcake-mcp-connect-files.php',
		);
	}
}
