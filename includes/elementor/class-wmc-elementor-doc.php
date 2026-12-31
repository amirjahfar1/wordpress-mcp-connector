<?php
/**
 * One Elementor page: read it, change its element tree, and save it safely.
 *
 * Elementor's own save answers "true" even when it threw elements away, for example every
 * widget of a plugin that is switched off. So each save here is checked before, read back
 * after, rendered once, and rolled back if anything is missing.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Elementor_Doc {

	const DATA_META     = '_elementor_data';
	const SETTINGS_META = '_elementor_page_settings';

	/** What an element may consist of: our short form and Elementor's own. */
	const SPEC_KEYS = array( 'type', 'settings', 'children', 'label', 'id', 'elType', 'widgetType', 'elements', 'isInner', 'isLocked', 'editor_settings', 'styles', 'interactions', 'version', 'editSettings', 'defaultEditSettings', 'htmlCache' );

	/** @var int */
	public $id;

	/** @var array Element tree. */
	public $elements = array();

	/** @var string[] Things that were adjusted. */
	public $notes = array();

	/** @var string[] Things that will not work as sent. */
	public $warnings = array();

	/** An ID of 0 is a page that is not stored yet, to check elements against. */
	public function __construct( $id = 0 ) {
		$this->id = (int) $id;
	}

	// ------------------------------------------------------------------
	//  Loading
	// ------------------------------------------------------------------

	/** @return WMC_Elementor_Doc|WP_Error */
	public static function read( $post_id ) {
		$post = get_post( (int) $post_id );
		if ( ! $post || 'revision' === $post->post_type ) {
			return WMC_Tool::error( 'wmc_not_found', 'There is no page with ID ' . (int) $post_id . '.', 'find it with wmc/get-pages or wmc/get-posts.' );
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return WMC_Tool::error( 'wmc_forbidden', 'You cannot edit this page.' );
		}
		if ( 'builder' !== get_post_meta( $post->ID, '_elementor_edit_mode', true ) ) {
			return WMC_Tool::error( 'wmc_not_elementor', 'Page ' . $post->ID . ' is not built with Elementor.', 'call wmc/inspect-post to see how it is edited.' );
		}
		$raw  = get_post_meta( $post->ID, self::DATA_META, true );
		$data = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : ( is_array( $raw ) ? $raw : array() );
		if ( ! is_array( $data ) ) {
			return WMC_Tool::error( 'wmc_broken_data', 'The stored Elementor data of page ' . $post->ID . ' is damaged and cannot be read, so it was left alone.', 'tell the user to restore an earlier version in Elementor, under History > Revisions.' );
		}
		$doc           = new self( $post->ID );
		$doc->elements = array_values( $data );
		return $doc;
	}

	/** Locks held by this request. */
	private static $locks = array();

	/**
	 * Wait until no other call changes this page. AI clients send calls in parallel; without
	 * this, two of them read the same page and the later save erases the earlier one.
	 *
	 * @return true|WP_Error
	 */
	public static function lock( $post_id ) {
		global $wpdb;
		$name = 'wmc_el_' . md5( DB_NAME . $wpdb->prefix . (int) $post_id );
		if ( isset( self::$locks[ $name ] ) ) {
			return true;
		}
		$got = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 25 )', $name ) );
		if ( '0' === (string) $got ) {
			return WMC_Tool::error( 'wmc_busy', 'Another change to this page is still being saved. Nothing was changed.', 'wait a moment and send this again. Several changes to one page go in one call: wmc/elementor-edit-page.' );
		}
		if ( '1' === (string) $got ) { // Null: a database without locks.
			self::$locks[ $name ] = true;
		}
		clean_post_cache( (int) $post_id ); // What was read before the wait may be old.
		return true;
	}

	public static function unlock() {
		global $wpdb;
		foreach ( array_keys( self::$locks ) as $name ) {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $name ) );
		}
		self::$locks = array();
	}

	/** Like read(), plus everything that must be true before a change. */
	public static function open( $post_id ) {
		$locked = self::lock( $post_id );
		if ( is_wp_error( $locked ) ) {
			return $locked;
		}
		$doc = self::read( $post_id );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		if ( 'trash' === get_post_status( $doc->id ) ) {
			return WMC_Tool::error( 'wmc_trashed', 'This page is in the trash.' );
		}

		// Elementor 4 knows whether an open editor has unsaved changes. Older versions only know it is open.
		$busy = apply_filters( 'elementor/mcp/pre_execute_guard', null, array( 'post_id' => $doc->id ) );
		if ( is_wp_error( $busy ) ) {
			return WMC_Tool::error( 'wmc_editor_open', $busy->get_error_message() );
		}
		if ( ! function_exists( 'wp_check_post_lock' ) ) {
			require_once ABSPATH . 'wp-admin/includes/post.php';
		}
		$other = wp_check_post_lock( $doc->id );
		if ( $other ) {
			$user = get_userdata( $other );
			return WMC_Tool::error( 'wmc_editor_open', ( $user ? $user->display_name : 'Someone' ) . ' has this page open in the editor right now.', 'ask them to close it, then try again.' );
		}
		$lock = explode( ':', (string) get_post_meta( $doc->id, '_edit_lock', true ) );
		if ( (int) $lock[0] > time() - 150 ) {
			$doc->warnings[] = 'This page looks open in the user\'s own Elementor editor. Tell them to reload that tab before saving there, or their save will overwrite this change.';
		}

		$missing = $doc->missing_types();
		if ( $missing ) {
			return WMC_Tool::error(
				'wmc_missing_widgets',
				'This page uses elements that nothing on this site provides right now: ' . implode( ', ', $missing ) . '. Saving would delete them for good, so nothing was changed.',
				'ask the user to switch the plugin (or the widget, under Elementor > Element Manager) back on, then retry.'
			);
		}
		return $doc;
	}

	private function missing_types() {
		$missing = array();
		$this->walk( function ( $element ) use ( &$missing ) {
			if ( ! WMC_Elementor_Schema::type( $element['elType'] ?? '', $element['widgetType'] ?? '' ) ) {
				$missing[] = ! empty( $element['widgetType'] ) ? $element['widgetType'] : ( $element['elType'] ?? 'unknown' );
			}
		} );
		return array_values( array_unique( $missing ) );
	}

	// ------------------------------------------------------------------
	//  Tree
	// ------------------------------------------------------------------

	public static function new_id() {
		return substr( str_pad( dechex( wp_rand( 0x1000000, 0xfffffff ) ), 7, '0', STR_PAD_LEFT ), 0, 7 );
	}

	/** Calls $callback( element, depth, parent, index ) for every element, parents first. */
	public function walk( callable $callback, ?array $elements = null, $depth = 0, $parent = null ) {
		foreach ( null === $elements ? $this->elements : $elements as $index => $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			$callback( $element, $depth, $parent, $index );
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$this->walk( $callback, $element['elements'], $depth + 1, $element );
			}
		}
	}

	public function count() {
		$count = 0;
		$this->walk( function () use ( &$count ) {
			++$count;
		} );
		return $count;
	}

	/** Position of an element as a list of indexes, or null. */
	public function path( $id, ?array $elements = null ) {
		foreach ( null === $elements ? $this->elements : $elements as $index => $element ) {
			if ( (string) ( $element['id'] ?? '' ) === (string) $id ) {
				return array( $index );
			}
			if ( ! empty( $element['elements'] ) ) {
				$below = $this->path( $id, $element['elements'] );
				if ( null !== $below ) {
					return array_merge( array( $index ), $below );
				}
			}
		}
		return null;
	}

	/** Reference to the element at a path. */
	public function &at( array $path ) {
		$node = &$this->elements[ array_shift( $path ) ];
		foreach ( $path as $index ) {
			$node = &$node['elements'][ $index ];
		}
		return $node;
	}

	public function find( $id ) {
		$path = $this->path( $id );
		return null === $path ? null : $this->at( $path );
	}

	public function not_found( $id ) {
		return WMC_Tool::error( 'wmc_element_not_found', 'There is no element "' . $id . '" on page ' . $this->id . '.', 'read the current IDs with wmc/elementor-inspect.' );
	}

	/** Take an element out. Returns it. */
	public function detach( array $path ) {
		$index = array_pop( $path );
		if ( $path ) {
			$parent = &$this->at( $path );
			$list   = &$parent['elements'];
		} else {
			$list = &$this->elements;
		}
		$taken = array_splice( $list, $index, 1 );
		return $taken[0];
	}

	/**
	 * Where to put something: before_id, after_id, or parent_id with position.
	 *
	 * @return array|WP_Error array( path of the parent or empty for the page, index )
	 */
	public function place( array $input ) {
		foreach ( array( 'before_id' => 0, 'after_id' => 1 ) as $key => $offset ) {
			if ( ! empty( $input[ $key ] ) ) {
				$path = $this->path( $input[ $key ] );
				if ( null === $path ) {
					return $this->not_found( $input[ $key ] );
				}
				$index = array_pop( $path );
				return array( $path, $index + $offset );
			}
		}
		$path = array();
		if ( ! empty( $input['parent_id'] ) ) {
			$path = $this->path( $input['parent_id'] );
			if ( null === $path ) {
				return $this->not_found( $input['parent_id'] );
			}
		}
		$siblings = $path ? ( $this->at( $path )['elements'] ?? array() ) : $this->elements;
		$index    = isset( $input['position'] ) ? min( max( 0, (int) $input['position'] ), count( $siblings ) ) : count( $siblings );
		return array( $path, $index );
	}

	/** Put elements at a place from place(). Returns true or WP_Error. */
	public function insert( array $place, array $new ) {
		list( $path, $index ) = $place;
		$parent               = $path ? $this->at( $path ) : null;

		foreach ( $new as $key => $element ) {
			$error = $this->may_contain( $parent, $element );
			if ( $error ) {
				return WMC_Tool::error( 'wmc_wrong_place', $error );
			}
			$new[ $key ] = self::mark_inner( $element, null !== $parent );
		}
		if ( $path ) {
			$node             = &$this->at( $path );
			$node['elements'] = array_values( $node['elements'] ?? array() );
			array_splice( $node['elements'], $index, 0, $new );
		} else {
			array_splice( $this->elements, $index, 0, $new );
		}
		return true;
	}

	/** Why $element cannot go into $parent, or ''. */
	private function may_contain( $parent, array $element ) {
		$child = $element['elType'];
		if ( 'column' === $child ) {
			return $parent && 'section' === $parent['elType'] ? '' : 'A column can only be inside a section.';
		}
		if ( ! $parent ) {
			return 'widget' === $child ? 'A widget cannot stand directly on the page. Put it in a container.' : '';
		}
		if ( 'section' === $parent['elType'] ) {
			return 'A section can only hold columns. Use the ID of one of its columns.';
		}
		if ( 'widget' === $parent['elType'] ) {
			// Elementor fails on the live page when an ordinary widget has children.
			return WMC_Elementor_Schema::is_nested( WMC_Elementor_Schema::type( 'widget', $parent['widgetType'] ) )
				? 'The panels of "' . $parent['widgetType'] . '" belong to its items. To add a panel, add an item with wmc/elementor-update-elements; to fill one, use the ID of the container inside it.'
				: 'The "' . $parent['widgetType'] . '" widget cannot hold other elements. Put them next to it, in the same container.';
		}
		return '';
	}

	/** Nested containers need isInner, or Elementor lays them out like top level ones. */
	private static function mark_inner( array $element, $inner ) {
		if ( 'widget' !== $element['elType'] ) {
			$element['isInner'] = (bool) $inner;
		}
		foreach ( $element['elements'] ?? array() as $index => $child ) {
			$element['elements'][ $index ] = self::mark_inner( $child, true );
		}
		return $element;
	}

	/** Copy with fresh IDs. */
	public static function with_new_ids( array $element ) {
		$element['id'] = self::new_id();
		foreach ( $element['elements'] ?? array() as $index => $child ) {
			$element['elements'][ $index ] = self::with_new_ids( $child );
		}
		return $element;
	}

	// ------------------------------------------------------------------
	//  From what an AI writes to an element
	// ------------------------------------------------------------------

	/**
	 * Accepts { type, settings, children, label } and Elementor's own { elType, widgetType, settings, elements }.
	 *
	 * @return array|WP_Error Elements ready for insert().
	 */
	public function build( array $specs ) {
		$errors = array();
		$out    = array();
		foreach ( array_values( $specs ) as $index => $spec ) {
			$element = $this->build_one( $spec, 'elements[' . $index . ']', $errors, 0 );
			if ( $element ) {
				$out[] = $element;
			}
		}
		if ( $errors ) {
			return WMC_Tool::error( 'wmc_invalid_elements', 'Nothing was saved. Fix these: ' . implode( ' ', array_slice( $errors, 0, 15 ) ) . ( count( $errors ) > 15 ? ' And ' . ( count( $errors ) - 15 ) . ' more.' : '' ), 'read the settings of an element with wmc/elementor-get-widget-schema.' );
		}
		return $out;
	}

	private function build_one( $spec, $where, array &$errors, $depth ) {
		if ( ! is_array( $spec ) || $depth > 20 ) {
			$errors[] = $where . ': expected an object with "type".';
			return null;
		}
		$el_type     = $spec['elType'] ?? '';
		$widget_type = $spec['widgetType'] ?? '';
		if ( ! $el_type ) {
			$name = (string) ( $spec['type'] ?? ( isset( $spec['children'] ) ? 'container' : '' ) );
			if ( in_array( $name, array( 'container', 'section', 'column' ), true ) ) {
				$el_type = $name;
			} else {
				$el_type     = 'widget';
				$widget_type = $name;
			}
		}

		$type = WMC_Elementor_Schema::type( $el_type, $widget_type );
		if ( ! $type ) {
			if ( 'container' === $el_type ) {
				$errors[] = $where . ': containers are switched off on this site (Elementor > Settings > Features).';
			} else {
				$errors[] = $where . ': there is no widget "' . $widget_type . '" here. See wmc/elementor-list-widgets.';
			}
			return null;
		}
		if ( WMC_Elementor_Schema::is_atomic( $type ) ) {
			$errors[] = $where . ': "' . ( $widget_type ? $widget_type : $el_type ) . '" belongs to the new Atomic Editor. Use the elementor/* tools for it.';
			return null;
		}

		$unknown = array_diff( array_keys( $spec ), self::SPEC_KEYS );
		if ( $unknown ) {
			$errors[] = $where . ': "' . implode( '", "', $unknown ) . '" does not belong here. An element has type, settings, children and label; everything about its look and text goes into settings.';
		}
		if ( isset( $spec['settings'] ) && ! is_array( $spec['settings'] ) && ! is_object( $spec['settings'] ) ) {
			$errors[] = $where . ': settings must be an object.';
		}
		$settings = isset( $spec['settings'] ) && ! is_scalar( $spec['settings'] ) ? (array) $spec['settings'] : array();
		if ( isset( $spec['label'] ) && is_scalar( $spec['label'] ) ) {
			$settings['_title'] = (string) $spec['label'];
		}
		$result = WMC_Elementor_Schema::apply( $type, $settings );
		foreach ( $result['errors'] as $error ) {
			$errors[] = $where . ' (' . ( $widget_type ? $widget_type : $el_type ) . '): ' . $error;
		}
		foreach ( array( 'notes', 'warnings' ) as $list ) {
			foreach ( $result[ $list ] as $text ) {
				$this->{$list}[] = $where . ': ' . $text;
			}
		}

		$children = array();
		$given    = $spec['children'] ?? ( $spec['elements'] ?? array() );
		foreach ( is_array( $given ) ? array_values( $given ) : array() as $index => $child ) {
			$built = $this->build_one( $child, $where . '.children[' . $index . ']', $errors, $depth + 1 );
			if ( $built ) {
				$children[] = $built;
			}
		}

		$element = array(
			'id'       => self::new_id(),
			'elType'   => $el_type,
			'isInner'  => $depth > 0,
			'settings' => $result['settings'],
			'elements' => $children,
		);
		if ( 'widget' === $el_type ) {
			unset( $element['isInner'] );
			$element['widgetType'] = $widget_type;
			if ( WMC_Elementor_Schema::is_nested( $type ) ) {
				$this->match_panels( $element, $type );
			} elseif ( $children ) {
				$errors[] = $where . ': the "' . $widget_type . '" widget cannot have children.';
			}
		} else {
			foreach ( $children as $child ) {
				$problem = $this->may_contain( $element, $child );
				if ( $problem ) {
					$errors[] = $where . ': ' . $problem;
				}
			}
			$this->share_row( $element, $where );
		}
		return $element;
	}

	/** Containers side by side without a width would each take the full row. */
	private function share_row( array &$element, $where ) {
		if ( 0 !== strpos( (string) ( $element['settings']['flex_direction'] ?? '' ), 'row' ) ) {
			return;
		}
		$open = array();
		$used = 0;
		foreach ( $element['elements'] as $index => $child ) {
			if ( 'container' !== $child['elType'] ) {
				return; // Mixed rows are laid out by content.
			}
			$width = $child['settings']['width'] ?? null;
			if ( ! $width ) {
				$open[] = $index;
			} elseif ( '%' === ( $width['unit'] ?? '' ) && is_numeric( $width['size'] ) ) {
				$used += $width['size'];
			}
		}
		$total = count( $element['elements'] );
		if ( ! $open || $total < 2 || $used >= 100 ) {
			return;
		}
		$size = floor( ( 100 - $used ) / count( $open ) * 100 ) / 100;
		foreach ( $open as $index ) {
			$element['elements'][ $index ]['settings']['content_width'] = 'full';
			$element['elements'][ $index ]['settings']['width']         = array( 'unit' => '%', 'size' => $size, 'sizes' => array() );
		}
		$this->notes[] = $where . ': ' . count( $open ) . ' columns without a width share the row (' . $size . '% each, full width on phones).';
	}

	/** Tabs, accordions: exactly one child container for every item. */
	private function match_panels( array &$element, $type ) {
		$repeater = WMC_Elementor_Schema::nested_repeater( $type );
		$items    = $element['settings'][ $repeater ] ?? null;
		if ( null === $items ) {
			$controls = WMC_Elementor_Schema::controls( $type );
			$items    = (array) ( $controls[ $repeater ]['default'] ?? array() );
			foreach ( $items as $index => $item ) {
				$items[ $index ] = array( '_id' => self::new_id() ) + (array) $item;
			}
			$element['settings'][ $repeater ] = $items;
		}
		foreach ( $element['elements'] as $index => $child ) {
			if ( 'container' !== $child['elType'] ) {
				$element['elements'][ $index ] = array( 'id' => self::new_id(), 'elType' => 'container', 'isInner' => true, 'settings' => array( 'content_width' => 'full' ), 'elements' => array( $child ) );
			}
		}
		if ( count( $element['elements'] ) > count( $items ) ) {
			$this->warnings[] = $element['widgetType'] . ': ' . count( $element['elements'] ) . ' panels but only ' . count( $items ) . ' items in "' . $repeater . '"; the extra panels are not shown.';
		}
		while ( count( $element['elements'] ) < count( $items ) ) {
			$element['elements'][] = array( 'id' => self::new_id(), 'elType' => 'container', 'isInner' => true, 'settings' => array( 'content_width' => 'full' ), 'elements' => array() );
		}
	}

	/** Change settings of one element. Returns true or an error text. */
	public function change( $id, array $settings ) {
		$path = $this->path( $id );
		if ( null === $path ) {
			return 'there is no element "' . $id . '" on this page.';
		}
		$element = &$this->at( $path );
		$type    = WMC_Elementor_Schema::type( $element['elType'], $element['widgetType'] ?? '' );
		if ( WMC_Elementor_Schema::is_atomic( $type ) ) {
			return $id . ' belongs to the new Atomic Editor. Use elementor/manage-elements for it.';
		}
		$existing = is_array( $element['settings'] ?? null ) ? $element['settings'] : array();
		$result   = WMC_Elementor_Schema::apply( $type, $settings, $existing );
		if ( $result['errors'] ) {
			return $id . ': ' . implode( ' ', $result['errors'] );
		}
		if ( WMC_Elementor_Schema::is_nested( $type ) ) {
			$repeater = WMC_Elementor_Schema::nested_repeater( $type );
			if ( isset( $settings[ $repeater ] ) ) {
				$problem = $this->follow_items( $element, $existing[ $repeater ] ?? array(), $result['settings'][ $repeater ] );
				if ( $problem ) {
					return $id . ': ' . $problem;
				}
			}
		}
		$element['settings'] = $result['settings'];
		foreach ( array( 'notes', 'warnings' ) as $list ) {
			foreach ( $result[ $list ] as $text ) {
				$this->{$list}[] = $id . ': ' . $text;
			}
		}
		return true;
	}

	/** Keep each panel with its item when items are added or reordered. */
	private function follow_items( array &$element, array $old, array $new ) {
		$panels = array();
		foreach ( $old as $index => $item ) {
			$panels[ $item['_id'] ?? $index ] = $element['elements'][ $index ] ?? null;
		}
		$gone = array_diff( array_keys( array_filter( $panels, function ( $panel ) {
			return $panel && ! empty( $panel['elements'] );
		} ) ), array_column( $new, '_id' ) );
		if ( $gone ) {
			return 'items ' . implode( ', ', $gone ) . ' are missing from the new list, and their panels have content. Send every item with its _id, or remove a panel with wmc/elementor-remove-element first.';
		}
		$children = array();
		foreach ( $new as $item ) {
			$children[] = ! empty( $panels[ $item['_id'] ] ) ? $panels[ $item['_id'] ] : array( 'id' => self::new_id(), 'elType' => 'container', 'isInner' => true, 'settings' => array( 'content_width' => 'full' ), 'elements' => array() );
		}
		$element['elements'] = $children;
		return '';
	}

	/** Remove an element; for a tab or accordion panel its item goes too. */
	public function remove( $id ) {
		$path = $this->path( $id );
		if ( null === $path ) {
			return null;
		}
		$index  = end( $path );
		$parent = array_slice( $path, 0, -1 );
		if ( $parent ) {
			$node = &$this->at( $parent );
			$type = WMC_Elementor_Schema::type( $node['elType'], $node['widgetType'] ?? '' );
			if ( WMC_Elementor_Schema::is_nested( $type ) ) {
				$repeater = WMC_Elementor_Schema::nested_repeater( $type );
				if ( isset( $node['settings'][ $repeater ][ $index ] ) ) {
					array_splice( $node['settings'][ $repeater ], $index, 1 );
				}
			}
		}
		return $this->detach( $path );
	}

	// ------------------------------------------------------------------
	//  Saving
	// ------------------------------------------------------------------

	/**
	 * Save elements, page settings or both.
	 *
	 * @param array|null $settings Complete page settings, not only the changed ones.
	 * @return true|WP_Error
	 */
	public function save( $elements = true, ?array $settings = null ) {
		$problem = $elements ? $this->problems() : '';
		if ( $problem ) {
			return WMC_Tool::error( 'wmc_invalid_page', $problem . ' Nothing was saved.' );
		}
		$document = \Elementor\Plugin::$instance->documents->get( $this->id, false );
		if ( ! $document ) {
			return WMC_Tool::error( 'wmc_no_document', 'Elementor cannot open this page.' );
		}
		$data = array();
		if ( $elements ) {
			$data['elements'] = $this->elements;
		}
		if ( null !== $settings ) {
			$data['settings'] = $settings;
		}

		// A large page takes a while, and stopping halfway would skip the checks below.
		wp_raise_memory_limit( 'admin' );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 180 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$before = WMC_History::snapshot( 'post', $this->id );
		$reason = '';
		$level  = ob_get_level();
		ob_start(); // Elementor renders while saving; half printed HTML would end up in the answer.
		try {
			if ( ! $document->save( $data ) ) {
				$reason = 'Elementor refused the save; this user may not be allowed to edit the page.';
			}
		} catch ( \Throwable $e ) {
			$reason = 'Elementor reported: ' . $e->getMessage();
		}
		self::close_buffers( $level );
		if ( ! $reason && $elements ) {
			$reason = $this->lost_elements();
		}
		if ( ! $reason && null !== $settings ) {
			$reason = $this->lost_settings( $settings );
		}
		if ( ! $reason ) {
			$reason = self::refresh( $this->id );
		}
		if ( $reason ) {
			WMC_History::restore_snapshot( 'post', $this->id, $before );
			return WMC_Tool::error( 'wmc_save_undone', $reason . ' The page was put back to how it was before.', 'change less at once to find the element that causes it.' );
		}

		// Without this, caching and SEO plugins do not notice that the page changed.
		if ( null === $settings ) {
			wp_update_post( array( 'ID' => $this->id ) );
		}
		if ( class_exists( '\Elementor\Modules\Mcp\Utils\Editor_Sync_State' ) && method_exists( '\Elementor\Modules\Mcp\Utils\Editor_Sync_State', 'set_mcp_mutation' ) ) {
			\Elementor\Modules\Mcp\Utils\Editor_Sync_State::set_mcp_mutation( $this->id ); // An open editor then warns before overwriting.
		}
		return true;
	}

	/** What would break the page, found before saving. */
	private function problems() {
		$seen    = array();
		$problem = '';
		$this->walk( function ( $element, $depth, $parent ) use ( &$seen, &$problem ) {
			$id = (string) ( $element['id'] ?? '' );
			if ( '' === $id || isset( $seen[ $id ] ) ) {
				$problem = '' === $id ? 'An element has no ID.' : 'Two elements share the ID ' . $id . '.';
			}
			$seen[ $id ] = true;
			if ( $parent && 'widget' === $parent['elType'] ) {
				$type = WMC_Elementor_Schema::type( 'widget', $parent['widgetType'] );
				if ( ! WMC_Elementor_Schema::is_nested( $type ) && ! WMC_Elementor_Schema::is_atomic( $type ) ) {
					$problem = 'The "' . $parent['widgetType'] . '" widget ' . $parent['id'] . ' holds other elements, which takes the live page down.';
				}
			}
		} );
		return $problem;
	}

	private function lost_elements() {
		$ids = array();
		$this->walk( function ( $element ) use ( &$ids ) {
			$ids[ $element['id'] ] = $element['widgetType'] ?? $element['elType'];
		} );
		$stored = self::read( $this->id );
		if ( is_wp_error( $stored ) ) {
			return $stored->get_error_message();
		}
		$stored->walk( function ( $element ) use ( &$ids ) {
			unset( $ids[ $element['id'] ] );
		} );
		return $ids ? 'Elementor dropped ' . count( $ids ) . ' element(s) while saving: ' . implode( ', ', array_unique( array_slice( $ids, 0, 5 ) ) ) . '.' : '';
	}

	private function lost_settings( array $settings ) {
		$stored = (array) get_post_meta( $this->id, self::SETTINGS_META, true );
		$own    = array( 'id', 'post_title', 'post_status', 'template', 'post_excerpt', 'post_featured_image', 'menu_order', 'comment_status' );
		$lost   = array_diff( array_keys( $settings ), array_keys( $stored ), $own );
		return $lost ? 'These page settings were not stored: ' . implode( ', ', $lost ) . '.' : '';
	}

	/** Rebuild the CSS file and render the page once. Returns what went wrong, or ''. */
	public static function refresh( $post_id ) {
		$level = ob_get_level();
		ob_start();
		try {
			\Elementor\Plugin::$instance->documents->get( $post_id, false );
			\Elementor\Core\Files\CSS\Post::create( $post_id )->update();
			\Elementor\Plugin::$instance->frontend->get_builder_content( $post_id );
			$problem = '';
		} catch ( \Throwable $e ) {
			$problem = 'The page could not be displayed: ' . $e->getMessage();
		}
		self::close_buffers( $level );
		return $problem;
	}

	/** A widget that fails halfway leaves its output buffers open. */
	private static function close_buffers( $level ) {
		while ( ob_get_level() > $level ) {
			ob_end_clean();
		}
	}
}
