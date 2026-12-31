<?php
/**
 * History: remembers what each ability changed, and can put it back.
 *
 * While an ability runs, WordPress's own "about to change" hooks tell us which posts,
 * terms, options, users, comments and files are touched. Their state is read before the
 * first change and again at the end. Abilities need no code of their own for this.
 *
 * Tools that change files or table rows directly announce them with record().
 *
 * Not covered: raw SQL, WP-CLI (another process) and plugins' own tables.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_History {

	const MAX_OBJECTS   = 300;
	const MAX_FILE_SIZE = 2097152;

	/** The running call: id, ability, touched objects. Null when no ability is running. */
	private static $call = null;

	/** Post types that are bookkeeping, not content. */
	const SKIP_POST_TYPES = array( 'revision', 'oembed_cache', 'scheduled-action', 'shop_order_placehold', 'customize_changeset' );

	/** Order data also lives in stock, emails and payments, so putting the row back would mislead. */
	const NO_UNDO_POST_TYPES = array( 'shop_order', 'shop_order_refund', 'shop_subscription' );

	/** Abilities whose main effect WordPress hooks cannot see or undo cannot reverse. */
	const NO_UNDO = array(
		'wmc/execute-php', 'wmc/run-wp-cli', 'wmc/search-replace-db', 'wmc/install-plugin', 'wmc/install-theme', 'wmc/delete-plugin',
		'wmc/reset-user-password', 'wmc/manage-user-sessions', 'wmc/compress-images', 'wmc/create-backup',
		'wmc/create-woo-order', 'wmc/delete-woo-order', 'wmc/create-woo-refund', 'wmc/update-woo-order-status', 'wmc/add-woo-order-note',
		'wmc/create-woo-tax-rate', 'wmc/delete-woo-tax-rate', 'wmc/create-woo-shipping-zone', 'wmc/delete-woo-shipping-zone', 'wmc/add-woo-shipping-method',
		'wmc/rankmath-set-redirect', 'wmc/rankmath-delete-redirect',
		'wmc/start-wp-cli-job', 'wmc/quarantine-file', 'wmc/restore-quarantined-file', 'wmc/optimize-images',
		'wmc/theme-demo', 'wmc/theme-create-child',
	);

	public static function init() {
		// Posts.
		add_filter( 'wp_insert_post_data', array( self::class, 'on_insert_data' ), PHP_INT_MAX, 4 );
		add_filter( 'wp_insert_attachment_data', array( self::class, 'on_insert_data' ), PHP_INT_MAX, 4 );
		foreach ( array( 'pre_post_update', 'wp_insert_post', 'add_attachment', 'before_delete_post', 'delete_attachment', 'wp_trash_post', 'untrash_post', 'add_term_relationship', 'delete_term_relationships' ) as $hook ) {
			add_action( $hook, array( self::class, 'on_post' ), 1 );
		}
		// Terms.
		add_action( 'edit_terms', array( self::class, 'on_term' ), 1 );
		add_action( 'pre_delete_term', array( self::class, 'on_term_delete' ), 1, 2 );
		add_action( 'delete_term', array( self::class, 'on_term_deleted' ), 1 );
		add_action( 'create_term', array( self::class, 'on_term_created' ), 1 );
		// Options.
		add_action( 'update_option', array( self::class, 'on_option' ), 1 );
		add_action( 'add_option', array( self::class, 'on_option' ), 1 );
		add_action( 'delete_option', array( self::class, 'on_option' ), 1 );
		// Users.
		add_filter( 'wp_pre_insert_user_data', array( self::class, 'on_user_data' ), PHP_INT_MAX, 3 );
		add_action( 'user_register', array( self::class, 'on_user_created' ), 1 );
		add_action( 'delete_user', array( self::class, 'on_user_delete' ), 1 );
		// Comments.
		add_filter( 'wp_update_comment_data', array( self::class, 'on_comment_data' ), PHP_INT_MAX, 2 );
		add_action( 'wp_insert_comment', array( self::class, 'on_comment_created' ), 1 );
		foreach ( array( 'delete_comment', 'trash_comment', 'untrash_comment', 'spam_comment', 'unspam_comment' ) as $hook ) {
			add_action( $hook, array( self::class, 'on_comment' ), 1 );
		}
		// Meta.
		foreach ( array( 'post', 'term', 'user', 'comment' ) as $type ) {
			add_action( "add_{$type}_meta", function ( $object_id, $key ) use ( $type ) {
				self::on_meta( $type, $object_id, $key );
			}, 1, 2 );
			foreach ( array( 'update', 'delete' ) as $verb ) {
				add_action( "{$verb}_{$type}_meta", function ( $meta_ids, $object_id, $key ) use ( $type ) {
					self::on_meta( $type, $object_id, $key );
				}, 1, 3 );
			}
		}
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'wmc_changes';
	}

	// ------------------------------------------------------------------
	//  Recording
	// ------------------------------------------------------------------

	public static function begin( $call_id, $ability, array $input ) {
		self::$call = array(
			'id'       => $call_id,
			'ability'  => $ability,
			'touched'  => array(),
			'overflow' => false,
			'max_post' => null,
			'no_terms' => false,
			'notes'    => array(),
		);

		// Core changes a comment's status before telling anyone, so read it up front.
		if ( 'wmc/moderate-comment' === $ability || 'wmc/update-woo-review' === $ability ) {
			self::touch( 'comment', (int) ( $input['id'] ?? ( $input['comment_id'] ?? ( $input['review_id'] ?? 0 ) ) ) );
		}
		$files = array(
			'wmc/write-file'        => $input['path'] ?? '',
			'wmc/manage-robots-txt' => 'robots.txt',
			'wmc/manage-htaccess'   => '.htaccess',
		);
		if ( ! empty( $files[ $ability ] ) ) {
			self::touch( 'file', ltrim( sanitize_text_field( $files[ $ability ] ), '/' ) );
		}
		if ( 'wmc/update-user' === $ability && ! empty( $input['password'] ) ) {
			self::$call['notes'][] = 'The old password cannot be restored.';
		}
	}

	/**
	 * For tools that change something no WordPress hook announces: call before changing it.
	 * Types file (path relative to WordPress) and row (see row_id()).
	 */
	public static function record( $type, $id, $created = false ) {
		self::touch( $type, $id, $created );
	}

	/** Say that part of the running call cannot be undone. */
	public static function note( $text ) {
		if ( self::$call ) {
			self::$call['notes'][] = $text;
		}
	}

	/** Name of a table row, or '' when it is too long to be stored. */
	public static function row_id( $table, array $key ) {
		$id = $table . ':' . http_build_query( $key );
		return strlen( $id ) <= 191 ? $id : '';
	}

	private static function row_parts( $id ) {
		list( $table, $query ) = explode( ':', $id, 2 ) + array( '', '' );
		$key = array();
		foreach ( explode( '&', $query ) as $pair ) { // parse_str() would rename some columns.
			list( $column, $value )      = explode( '=', $pair, 2 ) + array( '', '' );
			$key[ urldecode( $column ) ] = urldecode( $value );
		}
		return array( str_replace( '`', '', $table ), $key );
	}

	/** Remember an object's state before its first change in this call. */
	private static function touch( $type, $id, $created = false ) {
		if ( ! self::$call || ! $id ) {
			return;
		}
		$key = $type . ':' . $id;
		if ( isset( self::$call['touched'][ $key ] ) ) {
			return;
		}
		if ( count( self::$call['touched'] ) >= self::MAX_OBJECTS ) {
			self::$call['overflow'] = true;
			return;
		}
		$before = $created ? null : self::state( $type, $id );
		if ( 'post' === $type ) {
			$post_type = $before['row']['post_type'] ?? get_post_type( $id );
			if ( in_array( $post_type, self::SKIP_POST_TYPES, true ) ) {
				return;
			}
			// A post that did not exist when this call started inserting posts is a new one.
			if ( null !== self::$call['max_post'] && $id > self::$call['max_post'] ) {
				$before = null;
			}
		}
		self::$call['touched'][ $key ] = array( 'type' => $type, 'id' => $id, 'before' => $before, 'reversible' => true, 'label' => self::label( $type, $id, $before ) );
	}

	private static function cannot_undo( $type, $id ) {
		$key = $type . ':' . $id;
		if ( isset( self::$call['touched'][ $key ] ) ) {
			self::$call['touched'][ $key ]['reversible'] = false;
		}
	}

	/**
	 * Store what changed. Returns array( count, undo ) where undo is
	 * full, partial, none (something changed that cannot be undone) or '' (nothing recorded).
	 */
	public static function commit() {
		global $wpdb;
		$call       = self::$call;
		self::$call = null;
		if ( ! $call ) {
			return array( 0, '' );
		}

		$count      = 0;
		$reversible = 0;
		$missed     = $call['overflow'] || $call['notes'] || in_array( $call['ability'], self::NO_UNDO, true );

		foreach ( $call['touched'] as $object ) {
			$after = self::state( $object['type'], $object['id'] );
			if ( self::hash( $object['type'], $object['before'] ) === self::hash( $object['type'], $after ) ) {
				continue;
			}
			$row_type = $object['before']['row']['post_type'] ?? ( $after['row']['post_type'] ?? '' );
			if ( in_array( $row_type, self::NO_UNDO_POST_TYPES, true ) || ! empty( $object['before']['too_big'] ) || ! empty( $after['too_big'] ) ) {
				$object['reversible'] = false;
			}
			if ( null === $object['before'] && 'attachment' === $row_type ) {
				$object['reversible'] = false; // Undo does not remove uploaded files.
			}
			if ( null === $object['before'] ) {
				$object['label'] = self::label( $object['type'], $object['id'], $after );
			}

			$saved = $wpdb->insert(
				self::table(),
				array(
					'created_gmt'  => gmdate( 'Y-m-d H:i:s' ),
					'call_id'      => $call['id'],
					'user_id'      => get_current_user_id(),
					'ability'      => $call['ability'],
					'object_type'  => $object['type'],
					'object_id'    => (string) $object['id'],
					'label'        => $object['label'],
					'action'       => null === $object['before'] ? 'created' : ( null === $after ? 'deleted' : 'updated' ),
					'before_state' => self::pack( $object['before'] ),
					'after_state'  => self::pack( $after ),
					'after_hash'   => self::hash( $object['type'], $after ),
					'reversible'   => (int) $object['reversible'],
				),
				'%s' // wpdb would otherwise turn every column called object_id into a number.
			);
			if ( ! $saved ) {
				$missed = true;
				continue;
			}
			++$count;
			if ( $object['reversible'] ) {
				++$reversible;
			} else {
				$missed = true;
			}
		}

		if ( $reversible ) {
			return array( $count, $missed ? 'partial' : 'full' );
		}
		return array( $count, $missed ? 'none' : '' );
	}

	// ------------------------------------------------------------------
	//  Hooks
	// ------------------------------------------------------------------

	public static function on_insert_data( $data, $postarr = array(), $unsanitized = array(), $update = false ) {
		if ( self::$call && ! $update && null === self::$call['max_post'] && ! in_array( $data['post_type'] ?? '', self::SKIP_POST_TYPES, true ) ) {
			global $wpdb;
			self::$call['max_post'] = (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" );
		}
		return $data;
	}

	public static function on_post( $post_id ) {
		if ( ! self::$call || ( self::$call['no_terms'] && in_array( current_action(), array( 'add_term_relationship', 'delete_term_relationships' ), true ) ) ) {
			return;
		}
		self::touch( 'post', (int) $post_id );
		if ( 'delete_attachment' === current_action() ) {
			self::cannot_undo( 'post', (int) $post_id ); // The files are gone from the disk.
		}
	}

	public static function on_meta( $type, $object_id, $key ) {
		if ( self::$call && is_numeric( $object_id ) && ! self::skip_meta( $type, $key ) ) {
			self::touch( $type, (int) $object_id );
		}
	}

	public static function on_term( $term_id ) {
		self::touch( 'term', (int) $term_id );
	}

	public static function on_term_delete( $term_id, $taxonomy ) {
		if ( ! self::$call ) {
			return;
		}
		self::touch( 'term', (int) $term_id );
		$key = 'term:' . (int) $term_id;
		if ( isset( self::$call['touched'][ $key ]['before'] ) ) {
			global $wpdb;
			// One list of posts instead of a full copy of every post in the category.
			$objects = get_objects_in_term( $term_id, $taxonomy );
			self::$call['touched'][ $key ]['before']['objects']  = is_array( $objects ) ? array_map( 'intval', $objects ) : array();
			self::$call['touched'][ $key ]['before']['children'] = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE parent = %d AND taxonomy = %s", $term_id, $taxonomy ) ) );
			self::$call['no_terms'] = true;
		}
	}

	public static function on_term_deleted() {
		if ( self::$call ) {
			self::$call['no_terms'] = false;
		}
	}

	public static function on_term_created( $term_id ) {
		self::touch( 'term', (int) $term_id, true );
	}

	public static function on_option( $name ) {
		if ( self::$call && ! self::ignores_option( $name ) ) {
			self::touch( 'option', $name );
		}
	}

	/** Caches and counters that change by themselves are not history. */
	public static function ignores_option( $name ) {
		return (bool) preg_match( '#^(_transient_|_site_transient_|wmc_db_version$|wmc_log_cleaned$|_elementor_|elementor_log|action_scheduler|cron$|rewrite_rules$|recently_|can_compress_scripts$|recovery_keys$|auto_updater|user_count$|woocommerce_queue_flush|woocommerce_marketplace|woocommerce_admin_)|_children$|\.lock$|_lock$|cache_version$#', $name );
	}

	public static function on_user_data( $data, $update = false, $user_id = null ) {
		if ( $update && $user_id ) {
			self::touch( 'user', (int) $user_id );
		}
		return $data;
	}

	public static function on_user_created( $user_id ) {
		self::touch( 'user', (int) $user_id, true );
		self::cannot_undo( 'user', (int) $user_id );
	}

	public static function on_user_delete( $user_id ) {
		self::touch( 'user', (int) $user_id );
		self::cannot_undo( 'user', (int) $user_id );
	}

	public static function on_comment_data( $data, $comment = array() ) {
		self::touch( 'comment', (int) ( $comment['comment_ID'] ?? 0 ) );
		return $data;
	}

	public static function on_comment( $comment_id ) {
		self::touch( 'comment', (int) $comment_id );
	}

	public static function on_comment_created( $comment_id ) {
		self::touch( 'comment', (int) $comment_id, true );
	}

	private static function skip_meta( $type, $key ) {
		if ( 'user' === $type ) {
			return (bool) preg_match( '#^(session_tokens|mcp_adapter_sessions|wc_last_active|last_update|community-events-location|_woocommerce_persistent_cart.*|_application_passwords|_new_email)$|user-settings|dashboard_quick_press#', $key );
		}
		return in_array( $key, array( '_edit_lock', '_edit_last', '_elementor_css', '_elementor_element_cache', '_elementor_page_assets', '_encloseme', '_pingme' ), true );
	}

	// ------------------------------------------------------------------
	//  Reading an object's state
	// ------------------------------------------------------------------

	/** Everything needed to put an object back, or null when it does not exist. */
	private static function state( $type, $id ) {
		global $wpdb;
		switch ( $type ) {
			case 'post':
				$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d", $id ), ARRAY_A );
				if ( ! $row ) {
					return null;
				}
				$terms = $wpdb->get_results( $wpdb->prepare( "SELECT term_taxonomy_id, term_order FROM {$wpdb->term_relationships} WHERE object_id = %d ORDER BY term_taxonomy_id", $id ), ARRAY_A );
				return array( 'row' => $row, 'meta' => self::read_meta( 'post', $id ), 'terms' => $terms );

			case 'term':
				$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->terms} WHERE term_id = %d", $id ), ARRAY_A );
				$tax = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->term_taxonomy} WHERE term_id = %d", $id ), ARRAY_A );
				return $row && $tax ? array( 'row' => $row, 'tax' => $tax, 'meta' => self::read_meta( 'term', $id ) ) : null;

			case 'comment':
				$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->comments} WHERE comment_ID = %d", $id ), ARRAY_A );
				return $row ? array( 'row' => $row, 'meta' => self::read_meta( 'comment', $id ) ) : null;

			case 'user':
				$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->users} WHERE ID = %d", $id ), ARRAY_A );
				if ( ! $row ) {
					return null;
				}
				unset( $row['user_pass'], $row['user_activation_key'] ); // Never copy these.
				return array( 'row' => $row, 'meta' => self::read_meta( 'user', $id ) );

			case 'option':
				return $wpdb->get_row( $wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s", $id ), ARRAY_A );

			case 'file':
				$path = ABSPATH . $id;
				if ( ! is_file( $path ) ) {
					return null;
				}
				if ( filesize( $path ) > self::MAX_FILE_SIZE ) {
					return array( 'too_big' => true, 'md5' => md5_file( $path ) );
				}
				return array( 'content' => (string) file_get_contents( $path ) );

			case 'row':
				list( $table, $key ) = self::row_parts( $id );
				$where = array();
				foreach ( $key as $column => $value ) {
					$where[] = $wpdb->prepare( '`' . str_replace( '`', '', $column ) . '` = %s', $value ); // phpcs:ignore WordPress.DB.PreparedSQL
				}
				$cells = $wpdb->get_row( "SELECT * FROM `{$table}` WHERE " . implode( ' AND ', $where ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
				return $cells ? array( 'cells' => $cells ) : null;
		}
		return null;
	}

	private static function read_meta( $type, $id ) {
		global $wpdb;
		$table  = _get_meta_table( $type );
		$id_col = 'user' === $type ? 'umeta_id' : 'meta_id';
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$table} WHERE {$type}_id = %d ORDER BY meta_key, {$id_col}", $id ), ARRAY_A );
		return array_values(
			array_filter(
				$rows,
				function ( $row ) use ( $type ) {
					return ! self::skip_meta( $type, (string) $row['meta_key'] );
				}
			)
		);
	}

	private static function hash( $type, $state ) {
		if ( null === $state ) {
			return 'absent';
		}
		// Columns that move on their own say nothing about someone else's edit.
		foreach ( array( 'post_modified', 'post_modified_gmt', 'comment_count', 'to_ping', 'pinged' ) as $column ) {
			unset( $state['row'][ $column ] );
		}
		unset( $state['tax']['count'], $state['objects'], $state['children'], $state['autoload'] );
		return md5( serialize( $state ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	// Packed as text so every database charset stores it unchanged.
	private static function pack( $state ) {
		if ( null === $state ) {
			return '';
		}
		$raw = serialize( $state ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		return function_exists( 'gzcompress' ) ? 'gz:' . base64_encode( gzcompress( $raw ) ) : 'b6:' . base64_encode( $raw );
	}

	private static function unpack( $packed ) {
		if ( '' === (string) $packed ) {
			return null;
		}
		$raw = base64_decode( substr( $packed, 3 ) );
		if ( 'gz:' === substr( $packed, 0, 3 ) ) {
			$raw = function_exists( 'gzuncompress' ) ? gzuncompress( $raw ) : false;
		}
		$state = false === $raw ? false : unserialize( $raw, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		return is_array( $state ) ? $state : false;
	}

	private static function label( $type, $id, $state ) {
		switch ( $type ) {
			case 'post':
				$object = get_post_type_object( $state['row']['post_type'] ?? '' );
				$label  = ( $object ? $object->labels->singular_name : 'Post' ) . ' #' . $id . ' ' . ( $state['row']['post_title'] ?? '' );
				break;
			case 'term':
				$label = ( $state['tax']['taxonomy'] ?? 'Term' ) . ' #' . $id . ' ' . ( $state['row']['name'] ?? '' );
				break;
			case 'user':
				$label = 'User #' . $id . ' ' . ( $state['row']['user_login'] ?? '' );
				break;
			case 'option':
				$label = 'Setting ' . $id;
				break;
			case 'file':
				$label = 'File ' . $id;
				break;
			case 'row':
				list( $table, $key ) = self::row_parts( $id );
				$label = 'Row ' . $table . ' ' . implode( ', ', $key );
				break;
			default:
				$label = ucfirst( $type ) . ' #' . $id;
		}
		return mb_substr( trim( wp_strip_all_tags( $label ) ), 0, 190 );
	}

	// ------------------------------------------------------------------
	//  Undo
	// ------------------------------------------------------------------

	/**
	 * Undo changes, newest first. Checks all of them before changing anything.
	 *
	 * @param object[] $rows Rows of the changes table.
	 */
	public static function undo( array $rows, $force, $dry_run ) {
		global $wpdb;

		usort( $rows, function ( $a, $b ) {
			return (int) $b->id - (int) $a->id;
		} );

		$plan     = array();
		$skipped  = array();
		$expected = array(); // What each object will look like once the newer changes are undone.
		foreach ( $rows as $row ) {
			$item = array( 'change_id' => (int) $row->id, 'object' => $row->label, 'action' => $row->action );
			if ( $row->undone_gmt ) {
				$skipped[] = $item + array( 'reason' => 'Already undone.' );
				continue;
			}
			if ( 'post' === $row->object_type && '' === (string) $row->before_state && 'attachment' === get_post_type( (int) $row->object_id ) ) {
				$skipped[] = $item + array( 'reason' => 'Uploaded files are not removed automatically. Use wmc/delete-media.' );
				continue;
			}
			if ( ! $row->reversible ) {
				$skipped[] = $item + array( 'reason' => 'This kind of change cannot be undone.' );
				continue;
			}
			$before = self::unpack( $row->before_state );
			if ( false === $before ) {
				$skipped[] = $item + array( 'reason' => 'The stored copy cannot be read.' );
				continue;
			}
			$key     = $row->object_type . ':' . $row->object_id;
			$current = $expected[ $key ] ?? self::hash( $row->object_type, self::state( $row->object_type, $row->object_id ) );
			if ( $current !== $row->after_hash && ! $force ) {
				return WMC_Tool::error(
					'wmc_changed_since',
					$row->label . ' was changed again after change ' . $row->id . ', so undoing it would lose the newer edit. Nothing was undone.',
					'show the user wmc/get-change for this object. Only if they agree to lose the newer edit, retry with force=true.'
				);
			}
			$expected[ $key ] = self::hash( $row->object_type, $before );
			$plan[]           = array( $row, $before, $item );
		}

		if ( $dry_run ) {
			return array( 'dry_run' => true, 'would_undo' => array_column( $plan, 2 ), 'skipped' => $skipped );
		}

		$done   = array();
		$failed = array();
		foreach ( $plan as $step ) {
			list( $row, $before, $item ) = $step;
			$id = in_array( $row->object_type, array( 'option', 'file', 'row' ), true ) ? $row->object_id : (int) $row->object_id;
			self::touch( $row->object_type, $id ); // So the undo itself can be undone.
			$restored = self::restore( $row->object_type, $id, $before );
			if ( is_wp_error( $restored ) ) {
				$failed[] = $item + array( 'reason' => $restored->get_error_message() );
				continue;
			}
			$wpdb->update( self::table(), array( 'undone_gmt' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $row->id ) );

			// A created post goes to the trash rather than away, so it never matches "absent".
			$exact = null === $before || self::hash( $row->object_type, self::state( $row->object_type, $id ) ) === self::hash( $row->object_type, $before );
			$done[] = $exact ? $item : $item + array( 'warning' => 'Restored, but another plugin adjusted the result. Check it.' );
		}

		if ( $failed && ! $done ) {
			return WMC_Tool::error( 'wmc_undo_failed', 'Nothing was undone: ' . $failed[0]['reason'] );
		}
		return array( 'undone' => $done, 'failed' => $failed, 'skipped' => $skipped );
	}

	private static function restore( $type, $id, $before ) {
		switch ( $type ) {
			case 'post':
				return self::restore_post( $id, $before );
			case 'term':
				return self::restore_term( $id, $before );
			case 'comment':
				return self::restore_comment( $id, $before );
			case 'user':
				return self::restore_user( $id, $before );
			case 'option':
				return self::restore_option( $id, $before );
			case 'file':
				return self::restore_file( $id, $before );
			case 'row':
				return self::restore_row( $id, $before );
		}
		return new WP_Error( 'wmc_unknown_type', 'Unknown object type.' );
	}

	/** For tools that check their own work: state before a risky save, and the way back. */
	public static function snapshot( $type, $id ) {
		return self::state( $type, $id );
	}

	public static function restore_snapshot( $type, $id, $state ) {
		return null === $state ? false : self::restore( $type, $id, $state );
	}

	/** Insert the row if it is gone, otherwise overwrite it. */
	private static function put_row( $table, array $row, $key ) {
		global $wpdb;
		$exists = $wpdb->get_var( $wpdb->prepare( "SELECT {$key} FROM {$table} WHERE {$key} = %d", $row[ $key ] ) );
		$result = $exists ? $wpdb->update( $table, $row, array( $key => $row[ $key ] ) ) : $wpdb->insert( $table, $row );
		return false === $result ? new WP_Error( 'wmc_db', 'The database refused the change.' ) : true;
	}

	private static function put_meta( $type, $id, array $meta ) {
		global $wpdb;
		$table   = _get_meta_table( $type );
		$id_col  = 'user' === $type ? 'umeta_id' : 'meta_id';
		$current = $wpdb->get_results( $wpdb->prepare( "SELECT {$id_col} AS mid, meta_key, meta_value FROM {$table} WHERE {$type}_id = %d ORDER BY {$id_col}", $id ), ARRAY_A );

		$wanted = array();
		foreach ( $meta as $row ) {
			$wanted[ $row['meta_key'] ][] = $row['meta_value'];
		}
		$existing = array();
		foreach ( $current as $row ) {
			if ( ! self::skip_meta( $type, (string) $row['meta_key'] ) ) {
				$existing[ $row['meta_key'] ][ $row['mid'] ] = $row['meta_value'];
			}
		}
		foreach ( array_unique( array_merge( array_keys( $wanted ), array_keys( $existing ) ) ) as $key ) {
			$new = $wanted[ $key ] ?? array();
			$old = $existing[ $key ] ?? array();
			if ( array_values( $old ) === $new ) {
				continue;
			}
			foreach ( array_keys( $old ) as $mid ) {
				$wpdb->delete( $table, array( $id_col => $mid ) );
			}
			foreach ( $new as $value ) {
				$wpdb->insert( $table, array( $type . '_id' => $id, 'meta_key' => $key, 'meta_value' => $value ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
			}
		}
		wp_cache_delete( $id, $type . '_meta' );
	}

	private static function restore_post( $id, $before ) {
		global $wpdb;
		if ( null === $before ) {
			if ( ! get_post( $id ) ) {
				return true;
			}
			return wp_trash_post( $id ) ? true : new WP_Error( 'wmc_trash', 'The post could not be moved to the trash.' );
		}

		$old_status = get_post_status( $id );
		$result     = self::put_row( $wpdb->posts, $before['row'], 'ID' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		self::put_meta( 'post', $id, $before['meta'] );

		$had    = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_relationships} WHERE object_id = %d", $id ) ) );
		$wanted = array_map( 'intval', array_column( $before['terms'], 'term_order', 'term_taxonomy_id' ) );
		foreach ( array_diff( $had, array_keys( $wanted ) ) as $tt_id ) {
			$wpdb->delete( $wpdb->term_relationships, array( 'object_id' => $id, 'term_taxonomy_id' => $tt_id ) );
		}
		foreach ( array_diff_key( $wanted, array_flip( $had ) ) as $tt_id => $order ) {
			$wpdb->insert( $wpdb->term_relationships, array( 'object_id' => $id, 'term_taxonomy_id' => $tt_id, 'term_order' => $order ) );
		}
		self::recount( array_merge( $had, array_keys( $wanted ) ) );

		clean_post_cache( $id );
		$post = get_post( $id );
		if ( ! $post ) {
			return new WP_Error( 'wmc_db', 'The post could not be read back.' );
		}

		// Tell SEO, cache and search plugins, the same way core does after a save.
		if ( $old_status !== $post->post_status ) {
			wp_transition_post_status( $post->post_status, $old_status ? $old_status : 'new', $post );
		}
		do_action( 'edit_post', $id, $post );
		do_action( "save_post_{$post->post_type}", $id, $post, true );
		do_action( 'save_post', $id, $post, true );
		do_action( 'wp_insert_post', $id, $post, true );

		// Generated CSS and lookup rows still describe the undone version.
		self::refresh_elementor( $id, $before );
		self::refresh_product( $id, $post->post_type );
		clean_post_cache( $id );
		return true;
	}

	private static function recount( array $tt_ids ) {
		global $wpdb;
		foreach ( array_unique( $tt_ids ) as $tt_id ) {
			$taxonomy = $wpdb->get_var( $wpdb->prepare( "SELECT taxonomy FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id = %d", $tt_id ) );
			if ( $taxonomy && taxonomy_exists( $taxonomy ) ) {
				wp_update_term_count_now( array( $tt_id ), $taxonomy );
			}
		}
	}

	public static function refresh_elementor( $id, $before = array() ) {
		if ( ! class_exists( '\Elementor\Plugin' ) || ! get_post_meta( $id, '_elementor_edit_mode', true ) && 'elementor_library' !== get_post_type( $id ) ) {
			return;
		}
		delete_post_meta( $id, '_elementor_element_cache' );
		try {
			if ( 'kit' === get_post_meta( $id, '_elementor_template_type', true ) ) {
				\Elementor\Plugin::$instance->files_manager->clear_cache();
			} elseif ( class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
				\Elementor\Core\Files\CSS\Post::create( $id )->update();
			}
		} catch ( \Throwable $e ) {
			delete_post_meta( $id, '_elementor_css' ); // Elementor rebuilds it on the next visit.
		}
	}

	private static function refresh_product( $id, $post_type ) {
		if ( ! class_exists( 'WC_Data_Store' ) || ! in_array( $post_type, array( 'product', 'product_variation' ), true ) ) {
			return;
		}
		wc_delete_product_transients( $id );
		try {
			$store  = WC_Data_Store::load( 'product' )->get_current_class_name();
			$method = new ReflectionMethod( $store, 'update_lookup_table' );
			if ( PHP_VERSION_ID < 80100 ) {
				$method->setAccessible( true );
			}
			$method->invoke( new $store(), $id, 'wc_product_meta_lookup' );
		} catch ( \Throwable $e ) {
			return; // Prices still come from the product itself; only sorting uses this table.
		}
	}

	private static function restore_term( $id, $before ) {
		global $wpdb;
		if ( null === $before ) {
			$term = get_term( $id );
			if ( ! $term || is_wp_error( $term ) ) {
				return true;
			}
			$deleted = wp_delete_term( $id, $term->taxonomy );
			return true === $deleted ? true : new WP_Error( 'wmc_term', 'The term could not be deleted.' );
		}

		$result = self::put_row( $wpdb->terms, $before['row'], 'term_id' );
		if ( ! is_wp_error( $result ) ) {
			$result = self::put_row( $wpdb->term_taxonomy, $before['tax'], 'term_taxonomy_id' );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		self::put_meta( 'term', $id, $before['meta'] );

		$taxonomy = $before['tax']['taxonomy'];
		$tt_id    = (int) $before['tax']['term_taxonomy_id'];
		foreach ( $before['objects'] ?? array() as $object_id ) {
			$linked = $wpdb->get_var( $wpdb->prepare( "SELECT object_id FROM {$wpdb->term_relationships} WHERE object_id = %d AND term_taxonomy_id = %d", $object_id, $tt_id ) );
			if ( ! $linked && ( get_post( $object_id ) ) ) {
				$wpdb->insert( $wpdb->term_relationships, array( 'object_id' => $object_id, 'term_taxonomy_id' => $tt_id, 'term_order' => 0 ) );
				clean_object_term_cache( $object_id, get_post_type( $object_id ) );
			}
		}
		foreach ( $before['children'] ?? array() as $child ) {
			$wpdb->update( $wpdb->term_taxonomy, array( 'parent' => $id ), array( 'term_id' => $child, 'taxonomy' => $taxonomy ) );
			clean_term_cache( $child, $taxonomy );
		}
		clean_term_cache( $id, $taxonomy );
		self::recount( array( $tt_id ) );
		do_action( 'edited_term', $id, $tt_id, $taxonomy, array() );
		return true;
	}

	private static function restore_comment( $id, $before ) {
		global $wpdb;
		if ( null === $before ) {
			return ! get_comment( $id ) || wp_trash_comment( $id ) ? true : new WP_Error( 'wmc_comment', 'The comment could not be moved to the trash.' );
		}
		$result = self::put_row( $wpdb->comments, $before['row'], 'comment_ID' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		self::put_meta( 'comment', $id, $before['meta'] );
		clean_comment_cache( $id );
		wp_update_comment_count_now( (int) $before['row']['comment_post_ID'] );
		self::refresh_product( (int) $before['row']['comment_post_ID'], get_post_type( (int) $before['row']['comment_post_ID'] ) );
		return true;
	}

	private static function restore_user( $id, $before ) {
		global $wpdb;
		if ( null === $before || ! get_userdata( $id ) ) {
			return new WP_Error( 'wmc_user', 'Creating or deleting a user cannot be undone here.' );
		}
		if ( ! current_user_can( 'edit_user', $id ) || ! current_user_can( 'promote_user', $id ) ) {
			return new WP_Error( 'wmc_forbidden', 'You cannot edit this user.' );
		}
		if ( get_current_user_id() === $id ) {
			return new WP_Error( 'wmc_own_account', 'The account this connection uses cannot be rolled back.' );
		}
		$result = self::put_row( $wpdb->users, $before['row'], 'ID' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		self::put_meta( 'user', $id, $before['meta'] );
		clean_user_cache( $id );
		return true;
	}

	private static function restore_option( $name, $before ) {
		if ( 'active_plugins' === $name ) {
			return self::restore_plugins( $before ? (array) maybe_unserialize( $before['option_value'] ) : array() );
		}
		if ( null === $before ) {
			delete_option( $name );
		} else {
			$value    = maybe_unserialize( $before['option_value'] );
			$autoload = in_array( $before['autoload'], array( 'yes', 'on', 'auto', 'auto-on' ), true );
			if ( null === self::state( 'option', $name ) ) {
				add_option( $name, $value, '', $autoload );
			} else {
				update_option( $name, $value );
			}
		}
		if ( in_array( $name, array( 'permalink_structure', 'category_base', 'tag_base', 'woocommerce_permalinks' ), true ) ) {
			WMC_Site::refresh_permalinks();
		}
		WMC_Theme_Options::announce( $name ); // Themes write their styles only when their own save runs.
		return true;
	}

	/** Plugins need their own on/off routines, not just the list. */
	private static function restore_plugins( array $wanted ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return new WP_Error( 'wmc_forbidden', 'You cannot manage plugins.' );
		}
		$active = (array) get_option( 'active_plugins', array() );
		deactivate_plugins( array_diff( $active, $wanted, array( plugin_basename( WMC_PLUGIN_DIR . 'wordpress-mcp-connector.php' ) ) ) );
		foreach ( array_diff( $wanted, $active ) as $plugin ) {
			$result = activate_plugin( $plugin );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		return true;
	}

	private static function restore_row( $id, $before ) {
		global $wpdb;
		list( $table, $key ) = self::row_parts( $id );
		if ( null === $before ) {
			$result = $wpdb->delete( $table, $key, '%s' );
		} elseif ( null === self::state( 'row', $id ) ) {
			$result = $wpdb->insert( $table, $before['cells'], '%s' );
		} else {
			$result = $wpdb->update( $table, $before['cells'], $key, '%s', '%s' );
		}
		wp_cache_flush();
		return false === $result ? new WP_Error( 'wmc_db', 'The database refused the change.' ) : true;
	}

	private static function restore_file( $path, $before ) {
		if ( ! current_user_can( 'manage_options' ) || ( is_multisite() && ! is_super_admin() ) ) {
			return new WP_Error( 'wmc_forbidden', 'You cannot change files.' );
		}
		$full = ABSPATH . $path;
		$dir  = realpath( dirname( $full ) );
		if ( ! $dir || 0 !== strpos( trailingslashit( $dir ), trailingslashit( realpath( ABSPATH ) ) ) ) {
			return new WP_Error( 'wmc_path', 'The file is outside WordPress or its folder is gone.' );
		}
		if ( null === $before ) {
			$ok = ! file_exists( $full ) || unlink( $full );
		} else {
			$ok = false !== file_put_contents( $full, $before['content'] );
		}
		WMC_Site::forget_compiled( $path );
		return $ok ? true : new WP_Error( 'wmc_file', 'The file could not be written.' );
	}

	// ------------------------------------------------------------------
	//  Showing a change
	// ------------------------------------------------------------------

	/** Field by field difference, shortened, with secrets hidden. */
	public static function diff( $row ) {
		$before = self::flatten( self::unpack( $row->before_state ) );
		$after  = self::flatten( self::unpack( $row->after_state ) );
		$out    = array();
		foreach ( array_unique( array_merge( array_keys( $before ), array_keys( $after ) ) ) as $field ) {
			$old = $before[ $field ] ?? null;
			$new = $after[ $field ] ?? null;
			if ( $old === $new || in_array( $field, array( 'post_modified', 'post_modified_gmt' ), true ) ) {
				continue;
			}
			$secret = WMC_Log::is_secret( 'option_value' === $field ? $row->object_id : $field );
			$out[]  = array(
				'field'  => $field,
				'before' => $secret && null !== $old ? '(hidden)' : self::shorten( null === $old ? null : WMC_Site::mask( $old ) ),
				'after'  => $secret && null !== $new ? '(hidden)' : self::shorten( null === $new ? null : WMC_Site::mask( $new ) ),
			);
		}
		return $out;
	}

	private static function flatten( $state ) {
		if ( ! is_array( $state ) ) {
			return array();
		}
		$out = $state['row'] ?? ( $state['cells'] ?? array() );
		foreach ( $state['tax'] ?? array() as $key => $value ) {
			$out[ $key ] = $value;
		}
		foreach ( $state['meta'] ?? array() as $row ) {
			$key         = 'meta:' . $row['meta_key'];
			$out[ $key ] = isset( $out[ $key ] ) ? $out[ $key ] . ' | ' . $row['meta_value'] : $row['meta_value'];
		}
		if ( isset( $state['terms'] ) ) {
			$out['term_ids'] = implode( ', ', array_column( $state['terms'], 'term_taxonomy_id' ) );
		}
		foreach ( array( 'option_value', 'content' ) as $key ) {
			if ( isset( $state[ $key ] ) ) {
				$out[ $key ] = $state[ $key ];
			}
		}
		return $out;
	}

	private static function shorten( $value ) {
		if ( null === $value ) {
			return null;
		}
		$value = (string) $value;
		return mb_strlen( $value ) > 400 ? mb_substr( $value, 0, 400 ) . '… (' . mb_strlen( $value ) . ' characters)' : $value;
	}
}
