<?php
/**
 * Site-wide SEO settings (wmc/seo-*): one set of keys for Rank Math and Yoast SEO,
 * plus the WooCommerce permalink bases.
 *
 * Settings are written into each plugin's own options. Yoast goes through
 * WPSEO_Options so its validation applies. Changes that move public URLs need
 * confirm_url_change=true.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_SEO_Settings {

	const RESOURCE = 'seo_settings';

	/** Verification engine => meta tag name. */
	const ENGINES = array(
		'google'    => 'google-site-verification',
		'bing'      => 'msvalidate.01',
		'yandex'    => 'yandex-verification',
		'baidu'     => 'baidu-site-verification',
		'pinterest' => 'p:domain_verify',
	);

	public static function init() {
		add_action( 'wmc_register_tools', array( self::class, 'register_tools' ) );
		add_filter( 'wmc_settings_sections', array( self::class, 'settings_section' ) );
	}

	private static function plugin() {
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			return 'rankmath';
		}
		return defined( 'WPSEO_VERSION' ) ? 'yoast' : 'none';
	}

	private static function woo() {
		return function_exists( 'wc_get_permalink_structure' );
	}

	private static function available() {
		return 'none' !== self::plugin() || self::woo();
	}

	/**
	 * key => type, group (toggle), rm (file, option), yoast (file, option), label,
	 * no_rm / no_yoast (why the plugin has no such setting).
	 */
	private static function definitions() {
		static $defs = null;
		if ( null !== $defs ) {
			return $defs;
		}

		$g       = 'general';
		$no_link = 'Yoast SEO (free and Premium) has no such link setting.';
		$no_bc   = 'Yoast SEO breadcrumbs have no such setting.';
		$no_wc   = 'Yoast SEO (free and Premium) has no setting for this.';

		$defs = array(
			// Links and URLs.
			'strip_category_base'              => array( 'bool', 'urls', 'rm' => array( 'general', 'strip_category_base' ), 'yoast' => array( 'wpseo_titles', 'stripcategorybase' ), 'Remove /category/ from category URLs.' ),
			'redirect_attachments'             => array( 'bool', $g, 'rm' => array( 'general', 'attachment_redirect_urls' ), 'yoast' => array( 'wpseo_titles', 'disable-attachment' ), 'Redirect attachment pages. Rank Math sends them to the parent post, Yoast to the media file.' ),
			'redirect_orphan_attachments_url'  => array( 'url', $g, 'rm' => array( 'general', 'attachment_redirect_default' ), 'no_yoast' => 'Yoast always redirects attachment pages to the media file itself; there is no fallback URL.', 'Where attachments without a parent post are redirected. Empty = no redirect.' ),
			'nofollow_external_links'          => array( 'bool', $g, 'rm' => array( 'general', 'nofollow_external_links' ), 'no_yoast' => $no_link, 'Add rel="nofollow" to external links in content.' ),
			'nofollow_image_links'             => array( 'bool', $g, 'rm' => array( 'general', 'nofollow_image_links' ), 'no_yoast' => $no_link, 'Add rel="nofollow" to external image file links.' ),
			'nofollow_domains'                 => array( 'domains', $g, 'rm' => array( 'general', 'nofollow_domains' ), 'no_yoast' => $no_link, 'Only nofollow these domains. Empty = all external.' ),
			'nofollow_exclude_domains'         => array( 'domains', $g, 'rm' => array( 'general', 'nofollow_exclude_domains' ), 'no_yoast' => $no_link, 'Never nofollow these domains.' ),
			'external_links_new_tab'           => array( 'bool', $g, 'rm' => array( 'general', 'new_window_external_links' ), 'no_yoast' => $no_link, 'Open external links in a new tab.' ),

			// Breadcrumbs.
			'breadcrumbs_enabled'              => array( 'bool', $g, 'rm' => array( 'general', 'breadcrumbs' ), 'yoast' => array( 'wpseo_titles', 'breadcrumbs-enable' ), 'Breadcrumbs on or off. The theme, a block or a shortcode still has to display them; with Yoast a block or shortcode keeps showing them even when off.' ),
			'breadcrumbs_separator'            => array( 'text', $g, 'rm' => array( 'general', 'breadcrumbs_separator' ), 'yoast' => array( 'wpseo_titles', 'breadcrumbs-sep' ), 'Separator between breadcrumb items.' ),
			'breadcrumbs_home_label'           => array( 'text', $g, 'rm' => array( 'general', 'breadcrumbs_home_label' ), 'yoast' => array( 'wpseo_titles', 'breadcrumbs-home' ), 'Text of the home link.' ),
			'breadcrumbs_show_home'            => array( 'bool', $g, 'rm' => array( 'general', 'breadcrumbs_home' ), 'no_yoast' => $no_bc, 'Show the home link.' ),
			'breadcrumbs_home_url'             => array( 'url', $g, 'rm' => array( 'general', 'breadcrumbs_home_link' ), 'no_yoast' => $no_bc, 'URL of the home link.' ),
			'breadcrumbs_prefix'               => array( 'text', $g, 'rm' => array( 'general', 'breadcrumbs_prefix' ), 'yoast' => array( 'wpseo_titles', 'breadcrumbs-prefix' ), 'Text before the trail.' ),
			'breadcrumbs_archive_prefix'       => array( 'prefix', $g, 'rm' => array( 'general', 'breadcrumbs_archive_format' ), 'yoast' => array( 'wpseo_titles', 'breadcrumbs-archiveprefix' ), 'Text before archive names, e.g. "Archives for".' ),
			'breadcrumbs_search_prefix'        => array( 'prefix', $g, 'rm' => array( 'general', 'breadcrumbs_search_format' ), 'yoast' => array( 'wpseo_titles', 'breadcrumbs-searchprefix' ), 'Text before the search term.' ),
			'breadcrumbs_404_label'            => array( 'text', $g, 'rm' => array( 'general', 'breadcrumbs_404_label' ), 'yoast' => array( 'wpseo_titles', 'breadcrumbs-404crumb' ), 'Label on the 404 page.' ),
			'breadcrumbs_show_blog_page'       => array( 'bool', $g, 'rm' => array( 'general', 'breadcrumbs_blog_page' ), 'yoast' => array( 'wpseo_titles', 'breadcrumbs-display-blog-page' ), 'Include the blog page in post trails.' ),
			'breadcrumbs_bold_last'            => array( 'bool', $g, 'yoast' => array( 'wpseo_titles', 'breadcrumbs-boldlast' ), 'no_rm' => 'Rank Math has no bold-last-item setting.', 'Bold the last item.' ),
			'breadcrumbs_hide_post_title'      => array( 'bool', $g, 'rm' => array( 'general', 'breadcrumbs_remove_post_title' ), 'no_yoast' => $no_bc, 'Leave the post title out of the trail.' ),

			// Webmaster tools verification.
			'google_verification'              => array( 'verify:google', 'verification', 'rm' => array( 'general', 'google_verify' ), 'yoast' => array( 'wpseo', 'googleverify' ), 'Google Search Console code or meta tag.' ),
			'bing_verification'                => array( 'verify:bing', 'verification', 'rm' => array( 'general', 'bing_verify' ), 'yoast' => array( 'wpseo', 'msverify' ), 'Bing Webmaster Tools code or meta tag.' ),
			'yandex_verification'              => array( 'verify:yandex', 'verification', 'rm' => array( 'general', 'yandex_verify' ), 'yoast' => array( 'wpseo', 'yandexverify' ), 'Yandex code or meta tag.' ),
			'baidu_verification'               => array( 'verify:baidu', 'verification', 'rm' => array( 'general', 'baidu_verify' ), 'yoast' => array( 'wpseo', 'baiduverify' ), 'Baidu code or meta tag.' ),
			'pinterest_verification'           => array( 'verify:pinterest', 'verification', 'rm' => array( 'general', 'pinterest_verify' ), 'yoast' => array( 'wpseo_social', 'pinterestverify' ), 'Pinterest code or meta tag.' ),

			// Titles, social, archives.
			'title_separator'                  => array( 'text', $g, 'rm' => array( 'titles', 'title_separator' ), 'yoast' => array( 'wpseo_titles', 'separator' ), 'Character between title parts.' ),
			'homepage_title'                   => array( 'template', $g, 'rm' => array( 'titles', 'homepage_title' ), 'yoast' => array( 'wpseo_titles', 'title-home-wpseo' ), 'Home SEO title (only when the home page lists latest posts).' ),
			'homepage_description'             => array( 'template', $g, 'rm' => array( 'titles', 'homepage_description' ), 'yoast' => array( 'wpseo_titles', 'metadesc-home-wpseo' ), 'Home meta description (only when the home page lists latest posts).' ),
			'default_social_image'             => array( 'url', $g, 'rm' => array( 'titles', 'open_graph_image' ), 'yoast' => array( 'wpseo_social', 'og_default_image' ), 'Fallback image URL for social sharing.' ),
			'facebook_page_url'                => array( 'url', $g, 'rm' => array( 'titles', 'social_url_facebook' ), 'yoast' => array( 'wpseo_social', 'facebook_site' ), 'Facebook page URL.' ),
			'twitter_username'                 => array( 'twitter', $g, 'rm' => array( 'titles', 'twitter_author_names' ), 'yoast' => array( 'wpseo_social', 'twitter_site' ), 'X/Twitter username without @.' ),
			'disable_author_archives'          => array( 'bool', $g, 'rm' => array( 'titles', 'disable_author_archives' ), 'yoast' => array( 'wpseo_titles', 'disable-author' ), 'Turn author archives off (they redirect to the home page).' ),
			'disable_date_archives'            => array( 'bool', $g, 'rm' => array( 'titles', 'disable_date_archives' ), 'yoast' => array( 'wpseo_titles', 'disable-date' ), 'Turn date archives off.' ),

			// Head cleanup.
			'remove_generator_tag'             => array( 'bool', $g, 'yoast' => array( 'wpseo', 'remove_generator' ), 'no_rm' => 'Rank Math has no WordPress generator setting. For the WooCommerce tag use remove_woocommerce_generator_tag.', 'Remove the generator meta tag (WordPress, and with it WooCommerce).' ),

			// Rank Math > General Settings > WooCommerce.
			'remove_product_base'              => array( 'bool', 'urls', 'rm' => array( 'general', 'wc_remove_product_base' ), 'no_yoast' => $no_wc . ' woo_product_base can rename the base but not remove it.', 'Remove the product base from product URLs.' ),
			'remove_product_category_base'     => array( 'bool', 'urls', 'rm' => array( 'general', 'wc_remove_category_base' ), 'no_yoast' => $no_wc . ' woo_category_base can rename the base but not remove it.', 'Remove the base from product category URLs.' ),
			'remove_product_category_parent_slugs' => array( 'bool', 'urls', 'rm' => array( 'general', 'wc_remove_category_parent_slugs' ), 'no_yoast' => $no_wc, 'Remove parent category slugs from product category URLs.' ),
			'remove_woocommerce_generator_tag' => array( 'bool', $g, 'rm' => array( 'general', 'wc_remove_generator' ), 'no_yoast' => $no_wc . ' remove_generator_tag=true removes the WordPress and WooCommerce generator tags together.', 'Remove the WooCommerce generator tag.' ),
			'remove_shop_schema'               => array( 'bool', $g, 'rm' => array( 'general', 'remove_shop_snippet_data' ), 'no_yoast' => $no_wc, 'Remove schema markup on shop archive pages.' ),

			// WooCommerce permalink bases (Settings > Permalinks).
			'woo_product_base'                 => array( 'woobase', 'urls', 'woo' => 'product_base', 'Product URL base, e.g. "product", "shop" or "shop/%product_cat%".' ),
			'woo_category_base'                => array( 'woobase', 'urls', 'woo' => 'category_base', 'Product category URL base. Empty = default.' ),
			'woo_tag_base'                     => array( 'woobase', 'urls', 'woo' => 'tag_base', 'Product tag URL base. Empty = default.' ),
		);

		return $defs;
	}

	public static function settings_section( array $sections ) {
		if ( ! self::available() ) {
			return $sections;
		}

		$rows = array(
			array( 'Read SEO settings', 'wmc/seo-get-settings', 'Read site-wide SEO and permalink base settings.', 'read', 'read' ),
			array( 'Verification codes', 'wmc/seo-set-verification-code', 'Google, Bing, Yandex, Baidu and Pinterest site verification.', 'write', 'verification' ),
			array( 'Change SEO settings', 'wmc/seo-update-settings', 'Breadcrumbs, link rules, attachments, archives, social defaults.', 'write', 'general' ),
			array( 'Change URL structure', 'wmc/seo-update-settings (URL keys)', 'Category and product bases. Changes public URLs; needs confirm_url_change.', 'danger', 'urls' ),
		);

		$abilities = array();
		foreach ( $rows as $row ) {
			$abilities[] = array(
				'label'   => $row[0],
				'slug'    => $row[1],
				'desc'    => $row[2],
				'badge'   => $row[3],
				'key'     => array( self::RESOURCE, $row[4] ),
				'default' => 1,
			);
		}

		$sections[] = array(
			'id'        => 'seo_settings',
			'title'     => 'SEO Settings',
			'icon'      => '&#9881;',
			'abilities' => $abilities,
		);

		return $sections;
	}

	public static function register_tools() {
		if ( ! self::available() ) {
			return;
		}

		$properties = array();
		foreach ( self::definitions() as $key => $def ) {
			$property = array( 'description' => $def[2] );
			if ( 'bool' === $def[0] ) {
				$property['type'] = 'boolean';
			} elseif ( 'domains' === $def[0] ) {
				$property['type']  = 'array';
				$property['items'] = array( 'type' => 'string' );
			} else {
				$property['type'] = 'string';
			}
			$properties[ $key ] = $property;
		}

		WMC_Tool::register(
			'wmc/seo-get-settings',
			array(
				'label'       => 'SEO: Get Settings',
				'description' => 'Read the site-wide settings of the active SEO plugin (Rank Math or Yoast) and the WooCommerce permalink bases. Lists the keys this site does not support, with the reason.',
				'toggle'      => array( self::RESOURCE, 'read' ),
				'readonly'    => true,
				'permission'  => array( self::class, 'can_manage' ),
				'execute'     => array( self::class, 'get_settings' ),
			)
		);

		WMC_Tool::register(
			'wmc/seo-update-settings',
			array(
				'label'       => 'SEO: Update Settings',
				'description' => 'Change site-wide SEO settings (Rank Math or Yoast) and WooCommerce permalink bases. Only the keys you send change. Use dry_run first. Keys that change public URLs also need confirm_url_change=true, which you may only send after the user has seen the before/after URLs and agreed.',
				'properties'  => array_merge(
					$properties,
					array(
						'dry_run'            => array( 'type' => 'boolean', 'description' => 'Preview only, change nothing.' ),
						'confirm_url_change' => array( 'type' => 'boolean', 'description' => 'The user accepted that public URLs will change.' ),
					)
				),
				'destructive' => true,
				'permission'  => array( self::class, 'can_manage' ),
				'execute'     => array( self::class, 'update_settings' ),
			)
		);

		WMC_Tool::register(
			'wmc/seo-set-verification-code',
			array(
				'label'       => 'SEO: Set Verification Code',
				'description' => 'Save a Google Search Console, Bing, Yandex, Baidu or Pinterest verification code in the active SEO plugin and check that it appears on the home page. Accepts the code alone or the whole <meta> tag. An empty code removes it.',
				'properties'  => array(
					'engine' => array( 'type' => 'string', 'enum' => array_keys( self::ENGINES ) ),
					'code'   => array( 'type' => 'string', 'description' => 'Verification code or the full <meta ...> tag.' ),
				),
				'required'    => array( 'engine', 'code' ),
				'toggle'      => array( self::RESOURCE, 'verification' ),
				'permission'  => array( self::class, 'can_manage' ),
				'execute'     => array( self::class, 'set_verification_code' ),
			)
		);
	}

	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	// ------------------------------------------------------------------
	//  Support, read, clean, write
	// ------------------------------------------------------------------

	/** Why this site cannot use the key, or null when it can. */
	private static function unsupported( $key ) {
		$def    = self::definitions()[ $key ];
		$plugin = self::plugin();

		if ( isset( $def['woo'] ) ) {
			return self::woo() ? null : 'WooCommerce is not active.';
		}
		if ( 'none' === $plugin ) {
			return 'Neither Rank Math nor Yoast SEO is active.';
		}
		if ( 'yoast' === $plugin ) {
			return isset( $def['yoast'] ) ? null : $def['no_yoast'];
		}
		if ( ! isset( $def['rm'] ) ) {
			return $def['no_rm'];
		}
		if ( preg_match( '#^(wc_|remove_shop_)#', $def['rm'][1] ) ) {
			if ( ! self::woo() ) {
				return 'WooCommerce is not active.';
			}
			if ( ! \RankMath\Helper::is_module_active( 'woocommerce' ) ) {
				return 'The Rank Math WooCommerce module is off. Turn it on under Rank Math > Dashboard.';
			}
		}
		return null;
	}

	private static function rm_options( $file ) {
		return (array) get_option( 'rank-math-options-' . $file, array() );
	}

	/** Current value in the normalised form. */
	private static function read( $key ) {
		$def  = self::definitions()[ $key ];
		$type = $def[0];

		if ( isset( $def['woo'] ) ) {
			$permalinks = wc_get_permalink_structure();
			return trim( (string) ( $permalinks[ $def['woo'] ] ?? '' ), '/' );
		}

		if ( 'rankmath' === self::plugin() ) {
			list( $file, $option ) = $def['rm'];
			$options = self::rm_options( $file );
			// Rank Math treats a missing attachment redirect setting as "on".
			$value = $options[ $option ] ?? ( 'attachment_redirect_urls' === $option ? 'on' : '' );
		} else {
			list( $file, $option ) = $def['yoast'];
			WPSEO_Options::clear_cache();
			$value = WPSEO_Options::get( $option, '' );
			if ( 'title_separator' === $key ) {
				$list  = WPSEO_Option_Titles::get_instance()->get_separator_options();
				$value = $list[ $value ] ?? $value;
			}
		}

		switch ( $type ) {
			case 'bool':
				return true === $value || 'on' === $value || '1' === $value || 1 === $value;
			case 'domains':
				return array_values( array_filter( array_map( 'trim', preg_split( '/[\s,]+/', (string) $value ) ), 'strlen' ) );
			case 'prefix':
				return trim( str_replace( '%s', '', (string) $value ) );
		}
		$value = (string) $value;
		return 'title_separator' === $key || 'breadcrumbs_separator' === $key
			? html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' )
			: $value;
	}

	/** Validate a sent value into the normalised form. */
	private static function clean( $key, $value ) {
		$def  = self::definitions()[ $key ];
		$type = $def[0];
		$bad  = function ( $message, $next ) use ( $key ) {
			return WMC_Tool::error( 'wmc_bad_value', '"' . $key . '": ' . $message, $next );
		};

		if ( 'bool' === $type ) {
			return rest_sanitize_boolean( $value );
		}
		if ( 'domains' === $type ) {
			$domains = array();
			foreach ( (array) $value as $domain ) {
				$domain = strtolower( trim( (string) $domain ) );
				$host   = wp_parse_url( false === strpos( $domain, '//' ) ? '//' . $domain : $domain, PHP_URL_HOST );
				if ( ! $host || ! preg_match( '/^[a-z0-9.\-]+$/', $host ) ) {
					return $bad( '"' . $domain . '" is not a domain.', 'send plain domains like example.com.' );
				}
				$domains[] = $host;
			}
			return $domains;
		}

		$value = trim( (string) $value );

		if ( 0 === strpos( $type, 'verify:' ) ) {
			return self::parse_code( substr( $type, 7 ), $value );
		}
		if ( 'url' === $type ) {
			if ( '' === $value ) {
				return '';
			}
			$url = esc_url_raw( $value, array( 'http', 'https' ) );
			return $url && wp_parse_url( $url, PHP_URL_HOST ) ? $url : $bad( 'not a full URL.', 'send an https:// URL or an empty string.' );
		}
		if ( 'twitter' === $type ) {
			$value = ltrim( preg_replace( '#^https?://(www\.)?(twitter|x)\.com/#i', '', $value ), '@' );
			return '' === $value || preg_match( '/^[A-Za-z0-9_]{1,25}$/', $value ) ? $value : $bad( 'not a valid username.', 'send the name without @.' );
		}
		if ( 'woobase' === $type ) {
			return self::clean_base( $key, $value );
		}

		// sanitize_text_field would eat template variables such as %date%.
		$value = trim( wp_strip_all_tags( $value, true ) );

		if ( 'title_separator' === $key && 'yoast' === self::plugin() ) {
			$list = array_map(
				function ( $item ) {
					return html_entity_decode( $item, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				},
				WPSEO_Option_Titles::get_instance()->get_separator_options()
			);
			$value = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			if ( ! in_array( $value, $list, true ) ) {
				return $bad( 'Yoast only allows: ' . implode( ' ', $list ), 'send one of these characters.' );
			}
		}
		return $value;
	}

	private static function clean_base( $key, $value ) {
		$value = trim( preg_replace( '#/+#', '/', str_replace( '#', '', $value ) ), '/' );
		$rest  = 'woo_product_base' === $key ? str_replace( '%product_cat%', '', $value ) : $value;
		if ( ! preg_match( '#^[\p{L}\p{N}_\-/]*$#u', $rest ) ) {
			return WMC_Tool::error( 'wmc_bad_value', '"' . $key . '" may only contain letters, numbers, "-", "_" and "/"' . ( 'woo_product_base' === $key ? ' and %product_cat%.' : '.' ), 'send a slug such as "shop".' );
		}
		if ( 'woo_product_base' === $key ) {
			if ( '' === $value ) {
				return 'product';
			}
			// A base of only the category would collide with category URLs (WooCommerce does the same).
			return '%product_cat%' === $value ? 'product/%product_cat%' : $value;
		}
		if ( '' === $value ) {
			return 'woo_category_base' === $key ? 'product-category' : 'product-tag';
		}
		return $value;
	}

	private static function write( $key, $value ) {
		$def = self::definitions()[ $key ];

		if ( isset( $def['woo'] ) ) {
			$permalinks = (array) get_option( 'woocommerce_permalinks', array() );
			// WooCommerce stores a custom product base with a leading slash, the default one without.
			$stored = 'woo_product_base' === $key && 'product' !== $value ? '/' . $value : $value;

			$permalinks[ $def['woo'] ] = wc_sanitize_permalink( $stored );
			update_option( 'woocommerce_permalinks', $permalinks );
			return;
		}

		if ( 'rankmath' === self::plugin() ) {
			list( $file, $option ) = $def['rm'];
			$options = self::rm_options( $file );
			if ( 'bool' === $def[0] ) {
				$value = $value ? 'on' : 'off';
			} elseif ( 'domains' === $def[0] ) {
				$value = implode( "\n", $value );
			} elseif ( 'prefix' === $def[0] ) {
				$value = trim( $value . ' %s' );
			}
			$options[ $option ] = $value;
			if ( 'default_social_image' === $key ) {
				$options[ $option . '_id' ] = $value ? attachment_url_to_postid( $value ) : 0;
			}
			update_option( 'rank-math-options-' . $file, $options );
			if ( function_exists( 'rank_math' ) && isset( rank_math()->settings ) && method_exists( rank_math()->settings, 'reset' ) ) {
				rank_math()->settings->reset();
			}
			return;
		}

		list( $file, $option ) = $def['yoast'];
		if ( 'title_separator' === $key ) {
			foreach ( WPSEO_Option_Titles::get_instance()->get_separator_options() as $id => $char ) {
				if ( html_entity_decode( $char, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) === $value ) {
					$value = $id;
					break;
				}
			}
		}
		WPSEO_Options::set( $option, $value, $file );
		if ( 'default_social_image' === $key ) {
			WPSEO_Options::set( $option . '_id', $value ? attachment_url_to_postid( $value ) : '', $file );
		}
		WPSEO_Options::clear_cache();
	}

	// ------------------------------------------------------------------
	//  Tools
	// ------------------------------------------------------------------

	public static function get_settings() {
		$settings    = array();
		$unsupported = array();
		foreach ( array_keys( self::definitions() ) as $key ) {
			$reason = self::unsupported( $key );
			if ( $reason ) {
				$unsupported[ $key ] = $reason;
			} else {
				$settings[ $key ] = self::read( $key );
			}
		}

		return array(
			'success'     => true,
			'seo_plugin'  => self::plugin(),
			'settings'    => $settings,
			'unsupported' => (object) $unsupported,
			'url_changing_keys' => array_keys(
				array_filter(
					self::definitions(),
					function ( $def ) {
						return 'urls' === $def[1];
					}
				)
			),
		);
	}

	public static function update_settings( array $input ) {
		$dry_run = ! empty( $input['dry_run'] ) && rest_sanitize_boolean( $input['dry_run'] );
		$confirm = ! empty( $input['confirm_url_change'] ) && rest_sanitize_boolean( $input['confirm_url_change'] );
		unset( $input['dry_run'], $input['confirm_url_change'] );

		$defs        = self::definitions();
		$unsupported = array();
		$new         = array();

		foreach ( $input as $key => $value ) {
			if ( ! isset( $defs[ $key ] ) ) {
				return WMC_Tool::error( 'wmc_unknown_field', 'Unknown setting "' . $key . '".', 'read wmc/seo-get-settings for the keys.' );
			}
			$reason = self::unsupported( $key );
			if ( $reason ) {
				$unsupported[ $key ] = $reason;
				continue;
			}
			$clean = self::clean( $key, $value );
			if ( is_wp_error( $clean ) ) {
				return $clean;
			}
			$new[ $key ] = $clean;
		}

		if ( ! $new ) {
			if ( ! $unsupported ) {
				return WMC_Tool::error( 'wmc_nothing_to_change', 'No setting was sent.', 'send at least one setting key.' );
			}
			$lines = array();
			foreach ( $unsupported as $key => $reason ) {
				$lines[] = $key . ': ' . $reason;
			}
			return WMC_Tool::error( 'wmc_unsupported', 'Nothing was changed. Not supported on this site. ' . implode( ' ', $lines ) );
		}

		$changes = array();
		foreach ( $new as $key => $value ) {
			$current = self::read( $key );
			if ( $current !== $value ) {
				$changes[ $key ] = array( 'from' => $current, 'to' => $value );
			}
		}

		foreach ( array_keys( $changes ) as $key ) {
			if ( ! WMC_Tool::enabled( self::RESOURCE, $defs[ $key ][1] ) ) {
				return WMC_Tool::disabled( 'wmc/seo-update-settings (' . $key . ')' );
			}
		}

		if ( isset( $changes['woo_product_base'] ) || isset( $changes['woo_category_base'] ) || isset( $changes['woo_tag_base'] ) ) {
			$bases = array();
			foreach ( array( 'woo_product_base', 'woo_category_base', 'woo_tag_base' ) as $key ) {
				$bases[] = $new[ $key ] ?? self::read( $key );
			}
			if ( count( array_unique( $bases ) ) < 3 ) {
				return WMC_Tool::error( 'wmc_bad_value', 'Product, category and tag bases must be different.', 'choose distinct bases.' );
			}
		}

		$url_keys = array_values(
			array_filter(
				array_keys( $changes ),
				function ( $key ) use ( $defs ) {
					return 'urls' === $defs[ $key ][1];
				}
			)
		);
		$urls     = $url_keys ? self::url_report( $changes, $url_keys ) : null;

		$result = array(
			'success'    => true,
			'seo_plugin' => self::plugin(),
		);
		if ( $unsupported ) {
			$result['unsupported'] = $unsupported;
		}

		if ( $dry_run ) {
			$result['dry_run'] = true;
			$result['changes'] = (object) $changes;
			if ( $urls ) {
				$result['url_changes'] = $urls;
				$result['next_step']   = 'Nothing was changed. Show the user these URLs and the warning. If they agree, call again with confirm_url_change=true and without dry_run.';
			} else {
				$result['next_step'] = 'Nothing was changed. Call again without dry_run to apply.';
			}
			return $result;
		}

		if ( $urls && ! $confirm ) {
			$lines = array();
			foreach ( $urls['examples'] as $example ) {
				$lines[] = $example['type'] . ': ' . $example['before'] . ' -> ' . $example['after'];
			}
			foreach ( $urls['conflicts'] as $conflict ) {
				$lines[] = 'CONFLICT: ' . $conflict;
			}
			return WMC_Tool::error(
				'wmc_confirm_url_change',
				'Nothing was changed. ' . implode( ', ', $url_keys ) . ' changes public URLs. ' . implode( ' | ', $lines ) . ' | ' . $urls['warning'],
				'show this to the user, and only if they agree call again with confirm_url_change=true.'
			);
		}

		$failed = array();
		foreach ( array_keys( $changes ) as $key ) {
			self::write( $key, $new[ $key ] );
		}
		$stored = array();
		foreach ( $new as $key => $value ) {
			$stored[ $key ] = self::read( $key );
			if ( $stored[ $key ] !== $value ) {
				$failed[] = $key;
			}
		}

		if ( $url_keys ) {
			self::after_url_change( $url_keys );
			$result['url_changes']     = $urls;
			$result['rewrite_rules']   = 'flushed; they are rebuilt on the next page load';
		}

		$result['changed']  = array_keys( $changes );
		$result['stored']   = $stored;
		$result['verified'] = ! $failed;
		if ( $failed ) {
			$result['not_verified'] = $failed;
			$result['next_step']    = 'The plugin rejected or altered these values. Compare "stored" with what you sent.';
		}
		return $result;
	}

	// ------------------------------------------------------------------
	//  URL changes
	// ------------------------------------------------------------------

	private static function after_url_change( array $keys ) {
		// Rank Math and Yoast attach their rewrite filters when a request starts, so rules
		// built now would still be the old ones. Clear them last and let the next request build.
		add_action(
			'shutdown',
			function () {
				delete_option( 'rewrite_rules' );
			},
			PHP_INT_MAX
		);
		delete_option( 'rewrite_rules' );

		if ( 'yoast' !== self::plugin() || ! function_exists( 'YoastSEO' ) ) {
			return;
		}
		// Yoast caches URLs (used for canonical and og:url) in its indexables.
		$map = array(
			'strip_category_base' => array( 'term', 'category' ),
			'woo_product_base'    => array( 'post', 'product' ),
			'woo_category_base'   => array( 'term', 'product_cat' ),
			'woo_tag_base'        => array( 'term', 'product_tag' ),
		);
		try {
			$helper = YoastSEO()->classes->get( \Yoast\WP\SEO\Helpers\Indexable_Helper::class );
			foreach ( $keys as $key ) {
				if ( isset( $map[ $key ] ) ) {
					$helper->reset_permalink_indexables( $map[ $key ][0], $map[ $key ][1] );
				}
			}
		} catch ( \Throwable $e ) {
			error_log( 'WMC: could not reset Yoast permalinks: ' . $e->getMessage() ); // phpcs:ignore
		}
	}

	/** Before/after example URLs for the URL-changing keys. */
	private static function url_report( array $changes, array $url_keys ) {
		$value = function ( $key ) use ( $changes ) {
			if ( isset( $changes[ $key ] ) ) {
				return $changes[ $key ]['to'];
			}
			return self::unsupported( $key ) ? false : self::read( $key );
		};

		$affected = array();
		foreach ( $url_keys as $key ) {
			if ( 'strip_category_base' === $key ) {
				$affected['category'] = true;
			} elseif ( 'woo_product_base' === $key || 'remove_product_base' === $key ) {
				$affected['product'] = true;
			} elseif ( 'woo_tag_base' === $key ) {
				$affected['product_tag'] = true;
			} else {
				$affected['product_cat'] = true;
			}
		}

		$examples  = array();
		$conflicts = array();
		foreach ( array_keys( $affected ) as $type ) {
			if ( 'product' === $type ) {
				$posts = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'numberposts' => 1 ) );
				if ( ! $posts ) {
					continue;
				}
				$base = trim( (string) $value( 'woo_product_base' ), '/' );
				if ( false !== strpos( $base, '%product_cat%' ) ) {
					$terms = get_the_terms( $posts[0]->ID, 'product_cat' );
					$term  = $terms && ! is_wp_error( $terms ) ? self::deepest( $terms ) : null;
					$path  = $term ? self::term_path( $term ) : 'uncategorized';
					$full  = str_replace( '%product_cat%', $path, $base );
					if ( $value( 'remove_product_base' ) ) {
						$full = trim( str_replace( '%product_cat%', '', $base ), '/' ) ? $path : $full;
					}
				} else {
					$full = $value( 'remove_product_base' ) ? '' : $base;
				}
				$before = get_permalink( $posts[0] );
				$after  = self::url( $full . '/' . $posts[0]->post_name );
				$count  = (int) wp_count_posts( 'product' )->publish;

				if ( $value( 'remove_product_base' ) ) {
					$conflicts = array_merge( $conflicts, self::product_slug_conflicts() );
				}
			} else {
				$terms = get_terms( array( 'taxonomy' => $type, 'hide_empty' => false ) );
				if ( is_wp_error( $terms ) || ! $terms ) {
					continue;
				}
				$term   = self::deepest( $terms );
				$before = get_term_link( $term );
				$count  = count( $terms );

				if ( 'category' === $type ) {
					global $wp_rewrite;
					$full  = str_replace( '%category%', self::term_path( $term ), $wp_rewrite->get_category_permastruct() );
					$base  = trim( get_option( 'category_base' ) ? get_option( 'category_base' ) : 'category', '/' ) . '/';
					$strip = $value( 'strip_category_base' );
					if ( $strip ) {
						$full = preg_replace( '`' . preg_quote( $base, '`' ) . '`u', '', $full, 1 );
					}
					$after = self::url( $full );
				} else {
					$base = trim( (string) $value( 'product_tag' === $type ? 'woo_tag_base' : 'woo_category_base' ), '/' );
					$path = self::term_path( $term );
					if ( 'product_cat' === $type ) {
						$strip = $value( 'remove_product_category_base' );
						$base  = $strip ? '' : $base;
						$path  = $value( 'remove_product_category_parent_slugs' ) ? $term->slug : $path;
					} else {
						$strip = false;
					}
					$after = self::url( $base . '/' . $path );
				}

				if ( $strip ) {
					foreach ( $terms as $candidate ) {
						$path = 'product_cat' === $type && $value( 'remove_product_category_parent_slugs' ) ? $candidate->slug : self::term_path( $candidate );
						$page = get_page_by_path( $path );
						if ( $page && 'publish' === $page->post_status ) {
							$conflicts[] = $type . ' "' . $candidate->name . '" and page "' . $page->post_title . '" would share the URL /' . $path . '/.';
						}
					}
				}
			}

			$examples[] = array(
				'type'     => $type,
				'affected' => $count,
				'before'   => is_wp_error( $before ) ? '' : $before,
				'after'    => $after,
			);
		}

		$extra = '';
		if ( ! empty( $changes['remove_product_category_parent_slugs']['to'] ) ) {
			$extra = ' Rank Math does not reliably redirect old nested category URLs when parent slugs are removed; check them and add redirects.';
		}

		return array(
			'examples'  => $examples,
			'conflicts' => array_values( array_unique( array_slice( $conflicts, 0, 20 ) ) ),
			'warning'   => 'Existing links, bookmarks and search results point to the old URLs. Redirects are needed: check the old URLs after the change and add 301 redirects for any that do not redirect ('
				. ( 'rankmath' === self::plugin() ? 'wmc/rankmath-set-redirect' : 'wmc/manage-redirects' ) . ').' . $extra,
		);
	}

	private static function url( $path ) {
		return home_url( user_trailingslashit( '/' . trim( preg_replace( '#/+#', '/', $path ), '/' ) ) );
	}

	/** A nested term shows the effect best. */
	private static function deepest( array $terms ) {
		$best  = reset( $terms );
		$depth = -1;
		foreach ( $terms as $term ) {
			$level = count( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) );
			if ( $level > $depth ) {
				$best  = $term;
				$depth = $level;
			}
		}
		return $best;
	}

	private static function term_path( $term ) {
		$slugs = array( $term->slug );
		foreach ( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) as $id ) {
			array_unshift( $slugs, get_term( $id )->slug );
		}
		return implode( '/', $slugs );
	}

	private static function product_slug_conflicts() {
		global $wpdb;
		$rows = $wpdb->get_col(
			"SELECT DISTINCT p.post_name FROM {$wpdb->posts} p INNER JOIN {$wpdb->posts} o ON o.post_name = p.post_name
			WHERE p.post_type = 'product' AND p.post_status = 'publish' AND o.post_type IN ('page','post') AND o.post_status = 'publish' LIMIT 10"
		);
		return array_map(
			function ( $slug ) {
				return 'A product and a page or post both use the slug "' . $slug . '".';
			},
			(array) $rows
		);
	}

	// ------------------------------------------------------------------
	//  Verification codes
	// ------------------------------------------------------------------

	/** Accept a bare code or the whole meta tag. */
	private static function parse_code( $engine, $value ) {
		$value = trim( wp_unslash( html_entity_decode( $value, ENT_QUOTES, 'UTF-8' ) ) );
		if ( '' === $value ) {
			return '';
		}
		$name = self::ENGINES[ $engine ];

		if ( false !== stripos( $value, '<meta' ) ) {
			if ( ! preg_match( '/\bname\s*=\s*["\']([^"\']+)["\']/i', $value, $found_name )
				|| ! preg_match( '/\bcontent\s*=\s*["\']([^"\']+)["\']/i', $value, $found_content ) ) {
				return WMC_Tool::error( 'wmc_bad_code', 'That meta tag has no name and content.', 'paste the full tag, e.g. <meta name="' . $name . '" content="..." />.' );
			}
			if ( 0 !== strcasecmp( $found_name[1], $name ) ) {
				$other = array_search( strtolower( $found_name[1] ), self::ENGINES, true );
				return WMC_Tool::error( 'wmc_wrong_engine', 'That tag is "' . $found_name[1] . '", not a ' . $engine . ' tag.', $other ? 'call again with engine="' . $other . '".' : 'ask the user for the ' . $name . ' tag.' );
			}
			$value = trim( $found_content[1] );
		}

		if ( preg_match( '/^google-site-verification=/i', $value ) || preg_match( '/^google[0-9a-f]+\.html$/i', $value ) ) {
			return WMC_Tool::error( 'wmc_bad_code', 'That is a DNS record or HTML file verification, not the HTML meta tag.', 'ask the user to choose "HTML tag" in Search Console and paste that tag.' );
		}

		// Yoast keeps only hexadecimal codes for these three.
		$hex = 'yoast' === self::plugin() && in_array( $engine, array( 'bing', 'yandex', 'pinterest' ), true );
		if ( ! preg_match( $hex ? '/^[A-Fa-f0-9_\-]+$/' : '/^[A-Za-z0-9_\-+=.]+$/', $value ) ) {
			return WMC_Tool::error( 'wmc_bad_code', 'This does not look like a ' . $engine . ' verification code.', 'ask the user to copy the meta tag again.' );
		}
		return $value;
	}

	/** true/false when the home page could be fetched, null when it could not. */
	private static function on_front_page( $engine, $code ) {
		$response = wp_remote_get(
			add_query_arg( 'wmc_check', wp_rand(), home_url( '/' ) ),
			array( 'timeout' => 15, 'sslverify' => false )
		);
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$head = preg_split( '#</head>#i', wp_remote_retrieve_body( $response ) )[0];
		preg_match_all( '/<meta\b[^>]*>/i', $head, $tags );
		$found = false;
		foreach ( $tags[0] as $tag ) {
			if ( preg_match( '/\bname\s*=\s*["\']' . preg_quote( self::ENGINES[ $engine ], '/' ) . '["\']/i', $tag )
				&& ( '' === $code || preg_match( '/\bcontent\s*=\s*["\']' . preg_quote( $code, '/' ) . '["\']/', $tag ) ) ) {
				$found = true;
			}
		}
		return $found;
	}

	public static function set_verification_code( array $input ) {
		$engine = $input['engine'] ?? '';
		if ( ! isset( self::ENGINES[ $engine ] ) ) {
			return WMC_Tool::error( 'wmc_bad_engine', 'Unknown engine.', 'use one of: ' . implode( ', ', array_keys( self::ENGINES ) ) . '.' );
		}
		$key    = $engine . '_verification';
		$reason = self::unsupported( $key );
		if ( $reason ) {
			return WMC_Tool::error( 'wmc_unsupported', $reason, 'activate Rank Math or Yoast SEO first.' );
		}

		$code = self::parse_code( $engine, (string) ( $input['code'] ?? '' ) );
		if ( is_wp_error( $code ) ) {
			return $code;
		}

		$previous = self::read( $key );
		self::write( $key, $code );
		$stored = self::read( $key );
		if ( $stored !== $code ) {
			return WMC_Tool::error( 'wmc_not_saved', 'The SEO plugin did not keep this code.', 'ask the user to check the code.' );
		}

		$live   = self::on_front_page( $engine, $code );
		$result = array(
			'success'    => true,
			'seo_plugin' => self::plugin(),
			'engine'     => $engine,
			'stored'     => $stored,
			'previous'   => $previous,
			'verified'   => true,
		);
		if ( '' === $code ) {
			$result['still_on_front_page'] = $live;
			return $result;
		}
		$result['on_front_page'] = $live;
		if ( true === $live ) {
			$result['next_step'] = 'The tag is on the home page. The user can now press "Verify" in the webmaster tool.';
		} elseif ( false === $live ) {
			$result['next_step'] = 'Saved, but the tag is not in the home page head. Clear the page cache; check for a maintenance or coming-soon page and that the theme calls wp_head().';
		} else {
			$result['next_step'] = 'Saved. This server could not load its own home page, so ask the user to view the home page source and look for ' . self::ENGINES[ $engine ] . '.';
		}
		return $result;
	}
}

WMC_SEO_Settings::init();
