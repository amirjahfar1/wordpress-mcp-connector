<?php
/**
 * The plugin's page in wp-admin: Dashboard, Connection, Tools, Modules, Activity.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Admin {

	const TABS = array(
		'dashboard'  => array( 'Dashboard', 'dashboard' ),
		'connection' => array( 'Connection', 'admin-links' ),
		'tools'      => array( 'Tools', 'admin-tools' ),
		'modules'    => array( 'Modules', 'screenoptions' ),
		'activity'   => array( 'Activity', 'backup' ),
	);

	const GROUPS = array(
		'content'   => array( 'Content', '📝' ),
		'design'    => array( 'Design', '🎨' ),
		'seo'       => array( 'SEO', '🔍' ),
		'store'     => array( 'Store', '🛒' ),
		'site'      => array( 'Site', '⚙️' ),
		'developer' => array( 'Developer', '⚠️' ),
	);

	/** Settings section => group and heading. Sections about the same thing share a heading. */
	const PLACES = array(
		'posts'          => array( 'content', 'Posts, pages and other content' ),
		'pages'          => array( 'content', 'Posts, pages and other content' ),
		'wp_content'     => array( 'content', 'Posts, pages and other content' ),
		'post_meta'      => array( 'content', 'Custom fields' ),
		'categories'     => array( 'content', 'Categories, tags and other terms' ),
		'wp_terms'       => array( 'content', 'Categories, tags and other terms' ),
		'media'          => array( 'content', 'Media' ),
		'wp_media'       => array( 'content', 'Media' ),
		'comments'       => array( 'content', 'Comments' ),
		'wp_search'      => array( 'content', 'Search' ),
		'theme'          => array( 'design', 'Active theme' ),
		'elementor'      => array( 'design', 'Elementor' ),
		'wpbakery'       => array( 'design', 'WPBakery' ),
		'themes'         => array( 'design', 'Themes' ),
		'menus'          => array( 'design', 'Menus' ),
		'wp_menus'       => array( 'design', 'Menus' ),
		'widgets'        => array( 'design', 'Widgets' ),
		'seo'            => array( 'seo', 'Titles, descriptions and reports' ),
		'seo_adv'        => array( 'seo', 'Titles, descriptions and reports' ),
		'seo_settings'   => array( 'seo', 'SEO plugin' ),
		'rankmath'       => array( 'seo', 'SEO plugin' ),
		'yoast'          => array( 'seo', 'SEO plugin' ),
		'permalinks'     => array( 'seo', 'Permalinks' ),
		'woocommerce'    => array( 'store', 'WooCommerce' ),
		'woo_manage'     => array( 'store', 'WooCommerce' ),
		'import'         => array( 'store', 'Product import' ),
		'settings'       => array( 'site', 'Settings' ),
		'wp_settings'    => array( 'site', 'Settings' ),
		'users'          => array( 'site', 'Users and roles' ),
		'wp_users'       => array( 'site', 'Users and roles' ),
		'roles'          => array( 'site', 'Users and roles' ),
		'plugins'        => array( 'site', 'Plugins' ),
		'security'       => array( 'site', 'Security and backups' ),
		'wp_security'    => array( 'site', 'Security and backups' ),
		'system'         => array( 'site', 'Health and speed' ),
		'wp_performance' => array( 'site', 'Health and speed' ),
		'history'        => array( 'site', 'Activity and undo' ),
		'dev'            => array( 'developer', 'Code, files and installs' ),
		'wp_files'       => array( 'developer', 'Code, files and installs' ),
		'wp_database'    => array( 'developer', 'Database' ),
		'wp_cli_jobs'    => array( 'developer', 'WP-CLI in the background' ),
		'wp_rest'        => array( 'developer', 'REST API' ),
		'server'         => array( 'developer', 'Server' ),
	);

	public static function init() {
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'wp_ajax_wmc_changes', array( self::class, 'ajax_changes' ) );
		add_action( 'wp_ajax_wmc_undo', array( self::class, 'ajax_undo' ) );
	}

	public static function url( $tab, array $args = array() ) {
		return add_query_arg( array_map( 'rawurlencode', $args ), admin_url( 'admin.php?page=wmc-settings&tab=' . $tab ) );
	}

	private static function tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		return isset( self::TABS[ $tab ] ) ? $tab : 'dashboard';
	}

	public static function assets( $hook ) {
		if ( 'toplevel_page_wmc-settings' !== $hook ) {
			return;
		}
		$base = WMC_PLUGIN_URL . 'includes/admin/';
		wp_enqueue_style( 'wmc-admin', $base . 'admin.css', array( 'dashicons' ), WMC_VERSION );
		wp_enqueue_script( 'wmc-admin', $base . 'admin.js', array(), WMC_VERSION, true );
		wp_add_inline_script(
			'wmc-admin',
			'window.wmcAdmin = ' . wp_json_encode(
				array(
					'ajax'      => admin_url( 'admin-ajax.php' ),
					'nonce'     => wp_create_nonce( 'wmc_admin' ),
					'mcp'       => WMC_Connections::url(),
					'slug'      => WMC_Connections::slug(),
					'check'     => rest_url( 'wmc/v1/connection-check' ),
					'discovery' => WMC_OAuth::enabled() ? rest_url( 'wmc/v1/oauth/resource' ) : '',
				),
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES
			) . ';',
			'before'
		);
	}

	public static function render() {
		$tab = self::tab();
		?>
		<div class="wrap wmc">
			<header class="wmc-header">
				<div class="wmc-brand">
					<div class="wmc-logo"><span class="dashicons dashicons-admin-tools" aria-hidden="true"></span></div>
					<div>
						<h1>WordPress MCP Connector</h1>
						<span class="wmc-version">v<?php echo esc_html( WMC_VERSION ); ?></span>
					</div>
				</div>
				<div class="wmc-row">
					<a class="wmc-ghost" href="https://github.com/amirjahfar1/wordpress-mcp-connector" target="_blank" rel="noopener"><span class="dashicons dashicons-book" aria-hidden="true"></span>Guide</a>
					<?php if ( current_user_can( 'update_plugins' ) ) : ?>
						<a class="wmc-ghost" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wmc_check_update' ), 'wmc_check_update' ) ); ?>"><span class="dashicons dashicons-update" aria-hidden="true"></span>Check for updates</a>
					<?php endif; ?>
				</div>
			</header>
			<nav class="wmc-tabs" aria-label="MCP Connector">
				<?php foreach ( self::TABS as $id => $tab_info ) : ?>
					<a href="<?php echo esc_url( self::url( $id ) ); ?>"<?php echo $id === $tab ? ' aria-current="page"' : ''; ?>><span class="dashicons dashicons-<?php echo esc_attr( $tab_info[1] ); ?>" aria-hidden="true"></span><?php echo esc_html( $tab_info[0] ); ?></a>
				<?php endforeach; ?>
			</nav>
			<hr class="wp-header-end">
			<?php
			settings_errors( 'general' ); // "Settings saved."
			call_user_func( array( self::class, 'tab_' . $tab ) );
			?>
			<dialog class="wmc-dialog" id="wmc-dialog" aria-labelledby="wmc-dialog-title">
				<h2 id="wmc-dialog-title"></h2>
				<div id="wmc-dialog-text"></div>
				<div class="wmc-row">
					<button type="button" class="button button-primary" id="wmc-dialog-yes"></button>
					<button type="button" class="button" id="wmc-dialog-no">Cancel</button>
				</div>
			</dialog>
			<div class="screen-reader-text" id="wmc-live" role="status"></div>
		</div>
		<?php
	}

	/** One of the number boxes at the top of a tab. */
	private static function stat( $icon, $colour, $number, $label, $id = '', $url = '' ) {
		printf(
			'<%1$s class="wmc-stat"%2$s><span class="wmc-stat-icon wmc-%3$s"><span class="dashicons dashicons-%4$s" aria-hidden="true"></span></span><span><strong%5$s>%6$s</strong><small>%7$s</small></span></%1$s>',
			$url ? 'a' : 'div',
			$url ? ' href="' . esc_url( $url ) . '"' : '',
			esc_attr( $colour ),
			esc_attr( $icon ),
			$id ? ' id="' . esc_attr( $id ) . '"' : '',
			esc_html( $number ),
			esc_html( $label )
		);
	}

	private static function ago( $time ) {
		return $time ? human_time_diff( $time ) . ' ago' : 'Never';
	}

	// ------------------------------------------------------------------
	//  Dashboard
	// ------------------------------------------------------------------

	private static function tab_dashboard() {
		global $wpdb;
		$connections = WMC_Connections::all();
		$since       = gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS );
		$calls       = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS total, SUM(status = %s) AS failed, SUM(changes) AS changes, MAX(created_gmt) AS latest FROM ' . WMC_Log::table() . " WHERE kind = 'call' AND created_gmt >= %s", 'error', $since ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		list( $total, $on ) = self::count_tools( self::groups() );
		$changes = WMC_Activity::list_changes( array( 'per_page' => 6 ) );

		if ( ! $connections ) :
			?>
			<section class="wmc-panel wmc-start">
				<h2>Connect your first AI app</h2>
				<p>Claude, Claude Code, Cursor or another app can then work on this site for you.</p>
				<p><a class="button button-primary" href="<?php echo esc_url( self::url( 'connection' ) ); ?>">Connect an app</a></p>
			</section>
		<?php endif; ?>

		<div class="wmc-stats">
			<?php
			self::stat( 'admin-links', 'indigo', count( $connections ), 'Connected apps', '', self::url( 'connection' ) );
			self::stat( 'yes', 'green', $on, 'of ' . $total . ' tools enabled', '', self::url( 'tools' ) );
			self::stat( 'chart-bar', 'amber', number_format_i18n( (int) $calls->total ), 'Calls in 7 days', '', self::url( 'activity' ) );
			self::stat( 'warning', 'red', number_format_i18n( (int) $calls->failed ), 'Failed', '', self::url( 'activity', array( 'status' => 'error' ) ) );
			?>
		</div>

		<section class="wmc-panel">
			<h2>Latest changes</h2>
			<?php if ( $calls->latest ) : ?><p class="wmc-soft">Last call: <?php echo esc_html( self::ago( strtotime( $calls->latest . ' UTC' ) ) ); ?></p><?php endif; ?>
			<?php if ( ! $changes['changes'] ) : ?>
				<p>Nothing has been changed by an AI app in the last 30 days. Changes appear here and can be undone.</p>
			<?php else : ?>
				<table class="wmc-table">
					<thead><tr><th>What</th><th>Change</th><th>When</th><th><span class="screen-reader-text">Details</span></th></tr></thead>
					<tbody>
					<?php foreach ( $changes['changes'] as $change ) : ?>
						<tr>
							<td><?php echo esc_html( $change['object'] ); ?></td>
							<td data-label="Change"><?php echo esc_html( ucfirst( $change['action'] ) . ( 'already undone' === $change['undo'] ? ', undone' : '' ) ); ?></td>
							<td data-label="When"><?php echo esc_html( $change['time'] ); ?></td>
							<td><button type="button" class="button-link" data-wmc-changes="<?php echo esc_attr( $change['call_id'] ); ?>">Details</button></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</section>

		<section class="wmc-panel">
			<h2>Updates and support</h2>
			<?php do_action( 'wmc_settings_notices' ); ?>
			<p class="wmc-row">
				<a href="<?php echo esc_url( wp_nonce_url( rest_url( 'wmc/v1/diagnose' ), 'wp_rest' ) ); ?>" target="_blank" rel="noopener">Technical details for support</a>
			</p>
		</section>
		<?php
	}

	// ------------------------------------------------------------------
	//  Connection
	// ------------------------------------------------------------------

	private static function tab_connection() {
		$signin_problem = WMC_OAuth::unavailable();
		$signin_on      = WMC_OAuth::enabled();
		$local          = WMC_Connections::is_local();
		$me             = get_current_user_id();
		$admins         = array_filter(
			get_users( array( 'capability' => 'manage_options', 'number' => 100, 'fields' => array( 'ID', 'user_login', 'display_name' ) ) ),
			function ( $user ) {
				return current_user_can( 'create_app_password', $user->ID );
			}
		);
		$apps           = array(
			'desktop' => array( 'Claude Desktop, local', 'And other apps, with Node.js' ),
			'claude'  => array( 'Claude', 'Website, desktop and phone' ),
			'code'    => array( 'Claude Code', 'One command' ),
			'cursor'  => array( 'Cursor', 'Config file' ),
			'vscode'  => array( 'VS Code', 'Config file' ),
		);
		?>
		<?php $list = WMC_Connections::all(); ?>
		<section class="wmc-connect">
			<div class="wmc-connect-head">
				<div><h2>Connect an app to your site</h2><p>Every app gets its own connection. Set it up once and it keeps working.</p></div>
				<span class="wmc-pill"><i></i><?php echo esc_html( sprintf( 1 === count( $list ) ? '%d app connected' : '%d apps connected', count( $list ) ) ); ?></span>
			</div>
			<ol class="wmc-steps" aria-label="Steps"><li>Choose your app</li><li>Create the connection</li><li>Add it to the app</li></ol>
			<div class="wmc-connect-body">
			<fieldset class="wmc-apps">
				<legend>Which app do you use?</legend>
				<?php foreach ( $apps as $id => $app ) : ?>
					<label><input type="radio" name="wmc-app" value="<?php echo esc_attr( $id ); ?>"<?php checked( 'desktop', $id ); ?>><span><strong><?php echo esc_html( $app[0] ); ?></strong><small><?php echo esc_html( $app[1] ); ?></small></span></label>
				<?php endforeach; ?>
			</fieldset>

			<div class="wmc-how" data-app="claude" hidden>
				<?php if ( $local ) : ?>
					<p class="wmc-note">Claude's servers cannot reach a site that only runs on this computer. Choose Claude Code or Claude Desktop, local.</p>
				<?php elseif ( $signin_problem ) : ?>
					<p class="wmc-note"><?php echo esc_html( $signin_problem ); ?></p>
				<?php elseif ( ! $signin_on ) : ?>
					<p>Claude connects by signing in to this site. You approve it once, and no password is copied.</p>
					<p><button type="button" class="button button-primary" data-wmc-signin="1">Allow sign-in</button></p>
				<?php else : ?>
					<ol>
						<li>Copy this address.<?php self::copy_field( WMC_Connections::url(), 'Site address' ); ?></li>
						<li>In Claude, open <a href="https://claude.ai/customize/connectors" target="_blank" rel="noopener">Customize &gt; Connectors</a>, press the plus and choose <strong>Add custom connector</strong>. On a Team or Enterprise plan an owner does this under Organization settings.</li>
						<li>Paste the address, press <strong>Connect</strong>, sign in here and press <strong>Allow</strong>.</li>
					</ol>
					<p class="wmc-soft">Any app with MCP sign-in works with the same address. In Claude Code: <code>claude mcp add --transport http <?php echo esc_html( WMC_Connections::slug() . ' ' . WMC_Connections::url() ); ?></code>, then <code>/mcp</code>.</p>
					<p><button type="button" class="button-link wmc-danger" data-wmc-signin="0">Switch sign-in off</button></p>
				<?php endif; ?>
			</div>

			<form class="wmc-how" data-app="code cursor vscode desktop" id="wmc-create" hidden>
				<div class="wmc-row wmc-bottom">
					<label>Name<input type="text" name="name" maxlength="60" placeholder="Office laptop" required></label>
					<label>Works as
						<select name="user_id">
							<?php foreach ( $admins as $user ) : ?>
								<option value="<?php echo (int) $user->ID; ?>"<?php selected( (int) $user->ID, $me ); ?>><?php echo esc_html( $user->display_name . ' (' . $user->user_login . ')' ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<button type="submit" class="button button-primary">Create connection</button>
				</div>
				<p class="wmc-soft">Give every computer and app its own connection. You can then remove one without disconnecting the others.</p>
			</form>

			<div class="wmc-result" id="wmc-result" hidden>
				<h3>Now add it to your app</h3>
				<p id="wmc-steps"></p>
				<div class="wmc-copy"><pre id="wmc-snippet" tabindex="0"></pre><button type="button" class="button" data-wmc-copy="#wmc-snippet">Copy</button></div>
				<p class="wmc-note">This contains your password and is shown only once. Do not share it.</p>
				<p id="wmc-test" class="wmc-state" role="status"></p>
			</div>
			</div>
		</section>

		<section class="wmc-panel">
			<h2>Connected apps</h2>
			<p id="wmc-none"<?php echo $list ? ' hidden' : ''; ?>>No app is connected yet.</p>
			<?php if ( $list ) : ?>
			<table class="wmc-table">
				<thead><tr><th>Name</th><th>Signs in with</th><th>Works as</th><th>Created</th><th>Last used</th><th><span class="screen-reader-text">Remove</span></th></tr></thead>
				<tbody>
				<?php foreach ( $list as $item ) : ?>
					<tr>
						<td><strong><?php echo esc_html( $item['name'] ); ?></strong></td>
						<td data-label="Signs in with"><?php echo 'signin' === $item['type'] ? 'Sign-in' : 'Password'; ?></td>
						<td data-label="Works as"><?php echo esc_html( $item['user'] ); ?></td>
						<td data-label="Created"><?php echo esc_html( wp_date( get_option( 'date_format' ), $item['created'] ) ); ?></td>
						<td data-label="Last used"><?php echo esc_html( self::ago( $item['used'] ) ); ?></td>
						<td><button type="button" class="button-link wmc-danger" data-wmc-remove="<?php echo esc_attr( wp_json_encode( array( 'type' => $item['type'], 'id' => $item['id'], 'user_id' => $item['user_id'], 'name' => $item['name'] ) ) ); ?>">Disconnect<span class="screen-reader-text"> <?php echo esc_html( $item['name'] ); ?></span></button></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php endif; ?>
		</section>

		<section class="wmc-panel">
			<h2>Is this site ready?</h2>
			<ul class="wmc-checks" id="wmc-checks">
				<?php foreach ( WMC_Connections::checks() as $check ) : ?>
					<li class="wmc-<?php echo esc_attr( $check['state'] ); ?>"><strong><?php echo esc_html( $check['label'] ); ?></strong> <span><?php echo esc_html( $check['text'] ); ?></span></li>
				<?php endforeach; ?>
			</ul>
			<p><button type="button" class="button" id="wmc-run-checks">Test the connection</button></p>
		</section>
		<?php
	}

	private static function copy_field( $value, $label ) {
		$id = 'wmc-f-' . substr( md5( $label ), 0, 6 );
		echo '<div class="wmc-copy"><pre id="' . esc_attr( $id ) . '" tabindex="0" aria-label="' . esc_attr( $label ) . '">' . esc_html( $value ) . '</pre><button type="button" class="button" data-wmc-copy="#' . esc_attr( $id ) . '">Copy</button></div>';
	}

	// ------------------------------------------------------------------
	//  Tools
	// ------------------------------------------------------------------

	/** group => heading => array( icon, rows ) */
	private static function groups() {
		if ( function_exists( 'wp_get_abilities' ) ) {
			wp_get_abilities(); // Core registers abilities on first use, and the switches list their names.
		}
		$tools    = WMC_Tool::tools_by_switch();
		$groups   = array_fill_keys( array_keys( self::GROUPS ), array() );
		$sections = WMC_Settings::get_sections();
		$order    = array_flip( array_keys( self::PLACES ) );
		usort(
			$sections,
			function ( $a, $b ) use ( $order ) {
				return ( $order[ $a['id'] ] ?? 99 ) - ( $order[ $b['id'] ] ?? 99 );
			}
		);
		foreach ( $sections as $section ) {
			$place = self::PLACES[ $section['id'] ] ?? array( $section['group'] ?? 'site', $section['title'] );
			foreach ( $section['abilities'] as $row ) {
				$row['on']    = WMC_Settings::is_ability_enabled( $row['key'][0], $row['key'][1] );
				$row['tools'] = $tools[ implode( '.', $row['key'] ) ] ?? array();

				$groups[ $place[0] ][ $place[1] ][] = $row;
			}
		}
		return array_filter( $groups );
	}

	/** Returns array( all, enabled ). */
	private static function count_tools( array $groups ) {
		$total = 0;
		$on    = 0;
		foreach ( $groups as $headings ) {
			foreach ( $headings as $rows ) {
				foreach ( $rows as $row ) {
					$total += count( $row['tools'] );
					$on    += $row['on'] ? count( $row['tools'] ) : 0;
				}
			}
		}
		return array( $total, $on );
	}

	/** "wmc/get-posts · create-post": the prefix is only repeated when it changes. */
	private static function tool_names( array $names ) {
		$out  = array();
		$last = '';
		foreach ( $names as $name ) {
			list( $prefix, $short ) = explode( '/', $name, 2 );
			$out[] = $prefix === $last ? $short : $name;
			$last  = $prefix;
		}
		return implode( ' · ', $out );
	}

	private static function tab_tools() {
		$groups = self::groups();
		$badges = array(
			'read'     => 'READ-ONLY',
			'write'    => 'WRITE',
			'moderate' => 'MODERATE',
			'danger'   => 'DESTRUCTIVE',
		);
		list( $total, $on ) = self::count_tools( $groups );
		?>
		<div class="wmc-stats">
			<?php
			self::stat( 'admin-tools', 'indigo', $total, 'Total tools' );
			self::stat( 'yes', 'green', $on, 'Enabled', 'wmc-stat-on' );
			self::stat( 'no-alt', 'red', $total - $on, 'Disabled', 'wmc-stat-off' );
			self::stat( 'category', 'amber', count( $groups ), 'Groups' );
			?>
		</div>

		<form method="post" action="options.php" id="wmc-tools">
			<?php settings_fields( 'wmc_settings' ); ?>
			<input type="hidden" name="wmc_abilities_config[_schema]" value="2">

			<div class="wmc-presets" role="group" aria-label="Ready-made choices">
				<button type="button" data-wmc-preset="read"><strong>Only read</strong><small>Look at everything, change nothing</small></button>
				<button type="button" data-wmc-preset="everyday"><strong>Everyday work</strong><small>Content, design, SEO, store. Recommended</small></button>
				<button type="button" data-wmc-preset="full"><strong>Full control</strong><small>Also code, files, database and installs</small></button>
			</div>

			<div class="wmc-toolbar">
				<label class="screen-reader-text" for="wmc-search">Search tools</label>
				<input type="search" id="wmc-search" placeholder="Search tools, such as menu or refund">
				<div class="wmc-row">
					<button type="button" class="wmc-ghost" data-wmc-all="1">Enable all</button>
					<button type="button" class="wmc-ghost" data-wmc-all="0">Disable all</button>
					<button type="submit" class="button button-primary">Save changes</button>
				</div>
			</div>

			<?php
			$first = true;
			foreach ( $groups as $group => $headings ) :
				$title = self::GROUPS[ $group ][0];
				?>
				<section class="wmc-group" data-group="<?php echo esc_attr( $group ); ?>">
					<div class="wmc-group-head">
						<h2><button type="button" class="wmc-fold" aria-expanded="<?php echo $first ? 'true' : 'false'; ?>" aria-controls="wmc-g-<?php echo esc_attr( $group ); ?>"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span><span class="wmc-emoji" aria-hidden="true"><?php echo esc_html( self::GROUPS[ $group ][1] ); ?></span><?php echo esc_html( $title ); ?></button> <span class="wmc-count"></span></h2>
						<div class="wmc-row">
							<button type="button" class="wmc-mini" data-wmc-set="1">Enable all<span class="screen-reader-text"> in <?php echo esc_html( $title ); ?></span></button>
							<button type="button" class="wmc-mini" data-wmc-set="0">Disable all<span class="screen-reader-text"> in <?php echo esc_html( $title ); ?></span></button>
						</div>
					</div>
					<div class="wmc-group-body" id="wmc-g-<?php echo esc_attr( $group ); ?>"<?php echo $first ? '' : ' hidden'; ?>>
					<?php foreach ( $headings as $heading => $rows ) : ?>
						<div class="wmc-block">
							<div class="wmc-block-head">
								<h3><?php echo esc_html( $heading ); ?> <span class="wmc-count"></span></h3>
								<?php if ( count( $rows ) > 1 ) : ?>
								<div class="wmc-links">
									<button type="button" data-wmc-set="1">All<span class="screen-reader-text"> on: <?php echo esc_html( $heading ); ?></span></button>
									<button type="button" data-wmc-set="0">None<span class="screen-reader-text"> on: <?php echo esc_html( $heading ); ?></span></button>
								</div>
								<?php endif; ?>
							</div>
							<ul class="wmc-cards">
							<?php
							foreach ( $rows as $row ) :
								$name  = 'wmc_abilities_config[' . $row['key'][0] . '][' . $row['key'][1] . ']';
								$id    = 'wmc_' . $row['key'][0] . '_' . $row['key'][1];
								$names = $row['tools'] ? self::tool_names( $row['tools'] ) : $row['slug'];
								?>
								<li class="wmc-card" data-badge="<?php echo esc_attr( $row['badge'] ); ?>" data-default="<?php echo (int) ( $row['default'] ?? 1 ); ?>" data-tools="<?php echo count( $row['tools'] ); ?>">
									<div class="wmc-card-top">
										<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="0">
										<input type="checkbox" class="wmc-switch" role="switch" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="1" aria-describedby="<?php echo esc_attr( $id ); ?>_d"<?php checked( $row['on'] ); ?>>
										<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $row['label'] ); ?></label>
										<span class="wmc-badge wmc-badge-<?php echo esc_attr( $row['badge'] ); ?>"><?php echo esc_html( $badges[ $row['badge'] ] ?? 'WRITE' ); ?></span>
									</div>
									<p id="<?php echo esc_attr( $id ); ?>_d"><?php echo esc_html( $row['desc'] ); ?></p>
									<?php if ( '' !== $names ) : ?>
										<code title="<?php echo esc_attr( $names ); ?>"><?php echo esc_html( $names ); ?></code>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
							</ul>
						</div>
					<?php endforeach; ?>
					</div>
				</section>
				<?php
				$first = false;
			endforeach;
			?>
			<p class="wmc-panel" id="wmc-nothing" hidden>No tool matches. Try another word.</p>

			<div class="wmc-save" id="wmc-save" hidden>
				<span id="wmc-unsaved" role="status"></span>
				<button type="submit" class="button button-primary">Save changes</button>
			</div>
		</form>
		<?php
	}

	// ------------------------------------------------------------------
	//  Modules
	// ------------------------------------------------------------------

	private static function tab_modules() {
		WMC_Modules::render();
	}

	// ------------------------------------------------------------------
	//  Activity
	// ------------------------------------------------------------------

	private static function tab_activity() {
		// phpcs:disable WordPress.Security.NonceVerification -- only filters a list.
		$status = isset( $_GET['status'] ) && 'error' === $_GET['status'] ? 'error' : 'all';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$page   = max( 1, (int) ( $_GET['paged'] ?? 1 ) );
		// phpcs:enable
		$list = WMC_Activity::get_activity( array( 'status' => $status, 'search' => $search, 'page' => $page, 'per_page' => 30 ) );
		$kind = array( 'connect' => 'Connected', 'refused' => 'Refused' );
		?>
		<section class="wmc-panel">
			<h2>What AI apps did here</h2>
			<form class="wmc-row" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="wmc-settings"><input type="hidden" name="tab" value="activity">
				<label class="screen-reader-text" for="wmc-s">Search activity</label>
				<input type="search" id="wmc-s" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="Tool, app or error">
				<label class="screen-reader-text" for="wmc-status">Show</label>
				<select id="wmc-status" name="status"><option value="all">Everything</option><option value="error"<?php selected( $status, 'error' ); ?>>Only failures</option></select>
				<button class="button">Show</button>
			</form>
			<?php if ( ! $list['calls'] ) : ?>
				<p><?php echo '' !== $search || 'error' === $status ? 'Nothing matches.' : 'No calls yet. They appear here as soon as an app uses a tool, and are kept for 30 days.'; ?></p>
			<?php else : ?>
				<table class="wmc-table">
					<thead><tr><th>When</th><th>What</th><th>App</th><th>Account</th><th>Result</th><th><span class="screen-reader-text">Details</span></th></tr></thead>
					<tbody>
					<?php
					foreach ( $list['calls'] as $call ) :
						$failed = 'error' === $call['status'];
						?>
						<tr>
							<td><?php echo esc_html( $call['time'] ); ?></td>
							<td data-label="What"><?php echo esc_html( $kind[ $call['kind'] ] ?? '' ); ?> <?php echo isset( $call['ability'] ) ? ( 'connection' === $call['kind'] ? esc_html( $call['ability'] ) : '<code>' . esc_html( $call['ability'] ) . '</code>' ) : ''; ?></td>
							<td data-label="App"><?php echo esc_html( $call['client'] ?? ( isset( $call['session'] ) || 'refused' === $call['kind'] ? 'Unknown' : 'wp-admin' ) ); ?></td>
							<td data-label="Account"><?php echo esc_html( $call['user'] ?? '' ); ?></td>
							<td data-label="Result">
								<?php if ( $failed ) : ?>
									<details class="wmc-error"><summary>Failed</summary><?php echo esc_html( $call['error'] ?? '' ); ?></details>
								<?php else : ?>
									<?php echo isset( $call['changes'] ) ? esc_html( sprintf( 1 === $call['changes'] ? '%d change' : '%d changes', $call['changes'] ) ) : 'OK'; ?>
								<?php endif; ?>
							</td>
							<td><?php if ( ! empty( $call['call_id'] ) ) : ?><button type="button" class="button-link" data-wmc-changes="<?php echo esc_attr( $call['call_id'] ); ?>">Details</button><?php endif; ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php if ( $list['pages'] > 1 ) : ?>
					<nav class="wmc-row" aria-label="Pages">
						<?php $filter = array_filter( array( 's' => $search, 'status' => 'error' === $status ? 'error' : '' ) ); ?>
						<?php if ( $page > 1 ) : ?><a class="button" href="<?php echo esc_url( self::url( 'activity', $filter + array( 'paged' => (string) ( $page - 1 ) ) ) ); ?>">Newer</a><?php endif; ?>
						<span>Page <?php echo (int) $page; ?> of <?php echo (int) $list['pages']; ?></span>
						<?php if ( $page < $list['pages'] ) : ?><a class="button" href="<?php echo esc_url( self::url( 'activity', $filter + array( 'paged' => (string) ( $page + 1 ) ) ) ); ?>">Older</a><?php endif; ?>
					</nav>
				<?php endif; ?>
			<?php endif; ?>
		</section>
		<?php
	}

	private static function guard_ajax() {
		check_ajax_referer( 'wmc_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}
	}

	/** What one call changed, field by field. */
	public static function ajax_changes() {
		self::guard_ajax();
		$list = WMC_Activity::list_changes( array( 'call_id' => sanitize_text_field( wp_unslash( $_POST['call_id'] ?? '' ) ), 'per_page' => 20 ) );
		foreach ( $list['changes'] as &$change ) {
			$full             = WMC_Activity::get_change( array( 'change_id' => $change['change_id'] ) );
			$change['fields'] = is_wp_error( $full ) ? array() : array_slice( $full['fields'], 0, 30 );
		}
		unset( $change );
		wp_send_json_success( $list );
	}

	public static function ajax_undo() {
		self::guard_ajax();
		$result = WMC_Log::perform(
			'wmc/undo-change',
			array( 'WMC_Activity', 'undo_change' ),
			array( 'call_id' => sanitize_text_field( wp_unslash( $_POST['call_id'] ?? '' ) ), 'force' => ! empty( $_POST['force'] ) )
		);
		if ( is_wp_error( $result ) ) {
			// The advice after "Next step:" is written for AI clients.
			wp_send_json_error( array( 'code' => $result->get_error_code(), 'message' => explode( ' Next step:', $result->get_error_message() )[0] ) );
		}
		wp_send_json_success( $result );
	}
}

WMC_Admin::init();
