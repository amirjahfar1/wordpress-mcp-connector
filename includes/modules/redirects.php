<?php
/**
 * Redirects and the list of addresses that were not found.
 *
 * The data stays in the options earlier versions used: wmc_redirects and wmc_404_log.
 * wmc/manage-redirects and wmc/get-404-logs work on the same lists.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Module_Redirects {

	const MAX_MISSING = 300;

	public static function info() {
		return array(
			'title'   => 'Redirects and missing pages',
			'icon'   => 'randomize',
			'colour' => 'indigo',
			'desc'    => 'Sends old addresses to new ones, and lists addresses visitors asked for that do not exist.',
			'default' => 1, // Both worked without a switch before 3.15.
			'note'    => defined( 'RANK_MATH_VERSION' ) ? 'Rank Math has its own redirects. Use one of the two for each address.' : '',
		);
	}

	public static function boot() {
		add_action( 'template_redirect', array( self::class, 'apply' ), 1 );
		add_action( 'template_redirect', array( self::class, 'note_missing' ), 99 );
		add_action( 'admin_post_wmc_redirect_add', array( self::class, 'handle_add' ) );
		add_action( 'admin_post_wmc_redirect_delete', array( self::class, 'handle_delete' ) );
		add_action( 'admin_post_wmc_missing_clear', array( self::class, 'handle_clear' ) );
	}

	// ------------------------------------------------------------------
	//  The list
	// ------------------------------------------------------------------

	public static function all() {
		$list = get_option( 'wmc_redirects', array() );
		return is_array( $list ) ? $list : array();
	}

	/** Path of an address on this site, starting with a slash; '' when it is on another one. */
	private static function path( $url ) {
		// parse_url() damages letters outside ASCII, so they go through it encoded.
		$url   = (string) preg_replace_callback(
			'#[^\x21-\x7e]+#',
			function ( $found ) {
				return rawurlencode( $found[0] );
			},
			trim( (string) $url )
		);
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) ) {
			return '';
		}
		if ( ! empty( $parts['host'] ) && 0 !== strcasecmp( $parts['host'], (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			return '';
		}
		return '/' . ltrim( $parts['path'] ?? '', '/' );
	}

	private static function same( $a, $b ) {
		return untrailingslashit( rawurldecode( $a ) ) === untrailingslashit( rawurldecode( $b ) );
	}

	/** The redirect for a path; "/old" and "/old/" are the same page. */
	private static function find( $path, array $list ) {
		foreach ( array( $path, untrailingslashit( $path ), trailingslashit( $path ) ) as $try ) {
			foreach ( array( $try, rawurldecode( $try ) ) as $key ) {
				if ( isset( $list[ $key ]['to'] ) ) {
					return $list[ $key ];
				}
			}
		}
		return null;
	}

	/** Returns the stored path or WP_Error. */
	public static function add( $from, $to, $type = 301 ) {
		// Stored readable: an address may be pasted as /caf%C3%A9 or typed as /café.
		$from = sanitize_text_field( rawurldecode( self::path( $from ) ) );
		$to   = trim( (string) $to );
		if ( '' === $from || '/' === $from ) {
			return new WP_Error( 'wmc_from', 'Give the old address as a path on this site, such as /old-page. The home page cannot be redirected.' );
		}
		if ( preg_match( '#^/(wp-admin|wp-login\.php|wp-json|wp-content|wp-includes)(/|$)#i', $from ) ) {
			return new WP_Error( 'wmc_from', 'Addresses of WordPress itself cannot be redirected.' );
		}
		if ( ! preg_match( '#^(https?://[^/\s]+|/(?!/))#i', $to ) || '' === esc_url_raw( $to ) ) {
			return new WP_Error( 'wmc_to', 'Give the new address as a path such as /new-page, or as a full address with https://.' );
		}
		$list = self::all();
		$next = self::path( $to );
		// Follow the chain, so visitors never go round in circles.
		for ( $step = 0; '' !== $next && $step < 20; $step++ ) {
			if ( self::same( $next, $from ) ) {
				return new WP_Error( 'wmc_loop', 'That would send visitors in a circle: ' . $from . ' would lead back to itself.' );
			}
			$hop = self::find( $next, $list );
			if ( ! $hop ) {
				break;
			}
			$next = self::path( $hop['to'] );
		}
		foreach ( array( untrailingslashit( $from ), trailingslashit( $from ) ) as $old ) {
			unset( $list[ $old ] );
		}
		$list[ $from ] = array(
			'to'    => esc_url_raw( $to ),
			'type'  => 302 === (int) $type ? 302 : 301,
			'added' => current_time( 'Y-m-d H:i:s' ),
		);
		update_option( 'wmc_redirects', $list );
		return $from;
	}

	public static function remove( $from ) {
		$list = self::all();
		$from = '/' . ltrim( trim( (string) $from ), '/' );
		$path = rawurldecode( self::path( $from ) );
		foreach ( array( $from, untrailingslashit( $from ), trailingslashit( $from ), $path, untrailingslashit( $path ), trailingslashit( $path ) ) as $key ) {
			if ( isset( $list[ $key ] ) ) {
				unset( $list[ $key ] );
				update_option( 'wmc_redirects', $list );
				return true;
			}
		}
		return new WP_Error( 'wmc_gone', 'There is no redirect for ' . $from . '.' );
	}

	/** Behind wmc/manage-redirects. */
	public static function tool( array $input ) {
		$action = $input['action'] ?? '';
		$from   = $input['from'] ?? '';
		if ( 'list' === $action ) {
			$list = self::all();
			return array( 'success' => true, 'count' => count( $list ), 'redirects' => $list ) + ( WMC_Modules::on( 'redirects' ) ? array() : array( 'warning' => 'The module "Redirects and missing pages" is switched off, so these do nothing now.' ) );
		}
		if ( '' === trim( (string) $from ) ) {
			return array( 'success' => false, 'message' => '"from" is required.' );
		}
		if ( 'add' === $action && ! WMC_Modules::on( 'redirects' ) ) {
			return array( 'success' => false, 'message' => 'The module "Redirects and missing pages" is switched off, so a redirect would do nothing. Ask the site owner to switch it on at ' . WMC_Admin::url( 'modules' ) );
		}
		$done = 'add' === $action ? self::add( $from, $input['to'] ?? '', $input['type'] ?? 301 ) : self::remove( $from );
		if ( is_wp_error( $done ) ) {
			return array( 'success' => false, 'message' => $done->get_error_message() );
		}
		return array( 'success' => true, 'message' => 'add' === $action ? 'Redirect added: ' . $done . ' → ' . $input['to'] : 'Redirect deleted: ' . $from, 'total' => count( self::all() ) );
	}

	// ------------------------------------------------------------------
	//  Visitors
	// ------------------------------------------------------------------

	private static function request_path() {
		return self::path( strtok( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), '?' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	}

	public static function apply() {
		$list = self::all();
		$path = $list ? self::request_path() : '';
		$hit  = '' !== $path ? self::find( $path, $list ) : null;
		// Older versions stored entries unchecked, so one that leads to itself is ignored here.
		if ( $hit && ! self::same( self::path( $hit['to'] ), $path ) ) {
			wp_redirect( $hit['to'], (int) ( $hit['type'] ?? 301 ), 'MCP Connector' ); // phpcs:ignore WordPress.Security.SafeRedirect -- other sites are allowed on purpose.
			exit;
		}
	}

	/** One entry per address with a count, so robots cannot push real mistakes off the list. */
	public static function note_missing() {
		if ( ! is_404() ) {
			return;
		}
		$url = mb_substr( sanitize_text_field( rawurldecode( self::request_path() ) ), 0, 300 );
		// Break-in attempts and files browsers ask for by themselves.
		if ( '' === $url || preg_match( '#\.(php\d?|env|git|asp|aspx|jsp|cgi|sql|bak|zip|gz|map|ini|log|ya?ml)\b|/\.|^/(wp-admin|wp-includes|apple-touch-icon|browserconfig|favicon)#i', $url ) ) {
			return;
		}
		$list = self::missing();
		$row  = $list[ $url ] ?? array( 'url' => $url, 'hits' => 0, 'ref' => '' );
		if ( $row['hits'] && ( $row['stamp'] ?? 0 ) > time() - 10 ) {
			return; // Do not write for every request of a flood.
		}
		$ref = esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ?? '' ) );
		unset( $list[ $url ] );
		$list[ $url ] = array(
			'url'   => $url,
			'hits'  => $row['hits'] + 1,
			'ref'   => $ref ? mb_substr( $ref, 0, 300 ) : $row['ref'],
			'time'  => current_time( 'Y-m-d H:i:s' ),
			'stamp' => time(),
		);
		update_option( 'wmc_404_log', array_slice( $list, -self::MAX_MISSING, null, true ), false );
	}

	/** address => row, oldest first. Reads the format of older versions too (one row per request, with the visitor's IP). */
	public static function missing() {
		$list = array();
		$log  = get_option( 'wmc_404_log', array() );
		foreach ( is_array( $log ) ? $log : array() as $row ) {
			if ( empty( $row['url'] ) || ! is_string( $row['url'] ) ) {
				continue;
			}
			$url  = isset( $row['hits'] ) ? $row['url'] : rawurldecode( (string) strtok( $row['url'], '?' ) );
			$hits = ( $list[ $url ]['hits'] ?? 0 ) + ( $row['hits'] ?? 1 );
			unset( $list[ $url ] );
			$list[ $url ] = array( 'url' => $url, 'hits' => $hits, 'ref' => (string) ( $row['ref'] ?? '' ), 'time' => (string) ( $row['time'] ?? '' ), 'stamp' => (int) ( $row['stamp'] ?? 0 ) );
		}
		return $list;
	}

	// ------------------------------------------------------------------
	//  Page
	// ------------------------------------------------------------------

	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Permission denied.', 403 );
		}
		check_admin_referer( $action );
	}

	public static function handle_add() {
		self::guard( 'wmc_redirect_add' );
		$done = self::add( wp_unslash( $_POST['from'] ?? '' ), wp_unslash( $_POST['to'] ?? '' ), (int) ( $_POST['type'] ?? 301 ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		WMC_Modules::done( 'redirects', is_wp_error( $done ) ? $done->get_error_message() : 'Redirect added for ' . $done . '.', is_wp_error( $done ) );
	}

	public static function handle_delete() {
		self::guard( 'wmc_redirect_delete' );
		$done = self::remove( wp_unslash( $_POST['from'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		WMC_Modules::done( 'redirects', is_wp_error( $done ) ? $done->get_error_message() : 'Redirect deleted.', is_wp_error( $done ) );
	}

	public static function handle_clear() {
		self::guard( 'wmc_missing_clear' );
		update_option( 'wmc_404_log', array(), false );
		WMC_Modules::done( 'redirects', 'The list is empty now.' );
	}

	public static function panel() {
		$post    = admin_url( 'admin-post.php' );
		$list    = array_reverse( self::all(), true );
		$missing = self::missing();
		uasort(
			$missing,
			function ( $a, $b ) {
				return $b['hits'] - $a['hits'];
			}
		);
		$from = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		?>
		<section class="wmc-panel">
			<h2>Redirects</h2>
			<form class="wmc-row wmc-bottom" method="post" action="<?php echo esc_url( $post ); ?>">
				<?php WMC_Modules::form( 'redirects', 'wmc_redirect_add' ); ?>
				<label>Old address<input type="text" name="from" required placeholder="/old-page" value="<?php echo esc_attr( $from ); ?>"></label>
				<label>New address<input type="text" name="to" required placeholder="/new-page"<?php echo $from ? ' autofocus' : ''; ?>></label>
				<label>Kind<select name="type"><option value="301">Permanent (301)</option><option value="302">For now (302)</option></select></label>
				<button class="button button-primary">Add redirect</button>
			</form>
			<?php if ( $list ) : ?>
			<table class="wmc-table">
				<thead><tr><th>Old address</th><th>New address</th><th>Kind</th><th><span class="screen-reader-text">Delete</span></th></tr></thead>
				<tbody>
				<?php foreach ( array_slice( $list, 0, 500, true ) as $old => $row ) : ?>
					<tr>
						<td><?php echo esc_html( $old ); ?></td>
						<td data-label="New address"><?php echo esc_html( $row['to'] ?? '' ); ?></td>
						<td data-label="Kind"><?php echo (int) ( $row['type'] ?? 301 ); ?></td>
						<td><form method="post" action="<?php echo esc_url( $post ); ?>" data-wmc-confirm="Delete this redirect?" data-wmc-text="<?php echo esc_attr( $old . ' will no longer lead anywhere.' ); ?>"><?php WMC_Modules::form( 'redirects', 'wmc_redirect_delete' ); ?><input type="hidden" name="from" value="<?php echo esc_attr( $old ); ?>"><button class="button-link wmc-danger">Delete</button></form></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php else : ?>
				<p>No redirects yet.</p>
			<?php endif; ?>
		</section>
		<section class="wmc-panel">
			<h2>Missing pages</h2>
			<?php if ( $missing ) : ?>
			<p>Visitors asked for these, but they do not exist. Send the ones that matter somewhere useful.</p>
			<table class="wmc-table">
				<thead><tr><th>Address</th><th>Requests</th><th>Last</th><th>Linked from</th><th><span class="screen-reader-text">Redirect</span></th></tr></thead>
				<tbody>
				<?php foreach ( array_slice( $missing, 0, 100 ) as $row ) : ?>
					<tr>
						<td><?php echo esc_html( $row['url'] ); ?></td>
						<td data-label="Requests"><?php echo (int) $row['hits']; ?></td>
						<td data-label="Last"><?php echo esc_html( $row['time'] ); ?></td>
						<td data-label="Linked from"><?php echo esc_html( $row['ref'] ? $row['ref'] : 'Unknown' ); ?></td>
						<td><a href="<?php echo esc_url( WMC_Admin::url( 'modules', array( 'module' => 'redirects', 'from' => $row['url'] ) ) ); ?>">Redirect</a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<form method="post" action="<?php echo esc_url( $post ); ?>" data-wmc-confirm="Empty this list?" data-wmc-text="New requests will be listed again." data-wmc-yes="Empty list"><?php WMC_Modules::form( 'redirects', 'wmc_missing_clear' ); ?><button class="button">Empty list</button></form>
			<?php else : ?>
				<p>Nothing so far. Addresses that lead nowhere appear here when somebody asks for them.</p>
			<?php endif; ?>
		</section>
		<?php
	}
}
