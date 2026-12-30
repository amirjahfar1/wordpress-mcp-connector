<?php
/**
 * Media: uploading (used by wmc/create-media), featured images, resized copies.
 * Also reading one user, which has no better home.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_WP_Media {

	public static function init() {
		WMC_Tool::module(
			array(
				'id'      => 'wp_media',
				'title'   => 'Images: Featured and Resized',
				'icon'    => '🖼️',
				'toggles' => array(
					'write' => array( 'label' => 'Set Featured Image, Resize Images', 'desc' => 'Resizing makes a new file; the original stays.', 'badge' => 'write' ),
				),
				'prompt'  => 'Upload with wmc/create-media: url for a file on the web, or data (base64) with filename for a file that is only on the user\'s computer. Always give alt_text.',
			)
		);
		WMC_Tool::module(
			array(
				'id'      => 'wp_users',
				'title'   => 'User Details',
				'icon'    => '👤',
				'toggles' => array(
					'read' => array( 'label' => 'Read One User', 'desc' => 'Profile, roles, number of posts and sign-ins. Never the password.', 'badge' => 'read' ),
				),
			)
		);
		add_action( 'wmc_register_tools', array( self::class, 'register' ) );
	}

	public static function register() {
		WMC_Tool::register(
			'wmc/set-featured-image',
			array(
				'label'       => 'Set Featured Image',
				'description' => 'Set or remove the featured image of a post, page, product or custom type entry.',
				'properties'  => array(
					'post_id'  => array( 'type' => 'integer', 'minimum' => 1 ),
					'media_id' => array( 'type' => 'integer', 'minimum' => 0, 'description' => 'Image ID from the media library; 0 removes the featured image.' ),
				),
				'required'    => array( 'post_id', 'media_id' ),
				'toggle'      => array( 'wp_media', 'write' ),
				'permission'  => function () {
					return current_user_can( 'edit_posts' );
				},
				'execute'     => array( self::class, 'set_featured' ),
			)
		);
		WMC_Tool::register(
			'wmc/resize-media',
			array(
				'label'       => 'Resize Media',
				'description' => 'Make a smaller, cropped or converted copy of an image as a new media item. The original and every page that uses it stay as they are.',
				'properties'  => array(
					'media_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					'width'    => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 10000 ),
					'height'   => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 10000, 'description' => 'With only one of width and height the other follows.' ),
					'crop'     => array( 'type' => 'boolean', 'default' => false, 'description' => 'Cut to exactly width x height from the center instead of fitting inside.' ),
					'format'   => array( 'type' => 'string', 'enum' => array( 'same', 'jpeg', 'png', 'webp', 'avif' ), 'default' => 'same' ),
					'quality'  => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 82 ),
				),
				'required'    => array( 'media_id' ),
				'toggle'      => array( 'wp_media', 'write' ),
				'permission'  => function () {
					return current_user_can( 'upload_files' );
				},
				'execute'     => array( self::class, 'resize' ),
			)
		);
		WMC_Tool::register(
			'wmc/get-user',
			array(
				'label'       => 'Get User',
				'description' => 'One user in detail: profile, roles, language, number of entries, registration date, active sign-ins and application passwords (number only). Find users with wmc/get-users.',
				'properties'  => array(
					'user_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					'login'   => array( 'type' => 'string', 'description' => 'User name or email address, instead of user_id.' ),
				),
				'readonly'    => true,
				'toggle'      => array( 'wp_users', 'read' ),
				'permission'  => function () {
					return current_user_can( 'list_users' );
				},
				'execute'     => array( self::class, 'get_user' ),
			)
		);
	}

	/** Upload from a URL or from base64. Called by wmc/create-media. */
	public static function upload( array $input ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';

		$url  = trim( (string) ( $input['url'] ?? '' ) );
		$data = (string) ( $input['data'] ?? '' );
		if ( ( '' === $url ) === ( '' === $data ) ) {
			return WMC_Tool::error( 'wmc_no_file', 'Give either url or data, not ' . ( '' === $url ? 'neither' : 'both' ) . '. Nothing was uploaded.' );
		}
		$name = sanitize_file_name( (string) ( $input['filename'] ?? '' ) );
		if ( '' !== $data ) {
			$data  = preg_replace( '#^data:[^,]*,#', '', $data );
			$bytes = base64_decode( preg_replace( '#\s+#', '', $data ), true );
			if ( false === $bytes || '' === $bytes ) {
				return WMC_Tool::error( 'wmc_bad_data', 'data is not valid base64. Nothing was uploaded.' );
			}
			if ( '' === $name || false === strpos( $name, '.' ) ) {
				return WMC_Tool::error( 'wmc_no_filename', 'data needs a filename with extension, for example photo.jpg.' );
			}
			$file = wp_tempnam( $name );
			if ( ! $file || false === file_put_contents( $file, $bytes ) ) {
				return WMC_Tool::error( 'wmc_no_temp', 'The server could not store the file.' );
			}
		} else {
			$file = download_url( $url, 60 );
			if ( is_wp_error( $file ) ) {
				return WMC_Tool::error( 'wmc_download_failed', 'The file could not be downloaded: ' . $file->get_error_message(), 'check that the URL opens the file itself without a login, or send the file as data.' );
			}
			if ( '' === $name ) {
				$name = sanitize_file_name( rawurldecode( wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) );
			}
			// Addresses such as /image?id=5 have no extension; the content tells.
			if ( ! wp_check_filetype( $name )['ext'] ) {
				$mime = function_exists( 'mime_content_type' ) ? mime_content_type( $file ) : wp_get_image_mime( $file );
				$ext  = $mime ? explode( '|', (string) array_search( $mime, get_allowed_mime_types(), true ) )[0] : '';
				$name = ( '' === $name ? 'file' : $name ) . ( $ext ? '.' . $ext : '' );
			}
		}
		if ( filesize( $file ) > wp_max_upload_size() && wp_max_upload_size() ) {
			$size = size_format( filesize( $file ) );
			wp_delete_file( $file );
			return WMC_Tool::error( 'wmc_too_big', 'The file has ' . $size . '; this site allows ' . size_format( wp_max_upload_size() ) . '.', 'make it smaller first.' );
		}

		$type = (string) wp_check_filetype( $name )['type'];
		if ( 0 === strpos( $type, 'image/' ) && 'image/svg+xml' !== $type && ! wp_get_image_mime( $file ) ) {
			wp_delete_file( $file );
			return WMC_Tool::error( 'wmc_upload_failed', $name . ' is not a real image. Nothing was uploaded.', 'a web page instead of the image is the usual reason: open the URL and check.' );
		}

		$post_id = (int) ( $input['post_id'] ?? 0 );
		$post    = array();
		foreach ( array( 'title' => 'post_title', 'description' => 'post_content', 'caption' => 'post_excerpt' ) as $from => $to ) {
			if ( isset( $input[ $from ] ) ) {
				$post[ $to ] = wp_slash( $input[ $from ] );
			}
		}
		$id = media_handle_sideload( array( 'name' => $name, 'tmp_name' => $file ), $post_id, null, $post );
		if ( is_wp_error( $id ) ) {
			if ( file_exists( $file ) ) {
				wp_delete_file( $file );
			}
			return WMC_Tool::error( 'wmc_upload_failed', $id->get_error_message(), 'WordPress accepts only file types it allows, and the extension must match the content.' );
		}
		if ( isset( $input['alt_text'] ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $input['alt_text'] ) );
		}
		$out = array( 'success' => true ) + self::describe( $id );
		if ( ! empty( $input['set_as_featured'] ) ) {
			$out['featured_on'] = $post_id && wp_attachment_is_image( $id ) && set_post_thumbnail( $post_id, $id ) ? $post_id : 0;
			if ( ! $out['featured_on'] ) {
				$out['warning'] = 'It was not set as featured image: that needs post_id and an image.';
			}
		}
		return $out;
	}

	private static function describe( $id ) {
		$meta = wp_get_attachment_metadata( $id );
		$file = get_attached_file( $id );
		return array(
			'id'     => (int) $id,
			'url'    => wp_get_attachment_url( $id ),
			'type'   => get_post_mime_type( $id ),
			'width'  => (int) ( $meta['width'] ?? 0 ),
			'height' => (int) ( $meta['height'] ?? 0 ),
			'bytes'  => $file && file_exists( $file ) ? filesize( $file ) : 0,
			'alt'    => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
		);
	}

	public static function set_featured( array $input ) {
		$post = get_post( (int) $input['post_id'] );
		if ( ! $post || in_array( $post->post_type, array( 'revision', 'nav_menu_item' ), true ) ) {
			return WMC_Tool::error( 'wmc_not_found', 'There is no post ' . (int) $input['post_id'] . '.', 'use wmc/query-posts to find it.' );
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return WMC_Tool::error( 'wmc_forbidden', 'Your account may not edit "' . $post->post_title . '".' );
		}
		$media = (int) $input['media_id'];
		if ( $media && ! wp_attachment_is_image( $media ) ) {
			return WMC_Tool::error( 'wmc_not_image', 'Media ' . $media . ' is not an image.', 'find one with wmc/search-media or upload it with wmc/create-media.' );
		}
		$before = (int) get_post_thumbnail_id( $post->ID );
		$media ? update_post_meta( $post->ID, '_thumbnail_id', $media ) : delete_post_thumbnail( $post->ID );
		$now = (int) get_post_thumbnail_id( $post->ID );
		if ( $now !== $media ) {
			return WMC_Tool::error( 'wmc_save_failed', 'The featured image could not be changed.' );
		}
		$out = array( 'post_id' => $post->ID, 'before' => $before, 'featured_image' => $now, 'url' => $now ? wp_get_attachment_url( $now ) : null );
		if ( ! post_type_supports( $post->post_type, 'thumbnail' ) || ! current_theme_supports( 'post-thumbnails', $post->post_type ) ) {
			$out['warning'] = 'The theme or this content type does not support featured images, so it may not be shown.';
		}
		return $out;
	}

	public static function resize( array $input ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$id = (int) $input['media_id'];
		if ( ! wp_attachment_is_image( $id ) ) {
			return WMC_Tool::error( 'wmc_not_image', 'Media ' . $id . ' is not an image.', 'find one with wmc/search-media.' );
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return WMC_Tool::error( 'wmc_forbidden', 'Your account may not edit this image.' );
		}
		$file = wp_get_original_image_path( $id );
		$file = $file && file_exists( $file ) ? $file : get_attached_file( $id );
		if ( ! $file || ! file_exists( $file ) ) {
			return WMC_Tool::error( 'wmc_file_missing', 'The file of this image is not on the server.', 'it may live on external storage, or be lost. Upload it again.' );
		}
		$format = $input['format'] ?? 'same';
		$mime   = 'same' === $format ? get_post_mime_type( $id ) : 'image/' . $format;
		$width  = $input['width'] ?? null;
		$height = $input['height'] ?? null;
		if ( ! $width && ! $height && $mime === get_post_mime_type( $id ) ) {
			return WMC_Tool::error( 'wmc_nothing_to_do', 'Give a width, a height or another format.' );
		}
		$crop = ! empty( $input['crop'] );
		if ( $crop && ( ! $width || ! $height ) ) {
			return WMC_Tool::error( 'wmc_missing_size', 'crop needs both width and height.' );
		}
		if ( ! wp_image_editor_supports( array( 'mime_type' => $mime ) ) ) {
			return WMC_Tool::error( 'wmc_no_support', 'This server cannot write ' . $mime . '.', 'choose another format.' );
		}
		$editor = wp_get_image_editor( $file );
		if ( is_wp_error( $editor ) ) {
			return WMC_Tool::error( 'wmc_no_support', $editor->get_error_message() );
		}
		$editor->maybe_exif_rotate();
		$size = $editor->get_size();
		if ( ( $width && $width > $size['width'] ) || ( $height && $height > $size['height'] ) ) {
			return WMC_Tool::error( 'wmc_too_small', 'The image is only ' . $size['width'] . ' x ' . $size['height'] . ' pixels; making it larger would only blur it.', 'ask for a smaller size.' );
		}
		if ( ( $width && $width !== $size['width'] ) || ( $height && $height !== $size['height'] ) ) {
			$resized = $editor->resize( $width, $height, $crop );
			if ( is_wp_error( $resized ) ) {
				return WMC_Tool::error( 'wmc_resize_failed', $resized->get_error_message() );
			}
		}
		$editor->set_quality( $input['quality'] ?? 82 );
		$size    = $editor->get_size();
		$ext     = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/avif' => 'avif', 'image/gif' => 'gif' )[ $mime ] ?? pathinfo( $file, PATHINFO_EXTENSION );
		$uploads = wp_upload_dir();
		if ( $uploads['error'] ) {
			return WMC_Tool::error( 'wmc_no_folder', $uploads['error'] );
		}
		$name  = wp_unique_filename( $uploads['path'], pathinfo( $file, PATHINFO_FILENAME ) . '-resized-' . $size['width'] . 'x' . $size['height'] . '.' . $ext );
		$saved = $editor->save( $uploads['path'] . '/' . $name, $mime );
		if ( is_wp_error( $saved ) ) {
			return WMC_Tool::error( 'wmc_resize_failed', $saved->get_error_message() );
		}
		$source = get_post( $id );
		$new    = wp_insert_attachment(
			wp_slash( array( 'post_title' => $source->post_title, 'post_excerpt' => $source->post_excerpt, 'post_content' => $source->post_content, 'post_mime_type' => $saved['mime-type'], 'post_status' => 'inherit', 'guid' => $uploads['url'] . '/' . $saved['file'] ) ),
			$saved['path'],
			0,
			true
		);
		if ( is_wp_error( $new ) ) {
			wp_delete_file( $saved['path'] );
			return $new;
		}
		wp_update_attachment_metadata( $new, wp_generate_attachment_metadata( $new, $saved['path'] ) );
		update_post_meta( $new, '_wp_attachment_image_alt', wp_slash( get_post_meta( $id, '_wp_attachment_image_alt', true ) ) );
		return self::describe( $new ) + array( 'original' => self::describe( $id ) );
	}

	public static function get_user( array $input ) {
		if ( empty( $input['user_id'] ) === empty( $input['login'] ) ) {
			return WMC_Tool::error( 'wmc_bad_target', 'Give either user_id or login.' );
		}
		$user = ! empty( $input['user_id'] ) ? get_userdata( (int) $input['user_id'] ) : ( get_user_by( 'login', $input['login'] ) ?: get_user_by( 'email', $input['login'] ) );
		if ( ! $user || ( is_multisite() && ! is_user_member_of_blog( $user->ID ) && ! is_super_admin() ) ) {
			return WMC_Tool::error( 'wmc_not_found', 'There is no such user.', 'use wmc/get-users to find them.' );
		}
		$counts = array();
		foreach ( get_post_types( array( 'show_ui' => true ) ) as $type ) {
			$count = (int) count_user_posts( $user->ID, $type );
			if ( $count ) {
				$counts[ $type ] = $count;
			}
		}
		$out = array(
			'id'             => $user->ID,
			'login'          => $user->user_login,
			'email'          => $user->user_email,
			'display_name'   => $user->display_name,
			'first_name'     => $user->first_name,
			'last_name'      => $user->last_name,
			'nickname'       => $user->nickname,
			'website'        => $user->user_url,
			'bio'            => $user->description,
			'roles'          => array_values( $user->roles ),
			'extra_rights'   => array_keys( array_filter( array_diff_key( (array) $user->caps, wp_roles()->roles ) ) ),
			'super_admin'    => is_multisite() && is_super_admin( $user->ID ),
			'registered_gmt' => $user->user_registered,
			'language'       => get_user_locale( $user ),
			'profile_url'    => get_author_posts_url( $user->ID ),
			'avatar_url'     => get_avatar_url( $user->ID ),
			'published'      => $counts,
		);
		if ( current_user_can( 'edit_user', $user->ID ) ) {
			$out['active_sign_ins']       = count( WP_Session_Tokens::get_instance( $user->ID )->get_all() );
			$out['application_passwords'] = count( WP_Application_Passwords::get_user_application_passwords( $user->ID ) );
		}
		return $out;
	}
}

WMC_WP_Media::init();
