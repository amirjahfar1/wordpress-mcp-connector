<?php
/**
 * Navigation menus: the full tree, single items, order and theme locations.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_WP_Menus {

	public static function init() {
		WMC_Tool::module(
			array(
				'id'      => 'wp_menus',
				'title'   => 'Menu Items and Locations',
				'icon'    => '🧭',
				'toggles' => array(
					'read'  => array( 'label' => 'Read Menus', 'desc' => 'The full tree of a menu and where the theme shows it.', 'badge' => 'read' ),
					'write' => array( 'label' => 'Edit Menus', 'desc' => 'Add, change, move and remove menu items, rename menus and choose their place. Can be undone.', 'badge' => 'write' ),
				),
				'prompt'  => 'wmc/get-menu without a menu lists all menus and theme locations; with one it returns the item tree with IDs. Create a menu with wmc/create-menu, then add items and give it a location with wmc/update-menu. Link to pages by object_id, not by typed URL, so the link follows the page. Block themes often use a Navigation block instead: wmc/get-menu says so.',
			)
		);
		add_action( 'wmc_register_tools', array( self::class, 'register' ) );
	}

	public static function can() {
		return current_user_can( 'edit_theme_options' );
	}

	public static function register() {
		$menu = array( 'type' => array( 'integer', 'string' ), 'description' => 'Menu ID, name or slug.' );

		WMC_Tool::register(
			'wmc/get-menu',
			array(
				'label'       => 'Get Menu',
				'description' => 'The full item tree of one menu: titles, links, linked page, CSS classes, nesting. Without a menu: all menus and the locations of the theme.',
				'properties'  => array( 'menu' => $menu, 'location' => array( 'type' => 'string', 'description' => 'Instead of menu: the menu shown at this theme location.' ) ),
				'readonly'    => true,
				'toggle'      => array( 'wp_menus', 'read' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'get' ),
			)
		);
		WMC_Tool::register(
			'wmc/update-menu',
			array(
				'label'       => 'Update Menu',
				'description' => 'Rename a menu or choose the theme locations where it is shown.',
				'properties'  => array(
					'menu'             => $menu,
					'name'             => array( 'type' => 'string', 'minLength' => 1 ),
					'add_locations'    => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => 'Show it here; replaces the menu that was there.' ),
					'remove_locations' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				),
				'required'    => array( 'menu' ),
				'toggle'      => array( 'wp_menus', 'write' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'update' ),
			)
		);
		WMC_Tool::register(
			'wmc/save-menu-item',
			array(
				'label'       => 'Save Menu Item',
				'description' => 'Add an item to a menu, or change one when item_id is given; only the fields you send change. Links to a page, a term, a post type archive or any URL.',
				'properties'  => array(
					'menu'        => $menu + array(),
					'item_id'     => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Leave out to add a new item.' ),
					'type'        => array( 'type' => 'string', 'enum' => array( 'post', 'term', 'archive', 'custom' ), 'description' => 'post: any page, post or product. term: a category or other term. archive: list page of a post type. custom: a URL. Needed for new items.' ),
					'object_id'   => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Post ID or term ID.' ),
					'post_type'   => array( 'type' => 'string', 'description' => 'For type archive.' ),
					'url'         => array( 'type' => 'string', 'description' => 'For type custom. "#" makes an item that only opens a submenu.' ),
					'title'       => array( 'type' => 'string', 'description' => 'Default: the title of the linked page or term. Empty goes back to that.' ),
					'parent'      => array( 'type' => 'integer', 'minimum' => 0, 'description' => 'Item ID to put it under, 0 for top level.' ),
					'position'    => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Place among the items of the same parent, 1 is first. Default: last.' ),
					'new_tab'     => array( 'type' => 'boolean' ),
					'classes'     => array( 'type' => 'string', 'description' => 'CSS classes, separated by spaces.' ),
					'attr_title'  => array( 'type' => 'string', 'description' => 'Tooltip.' ),
					'description' => array( 'type' => 'string' ),
					'rel'         => array( 'type' => 'string', 'description' => 'For example nofollow.' ),
				),
				'toggle'      => array( 'wp_menus', 'write' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'save_item' ),
			)
		);
		WMC_Tool::register(
			'wmc/delete-menu-item',
			array(
				'label'       => 'Delete Menu Item',
				'description' => 'Remove one item from its menu. The linked page itself is not touched. Its sub items move up one level unless with_children is true.',
				'properties'  => array(
					'item_id'       => array( 'type' => 'integer', 'minimum' => 1 ),
					'with_children' => array( 'type' => 'boolean', 'default' => false ),
				),
				'required'    => array( 'item_id' ),
				'destructive' => true,
				'toggle'      => array( 'wp_menus', 'write' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'delete_item' ),
			)
		);
		WMC_Tool::register(
			'wmc/reorder-menu',
			array(
				'label'       => 'Reorder Menu',
				'description' => 'Set the order and nesting of a whole menu in one call. Send every item of the menu from top to bottom; use wmc/get-menu first. To move a single item, wmc/save-menu-item with position is shorter.',
				'properties'  => array(
					'menu'  => $menu,
					'items' => array(
						'type'     => 'array',
						'minItems' => 1,
						'maxItems' => 500,
						'items'    => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'properties'           => array(
								'id'     => array( 'type' => 'integer', 'minimum' => 1 ),
								'parent' => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0 ),
							),
							'required'             => array( 'id' ),
						),
					),
				),
				'required'    => array( 'menu', 'items' ),
				'toggle'      => array( 'wp_menus', 'write' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'reorder' ),
			)
		);
	}

	private static function menu( $menu ) {
		$found = wp_get_nav_menu_object( is_numeric( $menu ) ? (int) $menu : $menu );
		if ( $found ) {
			return $found;
		}
		$names = wp_list_pluck( wp_get_nav_menus(), 'name', 'term_id' );
		return WMC_Tool::error( 'wmc_not_found', 'There is no menu "' . $menu . '".', $names ? 'existing menus: ' . self::pairs( $names ) . '.' : 'create one with wmc/create-menu.' );
	}

	private static function pairs( array $names ) {
		$out = array();
		foreach ( $names as $id => $name ) {
			$out[] = html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) . ' (' . $id . ')';
		}
		return implode( ', ', $out );
	}

	private static function items( $menu_id ) {
		$items = wp_get_nav_menu_items( $menu_id, array( 'update_post_term_cache' => false ) );
		return $items ? $items : array();
	}

	private static function locations() {
		$set = get_nav_menu_locations();
		$out = array();
		foreach ( get_registered_nav_menus() as $slug => $label ) {
			$out[] = array( 'location' => $slug, 'label' => $label, 'menu_id' => (int) ( $set[ $slug ] ?? 0 ) );
		}
		return $out;
	}

	public static function get( array $input ) {
		if ( ! empty( $input['location'] ) ) {
			$set = get_nav_menu_locations();
			if ( empty( $set[ $input['location'] ] ) ) {
				$known = array_key_exists( $input['location'], get_registered_nav_menus() );
				return WMC_Tool::error( 'wmc_not_found', $known ? 'No menu is set for the location "' . $input['location'] . '".' : 'The theme has no location "' . $input['location'] . '".', $known ? 'set one with wmc/update-menu add_locations.' : 'use wmc/get-menu without parameters to see the locations.' );
			}
			$input['menu'] = (int) $set[ $input['location'] ];
		}
		if ( empty( $input['menu'] ) ) {
			$menus = array();
			foreach ( wp_get_nav_menus() as $menu ) {
				$menus[] = array( 'id' => $menu->term_id, 'name' => html_entity_decode( $menu->name, ENT_QUOTES, 'UTF-8' ), 'slug' => $menu->slug, 'items' => (int) $menu->count, 'locations' => array_keys( get_nav_menu_locations(), $menu->term_id, false ) );
			}
			$out = array( 'menus' => $menus, 'locations' => self::locations() );
			if ( wp_is_block_theme() ) {
				$out['note'] = 'This is a block theme: its header usually shows a Navigation block (post type wp_navigation, see wmc/query-posts) and not these menus.';
			}
			return $out;
		}
		$menu = self::menu( $input['menu'] );
		if ( is_wp_error( $menu ) ) {
			return $menu;
		}
		$items = self::items( $menu->term_id );
		return array(
			'id'        => $menu->term_id,
			'name'      => html_entity_decode( $menu->name, ENT_QUOTES, 'UTF-8' ),
			'locations' => array_keys( get_nav_menu_locations(), $menu->term_id, false ),
			'count'     => count( $items ),
			'items'     => self::tree( $items ),
		);
	}

	private static function tree( array $items ) {
		$ids      = wp_list_pluck( $items, 'ID' );
		$children = array();
		foreach ( $items as $item ) {
			$parent                = (int) $item->menu_item_parent;
			$parent                = in_array( $parent, $ids, true ) ? $parent : 0; // Items of a removed parent are shown at the top.
			$children[ $parent ][] = $item;
		}
		$build = function ( $parent ) use ( &$build, $children ) {
			$out = array();
			foreach ( $children[ $parent ] ?? array() as $item ) {
				$sub   = $build( (int) $item->ID );
				$out[] = self::row( $item ) + ( $sub ? array( 'children' => $sub ) : array() );
			}
			return $out;
		};
		return $build( 0 );
	}

	private static function row( $item ) {
		$types = array( 'post_type' => 'post', 'taxonomy' => 'term', 'post_type_archive' => 'archive' );
		$row   = array(
			'id'          => (int) $item->ID,
			'title'       => html_entity_decode( $item->title, ENT_QUOTES, 'UTF-8' ),
			'url'         => $item->url,
			'type'        => $types[ $item->type ] ?? $item->type,
			'object'      => 'custom' === $item->type ? '' : $item->object,
			'object_id'   => 'custom' === $item->type || 'post_type_archive' === $item->type ? 0 : (int) $item->object_id,
			'new_tab'     => '_blank' === $item->target,
			'classes'     => trim( implode( ' ', (array) $item->classes ) ),
			'attr_title'  => (string) get_post_field( 'post_excerpt', $item->ID, 'raw' ), // Core adds curly quotes to its own copy.
			'description' => trim( (string) get_post_field( 'post_content', $item->ID, 'raw' ) ),
			'rel'         => $item->xfn,
		);
		if ( ! empty( $item->_invalid ) ) {
			$row['problem'] = 'The linked page or term no longer exists; visitors do not see this item.';
		}
		return array_filter(
			$row,
			function ( $value ) {
				return '' !== $value && false !== $value && 0 !== $value;
			}
		);
	}

	public static function update( array $input ) {
		$menu = self::menu( $input['menu'] );
		if ( is_wp_error( $menu ) ) {
			return $menu;
		}
		$known = get_registered_nav_menus();
		foreach ( array_merge( $input['add_locations'] ?? array(), $input['remove_locations'] ?? array() ) as $location ) {
			if ( ! isset( $known[ $location ] ) ) {
				return WMC_Tool::error( 'wmc_unknown_location', 'The theme has no menu location "' . $location . '". Nothing was changed.', $known ? 'use one of: ' . implode( ', ', array_keys( $known ) ) . '.' : 'this theme has no menu locations; its header is edited in the Site Editor or a page builder.' );
			}
		}
		if ( isset( $input['name'] ) ) {
			$result = wp_update_nav_menu_object( $menu->term_id, array( 'menu-name' => wp_slash( $input['name'] ), 'description' => wp_slash( $menu->description ), 'parent' => $menu->parent ) );
			if ( is_wp_error( $result ) ) {
				return WMC_Tool::error( 'wmc_save_failed', wp_strip_all_tags( $result->get_error_message() ) );
			}
		}
		$set      = get_nav_menu_locations();
		$replaced = array();
		foreach ( $input['remove_locations'] ?? array() as $location ) {
			if ( (int) ( $set[ $location ] ?? 0 ) === $menu->term_id ) {
				$set[ $location ] = 0;
			}
		}
		foreach ( $input['add_locations'] ?? array() as $location ) {
			$old = (int) ( $set[ $location ] ?? 0 );
			if ( $old && $old !== $menu->term_id ) {
				$replaced[ $location ] = $old;
			}
			$set[ $location ] = $menu->term_id;
		}
		if ( $set !== get_nav_menu_locations() ) {
			set_theme_mod( 'nav_menu_locations', $set );
		}
		$menu = wp_get_nav_menu_object( $menu->term_id );
		return array( 'id' => $menu->term_id, 'name' => html_entity_decode( $menu->name, ENT_QUOTES, 'UTF-8' ), 'locations' => self::locations(), 'replaced_menus' => $replaced );
	}

	/** The menu item post and its menu, or WP_Error. */
	private static function item( $id ) {
		$post  = get_post( (int) $id );
		$menus = $post && 'nav_menu_item' === $post->post_type ? wp_get_object_terms( $post->ID, 'nav_menu', array( 'fields' => 'ids' ) ) : array();
		if ( ! $menus || is_wp_error( $menus ) || 'publish' !== $post->post_status ) {
			return WMC_Tool::error( 'wmc_not_found', 'There is no menu item ' . (int) $id . '.', 'use wmc/get-menu to see the item IDs; they are not page IDs.' );
		}
		return array( wp_setup_nav_menu_item( clone $post ), (int) $menus[0], $post );
	}

	public static function save_item( array $input ) {
		$current = null;
		if ( ! empty( $input['item_id'] ) ) {
			$found = self::item( $input['item_id'] );
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			list( $current, $menu_id, $raw ) = $found;
			if ( isset( $input['menu'] ) ) {
				$menu = self::menu( $input['menu'] );
				if ( is_wp_error( $menu ) ) {
					return $menu;
				}
				if ( $menu->term_id !== $menu_id ) {
					return WMC_Tool::error( 'wmc_other_menu', 'Item ' . $current->ID . ' belongs to menu ' . $menu_id . ', not ' . $menu->term_id . '.', 'add a new item to the other menu and delete this one.' );
				}
			}
			$data = array(
				'menu-item-object-id'   => $current->object_id,
				'menu-item-object'      => $current->object,
				'menu-item-parent-id'   => $current->menu_item_parent,
				'menu-item-position'    => $current->menu_order,
				'menu-item-type'        => $current->type,
				'menu-item-title'       => $raw->post_title, // Empty means: follow the page title.
				'menu-item-url'         => $current->url,
				'menu-item-description' => $raw->post_content,
				'menu-item-attr-title'  => $raw->post_excerpt,
				'menu-item-target'      => $current->target,
				'menu-item-classes'     => implode( ' ', (array) $current->classes ),
				'menu-item-xfn'         => $current->xfn,
			);
		} else {
			if ( ! isset( $input['menu'] ) ) {
				return WMC_Tool::error( 'wmc_missing_menu', 'A new item needs a menu.', 'use wmc/get-menu without parameters to see the menus.' );
			}
			$menu = self::menu( $input['menu'] );
			if ( is_wp_error( $menu ) ) {
				return $menu;
			}
			$menu_id = $menu->term_id;
			if ( empty( $input['type'] ) ) {
				return WMC_Tool::error( 'wmc_missing_type', 'A new item needs a type.', 'use post with object_id, term with object_id, archive with post_type, or custom with url and title.' );
			}
			$data = array( 'menu-item-parent-id' => 0, 'menu-item-position' => 0 );
		}

		$target = self::target( $input, $current );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		$data = array_merge( $data, $target, array( 'menu-item-status' => 'publish' ) );
		foreach ( array( 'title' => 'title', 'classes' => 'classes', 'attr_title' => 'attr-title', 'description' => 'description', 'rel' => 'xfn' ) as $from => $to ) {
			if ( isset( $input[ $from ] ) ) {
				$data[ 'menu-item-' . $to ] = $input[ $from ];
			}
		}
		if ( isset( $input['new_tab'] ) ) {
			$data['menu-item-target'] = $input['new_tab'] ? '_blank' : '';
		}
		if ( 'custom' === $data['menu-item-type'] && '' === trim( (string) ( $data['menu-item-title'] ?? '' ) ) ) {
			return WMC_Tool::error( 'wmc_missing_title', 'An item with a typed URL needs a title.' );
		}

		$items = self::items( $menu_id );
		if ( isset( $input['parent'] ) ) {
			$parents = wp_list_pluck( $items, 'menu_item_parent', 'ID' );
			if ( $input['parent'] && ! isset( $parents[ $input['parent'] ] ) ) {
				return WMC_Tool::error( 'wmc_bad_parent', 'Item ' . $input['parent'] . ' is not in this menu.', 'parent is the ID of a menu item, not of a page. See wmc/get-menu.' );
			}
			for ( $up = (int) $input['parent']; $up && $current; $up = (int) ( $parents[ $up ] ?? 0 ) ) {
				if ( $up === (int) $current->ID ) {
					return WMC_Tool::error( 'wmc_bad_parent', 'An item cannot be placed under itself or its own sub item.' );
				}
			}
			$data['menu-item-parent-id'] = (int) $input['parent'];
		}

		$id = wp_update_nav_menu_item( $menu_id, $current ? (int) $current->ID : 0, wp_slash( $data ) );
		if ( is_wp_error( $id ) ) {
			return WMC_Tool::error( 'wmc_save_failed', $id->get_error_message() );
		}
		if ( isset( $input['position'] ) || ( $current && isset( $input['parent'] ) && (int) $input['parent'] !== (int) $current->menu_item_parent ) ) {
			self::place( $menu_id, $id, (int) $data['menu-item-parent-id'], $input['position'] ?? PHP_INT_MAX );
		}
		clean_post_cache( $id );
		$saved = self::item( $id );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		return array( 'action' => $current ? 'updated' : 'added', 'menu_id' => $menu_id, 'item' => self::row( $saved[0] ), 'menu' => self::outline( $menu_id ) );
	}

	/** What the item links to, checked. */
	private static function target( array $input, $current ) {
		$names = array( 'post_type' => 'post', 'taxonomy' => 'term', 'post_type_archive' => 'archive', 'custom' => 'custom' );
		$type  = $input['type'] ?? ( $names[ $current->type ] ?? 'custom' );
		if ( $current && ! array_intersect_key( $input, array_flip( array( 'type', 'object_id', 'url', 'post_type' ) ) ) ) {
			return array();
		}
		if ( 'custom' === $type ) {
			if ( $current && ! isset( $input['url'] ) && 'custom' === $current->type ) {
				return array();
			}
			if ( isset( $input['object_id'] ) ) {
				return WMC_Tool::error( 'wmc_bad_target', 'A custom item has a url, not an object_id.', 'send type post or term with object_id.' );
			}
			$url   = trim( $input['url'] ?? '' );
			$clean = '#' === ( $url[0] ?? '' ) ? $url : esc_url_raw( $url );
			if ( '' === $clean ) {
				return WMC_Tool::error( 'wmc_bad_url', '"' . $url . '" is not an address WordPress accepts.', 'send a full URL, a path such as /contact/, or "#".' );
			}
			return array( 'menu-item-type' => 'custom', 'menu-item-object' => 'custom', 'menu-item-object-id' => 0, 'menu-item-url' => $clean );
		}
		if ( 'archive' === $type ) {
			$name = $input['post_type'] ?? ( $current->object ?? '' );
			if ( ! $name || ! get_post_type_archive_link( $name ) ) {
				return WMC_Tool::error( 'wmc_bad_target', 'The post type "' . $name . '" has no list page.', 'use wmc/list-post-types and pick one with archive_url.' );
			}
			return array( 'menu-item-type' => 'post_type_archive', 'menu-item-object' => $name, 'menu-item-object-id' => 0, 'menu-item-url' => '' );
		}
		$id = (int) ( $input['object_id'] ?? 0 );
		if ( 'term' === $type ) {
			$term = $id ? get_term( $id ) : null;
			$tax  = $term && ! is_wp_error( $term ) ? get_taxonomy( $term->taxonomy ) : null;
			if ( ! $tax || ! $tax->public || 'nav_menu' === $tax->name ) {
				return WMC_Tool::error( 'wmc_bad_target', 'There is no public term ' . $id . '.', 'use wmc/get-terms to find it.' );
			}
			return array( 'menu-item-type' => 'taxonomy', 'menu-item-object' => $tax->name, 'menu-item-object-id' => $id, 'menu-item-url' => '' );
		}
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || ! is_post_type_viewable( $post->post_type ) || 'trash' === $post->post_status ) {
			return WMC_Tool::error( 'wmc_bad_target', 'There is no page or post ' . $id . ' that a menu can link to.', 'use wmc/query-posts to find it.' );
		}
		return array( 'menu-item-type' => 'post_type', 'menu-item-object' => $post->post_type, 'menu-item-object-id' => $id, 'menu-item-url' => '' );
	}

	/** Titles only, indented, so the result shows where everything ended up. */
	private static function outline( $menu_id ) {
		$lines = array();
		$walk  = function ( $items, $depth ) use ( &$walk, &$lines ) {
			foreach ( $items as $item ) {
				$lines[] = str_repeat( '— ', $depth ) . $item['title'] . ' (' . $item['id'] . ')';
				$walk( $item['children'] ?? array(), $depth + 1 );
			}
		};
		$walk( self::tree( self::items( $menu_id ) ), 0 );
		return $lines;
	}

	/** Put one item at a position among its siblings and renumber the menu. */
	private static function place( $menu_id, $id, $parent, $position ) {
		$parents = array();
		foreach ( self::items( $menu_id ) as $item ) {
			$parents[ (int) $item->ID ] = (int) $item->menu_item_parent;
		}
		unset( $parents[ $id ] );
		$siblings = array_keys( $parents, $parent, true );
		array_splice( $siblings, min( $position - 1, count( $siblings ) ), 0, array( $id ) );
		$parents[ $id ] = $parent;

		$order = array();
		$walk  = function ( $under ) use ( &$walk, &$order, $parents, $siblings, $parent ) {
			foreach ( $under === $parent ? $siblings : array_keys( $parents, $under, true ) as $child ) {
				$order[ $child ] = $under;
				$walk( $child );
			}
		};
		$walk( 0 );
		self::write_order( $order + $parents );
	}

	/** $order: item ID => parent ID, in the wanted order. */
	private static function write_order( array $order ) {
		$position = 0;
		foreach ( $order as $id => $parent ) {
			++$position;
			if ( (int) get_post_meta( $id, '_menu_item_menu_item_parent', true ) !== $parent ) {
				update_post_meta( $id, '_menu_item_menu_item_parent', (string) $parent );
			}
			if ( (int) get_post_field( 'menu_order', $id ) !== $position ) {
				wp_update_post( array( 'ID' => $id, 'menu_order' => $position ) );
			}
		}
	}

	public static function delete_item( array $input ) {
		$found = self::item( $input['item_id'] );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		list( $item, $menu_id ) = $found;
		$children               = array();
		foreach ( self::items( $menu_id ) as $other ) {
			$children[ (int) $other->menu_item_parent ][] = (int) $other->ID;
		}
		$gone = array( (int) $item->ID );
		if ( ! empty( $input['with_children'] ) ) {
			for ( $i = 0; $i < count( $gone ); $i++ ) { // phpcs:ignore Generic.CodeAnalysis.ForLoopWithTestFunctionCall
				$gone = array_merge( $gone, array_diff( $children[ $gone[ $i ] ] ?? array(), $gone ) );
			}
		} else {
			foreach ( $children[ (int) $item->ID ] ?? array() as $child ) {
				update_post_meta( $child, '_menu_item_menu_item_parent', (string) (int) $item->menu_item_parent );
			}
		}
		foreach ( $gone as $id ) {
			if ( ! wp_delete_post( $id, true ) ) {
				return WMC_Tool::error( 'wmc_delete_failed', 'Menu item ' . $id . ' could not be deleted.' );
			}
		}
		return array( 'removed' => count( $gone ), 'title' => html_entity_decode( $item->title, ENT_QUOTES, 'UTF-8' ), 'menu_id' => $menu_id, 'menu' => self::outline( $menu_id ) );
	}

	public static function reorder( array $input ) {
		$menu = self::menu( $input['menu'] );
		if ( is_wp_error( $menu ) ) {
			return $menu;
		}
		$titles = wp_list_pluck( self::items( $menu->term_id ), 'title', 'ID' );
		$order  = array();
		foreach ( $input['items'] as $row ) {
			if ( isset( $order[ $row['id'] ] ) ) {
				return WMC_Tool::error( 'wmc_double_item', 'Item ' . $row['id'] . ' is listed twice. Nothing was changed.' );
			}
			$order[ (int) $row['id'] ] = (int) ( $row['parent'] ?? 0 );
		}
		$unknown = array_diff( array_merge( array_keys( $order ), array_filter( $order ) ), array_keys( $titles ) );
		if ( $unknown ) {
			return WMC_Tool::error( 'wmc_not_found', 'Not in this menu: ' . implode( ', ', array_unique( $unknown ) ) . '. Nothing was changed.', 'use wmc/get-menu to see the item IDs; they are not page IDs.' );
		}
		$missing = array_diff_key( $titles, $order );
		if ( $missing ) {
			return WMC_Tool::error( 'wmc_missing_items', 'These items were left out: ' . self::pairs( $missing ) . '. Nothing was changed.', 'send all items of the menu. Remove one with wmc/delete-menu-item.' );
		}
		foreach ( array_keys( $order ) as $id ) {
			$seen = array();
			for ( $up = $id; $up; $up = $order[ $up ] ) {
				if ( isset( $seen[ $up ] ) ) {
					return WMC_Tool::error( 'wmc_bad_parent', 'Item ' . $id . ' would end up under itself. Nothing was changed.' );
				}
				$seen[ $up ] = true;
			}
		}
		self::write_order( $order );
		return array( 'menu_id' => $menu->term_id, 'menu' => self::outline( $menu->term_id ) );
	}
}

WMC_WP_Menus::init();
