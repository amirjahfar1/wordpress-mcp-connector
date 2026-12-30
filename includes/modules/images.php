<?php
/**
 * Smaller images. Next to every JPEG and PNG (and each of its sizes) a WebP copy is kept,
 * photo.jpg.webp, and pages show the copy. The originals are never changed, so switching
 * the module off brings everything back at once.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Module_Images {

	const META = '_wmc_webp';

	public static function info() {
		return array(
			'title'  => 'Smaller images',
			'icon'   => 'format-image',
			'colour' => 'green',
			'desc'   => 'Keeps a WebP copy of every JPEG and PNG and shows it on your pages, which then load faster. The original files are not touched.',
			'note'   => self::supported() ? '' : 'This server cannot make WebP images. Ask your host to add WebP to the PHP extension GD or Imagick.',
			'fields' => array(
				'quality' => array( 'label' => 'Quality of the copies', 'type' => 'number', 'default' => 80, 'min' => 40, 'max' => 100, 'help' => 'From 40 to 100. 80 looks the same to most people. Applies to images handled from now on.' ),
				'max'     => array( 'label' => 'Largest width or height of new uploads, in pixels', 'type' => 'number', 'default' => 2560, 'min' => 800, 'max' => 10000, 'help' => 'WordPress shows a smaller version of images above this and keeps the original file.' ),
			),
		);
	}

	private static function supported() {
		return wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
	}

	public static function boot() {
		add_filter( 'big_image_size_threshold', array( self::class, 'threshold' ) );
		add_filter( 'wp_generate_attachment_metadata', array( self::class, 'after_upload' ), 99, 2 );
		add_filter( 'wp_delete_file', array( self::class, 'delete_copy' ) );
		add_action( 'template_redirect', array( self::class, 'start' ), 0 );
		add_action( 'wp_ajax_wmc_images', array( self::class, 'ajax' ) );
		add_action( 'wmc_register_tools', array( self::class, 'register' ) );
		WMC_Tool::module(
			array(
				'id'      => 'mod_images',
				'title'   => 'Smaller Images',
				'group'   => 'content',
				'toggles' => array(
					'read'  => array( 'label' => 'See Image Savings', 'desc' => 'How many images have a WebP copy and what that saves.', 'badge' => 'read' ),
					'write' => array( 'label' => 'Make Images Smaller', 'desc' => 'Make WebP copies of images that have none. Originals stay.', 'badge' => 'write' ),
				),
				'prompt'  => 'New uploads get WebP copies by themselves. For older images call wmc/optimize-images again until remaining is 0; wmc/get-image-savings shows the state without changing anything. The page HTML shows .jpg.webp addresses; image tools and the media library keep naming the original file.',
			)
		);
	}

	public static function threshold( $size ) {
		return false === $size ? $size : (int) WMC_Modules::get( 'images', 'max' );
	}

	// ------------------------------------------------------------------
	//  Making copies
	// ------------------------------------------------------------------

	private static function files( $id, $metadata ) {
		$main = (string) get_attached_file( $id );
		if ( '' === $main ) {
			return array();
		}
		$files = array( $main );
		foreach ( is_array( $metadata ) ? (array) ( $metadata['sizes'] ?? array() ) : array() as $size ) {
			if ( ! empty( $size['file'] ) ) {
				$files[] = path_join( dirname( $main ), wp_basename( $size['file'] ) );
			}
		}
		return array_values( array_unique( preg_grep( '#\.(jpe?g|png)$#i', $files ) ) );
	}

	/** Returns bytes saved, 0 when a copy would not be smaller, or WP_Error. */
	private static function convert( $file ) {
		$copy = $file . '.webp';
		if ( ! is_file( $file ) ) {
			return new WP_Error( 'wmc_missing', wp_basename( $file ) . ' is missing on the server.' );
		}
		if ( is_file( $copy ) && filemtime( $copy ) >= filemtime( $file ) ) {
			return max( 0, filesize( $file ) - filesize( $copy ) );
		}
		wp_raise_memory_limit( 'image' );
		$editor = wp_get_image_editor( $file );
		if ( is_wp_error( $editor ) ) {
			return $editor;
		}
		$editor->set_quality( (int) WMC_Modules::get( 'images', 'quality' ) );
		$saved = $editor->save( $copy, 'image/webp' );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		clearstatcache();
		if ( $saved['path'] !== $copy || ! is_file( $copy ) || ! filesize( $copy ) || filesize( $copy ) >= filesize( $file ) ) {
			@unlink( $saved['path'] === $file ? $copy : $saved['path'] ); // phpcs:ignore
			return 0;
		}
		return filesize( $file ) - filesize( $copy );
	}

	private static function convert_attachment( $id, $metadata ) {
		$result = array( 'files' => 0, 'saved' => 0, 'error' => '' );
		foreach ( self::files( $id, $metadata ) as $file ) {
			$saved = self::convert( $file );
			if ( is_wp_error( $saved ) ) {
				$result['error'] = $saved->get_error_message();
			} elseif ( $saved ) {
				++$result['files'];
				$result['saved'] += $saved;
			}
		}
		update_post_meta( $id, self::META, $result );
		return $result;
	}

	public static function after_upload( $metadata, $id ) {
		if ( in_array( get_post_mime_type( $id ), array( 'image/jpeg', 'image/png' ), true ) && self::supported() ) {
			self::convert_attachment( $id, $metadata );
		}
		return $metadata;
	}

	public static function delete_copy( $file ) {
		if ( is_string( $file ) && preg_match( '#\.(jpe?g|png)$#i', $file ) && is_file( $file . '.webp' ) ) {
			@unlink( $file . '.webp' ); // phpcs:ignore
		}
		return $file;
	}

	private static function query( $compare, $number ) {
		return new WP_Query(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'post_mime_type'         => array( 'image/jpeg', 'image/png' ),
				'meta_query'             => array( array( 'key' => self::META, 'compare' => $compare ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
				'fields'                 => 'ids',
				'posts_per_page'         => $number,
				'orderby'                => 'ID',
				'order'                  => 'DESC',
				'update_post_term_cache' => false,
			)
		);
	}

	public static function status() {
		global $wpdb;
		$saved  = 0;
		$errors = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", self::META ) ) as $row ) {
			$data   = (array) maybe_unserialize( $row->meta_value );
			$saved += (int) ( $data['saved'] ?? 0 );
			if ( ! empty( $data['error'] ) && count( $errors ) < 10 ) {
				$errors[] = array( 'id' => (int) $row->post_id, 'error' => $data['error'] );
			}
		}
		return array(
			'done'        => (int) self::query( 'EXISTS', 1 )->found_posts,
			'remaining'   => (int) self::query( 'NOT EXISTS', 1 )->found_posts,
			'saved_bytes' => $saved,
			'saved'       => $saved ? size_format( $saved, 1 ) : '0 B',
			'errors'      => $errors,
		);
	}

	/** Works for up to about 15 seconds, so no server cuts it off. */
	public static function batch() {
		if ( ! self::supported() ) {
			return WMC_Tool::error( 'wmc_no_webp', 'This server cannot make WebP images.', 'tell the user to ask the host for WebP support in GD or Imagick.' );
		}
		$end  = microtime( true ) + 15;
		$done = 0;
		foreach ( self::query( 'NOT EXISTS', 50 )->posts as $id ) {
			self::convert_attachment( $id, wp_get_attachment_metadata( $id, true ) );
			++$done;
			if ( microtime( true ) > $end ) {
				break;
			}
		}
		return array( 'converted_now' => $done ) + self::status();
	}

	// ------------------------------------------------------------------
	//  Showing copies
	// ------------------------------------------------------------------

	public static function start() {
		if ( is_feed() || is_robots() || is_trackback() || is_customize_preview() || isset( $_GET['elementor-preview'] ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		ob_start( array( self::class, 'rewrite' ) );
	}

	/** Changes image addresses in img, source, image preloads and inline CSS. Links to the full image stay. */
	public static function rewrite( $html ) {
		if ( ! is_string( $html ) || false === stripos( $html, '<html' ) ) {
			return $html;
		}
		$out = preg_replace_callback(
			'#<(?:img|source)\b[^>]*>|<link\b[^>]*\bas=["\']?image\b[^>]*>|url\([^)]{1,1000}\)#i',
			function ( $tag ) {
				return self::replace_addresses( $tag[0] );
			},
			$html
		);
		return null === $out ? $html : $out;
	}

	private static function replace_addresses( $text ) {
		static $pattern = null;
		static $dir     = '';
		if ( null === $pattern ) {
			$uploads = wp_get_upload_dir();
			$dir     = $uploads['basedir'];
			$base    = preg_replace( '#^https?:#i', '', $uploads['baseurl'] );
			$path    = (string) wp_parse_url( $uploads['baseurl'], PHP_URL_PATH );
			$pattern = '#((?:(?:https?:)?' . preg_quote( $base, '#' ) . ')|(?<=["\'(\s,=])' . preg_quote( $path, '#' ) . ')(/[^\s"\'<>?\#,()]+?\.(?:jpe?g|png))(?=["\'\s,)?\#>]|&quot;|&\#0?39;|$)#i';
		}
		return (string) preg_replace_callback(
			$pattern,
			function ( $found ) use ( $dir ) {
				static $known = array();
				$path = $found[2];
				if ( ! isset( $known[ $path ] ) ) {
					$file           = $dir . rawurldecode( $path );
					$known[ $path ] = false === strpos( $file, '..' ) && is_file( $file . '.webp' ) && ( ! is_file( $file ) || filemtime( $file . '.webp' ) >= filemtime( $file ) );
				}
				return $known[ $path ] ? $found[0] . '.webp' : $found[0];
			},
			$text
		);
	}

	// ------------------------------------------------------------------
	//  Tools and page
	// ------------------------------------------------------------------

	public static function register() {
		$can = function () {
			return current_user_can( 'upload_files' ) && current_user_can( 'edit_others_posts' );
		};
		WMC_Tool::register(
			'wmc/get-image-savings',
			array(
				'label'       => 'Get Image Savings',
				'description' => 'How many JPEG and PNG images have a smaller WebP copy, how many still wait, bytes saved, and errors.',
				'readonly'    => true,
				'toggle'      => array( 'mod_images', 'read' ),
				'permission'  => $can,
				'execute'     => array( self::class, 'status' ),
			)
		);
		WMC_Tool::register(
			'wmc/optimize-images',
			array(
				'label'       => 'Optimize Images',
				'description' => 'Make WebP copies of images that have none, for about 15 seconds per call. Originals are not changed. Call again while remaining is above 0.',
				'toggle'      => array( 'mod_images', 'write' ),
				'permission'  => $can,
				'execute'     => array( self::class, 'batch' ),
			)
		);
	}

	public static function ajax() {
		check_ajax_referer( 'wmc_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}
		$result = self::batch();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => 'This server cannot make WebP images.' ) );
		}
		wp_send_json_success( $result );
	}

	public static function panel() {
		$status = self::status();
		?>
		<section class="wmc-panel">
			<h2>Images on this site</h2>
			<p id="wmc-images-text"><?php echo esc_html( sprintf( '%1$s of %2$s images are done, %3$s saved.', number_format_i18n( $status['done'] ), number_format_i18n( $status['done'] + $status['remaining'] ), $status['saved'] ) ); ?></p>
			<?php if ( $status['remaining'] && self::supported() ) : ?>
				<p><button type="button" class="button button-primary" id="wmc-images-run">Convert the other <?php echo esc_html( number_format_i18n( $status['remaining'] ) ); ?></button></p>
			<?php endif; ?>
			<?php if ( $status['errors'] ) : ?>
				<details><summary>Images with a problem</summary><ul>
				<?php foreach ( $status['errors'] as $error ) : ?>
					<li>#<?php echo (int) $error['id']; ?>: <?php echo esc_html( $error['error'] ); ?></li>
				<?php endforeach; ?>
				</ul></details>
			<?php endif; ?>
			<p class="wmc-soft">If you use a caching plugin, empty its cache afterwards.</p>
		</section>
		<?php
	}
}
