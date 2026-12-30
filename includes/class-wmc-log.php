<?php
/**
 * Call log: one row for every ability an AI client runs, with its real name.
 *
 * MCP clients reach every ability through the single tool "execute-ability", so the
 * adapter's own request events cannot tell calls apart. Abilities are therefore wrapped
 * at registration. Requests that never reach an ability (bad parameters, no permission,
 * failed sign-in) are picked up from the REST response.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Log {

	const DB_VERSION = 1;

	/** The running call, or null. */
	private static $open = null;

	/** The current MCP HTTP request: start, body, logged. Null outside MCP requests. */
	private static $http = null;

	public static function init() {
		add_action( 'init', array( self::class, 'install' ), 1 );
		// Last, so it also sees refusals by the Rank Math and Yoast filters.
		add_filter( 'wp_register_ability_args', array( self::class, 'wrap' ), 999, 2 );
		add_filter( 'rest_pre_dispatch', array( self::class, 'http_start' ), 1, 3 );
		add_filter( 'rest_post_dispatch', array( self::class, 'http_end' ), 999, 3 );
		register_shutdown_function( array( self::class, 'shutdown' ) );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'wmc_log';
	}

	/** Runs on normal requests because auto-updates never fire the activation hook. */
	public static function install() {
		if ( (int) get_option( 'wmc_db_version' ) === self::DB_VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$log     = self::table();
		$changes = WMC_History::table();
		dbDelta(
			"CREATE TABLE {$log} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_gmt datetime NOT NULL,
			call_id varchar(36) NOT NULL DEFAULT '',
			kind varchar(20) NOT NULL DEFAULT 'call',
			ability varchar(190) NOT NULL DEFAULT '',
			status varchar(10) NOT NULL DEFAULT '',
			duration_ms int(10) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			client varchar(100) NOT NULL DEFAULT '',
			session varchar(20) NOT NULL DEFAULT '',
			input text NULL,
			error text NULL,
			changes int(10) unsigned NOT NULL DEFAULT 0,
			undo_state varchar(10) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY created_gmt (created_gmt),
			KEY session (session),
			KEY call_id (call_id)
			) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$changes} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_gmt datetime NOT NULL,
			call_id varchar(36) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			ability varchar(190) NOT NULL DEFAULT '',
			object_type varchar(20) NOT NULL DEFAULT '',
			object_id varchar(191) NOT NULL DEFAULT '',
			label varchar(191) NOT NULL DEFAULT '',
			action varchar(10) NOT NULL DEFAULT '',
			before_state longtext NULL,
			after_state longtext NULL,
			after_hash varchar(32) NOT NULL DEFAULT '',
			reversible tinyint(1) NOT NULL DEFAULT 1,
			undone_gmt datetime NULL,
			PRIMARY KEY  (id),
			KEY created_gmt (created_gmt),
			KEY call_id (call_id)
			) {$charset};"
		);
		// Only call it done when both tables exist, so a failed attempt is repeated.
		foreach ( array( $log, $changes ) as $table ) {
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
				return;
			}
		}
		update_option( 'wmc_db_version', self::DB_VERSION );
	}

	// ------------------------------------------------------------------
	//  Ability calls
	// ------------------------------------------------------------------

	public static function wrap( $args, $name ) {
		if ( 0 === strpos( $name, 'mcp-adapter/' ) || empty( $args['execute_callback'] ) || ! is_callable( $args['execute_callback'] ) ) {
			return $args;
		}
		$execute  = $args['execute_callback'];
		$readonly = ! empty( $args['meta']['annotations']['readonly'] );

		$args['execute_callback'] = function ( ...$params ) use ( $execute, $readonly, $name ) {
			return self::run( $name, $execute, $params, $readonly );
		};
		return $args;
	}

	private static function run( $name, $execute, array $params, $readonly ) {
		$ours = 0 === strpos( $name, 'wmc/' ) || 0 === strpos( $name, 'rank-math/' );
		// Other plugins also run their own abilities inside wp-admin; that is not our business.
		if ( self::$open || ( ! $ours && ! self::$http ) ) {
			return call_user_func_array( $execute, $params );
		}

		$input      = isset( $params[0] ) && is_array( $params[0] ) ? $params[0] : array();
		self::$open = array(
			'call_id' => wp_generate_uuid4(),
			'ability' => $name,
			'input'   => $input,
			'start'   => microtime( true ),
		);
		$call_id = self::$open['call_id'];
		if ( ! $readonly ) {
			WMC_History::begin( $call_id, $name, $input );
		}

		try {
			$result = call_user_func_array( $execute, $params );
		} catch ( \Throwable $e ) {
			self::close( $e->getMessage() );
			throw $e;
		}

		$error = '';
		if ( is_wp_error( $result ) ) {
			$error = $result->get_error_message();
		} elseif ( is_array( $result ) && isset( $result['success'] ) && false === $result['success'] ) {
			$error = $result['message'] ?? ( $result['error'] ?? 'Failed' );
			$error = is_string( $error ) ? $error : (string) wp_json_encode( $error );
		}
		$undo = self::close( $error );

		// Tell the AI how to take this back. Lists are left alone: a string key would change their shape.
		if ( $undo && $ours && is_array( $result ) && $result && array_keys( $result ) !== range( 0, count( $result ) - 1 ) && ! isset( $result['undo'] ) ) {
			$result['undo'] = 'none' === $undo
				? 'This cannot be undone.'
				: array( 'call_id' => $call_id, 'covers' => 'full' === $undo ? 'everything' : 'part of this call' );
		}
		return $result;
	}

	/** Write the row of the running call. Returns the undo state. */
	private static function close( $error ) {
		$call       = self::$open;
		self::$open = null;
		list( $changes, $undo ) = WMC_History::commit();
		if ( '' !== $error && ! $changes ) {
			$undo = '';
		}
		self::insert(
			array(
				'call_id'     => $call['call_id'],
				'ability'     => $call['ability'],
				'status'      => '' === $error ? 'ok' : 'error',
				'duration_ms' => (int) round( ( microtime( true ) - $call['start'] ) * 1000 ),
				'input'       => self::describe_input( $call['input'] ),
				'error'       => $error,
				'changes'     => $changes,
				'undo_state'  => $undo,
			)
		);
		return $undo;
	}

	/** exit() or a fatal error inside an ability still leaves a row and its history. */
	public static function shutdown() {
		if ( ! self::$open ) {
			return;
		}
		$last = error_get_last();
		self::close( $last && in_array( $last['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ? $last['message'] : 'The request ended before the ability finished.' );
	}

	/** Something the site owner did with connections, for the same list. */
	public static function event( $kind, $client, $text, $user_id = null ) {
		self::insert(
			array(
				'kind'    => $kind,
				'ability' => mb_substr( (string) $text, 0, 190 ),
				'status'  => 'ok',
				'client'  => mb_substr( (string) $client, 0, 100 ),
				'user_id' => null === $user_id ? get_current_user_id() : (int) $user_id,
			)
		);
	}

	/** Run something from the settings page as if an AI client had called it, so it is logged and can be undone. */
	public static function perform( $name, $callback, array $input ) {
		return self::run( $name, $callback, array( $input ), false );
	}

	private static function insert( array $row ) {
		global $wpdb;
		if ( self::$http ) {
			self::$http['logged'] = true;
		}
		$session = $row['session'] ?? self::session();
		$row    += array(
			'created_gmt' => gmdate( 'Y-m-d H:i:s' ),
			'user_id'     => get_current_user_id(),
			'session'     => $session,
			'client'      => self::client( $session ),
		);
		$row['error'] = mb_substr( trim( wp_strip_all_tags( (string) ( $row['error'] ?? '' ) ) ), 0, 500 );
		$wpdb->insert( self::table(), $row );
		self::cleanup();
	}

	/** Once a day, forget what is older than the retention time. */
	private static function cleanup() {
		if ( (int) get_option( 'wmc_log_cleaned' ) > time() - DAY_IN_SECONDS ) {
			return;
		}
		update_option( 'wmc_log_cleaned', time(), false );
		global $wpdb;
		$days  = max( 1, (int) apply_filters( 'wmc_history_days', 30 ) );
		$limit = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		foreach ( array( self::table(), WMC_History::table() ) as $table ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_gmt < %s", $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
	}

	// ------------------------------------------------------------------
	//  Hiding secrets
	// ------------------------------------------------------------------

	public static function is_secret( $key ) {
		return (bool) preg_match( '#pass(word|wd|phrase)?($|_)|secret|token|api_?key|private_?key|access_?key|consumer_key|encryption_?key|(^|_)(secure_auth|logged_in|nonce)_key|activation_key|license|auth_key|salt|credential|_pwd#i', (string) $key );
	}

	private static function describe_input( array $input ) {
		// "option_name": "x_api_key" makes the value next to it a secret too.
		$names = array_filter( array( $input['option_name'] ?? '', $input['meta_key'] ?? '', $input['key'] ?? '' ), 'is_string' );
		if ( array_filter( $names, array( self::class, 'is_secret' ) ) ) {
			foreach ( array( 'option_value', 'meta_value', 'value' ) as $key ) {
				if ( isset( $input[ $key ] ) ) {
					$input[ $key ] = '(hidden)';
				}
			}
		}
		return mb_substr( (string) wp_json_encode( self::redact( $input ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), 0, 2000 );
	}

	private static function redact( array $data ) {
		// { path: "mail.api_key", value: "..." } and { column: "token", value: "..." }.
		foreach ( array( 'path', 'column' ) as $label ) {
			if ( isset( $data[ $label ], $data['value'] ) && self::is_secret( is_array( $data[ $label ] ) ? implode( '_', array_filter( $data[ $label ], 'is_scalar' ) ) : $data[ $label ] ) ) {
				$data['value'] = '(hidden)';
			}
		}
		foreach ( $data as $key => $value ) {
			if ( is_string( $key ) && self::is_secret( $key ) ) {
				$data[ $key ] = '(hidden)';
			} elseif ( is_array( $value ) ) {
				$data[ $key ] = self::redact( $value );
			} elseif ( is_string( $value ) && mb_strlen( $value ) > 200 ) {
				$data[ $key ] = mb_substr( $value, 0, 200 ) . '…';
			}
		}
		return $data;
	}

	// ------------------------------------------------------------------
	//  MCP requests that never reach an ability
	// ------------------------------------------------------------------

	/** Is the current request one from an AI client? */
	public static function in_mcp() {
		return (bool) self::$http;
	}

	private static function is_mcp( $request ) {
		return $request instanceof WP_REST_Request && 0 === strpos( $request->get_route(), '/mcp/' );
	}

	public static function http_start( $result, $server, $request ) {
		if ( self::is_mcp( $request ) ) {
			self::$http = array(
				'start'   => microtime( true ),
				'session' => (string) $request->get_header( 'mcp-session-id' ),
				'logged'  => false,
			);
		}
		return $result;
	}

	public static function http_end( $response, $server, $request ) {
		if ( ! self::is_mcp( $request ) ) {
			return $response;
		}
		$http = self::$http;
		if ( ! $http ) { // Refused before dispatch: a wrong password, or a security plugin.
			$http = array( 'start' => microtime( true ), 'session' => '', 'logged' => false );
		}
		if ( ! $http['logged'] ) {
			self::log_request( $response, $request, $http );
		}
		self::$http = null;
		return $response;
	}

	private static function log_request( $response, $request, array $http ) {
		$body   = json_decode( (string) $request->get_body(), true );
		$method = is_array( $body ) && is_string( $body['method'] ?? null ) ? $body['method'] : '';
		$status = $response instanceof WP_REST_Response ? $response->get_status() : 200;
		$data   = $response instanceof WP_REST_Response ? json_decode( (string) wp_json_encode( $response->get_data() ), true ) : array();
		$error  = self::response_error( $status, is_array( $data ) ? $data : array() );
		$ms     = (int) round( ( microtime( true ) - $http['start'] ) * 1000 );

		if ( 'initialize' === $method && '' === $error ) {
			$headers = array_change_key_case( $response->get_headers() );
			$session = self::short_session( (string) ( $headers['mcp-session-id'] ?? '' ) );
			$name    = $body['params']['clientInfo']['name'] ?? '';
			self::insert(
				array(
					'kind'        => 'connect',
					'status'      => 'ok',
					'duration_ms' => $ms,
					'session'     => $session,
					'client'      => is_string( $name ) ? mb_substr( sanitize_text_field( $name ), 0, 100 ) : '',
				)
			);
			return;
		}
		// Listing tools and pings are noise; only their failures matter.
		if ( '' === $error || ( 'GET' === $request->get_method() && 405 === $status ) ) {
			return;
		}
		// Strangers probing the address must not be able to fill the table.
		if ( ! is_user_logged_in() ) {
			$key = 'wmc_refused_' . md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
			if ( get_transient( $key ) ) {
				return;
			}
			set_transient( $key, 1, MINUTE_IN_SECONDS );
		}

		$ability = '';
		$input   = array();
		if ( 'tools/call' === $method ) {
			$arguments = is_array( $body['params']['arguments'] ?? null ) ? $body['params']['arguments'] : array();
			$ability   = $arguments['ability_name'] ?? ( $body['params']['name'] ?? '' );
			$input     = is_array( $arguments['parameters'] ?? null ) ? $arguments['parameters'] : array();
		}
		self::insert(
			array(
				'kind'        => is_user_logged_in() ? 'call' : 'refused',
				'ability'     => mb_substr( sanitize_text_field( is_string( $ability ) && '' !== $ability ? $ability : $method ), 0, 190 ),
				'status'      => 'error',
				'duration_ms' => $ms,
				'input'       => is_user_logged_in() ? self::describe_input( $input ) : '',
				'error'       => $error,
			)
		);
	}

	private static function response_error( $status, array $data ) {
		if ( isset( $data['error']['message'] ) ) {
			return (string) $data['error']['message'];
		}
		$text = $data['result']['content'][0]['text'] ?? '';
		if ( ! empty( $data['result']['isError'] ) ) {
			return (string) ( $text ? $text : 'Failed' );
		}
		if ( $status >= 400 ) {
			return (string) ( $data['message'] ?? 'HTTP ' . $status );
		}
		return '';
	}

	/** Session ids act like keys, so only a fingerprint is stored. */
	private static function short_session( $id ) {
		return '' === $id ? '' : substr( sha1( $id ), 0, 16 );
	}

	private static function session() {
		return self::$http ? self::short_session( self::$http['session'] ) : '';
	}

	/** The name the client gave when this session connected. */
	private static function client( $session ) {
		static $names = array();
		if ( '' === $session ) {
			return '';
		}
		if ( ! isset( $names[ $session ] ) ) {
			global $wpdb;
			$names[ $session ] = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT client FROM ' . self::table() . " WHERE session = %s AND kind = 'connect' LIMIT 1", $session ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		return $names[ $session ];
	}
}
