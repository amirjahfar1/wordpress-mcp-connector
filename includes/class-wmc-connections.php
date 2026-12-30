<?php
/**
 * Connections of AI apps to this site: creating, listing, testing and removing them.
 *
 * Two kinds: "password" (a WordPress application password, sent by apps on a computer)
 * and "signin" (OAuth, see class-wmc-oauth.php). Each app gets its own, so removing one
 * never disconnects the others.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Connections {

	/** Marks application passwords created here. */
	const APP_ID = '7c0c5d0e-4a0f-4f0e-9a55-3f1f6d1f8a11';

	/** The one name used by versions before 3.15. */
	const OLD_NAME = 'Claude MCP Connector';

	public static function init() {
		add_action( 'wp_ajax_wmc_connection_create', array( self::class, 'ajax_create' ) );
		add_action( 'wp_ajax_wmc_connection_remove', array( self::class, 'ajax_remove' ) );
		add_action( 'wp_ajax_wmc_signin_switch', array( self::class, 'ajax_signin_switch' ) );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/** The address AI apps talk to. */
	public static function url() {
		return rest_url( 'mcp/mcp-adapter-default-server' );
	}

	/** Short name for config files, such as "example-com". */
	public static function slug() {
		$home = preg_replace( '#^https?://(www\.)?#i', '', home_url() );
		$slug = trim( strtolower( (string) preg_replace( '#[^a-z0-9]+#i', '-', $home ) ), '-' );
		return '' === $slug ? 'wordpress' : $slug;
	}

	/** Can only this computer or network reach the site? Then the apps in the cloud cannot. */
	public static function is_local() {
		$host = strtolower( trim( (string) wp_parse_url( home_url(), PHP_URL_HOST ), '[]' ) );
		if ( 'localhost' === $host || preg_match( '#\.(test|local|localhost|invalid|internal)$#', $host ) ) {
			return true;
		}
		return filter_var( $host, FILTER_VALIDATE_IP ) && ! filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	// ------------------------------------------------------------------
	//  Application passwords
	// ------------------------------------------------------------------

	/** Why this user cannot have an application password, or ''. */
	public static function password_problem( $user ) {
		if ( ! wp_is_application_passwords_supported() ) {
			return 'WordPress only allows application passwords over HTTPS. Switch the site to HTTPS first.';
		}
		if ( ! wp_is_application_passwords_available_for_user( $user ) ) {
			return 'Application passwords are switched off on this site, usually by a security plugin (in Wordfence: Login Security or All Options > "Disable WordPress application passwords"). Allow them and try again.';
		}
		return '';
	}

	/** Returns array( username, password, url ) or WP_Error. The password cannot be shown again. */
	public static function create( $user_id, $name ) {
		$user = get_userdata( (int) $user_id );
		if ( ! $user || ! user_can( $user, 'manage_options' ) ) {
			return new WP_Error( 'wmc_user', 'Choose an administrator account.' );
		}
		if ( ! current_user_can( 'create_app_password', $user->ID ) ) {
			return new WP_Error( 'wmc_user', 'You are not allowed to connect with this account.' );
		}
		$problem = self::password_problem( $user );
		if ( '' !== $problem ) {
			return new WP_Error( 'wmc_password', $problem );
		}

		$name  = mb_substr( trim( sanitize_text_field( (string) $name ) ), 0, 60 );
		$name  = '' === $name ? 'AI app' : $name;
		$taken = array_map( 'strtolower', wp_list_pluck( WP_Application_Passwords::get_user_application_passwords( $user->ID ), 'name' ) );
		$free  = $name;
		for ( $n = 2; in_array( strtolower( $free ), $taken, true ); $n++ ) {
			$free = $name . ' ' . $n;
		}

		$created = WP_Application_Passwords::create_new_application_password( $user->ID, array( 'name' => wp_slash( $free ), 'app_id' => self::APP_ID ) );
		if ( is_wp_error( $created ) ) {
			return $created;
		}
		WMC_Log::event( 'connection', $free, 'Connection created for ' . $user->user_login );
		return array(
			'id'       => $created[1]['uuid'],
			'name'     => $free,
			'username' => $user->user_login,
			'password' => WP_Application_Passwords::chunk_password( $created[0] ),
			'url'      => self::url(),
			'basic'    => base64_encode( $user->user_login . ':' . $created[0] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		);
	}

	// ------------------------------------------------------------------
	//  Listing and removing
	// ------------------------------------------------------------------

	/** All connections this administrator may manage, newest first. */
	public static function all() {
		$list = array();
		foreach ( get_users( array( 'meta_key' => WP_Application_Passwords::USERMETA_KEY_APPLICATION_PASSWORDS, 'number' => 200 ) ) as $user ) { // phpcs:ignore WordPress.DB.SlowDBQuery
			if ( ! current_user_can( 'edit_user', $user->ID ) ) {
				continue;
			}
			foreach ( WP_Application_Passwords::get_user_application_passwords( $user->ID ) as $item ) {
				if ( ! self::is_ours( $item ) ) {
					continue;
				}
				$list[] = array(
					'type'    => 'password',
					'id'      => $item['uuid'],
					'user_id' => $user->ID,
					'user'    => $user->user_login,
					'name'    => $item['name'],
					'created' => (int) $item['created'],
					'used'    => (int) $item['last_used'],
				);
			}
		}
		foreach ( WMC_OAuth::grants() as $grant ) {
			if ( current_user_can( 'edit_user', $grant['user_id'] ) ) {
				$list[] = $grant;
			}
		}
		usort(
			$list,
			function ( $a, $b ) {
				return $b['created'] - $a['created'];
			}
		);
		return $list;
	}

	private static function is_ours( array $item ) {
		return self::APP_ID === ( $item['app_id'] ?? '' ) || self::OLD_NAME === ( $item['name'] ?? '' );
	}

	/** Returns true or WP_Error. */
	public static function remove( $type, $id, $user_id ) {
		if ( ! current_user_can( 'edit_user', (int) $user_id ) ) {
			return new WP_Error( 'wmc_user', 'You are not allowed to change this account.' );
		}
		if ( 'signin' === $type ) {
			$grant = WMC_OAuth::grant( $id );
			if ( ! $grant || (int) $grant['user_id'] !== (int) $user_id ) {
				return new WP_Error( 'wmc_gone', 'This connection no longer exists.' );
			}
			WMC_OAuth::revoke_grant( $id );
			$name = $grant['name'];
		} else {
			$item = WP_Application_Passwords::get_user_application_password( (int) $user_id, $id );
			if ( ! $item || ! self::is_ours( $item ) ) {
				return new WP_Error( 'wmc_gone', 'This connection no longer exists.' );
			}
			$deleted = WP_Application_Passwords::delete_application_password( (int) $user_id, $id );
			if ( is_wp_error( $deleted ) ) {
				return $deleted;
			}
			$name = $item['name'];
		}
		WMC_Log::event( 'connection', $name, 'Connection removed' );
		return true;
	}

	// ------------------------------------------------------------------
	//  Checking the site
	// ------------------------------------------------------------------

	/**
	 * What the server can say about itself. What a real request meets on its way in
	 * (lost headers, a firewall) is tested by the browser, see admin.js.
	 */
	public static function checks() {
		$checks = array();
		$https  = 0 === stripos( home_url(), 'https://' );
		$add    = function ( $id, $label, $state, $text ) use ( &$checks ) {
			$checks[] = compact( 'id', 'label', 'state', 'text' );
		};

		if ( $https && ! is_ssl() ) {
			$add( 'https', 'HTTPS', 'warn', 'The site address uses HTTPS, but WordPress does not notice it, usually behind a proxy such as Cloudflare. Ask your host to pass X-Forwarded-Proto on to PHP.' );
		} elseif ( $https ) {
			$add( 'https', 'HTTPS', 'ok', 'Traffic is encrypted.' );
		} elseif ( self::is_local() ) {
			$add( 'https', 'HTTPS', 'ok', 'Not needed for a site on this computer.' );
		} else {
			$add( 'https', 'HTTPS', 'bad', 'Without HTTPS, passwords can be read on the way. Install a certificate (most hosts offer a free one) and change the site address to https://.' );
		}

		$problem = self::password_problem( wp_get_current_user() );
		$add( 'passwords', 'Application passwords', '' === $problem ? 'ok' : 'bad', '' === $problem ? 'Available for your account.' : $problem );

		$reason = WMC_OAuth::unavailable();
		if ( '' !== $reason ) {
			$add( 'signin', 'Sign-in for Claude', 'warn', $reason );
		} else {
			$add( 'signin', 'Sign-in for Claude', 'ok', WMC_OAuth::enabled() ? 'On.' : 'Possible, but switched off.' );
		}
		return $checks;
	}

	/** Public, and says nothing but whether the Authorization header arrives. Some servers drop it. */
	public static function routes() {
		register_rest_route(
			'wmc/v1',
			'/connection-check',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => function () {
					$response = new WP_REST_Response( array( 'authorization' => '' !== WMC_OAuth::authorization_header() ) );
					$response->header( 'Cache-Control', 'no-store' );
					return $response;
				},
			)
		);
	}

	// ------------------------------------------------------------------
	//  Settings page requests
	// ------------------------------------------------------------------

	private static function guard_ajax() {
		check_ajax_referer( 'wmc_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Permission denied.', 403 );
		}
	}

	public static function ajax_create() {
		self::guard_ajax();
		$result = self::create( (int) ( $_POST['user_id'] ?? 0 ), wp_unslash( $_POST['name'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message() );
		}
		wp_send_json_success( $result );
	}

	public static function ajax_remove() {
		self::guard_ajax();
		$result = self::remove( sanitize_key( $_POST['type'] ?? '' ), sanitize_text_field( wp_unslash( $_POST['id'] ?? '' ) ), (int) ( $_POST['user_id'] ?? 0 ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message() );
		}
		wp_send_json_success();
	}

	public static function ajax_signin_switch() {
		self::guard_ajax();
		$on = ! empty( $_POST['on'] );
		if ( $on && '' !== WMC_OAuth::unavailable() ) {
			wp_send_json_error( WMC_OAuth::unavailable() );
		}
		update_option( WMC_OAuth::OPTION, $on ? 1 : 0 );
		WMC_Log::event( 'connection', '', $on ? 'Sign-in switched on' : 'Sign-in switched off' );
		wp_send_json_success();
	}
}

WMC_Connections::init();
