<?php
/**
 * Content of any post type: find, create, edit in part, duplicate, trash, restore,
 * and see what a visitor gets.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_WP_Content {

	/** Types with their own tools or their own storage. */
	const OTHER_TOOLS = array(
		'product'           => 'the wmc/*-woo-product tools',
		'product_variation' => 'the wmc/*-woo-variation tools',
		'shop_order'        => 'the wmc/*-woo-order tools',
		'shop_order_refund' => 'the wmc/*-woo-order tools',
		'shop_coupon'       => 'wmc/create-woo-coupon and wmc/update-woo-coupon',
		'attachment'        => 'wmc/create-media and wmc/update-media',
		'nav_menu_item'     => 'wmc/save-menu-item',
		'elementor_library' => 'wmc/elementor-save-template and the other wmc/elementor-* tools',
		'wp_global_styles'  => 'the Site Editor',
	);

	public static function init() {
		WMC_Tool::module(
			array(
				'id'      => 'wp_content',
				'title'   => 'Content of Any Type',
				'icon'    => '🗂️',
				'toggles' => array(
					'read'  => array( 'label' => 'Find and Read Content', 'desc' => 'Search posts, pages and custom types, list the types, and load the page a visitor sees.', 'badge' => 'read' ),
					'write' => array( 'label' => 'Create and Edit Content', 'desc' => 'Create, edit, partly edit and duplicate posts of any type. Can be undone.', 'badge' => 'write' ),
					'trash' => array( 'label' => 'Trash and Restore Content', 'desc' => 'Move content to the trash and back. Nothing is deleted for good.', 'badge' => 'write' ),
				),
				'prompt'  => 'These work for every post type, including custom ones: wmc/list-post-types shows them. For a small change inside a long text use wmc/patch-post-content (read the exact text with wmc/inspect-post first), not wmc/update-post with the whole content. Prefer wmc/trash-post over wmc/delete-post. After a visible change, wmc/get-page-html shows what a visitor really gets, without a login; an old result usually means a cache (wmc/clear-cache).',
			)
		);
		add_action( 'wmc_register_tools', array( self::class, 'register' ) );
	}

	public static function can() {
		return current_user_can( 'edit_posts' );
	}

	public static function register() {
		$types = array( 'type' => array( 'string', 'array' ), 'items' => array( 'type' => 'string' ) );
		$ids   = array( 'type' => 'array', 'items' => array( 'type' => 'integer', 'minimum' => 1 ), 'minItems' => 1, 'maxItems' => 100 );
		$dry   = array( 'type' => 'boolean', 'default' => false, 'description' => 'Only report what would happen.' );

		WMC_Tool::register(
			'wmc/list-post-types',
			array(
				'label'       => 'List Post Types',
				'description' => 'All content types of the site (posts, pages, products, custom types) with their taxonomies, supported features and number of entries.',
				'readonly'    => true,
				'toggle'      => array( 'wp_content', 'read' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'list_types' ),
			)
		);
		WMC_Tool::register(
			'wmc/list-taxonomies',
			array(
				'label'       => 'List Taxonomies',
				'description' => 'All ways to group content (categories, tags, product categories, custom taxonomies), the post types they belong to and how many terms they have.',
				'properties'  => array( 'post_type' => array( 'type' => 'string', 'description' => 'Only taxonomies of this post type.' ) ),
				'readonly'    => true,
				'toggle'      => array( 'wp_content', 'read' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'list_taxonomies' ),
			)
		);
		WMC_Tool::register(
			'wmc/query-posts',
			array(
				'label'       => 'Query Posts',
				'description' => 'Find content of any post type by text, status, author, term, parent, date or custom field. Returns a short row per entry without the content; read one with wmc/inspect-post.',
				'properties'  => array(
					'post_type'      => $types + array( 'description' => 'One type, a list, or "any" (default).' ),
					'status'         => $types + array( 'description' => 'publish (default), draft, pending, future, private, trash, a list, or "any" (all but trash).' ),
					'search'         => array( 'type' => 'string', 'description' => 'Words in title, excerpt or content. To search page builder text and custom fields too, use wmc/search-content.' ),
					'ids'            => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'maxItems' => 100 ),
					'slug'           => array( 'type' => 'string' ),
					'author'         => array( 'type' => 'integer', 'description' => 'User ID.' ),
					'parent'         => array( 'type' => 'integer', 'minimum' => 0, 'description' => '0 for top level only.' ),
					'terms'          => array( 'type' => 'object', 'description' => 'Taxonomy name => term IDs or slugs, for example {"category":[3],"genre":["jazz"]}. All taxonomies must match.', 'additionalProperties' => array( 'type' => 'array' ) ),
					'after'          => array( 'type' => 'string', 'description' => 'Published on or after, YYYY-MM-DD.' ),
					'before'         => array( 'type' => 'string', 'description' => 'Published on or before, YYYY-MM-DD.' ),
					'modified_after' => array( 'type' => 'string', 'description' => 'Changed on or after, YYYY-MM-DD.' ),
					'meta_key'       => array( 'type' => 'string', 'description' => 'Custom field name.' ),
					'meta_value'     => array( 'type' => array( 'string', 'number' ), 'description' => 'Its value. Leave out to only check that the field exists.' ),
					'meta_compare'   => array( 'type' => 'string', 'enum' => array( '=', '!=', '>', '>=', '<', '<=', 'LIKE', 'NOT EXISTS' ), 'default' => '=' ),
					'orderby'        => array( 'type' => 'string', 'enum' => array( 'date', 'modified', 'title', 'menu_order', 'ID', 'relevance', 'comment_count', 'rand' ), 'default' => 'date' ),
					'order'          => array( 'type' => 'string', 'enum' => array( 'asc', 'desc' ), 'default' => 'desc' ),
					'page'           => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ),
					'per_page'       => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20 ),
				),
				'readonly'    => true,
				'toggle'      => array( 'wp_content', 'read' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'query' ),
			)
		);
		WMC_Tool::register(
			'wmc/get-page-html',
			array(
				'label'       => 'Get Page HTML',
				'description' => 'Load a page of this site the way a visitor without a login gets it, after caches, theme and builders. Use it to check a change. Returns status, title, description, canonical, robots, headings and the HTML or plain text in parts. JavaScript is not run.',
				'properties'  => array(
					'post_id'   => array( 'type' => 'integer', 'minimum' => 1 ),
					'url'       => array( 'type' => 'string', 'description' => 'Address or path on this site. Default: the home page.' ),
					'format'    => array( 'type' => 'string', 'enum' => array( 'html', 'text' ), 'default' => 'html' ),
					'part'      => array( 'type' => 'string', 'enum' => array( 'body', 'head', 'full' ), 'default' => 'body' ),
					'find'      => array( 'type' => 'string', 'description' => 'Start at the first place this text appears.' ),
					'offset'    => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0 ),
					'max_chars' => array( 'type' => 'integer', 'minimum' => 200, 'maximum' => 100000, 'default' => 20000 ),
				),
				'readonly'    => true,
				'toggle'      => array( 'wp_content', 'read' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'page_html' ),
			)
		);
		WMC_Tool::register(
			'wmc/save-post',
			array(
				'label'       => 'Save Post',
				'description' => 'Create an entry of any post type, or update one when post_id is given; only the fields you send change. Handles slug, excerpt, parent, template, author, terms, custom fields and featured image, which wmc/create-post and wmc/update-post do not. New entries are drafts unless status says otherwise.',
				'properties'  => array(
					'post_id'        => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Leave out to create.' ),
					'post_type'      => array( 'type' => 'string', 'description' => 'Only when creating. Default post.' ),
					'title'          => array( 'type' => 'string' ),
					'content'        => array( 'type' => 'string', 'description' => 'Complete content. Refused on page builder pages.' ),
					'excerpt'        => array( 'type' => 'string' ),
					'status'         => array( 'type' => 'string', 'enum' => array( 'publish', 'draft', 'pending', 'private', 'future' ) ),
					'slug'           => array( 'type' => 'string' ),
					'date'           => array( 'type' => 'string', 'description' => 'YYYY-MM-DD HH:MM in the site\'s time zone. A future date with status publish schedules it.' ),
					'author'         => array( 'type' => 'integer', 'minimum' => 1 ),
					'parent'         => array( 'type' => 'integer', 'minimum' => 0 ),
					'menu_order'     => array( 'type' => 'integer' ),
					'template'       => array( 'type' => 'string', 'description' => 'Page template file, or "default".' ),
					'comment_status' => array( 'type' => 'string', 'enum' => array( 'open', 'closed' ) ),
					'sticky'         => array( 'type' => 'boolean', 'description' => 'Posts only.' ),
					'password'       => array( 'type' => 'string', 'description' => 'Visitors must type this to read it. Empty removes it.' ),
					'terms'          => array( 'type' => 'object', 'description' => 'Taxonomy name => term IDs or existing names; replaces the current ones, for example {"category":[3],"post_tag":["news"]}.', 'additionalProperties' => array( 'type' => 'array' ) ),
					'meta'           => array( 'type' => 'object', 'description' => 'Custom fields, name => value; null removes one. Hidden fields starting with _ need wmc/update-post-meta.' ),
					'featured_image' => array( 'type' => 'integer', 'minimum' => 0, 'description' => 'Media ID, 0 removes it.' ),
				),
				'toggle'      => array( 'wp_content', 'write' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'save' ),
			)
		);
		WMC_Tool::register(
			'wmc/patch-post-content',
			array(
				'label'       => 'Patch Post Content',
				'description' => 'Replace exact pieces of text or HTML inside a post of any type and leave the rest untouched. Each "find" must appear exactly once unless all is true. All edits are saved together or not at all. Not for page builder pages.',
				'properties'  => array(
					'post_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					'field'   => array( 'type' => 'string', 'enum' => array( 'content', 'excerpt', 'title' ), 'default' => 'content' ),
					'edits'   => self::edits_schema(),
					'dry_run' => $dry,
				),
				'required'    => array( 'post_id', 'edits' ),
				'toggle'      => array( 'wp_content', 'write' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'patch' ),
			)
		);
		WMC_Tool::register(
			'wmc/duplicate-post',
			array(
				'label'       => 'Duplicate Post',
				'description' => 'Copy an entry of any post type as a new draft, with its terms, custom fields, featured image and template. WooCommerce products are copied with WooCommerce\'s own routine.',
				'properties'  => array(
					'post_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					'title'   => array( 'type' => 'string', 'description' => 'Default: the old title with "(copy)".' ),
				),
				'required'    => array( 'post_id' ),
				'toggle'      => array( 'wp_content', 'write' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'duplicate' ),
			)
		);
		WMC_Tool::register(
			'wmc/trash-post',
			array(
				'label'       => 'Trash Post',
				'description' => 'Move one or more entries of any post type to the trash, where they can be restored. Checks all of them first and moves none if one is refused.',
				'properties'  => array( 'post_ids' => $ids, 'dry_run' => $dry ),
				'required'    => array( 'post_ids' ),
				'destructive' => true,
				'toggle'      => array( 'wp_content', 'trash' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'trash' ),
			)
		);
		WMC_Tool::register(
			'wmc/restore-post',
			array(
				'label'       => 'Restore Post',
				'description' => 'Take entries out of the trash. Find them with wmc/query-posts status=trash.',
				'properties'  => array(
					'post_ids' => $ids,
					'status'   => array( 'type' => 'string', 'enum' => array( 'previous', 'draft' ), 'default' => 'previous', 'description' => 'previous: the status it had before, so a published post is public again.' ),
				),
				'required'    => array( 'post_ids' ),
				'toggle'      => array( 'wp_content', 'trash' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'restore' ),
			)
		);
	}

	public static function edits_schema() {
		return array(
			'type'     => 'array',
			'minItems' => 1,
			'maxItems' => 50,
			'items'    => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => array(
					'find'    => array( 'type' => 'string', 'minLength' => 1, 'description' => 'Exact text, including HTML and line breaks.' ),
					'replace' => array( 'type' => 'string', 'description' => 'New text. Empty removes it.' ),
					'all'     => array( 'type' => 'boolean', 'default' => false, 'description' => 'Replace every place it appears.' ),
				),
				'required'             => array( 'find', 'replace' ),
			),
		);
	}

	// ------------------------------------------------------------------
	//  Reading
	// ------------------------------------------------------------------

	/** Post types that are content a person would recognise. */
	private static function types() {
		return array_filter(
			get_post_types( array(), 'objects' ),
			function ( $type ) {
				return ( $type->public || $type->show_ui ) && ! in_array( $type->name, array( 'wp_font_family', 'wp_font_face', 'user_request' ), true );
			}
		);
	}

	/** The type object, or WP_Error naming the types that exist. */
	private static function type( $name ) {
		$types = self::types();
		if ( isset( $types[ $name ] ) ) {
			return $types[ $name ];
		}
		return WMC_Tool::error( 'wmc_unknown_type', 'There is no post type "' . $name . '".', 'use one of: ' . implode( ', ', array_keys( $types ) ) . '.' );
	}

	public static function list_types() {
		$out = array();
		foreach ( self::types() as $type ) {
			$counts = (array) wp_count_posts( $type->name );
			$out[]  = array(
				'name'         => $type->name,
				'label'        => $type->labels->name,
				'public'       => (bool) $type->public,
				'hierarchical' => (bool) $type->hierarchical,
				'built_in'     => (bool) $type->_builtin,
				'taxonomies'   => array_values( get_object_taxonomies( $type->name ) ),
				'supports'     => array_keys( get_all_post_type_supports( $type->name ) ),
				'counts'       => array_filter( array_intersect_key( array_map( 'intval', $counts ), array_flip( array( 'publish', 'draft', 'pending', 'future', 'private', 'trash', 'inherit' ) ) ) ),
				'archive_url'  => get_post_type_archive_link( $type->name ) ?: null,
				'you_can_edit' => current_user_can( $type->cap->edit_posts ),
				'use_instead'  => self::OTHER_TOOLS[ $type->name ] ?? null,
			);
		}
		return array( 'post_types' => $out );
	}

	public static function list_taxonomies( array $input ) {
		if ( ! empty( $input['post_type'] ) ) {
			$type = self::type( $input['post_type'] );
			if ( is_wp_error( $type ) ) {
				return $type;
			}
		}
		$out = array();
		foreach ( get_taxonomies( array(), 'objects' ) as $tax ) {
			if ( ( ! $tax->public && ! $tax->show_ui ) || ( ! empty( $input['post_type'] ) && ! in_array( $input['post_type'], $tax->object_type, true ) ) ) {
				continue;
			}
			$count = wp_count_terms( array( 'taxonomy' => $tax->name, 'hide_empty' => false ) );
			$out[] = array(
				'name'         => $tax->name,
				'label'        => $tax->labels->name,
				'post_types'   => array_values( $tax->object_type ),
				'hierarchical' => (bool) $tax->hierarchical,
				'public'       => (bool) $tax->public,
				'terms'        => is_wp_error( $count ) ? 0 : (int) $count,
				'you_can_edit' => current_user_can( $tax->cap->edit_terms ),
			);
		}
		return array( 'taxonomies' => $out );
	}

	private static function day( $value, $name ) {
		$date = DateTime::createFromFormat( '!Y-m-d', (string) $value );
		return $date && $date->format( 'Y-m-d' ) === $value ? $value : WMC_Tool::error( 'wmc_bad_date', $name . ' "' . $value . '" is not a date.', 'write it as YYYY-MM-DD.' );
	}

	public static function query( array $input ) {
		$wanted = array_filter( (array) ( $input['post_type'] ?? 'any' ) );
		$any    = ! $wanted || in_array( 'any', $wanted, true );
		$types  = array();
		foreach ( $any ? array_diff( array_keys( self::types() ), array( 'attachment' ) ) : $wanted as $name ) {
			$type = self::type( $name );
			if ( is_wp_error( $type ) ) {
				return $type;
			}
			if ( current_user_can( $type->cap->edit_posts ) ) {
				$types[ $name ] = $type;
			} elseif ( ! $any ) {
				return WMC_Tool::error( 'wmc_forbidden', 'Your account may not see "' . $name . '".' );
			}
		}

		$statuses = array_filter( (array) ( $input['status'] ?? 'publish' ) );
		$known    = array_merge( array( 'any' ), array_keys( get_post_stati() ) );
		$unknown  = array_diff( $statuses, $known );
		if ( $unknown ) {
			return WMC_Tool::error( 'wmc_bad_status', 'Unknown status "' . reset( $unknown ) . '".', 'use one of: any, ' . implode( ', ', get_post_stati( array( 'internal' => false ) ) ) . ', trash.' );
		}
		if ( in_array( 'any', $statuses, true ) ) {
			$statuses = array_merge( array_values( get_post_stati( array( 'internal' => false ) ) ), isset( $types['attachment'] ) ? array( 'inherit' ) : array(), array_intersect( $statuses, array( 'trash' ) ) );
		} elseif ( array( 'attachment' ) === array_keys( $types ) && ! isset( $input['status'] ) ) {
			$statuses = array( 'inherit' );
		}

		$args = array(
			'post_type'           => array_keys( $types ),
			'post_status'         => array_values( $statuses ),
			'posts_per_page'      => $input['per_page'] ?? 20,
			'paged'               => $input['page'] ?? 1,
			'orderby'             => $input['orderby'] ?? ( empty( $input['search'] ) ? 'date' : 'relevance' ),
			'order'               => strtoupper( $input['order'] ?? 'desc' ),
			'ignore_sticky_posts' => true,
		);
		if ( 'relevance' === $args['orderby'] && empty( $input['search'] ) ) {
			$args['orderby'] = 'date';
		}

		// Unpublished work of others is not everybody's business.
		$note = null;
		if ( array_diff( $statuses, array( 'publish', 'inherit' ) ) ) {
			foreach ( $types as $type ) {
				if ( ! current_user_can( $type->cap->edit_others_posts ) ) {
					$args['author'] = get_current_user_id();
					$note           = 'Your account only sees its own unpublished content, so only its own entries were searched.';
				}
			}
		}
		if ( isset( $input['author'] ) ) {
			if ( $note && (int) $input['author'] !== get_current_user_id() ) {
				return WMC_Tool::error( 'wmc_forbidden', 'Your account may not see unpublished content of other people.', 'use status publish.' );
			}
			$args['author'] = (int) $input['author'];
		}
		if ( isset( $input['search'] ) && '' !== $input['search'] ) {
			$args['s'] = wp_slash( $input['search'] ); // WP_Query strips slashes from it.
		}
		if ( ! empty( $input['ids'] ) ) {
			$args['post__in'] = array_map( 'intval', $input['ids'] );
		}
		if ( ! empty( $input['slug'] ) ) {
			$args['post_name__in'] = array( sanitize_title( $input['slug'] ) );
		}
		if ( isset( $input['parent'] ) ) {
			$args['post_parent'] = (int) $input['parent'];
		}
		foreach ( (array) ( $input['terms'] ?? array() ) as $taxonomy => $terms ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				return WMC_Tool::error( 'wmc_unknown_taxonomy', 'There is no taxonomy "' . $taxonomy . '".', 'use wmc/list-taxonomies.' );
			}
			$numeric             = array_filter( $terms, 'is_numeric' ) === $terms;
			$args['tax_query'][] = array( 'taxonomy' => $taxonomy, 'field' => $numeric ? 'term_id' : 'slug', 'terms' => $terms ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		foreach ( array( 'after' => 'post_date', 'before' => 'post_date', 'modified_after' => 'post_modified' ) as $name => $column ) {
			if ( ! empty( $input[ $name ] ) ) {
				$day = self::day( $input[ $name ], $name );
				if ( is_wp_error( $day ) ) {
					return $day;
				}
				$args['date_query'][] = array( 'column' => $column, 'before' === $name ? 'before' : 'after' => $day, 'inclusive' => true );
			}
		}
		if ( ! empty( $input['meta_key'] ) ) {
			if ( ( is_protected_meta( $input['meta_key'], 'post' ) || WMC_Log::is_secret( $input['meta_key'] ) ) && ! current_user_can( 'manage_options' ) ) {
				return WMC_Tool::error( 'wmc_forbidden', 'Only administrators may search the hidden field ' . $input['meta_key'] . '.' );
			}
			$compare = $input['meta_compare'] ?? '=';
			$clause  = array( 'key' => $input['meta_key'], 'compare' => 'NOT EXISTS' === $compare || isset( $input['meta_value'] ) ? $compare : 'EXISTS' );
			if ( isset( $input['meta_value'] ) && 'NOT EXISTS' !== $compare ) {
				$clause['value'] = $input['meta_value'];
				$clause['type']  = is_numeric( $input['meta_value'] ) && 'LIKE' !== $compare ? 'NUMERIC' : 'CHAR';
				if ( 'NUMERIC' === $clause['type'] && (float) (int) $input['meta_value'] !== (float) $input['meta_value'] ) {
					$clause['type'] = 'DECIMAL(20,6)';
				}
			}
			$args['meta_query'] = array( $clause ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}

		if ( ! $types ) {
			return array( 'total' => 0, 'page' => 1, 'pages' => 0, 'posts' => array() );
		}
		$query = new WP_Query( $args );
		$rows  = array();
		foreach ( $query->posts as $post ) {
			if ( current_user_can( 'read_post', $post->ID ) || current_user_can( 'edit_post', $post->ID ) ) {
				$rows[] = self::row( $post );
			}
		}
		return array_filter(
			array( 'total' => (int) $query->found_posts, 'page' => (int) $args['paged'], 'pages' => (int) $query->max_num_pages, 'posts' => $rows, 'note' => $note ),
			function ( $value ) {
				return null !== $value;
			}
		);
	}

	private static function row( $post ) {
		return array(
			'id'       => $post->ID,
			'type'     => $post->post_type,
			'status'   => $post->post_status,
			'title'    => $post->post_title,
			'slug'     => $post->post_name,
			'url'      => get_permalink( $post ),
			'author'   => (int) $post->post_author,
			'parent'   => (int) $post->post_parent,
			'date'     => $post->post_date,
			'modified' => $post->post_modified,
			'editor'   => WMC_Content::editor( $post->ID ),
		);
	}

	public static function page_html( array $input ) {
		$url = $input['url'] ?? home_url( '/' );
		if ( ! empty( $input['post_id'] ) ) {
			$post = get_post( (int) $input['post_id'] );
			if ( ! $post ) {
				return WMC_Tool::error( 'wmc_not_found', 'There is no post ' . $input['post_id'] . '.', 'use wmc/query-posts to find it.' );
			}
			if ( ! is_post_publicly_viewable( $post ) ) {
				return WMC_Tool::error( 'wmc_not_public', 'Visitors cannot see this entry: its status is "' . $post->post_status . '" or its type has no public page.', 'publish it first, or read its content with wmc/inspect-post.' );
			}
			$url = get_permalink( $post );
		}
		$page = WMC_Site::fetch( $url );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		$html = $page['body'];
		$type = $page['headers']['content-type'] ?? '';
		$type = is_array( $type ) ? end( $type ) : $type;
		if ( $type && ! preg_match( '#text/|xml|json|javascript#i', $type ) ) {
			return WMC_Tool::error( 'wmc_not_text', 'This address returns ' . $type . ', not a page.', 'use wmc/get-media-details for media files.' );
		}

		$head = preg_match( '#<head\b[^>]*>(.*?)</head>#is', $html, $found ) ? $found[1] : $html; // The tag is optional in HTML.
		$body = preg_match( '#<body[^>]*>(.*)</body>#is', $html, $found ) ? $found[1] : $html;
		$part = $input['part'] ?? 'body';
		$text = 'head' === $part ? $head : ( 'full' === $part ? $html : $body );
		if ( 'text' === ( $input['format'] ?? 'html' ) ) {
			$text = self::plain( $text );
		}

		$offset = (int) ( $input['offset'] ?? 0 );
		$max    = (int) ( $input['max_chars'] ?? 20000 );
		if ( isset( $input['find'] ) && '' !== $input['find'] ) {
			$offset = mb_stripos( $text, $input['find'], min( $offset, mb_strlen( $text ) ) );
			if ( false === $offset ) {
				return WMC_Tool::error( 'wmc_text_not_found', 'The text "' . mb_substr( $input['find'], 0, 100 ) . '" is not in this part of the page (status ' . $page['status'] . ').', 'visitors may see an older cached copy: run wmc/clear-cache and try again, or try part "full".' );
			}
		}
		$total    = mb_strlen( $text );
		$headings = array();
		if ( preg_match_all( '#<h([1-3])\b[^>]*>(.*?)</h\1>#is', $body, $all, PREG_SET_ORDER ) ) {
			foreach ( array_slice( $all, 0, 40 ) as $match ) {
				$headings[] = 'h' . $match[1] . ': ' . mb_substr( self::plain( $match[2] ), 0, 150 );
			}
		}
		return array(
			'status'           => $page['status'],
			'url'              => $page['url'],
			'redirects'        => $page['redirects'],
			'load_ms'          => $page['ms'],
			'title'            => preg_match( '#<title[^>]*>(.*?)</title>#is', $head, $found ) ? self::plain( $found[1] ) : '',
			'meta_description' => self::meta_tag( $head, 'description' ),
			'robots'           => self::meta_tag( $head, 'robots' ),
			'canonical'        => preg_match( '#<link\b[^>]*rel=["\']canonical["\'][^>]*>#i', $head, $found ) && preg_match( '#href=["\']([^"\']+)#i', $found[0], $href ) ? html_entity_decode( $href[1] ) : '',
			'headings'         => $headings,
			'total_chars'      => $total,
			'offset'           => $offset,
			'next_offset'      => $offset + $max < $total ? $offset + $max : null,
			'content'          => mb_substr( $text, $offset, $max ),
		);
	}

	private static function meta_tag( $head, $name ) {
		if ( preg_match( '#<meta\b[^>]*name=["\']' . $name . '["\'][^>]*>#i', $head, $tag ) && preg_match( '#content=("([^"]*)"|\'([^\']*)\')#i', $tag[0], $found ) ) {
			return html_entity_decode( end( $found ), ENT_QUOTES, 'UTF-8' );
		}
		return '';
	}

	/** Readable text of some HTML, one block per line. */
	public static function plain( $html ) {
		$html = preg_replace( '#<(script|style|svg|noscript|template)\b.*?</\1>#is', ' ', (string) $html );
		$html = preg_replace( '#</(p|div|li|h[1-6]|tr|section|article|header|footer|ul|ol|table|blockquote|figure)>|<br[^>]*>#i', "\n", (string) $html );
		$text = html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES, 'UTF-8' );
		return trim( (string) preg_replace( array( '#[ \t\x{00A0}]+#u', '#\s*\n\s*#u' ), array( ' ', "\n" ), $text ) );
	}

	// ------------------------------------------------------------------
	//  Writing
	// ------------------------------------------------------------------

	/** The post, or WP_Error when it is missing, not ours to edit or open in somebody's editor. */
	private static function editable( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || in_array( $post->post_type, array( 'revision', 'customize_changeset', 'oembed_cache' ), true ) ) {
			return WMC_Tool::error( 'wmc_not_found', 'There is no post ' . (int) $id . '.', 'use wmc/query-posts to find it.' );
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return WMC_Tool::error( 'wmc_forbidden', 'Your account may not edit "' . $post->post_title . '".' );
		}
		if ( 'trash' === $post->post_status ) {
			return WMC_Tool::error( 'wmc_in_trash', 'This entry is in the trash.', 'use wmc/restore-post first.' );
		}
		require_once ABSPATH . 'wp-admin/includes/post.php';
		$other = wp_check_post_lock( $post->ID );
		if ( $other ) {
			$user = get_userdata( $other );
			return WMC_Tool::error( 'wmc_locked', ( $user ? $user->display_name : 'Someone' ) . ' has this entry open in the editor; saving now would be overwritten or lose their work.', 'ask them to save and close it, then try again.' );
		}
		return $post;
	}

	public static function save( array $input ) {
		$creating = empty( $input['post_id'] );
		if ( $creating ) {
			$type = self::type( $input['post_type'] ?? 'post' );
			if ( is_wp_error( $type ) ) {
				return $type;
			}
			if ( isset( self::OTHER_TOOLS[ $type->name ] ) || 0 === strpos( $type->name, 'wp_template' ) ) {
				return WMC_Tool::error( 'wmc_other_tool', 'This tool does not create "' . $type->name . '".', 'use ' . ( self::OTHER_TOOLS[ $type->name ] ?? 'the Site Editor' ) . '.' );
			}
			if ( ! current_user_can( $type->cap->create_posts ) ) {
				return WMC_Tool::error( 'wmc_forbidden', 'Your account may not create "' . $type->name . '".' );
			}
			if ( '' === trim( ( $input['title'] ?? '' ) . ( $input['content'] ?? '' ) . ( $input['excerpt'] ?? '' ) ) ) {
				return WMC_Tool::error( 'wmc_empty', 'A new entry needs a title or content.' );
			}
			$post = null;
			$data = array( 'post_type' => $type->name, 'post_status' => 'draft', 'post_author' => get_current_user_id() );
		} else {
			$post = self::editable( $input['post_id'] );
			if ( is_wp_error( $post ) ) {
				return $post;
			}
			$type = get_post_type_object( $post->post_type );
			if ( ! $type || in_array( $type->name, array( 'shop_order', 'shop_order_refund', 'nav_menu_item', 'wp_global_styles' ), true ) ) {
				return WMC_Tool::error( 'wmc_other_tool', 'This tool does not edit "' . $post->post_type . '".', 'use ' . ( self::OTHER_TOOLS[ $post->post_type ] ?? 'another tool' ) . '.' );
			}
			if ( isset( $input['post_type'] ) && $input['post_type'] !== $post->post_type ) {
				return WMC_Tool::error( 'wmc_type_change', 'The post type of an existing entry is not changed by this tool.', 'leave post_type out.' );
			}
			if ( isset( $input['content'] ) ) {
				$refused = WMC_Tool::builder_page_error( $post->ID );
				if ( $refused ) {
					return $refused;
				}
			}
			$data = array( 'ID' => $post->ID );
		}

		foreach ( array( 'title' => 'post_title', 'content' => 'post_content', 'excerpt' => 'post_excerpt', 'status' => 'post_status', 'parent' => 'post_parent', 'menu_order' => 'menu_order', 'comment_status' => 'comment_status', 'password' => 'post_password', 'author' => 'post_author' ) as $from => $to ) {
			if ( isset( $input[ $from ] ) ) {
				$data[ $to ] = $input[ $from ];
			}
		}
		if ( isset( $input['slug'] ) ) {
			$data['post_name'] = sanitize_title( $input['slug'] );
			if ( '' === $data['post_name'] ) {
				return WMC_Tool::error( 'wmc_bad_slug', 'The slug "' . $input['slug'] . '" has no usable characters.' );
			}
		}

		$checks = self::check_fields( $input, $post, $type );
		if ( is_wp_error( $checks ) ) {
			return $checks;
		}
		$data += $checks['data'];

		$id = $creating ? wp_insert_post( wp_slash( $data ), true ) : ( count( $data ) > 1 ? wp_update_post( wp_slash( $data ), true ) : $post->ID );
		if ( is_wp_error( $id ) ) {
			return WMC_Tool::error( 'wmc_save_failed', $id->get_error_message() );
		}

		$warnings = array();
		foreach ( $checks['terms'] as $taxonomy => $terms ) {
			$set = wp_set_object_terms( $id, $terms, $taxonomy );
			if ( is_wp_error( $set ) ) {
				$warnings[] = $taxonomy . ': ' . $set->get_error_message();
			}
		}
		foreach ( (array) ( $input['meta'] ?? array() ) as $key => $value ) {
			if ( null === $value ) {
				delete_post_meta( $id, wp_slash( $key ) );
				continue;
			}
			update_post_meta( $id, wp_slash( $key ), wp_slash( $value ) );
		}
		if ( isset( $input['featured_image'] ) ) {
			$input['featured_image'] ? set_post_thumbnail( $id, (int) $input['featured_image'] ) : delete_post_thumbnail( $id );
		}
		if ( isset( $input['sticky'] ) ) {
			$input['sticky'] ? stick_post( $id ) : unstick_post( $id );
		}

		clean_post_cache( $id );
		$saved = get_post( $id );
		if ( isset( $input['content'] ) && $saved->post_content !== $input['content'] ) {
			$warnings[] = 'WordPress or a plugin changed the content while saving, for example because your account may not use all HTML. Read it with wmc/inspect-post.';
		}
		if ( isset( $data['post_name'] ) && $saved->post_name !== $data['post_name'] ) {
			$warnings[] = 'The slug was already taken; it became "' . $saved->post_name . '".';
		}
		if ( isset( $input['status'] ) && $saved->post_status !== $input['status'] ) {
			$warnings[] = 'The status is "' . $saved->post_status . '"' . ( 'future' === $saved->post_status ? ' because the date lies ahead: it will be published at ' . $saved->post_date . '.' : '.' );
		}
		return array( 'action' => $creating ? 'created' : 'updated' ) + self::row( $saved ) + array( 'warnings' => $warnings );
	}

	/** Everything that can be wrong is checked before anything is written. */
	private static function check_fields( array $input, $post, $type ) {
		$data  = array();
		$terms = array();

		$status = $input['status'] ?? '';
		if ( in_array( $status, array( 'publish', 'future', 'private' ), true ) && ( ! $post || $post->post_status !== $status ) && ! current_user_can( $type->cap->publish_posts ) ) {
			return WMC_Tool::error( 'wmc_forbidden', 'Your account may not publish.', 'use status "pending" so an editor can publish it.' );
		}
		if ( isset( $input['date'] ) ) {
			$time = false;
			foreach ( array( '!Y-m-d H:i:s', '!Y-m-d H:i', '!Y-m-d\TH:i:s', '!Y-m-d\TH:i', '!Y-m-d' ) as $format ) {
				$try = DateTime::createFromFormat( $format, $input['date'], wp_timezone() );
				if ( $try && ! array_filter( array_intersect_key( (array) DateTime::getLastErrors(), array_flip( array( 'warning_count', 'error_count' ) ) ) ) ) {
					$time = $try;
					break;
				}
			}
			if ( ! $time ) {
				return WMC_Tool::error( 'wmc_bad_date', '"' . $input['date'] . '" is not a date.', 'write it as YYYY-MM-DD HH:MM in the site\'s time zone (' . wp_timezone_string() . ').' );
			}
			$data['post_date']     = $time->format( 'Y-m-d H:i:s' );
			$data['post_date_gmt'] = get_gmt_from_date( $data['post_date'] );
			$data['edit_date']     = true;
		}
		if ( 'future' === $status && ( $data['post_date_gmt'] ?? ( $post ? $post->post_date_gmt : '' ) ) <= gmdate( 'Y-m-d H:i:s' ) ) {
			return WMC_Tool::error( 'wmc_bad_date', 'Status "future" needs a date that lies ahead.', 'add date.' );
		}
		if ( isset( $input['author'] ) ) {
			if ( ! get_userdata( $input['author'] ) ) {
				return WMC_Tool::error( 'wmc_not_found', 'There is no user ' . $input['author'] . '.', 'use wmc/get-users.' );
			}
			if ( (int) $input['author'] !== get_current_user_id() && ! current_user_can( $type->cap->edit_others_posts ) ) {
				return WMC_Tool::error( 'wmc_forbidden', 'Your account may not write in the name of others.' );
			}
		}
		if ( ! empty( $input['parent'] ) ) {
			$parent = get_post( $input['parent'] );
			if ( ! $type->hierarchical || ! $parent || $parent->post_type !== $type->name ) {
				return WMC_Tool::error( 'wmc_bad_parent', $type->hierarchical ? 'The parent must be an existing "' . $type->name . '".' : '"' . $type->name . '" entries have no parent.' );
			}
			if ( $post && ( $parent->ID === $post->ID || in_array( $post->ID, get_post_ancestors( $parent ), true ) ) ) {
				return WMC_Tool::error( 'wmc_bad_parent', 'An entry cannot be placed under itself or its own child.' );
			}
		}
		if ( isset( $input['template'] ) ) {
			$templates = wp_get_theme()->get_page_templates( null, $type->name );
			if ( 'default' !== $input['template'] && '' !== $input['template'] && ! isset( $templates[ $input['template'] ] ) ) {
				return WMC_Tool::error( 'wmc_bad_template', 'There is no template "' . $input['template'] . '" for this type.', 'use one of: ' . implode( ', ', array_merge( array( 'default' ), array_keys( $templates ) ) ) . '.' );
			}
			$data['page_template'] = '' === $input['template'] ? 'default' : $input['template'];
		}
		if ( ! empty( $input['sticky'] ) && ( 'post' !== $type->name || ! current_user_can( 'edit_others_posts' ) || ! current_user_can( 'publish_posts' ) ) ) {
			return WMC_Tool::error( 'wmc_not_possible', 'Only editors can make an entry sticky, and only blog posts can be sticky.' );
		}
		if ( ! empty( $input['featured_image'] ) && ! wp_attachment_is_image( $input['featured_image'] ) ) {
			return WMC_Tool::error( 'wmc_not_image', 'Media ' . $input['featured_image'] . ' is not an image.', 'find one with wmc/search-media.' );
		}
		foreach ( (array) ( $input['terms'] ?? array() ) as $taxonomy => $names ) {
			$resolved = WMC_WP_Terms::resolve( $taxonomy, $names, $type->name, false );
			if ( is_wp_error( $resolved ) ) {
				return $resolved;
			}
			$terms[ $taxonomy ] = $resolved;
		}
		foreach ( array_keys( (array) ( $input['meta'] ?? array() ) ) as $key ) {
			$key = (string) $key;
			if ( '' === $key || is_protected_meta( $key, 'post' ) ) {
				return WMC_Tool::error( 'wmc_hidden_field', '"' . $key . '" is a hidden field that WordPress or a plugin manages.', 'use the tool made for it, or wmc/update-post-meta.' );
			}
			if ( $post && ! current_user_can( 'edit_post_meta', $post->ID, $key ) ) {
				return WMC_Tool::error( 'wmc_forbidden', 'Your account may not change the field "' . $key . '".' );
			}
		}
		return array( 'data' => $data, 'terms' => $terms );
	}

	/**
	 * Apply find/replace edits to a text. Returns array( text, report ) or WP_Error.
	 */
	public static function apply_edits( $text, array $edits ) {
		$report = array();
		foreach ( $edits as $number => $edit ) {
			$count = substr_count( $text, $edit['find'] );
			$name  = 'Edit ' . ( $number + 1 ) . ': ';
			if ( ! $count ) {
				return WMC_Tool::error( 'wmc_text_not_found', $name . 'the text "' . mb_substr( $edit['find'], 0, 120 ) . '" was not found. Nothing was saved.', self::near_miss( $text, $edit['find'] ) );
			}
			if ( $count > 1 && empty( $edit['all'] ) ) {
				return WMC_Tool::error( 'wmc_not_unique', $name . 'the text appears ' . $count . ' times. Nothing was saved.', 'send more of the text around it so it is unique, or set all=true to change every one.' );
			}
			$at       = strpos( $text, $edit['find'] );
			$text     = str_replace( $edit['find'], $edit['replace'], $text );
			$report[] = array(
				'replaced' => $count,
				'around'   => mb_strcut( $text, max( 0, $at - 60 ), strlen( $edit['replace'] ) > 300 ? 300 : strlen( $edit['replace'] ) + 120 ),
			);
		}
		return array( $text, $report );
	}

	private static function near_miss( $text, $find ) {
		$variants = array(
			'the stored text has HTML entities such as &amp; there' => esc_html( $find ),
			'the stored text has curly quotes or entities there'    => wptexturize( $find ),
			'the stored text has Windows line breaks'               => str_replace( "\n", "\r\n", $find ),
			'the stored text has plain line breaks'                 => str_replace( "\r\n", "\n", $find ),
			'the stored text has no backslashes there'              => stripslashes( $find ),
		);
		foreach ( $variants as $hint => $variant ) {
			if ( $variant !== $find && false !== strpos( $text, $variant ) ) {
				return $hint . '. Copy it exactly as it is stored.';
			}
		}
		if ( false !== mb_stripos( $text, $find ) ) {
			return 'it is there with different upper and lower case. Copy it exactly.';
		}
		return 'read the current text and copy the piece exactly, including HTML and line breaks.';
	}

	/** Every opened block must still be closed. */
	private static function blocks_balanced( $content ) {
		$open  = preg_match_all( '#<!-- wp:(?:(?!-->).)*?(?<!/)-->#s', $content );
		$close = preg_match_all( '#<!-- /wp:#', $content );
		return $open === $close;
	}

	public static function patch( array $input ) {
		$post = self::editable( $input['post_id'] );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( in_array( $post->post_type, array( 'wp_global_styles', 'nav_menu_item', 'shop_order' ), true ) ) {
			return WMC_Tool::error( 'wmc_other_tool', 'This tool does not edit "' . $post->post_type . '".' );
		}
		$field = $input['field'] ?? 'content';
		if ( 'content' === $field ) {
			$refused = WMC_Tool::builder_page_error( $post->ID );
			if ( $refused ) {
				return $refused;
			}
		}
		$column = 'post_' . $field;
		$result = self::apply_edits( $post->$column, $input['edits'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		list( $text, $report ) = $result;
		if ( 'content' === $field && self::blocks_balanced( $post->post_content ) && ! self::blocks_balanced( $text ) ) {
			return WMC_Tool::error( 'wmc_broken_blocks', 'The edit would leave a block without its opening or closing comment, which breaks the page in the editor. Nothing was saved.', 'include whole blocks, from <!-- wp:... --> to <!-- /wp:... -->, in find and replace.' );
		}
		$out = array( 'post_id' => $post->ID, 'field' => $field, 'edits' => $report, 'length_before' => mb_strlen( $post->$column ), 'length_after' => mb_strlen( $text ) );
		if ( ! empty( $input['dry_run'] ) ) {
			return array( 'dry_run' => true ) + $out;
		}
		$saved = wp_update_post( wp_slash( array( 'ID' => $post->ID, $column => $text ) ), true );
		if ( is_wp_error( $saved ) ) {
			return WMC_Tool::error( 'wmc_save_failed', $saved->get_error_message() );
		}
		clean_post_cache( $post->ID );
		if ( get_post( $post->ID )->$column !== $text ) {
			$out['warning'] = 'WordPress or a plugin changed the text while saving, for example because your account may not use all HTML. Check it with wmc/inspect-post.';
		}
		return $out + array( 'url' => get_permalink( $post->ID ) );
	}

	public static function duplicate( array $input ) {
		$post = get_post( (int) $input['post_id'] );
		if ( ! $post || ! ( $type = get_post_type_object( $post->post_type ) ) ) { // phpcs:ignore
			return WMC_Tool::error( 'wmc_not_found', 'There is no post ' . (int) $input['post_id'] . '.', 'use wmc/query-posts to find it.' );
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) || ! current_user_can( $type->cap->create_posts ) ) {
			return WMC_Tool::error( 'wmc_forbidden', 'Your account may not copy this entry.' );
		}
		if ( 'elementor' === WMC_Content::editor( $post->ID ) && defined( 'ELEMENTOR_VERSION' ) ) {
			return WMC_Tool::error( 'wmc_other_tool', 'This page is built with Elementor.', 'use wmc/elementor-duplicate-page.' );
		}
		if ( in_array( $post->post_type, array( 'attachment', 'nav_menu_item', 'revision', 'shop_order', 'shop_order_refund', 'product_variation', 'wp_global_styles', 'wp_template', 'wp_template_part', 'customize_changeset' ), true ) ) {
			return WMC_Tool::error( 'wmc_not_possible', '"' . $post->post_type . '" entries cannot be copied.' );
		}
		$title = $input['title'] ?? $post->post_title . ' (copy)';

		if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
			if ( ! class_exists( 'WC_Admin_Duplicate_Product', false ) ) {
				require_once WC_ABSPATH . 'includes/admin/class-wc-admin-duplicate-product.php';
			}
			$copy = ( new WC_Admin_Duplicate_Product() )->product_duplicate( wc_get_product( $post->ID ) );
			$copy->set_name( $title );
			$copy->save();
			return array( 'copied_from' => $post->ID ) + self::row( get_post( $copy->get_id() ) );
		}

		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'      => $post->post_type,
					'post_status'    => 'draft',
					'post_title'     => $title,
					'post_content'   => $post->post_content,
					'post_excerpt'   => $post->post_excerpt,
					'post_parent'    => $post->post_parent,
					'menu_order'     => $post->menu_order,
					'comment_status' => $post->comment_status,
					'ping_status'    => $post->ping_status,
					'post_author'    => get_current_user_id(),
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return WMC_Tool::error( 'wmc_save_failed', $id->get_error_message() );
		}
		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$terms = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $terms ) && $terms ) {
				wp_set_object_terms( $id, $terms, $taxonomy );
			}
		}
		// Bookkeeping, caches, and a canonical address that would point at the original.
		$skip = '#^(_edit_lock|_edit_last|_wp_old_slug|_wp_old_date|_wp_desired_post_slug|_wp_trash_.*|_encloseme|_pingme|_oembed_.*|_elementor_css|_elementor_element_cache|rank_math_canonical_url|_yoast_wpseo_canonical|rank_math_internal_links_processed|_yoast_indexnow_.*)$#';
		foreach ( get_post_meta( $post->ID ) as $key => $values ) {
			if ( preg_match( $skip, $key ) ) {
				continue;
			}
			delete_post_meta( $id, wp_slash( $key ) );
			foreach ( $values as $value ) {
				add_post_meta( $id, wp_slash( $key ), wp_slash( maybe_unserialize( $value ) ) );
			}
		}
		clean_post_cache( $id );
		return array( 'copied_from' => $post->ID ) + self::row( get_post( $id ) );
	}

	public static function trash( array $input ) {
		if ( ! EMPTY_TRASH_DAYS ) {
			return WMC_Tool::error( 'wmc_no_trash', 'The trash is switched off on this site, so this would delete for good. Nothing was changed.', 'set the entry to draft with wmc/save-post instead.' );
		}
		$special = array_filter(
			array(
				(int) get_option( 'page_on_front' )              => 'page' === get_option( 'show_on_front' ) ? 'the home page' : '',
				(int) get_option( 'page_for_posts' )             => 'page' === get_option( 'show_on_front' ) ? 'the blog page' : '',
				(int) get_option( 'woocommerce_shop_page_id' )     => 'the shop page',
				(int) get_option( 'woocommerce_cart_page_id' )     => 'the cart page',
				(int) get_option( 'woocommerce_checkout_page_id' ) => 'the checkout page',
				(int) get_option( 'woocommerce_myaccount_page_id' ) => 'the account page',
			)
		);
		unset( $special[0] );
		$posts = array();
		foreach ( array_unique( array_map( 'intval', $input['post_ids'] ) ) as $id ) {
			$post = self::editable( $id );
			if ( is_wp_error( $post ) ) {
				return $post;
			}
			if ( ! current_user_can( 'delete_post', $id ) ) {
				return WMC_Tool::error( 'wmc_forbidden', 'Your account may not trash "' . $post->post_title . '". Nothing was changed.' );
			}
			if ( in_array( $post->post_type, array( 'attachment', 'shop_order', 'shop_order_refund', 'nav_menu_item', 'wp_global_styles', 'wp_template', 'wp_template_part' ), true ) ) {
				return WMC_Tool::error( 'wmc_other_tool', 'Entry ' . $id . ' is of type "' . $post->post_type . '", which this tool does not trash. Nothing was changed.', array( 'attachment' => 'use wmc/delete-media.', 'nav_menu_item' => 'use wmc/delete-menu-item.' )[ $post->post_type ] ?? 'do this in WordPress admin.' );
			}
			if ( isset( $special[ $id ] ) ) {
				return WMC_Tool::error( 'wmc_special_page', '"' . $post->post_title . '" is ' . $special[ $id ] . ' of the site. Nothing was changed.', 'choose another page for that first, for example with wmc/update-settings.' );
			}
			$posts[] = $post;
		}
		$rows = array();
		foreach ( $posts as $post ) {
			$row = array( 'id' => $post->ID, 'type' => $post->post_type, 'title' => $post->post_title, 'was' => $post->post_status, 'url' => get_permalink( $post ) );
			if ( empty( $input['dry_run'] ) ) {
				$row['trashed'] = (bool) wp_trash_post( $post->ID ) && 'trash' === get_post_status( $post->ID );
			}
			$rows[] = $row;
		}
		return array( 'dry_run' => ! empty( $input['dry_run'] ), 'posts' => $rows, 'restore_with' => 'wmc/restore-post, within ' . EMPTY_TRASH_DAYS . ' days' );
	}

	public static function restore( array $input ) {
		$previous = 'draft' !== ( $input['status'] ?? 'previous' );
		$ids      = array_unique( array_map( 'intval', $input['post_ids'] ) );
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post || 'trash' !== $post->post_status ) {
				return WMC_Tool::error( 'wmc_not_in_trash', 'Entry ' . $id . ' is not in the trash. Nothing was changed.', 'use wmc/query-posts with status=trash.' );
			}
			$type = get_post_type_object( $post->post_type );
			if ( ! $type || ! current_user_can( 'delete_post', $id ) || ! current_user_can( 'edit_post', $id ) ) {
				return WMC_Tool::error( 'wmc_forbidden', 'Your account may not restore "' . $post->post_title . '". Nothing was changed.' );
			}
			if ( $previous && in_array( get_post_meta( $id, '_wp_trash_meta_status', true ), array( 'publish', 'future', 'private' ), true ) && ! current_user_can( $type->cap->publish_posts ) ) {
				return WMC_Tool::error( 'wmc_forbidden', '"' . $post->post_title . '" was public and your account may not publish. Nothing was changed.', 'restore it with status=draft.' );
			}
		}
		$status = function ( $new, $id, $old ) use ( $previous ) {
			return $previous && $old ? $old : 'draft';
		};
		add_filter( 'wp_untrash_post_status', $status, 999, 3 );
		$rows = array();
		foreach ( $ids as $id ) {
			wp_untrash_post( $id );
			clean_post_cache( $id );
			$rows[] = self::row( get_post( $id ) );
		}
		remove_filter( 'wp_untrash_post_status', $status, 999 );
		return array( 'posts' => $rows );
	}
}

WMC_WP_Content::init();
