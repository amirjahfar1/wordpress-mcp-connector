<?php
/**
 * Abilities to see what was done through this connection, and to undo it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Activity {

	public static function init() {
		WMC_Tool::module(
			array(
				'id'      => 'history',
				'title'   => 'Activity and Undo',
				'icon'    => '🕘',
				'toggles' => array(
					'read' => array( 'label' => 'See Activity and Changes', 'desc' => 'Which tools were used, by which client, what failed and what changed.', 'badge' => 'read' ),
					'undo' => array( 'label' => 'Undo Changes', 'desc' => 'Put posts, pages, settings, menus, terms and files back to how they were before an AI change.', 'badge' => 'write' ),
				),
				'prompt'  => 'Every change made through this connection is recorded for 30 days. When the user says "undo that" or something went wrong: wmc/list-changes, then wmc/undo-change with dry_run. Results that can be undone carry undo.call_id. PHP, WP-CLI, raw SQL, orders and deleted media files cannot be undone, so confirm those with the user first.',
			)
		);
		add_action( 'wmc_register_tools', array( self::class, 'register' ) );
	}

	public static function can() {
		return current_user_can( 'manage_options' );
	}

	public static function register() {
		$page = array(
			'page'     => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ),
			'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20 ),
		);

		WMC_Tool::register(
			'wmc/get-activity',
			array(
				'label'       => 'Get Activity',
				'description' => 'Recent calls made by AI clients, newest first: ability, status, error, duration, client, number of changes. Use it to answer "what was done today?" or to find failures.',
				'properties'  => array(
					'status'  => array( 'type' => 'string', 'enum' => array( 'all', 'ok', 'error' ), 'default' => 'all' ),
					'search'  => array( 'type' => 'string', 'description' => 'Part of an ability name, client name or error.' ),
					'hours'   => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 720, 'description' => 'Only the last N hours.' ),
				) + $page,
				'readonly'    => true,
				'toggle'      => array( 'history', 'read' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'get_activity' ),
			)
		);

		WMC_Tool::register(
			'wmc/list-changes',
			array(
				'label'       => 'List Changes',
				'description' => 'What was created, updated or deleted through this connection, newest first, and whether it can still be undone.',
				'properties'  => array(
					'object_type' => array( 'type' => 'string', 'enum' => array( 'post', 'term', 'option', 'user', 'comment', 'file', 'row' ) ),
					'object_id'   => array( 'type' => array( 'integer', 'string' ), 'description' => 'Post, term, user or comment ID, option name, file path, or table row as shown by this tool. Needs object_type.' ),
					'call_id'     => array( 'type' => 'string', 'description' => 'Only changes of one call.' ),
				) + $page,
				'readonly'    => true,
				'toggle'      => array( 'history', 'read' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'list_changes' ),
			)
		);

		WMC_Tool::register(
			'wmc/get-change',
			array(
				'label'       => 'Get Change',
				'description' => 'One change field by field, before and after. Long values are shortened and secrets hidden.',
				'properties'  => array( 'change_id' => array( 'type' => 'integer', 'minimum' => 1 ) ),
				'required'    => array( 'change_id' ),
				'readonly'    => true,
				'toggle'      => array( 'history', 'read' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'get_change' ),
			)
		);

		WMC_Tool::register(
			'wmc/undo-change',
			array(
				'label'       => 'Undo Change',
				'description' => 'Put things back to how they were before a change. Give exactly one of: change_id (one object), call_id (everything one call did), session (everything one connection did). Refuses when the object was edited again since. Created posts go to the trash. The undo is recorded too, so it can itself be undone.',
				'properties'  => array(
					'change_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					'call_id'   => array( 'type' => 'string' ),
					'session'   => array( 'type' => 'string', 'description' => 'session value from wmc/get-activity. Confirm with the user first.' ),
					'dry_run'   => array( 'type' => 'boolean', 'default' => false, 'description' => 'Only list what would be undone.' ),
					'force'     => array( 'type' => 'boolean', 'default' => false, 'description' => 'Overwrite newer edits. Only after the user agreed to lose them.' ),
				),
				'destructive' => true,
				'toggle'      => array( 'history', 'undo' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'undo_change' ),
			)
		);
	}

	public static function get_activity( array $input ) {
		global $wpdb;
		$where = array( '1=1' );
		if ( in_array( $input['status'] ?? 'all', array( 'ok', 'error' ), true ) ) {
			$where[] = $wpdb->prepare( 'status = %s', $input['status'] );
		}
		if ( ! empty( $input['hours'] ) ) {
			$where[] = $wpdb->prepare( 'created_gmt >= %s', gmdate( 'Y-m-d H:i:s', time() - (int) $input['hours'] * HOUR_IN_SECONDS ) );
		}
		if ( ! empty( $input['search'] ) ) {
			$like    = '%' . $wpdb->esc_like( $input['search'] ) . '%';
			$where[] = $wpdb->prepare( '(ability LIKE %s OR client LIKE %s OR error LIKE %s)', $like, $like, $like );
		}
		return self::page(
			WMC_Log::table(),
			'*',
			implode( ' AND ', $where ),
			$input,
			'calls',
			function ( $row ) {
				return array_filter(
					array(
						'time'        => self::local_time( $row->created_gmt ),
						'kind'        => $row->kind,
						'ability'     => $row->ability,
						'status'      => $row->status,
						'error'       => $row->error,
						'duration_ms' => (int) $row->duration_ms,
						'user'        => self::user_name( $row->user_id ),
						'client'      => $row->client,
						'session'     => $row->session,
						'input'       => '[]' === $row->input ? '' : $row->input,
						'changes'     => (int) $row->changes,
						'undo'        => $row->undo_state,
						'call_id'     => $row->changes ? $row->call_id : '',
					)
				);
			}
		);
	}

	public static function list_changes( array $input ) {
		global $wpdb;
		$where = array( '1=1' );
		if ( ! empty( $input['object_type'] ) ) {
			$where[] = $wpdb->prepare( 'object_type = %s', $input['object_type'] );
			if ( isset( $input['object_id'] ) ) {
				$where[] = $wpdb->prepare( 'object_id = %s', (string) $input['object_id'] );
			}
		} elseif ( isset( $input['object_id'] ) ) {
			return WMC_Tool::error( 'wmc_missing_type', 'object_id needs object_type.', 'add object_type, for example "post".' );
		}
		if ( ! empty( $input['call_id'] ) ) {
			$where[] = $wpdb->prepare( 'call_id = %s', $input['call_id'] );
		}
		return self::page( WMC_History::table(), 'id, created_gmt, call_id, user_id, ability, object_type, object_id, label, action, reversible, undone_gmt', implode( ' AND ', $where ), $input, 'changes', array( self::class, 'describe_change' ) );
	}

	private static function describe_change( $row ) {
		return array(
			'change_id' => (int) $row->id,
			'time'      => self::local_time( $row->created_gmt ),
			'action'    => $row->action,
			'object'    => $row->label,
			'type'      => $row->object_type,
			'id'        => is_numeric( $row->object_id ) ? (int) $row->object_id : $row->object_id,
			'ability'   => $row->ability,
			'user'      => self::user_name( $row->user_id ),
			'call_id'   => $row->call_id,
			'undo'      => $row->undone_gmt ? 'already undone' : ( $row->reversible ? 'possible' : 'not possible' ),
		);
	}

	private static function page( $table, $columns, $where, array $input, $key, $format ) {
		global $wpdb;
		$per_page = (int) ( $input['per_page'] ?? 20 );
		$page     = (int) ( $input['page'] ?? 1 );
		// phpcs:disable WordPress.DB.PreparedSQL -- $where is prepared by the callers above.
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where}" );
		$rows  = $wpdb->get_results( "SELECT {$columns} FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT " . ( ( $page - 1 ) * $per_page ) . ', ' . $per_page );
		// phpcs:enable
		return array( 'total' => $total, 'page' => $page, 'pages' => (int) ceil( $total / $per_page ), $key => array_map( $format, $rows ) );
	}

	public static function get_change( array $input ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . WMC_History::table() . ' WHERE id = %d', $input['change_id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( ! $row ) {
			return WMC_Tool::error( 'wmc_not_found', 'No such change.', 'use wmc/list-changes. Changes are kept for 30 days.' );
		}
		return self::describe_change( $row ) + array( 'fields' => WMC_History::diff( $row ) );
	}

	public static function undo_change( array $input ) {
		global $wpdb;
		$given = array_intersect_key( array_filter( $input ), array_flip( array( 'change_id', 'call_id', 'session' ) ) );
		if ( 1 !== count( $given ) ) {
			return WMC_Tool::error( 'wmc_bad_target', 'Give exactly one of change_id, call_id or session.', 'use wmc/list-changes to find it.' );
		}
		$table = WMC_History::table();
		// phpcs:disable WordPress.DB.PreparedSQL
		if ( isset( $given['change_id'] ) ) {
			$sql = $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $given['change_id'] );
		} elseif ( isset( $given['call_id'] ) ) {
			$sql = $wpdb->prepare( "SELECT * FROM {$table} WHERE call_id = %s", $given['call_id'] );
		} else {
			// Undo calls and what they put back stay as they are.
			$sql = $wpdb->prepare( "SELECT c.* FROM {$table} c INNER JOIN " . WMC_Log::table() . " l ON l.call_id = c.call_id WHERE l.session = %s AND c.undone_gmt IS NULL AND c.ability <> 'wmc/undo-change'", $given['session'] );
		}
		$rows = $wpdb->get_results( $sql );
		// phpcs:enable
		if ( ! $rows ) {
			return WMC_Tool::error( 'wmc_not_found', 'No recorded changes match.', 'use wmc/list-changes. Changes are kept for 30 days.' );
		}
		return WMC_History::undo( $rows, ! empty( $input['force'] ), ! empty( $input['dry_run'] ) );
	}

	private static function local_time( $gmt ) {
		return get_date_from_gmt( $gmt, 'Y-m-d H:i:s' );
	}

	private static function user_name( $id ) {
		$user = $id ? get_userdata( (int) $id ) : null;
		return $user ? $user->user_login : '';
	}
}

WMC_Activity::init();
