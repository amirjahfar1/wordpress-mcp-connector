<?php
/**
 * Looks through an Elementor page for what a designer would send back: unreadable colors,
 * nothing set for phones, missing alt texts, default texts, more than one h1.
 *
 * Works on the stored settings, so it finds causes and names the element. It does not see the
 * page: overlaps and the looks of the theme need a browser.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Elementor_Check {

	/** Color settings of a widget and the least contrast each needs. A button stands on its own background. */
	const TEXT_COLORS = array(
		'heading'     => array( 'title_color' => 3 ),
		'text-editor' => array( 'text_color' => 4.5 ),
		'button'      => array( 'button_text_color' => 4.5 ),
		'icon-list'   => array( 'text_color' => 4.5, 'icon_color' => 3 ),
		'icon'        => array( 'primary_color' => 3 ),
	);

	/** @var array */
	private $issues = array();

	/** @var array Own color => element IDs. */
	private $colors = array();

	private $h1    = 0;
	private $depth = 0;
	private $site_colors;

	/** @return array List of issues, the serious ones first. */
	public static function run( WMC_Elementor_Doc $doc ) {
		$check = new self();
		foreach ( $doc->elements as $element ) {
			$check->visit( $element, array( '#ffffff' ), 1 );
		}
		$check->whole_page( $doc );
		usort( $check->issues, function ( $a, $b ) {
			return ( 'problem' === $b['level'] ) - ( 'problem' === $a['level'] );
		} );
		return $check->issues;
	}

	private function add( $level, $id, $issue, $fix ) {
		$this->issues[] = array_filter( array( 'level' => $level, 'element_id' => $id, 'issue' => $issue, 'fix' => $fix ) );
	}

	/** $behind: the colors this element stands on (two for a gradient), or none when it is an image or unknown. */
	private function visit( array $element, array $behind, $depth ) {
		$this->depth = max( $this->depth, $depth );
		$id          = (string) ( $element['id'] ?? '' );
		$name        = $element['widgetType'] ?? ( $element['elType'] ?? '' );
		$settings    = is_array( $element['settings'] ?? null ) ? $element['settings'] : array();
		$type        = WMC_Elementor_Schema::type( $element['elType'] ?? '', $element['widgetType'] ?? '' );
		$children    = is_array( $element['elements'] ?? null ) ? $element['elements'] : array();

		if ( ! $type ) {
			$this->add( 'problem', $id, '"' . $name . '" is not available on this site, so it does not show.', 'Tell the user which plugin is off.' );
		} elseif ( ! WMC_Elementor_Schema::is_atomic( $type ) ) {
			$controls = WMC_Elementor_Schema::controls( $type );
			$this->links( $id, $settings );
			$this->phone( $id, $settings, $controls );
			if ( 'widget' === $element['elType'] ) {
				$this->content( $id, $name, $settings, $controls );
				$behind = $this->background( $settings, $controls, '_background', $behind );
				$this->contrast( $id, $name, $settings, $controls, $behind );
			} else {
				$behind = $this->background( $settings, $controls, 'background', $behind );
				if ( ! empty( $settings['background_overlay_background'] ) ) {
					$behind = array();
				}
				if ( ! $children && empty( $settings['background_background'] ) && empty( $settings['min_height']['size'] ) ) {
					$this->add( 'hint', $id, 'This container is empty.', 'Fill it or remove it.' );
				}
			}
			if ( WMC_Elementor_Schema::is_nested( $type ) ) {
				$items = $settings[ WMC_Elementor_Schema::nested_repeater( $type ) ] ?? null;
				if ( is_array( $items ) && count( $items ) !== count( $children ) ) {
					$this->add( 'problem', $id, count( $items ) . ' items but ' . count( $children ) . ' panels, so some open empty.', 'Send the items again with wmc/elementor-update-elements.' );
				}
			}
		}
		foreach ( $children as $child ) {
			if ( is_array( $child ) ) {
				$this->visit( $child, $behind, $depth + 1 );
			}
		}
	}

	/** Links to site colors and fonts that no longer exist, and own colors that could be links. */
	private function links( $id, array $settings ) {
		foreach ( (array) ( $settings['__globals__'] ?? array() ) as $key => $reference ) {
			if ( $reference && preg_match( '#^globals/(colors|typography)\?id=([\w-]+)$#', (string) $reference, $match ) && ! in_array( $match[2], WMC_Elementor_Schema::global_ids( $match[1] ), true ) ) {
				$this->add( 'problem', $id, $key . ' links to a site design entry that no longer exists ("' . $match[2] . '"), so it shows nothing.', 'Set it again; see wmc/elementor-get-kit.' );
			}
		}
		foreach ( $settings as $value ) {
			if ( is_string( $value ) && preg_match( '/^#[0-9a-f]{6}$/i', $value ) && ! in_array( strtolower( $value ), array( '#ffffff', '#000000' ), true ) ) {
				$this->colors[ strtolower( $value ) ][ $id ] = true;
			}
		}
	}

	/** Large sizes that stay the same on phones. */
	private function phone( $id, array $settings, array $controls ) {
		$px = function ( $value, $side ) {
			return is_array( $value ) && 'px' === ( $value['unit'] ?? '' ) && is_numeric( $value[ $side ] ?? '' ) ? (float) $value[ $side ] : 0;
		};
		foreach ( $settings as $key => $value ) {
			if ( ! is_array( $value ) || ! isset( $controls[ $key ] ) || ! empty( $settings[ $key . '_mobile' ] ) || ! empty( $settings[ $key . '_tablet' ] ) || ! empty( $settings['hide_mobile'] ) ) {
				continue;
			}
			if ( 'font_size' === substr( $key, -9 ) && $px( $value, 'size' ) > 40 ) {
				$this->add( 'problem', $id, $key . ' is ' . $value['size'] . 'px on phones too.', 'Set ' . $key . '_mobile, about ' . max( 28, round( $value['size'] * 0.6 ) ) . 'px.' );
			} elseif ( in_array( $key, array( 'padding', '_padding' ), true ) && max( $px( $value, 'left' ), $px( $value, 'right' ) ) > 40 ) {
				$this->add( 'problem', $id, $key . ' takes ' . ( $px( $value, 'left' ) + $px( $value, 'right' ) ) . 'px of the width on phones.', 'Set ' . $key . '_mobile, for example "40px 20px".' );
			} elseif ( in_array( $key, array( 'width', '_element_custom_width' ), true ) && $px( $value, 'size' ) > 340 ) {
				$this->add( 'problem', $id, $key . ' is ' . $value['size'] . 'px, wider than a phone.', 'Set ' . $key . '_mobile to "100%".' );
			} elseif ( 'grid_columns_grid' === $key && ( 'custom' === ( $value['unit'] ?? '' ) ? false === strpos( (string) $value['size'], 'auto-f' ) : $value['size'] > 4 ) ) {
				$this->add( 'hint', $id, 'The grid columns are not set for phones.', 'Set grid_columns_grid_mobile, usually 1.' );
			}
		}
	}

	private function content( $id, $name, array $settings, array $controls ) {
		if ( 'heading' === $name && 'h1' === ( $settings['header_size'] ?? 'h2' ) ) {
			++$this->h1;
		}
		foreach ( array( 'title', 'title_text', 'editor', 'description_text', 'testimonial_content' ) as $key ) {
			$default = $controls[ $key ]['default'] ?? '';
			$value   = $settings[ $key ] ?? $default;
			if ( '' !== $default && $value === $default ) {
				$this->add( 'problem', $id, $key . ' still has Elementor\'s sample text.', 'Write the real text.' );
			}
		}
		if ( 'button' === $name && in_array( $settings['link']['url'] ?? '', array( '', '#' ), true ) ) {
			$this->add( 'hint', $id, 'The button "' . wp_strip_all_tags( (string) ( $settings['text'] ?? '' ) ) . '" leads nowhere.', 'Set link; ask the user for the address.' );
		}
		foreach ( array( 'image', 'testimonial_image' ) as $key ) {
			if ( empty( $controls[ $key ] ) || 'media' !== $controls[ $key ]['type'] ) {
				continue;
			}
			$image = is_array( $settings[ $key ] ?? null ) ? $settings[ $key ] : array();
			if ( empty( $image['id'] ) && ( empty( $image['url'] ) ? 'image' === $key : false !== strpos( $image['url'], '/placeholder' ) ) ) {
				$this->add( 'problem', $id, 'No image was chosen, so a grey placeholder shows.', 'Set ' . $key . ' to a media library ID.' );
			} elseif ( ! empty( $image['id'] ) && '' === trim( (string) get_post_meta( (int) $image['id'], '_wp_attachment_image_alt', true ) ) && empty( $image['alt'] ) ) {
				$this->add( 'hint', $id, 'Image ' . (int) $image['id'] . ' has no alt text.', 'Set alt_text with wmc/update-media, unless it is only decoration.' );
			}
		}
	}

	// ------------------------------------------------------------------
	//  Colors
	// ------------------------------------------------------------------

	/** A color setting as #rrggbb, following links to the site design. '' when unknown or see-through. */
	private function color( array $settings, array $controls, $key ) {
		$reference = (string) ( $settings['__globals__'][ $key ] ?? '' );
		$value     = $settings[ $key ] ?? '';
		if ( '' === $reference && '' === $value && 'yes' !== get_option( 'elementor_disable_color_schemes' ) ) {
			$reference = (string) ( $controls[ $key ]['global']['default'] ?? '' ); // Not set: many widgets follow a site color.
		}
		if ( preg_match( '#^globals/colors\?id=([\w-]+)$#', $reference, $match ) ) {
			if ( null === $this->site_colors ) {
				$this->site_colors = array();
				$kit               = \Elementor\Plugin::$instance->kits_manager->get_active_kit();
				foreach ( array( 'system_colors', 'custom_colors' ) as $list ) {
					$this->site_colors += array_column( (array) $kit->get_settings( $list ), 'color', '_id' );
				}
			}
			$value = $this->site_colors[ $match[1] ] ?? '';
		}
		$value = is_string( $value ) ? strtolower( trim( $value ) ) : '';
		if ( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $value, $match ) ) {
			return '#' . $match[1] . $match[1] . $match[2] . $match[2] . $match[3] . $match[3];
		}
		return preg_match( '/^#[0-9a-f]{6}$/', $value ) ? $value : '';
	}

	private function background( array $settings, array $controls, $group, array $behind ) {
		$kind = $settings[ $group . '_background' ] ?? '';
		if ( '' === $kind ) {
			return $behind;
		}
		if ( 'gradient' === $kind ) {
			$both = array( $this->color( $settings, $controls, $group . '_color' ), $this->color( $settings, $controls, $group . '_color_b' ) );
			return in_array( '', $both, true ) ? array() : $both;
		}
		if ( 'classic' !== $kind || ! empty( $settings[ $group . '_image' ]['url'] ) ) {
			return array();
		}
		if ( empty( $settings[ $group . '_color' ] ) && empty( $settings['__globals__'][ $group . '_color' ] ) ) {
			return $behind;
		}
		return array_filter( array( $this->color( $settings, $controls, $group . '_color' ) ) );
	}

	private function contrast( $id, $name, array $settings, array $controls, array $behind ) {
		if ( 'button' === $name ) {
			$behind = 'gradient' === ( $settings['background_background'] ?? '' )
				? $this->background( $settings, $controls, 'background', array() )
				: array_filter( array( $this->color( $settings, $controls, 'background_color' ) ) );
		}
		if ( 'icon' === $name && 'default' !== ( $settings['view'] ?? 'default' ) ) {
			return; // Stands on a shape of its own.
		}
		foreach ( self::TEXT_COLORS[ $name ] ?? array() as $key => $least ) {
			$text = $this->color( $settings, $controls, $key );
			if ( ! $text ) {
				continue;
			}
			foreach ( $behind as $color ) {
				$light = array( self::luminance( $text ), self::luminance( $color ) );
				$ratio = ( max( $light ) + 0.05 ) / ( min( $light ) + 0.05 );
				if ( $ratio < $least ) {
					$this->add( 'problem', $id, 'Hard to read: ' . $name . ' ' . $key . ' ' . $text . ' on ' . $color . ' has a contrast of ' . round( $ratio, 1 ) . ', and ' . $least . ' is the least.', 'Set ' . $key . ' or change the background.' );
					break;
				}
			}
		}
	}

	private static function luminance( $hex ) {
		$sum = 0;
		foreach ( array( 1 => 0.2126, 3 => 0.7152, 5 => 0.0722 ) as $at => $weight ) {
			$part = hexdec( substr( $hex, $at, 2 ) ) / 255;
			$sum += $weight * ( $part <= 0.03928 ? $part / 12.92 : pow( ( $part + 0.055 ) / 1.055, 2.4 ) );
		}
		return $sum;
	}

	// ------------------------------------------------------------------

	private function whole_page( WMC_Elementor_Doc $doc ) {
		if ( 'elementor_library' !== get_post_type( $doc->id ) ) {
			$page   = (array) get_post_meta( $doc->id, WMC_Elementor_Doc::SETTINGS_META, true );
			$hidden = 'yes' === ( $page['hide_title'] ?? '' ) || in_array( get_page_template_slug( $doc->id ), array( 'elementor_canvas', 'elementor_header_footer' ), true );
			if ( $this->h1 > 1 ) {
				$this->add( 'problem', '', $this->h1 . ' headings are h1.', 'Keep one; make the others h2.' );
			} elseif ( ! $this->h1 && $hidden ) {
				$this->add( 'problem', '', 'The page has no h1, and its title is hidden.', 'Set header_size "h1" on the main heading.' );
			} elseif ( $this->h1 && ! $hidden ) {
				$this->add( 'hint', '', 'Most themes also show the page title as h1 above your design.', 'Set hide_title, or the template elementor_header_footer, with wmc/elementor-update-page-settings.' );
			}
		}
		foreach ( $this->colors as $color => $ids ) {
			if ( count( $ids ) > 3 ) {
				$this->add( 'hint', '', $color . ' is written out in ' . count( $ids ) . ' elements.', 'Make it a site color with wmc/elementor-update-colors and link to it, so it can be changed in one place.' );
			}
		}
		if ( $doc->count() > 500 ) {
			$this->add( 'hint', '', $doc->count() . ' elements make the page slow to load and to edit.', 'Split it into several pages.' );
		}
		if ( $this->depth > 7 ) {
			$this->add( 'hint', '', 'Containers are nested ' . $this->depth . ' levels deep.', 'Remove containers that hold only one container.' );
		}
	}
}
