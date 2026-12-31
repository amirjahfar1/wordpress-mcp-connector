<?php
/**
 * Site settings by name, and single keys inside the options of plugins and themes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_WP_Settings {

	/** Options that lock people out, run code or have a tool of their own. */
	const BLOCKED = '#^(siteurl|home|active_plugins|template|stylesheet|current_theme|cron|rewrite_rules|db_version|initial_db_version|admin_email|new_admin_email|users_can_register|default_role|permalink_structure|category_base|tag_base|recovery_mode.*|auth_key|auth_salt|logged_in_key|logged_in_salt|nonce_key|nonce_salt|secure_auth_key|secure_auth_salt|secret_key|uninstall_plugins|recently_.*|wmc_.*|.*user_roles|_transient_.*|_site_transient_.*|sidebars_widgets|adminhash|elementor_mcp_.*)$#i';

	public static function init() {
		WMC_Tool::module(
			array(
				'id'      => 'wp_settings',
				'title'   => 'Site Settings and Options',
				'icon'    => '⚙️',
				'toggles' => array(
					'read'    => array( 'label' => 'Read Settings and Options', 'desc' => 'All settings screens, and options of plugins and themes. Keys and passwords are hidden.', 'badge' => 'read' ),
					'write'   => array( 'label' => 'Change Site Settings', 'desc' => 'General, Reading, Writing, Discussion, Media and Permalinks, home page, logo and icon. Can be undone.', 'badge' => 'write' ),
					'options' => array( 'label' => 'Change Plugin and Theme Options', 'desc' => 'Change single keys inside an existing option. Can be undone.', 'badge' => 'danger' ),
				),
				'prompt'  => 'Everything on the Settings screens, including home page (show_on_front, page_on_front), site_logo and site_icon, is wmc/get-settings and wmc/update-settings. For options of plugins and themes that have no tool of their own: find the name with wmc/get-option search, look inside with wmc/get-option option_name, change one key with wmc/patch-option (dry_run first). Never replace a whole option.',
			)
		);
		add_action( 'wmc_register_tools', array( self::class, 'register' ) );
	}

	public static function can() {
		return current_user_can( 'manage_options' );
	}

	public static function register() {
		WMC_Tool::register(
			'wmc/get-settings',
			array(
				'label'       => 'Get Settings',
				'description' => 'The settings of WordPress\'s own Settings screens, grouped: general, writing, reading, discussion, media, permalinks, identity (logo, icon). Names can be used in wmc/update-settings.',
				'properties'  => array( 'group' => array( 'type' => 'string', 'enum' => array( 'all', 'general', 'writing', 'reading', 'discussion', 'media', 'permalinks', 'identity' ), 'default' => 'all' ) ),
				'readonly'    => true,
				'toggle'      => array( 'wp_settings', 'read' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'get' ),
			)
		);
		WMC_Tool::register(
			'wmc/update-settings',
			array(
				'label'       => 'Update Settings',
				'description' => 'Change one or more site settings, for example {"blogname":"New name","page_on_front":12,"show_on_front":"page"}. All values are checked first; if one is wrong nothing is saved. See names with wmc/get-settings. Changing permalinks changes the address of existing pages.',
				'properties'  => array(
					'settings' => array( 'type' => 'object', 'description' => 'Setting name => new value.', 'minProperties' => 1 ),
					'dry_run'  => array( 'type' => 'boolean', 'default' => false, 'description' => 'Only check and show old and new values.' ),
				),
				'required'    => array( 'settings' ),
				'toggle'      => array( 'wp_settings', 'write' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'update' ),
			)
		);
		WMC_Tool::register(
			'wmc/get-option',
			array(
				'label'       => 'Get Option',
				'description' => 'Read one option of WordPress, a plugin or a theme as structured data, or only one place inside it. With search instead of option_name: find option names. Keys and passwords are hidden.',
				'properties'  => array(
					'option_name' => array( 'type' => 'string', 'minLength' => 1 ),
					'path'        => self::path_schema(),
					'search'      => array( 'type' => 'string', 'minLength' => 2, 'description' => 'Part of an option name, for example the name of the plugin.' ),
				),
				'readonly'    => true,
				'toggle'      => array( 'wp_settings', 'read' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'get_option' ),
			)
		);
		WMC_Tool::register(
			'wmc/patch-option',
			array(
				'label'       => 'Patch Option',
				'description' => 'Change, add or remove single keys inside an existing option of a plugin or theme and leave the rest untouched. A plain (not array) option is changed with an empty path. Use dry_run first.',
				'properties'  => array(
					'option_name' => array( 'type' => 'string', 'minLength' => 1 ),
					'changes'     => array(
						'type'     => 'array',
						'minItems' => 1,
						'maxItems' => 50,
						'items'    => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'properties'           => array(
								'path'   => self::path_schema(),
								'value'  => array( 'type' => array( 'string', 'number', 'integer', 'boolean', 'array', 'object', 'null' ), 'description' => 'New value.' ),
								'remove' => array( 'type' => 'boolean', 'default' => false, 'description' => 'Remove this key instead.' ),
							),
							'required'             => array( 'path' ),
						),
					),
					'dry_run'     => array( 'type' => 'boolean', 'default' => false ),
				),
				'required'    => array( 'option_name', 'changes' ),
				'toggle'      => array( 'wp_settings', 'options' ),
				'permission'  => function () {
					return current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' );
				},
				'execute'     => array( self::class, 'patch_option' ),
			)
		);
	}

	private static function path_schema() {
		return array(
			'type'        => array( 'string', 'array' ),
			'items'       => array( 'type' => array( 'string', 'integer' ) ),
			'description' => 'Place inside the option: "header.colors.text", or ["header","colors","text"] when a key contains a dot. End with "[]" to append to a list.',
		);
	}

	// ------------------------------------------------------------------
	//  Settings screens
	// ------------------------------------------------------------------

	/** name => array( group, kind, extra ) */
	private static function fields() {
		return array(
			'blogname'                    => array( 'general', 'text' ),
			'blogdescription'             => array( 'general', 'text' ),
			'admin_email'                 => array( 'general', 'email' ),
			'users_can_register'          => array( 'general', 'bool' ),
			'default_role'                => array( 'general', 'role' ),
			'language'                    => array( 'general', 'language' ),
			'timezone'                    => array( 'general', 'timezone' ),
			'date_format'                 => array( 'general', 'text' ),
			'time_format'                 => array( 'general', 'text' ),
			'start_of_week'               => array( 'general', 'int', 0, 6 ),
			'default_category'            => array( 'writing', 'category' ),
			'default_post_format'         => array( 'writing', 'format' ),
			'show_on_front'               => array( 'reading', 'choice', array( 'posts', 'page' ) ),
			'page_on_front'               => array( 'reading', 'page' ),
			'page_for_posts'              => array( 'reading', 'page' ),
			'posts_per_page'              => array( 'reading', 'int', 1, 200 ),
			'posts_per_rss'               => array( 'reading', 'int', 1, 200 ),
			'rss_use_excerpt'             => array( 'reading', 'bool' ),
			'blog_public'                 => array( 'reading', 'bool' ),
			'wp_page_for_privacy_policy'  => array( 'reading', 'page' ),
			'default_pingback_flag'       => array( 'discussion', 'bool' ),
			'default_ping_status'         => array( 'discussion', 'choice', array( 'open', 'closed' ) ),
			'default_comment_status'      => array( 'discussion', 'choice', array( 'open', 'closed' ) ),
			'require_name_email'          => array( 'discussion', 'bool' ),
			'comment_registration'        => array( 'discussion', 'bool' ),
			'close_comments_for_old_posts' => array( 'discussion', 'bool' ),
			'close_comments_days_old'     => array( 'discussion', 'int', 0, 36500 ),
			'show_comments_cookies_opt_in' => array( 'discussion', 'bool' ),
			'thread_comments'             => array( 'discussion', 'bool' ),
			'thread_comments_depth'       => array( 'discussion', 'int', 1, 10 ),
			'page_comments'               => array( 'discussion', 'bool' ),
			'comments_per_page'           => array( 'discussion', 'int', 1, 1000 ),
			'default_comments_page'       => array( 'discussion', 'choice', array( 'newest', 'oldest' ) ),
			'comment_order'               => array( 'discussion', 'choice', array( 'asc', 'desc' ) ),
			'comments_notify'             => array( 'discussion', 'bool' ),
			'moderation_notify'           => array( 'discussion', 'bool' ),
			'comment_moderation'          => array( 'discussion', 'bool' ),
			'comment_previously_approved' => array( 'discussion', 'bool' ),
			'comment_max_links'           => array( 'discussion', 'int', 0, 1000 ),
			'moderation_keys'             => array( 'discussion', 'lines' ),
			'disallowed_keys'             => array( 'discussion', 'lines' ),
			'show_avatars'                => array( 'discussion', 'bool' ),
			'avatar_rating'               => array( 'discussion', 'choice', array( 'G', 'PG', 'R', 'X' ) ),
			'avatar_default'              => array( 'discussion', 'choice', array( 'mystery', 'blank', 'gravatar_default', 'identicon', 'wavatar', 'monsterid', 'retro', 'robohash', 'initials', 'color' ) ),
			'thumbnail_size_w'            => array( 'media', 'int', 0, 10000 ),
			'thumbnail_size_h'            => array( 'media', 'int', 0, 10000 ),
			'thumbnail_crop'              => array( 'media', 'bool' ),
			'medium_size_w'               => array( 'media', 'int', 0, 10000 ),
			'medium_size_h'               => array( 'media', 'int', 0, 10000 ),
			'large_size_w'                => array( 'media', 'int', 0, 10000 ),
			'large_size_h'                => array( 'media', 'int', 0, 10000 ),
			'uploads_use_yearmonth_folders' => array( 'media', 'bool' ),
			'permalink_structure'         => array( 'permalinks', 'permalink' ),
			'category_base'               => array( 'permalinks', 'base' ),
			'tag_base'                    => array( 'permalinks', 'base' ),
			'site_logo'                   => array( 'identity', 'image' ),
			'site_icon'                   => array( 'identity', 'image' ),
		);
	}

	private static function read( $name ) {
		$fields = self::fields();
		switch ( $name ) {
			case 'language':
				$value = get_option( 'WPLANG' );
				return $value ? $value : 'en_US';
			case 'timezone':
				return wp_timezone_string();
			case 'site_logo':
				return (int) get_theme_mod( 'custom_logo' );
		}
		$value = get_option( $name );
		switch ( $fields[ $name ][1] ) {
			case 'bool':
				return (bool) $value;
			case 'int':
			case 'page':
			case 'category':
			case 'image':
				return (int) $value;
			case 'text':
				return html_entity_decode( (string) $value, ENT_QUOTES, 'UTF-8' );
		}
		return (string) $value;
	}

	public static function get( array $input ) {
		$group = $input['group'] ?? 'all';
		$out   = array();
		foreach ( self::fields() as $name => $field ) {
			if ( 'all' === $group || $group === $field[0] ) {
				$out[ $field[0] ][ $name ] = self::read( $name );
			}
		}
		if ( isset( $out['general'] ) ) {
			$out['general'] += array( 'site_address (read only)' => home_url(), 'wordpress_address (read only)' => site_url() );
		}
		foreach ( array( 'page_on_front', 'page_for_posts' ) as $name ) {
			if ( ! empty( $out['reading'][ $name ] ) ) {
				$out['reading'][ $name . '_title' ] = get_the_title( $out['reading'][ $name ] );
			}
		}
		foreach ( array( 'site_logo', 'site_icon' ) as $name ) {
			if ( ! empty( $out['identity'][ $name ] ) ) {
				$out['identity'][ $name . '_url' ] = wp_get_attachment_url( $out['identity'][ $name ] );
			}
		}
		return $out;
	}

	/** The value in the form it is stored, or WP_Error. */
	private static function check( $name, $value, array $all ) {
		$field = self::fields()[ $name ];
		$bad   = function ( $text, $next = '' ) use ( $name ) {
			return WMC_Tool::error( 'wmc_bad_value', $name . ': ' . $text . ' Nothing was saved.', $next );
		};
		if ( is_array( $value ) || null === $value ) {
			return $bad( 'one simple value is expected.' );
		}
		switch ( $field[1] ) {
			case 'bool':
				if ( is_bool( $value ) || in_array( $value, array( 0, 1, '0', '1' ), true ) ) {
					return $value ? '1' : '0';
				}
				return $bad( 'send true or false.' );
			case 'int':
				if ( ! is_numeric( $value ) || (int) $value != $value || $value < $field[2] || $value > $field[3] ) { // phpcs:ignore Universal.Operators.StrictComparisons
					return $bad( 'send a whole number from ' . $field[2] . ' to ' . $field[3] . '.' );
				}
				return (string) (int) $value;
			case 'choice':
				return in_array( $value, $field[2], true ) ? $value : $bad( 'use one of ' . implode( ', ', $field[2] ) . '.' );
			case 'email':
				return is_email( $value ) ? $value : $bad( 'this is not an email address.' );
			case 'role':
				require_once ABSPATH . 'wp-admin/includes/user.php';
				$role = get_role( (string) $value );
				if ( ! $role || ! isset( get_editable_roles()[ $value ] ) ) {
					return $bad( 'there is no role "' . $value . '".', 'use wmc/get-roles.' );
				}
				foreach ( array( 'manage_options', 'edit_users', 'promote_users', 'activate_plugins', 'edit_others_posts', 'unfiltered_html' ) as $cap ) {
					if ( $role->has_cap( $cap ) ) {
						return $bad( 'everybody who registers would get the powerful role "' . $value . '".', 'use subscriber or customer.' );
					}
				}
				return $value;
			case 'language':
				if ( in_array( $value, array( 'en_US', '' ), true ) ) {
					return '';
				}
				return in_array( $value, get_available_languages(), true ) ? $value : $bad( 'the language "' . $value . '" is not installed.', 'installed: ' . implode( ', ', array_merge( array( 'en_US' ), get_available_languages() ) ) . '. Others are added under Settings > General in WordPress admin.' );
			case 'timezone':
				if ( in_array( $value, timezone_identifiers_list( DateTimeZone::ALL_WITH_BC ), true ) ) {
					return $value;
				}
				if ( preg_match( '#^(?:UTC)?([+-])(\d{1,2})(?::?([03]0|45|15))?$#', (string) $value, $m ) && (int) $m[2] <= 14 ) {
					return 'offset:' . ( '-' === $m[1] ? -1 : 1 ) * ( (int) $m[2] + (int) ( $m[3] ?? 0 ) / 60 );
				}
				return $bad( '"' . $value . '" is not a time zone.', 'use a city such as Asia/Karachi, or an offset such as +05:00.' );
			case 'category':
				return is_numeric( $value ) && term_exists( (int) $value, 'category' ) ? (string) (int) $value : $bad( 'there is no category ' . $value . '.', 'use wmc/get-terms taxonomy=category.' );
			case 'format':
				return 'standard' === $value || '0' === (string) $value || isset( get_post_format_strings()[ $value ] ) ? ( 'standard' === $value ? '0' : (string) $value ) : $bad( 'unknown post format.' );
			case 'page':
				if ( ! $value ) {
					return '0';
				}
				$page = is_numeric( $value ) ? get_post( (int) $value ) : null;
				if ( ! $page || 'page' !== $page->post_type || 'publish' !== $page->post_status ) {
					return $bad( $value . ' is not a published page.', 'find or publish the page first (wmc/query-posts post_type=page).' );
				}
				return (string) $page->ID;
			case 'image':
				if ( ! $value ) {
					return '0';
				}
				return is_numeric( $value ) && wp_attachment_is_image( (int) $value ) ? (string) (int) $value : $bad( $value . ' is not an image in the media library.', 'upload it with wmc/create-media and use its id.' );
			case 'permalink':
				if ( '' === $value ) {
					return '';
				}
				if ( ! preg_match( '#%(postname|post_id)%#', $value ) || preg_match( '#[^\w/%.-]#', $value ) ) {
					return $bad( 'the structure must contain %postname% or %post_id%, and only letters, numbers and slashes besides.', 'usual choice: /%postname%/' );
				}
				return '/' . ltrim( $value, '/' );
			case 'base':
				return preg_match( '#^[\w/-]*$#', $value ) ? trim( $value, '/' ) : $bad( 'use letters, numbers and dashes.' );
			case 'lines':
				return (string) $value;
		}
		return (string) $value;
	}

	public static function update( array $input ) {
		$fields = self::fields();
		$new    = array();
		foreach ( $input['settings'] as $name => $value ) {
			if ( ! isset( $fields[ $name ] ) ) {
				$hint = in_array( $name, array( 'siteurl', 'home' ), true )
					? 'changing the site address needs a move of the site; ask the site owner.'
					: 'see the names with wmc/get-settings. Options of plugins and themes are changed with wmc/patch-option.';
				return WMC_Tool::error( 'wmc_unknown_setting', 'There is no setting "' . $name . '" here. Nothing was saved.', $hint );
			}
			$checked = self::check( $name, $value, $input['settings'] );
			if ( is_wp_error( $checked ) ) {
				return $checked;
			}
			$new[ $name ] = $checked;
		}

		// The home page settings only make sense together.
		$front = $new['show_on_front'] ?? get_option( 'show_on_front' );
		$home  = (int) ( $new['page_on_front'] ?? get_option( 'page_on_front' ) );
		$blog  = (int) ( $new['page_for_posts'] ?? get_option( 'page_for_posts' ) );
		$notes = array();
		if ( array_intersect_key( $new, array_flip( array( 'show_on_front', 'page_on_front', 'page_for_posts' ) ) ) ) {
			if ( $home && $home === $blog ) {
				return WMC_Tool::error( 'wmc_same_page', 'The home page and the blog page cannot be the same page. Nothing was saved.' );
			}
			if ( 'page' === $front && ! $home ) {
				return WMC_Tool::error( 'wmc_no_home_page', 'show_on_front "page" needs page_on_front. Nothing was saved.', 'send both together.' );
			}
			if ( 'page' !== $front && ! empty( $new['page_on_front'] ) ) {
				$notes[] = 'The home page still shows the latest posts: page_on_front works only with show_on_front "page".';
			}
		}
		if ( ! empty( $new['site_logo'] ) && ! current_theme_supports( 'custom-logo' ) ) {
			$notes[] = 'The active theme does not announce support for a logo; it may not show it. A page builder header has its own logo setting.';
		}
		if ( ! empty( $new['site_icon'] ) ) {
			$meta = wp_get_attachment_metadata( (int) $new['site_icon'] );
			if ( min( (int) ( $meta['width'] ?? 0 ), (int) ( $meta['height'] ?? 0 ) ) < 512 || ( $meta['width'] ?? 0 ) !== ( $meta['height'] ?? 0 ) ) {
				$notes[] = 'A site icon should be square and at least 512 x 512 pixels.';
			}
		}
		if ( isset( $new['blog_public'] ) && '0' === $new['blog_public'] ) {
			$notes[] = 'Search engines are now asked not to list this site.';
		}
		if ( array_intersect_key( $new, array_flip( array( 'permalink_structure', 'category_base', 'tag_base' ) ) ) ) {
			$notes[] = 'Addresses of existing pages change. Check the site and add redirects for important old addresses.';
		}

		$before = array();
		foreach ( array_keys( $new ) as $name ) {
			$before[ $name ] = self::read( $name );
		}
		if ( ! empty( $input['dry_run'] ) ) {
			$rows = array();
			foreach ( $new as $name => $value ) {
				$rows[] = array( 'name' => $name, 'before' => $before[ $name ], 'after' => 'bool' === $fields[ $name ][1] ? '1' === $value : str_replace( 'offset:', 'UTC ', $value ) );
			}
			return array( 'dry_run' => true, 'settings' => $rows, 'notes' => $notes );
		}

		$flush = false;
		foreach ( $new as $name => $value ) {
			$flush = self::write( $name, $value ) || $flush;
		}
		if ( $flush ) {
			WMC_Site::refresh_permalinks();
		}
		$rows = array();
		foreach ( $new as $name => $value ) {
			$now    = self::read( $name );
			$rows[] = array( 'name' => $name, 'before' => $before[ $name ], 'after' => $now, 'changed' => $now !== $before[ $name ] );
		}
		return array( 'settings' => $rows, 'notes' => $notes );
	}

	/** Returns true when rewrite rules must be rebuilt. */
	private static function write( $name, $value ) {
		global $wp_rewrite;
		switch ( $name ) {
			case 'language':
				update_option( 'WPLANG', $value );
				return false;
			case 'timezone':
				if ( 0 === strpos( $value, 'offset:' ) ) {
					update_option( 'gmt_offset', substr( $value, 7 ) );
					update_option( 'timezone_string', '' );
				} else {
					update_option( 'timezone_string', $value );
				}
				return false;
			case 'site_logo':
				$value ? set_theme_mod( 'custom_logo', (int) $value ) : remove_theme_mod( 'custom_logo' );
				return false;
			case 'permalink_structure':
				$wp_rewrite->set_permalink_structure( $value );
				return true;
			case 'category_base':
				$wp_rewrite->set_category_base( $value );
				return true;
			case 'tag_base':
				$wp_rewrite->set_tag_base( $value );
				return true;
		}
		update_option( $name, $value );
		return false;
	}

	// ------------------------------------------------------------------
	//  Options of plugins and themes
	// ------------------------------------------------------------------

	private static function path( $path ) {
		if ( is_array( $path ) ) {
			return array_map( 'strval', $path );
		}
		return '' === (string) $path ? array() : explode( '.', (string) $path );
	}

	private static function stored( $name ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name = %s", $name ) );
		// MySQL finds "Default_Role " too, which would slip past the list of protected names.
		return $row && $row->option_name === $name ? $row : null;
	}

	private static function not_there( $name ) {
		global $wpdb;
		$like = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name NOT LIKE %s ORDER BY LENGTH(option_name) LIMIT 8", '%' . $wpdb->esc_like( $name ) . '%', $wpdb->esc_like( '_' ) . '%transient%' ) );
		return WMC_Tool::error( 'wmc_not_found', 'There is no option "' . $name . '".', $like ? 'similar names: ' . implode( ', ', $like ) . '.' : 'search with wmc/get-option search.' );
	}

	private static function keys_hint( $value ) {
		if ( ! is_array( $value ) ) {
			return 'the value there is not an array.';
		}
		return 'keys there: ' . ( $value ? mb_substr( implode( ', ', array_keys( $value ) ), 0, 500 ) : '(none)' ) . '.';
	}

	public static function get_option( array $input ) {
		if ( isset( $input['option_name'] ) === isset( $input['search'] ) ) {
			return WMC_Tool::error( 'wmc_bad_target', 'Give either option_name or search.' );
		}
		if ( isset( $input['search'] ) ) {
			global $wpdb;
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, LENGTH(option_value) AS bytes, LEFT(option_value, 2) AS start FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s ORDER BY option_name LIMIT 101", '%' . $wpdb->esc_like( $input['search'] ) . '%', $wpdb->esc_like( '_transient_' ) . '%', $wpdb->esc_like( '_site_transient_' ) . '%' ) );
			$out  = array();
			foreach ( array_slice( $rows, 0, 100 ) as $row ) {
				$out[] = array( 'option_name' => $row->option_name, 'size' => (int) $row->bytes, 'holds' => 'a:' === $row->start ? 'array' : ( 'O:' === $row->start ? 'object' : 'single value' ) );
			}
			return array( 'count' => count( $out ), 'more' => count( $rows ) > 100, 'options' => $out );
		}
		$name = $input['option_name'];
		$row  = self::stored( $name );
		if ( ! $row ) {
			return self::not_there( $name );
		}
		$path  = self::path( $input['path'] ?? '' );
		$value = maybe_unserialize( $row->option_value );
		$value = is_object( $value ) ? (array) $value : $value;
		$hide  = WMC_Log::is_secret( $name );
		foreach ( $path as $i => $key ) {
			if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
				return WMC_Tool::error( 'wmc_not_found', 'There is nothing at "' . implode( '.', array_slice( $path, 0, $i + 1 ) ) . '" in ' . $name . '.', self::keys_hint( $value ) );
			}
			$value = $value[ $key ];
			$hide  = $hide || WMC_Log::is_secret( $key );
		}
		if ( $hide && ! is_bool( $value ) && ! empty( $value ) ) {
			$value = WMC_Site::HIDDEN;
		}
		$value = WMC_Site::mask( $value );
		$out   = array(
			'option_name' => $row->option_name,
			'path'        => implode( '.', $path ),
			'type'        => is_array( $value ) ? 'array' : gettype( $value ),
			'size'        => strlen( $row->option_value ),
			'autoload'    => in_array( $row->autoload, array( 'yes', 'on', 'auto', 'auto-on' ), true ),
		);
		$json = (string) wp_json_encode( $value );
		if ( strlen( $json ) > 60000 ) {
			return $out + array( 'too_long' => true, 'keys' => is_array( $value ) ? array_slice( array_keys( $value ), 0, 300 ) : null, 'next_step' => 'Read one part with path.' );
		}
		return $out + array( 'value' => $value );
	}

	private static function has_object( $value ) {
		if ( is_object( $value ) ) {
			return true;
		}
		foreach ( is_array( $value ) ? $value : array() as $item ) {
			if ( self::has_object( $item ) ) {
				return true;
			}
		}
		return false;
	}

	/** Keep the type plugins expect: "1" stays text, "yes" is not turned into true. */
	private static function same_type( $old, $new, $where ) {
		if ( null === $old || gettype( $old ) === gettype( $new ) ) {
			return $new;
		}
		if ( is_array( $old ) !== is_array( $new ) ) {
			return WMC_Tool::error( 'wmc_wrong_type', $where . ' holds ' . ( is_array( $old ) ? 'an array' : 'a single value' ) . '; the new value is ' . ( is_array( $new ) ? 'an array' : 'a single value' ) . '. Nothing was saved.', is_array( $old ) ? 'go one level deeper in path.' : '' );
		}
		if ( is_string( $old ) ) {
			if ( is_bool( $new ) ) {
				if ( in_array( strtolower( $old ), array( 'yes', 'no', 'on', 'off', 'true', 'false' ), true ) ) {
					return WMC_Tool::error( 'wmc_wrong_type', $where . ' holds the text "' . $old . '". Nothing was saved.', 'send text in the same style.' );
				}
				return $new ? '1' : ( '0' === $old ? '0' : '' );
			}
			return null === $new ? '' : (string) $new;
		}
		if ( is_int( $old ) && is_numeric( $new ) && (int) $new == $new ) { // phpcs:ignore Universal.Operators.StrictComparisons
			return (int) $new;
		}
		if ( is_float( $old ) && is_numeric( $new ) || is_int( $old ) && is_numeric( $new ) ) {
			return (float) $new;
		}
		if ( is_bool( $old ) && in_array( $new, array( 0, 1, '0', '1', '' ), true ) ) {
			return (bool) $new;
		}
		return WMC_Tool::error( 'wmc_wrong_type', $where . ' holds a value of type ' . gettype( $old ) . ', the new value is ' . gettype( $new ) . '. Nothing was saved.' );
	}

	public static function patch_option( array $input ) {
		$name = $input['option_name'];
		if ( preg_match( self::BLOCKED, $name ) || WMC_History::ignores_option( $name ) ) {
			return WMC_Tool::error( 'wmc_protected', 'The option "' . $name . '" is protected.', isset( self::fields()[ $name ] ) ? 'use wmc/update-settings.' : 'use the tool made for it, or ask the site owner.' );
		}
		$row = self::stored( $name );
		if ( ! $row ) {
			return self::not_there( $name );
		}
		$old = maybe_unserialize( $row->option_value );
		if ( self::has_object( $old ) ) {
			return WMC_Tool::error( 'wmc_has_objects', 'This option holds PHP objects, which cannot be changed safely from outside.', 'change it on the settings page of the plugin.' );
		}

		$new    = $old;
		$report = array();
		foreach ( $input['changes'] as $change ) {
			$path   = self::path( $change['path'] );
			$where  = $path ? $name . ' > ' . implode( '.', $path ) : $name;
			$remove = ! empty( $change['remove'] );
			if ( ! $remove && ! array_key_exists( 'value', $change ) ) {
				return WMC_Tool::error( 'wmc_missing_value', $where . ': send value, or remove=true. Nothing was saved.' );
			}
			$value = $change['value'] ?? null;
			if ( ! $path ) {
				if ( is_array( $new ) || $remove ) {
					return WMC_Tool::error( 'wmc_missing_path', $name . ' holds many settings; replacing or removing all of it is not possible here. Nothing was saved.', 'give a path. ' . ucfirst( self::keys_hint( $new ) ) );
				}
				$value = self::same_type( $new, $value, $where );
				if ( is_wp_error( $value ) ) {
					return $value;
				}
				$report[] = array( 'path' => '', 'before' => $new, 'after' => $value );
				$new      = $value;
				continue;
			}

			$last = array_pop( $path );
			$spot = &$new;
			foreach ( $path as $i => $key ) {
				if ( ! is_array( $spot ) || ! array_key_exists( $key, $spot ) ) {
					return WMC_Tool::error( 'wmc_not_found', 'There is nothing at "' . implode( '.', array_slice( $path, 0, $i + 1 ) ) . '" in ' . $name . '. Nothing was saved.', self::keys_hint( $spot ) );
				}
				$spot = &$spot[ $key ];
			}
			if ( '[]' === substr( $last, -2 ) && '[]' !== $last ) { // "list[]" and "list.[]" mean the same.
				$key = substr( $last, 0, -2 );
				if ( ! is_array( $spot ) || ! isset( $spot[ $key ] ) ) {
					return WMC_Tool::error( 'wmc_not_found', 'There is no list "' . $key . '" there. Nothing was saved.', self::keys_hint( $spot ) );
				}
				$spot = &$spot[ $key ];
				$last = '[]';
			}
			if ( ! is_array( $spot ) ) {
				return WMC_Tool::error( 'wmc_not_found', $where . ': the value above it is not an array. Nothing was saved.' );
			}
			$exists = '[]' !== $last && array_key_exists( $last, $spot );
			$before = $exists ? $spot[ $last ] : null;
			if ( $remove ) {
				if ( ! $exists ) {
					return WMC_Tool::error( 'wmc_not_found', $where . ' does not exist. Nothing was saved.', self::keys_hint( $spot ) );
				}
				$list = array_keys( $spot ) === range( 0, count( $spot ) - 1 );
				unset( $spot[ $last ] );
				if ( $list ) {
					$spot = array_values( $spot );
				}
				$report[] = array( 'path' => implode( '.', self::path( $change['path'] ) ), 'before' => self::shown( $last, $before ), 'removed' => true );
			} else {
				$value = $exists ? self::same_type( $before, $value, $where ) : $value;
				if ( is_wp_error( $value ) ) {
					return $value;
				}
				if ( '[]' === $last ) {
					$spot[] = $value;
				} else {
					$spot[ $last ] = $value;
				}
				$report[] = array( 'path' => implode( '.', self::path( $change['path'] ) ), 'before' => self::shown( $last, $before ), 'after' => self::shown( $last, $value ), 'new_key' => ! $exists );
			}
			unset( $spot );
		}

		$out = array( 'option_name' => $name, 'changes' => $report );
		if ( ! empty( $input['dry_run'] ) ) {
			return array( 'dry_run' => true ) + $out;
		}
		if ( $new === $old ) {
			return $out + array( 'changed' => false );
		}
		update_option( $name, $new );
		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		WMC_Theme_Options::announce( $name );
		$stored = self::stored( $name );
		$now    = $stored ? maybe_unserialize( $stored->option_value ) : null;
		$out   += array( 'changed' => $now !== $old );
		if ( $now !== $new && maybe_serialize( $new ) !== ( $stored->option_value ?? '' ) ) {
			$out['warning'] = 'The plugin that owns this option adjusted the value while saving. Read it with wmc/get-option.';
		}
		return $out;
	}

	private static function shown( $key, $value ) {
		if ( WMC_Log::is_secret( $key ) && ! is_bool( $value ) && ! empty( $value ) ) {
			return WMC_Site::HIDDEN;
		}
		return WMC_Site::mask( $value );
	}
}

WMC_WP_Settings::init();
