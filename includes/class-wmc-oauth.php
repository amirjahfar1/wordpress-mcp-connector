<?php
/**
 * Sign-in for AI apps (OAuth 2.1 as the MCP specification uses it).
 *
 * The user gives an app the address of the site, signs in to WordPress and presses Allow.
 * No password is copied. Off until an administrator switches it on.
 *
 * - Apps register themselves (RFC 7591) and are public clients: PKCE with S256 is required.
 * - Codes work once and for five minutes. Access tokens last an hour and only open the MCP
 *   address. Refresh tokens change with every use; an old one used again ends the connection.
 * - Only SHA-256 fingerprints of codes and tokens are stored.
 * - The issuer is a REST address, so its metadata is served even where the web server
 *   answers /.well-known/ by itself.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_OAuth {

	const OPTION      = 'wmc_signin';
	const DB_VERSION  = 1;
	const ACTION      = 'wmc_oauth_authorize';
	const CODE_TTL    = 300;
	const ACCESS_TTL  = HOUR_IN_SECONDS;
	const REFRESH_TTL = 90 * DAY_IN_SECONDS;

	/** Two requests of one app may refresh at the same moment; that is not theft. */
	const REUSE_GRACE = 60;

	/** 'invalid' when the current request carried a token of ours that does not work. */
	private static $token_state = '';

	public static function init() {
		add_action( 'init', array( self::class, 'install' ), 1 );
		add_action( 'init', array( self::class, 'well_known' ), 2 );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_filter( 'determine_current_user', array( self::class, 'user_from_token' ), 30 );
		add_filter( 'rest_authentication_errors', array( self::class, 'keep_open' ), 999 );
		add_filter( 'rest_post_dispatch', array( self::class, 'challenge' ), 20, 3 );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'authorize_page' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( self::class, 'authorize_page' ) );
		add_action( 'deleted_user', array( self::class, 'revoke_user' ) );
	}

	public static function enabled() {
		return (bool) get_option( self::OPTION ) && '' === self::unavailable();
	}

	/** Why sign-in cannot work here, or ''. */
	public static function unavailable() {
		if ( 0 !== stripos( home_url(), 'https://' ) && ! WMC_Connections::is_local() ) {
			return 'Needs a site address with https://.';
		}
		if ( ! get_option( 'permalink_structure' ) ) {
			return 'Needs pretty permalinks. Choose anything but "Plain" under Settings > Permalinks.';
		}
		return '';
	}

	// ------------------------------------------------------------------
	//  Storage
	// ------------------------------------------------------------------

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'wmc_oauth';
	}

	public static function install() {
		if ( (int) get_option( 'wmc_oauth_db' ) === self::DB_VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			kind varchar(10) NOT NULL DEFAULT '',
			hash char(64) NOT NULL DEFAULT '',
			grant_id varchar(36) NOT NULL DEFAULT '',
			client_id varchar(64) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			data text NULL,
			created_at bigint(20) unsigned NOT NULL DEFAULT 0,
			expires_at bigint(20) unsigned NOT NULL DEFAULT 0,
			used_at bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY hash (hash),
			KEY grant_id (grant_id),
			KEY expires_at (expires_at)
			) {$wpdb->get_charset_collate()};"
		);
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) {
			update_option( 'wmc_oauth_db', self::DB_VERSION );
		}
	}

	private static function fingerprint( $secret ) {
		return hash( 'sha256', (string) $secret );
	}

	private static function secret( $prefix ) {
		return $prefix . rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	private static function add( $kind, $secret, array $row, $ttl ) {
		global $wpdb;
		$row['data'] = wp_json_encode( $row['data'] ?? array() );
		return false !== $wpdb->insert(
			self::table(),
			$row + array(
				'kind'       => $kind,
				'hash'       => self::fingerprint( $secret ),
				'created_at' => time(),
				'expires_at' => time() + $ttl,
			)
		);
	}

	private static function find( $kind, $secret ) {
		global $wpdb;
		if ( ! is_string( $secret ) || '' === $secret || strlen( $secret ) > 200 ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE hash = %s AND kind = %s', self::fingerprint( $secret ), $kind ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( $row ) {
			$row->data = (array) json_decode( (string) $row->data, true );
		}
		return $row;
	}

	/** Mark as used. True for exactly one of several requests that try at once. */
	private static function take( $row ) {
		global $wpdb;
		return 1 === (int) $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET used_at = %d WHERE id = %d AND used_at = 0', time(), $row->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	private static function clean() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE expires_at < %d', time() - DAY_IN_SECONDS ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	// ------------------------------------------------------------------
	//  Connections
	// ------------------------------------------------------------------

	private static function describe( $row ) {
		$data = (array) json_decode( (string) $row->data, true );
		$user = get_userdata( (int) $row->user_id );
		return array(
			'type'    => 'signin',
			'id'      => $row->grant_id,
			'user_id' => (int) $row->user_id,
			'user'    => $user ? $user->user_login : '',
			'name'    => (string) ( $data['name'] ?? '' ),
			'created' => (int) $row->created_at,
			'used'    => (int) $row->used_at,
		);
	}

	public static function grants() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . " WHERE kind = 'grant' AND expires_at > %d ORDER BY id DESC LIMIT 200", time() ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		return array_map( array( self::class, 'describe' ), (array) $rows );
	}

	public static function grant( $grant_id ) {
		$row = self::grant_row( $grant_id );
		return $row ? self::describe( $row ) : null;
	}

	private static function grant_row( $grant_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . " WHERE grant_id = %s AND kind = 'grant' AND expires_at > %d", (string) $grant_id, time() ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/** Ends a connection with all its codes and tokens. */
	public static function revoke_grant( $grant_id ) {
		global $wpdb;
		if ( '' !== (string) $grant_id ) {
			$wpdb->delete( self::table(), array( 'grant_id' => (string) $grant_id ) );
		}
	}

	public static function revoke_user( $user_id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'user_id' => (int) $user_id ) );
	}

	// ------------------------------------------------------------------
	//  Addresses and metadata
	// ------------------------------------------------------------------

	private static function issuer() {
		return untrailingslashit( rest_url( 'wmc/v1/oauth' ) );
	}

	private static function resource_metadata() {
		return array(
			'resource'                 => WMC_Connections::url(),
			'authorization_servers'    => array( self::issuer() ),
			'bearer_methods_supported' => array( 'header' ),
			'resource_name'            => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);
	}

	private static function server_metadata() {
		$issuer = self::issuer();
		return array(
			'issuer'                                => $issuer,
			'authorization_endpoint'                => $issuer . '/authorize',
			'token_endpoint'                        => $issuer . '/token',
			'registration_endpoint'                 => $issuer . '/register',
			'revocation_endpoint'                   => $issuer . '/revoke',
			'response_types_supported'              => array( 'code' ),
			'response_modes_supported'              => array( 'query' ),
			'grant_types_supported'                 => array( 'authorization_code', 'refresh_token' ),
			'code_challenge_methods_supported'      => array( 'S256' ),
			'token_endpoint_auth_methods_supported' => array( 'none' ),
			'authorization_response_iss_parameter_supported' => true,
		);
	}

	/** Path of the request, without the query. */
	private static function request_path() {
		$path = wp_parse_url( 'http://x' . ( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return untrailingslashit( rawurldecode( is_string( $path ) ? $path : '/' ) );
	}

	private static function path_of( $url ) {
		return untrailingslashit( rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
	}

	/** The same metadata at the places the standards name. Other plugins' addresses are left alone. */
	public static function well_known() {
		$path = self::request_path();
		if ( 0 !== strpos( $path, '/.well-known/' ) || ! self::enabled() ) {
			return;
		}
		$issuer = self::path_of( self::issuer() );
		$pages  = array(
			'/.well-known/oauth-protected-resource' . self::path_of( WMC_Connections::url() ) => 'resource_metadata',
			'/.well-known/oauth-authorization-server' . $issuer => 'server_metadata',
			'/.well-known/openid-configuration' . $issuer => 'server_metadata',
		);
		if ( isset( $pages[ $path ] ) ) {
			header( 'Access-Control-Allow-Origin: *' );
			header( 'Cache-Control: no-store' );
			wp_send_json( call_user_func( array( self::class, $pages[ $path ] ) ), 200, JSON_UNESCAPED_SLASHES );
		}
	}

	public static function routes() {
		$route = function ( $path, $method, $callback ) {
			register_rest_route(
				'wmc/v1',
				'/oauth/' . $path,
				array(
					'methods'             => $method,
					'permission_callback' => '__return_true', // Signing in happens here, so nobody is signed in yet.
					'callback'            => function ( $request ) use ( $callback ) {
						$response = self::enabled() ? call_user_func( $callback, $request ) : self::fail( 'access_denied', 'Sign-in is switched off on this site.', 403 );
						$response->header( 'Cache-Control', 'no-store' );
						return $response;
					},
				)
			);
		};
		$metadata = function () {
			return new WP_REST_Response( self::server_metadata() );
		};
		$route( 'resource', 'GET', function () {
			return new WP_REST_Response( self::resource_metadata() );
		} );
		$route( '\.well-known/openid-configuration', 'GET', $metadata );
		$route( '\.well-known/oauth-authorization-server', 'GET', $metadata );
		$route( 'authorize', 'GET', array( self::class, 'authorize_start' ) );
		$route( 'register', 'POST', array( self::class, 'register_client' ) );
		$route( 'token', 'POST', array( self::class, 'token' ) );
		$route( 'revoke', 'POST', array( self::class, 'revoke' ) );
	}

	private static function fail( $error, $description, $status = 400 ) {
		return new WP_REST_Response( array( 'error' => $error, 'error_description' => $description ), $status );
	}

	/** Plugins that close the REST API to visitors would otherwise make signing in impossible. */
	public static function keep_open( $result ) {
		if ( ! is_wp_error( $result ) || ! self::enabled() || 0 !== strpos( self::request_path() . '/', self::path_of( self::issuer() ) . '/' ) ) {
			return $result;
		}
		return null;
	}

	/** Tells an app that is not signed in where to do that. */
	public static function challenge( $response, $server, $request ) {
		if ( $response instanceof WP_REST_Response && 401 === $response->get_status() && self::is_mcp_request() && self::enabled() ) {
			$value = 'Bearer resource_metadata="' . self::issuer() . '/resource"';
			if ( 'invalid' === self::$token_state ) {
				$value .= ', error="invalid_token", error_description="The sign-in has ended or was removed."';
			}
			$response->header( 'WWW-Authenticate', $value );
		}
		return $response;
	}

	// ------------------------------------------------------------------
	//  Using a token
	// ------------------------------------------------------------------

	/** The header as sent. Apache with CGI hands it over under other names, or not at all. */
	public static function authorization_header() {
		foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) && is_string( $_SERVER[ $key ] ) ) {
				return trim( wp_unslash( $_SERVER[ $key ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			}
		}
		if ( function_exists( 'getallheaders' ) ) {
			foreach ( (array) getallheaders() as $name => $value ) {
				if ( 0 === strcasecmp( (string) $name, 'Authorization' ) ) {
					return trim( (string) $value );
				}
			}
		}
		// PHP takes a Basic header apart by itself.
		return isset( $_SERVER['PHP_AUTH_USER'] ) ? 'Basic' : '';
	}

	private static function is_mcp_request() {
		$path = self::path_of( WMC_Connections::url() );
		return '' !== $path && self::request_path() === $path;
	}

	public static function user_from_token( $user_id ) {
		if ( ! preg_match( '#^Bearer\s+(wmc_at_[\w-]+)$#i', self::authorization_header(), $found ) || ! self::is_mcp_request() ) {
			return $user_id;
		}
		self::$token_state = 'invalid';
		if ( ! self::enabled() ) {
			return 0;
		}
		$token = self::find( 'access', $found[1] );
		$grant = $token && (int) $token->expires_at > time() ? self::grant_row( $token->grant_id ) : null;
		if ( ! $grant || ! self::may_connect( (int) $grant->user_id ) ) {
			return 0;
		}
		self::$token_state = 'ok';
		if ( (int) $grant->used_at < time() - 5 * MINUTE_IN_SECONDS ) {
			global $wpdb;
			$wpdb->update( self::table(), array( 'used_at' => time() ), array( 'id' => $grant->id ) );
		}
		return (int) $grant->user_id;
	}

	private static function may_connect( $user_id ) {
		$user = get_userdata( $user_id );
		return $user && user_can( $user, 'manage_options' ) && ( ! is_multisite() || is_user_member_of_blog( $user_id ) || is_super_admin( $user_id ) );
	}

	// ------------------------------------------------------------------
	//  Registering an app
	// ------------------------------------------------------------------

	public static function register_client( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		$uris = is_array( $body ) ? ( $body['redirect_uris'] ?? null ) : null;
		if ( ! is_array( $uris ) || ! $uris || count( $uris ) > 10 ) {
			return self::fail( 'invalid_redirect_uri', 'Send one to ten redirect_uris.' );
		}
		foreach ( $uris as $uri ) {
			if ( ! self::valid_redirect( $uri ) ) {
				return self::fail( 'invalid_redirect_uri', 'A redirect_uri must use https, or http on this computer, without a fragment.' );
			}
		}

		$key  = 'wmc_reg_' . md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
		$used = (int) get_transient( $key );
		if ( $used >= 30 ) {
			return self::fail( 'temporarily_unavailable', 'Too many registrations. Try again in an hour.', 429 );
		}
		set_transient( $key, $used + 1, HOUR_IN_SECONDS );
		self::clean();
		self::forget_unused_clients();

		$name = $body['client_name'] ?? '';
		$name = is_string( $name ) ? mb_substr( trim( sanitize_text_field( $name ) ), 0, 60 ) : '';
		$name = '' === $name ? 'Unnamed app' : $name;
		$id   = self::secret( 'wmc_c_' );
		$uris = array_values( $uris );
		if ( ! self::add( 'client', $id, array( 'client_id' => $id, 'data' => array( 'name' => $name, 'redirect_uris' => $uris ) ), 30 * DAY_IN_SECONDS ) ) {
			return self::fail( 'server_error', 'The registration could not be saved.', 500 );
		}
		return new WP_REST_Response(
			array(
				'client_id'                  => $id,
				'client_id_issued_at'        => time(),
				'client_name'                => $name,
				'redirect_uris'              => $uris,
				'grant_types'                => array( 'authorization_code', 'refresh_token' ),
				'response_types'             => array( 'code' ),
				'token_endpoint_auth_method' => 'none',
			),
			201
		);
	}

	/** Registering is open to everyone, so apps nobody ever allowed are kept to the latest 300. */
	private static function forget_unused_clients() {
		global $wpdb;
		$table  = self::table();
		$oldest = $wpdb->get_var( "SELECT id FROM {$table} WHERE kind = 'client' AND used_at = 0 ORDER BY id DESC LIMIT 299, 1" ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( $oldest ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE kind = 'client' AND used_at = 0 AND id <= %d", $oldest ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
	}

	private static function is_loopback( $uri ) {
		$parts = wp_parse_url( $uri );
		return is_array( $parts ) && 'http' === strtolower( $parts['scheme'] ?? '' ) && in_array( strtolower( trim( $parts['host'] ?? '', '[]' ) ), array( 'localhost', '127.0.0.1', '::1' ), true );
	}

	private static function valid_redirect( $uri ) {
		if ( ! is_string( $uri ) || strlen( $uri ) > 500 || preg_match( '#[\s\x00-\x1f\x7f<>"\'\\\\\#]#', $uri ) || ! preg_match( '#^([a-z][a-z0-9+.-]*)://[^/]#i', $uri, $found ) ) {
			return false;
		}
		$scheme = strtolower( $found[1] );
		$parts  = wp_parse_url( $uri );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}
		if ( 'http' === $scheme ) {
			return self::is_loopback( $uri );
		}
		// Desktop apps use their own scheme, such as cursor://.
		return 'https' === $scheme || ! in_array( $scheme, array( 'javascript', 'data', 'vbscript', 'file', 'ftp', 'blob', 'about', 'view-source', 'ws', 'wss' ), true );
	}

	/** Exact match, except that an app on this computer may pick another port each time, and localhost or 127.0.0.1 (RFC 8252). */
	private static function redirect_allowed( $uri, array $registered ) {
		if ( ! self::valid_redirect( $uri ) ) {
			return false;
		}
		if ( in_array( $uri, $registered, true ) ) {
			return true;
		}
		if ( ! self::is_loopback( $uri ) ) {
			return false;
		}
		$without_port = function ( $value ) {
			$parts = wp_parse_url( $value );
			return ( $parts['path'] ?? '/' ) . '?' . ( $parts['query'] ?? '' );
		};
		foreach ( $registered as $known ) {
			if ( self::is_loopback( $known ) && $without_port( $known ) === $without_port( $uri ) ) {
				return true;
			}
		}
		return false;
	}

	// ------------------------------------------------------------------
	//  Asking the user
	// ------------------------------------------------------------------

	const PARAMS = array( 'response_type', 'client_id', 'redirect_uri', 'state', 'code_challenge', 'code_challenge_method', 'resource', 'scope' );

	private static function page_url( array $params ) {
		return admin_url( 'admin-post.php' ) . '?' . http_build_query( array( 'action' => self::ACTION ) + $params, '', '&', PHP_QUERY_RFC3986 );
	}

	/** REST has no login cookie without a nonce, so the page itself lives in admin-post.php. */
	public static function authorize_start( WP_REST_Request $request ) {
		$params   = array_filter( array_intersect_key( $request->get_query_params(), array_flip( self::PARAMS ) ), 'is_string' );
		$response = new WP_REST_Response( null, 302 );
		$response->header( 'Location', self::page_url( $params ) );
		return $response;
	}

	public static function authorize_page() {
		nocache_headers();
		header( 'X-Frame-Options: DENY' );
		header( "Content-Security-Policy: frame-ancestors 'none'" );
		header( 'Referrer-Policy: no-referrer' );

		if ( ! self::enabled() ) {
			self::page( 'Sign-in is switched off', '<p>An administrator can switch it on under MCP Connector &gt; Connection.</p>', 403 );
		}
		$params = array();
		foreach ( self::PARAMS as $key ) {
			if ( isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				$params[ $key ] = wp_unslash( $_GET[ $key ] ); // phpcs:ignore WordPress.Security
			}
		}

		// Without a known app and address there is nowhere safe to send an error.
		$client = self::find( 'client', $params['client_id'] ?? '' );
		if ( ! $client || (int) $client->expires_at < time() ) {
			self::page( 'This app is not known here', '<p>Remove the connector in your AI app and add it again.</p>', 400 );
		}
		$redirect = $params['redirect_uri'] ?? '';
		if ( ! self::redirect_allowed( $redirect, (array) ( $client->data['redirect_uris'] ?? array() ) ) ) {
			self::page( 'This request is not valid', '<p>The return address does not belong to the app that asked. Nothing was shared.</p>', 400 );
		}

		$state = isset( $params['state'] ) ? array( 'state' => $params['state'] ) : array();
		if ( 'code' !== ( $params['response_type'] ?? '' ) ) {
			self::send_back( $redirect, array( 'error' => 'unsupported_response_type' ) + $state );
		}
		if ( 'S256' !== ( $params['code_challenge_method'] ?? '' ) || ! preg_match( '#^[A-Za-z0-9_-]{43}$#D', $params['code_challenge'] ?? '' ) ) {
			self::send_back( $redirect, array( 'error' => 'invalid_request', 'error_description' => 'PKCE with S256 is required.' ) + $state );
		}
		if ( isset( $params['resource'] ) && ! self::is_our_resource( $params['resource'] ) ) {
			self::send_back( $redirect, array( 'error' => 'invalid_target' ) + $state );
		}

		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( self::page_url( $params ) ) );
			exit;
		}
		$user = wp_get_current_user();
		$name = (string) $client->data['name'];
		if ( ! self::may_connect( $user->ID ) ) {
			self::page( 'An administrator is needed', '<p>You are signed in as <strong>' . esc_html( $user->user_login ) . '</strong>, who cannot connect AI apps.</p><p><a class="button" href="' . esc_url( wp_logout_url( self::page_url( $params ) ) ) . '">Use another account</a></p>', 403 );
		}

		// Bound to these exact parameters, so a yes cannot be moved to another request.
		$nonce = self::ACTION . '_' . md5( (string) wp_json_encode( $params ) );
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			if ( ! wp_verify_nonce( sanitize_key( $_POST['_wmc_nonce'] ?? '' ), $nonce ) ) {
				self::page( 'This page is too old', '<p>Go back to your AI app and connect again.</p>', 403 );
			}
			if ( 'allow' !== ( $_POST['decision'] ?? '' ) ) {
				self::send_back( $redirect, array( 'error' => 'access_denied' ) + $state );
			}
			$code  = self::secret( 'wmc_ac_' );
			$saved = self::add(
				'code',
				$code,
				array(
					'grant_id'  => wp_generate_uuid4(),
					'client_id' => $client->client_id,
					'user_id'   => $user->ID,
					'data'      => array( 'redirect_uri' => $redirect, 'challenge' => $params['code_challenge'], 'name' => $name ),
				),
				self::CODE_TTL
			);
			self::send_back( $redirect, ( $saved ? array( 'code' => $code ) : array( 'error' => 'server_error' ) ) + $state );
		}

		self::consent( $params, $name, $redirect, $user, $nonce );
	}

	private static function consent( array $params, $name, $redirect, $user, $nonce ) {
		$parts = wp_parse_url( $redirect );
		$host  = strtolower( $parts['host'] );
		if ( self::is_loopback( $redirect ) ) {
			$target = 'an app on this computer';
			$note   = 'Only continue if you just started this in an app on this computer.';
		} elseif ( 'https' === strtolower( $parts['scheme'] ) ) {
			$target = $host;
			$note   = in_array( $host, array( 'claude.ai', 'claude.com' ), true ) ? '' : 'Apps choose their own name. Only continue if you know ' . $host . ' and just started this yourself.';
		} else {
			$target = $parts['scheme'] . '://';
			$note   = 'Only continue if you just started this in an app on this computer.';
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$html = '<p><strong>' . esc_html( $name ) . '</strong> wants to manage <strong>' . esc_html( '' === $site ? home_url() : $site ) . '</strong> with your account.</p>'
			. '<dl><dt>Account</dt><dd>' . esc_html( $user->user_login ) . '</dd><dt>Access goes to</dt><dd>' . esc_html( $target ) . '</dd></dl>'
			. '<p>It can use every tool that is switched on under MCP Connector &gt; Tools. You can disconnect it there at any time.</p>'
			. ( $note ? '<p class="note">' . esc_html( $note ) . '</p>' : '' )
			. '<form method="post" action="' . esc_url( self::page_url( $params ) ) . '"><input type="hidden" name="_wmc_nonce" value="' . esc_attr( wp_create_nonce( $nonce ) ) . '">'
			. '<button class="button primary" name="decision" value="allow">Allow</button> <button class="button" name="decision" value="deny">Cancel</button></form>';
		self::page( 'Connect ' . $name . '?', $html );
	}

	private static function send_back( $redirect, array $params ) {
		$params['iss'] = self::issuer();
		header( 'Location: ' . $redirect . ( false === strpos( $redirect, '?' ) ? '?' : '&' ) . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 ), true, 302 );
		exit;
	}

	/** $html is already escaped. */
	private static function page( $title, $html, $status = 200 ) {
		status_header( $status );
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>' . esc_html( $title ) . '</title><style>'
			. 'body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;box-sizing:border-box;background:#f0f0f1;color:#1d2327;font:15px/1.55 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}'
			. 'main{width:100%;max-width:440px;background:#fff;border:1px solid #c3c4c7;border-radius:8px;padding:28px;box-sizing:border-box}h1{font-size:21px;line-height:1.3;margin:0 0 14px;overflow-wrap:anywhere}p{margin:0 0 14px;overflow-wrap:anywhere}'
			. 'dl{display:grid;grid-template-columns:auto 1fr;gap:6px 16px;margin:0 0 14px;padding:12px 0;border:solid #dcdcde;border-width:1px 0}dt{color:#50575e}dd{margin:0;font-weight:600;overflow-wrap:anywhere}'
			. '.note{background:#fcf9e8;border:1px solid #dba617;border-radius:4px;padding:10px 12px}.button{display:inline-block;font:inherit;padding:8px 18px;border:1px solid #2271b1;border-radius:4px;background:#fff;color:#2271b1;cursor:pointer;text-decoration:none}'
			. '.primary{background:#2271b1;color:#fff}.button:hover{border-color:#135e96;color:#135e96}.primary:hover{background:#135e96;color:#fff}.button:focus-visible{outline:2px solid #2271b1;outline-offset:2px}form{margin-top:18px}'
			. '</style></head><body><main><h1>' . esc_html( $title ) . '</h1>' . $html . '</main></body></html>'; // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	private static function is_our_resource( $resource ) {
		return is_string( $resource ) && untrailingslashit( $resource ) === untrailingslashit( WMC_Connections::url() );
	}

	// ------------------------------------------------------------------
	//  Tokens
	// ------------------------------------------------------------------

	public static function token( WP_REST_Request $request ) {
		$params = array_filter( (array) $request->get_body_params(), 'is_string' );
		if ( isset( $params['resource'] ) && ! self::is_our_resource( $params['resource'] ) ) {
			return self::fail( 'invalid_target', 'This server only gives access to ' . WMC_Connections::url() );
		}
		$client = self::find( 'client', $params['client_id'] ?? '' );
		if ( ! $client ) {
			return self::fail( 'invalid_client', 'Unknown client_id. Register again.', 401 );
		}
		switch ( $params['grant_type'] ?? '' ) {
			case 'authorization_code':
				return self::token_from_code( $client, $params );
			case 'refresh_token':
				return self::token_from_refresh( $client, $params );
		}
		return self::fail( 'unsupported_grant_type', 'Use authorization_code or refresh_token.' );
	}

	private static function token_from_code( $client, array $params ) {
		$code = self::find( 'code', $params['code'] ?? '' );
		if ( ! $code || $code->client_id !== $client->client_id ) {
			return self::fail( 'invalid_grant', 'The code is not valid.' );
		}
		if ( $code->used_at ) { // Somebody copied it. Whoever has the tokens loses them.
			self::revoke_grant( $code->grant_id );
			return self::fail( 'invalid_grant', 'The code was used before. The connection was closed.' );
		}
		$verifier  = $params['code_verifier'] ?? '';
		$challenge = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( (int) $code->expires_at < time()
			|| ( $params['redirect_uri'] ?? '' ) !== $code->data['redirect_uri']
			|| ! preg_match( '#^[A-Za-z0-9._~-]{43,128}$#D', $verifier )
			|| ! hash_equals( (string) $code->data['challenge'], $challenge )
			|| ! self::may_connect( (int) $code->user_id ) ) {
			return self::fail( 'invalid_grant', 'The code has expired or does not belong to this request.' );
		}
		if ( ! self::take( $code ) ) {
			self::revoke_grant( $code->grant_id );
			return self::fail( 'invalid_grant', 'The code was used before. The connection was closed.' );
		}
		self::add(
			'grant',
			$code->grant_id,
			array( 'grant_id' => $code->grant_id, 'client_id' => $client->client_id, 'user_id' => $code->user_id, 'data' => array( 'name' => $code->data['name'] ) ),
			self::REFRESH_TTL
		);
		$user = get_userdata( (int) $code->user_id );
		WMC_Log::event( 'connection', $code->data['name'], 'Signed in as ' . ( $user ? $user->user_login : '' ), (int) $code->user_id );
		return self::issue( $client, $code->grant_id, (int) $code->user_id );
	}

	private static function token_from_refresh( $client, array $params ) {
		$token = self::find( 'refresh', $params['refresh_token'] ?? '' );
		if ( ! $token || $token->client_id !== $client->client_id || (int) $token->expires_at < time() ) {
			return self::fail( 'invalid_grant', 'The refresh token is not valid. Sign in again.' );
		}
		$late = $token->used_at && (int) $token->used_at < time() - self::REUSE_GRACE;
		if ( $late || ! self::may_connect( (int) $token->user_id ) || ! self::grant_row( $token->grant_id ) ) {
			self::revoke_grant( $token->grant_id );
			return self::fail( 'invalid_grant', 'The connection was closed. Sign in again.' );
		}
		self::take( $token );
		return self::issue( $client, $token->grant_id, (int) $token->user_id );
	}

	private static function issue( $client, $grant_id, $user_id ) {
		global $wpdb;
		self::clean();
		$access  = self::secret( 'wmc_at_' );
		$refresh = self::secret( 'wmc_rt_' );
		$row     = array( 'grant_id' => $grant_id, 'client_id' => $client->client_id, 'user_id' => $user_id );
		if ( ! self::add( 'access', $access, $row, self::ACCESS_TTL ) || ! self::add( 'refresh', $refresh, $row, self::REFRESH_TTL ) ) {
			return self::fail( 'server_error', 'The sign-in could not be saved.', 500 );
		}
		$wpdb->update( self::table(), array( 'expires_at' => time() + self::REFRESH_TTL ), array( 'grant_id' => $grant_id, 'kind' => 'grant' ) );
		// An app somebody allowed keeps its registration for as long as it is in use, and a year longer.
		$wpdb->update( self::table(), array( 'used_at' => time(), 'expires_at' => time() + YEAR_IN_SECONDS ), array( 'id' => $client->id ) );
		return new WP_REST_Response(
			array(
				'access_token'  => $access,
				'token_type'    => 'Bearer',
				'expires_in'    => self::ACCESS_TTL,
				'refresh_token' => $refresh,
			)
		);
	}

	/** Always 200, so nobody can use this to find out which tokens exist (RFC 7009). */
	public static function revoke( WP_REST_Request $request ) {
		$params = (array) $request->get_body_params();
		foreach ( array( 'refresh', 'access' ) as $kind ) {
			$token = self::find( $kind, $params['token'] ?? '' );
			if ( $token ) {
				self::revoke_grant( $token->grant_id );
				break;
			}
		}
		return new WP_REST_Response( null, 200 );
	}
}

WMC_OAuth::init();
