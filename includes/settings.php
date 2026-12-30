<?php
/**
 * WordPress MCP Connector - Settings Page
 * The switches for groups of tools and their defaults. The page itself is in admin/class-wmc-admin.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Settings {

	public static function init() {
		add_action( 'admin_menu', array( self::class, 'add_admin_menu' ) );
		add_action( 'admin_init', array( self::class, 'register_settings' ) );
	}

	public static function add_admin_menu() {
		$menu_title = 'MCP Connector';
		if ( current_user_can( 'update_plugins' ) && apply_filters( 'wmc_available_update', null ) ) {
			// The same red count bubble WordPress puts on its Plugins menu.
			$menu_title .= ' <span class="update-plugins count-1"><span class="plugin-count">1</span></span>';
		}

		add_menu_page(
			'WordPress MCP Connector',
			$menu_title,
			'manage_options',
			'wmc-settings',
			array( 'WMC_Admin', 'render' ),
			'dashicons-admin-tools',
			99
		);
	}

	public static function register_settings() {
		register_setting( 'wmc_settings', 'wmc_abilities_config', array( 'sanitize_callback' => array( self::class, 'sanitize' ) ) );
	}

	/**
	 * Only switches that are on the page are sent. Those of plugins that are switched off
	 * right now keep what was saved for them.
	 */
	public static function sanitize( $config ) {
		$clean = array( '_schema' => 2 );
		foreach ( array( get_option( 'wmc_abilities_config' ), $config ) as $source ) {
			foreach ( is_array( $source ) ? $source : array() as $resource => $operations ) {
				foreach ( is_array( $operations ) ? $operations : array() as $operation => $on ) {
					$clean[ $resource ][ $operation ] = empty( $on ) ? 0 : 1;
				}
			}
		}
		return $clean;
	}

	/**
	 * All sections + abilities definition.
	 * 'key' => [ resource, operation ] must match what is_enabled() checks in abilities.php.
	 */
	public static function get_sections() {
		$sections = array(
			array(
				'id'        => 'dev',
				'title'     => 'Developer (dangerous, off by default)',
				'icon'      => '⚠️',
				'abilities' => array(
					array( 'label' => 'Execute PHP', 'slug' => 'wmc/execute-php', 'desc' => 'Run any PHP on the server. Full control of the site.', 'badge' => 'danger', 'key' => array( 'dev', 'execute_php' ), 'default' => 0 ),
					array( 'label' => 'Write Files', 'slug' => 'wmc/write-file', 'desc' => 'Create or overwrite files inside the WordPress folder.', 'badge' => 'danger', 'key' => array( 'dev', 'write_file' ), 'default' => 0 ),
					array( 'label' => 'Read / List Files', 'slug' => 'wmc/read-file · list-files', 'desc' => 'Read server files, including wp-config.php secrets.', 'badge' => 'danger', 'key' => array( 'dev', 'read_file' ), 'default' => 0 ),
					array( 'label' => 'WP-CLI', 'slug' => 'wmc/run-wp-cli', 'desc' => 'Run WP-CLI commands.', 'badge' => 'danger', 'key' => array( 'dev', 'wp_cli' ), 'default' => 0 ),
					array( 'label' => 'Database Search and Replace', 'slug' => 'wmc/search-replace-db', 'desc' => 'Replace text across database tables.', 'badge' => 'danger', 'key' => array( 'dev', 'search_replace' ), 'default' => 0 ),
					array( 'label' => 'Install / Delete Plugins and Themes', 'slug' => 'wmc/install-plugin · install-theme · delete-plugin', 'desc' => 'Install from wordpress.org or a ZIP URL, or delete.', 'badge' => 'danger', 'key' => array( 'dev', 'install' ), 'default' => 0 ),
				),
			),
			array(
				'id'        => 'server',
				'title'     => 'Server',
				'icon'      => '🖥️',
				'abilities' => array(
					array( 'label' => 'Server Info and Error Logs', 'slug' => 'wmc/get-server-info · get-error-logs', 'desc' => 'Read server details and logs.', 'badge' => 'read', 'key' => array( 'server', 'read' ), 'default' => 1 ),
					array( 'label' => 'robots.txt, .htaccess, Transients', 'slug' => 'wmc/manage-robots-txt · manage-htaccess · manage-transients', 'desc' => 'Read and change server level files and caches.', 'badge' => 'danger', 'key' => array( 'server', 'manage' ), 'default' => 1 ),
				),
			),
			array(
				'id'        => 'post_meta',
				'title'     => 'Custom Fields (Post Meta)',
				'icon'      => '🧩',
				'abilities' => array(
					array( 'label' => 'Read Post Meta', 'slug' => 'wmc/get-post-meta', 'desc' => 'Read custom fields of a post.', 'badge' => 'read', 'key' => array( 'post_meta', 'read' ), 'default' => 1 ),
					array( 'label' => 'Write Post Meta', 'slug' => 'wmc/update-post-meta', 'desc' => 'Change or delete custom fields of a post.', 'badge' => 'write', 'key' => array( 'post_meta', 'write' ), 'default' => 1 ),
				),
			),
			array(
				'id'        => 'security',
				'title'     => 'Security and Backups',
				'icon'      => '🛡️',
				'abilities' => array(
					array( 'label' => 'Backups, IP Blocking, Sessions, Password Reset', 'slug' => 'wmc/create-backup · block-ip · reset-user-password', 'desc' => 'Security and backup tools.', 'badge' => 'danger', 'key' => array( 'security', 'manage' ), 'default' => 1 ),
				),
			),
			array(
				'id'        => 'woo_manage',
				'title'     => 'WooCommerce Store Management',
				'icon'      => '🏬',
				'abilities' => array(
					array( 'label' => 'Read Store Data', 'slug' => 'wmc/get-woo-*', 'desc' => 'Products, variations, orders, coupons, reviews, shipping, tax, reports. Also covers the reading woocommerce/* tools of WooCommerce itself.', 'badge' => 'read', 'key' => array( 'woo_manage', 'read' ), 'default' => 1 ),
					array( 'label' => 'Change Store Data', 'slug' => 'wmc/create-woo-* · update-woo-*', 'desc' => 'Create and update store data. Also covers the woocommerce/* tools of WooCommerce itself.', 'badge' => 'write', 'key' => array( 'woo_manage', 'write' ), 'default' => 1 ),
					array( 'label' => 'Delete and Refund', 'slug' => 'wmc/delete-woo-* · create-woo-refund', 'desc' => 'Delete store data and create refunds, also with the woocommerce/* tools of WooCommerce itself.', 'badge' => 'danger', 'key' => array( 'woo_manage', 'delete' ), 'default' => 1 ),
				),
			),
			array(
				'id'        => 'import',
				'title'     => 'Product Import',
				'icon'      => '📥',
				'abilities' => array(
					array( 'label' => 'Import From Another Store', 'slug' => 'wmc/preview-woo-import · import-woo-*', 'desc' => 'Import products and categories from a public WooCommerce store.', 'badge' => 'write', 'key' => array( 'import', 'run' ), 'default' => 1 ),
				),
			),
			array(
				'id'    => 'posts',
				'title' => 'Posts',
				'icon'  => '📝',
				'abilities' => array(
					array( 'label' => 'Get Posts',   'slug' => 'wmc/get-posts',   'desc' => 'Retrieve posts with pagination, search, category/tag filtering and status filter.', 'badge' => 'read',  'key' => array( 'posts', 'read' ) ),
					array( 'label' => 'Create Post', 'slug' => 'wmc/create-post', 'desc' => 'Create new posts. Supports future scheduling via the date field.',                  'badge' => 'write', 'key' => array( 'posts', 'create' ) ),
					array( 'label' => 'Update Post', 'slug' => 'wmc/update-post', 'desc' => 'Modify existing posts including title, content, status, and scheduled date.',        'badge' => 'write', 'key' => array( 'posts', 'update' ) ),
					array( 'label' => 'Delete Post', 'slug' => 'wmc/delete-post', 'desc' => 'Permanently delete a post and its metadata.',                                        'badge' => 'danger', 'key' => array( 'posts', 'delete' ) ),
				),
			),
			array(
				'id'    => 'pages',
				'title' => 'Pages',
				'icon'  => '📄',
				'abilities' => array(
					array( 'label' => 'Get Pages',   'slug' => 'wmc/get-pages',   'desc' => 'List pages with search and status filtering.',                          'badge' => 'read',  'key' => array( 'pages', 'read' ) ),
					array( 'label' => 'Create Page', 'slug' => 'wmc/create-page', 'desc' => 'Create new pages. Supports parent pages and future scheduling.',        'badge' => 'write', 'key' => array( 'pages', 'create' ) ),
					array( 'label' => 'Update Page', 'slug' => 'wmc/update-page', 'desc' => 'Modify existing pages including content, status, and scheduled date.', 'badge' => 'write', 'key' => array( 'pages', 'update' ) ),
					array( 'label' => 'Delete Page', 'slug' => 'wmc/delete-page', 'desc' => 'Permanently delete a page.',                                            'badge' => 'danger', 'key' => array( 'pages', 'delete' ) ),
				),
			),
			array(
				'id'    => 'categories',
				'title' => 'Categories & Tags',
				'icon'  => '🏷️',
				'abilities' => array(
					array( 'label' => 'Get Categories',                        'slug' => 'wmc/get-categories',                          'desc' => 'List all categories with optional search and empty filter.',   'badge' => 'read',  'key' => array( 'categories', 'read' ) ),
					array( 'label' => 'Create / Update / Delete Categories',   'slug' => 'wmc/create-category · update · delete',       'desc' => 'Full category management — create, rename, and delete.',      'badge' => 'write', 'key' => array( 'categories', 'write' ) ),
					array( 'label' => 'Get Tags',                              'slug' => 'wmc/get-tags',                                'desc' => 'List all tags with optional search.',                         'badge' => 'read',  'key' => array( 'tags', 'read' ) ),
					array( 'label' => 'Create / Update / Delete Tags',         'slug' => 'wmc/create-tag · update · delete',           'desc' => 'Full tag management — create, rename, and delete.',           'badge' => 'write', 'key' => array( 'tags', 'write' ) ),
				),
			),
			array(
				'id'    => 'media',
				'title' => 'Media',
				'icon'  => '🖼️',
				'abilities' => array(
					array( 'label' => 'Get Media / Details / Search / Missing Alt', 'slug' => 'wmc/get-media · details · search · without-alt', 'desc' => 'List media library, get full details of one item, advanced search by MIME/date/attached status, and find images missing alt text (SEO audit).', 'badge' => 'read', 'key' => array( 'media', 'read' ) ),
					array( 'label' => 'Create / Update / Bulk Update / Delete / Bulk Delete', 'slug' => 'wmc/create · update · bulk-update · delete · bulk-delete', 'desc' => 'Upload media, update alt text / title / caption / description one-by-one or in bulk, and delete single or multiple files at once.', 'badge' => 'write', 'key' => array( 'media', 'write' ) ),
				),
			),
			array(
				'id'    => 'comments',
				'title' => 'Comments',
				'icon'  => '💬',
				'abilities' => array(
					array( 'label' => 'Get Comments',      'slug' => 'wmc/get-comments',      'desc' => 'List comments filtered by post ID or status (approved, pending, spam).', 'badge' => 'read',     'key' => array( 'comments', 'read' ) ),
					array( 'label' => 'Moderate Comment',  'slug' => 'wmc/moderate-comment',  'desc' => 'Approve, unapprove, or mark a comment as spam.',                         'badge' => 'moderate', 'key' => array( 'comments', 'moderate' ) ),
					array( 'label' => 'Delete Comment',    'slug' => 'wmc/delete-comment',    'desc' => 'Permanently delete a comment.',                                          'badge' => 'danger',   'key' => array( 'comments', 'delete' ) ),
				),
			),
			array(
				'id'    => 'users',
				'title' => 'Users',
				'icon'  => '👤',
				'abilities' => array(
					array( 'label' => 'Get Users',                      'slug' => 'wmc/get-users',              'desc' => 'List WordPress users with role filtering and search.',       'badge' => 'read',  'key' => array( 'users', 'read' ) ),
					array( 'label' => 'Create / Update / Delete Users', 'slug' => 'wmc/create · update · delete', 'desc' => 'Full user account management including password and role.', 'badge' => 'write', 'key' => array( 'users', 'write' ) ),
				),
			),
			array(
				'id'    => 'settings',
				'title' => 'WordPress Settings',
				'icon'  => '⚙️',
				'abilities' => array(
					array( 'label' => 'Get Options',    'slug' => 'wmc/get-options',    'desc' => 'Retrieve WordPress settings: blogname, admin_email, siteurl, posts_per_page, and more.', 'badge' => 'read',  'key' => array( 'settings', 'read' ) ),
					array( 'label' => 'Update Option',  'slug' => 'wmc/update-option',  'desc' => 'Modify whitelisted WordPress options. Dangerous options are blocked.',                   'badge' => 'write', 'key' => array( 'settings', 'write' ) ),
				),
			),
			array(
				'id'    => 'menus',
				'title' => 'Menus',
				'icon'  => '📋',
				'abilities' => array(
					array( 'label' => 'Get Menus',              'slug' => 'wmc/get-menus',              'desc' => 'List all navigation menus and their items.',       'badge' => 'read',  'key' => array( 'menus', 'read' ) ),
					array( 'label' => 'Create / Delete Menus',  'slug' => 'wmc/create-menu · delete',   'desc' => 'Create new menus and delete existing ones.',       'badge' => 'write', 'key' => array( 'menus', 'write' ) ),
				),
			),
			array(
				'id'    => 'widgets',
				'title' => 'Widgets',
				'icon'  => '🎨',
				'abilities' => array(
					array( 'label' => 'Get Sidebars',         'slug' => 'wmc/get-sidebars',         'desc' => 'List all registered widget areas and their widgets.',     'badge' => 'read',  'key' => array( 'widgets', 'read' ) ),
					array( 'label' => 'Update Widget Option', 'slug' => 'wmc/update-widget-option', 'desc' => 'Modify widget settings and configuration per widget ID.', 'badge' => 'write', 'key' => array( 'widgets', 'write' ) ),
				),
			),
			array(
				'id'    => 'themes',
				'title' => 'Themes',
				'icon'  => '🎭',
				'abilities' => array(
					array( 'label' => 'Get Themes / Theme Mods',          'slug' => 'wmc/get-themes · get-theme-mods',    'desc' => 'List installed themes and retrieve current theme customization settings.', 'badge' => 'read',  'key' => array( 'themes', 'read' ) ),
					array( 'label' => 'Activate Theme / Update Theme Mod', 'slug' => 'wmc/activate-theme · update-mod',   'desc' => 'Switch the active theme and update theme customizer values.',            'badge' => 'write', 'key' => array( 'themes', 'write' ) ),
				),
			),
			array(
				'id'    => 'seo',
				'title' => 'SEO Meta',
				'icon'  => '🔍',
				'abilities' => array(
					array( 'label' => 'Get Post / Page SEO Meta',     'slug' => 'wmc/get-post-seo-meta · get-page-seo-meta',       'desc' => 'Read SEO title, description, robots, focus keyword. Auto-detects Yoast SEO, Rank Math, or All in One SEO.', 'badge' => 'read',  'key' => array( 'seo', 'read' ) ),
					array( 'label' => 'Update Post / Page SEO Meta',  'slug' => 'wmc/update-post-seo-meta · update-page-seo-meta', 'desc' => 'Write SEO metadata to posts and pages via the detected SEO plugin.',                                        'badge' => 'write', 'key' => array( 'seo', 'write' ) ),
				),
			),
			array(
				'id'    => 'plugins',
				'title' => 'Plugin Management',
				'icon'  => '🔌',
				'abilities' => array(
					array( 'label' => 'Get Plugins',                     'slug' => 'wmc/get-plugins',                       'desc' => 'List all installed plugins with name, version, status (active/inactive).',   'badge' => 'read',   'key' => array( 'plugins', 'read' ) ),
					array( 'label' => 'Activate / Deactivate Plugin',    'slug' => 'wmc/activate-plugin · deactivate',      'desc' => 'Enable or disable installed WordPress plugins by plugin file path.',          'badge' => 'danger', 'key' => array( 'plugins', 'write' ) ),
				),
			),
			array(
				'id'    => 'roles',
				'title' => 'User Roles & Permissions',
				'icon'  => '👥',
				'abilities' => array(
					array( 'label' => 'Get Roles',   'slug' => 'wmc/get-roles',   'desc' => 'List all WordPress user roles. Optionally include full capabilities list per role.', 'badge' => 'read',  'key' => array( 'roles', 'read' ) ),
					array( 'label' => 'Assign Role', 'slug' => 'wmc/assign-role', 'desc' => 'Assign any registered role to a WordPress user by user ID.',                         'badge' => 'write', 'key' => array( 'roles', 'write' ) ),
				),
			),
			array(
				'id'    => 'woocommerce',
				'title' => 'WooCommerce',
				'icon'  => '🛒',
				'abilities' => array(
					array( 'label' => 'Get Products / Orders / Customers',              'slug' => 'wmc/get-woo-products · orders · customers',      'desc' => 'Read WooCommerce products, orders, and customer data. Returns error if WooCommerce is not active.',       'badge' => 'read',  'key' => array( 'woocommerce', 'read' ) ),
					array( 'label' => 'Create / Update Products · Update Order Status', 'slug' => 'wmc/create-woo-product · update · order-status', 'desc' => 'Create & update products (price, SKU, stock) and change order status. Requires WooCommerce to be active.', 'badge' => 'write', 'key' => array( 'woocommerce', 'write' ) ),
				),
			),
			array(
				'id'    => 'system',
				'title' => 'System / Maintenance',
				'icon'  => '🖥️',
				'abilities' => array(
					array( 'label' => 'Get Site Health / Cron Jobs', 'slug' => 'wmc/get-site-health · get-cron-jobs', 'desc' => 'View site health report (WP, PHP, DB, server info) and list all scheduled WP cron tasks.', 'badge' => 'read',  'key' => array( 'system', 'read' ) ),
					array( 'label' => 'Clear Cache',                  'slug' => 'wmc/clear-cache',                    'desc' => 'Clear WP object cache, transients, W3 Total Cache, WP Rocket, WP Super Cache, LiteSpeed.', 'badge' => 'write', 'key' => array( 'system', 'write' ) ),
				),
			),
			array(
				'id'    => 'seo_adv',
				'title' => 'SEO Advanced',
				'icon'  => '🚀',
				'abilities' => array(
					array( 'label' => 'Get / Set / Audit Post SEO',      'slug' => 'wmc/detect-seo-setup · get-post-seo · set-post-seo · get-seo-audit',              'desc' => 'Read full SEO data, update title/description/keyword/canonical/robots, and run SEO health audit with score for any post or page.',           'badge' => 'write', 'key' => array( 'seo_adv', 'meta' ) ),
					array( 'label' => 'Get / Set Term SEO',               'slug' => 'wmc/get-term-seo · set-term-seo',                              'desc' => 'Read and update SEO title, description, focus keyword for any category, tag, product category, or product tag.',                              'badge' => 'write', 'key' => array( 'seo_adv', 'term_meta' ) ),
					array( 'label' => 'Open Graph & Twitter/X Card',     'slug' => 'wmc/set-open-graph · set-twitter-card',                        'desc' => 'Set Facebook/WhatsApp Open Graph and Twitter/X Card title, description, and image for any post or page.',                                    'badge' => 'write', 'key' => array( 'seo_adv', 'social' ) ),
					array( 'label' => 'Schema Markup (JSON-LD)',          'slug' => 'wmc/add-schema-markup · get-schema-markup',                    'desc' => 'Add and read JSON-LD schema markup (Article, FAQ, HowTo, Product, LocalBusiness, BreadcrumbList, custom) output in <head>.',               'badge' => 'write', 'key' => array( 'seo_adv', 'schema' ) ),
					array( 'label' => 'Sitemap Management',               'slug' => 'wmc/get-sitemap-urls · ping-search-engines · exclude-from-sitemap', 'desc' => 'List all sitemap URLs, ping Google & Bing with sitemap, include or exclude specific posts from the XML sitemap.',                   'badge' => 'write', 'key' => array( 'seo_adv', 'sitemap' ) ),
					array( 'label' => 'Canonical URL & Redirects',        'slug' => 'wmc/set-canonical-url · manage-redirects',                    'desc' => 'Set or clear canonical URL for any post/page, and manage 301/302 redirects (add, list, delete).',                                           'badge' => 'write', 'key' => array( 'seo_adv', 'canonical' ) ),
					array( 'label' => 'Focus Keywords (Bulk)',             'slug' => 'wmc/set-focus-keyword · bulk-set-focus-keywords',             'desc' => 'Set focus/target keyword for single or multiple posts at once. Works with Rank Math, Yoast, AIOSEO.',                                      'badge' => 'write', 'key' => array( 'seo_adv', 'keywords' ) ),
					array( 'label' => 'Robots (noindex / nofollow)',       'slug' => 'wmc/set-post-robots · bulk-set-robots',                       'desc' => 'Set noindex, nofollow, noarchive directives for single or multiple posts/pages at once.',                                                   'badge' => 'write', 'key' => array( 'seo_adv', 'robots' ) ),
					array( 'label' => 'SEO Reports & Audit',              'slug' => 'wmc/seo-overview-report · posts-missing-seo',                  'desc' => 'Full site SEO status report (good/needs improvement/poor) and list of posts missing SEO title, description, or keyword.',                 'badge' => 'read',  'key' => array( 'seo_adv', 'reports' ) ),
				),
			),
			array(
				'id'    => 'permalinks',
				'title' => 'Permalinks & Slugs',
				'icon'  => '🔗',
				'abilities' => array(
					array( 'label' => 'Get Permalink Structure / Post Slug / Category Slug / Check Availability', 'slug' => 'wmc/get-permalink-structure · get-post-slug · get-category-slug · check-slug-availability', 'desc' => 'Read current site permalink structure, get the slug of any post/page, get category/tag slug, and check if a slug is already in use.', 'badge' => 'read', 'key' => array( 'permalinks', 'read' ) ),
					array( 'label' => 'Set Permalink Structure / Post Slug / Category Slug / Flush Rules',        'slug' => 'wmc/set-permalink-structure · set-post-slug · set-category-slug · flush-rewrite-rules',        'desc' => 'Change site-wide permalink structure (plain/postname/day/month/numeric/custom), update any post or category slug, and flush rewrite rules.', 'badge' => 'write', 'key' => array( 'permalinks', 'write' ) ),
				),
			),
		);

		// Modules such as Rank Math and WPBakery add their own groups here.
		return apply_filters( 'wmc_settings_sections', $sections );
	}

	/**
	 * A saved value wins. Toggles added after the last save use their own default,
	 * so dangerous tools stay off on upgrade.
	 */
	public static function is_ability_enabled( $resource, $operation ) {
		$config = get_option( 'wmc_abilities_config', array() );
		if ( ! is_array( $config ) ) {
			$config = array();
		}
		if ( isset( $config[ $resource ][ $operation ] ) ) {
			return (bool) $config[ $resource ][ $operation ];
		}

		$default = null;
		foreach ( self::get_sections() as $section ) {
			foreach ( $section['abilities'] as $ab ) {
				if ( $ab['key'][0] === $resource && $ab['key'][1] === $operation && isset( $ab['default'] ) ) {
					$default = (bool) $ab['default'];
				}
			}
		}
		if ( null !== $default ) {
			return $default;
		}

		// Older saves only stored ticked boxes, so a missing key there means "off".
		return empty( $config ) || isset( $config['_schema'] );
	}

	public static function get_default_config() {
		return array(
			'posts'       => array( 'read' => 1, 'create' => 1, 'update' => 1, 'delete' => 1 ),
			'pages'       => array( 'read' => 1, 'create' => 1, 'update' => 1, 'delete' => 1 ),
			'categories'  => array( 'read' => 1, 'write' => 1 ),
			'tags'        => array( 'read' => 1, 'write' => 1 ),
			'media'       => array( 'read' => 1, 'write' => 1 ),
			'comments'    => array( 'read' => 1, 'moderate' => 1, 'delete' => 1 ),
			'users'       => array( 'read' => 1, 'write' => 1 ),
			'settings'    => array( 'read' => 1, 'write' => 1 ),
			'menus'       => array( 'read' => 1, 'write' => 1 ),
			'widgets'     => array( 'read' => 1, 'write' => 1 ),
			'themes'      => array( 'read' => 1, 'write' => 1 ),
			'seo'         => array( 'read' => 1, 'write' => 1 ),
			'plugins'     => array( 'read' => 1, 'write' => 1 ),
			'roles'       => array( 'read' => 1, 'write' => 1 ),
			'woocommerce' => array( 'read' => 1, 'write' => 1 ),
			'system'      => array( 'read' => 1, 'write' => 1 ),
			'seo_adv'     => array( 'meta' => 1, 'term_meta' => 1, 'social' => 1, 'schema' => 1, 'sitemap' => 1, 'canonical' => 1, 'keywords' => 1, 'robots' => 1, 'reports' => 1 ),
			'permalinks'  => array( 'read' => 1, 'write' => 1 ),
		);
	}
}

WMC_Settings::init();
