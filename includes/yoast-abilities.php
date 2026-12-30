<?php
/**
 * Yoast SEO tools (wmc/yoast-*).
 *
 * Post fields are post meta (Yoast's own sanitizers run), term fields go through
 * WPSEO_Taxonomy_Meta. The front end renders from Yoast's "indexables" table, so
 * every write rebuilds the object's indexable.
 *
 * Also: puts the settings toggles on Yoast's own yoast-seo/* abilities and routes
 * the older generic SEO writers here while Yoast is active (and Rank Math is not).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Yoast {

	const RESOURCE = 'yoast';
	const PREFIX   = '_yoast_wpseo_';

	/** Tool field => Yoast key without prefix. */
	const POST_FIELDS = array(
		'title'               => 'title',
		'description'         => 'metadesc',
		'focus_keyphrase'     => 'focuskw',
		'noindex'             => 'meta-robots-noindex',
		'nofollow'            => 'meta-robots-nofollow',
		'advanced_robots'     => 'meta-robots-adv',
		'canonical'           => 'canonical',
		'og_title'            => 'opengraph-title',
		'og_description'      => 'opengraph-description',
		'og_image'            => 'opengraph-image',
		'twitter_title'       => 'twitter-title',
		'twitter_description' => 'twitter-description',
		'twitter_image'       => 'twitter-image',
		'schema_page_type'    => 'schema_page_type',
		'schema_article_type' => 'schema_article_type',
		'cornerstone'         => 'is_cornerstone',
		'breadcrumb_title'    => 'bctitle',
		'redirect_url'        => 'redirect',
	);

	const TERM_FIELDS = array(
		'title'               => 'title',
		'description'         => 'desc',
		'focus_keyphrase'     => 'focuskw',
		'noindex'             => 'noindex',
		'canonical'           => 'canonical',
		'og_title'            => 'opengraph-title',
		'og_description'      => 'opengraph-description',
		'og_image'            => 'opengraph-image',
		'twitter_title'       => 'twitter-title',
		'twitter_description' => 'twitter-description',
		'twitter_image'       => 'twitter-image',
		'cornerstone'         => 'is_cornerstone',
		'breadcrumb_title'    => 'bctitle',
	);

	const PAGE_TYPES    = array( 'WebPage', 'ItemPage', 'AboutPage', 'FAQPage', 'QAPage', 'ProfilePage', 'ContactPage', 'MedicalWebPage', 'CollectionPage', 'CheckoutPage', 'RealEstateListing', 'SearchResultsPage' );
	const ARTICLE_TYPES = array( 'Article', 'BlogPosting', 'SocialMediaPosting', 'NewsArticle', 'AdvertiserContentArticle', 'SatiricalArticle', 'ScholarlyArticle', 'TechArticle', 'Report', 'None' );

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

	const GENERIC_BULK = array(
		'wmc/bulk-set-focus-keywords' => array( 'seo_adv', 'keywords' ),
		'wmc/bulk-set-robots'         => array( 'seo_adv', 'robots' ),
		'wmc/bulk-update-seo'         => array( 'seo', 'write' ),
	);

	public static function init() {
		add_action( 'wmc_register_tools', array( self::class, 'register_tools' ) );
		add_filter( 'wmc_settings_sections', array( self::class, 'settings_section' ) );
		add_filter( 'wmc_tool_switch', array( self::class, 'tool_switch' ), 10, 2 );
		add_filter( 'wp_register_ability_args', array( self::class, 'filter_ability_args' ), 20, 2 );
	}

	private static function active() {
		return defined( 'WPSEO_VERSION' ) && ! defined( 'RANK_MATH_VERSION' );
	}

	public static function settings_section( array $sections ) {
		if ( ! self::active() ) {
			return $sections;
		}

		$rows = array(
			array( 'Read SEO', 'wmc/yoast-get-post-seo · yoast-get-term-seo · yoast-seo/get-*', 'Read Yoast SEO data.', 'read', 'read', 1 ),
			array( 'Post SEO write', 'wmc/yoast-set-post-seo', 'Title, description, keyphrase, robots, canonical, social and schema type for posts, pages and products.', 'write', 'post_write', 1 ),
			array( 'Term SEO write', 'wmc/yoast-set-term-seo', 'The same for categories, tags and product categories.', 'write', 'term_write', 1 ),
			array( 'Per-post redirect', 'wmc/yoast-set-post-seo (redirect_url)', 'Send one existing post or page to another URL on this site.', 'write', 'redirects', 1 ),
			array( 'Bulk SEO', 'wmc/bulk-update-seo · bulk-set-robots · bulk-set-focus-keywords', 'Change many posts at once.', 'danger', 'bulk', 0 ),
			array( 'Site settings', 'yoast-seo/update-* (site) · set-*-status', 'Yoast\'s own site-wide abilities.', 'danger', 'site_settings', 0 ),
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
			'id'        => 'yoast',
			'title'     => 'Yoast SEO',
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
		if ( 0 === strpos( $name, 'yoast-seo/' ) ) {
			return self::RESOURCE . '.' . self::yoast_operation( $name );
		}
		return isset( self::GENERIC_BULK[ $name ] ) ? self::RESOURCE . '.bulk' : $switch;
	}

	public static function filter_ability_args( $args, $name ) {
		if ( ! self::active() || ! isset( $args['execute_callback'] ) ) {
			return $args;
		}

		if ( 0 === strpos( $name, 'yoast-seo/' ) ) {
			$operation                = self::yoast_operation( $name );
			$execute                  = $args['execute_callback'];
			$args['execute_callback'] = function ( $input = null ) use ( $execute, $operation, $name ) {
				if ( ! WMC_Tool::enabled( self::RESOURCE, $operation ) ) {
					return WMC_Tool::disabled( $name );
				}
				return null === $input ? call_user_func( $execute ) : call_user_func( $execute, $input );
			};
			return $args;
		}

		// Yoast has no per-post sitemap switch; writing one would silently do nothing.
		if ( 'wmc/exclude-from-sitemap' === $name ) {
			$args['execute_callback'] = function () {
				return WMC_Tool::error( 'wmc_unsupported', 'Yoast SEO has no per-post sitemap exclusion. A noindex post is left out of the sitemap.', 'if the user wants it hidden from search engines too, set noindex with wmc/yoast-set-post-seo.' );
			};
			return $args;
		}

		if ( isset( self::GENERIC_BULK[ $name ] ) ) {
			$args['execute_callback'] = function ( $input = array() ) use ( $name ) {
				return self::run_bulk( $name, (array) $input );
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

	private static function yoast_operation( $name ) {
		$short = substr( $name, strlen( 'yoast-seo/' ) );
		if ( 0 === strpos( $short, 'get-' ) ) {
			return 'read';
		}
		if ( 'update-post-seo-data' === $short ) {
			return 'post_write';
		}
		return 'update-term-seo-data' === $short ? 'term_write' : 'site_settings';
	}

	/** Translate an older tool's parameters and run the Yoast writer. */
	private static function run_generic( $name, array $input ) {
		$own  = self::GENERIC[ $name ];
		$type = 'wmc/set-term-seo' === $name ? 'term' : 'post';

		if ( ! WMC_Tool::enabled( $own[0], $own[1] )
			|| ! WMC_Tool::enabled( self::RESOURCE, $type . '_write' ) ) {
			return WMC_Tool::disabled( $name );
		}

		if ( isset( $input['plugin'] ) && ! in_array( $input['plugin'], array( 'auto', 'yoast' ), true ) ) {
			return WMC_Tool::error( 'wmc_wrong_plugin', 'Yoast SEO is the active SEO plugin on this site.', 'call again without the "plugin" parameter.' );
		}

		$id = (int) ( 'term' === $type ? ( $input['term_id'] ?? 0 ) : ( $input['post_id'] ?? ( $input['page_id'] ?? 0 ) ) );

		if ( 'wmc/update-page-seo-meta' === $name && 'page' !== get_post_type( $id ) ) {
			return WMC_Tool::error( 'wmc_not_a_page', 'ID ' . $id . ' is not a page.', 'use wmc/yoast-set-post-seo with post_id.' );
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
			'focus_keyword'    => 'focus_keyphrase',
			'keyword'          => 'focus_keyphrase',
			'og_title'         => 'og_title',
			'og_description'   => 'og_description',
			'og_image'         => 'og_image',
			'twitter_title'    => 'twitter_title',
			'twitter_description' => 'twitter_description',
			'twitter_image'    => 'twitter_image',
		);

		$fields = array();
		foreach ( $input as $key => $value ) {
			if ( isset( $aliases[ $key ] ) && null !== $value ) {
				$fields[ $aliases[ $key ] ] = $value;
			}
		}

		// "robots" / "meta_robots" strings and the boolean flags of set-post-robots.
		$robots = $input['robots'] ?? ( $input['meta_robots'] ?? null );
		if ( null !== $robots ) {
			$list = array_filter( array_map( 'trim', explode( ',', strtolower( is_array( $robots ) ? implode( ',', $robots ) : (string) $robots ) ) ) );
			if ( array_diff( $list, array( 'index', 'noindex', 'follow', 'nofollow', 'noarchive', 'noimageindex', 'nosnippet' ) ) ) {
				return WMC_Tool::error( 'wmc_bad_robots', 'Unknown robots value.', 'use index, noindex, follow, nofollow, noarchive, noimageindex, nosnippet.' );
			}
			$fields['noindex'] = in_array( 'noindex', $list, true ) ? 'noindex' : ( in_array( 'index', $list, true ) ? 'index' : 'default' );
			if ( 'post' === $type ) {
				$fields['nofollow']        = in_array( 'nofollow', $list, true );
				$fields['advanced_robots'] = array_values( array_intersect( $list, array( 'noimageindex', 'noarchive', 'nosnippet' ) ) );
			}
		}
		if ( 'wmc/set-post-robots' === $name ) {
			if ( isset( $input['noindex'] ) ) {
				$fields['noindex'] = rest_sanitize_boolean( $input['noindex'] ) ? 'noindex' : 'index';
			}
			if ( isset( $input['nofollow'] ) ) {
				$fields['nofollow'] = rest_sanitize_boolean( $input['nofollow'] );
			}
			if ( isset( $input['noarchive'] ) ) {
				$adv = array_filter( explode( ',', (string) get_post_meta( $id, self::PREFIX . 'meta-robots-adv', true ) ) );
				$adv = array_diff( $adv, array( 'noarchive' ) );
				if ( rest_sanitize_boolean( $input['noarchive'] ) ) {
					$adv[] = 'noarchive';
				}
				$fields['advanced_robots'] = array_values( $adv );
			}
		}

		$result = self::write_seo( $type, $id, $fields );
		if ( isset( $input['card_type'] ) && ! is_wp_error( $result ) ) {
			$result['unsupported'] = array( 'card_type' => 'Yoast SEO has no per-post Twitter card type.' );
		}
		return $result;
	}

	private static function run_bulk( $name, array $input ) {
		$own = self::GENERIC_BULK[ $name ];
		if ( ! WMC_Tool::enabled( $own[0], $own[1] )
			|| ! WMC_Tool::enabled( self::RESOURCE, 'bulk' )
			|| ! WMC_Tool::enabled( self::RESOURCE, 'post_write' ) ) {
			return WMC_Tool::disabled( $name );
		}
		if ( isset( $input['plugin'] ) && ! in_array( $input['plugin'], array( 'auto', 'yoast' ), true ) ) {
			return WMC_Tool::error( 'wmc_wrong_plugin', 'Yoast SEO is the active SEO plugin on this site.', 'call again without the "plugin" parameter.' );
		}

		$items = array();
		if ( 'wmc/bulk-set-robots' === $name ) {
			$fields = array();
			if ( isset( $input['noindex'] ) ) {
				$fields['noindex'] = rest_sanitize_boolean( $input['noindex'] ) ? 'noindex' : 'index';
			}
			if ( isset( $input['nofollow'] ) ) {
				$fields['nofollow'] = rest_sanitize_boolean( $input['nofollow'] );
			}
			foreach ( (array) ( $input['post_ids'] ?? array() ) as $id ) {
				$items[] = array( (int) $id, $fields );
			}
		} else {
			$map = array( 'keyword' => 'focus_keyphrase', 'seo_title' => 'title', 'seo_description' => 'description' );
			foreach ( (array) ( $input['items'] ?? array() ) as $item ) {
				$item   = (array) $item;
				$fields = array();
				foreach ( $map as $from => $to ) {
					if ( isset( $item[ $from ] ) ) {
						$fields[ $to ] = $item[ $from ];
					}
				}
				$items[] = array( (int) ( $item['post_id'] ?? 0 ), $fields );
			}
		}

		if ( ! $items || count( $items ) > 100 ) {
			return WMC_Tool::error( 'wmc_bad_items', 'Send between 1 and 100 items.', 'split the work into smaller batches.' );
		}

		$results = array();
		$updated = 0;
		foreach ( $items as $item ) {
			$result = self::write_seo( 'post', $item[0], $item[1] );
			if ( is_wp_error( $result ) ) {
				$results[] = array( 'post_id' => $item[0], 'success' => false, 'error' => $result->get_error_message() );
			} else {
				$updated += $result['verified'] ? 1 : 0;
				$results[] = array( 'post_id' => $item[0], 'success' => true, 'verified' => $result['verified'] );
			}
		}

		return array(
			'success' => true,
			'updated' => $updated,
			'failed'  => count( $items ) - $updated,
			'results' => $results,
		);
	}

	// ------------------------------------------------------------------
	//  Tools
	// ------------------------------------------------------------------

	private static function field_schema( $type ) {
		$text  = function ( $description ) {
			return array( 'type' => 'string', 'description' => $description );
		};
		$all   = array(
			'title'               => $text( 'SEO title. Yoast variables such as %%title%% %%sep%% %%sitename%% work.' ),
			'description'         => $text( 'Meta description.' ),
			'focus_keyphrase'     => $text( 'Focus keyphrase (one).' ),
			'noindex'             => array( 'type' => 'string', 'enum' => array( 'default', 'index', 'noindex' ), 'description' => '"default" follows the content type setting.' ),
			'nofollow'            => array( 'type' => 'boolean' ),
			'advanced_robots'     => array(
				'type'        => 'array',
				'items'       => array( 'type' => 'string', 'enum' => array( 'noimageindex', 'noarchive', 'nosnippet' ) ),
				'description' => 'Full list; replaces the stored one.',
			),
			'canonical'           => $text( 'Canonical URL.' ),
			'og_title'            => $text( 'Facebook / Open Graph title.' ),
			'og_description'      => $text( 'Open Graph description.' ),
			'og_image'            => $text( 'Image URL.' ),
			'twitter_title'       => $text( 'X / Twitter title.' ),
			'twitter_description' => $text( 'X / Twitter description.' ),
			'twitter_image'       => $text( 'Image URL.' ),
			'schema_page_type'    => array( 'type' => 'string', 'enum' => array_merge( array( '' ), self::PAGE_TYPES ) ),
			'schema_article_type' => array( 'type' => 'string', 'enum' => array_merge( array( '' ), self::ARTICLE_TYPES ) ),
			'cornerstone'         => array( 'type' => 'boolean', 'description' => 'Cornerstone content.' ),
			'breadcrumb_title'    => $text( 'Name used in breadcrumbs.' ),
			'redirect_url'        => $text( '301 this published post to another URL on this site. Empty removes it.' ),
		);
		return array_intersect_key( $all, 'term' === $type ? self::TERM_FIELDS : self::POST_FIELDS );
	}

	public static function register_tools() {
		if ( ! self::active() ) {
			return;
		}

		$post_id = array( 'type' => 'integer', 'description' => 'ID of the post, page, product or other post type.' );
		$term_id = array( 'type' => 'integer', 'description' => 'ID of the category, tag, product category or other term.' );
		$rule    = ' Only the fields you send change; an empty string (or empty list) resets a field. Returns stored values with a "verified" flag.';

		WMC_Tool::register(
			'wmc/yoast-get-post-seo',
			array(
				'label'       => 'Yoast: Get Post SEO',
				'description' => 'Read the stored Yoast SEO fields of a post, page, product or custom post type. Empty values mean the Yoast template applies.',
				'properties'  => array( 'post_id' => $post_id ),
				'required'    => array( 'post_id' ),
				'toggle'      => array( self::RESOURCE, 'read' ),
				'readonly'    => true,
				'permission'  => array( self::class, 'can_post' ),
				'execute'     => array( self::class, 'get_post_seo' ),
			)
		);
		WMC_Tool::register(
			'wmc/yoast-get-term-seo',
			array(
				'label'       => 'Yoast: Get Term SEO',
				'description' => 'Read the stored Yoast SEO fields of a category, tag, product category or other term.',
				'properties'  => array( 'term_id' => $term_id ),
				'required'    => array( 'term_id' ),
				'toggle'      => array( self::RESOURCE, 'read' ),
				'readonly'    => true,
				'permission'  => array( self::class, 'can_term' ),
				'execute'     => array( self::class, 'get_term_seo' ),
			)
		);
		WMC_Tool::register(
			'wmc/yoast-set-post-seo',
			array(
				'label'       => 'Yoast: Set Post SEO',
				'description' => 'Set Yoast SEO fields on a post, page, product or custom post type.' . $rule,
				'properties'  => array_merge( array( 'post_id' => $post_id ), self::field_schema( 'post' ) ),
				'required'    => array( 'post_id' ),
				'toggle'      => array( self::RESOURCE, 'post_write' ),
				'permission'  => array( self::class, 'can_post' ),
				'execute'     => array( self::class, 'set_post_seo' ),
			)
		);
		WMC_Tool::register(
			'wmc/yoast-set-term-seo',
			array(
				'label'       => 'Yoast: Set Term SEO',
				'description' => 'Set Yoast SEO fields on a category, tag, product category or other term. The term\'s own name and description are never touched.' . $rule,
				'properties'  => array_merge( array( 'term_id' => $term_id ), self::field_schema( 'term' ) ),
				'required'    => array( 'term_id' ),
				'toggle'      => array( self::RESOURCE, 'term_write' ),
				'permission'  => array( self::class, 'can_term' ),
				'execute'     => array( self::class, 'set_term_seo' ),
			)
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
		return get_post( $id ) ? current_user_can( 'edit_post', $id ) : current_user_can( 'edit_posts' );
	}

	public static function can_post( $input = array() ) {
		return self::can_edit( 'post', (int) ( $input['post_id'] ?? 0 ) );
	}

	public static function can_term( $input = array() ) {
		return self::can_edit( 'term', (int) ( $input['term_id'] ?? 0 ) );
	}

	// ------------------------------------------------------------------
	//  Read
	// ------------------------------------------------------------------

	private static function require_object( $type, $id ) {
		if ( 'term' === $type ) {
			$term = get_term( $id );
			if ( ! $term || is_wp_error( $term ) ) {
				return WMC_Tool::error( 'wmc_not_found', 'No term with ID ' . $id . '.', 'list categories or tags to find the correct term ID.' );
			}
			return $term;
		}
		$post = get_post( $id );
		return $post ? $post : WMC_Tool::error( 'wmc_not_found', 'No post with ID ' . $id . '.', 'list posts, pages or products to find the correct ID.' );
	}

	private static function read_fields( $type, $id, array $fields ) {
		$term_meta = null;
		if ( 'term' === $type ) {
			$term      = get_term( $id );
			$term_meta = (array) WPSEO_Taxonomy_Meta::get_term_meta( (int) $id, $term->taxonomy );
		}

		$values = array();
		foreach ( $fields as $field ) {
			$raw = 'term' === $type
				? (string) ( $term_meta[ 'wpseo_' . self::TERM_FIELDS[ $field ] ] ?? '' )
				: (string) get_post_meta( $id, self::PREFIX . self::POST_FIELDS[ $field ], true );

			switch ( $field ) {
				case 'noindex':
					if ( 'post' === $type ) {
						$raw = '1' === $raw ? 'noindex' : ( '2' === $raw ? 'index' : 'default' );
					}
					$values[ $field ] = '' === $raw ? 'default' : $raw;
					break;
				case 'nofollow':
				case 'cornerstone':
					$values[ $field ] = '1' === $raw;
					break;
				case 'advanced_robots':
					$values[ $field ] = array_values( array_filter( explode( ',', $raw ) ) );
					break;
				default:
					$values[ $field ] = $raw;
			}
		}
		return $values;
	}

	public static function get_post_seo( array $input ) {
		$id   = (int) ( $input['post_id'] ?? 0 );
		$post = self::require_object( 'post', $id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		return array(
			'post_id'   => $id,
			'post_type' => $post->post_type,
			'url'       => get_permalink( $id ),
			'seo'       => self::read_fields( 'post', $id, array_keys( self::POST_FIELDS ) ),
		);
	}

	public static function get_term_seo( array $input ) {
		$id   = (int) ( $input['term_id'] ?? 0 );
		$term = self::require_object( 'term', $id );
		if ( is_wp_error( $term ) ) {
			return $term;
		}
		return array(
			'term_id'  => $id,
			'name'     => $term->name,
			'taxonomy' => $term->taxonomy,
			'url'      => get_term_link( $term ),
			'seo'      => self::read_fields( 'term', $id, array_keys( self::TERM_FIELDS ) ),
		);
	}

	// ------------------------------------------------------------------
	//  Write
	// ------------------------------------------------------------------

	public static function set_post_seo( array $input ) {
		$id = (int) ( $input['post_id'] ?? 0 );
		unset( $input['post_id'] );
		return self::write_seo( 'post', $id, $input );
	}

	public static function set_term_seo( array $input ) {
		$id = (int) ( $input['term_id'] ?? 0 );
		unset( $input['term_id'] );
		return self::write_seo( 'term', $id, $input );
	}

	/** Validate sent fields into the form read_fields() returns. */
	private static function prepare_fields( $type, array $fields ) {
		$schema = self::field_schema( $type );
		if ( ! $fields ) {
			return WMC_Tool::error( 'wmc_nothing_to_change', 'No SEO field was sent.', 'send at least one of: ' . implode( ', ', array_keys( $schema ) ) . '.' );
		}

		$clean = array();
		foreach ( $fields as $field => $value ) {
			if ( ! isset( $schema[ $field ] ) ) {
				return WMC_Tool::error( 'wmc_unsupported_field', 'Yoast SEO has no "' . $field . '" field for ' . $type . 's.', 'use only: ' . implode( ', ', array_keys( $schema ) ) . '.' );
			}

			if ( 'nofollow' === $field || 'cornerstone' === $field ) {
				$clean[ $field ] = rest_sanitize_boolean( $value );
				continue;
			}
			if ( 'advanced_robots' === $field ) {
				$list = array_values( array_unique( array_filter( array_map( 'trim', is_array( $value ) ? $value : explode( ',', (string) $value ) ) ) ) );
				if ( array_diff( $list, array( 'noimageindex', 'noarchive', 'nosnippet' ) ) ) {
					return WMC_Tool::error( 'wmc_bad_robots', 'Unknown advanced robots value.', 'use noimageindex, noarchive, nosnippet.' );
				}
				$clean[ $field ] = $list;
				continue;
			}

			$value = trim( (string) $value );
			if ( 'noindex' === $field && '' === $value ) {
				$value = 'default';
			}
			if ( isset( $schema[ $field ]['enum'] ) && ! in_array( $value, $schema[ $field ]['enum'], true ) ) {
				return WMC_Tool::error( 'wmc_bad_value', 'Invalid "' . $field . '".', 'use one of: ' . implode( ', ', $schema[ $field ]['enum'] ) . '.' );
			}
			if ( '' !== $value && in_array( $field, array( 'canonical', 'og_image', 'twitter_image', 'redirect_url' ), true ) ) {
				if ( 'redirect_url' === $field && 0 === strpos( $value, '/' ) ) {
					$value = home_url( $value );
				}
				$value = esc_url_raw( $value, array( 'http', 'https' ) );
				if ( '' === $value || ! wp_parse_url( $value, PHP_URL_HOST ) ) {
					return WMC_Tool::error( 'wmc_bad_url', '"' . $field . '" is not a full URL.', 'send an https:// URL, or an empty string to reset it.' );
				}
				// Yoast redirects with wp_safe_redirect, which refuses other domains.
				if ( 'redirect_url' === $field && '' === wp_validate_redirect( $value, '' ) ) {
					return WMC_Tool::error( 'wmc_bad_url', 'Yoast can only redirect to a URL on this site.', 'use wmc/manage-redirects for another domain.' );
				}
			} elseif ( 'noindex' !== $field ) {
				// sanitize_text_field would eat %%variables%% such as %%date%%.
				$value = trim( wp_strip_all_tags( $value, true ) );
			}
			$clean[ $field ] = $value;
		}
		return $clean;
	}

	private static function write_seo( $type, $id, array $fields ) {
		$object = self::require_object( $type, $id );
		if ( is_wp_error( $object ) ) {
			return $object;
		}
		if ( ! current_user_can( 'term' === $type ? 'edit_term' : 'edit_post', $id ) ) {
			return WMC_Tool::error( 'wmc_forbidden', 'You cannot edit ' . $type . ' ' . $id . '.', 'connect with a user who can edit it.' );
		}

		$fields = self::prepare_fields( $type, $fields );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}

		// Yoast hides these from users without the advanced capability.
		$advanced = array_intersect( array_keys( $fields ), array( 'noindex', 'nofollow', 'advanced_robots', 'canonical', 'redirect_url', 'breadcrumb_title' ) );
		if ( $advanced && WPSEO_Options::get( 'disableadvanced_meta' )
			&& ! current_user_can( 'wpseo_edit_advanced_metadata' ) && ! current_user_can( 'wpseo_manage_options' ) ) {
			return WMC_Tool::error( 'wmc_forbidden', 'This user may not change Yoast advanced settings (' . implode( ', ', $advanced ) . ').', 'connect with an SEO manager or administrator.' );
		}
		if ( array_key_exists( 'redirect_url', $fields ) ) {
			if ( ! WMC_Tool::enabled( self::RESOURCE, 'redirects' ) ) {
				return WMC_Tool::disabled( 'wmc/yoast-set-post-seo (redirect_url)' );
			}
			if ( '' !== $fields['redirect_url'] && untrailingslashit( $fields['redirect_url'] ) === untrailingslashit( get_permalink( $id ) ) ) {
				return WMC_Tool::error( 'wmc_redirect_loop', 'The post would redirect to itself.', 'choose a different destination.' );
			}
		}

		// Attachment IDs must follow the image URLs, or Yoast keeps showing the old image.
		$image_ids = array();
		foreach ( array( 'og_image' => 'opengraph-image-id', 'twitter_image' => 'twitter-image-id' ) as $field => $key ) {
			if ( array_key_exists( $field, $fields ) ) {
				$attachment        = $fields[ $field ] ? attachment_url_to_postid( $fields[ $field ] ) : 0;
				$image_ids[ $key ] = $attachment ? (string) $attachment : '';
			}
		}

		if ( 'term' === $type ) {
			$meta = (array) WPSEO_Taxonomy_Meta::get_term_meta( (int) $id, $object->taxonomy );
			foreach ( $fields as $field => $value ) {
				if ( 'cornerstone' === $field ) {
					$value = $value ? '1' : '0';
				}
				$meta[ 'wpseo_' . self::TERM_FIELDS[ $field ] ] = $value;
			}
			foreach ( $image_ids as $key => $value ) {
				$meta[ 'wpseo_' . $key ] = $value;
			}
			// set_values() resets every key it is not given, so pass the whole set.
			WPSEO_Taxonomy_Meta::set_values( (int) $id, $object->taxonomy, $meta );
		} else {
			$values = array();
			foreach ( $fields as $field => $value ) {
				if ( 'noindex' === $field ) {
					$value = 'noindex' === $value ? '1' : ( 'index' === $value ? '2' : '' );
				} elseif ( 'nofollow' === $field || 'cornerstone' === $field ) {
					$value = $value ? '1' : '';
				} elseif ( 'advanced_robots' === $field ) {
					$value = implode( ',', $value );
				}
				$values[ self::POST_FIELDS[ $field ] ] = $value;
			}
			foreach ( $values + $image_ids as $key => $value ) {
				if ( '' === $value ) {
					delete_post_meta( $id, self::PREFIX . $key );
				} else {
					update_post_meta( $id, self::PREFIX . $key, wp_slash( $value ) );
				}
			}
		}

		$refreshed = self::refresh_indexable( $type, $id );

		$stored = self::read_fields( $type, $id, array_keys( $fields ) );
		$failed = array();
		foreach ( $fields as $field => $value ) {
			$got = $stored[ $field ];
			if ( is_array( $value ) ) {
				sort( $got );
				sort( $value );
			}
			if ( $got !== $value ) {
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
		if ( $failed ) {
			$result['not_verified'] = $failed;
			$result['next_step']    = 'Compare "stored" with what you sent; Yoast cleaned or rejected the value.';
		}
		if ( ! $refreshed ) {
			$result['warning'] = 'Saved, but Yoast\'s index for this item could not be rebuilt. If the page does not change, run Yoast SEO > Tools > Optimize SEO data.';
		}
		if ( isset( $fields['og_title'] ) || isset( $fields['og_description'] ) || isset( $fields['og_image'] ) ) {
			if ( ! WPSEO_Options::get( 'opengraph' ) ) {
				$result['warning'] = 'Open Graph output is switched off in Yoast, so social fields are not shown on the page.';
			}
		}
		if ( preg_grep( '/^twitter_/', array_keys( $fields ) ) && ! WPSEO_Options::get( 'twitter' ) ) {
			$result['warning'] = 'X card output is switched off in Yoast, so Twitter fields are not shown on the page.';
		}
		return $result;
	}

	/** Rebuild what the front end is rendered from. */
	public static function refresh_indexable( $type, $id ) {
		if ( ! function_exists( 'YoastSEO' ) ) {
			return false;
		}
		$class = 'term' === $type
			? \Yoast\WP\SEO\Integrations\Watchers\Indexable_Term_Watcher::class
			: \Yoast\WP\SEO\Integrations\Watchers\Indexable_Post_Watcher::class;
		try {
			YoastSEO()->classes->get( $class )->build_indexable( (int) $id );
			return true;
		} catch ( \Throwable $e ) {
			error_log( 'WMC: could not rebuild the Yoast indexable: ' . $e->getMessage() ); // phpcs:ignore
			return false;
		}
	}
}

WMC_Yoast::init();
