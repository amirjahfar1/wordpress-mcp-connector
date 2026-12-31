<?php
/**
 * Theme options of any theme, through the framework that holds them.
 *
 * There is no code per theme here, only per framework: Codestar and Redux (most themes that are
 * sold) and the WordPress Customizer (most free themes, and Kirki). Each gives the real list of
 * settings, so unknown names and values are refused, and each is saved in its own way, because
 * many themes write their CSS file only when that happens.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Theme_Options {

	/** Field types that show something in the panel but store nothing, or must not be written from outside. */
	const NO_VALUE = array( 'heading', 'subheading', 'submessage', 'notice', 'content', 'callback', 'backup', 'section', 'info', 'divide', 'raw', 'custom_font', 'import_export' );

	/** Types with a fixed list of choices. */
	const CHOICE = array( 'select', 'radio', 'button_set', 'image_select', 'palette', 'checkbox', 'dropdown-pages' );

	// ------------------------------------------------------------------
	//  Which stores there are
	// ------------------------------------------------------------------

	/** id => array( id, framework, label, fields (count), per_page ) */
	public static function stores() {
		$list = array();
		foreach ( self::codestar() as $id => $object ) {
			$list[ $id ] = array( 'store' => $id, 'framework' => 'Codestar', 'label' => WMC_Theme::label( $object->args['menu_title'] ?? $id ), 'per_page' => false );
		}
		foreach ( self::codestar_boxes() as $id => $object ) {
			$list[ $id ] = array( 'store' => $id, 'framework' => 'Codestar', 'label' => WMC_Theme::label( $object->args['title'] ?? $id ), 'per_page' => true, 'post_types' => array_values( (array) $object->post_type ) );
		}
		foreach ( self::redux() as $id => $object ) {
			$list[ $id ] = array( 'store' => $id, 'framework' => 'Redux', 'label' => WMC_Theme::label( $object->args['menu_title'] ?? $id ), 'per_page' => false );
		}
		$list['customizer'] = array( 'store' => 'customizer', 'framework' => 'Customizer', 'label' => 'Appearance > Customize', 'per_page' => false );
		return $list;
	}

	/** The store a theme's owner would call "theme options". */
	public static function main_store() {
		$stores = array_filter( self::stores(), function ( $store ) {
			return ! $store['per_page'];
		} );
		return (string) array_key_first( $stores );
	}

	/** Objects of a class that wait on a hook. Codestar keeps no list of its own objects. */
	private static function on_hook( $hook, $class ) {
		global $wp_filter;
		$found = array();
		if ( class_exists( $class ) && isset( $wp_filter[ $hook ] ) ) {
			foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) {
				foreach ( $callbacks as $callback ) {
					$object = is_array( $callback['function'] ) ? $callback['function'][0] : null;
					if ( is_object( $object ) && is_a( $object, $class ) && ! empty( $object->unique ) ) {
						$found[ $object->unique ] = $object;
					}
				}
			}
		}
		return $found;
	}

	private static function codestar() {
		return self::on_hook( 'admin_menu', 'CSF_Options' );
	}

	private static function codestar_boxes() {
		return array_filter( self::on_hook( 'save_post', 'CSF_Metabox' ), function ( $object ) {
			return 'serialize' === ( $object->args['data_type'] ?? 'serialize' );
		} );
	}

	private static function redux() {
		foreach ( array( 'Redux_Instances', 'ReduxFrameworkInstances' ) as $class ) {
			if ( is_callable( array( $class, 'get_all_instances' ) ) ) {
				try {
					return array_filter( (array) call_user_func( array( $class, 'get_all_instances' ) ), 'is_object' );
				} catch ( \Throwable $e ) {
					return array();
				}
			}
		}
		return array();
	}

	private static $manager = null;

	/** The Customizer with everything the theme registers in it. */
	private static function customizer() {
		if ( null === self::$manager ) {
			global $wp_customize;
			require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';
			$before  = $wp_customize;
			$level   = ob_get_level();
			ob_start();
			try {
				self::$manager = new WP_Customize_Manager();
				$wp_customize  = self::$manager; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- themes use the global while registering.
				// Themes change settings of WordPress itself, so those must be there first.
				remove_action( 'customize_register', array( self::$manager, 'register_controls' ) );
				self::$manager->register_controls();
				do_action( 'customize_register', self::$manager );
			} catch ( \Throwable $e ) {
				self::$manager = false;
			}
			$wp_customize = $before; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
		}
		return self::$manager;
	}

	// ------------------------------------------------------------------
	//  Fields
	// ------------------------------------------------------------------

	/**
	 * All settings of a store in one form.
	 *
	 * @return array|WP_Error id => array( label, section, type, choices, default, value, needs, raw )
	 */
	public static function fields( $store, $post_id = 0 ) {
		$codestar = self::codestar()[ $store ] ?? null;
		$box      = self::codestar_boxes()[ $store ] ?? null;
		if ( $codestar || $box ) {
			if ( $box && ! $post_id ) {
				return WMC_Tool::error( 'wmc_needs_page', '"' . $store . '" holds the options of single pages.', 'send post_id.' );
			}
			$values = $codestar ? (array) $codestar->get_options() : self::page_values( $post_id, $store );
			return self::codestar_fields( ( $codestar ? $codestar : $box )->sections, $values );
		}
		$redux = self::redux()[ $store ] ?? null;
		if ( $redux ) {
			return self::redux_fields( $redux, (array) get_option( $store, array() ) );
		}
		if ( 'customizer' === $store ) {
			return self::customizer_fields();
		}
		return WMC_Tool::error( 'wmc_no_store', 'This theme has no option store "' . $store . '".', 'use one of: ' . implode( ', ', array_keys( self::stores() ) ) . '.' );
	}

	private static function page_values( $post_id, $store ) {
		$values = get_post_meta( $post_id, $store, true );
		return is_array( $values ) ? $values : array();
	}

	private static function codestar_fields( array $sections, array $values ) {
		$out   = array();
		$title = array();
		foreach ( $sections as $section ) {
			if ( isset( $section['id'] ) ) {
				$title[ $section['id'] ] = $section['title'] ?? $section['id'];
			}
		}
		foreach ( $sections as $section ) {
			$name = ( isset( $section['parent'], $title[ $section['parent'] ] ) ? $title[ $section['parent'] ] . ' > ' : '' ) . ( $section['title'] ?? '' );
			foreach ( (array) ( $section['fields'] ?? array() ) as $field ) {
				if ( empty( $field['id'] ) || in_array( $field['type'] ?? '', self::NO_VALUE, true ) ) {
					continue;
				}
				$options = $field['options'] ?? array();
				$out[ $field['id'] ] = array(
					'label'   => WMC_Theme::label( $field['title'] ?? ( $field['name'] ?? $field['id'] ) ),
					'section' => WMC_Theme::label( $name ),
					'type'    => (string) ( $field['type'] ?? 'text' ),
					'choices' => is_array( $options ) ? self::flat( $options ) : array(),
					'default' => $field['default'] ?? '',
					'set'     => array_key_exists( $field['id'], $values ),
					'value'   => $values[ $field['id'] ] ?? ( $field['default'] ?? '' ),
					'needs'   => $field['dependency'] ?? array(),
					'raw'     => $field,
				);
			}
		}
		return $out;
	}

	private static function redux_fields( $redux, array $values ) {
		$out = array();
		foreach ( (array) ( $redux->sections ?? array() ) as $section ) {
			foreach ( (array) ( $section['fields'] ?? array() ) as $field ) {
				if ( empty( $field['id'] ) || in_array( $field['type'] ?? '', self::NO_VALUE, true ) ) {
					continue;
				}
				$out[ $field['id'] ] = array(
					'label'   => WMC_Theme::label( $field['title'] ?? $field['id'] ),
					'section' => WMC_Theme::label( $section['title'] ?? '' ),
					'type'    => (string) ( $field['type'] ?? 'text' ),
					'choices' => is_array( $field['options'] ?? null ) ? self::flat( $field['options'] ) : array(),
					'default' => $field['default'] ?? '',
					'set'     => array_key_exists( $field['id'], $values ),
					'value'   => $values[ $field['id'] ] ?? ( $field['default'] ?? '' ),
					'needs'   => $field['required'] ?? array(),
					'raw'     => $field,
				);
			}
		}
		return $out;
	}

	private static function customizer_fields() {
		$manager = self::customizer();
		if ( ! $manager ) {
			return WMC_Tool::error( 'wmc_customizer', 'The Customizer of this theme could not be read.', 'use wmc/get-theme-mods.' );
		}
		$out = array();
		foreach ( $manager->controls() as $control ) {
			foreach ( (array) $control->settings as $setting ) {
				if ( ! is_object( $setting ) || ! in_array( $setting->type, array( 'theme_mod', 'option' ), true ) || preg_match( '/^(nav_menu|widget_|sidebars_widgets|custom_css)/', $setting->id ) ) {
					continue; // Menus and widgets have their own tools.
				}
				$section = $manager->get_section( $control->section );
				$panel   = $section && $section->panel ? $manager->get_panel( $section->panel ) : null;
				try {
					$value = $setting->value();
				} catch ( \Throwable $e ) {
					continue;
				}
				$out[ $setting->id ] = array(
					'label'   => WMC_Theme::label( $control->label ? $control->label : $setting->id ),
					'section' => WMC_Theme::label( ( $panel ? $panel->title . ' > ' : '' ) . ( $section ? $section->title : $control->section ) ),
					'type'    => (string) $control->type,
					'choices' => is_array( $control->choices ) ? self::flat( $control->choices ) : array(),
					'default' => $setting->default,
					'set'     => $value !== $setting->default,
					'value'   => $value,
					'needs'   => array(),
					'raw'     => $setting,
				);
			}
		}
		return $out;
	}

	/** Choices as value => label; some are grouped, some carry pictures instead of names. */
	private static function flat( array $options ) {
		$out = array();
		foreach ( $options as $key => $value ) {
			if ( is_array( $value ) && ! isset( $value['img'], $value['alt'] ) && ! isset( $value['title'] ) && $value && is_string( reset( $value ) ) && ! isset( $value['img'] ) ) {
				$out += self::flat( $value );
				continue;
			}
			$text        = is_array( $value ) ? ( $value['title'] ?? ( $value['alt'] ?? $key ) ) : $value;
			$text        = is_scalar( $text ) && ! preg_match( '#^(https?:)?//#', (string) $text ) ? $text : $key;
			$out[ $key ] = WMC_Theme::label( $text );
		}
		return $out;
	}

	/** Short text of a condition. */
	public static function needs_text( $needs ) {
		$parts = array();
		foreach ( self::conditions( $needs ) as $one ) {
			$parts[] = $one[0] . ' ' . $one[1] . ' ' . ( is_scalar( $one[2] ) ? ( is_bool( $one[2] ) ? ( $one[2] ? 'true' : 'false' ) : $one[2] ) : wp_json_encode( $one[2] ) );
		}
		return implode( ' and ', $parts );
	}

	/** Codestar and Redux write conditions as one triple, a list of triples, or joined with "|". */
	private static function conditions( $needs ) {
		if ( ! is_array( $needs ) || ! $needs ) {
			return array();
		}
		if ( is_array( reset( $needs ) ) ) {
			return array_merge( ...array_map( array( self::class, 'conditions' ), array_values( $needs ) ) );
		}
		$needs = array_values( $needs );
		if ( count( $needs ) < 3 || ! is_string( $needs[0] ) ) {
			return array();
		}
		if ( false === strpos( $needs[0], '|' ) ) {
			return array( array( $needs[0], (string) $needs[1], $needs[2] ) );
		}
		$out = array();
		foreach ( explode( '|', $needs[0] ) as $index => $id ) {
			$out[] = array( $id, explode( '|', (string) $needs[1] )[ $index ] ?? '==', explode( '|', (string) $needs[2] )[ $index ] ?? '' );
		}
		return $out;
	}

	/** Conditions that the values do not meet. */
	private static function unmet( $needs, array $values ) {
		$out = array();
		foreach ( self::conditions( $needs ) as $one ) {
			list( $id, $sign, $wanted ) = $one;
			if ( ! array_key_exists( $id, $values ) ) {
				continue;
			}
			$text = function ( $value ) {
				$value = is_bool( $value ) ? ( $value ? 'true' : '' ) : $value;
				return is_scalar( $value ) ? ( in_array( (string) $value, array( '1', 'true' ), true ) ? 'true' : ( in_array( (string) $value, array( '0', 'false', '' ), true ) ? '' : (string) $value ) ) : '?';
			};
			$has  = $text( $values[ $id ] );
			$want = $text( is_array( $wanted ) ? implode( ',', $wanted ) : $wanted );
			$ok   = true;
			if ( in_array( $sign, array( '==', '=', '===', 'equals' ), true ) ) {
				$ok = $has === $want;
			} elseif ( in_array( $sign, array( '!=', '!==', 'not' ), true ) ) {
				$ok = $has !== $want;
			} elseif ( 'any' === $sign ) {
				$ok = in_array( $has, explode( ',', $want ), true );
			} elseif ( 'not-any' === $sign ) {
				$ok = ! in_array( $has, explode( ',', $want ), true );
			}
			if ( ! $ok ) {
				$out[] = $id . ' ' . $sign . ' ' . ( is_scalar( $wanted ) ? ( is_bool( $wanted ) ? ( $wanted ? 'true' : 'false' ) : $wanted ) : wp_json_encode( $wanted ) );
			}
		}
		return $out;
	}

	public static function hash( array $fields ) {
		return substr( md5( (string) wp_json_encode( array_column( $fields, 'value' ) ) ), 0, 12 );
	}

	// ------------------------------------------------------------------
	//  Saving
	// ------------------------------------------------------------------

	/**
	 * Check values against the field list. Returns array( clean values, errors, warnings ).
	 */
	public static function check( array $fields, array $values ) {
		$clean    = array();
		$errors   = array();
		$warnings = array();
		foreach ( $values as $id => $value ) {
			if ( ! isset( $fields[ $id ] ) ) {
				$near     = self::nearest( (string) $id, $fields );
				$errors[] = '"' . $id . '" is not an option here.' . ( $near ? ' Did you mean: ' . implode( ', ', $near ) . '?' : '' );
				continue;
			}
			$result = self::value( $fields[ $id ], $value );
			if ( is_wp_error( $result ) ) {
				$errors[] = $id . ': ' . $result->get_error_message();
				continue;
			}
			$clean[ $id ] = $result;
		}
		$all = array_merge( array_map( function ( $field ) {
			return $field['value'];
		}, $fields ), $clean );
		foreach ( array_keys( $clean ) as $id ) {
			$unmet = self::unmet( $fields[ $id ]['needs'], $all );
			if ( $unmet ) {
				$warnings[] = $id . ' has no effect while this is not so: ' . implode( ' and ', $unmet ) . '.';
			}
		}
		return array( $clean, $errors, $warnings );
	}

	private static function nearest( $id, array $fields ) {
		$scores = array();
		foreach ( $fields as $name => $field ) {
			similar_text( strtolower( $id ), strtolower( $name ), $by_name );
			similar_text( strtolower( str_replace( '_', ' ', $id ) ), strtolower( $field['label'] ), $by_label );
			$scores[ $name ] = max( $by_name, $by_label );
		}
		arsort( $scores );
		return array_slice( array_keys( array_filter( $scores, function ( $score ) {
			return $score > 50;
		} ) ), 0, 4 );
	}

	/** One value in the form the framework stores, or WP_Error. */
	private static function value( array $field, $value ) {
		$type = $field['type'];
		$bad  = function ( $text ) {
			return new WP_Error( 'wmc_value', $text );
		};
		if ( false !== strpos( (string) wp_json_encode( $value ), WMC_Site::HIDDEN ) ) {
			return $bad( 'the value contains "' . WMC_Site::HIDDEN . '", which stands for a password or key.' );
		}
		if ( in_array( $type, array( 'code_editor', 'ace_editor', 'code' ), true ) ) {
			$mode = $field['raw']['settings']['mode'] ?? ( $field['raw']['mode'] ?? '' );
			if ( 'css' !== $mode || ! is_string( $value ) || ! current_user_can( 'unfiltered_html' ) ) {
				return $bad( 'only CSS code can be set here. For scripts use wmc/update-site-code.' );
			}
			return str_replace( '</', '<\/', $value );
		}
		if ( $field['raw'] instanceof WP_Customize_Setting ) {
			if ( $field['choices'] && is_scalar( $value ) && in_array( $type, self::CHOICE, true ) && ! array_key_exists( (string) $value, $field['choices'] ) ) {
				return $bad( '"' . $value . '" is not one of: ' . implode( ', ', array_slice( array_keys( $field['choices'] ), 0, 30 ) ) . '.' );
			}
			if ( 'color' === $type && is_string( $value ) && '' !== $value && 'blank' !== $value && ! self::is_color( $value ) && ! preg_match( '/^[0-9a-f]{3,6}$/i', $value ) ) {
				return $bad( 'expected a color such as #1A2B3C.' );
			}
			$valid = $field['raw']->validate( $value );
			if ( is_wp_error( $valid ) ) {
				return $valid;
			}
			$clean = $field['raw']->sanitize( $value );
			if ( null === $clean || is_wp_error( $clean ) ) {
				return is_wp_error( $clean ) ? $clean : $bad( 'the theme does not accept this value.' );
			}
			if ( '' === $clean && '' !== $value && false !== $value ) {
				return $bad( 'the theme does not accept "' . ( is_scalar( $value ) ? $value : wp_json_encode( $value ) ) . '".' );
			}
			return $clean;
		}

		switch ( $type ) {
			case 'switcher':
			case 'switch':
				return in_array( $value, array( true, 1, '1', 'true', 'yes', 'on' ), true ) ? '1' : '';

			case 'color':
				if ( is_string( $value ) && ( '' === $value || self::is_color( $value ) ) ) {
					return $value;
				}
				return $bad( 'expected a color such as #1A2B3C or rgba(0,0,0,.5).' );

			case 'number':
			case 'slider':
			case 'spinner':
				if ( is_string( $value ) && preg_match( '/^(-?[\d.]+)px$/', $value, $match ) ) {
					$value = $match[1];
				}
				if ( '' !== $value && ! is_numeric( $value ) ) {
					return $bad( 'expected a number.' );
				}
				foreach ( array( 'min' => -1, 'max' => 1 ) as $limit => $sign ) {
					if ( '' !== $value && isset( $field['raw'][ $limit ] ) && is_numeric( $field['raw'][ $limit ] ) && $sign * ( $value - $field['raw'][ $limit ] ) > 0 ) {
						return $bad( 'the ' . $limit . ' is ' . $field['raw'][ $limit ] . '.' );
					}
				}
				return (string) $value;

			case 'media':
			case 'upload':
				$id  = is_array( $value ) ? ( $value['id'] ?? 0 ) : $value;
				$url = is_numeric( $id ) && $id ? wp_get_attachment_url( (int) $id ) : '';
				if ( '' === $value ) {
					return 'upload' === $type ? '' : array( 'url' => '', 'id' => '', 'width' => '', 'height' => '', 'thumbnail' => '', 'alt' => '', 'title' => '', 'description' => '' );
				}
				if ( ! $url ) {
					return $bad( 'expected the ID of a file in the media library.' );
				}
				if ( 'upload' === $type ) {
					return $url;
				}
				$meta  = (array) wp_get_attachment_metadata( (int) $id );
				$thumb = wp_get_attachment_image_src( (int) $id, 'thumbnail' );
				return array( 'url' => $url, 'id' => (string) (int) $id, 'width' => (string) ( $meta['width'] ?? '' ), 'height' => (string) ( $meta['height'] ?? '' ), 'thumbnail' => $thumb ? $thumb[0] : $url, 'alt' => (string) get_post_meta( (int) $id, '_wp_attachment_image_alt', true ), 'title' => get_the_title( (int) $id ), 'description' => '' );

			case 'link':
				$value = is_string( $value ) ? array( 'url' => $value ) : $value;
				if ( ! is_array( $value ) || ! isset( $value['url'] ) || preg_match( '#^\s*(javascript|data|vbscript):#i', $value['url'] ) ) {
					return $bad( 'expected {"url":"https://...","text":"...","target":"_blank"}.' );
				}
				return array_map( 'sanitize_text_field', array_merge( array( 'url' => '', 'text' => '', 'target' => '' ), (array) ( is_array( $field['value'] ) ? $field['value'] : array() ), $value ) );
		}

		if ( $field['choices'] && in_array( $type, self::CHOICE, true ) ) {
			foreach ( (array) $value as $one ) {
				if ( '' !== $one && ( ! is_scalar( $one ) || ! array_key_exists( (string) $one, $field['choices'] ) ) ) {
					return $bad( '"' . ( is_scalar( $one ) ? $one : '?' ) . '" is not one of: ' . implode( ', ', array_slice( array_keys( $field['choices'] ), 0, 30 ) ) . '.' );
				}
			}
			$many = is_array( $field['value'] ) || ! empty( $field['raw']['multiple'] );
			return $many ? array_map( 'strval', (array) $value ) : ( is_array( $value ) ? (string) reset( $value ) : (string) $value );
		}

		// Typography, spacing, background and other groups: only the parts that are sent change.
		if ( is_array( $field['value'] ) || is_array( $field['default'] ) || is_array( $value ) ) {
			if ( ! is_array( $value ) ) {
				$now = (array) $field['value'];
				return $bad( 'expected an object' . ( $now && ! isset( $now[0] ) ? ' with some of: ' . implode( ', ', array_slice( array_keys( $now ), 0, 15 ) ) : '' ) . '.' );
			}
			foreach ( $value as $key => $part ) {
				if ( is_string( $part ) && preg_match( '/color$/', (string) $key ) && '' !== $part && ! self::is_color( $part ) ) {
					return $bad( $key . ': "' . $part . '" is not a color.' );
				}
			}
			$list = isset( $value[0] ) || in_array( $type, array( 'group', 'repeater', 'sortable', 'gallery' ), true );
			return wp_kses_post_deep( $list ? $value : array_merge( is_array( $field['value'] ) ? $field['value'] : (array) $field['default'], $value ) );
		}
		return is_scalar( $value ) ? wp_kses_post( is_bool( $value ) ? ( $value ? '1' : '' ) : (string) $value ) : $bad( 'expected text.' );
	}

	public static function is_color( $value ) {
		return (bool) preg_match( '/^(#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})|(rgb|hsl)a?\([\d\s.,%\/deg-]+\)|var\(\s*--[\w-]+\s*\)|transparent)$/i', $value );
	}

	/** Save checked values the way the framework does. Returns true or WP_Error. */
	public static function save( $store, array $clean, $post_id = 0 ) {
		$codestar = self::codestar()[ $store ] ?? null;
		if ( $codestar ) {
			// Its own form handler empties every field that is not sent, so the whole set is saved here instead.
			$data = array_merge( (array) $codestar->get_options(), $clean );
			$data = self::field_rules( $codestar->pre_fields, $clean, $data );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			$data = apply_filters( "csf_{$store}_save", $data, $codestar );
			do_action( "csf_{$store}_save_before", $data, $codestar );
			$codestar->options = $data;
			$codestar->save_options( $data );
			do_action( "csf_{$store}_save_after", $data, $codestar );
			return true;
		}
		$box = self::codestar_boxes()[ $store ] ?? null;
		if ( $box ) {
			$data = array_merge( self::page_values( $post_id, $store ), $clean );
			$data = apply_filters( "csf_{$store}_save", $data, $post_id, $box );
			do_action( "csf_{$store}_save_before", $data, $post_id, $box );
			update_post_meta( $post_id, $store, wp_slash( $data ) );
			do_action( "csf_{$store}_saved", $data, $post_id, $box );
			do_action( "csf_{$store}_save_after", $data, $post_id, $box );
			return true;
		}
		$redux = self::redux()[ $store ] ?? null;
		if ( $redux ) {
			$old  = (array) get_option( $store, array() );
			$data = array_merge( $old, $clean );
			update_option( $store, $data );
			$redux->options = $data;
			do_action( "redux/options/{$store}/saved", $data, array_intersect_key( $old, $clean ) );
			do_action( "redux/options/{$store}/settings/change", $data, array_intersect_key( $old, $clean ) );
			return true;
		}
		$manager = 'customizer' === $store ? self::customizer() : null;
		if ( ! $manager ) {
			return WMC_Tool::error( 'wmc_no_store', 'There is no option store "' . $store . '".' );
		}
		foreach ( $clean as $id => $value ) {
			$manager->set_post_value( $id, $value );
		}
		do_action( 'customize_save', $manager );
		foreach ( array_keys( $clean ) as $id ) {
			if ( false === $manager->get_setting( $id )->save() ) {
				return WMC_Tool::error( 'wmc_forbidden', 'You may not change "' . $id . '".' );
			}
		}
		do_action( 'customize_save_after', $manager );
		return true;
	}

	/** The checks a Codestar field brings itself. */
	private static function field_rules( array $fields, array $clean, array $data ) {
		foreach ( $fields as $field ) {
			$id = $field['id'] ?? '';
			if ( '' === $id || ! array_key_exists( $id, $clean ) ) {
				continue;
			}
			if ( isset( $field['validate'] ) && is_callable( $field['validate'] ) ) {
				$problem = call_user_func( $field['validate'], $clean[ $id ] );
				if ( $problem ) {
					return WMC_Tool::error( 'wmc_invalid', $id . ': ' . wp_strip_all_tags( (string) $problem ) );
				}
			}
			if ( isset( $field['sanitize'] ) && is_callable( $field['sanitize'] ) ) {
				$data[ $id ] = call_user_func( $field['sanitize'], $clean[ $id ] );
			}
		}
		return $data;
	}

	/**
	 * Options were written past the framework (undo, demo import, patch-option): let the theme
	 * rebuild what it makes from them, usually a CSS file.
	 */
	public static function announce( $store ) {
		$value    = get_option( $store );
		$codestar = is_array( $value ) ? ( self::codestar()[ $store ] ?? null ) : null;
		try {
			if ( $codestar ) {
				$codestar->options = $value;
				do_action( "csf_{$store}_saved", $value, $codestar );
				return true;
			}
			if ( is_array( $value ) && isset( self::redux()[ $store ] ) ) {
				do_action( "redux/options/{$store}/saved", $value, array() );
				return true;
			}
		} catch ( \Throwable $e ) {
			return false;
		}
		return false;
	}

	/** Names of the options in the database that hold theme options. */
	public static function option_names() {
		return array_merge( array_keys( self::codestar() ), array_keys( self::redux() ) );
	}
}
