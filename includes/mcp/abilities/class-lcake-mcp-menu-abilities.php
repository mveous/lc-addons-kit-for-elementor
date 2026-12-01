<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * list-menus: the WordPress menus (Appearance, Menus) and theme menu locations.
 */
class LCAKE_Mcp_List_Menus_Ability extends LCAKE_Mcp_Ability {

	protected function get_slug() {
		return 'list-menus';
	}

	protected function get_label() {
		return __( 'List Menus', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'The WordPress menus with their items, and the theme menu locations. A menu_id goes into the LC Nav Menu widget (lc-header-footer-nav-menu, setting "menu"). Read-only.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		return array( 'type' => 'object', 'properties' => new stdClass() );
	}

	protected function get_output_schema() {
		return array( 'type' => 'object' );
	}

	public function execute( $input = array() ) {
		$menus = array();
		foreach ( wp_get_nav_menus() as $menu ) {
			$items = array();
			foreach ( (array) wp_get_nav_menu_items( $menu->term_id ) as $item ) {
				$items[] = array(
					'title'  => $item->title,
					'url'    => $item->url,
					'parent' => (int) $item->menu_item_parent,
					'id'     => (int) $item->ID,
				);
			}
			$menus[] = array(
				'menu_id' => (int) $menu->term_id,
				'name'    => $menu->name,
				'items'   => array_slice( $items, 0, 60 ),
			);
		}

		return array(
			'menus'          => $menus,
			'menu_locations' => LCAKE_Mcp_Save_Menu_Ability::locations(),
		);
	}
}

/**
 * save-menu: creates a WordPress menu, or replaces the items of one.
 */
class LCAKE_Mcp_Save_Menu_Ability extends LCAKE_Mcp_Ability {

	const MAX_ITEMS = 60;
	const MAX_DEPTH = 3;

	protected function get_slug() {
		return 'save-menu';
	}

	protected function get_label() {
		return __( 'Save Menu', 'lc-addons-kit-for-elementor' );
	}

	protected function get_description() {
		return __( 'Creates a WordPress menu, or replaces the items of an existing one (menu_id, or the same name), and can show it in a theme menu location. Each item is a page (page_id, the link follows the page) or a custom link (url), with optional children for dropdowns. Use the pages you built. Then put the menu in the header with the LC Nav Menu widget (lc-header-footer-nav-menu, settings {"menu": menu_id}). Existing items of that menu are replaced, so check list-menus first and keep what the user still wants.', 'lc-addons-kit-for-elementor' );
	}

	protected function get_input_schema() {
		$item = array(
			'type'       => 'object',
			'properties' => array(
				'title'    => array( 'type' => 'string', 'description' => 'Label. Optional for pages (the page title is used).' ),
				'page_id'  => array( 'type' => 'integer', 'description' => 'A page or post id. Use this for pages on this site.' ),
				'url'      => array( 'type' => 'string', 'description' => 'A custom link: full URL, "/path" or "#section".' ),
				'new_tab'  => array( 'type' => 'boolean' ),
				'children' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ), 'description' => 'Dropdown items, same shape (up to 3 levels).' ),
			),
		);

