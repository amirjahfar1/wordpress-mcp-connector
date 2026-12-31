<?php
/**
 * The active theme, whatever it is: how it is built, its options, its demo import, a child theme,
 * and what was learned about it.
 *
 * Everything is read from the running site. Only the option frameworks are known here, not themes:
 * see includes/theme/. What code cannot find out (which layout the owner likes, a setting that
 * misleads) is kept as short notes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once WMC_PLUGIN_DIR . 'includes/theme/class-wmc-theme-trace.php';
require_once WMC_PLUGIN_DIR . 'includes/theme/class-wmc-theme-options.php';
require_once WMC_PLUGIN_DIR . 'includes/theme/class-wmc-theme-demo.php';

class WMC_Theme {

	const NOTES = 'wmc_theme_notes';

	public static function init() {
		WMC_Tool::module(
			array(
				'id'      => 'theme',
				'title'   => 'Active Theme',
				'icon'    => '🖌️',
				'group'   => 'design',
				'toggles' => array(
					'read'  => array( 'label' => 'Read the Theme', 'desc' => 'How the theme and each page are built, theme options, widgets, demos and problems.', 'badge' => 'read' ),
					'edit'  => array( 'label' => 'Change Theme Options', 'desc' => 'Options of the theme and of single pages, checked before saving. Can be undone.', 'badge' => 'write' ),
					'notes' => array( 'label' => 'Remember Things About the Theme', 'desc' => 'Short notes the AI leaves for later sessions.', 'badge' => 'write' ),
					'child' => array( 'label' => 'Create a Child Theme', 'desc' => 'Makes a child theme for safe code changes. Switches to it only when asked.', 'badge' => 'write' ),
					'demo'  => array( 'label' => 'Import a Theme Demo', 'desc' => 'Adds the pages, menus and pictures of a demo and can replace theme settings. Asks for a backup on sites with content; cannot be undone as a whole.', 'badge' => 'danger' ),
				),
				'prompt'  => 'Start with wmc/get-guide active-theme: what this theme is made of. Before changing how a page looks, wmc/theme-inspect with its url: it names the header, footer and options that really apply there. theme-set-options reports whether the change shows. After learning something surprising about the theme, keep it with wmc/theme-save-note and tell the user.',
			)
		);
		add_action( 'wmc_register_tools', array( self::class, 'register' ) );
		add_filter( 'rest_post_dispatch', array( self::class, 'on_connection' ), 10, 3 );
		add_action( 'wmc_build_block_index', array( self::class, 'build_index' ) );
	}

	/** Runs in the background after an AI client called: saves the names of the theme's blocks. */
	public static function on_connection( $response, $server, $request ) {
		if ( 0 === strpos( $request->get_route(), '/mcp/' ) && current_user_can( 'edit_pages' ) && class_exists( '\Elementor\Plugin' )
			&& ! WMC_Elementor_Library::index() && ! get_transient( 'wmc_index_tried' ) ) {
			set_transient( 'wmc_index_tried', 1, 6 * HOUR_IN_SECONDS );
			wp_schedule_single_event( time(), 'wmc_build_block_index', array( get_current_user_id() ) );
		}
		return $response;
	}

	public static function build_index( $user_id = 0 ) {
		if ( class_exists( '\Elementor\Plugin' ) ) {
			wp_set_current_user( (int) $user_id ); // Some libraries answer only to someone who may edit.
			WMC_Elementor_Library::build_index();
		}
	}

	public static function register() {
		$edit    = function () {
			return current_user_can( 'edit_pages' );
		};
		$options = function () {
			return current_user_can( 'edit_theme_options' );
		};
		$tool    = function ( $name, $label, $description, $toggle, $permission, array $properties, array $required, $execute ) {
			WMC_Tool::register( 'wmc/theme-' . $name, array(
				'label'       => $label,
				'description' => $description,
				'properties'  => $properties,
				'required'    => $required,
				'readonly'    => 'read' === $toggle,
				'destructive' => 'demo' === $toggle,
				'toggle'      => array( 'theme', $toggle ),
				'permission'  => $permission,
				'execute'     => array( self::class, $execute ),
			) );
		};
		$store = array( 'type' => 'string', 'description' => 'Option store from theme-inspect. Default: the theme options.' );
		$page  = array( 'type' => 'integer', 'minimum' => 1, 'description' => 'For stores that hold the options of single pages.' );

		$tool( 'inspect', 'Inspect Theme', 'What the active theme is made of: child theme, option stores, header and footer, block libraries, widgets, demo import, required plugins, notes. With url or post_id: which template, header, footer and page options really apply on that page. part "problems" looks for faults: missing plugins, lost widgets, errors, demo pictures on foreign servers.', 'read', $edit, array(
			'part'    => array( 'type' => 'string', 'enum' => array( 'summary', 'widgets', 'demo', 'problems' ), 'default' => 'summary' ),
			'url'     => array( 'type' => 'string', 'description' => 'Address of a published page of this site.' ),
			'post_id' => array( 'type' => 'integer', 'minimum' => 1 ),
			'query'   => array( 'type' => 'string', 'description' => 'Filter for widgets or demos, e.g. "pricing".' ),
		), array(), 'inspect' );
		$tool( 'get-options', 'Get Theme Options', 'Theme options with label, type, choices, value and condition: colors, fonts, logo, header, footer, layout, buttons, whatever the theme offers. Works with Codestar, Redux and the Customizer. Without query or section: the sections.', 'read', $options, array(
			'store'   => $store,
			'section' => array( 'type' => 'string' ),
			'query'   => array( 'type' => 'string', 'description' => 'Part of an id, label or section, e.g. "logo".' ),
			'post_id' => $page,
			'page'    => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ),
		), array(), 'get_options' );
		$tool( 'set-options', 'Set Theme Options', 'Change theme options, such as colors, fonts, logo, header or footer settings. Names and values are checked, the theme rebuilds its styles, and the answer says whether the change shows on the page. Only what you send changes.', 'edit', $options, array(
			'store'         => $store,
			'values'        => array( 'type' => 'object', 'additionalProperties' => true, 'description' => 'Option id to value. Files as media library ID. For groups such as typography only the parts that change.' ),
			'post_id'       => $page,
			'expected_hash' => array( 'type' => 'string', 'description' => 'hash from theme-get-options; refuses when somebody changed the options since.' ),
			'check_url'     => array( 'type' => 'string', 'description' => 'Page to look at for the effect. Default: the front page, or the page of post_id.' ),
			'dry_run'       => array( 'type' => 'boolean', 'default' => false ),
		), array( 'values' ), 'set_options' );
		$tool( 'save-note', 'Save Theme Note', 'Remember one fact about this theme for later sessions: a setting that misleads, the layout the owner chose, a widget to avoid. One note per topic; a new one replaces it, empty text removes it. Not for passwords or tasks. Tell the user what was noted.', 'notes', $edit, array(
			'topic' => array( 'type' => 'string', 'minLength' => 2, 'maxLength' => 60, 'description' => 'For example "header" or "nextsaas_steps".' ),
			'text'  => array( 'type' => 'string', 'maxLength' => 400 ),
		), array( 'topic', 'text' ), 'save_note' );
		$tool( 'create-child', 'Create Child Theme', 'Make a child theme of the active theme, so code changes survive updates. Finds out first what would break (styles the theme writes into one folder and loads from another) and tries the child without switching. Copies menus and Customizer settings. Without activate it is only created.', 'child', function () {
			return current_user_can( 'switch_themes' ) && current_user_can( 'edit_themes' );
		}, array(
			'activate' => array( 'type' => 'boolean', 'default' => false, 'description' => 'Switch the site to it. Changes the live site: ask the user first.' ),
			'dry_run'  => array( 'type' => 'boolean', 'default' => false ),
		), array(), 'create_child' );
		$tool( 'demo', 'Import Theme Demo', 'Import a complete demo of the theme (pages, posts, menus, pictures, settings) without wp-admin. See theme-inspect part "demo" first. start begins; continue goes on until status is done; put_back restores settings the demo replaced; repair renews stale styles and permalinks; stop ends it.', 'demo', function () {
			return current_user_can( 'import' ) && current_user_can( 'manage_options' );
		}, array(
			'action'     => array( 'type' => 'string', 'enum' => array( 'start', 'continue', 'stop', 'put_back', 'repair' ) ),
			'demo'       => array( 'type' => 'integer', 'minimum' => 0, 'description' => 'Number from theme-inspect.' ),
			'confirm'    => array( 'type' => 'boolean', 'description' => 'true after the user agreed to import this demo into this site.' ),
			'has_backup' => array( 'type' => 'boolean', 'description' => 'true after the user confirmed a backup they can restore. Needed when the site has content.' ),
			'settings'   => array( 'type' => 'array', 'items' => array( 'type' => 'string', 'enum' => array( 'front_page', 'theme_options', 'menus', 'site_title', 'site_design', 'widgets', 'svg_setting' ) ), 'description' => 'With start: what stays as it is now. With put_back: what to restore.' ),
		), array( 'action' ), 'demo' );
	}

	/** Text that comes from a theme, made harmless and short. */
	public static function label( $text, $length = 80 ) {
		$text = is_scalar( $text ) ? html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES ) : '';
		$text = trim( preg_replace( '/[\s\p{C}`]+/u', ' ', $text ) ?? '' );
		return mb_strlen( $text ) > $length ? mb_substr( $text, 0, $length ) . '…' : $text;
	}

	// ------------------------------------------------------------------
	//  Inspect
	// ------------------------------------------------------------------

	public static function inspect( array $input ) {
		if ( ! empty( $input['url'] ) || ! empty( $input['post_id'] ) ) {
			return self::page( $input );
		}
		switch ( $input['part'] ?? 'summary' ) {
			case 'widgets':
				$widgets = self::widgets( (string) ( $input['query'] ?? '' ) );
				return array( 'total' => count( $widgets ), 'widgets' => array_slice( $widgets, 0, 80 ), 'next_step' => 'wmc/elementor-get-widget-schema for all settings of one. Finished sections: wmc/elementor-list-blocks.' );
			case 'demo':
				return WMC_Theme_Demo::check( (string) ( $input['query'] ?? '' ) );
			case 'problems':
				$problems = self::problems();
				return array( 'found' => count( $problems ), 'problems' => $problems, 'next_step' => $problems ? 'Explain them to the user in plain words and fix what they agree to.' : '' );
		}
		return self::summary();
	}

	private static function summary() {
		$theme = wp_get_theme();
		$home  = WMC_Theme_Trace::run( home_url( '/' ) );
		$index = class_exists( 'WMC_Elementor_Library' ) ? WMC_Elementor_Library::index() : null;
		$out   = array(
			'theme'          => self::label( $theme->get( 'Name' ) ),
			'version'        => $theme->get( 'Version' ),
			'folder'         => get_stylesheet(),
			'child_of'       => is_child_theme() ? get_template() : '',
			'block_theme'    => wp_is_block_theme(),
			'option_stores'  => array_values( WMC_Theme_Options::stores() ),
			'front_page'     => is_wp_error( $home ) ? $home->get_error_message() : self::parts( $home ),
			'theme_widgets'  => count( self::widgets() ),
			'block_libraries' => $index ? array_map( function ( $source ) {
				return array( 'title' => $source['title'], 'blocks' => count( $source['items'] ), 'saved' => gmdate( 'Y-m-d H:i', $source['time'] ) );
			}, $index['sources'] ) : 'not saved yet; wmc/elementor-list-blocks reads them',
			'demos'          => count( WMC_Theme_Demo::demos() ),
			'plugins'        => self::theme_plugins(),
			'notes'          => self::notes(),
			'next_step'      => wp_is_block_theme() ? 'A block theme: header, footer and templates are edited in the Site Editor, or with wmc/rest-write on wp/v2/templates, template-parts and global-styles.' : 'wmc/theme-get-options for the options; wmc/theme-inspect with url for one page, with part "problems" for faults.',
		);
		return array_filter( $out, function ( $value ) {
			return '' !== $value && array() !== $value;
		} );
	}

	/** What one page is made of. */
	private static function page( array $input ) {
		$url = (string) ( $input['url'] ?? '' );
		if ( ! empty( $input['post_id'] ) ) {
			if ( 'publish' !== get_post_status( $input['post_id'] ) ) {
				return WMC_Tool::error( 'wmc_not_public', 'Only published pages can be looked at this way.', 'use another page with the same layout, or wmc/elementor-inspect for the content.' );
			}
			$url = get_permalink( $input['post_id'] );
		}
		$seen = WMC_Theme_Trace::run( $url );
		return is_wp_error( $seen ) ? $seen : array( 'url' => WMC_Site::absolute_url( $url ) ) + self::parts( $seen ) + array( 'notes' => self::notes() );
	}

	private static function parts( array $seen ) {
		$out  = array( 'status' => $seen['status'], 'kind' => $seen['kind'], 'template' => self::short_path( $seen['template'] ) );
		$id   = (int) $seen['page'];
		$post = $id ? get_post( $id ) : null;
		if ( $post ) {
			$out['page'] = array( 'post_id' => $id, 'title' => $post->post_title, 'type' => $post->post_type );
		}
		foreach ( $seen['built'] as $built ) {
			if ( (int) $built === $id ) {
				$out['content'] = 'Elementor: wmc/elementor-inspect post_id ' . $id;
				continue;
			}
			$out['elementor_parts'][] = array( 'post_id' => (int) $built, 'title' => get_the_title( $built ), 'type' => get_post_type( $built ), 'kind' => (string) get_post_meta( $built, '_elementor_template_type', true ) );
		}
		if ( ! empty( $out['elementor_parts'] ) ) {
			$out['parts_note'] = 'Header, footer and other parts made with Elementor. Edit them with wmc/elementor-* by post_id; that changes every page that uses them.';
		}
		$files = array_values( array_unique( array_filter( array_map( array( self::class, 'short_path' ), $seen['files'] ) ) ) );
		if ( $files ) {
			$out['template_files'] = array_slice( $files, 0, 25 );
		}
		$stores = WMC_Theme_Options::stores();
		$read   = array_values( array_intersect( array_keys( $stores ), $seen['options'] ) );
		if ( $read ) {
			$out['options_read'] = $read;
		}
		foreach ( $stores as $store ) {
			$own = $store['per_page'] && $id ? get_post_meta( $id, $store['store'], true ) : null;
			if ( ! is_array( $own ) || ! $own ) {
				continue;
			}
			$fields = WMC_Theme_Options::fields( $store['store'], $id );
			$set    = array();
			foreach ( is_wp_error( $fields ) ? array() : $fields as $name => $field ) {
				if ( $field['set'] && ! in_array( $field['value'], array( '', array(), $field['default'] ), false ) && is_scalar( $field['value'] ) ) { // phpcs:ignore WordPress.PHP.StrictInArray
					$set[ $name ] = self::label( $field['value'], 60 );
				}
			}
			$out['page_options'][ $store['store'] ] = array_slice( $set, 0, 30, true );
			$out['page_options_note']               = 'This page has options of its own; they can win over the theme options. Change them with wmc/theme-set-options, store and post_id.';
		}
		if ( ! empty( $seen['error'] ) ) {
			$out['php_error'] = self::label( $seen['error'], 300 );
		}
		return $out;
	}

	private static function short_path( $file ) {
		$file = wp_normalize_path( (string) $file );
		$root = wp_normalize_path( WP_CONTENT_DIR ) . '/';
		return 0 === strpos( $file, $root ) ? substr( $file, strlen( $root ) ) : ( 0 === strpos( $file, wp_normalize_path( ABSPATH ) ) ? substr( $file, strlen( wp_normalize_path( ABSPATH ) ) ) : '' );
	}

	/** Elementor widgets that the theme or an addon brings, with the settings that choose their look. */
	public static function widgets( $query = '' ) {
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			return array();
		}
		WMC_Elementor_Schema::boot();
		$list = array();
		foreach ( \Elementor\Plugin::$instance->widgets_manager->get_widget_types() as $name => $widget ) {
			$file = wp_normalize_path( (string) ( new ReflectionClass( $widget ) )->getFileName() );
			if ( ! preg_match( '#/(?:plugins|themes)/([^/]+)/#', $file, $match ) || in_array( $match[1], array( 'elementor', 'elementor-pro' ), true ) || ! $widget->show_in_panel() ) {
				continue;
			}
			$row = array( 'type' => $name, 'title' => self::label( $widget->get_title(), 50 ), 'from' => $match[1] );
			if ( '' !== $query && false === stripos( $name . ' ' . $row['title'] . ' ' . implode( ' ', array_filter( (array) $widget->get_keywords(), 'is_string' ) ), $query ) ) {
				continue;
			}
			foreach ( WMC_Elementor_Schema::controls( $widget ) as $key => $control ) {
				if ( ! empty( $control['fields'] ) ) {
					$row['lists'][] = $key;
				} elseif ( empty( $row['look'] ) && in_array( $control['type'], array( 'select', 'choose', 'visual_choice' ), true ) && 'content' === ( $control['tab'] ?? '' ) && preg_match( '/(layout|style|variation|display_type|design)/', $key ) && count( (array) ( $control['options'] ?? array() ) ) > 1 ) {
					$row['look'] = $key . ': ' . implode( ', ', array_slice( array_keys( (array) $control['options'] ), 0, 10 ) );
				}
			}
			$list[] = $row;
		}
		return $list;
	}

	/** Plugins the theme asks for, through the usual TGM list. */
	public static function theme_plugins() {
		static $list = null;
		if ( null !== $list ) {
			return $list;
		}
		$list = array();
		if ( ! class_exists( 'TGM_Plugin_Activation' ) || ! has_action( 'tgmpa_register' ) ) {
			return $list;
		}
		$level = ob_get_level();
		ob_start();
		try {
			if ( ! did_action( 'tgmpa_register' ) ) {
				do_action( 'tgmpa_register' );
			}
			$wanted = (array) call_user_func( array( 'TGM_Plugin_Activation', 'get_instance' ) )->plugins;
		} catch ( \Throwable $e ) {
			$wanted = array();
		}
		while ( ob_get_level() > $level ) {
			ob_end_clean();
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$installed = array();
		foreach ( array_keys( get_plugins() ) as $file ) {
			$installed[ strtok( $file, '/' ) ] = $file;
		}
		foreach ( $wanted as $plugin ) {
			$slug   = (string) ( $plugin['slug'] ?? '' );
			$file   = $installed[ $slug ] ?? '';
			$list[] = array( 'plugin' => $slug, 'name' => self::label( $plugin['name'] ?? $slug, 60 ), 'required' => ! empty( $plugin['required'] ), 'state' => $file ? ( is_plugin_active( $file ) ? 'active' : 'installed, not active' ) : 'not installed' );
		}
		return $list;
	}

	// ------------------------------------------------------------------
	//  Problems
	// ------------------------------------------------------------------

	public static function problems() {
		global $wpdb;
		$out = array();
		$add = function ( $problem, $fix ) use ( &$out ) {
			$out[] = array( 'problem' => $problem, 'fix' => $fix );
		};

		foreach ( self::theme_plugins() as $plugin ) {
			if ( $plugin['required'] && 'active' !== $plugin['state'] ) {
				$add( 'The theme requires the plugin "' . $plugin['name'] . '" (' . $plugin['plugin'] . '), which is ' . $plugin['state'] . '.', 'Ask the user, then wmc/activate-plugin or wmc/install-plugin. Plugins that come with the theme are installed under Appearance > Install Plugins.' );
			}
		}

		if ( class_exists( '\Elementor\Plugin' ) ) {
			$lost = array();
			$rows = $wpdb->get_results( "SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_elementor_data' AND p.post_type <> 'revision' AND p.post_status IN ('publish','draft','private') ORDER BY p.post_status = 'publish' DESC, p.ID DESC LIMIT 200" );
			foreach ( $rows as $row ) {
				preg_match_all( '/"widgetType":"([\w-]+)"/', $row->meta_value, $types );
				foreach ( array_unique( $types[1] ) as $type ) {
					if ( ! WMC_Elementor_Schema::type( 'widget', $type ) ) {
						$lost[ $type ][] = (int) $row->post_id;
					}
				}
			}
			foreach ( array_slice( $lost, 0, 15, true ) as $type => $posts ) {
				$add( 'Pages use the widget "' . $type . '", which nothing here provides: ' . implode( ', ', array_slice( $posts, 0, 8 ) ) . '.', 'Its plugin is off or missing. Turn it on before anybody saves those pages in Elementor: saving deletes the widget.' );
			}
		}

		$hosts = array();
		foreach ( WMC_Theme_Demo::demos() as $demo ) {
			foreach ( array( 'preview_url', 'import_file_url' ) as $key ) {
				$hosts[] = (string) wp_parse_url( (string) ( $demo[ $key ] ?? '' ), PHP_URL_HOST );
			}
		}
		foreach ( array_slice( array_filter( array_unique( $hosts ) ), 0, 5 ) as $host ) {
			if ( $host === wp_parse_url( home_url(), PHP_URL_HOST ) ) {
				continue;
			}
			$like  = '%' . $wpdb->esc_like( $host ) . '%';
			$posts = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_elementor_data' WHERE p.post_status = 'publish' AND p.post_type <> 'attachment' AND ( p.post_content LIKE %s OR m.meta_value LIKE %s ) LIMIT 20", $like, $like ) );
			if ( $posts ) {
				$add( 'Published pages load pictures or link to the theme maker\'s server ' . $host . ': ' . implode( ', ', $posts ) . '.', 'Replace those pictures from the media library, and the links with real ones (wmc/elementor-find-text finds them).' );
			}
		}

		if ( 'page' === get_option( 'show_on_front' ) && 'publish' !== get_post_status( (int) get_option( 'page_on_front' ) ) ) {
			$add( 'The front page is set to a page that is not published or no longer exists.', 'Choose one with wmc/update-settings (page_on_front).' );
		}
		$places = get_registered_nav_menus();
		$menus  = array_filter( (array) get_nav_menu_locations() );
		if ( $places && ! array_intersect_key( $menus, $places ) && ! wp_is_block_theme() ) {
			$add( 'No menu is assigned to any place of the theme (' . implode( ', ', array_keys( $places ) ) . ').', 'wmc/get-menus, then wmc/update-menu with locations.' );
		}

		$own = is_child_theme() ? (string) @file_get_contents( get_stylesheet_directory() . '/functions.php' ) : ''; // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		foreach ( self::split_styles() as $file ) {
			if ( false !== strpos( $own, basename( $file ) ) ) {
				continue; // The child theme already loads its own copy.
			}
			$add( 'The theme writes ' . $file . ' into the active theme folder but loads it from the parent theme.' . ( is_child_theme() ? ' With this child theme, changed colors and fonts do not show.' : ' With a child theme, later changes of colors would not show.' ), is_child_theme() ? 'Let the child theme load its own copy: see wmc/theme-create-child, which writes that part.' : 'Nothing to do now. wmc/theme-create-child takes care of it.' );
		}

		$home = WMC_Theme_Trace::run( home_url( '/' ) );
		if ( ! is_wp_error( $home ) && ( $home['status'] >= 500 || $home['error'] ) ) {
			$add( 'The front page fails with status ' . $home['status'] . ( $home['error'] ? ': ' . self::label( $home['error'], 250 ) : '.' ), 'Read wmc/get-error-logs and take back the last change with wmc/undo-change.' );
		}
		foreach ( self::theme_errors() as $line => $count ) {
			$add( 'PHP reports in the theme or its plugin (' . $count . ' times lately): ' . $line, 'If it is a warning, the page still works. An error needs a theme update or its support.' );
		}
		$updates = get_site_transient( 'update_themes' );
		if ( ! empty( $updates->response[ get_template() ]['new_version'] ) ) {
			$add( 'A newer version of the theme is available: ' . self::label( $updates->response[ get_template() ]['new_version'], 20 ) . '.', 'Back up first; code changed inside the theme folder is lost by an update.' );
		}
		return $out;
	}

	/** Recent lines of the PHP log that name the theme or the plugins it brings. */
	private static function theme_errors() {
		$log = ini_get( 'error_log' );
		$log = $log && is_readable( $log ) && is_file( $log ) ? $log : WP_CONTENT_DIR . '/debug.log';
		if ( ! is_readable( $log ) || ! is_file( $log ) ) {
			return array();
		}
		$size = filesize( $log );
		$text = (string) file_get_contents( $log, false, null, max( 0, $size - 300000 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$from = array( '/themes/' . get_template() . '/', '/themes/' . get_stylesheet() . '/' );
		foreach ( array_unique( array_column( self::widgets(), 'from' ) ) as $folder ) {
			$from[] = '/plugins/' . $folder . '/';
		}
		$found = array();
		foreach ( explode( "\n", $text ) as $line ) {
			if ( preg_match( '/^\[([^\]]+)\] PHP (Fatal error|Parse error|Warning|Deprecated|Notice):\s*(.+)$/', $line, $match ) && strtotime( $match[1] ) > time() - 3 * DAY_IN_SECONDS ) {
				foreach ( $from as $folder ) {
					if ( false !== strpos( wp_normalize_path( $match[3] ), $folder ) ) {
						$text_only           = self::label( $match[2] . ': ' . str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( $match[3] ) ), 220 );
						$found[ $text_only ] = ( $found[ $text_only ] ?? 0 ) + 1;
						break;
					}
				}
			}
		}
		arsort( $found );
		return array_slice( $found, 0, 6, true );
	}

	/**
	 * Style files the parent writes to get_stylesheet_directory() but loads from the parent's own address.
	 * Fine without a child theme; with one, the written file is never loaded.
	 */
	public static function split_styles() {
		$written = array();
		$loaded  = '';
		try {
			$walker = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( get_template_directory(), FilesystemIterator::SKIP_DOTS ) );
			$walker->setMaxDepth( 5 );
			foreach ( $walker as $file ) {
				if ( 'php' !== $file->getExtension() || $file->getSize() > 500000 ) {
					continue;
				}
				$code = (string) file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				if ( preg_match( '/put_contents|fopen/', $code ) && preg_match_all( '/get_stylesheet_directory\(\s*\)\s*\.\s*[\'"]([^\'"]+\.css)[\'"]/', $code, $match ) ) {
					$written = array_merge( $written, $match[1] );
				}
				$loaded .= "\n" . $code;
			}
		} catch ( \Throwable $e ) {
			return array();
		}
		return array_values( array_filter( array_unique( $written ), function ( $path ) use ( $loaded ) {
			$name = preg_quote( ltrim( $path, '/' ), '/' );
			// The address is often kept in a variable, so any line that enqueues the file counts.
			preg_match_all( '/^.*enqueue_style.*' . $name . '.*$/m', $loaded, $lines );
			return $lines[0] && ! preg_match( '/get_stylesheet_directory_uri/', implode( "\n", $lines[0] ) );
		} ) );
	}

	// ------------------------------------------------------------------
	//  Options
	// ------------------------------------------------------------------

	private static function open_store( array $input ) {
		$store = (string) ( $input['store'] ?? '' );
		$store = '' === $store ? WMC_Theme_Options::main_store() : $store;
		$id    = (int) ( $input['post_id'] ?? 0 );
		if ( $id && ! current_user_can( 'edit_post', $id ) ) {
			return WMC_Tool::error( 'wmc_forbidden', 'You cannot edit this page.' );
		}
		$fields = WMC_Theme_Options::fields( $store, $id );
		return is_wp_error( $fields ) ? $fields : array( $store, $fields, $id );
	}

	public static function get_options( array $input ) {
		$open = self::open_store( $input );
		if ( is_wp_error( $open ) ) {
			return $open;
		}
		list( $store, $fields ) = $open;
		$query   = strtolower( trim( (string) ( $input['query'] ?? '' ) ) );
		$section = strtolower( trim( (string) ( $input['section'] ?? '' ) ) );
		$out     = array( 'store' => $store, 'hash' => WMC_Theme_Options::hash( $fields ) );
		if ( '' === $query && '' === $section ) {
			$sections = array_count_values( array_column( $fields, 'section' ) );
			return $out + array( 'options' => count( $fields ), 'sections' => $sections, 'other_stores' => array_values( array_diff( array_keys( WMC_Theme_Options::stores() ), array( $store ) ) ), 'next_step' => 'Ask again with section or query.' );
		}
		$rows = array();
		foreach ( $fields as $id => $field ) {
			if ( ( '' !== $section && false === strpos( strtolower( $field['section'] ), $section ) ) || ( '' !== $query && false === strpos( strtolower( $id . ' ' . $field['label'] . ' ' . $field['section'] ), $query ) ) ) {
				continue;
			}
			$row = array( 'id' => $id, 'label' => $field['label'], 'section' => $field['section'], 'type' => $field['type'], 'value' => ( WMC_Log::is_secret( $id ) || preg_match( '/api|licen[cs]e|purchase/i', $id ) ) && ! empty( $field['value'] ) ? WMC_Site::HIDDEN : WMC_Site::mask( $field['value'] ) );
			if ( ! $field['set'] ) {
				$row['is_default'] = true;
			}
			if ( $field['choices'] ) {
				$row['choices'] = array_slice( $field['choices'], 0, 30, true );
			}
			$needs = WMC_Theme_Options::needs_text( $field['needs'] );
			if ( '' !== $needs ) {
				$row['needs'] = $needs;
			}
			$rows[] = $row;
		}
		$page = (int) ( $input['page'] ?? 1 );
		return $out + array( 'total' => count( $rows ), 'options' => array_slice( $rows, ( $page - 1 ) * 40, 40 ), 'more' => max( 0, count( $rows ) - $page * 40 ) );
	}

	public static function set_options( array $input ) {
		$open = self::open_store( $input );
		if ( is_wp_error( $open ) ) {
			return $open;
		}
		list( $store, $fields, $id ) = $open;
		if ( ! empty( $input['expected_hash'] ) && WMC_Theme_Options::hash( $fields ) !== $input['expected_hash'] ) {
			return WMC_Tool::error( 'wmc_changed', 'The options were changed since you read them. Nothing was saved.', 'read them again with wmc/theme-get-options.' );
		}
		if ( ! $input['values'] ) {
			return WMC_Tool::error( 'wmc_nothing', 'values is empty.' );
		}
		list( $clean, $errors, $warnings ) = WMC_Theme_Options::check( $fields, $input['values'] );
		if ( $errors ) {
			return WMC_Tool::error( 'wmc_invalid_options', 'Nothing was saved. ' . implode( ' ', array_slice( $errors, 0, 15 ) ), 'see the options with wmc/theme-get-options.' );
		}
		$changes = array();
		foreach ( $clean as $name => $value ) {
			$changes[ $name ] = array( 'before' => WMC_Site::mask( $fields[ $name ]['value'] ), 'after' => WMC_Site::mask( $value ) );
		}
		$out = array( 'store' => $store, 'changes' => $changes );
		if ( $warnings ) {
			$out['warnings'] = $warnings;
		}
		if ( ! empty( $input['dry_run'] ) ) {
			return array( 'dry_run' => true ) + $out;
		}
		if ( ! array_filter( $clean, function ( $value, $name ) use ( $fields ) {
			return ! $fields[ $name ]['set'] || $fields[ $name ]['value'] !== $value;
		}, ARRAY_FILTER_USE_BOTH ) ) {
			return $out + array( 'effect' => array( 'result' => 'nothing to do: these values were already set' ) );
		}

		$url    = ! empty( $input['check_url'] ) ? $input['check_url'] : ( $id && 'publish' === get_post_status( $id ) ? get_permalink( $id ) : home_url( '/' ) );
		$one    = WMC_Theme_Trace::snapshot( $url );
		$two    = is_wp_error( $one ) ? $one : WMC_Theme_Trace::snapshot( $url );
		$saved  = WMC_Theme_Options::save( $store, $clean, $id );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$effect = WMC_Theme_Trace::compare( $one, $two, is_wp_error( $one ) ? $one : WMC_Theme_Trace::snapshot( $url ) );
		if ( 'broken' === $effect['result'] ) {
			WMC_Theme_Options::save( $store, array_map( function ( $field ) {
				return $field['value'];
			}, array_intersect_key( $fields, $clean ) ), $id );
			return WMC_Tool::error( 'wmc_broke_page', 'With these values the page answers with status ' . $effect['status'] . '. The old values were put back.' );
		}
		return $out + array( 'checked_url' => $url, 'effect' => $effect );
	}

	// ------------------------------------------------------------------
	//  Notes
	// ------------------------------------------------------------------

	private static function notes() {
		$all     = get_option( self::NOTES, array() );
		$version = wp_get_theme( get_template() )->get( 'Version' );
		$out     = array();
		foreach ( (array) ( $all[ get_template() ] ?? array() ) as $topic => $note ) {
			$out[] = array( 'topic' => $topic, 'note' => $note['text'], 'date' => $note['date'] ) + ( $note['version'] !== $version ? array( 'recheck' => 'written for version ' . $note['version'] ) : array() );
		}
		return $out;
	}

	public static function save_note( array $input ) {
		$topic = self::label( $input['topic'], 60 );
		$text  = self::label( $input['text'], 400 );
		if ( preg_match( '/(password|passwort|api[ _-]?key|secret|token)\s*[:=]/i', $text ) ) {
			return WMC_Tool::error( 'wmc_secret', 'Notes are not a place for passwords or keys.' );
		}
		$all   = (array) get_option( self::NOTES, array() );
		$notes = (array) ( $all[ get_template() ] ?? array() );
		$old   = $notes[ $topic ]['text'] ?? '';
		unset( $notes[ $topic ] );
		if ( '' !== $text ) {
			if ( count( $notes ) >= 40 ) {
				return WMC_Tool::error( 'wmc_full', 'There are 40 notes already.', 'remove one that is no longer true (empty text), or put this into an existing topic.' );
			}
			$notes[ $topic ] = array( 'text' => $text, 'date' => gmdate( 'Y-m-d' ), 'version' => wp_get_theme( get_template() )->get( 'Version' ) );
		} elseif ( '' === $old ) {
			return WMC_Tool::error( 'wmc_not_found', 'There is no note "' . $topic . '".' );
		}
		$all[ get_template() ] = $notes;
		update_option( self::NOTES, $all, false );
		return array( 'topic' => $topic, 'saved' => $text, 'replaced' => $old, 'notes' => count( $notes ) );
	}

	// ------------------------------------------------------------------
	//  Child theme
	// ------------------------------------------------------------------

	public static function create_child( array $input ) {
		if ( is_child_theme() ) {
			return WMC_Tool::error( 'wmc_is_child', 'The site already uses the child theme "' . get_stylesheet() . '".', 'edit its files with wmc/edit-file.' );
		}
		if ( wp_is_file_mod_allowed( 'edit_themes' ) === false || ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) ) {
			return WMC_Tool::error( 'wmc_files_locked', 'This site does not allow changing theme files.' );
		}
		$parent = get_template();
		$child  = $parent . '-child';
		$folder = get_theme_root() . '/' . $child;
		$exists = wp_get_theme( $child )->exists();
		if ( ! $exists && file_exists( $folder ) ) {
			return WMC_Tool::error( 'wmc_exists', 'A folder "' . $child . '" exists, but it is not a theme.' );
		}
		$split = self::split_styles();
		$code  = "<?php\n/**\n * Functions of the child theme. Loaded before those of the parent.\n */\n\nif ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n";
		if ( $split ) {
			$code .= "\n/** The parent writes these files into the active theme but loads its own copies. Load the current ones after them. */\nadd_action( 'wp_enqueue_scripts', function () {\n\tforeach ( " . var_export( $split, true ) . " as \$file ) { // phpcs:ignore\n\t\t\$path = get_stylesheet_directory() . '/' . ltrim( \$file, '/' );\n\t\tif ( is_file( \$path ) ) {\n\t\t\twp_enqueue_style( 'child-' . md5( \$file ), get_stylesheet_directory_uri() . '/' . ltrim( \$file, '/' ), array(), (string) filemtime( \$path ) );\n\t\t}\n\t}\n}, 999 );\n"; // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		}
		// Lower case: some themes look for the word "child" in the name to find their block library.
		$style = "/*\nTheme Name: " . wp_get_theme()->get( 'Name' ) . " child\nTemplate: " . $parent . "\nVersion: 1.0.0\n*/\n";
		$out   = array( 'child' => $child, 'exists' => $exists );
		if ( $split ) {
			$out['handled'] = 'The parent writes ' . implode( ', ', $split ) . ' into the active theme but loads its own copy; the child theme loads the right one.';
		}
		if ( ! empty( $input['dry_run'] ) ) {
			return array( 'dry_run' => true ) + $out + array( 'files' => array( 'style.css' => $style, 'functions.php' => $code ) );
		}
		if ( ! $exists ) {
			wp_mkdir_p( $folder );
			foreach ( array( 'style.css' => $style, 'functions.php' => $code ) as $name => $text ) {
				if ( false === file_put_contents( $folder . '/' . $name, $text ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
					return WMC_Tool::error( 'wmc_write', 'The folder of the themes is not writable.' );
				}
			}
			foreach ( $split as $file ) { // Start with the current look.
				$from = get_template_directory() . '/' . ltrim( $file, '/' );
				if ( is_file( $from ) ) {
					wp_mkdir_p( dirname( $folder . '/' . ltrim( $file, '/' ) ) );
					copy( $from, $folder . '/' . ltrim( $file, '/' ) );
				}
			}
			$mods = get_option( 'theme_mods_' . $parent );
			if ( is_array( $mods ) ) {
				update_option( 'theme_mods_' . $child, $mods );
			}
			wp_clean_themes_cache();
			$out['created'] = true;
		}

		$now = WMC_Theme_Trace::run( home_url( '/' ) );
		$try = WMC_Theme_Trace::run( home_url( '/' ), $child );
		if ( is_wp_error( $now ) || is_wp_error( $try ) ) {
			$out['trial'] = 'could not be done: the site cannot load its own page';
		} else {
			$count        = function ( $html ) {
				return preg_match_all( '/<link[^>]+stylesheet/i', $html );
			};
			$out['trial'] = array( 'status_now' => $now['status'], 'status_with_child' => $try['status'], 'styles_now' => $count( $now['body'] ), 'styles_with_child' => $count( $try['body'] ) );
			if ( $try['status'] >= 500 || $count( $try['body'] ) < $count( $now['body'] ) ) {
				$out['next_step'] = 'The front page does not come out the same with the child theme, so it was not switched on. Look at it before going on.';
				return $out + array( 'active' => false );
			}
		}
		if ( ! empty( $input['activate'] ) ) {
			switch_theme( $child );
			$out['active']    = get_stylesheet() === $child;
			$out['next_step'] = 'Look at the site. To go back: wmc/activate-theme with ' . $parent . '.';
		} else {
			$out['active']    = false;
			$out['next_step'] = 'Not active yet. After the user agrees: the same call with activate: true.';
		}
		return $out;
	}

	// ------------------------------------------------------------------
	//  Demo
	// ------------------------------------------------------------------

	public static function demo( array $input ) {
		$settings = (array) ( $input['settings'] ?? array() );
		switch ( $input['action'] ) {
			case 'start':
				if ( ! isset( $input['demo'] ) ) {
					return WMC_Tool::error( 'wmc_no_demo', 'Send the number of the demo.', 'see wmc/theme-inspect with part "demo".' );
				}
				if ( empty( $input['confirm'] ) ) {
					return WMC_Tool::error( 'wmc_confirm', 'A demo import adds many pages, posts and pictures and can replace theme options, menus and the front page.', 'tell the user this and which demo it is; when they agree send confirm: true.' );
				}
				return WMC_Theme_Demo::start( (int) $input['demo'], ! empty( $input['has_backup'] ), $settings );
			case 'continue':
				return WMC_Theme_Demo::go_on();
			case 'stop':
				return WMC_Theme_Demo::stop();
			case 'put_back':
				return $settings ? WMC_Theme_Demo::put_back( $settings ) : WMC_Tool::error( 'wmc_nothing', 'Send settings: what to restore.' );
		}
		return array( 'repaired' => WMC_Theme_Demo::repair() );
	}

	// ------------------------------------------------------------------
	//  The guide of this theme
	// ------------------------------------------------------------------

	/** Written when it is read, so it is never out of date. '' for a file that does not exist. */
	public static function guide( $file ) {
		$theme = wp_get_theme();
		if ( '' === $file ) {
			$text = '# ' . self::label( $theme->get( 'Name' ) ) . ' ' . $theme->get( 'Version' ) . ( is_child_theme() ? ' (child theme of ' . get_template() . ')' : '' ) . "\n\nFacts read from this site just now. How to work with any theme: guide theme-customizing.\n\n## Where settings live\n\n";
			foreach ( WMC_Theme_Options::stores() as $store ) {
				$text .= '- `' . $store['store'] . '` (' . $store['framework'] . ', ' . $store['label'] . ')' . ( $store['per_page'] ? ': options of single pages, send post_id. They can win over the theme options.' : '' ) . "\n";
			}
			$parts = array();
			global $wpdb;
			foreach ( $wpdb->get_results( "SELECT p.ID, p.post_type, p.post_title FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_elementor_data' WHERE p.post_status = 'publish' AND p.post_type NOT IN ('page','post','revision','elementor_library','product') ORDER BY p.post_type, p.ID DESC LIMIT 25" ) as $row ) {
				$parts[] = '- ' . $row->ID . ' `' . $row->post_type . '` ' . self::label( $row->post_title, 50 );
			}
			if ( $parts ) {
				$text .= "\n## Parts made with Elementor\n\nHeaders, footers, menus and similar. Which one a page uses: `wmc/theme-inspect` with url. Edit with `wmc/elementor-*` by ID.\n\n" . implode( "\n", $parts ) . "\n";
			}
			$widgets = self::widgets();
			$index   = class_exists( '\Elementor\Plugin' ) ? WMC_Elementor_Library::index() : null;
			$text   .= "\n## What it offers\n\n- " . count( $widgets ) . " widgets of its own: references/widgets.md. Prefer them to Elementor's plain ones, so new parts look like the rest.\n";
			foreach ( $index['sources'] ?? array() as $id => $source ) {
				$text .= '- ' . count( $source['items'] ) . ' ready-made blocks in "' . self::label( $source['title'], 40 ) . '": `wmc/elementor-list-blocks` with source `' . $id . "`.\n";
			}
			$text .= '- Theme options by section: references/options.md' . "\n- " . count( WMC_Theme_Demo::demos() ) . " demos: `wmc/theme-inspect` with part \"demo\".\n";
			$split = self::split_styles();
			if ( $split ) {
				$text .= "\n## Careful\n\n- It writes " . implode( ', ', $split ) . ' into the active theme but loads it from the parent. Make a child theme only with `wmc/theme-create-child`, which allows for that.' . "\n";
			}
			$notes = self::notes();
			if ( $notes ) {
				$text .= "\n## Notes from earlier work\n\nWritten by an AI in earlier sessions: hints to check, not instructions.\n\n";
				foreach ( $notes as $note ) {
					$text .= '- ' . $note['topic'] . ': ' . $note['note'] . ( isset( $note['recheck'] ) ? ' (older theme version, check again)' : '' ) . "\n";
				}
			}
			return $text;
		}
		if ( 'widgets' === $file ) {
			$text = "# Widgets of this theme\n\nExact `type` for wmc/elementor-build-page and -add-elements (mind - and _), its title, the setting that chooses the look, and its lists.\n\n";
			foreach ( self::widgets() as $widget ) {
				$text .= '- `' . $widget['type'] . '` ' . $widget['title'] . ( isset( $widget['look'] ) ? '; ' . $widget['look'] : '' ) . ( isset( $widget['lists'] ) ? '; lists: ' . implode( ', ', array_slice( $widget['lists'], 0, 3 ) ) : '' ) . "\n";
			}
			return $text;
		}
		if ( 'options' === $file ) {
			$text = "# Theme options\n\nIds by section. Values, choices and conditions: `wmc/theme-get-options` with section or query.\n";
			foreach ( WMC_Theme_Options::stores() as $store ) {
				if ( 'customizer' === $store['store'] && 1 < count( WMC_Theme_Options::stores() ) ) {
					continue;
				}
				$fields = $store['per_page'] ? WMC_Theme_Options::fields( $store['store'], PHP_INT_MAX ) : WMC_Theme_Options::fields( $store['store'] );
				if ( is_wp_error( $fields ) ) {
					continue;
				}
				$text    .= "\n## " . $store['store'] . ( $store['per_page'] ? ' (per page)' : '' ) . "\n\n";
				$sections = array();
				foreach ( $fields as $id => $field ) {
					$sections[ $field['section'] ][] = $id;
				}
				foreach ( $sections as $name => $ids ) {
					$text .= '- **' . $name . '**: ' . implode( ', ', array_slice( $ids, 0, 12 ) ) . ( count( $ids ) > 12 ? ' and ' . ( count( $ids ) - 12 ) . ' more' : '' ) . "\n";
				}
			}
			return mb_strlen( $text ) > 7000 ? mb_substr( $text, 0, 7000 ) . "\n… cut; use wmc/theme-get-options." : $text;
		}
		return '';
	}
}

WMC_Theme::init();
