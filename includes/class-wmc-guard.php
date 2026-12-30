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
 *  - read-only / destructive hints, so AI clients know what a call can do
 *  - content of builder pages is not written where nobody would see it
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Tool {

	public static function init() {
		add_filter( 'wp_register_ability_args', array( self::class, 'guard' ), 10, 2 );
		add_filter( 'wmc_settings_sections', array( self::class, 'settings_sections' ) );
	}

	/** Modules declared with module(). */
	private static $modules = array();

	/**
	 * Declare a group of abilities once. Its settings cards, defaults and system prompt
	 * text all come from here.
	 *
	 * $module: id, title, icon, prompt, active (callable, optional), group (content|design|seo|store|site|developer),
	 * toggles: operation => array( label, desc, badge: read|write|danger, default: 1|0 ).
	 * Register the abilities with toggle array( id, operation ); the cards list them by themselves.
	 */
	public static function module( array $module ) {
		self::$modules[ $module['id'] ] = $module + array( 'icon' => '🧩', 'prompt' => '', 'active' => null );
	}

	private static function active_modules() {
		return array_filter(
			self::$modules,
			function ( $module ) {
				return ! $module['active'] || call_user_func( $module['active'] );
			}
		);
	}

	/** Which abilities each module toggle switches: "id.operation" => names. */
	private static $toggle_names = array();

	public static function settings_sections( $sections ) {
		foreach ( self::active_modules() as $id => $module ) {
			$cards = array();
			foreach ( $module['toggles'] as $operation => $toggle ) {
				$cards[] = array(
					'label'   => $toggle['label'],
					'slug'    => implode( ' · ', self::$toggle_names[ $id . '.' . $operation ] ?? array() ),
					'desc'    => $toggle['desc'],
					'badge'   => $toggle['badge'],
					'key'     => array( $id, $operation ),
					'default' => $toggle['default'] ?? 1,
				);
			}
			$sections[] = array( 'id' => $id, 'title' => $module['title'], 'icon' => $module['icon'], 'group' => $module['group'] ?? 'site', 'abilities' => $cards );
		}
		return $sections;
	}

	/** Older tools that check their switch inside their own code. Only used to list and count them. */
	const OLD_SWITCHES = array(
		'posts.create'          => 'create-post',
		'posts.update'          => 'update-post',
		'posts.delete'          => 'delete-post',
		'pages.create'          => 'create-page',
		'pages.update'          => 'update-page',
		'pages.delete'          => 'delete-page',
		'categories.write'      => 'create-category update-category delete-category',
		'tags.write'            => 'create-tag update-tag delete-tag',
		'media.read'            => 'get-media-details get-media-without-alt search-media',
		'media.write'           => 'create-media update-media delete-media bulk-update-media bulk-delete-media',
		'comments.moderate'     => 'moderate-comment',
		'comments.delete'       => 'delete-comment',
		'users.write'           => 'create-user update-user delete-user',
		'settings.read'         => 'get-options',
		'settings.write'        => 'update-option',
		'menus.read'            => 'get-menus',
		'menus.write'           => 'create-menu delete-menu',
		'widgets.read'          => 'get-sidebars',
		'widgets.write'         => 'update-widget-option',
		'themes.read'           => 'get-themes get-theme-mods',
		'themes.write'          => 'activate-theme update-theme-mod',
		'seo.read'              => 'get-post-seo-meta get-page-seo-meta',
		'seo.write'             => 'update-post-seo-meta update-page-seo-meta',
		'plugins.read'          => 'get-plugins',
		'plugins.write'         => 'activate-plugin deactivate-plugin',
		'roles.read'            => 'get-roles',
		'roles.write'           => 'assign-role',
		'woocommerce.read'      => 'get-woo-products get-woo-orders get-woo-customers',
		'woocommerce.write'     => 'create-woo-product update-woo-product update-woo-order-status',
		'system.read'           => 'get-site-health get-cron-jobs',
		'system.write'          => 'clear-cache',
		'permalinks.read'       => 'get-permalink-structure get-post-slug check-slug-availability get-category-slug',
		'permalinks.write'      => 'set-permalink-structure flush-rewrite-rules set-post-slug set-category-slug',
		'seo_adv.meta'          => 'detect-seo-setup get-post-seo set-post-seo get-seo-audit',
		'seo_adv.term_meta'     => 'get-term-seo set-term-seo',
		'seo_adv.social'        => 'set-open-graph set-twitter-card',
		'seo_adv.schema'        => 'add-schema-markup get-schema-markup',
		'seo_adv.sitemap'       => 'get-sitemap-urls ping-search-engines exclude-from-sitemap',
		'seo_adv.canonical'     => 'set-canonical-url',
		'seo_adv.keywords'      => 'set-focus-keyword bulk-set-focus-keywords',
		'seo_adv.robots'        => 'set-post-robots bulk-set-robots',
		'seo_adv.reports'       => 'seo-overview-report posts-missing-seo',
		'seo_settings.general'  => 'seo-update-settings',
	);

	/** Tools of this site by the switch that turns them on and off: "resource.operation" => names. */
	public static function tools_by_switch() {
		$old = array();
		foreach ( self::OLD_SWITCHES as $switch => $names ) {
			foreach ( explode( ' ', $names ) as $name ) {
				$old[ 'wmc/' . $name ] = $switch;
			}
		}
		foreach ( self::$toggle_names as $switch => $names ) {
			$old = array_fill_keys( $names, $switch ) + $old;
		}
		$list = array();
		foreach ( function_exists( 'wp_get_abilities' ) ? wp_get_abilities() : array() as $ability ) {
			$name   = $ability->get_name();
			$mapped = $old[ $name ] ?? self::toggle_for( $name );
			$switch = is_array( $mapped ) ? implode( '.', $mapped ) : $mapped;
			// The SEO plugin's own switches go first, as they do when the tool runs.
			$switch = apply_filters( 'wmc_tool_switch', $switch, $name );
			if ( $switch ) {
				$list[ $switch ][] = $name;
			}
		}
		return $list;
	}

	/** System prompt text of all modules, with the names of their abilities. */
	public static function prompt() {
		if ( function_exists( 'wp_get_abilities' ) && did_action( 'init' ) ) {
			wp_get_abilities(); // Core registers abilities on first use.
		}
		$text = '';
		foreach ( self::active_modules() as $id => $module ) {
			$names = array();
			foreach ( array_keys( $module['toggles'] ) as $operation ) {
				$names = array_merge( $names, self::$toggle_names[ $id . '.' . $operation ] ?? array() );
			}
			$text .= '### ' . strtoupper( $module['title'] ) . "\n" . implode( ', ', $names ) . "\n" . $module['prompt'] . "\n\n";
		}
		return $text;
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
		if ( $toggle ) {
			self::$toggle_names[ $toggle[0] . '.' . $toggle[1] ][] = $name;
		}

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
			'ask the site owner to enable it at ' . admin_url( 'admin.php?page=wmc-settings&tab=tools' ) . '. Do not try another tool to get around this.'
		);
	}

	// ------------------------------------------------------------------
	//  Guard for abilities registered the old way
	// ------------------------------------------------------------------

	public static function guard( $args, $name ) {
		$is_wmc      = 0 === strpos( $name, 'wmc/' );
		$is_rankmath = 0 === strpos( $name, 'rank-math/' );
		if ( 0 === strpos( $name, 'woocommerce/' ) ) {
			return self::guard_woocommerce( $args, $name );
		}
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

		if ( $is_wmc && ! isset( $args['meta']['annotations']['readonly'] ) ) {
			$args['meta']['annotations'] = self::annotations( $name );
		}

		$toggle = self::toggle_for( $name );

		if ( isset( $args['execute_callback'] ) ) {
			$execute                  = $args['execute_callback'];
			$args['execute_callback'] = function ( $input = null ) use ( $execute, $toggle, $name ) {
				$original = $input;
				if ( $toggle && ! self::enabled( $toggle[0], $toggle[1] ) ) {
					return self::disabled( $name );
				}
				$refused = is_array( $input ) ? ( self::refuse_hidden_value( $name, $input ) ?? self::refuse_builder_content( $name, $input ) ) : null;
				if ( $refused ) {
					return $refused;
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

	/** WooCommerce's own abilities follow the store toggles when an AI client calls them; WooCommerce itself may use them freely. */
	private static function guard_woocommerce( $args, $name ) {
		$hints     = $args['meta']['annotations'] ?? array();
		$operation = ! empty( $hints['readonly'] ) ? 'read' : ( preg_match( '#delete|refund#', $name ) ? 'delete' : 'write' );

		// Checked with the permission: many of these run through their own class and have no execute_callback.
		$permission                  = $args['permission_callback'] ?? '__return_false';
		$args['permission_callback'] = function ( ...$input ) use ( $permission, $operation, $name ) {
			if ( WMC_Log::in_mcp() && ( ! self::enabled( 'woo_manage', $operation ) || ( 'delete' !== $operation && ! self::enabled( 'woocommerce', $operation ) ) ) ) {
				return self::disabled( $name );
			}
			return call_user_func_array( $permission, $input );
		};
		return $args;
	}

	/** Hints for abilities registered without them, from their names. */
	private static function annotations( $name ) {
		$short    = substr( $name, 4 );
		$readonly = (bool) preg_match( '#^(get|list|detect|check|preview)-|^(search-media|read-file|posts-missing-seo|seo-overview-report)$#', $short );
		return array(
			'readonly'    => $readonly,
			// Loses data, or can do anything. Ordinary updates are recorded and can be undone.
			'destructive' => ! $readonly && (bool) preg_match( '#^(delete|bulk-delete|manage|install)-|^(execute-php|write-file|run-wp-cli|search-replace-db|reset-user-password|block-ip|create-woo-refund|set-permalink-structure|activate-theme|deactivate-plugin)$#', $short ),
		);
	}

	/** Reading tools show secrets as "(hidden)". Written back, that text would replace the real key. */
	private static function refuse_hidden_value( $name, array $input ) {
		$writers = array( 'wmc/update-post-meta', 'wmc/update-woo-product-meta', 'wmc/update-theme-mod', 'wmc/manage-transients', 'wmc/update-option', 'wmc/update-widget-option' );
		if ( ! in_array( $name, $writers, true ) || false === strpos( (string) wp_json_encode( $input ), WMC_Site::HIDDEN ) ) {
			return null;
		}
		return self::error( 'wmc_hidden_value', 'The value contains "' . WMC_Site::HIDDEN . '", which stands for a password or key this connection does not show. Saving it would destroy the real one, so nothing was changed.', 'change only fields without a hidden part, or ask the user to make this change in wp-admin.' );
	}

	/** On builder pages the visible content lives elsewhere, so writing post_content would only look like success. */
	private static function refuse_builder_content( $name, array $input ) {
		if ( 'wmc/update-post-meta' === $name && defined( 'ELEMENTOR_VERSION' ) && in_array( $input['meta_key'] ?? '', array( '_elementor_data', '_elementor_page_settings' ), true ) ) {
			return self::error( 'wmc_builder_page', 'Elementor data is not written as raw meta: one mistake takes the page down.', 'use wmc/elementor-update-elements or wmc/elementor-import-page.' );
		}
		if ( ! isset( $input['content'] ) || ! in_array( $name, array( 'wmc/update-post', 'wmc/update-page' ), true ) ) {
			return null;
		}
		return self::builder_page_error( (int) ( $input['id'] ?? 0 ) );
	}

	/** Error when the visible content of this post is held by an active page builder, else null. */
	public static function builder_page_error( $id ) {
		$editor = WMC_Content::editor( $id );
		if ( 'elementor' === $editor && defined( 'ELEMENTOR_VERSION' ) ) {
			return self::error( 'wmc_builder_page', 'Page ' . $id . ' is built with Elementor. Writing "content" would not change what visitors see, so nothing was saved.', 'use wmc/elementor-inspect, then wmc/elementor-update-elements. Title, status and date can still be updated here without "content".' );
		}
		if ( 'bricks' === $editor && defined( 'BRICKS_VERSION' ) ) {
			return self::error( 'wmc_builder_page', 'Page ' . $id . ' is built with Bricks. Writing "content" would not change what visitors see, so nothing was saved.', 'tell the user to edit this page in Bricks.' );
		}
		if ( 'wpbakery' === $editor && defined( 'WPB_VC_VERSION' ) ) {
			return self::error( 'wmc_builder_page', 'Page ' . $id . ' is built with WPBakery. Replacing its whole content can break the layout, so nothing was saved.', 'use wmc/wpbakery-inspect, then wmc/wpbakery-update-element.' );
		}
		return null;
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
