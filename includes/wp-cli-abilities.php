<?php
/**
 * WP-CLI commands that run in the background, for work longer than one request. Off by default.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_WP_CLI {

	public static function init() {
		WMC_Tool::module(
			array(
				'id'      => 'wp_cli_jobs',
				'title'   => 'WP-CLI Background Jobs',
				'icon'    => '⏱️',
				'toggles' => array(
					'run' => array( 'label' => 'Run WP-CLI in the Background', 'desc' => 'Start long WP-CLI commands and read their result later. Commands that run PHP, show passwords or manage keys are refused.', 'badge' => 'danger', 'default' => 0 ),
				),
				'prompt'  => 'For commands that take longer than about 20 seconds, such as media regenerate or a large search-replace; short ones use wmc/run-wp-cli. Start, then ask wmc/get-wp-cli-job every now and then. Nothing WP-CLI does can be undone here: make a backup and ask the user first.',
			)
		);
		add_action( 'wmc_register_tools', array( self::class, 'register' ) );
	}

	public static function can() {
		return current_user_can( 'manage_options' ) && ( ! is_multisite() || is_super_admin() );
	}

	public static function register() {
		WMC_Tool::register(
			'wmc/start-wp-cli-job',
			array(
				'label'       => 'Start WP-CLI Job',
				'description' => 'Start a WP-CLI command in the background and return a job_id at once. Write the command without "wp", for example: media regenerate --yes. Cannot be undone.',
				'properties'  => array( 'command' => array( 'type' => 'string', 'minLength' => 2 ) ),
				'required'    => array( 'command' ),
				'destructive' => true,
				'toggle'      => array( 'wp_cli_jobs', 'run' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'start' ),
			)
		);
		WMC_Tool::register(
			'wmc/get-wp-cli-job',
			array(
				'label'       => 'Get WP-CLI Job',
				'description' => 'State, exit code and the last output of a background job. Without job_id: the recent jobs.',
				'properties'  => array(
					'job_id'    => array( 'type' => 'string' ),
					'max_chars' => array( 'type' => 'integer', 'minimum' => 200, 'maximum' => 100000, 'default' => 10000, 'description' => 'From the end of the output.' ),
				),
				'readonly'    => true,
				'toggle'      => array( 'wp_cli_jobs', 'run' ),
				'permission'  => array( self::class, 'can' ),
				'execute'     => array( self::class, 'get' ),
			)
		);
	}

	private static function shell_works() {
		$off = array_map( 'trim', explode( ',', (string) ini_get( 'disable_functions' ) ) );
		return '\\' !== DIRECTORY_SEPARATOR && function_exists( 'shell_exec' ) && ! in_array( 'shell_exec', $off, true );
	}

	/** How to call WP-CLI on this server, ready for the shell, or ''. */
	public static function binary() {
		if ( ! self::shell_works() ) {
			return '';
		}
		$path = defined( 'WMC_WP_CLI_PATH' ) ? WMC_WP_CLI_PATH : trim( (string) shell_exec( 'command -v wp 2>/dev/null' ) );
		$home = getenv( 'HOME' );
		foreach ( array( $path, '/usr/local/bin/wp', '/opt/homebrew/bin/wp', '/usr/bin/wp', $home ? $home . '/bin/wp' : '', ABSPATH . 'wp-cli.phar' ) as $try ) {
			if ( ! $try || ! @is_file( $try ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				continue;
			}
			// The server's PHP is often not in the shell's path, or is an older one.
			$php = '';
			foreach ( array( PHP_BINARY, PHP_BINDIR . '/php' ) as $candidate ) {
				if ( $candidate && preg_match( '#^php[\d.]*$#', basename( $candidate ) ) && @is_executable( $candidate ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
					$php = $candidate;
					break;
				}
			}
			$is_php = '.phar' === substr( $try, -5 ) || preg_match( '#^\#!.*php#', (string) file_get_contents( $try, false, null, 0, 60 ) );
			if ( $is_php && $php ) {
				return escapeshellarg( $php ) . ' ' . escapeshellarg( $try );
			}
			return is_executable( $try ) ? escapeshellarg( $try ) : '';
		}
		return '';
	}

	/** Split like a shell does, without giving the text to one. */
	private static function words( $command ) {
		$words = array();
		$word  = null;
		$quote = '';
		foreach ( preg_split( '##u', $command, -1, PREG_SPLIT_NO_EMPTY ) as $char ) {
			if ( '' !== $quote ) {
				if ( $char === $quote ) {
					$quote = '';
				} else {
					$word .= $char;
				}
			} elseif ( '"' === $char || "'" === $char ) {
				$quote = $char;
				$word  = (string) $word;
			} elseif ( preg_match( '#\s#', $char ) ) {
				if ( null !== $word ) {
					$words[] = $word;
				}
				$word = null;
			} else {
				$word .= $char;
			}
		}
		if ( null !== $word ) {
			$words[] = $word;
		}
		return '' === $quote ? $words : null;
	}

	/** Null, or why the command is not run. */
	private static function refuse( array $words ) {
		foreach ( $words as $word ) {
			if ( preg_match( '#^--(exec|require|ssh|http|path|user_pass|prompt|config|context|allow-root|admin_password|dbpass)(=|$)#', $word ) || '-' === $word || 0 === strpos( $word, '@' ) ) {
				return 'the option ' . explode( '=', $word )[0] . ' is not allowed';
			}
		}
		$plain = array_values( array_filter( $words, function ( $word ) {
			return '-' !== ( $word[0] ?? '' );
		} ) );
		$name  = strtolower( implode( ' ', array_slice( $plain, 0, 3 ) ) );
		if ( preg_match( '#^(eval|eval-file|shell|config|package|cli|server|help)\b|^(db|user)$|^db (?!(optimize|check|size|tables|prefix|repair)\b)|^user (application-password|session|reset-password|create|add-cap|set-role|add-role|import-csv|update|meta)\b|^(super-admin|scaffold|find|ability|mcp-adapter)\b|^site (create|delete|empty)\b|^core (config|install|download|multisite)|^option (?!(get|list|pluck)\b).*#', $name . ' ' ) ) {
			return '"' . trim( $name ) . '" is not allowed as a background job';
		}
		if ( preg_match( '#^(plugin|theme) (install|update|delete|uninstall)\b#', $name ) && ! WMC_Tool::enabled( 'dev', 'install' ) ) {
			return 'installing and deleting plugins and themes is switched off in the plugin settings';
		}
		if ( preg_match( '#^option (get|pluck|list)\b#', $name ) ) {
			return 'options can hold passwords; use wmc/get-option instead';
		}
		return null;
	}

	private static function folder() {
		$dir = trailingslashit( get_temp_dir() ) . 'wmc-jobs-' . substr( md5( ABSPATH . wp_salt() ), 0, 16 ) . '/';
		if ( ! is_dir( $dir ) ) {
			@mkdir( $dir, 0700, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		return is_dir( $dir ) && wp_is_writable( $dir ) ? $dir : '';
	}

	public static function start( array $input ) {
		$words = self::words( trim( $input['command'] ) );
		if ( null === $words ) {
			return WMC_Tool::error( 'wmc_bad_command', 'A quote is not closed. Nothing was started.' );
		}
		if ( $words && 'wp' === $words[0] ) {
			array_shift( $words );
		}
		if ( ! $words ) {
			return WMC_Tool::error( 'wmc_bad_command', 'The command is empty.' );
		}
		$reason = self::refuse( $words );
		if ( $reason ) {
			return WMC_Tool::error( 'wmc_command_refused', 'Not started: ' . $reason . '.' );
		}
		$wp = self::binary();
		if ( '' === $wp ) {
			return WMC_Tool::error( 'wmc_no_wp_cli', self::shell_works() ? 'WP-CLI was not found on this server.' : 'This server does not allow starting programs from PHP.', 'use the wmc/* tools instead, or ask the hosting company. A known path can be set in wp-config.php as WMC_WP_CLI_PATH.' );
		}
		$dir = self::folder();
		if ( '' === $dir ) {
			return WMC_Tool::error( 'wmc_no_folder', 'The server has no writable temporary folder. Nothing was started.' );
		}
		self::clean( $dir );

		$id   = gmdate( 'Ymd-His' ) . '-' . strtolower( wp_generate_password( 8, false ) );
		$job  = $dir . $id;
		$meta = array( 'job_id' => $id, 'command' => implode( ' ', $words ), 'started' => time(), 'user' => get_current_user_id() );
		file_put_contents( $job . '.json', wp_json_encode( $meta ) );
		$run = $wp . ' ' . implode( ' ', array_map( 'escapeshellarg', $words ) ) . ' --path=' . escapeshellarg( untrailingslashit( ABSPATH ) ) . ' --no-color';
		if ( function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() ) {
			$run .= ' --allow-root';
		}
		$script = $run . ' > ' . escapeshellarg( $job . '.out' ) . ' 2>&1; echo $? > ' . escapeshellarg( $job . '.exit' );
		$pid    = (int) shell_exec( 'nohup sh -c ' . escapeshellarg( $script ) . ' > /dev/null 2>&1 & echo $!' );
		if ( ! $pid ) {
			wp_delete_file( $job . '.json' );
			return WMC_Tool::error( 'wmc_not_started', 'The server did not start the command.' );
		}
		file_put_contents( $job . '.json', wp_json_encode( $meta + array( 'pid' => $pid ) ) );
		return array( 'job_id' => $id, 'command' => 'wp ' . $meta['command'], 'state' => 'running', 'next_step' => 'Ask wmc/get-wp-cli-job with this job_id.' );
	}

	private static function clean( $dir ) {
		foreach ( (array) glob( $dir . '*' ) as $file ) {
			if ( is_file( $file ) && filemtime( $file ) < time() - 7 * DAY_IN_SECONDS ) {
				wp_delete_file( $file );
			}
		}
	}

	private static function state( $dir, array $meta ) {
		$job   = $dir . $meta['job_id'];
		$ended = is_file( $job . '.exit' );
		$exit  = $ended ? trim( (string) file_get_contents( $job . '.exit' ) ) : null;
		$state = 'running';
		if ( $ended && '' !== $exit ) {
			$state = '0' === $exit ? 'done' : 'failed';
		} elseif ( ! empty( $meta['pid'] ) && function_exists( 'posix_kill' ) && ! posix_kill( (int) $meta['pid'], 0 ) ) {
			$state = 'stopped without a result';
		}
		return array(
			'job_id'    => $meta['job_id'],
			'command'   => 'wp ' . $meta['command'],
			'state'     => $state,
			'exit_code' => 'done' === $state || 'failed' === $state ? (int) $exit : null,
			'started'   => wp_date( 'Y-m-d H:i:s', $meta['started'] ),
			'seconds'   => ( $ended ? filemtime( $job . '.exit' ) : time() ) - $meta['started'],
		);
	}

	public static function get( array $input ) {
		$dir = self::folder();
		if ( empty( $input['job_id'] ) ) {
			$jobs = array();
			foreach ( array_slice( array_reverse( (array) glob( $dir . '*.json' ) ), 0, 20 ) as $file ) {
				$meta = json_decode( (string) file_get_contents( $file ), true );
				if ( is_array( $meta ) ) {
					$jobs[] = self::state( $dir, $meta );
				}
			}
			return array( 'jobs' => $jobs );
		}
		$file = $dir . $input['job_id'] . '.json';
		$meta = preg_match( '#^[\w-]+$#', $input['job_id'] ) && is_file( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null;
		if ( ! is_array( $meta ) ) {
			return WMC_Tool::error( 'wmc_not_found', 'There is no job ' . $input['job_id'] . '.', 'use wmc/get-wp-cli-job without job_id. Jobs are kept for 7 days.' );
		}
		$out  = $dir . $meta['job_id'] . '.out';
		$size = is_file( $out ) ? filesize( $out ) : 0;
		$max  = (int) ( $input['max_chars'] ?? 10000 );
		$text = $size ? (string) file_get_contents( $out, false, null, max( 0, $size - $max ) ) : '';
		return self::state( $dir, $meta ) + array( 'output_bytes' => $size, 'output' => WMC_Site::mask_text( wp_check_invalid_utf8( $text, true ) ), 'cut_at_start' => $size > $max );
	}
}

WMC_WP_CLI::init();
