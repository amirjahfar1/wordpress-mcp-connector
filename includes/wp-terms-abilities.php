<?php
/**
 * Terms of any taxonomy: categories, tags, product categories, custom ones.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_WP_Terms {

	public static function init() {
		WMC_Tool::module(
			array(
				'id'      => 'wp_terms',
				'title'   => 'Terms of Any Taxonomy',
				'icon'    => '🏷️',
				'toggles' => array(
					'read'   => array( 'label' => 'Read Terms', 'desc' => 'List and search categories, tags and custom terms.', 'badge' => 'read' ),
					'write'  => array( 'label' => 'Create, Edit and Assign Terms', 'desc' => 'Create or change terms and set them on content. Can be undone.', 'badge' => 'write' ),
					'delete' => array( 'label' => 'Delete Terms', 'desc' => 'Delete terms. Undo also puts them back on their posts.', 'badge' => 'danger' ),
				),
				'prompt'  => 'For every taxonomy: category, post_tag, product_cat, product_tag and custom ones (wmc/list-taxonomies). The wmc/*-category and wmc/*-tag tools only know the two blog taxonomies.',
			)
		);
		add_action( 'wmc_register_tools', array( self::class, 'register' ) );
	}

	public static function can() {
		return current_user_can( 'edit_posts' );
	}

	public static function register() {
		$taxonomy = array( 'type' => 'string', 'description' => 'For example category, post_tag, product_cat. See wmc/list-taxonomies.' );

		WMC_Tool::register(
			'wmc/get-terms',
			array(
				'label'       => 'Get Terms',
				'description' => 'List or search the terms of any taxonomy, with parent, number of posts and link. With term_ids it returns those terms in full, including custom fields and children.',
				'properties'  => array(
					'taxonomy'   => $taxonomy,
					'term_ids'   => array( 'type' => 'array', 'items' => array( 'type' => 'integer', 'minimum' => 1 ), 'maxItems' => 50 ),
					'search'     => array( 'type' => 'string' ),
					'parent'     => array( 'type' => 'integer', 'minimum' => 0, 'description' => 'Only direct children of this term; 0 for top level.' ),
					'hide_empty' => array( 'type' => 'boolean', 'default' => false ),
					'orderby'    => array( 'type' => 'string', 'enum' => array( 'name', 'count', 'term_id', 'slug' ), 'default' => 'name' ),
					'page'       => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ),
					'per_page'   => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 50 ),
				),
				'required'    => array( 'taxonomy' ),
				'readonly'    => true,
				'toggle'      => array( 'wp_terms', 'read' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'get' ),
			)
		);
		WMC_Tool::register(
			'wmc/save-term',
			array(
				'label'       => 'Save Term',
				'description' => 'Create a term in any taxonomy, or update one when term_id is given; only the fields you send change.',
				'properties'  => array(
					'taxonomy'    => $taxonomy,
					'term_id'     => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Leave out to create.' ),
					'name'        => array( 'type' => 'string', 'minLength' => 1 ),
					'slug'        => array( 'type' => 'string', 'description' => 'Changing the slug of an existing term changes its address.' ),
					'description' => array( 'type' => 'string' ),
					'parent'      => array( 'type' => 'integer', 'minimum' => 0, 'description' => 'Parent term ID, 0 for top level.' ),
					'meta'        => array( 'type' => 'object', 'description' => 'Custom fields, name => value; null removes one. For a product category image: {"thumbnail_id": media ID}.' ),
				),
				'required'    => array( 'taxonomy' ),
				'toggle'      => array( 'wp_terms', 'write' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'save' ),
			)
		);
		WMC_Tool::register(
			'wmc/delete-term',
			array(
				'label'       => 'Delete Term',
				'description' => 'Delete a term of any taxonomy. Its posts stay but lose the term; child terms move up one level. Use dry_run first to see how many posts are affected.',
				'properties'  => array(
					'taxonomy' => $taxonomy,
					'term_id'  => array( 'type' => 'integer', 'minimum' => 1 ),
					'dry_run'  => array( 'type' => 'boolean', 'default' => false ),
				),
				'required'    => array( 'taxonomy', 'term_id' ),
				'destructive' => true,
				'toggle'      => array( 'wp_terms', 'delete' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'delete' ),
			)
		);
		WMC_Tool::register(
			'wmc/set-post-terms',
			array(
				'label'       => 'Set Post Terms',
				'description' => 'Put terms of any taxonomy on one or more posts of any type: replace what is there, add to it, or remove.',
				'properties'  => array(
					'post_ids'       => array( 'type' => 'array', 'items' => array( 'type' => 'integer', 'minimum' => 1 ), 'minItems' => 1, 'maxItems' => 100 ),
					'taxonomy'       => $taxonomy,
					'terms'          => array( 'type' => 'array', 'items' => array( 'type' => array( 'integer', 'string' ) ), 'maxItems' => 100, 'description' => 'Term IDs, names or slugs. Empty with mode replace removes all.' ),
					'mode'           => array( 'type' => 'string', 'enum' => array( 'replace', 'add', 'remove' ), 'default' => 'replace' ),
					'create_missing' => array( 'type' => 'boolean', 'default' => false, 'description' => 'Create names that do not exist yet.' ),
				),
				'required'    => array( 'post_ids', 'taxonomy', 'terms' ),
				'toggle'      => array( 'wp_terms', 'write' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'set_on_posts' ),
			)
		);
	}

	private static function taxonomy( $name ) {
		$tax = get_taxonomy( $name );
		if ( 'nav_menu' === $name ) {
			return WMC_Tool::error( 'wmc_other_tool', 'Menus are not edited as terms.', 'use wmc/get-menu and wmc/update-menu.' );
		}
		if ( ! $tax || ( ! $tax->public && ! $tax->show_ui ) ) {
			return WMC_Tool::error( 'wmc_unknown_taxonomy', 'There is no taxonomy "' . $name . '".', 'use wmc/list-taxonomies.' );
		}
		return $tax;
	}

	private static function plain( $text ) {
		return html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' );
	}

	private static function row( $term ) {
		$link = get_term_link( $term );
		return array(
			'id'          => $term->term_id,
			'name'        => self::plain( $term->name ),
			'slug'        => $term->slug,
			'parent'      => (int) $term->parent,
			'count'       => (int) $term->count,
			'description' => self::plain( $term->description ),
			'url'         => is_wp_error( $link ) ? null : $link,
		);
	}

	public static function get( array $input ) {
		$tax = self::taxonomy( $input['taxonomy'] );
		if ( is_wp_error( $tax ) ) {
			return $tax;
		}
		if ( ! empty( $input['term_ids'] ) ) {
			$out     = array();
			$missing = array();
			foreach ( $input['term_ids'] as $id ) {
				$term = get_term( (int) $id, $tax->name );
				if ( ! $term || is_wp_error( $term ) ) {
					$missing[] = (int) $id;
					continue;
				}
				$meta = array();
				foreach ( get_term_meta( $term->term_id ) as $key => $values ) {
					if ( ! is_protected_meta( $key, 'term' ) || current_user_can( 'manage_options' ) ) {
						$values       = array_map( 'maybe_unserialize', $values );
						$meta[ $key ] = 1 === count( $values ) ? $values[0] : $values;
					}
				}
				$children = get_terms( array( 'taxonomy' => $tax->name, 'parent' => $term->term_id, 'hide_empty' => false, 'fields' => 'id=>name' ) );
				$out[]    = self::row( $term ) + array( 'meta' => WMC_Site::mask( $meta ), 'children' => is_wp_error( $children ) ? array() : array_map( array( self::class, 'plain' ), $children ) );
			}
			return $out ? array( 'terms' => $out, 'not_found' => $missing ) : WMC_Tool::error( 'wmc_not_found', 'None of these terms exist in ' . $tax->name . '.' );
		}
		$args = array( 'taxonomy' => $tax->name, 'hide_empty' => ! empty( $input['hide_empty'] ) );
		if ( isset( $input['search'] ) && '' !== $input['search'] ) {
			$args['search'] = esc_html( $input['search'] ); // Names are stored with entities.
		}
		if ( isset( $input['parent'] ) ) {
			$args['parent'] = (int) $input['parent'];
		}
		$total    = (int) wp_count_terms( $args );
		$per_page = (int) ( $input['per_page'] ?? 50 );
		$page     = (int) ( $input['page'] ?? 1 );
		$orderby  = $input['orderby'] ?? 'name';
		$terms    = get_terms( $args + array( 'number' => $per_page, 'offset' => ( $page - 1 ) * $per_page, 'orderby' => $orderby, 'order' => 'count' === $orderby ? 'DESC' : 'ASC', 'hierarchical' => false ) );
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}
		return array( 'total' => $total, 'page' => $page, 'pages' => (int) ceil( $total / $per_page ), 'terms' => array_map( array( self::class, 'row' ), array_values( $terms ) ) );
	}

	private static function find( $id, $tax ) {
		$term = get_term( (int) $id, $tax->name );
		return $term && ! is_wp_error( $term ) ? $term : WMC_Tool::error( 'wmc_not_found', 'There is no term ' . (int) $id . ' in ' . $tax->name . '.', 'use wmc/get-terms.' );
	}

	public static function save( array $input ) {
		$tax = self::taxonomy( $input['taxonomy'] );
		if ( is_wp_error( $tax ) ) {
			return $tax;
		}
		$creating = empty( $input['term_id'] );
		$term     = null;
		if ( ! $creating ) {
			$term = self::find( $input['term_id'], $tax );
			if ( is_wp_error( $term ) ) {
				return $term;
			}
		}
		if ( ! ( $creating ? current_user_can( $tax->cap->edit_terms ) : current_user_can( 'edit_term', $term->term_id ) ) ) {
			return WMC_Tool::error( 'wmc_forbidden', 'Your account may not change terms of ' . $tax->name . '.' );
		}
		if ( $creating && empty( $input['name'] ) ) {
			return WMC_Tool::error( 'wmc_missing_name', 'A new term needs a name.' );
		}
		if ( ! empty( $input['parent'] ) ) {
			if ( ! $tax->hierarchical ) {
				return WMC_Tool::error( 'wmc_bad_parent', 'Terms of ' . $tax->name . ' have no parents.' );
			}
			$parent = self::find( $input['parent'], $tax );
			if ( is_wp_error( $parent ) ) {
				return $parent;
			}
			if ( $term && ( $parent->term_id === $term->term_id || in_array( $term->term_id, get_ancestors( $parent->term_id, $tax->name, 'taxonomy' ), true ) ) ) {
				return WMC_Tool::error( 'wmc_bad_parent', 'A term cannot be placed under itself or its own child.' );
			}
		}
		foreach ( array_keys( (array) ( $input['meta'] ?? array() ) ) as $key ) {
			if ( '' === (string) $key || is_protected_meta( (string) $key, 'term' ) ) {
				return WMC_Tool::error( 'wmc_hidden_field', '"' . $key . '" is a hidden field that WordPress or a plugin manages. Nothing was saved.' );
			}
		}

		$args = array_intersect_key( $input, array_flip( array( 'slug', 'description', 'parent' ) ) );
		if ( $creating ) {
			$result = wp_insert_term( wp_slash( $input['name'] ), $tax->name, wp_slash( $args ) );
		} else {
			if ( isset( $input['name'] ) ) {
				$args['name'] = $input['name'];
			}
			$result = $args ? wp_update_term( $term->term_id, $tax->name, wp_slash( $args ) ) : array( 'term_id' => $term->term_id );
		}
		if ( is_wp_error( $result ) ) {
			$existing = (int) $result->get_error_data( 'term_exists' );
			return WMC_Tool::error( 'wmc_save_failed', self::plain( $result->get_error_message() ), $existing ? 'use the existing term ' . $existing . '.' : '' );
		}
		$id = (int) $result['term_id'];
		foreach ( (array) ( $input['meta'] ?? array() ) as $key => $value ) {
			null === $value ? delete_term_meta( $id, wp_slash( $key ) ) : update_term_meta( $id, wp_slash( $key ), wp_slash( $value ) );
		}
		clean_term_cache( $id, $tax->name );
		return array( 'action' => $creating ? 'created' : 'updated', 'taxonomy' => $tax->name ) + self::row( get_term( $id, $tax->name ) );
	}

	public static function delete( array $input ) {
		$tax = self::taxonomy( $input['taxonomy'] );
		if ( is_wp_error( $tax ) ) {
			return $tax;
		}
		$term = self::find( $input['term_id'], $tax );
		if ( is_wp_error( $term ) ) {
			return $term;
		}
		if ( ! current_user_can( 'delete_term', $term->term_id ) ) {
			$default = (int) get_option( 'default_' . $tax->name ) === $term->term_id || ( 'category' === $tax->name && (int) get_option( 'default_category' ) === $term->term_id );
			return $default
				? WMC_Tool::error( 'wmc_default_term', '"' . self::plain( $term->name ) . '" is the default of ' . $tax->name . ' and cannot be deleted.', 'choose another default first, for categories with wmc/update-settings default_category.' )
				: WMC_Tool::error( 'wmc_forbidden', 'Your account may not delete terms of ' . $tax->name . '.' );
		}
		$children = get_terms( array( 'taxonomy' => $tax->name, 'parent' => $term->term_id, 'hide_empty' => false, 'fields' => 'ids' ) );
		$out      = array( 'taxonomy' => $tax->name, 'id' => $term->term_id, 'name' => self::plain( $term->name ), 'posts_affected' => count( (array) get_objects_in_term( $term->term_id, $tax->name ) ), 'children_moved_up' => is_wp_error( $children ) ? 0 : count( $children ) );
		if ( ! empty( $input['dry_run'] ) ) {
			return array( 'dry_run' => true ) + $out;
		}
		$result = wp_delete_term( $term->term_id, $tax->name );
		if ( true !== $result ) {
			return is_wp_error( $result ) ? $result : WMC_Tool::error( 'wmc_delete_failed', 'WordPress refused to delete this term.', 'it may be the default term of the taxonomy.' );
		}
		return array( 'deleted' => true ) + $out;
	}

	/**
	 * Turn IDs, names and slugs into term IDs, checking that they may be put on this post type.
	 */
	public static function resolve( $taxonomy, array $terms, $post_type, $create ) {
		$tax = self::taxonomy( $taxonomy );
		if ( is_wp_error( $tax ) ) {
			return $tax;
		}
		if ( ! is_object_in_taxonomy( $post_type, $tax->name ) ) {
			return WMC_Tool::error( 'wmc_wrong_taxonomy', '"' . $post_type . '" entries do not use ' . $tax->name . '.', 'they use: ' . ( implode( ', ', get_object_taxonomies( $post_type ) ) ?: 'none' ) . '.' );
		}
		if ( ! current_user_can( $tax->cap->assign_terms ) ) {
			return WMC_Tool::error( 'wmc_forbidden', 'Your account may not assign terms of ' . $tax->name . '.' );
		}
		$ids = array();
		$new = array();
		foreach ( $terms as $value ) {
			$found = is_int( $value ) ? get_term( $value, $tax->name ) : null;
			if ( ! is_int( $value ) ) {
				$value = trim( (string) $value );
				$found = get_term_by( 'name', wp_slash( $value ), $tax->name ) ?: get_term_by( 'name', esc_html( $value ), $tax->name );
				$found = $found ?: get_term_by( 'slug', $value, $tax->name );
				$found = $found ?: ( ctype_digit( $value ) ? get_term( (int) $value, $tax->name ) : null );
			}
			if ( $found && ! is_wp_error( $found ) ) {
				$ids[] = (int) $found->term_id;
			} elseif ( $create && ! is_int( $value ) && '' !== $value ) {
				$new[] = $value;
			} else {
				return WMC_Tool::error( 'wmc_unknown_term', 'There is no term "' . $value . '" in ' . $tax->name . '. Nothing was saved.', 'use wmc/get-terms to find it, or create it with wmc/save-term.' );
			}
		}
		if ( $new && ! current_user_can( $tax->cap->edit_terms ) ) {
			return WMC_Tool::error( 'wmc_forbidden', 'Your account may not create new terms: ' . implode( ', ', $new ) . '. Nothing was saved.' );
		}
		foreach ( $new as $name ) {
			$made = wp_insert_term( wp_slash( $name ), $tax->name );
			if ( is_wp_error( $made ) ) {
				return $made;
			}
			$ids[] = (int) $made['term_id'];
		}
		return array_values( array_unique( $ids ) );
	}

	public static function set_on_posts( array $input ) {
		$mode  = $input['mode'] ?? 'replace';
		$types = array();
		$posts = array_unique( array_map( 'intval', $input['post_ids'] ) );
		foreach ( $posts as $id ) {
			$type = get_post_type( $id );
			if ( ! $type || ! current_user_can( 'edit_post', $id ) ) {
				return $type
					? WMC_Tool::error( 'wmc_forbidden', 'Your account may not edit post ' . $id . '. Nothing was changed.' )
					: WMC_Tool::error( 'wmc_not_found', 'There is no post ' . $id . '. Nothing was changed.', 'use wmc/query-posts to find it.' );
			}
			$types[ $type ] = true;
		}
		$ids = array();
		foreach ( array_keys( $types ) as $type ) {
			$ids = self::resolve( $input['taxonomy'], $input['terms'], $type, 'remove' !== $mode && ! empty( $input['create_missing'] ) );
			if ( is_wp_error( $ids ) ) {
				return $ids;
			}
		}
		$out = array();
		foreach ( $posts as $id ) {
			$result = 'remove' === $mode ? wp_remove_object_terms( $id, $ids, $input['taxonomy'] ) : wp_set_object_terms( $id, $ids, $input['taxonomy'], 'add' === $mode );
			$now    = wp_get_object_terms( $id, $input['taxonomy'], array( 'fields' => 'id=>name' ) );
			$row    = array( 'post_id' => $id, 'title' => get_the_title( $id ), 'terms_now' => is_wp_error( $now ) ? array() : array_map( array( self::class, 'plain' ), $now ) );
			if ( is_wp_error( $result ) ) {
				$row['error'] = $result->get_error_message();
			}
			$out[] = $row;
		}
		return array( 'taxonomy' => $input['taxonomy'], 'mode' => $mode, 'posts' => $out );
	}
}

WMC_WP_Terms::init();
