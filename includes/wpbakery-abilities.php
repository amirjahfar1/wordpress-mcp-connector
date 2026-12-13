<?php
/**
 * WPBakery Page Builder abilities: inspect a page as an element tree and edit ONE element at a time.
 *
 * Every write splices only the targeted byte span of post_content, so all other bytes stay as they were.
 *
 * Encodings handled here (read from a public, unofficial mirror of the WPBakery source):
 *  - inside attributes: `` = double quote, `{` = [, `}` = ]
 *  - vc_raw_html / vc_raw_js body: base64( rawurlencode( text ) )
 *  - vc_link: url:..|title:..|target:..|rel:..  with every part rawurlencoded
 * Anything else that is encoded (param_group, #E-8_ values) is refused, never guessed.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_WPBakery {

	const ROW_TAGS    = array( 'vc_row', 'vc_row_inner' );
	const COLUMN_TAGS = array( 'vc_column', 'vc_column_inner' );
	const TAB_PARENTS = array( 'vc_tta_tabs', 'vc_tta_tour', 'vc_tta_accordion', 'vc_tta_pageable', 'vc_tta_toggle' );
	const CONTAINERS  = array(
		'vc_section', 'vc_row', 'vc_row_inner', 'vc_column', 'vc_column_inner',
		'vc_tta_tabs', 'vc_tta_tour', 'vc_tta_accordion', 'vc_tta_pageable', 'vc_tta_toggle', 'vc_tta_section',
	);
	const RAW_TAGS    = array( 'vc_raw_html', 'vc_raw_js' );

	public static function init() {
		add_action( 'wmc_register_tools', array( self::class, 'register' ) );
		add_filter( 'wmc_settings_sections', array( self::class, 'settings_section' ) );
	}

	private static function active() {
		return defined( 'WPB_VC_VERSION' );
	}

	public static function settings_section( $sections ) {
		if ( ! self::active() ) {
			return $sections;
		}
		$sections[] = array(
			'id'        => 'wpbakery',
			'title'     => 'WPBakery',
			'icon'      => '🧱',
			'abilities' => array(
				array( 'label' => 'Read Page Structure / Elements', 'slug' => 'wmc/wpbakery-inspect · get-element · list-elements · get-element-schema', 'desc' => 'Read a WPBakery page as an element tree and see which elements and parameters exist.', 'badge' => 'read', 'key' => array( 'wpbakery', 'read' ), 'default' => 1 ),
				array( 'label' => 'Update One Element', 'slug' => 'wmc/wpbakery-update-element', 'desc' => 'Change the attributes or text of a single element. Everything else on the page stays byte for byte.', 'badge' => 'write', 'key' => array( 'wpbakery', 'update' ), 'default' => 1 ),
				array( 'label' => 'Add / Move Element', 'slug' => 'wmc/wpbakery-add-element · move-element', 'desc' => 'Insert a new element or move an existing one.', 'badge' => 'write', 'key' => array( 'wpbakery', 'structure' ), 'default' => 1 ),
				array( 'label' => 'Remove Element', 'slug' => 'wmc/wpbakery-remove-element', 'desc' => 'Remove one element and everything inside it.', 'badge' => 'danger', 'key' => array( 'wpbakery', 'remove' ), 'default' => 0 ),
			),
		);
		return $sections;
	}

	// ------------------------------------------------------------------
	//  Registration
	// ------------------------------------------------------------------

	public static function register() {
		if ( ! self::active() || ! class_exists( 'WMC_Tool' ) ) {
			return;
		}

		$post_id = array( 'type' => 'integer', 'minimum' => 1, 'description' => 'ID of the post or page.' );
		$path    = array( 'type' => 'string', 'description' => 'Element id from wpbakery-inspect, e.g. "0.1.0".' );
		$write   = array(
			'post_id'            => $post_id,
			'content_hash'       => array( 'type' => 'string', 'description' => 'content_hash from wpbakery-inspect. Stale hashes are refused.' ),
			'dry_run'            => array( 'type' => 'boolean', 'description' => 'Preview the change without saving.' ),
			'confirm_front_page' => array( 'type' => 'boolean', 'description' => 'Required to save the site front page. Only set after the user agreed.' ),
		);
		$attributes = array(
			'type'                 => 'object',
			'additionalProperties' => true,
			'description'          => 'Attribute name => plain (unencoded) value. null removes the attribute. vc_link params accept {url,title,target,rel}.',
		);
		$position = array( 'type' => 'integer', 'minimum' => 0, 'description' => 'Index among the new parent\'s children. Omit to append.' );
		$parent   = array( 'type' => 'string', 'description' => 'Path of the parent element. Empty string = top level of the page.' );

		self::tool( 'inspect', 'WPBakery: Inspect Page', 'Read a WPBakery page as a tree of elements with path ids, attributes, text preview and the content_hash needed for writes.', 'read', array( 'post_id' => $post_id ), array( 'post_id' ) );
		self::tool( 'get-element', 'WPBakery: Get Element', 'Full raw shortcode, attributes and inner content of one element.', 'read', array( 'post_id' => $post_id, 'path' => $path ), array( 'post_id', 'path' ) );
		self::tool( 'list-elements', 'WPBakery: List Elements', 'Elements available on this site.', 'read', array( 'search' => array( 'type' => 'string' ) ), array() );
		self::tool( 'get-element-schema', 'WPBakery: Element Schema', 'Parameters of one element type.', 'read', array( 'tag' => array( 'type' => 'string' ) ), array( 'tag' ) );

		self::tool(
			'update-element',
			'WPBakery: Update Element',
			'Change attributes and/or inner text of ONE element. Run wpbakery-inspect first.',
			'update',
			$write + array(
				'path'       => $path,
				'attributes' => $attributes,
				'text'       => array( 'type' => 'string', 'description' => 'New inner text/HTML of a non-container element. For vc_raw_html / vc_raw_js send plain code.' ),
			),
			array( 'post_id', 'content_hash', 'path' )
		);
		self::tool(
			'add-element',
			'WPBakery: Add Element',
			'Insert one new element. Rows are created with one empty column.',
			'structure',
			$write + array(
				'parent'     => $parent,
				'position'   => $position,
				'tag'        => array( 'type' => 'string' ),
				'attributes' => $attributes,
				'text'       => array( 'type' => 'string' ),
			),
			array( 'post_id', 'content_hash', 'parent', 'tag' )
		);
		self::tool(
			'move-element',
			'WPBakery: Move Element',
			'Move one element (with its children) to another place on the same page.',
			'structure',
			$write + array( 'path' => $path, 'parent' => $parent, 'position' => $position ),
			array( 'post_id', 'content_hash', 'path', 'parent' )
		);
		self::tool(
			'remove-element',
			'WPBakery: Remove Element',
			'Remove one element and everything inside it.',
			'remove',
			$write + array( 'path' => $path ),
			array( 'post_id', 'content_hash', 'path' )
		);
	}

	private static function tool( $slug, $label, $description, $operation, array $properties, array $required ) {
		$method = str_replace( '-', '_', $slug );

		WMC_Tool::register(
			'wmc/wpbakery-' . $slug,
			array(
				'label'       => $label,
				'description' => $description,
				'properties'  => $properties,
				'required'    => $required,
				'toggle'      => array( 'wpbakery', $operation ),
				'readonly'    => 'read' === $operation,
				'destructive' => 'remove' === $operation,
				'permission'  => function ( $input = array() ) use ( $properties ) {
					if ( ! isset( $properties['post_id'] ) ) {
						return current_user_can( 'edit_posts' );
					}
					$input = (array) $input;
					return current_user_can( 'edit_post', (int) ( $input['post_id'] ?? 0 ) );
				},
				'execute'     => array( self::class, $method ),
			)
		);
	}

	// ------------------------------------------------------------------
	//  Read tools
	// ------------------------------------------------------------------

	public static function inspect( array $input ) {
		$post = self::load_post( $input );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		self::map_all();
		$doc = self::parse( $post->post_content );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}

		return array(
			'post_id'       => $post->ID,
			'title'         => $post->post_title,
			'status'        => $post->post_status,
			'is_front_page' => self::is_front_page( $post->ID ),
			'content_hash'  => self::hash( $post->post_content ),
			'element_count' => count( $doc['nodes'] ),
			'elements'      => self::tree( $post->post_content, $doc, $doc['roots'] ),
			'warnings'      => $doc['warnings'],
		);
	}

	public static function get_element( array $input ) {
		$post = self::load_post( $input );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		self::map_all();
		$doc = self::parse( $post->post_content );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		$node = self::find( $doc, $input['path'] ?? '' );
		if ( is_wp_error( $node ) ) {
			return $node;
		}

		return array(
			'post_id'      => $post->ID,
			'content_hash' => self::hash( $post->post_content ),
			'element'      => self::describe( $post->post_content, $doc, $node ),
		);
	}

	public static function list_elements( array $input ) {
		self::map_all();
		$all = self::all_maps();
		if ( ! $all ) {
			return WMC_Tool::error( 'wmc_wpb_no_map', 'WPBakery returned no element definitions in this request.', 'use wpbakery-inspect on an existing page to see the elements it uses.' );
		}

		$search = strtolower( trim( (string) ( $input['search'] ?? '' ) ) );
		$items  = array();
		foreach ( $all as $tag => $map ) {
			$name = (string) ( $map['name'] ?? $tag );
			if ( '' !== $search && false === strpos( strtolower( $tag . ' ' . $name ), $search ) ) {
				continue;
			}
			$items[] = array(
				'tag'         => $tag,
				'name'        => $name,
				'category'    => $map['category'] ?? '',
				'description' => $map['description'] ?? '',
				'container'   => self::is_container( $tag ),
			);
		}
		return array( 'count' => count( $items ), 'elements' => $items );
	}

	public static function get_element_schema( array $input ) {
		self::map_all();
		$tag = (string) ( $input['tag'] ?? '' );
		$map = self::map_of( $tag );
		if ( ! $map ) {
			return WMC_Tool::error( 'wmc_wpb_unknown_element', 'No WPBakery definition for "' . $tag . '".', 'call wpbakery-list-elements.' );
		}

		$params = array();
		foreach ( (array) ( $map['params'] ?? array() ) as $param ) {
			if ( empty( $param['param_name'] ) ) {
				continue;
			}
			$type    = (string) ( $param['type'] ?? '' );
			$entry   = array(
				'name'    => $param['param_name'],
				'type'    => $type,
				'label'   => $param['heading'] ?? '',
				'group'   => $param['group'] ?? '',
				'default' => $param['std'] ?? null,
			);
			if ( isset( $param['value'] ) && in_array( $type, array( 'dropdown', 'checkbox' ), true ) ) {
				$entry['options'] = $param['value'];
			}
			if ( 'param_group' === $type ) {
				$entry['editable'] = false;
			}
			$params[] = $entry;
		}

		return array(
			'tag'       => $tag,
			'name'      => $map['name'] ?? $tag,
			'container' => self::is_container( $tag ),
			'as_parent' => $map['as_parent'] ?? null,
			'as_child'  => $map['as_child'] ?? null,
			'params'    => $params,
		);
	}

	// ------------------------------------------------------------------
	//  Write tools
	// ------------------------------------------------------------------

	public static function update_element( array $input ) {
		$context = self::begin_write( $input );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		list( $post, $content, $doc ) = $context;

		$node = self::find( $doc, $input['path'] ?? '' );
		if ( is_wp_error( $node ) ) {
			return $node;
		}

		$attributes = (array) ( $input['attributes'] ?? array() );
		$has_text   = array_key_exists( 'text', $input );
		if ( ! $attributes && ! $has_text ) {
			return WMC_Tool::error( 'wmc_wpb_nothing', 'Nothing to change.', 'send attributes and/or text.' );
		}

		$tag     = $node['tag'];
		$splices = array();

		if ( $attributes ) {
			$new_atts = self::edit_attributes( $tag, $node['atts'], $attributes );
			if ( is_wp_error( $new_atts ) ) {
				return $new_atts;
			}
			$splices[] = array( $node['atts_start'], strlen( $node['atts'] ), $new_atts );
		}

		if ( $has_text ) {
			if ( ! $node['closed'] ) {
				return WMC_Tool::error( 'wmc_wpb_no_body', $tag . ' at ' . $node['path'] . ' has no closing tag, so it has no inner text.', 'change its attributes instead.' );
			}
			if ( self::is_container( $tag ) || self::has_builder_children( $doc, $node ) ) {
				return WMC_Tool::error( 'wmc_wpb_container', $tag . ' is a container; its text cannot be replaced.', 'target one of its child elements.' );
			}
			$old  = substr( $content, $node['content_start'], $node['content_end'] - $node['content_start'] );
			$body = self::encode_body( $tag, (string) $input['text'], $old );
			if ( is_wp_error( $body ) ) {
				return $body;
			}
			$splices[] = array( $node['content_start'], strlen( $old ), $body );
		}

		// Apply from the end so earlier offsets stay valid.
		usort(
			$splices,
			function ( $a, $b ) {
				return $b[0] - $a[0];
			}
		);
		$new   = $content;
		$delta = 0;
		foreach ( $splices as $splice ) {
			$new    = substr_replace( $new, $splice[2], $splice[0], $splice[1] );
			$delta += strlen( $splice[2] ) - $splice[1];
		}

		$new_doc = self::parse( $new );
		if ( is_wp_error( $new_doc ) ) {
			return $new_doc;
		}
		$new_node = self::find( $new_doc, $node['path'] );
		$outside  = count( $doc['nodes'] ) - self::descendants( $doc, $node );
		if ( is_wp_error( $new_node )
			|| $new_node['tag'] !== $tag
			|| $new_node['start'] !== $node['start']
			|| $new_node['end'] !== $node['end'] + $delta
			|| count( $new_doc['nodes'] ) - self::descendants( $new_doc, $new_node ) !== $outside ) {
			return self::structure_error();
		}

		return self::commit(
			$input,
			$post,
			$content,
			$new,
			$doc,
			$new_doc,
			array(
				'before' => substr( $content, $node['start'], $node['end'] - $node['start'] ),
				'after'  => substr( $new, $new_node['start'], $new_node['end'] - $new_node['start'] ),
				'path'   => $node['path'],
			)
		);
	}

	public static function add_element( array $input ) {
		$context = self::begin_write( $input );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		list( $post, $content, $doc ) = $context;

		$tag = (string) ( $input['tag'] ?? '' );
		if ( ! preg_match( '/^[A-Za-z][A-Za-z0-9_\-]*$/D', $tag ) ) {
			return WMC_Tool::error( 'wmc_wpb_bad_tag', 'Invalid element tag.', 'call wpbakery-list-elements.' );
		}
		if ( ! self::map_of( $tag ) && ! shortcode_exists( $tag ) ) {
			return WMC_Tool::error( 'wmc_wpb_unknown_element', '"' . $tag . '" is not an element on this site.', 'call wpbakery-list-elements.' );
		}

		$parent = self::resolve_parent( $doc, (string) ( $input['parent'] ?? '' ) );
		if ( is_wp_error( $parent ) ) {
			return $parent;
		}
		$allowed = self::check_nesting( $parent, $tag );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$attributes = (array) ( $input['attributes'] ?? array() );
		if ( 'vc_tta_section' === $tag && empty( $attributes['tab_id'] ) ) {
			$attributes['tab_id'] = time() . '-' . substr( md5( uniqid( '', true ) ), 0, 8 );
		}
		$atts = self::edit_attributes( $tag, '', $attributes );
		if ( is_wp_error( $atts ) ) {
			return $atts;
		}

		$text  = (string) ( $input['text'] ?? '' );
		$inner = '';
		if ( '' !== $text ) {
			if ( self::is_container( $tag ) ) {
				return WMC_Tool::error( 'wmc_wpb_container', $tag . ' is a container and takes no text.', 'add it first, then add a child such as vc_column_text.' );
			}
			$inner = self::encode_body( $tag, $text, '' );
			if ( is_wp_error( $inner ) ) {
				return $inner;
			}
		} elseif ( 'vc_row' === $tag ) {
			$inner = '[vc_column][/vc_column]';
		} elseif ( 'vc_row_inner' === $tag ) {
			$inner = '[vc_column_inner][/vc_column_inner]';
		} elseif ( 'vc_section' === $tag ) {
			$inner = '[vc_row][vc_column][/vc_column][/vc_row]';
		}

		$needs_close = '' !== $inner
			|| self::is_container( $tag )
			|| self::has_content_param( $tag )
			|| false !== strpos( $content, '[/' . $tag . ']' );
		$fragment    = '[' . $tag . $atts . ']' . ( $needs_close ? $inner . '[/' . $tag . ']' : '' );

		$position = isset( $input['position'] ) ? (int) $input['position'] : null;
		$offset   = self::insert_offset( $content, $doc, $parent, $position, null );
		$new      = substr_replace( $content, $fragment, $offset, 0 );

		$new_doc = self::parse( $new );
		if ( is_wp_error( $new_doc ) ) {
			return $new_doc;
		}
		$added = self::node_at( $new_doc, $offset );
		if ( ! $added
			|| $added['end'] !== $offset + strlen( $fragment )
			|| count( $new_doc['nodes'] ) !== count( $doc['nodes'] ) + 1 + self::descendants( $new_doc, $added ) ) {
			return self::structure_error();
		}

		return self::commit(
			$input,
			$post,
			$content,
			$new,
			$doc,
			$new_doc,
			array( 'before' => '', 'after' => $fragment, 'path' => $added['path'] ),
			self::column_notes( array( $tag ) )
		);
	}

	public static function move_element( array $input ) {
		$context = self::begin_write( $input );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		list( $post, $content, $doc ) = $context;

		$node = self::find( $doc, $input['path'] ?? '' );
		if ( is_wp_error( $node ) ) {
			return $node;
		}
		$parent = self::resolve_parent( $doc, (string) ( $input['parent'] ?? '' ) );
		if ( is_wp_error( $parent ) ) {
			return $parent;
		}
		if ( $parent && $parent['start'] >= $node['start'] && $parent['start'] < $node['end'] ) {
			return WMC_Tool::error( 'wmc_wpb_cycle', 'An element cannot be moved inside itself.', 'choose another parent.' );
		}
		$allowed = self::check_nesting( $parent, $node['tag'] );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$old_parent  = null === $node['parent'] ? null : $doc['nodes'][ $node['parent'] ];
		$same_parent = ( $old_parent ? $old_parent['start'] : -1 ) === ( $parent ? $parent['start'] : -1 );
		if ( ! $same_parent ) {
			$last = self::check_last_column( $doc, $node );
			if ( is_wp_error( $last ) ) {
				return $last;
			}
		}

		$raw      = substr( $content, $node['start'], $node['end'] - $node['start'] );
		$position = isset( $input['position'] ) ? (int) $input['position'] : null;
		$offset   = self::insert_offset( $content, $doc, $parent, $position, $node );
		if ( $offset > $node['start'] && $offset < $node['end'] ) {
			return self::structure_error();
		}
		if ( $offset >= $node['end'] ) {
			$offset -= strlen( $raw );
		}
		$without = substr_replace( $content, '', $node['start'], strlen( $raw ) );
		$new     = substr_replace( $without, $raw, $offset, 0 );

		$new_doc = self::parse( $new );
		if ( is_wp_error( $new_doc ) ) {
			return $new_doc;
		}
		$moved = self::node_at( $new_doc, $offset );
		if ( ! $moved || $moved['end'] !== $offset + strlen( $raw ) || count( $new_doc['nodes'] ) !== count( $doc['nodes'] ) ) {
			return self::structure_error();
		}

		return self::commit(
			$input,
			$post,
			$content,
			$new,
			$doc,
			$new_doc,
			array( 'before' => $raw, 'after' => $raw, 'path' => $moved['path'], 'moved_from' => $node['path'] ),
			self::column_notes( array( $node['tag'] ) )
		);
	}

	public static function remove_element( array $input ) {
		$context = self::begin_write( $input );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		list( $post, $content, $doc ) = $context;

		$node = self::find( $doc, $input['path'] ?? '' );
		if ( is_wp_error( $node ) ) {
			return $node;
		}
		$last = self::check_last_column( $doc, $node );
		if ( is_wp_error( $last ) ) {
			return $last;
		}

		$raw = substr( $content, $node['start'], $node['end'] - $node['start'] );
		$new = substr_replace( $content, '', $node['start'], strlen( $raw ) );

		$new_doc = self::parse( $new );
		if ( is_wp_error( $new_doc ) ) {
			return $new_doc;
		}
		if ( count( $new_doc['nodes'] ) !== count( $doc['nodes'] ) - 1 - self::descendants( $doc, $node ) ) {
			return self::structure_error();
		}

		return self::commit(
			$input,
			$post,
			$content,
			$new,
			$doc,
			$new_doc,
			array( 'before' => $raw, 'after' => '', 'path' => null, 'removed_path' => $node['path'] ),
			self::column_notes( array( $node['tag'] ) )
		);
	}

	// ------------------------------------------------------------------
	//  Write pipeline
	// ------------------------------------------------------------------

	private static function load_post( array $input ) {
		$post = get_post( (int) ( $input['post_id'] ?? 0 ) );
		if ( ! $post || 'revision' === $post->post_type ) {
			return WMC_Tool::error( 'wmc_wpb_not_found', 'Post not found.', 'check the post_id.' );
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return WMC_Tool::error( 'wmc_forbidden', 'You cannot edit this post.' );
		}
		return $post;
	}

	/** Returns array( post, content, parsed doc ) or WP_Error. */
	private static function begin_write( array $input ) {
		$post = self::load_post( $input );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( 'trash' === $post->post_status ) {
			return WMC_Tool::error( 'wmc_wpb_trashed', 'This post is in the trash.' );
		}
		$content = $post->post_content;
		if ( ! hash_equals( self::hash( $content ), (string) ( $input['content_hash'] ?? '' ) ) ) {
			return WMC_Tool::error( 'wmc_wpb_stale', 'content_hash does not match the current page.', 'run wpbakery-inspect again, re-check the element path, and retry with the new hash.' );
		}
		self::map_all();
		$doc = self::parse( $content );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		return array( $post, $content, $doc );
	}

	private static function commit( array $input, $post, $old, $new, array $doc, array $new_doc, array $change, array $notes = array() ) {
		if ( count( $new_doc['warnings'] ) > count( $doc['warnings'] ) ) {
			return self::structure_error();
		}
		if ( $new === $old ) {
			return array( 'changed' => false, 'content_hash' => self::hash( $old ), 'message' => 'The page already matches; nothing was saved.' );
		}

		// Refuse if any save filter (kses for users without unfiltered_html, etc.) would alter the page.
		$filtered = wp_unslash( apply_filters( 'content_save_pre', wp_slash( $new ) ) );
		if ( $filtered !== $new ) {
			return WMC_Tool::error( 'wmc_wpb_would_corrupt', 'WordPress would alter the page content on save (HTML filtering for this user, or a plugin), so nothing was saved.', 'connect with a user that has the unfiltered_html capability, or remove the disallowed HTML from your change.' );
		}

		$front = self::is_front_page( $post->ID );

		if ( ! empty( $input['dry_run'] ) ) {
			return array(
				'dry_run'                  => true,
				'changed'                  => false,
				'content_hash'             => self::hash( $old ),
				'is_front_page'            => $front,
				'would_change'             => $change,
				'notes'                    => $notes,
			);
		}

		if ( $front && ! rest_sanitize_boolean( $input['confirm_front_page'] ?? false ) ) {
			return WMC_Tool::error( 'wmc_wpb_front_page', 'This is the site front page.', 'ask the user to confirm, then retry with confirm_front_page=true.' );
		}

		if ( ! function_exists( 'wp_check_post_lock' ) ) {
			require_once ABSPATH . 'wp-admin/includes/post.php';
		}
		if ( wp_check_post_lock( $post->ID ) ) {
			return WMC_Tool::error( 'wmc_wpb_locked', 'Another user has this page open in the editor.', 'ask them to close it, then inspect again.' );
		}

		$revision_id = self::ensure_revision( $post );
		if ( is_wp_error( $revision_id ) ) {
			return $revision_id;
		}

		$saved = wp_update_post( wp_slash( array( 'ID' => $post->ID, 'post_content' => $new ) ), true );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		clean_post_cache( $post->ID );
		$stored = get_post_field( 'post_content', $post->ID, 'raw' );
		if ( $stored !== $new ) {
			global $wpdb;
			$wpdb->update( $wpdb->posts, array( 'post_content' => $old ), array( 'ID' => $post->ID ) );
			clean_post_cache( $post->ID );
			return WMC_Tool::error( 'wmc_wpb_mismatch', 'The saved content differed from the intended content, so the previous content was restored.', 'inspect the page again and tell the user a plugin or database setting rewrites content on save.' );
		}

		$css = self::regenerate_css( $post->ID, $new );

		$element = null;
		if ( null !== $change['path'] ) {
			$node = self::find( $new_doc, $change['path'] );
			if ( ! is_wp_error( $node ) ) {
				$element = self::describe( $stored, $new_doc, $node );
			}
		}

		return array(
			'changed'         => true,
			'post_id'         => $post->ID,
			'content_hash'    => self::hash( $stored ),
			'revision_id'     => $revision_id,
			'css_regenerated' => $css,
			'element'         => $element,
			'change'          => $change,
			'notes'           => $notes,
		);
	}

	/** A revision holding the current content must exist before anything changes. */
	private static function ensure_revision( $post ) {
		if ( ! wp_revisions_enabled( $post ) ) {
			return WMC_Tool::error( 'wmc_wpb_no_revisions', 'Revisions are disabled for this post, so there would be no way back.', 'ask the site owner to enable revisions.' );
		}
		wp_save_post_revision( $post->ID );
		$revisions = wp_get_post_revisions( $post->ID, array( 'posts_per_page' => 5 ) );
		foreach ( $revisions as $revision ) {
			if ( $revision->post_content === $post->post_content ) {
				return $revision->ID;
			}
		}
		return WMC_Tool::error( 'wmc_wpb_no_revision', 'Could not create a revision of the current content, so nothing was changed.', 'open the page in wp-admin and click Update once, then retry.' );
	}

	/** True only when WPBakery's own CSS builder ran and the result is consistent with the content. */
	private static function regenerate_css( $post_id, $content ) {
		try {
			$base = null;
			if ( function_exists( 'visual_composer' ) ) {
				$base = visual_composer();
			} elseif ( function_exists( 'vc_manager' ) && method_exists( vc_manager(), 'vc' ) ) {
				$base = vc_manager()->vc();
			}
			if ( ! is_object( $base ) ) {
				return false;
			}
			if ( method_exists( $base, 'buildShortcodesCss' ) ) {
				$base->buildShortcodesCss( $post_id, 'custom' );
				$base->buildShortcodesCss( $post_id, 'default' );
			} elseif ( method_exists( $base, 'buildShortcodesCustomCss' ) ) {
				$base->buildShortcodesCustomCss( $post_id );
			} else {
				return false;
			}
		} catch ( \Throwable $e ) {
			return false;
		}

		if ( false !== strpos( $content, '.vc_custom_' ) ) {
			return '' !== (string) get_post_meta( $post_id, '_wpb_shortcodes_custom_css', true );
		}
		return true;
	}

	// ------------------------------------------------------------------
	//  Parser
	// ------------------------------------------------------------------

	/**
	 * Flat node list plus tree links. Offsets are bytes.
	 * Opening tags are matched with get_shortcode_regex; pairing uses a stack so same-tag nesting works.
	 */
	private static function parse( $content ) {
		$doc  = array( 'nodes' => array(), 'roots' => array(), 'warnings' => array() );
		$tags = self::candidate_tags( $content );
		if ( ! $tags ) {
			return $doc;
		}

		$pattern = '/\A' . get_shortcode_regex( $tags ) . '/';
		$nodes   = array();
		$stack   = array();
		$length  = strlen( $content );
		$pos     = 0;

		while ( $pos < $length && false !== ( $pos = strpos( $content, '[', $pos ) ) ) {
			$close = strpos( $content, ']', $pos );
			if ( false === $close ) {
				break;
			}
			$chunk = substr( $content, $pos, $close - $pos + 1 );

			if ( preg_match( '/\A\[\/([A-Za-z0-9_\-]+)\]/', $chunk, $end_tag ) ) {
				if ( in_array( $end_tag[1], $tags, true ) ) {
					for ( $i = count( $stack ) - 1; $i >= 0; $i-- ) {
						if ( $nodes[ $stack[ $i ] ]['tag'] === $end_tag[1] ) {
							break;
						}
					}
					if ( $i < 0 ) {
						$doc['warnings'][] = 'Closing tag [/' . $end_tag[1] . '] has no opening tag.';
					} else {
						$index                           = $stack[ $i ];
						$nodes[ $index ]['closed']        = true;
						$nodes[ $index ]['content_end']   = $pos;
						$nodes[ $index ]['end']           = $pos + strlen( $end_tag[0] );
						$stack                           = array_slice( $stack, 0, $i );
					}
				}
				$pos += strlen( $end_tag[0] );
				continue;
			}

			$found = preg_match( $pattern, $chunk, $m, PREG_OFFSET_CAPTURE );
			if ( false === $found ) {
				return WMC_Tool::error( 'wmc_wpb_parse', 'The page could not be parsed safely (regex limit).', 'edit this page in WPBakery instead.' );
			}
			if ( ! $found || '' !== $m[1][0] ) {
				++$pos;
				continue;
			}
			// [[tag]] is an escaped, literal shortcode.
			if ( $pos > 0 && '[' === $content[ $pos - 1 ] && ']' === substr( $content, $close + 1, 1 ) ) {
				$pos = $close + 1;
				continue;
			}

			$open_end   = $pos + strlen( $m[0][0] );
			$self_slash = isset( $m[4] ) && '/' === $m[4][0];
			$nodes[]    = array(
				'tag'           => $m[2][0],
				'start'         => $pos,
				'atts_start'    => $pos + $m[3][1],
				'atts'          => $m[3][0],
				'content_start' => $open_end,
				'content_end'   => $open_end,
				'end'           => $open_end,
				'closed'        => false,
				'self_slash'    => $self_slash,
				'parent'        => null,
				'children'      => array(),
				'path'          => '',
			);
			if ( ! $self_slash ) {
				$stack[] = count( $nodes ) - 1;
			}
			$pos = $open_end;
		}

		// Link parents by containment, in document order.
		$ancestors = array();
		foreach ( $nodes as $index => $node ) {
			while ( $ancestors && $nodes[ end( $ancestors ) ]['content_end'] <= $node['start'] ) {
				array_pop( $ancestors );
			}
			if ( $ancestors ) {
				$parent                    = end( $ancestors );
				$nodes[ $index ]['parent'] = $parent;
				$nodes[ $index ]['path']   = $nodes[ $parent ]['path'] . '.' . count( $nodes[ $parent ]['children'] );
				$nodes[ $parent ]['children'][] = $index;
			} else {
				$nodes[ $index ]['path'] = (string) count( $doc['roots'] );
				$doc['roots'][]          = $index;
			}
			if ( $node['closed'] ) {
				$ancestors[] = $index;
			} elseif ( ! $node['self_slash'] && false !== strpos( $content, '[/' . $node['tag'] . ']', $node['end'] ) ) {
				// WordPress would pair this tag with that later closing tag.
				$doc['warnings'][] = 'Unclosed [' . $node['tag'] . '] is followed by a [/' . $node['tag'] . '] belonging to another element.';
			}
		}

		$doc['nodes'] = $nodes;
		return $doc;
	}

	/** Bracketed words that are really shortcodes, registered in this request or not. */
	private static function candidate_tags( $content ) {
		if ( ! preg_match_all( '/\[(\/?)([A-Za-z][A-Za-z0-9_\-]*)/', $content, $matches, PREG_SET_ORDER ) ) {
			return array();
		}
		$tags = array();
		foreach ( $matches as $match ) {
			$tag = $match[2];
			if ( '/' === $match[1] || shortcode_exists( $tag ) || false !== strpos( $tag, '_' ) || false !== strpos( $tag, '-' ) || self::map_of( $tag ) ) {
				$tags[ $tag ] = true;
			}
		}
		return array_keys( $tags );
	}

	private static function find( array $doc, $path ) {
		foreach ( $doc['nodes'] as $node ) {
			if ( $node['path'] === (string) $path ) {
				return $node;
			}
		}
		return WMC_Tool::error( 'wmc_wpb_no_element', 'No element at path "' . $path . '".', 'run wpbakery-inspect and use a path from it.' );
	}

	private static function node_at( array $doc, $offset ) {
		foreach ( $doc['nodes'] as $node ) {
			if ( $node['start'] === $offset ) {
				return $node;
			}
		}
		return null;
	}

	private static function descendants( array $doc, array $node ) {
		$count = 0;
		foreach ( $node['children'] as $child ) {
			$count += 1 + self::descendants( $doc, $doc['nodes'][ $child ] );
		}
		return $count;
	}

	private static function tree( $content, array $doc, array $indexes ) {
		$out = array();
		foreach ( $indexes as $index ) {
			$node  = $doc['nodes'][ $index ];
			$entry = array(
				'path'       => $node['path'],
				'tag'        => $node['tag'],
				'attributes' => (object) self::read_attributes( $node['atts'] ),
			);
			if ( $node['children'] ) {
				$entry['children'] = self::tree( $content, $doc, $node['children'] );
			} elseif ( $node['closed'] ) {
				$text = self::decoded_body( $content, $node );
				$text = trim( wp_strip_all_tags( $text ) );
				if ( '' !== $text ) {
					$entry['text_preview'] = wp_html_excerpt( $text, 120, '...' );
				}
			}
			$out[] = $entry;
		}
		return $out;
	}

	private static function describe( $content, array $doc, array $node ) {
		$out = array(
			'path'       => $node['path'],
			'tag'        => $node['tag'],
			'attributes' => (object) self::read_attributes( $node['atts'] ),
			'raw'        => substr( $content, $node['start'], $node['end'] - $node['start'] ),
			'has_body'   => $node['closed'],
			'children'   => count( $node['children'] ),
		);
		if ( $node['closed'] ) {
			$out['inner'] = substr( $content, $node['content_start'], $node['content_end'] - $node['content_start'] );
			if ( in_array( $node['tag'], self::RAW_TAGS, true ) ) {
				$out['inner_decoded'] = self::decoded_body( $content, $node );
			}
		}
		return $out;
	}

	private static function decoded_body( $content, array $node ) {
		$body = substr( $content, $node['content_start'], $node['content_end'] - $node['content_start'] );
		if ( in_array( $node['tag'], self::RAW_TAGS, true ) ) {
			$decoded = base64_decode( trim( wp_strip_all_tags( $body ) ), true );
			return false === $decoded ? '' : rawurldecode( $decoded );
		}
		return $body;
	}

	// ------------------------------------------------------------------
	//  Attributes and bodies
	// ------------------------------------------------------------------

	/** Attribute name => array( start, length, value start, value length, raw value ) within $atts. */
	private static function attribute_spans( $atts ) {
		preg_match_all( '/([\w\-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s\'"]+))(?=\s|$)|"[^"]*"|\'[^\']*\'/', $atts, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
		$spans = array();
		foreach ( $matches as $m ) {
			if ( ! isset( $m[1] ) ) {
				continue;
			}
			$value = '';
			foreach ( array( 2, 3, 4 ) as $group ) {
				if ( isset( $m[ $group ] ) && $m[ $group ][1] >= 0 && ( '' !== $m[ $group ][0] || 4 !== $group ) ) {
					$value = $m[ $group ][0];
					break;
				}
			}
			$spans[ strtolower( $m[1][0] ) ][] = array(
				'start'  => $m[0][1],
				'length' => strlen( $m[0][0] ),
				'raw'    => $value,
			);
		}
		return $spans;
	}

	private static function read_attributes( $atts ) {
		$out = array();
		foreach ( self::attribute_spans( $atts ) as $name => $list ) {
			$span         = end( $list );
			$out[ $name ] = str_replace( array( '`{`', '`}`', '``' ), array( '[', ']', '"' ), $span['raw'] );
		}
		return $out;
	}

	/** Returns the new attribute string. Untouched attributes keep their exact bytes. */
	private static function edit_attributes( $tag, $atts, array $changes ) {
		foreach ( $changes as $name => $value ) {
			$name = strtolower( (string) $name );
			if ( ! preg_match( '/^[a-z_][a-z0-9_\-]*$/D', $name ) ) {
				return WMC_Tool::error( 'wmc_wpb_bad_attribute', 'Invalid attribute name "' . $name . '".', 'call wpbakery-get-element-schema.' );
			}
			$spans = self::attribute_spans( $atts );
			$list  = $spans[ $name ] ?? array();
			if ( count( $list ) > 1 ) {
				return WMC_Tool::error( 'wmc_wpb_duplicate_attribute', 'Attribute "' . $name . '" appears more than once on this element.', 'fix it in the WPBakery editor.' );
			}
			$span = $list ? $list[0] : null;

			if ( null === $value ) {
				if ( $span ) {
					$before = substr( $atts, 0, $span['start'] );
					$atts   = rtrim( $before ) . substr( $atts, $span['start'] + $span['length'] );
				}
				continue;
			}

			$encoded = self::encode_attribute( $tag, $name, $value, $span ? $span['raw'] : '' );
			if ( is_wp_error( $encoded ) ) {
				return $encoded;
			}
			$pair = $name . '="' . $encoded . '"';
			if ( $span ) {
				$atts = substr_replace( $atts, $pair, $span['start'], $span['length'] );
			} else {
				$trimmed = rtrim( $atts );
				$atts    = $trimmed . ' ' . $pair . substr( $atts, strlen( $trimmed ) );
			}
		}
		return $atts;
	}

	private static function encode_attribute( $tag, $name, $value, $old_raw ) {
		$type = self::param_type( $tag, $name );

		if ( 'param_group' === $type || preg_match( '/^%5B(%7B|%5D)/i', $old_raw ) ) {
			return WMC_Tool::error( 'wmc_wpb_encoded', '"' . $name . '" is a grouped (param_group) value and is not safe to edit here.', 'ask the user to edit it in the WPBakery editor.' );
		}
		if ( 0 === strpos( $old_raw, '#E-8_' ) || 'textarea_raw_html' === $type || 'exploded_textarea_safe' === $type ) {
			return WMC_Tool::error( 'wmc_wpb_encoded', '"' . $name . '" is stored encoded and is not safe to edit here.', 'ask the user to edit it in the WPBakery editor.' );
		}

		$is_link = 'vc_link' === $type || 0 === strpos( $old_raw, 'url:' );
		if ( is_array( $value ) || is_object( $value ) ) {
			if ( ! $is_link && 'link' !== $name ) {
				return WMC_Tool::error( 'wmc_wpb_bad_value', '"' . $name . '" takes a text value.' );
			}
			$value = (array) $value;
			if ( array_diff( array_keys( $value ), array( 'url', 'title', 'target', 'rel' ) ) ) {
				return WMC_Tool::error( 'wmc_wpb_bad_value', 'A link accepts only url, title, target and rel.' );
			}
			$parts = array();
			foreach ( $value as $key => $part ) {
				$parts[] = $key . ':' . rawurlencode( (string) $part );
			}
			return implode( '|', $parts );
		}
		if ( $is_link && '' !== (string) $value && ! preg_match( '/^(url|title|target|rel):[^"\[\]\\\\]*$/D', (string) $value ) ) {
			return WMC_Tool::error( 'wmc_wpb_bad_value', '"' . $name . '" is a WPBakery link.', 'send it as an object: {"url":"...","title":"...","target":"_blank","rel":"nofollow"}.' );
		}

		$value = is_bool( $value ) ? ( $value ? 'true' : '' ) : (string) $value;

		if ( preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value ) ) {
			return WMC_Tool::error( 'wmc_wpb_bad_value', '"' . $name . '" contains control characters.' );
		}
		// WordPress empties attribute values holding an unclosed "<".
		if ( false !== strpos( $value, '<' ) && ! preg_match( '/^[^<]*+(?:<[^>]*+>[^<]*+)*+$/D', $value ) ) {
			return WMC_Tool::error( 'wmc_wpb_bad_value', '"' . $name . '" has an unclosed "<", which WordPress would discard.', 'write it as &lt;.' );
		}
		if ( 'css' === $name || 'css_editor' === $type ) {
			if ( '' !== $value && ! preg_match( '/^\.vc_custom_\d+\s*\{[^{}\[\]"\\\\]*\}$/D', $value ) ) {
				return WMC_Tool::error( 'wmc_wpb_bad_css', 'Design options must look like .vc_custom_1700000000000{margin-top: 10px !important;} with no quotes or brackets.' );
			}
			return $value;
		}

		$safe_type = 'textarea_safe' === $type || false !== strpos( $old_raw, '`{`' ) || false !== strpos( $old_raw, '`}`' );
		$brackets  = $safe_type ? array( '`{`', '`}`' ) : array( '&#91;', '&#93;' );

		// shortcode_parse_atts() runs stripcslashes(), so backslashes go in as entities.
		return str_replace(
			array( '\\', '"', '[', ']' ),
			array( '&#92;', '``', $brackets[0], $brackets[1] ),
			$value
		);
	}

	private static function encode_body( $tag, $text, $old ) {
		if ( in_array( $tag, self::RAW_TAGS, true ) ) {
			if ( ! current_user_can( 'unfiltered_html' ) ) {
				return WMC_Tool::error( 'wmc_wpb_unfiltered_html', 'Editing raw HTML/JS needs the unfiltered_html capability.' );
			}
			$current = trim( $old );
			if ( '' !== $current && false === base64_decode( $current, true ) ) {
				return WMC_Tool::error( 'wmc_wpb_encoded', 'The existing ' . $tag . ' body is not in the expected encoding.', 'ask the user to edit it in the WPBakery editor.' );
			}
			return base64_encode( rawurlencode( $text ) );
		}
		if ( 'textarea_raw_html' === self::param_type( $tag, 'content' ) || 0 === strpos( trim( $old ), '#E-8_' ) ) {
			return WMC_Tool::error( 'wmc_wpb_encoded', 'The body of ' . $tag . ' is stored encoded and is not safe to edit here.', 'ask the user to edit it in the WPBakery editor.' );
		}
		if ( preg_match( '/\[\/?vc_|\[\/?' . preg_quote( $tag, '/' ) . '(?![\w\-])/', $text ) ) {
			return WMC_Tool::error( 'wmc_wpb_shortcode_in_text', 'Text must not contain WPBakery shortcodes.', 'use wpbakery-add-element for new elements.' );
		}
		if ( '' === $old ) {
			return $text;
		}
		// Keep the original surrounding whitespace.
		preg_match( '/^\s*/', $old, $lead );
		preg_match( '/\s*$/', $old, $trail );
		return '' === trim( $old ) ? $text : $lead[0] . trim( $text ) . $trail[0];
	}

	// ------------------------------------------------------------------
	//  Structure rules
	// ------------------------------------------------------------------

	private static function resolve_parent( array $doc, $path ) {
		if ( '' === $path ) {
			return null;
		}
		$parent = self::find( $doc, $path );
		if ( ! is_wp_error( $parent ) && ! $parent['closed'] ) {
			return WMC_Tool::error( 'wmc_wpb_no_body', $parent['tag'] . ' cannot contain other elements.', 'choose a column as parent.' );
		}
		return $parent;
	}

	private static function check_nesting( $parent, $tag ) {
		$parent_tag = $parent ? $parent['tag'] : '';

		if ( '' === $parent_tag ) {
			$ok = 'vc_row' === $tag || 'vc_section' === $tag;
		} elseif ( 'vc_section' === $parent_tag ) {
			$ok = 'vc_row' === $tag;
		} elseif ( 'vc_row' === $parent_tag ) {
			$ok = 'vc_column' === $tag;
		} elseif ( 'vc_row_inner' === $parent_tag ) {
			$ok = 'vc_column_inner' === $tag;
		} elseif ( in_array( $parent_tag, self::TAB_PARENTS, true ) ) {
			$ok = 'vc_tta_section' === $tag;
		} elseif ( in_array( $tag, array( 'vc_section', 'vc_row', 'vc_column', 'vc_column_inner', 'vc_tta_section' ), true ) ) {
			$ok = false;
		} elseif ( 'vc_row_inner' === $tag ) {
			$ok = 'vc_column' === $parent_tag;
		} else {
			$ok = self::is_container( $parent_tag );
		}

		if ( $ok && '' !== $parent_tag ) {
			$parent_map = self::map_of( $parent_tag );
			$child_map  = self::map_of( $tag );
			$ok         = self::relation_allows( $parent_map['as_parent'] ?? null, $tag )
				&& self::relation_allows( $child_map['as_child'] ?? null, $parent_tag );
		}

		if ( $ok ) {
			return true;
		}
		return WMC_Tool::error( 'wmc_wpb_nesting', $tag . ' cannot be placed ' . ( $parent_tag ? 'inside ' . $parent_tag : 'at the top level' ) . '.', 'order is vc_section > vc_row > vc_column > elements (vc_row_inner > vc_column_inner inside a column).' );
	}

	/** WPBakery as_parent / as_child: array( 'only' => 'a,b' ) or array( 'except' => 'a,b' ). */
	private static function relation_allows( $rule, $tag ) {
		if ( ! is_array( $rule ) ) {
			return true;
		}
		if ( ! empty( $rule['only'] ) && is_string( $rule['only'] ) ) {
			return in_array( $tag, array_map( 'trim', explode( ',', $rule['only'] ) ), true );
		}
		if ( ! empty( $rule['except'] ) && is_string( $rule['except'] ) ) {
			return ! in_array( $tag, array_map( 'trim', explode( ',', $rule['except'] ) ), true );
		}
		return true;
	}

	private static function check_last_column( array $doc, array $node ) {
		if ( ! in_array( $node['tag'], self::COLUMN_TAGS, true ) || null === $node['parent'] ) {
			return true;
		}
		$row = $doc['nodes'][ $node['parent'] ];
		if ( in_array( $row['tag'], self::ROW_TAGS, true ) && count( $row['children'] ) < 2 ) {
			return WMC_Tool::error( 'wmc_wpb_last_column', 'This is the only column of its row.', 'act on the row (' . $row['path'] . ') instead.' );
		}
		return true;
	}

	/** Byte offset (in the original content) where an element goes. $moving is skipped when counting. */
	private static function insert_offset( $content, array $doc, $parent, $position, $moving ) {
		$children = array();
		foreach ( $parent ? $parent['children'] : $doc['roots'] as $index ) {
			$child = $doc['nodes'][ $index ];
			if ( ! $moving || $child['start'] !== $moving['start'] ) {
				$children[] = $child;
			}
		}
		if ( null !== $position && isset( $children[ $position ] ) ) {
			return $children[ $position ]['start'];
		}
		if ( $parent ) {
			return $parent['content_end'];
		}
		return $children ? $children[ count( $children ) - 1 ]['end'] : strlen( $content );
	}

	private static function column_notes( array $tags ) {
		if ( array_intersect( $tags, self::COLUMN_TAGS ) ) {
			return array( 'Column widths were not redistributed. Check that the row\'s widths still add up to a full row.' );
		}
		return array();
	}

	private static function structure_error() {
		return WMC_Tool::error( 'wmc_wpb_structure', 'The change would break the page structure, so nothing was saved.', 'inspect the page again; if it reports warnings, fix it in the WPBakery editor.' );
	}

	// ------------------------------------------------------------------
	//  WPBakery definitions and helpers
	// ------------------------------------------------------------------

	private static function map_all() {
		if ( class_exists( 'WPBMap' ) && method_exists( 'WPBMap', 'addAllMappedShortcodes' ) ) {
			WPBMap::addAllMappedShortcodes();
		}
	}

	private static function all_maps() {
		if ( ! class_exists( 'WPBMap' ) ) {
			return array();
		}
		foreach ( array( 'getAllShortCodes', 'getShortCodes' ) as $method ) {
			if ( is_callable( array( 'WPBMap', $method ) ) ) {
				return (array) call_user_func( array( 'WPBMap', $method ) );
			}
		}
		return array();
	}

	private static function map_of( $tag ) {
		if ( ! class_exists( 'WPBMap' ) || ! is_callable( array( 'WPBMap', 'getShortCode' ) ) ) {
			return array();
		}
		$map = WPBMap::getShortCode( $tag );
		return is_array( $map ) ? $map : array();
	}

	private static function param_type( $tag, $name ) {
		$map = self::map_of( $tag );
		foreach ( (array) ( $map['params'] ?? array() ) as $param ) {
			if ( isset( $param['param_name'] ) && strtolower( $param['param_name'] ) === $name ) {
				return (string) ( $param['type'] ?? '' );
			}
		}
		return '';
	}

	private static function has_content_param( $tag ) {
		return '' !== self::param_type( $tag, 'content' );
	}

	private static function is_container( $tag ) {
		if ( in_array( $tag, self::CONTAINERS, true ) ) {
			return true;
		}
		$map = self::map_of( $tag );
		return ! empty( $map['is_container'] ) || ! empty( $map['as_parent'] );
	}

	private static function has_builder_children( array $doc, array $node ) {
		foreach ( $node['children'] as $index ) {
			$child = $doc['nodes'][ $index ];
			if ( 0 === strpos( $child['tag'], 'vc_' ) || self::map_of( $child['tag'] ) || self::has_builder_children( $doc, $child ) ) {
				return true;
			}
		}
		return false;
	}

	private static function is_front_page( $post_id ) {
		return 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post_id;
	}

	private static function hash( $content ) {
		return hash( 'sha256', (string) $content );
	}
}

WMC_WPBakery::init();
