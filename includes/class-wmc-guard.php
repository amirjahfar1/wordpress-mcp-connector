<?php
/**
 * Central guard for every ability, plus the helper new tool modules register through.
 *
 * Applied through `wp_register_ability_args`, so older abilities get the same
 * behaviour without editing each callback:
 *  - settings toggle is enforced
 *  - object-level permission checks (this post, this user, this term)
 *  - unknown parameters are rejected instead of silently ignored
 *  - { success: false } becomes a real error
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Tool {

	public static function init() {
		add_filter( 'wp_register_ability_args', array( self::class, 'guard' ), 10, 2 );
	}

	/**
	 * Register a new ability.
	 *
	 * $args: label, description, properties, required, permission (callable),
	 * execute (callable), toggle array( resource, operation ), readonly, destructive.
	 */
	public static function register( $name, array $args ) {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return null;
		}

		$properties = $args['properties'] ?? array();
		$schema     = array(
			'type'                 => 'object',
			'additionalProperties' => false,
		);
		// Core reads properties as an array, so an empty stdClass would be fatal.
		if ( $properties ) {
			$schema['properties'] = $properties;
		}
		if ( ! empty( $args['required'] ) ) {
			$schema['required'] = $args['required'];
		} else {
			$schema['default'] = array();
		}

		$execute = $args['execute'];
		$toggle  = $args['toggle'] ?? null;

		return wp_register_ability(
			$name,
			array(
				'label'               => $args['label'],
				'description'         => $args['description'],
				'category'            => 'wp-content-manager',
				'input_schema'        => $schema,
				'permission_callback' => $args['permission'],
				'execute_callback'    => function ( $input = array() ) use ( $execute, $toggle, $name ) {
					if ( $toggle && ! self::enabled( $toggle[0], $toggle[1] ) ) {
						return self::disabled( $name );
					}
					return call_user_func( $execute, (array) $input );
				},
				'meta'                => array(
					'show_in_rest' => true,
					'mcp'          => array( 'public' => true ),
					'annotations'  => array(
						'readonly'    => ! empty( $args['readonly'] ),
						'destructive' => ! empty( $args['destructive'] ),
					),
				),
			)
		);
	}

	/** Error that tells the AI what to do next. */
	public static function error( $code, $message, $next_step = '' ) {
		if ( '' !== $next_step ) {
			$message .= ' Next step: ' . $next_step;
		}
		return new WP_Error( $code, $message );
	}

	public static function enabled( $resource, $operation ) {
		return WMC_Settings::is_ability_enabled( $resource, $operation );
	}

	public static function disabled( $name ) {
		return self::error(
			'wmc_disabled',
			$name . ' is disabled in the plugin settings.',
			'ask the site owner to enable it at ' . admin_url( 'admin.php?page=wmc-settings' ) . '. Do not try another tool to get around this.'
		);
	}

	// ------------------------------------------------------------------
	//  Guard for abilities registered the old way
	// ------------------------------------------------------------------

	public static function guard( $args, $name ) {
		$is_wmc      = 0 === strpos( $name, 'wmc/' );
		$is_rankmath = 0 === strpos( $name, 'rank-math/' );
		if ( ! $is_wmc && ! $is_rankmath ) {
			return $args;
		}

		if ( isset( $args['input_schema']['type'] ) && 'object' === $args['input_schema']['type']
			&& ! empty( $args['input_schema']['properties'] )
			&& ! isset( $args['input_schema']['additionalProperties'] ) ) {
			$args['input_schema']['additionalProperties'] = false;
		}

		// Without a schema, core refuses any call that passes even an empty object.
		if ( empty( $args['input_schema'] ) && isset( $args['execute_callback'] ) && $is_wmc ) {
			$args['input_schema'] = array( 'type' => 'object', 'default' => array() );
		}

		$toggle = self::toggle_for( $name );

		if ( isset( $args['execute_callback'] ) ) {
			$execute                  = $args['execute_callback'];
			$args['execute_callback'] = function ( $input = null ) use ( $execute, $toggle, $name ) {
				$original = $input;
				if ( $toggle && ! self::enabled( $toggle[0], $toggle[1] ) ) {
					return self::disabled( $name );
				}
				if ( is_array( $input ) ) {
					$input = self::slash_input( $name, $input );
				}
				$result = null === $input ? call_user_func( $execute ) : call_user_func( $execute, $input );
				if ( is_array( $result ) && isset( $result['success'] ) && false === $result['success'] ) {
					$message = $result['message'] ?? ( $result['error'] ?? 'The operation failed.' );
					return new WP_Error( 'wmc_failed', is_string( $message ) ? $message : wp_json_encode( $message ) );
				}
				// Some callbacks echo the input back; report it without the added slashes.
				foreach ( array( 'title', 'name' ) as $key ) {
					if ( is_array( $result ) && isset( $result[ $key ], $input[ $key ], $original[ $key ] ) && $result[ $key ] === $input[ $key ] ) {
						$result[ $key ] = $original[ $key ];
					}
				}
				return $result;
			};
		}

		if ( isset( $args['permission_callback'] ) ) {
			$permission                  = $args['permission_callback'];
			$args['permission_callback'] = function ( $input = null ) use ( $permission, $name ) {
				$allowed = null === $input ? call_user_func( $permission ) : call_user_func( $permission, $input );
				if ( true !== $allowed ) {
					return $allowed;
				}
				return self::object_permission( $name, (array) $input );
			};
		}

		return $args;
	}

	/**
	 * WordPress expects slashed data in post/term/meta functions; without this,
	 * backslashes in block JSON and code samples are lost.
	 */
	private static function slash_input( $name, array $input ) {
		static $names = array(
			'wmc/create-post', 'wmc/update-post', 'wmc/create-page', 'wmc/update-page',
			'wmc/create-category', 'wmc/update-category', 'wmc/create-tag', 'wmc/update-tag',
			'wmc/update-media', 'wmc/update-post-meta',
		);
		if ( ! in_array( $name, $names, true ) ) {
			return $input;
		}
		foreach ( array( 'title', 'content', 'excerpt', 'description', 'name', 'meta_value', 'alt_text', 'caption' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$input[ $key ] = wp_slash( $input[ $key ] );
			}
		}
		return $input;
	}

	/**
	 * Settings toggle for abilities whose own callback does not check one.
	 * Returns array( resource, operation ) or null.
	 */
	private static function toggle_for( $name ) {
		static $map = array(
			'wmc/get-posts'          => array( 'posts', 'read' ),
			'wmc/get-pages'          => array( 'pages', 'read' ),
			'wmc/get-categories'     => array( 'categories', 'read' ),
			'wmc/get-tags'           => array( 'tags', 'read' ),
			'wmc/get-media'          => array( 'media', 'read' ),
			'wmc/get-comments'       => array( 'comments', 'read' ),
			'wmc/get-users'          => array( 'users', 'read' ),
			'wmc/execute-php'        => array( 'dev', 'execute_php' ),
			'wmc/write-file'         => array( 'dev', 'write_file' ),
			'wmc/read-file'          => array( 'dev', 'read_file' ),
			'wmc/list-files'         => array( 'dev', 'read_file' ),
			'wmc/run-wp-cli'         => array( 'dev', 'wp_cli' ),
			'wmc/search-replace-db'  => array( 'dev', 'search_replace' ),
			'wmc/install-plugin'     => array( 'dev', 'install' ),
			'wmc/install-theme'      => array( 'dev', 'install' ),
			'wmc/delete-plugin'      => array( 'dev', 'install' ),
			'wmc/manage-htaccess'    => array( 'server', 'manage' ),
			'wmc/manage-robots-txt'  => array( 'server', 'manage' ),
			'wmc/manage-transients'  => array( 'server', 'manage' ),
			'wmc/get-error-logs'     => array( 'server', 'read' ),
			'wmc/get-server-info'    => array( 'server', 'read' ),
			'wmc/get-post-meta'      => array( 'post_meta', 'read' ),
			'wmc/update-post-meta'   => array( 'post_meta', 'write' ),
			'wmc/create-backup'      => array( 'security', 'manage' ),
			'wmc/list-backups'       => array( 'security', 'manage' ),
			'wmc/block-ip'           => array( 'security', 'manage' ),
			'wmc/get-login-attempts' => array( 'security', 'manage' ),
			'wmc/manage-user-sessions' => array( 'security', 'manage' ),
			'wmc/reset-user-password'  => array( 'security', 'manage' ),
			'wmc/manage-redirects'     => array( 'seo_adv', 'canonical' ),
			'wmc/bulk-update-seo'      => array( 'seo', 'write' ),
			'wmc/get-broken-links'     => array( 'seo', 'read' ),
			'wmc/get-404-logs'         => array( 'seo', 'read' ),
			'wmc/compress-images'      => array( 'media', 'write' ),
			'wmc/preview-woo-import'     => array( 'import', 'run' ),
			'wmc/import-woo-products'    => array( 'import', 'run' ),
			'wmc/import-woo-categories'  => array( 'import', 'run' ),
		);
		if ( isset( $map[ $name ] ) ) {
			return $map[ $name ];
		}

		static $woo_extended = '#^wmc/(get|create|update|delete|add|set|assign)-(woo-(product-(detail|categor|tag|meta|image)|variation|low-stock|order-(detail|note)|refund|coupon|review|shipping|tax|sales-report|top-products|customer-(detail|orders)|settings?)|variable-product)|^wmc/(get-woo-variations|update-woo-customer|add-woo-(order-note|shipping-method)|create-woo-(order|review)|delete-woo-(product|order))$#';
		if ( preg_match( $woo_extended, $name ) ) {
			if ( 0 === strpos( $name, 'wmc/get-' ) ) {
				return array( 'woo_manage', 'read' );
			}
			if ( 0 === strpos( $name, 'wmc/delete-' ) || 'wmc/create-woo-refund' === $name ) {
				return array( 'woo_manage', 'delete' );
			}
			return array( 'woo_manage', 'write' );
		}

		return null;
	}

	/** Checks that depend on which object is being touched. */
	private static function object_permission( $name, array $input ) {
		$id = (int) ( $input['id'] ?? 0 );

		switch ( $name ) {
			case 'wmc/get-posts':
				$status = $input['status'] ?? 'publish';
				return 'publish' === $status ? current_user_can( 'read' ) : current_user_can( 'edit_others_posts' );

			case 'wmc/get-pages':
				return current_user_can( 'edit_pages' );

			case 'wmc/get-categories':
			case 'wmc/get-tags':
			case 'wmc/get-comments':
				return current_user_can( 'edit_posts' );

			case 'wmc/get-media':
				return current_user_can( 'upload_files' );

			case 'wmc/get-users':
				return current_user_can( 'list_users' );

			case 'wmc/create-post':
			case 'wmc/create-page':
				return self::can_publish( 'wmc/create-page' === $name ? 'page' : 'post', $input );

			case 'wmc/update-post':
			case 'wmc/update-page':
				return current_user_can( 'edit_post', $id )
					&& self::can_publish( (string) get_post_type( $id ), $input );

			case 'wmc/delete-post':
			case 'wmc/delete-page':
				return current_user_can( 'delete_post', $id );

			case 'wmc/update-media':
				return 'attachment' === get_post_type( $id ) && current_user_can( 'edit_post', $id );

			case 'wmc/delete-media':
				return 'attachment' === get_post_type( $id ) && current_user_can( 'delete_post', $id );

			case 'wmc/bulk-delete-media':
				return self::can_all( 'delete_post', (array) ( $input['ids'] ?? array() ) );

			case 'wmc/bulk-update-media':
				return self::can_all( 'edit_post', array_column( (array) ( $input['items'] ?? array() ), 'id' ) );

			// Missing posts are left to the callback, which reports them per item.
			case 'wmc/bulk-set-focus-keywords':
				return self::can_all( 'edit_post', array_filter( array_column( (array) ( $input['items'] ?? array() ), 'post_id' ), 'get_post' ) );

			case 'wmc/bulk-set-robots':
				return self::can_all( 'edit_post', array_filter( (array) ( $input['post_ids'] ?? array() ), 'get_post' ) );

			case 'wmc/create-media':
				return empty( $input['post_id'] ) || current_user_can( 'edit_post', (int) $input['post_id'] );

			case 'wmc/create-user':
				return self::can_give_role( $input['role'] ?? '' );

			case 'wmc/update-user':
				if ( ! current_user_can( 'edit_user', $id ) ) {
					return false;
				}
				return empty( $input['role'] ) || ( current_user_can( 'promote_user', $id ) && self::can_give_role( $input['role'] ) );

			case 'wmc/assign-role':
				return current_user_can( 'promote_user', (int) ( $input['user_id'] ?? 0 ) )
					&& self::can_give_role( $input['role'] ?? '' );

			case 'wmc/delete-user':
				return $id !== get_current_user_id() && current_user_can( 'delete_user', $id );

			case 'wmc/reset-user-password':
			case 'wmc/manage-user-sessions':
				return empty( $input['user_id'] ) || current_user_can( 'edit_user', (int) $input['user_id'] );

			case 'wmc/update-woo-customer':
				return current_user_can( 'edit_user', (int) ( $input['customer_id'] ?? 0 ) );

			case 'wmc/execute-php':
			case 'wmc/write-file':
			case 'wmc/run-wp-cli':
				return ! is_multisite() || is_super_admin();
		}

		// Tools that take a post ID under another name.
		if ( preg_match( '#^wmc/(set|get|add|exclude)-.*(seo|open-graph|twitter-card|schema|focus-keyword|canonical|robots|sitemap|post-meta|post-slug)#', $name ) ) {
			$post_id = (int) ( $input['post_id'] ?? ( $input['page_id'] ?? 0 ) );
			if ( $post_id && ! current_user_can( 'edit_post', $post_id ) ) {
				return false;
			}
			if ( preg_match( '#-term-seo$#', $name ) ) {
				return current_user_can( 'manage_categories' ) || current_user_can( 'manage_product_terms' );
			}
		}
		if ( preg_match( '#^wmc/update-(post|page)-seo-meta$#', $name ) ) {
			return current_user_can( 'edit_post', (int) ( $input['post_id'] ?? ( $input['page_id'] ?? 0 ) ) );
		}

		// "Product" tools must not reach other post types.
		if ( in_array( $name, array( 'wmc/get-woo-product-meta', 'wmc/update-woo-product-meta', 'wmc/delete-woo-product' ), true ) ) {
			return 'product' === get_post_type( $id );
		}
		if ( 'wmc/delete-woo-variation' === $name || 'wmc/update-woo-variation' === $name ) {
			return 'product_variation' === get_post_type( (int) ( $input['variation_id'] ?? 0 ) );
		}
		if ( 'wmc/update-woo-review' === $name || 'wmc/delete-woo-review' === $name ) {
			$comment = get_comment( (int) ( $input['review_id'] ?? 0 ) );
			return $comment && 'product' === get_post_type( $comment->comment_post_ID );
		}

		return true;
	}

	private static function can_publish( $post_type, array $input ) {
		$status = $input['status'] ?? '';
		if ( ! in_array( $status, array( 'publish', 'future', 'private' ), true ) ) {
			return true;
		}
		$type = get_post_type_object( $post_type );
		return $type && current_user_can( $type->cap->publish_posts );
	}

	private static function can_all( $capability, array $ids ) {
		foreach ( $ids as $id ) {
			if ( ! current_user_can( $capability, (int) $id ) ) {
				return false;
			}
		}
		return true;
	}

	private static function can_give_role( $role ) {
		if ( '' === $role ) {
			return true;
		}
		if ( ! function_exists( 'get_editable_roles' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}
		return array_key_exists( $role, get_editable_roles() );
	}
}
