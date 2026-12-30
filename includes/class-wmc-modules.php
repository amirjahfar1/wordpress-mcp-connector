<?php
/**
 * Modules: extra features of the site itself, each with its own on/off switch.
 *
 * A module is a class with
 *  - info(): title, desc, default (0|1), note, icon (dashicon) and colour (indigo|green|amber|red) (optional), fields: key => array( label, type, default, help, max )
 *  - boot(): adds its hooks; only called while the module is on
 *  - panel(): optional, more of its page below the settings
 *  - save( $settings ): optional, checks settings before they are stored; may return WP_Error
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Modules {

	const OPTION = 'wmc_modules';

	const LIST = array(
		'redirects' => 'WMC_Module_Redirects',
		'images'    => 'WMC_Module_Images',
		'svg'       => 'WMC_Module_Svg',
		'code'      => 'WMC_Module_Code',
	);

	public static function init() {
		foreach ( self::LIST as $id => $class ) {
			require_once WMC_PLUGIN_DIR . 'includes/modules/' . $id . '.php';
			if ( self::on( $id ) ) {
				call_user_func( array( $class, 'boot' ) );
			}
		}
		add_action( 'admin_post_wmc_module', array( self::class, 'handle_save' ) );
	}

	private static function stored( $id ) {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) && isset( $all[ $id ] ) && is_array( $all[ $id ] ) ? $all[ $id ] : array();
	}

	private static function info( $id ) {
		return call_user_func( array( self::LIST[ $id ], 'info' ) ) + array( 'default' => 0, 'fields' => array(), 'note' => '', 'icon' => 'admin-plugins', 'colour' => 'indigo' );
	}

	public static function on( $id ) {
		$stored = self::stored( $id );
		return (bool) ( $stored['on'] ?? self::info( $id )['default'] );
	}

	/** One setting, or its default. */
	public static function get( $id, $key ) {
		$stored = self::stored( $id );
		return $stored[ $key ] ?? self::info( $id )['fields'][ $key ]['default'];
	}

	/** Checks and stores settings. Keys that are left out stay as they are. */
	public static function update( $id, array $values ) {
		$new = self::stored( $id );
		if ( array_key_exists( 'on', $values ) ) {
			$new['on'] = empty( $values['on'] ) ? 0 : 1;
		}
		foreach ( self::info( $id )['fields'] as $key => $field ) {
			if ( ! array_key_exists( $key, $values ) ) {
				continue;
			}
			$value = $values[ $key ];
			if ( 'checkbox' === $field['type'] ) {
				$new[ $key ] = empty( $value ) ? 0 : 1;
			} elseif ( 'number' === $field['type'] ) {
				$new[ $key ] = max( $field['min'], min( $field['max'], (int) $value ) );
			} elseif ( 'code' === $field['type'] && is_string( $value ) ) {
				$new[ $key ] = trim( str_replace( "\r\n", "\n", $value ) );
			}
		}
		if ( is_callable( array( self::LIST[ $id ], 'save' ) ) ) {
			$new = call_user_func( array( self::LIST[ $id ], 'save' ), $new );
			if ( is_wp_error( $new ) ) {
				return $new;
			}
		}
		$all        = get_option( self::OPTION, array() );
		$all        = is_array( $all ) ? $all : array();
		$all[ $id ] = $new;
		update_option( self::OPTION, $all );
		return true;
	}

	// ------------------------------------------------------------------
	//  Page
	// ------------------------------------------------------------------

	public static function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Permission denied.', 403 );
		}
		check_admin_referer( 'wmc_module' );
		$id = sanitize_key( $_POST['module'] ?? '' );
		if ( ! isset( self::LIST[ $id ] ) ) {
			wp_die( 'Unknown module.', 404 );
		}
		$values = array();
		if ( isset( $_POST['switch'] ) ) {
			$values['on'] = ! empty( $_POST['on'] );
		} else {
			foreach ( self::info( $id )['fields'] as $key => $field ) {
				$values[ $key ] = isset( $_POST['f'][ $key ] ) ? wp_unslash( $_POST['f'][ $key ] ) : 0; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked by type in update().
			}
		}
		$result = self::update( $id, $values );
		self::done( isset( $_POST['switch'] ) && empty( $_POST['stay'] ) ? '' : $id, is_wp_error( $result ) ? $result->get_error_message() : 'Saved.', is_wp_error( $result ) );
	}

	/** Back to the page with a message. */
	public static function done( $id, $message, $is_error = false ) {
		set_transient( 'wmc_module_message_' . get_current_user_id(), array( $message, $is_error ), MINUTE_IN_SECONDS );
		wp_safe_redirect( WMC_Admin::url( 'modules', $id ? array( 'module' => $id ) : array() ) );
		exit;
	}

	public static function form( $id, $action = 'wmc_module' ) {
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '"><input type="hidden" name="module" value="' . esc_attr( $id ) . '">';
		// wp_nonce_field() gives its field an ID, and a page has several of these forms.
		echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( $action ) ) . '">';
	}

	private static function switch_form( $id, $title, $stay ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php self::form( $id ); ?>
			<input type="hidden" name="switch" value="1"><?php echo $stay ? '<input type="hidden" name="stay" value="1">' : ''; ?>
			<input type="checkbox" class="wmc-switch" role="switch" name="on" value="1" aria-label="<?php echo esc_attr( $title ); ?>" data-wmc-submit<?php checked( self::on( $id ) ); ?>>
			<noscript><button class="button">Save</button></noscript>
		</form>
		<?php
	}

	public static function render() {
		$key     = 'wmc_module_message_' . get_current_user_id();
		$message = get_transient( $key );
		if ( $message ) {
			delete_transient( $key );
			echo '<div class="notice notice-' . ( $message[1] ? 'error' : 'success' ) . ' inline"><p>' . esc_html( $message[0] ) . '</p></div>';
		}
		$id = isset( $_GET['module'] ) ? sanitize_key( $_GET['module'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( self::LIST[ $id ] ) ) {
			self::render_one( $id );
			return;
		}
		?>
		<div class="wmc-modules">
		<?php foreach ( array_keys( self::LIST ) as $id ) : ?>
			<?php $info = self::info( $id ); ?>
			<section class="wmc-module">
				<div class="wmc-module-head">
					<span class="wmc-stat-icon wmc-<?php echo esc_attr( $info['colour'] ); ?>"><span class="dashicons dashicons-<?php echo esc_attr( $info['icon'] ); ?>" aria-hidden="true"></span></span>
					<h2><?php echo esc_html( $info['title'] ); ?></h2>
					<?php self::switch_form( $id, $info['title'], false ); ?>
				</div>
				<p><?php echo esc_html( $info['desc'] ); ?></p>
				<p><a class="wmc-ghost" href="<?php echo esc_url( WMC_Admin::url( 'modules', array( 'module' => $id ) ) ); ?>">Open<span class="screen-reader-text"> <?php echo esc_html( $info['title'] ); ?></span></a></p>
			</section>
		<?php endforeach; ?>
		</div>
		<?php
	}

	private static function render_one( $id ) {
		$info = self::info( $id );
		?>
		<p><a href="<?php echo esc_url( WMC_Admin::url( 'modules' ) ); ?>">All modules</a></p>
		<section class="wmc-panel">
			<div class="wmc-row"><?php self::switch_form( $id, $info['title'], true ); ?><h2 style="margin:0"><?php echo esc_html( $info['title'] ); ?></h2></div>
			<p><?php echo esc_html( $info['desc'] ); ?></p>
			<?php echo $info['note'] ? '<p class="wmc-note">' . esc_html( $info['note'] ) . '</p>' : ''; ?>
			<?php if ( $info['fields'] ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php self::form( $id ); ?>
				<div class="wmc-fields">
				<?php
				foreach ( $info['fields'] as $key => $field ) :
					$value = self::get( $id, $key );
					$name  = 'f[' . $key . ']';
					$dom   = 'wmc-m-' . $key;
					?>
					<div>
						<?php if ( 'checkbox' === $field['type'] ) : ?>
							<input type="checkbox" id="<?php echo esc_attr( $dom ); ?>" name="<?php echo esc_attr( $name ); ?>" value="1"<?php checked( $value ); ?>>
						<?php endif; ?>
						<label for="<?php echo esc_attr( $dom ); ?>"><?php echo esc_html( $field['label'] ); ?></label>
						<?php if ( 'number' === $field['type'] ) : ?>
							<br><input type="number" id="<?php echo esc_attr( $dom ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" min="<?php echo (int) $field['min']; ?>" max="<?php echo (int) $field['max']; ?>" class="small-text">
						<?php elseif ( 'code' === $field['type'] ) : ?>
							<textarea id="<?php echo esc_attr( $dom ); ?>" name="<?php echo esc_attr( $name ); ?>" rows="6" spellcheck="false"><?php echo esc_textarea( $value ); ?></textarea>
						<?php endif; ?>
						<?php echo empty( $field['help'] ) ? '' : '<p>' . esc_html( $field['help'] ) . '</p>'; ?>
					</div>
				<?php endforeach; ?>
				</div>
				<button class="button button-primary">Save settings</button>
			</form>
			<?php endif; ?>
		</section>
		<?php
		if ( self::on( $id ) && is_callable( array( self::LIST[ $id ], 'panel' ) ) ) {
			call_user_func( array( self::LIST[ $id ], 'panel' ) );
		}
	}
}

WMC_Modules::init();
