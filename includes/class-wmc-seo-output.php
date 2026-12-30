<?php
/**
 * What visitors and search engines get from the general SEO tools:
 *  - without an SEO plugin, the saved title, description, robots, canonical and social tags
 *  - posts kept out of the sitemap, whichever plugin builds it
 *  - reading the sitemap that is really served
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_SEO_Output {

	/** Where wmc/exclude-from-sitemap keeps its mark, per SEO plugin. Yoast has no such setting; the tool refuses there. */
	const EXCLUDE_KEYS = array( '_wmc_sitemap_exclude', 'rank_math_sitemap_exclude', '_aioseo_sitemap_exclude' );

	public static function init() {
		add_action( 'wp', array( self::class, 'start' ) );

		add_filter( 'wp_sitemaps_posts_query_args', array( self::class, 'core_sitemap' ) );
		add_filter( 'aioseo_sitemap_exclude_posts', array( self::class, 'add_excluded' ) );
		add_filter( 'rank_math/sitemap/entry', array( self::class, 'rankmath_entry' ), 10, 3 );
	}

	/** Name of an active SEO plugin whose fields no tool here writes, or ''. */
	public static function other_plugin() {
		if ( defined( 'THE_SEO_FRAMEWORK_VERSION' ) || function_exists( 'the_seo_framework' ) ) {
			return 'The SEO Framework';
		}
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			return 'SEOPress';
		}
		if ( defined( 'SLIM_SEO_VER' ) || defined( 'SLIM_SEO_DIR' ) ) {
			return 'Slim SEO';
		}
		if ( defined( 'SQ_VERSION' ) ) {
			return 'Squirrly SEO';
		}
		return '';
	}

	private static function has_seo_plugin() {
		return defined( 'RANK_MATH_VERSION' ) || defined( 'WPSEO_VERSION' ) || defined( 'AIOSEO_VERSION' ) || '' !== self::other_plugin();
	}

	// ------------------------------------------------------------------
	//  Head tags, only when no SEO plugin prints them
	// ------------------------------------------------------------------

	/** Saved values of the post or term being shown: short name => text. */
	private static $values = array();

	public static function start() {
		if ( self::has_seo_plugin() || is_feed() || is_embed() ) {
			return;
		}
		$id = get_queried_object_id();
		if ( ! $id ) {
			return;
		}
		if ( is_singular() || is_home() ) {
			$keys = array(
				'title'          => '_wmc_seo_title',
				'description'    => '_wmc_seo_description',
				'robots'         => '_wmc_seo_robots',
				'canonical'      => '_wmc_canonical_url',
				'og:title'       => '_wmc_og_title',
				'og:description' => '_wmc_og_description',
				'og:image'       => '_wmc_og_image',
				'twitter:title'  => '_wmc_tw_title',
				'twitter:description' => '_wmc_tw_description',
				'twitter:image'  => '_wmc_tw_image',
				'twitter:card'   => '_wmc_tw_card_type',
			);
			$type = 'post';
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$keys = array( 'title' => '_wmc_seo_title', 'description' => '_wmc_seo_description' );
			$type = 'term';
		} else {
			return;
		}

		foreach ( $keys as $name => $key ) {
			$value = get_metadata( $type, $id, $key, true );
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				self::$values[ $name ] = trim( $value );
			}
		}
		if ( ! self::$values ) {
			return;
		}
		add_filter( 'pre_get_document_title', array( self::class, 'title' ), 20 );
		add_filter( 'wp_robots', array( self::class, 'robots' ), 20 );
		add_filter( 'get_canonical_url', array( self::class, 'canonical' ), 20 );
		add_action( 'wp_head', array( self::class, 'head' ), 2 );
	}

	public static function title( $title ) {
		return isset( self::$values['title'] ) ? esc_html( self::$values['title'] ) : $title;
	}

	public static function canonical( $url ) {
		return self::$values['canonical'] ?? $url;
	}

	public static function robots( $robots ) {
		if ( empty( self::$values['robots'] ) ) {
			return $robots;
		}
		foreach ( array_filter( array_map( 'trim', explode( ',', strtolower( self::$values['robots'] ) ) ) ) as $directive ) {
			// "Discourage search engines" and other noindex rules of the site stay stronger than index.
			if ( in_array( $directive, array( 'noindex', 'nofollow', 'noarchive', 'nosnippet', 'noimageindex' ), true ) ) {
				$robots[ $directive ] = true;
			}
		}
		if ( ! empty( $robots['noindex'] ) ) {
			unset( $robots['index'], $robots['max-image-preview'] );
		}
		if ( ! empty( $robots['nofollow'] ) ) {
			unset( $robots['follow'] );
		}
		return $robots;
	}

	public static function head() {
		$tags = array_diff_key( self::$values, array_flip( array( 'title', 'robots', 'canonical' ) ) );
		foreach ( $tags as $name => $value ) {
			$url = in_array( $name, array( 'og:image', 'twitter:image' ), true );
			printf(
				'<meta %s="%s" content="%s" />' . "\n",
				0 === strpos( $name, 'og:' ) ? 'property' : 'name',
				esc_attr( $name ),
				$url ? esc_url( $value ) : esc_attr( $value )
			);
		}
		// X shows no card at all without a card type.
		if ( empty( $tags['twitter:card'] ) && preg_grep( '/^twitter:/', array_keys( $tags ) ) ) {
			echo '<meta name="twitter:card" content="' . ( isset( $tags['twitter:image'] ) ? 'summary_large_image' : 'summary' ) . '" />' . "\n";
		}
	}

	// ------------------------------------------------------------------
	//  Posts kept out of the sitemap
	// ------------------------------------------------------------------

	private static function excluded() {
		static $ids = null;
		if ( null === $ids ) {
			global $wpdb;
			$in  = implode( ',', array_fill( 0, count( self::EXCLUDE_KEYS ), '%s' ) );
			$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ($in) AND meta_value = '1'", self::EXCLUDE_KEYS ) ) ); // phpcs:ignore WordPress.DB
		}
		return $ids;
	}

	public static function add_excluded( $ids ) {
		return array_merge( (array) $ids, self::excluded() );
	}

	public static function core_sitemap( $args ) {
		$noindex              = self::has_seo_plugin() ? array() : self::noindexed();
		$args['post__not_in'] = array_merge( $args['post__not_in'] ?? array(), self::excluded(), $noindex );
		return $args;
	}

	/** A page that says noindex does not belong in the sitemap. */
	private static function noindexed() {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wmc_seo_robots' AND meta_value LIKE '%noindex%'" ) ); // phpcs:ignore WordPress.DB
	}

	public static function rankmath_entry( $url, $type, $object ) {
		return 'post' === $type && isset( $object->ID ) && in_array( (int) $object->ID, self::excluded(), true ) ? false : $url;
	}

	public static function clear_sitemap_cache() {
		if ( class_exists( '\RankMath\Sitemap\Cache' ) ) {
			\RankMath\Sitemap\Cache::invalidate_storage();
		}
	}

	// ------------------------------------------------------------------
	//  Reading the sitemap
	// ------------------------------------------------------------------

	/** Address of the sitemap index of this site. */
	public static function sitemap_index() {
		if ( class_exists( '\RankMath\Helper' ) && \RankMath\Helper::is_module_active( 'sitemap' ) ) {
			return \RankMath\Sitemap\Router::get_base_url( \RankMath\Sitemap\Sitemap::get_sitemap_index_slug() . '.xml' );
		}
		if ( class_exists( 'WPSEO_Options' ) && WPSEO_Options::get( 'enable_xml_sitemap' ) && class_exists( 'WPSEO_Sitemaps_Router' ) ) {
			return WPSEO_Sitemaps_Router::get_base_url( 'sitemap_index.xml' );
		}
		if ( defined( 'AIOSEO_VERSION' ) || defined( 'THE_SEO_FRAMEWORK_VERSION' ) ) {
			return home_url( '/sitemap.xml' );
		}
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			return home_url( '/sitemaps.xml' );
		}
		return get_sitemap_url( 'index' ) ?: home_url( '/wp-sitemap.xml' );
	}

	/** Locations in one sitemap file: array( kind => sitemap|url, rows ) or WP_Error. */
	private static function load( $url ) {
		$page = WMC_Site::fetch( $url );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		$old = libxml_use_internal_errors( true );
		$xml = 200 === $page['status'] ? simplexml_load_string( trim( $page['body'] ), 'SimpleXMLElement', LIBXML_NONET ) : false;
		libxml_clear_errors();
		libxml_use_internal_errors( $old );
		if ( ! $xml || ! in_array( $xml->getName(), array( 'sitemapindex', 'urlset' ), true ) ) {
			return new WP_Error( 'wmc_no_sitemap', 'No sitemap at ' . $url . ' (HTTP ' . $page['status'] . '). It may be switched off in the SEO plugin, or "Discourage search engines" is on under Settings > Reading.' );
		}
		$rows = array();
		foreach ( $xml->children( 'http://www.sitemaps.org/schemas/sitemap/0.9' ) as $row ) {
			$rows[] = array( 'loc' => trim( (string) $row->loc ), 'modified' => substr( (string) $row->lastmod, 0, 10 ) );
		}
		return array( 'kind' => 'urlset' === $xml->getName() ? 'url' : 'sitemap', 'rows' => $rows );
	}

	/** URLs the sitemap really contains. $type: post type or taxonomy, '' for all. */
	public static function sitemap_urls( $type, $limit ) {
		$index = self::sitemap_index();
		$first = self::load( $index );
		if ( is_wp_error( $first ) ) {
			return $first;
		}
		$files = 'url' === $first['kind'] ? array( $index ) : array_column( $first['rows'], 'loc' );
		if ( $type ) {
			// post-sitemap2.xml (SEO plugins), wp-sitemap-posts-post-1.xml (WordPress).
			$name  = preg_quote( $type, '#' );
			$files = array_values( preg_grep( '#(/' . $name . '-sitemap\d*\.xml|/wp-sitemap-(posts|taxonomies)-' . $name . '-\d+\.xml|[?&]sitemap-subtype=' . $name . '(&|$))#', $files ) );
		}

		$urls   = array();
		$failed = array();
		$more   = false;
		foreach ( $files as $file ) {
			if ( count( $urls ) >= $limit ) {
				$more = true;
				break;
			}
			$page = 'url' === $first['kind'] ? $first : self::load( $file );
			if ( is_wp_error( $page ) ) {
				$failed[] = $page->get_error_message();
				continue;
			}
			foreach ( $page['rows'] as $row ) {
				if ( count( $urls ) >= $limit ) {
					$more = true;
					break;
				}
				$id     = url_to_postid( $row['loc'] );
				$urls[] = array(
					'id'        => $id ?: null,
					'url'       => $row['loc'],
					'title'     => $id ? get_the_title( $id ) : '',
					'post_type' => $id ? get_post_type( $id ) : '',
					'modified'  => $row['modified'],
					'sitemap'   => basename( $file ),
				);
			}
		}

		$result = array( 'sitemap_xml' => $index, 'more' => $more, 'urls' => $urls );
		if ( $type && ! $files ) {
			$result['message'] = 'The sitemap has no part for "' . $type . '": it is excluded, or has nothing published.';
		}
		if ( $failed ) {
			$result['failed'] = $failed;
		}
		return $result;
	}
}

WMC_SEO_Output::init();
