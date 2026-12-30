<?php
/**
 * Shared helpers of the WordPress management tools: hiding secrets, reading the site's
 * own pages the way a visitor sees them, and deciding which files may be touched.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Site {

	// ------------------------------------------------------------------
	//  Hiding secrets
	// ------------------------------------------------------------------

	const HIDDEN = '(hidden)';

	/** Password hashes, live keys and private keys inside any text. */
	public static function mask_text( $text ) {
		$masked = preg_replace(
			array(
				'#\$[PH]\$[./0-9A-Za-z]{20,}#',
				'#\$wp\$2[axy]\$\d\d\$[./0-9A-Za-z]{20,}#',
				'#\$2[axy]\$\d\d\$[./0-9A-Za-z]{20,}#',
				'#\$argon2\w+\$[^\s"\'<;]+#',
				'#\$generic\$[\w-]{10,}#',
				'#\b(sk|rk|pk)_(live|test)_\w{8,}#',
				'#\bwhsec_\w{8,}#',
				'#\bAKIA[0-9A-Z]{16}\b#',
				'#-----BEGIN [A-Z ]*PRIVATE KEY-----.*?(-----END [A-Z ]*PRIVATE KEY-----|$)#s',
			),
			self::HIDDEN,
			(string) $text
		);
		return null === $masked ? self::HIDDEN : $masked;
	}

	/** Hide secrets anywhere inside a value, by key name and by look. */
	public static function mask( $data ) {
		if ( is_object( $data ) ) {
			$data = (array) json_decode( (string) wp_json_encode( $data ), true );
		}
		if ( is_string( $data ) ) {
			return self::mask_packed( $data );
		}
		if ( ! is_array( $data ) ) {
			return $data;
		}
		// Rows such as { id: "api_secret", value: "..." } name the secret next to it.
		foreach ( array( 'id', 'name', 'key', 'option_name', 'meta_key' ) as $label ) {
			if ( isset( $data[ $label ] ) && is_string( $data[ $label ] ) && WMC_Log::is_secret( $data[ $label ] ) ) {
				foreach ( array( 'value', 'option_value', 'meta_value', 'default' ) as $field ) {
					if ( ! empty( $data[ $field ] ) ) {
						$data[ $field ] = self::HIDDEN;
					}
				}
			}
		}
		foreach ( $data as $key => $value ) {
			if ( is_string( $key ) && WMC_Log::is_secret( $key ) && ! is_bool( $value ) && ! empty( $value ) ) {
				$data[ $key ] = self::HIDDEN;
			} else {
				$data[ $key ] = self::mask( $value );
			}
		}
		return $data;
	}

	/** Serialized or JSON text keeps its form unless it holds a secret. */
	private static function mask_packed( $text ) {
		$inner = null;
		if ( is_serialized( $text ) ) {
			$inner = @unserialize( $text, array( 'allowed_classes' => false ) ); // phpcs:ignore
		} elseif ( preg_match( '#^\s*[\[{]#', $text ) ) {
			$inner = json_decode( $text, true );
		}
		if ( is_object( $inner ) ) {
			$inner = (array) $inner;
		}
		if ( is_array( $inner ) ) {
			$masked = self::mask( $inner );
			if ( $masked !== $inner && false !== strpos( (string) wp_json_encode( $masked ), self::HIDDEN ) ) {
				return (string) wp_json_encode( $masked, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			}
			return $text;
		}
		return self::mask_text( $text );
	}

	// ------------------------------------------------------------------
	//  The site as a visitor sees it
	// ------------------------------------------------------------------

	/**
	 * After a permalink setting changed. This request still knows categories and plugin pages
	 * under their old addresses, so the rules are built again by the next one.
	 */
	public static function refresh_permalinks() {
		global $wp_rewrite;
		$wp_rewrite->init();
		flush_rewrite_rules(); // Also writes .htaccess.
		delete_option( 'rewrite_rules' );
	}

	/** Is this address on this site? */
	public static function is_own_url( $url ) {
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true ) || isset( $parts['user'] ) ) {
			return false;
		}
		foreach ( array( home_url(), site_url() ) as $own ) {
			$own = wp_parse_url( $own );
			if ( strtolower( $own['host'] ) === strtolower( $parts['host'] ) && self::port( $own ) === self::port( $parts ) ) {
				return true;
			}
		}
		return false;
	}

	/** http and https of the same host count as the same place. */
	private static function port( array $parts ) {
		return isset( $parts['port'] ) && ! in_array( (int) $parts['port'], array( 80, 443 ), true ) ? (int) $parts['port'] : 0;
	}

	public static function absolute_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		if ( 0 === strpos( $url, '//' ) ) {
			return set_url_scheme( 'http:' . $url, wp_parse_url( home_url(), PHP_URL_SCHEME ) );
		}
		if ( ! preg_match( '#^[a-z][a-z0-9+.-]*:#i', $url ) ) {
			$home = wp_parse_url( home_url() );
			$root = $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
			$url  = '/' === $url[0] ? $root . $url : home_url( '/' . $url );
		}
		return $url;
	}

	/**
	 * Load a page of this site without any login. Follows redirects only while they stay here.
	 * Returns status, url, headers, body, ms, redirects, or WP_Error.
	 */
	public static function fetch( $url, array $args = array() ) {
		$url = self::absolute_url( $url );
		if ( ! self::is_own_url( $url ) ) {
			return WMC_Tool::error( 'wmc_not_this_site', 'Only pages of this site can be loaded.', 'use an address that starts with ' . home_url() . '.' );
		}
		$follow    = $args['follow'] ?? 5;
		$redirects = array();
		$start     = microtime( true );
		do {
			$response = wp_remote_request(
				$url,
				array(
					'method'              => $args['method'] ?? 'GET',
					'timeout'             => $args['timeout'] ?? 15,
					'redirection'         => 0,
					'sslverify'           => apply_filters( 'https_local_ssl_verify', false ),
					'limit_response_size' => $args['limit'] ?? 5242880,
					'user-agent'          => 'Mozilla/5.0 (compatible; WordPress-MCP-Connector)',
				)
			);
			if ( is_wp_error( $response ) ) {
				return WMC_Tool::error( 'wmc_unreachable', 'The site could not load its own page: ' . $response->get_error_message(), 'this usually means the server blocks requests to itself. Open the page in a browser instead.' );
			}
			$status   = (int) wp_remote_retrieve_response_code( $response );
			$location = wp_remote_retrieve_header( $response, 'location' );
			$location = is_array( $location ) ? end( $location ) : $location;
			if ( $status < 300 || $status > 399 || ! $location || ! $follow-- ) {
				break;
			}
			$next        = self::absolute_url( $location );
			$redirects[] = array( 'status' => $status, 'to' => $next );
			if ( ! self::is_own_url( $next ) ) {
				break;
			}
			$url = $next;
		} while ( true );

		return array(
			'status'    => $status,
			'url'       => $url,
			'headers'   => $response['headers'] instanceof Traversable ? iterator_to_array( $response['headers'] ) : (array) $response['headers'],
			'body'      => wp_remote_retrieve_body( $response ),
			'ms'        => (int) round( ( microtime( true ) - $start ) * 1000 ),
			'redirects' => $redirects,
		);
	}

	// ------------------------------------------------------------------
	//  Files
	// ------------------------------------------------------------------

	/** Path relative to the WordPress folder, or WP_Error. The file or folder must exist and really be inside. */
	public static function file( $path ) {
		$path = str_replace( '\\', '/', trim( (string) $path ) );
		$root = trailingslashit( str_replace( '\\', '/', realpath( ABSPATH ) ) );
		if ( 0 === strpos( $path, $root ) ) {
			$path = substr( $path, strlen( $root ) );
		} elseif ( 0 === strpos( $path, str_replace( '\\', '/', ABSPATH ) ) ) {
			$path = substr( $path, strlen( ABSPATH ) );
		}
		$path = trim( $path, '/' );
		if ( false !== strpos( $path, "\0" ) || preg_match( '#(^|/)\.\.(/|$)#', $path ) ) {
			return WMC_Tool::error( 'wmc_path', 'The path may not contain "..".', 'give a path relative to the WordPress folder, for example wp-content/themes/mytheme/style.css.' );
		}
		$real = realpath( ABSPATH . $path );
		if ( ! $real ) {
			return WMC_Tool::error( 'wmc_not_found', 'There is no file or folder ' . $path . '.', 'use wmc/list-files or wmc/search-files to find it.' );
		}
		$real = str_replace( '\\', '/', $real );
		if ( 0 !== strpos( trailingslashit( $real ), $root ) ) {
			return WMC_Tool::error( 'wmc_path', $path . ' really lives outside the WordPress folder.' );
		}
		return ltrim( substr( $real, strlen( rtrim( $root, '/' ) ) ), '/' );
	}

	/** Files that hold keys, passwords or whole copies of the database. */
	public static function is_secret_file( $path ) {
		return (bool) preg_match( '#(^|/)(wp-config[^/]*|\.env[^/]*|\.htpasswd|auth\.json|\.my\.cnf|id_[a-z0-9]+|\.git-credentials|\.npmrc)$|\.(sql|pem|key|p12|pfx|kdbx)(\.(gz|zip|bz2))?$|(^|/)(wmc-backups|wmc-quarantine|\.git|\.ssh)(/|$)#i', $path );
	}

	public static function own_folder() {
		$own  = str_replace( '\\', '/', (string) realpath( WMC_PLUGIN_DIR ) );
		$root = trailingslashit( str_replace( '\\', '/', (string) realpath( ABSPATH ) ) );
		return 0 === strpos( $own, $root ) ? substr( $own, strlen( $root ) ) : plugin_basename( WMC_PLUGIN_DIR );
	}

	public static function is_core_file( $path ) {
		return (bool) preg_match( '#^(wp-admin|wp-includes)(/|$)|^(index|xmlrpc|wp-(activate|blog-header|comments-post|cron|links-opml|load|login|mail|settings|signup|trackback))\.php$#i', $path );
	}

	/** Null when an AI may change this file, otherwise the reason it may not. */
	public static function refuse_file( $path ) {
		if ( '' === $path || in_array( strtolower( $path ), array( 'wp-content', 'wp-content/plugins', 'wp-content/themes', 'wp-content/uploads', 'wp-content/mu-plugins' ), true ) ) {
			return WMC_Tool::error( 'wmc_protected', 'This folder is too important to change as a whole.', 'name one file or a folder deeper inside.' );
		}
		if ( self::is_secret_file( $path ) ) {
			return WMC_Tool::error( 'wmc_protected', $path . ' can hold passwords or keys and is not touched by this tool.', 'ask the site owner to change it over FTP or the hosting panel.' );
		}
		if ( 0 === strpos( $path . '/', self::own_folder() . '/' ) ) {
			return WMC_Tool::error( 'wmc_protected', 'The files of this connector cannot be changed through itself.' );
		}
		if ( self::is_core_file( $path ) ) {
			return WMC_Tool::error( 'wmc_protected', $path . ' belongs to WordPress itself; the next update would overwrite any change.', 'put the code in a child theme or a small plugin instead.' );
		}
		if ( preg_match( '#(^|/)(\.htaccess|\.user\.ini|php\.ini)$#i', $path ) ) {
			return WMC_Tool::error( 'wmc_protected', 'Server settings files can take the whole site down.', 'use wmc/manage-htaccess for .htaccess.' );
		}
		return null;
	}

	/**
	 * Run a file change and take it back if the site stops working.
	 * $change returns true or WP_Error; $revert puts the old state back.
	 * Returns WP_Error or a sentence about the check.
	 */
	public static function with_health_check( $check, callable $change, callable $revert ) {
		$before = $check ? self::health() : null;
		$done   = $change();
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		if ( ! $check ) {
			return 'Not needed for this kind of file.';
		}
		if ( null === $before ) {
			return 'Not checked: the server cannot load its own pages. Open the site and check it.';
		}
		$after = self::health();
		if ( $before && ! $after ) {
			$back = $revert();
			return WMC_Tool::error( 'wmc_site_broken', 'The change made the site fail with a server error' . ( is_wp_error( $back ) ? ', and it could NOT be taken back: ' . $back->get_error_message() : ', so it was taken back.' ), 'look at wmc/get-error-logs, correct the code and try again.' );
		}
		return $before ? 'The site still loads.' : 'The site already returned a server error before this change.';
	}

	/** True: loads. False: server error. Null: cannot tell. */
	private static function health() {
		$known = null;
		foreach ( array( home_url( '/' ), wp_login_url() ) as $url ) {
			$page = self::fetch( add_query_arg( 'wmc_check', wp_rand(), $url ), array( 'timeout' => 10, 'limit' => 262144 ) );
			if ( is_wp_error( $page ) ) {
				continue;
			}
			if ( $page['status'] >= 500 ) {
				return false;
			}
			$known = true;
		}
		return $known;
	}

	public static function forget_compiled( $path ) {
		clearstatcache( true, ABSPATH . $path );
		if ( function_exists( 'opcache_invalidate' ) && preg_match( '#\.php$#i', $path ) ) {
			@opcache_invalidate( ABSPATH . $path, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
	}
}
