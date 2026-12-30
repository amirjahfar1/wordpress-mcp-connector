<?php
/**
 * Performance report: what makes the site slow, worst first.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_WP_Performance {

	private static $findings = array();

	public static function init() {
		WMC_Tool::module(
			array(
				'id'      => 'wp_performance',
				'title'   => 'Performance Report',
				'icon'    => '🚀',
				'toggles' => array(
					'read' => array( 'label' => 'Performance Report', 'desc' => 'Server, database, options, scheduled tasks and one page, with a score and what to fix.', 'badge' => 'read' ),
				),
				'prompt'  => 'wmc/performance-report measures from the server itself, so it knows nothing about the visitor\'s network or Core Web Vitals; say so. Fix the worst finding first and run it again.',
			)
		);
		add_action( 'wmc_register_tools', array( self::class, 'register' ) );
	}

	public static function register() {
		WMC_Tool::register(
			'wmc/performance-report',
			array(
				'label'       => 'Performance Report',
				'description' => 'Check the server, database, autoloaded options, scheduled tasks, caching and one page of the site. Returns a score from 0 to 100 and findings with the fix, worst first. Changes nothing.',
				'properties'  => array(
					'url'  => array( 'type' => 'string', 'description' => 'Page to measure. Default: the home page.' ),
					'page' => array( 'type' => 'boolean', 'default' => true, 'description' => 'false skips loading a page.' ),
				),
				'readonly'    => true,
				'toggle'      => array( 'wp_performance', 'read' ),
				'permission'  => function () {
					return current_user_can( 'manage_options' );
				},
				'execute'     => array( self::class, 'report' ),
			)
		);
	}

	private static function finding( $points, $area, $text, $fix ) {
		self::$findings[] = array( 'impact' => $points >= 12 ? 'high' : ( $points >= 6 ? 'medium' : 'low' ), 'area' => $area, 'finding' => $text, 'fix' => $fix, 'points' => $points );
	}

	public static function report( array $input ) {
		self::$findings = array();
		if ( isset( $input['url'] ) && ! WMC_Site::is_own_url( WMC_Site::absolute_url( $input['url'] ) ) ) {
			return WMC_Tool::error( 'wmc_not_this_site', 'Only pages of this site can be measured.', 'use an address that starts with ' . home_url() . '.' );
		}
		$out = array( 'server' => self::server(), 'database' => self::database(), 'wordpress' => self::wordpress() );
		if ( $input['page'] ?? true ) {
			$out['page'] = self::page( $input['url'] ?? home_url( '/' ) );
		}
		usort( self::$findings, function ( $a, $b ) {
			return $b['points'] - $a['points'];
		} );
		$score    = max( 0, 100 - array_sum( array_column( self::$findings, 'points' ) ) );
		$findings = array_map( function ( $row ) {
			unset( $row['points'] );
			return $row;
		}, self::$findings );
		return array( 'score' => $score, 'findings' => $findings ) + $out;
	}

	private static function server() {
		$opcache = function_exists( 'opcache_get_status' ) ? @opcache_get_status( false ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$opcache = is_array( $opcache ) && ! empty( $opcache['opcache_enabled'] );
		$memory  = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
			self::finding( 8, 'server', 'PHP ' . PHP_VERSION . ' is old and slower than current versions.', 'Switch to PHP 8.2 or newer in the hosting panel, after checking the plugins.' );
		}
		if ( ! $opcache && 'cli-server' !== PHP_SAPI && 'cli' !== PHP_SAPI ) {
			self::finding( 15, 'server', 'PHP OPcache is off or cannot be seen: every request may compile all code again.', 'Ask the hosting company to enable OPcache.' );
		}
		if ( $memory > 0 && $memory < 134217728 ) {
			self::finding( 5, 'server', 'PHP may only use ' . size_format( $memory ) . ' of memory.', 'Raise memory_limit to 256M.' );
		}
		return array(
			'php'                 => PHP_VERSION,
			'opcache'             => $opcache,
			'memory_limit'        => (string) ini_get( 'memory_limit' ),
			'max_execution_time'  => (int) ini_get( 'max_execution_time' ),
			'image_library'       => class_exists( 'Imagick' ) ? 'Imagick' : ( function_exists( 'gd_info' ) ? 'GD' : 'none' ),
			'peak_memory_of_this_request' => size_format( memory_get_peak_usage( true ) ),
		);
	}

	private static function database() {
		global $wpdb;
		$tables = array();
		$total  = 0;
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ), ARRAY_A ) as $row ) {
			$bytes                  = (int) $row['Data_length'] + (int) $row['Index_length'];
			$tables[ $row['Name'] ] = $bytes;
			$total                 += $bytes;
		}
		arsort( $tables );

		$marks    = function_exists( 'wp_autoload_values_to_autoload' ) ? wp_autoload_values_to_autoload() : array( 'yes' );
		$in       = "'" . implode( "','", array_map( 'esc_sql', $marks ) ) . "'";
		$autoload = $wpdb->get_row( "SELECT COUNT(*) AS n, SUM(LENGTH(option_value)) AS bytes FROM {$wpdb->options} WHERE autoload IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL
		$biggest  = $wpdb->get_results( "SELECT option_name, LENGTH(option_value) AS bytes FROM {$wpdb->options} WHERE autoload IN ({$in}) ORDER BY bytes DESC LIMIT 10", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		$bytes    = (int) $autoload->bytes;
		if ( $bytes > 800000 ) {
			self::finding( $bytes > 3000000 ? 15 : 8, 'database', size_format( $bytes ) . ' of options are loaded on every request.', 'Look at the biggest ones below. If one belongs to a plugin that is gone, ask the user before removing it.' );
		}
		$expired = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d", $wpdb->esc_like( '_transient_timeout_' ) . '%', time() ) );
		if ( $expired > 200 ) {
			self::finding( 3, 'database', $expired . ' expired temporary values are still stored.', 'wmc/clear-cache removes them.' );
		}
		$revisions = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'" );
		$posts     = max( 1, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN ('post','page','product')" ) );
		if ( $revisions > 1000 && $revisions / $posts > 15 ) {
			self::finding( 3, 'database', $revisions . ' old versions of posts are stored, about ' . round( $revisions / $posts ) . ' per entry.', 'Set WP_POST_REVISIONS to 10 in wp-config.php (site owner).' );
		}
		return array(
			'size'               => size_format( $total ),
			'biggest_tables'     => array_map( 'size_format', array_slice( $tables, 0, 8, true ) ),
			'autoloaded_options' => array( 'count' => (int) $autoload->n, 'size' => size_format( $bytes ), 'biggest' => array_map( function ( $row ) {
				return $row['option_name'] . ' (' . size_format( (int) $row['bytes'] ) . ')';
			}, $biggest ) ),
			'expired_transients' => $expired,
			'revisions'          => $revisions,
		);
	}

	private static function wordpress() {
		$plugins = (array) get_option( 'active_plugins' );
		if ( count( $plugins ) > 35 ) {
			self::finding( 6, 'wordpress', count( $plugins ) . ' plugins are active.', 'Ask the user which are no longer needed.' );
		}
		$late = 0;
		$jobs = 0;
		foreach ( (array) _get_cron_array() as $time => $hooks ) {
			foreach ( (array) $hooks as $events ) {
				$jobs += count( $events );
				$late += $time < time() - 30 * MINUTE_IN_SECONDS ? count( $events ) : 0;
			}
		}
		if ( $late > 3 ) {
			self::finding( 7, 'wordpress', $late . ' scheduled tasks are more than 30 minutes late.', defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'WP-Cron is switched off in wp-config.php; the server needs a real cron job that calls wp-cron.php.' : 'The site has few visitors or cannot call itself; set up a real cron job.' );
		}
		$cache = wp_using_ext_object_cache();
		if ( ! $cache && class_exists( 'WooCommerce' ) ) {
			self::finding( 4, 'wordpress', 'A shop without a persistent object cache asks the database the same things again and again.', 'Ask the hosting company for Redis or Memcached.' );
		}
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && 'production' === wp_get_environment_type() ) {
			self::finding( 4, 'wordpress', 'WP_DEBUG is on, although this is a live site.', 'Switch it off in wp-config.php (site owner).' );
		}
		return array(
			'version'                 => get_bloginfo( 'version' ),
			'active_plugins'          => count( $plugins ),
			'persistent_object_cache' => (bool) $cache,
			'page_cache_file'         => file_exists( WP_CONTENT_DIR . '/advanced-cache.php' ),
			'scheduled_tasks'         => $jobs,
			'late_tasks'              => $late,
		);
	}

	private static function page( $url ) {
		$first = WMC_Site::fetch( $url, array( 'timeout' => 30 ) );
		if ( is_wp_error( $first ) ) {
			return array( 'error' => $first->get_error_message() );
		}
		if ( 200 !== $first['status'] ) {
			return array( 'url' => $first['url'], 'status' => $first['status'], 'error' => 'The page did not load normally, so it was not measured.' );
		}
		$second = WMC_Site::fetch( $first['url'], array( 'timeout' => 30 ) ); // A page cache shows on the second visit.
		$ms     = is_wp_error( $second ) ? $first['ms'] : min( $first['ms'], $second['ms'] );
		$html   = $first['body'];
		$assets = array( 'scripts' => array(), 'styles' => array(), 'images' => array() );
		preg_match_all( '#<script\b[^>]*\bsrc=["\']([^"\']+)#i', $html, $scripts );
		preg_match_all( '#<link\b[^>]*rel=["\']stylesheet["\'][^>]*>#i', $html, $links );
		preg_match_all( '#<img\b[^>]*>#i', $html, $images );
		$assets['scripts'] = array_unique( $scripts[1] );
		foreach ( $links[0] as $tag ) {
			if ( preg_match( '#href=["\']([^"\']+)#i', $tag, $href ) ) {
				$assets['styles'][] = $href[1];
			}
		}
		$no_size   = 0;
		$no_lazy   = 0;
		$heavy     = array();
		$no_alt    = 0;
		$positions = 0;
		foreach ( $images[0] as $tag ) {
			++$positions;
			$no_size += preg_match( '#\bwidth=#i', $tag ) && preg_match( '#\bheight=#i', $tag ) ? 0 : 1;
			$no_lazy += $positions > 3 && ! preg_match( '#loading=["\']lazy#i', $tag ) ? 1 : 0;
			$no_alt  += preg_match( '#\balt=#i', $tag ) ? 0 : 1;
			if ( preg_match( '#\bsrc=["\']([^"\']+)#i', $tag, $src ) ) {
				$assets['images'][] = $src[1];
				$file               = self::local_file( $src[1] );
				if ( $file && filesize( $file ) > 400000 ) {
					$heavy[ $src[1] ] = size_format( filesize( $file ) );
				}
			}
		}
		$local = 0;
		$files = 0;
		foreach ( array_merge( $assets['scripts'], $assets['styles'] ) as $src ) {
			$file = self::local_file( $src );
			if ( $file ) {
				$local += filesize( $file );
				++$files;
			}
		}

		if ( $ms > 800 ) {
			self::finding( $ms > 2500 ? 20 : ( $ms > 1500 ? 12 : 7 ), 'page', 'The server needs ' . $ms . ' ms to build the page.', file_exists( WP_CONTENT_DIR . '/advanced-cache.php' ) ? 'A page cache is installed but this page still takes long; check that it is not excluded.' : 'Set up a page cache (hosting cache or a cache plugin).' );
		}
		$count = count( $assets['scripts'] ) + count( $assets['styles'] );
		if ( $count > 40 ) {
			self::finding( $count > 80 ? 10 : 6, 'page', $count . ' script and style files are loaded.', 'Remove plugins that are not needed on this page, or let the cache plugin combine and delay them.' );
		}
		if ( strlen( $html ) > 400000 ) {
			self::finding( 5, 'page', 'The HTML alone has ' . size_format( strlen( $html ) ) . '.', 'Shorten the page or split it.' );
		}
		if ( $heavy ) {
			self::finding( min( 15, 5 + 2 * count( $heavy ) ), 'page', count( $heavy ) . ' images on this page are larger than 400 KB.', 'Make smaller copies with wmc/resize-media (format webp) and use those.' );
		}
		if ( $no_size > 2 ) {
			self::finding( 3, 'page', $no_size . ' images have no width and height, so the page jumps while loading.', 'Insert them again from the media library, or set the size in the builder.' );
		}
		if ( $no_lazy > 5 ) {
			self::finding( 3, 'page', $no_lazy . ' images further down load at once instead of when needed.', 'Check whether the theme or a plugin switches lazy loading off.' );
		}
		$headers = array_change_key_case( $first['headers'] );
		$cache   = array();
		foreach ( array( 'x-cache', 'cf-cache-status', 'x-litespeed-cache', 'x-proxy-cache', 'x-wp-super-cache', 'x-rocket-nginx-serving-static', 'age', 'cache-control' ) as $name ) {
			if ( isset( $headers[ $name ] ) ) {
				$cache[ $name ] = is_array( $headers[ $name ] ) ? implode( ', ', $headers[ $name ] ) : $headers[ $name ];
			}
		}
		return array(
			'url'                    => $first['url'],
			'first_load_ms'          => $first['ms'],
			'second_load_ms'         => is_wp_error( $second ) ? null : $second['ms'],
			'html_size'              => size_format( strlen( $html ) ),
			'scripts'                => count( $assets['scripts'] ),
			'styles'                 => count( $assets['styles'] ),
			'own_script_style_size'  => size_format( $local ) . ' in ' . $files . ' files, before compression',
			'images'                 => count( $images[0] ),
			'images_without_size'    => $no_size,
			'images_without_alt'     => $no_alt,
			'heavy_images'           => array_slice( $heavy, 0, 15, true ),
			'cache_headers'          => $cache,
		);
	}

	/** The file behind an address of this site, or ''. */
	public static function local_file( $src ) {
		$src = WMC_Site::absolute_url( html_entity_decode( $src ) );
		if ( ! WMC_Site::is_own_url( $src ) ) {
			return '';
		}
		$path = rawurldecode( (string) wp_parse_url( $src, PHP_URL_PATH ) );
		foreach ( array( content_url() => WP_CONTENT_DIR, site_url() => untrailingslashit( ABSPATH ) ) as $base => $folder ) {
			$base = (string) wp_parse_url( $base, PHP_URL_PATH );
			if ( '' === $base || 0 === strpos( $path, $base . '/' ) ) {
				$file = $folder . substr( $path, strlen( $base ) );
				if ( false === strpos( $file, '..' ) && is_file( $file ) ) {
					return $file;
				}
			}
		}
		return '';
	}
}

WMC_WP_Performance::init();
