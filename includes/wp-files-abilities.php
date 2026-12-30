<?php
/**
 * Files: search, edit a part, delete, quarantine. Off by default.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_WP_Files {

	public static function init() {
		WMC_Tool::module(
			array(
				'id'      => 'wp_files',
				'title'   => 'Files: Search, Edit, Quarantine',
				'icon'    => '📁',
				'toggles' => array(
					'read'       => array( 'label' => 'Search Files', 'desc' => 'Search inside theme, plugin and other files. Files with passwords are skipped.', 'badge' => 'read', 'default' => 0 ),
					'write'      => array( 'label' => 'Edit and Delete Files', 'desc' => 'Change part of a file or delete one. Kept for undo; taken back if the site stops loading.', 'badge' => 'danger', 'default' => 0 ),
					'quarantine' => array( 'label' => 'Quarantine Files', 'desc' => 'Move suspicious files where they cannot run, and back.', 'badge' => 'danger', 'default' => 0 ),
				),
				'prompt'  => 'Off until the site owner switches them on. To change code: wmc/search-files to find it, wmc/read-file, then wmc/edit-file with dry_run (not wmc/write-file with the whole file). Put own changes in a child theme or a small plugin, never in a plugin or parent theme that gets updates. Suspicious file: wmc/quarantine-file, not delete.',
			)
		);
		add_action( 'wmc_register_tools', array( self::class, 'register' ) );
	}

	public static function can() {
		return current_user_can( 'manage_options' ) && ( ! is_multisite() || is_super_admin() );
	}

	public static function register() {
		$path = array( 'type' => 'string', 'minLength' => 1, 'description' => 'Relative to the WordPress folder, for example wp-content/themes/mytheme/functions.php.' );

		WMC_Tool::register(
			'wmc/search-files',
			array(
				'label'       => 'Search Files',
				'description' => 'Find text in the files of the site, or files by name. Returns path, line number and line. Searches wp-content by default, without uploads, cache and files that hold passwords.',
				'properties'  => array(
					'query'       => array( 'type' => 'string', 'description' => 'Text to find. Leave out to search by name only.' ),
					'regex'       => array( 'type' => 'boolean', 'default' => false, 'description' => 'query is a regular expression, without delimiters.' ),
					'ignore_case' => array( 'type' => 'boolean', 'default' => false ),
					'path'        => array( 'type' => 'string', 'default' => 'wp-content', 'description' => 'Folder to search.' ),
					'name'        => array( 'type' => 'string', 'description' => 'Only files whose name matches, for example *.php or header*.' ),
					'limit'       => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 300, 'default' => 100 ),
				),
				'readonly'    => true,
				'toggle'      => array( 'wp_files', 'read' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'search' ),
			)
		);
		WMC_Tool::register(
			'wmc/edit-file',
			array(
				'label'       => 'Edit File',
				'description' => 'Replace exact pieces of text in one file and leave the rest untouched. Each "find" must appear exactly once unless all is true. PHP is checked for syntax errors before saving, and the change is taken back if the site stops loading. Can be undone.',
				'properties'  => array(
					'path'    => $path,
					'edits'   => WMC_WP_Content::edits_schema(),
					'dry_run' => array( 'type' => 'boolean', 'default' => false ),
				),
				'required'    => array( 'path', 'edits' ),
				'destructive' => true,
				'toggle'      => array( 'wp_files', 'write' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'edit' ),
			)
		);
		WMC_Tool::register(
			'wmc/delete-file',
			array(
				'label'       => 'Delete File',
				'description' => 'Delete one file. A copy is kept for 30 days and wmc/undo-change puts it back. Files over 2 MB and folders are refused. For a media library file use wmc/delete-media.',
				'properties'  => array(
					'path'    => $path,
					'confirm' => array( 'type' => 'boolean', 'description' => 'Must be true. Ask the user first.' ),
				),
				'required'    => array( 'path', 'confirm' ),
				'destructive' => true,
				'toggle'      => array( 'wp_files', 'write' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'delete' ),
			)
		);
		WMC_Tool::register(
			'wmc/quarantine-file',
			array(
				'label'       => 'Quarantine File',
				'description' => 'Move a suspicious file or folder to a place where it cannot run, keeping it unchanged for inspection. Bring it back with wmc/restore-quarantined-file.',
				'properties'  => array(
					'path'    => $path,
					'reason'  => array( 'type' => 'string', 'description' => 'Why, for the record.' ),
					'confirm' => array( 'type' => 'boolean', 'description' => 'Must be true. Ask the user first.' ),
				),
				'required'    => array( 'path', 'confirm' ),
				'destructive' => true,
				'toggle'      => array( 'wp_files', 'quarantine' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'quarantine' ),
			)
		);
		WMC_Tool::register(
			'wmc/list-quarantine',
			array(
				'label'       => 'List Quarantine',
				'description' => 'Files and folders in quarantine: where they came from, when, why, and a fingerprint.',
				'readonly'    => true,
				'toggle'      => array( 'wp_files', 'quarantine' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'list_quarantine' ),
			)
		);
		WMC_Tool::register(
			'wmc/restore-quarantined-file',
			array(
				'label'       => 'Restore Quarantined File',
				'description' => 'Move a quarantined file or folder back to where it was. Only after somebody checked that it is harmless.',
				'properties'  => array(
					'id'      => array( 'type' => 'string', 'description' => 'From wmc/list-quarantine.' ),
					'confirm' => array( 'type' => 'boolean', 'description' => 'Must be true. Ask the user first.' ),
				),
				'required'    => array( 'id', 'confirm' ),
				'destructive' => true,
				'toggle'      => array( 'wp_files', 'quarantine' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'restore' ),
			)
		);
	}

	private static function not_confirmed() {
		return WMC_Tool::error( 'wmc_not_confirmed', 'Nothing was changed.', 'ask the user, then send confirm=true.' );
	}

	/** Files below a folder, without links that lead elsewhere. */
	public static function walk( $folder, array $skip = array() ) {
		$inner = new RecursiveCallbackFilterIterator(
			new RecursiveDirectoryIterator( $folder, FilesystemIterator::SKIP_DOTS | FilesystemIterator::UNIX_PATHS ),
			function ( $file ) use ( $skip ) {
				return ! $file->isLink() && ! ( $file->isDir() && in_array( $file->getFilename(), $skip, true ) );
			}
		);
		return new RecursiveIteratorIterator( $inner, RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD );
	}

	public static function search( array $input ) {
		$folder = WMC_Site::file( $input['path'] ?? 'wp-content' );
		if ( is_wp_error( $folder ) ) {
			return $folder;
		}
		$query = (string) ( $input['query'] ?? '' );
		$name  = (string) ( $input['name'] ?? '' );
		if ( '' === $query && '' === $name ) {
			return WMC_Tool::error( 'wmc_missing_query', 'Give query, name or both.' );
		}
		$pattern = '';
		if ( '' !== $query ) {
			$body    = empty( $input['regex'] ) ? preg_quote( $query, '~' ) : str_replace( '~', '\~', $query );
			$pattern = '~' . $body . '~' . ( empty( $input['ignore_case'] ) ? '' : 'i' );
			if ( false === @preg_match( $pattern, '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				return WMC_Tool::error( 'wmc_bad_regex', 'The regular expression is not valid.', 'set regex=false to search plain text.' );
			}
		}
		$root    = ABSPATH . ( '' === $folder ? '' : $folder );
		$skip    = array( 'node_modules', '.git', 'cache', 'wmc-backups', 'wmc-quarantine' );
		$skip    = preg_match( '#(^|/)uploads(/|$)#', $folder ) ? $skip : array_merge( $skip, array( 'uploads' ) );
		$limit   = (int) ( $input['limit'] ?? 100 );
		$results = array();
		$files   = 0;
		$start   = microtime( true );
		$stopped = null;
		$real    = strlen( trailingslashit( str_replace( '\\', '/', realpath( ABSPATH ) ) ) );
		foreach ( is_file( $root ) ? array( new SplFileInfo( realpath( $root ) ) ) : self::walk( realpath( $root ), $skip ) as $file ) {
			if ( microtime( true ) - $start > 20 ) {
				$stopped = 'Stopped after 20 seconds; search a smaller folder.';
				break;
			}
			$path = substr( str_replace( '\\', '/', $file->getPathname() ), $real );
			if ( ! $file->isFile() || WMC_Site::is_secret_file( $path ) || ( '' !== $name && ! fnmatch( $name, $file->getFilename(), defined( 'FNM_CASEFOLD' ) ? FNM_CASEFOLD : 0 ) ) ) {
				continue;
			}
			++$files;
			if ( '' === $pattern ) {
				$results[] = array( 'path' => $path, 'bytes' => $file->getSize(), 'modified' => wp_date( 'Y-m-d H:i:s', $file->getMTime() ) );
			} elseif ( $file->isReadable() && $file->getSize() <= 3145728 ) {
				$text = (string) file_get_contents( $file->getPathname() );
				if ( false !== strpos( substr( $text, 0, 1024 ), "\0" ) || ! preg_match_all( $pattern, $text, $found, PREG_OFFSET_CAPTURE ) ) {
					continue;
				}
				$seen = 0;
				foreach ( $found[0] as $match ) {
					$line = substr_count( $text, "\n", 0, $match[1] ) + 1;
					if ( $line === $seen ) {
						continue;
					}
					$seen      = $line;
					$from      = strrpos( substr( $text, 0, $match[1] ), "\n" );
					$from      = max( false === $from ? 0 : $from + 1, $match[1] - 120 );
					$to        = strpos( $text, "\n", $match[1] );
					$results[] = array( 'path' => $path, 'line' => $line, 'text' => WMC_Site::mask_text( wp_check_invalid_utf8( trim( mb_strcut( $text, $from, min( ( false === $to ? strlen( $text ) : $to ) - $from, 300 ) ) ), true ) ) );
					if ( count( $results ) >= $limit ) {
						break;
					}
				}
			}
			if ( count( $results ) >= $limit ) {
				$stopped = 'There may be more: the limit of ' . $limit . ' was reached.';
				break;
			}
		}
		return array( 'folder' => $folder, 'files_searched' => $files, 'count' => count( $results ), 'results' => $results, 'incomplete' => $stopped );
	}

	private static function is_code( $path ) {
		return (bool) preg_match( '#\.(php\d?|phtml|inc)$#i', $path );
	}

	/** Null or the syntax error. */
	private static function syntax_error( $code ) {
		if ( ! function_exists( 'token_get_all' ) ) {
			return null;
		}
		try {
			token_get_all( $code, TOKEN_PARSE );
		} catch ( \Throwable $e ) {
			return $e->getMessage() . ' in line ' . $e->getLine();
		}
		return null;
	}

	/** Checks shared by edit and delete. Returns the clean path or WP_Error. */
	private static function changeable( $path ) {
		$path = WMC_Site::file( $path );
		if ( is_wp_error( $path ) ) {
			return $path;
		}
		$refused = WMC_Site::refuse_file( $path );
		if ( $refused ) {
			return $refused;
		}
		if ( ! is_file( ABSPATH . $path ) ) {
			return WMC_Tool::error( 'wmc_not_a_file', $path . ' is a folder.', 'name one file.' );
		}
		if ( filesize( ABSPATH . $path ) > WMC_History::MAX_FILE_SIZE ) {
			return WMC_Tool::error( 'wmc_too_big', $path . ' is larger than 2 MB, so no copy could be kept.', 'use FTP or the hosting panel.' );
		}
		if ( ! wp_is_writable( ABSPATH . $path ) ) {
			return WMC_Tool::error( 'wmc_not_writable', 'The server does not allow changing ' . $path . '.', 'the site owner can change the file rights in the hosting panel.' );
		}
		return $path;
	}

	private static function revert( $path, $state ) {
		return function () use ( $path, $state ) {
			return WMC_History::restore_snapshot( 'file', $path, $state );
		};
	}

	public static function edit( array $input ) {
		$path = self::changeable( $input['path'] );
		if ( is_wp_error( $path ) ) {
			return $path;
		}
		if ( self::is_code( $path ) && preg_match( '#(^|/)uploads/#', $path ) ) {
			return WMC_Tool::error( 'wmc_protected', 'Script files in the uploads folder are not edited.', 'nothing legitimate needs one there; look at wmc/security-scan.' );
		}
		$old = (string) file_get_contents( ABSPATH . $path );
		if ( false !== strpos( substr( $old, 0, 1024 ), "\0" ) ) {
			return WMC_Tool::error( 'wmc_binary', $path . ' is not a text file.' );
		}
		$result = WMC_WP_Content::apply_edits( $old, $input['edits'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		list( $new, $report ) = $result;
		$code                 = self::is_code( $path );
		if ( $code ) {
			$error = self::syntax_error( $new );
			if ( $error && ! self::syntax_error( $old ) ) {
				return WMC_Tool::error( 'wmc_syntax_error', 'The new code has a PHP syntax error: ' . $error . '. Nothing was saved.', 'correct the replacement.' );
			}
		}
		$out = array( 'path' => $path, 'edits' => $report, 'bytes_before' => strlen( $old ), 'bytes_after' => strlen( $new ) );
		if ( preg_match( '#^wp-content/(plugins|themes)/#', $path ) && ! ( is_child_theme() && 0 === strpos( $path, 'wp-content/themes/' . get_stylesheet() . '/' ) ) ) {
			$out['note'] = 'If this plugin or theme gets updates, the next one overwrites this change.';
		}
		if ( ! empty( $input['dry_run'] ) ) {
			return array( 'dry_run' => true ) + $out;
		}
		WMC_History::record( 'file', $path );
		$state = WMC_History::snapshot( 'file', $path );
		$check = WMC_Site::with_health_check(
			$code,
			function () use ( $path, $new ) {
				$written = file_put_contents( ABSPATH . $path, $new, LOCK_EX );
				WMC_Site::forget_compiled( $path );
				return strlen( $new ) === $written && md5_file( ABSPATH . $path ) === md5( $new ) ? true : WMC_Tool::error( 'wmc_write_failed', 'The file could not be written completely.', 'check the disk space, then wmc/undo-change.' );
			},
			self::revert( $path, $state )
		);
		return is_wp_error( $check ) ? $check : $out + array( 'site_check' => $check );
	}

	public static function delete( array $input ) {
		$path = self::changeable( $input['path'] );
		if ( is_wp_error( $path ) ) {
			return $path;
		}
		if ( true !== $input['confirm'] ) {
			return self::not_confirmed();
		}
		$attachment = self::attachment( $path );
		if ( $attachment ) {
			return WMC_Tool::error( 'wmc_media_file', $path . ' belongs to media item ' . $attachment . '.', 'use wmc/delete-media, so no broken entry stays behind.' );
		}
		$bytes = filesize( ABSPATH . $path );
		WMC_History::record( 'file', $path );
		$state = WMC_History::snapshot( 'file', $path );
		$check = WMC_Site::with_health_check(
			self::is_code( $path ),
			function () use ( $path ) {
				$gone = unlink( ABSPATH . $path );
				WMC_Site::forget_compiled( $path );
				return $gone ? true : WMC_Tool::error( 'wmc_delete_failed', 'The server refused to delete ' . $path . '.' );
			},
			self::revert( $path, $state )
		);
		return is_wp_error( $check ) ? $check : array( 'deleted' => $path, 'bytes' => $bytes, 'site_check' => $check );
	}

	private static function attachment( $path ) {
		$uploads = str_replace( '\\', '/', (string) realpath( wp_upload_dir()['basedir'] ) ) . '/';
		$full    = str_replace( '\\', '/', realpath( ABSPATH ) ) . '/' . $path;
		if ( 0 !== strpos( $full, $uploads ) ) {
			return 0;
		}
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s LIMIT 1", substr( $full, strlen( $uploads ) ) ) );
	}

	// ------------------------------------------------------------------
	//  Quarantine: files are stored under neutral names, so no server runs them.
	// ------------------------------------------------------------------

	private static function store() {
		$dir = WP_CONTENT_DIR . '/wmc-quarantine/';
		if ( ! wp_mkdir_p( $dir ) ) {
			return WMC_Tool::error( 'wmc_no_folder', 'The quarantine folder could not be created.' );
		}
		if ( ! file_exists( $dir . '.htaccess' ) ) {
			file_put_contents( $dir . '.htaccess', "Require all denied\nDeny from all\n" );
			file_put_contents( $dir . 'index.php', "<?php\n// Silence is golden.\n" );
		}
		return $dir;
	}

	private static function move( $from, $to ) {
		if ( @rename( $from, $to ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return true;
		}
		return copy( $from, $to ) && md5_file( $from ) === md5_file( $to ) && unlink( $from );
	}

	public static function quarantine( array $input ) {
		$path = WMC_Site::file( $input['path'] );
		if ( is_wp_error( $path ) ) {
			return $path;
		}
		if ( WMC_Site::is_core_file( $path ) && ! self::is_foreign_core_file( $path ) ) {
			return WMC_Tool::error( 'wmc_protected', $path . ' is part of WordPress, or it could not be checked whether it is.', 'a changed core file is repaired by reinstalling WordPress under Dashboard > Updates.' );
		}
		$refused = WMC_Site::is_core_file( $path ) ? null : WMC_Site::refuse_file( $path );
		if ( $refused ) {
			return $refused;
		}
		$full   = ABSPATH . $path;
		$is_dir = is_dir( $full );
		if ( $is_dir ) {
			foreach ( (array) get_option( 'active_plugins' ) as $plugin ) {
				if ( 0 === strpos( 'wp-content/plugins/' . $plugin, $path . '/' ) ) {
					return WMC_Tool::error( 'wmc_in_use', 'The plugin ' . $plugin . ' in this folder is active.', 'switch it off with wmc/deactivate-plugin first.' );
				}
			}
			foreach ( array( get_template(), get_stylesheet() ) as $theme ) {
				if ( 0 === strpos( 'wp-content/themes/' . $theme . '/', $path . '/' ) ) {
					return WMC_Tool::error( 'wmc_in_use', 'This folder holds the active theme.' );
				}
			}
		}
		if ( true !== $input['confirm'] ) {
			return self::not_confirmed();
		}
		$store = self::store();
		if ( is_wp_error( $store ) ) {
			return $store;
		}

		$names = array();
		if ( $is_dir ) {
			$links = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $full, FilesystemIterator::SKIP_DOTS | FilesystemIterator::UNIX_PATHS ), RecursiveIteratorIterator::SELF_FIRST );
			foreach ( $links as $file ) {
				if ( $file->isLink() ) {
					return WMC_Tool::error( 'wmc_has_links', 'The folder contains a link to another place (' . $file->getFilename() . '). Nothing was moved.', 'quarantine single files instead.' );
				}
				if ( $file->isFile() ) {
					$names[] = substr( $file->getPathname(), strlen( $full ) + 1 );
				}
			}
			if ( count( $names ) > 5000 ) {
				return WMC_Tool::error( 'wmc_too_many', 'The folder holds more than 5000 files. Nothing was moved.', 'name a folder deeper inside.' );
			}
		} else {
			$names[] = '';
		}

		$id  = gmdate( 'Ymd-His' ) . '-' . strtolower( wp_generate_password( 8, false ) );
		$dir = $store . $id . '/';
		wp_mkdir_p( $dir );
		$files = array();
		foreach ( $names as $number => $name ) {
			$source             = $full . ( '' === $name ? '' : '/' . $name );
			$files[ $number ]   = array( 'name' => $name, 'md5' => md5_file( $source ), 'bytes' => filesize( $source ), 'mode' => fileperms( $source ) & 0777, 'mtime' => filemtime( $source ) );
		}
		$manifest = array( 'id' => $id, 'path' => $path, 'folder' => $is_dir, 'reason' => sanitize_text_field( $input['reason'] ?? '' ), 'time' => time(), 'user' => get_current_user_id(), 'files' => $files );
		if ( false === file_put_contents( $dir . 'manifest.json', wp_json_encode( $manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) ) {
			return WMC_Tool::error( 'wmc_write_failed', 'The quarantine folder is not writable. Nothing was moved.' );
		}

		$check = WMC_Site::with_health_check(
			true,
			function () use ( $names, $full, $dir, $path, $is_dir, $manifest ) {
				foreach ( $names as $number => $name ) {
					$source = $full . ( '' === $name ? '' : '/' . $name );
					if ( ! self::move( $source, $dir . $number . '.q' ) ) {
						self::put_back( $manifest );
						return WMC_Tool::error( 'wmc_move_failed', 'The server refused to move ' . $path . ( '' === $name ? '' : '/' . $name ) . '. Everything is back where it was.' );
					}
					WMC_Site::forget_compiled( $path . ( '' === $name ? '' : '/' . $name ) );
				}
				if ( $is_dir ) {
					self::remove_empty( $full );
				}
				return true;
			},
			function () use ( $manifest ) {
				return self::put_back( $manifest );
			}
		);
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		return array( 'id' => $id, 'path' => $path, 'files' => count( $names ), 'site_check' => $check, 'restore_with' => 'wmc/restore-quarantined-file' );
	}

	/** A file in the WordPress folders that WordPress does not ship. */
	private static function is_foreign_core_file( $path ) {
		if ( ! is_file( ABSPATH . $path ) ) {
			return false;
		}
		$sums = WMC_WP_Security::core_checksums();
		return is_array( $sums ) && ! isset( $sums[ $path ] );
	}

	private static function remove_empty( $folder ) {
		$items = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $folder, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $items as $item ) {
			if ( $item->isDir() ) {
				@rmdir( $item->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			}
		}
		@rmdir( $folder ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}

	private static function manifest( $id ) {
		$file = WP_CONTENT_DIR . '/wmc-quarantine/' . $id . '/manifest.json';
		$data = preg_match( '#^[\w-]+$#', $id ) && is_file( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null;
		return is_array( $data ) && isset( $data['path'], $data['files'] ) ? $data : null;
	}

	/** True or WP_Error. Moves back only what is really in the store. */
	private static function put_back( array $manifest ) {
		$dir    = WP_CONTENT_DIR . '/wmc-quarantine/' . $manifest['id'] . '/';
		$failed = array();
		foreach ( $manifest['files'] as $number => $file ) {
			if ( ! is_file( $dir . $number . '.q' ) ) {
				continue;
			}
			$relative = $manifest['path'] . ( '' === $file['name'] ? '' : '/' . $file['name'] );
			$target   = ABSPATH . $relative;
			wp_mkdir_p( dirname( $target ) );
			if ( file_exists( $target ) || ! self::move( $dir . $number . '.q', $target ) ) {
				$failed[] = $relative;
				continue;
			}
			@chmod( $target, $file['mode'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			@touch( $target, $file['mtime'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			WMC_Site::forget_compiled( $relative );
		}
		if ( $failed ) {
			return WMC_Tool::error( 'wmc_move_failed', 'Not moved back, still in quarantine: ' . implode( ', ', array_slice( $failed, 0, 10 ) ) . '.', 'something else may be at that place now.' );
		}
		wp_delete_file( $dir . 'manifest.json' );
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return true;
	}

	public static function list_quarantine() {
		$out = array();
		foreach ( array_reverse( (array) glob( WP_CONTENT_DIR . '/wmc-quarantine/*/manifest.json' ) ) as $file ) {
			$data = self::manifest( basename( dirname( $file ) ) );
			if ( ! $data ) {
				continue;
			}
			$user  = get_userdata( $data['user'] );
			$out[] = array(
				'id'     => $data['id'],
				'path'   => $data['path'],
				'folder' => $data['folder'],
				'reason' => $data['reason'],
				'time'   => wp_date( 'Y-m-d H:i:s', $data['time'] ),
				'by'     => $user ? $user->user_login : '',
				'files'  => count( $data['files'] ),
				'bytes'  => array_sum( array_column( $data['files'], 'bytes' ) ),
				'md5'    => $data['folder'] ? null : $data['files'][0]['md5'],
			);
		}
		return array( 'count' => count( $out ), 'items' => $out );
	}

	public static function restore( array $input ) {
		$data = self::manifest( $input['id'] );
		if ( ! $data ) {
			return WMC_Tool::error( 'wmc_not_found', 'Nothing in quarantine has this id.', 'use wmc/list-quarantine.' );
		}
		if ( true !== $input['confirm'] ) {
			return self::not_confirmed();
		}
		if ( ! $data['folder'] && file_exists( ABSPATH . $data['path'] ) ) {
			return WMC_Tool::error( 'wmc_place_taken', 'There is a file at ' . $data['path'] . ' again. Nothing was changed.' );
		}
		$done = self::put_back( $data );
		return is_wp_error( $done ) ? $done : array( 'restored' => $data['path'], 'files' => count( $data['files'] ) );
	}
}

WMC_WP_Files::init();
