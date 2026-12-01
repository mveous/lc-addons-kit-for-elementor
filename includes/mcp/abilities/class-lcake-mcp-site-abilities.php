<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base for read-only site / Elementor information abilities.
 *
 * @since 0.10.0
 */
abstract class LCAKE_Mcp_Info_Ability extends LCAKE_Mcp_Ability {

	protected function get_input_schema() {
		return array( 'type' => 'object', 'properties' => new stdClass() );
	}

	protected function get_output_schema() {
		return array( 'type' => 'object' );
	}

	/**
	 * @return \Elementor\Core\Base\Document|null
	 */
	protected function active_kit() {
		if ( ! class_exists( '\Elementor\Plugin' ) || ! \Elementor\Plugin::$instance->kits_manager ) {
			return null;
		}

		return \Elementor\Plugin::$instance->kits_manager->get_active_kit();
	}
}

class LCAKE_Mcp_Get_Site_Information_Ability extends LCAKE_Mcp_Info_Ability {

	protected function get_slug() {
		return 'get-site-information';
	}

	protected function get_label() {
		return __( 'Get Site Information', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Basic facts about the WordPress site: name, tagline, URL, language, timezone, WordPress/PHP/Elementor versions, home page, permalink style. No secrets. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	public function execute( $input = array() ) {
		$front = (int) get_option( 'page_on_front' );

		return array(
			'name'               => get_bloginfo( 'name' ),
			'tagline'            => get_bloginfo( 'description' ),
			'url'                => home_url( '/' ),
			'language'           => get_locale(),
			'timezone'           => wp_timezone_string(),
			'wordpress_version'  => get_bloginfo( 'version' ),
			'php_version'        => PHP_VERSION,
			'elementor_version'  => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : null,
			'elementor_pro'      => defined( 'ELEMENTOR_PRO_VERSION' ) ? ELEMENTOR_PRO_VERSION : null,
			'lc_pro_version'     => defined( 'LCAKE_EAK_VERSION' ) ? LCAKE_EAK_VERSION : null,
			'front_page'         => $front ? array( 'post_id' => $front, 'title' => get_the_title( $front ) ) : null,
			'permalinks'         => get_option( 'permalink_structure' ) ? 'pretty' : 'plain',
			'https'              => is_ssl() || 0 === strpos( home_url(), 'https://' ),
		);
	}
}

class LCAKE_Mcp_Get_Active_Theme_Ability extends LCAKE_Mcp_Info_Ability {

	protected function get_slug() {
		return 'get-active-theme';
	}

	protected function get_label() {
		return __( 'Get Active Theme', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Name, version, parent theme and whether it is a block theme. Tells you if the theme supplies the header/footer and whether Elementor templates can replace them. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	public function execute( $input = array() ) {
		$theme  = wp_get_theme();
		$parent = $theme->parent();

		return array(
			'name'        => $theme->get( 'Name' ),
			'slug'        => $theme->get_stylesheet(),
			'version'     => $theme->get( 'Version' ),
			'parent'      => $parent ? $parent->get( 'Name' ) : null,
			'block_theme' => function_exists( 'wp_is_block_theme' ) ? wp_is_block_theme() : false,
			'hello_elementor' => in_array( 'hello-elementor', array( $theme->get_stylesheet(), $theme->get_template() ), true ),
		);
	}
}

class LCAKE_Mcp_Get_Active_Plugins_Ability extends LCAKE_Mcp_Info_Ability {

	protected function get_slug() {
		return 'get-active-plugins';
	}

	protected function get_label() {
		return __( 'Get Active Plugins', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Lists active plugins with name, folder slug and version, so you know what the site can do (forms, shop, SEO) before building. Read-only. Requires the administrator role.', 'lc-addons-kit-for-elementor' );
	}

	public function check_permission() {
		return current_user_can( 'activate_plugins' );
	}

	public function execute( $input = array() ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$all    = get_plugins();
		$active = (array) get_option( 'active_plugins', array() );
		$items  = array();

		foreach ( $active as $file ) {
			if ( isset( $all[ $file ] ) ) {
				$items[] = array(
					'name'    => $all[ $file ]['Name'],
					'slug'    => dirname( $file ),
					'version' => $all[ $file ]['Version'],
				);
			}
		}

		return array( 'count' => count( $items ), 'plugins' => $items );
	}
}

class LCAKE_Mcp_Get_Post_Types_Ability extends LCAKE_Mcp_Info_Ability {

	protected function get_slug() {
		return 'get-post-types';
	}

	protected function get_label() {
		return __( 'Get Post Types', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Public post types (page, post, products, custom types) with their taxonomies and whether Elementor can edit them. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	public function execute( $input = array() ) {
		$elementor = (array) get_option( 'elementor_cpt_support', array( 'post', 'page' ) );
		$out       = array();

		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' === $type->name ) {
				continue;
			}
			$out[] = array(
				'name'          => $type->name,
				'label'         => $type->labels->name,
				'hierarchical'  => (bool) $type->hierarchical,
				'taxonomies'    => array_values( get_object_taxonomies( $type->name ) ),
				'elementor'     => in_array( $type->name, $elementor, true ),
			);
		}

		return array( 'post_types' => $out );
	}
}

class LCAKE_Mcp_Get_Taxonomies_Ability extends LCAKE_Mcp_Info_Ability {

	protected function get_slug() {
		return 'get-taxonomies';
	}

	protected function get_label() {
		return __( 'Get Taxonomies', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Public taxonomies (categories, tags, product categories...) and, for each, its existing terms (first 50) with ids. Use the ids with assign-category / assign-tags. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	public function execute( $input = array() ) {
		$out = array();

		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
			$terms = get_terms( array( 'taxonomy' => $tax->name, 'hide_empty' => false, 'number' => 50 ) );
			$out[] = array(
				'name'         => $tax->name,
				'label'        => $tax->labels->name,
				'hierarchical' => (bool) $tax->hierarchical,
				'post_types'   => array_values( (array) $tax->object_type ),
				'terms'        => is_wp_error( $terms ) ? array() : array_map(
					static function ( $t ) {
						return array( 'term_id' => $t->term_id, 'name' => $t->name, 'slug' => $t->slug, 'count' => $t->count );
					},
					$terms
				),
			);
		}

		return array( 'taxonomies' => $out );
	}
}

class LCAKE_Mcp_Get_Website_Capabilities_Ability extends LCAKE_Mcp_Info_Ability {

	protected function get_slug() {
		return 'get-website-capabilities';
	}

	protected function get_label() {
		return __( 'Get Website Capabilities', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'What AI can and cannot do on this site right now: whether editing and publishing are enabled, whether Elementor Pro (theme builder, forms) is present, which common plugin features exist (WooCommerce, SEO, forms) and what the current user is allowed to do. CALL THIS at the start of a session. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	public function execute( $input = array() ) {
		$pro  = defined( 'ELEMENTOR_PRO_VERSION' );
		$caps = LCAKE_Mcp_Site_Planner::check_capabilities( array_keys( LCAKE_Mcp_Site_Planner::capabilities() ) );

		return array(
			'mcp_enabled'         => LCAKE_Mcp_Module::is_enabled(),
			'editing_enabled'     => LCAKE_Mcp_Module::are_mutations_enabled(),
			'publishing_allowed'  => LCAKE_Mcp_Security::publishing_allowed(),
			'elementor'           => class_exists( '\Elementor\Plugin' ),
			'elementor_pro'       => $pro,
			'theme_builder'       => $pro,
			'containers'          => class_exists( '\Elementor\Plugin' ) && \Elementor\Plugin::$instance->experiments && \Elementor\Plugin::$instance->experiments->is_feature_active( 'container' ),
			'user_can'            => array(
				'edit_pages'    => current_user_can( 'edit_pages' ),
				'publish_pages' => current_user_can( 'publish_pages' ),
				'edit_posts'    => current_user_can( 'edit_posts' ),
				'publish_posts' => current_user_can( 'publish_posts' ),
				'upload_files'  => current_user_can( 'upload_files' ),
			),
			'features'            => array_map(
				static function ( $c ) {
					return array( 'id' => $c['id'] ?? '', 'label' => $c['label'], 'status' => $c['status'] );
				},
				$caps
			),
		);
	}
}

/* ---------------- Elementor information ---------------- */

class LCAKE_Mcp_List_Elementor_Widgets_Ability extends LCAKE_Mcp_Info_Ability {

	protected function get_slug() {
		return 'list-elementor-widgets';
	}

	protected function get_label() {
		return __( 'List Elementor Widgets', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Lists every widget registered in Elementor (core and other plugins), with its category and whether this MCP can insert it ("insertable"). Prefer LC Addons Kit widgets; use this to see what else exists. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'properties' => array( 'search' => array( 'type' => 'string' ) ),
		);
	}

	public function execute( $input = array() ) {
		$input  = is_array( $input ) ? $input : array();
		$search = strtolower( (string) ( $input['search'] ?? '' ) );
		$out    = array();

		foreach ( \Elementor\Plugin::$instance->widgets_manager->get_widget_types() as $name => $widget ) {
			$title = $widget->get_title();
			if ( $search && false === strpos( strtolower( $name . ' ' . $title ), $search ) ) {
				continue;
			}
			$source = LCAKE_Mcp_Widget_Catalog::source( $name );
			$out[]  = array(
				'widget_type' => $name,
				'title'       => $title,
				'categories'  => array_values( (array) $widget->get_categories() ),
				'source'      => $source ?? 'other',
				'insertable'  => null !== $source,
			);
		}

		return array( 'count' => count( $out ), 'widgets' => $out );
	}
}

class LCAKE_Mcp_Get_Elementor_Widget_Schema_Ability extends LCAKE_Mcp_Knowledge_Ability {

	protected function get_slug() {
		return 'get-elementor-widget-schema';
	}

	protected function get_label() {
		return __( 'Get Elementor Widget Schema', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Settings of an Elementor core widget (content, style, advanced), as get-widget-schema does for LC widgets. Only widgets on the insertable list are supported. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return $this->widget_input_schema();
	}

	public function execute( $input = array() ) {
		$w = $this->widget( is_array( $input ) ? $input : array() );
		if ( is_wp_error( $w ) ) {
			return $w;
		}
		list( $record, , $controls ) = $w;

		if ( LCAKE_Mcp_Widget_Catalog::SOURCE_CORE !== $record['source'] ) {
			return $this->bad_request( __( 'This is an LC Addons Kit widget. Use get-widget-schema.', 'lc-addons-kit-for-elementor' ) );
		}

		$tabs = LCAKE_Mcp_Widget_Catalog::split_controls_by_tab( $controls );

		return array(
			'widget_type'         => $record['widget_type'],
			'title'               => $record['title'],
			'properties'          => LCAKE_Mcp_Widget_Catalog::build_core_properties( $tabs['content'] ),
			'style_properties'    => LCAKE_Mcp_Widget_Catalog::build_core_properties( $tabs['style'] ),
			'advanced_properties' => LCAKE_Mcp_Widget_Catalog::build_core_properties( $tabs['advanced'] ),
		);
	}
}

class LCAKE_Mcp_Get_Global_Settings_Ability extends LCAKE_Mcp_Info_Ability {

	protected function get_slug() {
		return 'get-elementor-global-settings';
	}

	protected function get_label() {
		return __( 'Get Elementor Global Settings', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'The site-wide Elementor design settings: content width, default gap, breakpoints, page title selector, global colours and typography counts. Match new pages to these. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	public function execute( $input = array() ) {
		$kit = $this->active_kit();
		if ( ! $kit ) {
			return array( 'kit' => null );
		}

		$s = $kit->get_settings();

		return array(
			'kit_id'            => $kit->get_main_id(),
			'container_width'   => $s['container_width'] ?? null,
			'container_padding' => $s['container_padding'] ?? null,
			'space_between_widgets' => $s['space_between_widgets'] ?? null,
			'viewport_tablet'   => $s['viewport_tablet'] ?? 1024,
			'viewport_mobile'   => $s['viewport_mobile'] ?? 767,
			'system_colors'     => count( (array) ( $s['system_colors'] ?? array() ) ),
			'custom_colors'     => count( (array) ( $s['custom_colors'] ?? array() ) ),
			'typography'        => count( (array) ( $s['system_typography'] ?? array() ) ) + count( (array) ( $s['custom_typography'] ?? array() ) ),
		);
	}
}

class LCAKE_Mcp_Get_Global_Colors_Ability extends LCAKE_Mcp_Info_Ability {

	protected function get_slug() {
		return 'get-elementor-global-colors';
	}

	protected function get_label() {
		return __( 'Get Elementor Global Colors', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'The site\'s global colour palette (primary, secondary, text, accent and custom colours) with hex values. Use these hex values for new sections so the page matches the site. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	public function execute( $input = array() ) {
		$kit = $this->active_kit();
		$s   = $kit ? $kit->get_settings() : array();
		$out = array();

		foreach ( array( 'system_colors', 'custom_colors' ) as $group ) {
			foreach ( (array) ( $s[ $group ] ?? array() ) as $color ) {
				if ( is_array( $color ) && ! empty( $color['color'] ) ) {
					$out[] = array(
						'id'    => $color['_id'] ?? '',
						'title' => $color['title'] ?? '',
						'color' => $color['color'],
						'group' => 'system_colors' === $group ? 'system' : 'custom',
					);
				}
			}
		}

		return array( 'colors' => $out );
	}
}

class LCAKE_Mcp_Get_Global_Typography_Ability extends LCAKE_Mcp_Info_Ability {

	protected function get_slug() {
		return 'get-elementor-global-typography';
	}

	protected function get_label() {
		return __( 'Get Elementor Global Typography', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'The site\'s global typography presets (primary, secondary, text, accent and custom): font family, size, weight. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	public function execute( $input = array() ) {
		$kit = $this->active_kit();
		$s   = $kit ? $kit->get_settings() : array();
		$out = array();

		foreach ( array( 'system_typography', 'custom_typography' ) as $group ) {
			foreach ( (array) ( $s[ $group ] ?? array() ) as $t ) {
				if ( ! is_array( $t ) ) {
					continue;
				}
				$out[] = array(
					'id'     => $t['_id'] ?? '',
					'title'  => $t['title'] ?? '',
					'family' => $t['typography_font_family'] ?? '',
					'size'   => $t['typography_font_size'] ?? null,
					'weight' => $t['typography_font_weight'] ?? '',
					'group'  => 'system_typography' === $group ? 'system' : 'custom',
				);
			}
		}

		return array( 'typography' => $out );
	}
}

class LCAKE_Mcp_Get_Templates_Ability extends LCAKE_Mcp_Info_Ability {

	protected function get_slug() {
		return 'get-elementor-templates';
	}

	protected function get_label() {
		return __( 'Get Elementor Templates', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Lists saved Elementor templates (header, footer, single, archive, section, page) with id, type and status. Read-only.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'properties' => array( 'type' => array( 'type' => 'string', 'description' => 'Optional template type, e.g. header, footer, single-post, archive, section, page.' ) ),
		);
	}

	public function execute( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$args  = array(
			'post_type'      => 'elementor_library',
			'post_status'    => array( 'publish', 'draft', 'private' ),
			'posts_per_page' => 50,
			'no_found_rows'  => true,
		);

		if ( ! empty( $input['type'] ) ) {
			$args['meta_query'] = array( array( 'key' => '_elementor_template_type', 'value' => sanitize_key( $input['type'] ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Elementor stores the template type only in post meta; capped at 50 results.
		}

		$out = array();
		foreach ( get_posts( $args ) as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			$out[] = array(
				'template_id' => $post->ID,
				'title'       => get_the_title( $post ),
				'type'        => (string) get_post_meta( $post->ID, '_elementor_template_type', true ),
				'status'      => $post->post_status,
				'edit_url'    => admin_url( 'post.php?post=' . $post->ID . '&action=elementor' ),
			);
		}

		return array( 'count' => count( $out ), 'templates' => $out );
	}
}
