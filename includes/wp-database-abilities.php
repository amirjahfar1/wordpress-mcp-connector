<?php
/**
 * Database tables: look, query read-only, and change single rows. Off by default.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_WP_Database {

	const MAX_ROWS = 200;

	public static function init() {
		WMC_Tool::module(
			array(
				'id'      => 'wp_database',
				'title'   => 'Database Tables',
				'icon'    => '🗄️',
				'toggles' => array(
					'read'  => array( 'label' => 'Read Database Tables', 'desc' => 'List tables, see columns, run read-only SQL. Passwords and keys are hidden, but customer data in tables can be read.', 'badge' => 'danger', 'default' => 0 ),
					'write' => array( 'label' => 'Change Table Rows', 'desc' => 'Insert, update and delete rows of plugin tables. Can be undone. Users, options and logs are refused.', 'badge' => 'danger', 'default' => 0 ),
				),
				'prompt'  => 'Off until the site owner switches them on. The last way out, for plugin tables without a tool of their own: posts, terms, users and options have safer tools that also clear caches. Order: wmc/list-tables, wmc/describe-table, wmc/query-db, then a change with dry_run.',
			)
		);
		add_action( 'wmc_register_tools', array( self::class, 'register' ) );
	}

	public static function can() {
		return current_user_can( 'manage_options' ) && ( ! is_multisite() || is_super_admin() );
	}

	public static function register() {
		$table = array( 'type' => 'string', 'minLength' => 1, 'description' => 'Table name, with or without the site\'s prefix.' );
		$cells = array( 'type' => 'object', 'minProperties' => 1, 'additionalProperties' => array( 'type' => array( 'string', 'number', 'integer', 'boolean', 'null' ) ) );
		$where = array(
			'type'        => 'array',
			'minItems'    => 1,
			'maxItems'    => 10,
			'description' => 'All conditions must match.',
			'items'       => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => array(
					'column' => array( 'type' => 'string' ),
					'is'     => array( 'type' => 'string', 'enum' => array( '=', '!=', '>', '>=', '<', '<=', 'LIKE', 'IN', 'IS NULL', 'IS NOT NULL' ), 'default' => '=' ),
					'value'  => array( 'type' => array( 'string', 'number', 'integer', 'array' ), 'description' => 'A list for IN. % is the wildcard of LIKE.' ),
				),
				'required'             => array( 'column' ),
			),
		);
		$limit = array( 'type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_ROWS, 'default' => 1, 'description' => 'Refuse when more rows match. Raise it on purpose.' );
		$dry   = array( 'type' => 'boolean', 'default' => false, 'description' => 'Only show which rows would change.' );

		WMC_Tool::register(
			'wmc/list-tables',
			array(
				'label'       => 'List Tables',
				'description' => 'The database tables of this site with rows (estimate), size and whether WordPress itself owns them.',
				'properties'  => array( 'search' => array( 'type' => 'string', 'description' => 'Part of the name.' ) ),
				'readonly'    => true,
				'toggle'      => array( 'wp_database', 'read' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'list_tables' ),
			)
		);
		WMC_Tool::register(
			'wmc/describe-table',
			array(
				'label'       => 'Describe Table',
				'description' => 'Columns, types, defaults and keys of a table, with the exact number of rows.',
				'properties'  => array( 'table' => $table ),
				'required'    => array( 'table' ),
				'readonly'    => true,
				'toggle'      => array( 'wp_database', 'read' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'describe' ),
			)
		);
		WMC_Tool::register(
			'wmc/query-db',
			array(
				'label'       => 'Query Database',
				'description' => 'Run one read-only SQL statement (SELECT, WITH, SHOW, DESCRIBE, EXPLAIN). {prefix} is replaced by the table prefix. Password columns cannot be read and keys are hidden. Results are limited; use LIMIT and OFFSET for more.',
				'properties'  => array(
					'sql'      => array( 'type' => 'string', 'minLength' => 4 ),
					'max_rows' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000, 'default' => 100 ),
				),
				'required'    => array( 'sql' ),
				'readonly'    => true,
				'toggle'      => array( 'wp_database', 'read' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'query' ),
			)
		);
		WMC_Tool::register(
			'wmc/insert-row',
			array(
				'label'       => 'Insert Row',
				'description' => 'Add one row to a table. Can be undone when the table has a primary key.',
				'properties'  => array( 'table' => $table, 'row' => $cells + array( 'description' => 'Column => value.' ), 'dry_run' => $dry ),
				'required'    => array( 'table', 'row' ),
				'toggle'      => array( 'wp_database', 'write' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'insert' ),
			)
		);
		WMC_Tool::register(
			'wmc/update-rows',
			array(
				'label'       => 'Update Rows',
				'description' => 'Change columns of the rows that match. Refuses when more rows match than limit. The table needs a primary key, so the change can be undone.',
				'properties'  => array( 'table' => $table, 'set' => $cells + array( 'description' => 'Column => new value.' ), 'where' => $where, 'limit' => $limit, 'dry_run' => $dry ),
				'required'    => array( 'table', 'set', 'where' ),
				'destructive' => true,
				'toggle'      => array( 'wp_database', 'write' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'update' ),
			)
		);
		WMC_Tool::register(
			'wmc/delete-rows',
			array(
				'label'       => 'Delete Rows',
				'description' => 'Delete the rows that match. Refuses when more rows match than limit. The table needs a primary key, so the change can be undone.',
				'properties'  => array( 'table' => $table, 'where' => $where, 'limit' => $limit, 'dry_run' => $dry, 'confirm' => array( 'type' => 'boolean', 'description' => 'Must be true unless dry_run. Ask the user first.' ) ),
				'required'    => array( 'table', 'where' ),
				'destructive' => true,
				'toggle'      => array( 'wp_database', 'write' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'delete' ),
			)
		);
	}

	// ------------------------------------------------------------------
	//  Reading
	// ------------------------------------------------------------------

	private static function tables() {
		global $wpdb;
		// Another site may share this database; its tables are not ours.
		return $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->base_prefix ) . '%' ) );
	}

	/** The real name of a table, or WP_Error. */
	private static function table( $name ) {
		global $wpdb;
		$name   = str_replace( '{prefix}', $wpdb->prefix, trim( $name, " `\t\n" ) );
		$tables = self::tables();
		foreach ( array( $name, $wpdb->prefix . $name, $wpdb->base_prefix . $name ) as $try ) {
			if ( in_array( $try, $tables, true ) ) {
				return $try;
			}
		}
		$near = array_slice( array_values( array_filter( $tables, function ( $table ) use ( $name ) {
			return '' !== $name && false !== stripos( $table, $name );
		} ) ), 0, 8 );
		return WMC_Tool::error( 'wmc_not_found', 'There is no table "' . $name . '".', $near ? 'similar: ' . implode( ', ', $near ) . '.' : 'use wmc/list-tables.' );
	}

	public static function list_tables( array $input ) {
		global $wpdb;
		$core = array_values( $wpdb->tables( 'all' ) );
		$ours = self::tables();
		$out  = array();
		foreach ( $wpdb->get_results( 'SHOW TABLE STATUS', ARRAY_A ) as $row ) {
			if ( ! in_array( $row['Name'], $ours, true ) || ! empty( $input['search'] ) && false === stripos( $row['Name'], $input['search'] ) ) {
				continue;
			}
			$out[] = array(
				'name'      => $row['Name'],
				'rows'      => (int) $row['Rows'],
				'bytes'     => (int) $row['Data_length'] + (int) $row['Index_length'],
				'engine'    => $row['Engine'],
				'wordpress' => in_array( $row['Name'], $core, true ),
			);
		}
		return array( 'prefix' => $wpdb->prefix, 'count' => count( $out ), 'bytes' => array_sum( array_column( $out, 'bytes' ) ), 'tables' => $out );
	}

	private static function columns( $table ) {
		global $wpdb;
		return $wpdb->get_results( "SHOW COLUMNS FROM `{$table}`", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	public static function describe( array $input ) {
		global $wpdb;
		$table = self::table( $input['table'] );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		$columns = array();
		foreach ( self::columns( $table ) as $row ) {
			$columns[] = array( 'name' => $row['Field'], 'type' => $row['Type'], 'null' => 'YES' === $row['Null'], 'default' => $row['Default'], 'extra' => $row['Extra'] );
		}
		$keys = array();
		foreach ( $wpdb->get_results( "SHOW INDEX FROM `{$table}`", ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL
			$keys[ $row['Key_name'] ]['columns'][] = $row['Column_name'];
			$keys[ $row['Key_name'] ]['unique']    = ! $row['Non_unique'];
		}
		return array( 'table' => $table, 'rows' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ), 'columns' => $columns, 'keys' => $keys ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/** The statement without text and comments, to look for words that matter. Null when it cannot be read safely. */
	private static function skeleton( $sql ) {
		if ( preg_match( '#/\*[!+M]#', $sql ) ) {
			return null; // Comments that MySQL or MariaDB run.
		}
		$pattern = '#\'(?:[^\'\\\\]|\\\\.|\'\')*\'|"(?:[^"\\\\]|\\\\.|"")*"|/\*.*?\*/|(?:--[ \t\r\n]|\#)[^\n]*|--$#s';
		$bare    = preg_replace( $pattern, " '' ", $sql );
		return null === $bare || preg_match( '#["]|/\*|(?<!\')\'(?!\')#', $bare ) ? null : $bare;
	}

	/** Null when the statement only reads, otherwise the reason it is refused. */
	private static function refuse_sql( $sql ) {
		$bare = self::skeleton( $sql );
		if ( null === $bare ) {
			return 'the statement could not be read safely (unclosed quote or a special comment)';
		}
		$bare = trim( str_replace( '`', '', $bare ) );
		if ( false !== strpos( rtrim( $bare, "; \n\t\r" ), ';' ) ) {
			return 'only one statement is allowed';
		}
		if ( ! preg_match( '#^\(?\s*(select|with|show|describe|desc|explain)\b#i', $bare ) ) {
			return 'only SELECT, WITH, SHOW, DESCRIBE and EXPLAIN are allowed';
		}
		if ( preg_match( '#\b(insert\s+into|replace\s+into|update\s+\S+\s+set|delete\s+from|drop|alter|(?<!show )create\s+(table|view|user|function|procedure|trigger)|truncate|grant|revoke|rename|call|handler|prepare|execute|lock\s+in|for\s+(update|share)|into\s+(outfile|dumpfile|@)|set\s+(global|session|@)|load_file|load\s+data|sleep|benchmark|get_lock|release_lock|analyze)\b|:=#i', $bare, $found ) ) {
			return '"' . trim( $found[0] ) . '" is not allowed in a read-only query';
		}
		if ( preg_match( '#\b(mysql|sys|performance_schema)\s*\.|\bshow\s+(grants|processlist|full\s+processlist|create\s+user|variables|global|session)#i', $bare ) ) {
			return 'the server\'s own tables are not readable here';
		}
		if ( preg_match( '#\b(user_pass|user_activation_key|before_state|after_state|authentication_string|consumer_secret)\b#i', $bare, $found ) ) {
			return 'the column ' . $found[1] . ' holds secrets';
		}
		return null;
	}

	public static function query( array $input ) {
		global $wpdb;
		$sql    = rtrim( trim( str_replace( '{prefix}', $wpdb->prefix, $input['sql'] ) ), "; \n\t\r" );
		$reason = self::refuse_sql( $sql );
		if ( $reason ) {
			return WMC_Tool::error( 'wmc_sql_refused', 'Not run: ' . $reason . '.', 'to change data use the tool made for it, or wmc/update-rows.' );
		}
		// Option and meta values are only shown with their names, so keys can be recognised.
		$bare = strtolower( str_replace( '`', '', self::skeleton( $sql ) ) );
		foreach ( array( 'option_value' => 'option_name', 'meta_value' => 'meta_key' ) as $value => $label ) {
			if ( preg_match( '#^\(?\s*(select|with)\b.*?\b' . $value . '\b.*?\bfrom\b#s', $bare ) && ! preg_match( '#^\(?\s*(select|with)\b.*?\b' . $label . '\b.*?\bfrom\b#s', $bare ) ) {
				return WMC_Tool::error( 'wmc_sql_refused', 'Not run: ' . $value . ' is only shown together with ' . $label . ', so keys and passwords can be hidden.', 'select ' . $label . ' as well.' );
			}
		}

		$max    = (int) ( $input['max_rows'] ?? 100 );
		$errors = $wpdb->suppress_errors( true );
		$start  = microtime( true );
		$wpdb->query( 'START TRANSACTION READ ONLY' ); // The database itself refuses writes until COMMIT.
		$timed = false !== $wpdb->query( 'SET SESSION max_execution_time = 15000' );
		if ( preg_match( '#^\(?\s*(select|with)\b#i', $sql ) && ! preg_match( '#\blimit\b[^)]*$#i', $bare ) ) {
			$sql .= ' LIMIT ' . ( $max + 1 );
		}
		$rows  = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		$error = $wpdb->last_error;
		$wpdb->query( 'COMMIT' );
		if ( $timed ) {
			$wpdb->query( 'SET SESSION max_execution_time = DEFAULT' );
		}
		$wpdb->suppress_errors( $errors );
		if ( '' !== $error ) {
			return WMC_Tool::error( 'wmc_sql_error', 'The database says: ' . $error, 'check names with wmc/describe-table.' );
		}
		$more   = count( $rows ) > $max;
		$rows   = array_slice( $rows, 0, $max );
		$out    = array();
		$length = 0;
		foreach ( $rows as $row ) {
			$clean = array();
			foreach ( WMC_Site::mask( $row ) as $column => $value ) {
				if ( is_string( $value ) ) {
					$value = preg_match( '//u', $value ) ? $value : '(binary, ' . strlen( $value ) . ' bytes)';
					$value = mb_strlen( $value ) > 5000 ? mb_substr( $value, 0, 5000 ) . '… (' . mb_strlen( $value ) . ' characters)' : $value;
					$length += strlen( $value );
				}
				$clean[ $column ] = $value;
			}
			$out[] = $clean;
			if ( $length > 200000 ) {
				$more = true;
				break;
			}
		}
		return array( 'rows' => $out, 'count' => count( $out ), 'more' => $more, 'ms' => (int) round( ( microtime( true ) - $start ) * 1000 ) );
	}

	// ------------------------------------------------------------------
	//  Changing rows
	// ------------------------------------------------------------------

	/** Table details for a change: array( name, columns, primary key ), or WP_Error. */
	private static function writable( $name ) {
		global $wpdb;
		$table = self::table( $name );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		$short = preg_replace( '#^(' . preg_quote( $wpdb->prefix, '#' ) . '|' . preg_quote( $wpdb->base_prefix, '#' ) . ')(\d+_)?#', '', $table );
		$tools = array(
			'users'                => 'wmc/update-user and wmc/assign-role',
			'usermeta'             => 'wmc/update-user and wmc/assign-role',
			'options'              => 'wmc/update-settings and wmc/patch-option',
			'sitemeta'             => null,
			'site'                 => null,
			'blogs'                => null,
			'signups'              => null,
			'wmc_log'              => null,
			'wmc_changes'          => null,
			'wmc_oauth'            => null,
			'woocommerce_api_keys' => null,
			'woocommerce_payment_tokens' => null,
			'woocommerce_payment_tokenmeta' => null,
			'woocommerce_sessions' => null,
		);
		if ( array_key_exists( $short, $tools ) || 0 === strpos( $short, 'actionscheduler_' ) || 0 === strpos( $short, 'wc_orders' ) ) {
			return WMC_Tool::error( 'wmc_protected', 'Rows of ' . $table . ' are not changed directly.', empty( $tools[ $short ] ) ? 'use the tool or settings page made for it.' : 'use ' . $tools[ $short ] . '.' );
		}
		$columns = array();
		$key     = array();
		foreach ( self::columns( $table ) as $column ) {
			$columns[ $column['Field'] ] = $column;
			if ( 'PRI' === $column['Key'] ) {
				$key[] = $column['Field'];
			}
		}
		return array( $table, $columns, $key );
	}

	private static function check_columns( array $names, array $columns, $table ) {
		$unknown = array_diff( $names, array_keys( $columns ) );
		return $unknown ? WMC_Tool::error( 'wmc_unknown_column', $table . ' has no column "' . reset( $unknown ) . '".', 'columns: ' . implode( ', ', array_keys( $columns ) ) . '.' ) : null;
	}

	private static function cell( $value ) {
		return is_bool( $value ) ? (string) (int) $value : ( null === $value ? null : (string) $value );
	}

	/** SQL condition, or WP_Error. */
	private static function where( array $where, array $columns, $table ) {
		global $wpdb;
		$bad = self::check_columns( array_column( $where, 'column' ), $columns, $table );
		if ( $bad ) {
			return $bad;
		}
		$parts = array();
		foreach ( $where as $condition ) {
			$column = '`' . $condition['column'] . '`';
			$is     = $condition['is'] ?? '=';
			$value  = $condition['value'] ?? null;
			if ( 'IS NULL' === $is || 'IS NOT NULL' === $is ) {
				$parts[] = $column . ' ' . $is;
				continue;
			}
			if ( null === $value || ( 'IN' === $is ) !== is_array( $value ) || array() === $value ) {
				return WMC_Tool::error( 'wmc_bad_where', 'The condition on ' . $condition['column'] . ' needs ' . ( 'IN' === $is ? 'a list of values.' : 'one value.' ) );
			}
			$value = array_map( 'strval', (array) $value );
			// phpcs:disable WordPress.DB.PreparedSQL
			$parts[] = 'IN' === $is
				? $wpdb->prepare( $column . ' IN (' . implode( ',', array_fill( 0, count( $value ), '%s' ) ) . ')', $value )
				: $wpdb->prepare( $column . ' ' . $is . ' %s', $value[0] );
			// phpcs:enable
		}
		return implode( ' AND ', $parts );
	}

	/** The rows a change would touch, or WP_Error. */
	private static function matching( array $input, $table, array $columns, array $key ) {
		global $wpdb;
		if ( ! $key ) {
			return WMC_Tool::error( 'wmc_no_key', $table . ' has no primary key, so single rows cannot be told apart or put back.' );
		}
		$where = self::where( $input['where'], $columns, $table );
		if ( is_wp_error( $where ) ) {
			return $where;
		}
		$limit = (int) ( $input['limit'] ?? 1 );
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( ! $count ) {
			return WMC_Tool::error( 'wmc_no_match', 'No row matches.', 'check the values with wmc/query-db.' );
		}
		if ( $count > $limit ) {
			return WMC_Tool::error( 'wmc_too_many', $count . ' rows match, the limit is ' . $limit . '. Nothing was changed.', $count <= self::MAX_ROWS ? 'narrow the conditions, or set limit to ' . $count . ' if all of them are meant.' : 'narrow the conditions; at most ' . self::MAX_ROWS . ' rows per call.' );
		}
		return $wpdb->get_results( "SELECT * FROM `{$table}` WHERE {$where}", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	private static function preview( array $rows ) {
		return array_map(
			function ( $row ) {
				return array_map(
					function ( $value ) {
						return is_string( $value ) && mb_strlen( $value ) > 200 ? mb_substr( $value, 0, 200 ) . '…' : $value;
					},
					WMC_Site::mask( $row )
				);
			},
			array_slice( $rows, 0, 20 )
		);
	}

	private static function remember( $table, array $row, array $key, $created = false ) {
		$id = WMC_History::row_id( $table, array_intersect_key( $row, array_flip( $key ) ) );
		if ( '' === $id ) {
			WMC_History::note( 'A row with a very long key cannot be put back.' );
		} else {
			WMC_History::record( 'row', $id, $created );
		}
	}

	private static function failed() {
		global $wpdb;
		return WMC_Tool::error( 'wmc_sql_error', 'The database refused the change: ' . ( $wpdb->last_error ? $wpdb->last_error : 'a value does not fit its column' ) . '.', 'compare the values with wmc/describe-table.' );
	}

	public static function insert( array $input ) {
		global $wpdb;
		$found = self::writable( $input['table'] );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		list( $table, $columns, $key ) = $found;
		$bad                           = self::check_columns( array_keys( $input['row'] ), $columns, $table );
		if ( $bad ) {
			return $bad;
		}
		foreach ( $columns as $name => $column ) {
			if ( ! array_key_exists( $name, $input['row'] ) && 'NO' === $column['Null'] && null === $column['Default'] && false === strpos( $column['Extra'], 'auto_increment' ) ) {
				return WMC_Tool::error( 'wmc_missing_column', 'The column "' . $name . '" (' . $column['Type'] . ') needs a value. Nothing was saved.' );
			}
		}
		$row = array_map( array( self::class, 'cell' ), $input['row'] );
		if ( ! empty( $input['dry_run'] ) ) {
			return array( 'dry_run' => true, 'table' => $table, 'row' => WMC_Site::mask( $row ) );
		}
		$errors = $wpdb->suppress_errors( true );
		$done   = $wpdb->insert( $table, $row, '%s' );
		$wpdb->suppress_errors( $errors );
		if ( ! $done ) {
			return self::failed();
		}
		$new = $wpdb->insert_id;
		foreach ( $key as $name ) {
			if ( ! isset( $row[ $name ] ) && false !== strpos( $columns[ $name ]['Extra'], 'auto_increment' ) ) {
				$row[ $name ] = (string) $new;
			}
		}
		$known = $key && count( array_intersect_key( $row, array_flip( $key ) ) ) === count( $key );
		if ( $known ) {
			self::remember( $table, $row, $key, true );
			$saved = $wpdb->get_row( "SELECT * FROM `{$table}` WHERE " . self::key_sql( $row, $key ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		} else {
			WMC_History::note( 'The table has no primary key, so the new row cannot be found again.' );
		}
		wp_cache_flush();
		$out = array( 'table' => $table, 'row' => self::preview( array( $known && $saved ? $saved : $row ) )[0] );
		return $out + self::altered( $row, $known && $saved ? array( $saved ) : array() );
	}

	/** WordPress runs MySQL without strict checks, so "abc" silently becomes 0 in a number column. */
	private static function altered( array $sent, array $rows ) {
		$columns = array();
		foreach ( $rows as $row ) {
			foreach ( $sent as $name => $value ) {
				$stored = $row[ $name ] ?? null;
				if ( $stored !== $value && ! ( is_numeric( $stored ) && is_numeric( $value ) && (float) $stored === (float) $value ) ) {
					$columns[ $name ] = true;
				}
			}
		}
		return $columns ? array( 'warning' => 'The database stored another value than the one sent in: ' . implode( ', ', array_keys( $columns ) ) . '. It did not fit the type of the column. Compare with wmc/describe-table, and undo if it is wrong.' ) : array();
	}

	private static function key_sql( array $row, array $key ) {
		global $wpdb;
		$parts = array();
		foreach ( $key as $name ) {
			$parts[] = $wpdb->prepare( "`{$name}` = %s", $row[ $name ] ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		return implode( ' AND ', $parts );
	}

	public static function update( array $input ) {
		global $wpdb;
		$found = self::writable( $input['table'] );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		list( $table, $columns, $key ) = $found;
		$bad                           = self::check_columns( array_keys( $input['set'] ), $columns, $table );
		if ( $bad ) {
			return $bad;
		}
		if ( array_intersect( $key, array_keys( $input['set'] ) ) ) {
			return WMC_Tool::error( 'wmc_key_change', 'The primary key (' . implode( ', ', $key ) . ') cannot be changed. Nothing was saved.' );
		}
		$rows = self::matching( $input, $table, $columns, $key );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$set = array_map( array( self::class, 'cell' ), $input['set'] );
		if ( ! empty( $input['dry_run'] ) ) {
			return array( 'dry_run' => true, 'table' => $table, 'matched' => count( $rows ), 'set' => WMC_Site::mask( $set ), 'rows_now' => self::preview( $rows ) );
		}
		$changed = 0;
		$errors  = $wpdb->suppress_errors( true );
		foreach ( $rows as $row ) {
			self::remember( $table, $row, $key );
			$done = $wpdb->update( $table, $set, array_intersect_key( $row, array_flip( $key ) ), '%s', '%s' );
			if ( false === $done ) {
				$wpdb->suppress_errors( $errors );
				$error = self::failed();
				return $changed ? WMC_Tool::error( 'wmc_sql_error', $error->get_error_message() . ' ' . $changed . ' rows were already changed.', 'take them back with wmc/list-changes and wmc/undo-change.' ) : $error;
			}
			$changed += $done;
		}
		$wpdb->suppress_errors( $errors );
		wp_cache_flush();
		$now = array();
		foreach ( array_slice( $rows, 0, 20 ) as $row ) {
			$now[] = $wpdb->get_row( "SELECT * FROM `{$table}` WHERE " . self::key_sql( $row, $key ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		return array( 'table' => $table, 'matched' => count( $rows ), 'changed' => $changed, 'rows_now' => self::preview( array_filter( $now ) ) ) + self::altered( $set, array_filter( $now ) );
	}

	public static function delete( array $input ) {
		global $wpdb;
		$found = self::writable( $input['table'] );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		list( $table, $columns, $key ) = $found;
		$rows                          = self::matching( $input, $table, $columns, $key );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$out = array( 'table' => $table, 'matched' => count( $rows ), 'rows' => self::preview( $rows ) );
		if ( ! empty( $input['dry_run'] ) ) {
			return array( 'dry_run' => true ) + $out;
		}
		if ( true !== ( $input['confirm'] ?? false ) ) {
			return WMC_Tool::error( 'wmc_not_confirmed', count( $rows ) . ' rows would be deleted. Nothing was changed.', 'show them to the user (dry_run), then send confirm=true.' );
		}
		$deleted = 0;
		foreach ( $rows as $row ) {
			self::remember( $table, $row, $key );
			$deleted += (int) $wpdb->delete( $table, array_intersect_key( $row, array_flip( $key ) ), '%s' );
		}
		wp_cache_flush();
		return array( 'deleted' => $deleted ) + $out;
	}
}

WMC_WP_Database::init();
