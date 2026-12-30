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

	/** CSS names an AI is likely to use for containers. */
	const CONTAINER_ALIASES = array(
		'justify_content' => 'flex_justify_content',
		'align_items'     => 'flex_align_items',
		'align_content'   => 'flex_align_content',
		'direction'       => 'flex_direction',
		'wrap'            => 'flex_wrap',
		'gap'             => 'flex_gap',
	);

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
		'box_shadow'     => '{"horizontal":0,"vertical":4,"blur":20,"spread":0,"color":"rgba(0,0,0,0.1)"}',
		'text_shadow'    => '{"horizontal":0,"vertical":2,"blur":4,"color":"rgba(0,0,0,0.3)"}',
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
		$scores = array();
		foreach ( $controls as $name => $control ) {
			if ( in_array( $control['type'] ?? '', self::UI_TYPES, true ) ) {
				continue;
			}
			similar_text( $key, $name, $percent );
			if ( false !== strpos( $name, $key ) ) {
				$percent += 30;
			}
			$scores[ $name ] = $percent;
		}
		arsort( $scores );
		return array_keys( array_slice( array_filter( $scores, function ( $score ) {
			return $score > 45;
		} ), 0, 5, true ) );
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

			if ( ! isset( $controls[ $key ] ) && isset( self::CONTAINER_ALIASES[ $key ], $controls[ self::CONTAINER_ALIASES[ $key ] ] ) ) {
				$key = self::CONTAINER_ALIASES[ $key ];
			}

			list( $control, $device ) = self::find( $controls, $key );
			if ( ! $control || in_array( $control['type'], self::UI_TYPES, true ) ) {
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
			self::turn_on( $controls, $settings, $set, array_keys( $input ), $notes, $where );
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
				} elseif ( isset( $control['return_value'] ) ) {
					$choices = array( $control['return_value'] );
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
				if ( ! preg_match( '/(_typography|_background|_type|^content_width)$/', $switch ) || 'container_type' === $switch ) {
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
			$warnings[] = $where . $key . ' has no effect with the current settings' . ( $needs ? '; it needs ' . implode( ' and ', $needs ) : '' ) . '.';
		}
		return $warnings;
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
					$value = self::length( $value, $control['default']['unit'] ?? 'px' );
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
				if ( empty( $value['library'] ) && is_string( $value['value'] ) ) {
					$libraries        = array( 'fas' => 'fa-solid', 'far' => 'fa-regular', 'fab' => 'fa-brands' );
					$prefix           = strtok( $value['value'], ' ' );
					$value['library'] = $libraries[ $prefix ] ?? '';
					if ( '' === $value['library'] && '' !== $value['value'] ) {
						return $fail();
					}
				}
				$out['value'] = array( 'value' => $value['value'], 'library' => (string) ( $value['library'] ?? '' ) );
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
				if ( ! is_array( $value ) ) {
					return $fail();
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
			// A bare 0 takes the unit of its neighbours.
			$units = array_unique( array_column( array_filter( $parts, function ( $part ) {
				return 0 != $part['size']; // phpcs:ignore Universal.Operators.StrictComparisons
			} ), 'unit' ) );
			if ( count( $units ) > 1 ) {
				$out['errors'][] = $label . ': all sides must use the same unit.';
				return $out;
			}
			$unit  = $units ? reset( $units ) : $unit;
			$sizes = array_column( $parts, 'size' );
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
			$map    = array();
			$filled = array();
			foreach ( $names as $name ) {
				$side = $value[ $name ] ?? null;
				if ( is_string( $side ) && '' !== $side && ! is_numeric( $side ) ) {
					$length = self::length( $side, $unit );
					if ( ! $length ) {
						return $fail();
					}
					$unit = isset( $value['unit'] ) ? $unit : $length['unit'];
					$side = $length['size'];
				}
				if ( null === $side || '' === $side ) {
					$old      = is_array( $current ) && ( $current['unit'] ?? 'px' ) === $unit ? ( $current[ $name ] ?? '' ) : '';
					$side     = '' !== $old ? $old : 0;
					$filled[] = $name;
				}
				$map[ $name ] = $side;
			}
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
			if ( ! is_array( $item ) ) {
				$out['errors'][] = $label . '[' . $index . ']: expected an object.';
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
	 */
	public static function describe( $stack, $search = '', $section = '' ) {
		$settings = array();
		$sections = array();
		$types    = array();
		foreach ( self::controls( $stack ) as $name => $control ) {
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
				$show = 'content' === ( $sections[ $in ]['tab'] ?? 'content' );
			}
			if ( $show ) {
				$settings[ $name ]         = self::describe_control( $control );
				$types[ $control['type'] ] = true;
			}
		}
		return array(
			'settings' => array_slice( $settings, 0, 120, true ),
			'more'     => max( 0, count( $settings ) - 120 ),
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
			'needs'      => isset( $control['condition'] ) ? $control['condition'] : '',
		);
		if ( ! empty( $control['fields'] ) ) {
			$out['fields'] = array();
			foreach ( $control['fields'] as $name => $field ) {
				if ( '_id' !== $name && ! in_array( $field['type'], self::UI_TYPES, true ) && ! self::is_device_copy( $name ) ) {
					$out['fields'][ $name ] = array_filter( array( 'type' => $field['type'], 'options' => self::options( $field ) ) );
				}
			}
		}
		return array_filter( $out, function ( $one ) {
			return '' !== $one && array() !== $one && false !== $one;
		} );
	}
}
