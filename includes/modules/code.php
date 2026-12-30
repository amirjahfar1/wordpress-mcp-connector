<?php
/**
 * Code for every page of the site, such as Google Analytics or a chat widget.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Module_Code {

	public static function info() {
		return array(
			'title'  => 'Header and footer code',
			'icon'   => 'editor-code',
			'colour' => 'red',
			'desc'   => 'Adds code such as Google Analytics, Tag Manager or a chat widget to every page. It stays when you change the theme.',
			'fields' => array(
				'head'        => array( 'label' => 'In the head', 'type' => 'code', 'default' => '', 'help' => 'Printed before </head>. Analytics usually goes here.' ),
				'body'        => array( 'label' => 'At the start of the page', 'type' => 'code', 'default' => '', 'help' => 'Printed after <body>, if the theme supports it.' ),
				'footer'      => array( 'label' => 'At the end of the page', 'type' => 'code', 'default' => '', 'help' => 'Printed before </body>.' ),
				'skip_admins' => array( 'label' => 'Leave it out while an administrator is signed in', 'type' => 'checkbox', 'default' => 1, 'help' => 'Keeps your own visits out of the statistics.' ),
			),
		);
	}

	public static function boot() {
		WMC_Tool::module(
			array(
				'id'      => 'mod_code',
				'title'   => 'Header and Footer Code',
				'group'   => 'developer',
				'toggles' => array(
					'read'  => array( 'label' => 'See Site Code', 'desc' => 'Read the code added to every page.', 'badge' => 'read' ),
					'write' => array( 'label' => 'Change Site Code', 'desc' => 'Add scripts that run in the browser of every visitor.', 'badge' => 'danger', 'default' => 0 ),
				),
				'prompt'  => 'For analytics, tag managers, verification tags and chat widgets. Read first with wmc/get-site-code; wmc/update-site-code replaces a whole field, so keep what is there. Only add code the user gave or approved.',
			)
		);
		add_action( 'wmc_register_tools', array( self::class, 'register' ) );
		foreach ( array( 'head' => 'wp_head', 'body' => 'wp_body_open', 'footer' => 'wp_footer' ) as $place => $hook ) {
			add_action(
				$hook,
				function () use ( $place ) {
					$code = (string) WMC_Modules::get( 'code', $place );
					if ( '' === $code || is_customize_preview() || is_preview() || isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
						return;
					}
					if ( WMC_Modules::get( 'code', 'skip_admins' ) && current_user_can( 'manage_options' ) ) {
						return;
					}
					echo "\n" . $code . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- code the site owner entered.
				},
				'head' === $place ? 20 : 5
			);
		}
	}

	public static function register() {
		$can = function () {
			return current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' );
		};
		WMC_Tool::register(
			'wmc/get-site-code',
			array(
				'label'       => 'Get Site Code',
				'description' => 'Code printed on every page: head, body (after the body tag opens), footer, and whether signed-in administrators are left out.',
				'readonly'    => true,
				'toggle'      => array( 'mod_code', 'read' ),
				'permission'  => $can,
				'execute'     => array( self::class, 'current' ),
			)
		);
		$text = function ( $where ) {
			return array( 'type' => 'string', 'maxLength' => 50000, 'description' => $where . ' Replaces everything in this field; an empty text removes it.' );
		};
		WMC_Tool::register(
			'wmc/update-site-code',
			array(
				'label'       => 'Update Site Code',
				'description' => 'Change the HTML, <script> or <style> printed on every page. Fields that are not sent stay. Can be undone.',
				'properties'  => array(
					'head'        => $text( 'Before </head>.' ),
					'body'        => $text( 'After <body>.' ),
					'footer'      => $text( 'Before </body>.' ),
					'skip_admins' => array( 'type' => 'boolean', 'description' => 'Leave the code out while an administrator is signed in.' ),
				),
				'destructive' => true,
				'toggle'      => array( 'mod_code', 'write' ),
				'permission'  => $can,
				'execute'     => array( self::class, 'change' ),
			)
		);
	}

	public static function current() {
		return array(
			'head'        => (string) WMC_Modules::get( 'code', 'head' ),
			'body'        => (string) WMC_Modules::get( 'code', 'body' ),
			'footer'      => (string) WMC_Modules::get( 'code', 'footer' ),
			'skip_admins' => (bool) WMC_Modules::get( 'code', 'skip_admins' ),
		);
	}

	public static function change( array $input ) {
		if ( ! $input ) {
			return WMC_Tool::error( 'wmc_missing_value', 'Nothing to change.', 'send head, body, footer or skip_admins.' );
		}
		$done = WMC_Modules::update( 'code', $input );
		return is_wp_error( $done ) ? $done : self::current();
	}

	/** Anything here runs in the browser of every visitor, so WordPress must trust the user with raw HTML. */
	public static function save( array $settings ) {
		$old = array();
		$new = array();
		foreach ( array( 'head', 'body', 'footer' ) as $place ) {
			$old[] = (string) WMC_Modules::get( 'code', $place );
			$new[] = (string) ( $settings[ $place ] ?? '' );
			if ( false !== stripos( (string) ( $settings[ $place ] ?? '' ), '<?php' ) ) {
				return new WP_Error( 'wmc_php', 'PHP does not run here and visitors would see it. Use HTML, <script> or <style>.' );
			}
		}
		if ( $old !== $new && ! current_user_can( 'unfiltered_html' ) ) {
			return new WP_Error( 'wmc_html', 'Your account may not add code to this site.' );
		}
		return $settings;
	}
}
