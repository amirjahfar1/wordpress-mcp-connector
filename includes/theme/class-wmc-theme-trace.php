<?php
/**
 * Loads a public page once and notes which files, templates and options it was made from.
 *
 * The address carries a random, short-lived token. With it the page is built as for any visitor,
 * while this class listens. Without a valid token nothing here runs.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Theme_Trace {

	private static $seen = array( 'options' => array(), 'built' => array(), 'files' => array(), 'template' => '', 'page' => 0, 'kind' => '' );

	/** Runs while plugins load, so before the theme. */
	public static function boot() {
		$token = isset( $_GET['wmc_trace'] ) && is_string( $_GET['wmc_trace'] ) ? $_GET['wmc_trace'] : ''; // phpcs:ignore WordPress.Security -- compared with a stored random value.
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			return;
		}
		$job = get_transient( 'wmc_trace_' . $token );
		if ( ! is_array( $job ) || ! isset( $job['wait'] ) ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		if ( ! empty( $job['stylesheet'] ) ) { // Try a theme without switching to it.
			add_filter( 'stylesheet', function () use ( $job ) {
				return $job['stylesheet'];
			} );
			add_filter( 'pre_option_stylesheet', function () use ( $job ) {
				return $job['stylesheet'];
			} );
		}
		add_action( 'wp', array( self::class, 'listen' ), 0 );
		add_action( 'shutdown', function () use ( $token ) {
			$seen = self::$seen;
			foreach ( array( 'options', 'built', 'files' ) as $list ) {
				$seen[ $list ] = array_keys( $seen[ $list ] );
			}
			$error        = error_get_last();
			$seen['error'] = $error && in_array( $error['type'], array( E_ERROR, E_PARSE, E_COMPILE_ERROR, E_USER_ERROR ), true ) ? $error['message'] : '';
			set_transient( 'wmc_trace_' . $token, $seen, 5 * MINUTE_IN_SECONDS );
		}, 0 );
	}

	public static function listen() {
		self::$seen['page'] = is_singular() || is_front_page() ? get_queried_object_id() : 0;
		foreach ( array( 'is_front_page', 'is_home', 'is_singular', 'is_archive', 'is_search', 'is_404' ) as $kind ) {
			if ( $kind() ) {
				self::$seen['kind'] = str_replace( array( 'is_', '_' ), array( '', ' ' ), $kind );
				break;
			}
		}
		add_filter( 'pre_option', function ( $value, $name ) {
			self::$seen['options'][ $name ] = true;
			return $value;
		}, 10, 2 );
		add_action( 'elementor/frontend/before_get_builder_content', function ( $document ) {
			if ( is_object( $document ) && method_exists( $document, 'get_main_id' ) ) {
				self::$seen['built'][ $document->get_main_id() ] = true;
			}
		} );
		add_filter( 'template_include', function ( $file ) {
			self::$seen['template'] = (string) $file;
			return $file;
		}, PHP_INT_MAX );
		add_action( 'wp_before_load_template', function ( $file ) {
			self::$seen['files'][ (string) $file ] = true;
		} );
	}

	/** @return array|WP_Error What listen() saw, plus status and body of the page. */
	public static function run( $url, $stylesheet = '' ) {
		$token = bin2hex( random_bytes( 16 ) );
		set_transient( 'wmc_trace_' . $token, array( 'wait' => 1, 'stylesheet' => $stylesheet ), 5 * MINUTE_IN_SECONDS );
		$page = WMC_Site::fetch( add_query_arg( 'wmc_trace', $token, WMC_Site::absolute_url( $url ) ), array( 'timeout' => 30 ) );
		wp_cache_delete( '_transient_wmc_trace_' . $token, 'options' ); // Written by the other request.
		$seen = get_transient( 'wmc_trace_' . $token );
		delete_transient( 'wmc_trace_' . $token );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		if ( ! is_array( $seen ) || isset( $seen['wait'] ) ) {
			return WMC_Tool::error( 'wmc_no_trace', 'The page answered (status ' . $page['status'] . '), but not through WordPress: probably a page cache.', 'clear the cache with wmc/clear-cache, or switch page caching off for a moment.' );
		}
		return $seen + array( 'status' => $page['status'], 'body' => $page['body'] );
	}

	// ------------------------------------------------------------------
	//  Did a change show?
	// ------------------------------------------------------------------

	/** The page and its own style files, for compare(). */
	public static function snapshot( $url ) {
		$mark = 'f' . wp_rand( 100000, 999999 );
		$page = WMC_Site::fetch( add_query_arg( 'wmc_fresh', $mark, WMC_Site::absolute_url( $url ) ), array( 'timeout' => 25 ) );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		$body = preg_replace( array( '/' . $mark . '/', '/\b[0-9a-f]{10,}\b/', '/\b\d{9,}\b/', '/([?&]ver=)[^"\'&]*/' ), array( '', '', '', '$1' ), $page['body'] );
		$css  = array();
		preg_match_all( '#<link[^>]+href=["\']([^"\']+\.css)[^"\']*["\']#i', $page['body'], $links );
		foreach ( array_unique( $links[1] ) as $link ) {
			$file = self::file_of( $link );
			if ( $file ) {
				$css[ $file ] = md5_file( ABSPATH . $file );
			}
		}
		return array( 'status' => $page['status'], 'lines' => array_count_values( array_map( 'trim', preg_split( '/(?<=>)|\n/', $body ) ) ), 'css' => $css );
	}

	/** Path of a style file of this site, or ''. */
	private static function file_of( $url ) {
		$path = wp_parse_url( $url, PHP_URL_PATH );
		$base = (string) wp_parse_url( site_url( '/' ), PHP_URL_PATH );
		if ( ! $path || ! WMC_Site::is_own_url( WMC_Site::absolute_url( $url ) ) || 0 !== strpos( $path, $base ) ) {
			return '';
		}
		$file = WMC_Site::file( rawurldecode( substr( $path, strlen( $base ) ) ) );
		return is_wp_error( $file ) || ! is_file( ABSPATH . $file ) ? '' : $file;
	}

	/** What is different after a change. Two snapshots before it show what always differs. */
	public static function compare( $one, $two, $after ) {
		if ( is_wp_error( $one ) || is_wp_error( $two ) || is_wp_error( $after ) ) {
			return array( 'result' => 'could not check', 'why' => 'The site cannot load its own page. Look at it in a browser.' );
		}
		if ( $after['status'] >= 500 && $one['status'] < 500 ) {
			return array( 'result' => 'broken', 'status' => $after['status'] );
		}
		$noise = array_keys( array_diff_assoc( $one['lines'], $two['lines'] ) + array_diff_assoc( $two['lines'], $one['lines'] ) );
		$lines = array_diff_key( array_diff_assoc( $one['lines'], $after['lines'] ) + array_diff_assoc( $after['lines'], $one['lines'] ), array_flip( $noise ) );
		$css   = array_keys( array_diff_assoc( $after['css'], $one['css'] ) );
		if ( ! $lines && ! $css ) {
			return array( 'result' => 'saved, but nothing changed on this page', 'why' => 'The setting may belong to other pages, need another setting, or be overruled by the page or by Elementor. wmc/theme-inspect with url shows what this page is made from.' );
		}
		return array_filter( array( 'result' => 'visible', 'html' => $lines ? count( $lines ) . ' pieces changed' : '', 'css_files' => $css ) );
	}
}

WMC_Theme_Trace::boot();
