<?php
/**
 * Ready-made blocks: the template libraries that themes and addon plugins put into the Elementor editor.
 *
 * There is no standard list of them. What they share is how the editor talks to them, so they are
 * found the same way: classes built on Elementor's Source_Base, or the pair of editor requests
 * "library data" and "template data". The theme's own code then fetches the block, with its own
 * address and licence, exactly as its Insert button does. Themes that ship blocks as JSON files
 * are read from their folder.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Elementor_Library {

	/** @var array|null id => array( title, kind, ... ) */
	private static $sources = null;

	// ------------------------------------------------------------------
	//  Finding the libraries
	// ------------------------------------------------------------------

	public static function sources() {
		if ( null !== self::$sources ) {
			return self::$sources;
		}
		self::$sources = array();
		$actions       = self::editor_requests(); // First: this makes lazy plugins load their classes.
		$folders       = array();

		$objects = array();
		foreach ( (array) \Elementor\Plugin::$instance->templates_manager->get_registered_sources() as $source ) {
			$objects[ get_class( $source ) ] = $source;
		}
		foreach ( get_declared_classes() as $class ) {
			if ( is_subclass_of( $class, '\Elementor\TemplateLibrary\Source_Base' ) && ! isset( $objects[ $class ] ) && ! preg_match( '/^Elementor(Pro)?\\\\/', $class ) ) {
				$objects[ $class ] = null;
			}
		}
		foreach ( $objects as $class => $object ) {
			$own = (bool) preg_match( '/^Elementor(Pro)?\\\\/', $class );
			if ( $own && 'Elementor\TemplateLibrary\Source_Remote' !== $class ) {
				continue; // Saved templates have their own tools.
			}
			try {
				$reflection = new ReflectionClass( $class );
				if ( ! $object ) {
					$constructor = $reflection->getConstructor();
					if ( ! $reflection->isInstantiable() || ( $constructor && $constructor->getNumberOfRequiredParameters() ) ) {
						continue;
					}
					$object = new $class();
				}
				$folder    = self::package( (string) $reflection->getFileName() );
				$folders[] = $folder;
				self::add( $own ? 'elementor' : $object->get_id(), $own ? 'Elementor' : $object->get_title(), array( 'kind' => 'class', 'object' => $object, 'package' => $folder ) );
			} catch ( \Throwable $e ) {
				continue; // One broken addon must not hide the others.
			}
		}
		foreach ( $actions as $prefix => $pair ) {
			if ( ! in_array( $pair['package'], $folders, true ) ) {
				self::add( $prefix, $pair['package'], $pair + array( 'kind' => 'requests' ) );
			}
		}
		if ( self::files() ) {
			self::add( 'theme-files', wp_get_theme()->get( 'Name' ) . ' (files)', array( 'kind' => 'files', 'package' => get_stylesheet() ) );
		}
		return self::$sources;
	}

	private static function add( $id, $title, array $source ) {
		$id   = sanitize_key( str_replace( '_', '-', (string) $id ) );
		$id   = '' === $id ? 'library' : $id;
		$base = $id;
		for ( $n = 2; isset( self::$sources[ $id ] ); $n++ ) {
			$id = $base . '-' . $n;
		}
		self::$sources[ $id ] = array( 'title' => wp_strip_all_tags( (string) $title ) ) + $source;
	}

	/** Folder name of the plugin or theme a file belongs to. */
	private static function package( $file ) {
		$file = wp_normalize_path( $file );
		return preg_match( '#/(?:plugins|mu-plugins|themes)/([^/]+)/#', $file, $match ) ? $match[1] : basename( dirname( $file ) );
	}

	/** Pairs of editor requests, one listing a library and one returning a template. */
	private static function editor_requests() {
		$module = '\Elementor\Core\Common\Modules\Ajax\Module';
		if ( ! class_exists( $module ) ) {
			return array();
		}
		require_once __DIR__ . '/class-wmc-elementor-requests.php';
		try {
			// Without its constructor, so it does not answer real editor requests.
			$collector = ( new ReflectionClass( 'WMC_Elementor_Requests' ) )->newInstanceWithoutConstructor();
		} catch ( \Throwable $e ) {
			return array();
		}
		try {
			do_action( 'elementor/ajax/register_actions', $collector );
		} catch ( \Throwable $e ) {
			unset( $e ); // One addon failed; what the others registered before it still counts.
		}
		$packages = array();
		foreach ( $collector->found as $tag => $callback ) {
			$list = preg_match( '/(library|templates).*(data|items|list)$/', $tag ) && ! preg_match( '/(item|template)_(data|content)$/', $tag );
			$item = preg_match( '/(template|item|block).*(data|content)$/', $tag ) && ! $list;
			if ( ! $list && ! $item ) {
				continue;
			}
			try {
				$function = is_array( $callback ) ? new ReflectionMethod( $callback[0], $callback[1] ) : new ReflectionFunction( Closure::fromCallable( $callback ) );
			} catch ( \Throwable $e ) {
				continue;
			}
			$package = self::package( (string) $function->getFileName() );
			if ( in_array( $package, array( 'elementor', 'elementor-pro' ), true ) ) {
				continue;
			}
			$packages[ $package ][ $list ? 'list' : 'item' ] = $callback;
			$packages[ $package ]['package']                 = $package;
		}
		return array_filter( $packages, function ( $pair ) {
			return isset( $pair['list'], $pair['item'] );
		} );
	}

	/** JSON files with Elementor content in the theme's folder: relative path => full path. */
	private static function files() {
		static $files = null;
		if ( null !== $files ) {
			return $files;
		}
		$files = array();
		$seen  = 0;
		foreach ( array_unique( array( get_stylesheet_directory(), get_template_directory() ) ) as $root ) {
			try {
				$walker = new RecursiveIteratorIterator( new RecursiveCallbackFilterIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ), function ( $file ) {
					return ! in_array( $file->getFilename(), array( 'node_modules', 'vendor', '.git' ), true ) && ! $file->isLink();
				} ) );
				$walker->setMaxDepth( 5 );
				foreach ( $walker as $file ) {
					if ( 'json' !== strtolower( $file->getExtension() ) || $file->getSize() > 3000000 ) {
						continue;
					}
					if ( ++$seen > 400 ) {
						break 2;
					}
					if ( false !== strpos( (string) file_get_contents( $file->getPathname() ), '"elType"' ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
						$files[ basename( $root ) . '/' . ltrim( substr( $file->getPathname(), strlen( $root ) ), '/\\' ) ] = $file->getPathname();
					}
				}
			} catch ( \Throwable $e ) {
				continue;
			}
		}
		return $files;
	}

	// ------------------------------------------------------------------
	//  Listing
	// ------------------------------------------------------------------

	const INDEX = 'wmc_block_index';

	/** Changes when the list of blocks may have changed. */
	public static function fingerprint() {
		$theme = wp_get_theme( get_template() ); // A child theme has the same blocks.
		return md5( (string) wp_json_encode( array( get_template(), $theme->get( 'Version' ), get_option( 'active_plugins' ), WMC_VERSION ) ) );
	}

	/** The saved list of this theme, or null. */
	public static function index() {
		$index = get_option( self::INDEX );
		return is_array( $index ) && ( $index['for'] ?? '' ) === self::fingerprint() ? $index : null;
	}

	/** Save the names of all blocks, so later calls do not ask the theme maker's server. Blocks themselves are fetched when used. */
	public static function build_index() {
		self::boot();
		foreach ( array_keys( self::sources() ) as $id ) {
			self::items( $id );
		}
		return self::index();
	}

	private static function boot() {
		WMC_Elementor_Schema::boot();
	}

	private static function remember( $id, array $items ) {
		$index = self::index() ?? array( 'for' => self::fingerprint(), 'sources' => array() );
		$index['sources'][ $id ] = array( 'time' => time(), 'title' => self::sources()[ $id ]['title'], 'items' => $items );
		update_option( self::INDEX, $index, false );
	}

	/** All blocks of one library in one form, or WP_Error. From the saved list unless $refresh. */
	public static function items( $id, $refresh = false ) {
		$saved = self::index()['sources'][ $id ]['items'] ?? array();
		if ( $saved && ! $refresh ) {
			return $saved;
		}
		$items = self::ask( $id, $refresh );
		if ( is_wp_error( $items ) || ! $items ) {
			return $saved ? $saved : $items; // A server that does not answer must not empty a good list.
		}
		self::remember( $id, $items );
		return $items;
	}

	private static function ask( $id, $refresh ) {
		$source = self::sources()[ $id ] ?? null;
		if ( ! $source ) {
			return WMC_Tool::error( 'wmc_no_library', 'There is no block library "' . $id . '" here.', 'call wmc/elementor-list-blocks without source.' );
		}
		$level = ob_get_level();
		ob_start(); // These classes are written for the editor and may print.
		try {
			$raw = self::raw_items( $source, $refresh );
			// A failed first download is remembered as an empty list by many themes.
			if ( ! $refresh && is_array( $raw ) && ! $raw ) {
				$raw = self::raw_items( $source, true );
			}
		} catch ( \Throwable $e ) {
			$raw = new WP_Error( 'wmc_library', $e->getMessage() );
		}
		self::close_buffers( $level );
		if ( is_wp_error( $raw ) ) {
			return WMC_Tool::error( 'wmc_library', 'The library "' . $source['title'] . '" answered: ' . $raw->get_error_message() );
		}
		$items = array();
		foreach ( (array) $raw as $key => $item ) {
			$item = (array) $item;
			$ref  = $item['template_id'] ?? ( $item['id'] ?? $key );
			if ( ! is_scalar( $ref ) ) {
				continue;
			}
			$items[] = array_filter( array(
				'block'    => $id . ':' . $ref,
				'title'    => html_entity_decode( wp_strip_all_tags( (string) ( $item['title'] ?? ( $item['name'] ?? $ref ) ) ), ENT_QUOTES ),
				'type'     => is_scalar( $item['type'] ?? '' ) ? (string) ( $item['type'] ?? '' ) : '',
				'category' => implode( ', ', self::words( $item['category'] ?? ( $item['categories'] ?? ( $item['subtype'] ?? '' ) ) ) ),
				'tags'     => implode( ', ', self::words( $item['tags'] ?? '' ) ),
				'preview'  => is_string( $item['url'] ?? null ) ? $item['url'] : '',
				'pro'      => ! empty( $item['isPro'] ) || ! empty( $item['is_pro'] ),
			) );
		}
		return $items;
	}

	private static function raw_items( array $source, $refresh ) {
		if ( 'files' === $source['kind'] ) {
			$items = array();
			foreach ( array_keys( self::files() ) as $path ) {
				$items[] = array( 'id' => $path, 'title' => ucwords( str_replace( array( '-', '_' ), ' ', basename( $path, '.json' ) ) ), 'category' => basename( dirname( $path ) ) );
			}
			return $items;
		}
		if ( 'requests' === $source['kind'] ) {
			$answer = call_user_func( $source['list'], $refresh ? array( 'sync' => true ) : array() );
			return is_wp_error( $answer ) ? $answer : (array) ( $answer['templates'] ?? ( $answer['items'] ?? $answer ) );
		}
		if ( $refresh && is_callable( array( get_class( $source['object'] ), 'get_library_data' ) ) && ( new ReflectionMethod( $source['object'], 'get_library_data' ) )->isStatic() ) {
			call_user_func( array( get_class( $source['object'] ), 'get_library_data' ), true );
		}
		return $source['object']->get_items();
	}

	/** Categories come as text, as a list, or as id => name. */
	private static function words( $value ) {
		$words = array();
		foreach ( (array) $value as $one ) {
			$one = is_array( $one ) ? ( $one['name'] ?? ( $one['title'] ?? ( $one['slug'] ?? '' ) ) ) : $one;
			if ( is_scalar( $one ) && '' !== (string) $one ) {
				$words[] = (string) $one;
			}
		}
		return $words;
	}

	// ------------------------------------------------------------------
	//  Fetching one block
	// ------------------------------------------------------------------

	/**
	 * The elements of a block, with its pictures in the media library.
	 *
	 * @param string   $block    "library:id" from items().
	 * @param int      $post_id  Page it is meant for.
	 * @param callable $on_import Brings the files of one element along; for blocks that come from a file.
	 * @return array|WP_Error elements, warnings
	 */
	public static function fetch( $block, $post_id, callable $on_import ) {
		// Elementor refuses SVG files even where the site allows them. It cleans each one before storing it.
		$svg = self::svg_allowed();
		if ( $svg ) {
			add_filter( 'elementor/files/allow_unfiltered_upload', '__return_true', 99 );
		}
		try {
			return self::get( $block, $post_id, $on_import );
		} finally {
			if ( $svg ) {
				remove_filter( 'elementor/files/allow_unfiltered_upload', '__return_true', 99 );
			}
		}
	}

	private static function get( $block, $post_id, callable $on_import ) {
		list( $id, $ref ) = array_pad( explode( ':', (string) $block, 2 ), 2, '' );
		$source           = self::sources()[ $id ] ?? null;
		if ( ! $source || '' === $ref ) {
			return WMC_Tool::error( 'wmc_no_block', 'There is no block "' . $block . '".', 'use the "block" value from wmc/elementor-list-blocks.' );
		}

		// Elementor leaves out widgets this site does not have without saying so. The answer of the library shows what was meant.
		$types  = array();
		$listen = function ( $response ) use ( &$types ) {
			$body = is_array( $response ) ? (string) wp_remote_retrieve_body( $response ) : '';
			if ( false !== strpos( $body, 'elType' ) ) {
				self::collect_types( json_decode( $body, true ), $types );
			}
			return $response;
		};
		add_filter( 'http_response', $listen );
		$db    = \Elementor\Plugin::$instance->db;
		$level = ob_get_level();
		ob_start();
		$db->switch_to_post( $post_id );
		try {
			$arguments = array( 'template_id' => ctype_digit( $ref ) ? (int) $ref : $ref, 'editor_post_id' => $post_id, 'source' => $id, 'with_page_settings' => false );
			if ( 'files' === $source['kind'] ) {
				$path = self::files()[ $ref ] ?? '';
				$data = $path ? json_decode( (string) file_get_contents( $path ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions
				self::collect_types( $data, $types );
			} elseif ( 'requests' === $source['kind'] ) {
				$data = call_user_func( $source['item'], $arguments );
			} else {
				$data = $source['object']->get_data( $arguments );
			}
		} catch ( \Throwable $e ) {
			$data = new WP_Error( 'wmc_library', $e->getMessage() );
		}
		$db->restore_current_post();
		self::close_buffers( $level );
		remove_filter( 'http_response', $listen );

		if ( is_wp_error( $data ) ) {
			return WMC_Tool::error( 'wmc_library', 'The library "' . $source['title'] . '" did not give out the block ' . $block . ': ' . wp_strip_all_tags( $data->get_error_message() ), 'if it needs a licence or a paid plan, tell the user; otherwise try once more.' );
		}
		$data    = json_decode( (string) wp_json_encode( $data ), true ); // Some answer with objects.
		$content = $data['content'] ?? ( $data['data']['content'] ?? ( isset( $data[0]['elType'] ) ? $data : null ) );
		$content = is_string( $content ) ? json_decode( $content, true ) : $content;
		$content = isset( $content['elType'] ) ? array( $content ) : $content;
		if ( ! is_array( $content ) || ! isset( $content[0]['elType'] ) ) {
			return WMC_Tool::error( 'wmc_library', 'The block ' . $block . ' came back empty.' );
		}
		self::collect_types( $content, $types );
		$missing = array();
		foreach ( array_keys( $types ) as $type ) {
			list( $el_type, $widget ) = array_pad( explode( '/', $type, 2 ), 2, '' );
			if ( ! WMC_Elementor_Schema::type( $el_type, $widget ) ) {
				$missing[] = $widget ? $widget : $el_type;
			}
		}
		if ( $missing ) {
			return WMC_Tool::error( 'wmc_missing_widgets', 'The block ' . $block . ' uses elements this site does not have: ' . implode( ', ', $missing ) . '. It would arrive incomplete, so nothing was added.', 'tell the user which plugin is off: usually the core plugin of the theme, an addon, or Elementor Pro.' );
		}

		$elements = array();
		foreach ( array_values( $content ) as $element ) {
			$element    = WMC_Elementor_Doc::with_new_ids( self::clean( $element ) );
			$elements[] = 'files' === $source['kind'] ? $on_import( $element ) : $element;
		}
		return array( 'elements' => $elements, 'warnings' => self::warnings( $block, $elements ) );
	}

	/** Whether this user may upload SVG files here, through this plugin's module or another plugin. */
	private static function svg_allowed() {
		foreach ( get_allowed_mime_types() as $extensions => $mime ) {
			if ( in_array( 'svg', explode( '|', $extensions ), true ) ) {
				return class_exists( 'DOMDocument' );
			}
		}
		return false;
	}

	private static function collect_types( $data, array &$types ) {
		if ( ! is_array( $data ) ) {
			return;
		}
		if ( isset( $data['elType'] ) && is_string( $data['elType'] ) ) {
			$types[ $data['elType'] . ( 'widget' === $data['elType'] ? '/' . ( $data['widgetType'] ?? '' ) : '' ) ] = true;
			$data = $data['elements'] ?? array();
		}
		foreach ( is_array( $data ) ? $data : array() as $value ) {
			self::collect_types( $value, $types );
		}
	}

	/** Without the rendered HTML that is meant for the open editor. */
	private static function clean( array $element ) {
		unset( $element['htmlCache'], $element['editSettings'], $element['defaultEditSettings'] );
		$element['settings'] = is_array( $element['settings'] ?? null ) ? $element['settings'] : array();
		$element['elements'] = array_map( array( self::class, 'clean' ), array_values( is_array( $element['elements'] ?? null ) ? $element['elements'] : array() ) );
		return $element;
	}

	/** Pictures that did not come along, and links to colors only the theme's demo has. */
	private static function warnings( $block, array $elements ) {
		$home   = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$remote = array();
		$blank  = 0;
		$dead   = array();
		$look   = function ( $value, $key ) use ( &$look, &$remote, &$blank, &$dead, $home ) {
			if ( is_array( $value ) ) {
				if ( isset( $value['url'] ) && is_string( $value['url'] ) && array_key_exists( 'id', $value ) ) {
					$host = (string) wp_parse_url( $value['url'], PHP_URL_HOST );
					if ( false !== strpos( $value['url'], 'images/placeholder' ) ) {
						++$blank;
					} elseif ( $host && $host !== $home ) {
						$remote[ $value['url'] ] = true;
					}
				}
				foreach ( $value as $name => $inner ) {
					$look( $inner, $name );
				}
			} elseif ( is_string( $value ) && preg_match( '#^globals/(colors|typography)\?id=([\w-]+)$#', $value, $match ) && ! in_array( $match[2], WMC_Elementor_Schema::global_ids( $match[1] ), true ) ) {
				$dead[ $match[2] ] = true;
			}
		};
		$look( $elements, '' );
		$out = array();
		if ( $blank ) {
			$out[] = $block . ': ' . $blank . ' picture(s) could not be copied and show a grey placeholder. ' . ( self::svg_allowed() ? 'Choose others from the media library.' : 'Often these are SVG icons, which this site does not accept. The owner can allow them under MCP Connector > Modules > SVG uploads; then undo and import the block again.' );
		}
		if ( $remote ) {
			$out[] = $block . ': ' . count( $remote ) . ' picture(s) still load from the theme maker\'s server. Replace them before the page goes live, e.g. ' . implode( ', ', array_slice( array_keys( $remote ), 0, 3 ) ) . '.';
		}
		if ( $dead ) {
			$out[] = $block . ': links to ' . count( $dead ) . ' site colors or fonts that only the theme\'s demo has, so those parts use default colors. wmc/elementor-check-page names the elements.';
		}
		return $out;
	}

	private static function close_buffers( $level ) {
		while ( ob_get_level() > $level ) {
			ob_end_clean();
		}
	}
}
