<?php
/**
 * Security: scan, hardening switches, access log.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_WP_Security {

	const OPTION = 'wmc_hardening';

	public static function init() {
		WMC_Tool::module(
			array(
				'id'      => 'wp_security',
				'title'   => 'Security Scan and Hardening',
				'icon'    => '🛡️',
				'toggles' => array(
					'scan'   => array( 'label' => 'Security Scan and Status', 'desc' => 'Look for changed WordPress files, suspicious code, weak settings and old software. Changes nothing.', 'badge' => 'read' ),
					'harden' => array( 'label' => 'Hardening Switches', 'desc' => 'Block XML-RPC and user listing, hide the version, and similar. Can be undone.', 'badge' => 'write' ),
					'logs'   => array( 'label' => 'Search Access Logs', 'desc' => 'Search the web server log. Shows visitors\' IP addresses.', 'badge' => 'read' ),
				),
				'prompt'  => 'wmc/security-scan finds hints, not proof: read a suspicious file before calling it malware, and do not delete it, use wmc/quarantine-file after the user agreed. It is no replacement for a malware service. After a finding, wmc/search-access-log can show which request created it.',
			)
		);
		add_action( 'wmc_register_tools', array( self::class, 'register' ) );
		self::apply();
	}

	public static function can() {
		return current_user_can( 'manage_options' ) && ( ! is_multisite() || is_super_admin() );
	}

	/** name => array( label, what may stop working ) */
	private static function switches() {
		return array(
			'block_xmlrpc'        => array( 'Block XML-RPC (xmlrpc.php) and pingbacks', 'The WordPress mobile app with old sign-in, Jetpack and some remote publishing tools need it.' ),
			'hide_version'        => array( 'Do not show the WordPress version in the page source', '' ),
			'block_user_listing'  => array( 'Visitors cannot list user names through ?author=1, the REST API or the sitemap', 'A headless front end that shows authors through the REST API.' ),
			'hide_login_errors'   => array( 'The sign-in form does not say whether the user name or the password was wrong', '' ),
			'disable_file_editor' => array( 'Switch off the theme and plugin code editor in WordPress admin', '' ),
			'hide_php_errors'     => array( 'Never print PHP errors into pages', '' ),
		);
	}

	public static function register() {
		$switches = array();
		foreach ( self::switches() as $name => $info ) {
			$switches[ $name ] = array( 'type' => 'boolean', 'description' => $info[0] . ( $info[1] ? '. May stop: ' . $info[1] : '' ) );
		}

		WMC_Tool::register(
			'wmc/security-scan',
			array(
				'label'       => 'Security Scan',
				'description' => 'Look for changed or foreign files in WordPress core, suspicious code in wp-content, PHP in uploads, weak settings, waiting updates and unusual administrators. Changes nothing. Large sites: call again with cursor until next_cursor is null.',
				'properties'  => array(
					'parts'  => array( 'type' => 'array', 'items' => array( 'type' => 'string', 'enum' => array( 'core', 'files', 'settings', 'software', 'users' ) ), 'description' => 'Default: all.' ),
					'cursor' => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'Continue the search in files.' ),
				),
				'readonly'    => true,
				'toggle'      => array( 'wp_security', 'scan' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'scan' ),
			)
		);
		WMC_Tool::register(
			'wmc/get-hardening',
			array(
				'label'       => 'Get Hardening Status',
				'description' => 'Which protection switches of this plugin are on, and what a stranger can really see right now: XML-RPC, version, user names, readme.html.',
				'readonly'    => true,
				'toggle'      => array( 'wp_security', 'scan' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'status' ),
			)
		);
		WMC_Tool::register(
			'wmc/set-hardening',
			array(
				'label'       => 'Set Hardening',
				'description' => 'Turn protection switches on or off; only the ones you send change. Turn one off only when the user asked for it. Can be undone.',
				'properties'  => $switches,
				'toggle'      => array( 'wp_security', 'harden' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'set' ),
			)
		);
		WMC_Tool::register(
			'wmc/search-access-log',
			array(
				'label'       => 'Search Access Log',
				'description' => 'Search the web server\'s access log for requests by address, IP, method, status or time, newest first. Use it to see who called a suspicious file, or which pages return 404 or 500. Only works when the server lets PHP read its log. Query strings are left out unless asked for.',
				'properties'  => array(
					'search'     => array( 'type' => 'string', 'description' => 'Part of the requested address or the browser name.' ),
					'ip'         => array( 'type' => 'string' ),
					'method'     => array( 'type' => 'string', 'enum' => array( 'GET', 'POST', 'HEAD', 'PUT', 'DELETE' ) ),
					'status'     => array( 'type' => 'string', 'description' => 'For example 404, or 5xx.' ),
					'hours'      => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 2160, 'description' => 'Only the last N hours.' ),
					'limit'      => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 50 ),
					'with_query' => array( 'type' => 'boolean', 'default' => false, 'description' => 'Show query strings; they can hold personal data. Keys stay hidden.' ),
				),
				'readonly'    => true,
				'toggle'      => array( 'wp_security', 'logs' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'search_log' ),
			)
		);
	}

	// ------------------------------------------------------------------
	//  Hardening: applied on every request
	// ------------------------------------------------------------------

	private static function saved() {
		$saved = get_option( self::OPTION, array() );
		return is_array( $saved ) ? array_filter( array_intersect_key( $saved, self::switches() ) ) : array();
	}

	private static function apply() {
		$on = self::saved();
		if ( ! $on ) {
			return;
		}
		if ( isset( $on['block_xmlrpc'] ) ) {
			if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
				status_header( 403 );
				header( 'Content-Type: text/plain; charset=utf-8' );
				exit( 'XML-RPC is switched off on this site.' );
			}
			add_filter( 'xmlrpc_enabled', '__return_false' );
			add_filter( 'pings_open', '__return_false', 99 );
			add_filter( 'wp_headers', function ( $headers ) {
				unset( $headers['X-Pingback'] );
				return $headers;
			}, 99 );
			remove_action( 'wp_head', 'rsd_link' );
		}
		if ( isset( $on['hide_version'] ) ) {
			remove_action( 'wp_head', 'wp_generator' );
			add_filter( 'the_generator', '__return_empty_string' );
		}
		if ( isset( $on['block_user_listing'] ) ) {
			add_filter( 'rest_pre_dispatch', array( self::class, 'block_rest_users' ), 5, 3 );
			add_action( 'parse_request', array( self::class, 'block_author_lookup' ), 0 );
			add_filter( 'wp_sitemaps_add_provider', function ( $provider, $name ) {
				return 'users' === $name ? false : $provider;
			}, 10, 2 );
		}
		if ( isset( $on['hide_login_errors'] ) ) {
			add_filter( 'login_errors', function ( $text ) {
				global $errors;
				$codes = is_wp_error( $errors ) ? $errors->get_error_codes() : array();
				$tell  = array_intersect( $codes, array( 'invalid_username', 'invalid_email', 'incorrect_password', 'invalidcombo' ) );
				return $tell ? '<strong>' . esc_html__( 'Error:' ) . '</strong> The user name or password is not correct.' : $text;
			} );
		}
		if ( isset( $on['disable_file_editor'] ) && ! defined( 'DISALLOW_FILE_EDIT' ) ) {
			define( 'DISALLOW_FILE_EDIT', true );
		}
		if ( isset( $on['hide_php_errors'] ) ) {
			@ini_set( 'display_errors', '0' ); // phpcs:ignore
		}
	}

	public static function block_rest_users( $result, $server, $request ) {
		if ( null === $result && ! is_user_logged_in() && preg_match( '#^/wp/v2/users(/|$)#i', $request->get_route() ) ) {
			return new WP_Error( 'rest_user_cannot_view', 'Sign in to see users.', array( 'status' => 401 ) );
		}
		return $result;
	}

	public static function block_author_lookup() {
		$author = $_GET['author'] ?? ''; // phpcs:ignore WordPress.Security
		if ( ! is_admin() && ! is_user_logged_in() && '' !== $author && ( ! is_string( $author ) || preg_match( '#\d#', $author ) ) ) {
			wp_die( 'Not found.', '', array( 'response' => 404 ) );
		}
	}

	private static function visitor_view() {
		$home    = WMC_Site::fetch( home_url( '/' ), array( 'limit' => 524288 ) );
		$xmlrpc  = WMC_Site::fetch( site_url( 'xmlrpc.php' ), array( 'follow' => 0 ) );
		$users   = WMC_Site::fetch( rest_url( 'wp/v2/users' ), array( 'follow' => 0 ) );
		$author  = WMC_Site::fetch( home_url( '/?author=1' ), array( 'follow' => 0 ) );
		$readme  = WMC_Site::fetch( site_url( 'readme.html' ), array( 'follow' => 0 ) );
		$unknown = 'could not be checked';
		$names   = ! is_wp_error( $users ) && 200 === $users['status'] ? json_decode( $users['body'], true ) : array();
		return array(
			'xmlrpc_answers'         => is_wp_error( $xmlrpc ) ? $unknown : ( 405 === $xmlrpc['status'] || 200 === $xmlrpc['status'] ),
			'version_in_source'      => is_wp_error( $home ) ? $unknown : (bool) preg_match( '#<meta[^>]+generator[^>]+WordPress \d#i', $home['body'] ),
			'user_names_over_rest'   => is_wp_error( $users ) ? $unknown : is_array( $names ) && array() !== $names && isset( $names[0]['slug'] ),
			'user_names_over_author' => is_wp_error( $author ) ? $unknown : (bool) ( 200 === $author['status'] || ( $author['redirects'] && preg_match( '#/author/|author_name=#', $author['redirects'][0]['to'] ) ) || ( $author['status'] >= 300 && $author['status'] < 400 && preg_match( '#/author/#', (string) ( is_array( $author['headers']['location'] ?? '' ) ? '' : ( $author['headers']['location'] ?? '' ) ) ) ) ),
			'readme_html_visible'    => is_wp_error( $readme ) ? $unknown : 200 === $readme['status'] && false !== stripos( $readme['body'], 'wordpress' ),
		);
	}

	public static function status() {
		$on  = self::saved();
		$out = array();
		foreach ( self::switches() as $name => $info ) {
			$out[] = array_filter( array( 'switch' => $name, 'on' => isset( $on[ $name ] ), 'does' => $info[0], 'may_stop' => $info[1] ), function ( $value ) {
				return '' !== $value;
			} );
		}
		return array( 'switches' => $out, 'a_stranger_sees' => self::visitor_view(), 'file_editor_off' => defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT );
	}

	public static function set( array $input ) {
		$changes = array_intersect_key( $input, self::switches() );
		if ( ! $changes ) {
			return WMC_Tool::error( 'wmc_nothing_to_do', 'Name at least one switch.', 'see them with wmc/get-hardening.' );
		}
		$notes = array();
		if ( ! empty( $changes['block_xmlrpc'] ) && class_exists( 'Jetpack' ) ) {
			$notes[] = 'Jetpack is active and needs XML-RPC; its connection will stop working.';
		}
		if ( isset( $changes['disable_file_editor'] ) && ! $changes['disable_file_editor'] && defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT && ! isset( self::saved()['disable_file_editor'] ) ) {
			$notes[] = 'The editor stays off: wp-config.php switches it off.';
		}
		$before = self::saved();
		$after  = array_filter( array_merge( $before, array_map( 'boolval', $changes ) ) );
		update_option( self::OPTION, $after );
		return array( 'on_before' => array_keys( $before ), 'on_now' => array_keys( self::saved() ), 'a_stranger_sees' => self::visitor_view(), 'notes' => $notes );
	}

	// ------------------------------------------------------------------
	//  Scan
	// ------------------------------------------------------------------

	/** Official checksums of this WordPress version, or null when they cannot be loaded. */
	public static function core_checksums() {
		require_once ABSPATH . 'wp-admin/includes/update.php';
		global $wp_version, $wp_local_package;
		// Core raises a PHP warning when it cannot reach wordpress.org; the scan reports that itself.
		$sums = @get_core_checksums( $wp_version, $wp_local_package ? $wp_local_package : 'en_US' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$sums = $sums ? $sums : @get_core_checksums( $wp_version, 'en_US' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return is_array( $sums ) && $sums ? $sums : null;
	}

	public static function scan( array $input ) {
		$parts    = $input['parts'] ?? array( 'core', 'files', 'settings', 'software', 'users' );
		$cursor   = (int) ( $input['cursor'] ?? 0 );
		$parts    = $cursor ? array( 'files' ) : $parts;
		$out      = array();
		$findings = array();
		$next     = null;
		foreach ( $parts as $part ) {
			if ( 'files' === $part ) {
				list( $found, $checked, $next ) = self::scan_files( $cursor );
				$out['files_checked']           = $checked;
			} else {
				$found = call_user_func( array( self::class, 'scan_' . $part ) );
			}
			$findings = array_merge( $findings, $found );
		}
		$order = array( 'high' => 0, 'medium' => 1, 'low' => 2, 'info' => 3 );
		usort( $findings, function ( $a, $b ) use ( $order ) {
			return $order[ $a['severity'] ] - $order[ $b['severity'] ];
		} );
		$counts = array_count_values( array_column( $findings, 'severity' ) );
		$total  = count( $findings );
		return $out + array( 'summary' => $counts, 'findings' => array_slice( $findings, 0, 150 ), 'not_shown' => max( 0, $total - 150 ), 'next_cursor' => $next );
	}

	private static function found( $severity, $what, $where, $advice ) {
		return array( 'severity' => $severity, 'finding' => $what, 'where' => $where, 'advice' => $advice );
	}

	private static function scan_core() {
		$sums = self::core_checksums();
		if ( ! $sums ) {
			return array( self::found( 'info', 'WordPress files could not be compared with the originals.', 'api.wordpress.org', 'The server could not load the official checksums. Try again later.' ) );
		}
		$out = array();
		foreach ( $sums as $file => $sum ) {
			if ( 0 === strpos( $file, 'wp-content/' ) ) {
				continue;
			}
			if ( ! file_exists( ABSPATH . $file ) ) {
				if ( ! in_array( $file, array( 'readme.html', 'license.txt', 'wp-config-sample.php' ), true ) ) {
					$out[] = self::found( 'medium', 'A WordPress file is missing.', $file, 'Reinstall WordPress under Dashboard > Updates.' );
				}
			} elseif ( ! in_array( md5_file( ABSPATH . $file ), (array) $sum, true ) ) {
				$out[] = self::found( preg_match( '#\.php$#', $file ) ? 'high' : 'low', 'A WordPress file differs from the original.', $file, 'Compare it with the original, then reinstall WordPress under Dashboard > Updates.' );
			}
		}
		$real = strlen( trailingslashit( str_replace( '\\', '/', realpath( ABSPATH ) ) ) );
		foreach ( array( 'wp-admin', 'wp-includes' ) as $folder ) {
			foreach ( WMC_WP_Files::walk( realpath( ABSPATH . $folder ) ) as $file ) {
				$path = substr( str_replace( '\\', '/', $file->getPathname() ), $real );
				if ( ! isset( $sums[ $path ] ) && ! preg_match( '#(^|/)(error_log|\.DS_Store|\.user\.ini|php\.ini)$#', $path ) ) {
					$out[] = self::found( preg_match( '#\.(php\d?|phtml|phar)$#i', $path ) ? 'high' : 'low', 'A file that WordPress does not ship lies in its folders.', $path, 'Read it. If nobody knows it, wmc/quarantine-file.' );
				}
			}
		}
		foreach ( (array) glob( ABSPATH . '*.php' ) as $file ) {
			$name = basename( $file );
			if ( ! isset( $sums[ $name ] ) && 'wp-config.php' !== $name ) {
				$out[] = self::found( 'medium', 'An extra PHP file lies in the main folder.', $name, 'Ask the site owner whether it belongs there.' );
			}
		}
		return $out;
	}

	/** Suspicious code. The patterns are written so that this file does not match itself. */
	private static function patterns() {
		$input = '\$_(?:GET|POST|REQUEST|COOKIE|SERVER)\s*\[';
		return array(
			array( 'high', 'Runs code that comes with the request.', '#\b(?:ev[a]l|ass[e]rt|syst[e]m|exe[c]|shell_exe[c]|passthr[u]|pope[n]|proc_ope[n])\s*\(\s*@?(?:stripslashes\s*\(\s*)?' . $input . '#i' ),
			array( 'high', 'Runs hidden (encoded) code.', '#\b(?:ev[a]l|ass[e]rt)\s*\(\s*@?(?:gzinflat[e]|gzuncompres[s]|str_rot1[3]|base64_decod[e]|strre[v]|rawurldecod[e]|hex2bi[n])\s*\(#i' ),
			array( 'high', 'Calls a function whose name comes with the request.', '#' . $input . '[^\]]{1,40}\]\s*\(#i' ),
			array( 'high', 'Contains the name of a known web shell.', '#\b(?:Files[M]an|c99[s]hell|r57[s]hell|WSO[s]etcookie|b37[4]k|IndoXploi[t]|AnonymousFo[x])\b#' ),
			array( 'medium', 'Contains a long piece of encoded text next to code that runs it.', '#[\'"][A-Za-z0-9+/]{1000,}+={0,2}[\'"]#', '#\bev[a]l\s*\(#i' ),
			array( 'medium', 'Text is hidden as character codes.', '#(?:\\\\x[0-9a-f]{2}){60,}#i' ),
			array( 'medium', 'Saves uploaded files without WordPress.', '#move_uploaded_fil[e]\s*\(\s*\$_FILES#i' ),
		);
	}

	private static function scan_files( $cursor ) {
		$start    = microtime( true );
		$patterns = self::patterns();
		$out      = array();
		$index    = 0;
		$checked  = 0;
		$next     = null;
		$root     = trailingslashit( str_replace( '\\', '/', realpath( ABSPATH ) ) );
		$content  = str_replace( '\\', '/', realpath( WP_CONTENT_DIR ) );
		$uploads  = trailingslashit( str_replace( '\\', '/', (string) realpath( wp_upload_dir()['basedir'] ) ) );
		foreach ( WMC_WP_Files::walk( $content, array( 'node_modules', 'wmc-quarantine', 'wmc-backups' ) ) as $file ) {
			$full = str_replace( '\\', '/', $file->getPathname() );
			$code = preg_match( '#\.(php\d?|phtml|phar|inc|suspected)$#i', $full );
			$name = $file->getFilename();
			if ( ! $code && '.htaccess' !== $name && ! preg_match( '#\.(ico|png|jpe?g|gif)$#i', $name ) ) {
				continue;
			}
			if ( ++$index <= $cursor ) {
				continue;
			}
			if ( microtime( true ) - $start > 15 ) {
				$next = $index - 1;
				break;
			}
			$path       = 0 === strpos( $full, $root ) ? substr( $full, strlen( $root ) ) : $full;
			$in_uploads = 0 === strpos( $full, $uploads );
			++$checked;
			if ( ! $code ) {
				// Images only count when they carry PHP.
				if ( '.htaccess' === $name ) {
					$text = (string) file_get_contents( $full, false, null, 0, 20000 );
					if ( preg_match( '#(AddType|AddHandler|SetHandler)[^\n]*(php|x-httpd)[^\n]*\.(jpe?g|png|gif|ico|txt)#i', $text ) || preg_match( '#auto_(prepend|append)_file#i', $text ) ) {
						$out[] = self::found( 'high', 'A server settings file makes other files run as PHP.', $path, 'Show it to the site owner.' );
					}
				} elseif ( $in_uploads && false !== strpos( (string) file_get_contents( $full, false, null, 0, 65536 ), '<' . '?php' ) ) {
					$out[] = self::found( 'high', 'An image contains PHP code.', $path, 'Quarantine it with wmc/quarantine-file after asking the user.' );
				}
				continue;
			}
			if ( $file->getSize() > 2097152 || realpath( $full ) === realpath( __FILE__ ) ) {
				continue;
			}
			$text = (string) file_get_contents( $full );
			if ( $in_uploads && strlen( trim( (string) preg_replace( '#<\?php|\?>|//[^\n]*|/\*.*?\*/#s', '', $text ) ) ) > 0 ) {
				$out[] = self::found( 'medium', 'A PHP file lies in the uploads folder.', $path, 'Some plugins do this; read it before deciding.' );
			}
			foreach ( $patterns as $pattern ) {
				if ( preg_match( $pattern[2], $text, $match, PREG_OFFSET_CAPTURE ) && ( ! isset( $pattern[3] ) || preg_match( $pattern[3], $text ) ) ) {
					$row         = self::found( $pattern[0], $pattern[1], $path, 'Read the file. If it is not part of a known plugin, wmc/quarantine-file.' );
					$row['line'] = substr_count( $text, "\n", 0, $match[0][1] ) + 1;
					$out[]       = $row;
				}
			}
			if ( preg_match( '#\.(jpe?g|png|gif|ico|txt|pdf)\.(php\d?|phtml)$|^\.[^.].*\.php$#i', $name ) ) {
				$out[] = self::found( 'high', 'The file name is made to look harmless.', $path, 'Read it, then wmc/quarantine-file.' );
			}
		}
		return array( $out, $checked, $next );
	}

	private static function scan_settings() {
		global $wpdb;
		$out  = array();
		$live = 'production' === wp_get_environment_type();
		if ( ! wp_is_using_https() ) {
			$out[] = self::found( $live ? 'high' : 'low', 'The site address does not use https.', home_url(), 'Ask the hosting company for a certificate, then switch the address to https.' );
		}
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY ) && ! isset( self::saved()['hide_php_errors'] ) ) {
			$out[] = self::found( 'medium', 'PHP errors are printed into pages.', 'wp-config.php', 'wmc/set-hardening hide_php_errors.' );
		}
		if ( is_file( WP_CONTENT_DIR . '/debug.log' ) ) {
			$log = WMC_Site::fetch( content_url( 'debug.log' ), array( 'follow' => 0, 'limit' => 200 ) );
			if ( ! is_wp_error( $log ) && 200 === $log['status'] ) {
				$out[] = self::found( 'high', 'Anybody can read the error log.', content_url( 'debug.log' ), 'Block it in .htaccess, or move the log with WP_DEBUG_LOG.' );
			}
		}
		foreach ( array( 'wp-config.php.bak', 'wp-config.php.old', 'wp-config.php~', 'wp-config.txt', 'wp-config.php.save', '.env', 'backup.sql', 'dump.sql', 'database.sql', '.git/config', 'phpinfo.php', 'info.php', 'adminer.php' ) as $name ) {
			if ( file_exists( ABSPATH . $name ) ) {
				$out[] = self::found( 'high', 'A file that gives secrets or access away lies in the main folder.', $name, 'The site owner should remove it over FTP.' );
			}
		}
		if ( ! defined( 'DISALLOW_FILE_EDIT' ) || ! DISALLOW_FILE_EDIT ) {
			$out[] = self::found( 'low', 'Whoever gets into an administrator account can edit code in WordPress admin.', 'theme and plugin editor', 'wmc/set-hardening disable_file_editor.' );
		}
		foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY' ) as $key ) {
			if ( ! defined( $key ) || strlen( constant( $key ) ) < 32 || 'put your unique phrase here' === constant( $key ) ) {
				$out[] = self::found( 'high', 'The secret keys are missing or weak.', 'wp-config.php', 'The site owner should put new keys from api.wordpress.org/secret-key/1.1/salt/ there.' );
				break;
			}
		}
		if ( get_option( 'users_can_register' ) && ! in_array( get_option( 'default_role' ), array( 'subscriber', 'customer' ), true ) ) {
			$out[] = self::found( 'high', 'Everybody can register and becomes "' . get_option( 'default_role' ) . '".', 'Settings > General', 'wmc/update-settings default_role subscriber.' );
		}
		if ( 'wp_' === $wpdb->base_prefix ) {
			$out[] = self::found( 'info', 'The database tables use the standard prefix wp_.', '', 'Nothing to do; changing it on a running site risks more than it helps.' );
		}
		$config = file_exists( ABSPATH . 'wp-config.php' ) ? ABSPATH . 'wp-config.php' : dirname( ABSPATH ) . '/wp-config.php';
		if ( is_file( $config ) && '\\' !== DIRECTORY_SEPARATOR && ( fileperms( $config ) & 0002 ) ) {
			$out[] = self::found( 'high', 'Every user of the server can change wp-config.php.', 'wp-config.php', 'Set its rights to 640 or 600 in the hosting panel.' );
		}
		$view = self::visitor_view();
		foreach ( array(
			'xmlrpc_answers'         => array( 'low', 'XML-RPC is open; it is often used to guess passwords.', 'xmlrpc.php', 'block_xmlrpc' ),
			'version_in_source'      => array( 'low', 'The page source shows the WordPress version.', 'home page', 'hide_version' ),
			'user_names_over_rest'   => array( 'medium', 'Strangers can list user names.', 'wp-json/wp/v2/users', 'block_user_listing' ),
			'user_names_over_author' => array( 'low', 'Strangers can find out user names one by one.', '?author=1', 'block_user_listing' ),
		) as $name => $row ) {
			if ( true === $view[ $name ] ) {
				$out[] = self::found( $row[0], $row[1], $row[2], 'wmc/set-hardening ' . $row[3] . '.' );
			}
		}
		return $out;
	}

	private static function scan_software() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/update.php';
		$out  = array();
		$core = get_site_transient( 'update_core' );
		if ( isset( $core->updates[0] ) && 'upgrade' === ( $core->updates[0]->response ?? '' ) ) {
			$out[] = self::found( 'high', 'WordPress ' . $core->updates[0]->current . ' is available; this site runs ' . get_bloginfo( 'version' ) . '.', 'WordPress', 'Make a backup and update.' );
		}
		foreach ( (array) get_plugin_updates() as $file => $plugin ) {
			$out[] = self::found( is_plugin_active( $file ) ? 'medium' : 'low', $plugin->Name . ' ' . $plugin->Version . ' has an update to ' . $plugin->update->new_version . '.', $file, 'Make a backup and update.' );
		}
		foreach ( (array) get_theme_updates() as $slug => $theme ) {
			$out[] = self::found( get_template() === $slug || get_stylesheet() === $slug ? 'medium' : 'low', 'The theme ' . $theme->get( 'Name' ) . ' has an update.', $slug, 'Make a backup and update.' );
		}
		$unused = array_diff( array_keys( get_plugins() ), (array) get_option( 'active_plugins' ), array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		if ( $unused ) {
			$out[] = self::found( 'low', count( $unused ) . ' plugins are installed but switched off. Their files can still be attacked.', implode( ', ', array_slice( $unused, 0, 20 ) ), 'Ask the user whether they can be deleted.' );
		}
		$waiting = (array) get_site_transient( 'update_plugins' );
		if ( empty( $waiting['last_checked'] ) || $waiting['last_checked'] < time() - 3 * DAY_IN_SECONDS ) {
			$out[] = self::found( 'info', 'WordPress has not looked for updates in the last three days, so updates may be missing here.', '', 'Open Dashboard > Updates once.' );
		}
		return $out;
	}

	private static function scan_users() {
		$out    = array();
		$admins = get_users( array( 'role' => 'administrator', 'orderby' => 'registered', 'order' => 'DESC' ) );
		foreach ( $admins as $user ) {
			if ( strtotime( $user->user_registered . ' UTC' ) > time() - 14 * DAY_IN_SECONDS ) {
				$out[] = self::found( 'medium', 'An administrator was added in the last 14 days.', $user->user_login . ' (' . $user->user_registered . ')', 'Ask the site owner whether this account is known.' );
			}
			if ( in_array( strtolower( $user->user_login ), array( 'admin', 'administrator', 'root', 'test' ), true ) ) {
				$out[] = self::found( 'low', 'An administrator has a name that attackers try first.', $user->user_login, 'Make a new administrator with another name and remove this one.' );
			}
		}
		if ( count( $admins ) > 5 ) {
			$out[] = self::found( 'low', count( $admins ) . ' people are administrators.', '', 'Give editors and shop staff a smaller role.' );
		}
		return $out;
	}

	// ------------------------------------------------------------------
	//  Access log
	// ------------------------------------------------------------------

	private static function logs() {
		$root  = untrailingslashit( ABSPATH );
		$home  = (string) getenv( 'HOME' );
		$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$bare  = preg_replace( '#^www\.#', '', $host );
		$globs = array();
		foreach ( array_unique( array_filter( array( dirname( $root ), dirname( $root, 2 ), $home ) ) ) as $folder ) {
			foreach ( array( 'logs', 'log', 'access-logs', 'logs/nginx', 'logs/apache', 'logs/apache2', 'statistics/logs' ) as $sub ) {
				$globs[] = $folder . '/' . $sub . '/*access*';
				$globs[] = $folder . '/' . $sub . '/*' . $bare . '*';
			}
		}
		// Shared folders hold the logs of other sites too; only take files named after this one.
		foreach ( array( '/var/log/nginx', '/var/log/apache2', '/var/log/httpd', '/usr/local/apache/domlogs' ) as $folder ) {
			$globs[] = $folder . '/*' . $bare . '*';
		}
		$files = array();
		foreach ( $globs as $glob ) {
			foreach ( (array) @glob( $glob ) as $file ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				if ( $file && @is_file( $file ) && @is_readable( $file ) && ! preg_match( '#error#i', basename( $file ) ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
					$files[ realpath( $file ) ] = filemtime( $file );
				}
			}
		}
		$files = (array) apply_filters( 'wmc_access_logs', array_keys( $files ), $files );
		usort( $files, function ( $a, $b ) {
			return filemtime( $b ) - filemtime( $a );
		} );
		return $files;
	}

	/** Lines of a log, last 20 MB at most. Compressed logs are read from the start. */
	private static function log_lines( $file ) {
		if ( preg_match( '#\.gz$#i', $file ) ) {
			$handle = function_exists( 'gzopen' ) ? gzopen( $file, 'rb' ) : false;
			$read   = 0;
			while ( $handle && ! gzeof( $handle ) && $read < 52428800 ) {
				$line  = (string) gzgets( $handle, 16384 );
				$read += strlen( $line );
				yield $line;
			}
			if ( $handle ) {
				gzclose( $handle );
			}
			return;
		}
		$handle = fopen( $file, 'rb' );
		if ( ! $handle ) {
			return;
		}
		if ( filesize( $file ) > 20971520 ) {
			fseek( $handle, -20971520, SEEK_END );
			fgets( $handle );
		}
		while ( false !== ( $line = fgets( $handle, 16384 ) ) ) { // phpcs:ignore
			yield $line;
		}
		fclose( $handle );
	}

	public static function search_log( array $input ) {
		$status = (string) ( $input['status'] ?? '' );
		if ( '' !== $status && ! preg_match( '#^[1-5](\d\d|xx)$#i', $status ) ) {
			return WMC_Tool::error( 'wmc_bad_status', 'status is a number such as 404, or a group such as 5xx.' );
		}
		if ( isset( $input['ip'] ) && ! filter_var( $input['ip'], FILTER_VALIDATE_IP ) ) {
			return WMC_Tool::error( 'wmc_bad_ip', '"' . $input['ip'] . '" is not an IP address.' );
		}
		$files = self::logs();
		if ( ! $files ) {
			return WMC_Tool::error( 'wmc_no_log', 'The server does not let WordPress read its access log.', 'the site owner finds it in the hosting panel; 404 pages are also in wmc/get-404-logs.' );
		}
		$since  = empty( $input['hours'] ) ? 0 : time() - (int) $input['hours'] * HOUR_IN_SECONDS;
		$limit  = (int) ( $input['limit'] ?? 50 );
		$rows   = array();
		$total  = 0;
		$used   = array();
		$start  = microtime( true );
		$cut    = false;
		$counts = array( 'ip' => array(), 'path' => array() );
		foreach ( $files as $file ) {
			if ( $since && filemtime( $file ) < $since ) {
				continue;
			}
			$used[] = basename( $file );
			$found  = array();
			foreach ( self::log_lines( $file ) as $number => $line ) {
				if ( 0 === $number % 2000 && microtime( true ) - $start > 15 ) {
					$cut = true;
					break;
				}
				if ( ! preg_match( '#^(\S+) \S+ .*?\[([^\]]+)\] "(\S+) (\S+)[^"]*" (\d{3}) (\S+)(?: "([^"]*)" "((?:[^"\\\\]|\\\\.)*)")?#', $line, $m ) ) {
					continue;
				}
				if ( isset( $input['ip'] ) && $m[1] !== $input['ip'] || isset( $input['method'] ) && $m[3] !== $input['method'] ) {
					continue;
				}
				if ( '' !== $status && $m[5] !== $status && strtolower( $m[5][0] . 'xx' ) !== strtolower( $status ) ) {
					continue;
				}
				if ( isset( $input['search'] ) && '' !== $input['search'] && false === stripos( $m[4] . ' ' . ( $m[8] ?? '' ), $input['search'] ) ) {
					continue;
				}
				$time = strtotime( preg_replace( '#^(\d+)/(\w+)/(\d+):#', '$1 $2 $3 ', $m[2] ) );
				if ( $since && $time < $since ) {
					continue;
				}
				++$total;
				$path                    = strtok( $m[4], '?' );
				$counts['ip'][ $m[1] ]     = ( $counts['ip'][ $m[1] ] ?? 0 ) + 1;
				$counts['path'][ $path ]   = ( $counts['path'][ $path ] ?? 0 ) + 1;
				$found[]                 = array( 'stamp' => $time, 'time' => $time ? wp_date( 'Y-m-d H:i:s', $time ) : $m[2], 'ip' => $m[1], 'method' => $m[3], 'path' => empty( $input['with_query'] ) ? $path : self::hide_query( $m[4] ), 'status' => (int) $m[5], 'browser' => mb_substr( $m[8] ?? '', 0, 150 ) );
				if ( count( $found ) > 2 * $limit ) {
					$found = array_slice( $found, -$limit );
				}
			}
			$rows = array_merge( $rows, array_slice( $found, -$limit ) );
			if ( $cut ) {
				break;
			}
		}
		usort( $rows, function ( $a, $b ) {
			return $b['stamp'] - $a['stamp'];
		} );
		$rows = array_map( function ( $row ) {
			unset( $row['stamp'] );
			return $row;
		}, array_slice( $rows, 0, $limit ) );
		arsort( $counts['ip'] );
		arsort( $counts['path'] );
		return array( 'logs' => $used, 'total' => $total, 'incomplete' => $cut, 'most_common_ip' => array_slice( $counts['ip'], 0, 5, true ), 'most_common_path' => array_slice( $counts['path'], 0, 10, true ), 'requests' => $rows );
	}

	private static function hide_query( $url ) {
		return (string) preg_replace_callback( '#([?&])([^=&]+)=([^&]*)#', function ( $m ) {
			$secret = WMC_Log::is_secret( $m[2] ) || preg_match( '#^(key|code|sig|signature|nonce|_wpnonce|hash|pwd|login|email)$#i', $m[2] );
			return $m[1] . $m[2] . '=' . ( $secret ? WMC_Site::HIDDEN : $m[3] );
		}, $url );
	}
}

WMC_WP_Security::init();
