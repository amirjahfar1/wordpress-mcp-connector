<?php
/**
 * Elementor settings: what exists, and turning what an AI sends into what Elementor stores.
 *
 * Elementor accepts any key and any value without complaint, and then shows nothing.
 * So every setting is checked here first: unknown names are refused with a suggestion,
 * "20px" becomes the object Elementor expects, and switches a setting depends on are turned on.
 * See docs/upgrade/ELEMENTOR_REFERENCE.md for how each rule was found.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Elementor_Schema {

	const DEVICES = array( 'widescreen', 'laptop', 'tablet_extra', 'tablet', 'mobile_extra', 'mobile' );

	/** Controls that only draw something in the editor panel. */
	const UI_TYPES = array( 'section', 'tabs', 'tab', 'heading', 'divider', 'raw_html', 'alert', 'notice', 'button', 'deprecated_notice' );

	/** CSS names an AI is likely to use. The first control that exists here is meant. */
	const ALIASES = array(
		'direction'             => array( 'flex_direction' ),
		'wrap'                  => array( 'flex_wrap' ),
		'justify_content'       => array( 'flex_justify_content' ),
		'align_items'           => array( 'flex_align_items' ),
		'align_content'         => array( 'flex_align_content' ),
		'gap'                   => array( 'flex_gap' ),
		'justify_items'         => array( 'grid_justify_items' ),
		'grid_template_columns' => array( 'grid_columns_grid' ),
		'grid_template_rows'    => array( 'grid_rows_grid' ),
		'height'                => array( 'min_height' ),
		'max_width'             => array( 'boxed_width' ),
		'width'                 => array( '_element_custom_width' ),
		'padding'               => array( 'text_padding' ),
		'border_radius'         => array( 'image_border_radius' ),
		'color'                 => array( 'title_color', 'text_color', 'button_text_color', 'primary_color' ),
		'text_align'            => array( 'align' ),
		'class'                 => array( 'css_classes', '_css_classes' ),
	);

	/** The same names mean other settings in a grid container. */
	const GRID_ALIASES = array(
		'gap'             => 'grid_gaps',
		'align_items'     => 'grid_align_items',
		'justify_content' => 'grid_justify_content',
		'align_content'   => 'grid_align_content',
	);

	const FONT_PARTS = array( 'font_family', 'font_size', 'font_weight', 'font_style', 'line_height', 'letter_spacing', 'word_spacing', 'text_transform', 'text_decoration' );

	/** Common wishes the free Elementor has no setting for. */
	const ONLY_CSS = array( 'custom_css', 'backdrop_filter', 'aspect_ratio', 'opacity', 'sticky', 'filter', 'clip_path', 'transition', 'cursor' );

	const FORMATS = array(
		'slider'         => 'number, "20px", "50%", "3rem", or {"unit":"px","size":20}',
		'dimensions'     => '"20px", "10px 20px", or {"unit":"px","top":"10","right":"20","bottom":"10","left":"20"}',
		'gaps'           => '"20px" or {"unit":"px","column":"20","row":"20"}',
		'url'            => '"https://..." or {"url":"https://...","is_external":true,"nofollow":false}',
		'media'          => 'attachment ID, image URL, or {"id":12,"url":"https://..."}',
		'gallery'        => 'list of attachment IDs',
		'icons'          => '"fas fa-star" (Font Awesome 5: fas, far, fab)',
		'switcher'       => 'true or false',
		'popover_toggle' => 'true or false',
		'color'          => '"#RRGGBB", "rgba(...)", or "global:primary" for a site color',
		'repeater'       => 'list of items; see "fields"',
		'box_shadow'     => '"0 4px 20px rgba(0,0,0,0.1)" or {"horizontal":0,"vertical":4,"blur":20,"spread":0,"color":"rgba(0,0,0,0.1)"}',
		'text_shadow'    => '"0 2px 4px rgba(0,0,0,0.3)" or {"horizontal":0,"vertical":2,"blur":4,"color":"rgba(0,0,0,0.3)"}',
	);

	// ------------------------------------------------------------------
	//  Reading what exists
	// ------------------------------------------------------------------

	/**
	 * On normal page loads Elementor leaves out style settings and select options to save memory.
	 * Must run before the first element is touched in a request.
	 */
	public static function boot() {
		$class = '\Elementor\Core\Frontend\Performance';
		if ( ! class_exists( $class ) ) {
			return; // Older versions always load everything.
		}
		try {
			if ( property_exists( $class, 'is_frontend' ) ) {
				$property = new ReflectionProperty( $class, 'is_frontend' );
				if ( PHP_VERSION_ID < 80100 ) {
					$property->setAccessible( true );
				}
				$property->setValue( null, false );
			}
		} catch ( \Throwable $e ) {
			return; // Then only the option lists are missing.
		}
	}

	/** The registered type of an element, or null when nothing on this site provides it. */
	public static function type( $el_type, $widget_type = '' ) {
		$plugin = \Elementor\Plugin::$instance;
		if ( 'widget' === $el_type ) {
			return $widget_type ? $plugin->widgets_manager->get_widget_types( $widget_type ) : null;
		}
		return $el_type ? $plugin->elements_manager->get_element_types( $el_type ) : null;
	}

	/** Atomic (V4) elements store their settings in a different format. */
	public static function is_atomic( $type ) {
		return is_object( $type ) && method_exists( $type, 'get_props_schema' );
	}

	public static function is_nested( $type ) {
		return is_object( $type ) && is_a( $type, '\Elementor\Modules\NestedElements\Base\Widget_Nested_Base' );
	}

	/** The repeater whose items belong one to one to the child containers of a nested widget. */
	public static function nested_repeater( $type ) {
		foreach ( self::controls( $type ) as $name => $control ) {
			if ( ! empty( $control['fields'] ) ) {
				return $name;
			}
		}
		return '';
	}

	/** All settings of an element type or document, style settings included. */
	public static function controls( $stack ) {
		$class = '\Elementor\Core\Frontend\Performance';
		$flag  = class_exists( $class ) && method_exists( $class, 'set_use_style_controls' );
		$was   = $flag && $class::is_use_style_controls();
		if ( $flag ) {
			$class::set_use_style_controls( true );
		}
		try {
			return (array) $stack->get_controls();
		} finally {
			if ( $flag ) {
				$class::set_use_style_controls( $was );
			}
		}
	}

	public static function active_devices() {
		return array_keys( (array) \Elementor\Plugin::$instance->breakpoints->get_active_breakpoints() );
	}

	private static function options( array $control ) {
		if ( in_array( $control['type'], array( 'animation', 'hover_animation', 'exit_animation' ), true ) ) {
			return self::animations( $control['type'] );
		}
		$options = isset( $control['options'] ) && is_array( $control['options'] ) ? $control['options'] : array();
		foreach ( $control['groups'] ?? array() as $key => $group ) {
			if ( is_array( $group ) && isset( $group['options'] ) ) {
				$options += (array) $group['options'];
			} elseif ( ! is_array( $group ) ) {
				$options[ $key ] = $group;
			}
		}
		return array_map( 'strval', array_keys( $options ) );
	}

	/** Names of entrance, hover or exit animations. Elementor keeps these outside the control. */
	public static function animations( $type ) {
		$object = \Elementor\Plugin::$instance->controls_manager->get_control( $type );
		if ( ! $object || ! method_exists( $object, 'get_animations' ) ) {
			return array();
		}
		$names = array();
		foreach ( (array) $object::get_animations() as $key => $value ) {
			$names = array_merge( $names, is_array( $value ) ? array_keys( $value ) : array( $key ) );
		}
		return array_values( array_filter( array_map( 'strval', $names ), 'strlen' ) );
	}

	/** Icon names of the bundled Font Awesome: "fas" => names. */
	public static function icons() {
		static $icons = null;
		if ( null === $icons ) {
			$icons = array();
			foreach ( array( 'fas' => 'solid', 'far' => 'regular', 'fab' => 'brands' ) as $prefix => $file ) {
				$path             = ELEMENTOR_PATH . 'assets/lib/font-awesome/json/' . $file . '.json';
				$data             = is_readable( $path ) ? json_decode( file_get_contents( $path ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions
				$icons[ $prefix ] = array_map( 'strval', array_keys( (array) ( $data['icons'] ?? array() ) ) );
			}
		}
		return $icons;
	}

	/** Closest names, best first. */
	private static function closest( $word, array $names, $limit = 5 ) {
		$scores = array();
		foreach ( $names as $name ) {
			similar_text( strtolower( $word ), strtolower( $name ), $percent );
			$scores[ $name ] = $percent + ( false !== stripos( $name, $word ) ? 30 : 0 );
		}
		arsort( $scores );
		return array_map( 'strval', array_keys( array_slice( array_filter( $scores, function ( $score ) {
			return $score > 45;
		} ), 0, $limit, true ) ) );
	}

	/** Split "padding_mobile" into array( control, device ). */
	private static function find( array $controls, $key ) {
		if ( isset( $controls[ $key ] ) ) {
			return array( $controls[ $key ], '' );
		}
		foreach ( self::DEVICES as $device ) {
			$base = substr( $key, 0, -strlen( $device ) - 1 );
			if ( '_' . $device === substr( $key, -strlen( $device ) - 1 ) && isset( $controls[ $base ] )
				&& ( ! empty( $controls[ $base ]['is_responsive'] ) || isset( $controls[ $base ]['responsive'] ) ) ) {
				return array( $controls[ $base ], $device );
			}
		}
		return array( null, '' );
	}

	private static function suggest( array $controls, $key ) {
		return self::closest( $key, array_keys( array_filter( $controls, function ( $control ) {
			return ! in_array( $control['type'] ?? '', self::UI_TYPES, true );
		} ) ) );
	}

	// ------------------------------------------------------------------
	//  CSS names and shorthands
	// ------------------------------------------------------------------

	/** Split off the device of a name that is not a setting itself. */
	private static function split_device( $key ) {
		return preg_match( '/^(.+)_(' . implode( '|', self::DEVICES ) . ')$/', $key, $match ) ? array( $match[1], '_' . $match[2] ) : array( $key, '' );
	}

	/** The setting an unknown name stands for, or the name itself. */
	private static function real_name( array $controls, $key, $grid ) {
		list( $base, $device ) = self::split_device( $key );
		if ( $grid && isset( self::GRID_ALIASES[ $base ], $controls[ self::GRID_ALIASES[ $base ] ] ) ) {
			return self::GRID_ALIASES[ $base ] . $device;
		}
		if ( self::find( $controls, $key )[0] ) {
			return $key;
		}
		$names = self::ALIASES[ $base ] ?? array();
		if ( in_array( $base, self::FONT_PARTS, true ) ) {
			$names[] = 'typography_' . $base;
		}
		$names[] = $base . '_box_shadow';  // "box_shadow", "box_shadow_hover".
		$names[] = $base . '_text_shadow';
		$names[] = '_' . $base;            // Spacing, background, position ... of any widget.
		$names[] = '_' . $base . '_box_shadow';
		foreach ( $names as $name ) {
			if ( isset( $controls[ $name ] ) && ! in_array( $controls[ $name ]['type'], self::UI_TYPES, true ) ) {
				return $name . $device;
			}
		}
		return $key;
	}

	/** Write CSS shorthands such as "background" and "border" out as the settings they stand for. */
	private static function expand( array $controls, array $input, array &$errors, $where ) {
		$out = array();
		foreach ( $input as $key => $value ) {
			$key = (string) $key;
			if ( isset( $controls[ $key ] ) && ! preg_match( '/^_?grid_(column|row)$/', $key ) ) {
				$out[ $key ] = $value;
				continue;
			}
			list( $base, $device ) = self::split_device( $key );

			if ( 'display' === $key && isset( $controls['container_type'] ) && in_array( $value, array( 'flex', 'grid' ), true ) ) {
				$out['container_type'] = $value;
				continue;
			}
			// "span 2" or "1 / 3" for the place in a grid.
			$cell = isset( $controls[ $base ] ) ? $base : '_' . $base;
			if ( preg_match( '/^_?grid_(column|row)$/', $base ) && isset( $controls[ $cell . '_custom' ] ) && is_scalar( $value ) ) {
				$value = trim( (string) $value );
				$value = preg_match( '/^span\s+(\d+)$/', $value, $match ) ? $match[1] : $value;
				if ( '' === $value || in_array( $value, self::options( $controls[ $cell ] ), true ) ) {
					$out[ $cell . $device ] = $value;
				} else {
					$out[ $cell . $device ]             = 'custom';
					$out[ $cell . '_custom' . $device ] = $value;
				}
				continue;
			}
			// top, right, bottom, left of a positioned element.
			if ( in_array( $base, array( 'top', 'right', 'bottom', 'left' ), true ) && isset( $controls['_offset_x'] ) ) {
				$axis = in_array( $base, array( 'left', 'right' ), true ) ? array( '_offset_x', '_offset_orientation_h' ) : array( '_offset_y', '_offset_orientation_v' );
				$end  = in_array( $base, array( 'right', 'bottom' ), true );
				$out[ $axis[0] . ( $end ? '_end' : '' ) . $device ] = $value;
				$out[ $axis[1] ]                                    = $end ? 'end' : 'start';
				continue;
			}

			$done = false;
			foreach ( $device || null === $value ? array() : array( $base, '_' . $base ) as $group ) {
				if ( isset( $controls[ $group . '_background' ], $controls[ $group . '_color' ] ) && is_string( $value ) ) {
					$done = true;
					if ( preg_match( '/^\s*(linear|radial)-gradient\((.+)\)\s*$/is', $value, $match ) ) {
						$parts = self::gradient( $match[1], $match[2] );
						if ( is_string( $parts ) ) {
							$errors[] = $where . $key . ': ' . $parts;
						} else {
							foreach ( $parts as $name => $part ) {
								$out[ $group . '_' . $name ] = $part;
							}
						}
					} else {
						$out[ $group . '_background' ] = 'classic';
						$out[ $group . '_color' ]      = $value;
					}
				} elseif ( isset( $controls[ $group . '_border' ], $controls[ $group . '_width' ] ) && is_string( $value ) ) {
					$done = true;
					if ( in_array( trim( $value ), array( '', '0', 'none' ), true ) ) {
						$out[ $group . '_border' ] = 'none';
					} elseif ( preg_match( '/^\s*(\S+)\s+(solid|double|dotted|dashed|groove)\s+(.+?)\s*$/i', $value, $match ) ) {
						$out[ $group . '_border' ] = strtolower( $match[2] );
						$out[ $group . '_width' ]  = $match[1];
						$out[ $group . '_color' ]  = $match[3];
					} else {
						$errors[] = $where . $key . ': expected "1px solid #RRGGBB".';
					}
				} elseif ( isset( $controls[ $group . '_typography' ], $controls[ $group . '_font_size' ] ) ) {
					$done = true;
					if ( is_array( $value ) ) {
						foreach ( $value as $name => $part ) {
							$out[ $group . '_' . $name ] = $part;
						}
					} else {
						$out[ $group . '_typography' ] = $value;
					}
				}
				if ( $done ) {
					break;
				}
			}
			if ( ! $done ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	/** Split at commas or spaces that are not inside brackets. */
	private static function split( $text, $at ) {
		return preg_split( '/' . $at . '(?![^(]*\))/', trim( $text ), -1, PREG_SPLIT_NO_EMPTY );
	}

	/** The settings of a CSS gradient, or an error text. */
	private static function gradient( $kind, $inside ) {
		$parts = array_map( 'trim', self::split( $inside, ',' ) );
		$out   = array( 'background' => 'gradient', 'gradient_type' => strtolower( $kind ) );
		$sides = array( 'to top' => 0, 'to top right' => 45, 'to right' => 90, 'to bottom right' => 135, 'to bottom' => 180, 'to bottom left' => 225, 'to left' => 270, 'to top left' => 315 );
		$first = strtolower( $parts[0] ?? '' );
		if ( isset( $sides[ $first ] ) || preg_match( '/^-?[\d.]+deg$/', $first ) ) {
			$out['gradient_angle'] = array( 'unit' => 'deg', 'size' => $sides[ $first ] ?? ( (float) $first ) );
			array_shift( $parts );
		} elseif ( preg_match( '/^(circle|ellipse|closest|farthest|at )/', $first ) ) {
			if ( preg_match( '/at ((?:center|left|right|top|bottom)(?: (?:center|left|right|top|bottom))?)$/', $first, $match ) ) {
				$out['gradient_position'] = 'center' === $match[1] ? 'center center' : $match[1];
			}
			array_shift( $parts );
		}
		if ( 2 !== count( $parts ) ) {
			return 'an Elementor gradient has exactly two colors. Put a third one in background_overlay.';
		}
		foreach ( array( 'color', 'color_b' ) as $index => $name ) {
			$stop         = self::split( $parts[ $index ], '\s+' );
			$out[ $name ] = $stop[0];
			if ( isset( $stop[1] ) ) {
				$out[ $name . '_stop' ] = $stop[1];
			}
		}
		return $out;
	}

	/** "0 4px 20px rgba(0,0,0,.1)" as a shadow, or an error text. */
	private static function shadow( $text, $box ) {
		$out   = array( 'color' => 'rgba(0,0,0,0.5)' );
		$names = $box ? array( 'horizontal', 'vertical', 'blur', 'spread' ) : array( 'horizontal', 'vertical', 'blur' );
		if ( count( self::split( $text, ',' ) ) > 1 ) {
			return 'Elementor takes one shadow, not a list.';
		}
		$sizes = array();
		foreach ( self::split( $text, '\s+' ) as $part ) {
			if ( 'inset' === strtolower( $part ) ) {
				return 'leave out "inset" and set the setting ending in _position to "inset".';
			}
			if ( preg_match( '/^(-?\d*\.?\d+)(px)?$/', $part, $match ) ) {
				$sizes[] = $match[1] + 0;
			} else {
				$out['color'] = $part;
			}
		}
		if ( count( $sizes ) < 2 || count( $sizes ) > count( $names ) ) {
			return 'expected ' . self::FORMATS[ $box ? 'box_shadow' : 'text_shadow' ] . '.';
		}
		return array_combine( $names, array_pad( $sizes, count( $names ), 0 ) ) + $out;
	}

	// ------------------------------------------------------------------
	//  Applying settings
	// ------------------------------------------------------------------

	/**
	 * Merge $input into $existing.
	 *
	 * @param object $stack    Element type or document that owns the controls.
	 * @param array  $input    Settings to change. null resets a setting to its default.
	 * @param array  $existing Settings stored now.
	 * @return array settings, errors, notes, warnings
	 */
	public static function apply( $stack, array $input, array $existing = array() ) {
		return self::merge( $stack, self::controls( $stack ), $input, $existing );
	}

	private static function merge( $stack, array $controls, array $input, array $existing, $where = '' ) {
		$settings = $existing;
		$errors   = array();
		$notes    = array();
		$warnings = array();
		$set      = array();
		$globals  = isset( $existing['__globals__'] ) && is_array( $existing['__globals__'] ) ? $existing['__globals__'] : array();
		$dynamic  = isset( $existing['__dynamic__'] ) && is_array( $existing['__dynamic__'] ) ? $existing['__dynamic__'] : array();
		$input    = self::expand( $controls, $input, $errors, $where );
		$grid     = 'grid' === ( $input['container_type'] ?? ( $existing['container_type'] ?? '' ) );
		$given    = array();

		foreach ( $input as $key => $value ) {
			$key = (string) $key;

			if ( '_id' === $key ) {
				$settings['_id'] = sanitize_key( (string) $value );
				continue;
			}
			if ( '_title' === $key ) { // Name in the editor's structure panel; not a registered control.
				$settings['_title'] = sanitize_text_field( (string) $value );
				continue;
			}
			if ( '_column_size' === $key && is_numeric( $value ) ) { // Width of an old column; not a registered control either.
				$settings['_column_size'] = $value + 0;
				continue;
			}
			if ( '__globals__' === $key ) {
				foreach ( (array) $value as $name => $reference ) {
					if ( null === $reference || '' === $reference ) {
						unset( $globals[ $name ] );
						continue;
					}
					$error = isset( $controls[ $name ] ) ? self::check_global( (string) $reference ) : 'no such setting';
					if ( $error ) {
						$errors[] = $where . '__globals__.' . $name . ': ' . $error;
					} else {
						$globals[ $name ] = (string) $reference;
					}
				}
				continue;
			}
			if ( '__dynamic__' === $key ) {
				foreach ( (array) $value as $name => $tag ) {
					if ( null === $tag || '' === $tag ) {
						unset( $dynamic[ $name ] );
					} else {
						$dynamic[ $name ] = (string) $tag;
					}
				}
				if ( ! \Elementor\Plugin::$instance->dynamic_tags->get_tags() ) {
					$warnings[] = $where . 'Dynamic tags need Elementor Pro; the static value is shown instead.';
				}
				continue;
			}

			$key     = self::real_name( $controls, $key, $grid );
			$given[] = $key;

			list( $control, $device ) = self::find( $controls, $key );
			if ( ! $control || in_array( $control['type'], self::UI_TYPES, true ) ) {
				if ( in_array( self::split_device( $key )[0], self::ONLY_CSS, true ) ) {
					$errors[] = $where . '"' . $key . '": this Elementor has no such setting. Give the element a name with css_classes and add an "html" widget with <style>.that-name { ... }</style> to the page.';
					continue;
				}
				$similar  = self::suggest( $controls, $key );
				$errors[] = $where . '"' . $key . '" is not a setting here.' . ( $similar ? ' Did you mean: ' . implode( ', ', $similar ) . '?' : '' );
				continue;
			}
			if ( $device && ! in_array( $device, self::active_devices(), true ) ) {
				$warnings[] = $where . $key . ': the "' . $device . '" breakpoint is off on this site, so this has no effect.';
			}

			$global_key = ! empty( $control['groupType'] ) ? $control['groupPrefix'] . $control['groupType'] : $control['name'];

			if ( null === $value ) {
				unset( $settings[ $key ], $globals[ $key ], $dynamic[ $key ] );
				continue;
			}

			// "global:primary" or a full reference, on a color or on the font switch of a text.
			if ( is_string( $value ) && preg_match( '#^(?:global:|globals/(colors|typography)\?id=)([\w-]+)$#', $value, $match )
				&& ( 'color' === $control['type'] || $global_key === $key ) ) {
				$reference = 'globals/' . ( 'color' === $control['type'] ? 'colors' : 'typography' ) . '?id=' . $match[2];
				$error     = self::check_global( $reference );
				if ( $error ) {
					$errors[] = $where . $key . ': ' . $error;
				} else {
					$globals[ $key ] = $reference;
					$set[]           = $key;
				}
				continue;
			}

			$result = self::value( $stack, $control, $value, $settings[ $key ] ?? null, $where . $key );
			$errors = array_merge( $errors, $result['errors'] );
			$notes  = array_merge( $notes, $result['notes'] );
			$warnings = array_merge( $warnings, $result['warnings'] );
			if ( $result['errors'] ) {
				continue;
			}
			$settings[ $key ] = $result['value'];
			$set[]            = $key;

			// A site-wide color or font would win over the value just given.
			if ( ! empty( $globals[ $global_key ] ) ) {
				unset( $globals[ $global_key ] );
				$notes[] = $where . $key . ': no longer linked to the site ' . ( empty( $control['groupType'] ) ? 'color' : 'font; other parts of that font now use the theme default unless set here' ) . '.';
			}
			// Settings that follow a site color or font by default: an empty link is how the editor marks "own value".
			$switch = $controls[ $global_key ] ?? $control;
			if ( ! empty( $switch['global']['default'] ) ) {
				$globals[ $global_key ] = '';
			}
			unset( $dynamic[ $key ] );
		}

		foreach ( array( '__globals__' => $globals, '__dynamic__' => $dynamic ) as $name => $values ) {
			if ( $values ) {
				$settings[ $name ] = $values;
			} else {
				unset( $settings[ $name ] );
			}
		}

		if ( ! $errors ) {
			self::turn_on( $controls, $settings, $set, $given, $notes, $where );
			$warnings = array_merge( $warnings, self::without_effect( $stack, $controls, $settings, $set, $where ) );
		}
		return array( 'settings' => $settings, 'errors' => $errors, 'notes' => $notes, 'warnings' => $warnings );
	}

	/** background_color does nothing until background_background is set, and so on. Set those switches. */
	private static function turn_on( array $controls, array &$settings, array $set, array $given, array &$notes, $where ) {
		for ( $round = 0; $round < 3; $round++ ) {
			$allowed   = array();
			$forbidden = array();
			foreach ( $set as $key ) {
				list( $control ) = self::find( $controls, $key );
				foreach ( $control['condition'] ?? array() as $condition => $wanted ) {
					if ( ! preg_match( '/^([a-z_\-0-9]+)(!?)$/i', $condition, $part ) || ! isset( $controls[ $part[1] ] ) ) {
						continue;
					}
					$switch = $part[1];
					// Never overrule a choice that was made on purpose, now or earlier.
					if ( in_array( $switch, $given, true ) || ! empty( $settings[ $switch ] ) || ! empty( $settings['__globals__'][ $switch ] ) ) {
						continue;
					}
					if ( $part[2] ) {
						$forbidden[ $switch ] = array_merge( $forbidden[ $switch ] ?? array(), (array) $wanted );
					} else {
						$wanted             = (array) $wanted;
						$allowed[ $switch ] = isset( $allowed[ $switch ] ) ? array_values( array_intersect( $allowed[ $switch ], $wanted ) ) : $wanted;
					}
				}
			}

			$changed = false;
			foreach ( array_unique( array_merge( array_keys( $allowed ), array_keys( $forbidden ) ) ) as $switch ) {
				$control = $controls[ $switch ];
				$default = $control['default'] ?? '';
				if ( isset( $allowed[ $switch ] ) ) {
					$choices = $allowed[ $switch ];
				} elseif ( isset( $control['return_value'] ) || in_array( $control['type'], array( 'switcher', 'popover_toggle' ), true ) ) {
					$choices = array( $control['return_value'] ?? 'yes' );
				} else {
					$choices = self::options( $control );
					if ( ! $choices && '_border' === substr( $switch, -7 ) ) {
						$choices = array( 'solid' );
					}
				}
				$bad     = array_merge( array( '' ), $forbidden[ $switch ] ?? array() );
				$choices = array_values( array_filter( $choices, function ( $choice ) use ( $bad ) {
					return is_scalar( $choice ) && ! in_array( $choice, $bad, true );
				} ) );
				if ( ! $choices || in_array( $default, $choices, true ) ) {
					continue;
				}
				$settings[ $switch ] = $choices[0];
				$changed             = true;
				// Plain "use this group" switches go without saying; a different layout or border style does not.
				if ( ! preg_match( '/(_typography|_background|_type|_popover|_popover_hover|^content_width|^_position|^position)$/', $switch ) || 'container_type' === $switch ) {
					$notes[] = $where . $switch . ' was set to "' . $choices[0] . '", which the other settings need.';
				}
			}
			if ( ! $changed ) {
				return;
			}
		}
	}

	/** Settings that are stored but will not show, with the reason. */
	private static function without_effect( $stack, array $controls, array $settings, array $set, $where ) {
		$values = $settings;
		foreach ( $controls as $name => $control ) {
			if ( ! array_key_exists( $name, $values ) ) {
				$values[ $name ] = $control['default'] ?? '';
			}
		}
		// A linked site font counts as "custom font on".
		foreach ( array_keys( array_filter( $settings['__globals__'] ?? array() ) ) as $name ) {
			if ( empty( $values[ $name ] ) ) {
				$values[ $name ] = 'global';
			}
		}

		$warnings = array();
		foreach ( $set as $key ) {
			list( $control ) = self::find( $controls, $key );
			if ( ! $control || $stack->is_control_visible( $control, $values, $controls ) ) {
				continue;
			}
			$needs = array();
			foreach ( $control['condition'] ?? array() as $condition => $wanted ) {
				$needs[] = rtrim( $condition, '!' ) . ( '!' === substr( $condition, -1 ) ? ' not ' : ' = ' ) . implode( ' or ', array_map( function ( $one ) {
					return is_scalar( $one ) && '' !== $one ? (string) $one : '(empty)';
				}, (array) $wanted ) );
			}
			if ( ! empty( $control['conditions']['terms'] ) ) {
				$needs[] = self::conditions_text( $control['conditions'] );
			}
			$warnings[] = $where . $key . ' has no effect with the current settings' . ( $needs ? '; it needs ' . implode( ' and ', $needs ) : '' ) . '.';
		}
		// A gradient with one color is written to the CSS as nothing at all.
		foreach ( $set as $key ) {
			$group = preg_replace( '/_(background|color|color_b|gradient_\w+)$/', '', $key );
			if ( $group !== $key && 'gradient' === ( $settings[ $group . '_background' ] ?? '' ) && isset( $controls[ $group . '_color_b' ] ) ) {
				foreach ( array( '_color', '_color_b' ) as $part ) {
					if ( empty( $values[ $group . $part ] ) ) {
						$warnings[ $group ] = $where . $group . ': a gradient needs both ' . $group . '_color and ' . $group . '_color_b; without them nothing shows.';
					}
				}
			}
		}
		return array_values( $warnings );
	}

	/** Elementor's nested "conditions" in words. */
	private static function conditions_text( array $conditions ) {
		$parts = array();
		foreach ( $conditions['terms'] ?? array() as $term ) {
			if ( isset( $term['terms'] ) ) {
				$parts[] = self::conditions_text( $term );
				continue;
			}
			$wanted  = implode( ' or ', array_map( function ( $one ) {
				return is_scalar( $one ) && '' !== $one ? (string) $one : '(empty)';
			}, (array) ( $term['value'] ?? '' ) ) );
			$not     = in_array( $term['operator'] ?? '===', array( '!==', '!=', '!in' ), true );
			$parts[] = ( $term['name'] ?? '' ) . ( $not ? ' not ' : ' = ' ) . $wanted;
		}
		return '(' . implode( 'or' === ( $conditions['relation'] ?? 'and' ) ? ' or ' : ' and ', $parts ) . ')';
	}

	private static function check_global( $reference ) {
		if ( ! preg_match( '#^globals/(colors|typography)\?id=([\w-]+)$#', $reference, $match ) ) {
			return 'a site color or font looks like "globals/colors?id=primary".';
		}
		$ids = self::global_ids( $match[1] );
		return in_array( $match[2], $ids, true ) ? '' : 'there is no site ' . ( 'colors' === $match[1] ? 'color' : 'font' ) . ' "' . $match[2] . '". Available: ' . implode( ', ', $ids ) . '.';
	}

	public static function global_ids( $kind ) {
		$kit = \Elementor\Plugin::$instance->kits_manager->get_active_kit();
		$ids = array();
		foreach ( array( 'system_', 'custom_' ) as $prefix ) {
			foreach ( (array) $kit->get_settings( $prefix . $kind ) as $item ) {
				if ( isset( $item['_id'] ) ) {
					$ids[] = $item['_id'];
				}
			}
		}
		return $ids;
	}

	// ------------------------------------------------------------------
	//  One value
	// ------------------------------------------------------------------

	private static function value( $stack, array $control, $value, $current, $label ) {
		$out  = array( 'value' => $value, 'errors' => array(), 'notes' => array(), 'warnings' => array() );
		$type = $control['type'];
		$fail = function () use ( &$out, $type, $label ) {
			$out['errors'][] = $label . ': expected ' . ( self::FORMATS[ $type ] ?? 'text' ) . '.';
			return $out;
		};

		if ( ! empty( $control['fields'] ) ) {
			return self::repeater( $stack, $control, $value, $current, $label );
		}

		switch ( $type ) {
			case 'slider':
				if ( is_scalar( $value ) && ! is_bool( $value ) ) {
					$value = self::slider( $value, $control );
				}
				if ( ! is_array( $value ) || ! isset( $value['size'] ) || ! is_scalar( $value['size'] ) ) {
					return $fail();
				}
				$out['value'] = array(
					'unit'  => (string) ( $value['unit'] ?? ( $control['default']['unit'] ?? 'px' ) ),
					'size'  => is_numeric( $value['size'] ) ? $value['size'] + 0 : (string) $value['size'],
					'sizes' => array(),
				);
				return $out;

			case 'dimensions':
			case 'gaps':
				return self::sides( $control, $value, $current, $label, $out, $fail );

			case 'switcher':
			case 'popover_toggle':
				$on = $control['return_value'] ?? 'yes';
				if ( is_bool( $value ) || in_array( $value, array( 1, 0, '1', '0', 'on', 'off', 'yes', 'no', 'true', 'false', '', $on ), true ) ) {
					$out['value'] = in_array( $value, array( false, 0, '0', 'off', 'no', 'false', '' ), true ) && $value !== $on ? '' : $on;
					return $out;
				}
				return $fail();

			case 'select':
			case 'choose':
			case 'visual_choice':
				if ( ! is_scalar( $value ) || is_bool( $value ) ) {
					$out['errors'][] = $label . ': expected one of: ' . implode( ', ', self::options( $control ) ) . '.';
					return $out;
				}
				$options = self::options( $control );
				$known   = array_merge( $options, array_map( 'strval', array_keys( $control['selectors_dictionary'] ?? array() ) ), array( '', (string) ( $control['default'] ?? '' ) ) );
				if ( in_array( $control['name'] ?? '', array( 'position', '_position' ), true ) && in_array( $value, array( 'relative', 'static' ), true ) ) {
					$value = ''; // What every element is without the setting.
				}
				if ( $options && ! in_array( (string) $value, $known, true ) ) {
					$flex = array( 'start' => 'flex-start', 'end' => 'flex-end', 'left' => 'start', 'right' => 'end', 'flex-start' => 'start', 'flex-end' => 'end' );
					if ( isset( $flex[ $value ] ) && in_array( $flex[ $value ], $options, true ) ) {
						$value = $flex[ $value ];
					} else {
						$out['errors'][] = $label . ': "' . $value . '" is not one of: ' . implode( ', ', array_slice( array_filter( $options, 'strlen' ), 0, 40 ) ) . '.';
						return $out;
					}
				}
				$out['value'] = (string) $value;
				return $out;

			case 'select2':
				$out['value'] = is_array( $value ) ? array_values( $value ) : ( ! empty( $control['multiple'] ) ? array( (string) $value ) : (string) $value );
				return $out;

			case 'animation':
			case 'hover_animation':
			case 'exit_animation':
				$names = self::animations( $type );
				if ( is_string( $value ) && ( ! $names || in_array( $value, array_merge( $names, array( '', 'none' ) ), true ) ) ) {
					return $out;
				}
				$similar         = is_string( $value ) ? self::closest( $value, $names ) : array();
				$out['errors'][] = $label . ': there is no such animation.' . ( $similar ? ' Did you mean: ' . implode( ', ', $similar ) . '?' : ' See wmc/elementor-list-choices.' );
				return $out;

			case 'font':
				$out['value'] = is_scalar( $value ) ? trim( (string) $value ) : '';
				if ( '' !== $out['value'] && 'default' !== strtolower( $out['value'] ) && ! array_key_exists( $out['value'], \Elementor\Fonts::get_fonts() ) ) {
					$similar           = self::closest( $out['value'], array_keys( \Elementor\Fonts::get_fonts() ), 3 );
					$out['warnings'][] = $label . ': "' . $out['value'] . '" is not one of Elementor\'s fonts, so it only shows if the theme loads it.' . ( $similar ? ' Similar: ' . implode( ', ', $similar ) . '.' : '' );
				}
				return $out;

			case 'color':
				if ( ! is_string( $value ) ) {
					return $fail();
				}
				if ( '' !== $value && ! preg_match( '/^(#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})|(rgb|hsl)a?\([\d\s.,%\/deg-]+\)|var\(\s*--[\w-]+\s*\)|[a-z]{3,20})$/i', $value ) ) {
					return $fail();
				}
				$out['value'] = $value;
				return $out;

			case 'url':
				if ( is_string( $value ) ) {
					$value = array( 'url' => $value );
				}
				if ( ! is_array( $value ) || ! isset( $value['url'] ) || ! is_string( $value['url'] ) ) {
					return $fail();
				}
				if ( preg_match( '#^\s*(javascript|data|vbscript):#i', $value['url'] ) ) {
					$out['errors'][] = $label . ': script links are not allowed.';
					return $out;
				}
				$out['value'] = array(
					'url'               => trim( $value['url'] ),
					'is_external'       => self::truthy( $value['is_external'] ?? '' ) ? 'on' : '',
					'nofollow'          => self::truthy( $value['nofollow'] ?? '' ) ? 'on' : '',
					'custom_attributes' => (string) ( $value['custom_attributes'] ?? '' ),
				);
				return $out;

			case 'media':
				$media = self::media( $value );
				if ( is_string( $media ) ) {
					$out['errors'][] = $label . ': ' . $media;
					return $out;
				}
				$out['value'] = $media;
				if ( empty( $media['id'] ) && $media['url'] ) {
					$out['notes'][] = $label . ': the image is not in the media library, so it has no smaller sizes and depends on the other site. Upload it first with wmc/create-media.';
				}
				return $out;

			case 'gallery':
				if ( ! is_array( $value ) ) {
					return $fail();
				}
				$items = array();
				foreach ( $value as $item ) {
					$media = self::media( $item );
					if ( is_string( $media ) ) {
						$out['errors'][] = $label . ': ' . $media;
					} else {
						$items[] = $media;
					}
				}
				$out['value'] = $items;
				return $out;

			case 'icons':
				if ( is_string( $value ) ) {
					$value = array( 'value' => $value );
				}
				if ( ! is_array( $value ) || ! array_key_exists( 'value', $value ) ) {
					return $fail();
				}
				if ( is_array( $value['value'] ) ) { // An SVG file from the media library.
					$media = self::media( $value['value'] );
					if ( is_string( $media ) ) {
						$out['errors'][] = $label . ': ' . $media;
						return $out;
					}
					$out['value'] = array( 'value' => array( 'id' => $media['id'], 'url' => $media['url'] ), 'library' => 'svg' );
					return $out;
				}
				$library = (string) ( $value['library'] ?? '' );
				if ( '' === $library || 0 === strpos( $library, 'fa-' ) ) {
					return self::icon( (string) $value['value'], $label, $out, $fail );
				}
				$out['value'] = array( 'value' => $value['value'], 'library' => $library );
				return $out;

			case 'number':
				if ( '' !== $value && ! is_numeric( $value ) ) {
					$out['errors'][] = $label . ': expected a number without a unit.';
					return $out;
				}
				$out['value'] = '' === $value ? '' : $value + 0;
				return $out;

			case 'box_shadow':
			case 'text_shadow':
			case 'image_dimensions':
				if ( is_string( $value ) && 'image_dimensions' !== $type ) {
					$value = self::shadow( $value, 'box_shadow' === $type );
					if ( is_string( $value ) ) {
						$out['errors'][] = $label . ': ' . $value;
						return $out;
					}
				}
				if ( ! is_array( $value ) ) {
					return $fail();
				}
				foreach ( $value as $part => $size ) { // "20px" would be written as "20pxpx".
					if ( 'color' !== $part && is_string( $size ) && preg_match( '/^\s*(-?\d*\.?\d+)\s*px\s*$/', $size, $match ) ) {
						$value[ $part ] = $match[1] + 0;
					}
				}
				$out['value'] = array_merge( (array) ( $control['default'] ?? array() ), $value );
				return $out;
		}

		// Text, code, fonts and controls added by other plugins.
		if ( is_array( ( $control['default'] ?? '' ) ) || is_array( $value ) ) {
			return $out;
		}
		$out['value'] = is_bool( $value ) ? ( $value ? 'yes' : '' ) : (string) $value;
		return $out;
	}

	private static function truthy( $value ) {
		return in_array( $value, array( true, 1, '1', 'on', 'yes', 'true' ), true );
	}

	/** "fas fa-star" in the form Elementor stores. Also takes the Font Awesome 6 spelling "fa-solid fa-star". */
	private static function icon( $value, $label, array $out, callable $fail ) {
		if ( '' === trim( $value ) ) {
			$out['value'] = array( 'value' => '', 'library' => '' );
			return $out;
		}
		$value = str_replace( array( 'fa-solid ', 'fa-regular ', 'fa-brands ' ), array( 'fas ', 'far ', 'fab ' ), trim( $value ) );
		if ( ! preg_match( '/^(fa|fas|far|fab)\s+fa-([a-z0-9-]+)$/', $value, $match ) ) {
			return $fail();
		}
		$prefix = 'fa' === $match[1] ? 'fas' : $match[1];
		$icons  = self::icons();
		if ( $icons['fas'] && ! in_array( $match[2], $icons[ $prefix ], true ) ) {
			$other = array_keys( array_filter( $icons, function ( $names ) use ( $match ) {
				return in_array( $match[2], $names, true );
			} ) );
			if ( ! $other ) {
				$out['errors'][] = $label . ': there is no icon "' . $match[2] . '". Did you mean: ' . implode( ', ', self::closest( $match[2], array_unique( array_merge( ...array_values( $icons ) ) ) ) ) . '? Search with wmc/elementor-list-choices.';
				return $out;
			}
			$prefix         = $other[0];
			$out['notes'][] = $label . ': "' . $match[2] . '" exists as "' . $prefix . '", which was used.';
		}
		$libraries    = array( 'fas' => 'fa-solid', 'far' => 'fa-regular', 'fab' => 'fa-brands' );
		$out['value'] = array( 'value' => $prefix . ' fa-' . $match[2], 'library' => $libraries[ $prefix ] );
		return $out;
	}

	/** One size, with the cases where a bare number or a text does not mean pixels. */
	private static function slider( $value, array $control ) {
		$name = (string) ( $control['name'] ?? '' );
		// In CSS "line-height: 1.2" is a multiple of the font size; 1.2px would stack the lines.
		if ( is_numeric( $value ) && 'line_height' === substr( $name, -11 ) ) {
			return array( 'unit' => $value > 5 ? 'px' : 'em', 'size' => $value + 0 );
		}
		if ( in_array( $name, array( 'grid_columns_grid', 'grid_rows_grid' ), true ) && ! is_numeric( $value ) ) {
			return preg_match( '/^\s*repeat\(\s*(\d+)\s*,\s*1fr\s*\)\s*$/', $value, $match )
				? array( 'unit' => 'fr', 'size' => (int) $match[1] )
				: ( preg_match( '/^[\w\s.,%()+*\/-]+$/', $value ) ? array( 'unit' => 'custom', 'size' => trim( $value ) ) : null );
		}
		return self::length( $value, $control['default']['unit'] ?? 'px' );
	}

	/** "20px" to unit and size. Anything Elementor has no unit for is kept as a custom value. */
	private static function length( $value, $default_unit ) {
		if ( is_numeric( $value ) ) {
			return array( 'unit' => $default_unit, 'size' => $value + 0 );
		}
		if ( preg_match( '/^\s*(-?\d*\.?\d+)\s*(px|%|em|rem|vh|vw|vmin|vmax|deg|ms|s|fr|ch)\s*$/i', (string) $value, $match ) ) {
			return array( 'unit' => strtolower( $match[2] ), 'size' => $match[1] + 0 );
		}
		if ( preg_match( '/^\s*(calc|clamp|min|max|var)\(.+\)\s*$/i', (string) $value ) || in_array( $value, array( 'auto', 'fit-content', 'max-content', 'min-content' ), true ) ) {
			return array( 'unit' => 'custom', 'size' => trim( $value ) );
		}
		return null;
	}

	/** Elementor drops the whole padding when one side is empty, so all sides are always written. */
	private static function sides( array $control, $value, $current, $label, array $out, callable $fail ) {
		$names = 'gaps' === $control['type'] ? array( 'column', 'row' ) : array( 'top', 'right', 'bottom', 'left' );
		$unit  = $control['default']['unit'] ?? 'px';

		if ( is_scalar( $value ) && ! is_bool( $value ) ) {
			$parts = array();
			foreach ( preg_split( '/\s+(?![^(]*\))/', trim( (string) $value ) ) as $part ) {
				$length = self::length( $part, $unit );
				if ( ! $length ) {
					return $fail();
				}
				$parts[] = $length;
			}
			list( $unit, $sizes ) = self::one_unit( $parts, $unit );
			if ( 'gaps' === $control['type'] ) {
				$map = array( 'row' => $sizes[0], 'column' => $sizes[1] ?? $sizes[0] ); // Same order as CSS gap.
			} else {
				$map = array( 'top' => $sizes[0], 'right' => $sizes[1] ?? $sizes[0], 'bottom' => $sizes[2] ?? $sizes[0], 'left' => $sizes[3] ?? ( $sizes[1] ?? $sizes[0] ) );
			}
		} elseif ( is_array( $value ) ) {
			if ( isset( $value['size'] ) && ! isset( $value[ $names[0] ] ) ) {
				$value += array_fill_keys( $names, $value['size'] );
			}
			$unit   = (string) ( $value['unit'] ?? ( $current['unit'] ?? $unit ) );
			$parts  = array();
			$filled = array();
			foreach ( $names as $name ) {
				$side = $value[ $name ] ?? null;
				if ( null === $side || '' === $side ) {
					$old      = is_array( $current ) ? ( $current[ $name ] ?? '' ) : '';
					$side     = '' !== $old ? array( 'unit' => $current['unit'] ?? 'px', 'size' => $old ) : 0;
					$filled[] = $name;
				}
				if ( is_scalar( $side ) ) {
					$side = 'custom' === $unit && ! is_numeric( $side ) ? array( 'unit' => 'custom', 'size' => $side ) : self::length( $side, $unit );
				}
				if ( ! $side ) {
					return $fail();
				}
				$parts[ $name ] = $side;
			}
			list( $unit, $map ) = self::one_unit( $parts, $unit );
			if ( count( $filled ) === count( $names ) ) {
				return $fail();
			}
			if ( $filled ) {
				$out['notes'][] = $label . ': ' . implode( ', ', array_map( function ( $name ) use ( $map ) {
					return $name . '=' . $map[ $name ];
				}, $filled ) ) . ' filled in, because Elementor ignores the setting when a side is empty.';
			}
		} else {
			return $fail();
		}

		$map             = array_map( 'strval', $map );
		$out['value']    = array( 'unit' => $unit ) + array_replace( array_flip( $names ), $map );
		$out['value']['isLinked'] = 1 === count( array_unique( $map ) );
		return $out;
	}

	/** All sides share one unit in Elementor. Different ones are written out with the unit "custom". */
	private static function one_unit( array $parts, $default_unit ) {
		$units = array_unique( array_column( array_filter( $parts, function ( $part ) {
			return 0 != $part['size']; // A bare 0 takes the unit of its neighbours. phpcs:ignore Universal.Operators.StrictComparisons
		} ), 'unit' ) );
		if ( count( $units ) < 2 && array( 'custom' ) !== array_values( $units ) ) {
			return array( $units ? reset( $units ) : $default_unit, array_map( function ( $part ) {
				return $part['size'];
			}, $parts ) );
		}
		return array( 'custom', array_map( function ( $part ) {
			return 'custom' === $part['unit'] && ! is_numeric( $part['size'] ) ? $part['size'] : $part['size'] . ( 'custom' === $part['unit'] ? 'px' : $part['unit'] );
		}, $parts ) );
	}

	/** Returns the media array, or an error text. */
	private static function media( $value ) {
		if ( is_array( $value ) && ! empty( $value['id'] ) ) {
			$extra = array_intersect_key( $value, array_flip( array( 'alt', 'size' ) ) );
			$value = (int) $value['id'];
		} elseif ( is_array( $value ) ) {
			$value = $value['url'] ?? null;
		}
		if ( '' === $value ) {
			return array( 'id' => '', 'url' => '' );
		}
		if ( is_numeric( $value ) ) {
			$url = wp_get_attachment_url( (int) $value );
			return $url ? array( 'id' => (int) $value, 'url' => $url ) + ( $extra ?? array() ) + array( 'source' => 'library' ) : 'there is no media file with ID ' . $value . '.';
		}
		if ( ! is_string( $value ) || ! preg_match( '#^(https?:)?//|^/#', $value ) ) {
			return 'expected ' . self::FORMATS['media'] . '.';
		}
		$id = attachment_url_to_postid( $value );
		return $id ? array( 'id' => $id, 'url' => $value, 'source' => 'library' ) : array( 'id' => '', 'url' => $value );
	}

	/** A given item with a known _id is merged into that item; others are new. */
	private static function repeater( $stack, array $control, $value, $current, $label ) {
		$out = array( 'value' => array(), 'errors' => array(), 'notes' => array(), 'warnings' => array() );
		if ( ! is_array( $value ) || ( $value && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) ) {
			$out['errors'][] = $label . ': expected a list of items.';
			return $out;
		}
		$known = array();
		foreach ( is_array( $current ) ? $current : array() as $item ) {
			if ( ! empty( $item['_id'] ) ) {
				$known[ $item['_id'] ] = $item;
			}
		}
		$used = array();
		foreach ( $value as $index => $item ) {
			if ( is_string( $item ) ) { // ["One", "Two"]: the main text of each item.
				foreach ( $control['fields'] as $name => $field ) {
					if ( '_id' !== $name && in_array( $field['type'], array( 'text', 'textarea' ), true ) ) {
						$item = array( $name => $item );
						break;
					}
				}
			}
			if ( ! is_array( $item ) ) {
				$out['errors'][] = $label . '[' . $index . ']: expected an object with: ' . implode( ', ', array_slice( array_diff( array_keys( $control['fields'] ), array( '_id' ) ), 0, 12 ) ) . '.';
				continue;
			}
			$id     = isset( $item['_id'] ) && is_scalar( $item['_id'] ) ? sanitize_key( (string) $item['_id'] ) : '';
			$result = self::merge( $stack, $control['fields'], $item, $known[ $id ] ?? array(), $label . '[' . $index . '].' );
			if ( '' === $id || isset( $used[ $id ] ) ) {
				$id = WMC_Elementor_Doc::new_id();
			}
			$used[ $id ]       = true;
			$out['value'][]    = array( '_id' => $id ) + $result['settings'];
			$out['errors']     = array_merge( $out['errors'], $result['errors'] );
			$out['notes']      = array_merge( $out['notes'], $result['notes'] );
			$out['warnings']   = array_merge( $out['warnings'], $result['warnings'] );
		}
		return $out;
	}

	// ------------------------------------------------------------------
	//  Describing settings to the AI
	// ------------------------------------------------------------------

	/**
	 * @param string $search  Part of a setting name or label.
	 * @param string $section Only this section.
	 * @param int    $page    120 settings per page.
	 */
	public static function describe( $stack, $search = '', $section = '', $page = 1 ) {
		$settings = array();
		$sections = array();
		$types    = array();
		$controls = self::controls( $stack );
		$tabs     = array_column( array_filter( $controls, function ( $control ) {
			return 'section' === $control['type'];
		} ), 'tab' );
		$main     = in_array( 'content', $tabs, true ) ? 'content' : ( in_array( 'layout', $tabs, true ) ? 'layout' : ( $tabs[0] ?? 'content' ) ); // Containers have no content tab.
		foreach ( $controls as $name => $control ) {
			if ( 'section' === $control['type'] ) {
				$sections[ $name ] = array( 'label' => wp_strip_all_tags( (string) ( $control['label'] ?? '' ) ), 'tab' => $control['tab'] ?? '', 'settings' => 0 );
				continue;
			}
			if ( in_array( $control['type'], self::UI_TYPES, true ) || self::is_device_copy( $name ) ) {
				continue;
			}
			$in = $control['section'] ?? '';
			if ( isset( $sections[ $in ] ) ) {
				++$sections[ $in ]['settings'];
			}
			$text = $name . ' ' . wp_strip_all_tags( (string) ( $control['label'] ?? '' ) );
			if ( '' !== $search ) {
				$show = false !== stripos( $text, $search );
			} elseif ( '' !== $section ) {
				$show = $in === $section;
			} else {
				// By default only what the element says or shows; styling is asked for by section.
				$show = ( $sections[ $in ]['tab'] ?? $main ) === $main;
			}
			if ( $show ) {
				$settings[ $name ]         = self::describe_control( $control );
				$types[ $control['type'] ] = true;
			}
		}
		return array(
			'settings' => array_slice( $settings, ( $page - 1 ) * 120, 120, true ),
			'more'     => max( 0, count( $settings ) - $page * 120 ),
			'formats'  => array_intersect_key( self::FORMATS, $types ),
			'sections' => array_filter( $sections, function ( $one ) {
				return $one['settings'] > 0;
			} ),
			'devices'  => self::active_devices(),
		);
	}

	private static function is_device_copy( $name ) {
		return (bool) preg_match( '/_(widescreen|laptop|tablet_extra|tablet|mobile_extra|mobile)$/', $name );
	}

	private static function describe_control( array $control ) {
		$options = self::options( $control );
		$default = $control['default'] ?? '';
		$out     = array(
			'type'       => $control['type'],
			'label'      => wp_strip_all_tags( (string) ( $control['label'] ?? '' ) ),
			'options'    => count( $options ) > 40 ? array_merge( array_slice( $options, 0, 40 ), array( '…' ) ) : $options,
			'default'    => is_array( $default ) ? '' : $default,
			'responsive' => ! empty( $control['is_responsive'] ),
			'needs'      => $control['condition'] ?? ( empty( $control['conditions']['terms'] ) ? '' : self::conditions_text( $control['conditions'] ) ),
		);
		if ( ! empty( $control['fields'] ) ) {
			$out['fields'] = array();
			foreach ( $control['fields'] as $name => $field ) {
				if ( '_id' !== $name && ! in_array( $field['type'], self::UI_TYPES, true ) && ! self::is_device_copy( $name ) ) {
					$out['fields'][ $name ] = array_filter( array( 'type' => $field['type'], 'label' => wp_strip_all_tags( (string) ( $field['label'] ?? '' ) ), 'options' => array_slice( self::options( $field ), 0, 40 ) ) );
				}
			}
		}
		return array_filter( $out, function ( $one ) {
			return '' !== $one && array() !== $one && false !== $one;
		} );
	}
}
