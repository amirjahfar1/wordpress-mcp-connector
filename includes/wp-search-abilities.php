<?php
/**
 * Search in the site's own content, wherever it is stored, and find broken internal links.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_WP_Search {

	public static function init() {
		WMC_Tool::module(
			array(
				'id'      => 'wp_search',
				'title'   => 'Search in Content',
				'icon'    => '🔎',
				'toggles' => array(
					'read' => array( 'label' => 'Search in Content', 'desc' => 'Find a text in posts, page builder data, custom fields, terms, menus and widgets.', 'badge' => 'read' ),
				),
				'prompt'  => 'When the user says "change the phone number everywhere" or asks where a text comes from: wmc/search-content first. It tells for each place which tool edits it. Links that lead nowhere: wmc/get-broken-links.',
			)
		);
		add_action( 'wmc_register_tools', array( self::class, 'register' ) );
	}

	public static function register() {
		WMC_Tool::register(
			'wmc/search-content',
			array(
				'label'       => 'Search Content',
				'description' => 'Find a text anywhere in the site\'s content: posts of every type, Elementor and other builder data, custom fields, terms, menu items, widgets and site options. Returns the place, the text around it and the tool that edits it.',
				'properties'  => array(
					'query'     => array( 'type' => 'string', 'minLength' => 2 ),
					'places'    => array( 'type' => 'array', 'items' => array( 'type' => 'string', 'enum' => array( 'posts', 'fields', 'terms', 'widgets', 'options' ) ), 'description' => 'Default: all but options. posts includes menu items; fields includes page builder data.' ),
					'post_type' => array( 'type' => 'string', 'description' => 'Only this post type.' ),
					'status'    => array( 'type' => 'string', 'enum' => array( 'publish', 'any' ), 'default' => 'any' ),
					'limit'     => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 50 ),
				),
				'required'    => array( 'query' ),
				'readonly'    => true,
				'toggle'      => array( 'wp_search', 'read' ),
				'permission'  => function () {
					return current_user_can( 'edit_posts' );
				},
				'execute'     => array( self::class, 'search' ),
			)
		);
	}

	/** The same text as it may be stored: plain, with entities, or inside JSON. */
	private static function forms( $query ) {
		return array_values( array_unique( array_filter( array(
			$query,
			esc_html( $query ),
			wptexturize( $query ),
			substr( (string) wp_json_encode( $query ), 1, -1 ),
			substr( (string) wp_json_encode( $query, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), 1, -1 ),
		) ) ) );
	}

	private static function like( $column, array $forms ) {
		global $wpdb;
		$parts = array();
		foreach ( $forms as $form ) {
			$parts[] = $wpdb->prepare( $column . ' LIKE %s', '%' . $wpdb->esc_like( $form ) . '%' ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		return '(' . implode( ' OR ', $parts ) . ')';
	}

	/** Text around the first match. */
	private static function around( $text, array $forms ) {
		foreach ( $forms as $form ) {
			$at = mb_stripos( $text, $form );
			if ( false !== $at ) {
				$from = max( 0, $at - 80 );
				$cut  = mb_substr( $text, $from, mb_strlen( $form ) + 160 );
				return ( $from ? '…' : '' ) . trim( (string) preg_replace( '#\s+#', ' ', WMC_Site::mask_text( $cut ) ) ) . '…';
			}
		}
		return '';
	}

	public static function search( array $input ) {
		global $wpdb;
		$places = $input['places'] ?? array( 'posts', 'fields', 'terms', 'widgets' );
		$limit  = (int) ( $input['limit'] ?? 50 );
		$forms  = self::forms( $input['query'] );
		$admin  = current_user_can( 'manage_options' );
		$rows   = array();
		$more   = false;

		$type_sql = "p.post_type NOT IN ('revision','customize_changeset','oembed_cache','user_request','shop_order','shop_order_refund','shop_order_placehold','scheduled-action')";
		if ( ! empty( $input['post_type'] ) ) {
			if ( ! post_type_exists( $input['post_type'] ) ) {
				return WMC_Tool::error( 'wmc_unknown_type', 'There is no post type "' . $input['post_type'] . '".', 'use wmc/list-post-types.' );
			}
			$type_sql .= $wpdb->prepare( ' AND p.post_type = %s', $input['post_type'] );
		}
		$type_sql .= 'publish' === ( $input['status'] ?? 'any' ) ? " AND p.post_status IN ('publish','inherit')" : " AND p.post_status NOT IN ('auto-draft','trash')";

		// phpcs:disable WordPress.DB.PreparedSQL -- every part is prepared above or below.
		if ( in_array( 'posts', $places, true ) ) {
			$found = $wpdb->get_results( "SELECT p.ID, p.post_type, p.post_status, p.post_title, p.post_content, p.post_excerpt FROM {$wpdb->posts} p WHERE {$type_sql} AND (" . self::like( 'p.post_title', $forms ) . ' OR ' . self::like( 'p.post_content', $forms ) . ' OR ' . self::like( 'p.post_excerpt', $forms ) . ') ORDER BY p.post_modified DESC LIMIT ' . ( $limit + 1 ) );
			$more  = count( $found ) > $limit;
			foreach ( $found as $post ) {
				if ( ! current_user_can( 'edit_post', $post->ID ) ) {
					continue;
				}
				foreach ( array( 'title' => $post->post_title, 'content' => $post->post_content, 'excerpt' => $post->post_excerpt ) as $field => $text ) {
					$around = self::around( $text, $forms );
					if ( '' === $around ) {
						continue;
					}
					$menu   = 'nav_menu_item' === $post->post_type;
					$rows[] = array(
						'place'     => $menu ? 'menu item' : 'post',
						'id'        => (int) $post->ID,
						'type'      => $post->post_type,
						'status'    => $post->post_status,
						'title'     => $post->post_title,
						'field'     => $field,
						'text'      => $around,
						'edit_with' => $menu ? 'wmc/save-menu-item' : self::editor_of( $post, $field ),
					);
				}
			}
		}
		if ( in_array( 'fields', $places, true ) && count( $rows ) < $limit ) {
			$found = $wpdb->get_results( "SELECT m.post_id, m.meta_key, m.meta_value, p.post_type, p.post_status, p.post_title FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE {$type_sql} AND m.meta_key NOT IN ('_elementor_css','_elementor_element_cache','_wp_attachment_metadata','_elementor_page_assets','_wp_old_slug') AND " . self::like( 'm.meta_value', $forms ) . ' ORDER BY p.post_modified DESC LIMIT ' . ( $limit + 1 ) );
			$more  = $more || count( $found ) > $limit;
			foreach ( $found as $row ) {
				$builder = in_array( $row->meta_key, array( '_elementor_data', '_bricks_page_content_2', '_wp_attachment_image_alt', '_menu_item_url' ), true );
				if ( ! current_user_can( 'edit_post', $row->post_id ) || WMC_Log::is_secret( $row->meta_key ) || ( ! $builder && ! $admin && is_protected_meta( $row->meta_key, 'post' ) ) ) {
					continue;
				}
				$tools  = array(
					'_elementor_data'          => 'wmc/elementor-find-text, then wmc/elementor-replace-text',
					'_bricks_page_content_2'   => 'the Bricks editor',
					'_wp_attachment_image_alt' => 'wmc/update-media',
					'_menu_item_url'           => 'wmc/save-menu-item',
				);
				$rows[] = array(
					'place'     => 'custom field',
					'id'        => (int) $row->post_id,
					'type'      => $row->post_type,
					'status'    => $row->post_status,
					'title'     => $row->post_title,
					'field'     => $row->meta_key,
					'text'      => self::around( $row->meta_value, $forms ),
					'edit_with' => $tools[ $row->meta_key ] ?? 'wmc/update-post-meta, or the tool of the plugin that owns this field',
				);
			}
		}
		if ( in_array( 'terms', $places, true ) && count( $rows ) < $limit ) {
			$found = $wpdb->get_results( "SELECT t.term_id, t.name, x.taxonomy, x.description FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} x ON x.term_id = t.term_id WHERE " . self::like( 't.name', $forms ) . ' OR ' . self::like( 'x.description', $forms ) . ' LIMIT ' . ( $limit + 1 ) );
			foreach ( $found as $term ) {
				$around = self::around( $term->name, $forms );
				$rows[] = array( 'place' => 'term', 'id' => (int) $term->term_id, 'type' => $term->taxonomy, 'title' => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ), 'field' => $around ? 'name' : 'description', 'text' => $around ? $around : self::around( $term->description, $forms ), 'edit_with' => 'nav_menu' === $term->taxonomy ? 'wmc/update-menu' : 'wmc/save-term' );
			}
		}
		foreach ( array( 'widgets' => "option_name LIKE 'widget\\_%'", 'options' => "option_name NOT LIKE 'widget\\_%' AND option_name NOT LIKE '%transient%' AND option_name NOT LIKE 'wmc\\_%' AND option_name NOT IN ('cron','rewrite_rules')" ) as $place => $sql ) {
			if ( ! in_array( $place, $places, true ) || ! ( $admin || ( 'widgets' === $place && current_user_can( 'edit_theme_options' ) ) ) || count( $rows ) >= $limit ) {
				continue;
			}
			foreach ( $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE {$sql} AND " . self::like( 'option_value', $forms ) . ' LIMIT ' . ( $limit + 1 ) ) as $row ) {
				if ( ! WMC_Log::is_secret( $row->option_name ) ) {
					$masked = WMC_Site::mask( maybe_unserialize( $row->option_value ) );
					$around = self::around( is_scalar( $masked ) ? (string) $masked : (string) wp_json_encode( $masked, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), $forms );
					if ( '' !== $around ) {
						$rows[] = array( 'place' => 'widgets' === $place ? 'widget' : 'option', 'id' => $row->option_name, 'field' => $row->option_name, 'text' => $around, 'edit_with' => 'widgets' === $place ? 'wmc/update-widget-option' : 'wmc/update-settings or wmc/patch-option' );
					}
				}
			}
		}
		// phpcs:enable
		return array( 'query' => $input['query'], 'count' => min( count( $rows ), $limit ), 'more' => $more || count( $rows ) > $limit, 'results' => array_slice( $rows, 0, $limit ) );
	}

	private static function editor_of( $post, $field ) {
		$editor = WMC_Content::editor( $post->ID );
		if ( 'content' === $field && 'elementor' === $editor ) {
			return 'wmc/elementor-replace-text (this copy of the text is not what visitors see)';
		}
		if ( 'content' === $field && 'wpbakery' === $editor ) {
			return 'wmc/wpbakery-inspect, then wmc/wpbakery-update-element';
		}
		return 'attachment' === $post->post_type ? 'wmc/update-media' : 'wmc/patch-post-content';
	}

	// ------------------------------------------------------------------
	//  Broken links (wmc/get-broken-links)
	// ------------------------------------------------------------------

	private static $checked  = array();
	private static $requests = 0;
	private static $start    = 0;

	public static function broken_links( array $input ) {
		global $wpdb;
		self::$checked  = array();
		self::$requests = 0;
		self::$start    = microtime( true );
		$limit          = (int) ( $input['limit'] ?? 50 );
		$offset         = (int) ( $input['offset'] ?? 0 );
		$type           = sanitize_key( $input['post_type'] ?? 'any' );
		$types          = 'any' === $type ? array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) ) : array( $type );
		if ( 'any' !== $type && ! post_type_exists( $type ) ) {
			return WMC_Tool::error( 'wmc_unknown_type', 'There is no post type "' . $type . '".', 'use wmc/list-post-types.' );
		}
		$args = array( 'post_type' => $types, 'posts_per_page' => $limit, 'offset' => $offset, 'post_status' => 'publish', 'orderby' => 'ID', 'order' => 'ASC' );
		if ( ! empty( $input['post_id'] ) ) {
			$args = array( 'post_type' => 'any', 'post_status' => 'any', 'posts_per_page' => 1, 'p' => (int) $input['post_id'] );
		}
		$query  = new WP_Query( $args );
		$broken = array();
		$moved  = array();
		$links  = 0;
		$note   = function ( $url, array $where ) use ( &$broken, &$moved ) {
			$state = self::check_link( $url );
			if ( 'broken' === $state[0] ) {
				$broken[] = $where + array( 'broken_url' => $url, 'reason' => $state[1] );
			} elseif ( 'redirect' === $state[0] ) {
				$moved[] = $where + array( 'url' => $url, 'leads_to' => $state[1] );
			}
			return $state[0];
		};
		$unknown = 0;
		$scanned = 0;
		$stopped = false;
		foreach ( $query->posts as $post ) {
			if ( microtime( true ) - self::$start > 25 ) {
				$stopped = true;
				break;
			}
			++$scanned;
			foreach ( self::links_of( $post ) as $url ) {
				++$links;
				$unknown += 'unknown' === $note( $url, array( 'post_id' => $post->ID, 'post_title' => $post->post_title, 'post_type' => $post->post_type ) ) ? 1 : 0;
			}
		}
		if ( ! $offset && empty( $input['post_id'] ) ) {
			foreach ( wp_get_nav_menus() as $menu ) {
				foreach ( (array) wp_get_nav_menu_items( $menu->term_id ) as $item ) {
					$where = array( 'menu' => $menu->name, 'menu_item_id' => $item->ID, 'title' => $item->title );
					if ( ! empty( $item->_invalid ) ) {
						$broken[] = $where + array( 'broken_url' => $item->url, 'reason' => 'the linked page or term no longer exists' );
					} elseif ( 'custom' === $item->type && self::internal( $item->url ) ) {
						++$links;
						$note( $item->url, $where );
					}
				}
			}
		}
		$total = (int) $query->found_posts;
		$out   = array(
			'success'      => true,
			'count'        => count( $broken ),
			'broken_links' => $broken,
			'posts_checked' => $scanned,
			'links_checked' => $links,
			'not_checked'  => $unknown,
			'next_offset'  => empty( $input['post_id'] ) && $offset + $scanned < $total ? $offset + $scanned : null,
			'stopped_early' => $stopped,
			'next_step'    => $broken ? 'Correct links with wmc/patch-post-content, wmc/elementor-replace-text or wmc/save-menu-item, or add a redirect with wmc/manage-redirects.' : '',
		);
		if ( ! empty( $input['redirects'] ) ) {
			$out['redirected_links'] = $moved;
		}
		return $out;
	}

	private static function internal( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url || preg_match( '#^(\#|mailto:|tel:|javascript:|data:|sms:|whatsapp:|\{|\[|%%)#i', $url ) ) {
			return false;
		}
		return preg_match( '#^(https?:)?//#i', $url ) ? WMC_Site::is_own_url( WMC_Site::absolute_url( $url ) ) : '/' === $url[0];
	}

	private static function links_of( $post ) {
		$links = array();
		if ( preg_match_all( '#\b(?:href|src)=(?:"([^"]+)"|\'([^\']+)\')#i', $post->post_content, $found ) ) {
			$links = array_merge( $found[1], $found[2] );
		}
		$data = 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true ) ? json_decode( (string) get_post_meta( $post->ID, '_elementor_data', true ), true ) : null;
		if ( is_array( $data ) ) {
			$links = array(); // post_content is only a copy there.
			array_walk_recursive( $data, function ( $value, $key ) use ( &$links ) {
				if ( 'url' === $key && is_string( $value ) ) {
					$links[] = $value;
				} elseif ( is_string( $value ) && preg_match_all( '#\b(?:href|src)=["\']([^"\']+)#i', $value, $found ) ) {
					$links = array_merge( $links, $found[1] );
				}
			} );
		}
		$links = array_map( function ( $url ) {
			return html_entity_decode( trim( $url ), ENT_QUOTES, 'UTF-8' );
		}, $links );
		return array_unique( array_filter( $links, array( self::class, 'internal' ) ) );
	}

	/** array( ok | broken | redirect | unknown, detail ) */
	private static function check_link( $url ) {
		$full = strtok( WMC_Site::absolute_url( $url ), '#' );
		if ( ! isset( self::$checked[ $full ] ) ) {
			self::$checked[ $full ] = self::look_up( $full );
		}
		return self::$checked[ $full ];
	}

	private static function look_up( $url ) {
		if ( untrailingslashit( $url ) === untrailingslashit( home_url() ) || WMC_WP_Performance::local_file( $url ) ) {
			return array( 'ok', '' );
		}
		$path    = (string) wp_parse_url( $url, PHP_URL_PATH );
		$uploads = (string) wp_parse_url( wp_upload_dir()['baseurl'], PHP_URL_PATH );
		if ( 0 === strpos( $path, $uploads . '/' ) ) {
			return array( 'broken', 'the file is not in the uploads folder' );
		}
		$id = url_to_postid( $url );
		if ( $id ) {
			$status = get_post_status( $id );
			if ( ! in_array( $status, array( 'publish', 'inherit', 'private' ), true ) ) {
				return array( 'broken', 'the linked entry ' . $id . ' is "' . $status . '"' );
			}
			if ( untrailingslashit( strtok( $url, '?' ) ) === untrailingslashit( get_permalink( $id ) ) ) {
				return array( 'ok', '' );
			}
		}
		if ( self::$requests >= 60 || microtime( true ) - self::$start > 25 ) {
			return array( 'unknown', '' );
		}
		++self::$requests;
		$page = WMC_Site::fetch( $url, array( 'timeout' => 8, 'limit' => 1024 ) );
		if ( is_wp_error( $page ) ) {
			return array( 'unknown', '' );
		}
		if ( 404 === $page['status'] || 410 === $page['status'] ) {
			return array( 'broken', 'the server answers ' . $page['status'] );
		}
		if ( $page['status'] >= 500 ) {
			return array( 'broken', 'the server answers with error ' . $page['status'] );
		}
		return $page['redirects'] ? array( 'redirect', end( $page['redirects'] )['to'] ) : array( 'ok', '' );
	}
}

WMC_WP_Search::init();