		return array(
			'type'       => 'object',
			'required'   => array( 'items' ),
			'properties' => array(
				'menu_id'  => array( 'type' => 'integer', 'description' => 'Menu to update. Omit to find the menu by name, or create it.' ),
				'name'     => array( 'type' => 'string', 'description' => 'Menu name, e.g. "Main menu". Required when menu_id is omitted.' ),
				'items'    => array( 'type' => 'array', 'items' => $item, 'minItems' => 1, 'maxItems' => self::MAX_ITEMS ),
				'location' => array( 'type' => 'string', 'description' => 'Theme menu location to show it in (see list-menus), e.g. "primary".' ),
			),
		);
	}

	protected function get_output_schema() {
		return array( 'type' => 'object' );
	}

	protected function get_annotations() {
		return array( 'readonly' => false, 'idempotent' => false, 'destructive' => true );
	}

	public function check_permission() {
		return current_user_can( 'edit_theme_options' );
	}

	/**
	 * @return array[] Theme menu locations with the menu shown in each.
	 */
	public static function locations() {
		$assigned = get_nav_menu_locations();
		$out      = array();
		foreach ( get_registered_nav_menus() as $slug => $label ) {
			$out[] = array(
				'location' => $slug,
				'label'    => $label,
				'menu_id'  => isset( $assigned[ $slug ] ) ? (int) $assigned[ $slug ] : 0,
			);
		}
		return $out;
	}

	public function execute( $input = array() ) {
		$input = is_array( $input ) ? $input : array();
		$items = isset( $input['items'] ) && is_array( $input['items'] ) ? $input['items'] : array();
		if ( empty( $items ) ) {
			return $this->bad_request( __( 'Give at least one menu item.', 'lc-addons-kit-for-elementor' ) );
		}
		if ( $this->count_items( $items ) > self::MAX_ITEMS ) {
			/* translators: %d: maximum number of menu items. */
			return $this->bad_request( sprintf( __( 'A menu can have at most %d items.', 'lc-addons-kit-for-elementor' ), self::MAX_ITEMS ) );
		}

		$menu = $this->find_or_create_menu( $input );
		if ( is_wp_error( $menu ) ) {
			return $menu;
		}
		$menu_id = (int) $menu['id'];

		$warnings = array();
		if ( ! $menu['created'] ) {
			foreach ( (array) wp_get_nav_menu_items( $menu_id, array( 'post_status' => 'any' ) ) as $old ) {
				wp_delete_post( $old->ID, true );
			}
		}
		$position = 0;
		$added    = $this->add_items( $menu_id, $items, 0, 1, $position, $warnings );

		$location  = isset( $input['location'] ) ? sanitize_key( $input['location'] ) : '';
		$available = get_registered_nav_menus();
		if ( '' !== $location ) {
			if ( isset( $available[ $location ] ) ) {
				$locations              = get_nav_menu_locations();
				$locations[ $location ] = $menu_id;
				set_theme_mod( 'nav_menu_locations', $locations );
			} else {
				$warnings[] = $available
					? sprintf( 'The theme has no "%s" menu location. Locations: %s.', $location, implode( ', ', array_keys( $available ) ) )
					: 'This theme has no classic menu locations. Use the LC Nav Menu widget in an LC Kit header instead.';
				$location   = '';
			}
		}

		return array(
			'status'         => 'success',
			'menu_id'        => $menu_id,
			'name'           => $menu['name'],
			'created'        => $menu['created'],
			'items'          => $added,
			'location'       => $location,
			'menu_locations' => self::locations(),
			'warnings'       => $warnings,
			'next'           => 'Show it in the LC Kit header: insert-widget lc-header-footer-nav-menu with settings {"menu": ' . $menu_id . '}.',
		);
	}

	/**
	 * @param array $input
	 * @return array|WP_Error {id, name, created}
	 */
	private function find_or_create_menu( array $input ) {
		if ( ! empty( $input['menu_id'] ) ) {
			$menu = wp_get_nav_menu_object( (int) $input['menu_id'] );
			if ( ! $menu ) {
				return new WP_Error( 'not_found', __( 'No menu with that menu_id. Use list-menus.', 'lc-addons-kit-for-elementor' ), array( 'status' => 404 ) );
			}
			return array( 'id' => (int) $menu->term_id, 'name' => $menu->name, 'created' => false );
		}

		$name = isset( $input['name'] ) ? sanitize_text_field( $input['name'] ) : '';
		if ( '' === $name ) {
			return $this->bad_request( __( 'Give the menu a name, or pass menu_id to update an existing menu.', 'lc-addons-kit-for-elementor' ) );
		}
		$menu = wp_get_nav_menu_object( $name );
		if ( $menu ) {
			return array( 'id' => (int) $menu->term_id, 'name' => $menu->name, 'created' => false );
		}
		$id = wp_create_nav_menu( $name );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return array( 'id' => (int) $id, 'name' => $name, 'created' => true );
	}

	/**
	 * Adds items (and their children) to a menu.
	 *
	 * @param int      $menu_id
	 * @param array    $items
	 * @param int      $parent   Parent menu item id.
	 * @param int      $depth
	 * @param int      $position Running menu order.
	 * @param string[] $warnings
	 * @return int Items added.
	 */
	private function add_items( $menu_id, array $items, $parent, $depth, &$position, array &$warnings ) {
		$added = 0;
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$title = isset( $item['title'] ) ? sanitize_text_field( $item['title'] ) : '';
			$args  = array(
				'menu-item-title'     => $title,
				'menu-item-status'    => 'publish',
				'menu-item-parent-id' => (int) $parent,
				'menu-item-position'  => ++$position,
				'menu-item-target'    => ! empty( $item['new_tab'] ) ? '_blank' : '',
			);

			if ( ! empty( $item['page_id'] ) ) {
				$post = get_post( (int) $item['page_id'] );
				if ( ! $post || ! is_post_type_viewable( $post->post_type ) ) {
					$warnings[] = sprintf( 'Skipped "%s": page_id %d does not exist.', $title, (int) $item['page_id'] );
					--$position;
					continue;
				}
				if ( 'publish' !== $post->post_status ) {
					$warnings[] = sprintf( '"%s" links to a %s page; it shows in the menu once the page is published.', '' !== $title ? $title : $post->post_title, $post->post_status );
				}
				$args['menu-item-type']      = 'post_type';
				$args['menu-item-object']    = $post->post_type;
				$args['menu-item-object-id'] = $post->ID;
			} elseif ( ! empty( $item['url'] ) ) {
				$url = (string) $item['url'];
				$url = 0 === strpos( $url, '#' ) ? '#' . sanitize_title( substr( $url, 1 ) ) : esc_url_raw( $url );
				if ( '' === $url || '' === $title ) {
					$warnings[] = 'Skipped an item without a valid url and title.';
					--$position;
					continue;
				}
				$args['menu-item-type'] = 'custom';
				$args['menu-item-url']  = $url;
			} else {
				$warnings[] = sprintf( 'Skipped "%s": give page_id or url.', $title );
				--$position;
				continue;
			}

			$item_id = wp_update_nav_menu_item( $menu_id, 0, $args );
			if ( is_wp_error( $item_id ) ) {
				$warnings[] = $item_id->get_error_message();
				continue;
			}
			++$added;

			if ( ! empty( $item['children'] ) && is_array( $item['children'] ) ) {
				if ( $depth >= self::MAX_DEPTH ) {
					$warnings[] = sprintf( 'Dropdowns go %d levels deep at most; the children of "%s" were left out.', self::MAX_DEPTH, $title );
				} else {
					$added += $this->add_items( $menu_id, $item['children'], (int) $item_id, $depth + 1, $position, $warnings );
				}
			}
		}
		return $added;
	}

	/**
	 * @param array $items
	 * @return int Items including children.
	 */
	private function count_items( array $items ) {
		$n = 0;
		foreach ( $items as $item ) {
			++$n;
			if ( is_array( $item ) && ! empty( $item['children'] ) && is_array( $item['children'] ) ) {
				$n += $this->count_items( $item['children'] );
			}
		}
		return $n;
	}
}
