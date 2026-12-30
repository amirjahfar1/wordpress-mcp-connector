<?php
/**
 * Rank Math tools (wmc/rankmath-*).
 *
 * Writes go through Rank Math's own REST handlers (rankmath/v1/updateMeta,
 * updateSchemas) so its sanitization and capability checks apply. Redirects use
 * Rank Math's Redirection/DB classes, because its REST route can only redirect
 * from one existing post or term, not from an arbitrary URL.
 *
 * Also: puts the settings toggles on Rank Math's own rank-math/* abilities and
 * routes the older generic SEO writers here while Rank Math is active.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_RankMath {

	const RESOURCE  = 'rankmath';
	const BULK_MAX  = 100;
	const TW_CARD   = 'rank_math_twitter_card_type';

	/** Tool field => Rank Math meta key. */
	const FIELDS = array(
		'title'               => 'rank_math_title',
		'description'         => 'rank_math_description',
		'focus_keyword'       => 'rank_math_focus_keyword',
		'robots'              => 'rank_math_robots',
		'canonical'           => 'rank_math_canonical_url',
		'og_title'            => 'rank_math_facebook_title',
		'og_description'      => 'rank_math_facebook_description',
		'og_image'            => 'rank_math_facebook_image',
		'twitter_title'       => 'rank_math_twitter_title',
		'twitter_description' => 'rank_math_twitter_description',
		'twitter_image'       => 'rank_math_twitter_image',
		'twitter_card_type'   => self::TW_CARD,
	);

	/** Older generic writer => its own settings key, which stays enforced. */
	const GENERIC = array(
		'wmc/set-post-seo'         => array( 'seo_adv', 'meta' ),
		'wmc/set-term-seo'         => array( 'seo_adv', 'term_meta' ),
		'wmc/update-post-seo-meta' => array( 'seo', 'write' ),
		'wmc/update-page-seo-meta' => array( 'seo', 'write' ),
		'wmc/set-canonical-url'    => array( 'seo_adv', 'canonical' ),
		'wmc/set-post-robots'      => array( 'seo_adv', 'robots' ),
		'wmc/set-focus-keyword'    => array( 'seo_adv', 'keywords' ),
		'wmc/set-open-graph'       => array( 'seo_adv', 'social' ),
		'wmc/set-twitter-card'     => array( 'seo_adv', 'social' ),
	);

	public static function init() {
		add_action( 'wmc_register_tools', array( self::class, 'register_tools' ) );
		add_filter( 'wmc_settings_sections', array( self::class, 'settings_section' ) );
		add_filter( 'wmc_tool_switch', array( self::class, 'tool_switch' ), 10, 2 );
		add_filter( 'wp_register_ability_args', array( self::class, 'filter_ability_args' ), 20, 2 );
	}

	private static function active() {
		return defined( 'RANK_MATH_VERSION' );
	}

	// ------------------------------------------------------------------
	//  Settings
	// ------------------------------------------------------------------

	public static function settings_section( array $sections ) {
		if ( ! self::active() ) {
			return $sections;
		}

		$rows = array(
			array( 'Read SEO', 'rank-math/get-post-seo-meta · get-post-schema · get-post-links · get-seo-scores · wmc/rankmath-get-term-seo', 'Read SEO data, schema and links.', 'read', 'read', 1 ),
			array( 'Reports', 'rank-math/audit-site-seo · get-link-report · get-404-logs · get-sitemap-status · get-top-keywords · get-redirections', 'Audits, 404 logs, sitemap, keywords and redirect lists.', 'read', 'reports', 1 ),
			array( 'Post SEO write', 'wmc/rankmath-set-seo', 'Title, description, focus keyword, robots, canonical, Open Graph and Twitter for posts, pages and products.', 'write', 'post_write', 1 ),
			array( 'Term SEO write', 'wmc/rankmath-set-term-seo', 'The same fields for categories, tags and product categories.', 'write', 'term_write', 1 ),
			array( 'Schema write', 'wmc/rankmath-set-schema · rankmath-delete-schema', 'Add, update or delete Rank Math schema on a post.', 'write', 'schema', 1 ),
			array( 'Redirects', 'wmc/rankmath-set-redirect · rankmath-delete-redirect', 'Create, update or remove Rank Math redirections.', 'write', 'redirects', 1 ),
			array( 'Bulk SEO', 'wmc/rankmath-bulk-set-seo', 'Change many posts or terms at once (dry run first).', 'danger', 'bulk', 0 ),
			array( 'Site settings', 'rank-math/set-*', 'Change site-wide Rank Math settings.', 'danger', 'site_settings', 0 ),
			array( 'Auto-fix', 'rank-math/fix-site-seo', 'Rank Math bulk fixes. Can overwrite focus keywords.', 'danger', 'autofix', 0 ),
			array( 'AI Visibility', 'rank-math/*-ai-visibility-*', 'Paid Content AI features.', 'danger', 'ai_visibility', 0 ),
		);

		$abilities = array();
		foreach ( $rows as $row ) {
			$abilities[] = array(
				'label'   => $row[0],
				'slug'    => $row[1],
				'desc'    => $row[2],
				'badge'   => $row[3],
				'key'     => array( self::RESOURCE, $row[4] ),
				'default' => $row[5],
			);
		}

		$sections[] = array(
			'id'        => 'rankmath',
			'title'     => 'Rank Math',
			'icon'      => '&#128200;',
			'abilities' => $abilities,
		);

		return $sections;
	}

	// ------------------------------------------------------------------
	//  Abilities registered elsewhere
	// ------------------------------------------------------------------

	/** Which switch decides about a tool while this SEO plugin is active. For the list on the settings page. */
	public static function tool_switch( $switch, $name ) {
		if ( ! self::active() ) {
			return $switch;
		}
		if ( 0 === strpos( $name, 'rank-math/' ) ) {
			return self::RESOURCE . '.' . self::rankmath_operation( $name );
		}
		return in_array( $name, array( 'wmc/bulk-set-focus-keywords', 'wmc/bulk-set-robots', 'wmc/bulk-update-seo' ), true ) ? self::RESOURCE . '.bulk' : $switch;
	}

	public static function filter_ability_args( $args, $name ) {
		if ( ! self::active() || ! isset( $args['execute_callback'] ) ) {
			return $args;
		}

		if ( 0 === strpos( $name, 'rank-math/' ) ) {
			$operation                = self::rankmath_operation( $name );
			$execute                  = $args['execute_callback'];
			$args['execute_callback'] = function ( $input = null ) use ( $execute, $operation, $name ) {
				if ( ! WMC_Tool::enabled( self::RESOURCE, $operation ) ) {
					return WMC_Tool::disabled( $name );
				}
				return null === $input ? call_user_func( $execute ) : call_user_func( $execute, $input );
			};
			return $args;
		}

		// The older bulk writers must not get around the "Bulk SEO" toggle.
		if ( in_array( $name, array( 'wmc/bulk-set-focus-keywords', 'wmc/bulk-set-robots', 'wmc/bulk-update-seo' ), true ) ) {
			$bulk                     = $args['execute_callback'];
			$args['execute_callback'] = function ( $input = array() ) use ( $bulk, $name ) {
				if ( ! WMC_Tool::enabled( self::RESOURCE, 'bulk' ) ) {
					return WMC_Tool::disabled( $name );
				}
				return call_user_func( $bulk, $input );
			};
			return $args;
		}

		if ( ! isset( self::GENERIC[ $name ] ) ) {
			return $args;
		}

		$args['execute_callback'] = function ( $input = array() ) use ( $name ) {
			return self::run_generic( $name, (array) $input );
		};

		$permission                  = $args['permission_callback'] ?? null;
		$args['permission_callback'] = function ( $input = array() ) use ( $permission, $name ) {
			$input = (array) $input;
			if ( $permission ) {
				$allowed = call_user_func( $permission, $input );
				if ( true !== $allowed ) {
					return $allowed;
				}
			}
			if ( 'wmc/set-term-seo' === $name ) {
				return self::can_edit( 'term', (int) ( $input['term_id'] ?? 0 ) );
			}
			return self::can_edit( 'post', (int) ( $input['post_id'] ?? ( $input['page_id'] ?? 0 ) ) );
		};

		return $args;
	}

	private static function rankmath_operation( $name ) {
		if ( false !== strpos( $name, 'ai-visibility' ) ) {
			return 'ai_visibility';
		}
		$short = substr( $name, strlen( 'rank-math/' ) );
		if ( 'fix-site-seo' === $short ) {
			return 'autofix';
		}
		if ( in_array( $short, array( 'get-post-seo-meta', 'get-post-schema', 'get-post-links', 'get-seo-scores' ), true ) ) {
			return 'read';
		}
		if ( 0 === strpos( $short, 'get-' ) || 0 === strpos( $short, 'audit-' ) ) {
			return 'reports';
		}
		// set-* and anything unknown that may write: the strictest default.
		return 'site_settings';
	}

	/** Translate an older tool's parameters and run the Rank Math writer. */
	private static function run_generic( $name, array $input ) {
		$own  = self::GENERIC[ $name ];
		$type = 'wmc/set-term-seo' === $name ? 'term' : 'post';

		if ( ! WMC_Tool::enabled( $own[0], $own[1] )
			|| ! WMC_Tool::enabled( self::RESOURCE, $type . '_write' ) ) {
			return WMC_Tool::disabled( $name );
		}

		if ( isset( $input['plugin'] ) && ! in_array( $input['plugin'], array( 'auto', 'rankmath' ), true ) ) {
			return WMC_Tool::error( 'wmc_wrong_plugin', 'Rank Math is the active SEO plugin on this site.', 'call again without the "plugin" parameter.' );
		}

		if ( 'term' === $type ) {
			$id = (int) ( $input['term_id'] ?? 0 );
		} else {
			$id = (int) ( $input['post_id'] ?? ( $input['page_id'] ?? 0 ) );
		}

		if ( 'wmc/update-page-seo-meta' === $name && 'page' !== get_post_type( $id ) ) {
			return WMC_Tool::error( 'wmc_not_a_page', 'ID ' . $id . ' is not a page.', 'use wmc/rankmath-set-seo with post_id.' );
		}

		if ( 'term' === $type && ! empty( $input['taxonomy'] ) ) {
			$term = get_term( $id );
			if ( $term && ! is_wp_error( $term ) && $term->taxonomy !== $input['taxonomy'] ) {
				return WMC_Tool::error( 'wmc_wrong_taxonomy', 'Term ' . $id . ' belongs to "' . $term->taxonomy . '", not "' . $input['taxonomy'] . '".', 'check the term ID, or pass the correct taxonomy.' );
			}
		}

		$aliases = array(
			'seo_title'        => 'title',
			'meta_title'       => 'title',
			'seo_description'  => 'description',
			'meta_description' => 'description',
			'canonical_url'    => 'canonical',
			'meta_robots'      => 'robots',
			'keyword'          => 'focus_keyword',
		);

		$fields = array();
		foreach ( $input as $key => $value ) {
			$field = $aliases[ $key ] ?? $key;
			if ( isset( self::FIELDS[ $field ] ) && null !== $value ) {
				$fields[ $field ] = $value;
			}
		}
		if ( isset( $input['card_type'] ) ) {
			// Rank Math calls the small card "summary_card".
			$fields['twitter_card_type'] = 'summary' === $input['card_type'] ? 'summary_card' : $input['card_type'];
		}

		// set-post-robots sends booleans: only flip the directives that were sent.
		if ( 'wmc/set-post-robots' === $name ) {
			$flags = array_intersect_key( $input, array_flip( array( 'noindex', 'nofollow', 'noarchive' ) ) );
			if ( $flags ) {
				$robots = array_filter( (array) get_post_meta( $id, 'rank_math_robots', true ) );
				foreach ( $flags as $flag => $on ) {
					$remove = 'noindex' === $flag ? array( 'noindex', 'index' ) : array( $flag );
					$robots = array_diff( $robots, $remove );
					if ( rest_sanitize_boolean( $on ) ) {
						$robots[] = $flag;
					}
				}
				$fields['robots'] = array_values( $robots );
				if ( ! in_array( 'noindex', $fields['robots'], true ) && ! in_array( 'index', $fields['robots'], true ) ) {
					array_unshift( $fields['robots'], 'index' );
				}
			}
		}

		return self::write_seo( $type, $id, $fields );
	}

	// ------------------------------------------------------------------
	//  Tool registration
	// ------------------------------------------------------------------

	public static function register_tools() {
		if ( ! self::active() ) {
			return;
		}

		$post_id = array( 'type' => 'integer', 'description' => 'ID of the post, page, product or other post type.' );
		$term_id = array( 'type' => 'integer', 'description' => 'ID of the category, tag, product category or other term.' );

		WMC_Tool::register(
			'wmc/rankmath-get-term-seo',
			array(
				'label'       => 'Rank Math: Get Term SEO',
				'description' => 'Read the stored Rank Math SEO fields of a category, tag, product category or other term. Empty values mean the Rank Math default template applies.',
				'properties'  => array( 'term_id' => $term_id ),
				'required'    => array( 'term_id' ),
				'toggle'      => array( self::RESOURCE, 'read' ),
				'readonly'    => true,
				'permission'  => array( self::class, 'can_term' ),
				'execute'     => array( self::class, 'get_term_seo' ),
			)
		);

		WMC_Tool::register(
			'wmc/rankmath-set-seo',
			array(
				'label'       => 'Rank Math: Set Post SEO',
				'description' => 'Set Rank Math SEO fields on a post, page, product or custom post type. Only the fields you send change; an empty string (or empty robots array) resets that field to the default. Returns stored values with a "verified" flag.',
				'properties'  => array_merge( array( 'post_id' => $post_id ), self::field_schema() ),
				'required'    => array( 'post_id' ),
				'toggle'      => array( self::RESOURCE, 'post_write' ),
				'permission'  => array( self::class, 'can_post' ),
				'execute'     => array( self::class, 'set_seo' ),
			)
		);

		WMC_Tool::register(
			'wmc/rankmath-set-term-seo',
			array(
				'label'       => 'Rank Math: Set Term SEO',
				'description' => 'Set Rank Math SEO fields on a category, tag, product category or other term. Only the fields you send change; an empty string resets that field. The term\'s own name and description are never touched.',
				'properties'  => array_merge( array( 'term_id' => $term_id ), self::field_schema() ),
				'required'    => array( 'term_id' ),
				'toggle'      => array( self::RESOURCE, 'term_write' ),
				'permission'  => array( self::class, 'can_term' ),
				'execute'     => array( self::class, 'set_term_seo' ),
			)
		);

		WMC_Tool::register(
			'wmc/rankmath-set-schema',
			array(
				'label'       => 'Rank Math: Set Schema',
				'description' => 'Add a Rank Math schema to a post, or replace an existing one by passing its schema_id (read it with rank-math/get-post-schema). The whole schema object is replaced on update. Rank Math strips HTML from most values.',
				'properties'  => array(
					'post_id'   => $post_id,
					'schema'    => array(
						'type'                 => 'object',
						'description'          => 'Schema properties including "@type", e.g. {"@type":"FAQPage","mainEntity":[...]}.',
						'additionalProperties' => true,
					),
					'schema_id' => array( 'type' => 'integer', 'description' => 'Existing schema ID to replace. Omit to add a new one.' ),
				),
				'required'    => array( 'post_id', 'schema' ),
				'toggle'      => array( self::RESOURCE, 'schema' ),
				'permission'  => array( self::class, 'can_post' ),
				'execute'     => array( self::class, 'set_schema' ),
			)
		);

		WMC_Tool::register(
			'wmc/rankmath-delete-schema',
			array(
				'label'       => 'Rank Math: Delete Schema',
				'description' => 'Permanently delete one schema from a post. Rank Math also switches off the post\'s default rich snippet.',
				'properties'  => array(
					'post_id'   => $post_id,
					'schema_id' => array( 'type' => 'integer', 'description' => 'Schema ID to delete.' ),
				),
				'required'    => array( 'post_id', 'schema_id' ),
				'toggle'      => array( self::RESOURCE, 'schema' ),
				'destructive' => true,
				'permission'  => array( self::class, 'can_post' ),
				'execute'     => array( self::class, 'delete_schema' ),
			)
		);

		WMC_Tool::register(
			'wmc/rankmath-set-redirect',
			array(
				'label'       => 'Rank Math: Set Redirect',
				'description' => 'Create a redirection, or update one by id (read ids with rank-math/get-redirections). On update only the fields you send change.',
				'properties'  => array(
					'id'         => array( 'type' => 'integer', 'description' => 'Existing redirection ID. Omit to create.' ),
					'from'       => array( 'type' => 'string', 'description' => 'Source path or URL on this site, e.g. "old-page/". Replaces all sources on update.' ),
					'comparison' => array( 'type' => 'string', 'enum' => array( 'exact', 'contains', 'start', 'end', 'regex' ), 'description' => 'How "from" is matched. Default exact.' ),
					'to'         => array( 'type' => 'string', 'description' => 'Destination URL or path. Not used for 410 and 451.' ),
					'type'       => array( 'type' => 'integer', 'enum' => array( 301, 302, 307, 410, 451 ), 'description' => 'HTTP status. Default 301.' ),
					'status'     => array( 'type' => 'string', 'enum' => array( 'active', 'inactive' ) ),
				),
				'toggle'      => array( self::RESOURCE, 'redirects' ),
				'permission'  => array( self::class, 'can_redirect' ),
				'execute'     => array( self::class, 'set_redirect' ),
			)
		);

		WMC_Tool::register(
			'wmc/rankmath-delete-redirect',
			array(
				'label'       => 'Rank Math: Delete Redirect',
				'description' => 'Move a redirection to the trash (it stops working but can be restored). Pass permanent=true to delete it for good.',
				'properties'  => array(
					'id'        => array( 'type' => 'integer', 'description' => 'Redirection ID.' ),
					'permanent' => array( 'type' => 'boolean', 'description' => 'Delete permanently. Default false.' ),
				),
				'required'    => array( 'id' ),
				'toggle'      => array( self::RESOURCE, 'redirects' ),
				'destructive' => true,
				'permission'  => array( self::class, 'can_redirect' ),
				'execute'     => array( self::class, 'delete_redirect' ),
			)
		);

		WMC_Tool::register(
			'wmc/rankmath-bulk-set-seo',
			array(
				'label'       => 'Rank Math: Bulk Set SEO',
				'description' => 'Set SEO fields on up to ' . self::BULK_MAX . ' posts or terms. dry_run is true by default and only shows current and new values; review them, then send dry_run=false.',
				'properties'  => array(
					'items'   => array(
						'type'  => 'array',
						'items' => array(
							'type'                 => 'object',
							'properties'           => array_merge( array( 'post_id' => $post_id, 'term_id' => $term_id ), self::field_schema() ),
							'additionalProperties' => false,
						),
					),
					'dry_run' => array( 'type' => 'boolean', 'description' => 'Preview only. Default true.' ),
				),
				'required'    => array( 'items' ),
				'toggle'      => array( self::RESOURCE, 'bulk' ),
				'destructive' => true,
				'permission'  => array( self::class, 'can_bulk' ),
				'execute'     => array( self::class, 'bulk_set_seo' ),
			)
		);
	}

	private static function field_schema() {
		$text = array( 'type' => 'string' );
		return array(
			'title'               => array( 'type' => 'string', 'description' => 'SEO title.' ),
			'description'         => array( 'type' => 'string', 'description' => 'Meta description.' ),
			'focus_keyword'       => array( 'type' => 'string', 'description' => 'Comma separated; the first one is the primary keyword.' ),
			'robots'              => array(
				'type'  => 'array',
				'items' => array( 'type' => 'string', 'enum' => array( 'index', 'noindex', 'nofollow', 'noarchive', 'noimageindex', 'nosnippet' ) ),
				'description' => 'Full robots list; replaces the stored one.',
			),
			'canonical'           => array( 'type' => 'string', 'description' => 'Canonical URL.' ),
			'og_title'            => $text,
			'og_description'      => $text,
			'og_image'            => array( 'type' => 'string', 'description' => 'Image URL.' ),
			'twitter_title'       => $text,
			'twitter_description' => $text,
			'twitter_image'       => array( 'type' => 'string', 'description' => 'Image URL.' ),
		);
	}

	// ------------------------------------------------------------------
	//  Permissions
	// ------------------------------------------------------------------

	/** Unknown IDs pass for editors so that execute can return a useful error. */
	private static function can_edit( $type, $id ) {
		if ( 'term' === $type ) {
			$term = get_term( $id );
			if ( ! $term || is_wp_error( $term ) ) {
				return current_user_can( 'manage_categories' );
			}
			return current_user_can( 'edit_term', $id );
		}
		if ( ! get_post( $id ) ) {
			return current_user_can( 'edit_posts' );
		}
		return current_user_can( 'edit_post', $id );
	}

	public static function can_post( $input = array() ) {
		return self::can_edit( 'post', (int) ( $input['post_id'] ?? 0 ) );
	}

	public static function can_term( $input = array() ) {
		return self::can_edit( 'term', (int) ( $input['term_id'] ?? 0 ) );
	}

	/** Each item is checked again per object. */
	public static function can_bulk( $input = array() ) {
		return current_user_can( 'edit_posts' );
	}

	public static function can_redirect( $input = array() ) {
		return current_user_can( 'manage_options' ) || current_user_can( 'rank_math_redirections' );
	}

	// ------------------------------------------------------------------
	//  SEO fields
	// ------------------------------------------------------------------

	public static function get_term_seo( array $input ) {
		$id     = (int) ( $input['term_id'] ?? 0 );
		$exists = self::require_object( 'term', $id );
		if ( is_wp_error( $exists ) ) {
			return $exists;
		}
		$term = get_term( $id );

		return array(
			'term_id'  => $id,
			'name'     => $term->name,
			'taxonomy' => $term->taxonomy,
			'seo'      => self::read_fields( 'term', $id, array_keys( self::FIELDS ) ),
		);
	}

	public static function set_seo( array $input ) {
		$id = (int) ( $input['post_id'] ?? 0 );
		unset( $input['post_id'] );
		return self::write_seo( 'post', $id, $input );
	}

	public static function set_term_seo( array $input ) {
		$id = (int) ( $input['term_id'] ?? 0 );
		unset( $input['term_id'] );
		return self::write_seo( 'term', $id, $input );
	}

	private static function require_object( $type, $id ) {
		if ( 'term' === $type ) {
			$term = get_term( $id );
			if ( ! $term || is_wp_error( $term ) ) {
				return WMC_Tool::error( 'wmc_not_found', 'No term with ID ' . $id . '.', 'list categories or tags to find the correct term ID.' );
			}
			return true;
		}
		if ( ! get_post( $id ) ) {
			return WMC_Tool::error( 'wmc_not_found', 'No post with ID ' . $id . '.', 'list posts, pages or products to find the correct ID.' );
		}
		return true;
	}

	private static function read_fields( $type, $id, array $fields ) {
		$values = array();
		foreach ( $fields as $field ) {
			$value = get_metadata( $type, $id, self::FIELDS[ $field ], true );
			if ( 'robots' === $field ) {
				$value = array_values( array_filter( (array) $value ) );
			}
			$values[ $field ] = $value;
		}
		return $values;
	}

	/** Validate and normalise sent fields into the form Rank Math stores. */
	private static function prepare_fields( array $fields ) {
		if ( ! $fields ) {
			return WMC_Tool::error( 'wmc_nothing_to_change', 'No SEO field was sent.', 'send at least one of: ' . implode( ', ', array_keys( self::field_schema() ) ) . '.' );
		}

		$clean = array();
		foreach ( $fields as $field => $value ) {
			if ( ! isset( self::FIELDS[ $field ] ) ) {
				return WMC_Tool::error( 'wmc_unknown_field', 'Unknown field "' . $field . '".', 'use only: ' . implode( ', ', array_keys( self::field_schema() ) ) . '.' );
			}

			if ( 'robots' === $field ) {
				$list    = is_array( $value ) ? $value : explode( ',', (string) $value );
				$list    = array_filter( array_map( 'trim', array_map( 'strtolower', array_map( 'strval', $list ) ) ) );
				$allowed = array( 'index', 'noindex', 'follow', 'nofollow', 'noarchive', 'noimageindex', 'nosnippet' );
				if ( array_diff( $list, $allowed ) || ( in_array( 'index', $list, true ) && in_array( 'noindex', $list, true ) ) ) {
					return WMC_Tool::error( 'wmc_bad_robots', 'Invalid or contradictory robots values.', 'use index or noindex, plus any of nofollow, noarchive, noimageindex, nosnippet.' );
				}
				// "follow" is the implicit default and is not stored by Rank Math.
				$had  = (bool) $list;
				$list = array_values( array_unique( array_diff( $list, array( 'follow' ) ) ) );
				if ( $had && ! in_array( 'index', $list, true ) && ! in_array( 'noindex', $list, true ) ) {
					array_unshift( $list, 'index' );
				}
				$clean[ $field ] = $list;
				continue;
			}

			if ( 'focus_keyword' === $field ) {
				$list            = is_array( $value ) ? $value : explode( ',', (string) $value );
				$clean[ $field ] = implode( ',', array_filter( array_map( 'trim', $list ), 'strlen' ) );
				continue;
			}

			$value = trim( (string) $value );
			if ( '' !== $value && in_array( $field, array( 'canonical', 'og_image', 'twitter_image' ), true ) ) {
				$value = esc_url_raw( $value );
				if ( '' === $value ) {
					return WMC_Tool::error( 'wmc_bad_url', '"' . $field . '" is not a valid URL.', 'send a full https:// URL, or an empty string to reset it.' );
				}
			}
			$clean[ $field ] = $value;
		}

		return $clean;
	}

	private static function write_seo( $type, $id, array $fields ) {
		$exists = self::require_object( $type, $id );
		if ( is_wp_error( $exists ) ) {
			return $exists;
		}
		if ( ! current_user_can( 'term' === $type ? 'edit_term' : 'edit_post', $id ) ) {
			return WMC_Tool::error( 'wmc_forbidden', 'You cannot edit ' . $type . ' ' . $id . '.', 'connect with a user who can edit it.' );
		}

		$fields = self::prepare_fields( $fields );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}

		$meta         = array();
		$also_changed = array();
		foreach ( $fields as $field => $value ) {
			$meta[ self::FIELDS[ $field ] ] = $value;

			if ( 'og_image' === $field || 'twitter_image' === $field ) {
				// Keep the attachment ID in step with the URL; empty removes it.
				$attachment = $value ? attachment_url_to_postid( $value ) : 0;

				$meta[ self::FIELDS[ $field ] . '_id' ] = $attachment ? $attachment : '';
			}
		}

		// Rank Math ignores the Twitter fields while "use Facebook data" is on (its default).
		if ( ! empty( $fields['twitter_title'] ) || ! empty( $fields['twitter_description'] ) || ! empty( $fields['twitter_image'] ) ) {
			$meta['rank_math_twitter_use_facebook'] = 'off';
			$also_changed['twitter_use_facebook']   = 'off';
		}

		$response = self::rest(
			'updateMeta',
			array(
				'objectType' => $type,
				'objectID'   => $id,
				'meta'       => wp_slash( $meta ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$stored = self::read_fields( $type, $id, array_keys( $fields ) );
		$failed = array();
		foreach ( $fields as $field => $value ) {
			if ( 'robots' === $field ) {
				$got = $stored[ $field ];
				sort( $got );
				sort( $value );
				$same = $got === $value;
			} else {
				$same = (string) $stored[ $field ] === (string) $value;
			}
			if ( ! $same ) {
				$failed[] = $field;
			}
		}

		$result = array(
			'success'     => true,
			'object_type' => $type,
			'id'          => $id,
			'stored'      => $stored,
			'verified'    => ! $failed,
		);
		if ( $also_changed ) {
			$result['also_changed'] = $also_changed;
		}
		if ( $failed ) {
			$result['not_verified'] = $failed;
			$result['next_step']    = 'Compare "stored" with what you sent. Rank Math may have cleaned the value, or the user lacks that Rank Math capability (Rank Math > Status & Tools > Role Manager).';
		}
		return $result;
	}

	public static function bulk_set_seo( array $input ) {
		$items = array_values( (array) ( $input['items'] ?? array() ) );
		if ( ! $items || count( $items ) > self::BULK_MAX ) {
			return WMC_Tool::error( 'wmc_bad_items', 'Send between 1 and ' . self::BULK_MAX . ' items.', 'split the work into smaller batches.' );
		}
		$dry_run = ! isset( $input['dry_run'] ) || rest_sanitize_boolean( $input['dry_run'] );

		$results = array();
		$failed  = 0;
		foreach ( $items as $index => $item ) {
			$item = (array) $item;
			$type = isset( $item['term_id'] ) ? 'term' : 'post';
			$id   = (int) ( $item[ $type . '_id' ] ?? 0 );

			if ( isset( $item['term_id'] ) && isset( $item['post_id'] ) ) {
				$result = WMC_Tool::error( 'wmc_bad_item', 'Item has both post_id and term_id.', 'send one of them per item.' );
			} elseif ( ! WMC_Tool::enabled( self::RESOURCE, $type . '_write' ) ) {
				$result = WMC_Tool::disabled( 'Rank Math ' . $type . ' SEO write' );
			} else {
				unset( $item['post_id'], $item['term_id'] );
				$result = $dry_run ? self::preview( $type, $id, $item ) : self::write_seo( $type, $id, $item );
			}

			if ( is_wp_error( $result ) ) {
				$failed++;
				$result = array( 'success' => false, 'object_type' => $type, 'id' => $id, 'error' => $result->get_error_message() );
			} elseif ( isset( $result['verified'] ) && ! $result['verified'] ) {
				$failed++;
			}
			$result['item'] = $index;
			$results[]      = $result;
		}

		$response = array(
			'success'  => true,
			'dry_run'  => $dry_run,
			'total'    => count( $results ),
			'problems' => $failed,
			'results'  => $results,
		);
		if ( $dry_run ) {
			$response['next_step'] = 'Nothing was changed. Review the values, then call again with dry_run=false.';
		} else {
			$response['verified'] = 0 === $failed;
		}
		return $response;
	}

	private static function preview( $type, $id, array $fields ) {
		$exists = self::require_object( $type, $id );
		if ( is_wp_error( $exists ) ) {
			return $exists;
		}
		if ( ! current_user_can( 'term' === $type ? 'edit_term' : 'edit_post', $id ) ) {
			return WMC_Tool::error( 'wmc_forbidden', 'You cannot edit ' . $type . ' ' . $id . '.', 'remove this item.' );
		}
		$fields = self::prepare_fields( $fields );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		return array(
			'success'     => true,
			'object_type' => $type,
			'id'          => $id,
			'current'     => self::read_fields( $type, $id, array_keys( $fields ) ),
			'new'         => $fields,
		);
	}

	/** Call a Rank Math REST handler internally. */
	private static function rest( $route, array $params ) {
		if ( ! \RankMath\Helper::is_plugin_ready() ) {
			return WMC_Tool::error( 'wmc_rankmath_not_set_up', 'Rank Math is installed but its setup is not finished, so it saves nothing.', 'ask the site owner to complete (or skip) the Rank Math setup wizard in WordPress admin.' );
		}

		$request = new WP_REST_Request( 'POST', '/rankmath/v1/' . $route );
		$request->set_body_params( $params );
		$response = rest_do_request( $request );

		if ( $response->is_error() ) {
			$error = $response->as_error();
			return WMC_Tool::error(
				$error->get_error_code(),
				'Rank Math rejected the change: ' . $error->get_error_message(),
				'check that Rank Math is up to date, the needed module is on, the content type has SEO controls enabled, and this user has the Rank Math capability (Role Manager).'
			);
		}
		return $response->get_data();
	}

	// ------------------------------------------------------------------
	//  Schema
	// ------------------------------------------------------------------

	/** Stored schemas of a post: array( meta_id => schema ). */
	private static function read_schemas( $post_id ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key LIKE %s",
				$post_id,
				$wpdb->esc_like( 'rank_math_schema_' ) . '%'
			)
		);

		$schemas = array();
		foreach ( (array) $rows as $row ) {
			$schemas[ (int) $row->meta_id ] = maybe_unserialize( $row->meta_value );
		}
		return $schemas;
	}

	/** Rank Math caches a post's schema list per request and checks ownership against it. */
	private static function refresh_schema_cache( $post_id ) {
		if ( class_exists( '\RankMath\Schema\DB' ) ) {
			\RankMath\Schema\DB::get_schemas( $post_id, 'postmeta', true );
		}
	}

	public static function set_schema( array $input ) {
		$post_id = (int) ( $input['post_id'] ?? 0 );
		$exists  = self::require_object( 'post', $post_id );
		if ( is_wp_error( $exists ) ) {
			return $exists;
		}

		$schema = (array) ( $input['schema'] ?? array() );
		if ( empty( $schema['@type'] ) ) {
			return WMC_Tool::error( 'wmc_bad_schema', 'The schema has no "@type".', 'add "@type", e.g. "Article" or "FAQPage".' );
		}

		$before    = self::read_schemas( $post_id );
		$schema_id = (int) ( $input['schema_id'] ?? 0 );
		if ( $schema_id && ! isset( $before[ $schema_id ] ) ) {
			return WMC_Tool::error( 'wmc_not_found', 'Post ' . $post_id . ' has no schema ' . $schema_id . '.', 'read it with rank-math/get-post-schema, or omit schema_id to add a new one.' );
		}

		// Rank Math's editor needs "metadata"; keep the existing block on update.
		$type     = is_array( $schema['@type'] ) ? (string) reset( $schema['@type'] ) : (string) $schema['@type'];
		$defaults = array(
			'title'     => $type,
			'type'      => 'template',
			'shortcode' => 's-' . uniqid(),
			'isPrimary' => ! $before,
		);
		if ( $schema_id && ! empty( $before[ $schema_id ]['metadata'] ) ) {
			$defaults = array_merge( $defaults, (array) $before[ $schema_id ]['metadata'] );
		}
		$schema['metadata'] = array_merge( $defaults, (array) ( $schema['metadata'] ?? array() ) );

		self::refresh_schema_cache( $post_id );

		$key      = $schema_id ? 'schema-' . $schema_id : 'new-1';
		$response = self::rest(
			'updateSchemas',
			array(
				'objectType' => 'post',
				'objectID'   => $post_id,
				'schemas'    => wp_slash( array( $key => $schema ) ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$after = self::read_schemas( $post_id );
		if ( ! $schema_id ) {
			$new       = array_diff( array_keys( $after ), array_keys( $before ) );
			$schema_id = $new ? (int) end( $new ) : 0;
		}
		$stored = $after[ $schema_id ] ?? null;

		$verified = is_array( $stored );
		if ( $verified ) {
			foreach ( $schema as $property => $value ) {
				if ( '@type' === $property || 'metadata' === $property ) {
					continue;
				}
				// Loose comparison: Rank Math stores numbers and booleans as strings.
				if ( ! array_key_exists( $property, $stored ) || $stored[ $property ] != $value ) { // phpcs:ignore
					$verified = false;
					break;
				}
			}
		}

		$result = array(
			'success'   => true,
			'post_id'   => $post_id,
			'schema_id' => $schema_id,
			'stored'    => $stored,
			'verified'  => $verified,
		);
		if ( ! $verified ) {
			$result['next_step'] = 'Compare "stored" with what you sent; Rank Math may have stripped HTML or line breaks. If nothing was stored, check the Schema module and the user\'s Role Manager capability.';
		}
		return $result;
	}

	public static function delete_schema( array $input ) {
		$post_id   = (int) ( $input['post_id'] ?? 0 );
		$schema_id = (int) ( $input['schema_id'] ?? 0 );
		$exists    = self::require_object( 'post', $post_id );
		if ( is_wp_error( $exists ) ) {
			return $exists;
		}

		$schemas = self::read_schemas( $post_id );
		if ( ! isset( $schemas[ $schema_id ] ) ) {
			return WMC_Tool::error( 'wmc_not_found', 'Post ' . $post_id . ' has no schema ' . $schema_id . '.', 'read the schema IDs with rank-math/get-post-schema.' );
		}

		self::refresh_schema_cache( $post_id );

		$response = self::rest(
			'updateMeta',
			array(
				'objectType' => 'post',
				'objectID'   => $post_id,
				'meta'       => array( 'rank_math_delete_schema-' . $schema_id => '1' ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$remaining = self::read_schemas( $post_id );
		if ( isset( $remaining[ $schema_id ] ) ) {
			return WMC_Tool::error( 'wmc_not_deleted', 'The schema is still stored.', 'give this user the Rank Math schema capability in Role Manager.' );
		}

		return array(
			'success'              => true,
			'post_id'              => $post_id,
			'deleted'              => $schemas[ $schema_id ],
			'remaining_schema_ids' => array_keys( $remaining ),
			'verified'             => true,
		);
	}

	// ------------------------------------------------------------------
	//  Redirections
	// ------------------------------------------------------------------

	private static function redirections_ready() {
		if ( ! class_exists( '\RankMath\Redirections\Redirection' ) || ! class_exists( '\RankMath\Redirections\DB' )
			|| ! \RankMath\Helper::is_module_active( 'redirections' ) ) {
			return WMC_Tool::error( 'wmc_module_off', 'Rank Math Redirections is not available.', 'ask the site owner to enable the Redirections module under Rank Math > Dashboard.' );
		}
		if ( ! \RankMath\Helper::has_cap( 'redirections' ) ) {
			return WMC_Tool::error( 'wmc_forbidden', 'This user may not manage redirections.', 'give the user the Rank Math redirections capability in Role Manager.' );
		}
		return true;
	}

	private static function source_path( $pattern ) {
		return trim( str_replace( home_url( '/' ), '', trim( (string) $pattern ) ), '/' );
	}

	public static function set_redirect( array $input ) {
		$ready = self::redirections_ready();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}

		$id       = (int) ( $input['id'] ?? 0 );
		$existing = null;
		if ( $id ) {
			$existing = \RankMath\Redirections\DB::get_redirection_by_id( $id );
			if ( ! $existing ) {
				return WMC_Tool::error( 'wmc_not_found', 'No redirection with ID ' . $id . '.', 'list them with rank-math/get-redirections.' );
			}
		} elseif ( empty( $input['from'] ) ) {
			return WMC_Tool::error( 'wmc_missing_from', '"from" is required for a new redirection.', 'send from and to, or an existing id.' );
		}

		$type   = (int) ( $input['type'] ?? ( $existing['header_code'] ?? 301 ) );
		$status = $input['status'] ?? ( $existing['status'] ?? 'active' );
		$to     = trim( (string) ( $input['to'] ?? ( $existing['url_to'] ?? '' ) ) );
		$gone   = in_array( $type, array( 410, 451 ), true );

		if ( ! in_array( $type, array( 301, 302, 307, 410, 451 ), true ) ) {
			return WMC_Tool::error( 'wmc_bad_type', 'Unsupported redirect type.', 'use 301, 302, 307, 410 or 451.' );
		}
		if ( $gone ) {
			$to = '';
		} elseif ( '' === $to ) {
			return WMC_Tool::error( 'wmc_missing_to', '"to" is required for type ' . $type . '.', 'send the destination, or use type 410 for removed content.' );
		}

		if ( ! empty( $input['from'] ) ) {
			$comparison = $input['comparison'] ?? 'exact';
			$sources    = array( array( 'pattern' => trim( $input['from'] ), 'comparison' => $comparison ) );
			if ( 'regex' === $comparison && false === @preg_match( '#' . str_replace( '#', '\#', $input['from'] ) . '#', '' ) ) { // phpcs:ignore
				return WMC_Tool::error( 'wmc_bad_regex', '"from" is not a valid regular expression.', 'fix the pattern.' );
			}
		} else {
			$sources = $existing['sources'];
			if ( isset( $input['comparison'] ) ) {
				foreach ( $sources as $i => $source ) {
					$sources[ $i ]['comparison'] = $input['comparison'];
				}
			}
		}

		// Rank Math silently overwrites a redirection with identical sources; refuse instead.
		if ( ! $id ) {
			$path  = self::source_path( $sources[0]['pattern'] );
			$found = \RankMath\Redirections\DB::get_redirections(
				array(
					'search' => $path,
					'limit'  => 100,
				)
			);
			foreach ( (array) ( $found['redirections'] ?? array() ) as $row ) {
				if ( 'trashed' === ( $row['status'] ?? '' ) ) {
					continue;
				}
				foreach ( (array) maybe_unserialize( $row['sources'] ) as $source ) {
					if ( self::source_path( $source['pattern'] ?? '' ) === $path
						&& ( $source['comparison'] ?? 'exact' ) === $sources[0]['comparison'] ) {
						return WMC_Tool::error( 'wmc_redirect_exists', 'Redirection ' . $row['id'] . ' already uses this source (to: ' . $row['url_to'] . ').', 'call again with id=' . $row['id'] . ' to change it.' );
					}
				}
			}
		}

		$data = array(
			'sources'     => $sources,
			'url_to'      => $to,
			'header_code' => (string) $type,
			'status'      => $status,
		);
		if ( $id ) {
			$data['id'] = $id;
		}

		$redirection = \RankMath\Redirections\Redirection::from( $data );
		if ( ! $gone && $redirection->is_infinite_loop() ) {
			return WMC_Tool::error( 'wmc_redirect_loop', 'Source and destination are the same URL.', 'choose a different destination.' );
		}

		$saved = $redirection->save();
		if ( ! $saved ) {
			return WMC_Tool::error( 'wmc_not_saved', 'Rank Math did not save the redirection.', 'use a source path on this site, not another domain.' );
		}
		$saved = $id ? $id : (int) $redirection->get_id();

		$stored = \RankMath\Redirections\DB::get_redirection_by_id( $saved );
		if ( ! $stored ) {
			return WMC_Tool::error( 'wmc_not_saved', 'The redirection could not be read back.', 'check rank-math/get-redirections before retrying.' );
		}

		$verified = (int) $stored['header_code'] === $type
			&& $stored['status'] === $status
			&& count( $stored['sources'] ) === count( $sources );
		if ( ! $gone ) {
			$verified = $verified && in_array(
				untrailingslashit( $stored['url_to'] ),
				array( untrailingslashit( $to ), untrailingslashit( home_url( $to ) ) ),
				true
			);
		}
		if ( $verified && ! empty( $input['from'] ) && 'exact' === $sources[0]['comparison'] ) {
			$verified = self::source_path( $stored['sources'][0]['pattern'] ) === urldecode( self::source_path( $sources[0]['pattern'] ) );
		}

		$result = array(
			'success'  => true,
			'action'   => $id ? 'updated' : 'created',
			'id'       => $saved,
			'stored'   => array(
				'sources' => $stored['sources'],
				'to'      => $stored['url_to'],
				'type'    => (int) $stored['header_code'],
				'status'  => $stored['status'],
			),
			'verified' => $verified,
		);
		if ( ! $verified ) {
			$result['next_step'] = 'Rank Math normalised the input. Check "stored" and update by this id if it is wrong.';
		}
		return $result;
	}

	public static function delete_redirect( array $input ) {
		$ready = self::redirections_ready();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}

		$id       = (int) ( $input['id'] ?? 0 );
		$existing = $id ? \RankMath\Redirections\DB::get_redirection_by_id( $id ) : false;
		if ( ! $existing ) {
			return WMC_Tool::error( 'wmc_not_found', 'No redirection with ID ' . $id . '.', 'list them with rank-math/get-redirections.' );
		}

		$permanent = ! empty( $input['permanent'] ) && rest_sanitize_boolean( $input['permanent'] );
		if ( $permanent ) {
			\RankMath\Redirections\DB::delete( array( $id ) );
		} else {
			\RankMath\Redirections\DB::change_status( array( $id ), 'trashed' );
		}

		$stored   = \RankMath\Redirections\DB::get_redirection_by_id( $id );
		$verified = $permanent ? ! $stored : ( $stored && 'trashed' === $stored['status'] );
		if ( ! $verified ) {
			return WMC_Tool::error( 'wmc_not_deleted', 'The redirection was not removed.', 'remove it under Rank Math > Redirections.' );
		}

		return array(
			'success'  => true,
			'id'       => $id,
			'action'   => $permanent ? 'deleted' : 'trashed',
			'previous' => array(
				'sources' => $existing['sources'],
				'to'      => $existing['url_to'],
				'type'    => (int) $existing['header_code'],
				'status'  => $existing['status'],
			),
			'verified' => true,
		);
	}
}

WMC_RankMath::init();
