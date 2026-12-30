<?php
/**
 * SVG uploads. An SVG can carry scripts, so every file is cleaned before it is stored:
 * only known drawing elements and harmless attributes stay.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Module_Svg {

	const MAX_BYTES = 2097152;

	const ELEMENTS = array(
		'svg', 'g', 'defs', 'symbol', 'use', 'title', 'desc', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon',
		'text', 'tspan', 'textPath', 'image', 'style', 'linearGradient', 'radialGradient', 'stop', 'clipPath', 'mask', 'pattern', 'marker', 'filter',
		'feBlend', 'feColorMatrix', 'feComponentTransfer', 'feComposite', 'feConvolveMatrix', 'feDiffuseLighting', 'feDisplacementMap', 'feDistantLight',
		'feDropShadow', 'feFlood', 'feFuncA', 'feFuncB', 'feFuncG', 'feFuncR', 'feGaussianBlur', 'feMerge', 'feMergeNode', 'feMorphology', 'feOffset',
		'fePointLight', 'feSpecularLighting', 'feSpotLight', 'feTile', 'feTurbulence',
		'animate', 'animateTransform', 'animateMotion', 'mpath', 'set', 'switch',
	);

	public static function info() {
		return array(
			'title'  => 'SVG uploads',
			'icon'   => 'art',
			'colour' => 'amber',
			'desc'   => 'Allows logos and icons as SVG in the media library. Scripts and links to other sites are removed from every file.',
			'fields' => array(
				'everyone' => array( 'label' => 'Also allow authors and editors', 'type' => 'checkbox', 'default' => 0, 'help' => 'Otherwise only administrators can upload SVG files.' ),
			),
		);
	}

	public static function boot() {
		add_filter( 'upload_mimes', array( self::class, 'allow' ), 20, 2 );
		add_filter( 'wp_check_filetype_and_ext', array( self::class, 'recognise' ), 20, 3 );
		add_filter( 'wp_handle_upload_prefilter', array( self::class, 'clean_upload' ) );
		add_filter( 'wp_handle_sideload_prefilter', array( self::class, 'clean_upload' ) );
		add_filter( 'wp_generate_attachment_metadata', array( self::class, 'size' ), 10, 2 );
	}

	private static function may() {
		return current_user_can( 'manage_options' ) || ( WMC_Modules::get( 'svg', 'everyone' ) && current_user_can( 'upload_files' ) );
	}

	public static function allow( $mimes ) {
		if ( self::may() && class_exists( 'DOMDocument' ) ) {
			$mimes['svg'] = 'image/svg+xml';
		}
		return $mimes;
	}

	/** Servers often take an SVG for plain text or HTML. The cleaning step still decides whether it is one. */
	public static function recognise( $data, $file, $filename ) {
		if ( empty( $data['type'] ) && preg_match( '#\.svg$#i', (string) $filename ) && self::may() && class_exists( 'DOMDocument' ) && is_readable( $file )
			&& false !== stripos( (string) file_get_contents( $file, false, null, 0, 20000 ), '<svg' ) ) {
			$data = array( 'ext' => 'svg', 'type' => 'image/svg+xml', 'proper_filename' => $data['proper_filename'] ?? false );
		}
		return $data;
	}

	public static function clean_upload( $file ) {
		if ( ! empty( $file['error'] ) || ! preg_match( '#\.svgz?$#i', trim( (string) ( $file['name'] ?? '' ) ) ) ) {
			return $file;
		}
		$clean = self::may() && filesize( $file['tmp_name'] ) <= self::MAX_BYTES ? self::clean( (string) file_get_contents( $file['tmp_name'] ) ) : null;
		if ( null === $clean || false === file_put_contents( $file['tmp_name'], $clean ) ) {
			$file['error'] = 'This SVG cannot be used. It must be a valid, uncompressed SVG file of at most 2 MB.';
			return $file;
		}
		$file['size'] = strlen( $clean );
		return $file;
	}

	/** Returns the cleaned file, or null when it is not a usable SVG. */
	public static function clean( $xml ) {
		$xml = trim( (string) preg_replace( '#^\xEF\xBB\xBF#', '', $xml ) );
		// Entities could smuggle anything past the checks below, or blow up the memory.
		if ( '' === $xml || ! class_exists( 'DOMDocument' ) || preg_match( '#<!ENTITY|<!DOCTYPE[^>]*\[#i', $xml ) || ! preg_match( '##u', $xml ) ) {
			return null;
		}
		$xml = (string) preg_replace( '#<!DOCTYPE[^>]*>#i', '', $xml );

		$before = libxml_use_internal_errors( true );
		$doc    = new DOMDocument();
		$loaded = $doc->loadXML( $xml, LIBXML_NONET | LIBXML_NOBLANKS );
		libxml_clear_errors();
		libxml_use_internal_errors( $before );
		$root = $loaded ? $doc->documentElement : null;
		if ( ! $root || 'svg' !== $root->localName || 'http://www.w3.org/2000/svg' !== $root->namespaceURI ) {
			return null;
		}
		self::clean_node( $root );
		$out = $doc->saveXML( $root );
		return is_string( $out ) && '' !== $out ? $out : null;
	}

	private static function clean_node( DOMElement $node ) {
		foreach ( iterator_to_array( $node->attributes ) as $attribute ) {
			if ( ! self::attribute_is_safe( $attribute ) ) {
				$node->removeAttributeNode( $attribute );
			}
		}
		foreach ( iterator_to_array( $node->childNodes ) as $child ) {
			if ( $child instanceof DOMElement ) {
				$known = 'http://www.w3.org/2000/svg' === $child->namespaceURI && in_array( $child->localName, self::ELEMENTS, true );
				// Animations may move shapes, not links or event handlers.
				$target = strtolower( (string) preg_replace( '#\s+#', '', $child->getAttribute( 'attributeName' ) ) );
				if ( ! $known || preg_match( '#^(on|(xlink:)?href$|style$)#', $target ) || ( 'style' === $child->localName && ! self::css_is_safe( $child->textContent ) ) ) {
					$node->removeChild( $child );
					continue;
				}
				self::clean_node( $child );
			} elseif ( ! $child instanceof DOMText ) { // Comments and processing instructions. CDATA is a kind of text.
				$node->removeChild( $child );
			}
		}
	}

	private static function attribute_is_safe( DOMAttr $attribute ) {
		$name  = strtolower( $attribute->localName );
		$space = (string) $attribute->namespaceURI;
		$value = (string) preg_replace( '#[\s\x00-\x20]+#', '', $attribute->value );
		if ( 0 === strpos( $name, 'on' ) || ! in_array( $space, array( '', 'http://www.w3.org/1999/xlink', 'http://www.w3.org/XML/1998/namespace' ), true ) || 'base' === $name ) {
			return false;
		}
		if ( 'href' === $name || 'src' === $name ) {
			return (bool) preg_match( '#^(\#|data:image/(png|jpe?g|gif|webp);base64,)#i', $value );
		}
		return ! preg_match( '#(java|vb|live)script:|data:text|<#i', $value ) && self::css_is_safe( $attribute->value );
	}

	/** Used for style blocks and for attributes that take CSS, such as fill="url(#a)". */
	private static function css_is_safe( $css ) {
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', (string) $css );
		if ( false !== strpos( $css, '\\' ) || preg_match( '#@import|expression\s*\(|behaviou?r\s*:|-moz-binding|javascript:|image-set\s*\(|</|<!#i', $css ) ) {
			return false;
		}
		preg_match_all( '#url\s*\(\s*["\']?\s*(.)#is', $css, $targets );
		return ! array_diff( $targets[1], array( '#' ) );
	}

	/** Without a size, themes show an SVG one pixel wide. */
	public static function size( $metadata, $id ) {
		if ( 'image/svg+xml' !== get_post_mime_type( $id ) || ! empty( $metadata['width'] ) ) {
			return $metadata;
		}
		$file = (string) get_attached_file( $id );
		$head = is_readable( $file ) ? (string) file_get_contents( $file, false, null, 0, 5000 ) : '';
		if ( ! preg_match( '#<svg\b[^>]*>#i', $head, $tag ) ) {
			return $metadata;
		}
		$size = array();
		foreach ( array( 'width', 'height' ) as $side ) {
			$size[ $side ] = preg_match( '#\s' . $side . '="([\d.]+)(px)?"#i', $tag[0], $found ) ? (int) round( (float) $found[1] ) : 0;
		}
		if ( ( ! $size['width'] || ! $size['height'] ) && preg_match( '#\sviewBox="[\d.\s,-]*?[\s,]([\d.]+)[\s,]+([\d.]+)\s*"#i', $tag[0], $box ) ) {
			$size = array( 'width' => (int) round( (float) $box[1] ), 'height' => (int) round( (float) $box[2] ) );
		}
		if ( $size['width'] && $size['height'] ) {
			$metadata = array_merge( (array) $metadata, $size, array( 'file' => _wp_relative_upload_path( $file ) ) );
		}
		return $metadata;
	}
}
