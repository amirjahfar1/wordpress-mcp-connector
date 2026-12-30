<?php
/**
 * REST fallback: for things that have no tool of their own, use the REST API of WordPress
 * and its plugins, as the connected user and within the same limits as the tools.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_WP_REST {

	/** Never reachable: other ways into this connector, sign-in secrets, many requests in one. */
	const BLOCKED = '#^/(mcp|wp-abilities|batch|wmc|jwt-auth|wc-auth|oauth\d?|simple-jwt-login|two-factor|wp-file-manager|elementor-mcp|emcp[\w-]*)(/|$)|application-passwords|/(password|passwd|reset-password|lost-?password|auth|login|token|tokens|api-?keys?|secrets?)(/|$)#i';

	public static function init() {
		WMC_Tool::module(
			array(
				'id'      => 'wp_rest',
				'title'   => 'REST API Fallback',
				'icon'    => '🔌',
				'toggles' => array(
					'read'  => array( 'label' => 'Read over the REST API', 'desc' => 'For plugins without tools here: see which REST routes exist and read from them. Keys are hidden.', 'badge' => 'read' ),
					'write' => array( 'label' => 'Write over the REST API', 'desc' => 'Send POST, PUT, PATCH and DELETE to REST routes. Reaches every plugin with a REST API.', 'badge' => 'danger', 'default' => 0 ),
				),
				'prompt'  => 'Only when no wmc/* tool fits, usually for a plugin without tools here. wmc/rest-discover with search, then with route to see its parameters, then wmc/rest-get. wmc/rest-write is off until the site owner switches it on. What another tool\'s switch forbids is refused here too; do not try to get around it.',
			)
		);
		add_action( 'wmc_register_tools', array( self::class, 'register' ) );
	}

	public static function register() {
		$can   = function () {
			return current_user_can( 'edit_posts' );
		};
		$route = array( 'type' => 'string', 'minLength' => 2, 'description' => 'For example /wp/v2/blocks/12, without the site address and without a query string.' );
		$query = array( 'type' => 'object', 'description' => 'Query parameters. _fields shortens the answer, for example {"_fields":"id,title"}.' );
		$max   = array( 'type' => 'integer', 'minimum' => 500, 'maximum' => 200000, 'default' => 30000 );

		WMC_Tool::register(
			'wmc/rest-discover',
			array(
				'label'       => 'Discover REST Routes',
				'description' => 'The REST API routes of WordPress and all active plugins. Search by a word, or give one route to see its methods and parameters.',
				'properties'  => array(
					'search'    => array( 'type' => 'string', 'description' => 'Part of a route, for example forms or redirect.' ),
					'namespace' => array( 'type' => 'string', 'description' => 'For example wp/v2 or wc/v3.' ),
					'route'     => array( 'type' => 'string', 'description' => 'One route as listed, for details.' ),
				),
				'readonly'    => true,
				'toggle'      => array( 'wp_rest', 'read' ),
				'permission'  => $can,
				'execute'     => array( self::class, 'discover' ),
			)
		);
		WMC_Tool::register(
			'wmc/rest-get',
			array(
				'label'       => 'REST Read',
				'description' => 'Read (GET) from a REST API route of this site as the connected user. Keys and passwords in the answer are hidden.',
				'properties'  => array( 'route' => $route, 'query' => $query, 'max_chars' => $max ),
				'required'    => array( 'route' ),
				'readonly'    => true,
				'toggle'      => array( 'wp_rest', 'read' ),
				'permission'  => $can,
				'execute'     => function ( array $input ) {
					return self::send( 'GET', $input );
				},
			)
		);
		WMC_Tool::register(
			'wmc/rest-write',
			array(
				'label'       => 'REST Write',
				'description' => 'Send POST, PUT, PATCH or DELETE to a REST API route of this site as the connected user. See the parameters with wmc/rest-discover first. Changes to posts, terms, options and comments can be undone; what a plugin keeps in its own tables cannot.',
				'properties'  => array(
					'method'    => array( 'type' => 'string', 'enum' => array( 'POST', 'PUT', 'PATCH', 'DELETE' ) ),
					'route'     => $route,
					'query'     => $query,
					'body'      => array( 'type' => 'object', 'description' => 'JSON body.' ),
					'max_chars' => $max,
				),
				'required'    => array( 'method', 'route' ),
				'destructive' => true,
				'toggle'      => array( 'wp_rest', 'write' ),
				'permission'  => $can,
				'execute'     => function ( array $input ) {
					return self::send( $input['method'], $input );
				},
			)
		);
	}

	/**
	 * Outside a REST request (for example over stdio) Elementor removes every REST route but
	 * its own from the running process. Null when the routes are there.
	 */
	private static function missing_routes() {
		return isset( rest_get_server()->get_routes()['/wp/v2/types'] ) ? null : WMC_Tool::error( 'wmc_no_routes', 'The REST API is not loaded in this process.', 'reconnect, or connect over HTTP, and try again.' );
	}

	/** Readable form of a route pattern. */
	private static function plain( $route ) {
		return preg_replace( '#\(\?P<(\w+)>(?:[^()]|\((?:[^()]|\([^()]*\))*\))*\)#', '{$1}', $route );
	}

	private static function methods( array $handlers ) {
		$out = array();
		foreach ( $handlers as $handler ) {
			$out = array_merge( $out, array_keys( array_filter( (array) ( $handler['methods'] ?? array() ) ) ) );
		}
		return array_values( array_unique( $out ) );
	}

	public static function discover( array $input ) {
		$missing = self::missing_routes();
		if ( $missing ) {
			return $missing;
		}
		$routes = rest_get_server()->get_routes();
		if ( ! empty( $input['route'] ) ) {
			$wanted = '/' . trim( $input['route'], '/' );
			foreach ( $routes as $route => $handlers ) {
				if ( $wanted !== $route && $wanted !== self::plain( $route ) && ! @preg_match( '@^' . $route . '$@i', $wanted ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
					continue;
				}
				if ( preg_match( self::BLOCKED, self::plain( $route ) ) ) {
					break;
				}
				$out = array();
				foreach ( $handlers as $handler ) {
					$params = array();
					foreach ( (array) ( $handler['args'] ?? array() ) as $name => $arg ) {
						$params[ $name ] = array_intersect_key( (array) $arg, array_flip( array( 'type', 'required', 'enum', 'default', 'description', 'minimum', 'maximum' ) ) );
						if ( ! empty( $arg['items']['type'] ) ) {
							$params[ $name ]['items'] = $arg['items']['type'];
						}
						if ( isset( $params[ $name ]['default'] ) && ! is_scalar( $params[ $name ]['default'] ) ) {
							unset( $params[ $name ]['default'] );
						}
					}
					$out[] = array( 'methods' => array_keys( array_filter( (array) ( $handler['methods'] ?? array() ) ) ), 'parameters' => WMC_Site::mask( $params ) );
				}
				return array( 'route' => self::plain( $route ), 'handlers' => $out );
			}
			return WMC_Tool::error( 'wmc_not_found', 'There is no route ' . $wanted . ', or it is not available here.', 'use wmc/rest-discover with search.' );
		}

		$search = strtolower( (string) ( $input['search'] ?? '' ) );
		$space  = trim( (string) ( $input['namespace'] ?? '' ), '/' );
		$found  = array();
		foreach ( $routes as $route => $handlers ) {
			$plain = self::plain( $route );
			if ( '/' === $route || preg_match( self::BLOCKED, $plain ) || ( '' !== $search && false === strpos( strtolower( $plain ), $search ) ) || ( '' !== $space && 0 !== strpos( $plain . '/', '/' . $space . '/' ) ) ) {
				continue;
			}
			$found[] = array( 'route' => $plain, 'methods' => implode( ', ', self::methods( $handlers ) ) );
		}
		$out = array( 'count' => count( $found ), 'routes' => array_slice( $found, 0, 200 ) );
		if ( '' === $search && '' === $space ) {
			$out['namespaces'] = array_values( array_filter( rest_get_server()->get_namespaces(), function ( $name ) {
				return ! preg_match( self::BLOCKED, '/' . $name );
			} ) );
			if ( count( $found ) > 60 ) {
				$out['routes']    = array();
				$out['next_step'] = 'Too many to list. Use search or namespace.';
			}
		} elseif ( count( $found ) > 200 ) {
			$out['next_step'] = 'Only 200 are shown. Search more precisely.';
		}
		return $out;
	}

	/**
	 * The settings switches that also cover this route, so REST is no way around them.
	 * Returns a list of array( resource, operation ).
	 */
	private static function toggles( $method, $route ) {
		$read = 'GET' === $method;
		$kind = $read ? 'read' : 'write';
		if ( preg_match( '#^/wp/v2/(posts|pages)(/\d+)?#', $route, $m ) ) {
			$operation = $read ? 'read' : ( 'DELETE' === $method ? 'delete' : ( empty( $m[2] ) ? 'create' : 'update' ) );
			return array( array( $m[1], $operation ) );
		}
		if ( 0 === strpos( $route, '/wp/v2/comments' ) ) {
			return array( array( 'comments', $read ? 'read' : ( 'DELETE' === $method ? 'delete' : 'moderate' ) ) );
		}
		$map = array(
			'#^/wp/v2/(categories|tags|media|users|settings|widgets|sidebars|widget-types|themes|menus|menu-items|menu-locations)(/|$)#' => null,
			'#^/wp/v2/plugins(/|$)#'                     => $read ? array( 'plugins', 'read' ) : ( 'PUT' === $method || 'PATCH' === $method ? array( 'plugins', 'write' ) : array( 'dev', 'install' ) ),
			'#^/wp/v2/(statuses|types|taxonomies|search)(/|$)#' => array( 'wp_content', 'read' ),
			'#^/wp-block-editor/|^/wp-site-health/#'     => array( 'system', $kind ),
			'#snippet|/(wpcode|insert-headers)|/php(/|$)|execute|/eval#' => array( 'dev', 'execute_php' ),
			'#(^|/)(files?|filesystem)(/|$)#'            => array( 'dev', $read ? 'read_file' : 'write_file' ),
			'#/(sql|database|db)(/|$)#'                  => array( 'wp_database', $kind ),
			'#^/(yoast|rankmath|aioseo|seopress|the-seo-framework)#' => array( 'seo', $kind ),
			'#^/redirection/#'                           => array( 'seo_adv', 'canonical' ),
			'#backup|updraft|duplicator|migrat#'         => array( 'security', 'manage' ),
		);
		$names = array( 'widget-types' => 'widgets', 'sidebars' => 'widgets', 'menu-items' => 'wp_menus', 'menu-locations' => 'wp_menus', 'menus' => 'menus' );
		$out   = array();
		foreach ( $map as $pattern => $toggle ) {
			if ( preg_match( $pattern, $route, $m ) ) {
				$out[] = $toggle ? $toggle : array( $names[ $m[1] ] ?? $m[1], $kind );
			}
		}
		if ( preg_match( '#^/wc[-/]#', $route ) ) {
			$out[] = array( 'woocommerce', $kind );
			$out[] = array( 'woo_manage', $read ? 'read' : ( 'DELETE' === $method || false !== strpos( $route, 'refund' ) ? 'delete' : 'write' ) );
		}
		if ( 0 === strpos( $route, '/elementor' ) ) {
			$out[] = array( 'elementor', $read ? 'read' : 'edit' );
		}
		if ( ! $out && 0 === strpos( $route, '/wp/v2/' ) ) {
			$out[] = array( 'wp_content', $read ? 'read' : ( 'DELETE' === $method ? 'trash' : 'write' ) );
		}
		return $out;
	}

	/** Parameters that would hand out access. */
	private static function forbidden_field( $route, array $data ) {
		$people = preg_match( '#/(users|customers|accounts?|members?|subscribers)(/|$)#', $route );
		foreach ( $data as $key => $value ) {
			if ( $people && preg_match( '#^(password|user_pass|pass\d?)$#i', (string) $key ) ) {
				return 'Passwords are not set over the REST API here.';
			}
			if ( $people && preg_match( '#^(roles?|capabilities|caps|meta)$#i', (string) $key ) ) {
				return 'Roles and hidden user fields are not changed over the REST API here; use wmc/assign-role.';
			}
			if ( '/wp/v2/settings' === $route && in_array( $key, array( 'url', 'email', 'default_role', 'users_can_register' ), true ) ) {
				return 'The setting "' . $key . '" is changed with wmc/update-settings, or by the site owner.';
			}
			if ( preg_match( '#^_(method|envelope|jsonp)$#', (string) $key ) ) {
				return 'The parameter "' . $key . '" is not allowed.';
			}
		}
		return '';
	}

	private static function send( $method, array $input ) {
		$missing = self::missing_routes();
		if ( $missing ) {
			return $missing;
		}
		$route = '/' . trim( trim( $input['route'] ), '/' );
		$route = preg_replace( '#^/wp-json(?=/)#', '', $route );
		if ( false !== strpos( $route, '?' ) ) {
			return WMC_Tool::error( 'wmc_bad_route', 'The route contains a query string.', 'send it as query.' );
		}
		if ( preg_match( '#[^\w\-./%@:~+,]|//|\.\.#', $route ) || rawurldecode( $route ) !== $route && preg_match( '#%(2f|00|0a|0d|3f)#i', $route ) ) {
			return WMC_Tool::error( 'wmc_bad_route', '"' . $route . '" is not a route.', 'find it with wmc/rest-discover.' );
		}
		$low = strtolower( rawurldecode( $route ) );
		if ( preg_match( self::BLOCKED, $low ) ) {
			return WMC_Tool::error( 'wmc_blocked_route', 'The route ' . $route . ' is closed for this connection.', 'if this is really needed, the site owner does it in WordPress admin.' );
		}
		foreach ( self::toggles( $method, $low ) as $toggle ) {
			if ( ! WMC_Tool::enabled( $toggle[0], $toggle[1] ) ) {
				return WMC_Tool::error( 'wmc_disabled', $method . ' ' . $route . ' is refused because "' . $toggle[0] . ' / ' . $toggle[1] . '" is switched off in the plugin settings.', 'ask the site owner to enable it at ' . admin_url( 'admin.php?page=wmc-settings&tab=tools' ) . '. Do not try another tool to get around this.' );
			}
		}
		$query  = (array) ( $input['query'] ?? array() );
		$body   = (array) ( $input['body'] ?? array() );
		$reason = 'GET' === $method && ! $body ? self::forbidden_field( '', $query ) : self::forbidden_field( $low, $query + $body );
		if ( $reason ) {
			return WMC_Tool::error( 'wmc_forbidden_field', $reason );
		}
		if ( 'GET' !== $method && preg_match( '#^/wp/v2/(posts|pages)/(\d+)$#', $low, $m ) && isset( $body['content'] ) ) {
			$refused = WMC_Tool::builder_page_error( (int) $m[2] );
			if ( $refused ) {
				return $refused;
			}
		}

		$request = new WP_REST_Request( $method, $route );
		$request->set_query_params( $query );
		if ( $body ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $body ) );
		}
		if ( 'GET' !== $method && 0 !== strpos( $low, '/wp/v2/' ) ) {
			WMC_History::note( 'What the plugin keeps in its own tables cannot be undone.' );
		}
		ob_start(); // Some plugins print while answering.
		$response = rest_do_request( $request );
		ob_end_clean();
		$status = $response->get_status();
		$data   = WMC_Site::mask( json_decode( (string) wp_json_encode( rest_get_server()->response_to_data( $response, false ) ), true ) );

		if ( $response->is_error() || $status >= 400 ) {
			$message = is_array( $data ) && isset( $data['message'] ) && is_string( $data['message'] ) ? $data['message'] : 'The route answered with an error.';
			$params  = is_array( $data ) && ! empty( $data['data']['params'] ) ? ' ' . wp_json_encode( $data['data']['params'], JSON_UNESCAPED_UNICODE ) : '';
			return WMC_Tool::error( 'wmc_rest_' . $status, 'HTTP ' . $status . ': ' . wp_strip_all_tags( $message . $params ), 404 === $status ? 'find the route with wmc/rest-discover.' : 'see the parameters with wmc/rest-discover route=' . $route . '.' );
		}
		self::strip_links( $data );
		$headers = $response->get_headers();
		$out     = array( 'status' => $status );
		foreach ( array( 'X-WP-Total' => 'total', 'X-WP-TotalPages' => 'pages' ) as $name => $label ) {
			if ( isset( $headers[ $name ] ) ) {
				$out[ $label ] = (int) $headers[ $name ];
			}
		}
		$json = (string) wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$max  = (int) ( $input['max_chars'] ?? 30000 );
		if ( mb_strlen( $json ) > $max ) {
			return $out + array( 'too_long' => mb_strlen( $json ), 'next_step' => 'Ask for less with _fields, per_page or page, or raise max_chars.', 'beginning' => mb_substr( $json, 0, $max ) );
		}
		return $out + array( 'data' => $data );
	}

	private static function strip_links( &$data ) {
		if ( is_array( $data ) ) {
			unset( $data['_links'] );
			foreach ( $data as &$value ) {
				self::strip_links( $value );
			}
		}
	}
}

WMC_WP_REST::init();
