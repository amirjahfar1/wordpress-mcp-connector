<?php
/**
 * Runs the demo import of a theme without a browser, through the One Click Demo Import plugin.
 *
 * That importer works in slices, each a request to admin-ajax.php that ends with "again". It only
 * sets itself up inside wp-admin, so each slice here is such a request too: the site calls itself
 * with a token that is random, valid once, and bound to one user and one import. Whatever the
 * import changes besides adding content (front page, menus, theme options) is noted before, so it
 * can be named and put back.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Theme_Demo {

	const STATE   = 'wmc_demo_run';
	const BEFORE  = 'wmc_demo_before';
	const CREATED = 'wmc_demo_created';

	/** Seconds one slice may work before it asks for the next. */
	const SLICE = 12;

	/** What each phase of the importer is called in wp-admin. */
	const ACTIONS = array( 'content' => 'ocdi_import_demo_data', 'customizer' => 'ocdi_import_customizer_data', 'after' => 'ocdi_after_import_data' );

	/** Other importers, only to be able to name them. */
	const OTHERS = array( 'merlin' => 'Merlin WP', 'astra-sites' => 'Starter Templates', 'kadence-starter-templates' => 'Kadence Starter Templates', 'advanced-import' => 'Advanced Import', 'templately' => 'Templately', 'wordpress-importer' => 'WordPress Importer' );

	public static function init() {
		add_action( 'wp_ajax_nopriv_wmc_demo_step', array( self::class, 'step' ) );
		add_action( 'wp_ajax_wmc_demo_step', array( self::class, 'step' ) );
	}

	// ------------------------------------------------------------------
	//  Before
	// ------------------------------------------------------------------

	public static function demos() {
		$demos = array();
		foreach ( array( 'ocdi/import_files', 'pt-ocdi/import_files' ) as $filter ) {
			if ( ! has_filter( $filter ) ) {
				continue;
			}
			try {
				foreach ( array_values( (array) apply_filters( $filter, array() ) ) as $index => $demo ) {
					if ( ! empty( $demo['import_file_name'] ) ) {
						$demos[ $index ] = $demo;
					}
				}
			} catch ( \Throwable $e ) {
				continue;
			}
			break;
		}
		return $demos;
	}

	/** Everything to know before an import. */
	public static function check( $query = '' ) {
		$demos = self::demos();
		$list  = array();
		foreach ( $demos as $index => $demo ) {
			$row = array( 'demo' => $index, 'name' => WMC_Theme::label( $demo['import_file_name'] ), 'category' => WMC_Theme::label( implode( ', ', array_filter( (array) ( $demo['categories'] ?? array() ), 'is_string' ) ) ), 'preview' => esc_url_raw( (string) ( $demo['preview_url'] ?? '' ) ) );
			if ( '' === $query || false !== stripos( $row['name'] . ' ' . $row['category'], $query ) ) {
				$list[] = array_filter( $row, function ( $value ) {
					return '' !== $value;
				} );
			}
		}
		$others = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $plugin ) {
			$slug = strtok( $plugin, '/' );
			if ( isset( self::OTHERS[ $slug ] ) ) {
				$others[] = self::OTHERS[ $slug ];
			}
		}
		$ready = class_exists( 'OCDI\OneClickDemoImport' );
		$out   = array(
			'total'          => count( $list ),
			'demos'          => array_slice( $list, 0, 40 ),
			'importer'       => $ready ? 'One Click Demo Import is active' : 'not active',
			'other_importers' => $others,
			'content_now'    => self::content_now(),
		);
		$missing = array_filter( WMC_Theme::theme_plugins(), function ( $plugin ) {
			return 'active' !== $plugin['state'] && $plugin['required'];
		} );
		if ( $missing ) {
			$out['missing_plugins'] = array_values( $missing );
		}
		$state = self::state();
		if ( $state ) {
			$out['last_import'] = self::report( $state );
		}
		if ( ! $demos ) {
			$out['next_step'] = 'This theme registers no demo that can be started from here.' . ( $others ? ' It may use ' . implode( ' or ', $others ) . ': the user starts that in wp-admin.' : ' Single sections: wmc/elementor-list-blocks.' );
		} elseif ( ! $ready ) {
			$out['next_step'] = 'Install and activate the plugin one-click-demo-import first (wmc/install-plugin), after asking the user.';
		} else {
			$out['next_step'] = 'Show the user what happens: a demo adds pages, posts, menus and many pictures, and usually replaces theme options, menus and front page. Best on an empty or staging site. Then wmc/theme-demo with action "start".';
		}
		return $out;
	}

	private static function content_now() {
		$out = array();
		foreach ( array( 'page', 'post', 'product' ) as $type ) {
			if ( post_type_exists( $type ) ) {
				$out[ $type . 's' ] = (int) wp_count_posts( $type )->publish;
			}
		}
		$out['front_page'] = 'page' === get_option( 'show_on_front' ) ? get_the_title( (int) get_option( 'page_on_front' ) ) : 'latest posts';
		return $out;
	}

	// ------------------------------------------------------------------
	//  State
	// ------------------------------------------------------------------

	/** Read past the cache: the slices run in other requests. */
	public static function state() {
		wp_cache_delete( self::STATE, 'options' );
		wp_cache_delete( 'notoptions', 'options' ); // May say the option does not exist.
		$state = get_option( self::STATE );
		return is_array( $state ) ? $state : null;
	}

	private static function store( array $state ) {
		update_option( self::STATE, $state, false );
	}

	/** Options a demo import tends to replace. */
	private static function watched() {
		return array_unique( array_merge( WMC_Theme_Options::option_names(), array( 'theme_mods_' . get_stylesheet(), 'show_on_front', 'page_on_front', 'page_for_posts', 'blogname', 'blogdescription', 'site_icon', 'sidebars_widgets', 'elementor_active_kit', 'elementor_unfiltered_files_upload', 'elementor_disable_color_schemes', 'elementor_disable_typography_schemes', 'woocommerce_shop_page_id', 'users_can_register', 'default_role' ) ) );
	}

	/** Forget what this request knew: the slices changed the database in requests of their own. */
	private static function forget() {
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_flush_runtime();
	}

	private static function values() {
		self::forget();
		$out = array();
		foreach ( self::watched() as $name ) {
			wp_cache_delete( $name, 'options' );
			$out[ $name ] = get_option( $name, null );
		}
		return $out;
	}

	// ------------------------------------------------------------------
	//  Driving
	// ------------------------------------------------------------------

	/** @return array|WP_Error */
	public static function start( $demo, $has_backup, array $keep ) {
		if ( ! class_exists( 'OCDI\OneClickDemoImport' ) ) {
			return WMC_Tool::error( 'wmc_no_importer', 'The plugin One Click Demo Import is not active.', 'see wmc/theme-inspect with part "demo".' );
		}
		$demos = self::demos();
		if ( ! isset( $demos[ $demo ] ) ) {
			return WMC_Tool::error( 'wmc_no_demo', 'There is no demo ' . $demo . '.', 'see wmc/theme-inspect with part "demo".' );
		}
		$state = self::state();
		if ( $state && 'running' === $state['status'] ) {
			return WMC_Tool::error( 'wmc_running', 'The import of "' . $state['name'] . '" is not finished.', 'go on with action "continue", or end it with action "stop".' );
		}
		$now = self::content_now();
		if ( ! $has_backup && ( $now['pages'] > 1 || $now['posts'] > 1 || ! empty( $now['products'] ) ) ) {
			return WMC_Tool::error( 'wmc_needs_backup', 'This site has content (' . $now['pages'] . ' pages, ' . $now['posts'] . ' posts). A demo import mixes with it and cannot be undone as a whole; wmc/create-backup has no restore.', 'ask the user to make a backup with their host or backup plugin that they can restore, or to use a staging site. When they confirm, send has_backup: true.' );
		}
		$probe = self::call( 'probe' );
		if ( is_wp_error( $probe ) ) {
			return $probe;
		}
		foreach ( array( 'ocdi_importer_data', 'ocdi_importer_data_failed_attachment_imports', 'ocdi_import_menu_mapping', 'ocdi_import_posts_with_nav_block' ) as $old ) {
			delete_transient( $old ); // Left over from an import that broke off, this would be continued instead.
		}
		update_option( self::BEFORE, self::values(), false );
		update_option( self::CREATED, array(), false );
		self::store( array( 'demo' => (int) $demo, 'name' => WMC_Theme::label( $demos[ $demo ]['import_file_name'] ), 'user' => get_current_user_id(), 'status' => 'running', 'phase' => 'content', 'slices' => 0, 'started' => time(), 'beat' => time(), 'keep' => array_values( $keep ), 'messages' => array(), 'theme' => get_stylesheet() ) );
		return self::go_on();
	}

	/** Work for up to about 40 seconds, then answer. */
	public static function go_on() {
		$until = microtime( true ) + 40;
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 180 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$state = self::state();
		if ( ! $state ) {
			return WMC_Tool::error( 'wmc_no_import', 'No import was started.', 'use action "start".' );
		}
		while ( 'running' === $state['status'] && 'settle' !== $state['phase'] && microtime( true ) < $until - self::SLICE / 2 ) {
			$before = $state['slices'];
			$answer = self::call( $state['phase'] );
			$state  = self::state();
			if ( ! $state ) {
				return WMC_Tool::error( 'wmc_no_import', 'The state of the import is gone.' );
			}
			if ( is_wp_error( $answer ) ) {
				// A slow picture can outlast the wait. The slice then still works; only a dead one is a problem.
				if ( $state['slices'] === $before && time() - $state['beat'] > 150 ) {
					$state['status']     = 'stopped';
					$state['messages'][] = 'A step died without an answer. ' . $answer->get_error_message();
					self::store( $state );
				} elseif ( $state['slices'] === $before ) {
					$state['last_try'] = $answer->get_error_message();
				}
				break;
			}
			unset( $state['last_try'] );
			if ( ! empty( $answer['busy'] ) ) {
				sleep( 3 );
			}
		}
		if ( 'running' === $state['status'] && 'settle' === $state['phase'] ) {
			$state = self::finish( $state );
		}
		return self::report( $state );
	}

	public static function stop() {
		$state = self::state();
		if ( ! $state || 'running' !== $state['status'] ) {
			return WMC_Tool::error( 'wmc_no_import', 'No import is running.' );
		}
		delete_transient( 'ocdi_importer_data' );
		$state['status']     = 'stopped';
		$state['messages'][] = 'Stopped on request. What was imported until then is still there.';
		self::store( $state );
		return self::report( $state );
	}

	/** A name of its own for each token: the request that uses it deletes it behind the back of this one. */
	private static function token_name( $token ) {
		return 'wmc_demo_' . md5( wp_hash( $token ) );
	}

	/** One request of the site to its own admin-ajax.php. */
	private static function call( $phase ) {
		$token = bin2hex( random_bytes( 24 ) );
		set_transient( self::token_name( $token ), array( 'user' => get_current_user_id(), 'phase' => $phase ), 3 * MINUTE_IN_SECONDS );
		$body = array( 'action' => 'wmc_demo_step', 'token' => $token, 'phase' => $phase );
		if ( 'customizer' === $phase ) {
			$body['wp_customize'] = 'on'; // Must be there before WordPress loads its plugins.
		}
		$response = wp_remote_post( admin_url( 'admin-ajax.php' ), array( 'timeout' => self::SLICE + 50, 'redirection' => 0, 'sslverify' => apply_filters( 'https_local_ssl_verify', false ), 'body' => $body ) );
		if ( is_wp_error( $response ) ) {
			return WMC_Tool::error( 'wmc_loopback', 'The site could not call itself: ' . $response->get_error_message(), 'the user can run the import under Appearance > Import Demo Data.' );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status || ! preg_match( '/WMC-DEMO:(\{.*\})\s*$/s', wp_remote_retrieve_body( $response ), $match ) ) {
			return WMC_Tool::error( 'wmc_loopback', 'The site refused its own request (status ' . $status . '). A password on the whole site, a firewall or a security plugin can do that.', 'the user can run the import under Appearance > Import Demo Data.' );
		}
		return (array) json_decode( $match[1], true );
	}

	// ------------------------------------------------------------------
	//  One slice, inside admin-ajax.php
	// ------------------------------------------------------------------

	public static function step() {
		$token = isset( $_POST['token'] ) && is_string( $_POST['token'] ) ? $_POST['token'] : ''; // phpcs:ignore WordPress.Security -- the token is the check.
		$phase = isset( $_POST['phase'] ) && is_string( $_POST['phase'] ) ? sanitize_key( $_POST['phase'] ) : ''; // phpcs:ignore WordPress.Security
		$job   = preg_match( '/^[a-f0-9]{48}$/', $token ) ? get_transient( self::token_name( $token ) ) : null;
		if ( ! is_array( $job ) || $job['phase'] !== $phase ) {
			status_header( 403 );
			exit;
		}
		delete_transient( self::token_name( $token ) );
		if ( 'probe' === $phase ) {
			self::answer( array( 'ok' => true ) );
		}

		global $wpdb;
		$lock = 'wmc_demo_' . md5( DB_NAME . $wpdb->prefix );
		if ( '0' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', $lock ) ) ) {
			self::answer( array( 'busy' => true ) );
		}
		$state = self::state();
		if ( ! $state || 'running' !== $state['status'] || $state['phase'] !== $phase || ! isset( self::ACTIONS[ $phase ] ) || (int) $state['user'] !== (int) $job['user'] ) {
			self::answer( array( 'busy' => true ) );
		}
		wp_set_current_user( (int) $job['user'] );
		if ( ! current_user_can( 'import' ) ) {
			self::answer( array( 'error' => 'The user of this connection may not import.' ) );
		}
		// If the importer lost its place, it would start again and double everything, or claim it is done.
		if ( $state['slices'] > 0 && ! get_transient( 'ocdi_importer_data' ) ) {
			$state['status']     = 'stopped';
			$state['messages'][] = 'The importer lost its place (its saved state is gone), so it was not continued. What was imported until then is there.';
			self::store( $state );
			self::answer( array( 'error' => 'state lost' ) );
		}
		$state['beat'] = time();
		self::store( $state );

		foreach ( array( 'ocdi_importer_data', 'ocdi_importer_data_failed_attachment_imports', 'ocdi_import_menu_mapping', 'ocdi_import_posts_with_nav_block' ) as $name ) {
			add_filter( 'expiration_of_transient_' . $name, function () {
				return DAY_IN_SECONDS; // Six minutes otherwise, too short when an agent stops to ask.
			} );
		}
		add_filter( 'ocdi/time_for_one_ajax_call', function () {
			return self::SLICE;
		} );
		add_action( 'wxr_importer.processed.post', function ( $post_id ) {
			self::$made[] = (int) $post_id;
		} );
		$_POST['security']    = wp_create_nonce( 'ocdi-ajax-verification' );
		$_REQUEST['security'] = $_POST['security'];
		$_POST['selected']    = $state['demo'];

		// The importer ends the request itself, so the rest happens on shutdown.
		remove_action( 'shutdown', 'wp_ob_end_flush_all', 1 ); // It would send the answer off before it is read.
		$level = ob_get_level();
		ob_start();
		register_shutdown_function( array( self::class, 'after_slice' ), $level );
		do_action( 'wp_ajax_' . self::ACTIONS[ $phase ] );
		exit;
	}

	/** @var int[] */
	private static $made = array();

	/** Reads what the importer answered and decides what comes next. */
	public static function after_slice( $level ) {
		$text = '';
		while ( ob_get_level() > $level ) {
			$text = ob_get_clean() . $text;
		}
		$state  = self::state();
		$answer = preg_match( '/(\{.*\}|"[^"]*")\s*$/s', trim( $text ), $match ) ? json_decode( $match[1], true ) : null;
		$error  = error_get_last();
		if ( self::$made ) {
			update_option( self::CREATED, array_values( array_unique( array_merge( (array) get_option( self::CREATED, array() ), self::$made ) ) ), false );
		}
		if ( ! $state ) {
			self::answer( array( 'error' => 'no state' ) );
		}
		++$state['slices'];
		$state['beat'] = time();
		$status        = is_array( $answer ) ? ( $answer['status'] ?? '' ) : '';
		if ( 'newAJAX' === $status ) {
			$state['phase'] = 'content';
		} elseif ( 'customizerAJAX' === $status ) {
			$state['phase'] = 'customizer';
		} elseif ( 'afterAllImportAJAX' === $status ) {
			$state['phase'] = 'after';
		} elseif ( is_array( $answer ) && isset( $answer['title'] ) ) {
			$state['phase'] = 'settle';
			if ( isset( $answer['message'] ) && false !== strpos( $answer['message'], 'notice-warning' ) ) {
				foreach ( array_slice( preg_split( '#<br\s*/?>#', $answer['message'] ), 0, 30 ) as $line ) {
					$state['messages'][] = WMC_Theme::label( $line, 200 );
				}
			}
		} else {
			$state['status']     = 'stopped';
			$state['messages'][] = $error && in_array( $error['type'], array( E_ERROR, E_PARSE, E_COMPILE_ERROR ), true )
				? ( false !== strpos( $error['message'], 'WP_Error given' ) ? 'A file of this demo could not be downloaded, and the theme does not catch that. ' : '' ) . 'PHP stopped: ' . WMC_Theme::label( strtok( $error['message'], "\n" ), 250 ) . ' in ' . basename( dirname( $error['file'] ) ) . '/' . basename( $error['file'] ) . ':' . $error['line']
				: 'The importer answered: ' . WMC_Theme::label( is_string( $answer ) ? $answer : ( $text ? $text : 'nothing' ), 250 );
		}
		$state['messages'] = array_values( array_filter( array_unique( $state['messages'] ), 'strlen' ) );
		self::store( $state );
		self::answer( array( 'ok' => true ) );
	}

	private static function answer( array $data ) {
		echo 'WMC-DEMO:' . wp_json_encode( $data ); // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	// ------------------------------------------------------------------
	//  After
	// ------------------------------------------------------------------

	private static function finish( array $state ) {
		// Many themes do the rest (front page, kit) in the next request of the site.
		WMC_Site::fetch( home_url( '/' ), array( 'timeout' => 30 ) );
		$before = (array) get_option( self::BEFORE, array() );
		$now    = self::values();
		foreach ( WMC_Theme_Options::option_names() as $name ) {
			// A failed download of the option file is stored as "nothing" by some themes.
			if ( ! empty( $before[ $name ] ) && empty( $now[ $name ] ) ) {
				update_option( $name, $before[ $name ] );
				$state['messages'][] = 'The import emptied the theme options "' . $name . '" (its file did not arrive). They were put back.';
			}
		}
		$state['changed'] = array_keys( array_filter( $now, function ( $value, $name ) use ( $before ) {
			return maybe_serialize( $value ) !== maybe_serialize( $before[ $name ] ?? null );
		}, ARRAY_FILTER_USE_BOTH ) );
		$state['status']   = 'done';
		$state['finished'] = time();
		self::store( $state );
		if ( $state['keep'] ) {
			self::put_back( $state['keep'] );
			$state = self::state();
		}
		self::repair();
		return $state;
	}

	/** What the user may want back, in their words. */
	private static function groups() {
		return array(
			'front_page'    => array( 'show_on_front', 'page_on_front', 'page_for_posts' ),
			'theme_options' => WMC_Theme_Options::option_names(),
			'menus'         => array( 'theme_mods_' . get_stylesheet() ),
			'site_title'    => array( 'blogname', 'blogdescription', 'site_icon' ),
			'site_design'   => array( 'elementor_active_kit', 'elementor_disable_color_schemes', 'elementor_disable_typography_schemes' ),
			'widgets'       => array( 'sidebars_widgets' ),
			'svg_setting'   => array( 'elementor_unfiltered_files_upload' ),
		);
	}

	public static function put_back( array $what ) {
		$state  = self::state();
		self::forget();
		$before = get_option( self::BEFORE );
		if ( ! $state || ! is_array( $before ) || 'running' === $state['status'] ) {
			return WMC_Tool::error( 'wmc_nothing', 'There is no finished import with settings to put back.' );
		}
		$done = array();
		foreach ( $what as $group ) {
			foreach ( self::groups()[ $group ] ?? array() as $name ) {
				if ( ! array_key_exists( $name, $before ) ) {
					continue;
				}
				if ( null === $before[ $name ] ) {
					delete_option( $name );
				} else {
					update_option( $name, $before[ $name ] );
				}
				$done[] = $name;
				WMC_Theme_Options::announce( $name );
			}
		}
		$state['changed'] = array_values( array_diff( $state['changed'] ?? array(), $done ) );
		$state['kept']    = array_values( array_unique( array_merge( $state['kept'] ?? array(), $what ) ) );
		self::store( $state );
		self::clear_styles();
		return array( 'put_back' => $what, 'options' => $done );
	}

	/** Things that are often left stale after an import and are safe to renew. */
	public static function repair() {
		self::forget();
		$done = array();
		foreach ( WMC_Theme_Options::option_names() as $name ) {
			if ( WMC_Theme_Options::announce( $name ) ) {
				$done[] = 'styles made from ' . $name . ' rebuilt';
			}
		}
		if ( self::clear_styles() ) {
			$done[] = 'Elementor styles cleared';
		}
		WMC_Site::refresh_permalinks();
		$done[] = 'permalinks renewed';
		return $done;
	}

	private static function clear_styles() {
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			return false;
		}
		\Elementor\Plugin::$instance->files_manager->clear_cache();
		return true;
	}

	public static function report( array $state ) {
		wp_cache_delete( self::CREATED, 'options' );
		$created = array_map( 'intval', (array) get_option( self::CREATED, array() ) );
		$types   = array();
		$pages   = array();
		foreach ( $created as $id ) {
			$type = get_post_type( $id );
			if ( $type ) {
				$types[ $type ] = ( $types[ $type ] ?? 0 ) + 1;
				if ( 'page' === $type && count( $pages ) < 30 ) {
					$pages[] = array( 'id' => $id, 'title' => get_the_title( $id ) );
				}
			}
		}
		$out = array(
			'demo'     => $state['name'],
			'status'   => $state['status'],
			'slices'   => $state['slices'],
			'added'    => (object) $types,
			'messages' => array_slice( $state['messages'], 0, 20 ),
		);
		if ( ! empty( $state['last_try'] ) ) {
			$out['last_try'] = $state['last_try'];
		}
		if ( 'running' === $state['status'] ) {
			$out['next_step'] = 'Not finished. Call wmc/theme-demo with action "continue" until status is done; tell the user how far it is.';
			return $out;
		}
		$out['pages'] = $pages;
		if ( 'done' === $state['status'] ) {
			$groups = array();
			foreach ( self::groups() as $group => $names ) {
				if ( array_intersect( $names, $state['changed'] ?? array() ) ) {
					$groups[] = $group;
				}
			}
			$out['settings_replaced'] = $groups;
			$out['kept']              = $state['kept'] ?? array();
			$out['front_page']        = 'page' === get_option( 'show_on_front' ) ? get_the_title( (int) get_option( 'page_on_front' ) ) : 'latest posts';
			$out['next_step']         = 'Tell the user what was replaced (settings_replaced); action "put_back" restores any of these. Then wmc/theme-inspect with part "problems". Texts, people and prices of the demo are samples.';
		} else {
			$out['next_step'] = 'The import stopped early. Read messages, tell the user, and do not start it again on top without asking: that can double the content.';
		}
		return $out;
	}
}

WMC_Theme_Demo::init();
