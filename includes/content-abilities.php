<?php
/**
 * Read a single post of any type and say where its content lives.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Content {

	public static function init() {
		add_action( 'wmc_register_tools', array( self::class, 'register' ) );
	}

	public static function register() {
		WMC_Tool::register(
			'wmc/inspect-post',
			array(
				'label'       => 'Inspect Post',
				'description' => 'CALL THIS FIRST before editing any post, page or product. Takes post_id or url. Returns the editor type, where the content is stored, which tool to use, the full stored content, terms, author, parent, template, featured image, SEO plugin and custom field keys.',
				'properties'  => array(
					'post_id' => array( 'type' => 'integer', 'description' => 'Post, page, product or other post type ID.' ),
					'url'     => array( 'type' => 'string', 'description' => 'Page URL, used when post_id is not known.' ),
				),
				'readonly'    => true,
				'toggle'      => array( 'posts', 'read' ),
				'permission'  => array( self::class, 'can_read' ),
				'execute'     => array( self::class, 'inspect' ),
			)
		);
	}

	private static function resolve_id( array $input ) {
		if ( ! empty( $input['post_id'] ) ) {
			return (int) $input['post_id'];
		}
		if ( empty( $input['url'] ) ) {
			return 0;
		}
		$id = url_to_postid( $input['url'] );
		if ( ! $id && untrailingslashit( $input['url'] ) === untrailingslashit( home_url() ) ) {
			$id = (int) get_option( 'page_on_front' );
		}
		return $id;
	}

	public static function can_read( $input = array() ) {
		$id = self::resolve_id( (array) $input );
		return $id ? current_user_can( 'edit_post', $id ) : current_user_can( 'edit_posts' );
	}

	/** Which editor holds the content: elementor, divi, bricks, wpbakery, blocks or classic. */
	public static function editor( $id ) {
		$content = (string) get_post_field( 'post_content', $id, 'raw' );
		if ( 'builder' === get_post_meta( $id, '_elementor_edit_mode', true ) ) {
			return 'elementor';
		}
		if ( 'on' === get_post_meta( $id, '_et_pb_use_builder', true ) ) {
			return 'divi';
		}
		if ( get_post_meta( $id, '_bricks_page_content_2', true ) ) {
			return 'bricks';
		}
		if ( false !== strpos( $content, '[vc_' ) || 'true' === get_post_meta( $id, '_wpb_vc_js_status', true ) ) {
			return 'wpbakery';
		}
		return has_blocks( $content ) ? 'blocks' : 'classic';
	}

	public static function inspect( array $input ) {
		$id   = self::resolve_id( $input );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post ) {
			return WMC_Tool::error( 'wmc_not_found', 'No post found.', 'pass a valid post_id, or the full URL of a post or page.' );
		}

		$meta_keys = array_keys( get_post_meta( $id ) );
		$content   = $post->post_content;

		$editor    = self::editor( $id );

		if ( 'elementor' === $editor ) {
			$where  = 'Post meta _elementor_data. Writing post_content changes NOTHING on the live page.';
			$tool   = defined( 'ELEMENTOR_VERSION' )
				? 'wmc/elementor-inspect, then wmc/elementor-update-elements. Never write post_content or _elementor_data.'
				: 'Elementor is not active. Do not rewrite this content.';
		} elseif ( 'divi' === $editor ) {
			$where  = 'Divi shortcodes in post_content.';
			$tool   = 'No Divi editing tool exists yet. Do not rewrite the whole content.';
		} elseif ( 'bricks' === $editor ) {
			$where  = 'Post meta _bricks_page_content_2. Writing post_content changes NOTHING on the live page.';
			$tool   = 'No Bricks editing tool exists yet. Tell the user to edit this page in Bricks.';
		} elseif ( 'wpbakery' === $editor ) {
			$where  = 'WPBakery shortcodes in post_content.';
			$tool   = defined( 'WPB_VC_VERSION' )
				? 'wmc/wpbakery-inspect, then wmc/wpbakery-update-element. Never send the whole content to update-post or update-page.'
				: 'WPBakery is not active. Do not rewrite this content.';
		} elseif ( 'blocks' === $editor ) {
			$where  = 'Gutenberg blocks in post_content.';
			$tool   = 'wmc/update-post or wmc/update-page. Send the complete content and keep all block comments unchanged.';
		} else {
			$where  = 'HTML in post_content.';
			$tool   = 'wmc/update-post or wmc/update-page. Send the complete content.';
		}
		if ( 'product' === $post->post_type && in_array( $editor, array( 'classic', 'blocks' ), true ) ) {
			$tool = 'wmc/update-woo-product (description, short_description).';
		}

		if ( defined( 'RANK_MATH_VERSION' ) ) {
			$seo = array( 'plugin' => 'rankmath', 'read' => 'rank-math/get-post-seo-meta', 'write' => 'wmc/rankmath-set-seo' );
		} elseif ( defined( 'WPSEO_VERSION' ) ) {
			$seo = array( 'plugin' => 'yoast', 'read' => 'wmc/yoast-get-post-seo', 'write' => 'wmc/yoast-set-post-seo' );
		} else {
			$seo = array( 'plugin' => 'other or none', 'read' => 'wmc/get-post-seo', 'write' => 'wmc/set-post-seo' );
		}

		$terms = array();
		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$names = wp_get_object_terms( $id, $taxonomy, array( 'fields' => 'id=>name' ) );
			if ( ! is_wp_error( $names ) && $names ) {
				$terms[ $taxonomy ] = $names;
			}
		}
		$image  = (int) get_post_thumbnail_id( $id );
		$author = get_userdata( $post->post_author );

		return array(
			'post_id'           => $id,
			'post_type'         => $post->post_type,
			'status'            => $post->post_status,
			'title'             => $post->post_title,
			'slug'              => $post->post_name,
			'url'               => get_permalink( $id ),
			'excerpt'           => $post->post_excerpt,
			'date'              => $post->post_date,
			'modified_gmt'      => $post->post_modified_gmt,
			'author'            => array( 'id' => (int) $post->post_author, 'name' => $author ? $author->display_name : '' ),
			'parent'            => (int) $post->post_parent,
			'menu_order'        => (int) $post->menu_order,
			'template'          => get_page_template_slug( $id ) ? get_page_template_slug( $id ) : 'default',
			'comment_status'    => $post->comment_status,
			'password_protected' => '' !== $post->post_password,
			'terms'             => $terms,
			'featured_image'    => $image ? array( 'id' => $image, 'url' => wp_get_attachment_url( $image ) ) : null,
			'is_front_page'     => (int) get_option( 'page_on_front' ) === $id,
			'editor'            => $editor,
			'content_stored_in' => $where,
			'edit_with'         => $tool,
			'content'           => $content,
			'seo'               => $seo + array( 'site_settings' => 'wmc/seo-get-settings, wmc/seo-update-settings, wmc/seo-set-verification-code' ),
			'meta_keys'         => $meta_keys, // Values: wmc/get-post-meta.
		);
	}
}

WMC_Content::init();
