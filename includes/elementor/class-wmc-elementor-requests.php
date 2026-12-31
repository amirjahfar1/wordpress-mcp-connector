<?php
/**
 * Stands in for Elementor's request handler, to see which editor requests themes and addons answer.
 * Loaded only when Elementor is there, see WMC_Elementor_Library.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Elementor_Requests extends \Elementor\Core\Common\Modules\Ajax\Module {

	/** @var array Request name => callback. */
	public $found = array();

	public function register_ajax_action( $tag, $callback ) {
		if ( is_callable( $callback ) ) {
			$this->found[ (string) $tag ] = $callback;
		}
	}
}
