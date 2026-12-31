<?php
/**
 * Elementor: read, build and edit pages, site design and templates.
 *
 * Covers the classic editor (containers, sections and widgets, also those of other plugins).
 * Pages of the new Atomic Editor are left to Elementor's own elementor/* abilities, which
 * can be offered through this connection with the "Atomic Editor" toggle.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once WMC_PLUGIN_DIR . 'includes/elementor/class-wmc-elementor-schema.php';
require_once WMC_PLUGIN_DIR . 'includes/elementor/class-wmc-elementor-doc.php';
require_once WMC_PLUGIN_DIR . 'includes/elementor/class-wmc-elementor-check.php';
require_once WMC_PLUGIN_DIR . 'includes/elementor/class-wmc-elementor-library.php';

class WMC_Elementor {

	const MAX_ELEMENTS = 300;

	/** Settings whose text says what an element is about, most telling first. */
	const TEXT_KEYS = array( 'title', 'title_text', 'editor', 'text', 'heading', 'description_text', 'alert_title', 'testimonial_content', 'html', 'shortcode', 'inner_text', 'caption' );

	/** Setting types that hold words a visitor reads. */
	const TEXT_TYPES = array( 'text', 'textarea', 'wysiwyg' );

	public static function init() {
		WMC_Tool::module(
			array(
				'id'      => 'elementor',
				'title'   => 'Elementor',
				'icon'    => '🎨',
				'active'  => array( self::class, 'active' ),
				'toggles' => array(
					'read'   => array( 'label' => 'Read Pages, Widgets and Site Design', 'desc' => 'Page structure, settings, available widgets, colors, fonts and templates.', 'badge' => 'read' ),
					'create' => array( 'label' => 'Create Pages and Templates', 'desc' => 'Build, copy and import pages, and save templates. New pages are drafts unless publishing was asked for.', 'badge' => 'write' ),
					'edit'   => array( 'label' => 'Edit Pages', 'desc' => 'Add, change and move elements, replace text and change page settings. Every save is checked and can be undone.', 'badge' => 'write' ),
					'remove' => array( 'label' => 'Remove Elements', 'desc' => 'Remove an element and everything inside it. Can be undone.', 'badge' => 'danger' ),
					'design' => array( 'label' => 'Change Site Design', 'desc' => 'Site colors, fonts, buttons and layout. Affects every page.', 'badge' => 'write' ),
					'native' => array( 'label' => 'Atomic Editor (Elementor\'s own tools)', 'desc' => 'Switches on the elementor/* tools of Elementor 4 for pages made with the new Atomic Editor.', 'badge' => 'write', 'default' => 0 ),
				),
				'prompt'  => 'Start with wmc/elementor-status. New page: wmc/elementor-get-kit for the site colors and fonts, then wmc/elementor-build-page with the whole page in one call (dry_run first when it is large). Existing page: wmc/elementor-inspect for element IDs, wmc/elementor-get-widget-schema for setting names, then wmc/elementor-update-elements, or wmc/elementor-edit-page to add, change and move in one save. Ready-made blocks of the theme: wmc/elementor-list-blocks, then wmc/elementor-import-blocks. Afterwards run wmc/elementor-check-page and fix its problems. Demanding layouts (grids, overlaps, gradients, hover effects): wmc/get-guide elementor-page-building, references/complex-design.md. Link colors and fonts to the site design ("global:primary") instead of repeating values. Always pass warnings on to the user. Elements marked atomic are edited with elementor/* tools only.',
			)
		);
		add_action( 'wmc_register_tools', array( self::class, 'register' ) );
		// Elementor reads this option to decide whether its own abilities exist.
		add_filter( 'pre_option_elementor_mcp_enabled', function ( $value ) {
			return WMC_Tool::enabled( 'elementor', 'native' ) ? '1' : $value;
		} );
	}

	public static function active() {
		return defined( 'ELEMENTOR_VERSION' ) && class_exists( '\Elementor\Plugin' );
	}

	// ------------------------------------------------------------------
	//  Registration
	// ------------------------------------------------------------------

	private static function tool( $slug, $label, $description, $toggle, array $properties = array(), array $required = array() ) {
		WMC_Tool::register(
			'wmc/elementor-' . $slug,
			array(
				'label'       => 'Elementor: ' . $label,
				'description' => $description,
				'properties'  => $properties,
				'required'    => $required,
				'readonly'    => 'read' === $toggle,
				'destructive' => 'remove' === $toggle,
				'toggle'      => array( 'elementor', $toggle ),
				'permission'  => array( self::class, 'design' === $toggle ? 'can_design' : 'can_edit' ),
				'execute'     => function ( array $input ) use ( $slug ) {
					WMC_Elementor_Schema::boot();
					try {
						return call_user_func( array( self::class, str_replace( '-', '_', $slug ) ), $input );
					} finally {
						WMC_Elementor_Doc::unlock();
					}
				},
			)
		);
	}

	/** Each page is checked again when it is opened. */
	public static function can_edit( $input = array() ) {
		$id = (int) ( ( (array) $input )['post_id'] ?? 0 );
		return $id ? current_user_can( 'edit_post', $id ) : current_user_can( 'edit_pages' );
	}

	public static function can_design() {
		return current_user_can( 'manage_options' );
	}

	public static function register() {
		if ( ! self::active() ) {
			return;
		}

		$post_id  = array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Page or post ID.' );
		$element  = array( 'type' => 'string', 'description' => 'Element ID from elementor-inspect, e.g. "6af611e".' );
		$dry_run  = array( 'type' => 'boolean', 'default' => false, 'description' => 'Check everything and report, without saving.' );
		$settings = array(
			'type'                 => 'object',
			'additionalProperties' => true,
			'description'          => 'Setting name to value. Short forms work: "20px", "10px 20px", 50, true, "https://...", "fas fa-star", "global:primary", and CSS such as background "linear-gradient(135deg, #111, #f05)", border "1px solid #eee", box_shadow "0 4px 20px rgba(0,0,0,.1)". Add _tablet or _mobile to a responsive name. null resets a setting.',
		);
		$elements = array(
			'type'        => 'array',
			'minItems'    => 1,
			'description' => 'Tree of { "type": "container" or a widget name, "settings": {...}, "children": [...], "label": "optional name" }. Only containers have children, except tabs and accordions. Columns: a container with flex_direction "row" and one container per column.',
			'items'       => array( 'type' => 'object', 'additionalProperties' => true ),
		);
		$place = array(
			'parent_id' => array( 'type' => 'string', 'description' => 'Container to put it in. Leave out for the page itself.' ),
			'position'  => array( 'type' => 'integer', 'minimum' => 0, 'description' => '0 is first. Default: last.' ),
			'before_id' => array( 'type' => 'string', 'description' => 'Put it right before this element.' ),
			'after_id'  => array( 'type' => 'string', 'description' => 'Put it right after this element.' ),
		);

		// Reading.
		self::tool( 'status', 'Status', 'Elementor version, Pro or not, which editor this site uses, breakpoints, and which tools to use.', 'read' );
		self::tool( 'inspect', 'Inspect Page', 'The element tree of a page: IDs, types, names and a piece of text. Start here before any change.', 'read', array(
			'post_id'    => $post_id,
			'element_id' => array( 'type' => 'string', 'description' => 'Only this element and what is in it.' ),
			'search'     => array( 'type' => 'string', 'description' => 'Only elements whose type, name or text contains this.' ),
			'depth'      => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Levels to show.' ),
		), array( 'post_id' ) );
		self::tool( 'get-element', 'Get Element', 'All stored settings of one element, and where it sits.', 'read', array( 'post_id' => $post_id, 'element_id' => $element ), array( 'post_id', 'element_id' ) );
		self::tool( 'list-widgets', 'List Widgets', 'Widgets available on this site, including those of other plugins.', 'read', array( 'search' => array( 'type' => 'string' ) ) );
		self::tool( 'get-widget-schema', 'Widget Settings', 'Setting names, allowed values and formats of a widget or "container". Shows the content settings; styling is listed by section, so ask again with section or search.', 'read', array(
			'type'    => array( 'type' => 'string', 'description' => 'Widget name, "container", "page" (page settings) or "site" (site design).' ),
			'section' => array( 'type' => 'string', 'description' => 'Section name from an earlier answer.' ),
			'search'  => array( 'type' => 'string', 'description' => 'Part of a setting name or label, e.g. "padding".' ),
			'page'    => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1, 'description' => 'Next page when "more" is above 0.' ),
		), array( 'type' ) );
		self::tool( 'list-choices', 'Find Icon, Font or Animation', 'Search the names of icons (Font Awesome), fonts, entrance animations and hover animations that can be used in settings.', 'read', array(
			'kind'   => array( 'type' => 'string', 'enum' => array( 'icon', 'font', 'animation', 'hover_animation', 'exit_animation' ) ),
			'search' => array( 'type' => 'string', 'description' => 'Part of the name, e.g. "arrow". Needed for icons and fonts.' ),
		), array( 'kind' ) );
		self::tool( 'check-page', 'Check Page Design', 'Review a page for design and accessibility mistakes: hard to read colors, sizes too large for phones, missing alt texts, sample texts, headings, broken links to site colors. Names the element and the fix. Changes nothing.', 'read', array( 'post_id' => $post_id ), array( 'post_id' ) );
		self::tool( 'find-text', 'Find Text', 'Find words or links in one page or in all Elementor pages and templates.', 'read', array(
			'find'          => array( 'type' => 'string', 'minLength' => 2 ),
			'post_ids'      => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'description' => 'Default: all.' ),
			'include_links' => array( 'type' => 'boolean', 'default' => true ),
			'page'          => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ),
		), array( 'find' ) );
		self::tool( 'get-kit', 'Get Site Design', 'Site colors, fonts, button and layout settings, with the names to use as "global:name".', 'read' );
		self::tool( 'list-templates', 'List Templates', 'Saved Elementor templates.', 'read', array( 'search' => array( 'type' => 'string' ), 'type' => array( 'type' => 'string' ) ) );
		self::tool( 'list-blocks', 'List Theme Blocks', 'Ready-made blocks, sections and pages from the template library of the theme or an addon plugin: the same library the editor shows, without opening the editor. Also blocks the theme ships as files. Without source: the libraries of this site and their categories.', 'read', array(
			'source'   => array( 'type' => 'string', 'description' => 'Library from an earlier answer.' ),
			'search'   => array( 'type' => 'string', 'description' => 'Words in the title, category or tags, e.g. "pricing".' ),
			'category' => array( 'type' => 'string' ),
			'type'     => array( 'type' => 'string', 'description' => 'For example section or page.' ),
			'page'     => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ),
			'refresh'  => array( 'type' => 'boolean', 'default' => false, 'description' => 'Fetch the list from the theme maker again.' ),
		) );
		self::tool( 'export-page', 'Export Page', 'A page or template as Elementor JSON, to keep or to import elsewhere.', 'read', array( 'post_id' => $post_id ), array( 'post_id' ) );

		// Creating.
		self::tool( 'build-page', 'Build Page', 'Create a page from a tree of elements in one call, or add to or replace the elements of an existing Elementor page (post_id). New pages are drafts. Everything is checked first; nothing is saved when something is wrong.', 'create', array(
			'title'         => array( 'type' => 'string', 'description' => 'Needed for a new page.' ),
			'post_type'     => array( 'type' => 'string', 'default' => 'page' ),
			'status'        => array( 'type' => 'string', 'enum' => array( 'draft', 'publish', 'private', 'pending' ), 'default' => 'draft' ),
			'slug'          => array( 'type' => 'string' ),
			'template'      => array( 'type' => 'string', 'enum' => array( 'default', 'elementor_header_footer', 'elementor_canvas' ), 'description' => 'elementor_header_footer: full width with the site header and footer. elementor_canvas: nothing but your elements.' ),
			'elements'      => $elements,
			'page_settings' => $settings,
			'post_id'       => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Work on this existing page instead of creating one.' ),
			'mode'          => array( 'type' => 'string', 'enum' => array( 'append', 'replace' ), 'default' => 'append', 'description' => 'For an existing page.' ),
			'dry_run'       => $dry_run,
		), array( 'elements' ) );
		self::tool( 'duplicate-page', 'Duplicate Page', 'Copy an Elementor page or template as a draft.', 'create', array( 'post_id' => $post_id, 'title' => array( 'type' => 'string' ) ), array( 'post_id' ) );
		self::tool( 'import-page', 'Import Page', 'Create a draft from Elementor JSON (elementor-export-page or a template file). Images are copied into the media library.', 'create', array(
			'data'      => array( 'type' => 'object', 'additionalProperties' => true, 'description' => 'Object with "content" and optionally "title" and "page_settings".' ),
			'title'     => array( 'type' => 'string' ),
			'post_type' => array( 'type' => 'string', 'default' => 'page' ),
		), array( 'data' ) );
		self::tool( 'save-template', 'Save Template', 'Save a page, or one container of it, as a reusable template.', 'create', array( 'post_id' => $post_id, 'element_id' => array( 'type' => 'string', 'description' => 'Only this container. Default: the whole page.' ), 'title' => array( 'type' => 'string', 'minLength' => 1 ) ), array( 'post_id', 'title' ) );

		// Editing.
		self::tool( 'add-elements', 'Add Elements', 'Add containers or widgets to a page, at a chosen place.', 'edit', array( 'post_id' => $post_id, 'elements' => $elements ) + $place + array( 'dry_run' => $dry_run ), array( 'post_id', 'elements' ) );
		self::tool( 'update-elements', 'Update Elements', 'Change settings of one or more elements in one save. Only the settings you send change. Lists such as tabs or icon lists are sent complete; items keep their other settings when you include their _id.', 'edit', array(
			'post_id' => $post_id,
			'changes' => array(
				'type'     => 'array',
				'minItems' => 1,
				'items'    => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'element_id', 'settings' ),
					'properties'           => array( 'element_id' => $element, 'settings' => $settings ),
				),
			),
			'dry_run' => $dry_run,
		), array( 'post_id', 'changes' ) );
		self::tool( 'edit-page', 'Edit Page in One Save', 'Several changes to one page, done in order and saved once: add, update, move and duplicate elements. All or nothing. Much faster than separate calls, and one undo takes it all back.', 'edit', array(
			'post_id'    => $post_id,
			'operations' => array(
				'type'     => 'array',
				'minItems' => 1,
				'maxItems' => 100,
				'items'    => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'action' ),
					'properties'           => array(
						'action'     => array( 'type' => 'string', 'enum' => array( 'add', 'update', 'move', 'duplicate' ) ),
						'element_id' => array( 'type' => 'string', 'description' => 'For update, move and duplicate.' ),
						'settings'   => array( 'description' => 'For update.' ) + $settings,
						'elements'   => array( 'description' => 'For add; same form as in elementor-build-page.' ) + $elements,
					) + $place,
				),
			),
			'dry_run'    => $dry_run,
		), array( 'post_id', 'operations' ) );
		self::tool( 'move-element', 'Move Element', 'Move an element with everything in it to another place on the page.', 'edit', array( 'post_id' => $post_id, 'element_id' => $element ) + $place, array( 'post_id', 'element_id' ) );
		self::tool( 'duplicate-element', 'Duplicate Element', 'Copy an element with everything in it, right after itself or at a chosen place.', 'edit', array( 'post_id' => $post_id, 'element_id' => $element ) + $place, array( 'post_id', 'element_id' ) );
		self::tool( 'update-page-settings', 'Update Page Settings', 'Page title, status, layout template, background, hiding the title. Names: elementor-get-widget-schema with type "page". Only what you send changes.', 'edit', array( 'post_id' => $post_id, 'settings' => $settings, 'dry_run' => $dry_run ), array( 'post_id', 'settings' ) );
		self::tool( 'replace-text', 'Replace Text', 'Replace words or links in the texts of given pages. dry_run is on by default; show the user the matches, then send dry_run=false.', 'edit', array(
			'find'          => array( 'type' => 'string', 'minLength' => 2 ),
			'replace'       => array( 'type' => 'string' ),
			'post_ids'      => array( 'type' => 'array', 'minItems' => 1, 'maxItems' => 25, 'items' => array( 'type' => 'integer' ), 'description' => 'From elementor-find-text.' ),
			'include_links' => array( 'type' => 'boolean', 'default' => false ),
			'dry_run'       => array( 'type' => 'boolean', 'default' => true ),
		), array( 'find', 'replace', 'post_ids' ) );
		self::tool( 'import-blocks', 'Import Theme Blocks', 'Insert ready-made blocks of the theme or an addon into a page, as its Insert button in the editor does, with their pictures. Several blocks go in one call and one save, in the given order. Leave post_id out and give title for a new draft page.', 'edit', array(
			'blocks'   => array( 'type' => 'array', 'minItems' => 1, 'maxItems' => 10, 'items' => array( 'type' => 'string' ), 'description' => 'The "block" values from elementor-list-blocks.' ),
			'post_id'  => $post_id,
			'title'    => array( 'type' => 'string', 'description' => 'For a new page.' ),
			'template' => array( 'type' => 'string', 'enum' => array( 'default', 'elementor_header_footer', 'elementor_canvas' ), 'description' => 'Layout of a new page.' ),
		) + $place, array( 'blocks' ) );
		self::tool( 'apply-template', 'Apply Template', 'Insert a saved template into a page. Also copies a section of another Elementor page: template_id is then that page, element_id the section.', 'edit', array( 'post_id' => $post_id, 'template_id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Template, or any Elementor page.' ), 'element_id' => array( 'type' => 'string', 'description' => 'Only this element of it. Default: everything.' ) ) + $place, array( 'post_id', 'template_id' ) );
		self::tool( 'regenerate-css', 'Regenerate CSS', 'Rebuild the generated styles of one page, or of the whole site when post_id is left out. Use when a design looks outdated.', 'edit', array( 'post_id' => $post_id ) );
		self::tool( 'remove-element', 'Remove Element', 'Remove an element and everything in it.', 'remove', array( 'post_id' => $post_id, 'element_id' => $element ), array( 'post_id', 'element_id' ) );

		// Site design.
		self::tool( 'update-colors', 'Update Site Colors', 'Change site colors or add new ones. Every element linked to a color follows. The four base colors are primary, secondary, text and accent.', 'design', array(
			'colors' => array(
				'type'     => 'array',
				'minItems' => 1,
				'items'    => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'id'    => array( 'type' => 'string', 'description' => 'primary, secondary, text, accent, or the id of a custom color. Leave out to add one.' ),
						'title' => array( 'type' => 'string' ),
						'color' => array( 'type' => 'string', 'description' => '#RRGGBB or rgba().' ),
					),
				),
			),
			'remove' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => 'IDs of custom colors to remove. Refused while pages use them.' ),
		) );
		self::tool( 'update-fonts', 'Update Site Fonts', 'Change the site fonts or add new ones. Base fonts: primary (headings), secondary (subheadings), text (body), accent (buttons).', 'design', array(
			'fonts'  => array(
				'type'     => 'array',
				'minItems' => 1,
				'items'    => array(
					'type'                 => 'object',
					'additionalProperties' => true,
					'description'          => 'id, title, and any of: font_family, font_size, font_weight, line_height, letter_spacing, text_transform, font_style (sizes also with _tablet and _mobile).',
				),
			),
			'remove' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
		) );
		self::tool( 'update-site-settings', 'Update Site Design Settings', 'Default button, heading, link, form and image styles, content width and space between widgets. Names: elementor-get-widget-schema with type "site".', 'design', array( 'settings' => $settings, 'dry_run' => $dry_run ), array( 'settings' ) );
	}

	// ------------------------------------------------------------------
	//  Reading
	// ------------------------------------------------------------------

	public static function status() {
		$experiments = \Elementor\Plugin::$instance->experiments;
		$atomic      = $experiments->get_features( 'e_atomic_elements' ) && $experiments->is_feature_active( 'e_atomic_elements' );
		$native      = function_exists( 'wp_has_ability' ) && wp_has_ability( 'elementor/build-composition' );
		$breakpoints = array();
		foreach ( \Elementor\Plugin::$instance->breakpoints->get_active_breakpoints() as $name => $breakpoint ) {
			$breakpoints[ $name ] = $breakpoint->get_value() . 'px';
		}
		$counts = array();
		foreach ( get_post_types( array( 'public' => true ) ) as $post_type ) {
			if ( post_type_supports( $post_type, 'elementor' ) ) {
				$counts[] = $post_type;
			}
		}
		$advice = 'Use the wmc/elementor-* tools.';
		if ( $atomic ) {
			$advice .= $native
				? ' The Atomic Editor is on: new pages can also be built with elementor/build-composition, which takes plain CSS. Use one kind per page, and elementor/manage-elements for elements marked atomic.'
				: ' The Atomic Editor is on, but its tools are not offered here. To edit atomic elements the site owner can switch on "Atomic Editor" under MCP Connector > Elementor.';
		}
		return array(
			'version'         => ELEMENTOR_VERSION,
			'pro'             => defined( 'ELEMENTOR_PRO_VERSION' ) ? ELEMENTOR_PRO_VERSION : false,
			'containers'      => (bool) WMC_Elementor_Schema::type( 'container' ),
			'atomic_editor'   => (bool) $atomic,
			'atomic_tools'    => (bool) $native,
			'breakpoints'     => $breakpoints,
			'post_types'      => $counts,
			'theme'           => wp_get_theme()->get( 'Name' ),
			'elementor_pages' => count( self::page_ids() ),
			'advice'          => $advice,
		);
	}

	/** IDs of everything built with Elementor that this user may edit. */
	private static function page_ids() {
		$ids = get_posts( array(
			'post_type'        => 'any',
			'post_status'      => array( 'publish', 'draft', 'private', 'pending', 'future' ),
			'posts_per_page'   => -1,
			'fields'           => 'ids',
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'meta_key'         => '_elementor_edit_mode', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'       => 'builder', // phpcs:ignore WordPress.DB.SlowDBQuery
			'suppress_filters' => true,
		) );
		$templates = get_posts( array( 'post_type' => 'elementor_library', 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => -1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC' ) );
		$kit       = (int) get_option( 'elementor_active_kit' );
		return array_values( array_filter( array_unique( array_merge( $ids, $templates ) ), function ( $id ) use ( $kit ) {
			return $id !== $kit && current_user_can( 'edit_post', $id );
		} ) );
	}

	public static function inspect( array $input ) {
		$doc = WMC_Elementor_Doc::read( $input['post_id'] );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		$root = null;
		if ( ! empty( $input['element_id'] ) ) {
			$found = $doc->find( $input['element_id'] );
			if ( ! $found ) {
				return $doc->not_found( $input['element_id'] );
			}
			$root = array( $found );
		}
		$search = (string) ( $input['search'] ?? '' );
		$depth  = (int) ( $input['depth'] ?? 99 );

		$rows   = array();
		$atomic = false;
		$design = array( 'global' => array(), 'colors' => array(), 'fonts' => array() );
		$doc->walk( function ( $element, $level, $parent ) use ( &$rows, &$atomic, &$design, $search, $depth ) {
			$type     = $element['widgetType'] ?? $element['elType'];
			$settings = is_array( $element['settings'] ?? null ) ? $element['settings'] : array();
			$row      = array( 'id' => $element['id'] ?? '', 'type' => $type );
			$name     = $settings['_title'] ?? ( $element['editor_settings']['title'] ?? '' );
			if ( $name ) {
				$row['label'] = $name;
			}
			$text = self::text_of( $settings );
			if ( '' !== $text ) {
				$row['text'] = $text;
			}
			$object = WMC_Elementor_Schema::type( $element['elType'] ?? '', $element['widgetType'] ?? '' );
			if ( ! $object ) {
				$row['missing'] = 'the plugin of this element is off';
			} elseif ( WMC_Elementor_Schema::is_atomic( $object ) ) {
				$row['atomic'] = true;
				$atomic        = true;
			}
			if ( ! empty( $settings['flex_direction'] ) || ! empty( $settings['container_type'] ) ) {
				$row['layout'] = $settings['flex_direction'] ?? $settings['container_type'];
			}
			foreach ( array_filter( $settings['__globals__'] ?? array() ) as $reference ) {
				$design['global'][ $reference ] = true;
			}
			foreach ( $settings as $key => $value ) {
				if ( is_string( $value ) && preg_match( '/^#[0-9a-f]{3,8}$/i', $value ) ) {
					$design['colors'][ strtoupper( $value ) ] = true;
				} elseif ( is_string( $value ) && '' !== $value && 'font_family' === substr( $key, -11 ) ) {
					$design['fonts'][ $value ] = true;
				}
			}
			if ( '' !== $search ) {
				if ( false === stripos( implode( ' ', array( $type, $name, wp_strip_all_tags( (string) wp_json_encode( $settings, JSON_UNESCAPED_UNICODE ) ) ) ), $search ) ) {
					return;
				}
				$row['parent'] = $parent['id'] ?? '';
			} elseif ( $level >= $depth ) {
				return;
			} else {
				$row['level'] = $level;
			}
			$rows[] = $row;
		}, $root );

		$document = \Elementor\Plugin::$instance->documents->get( $doc->id );
		return array(
			'post_id'       => $doc->id,
			'title'         => get_the_title( $doc->id ),
			'status'        => get_post_status( $doc->id ),
			'url'           => get_permalink( $doc->id ),
			'document_type' => $document ? $document->get_name() : '',
			'template'      => get_page_template_slug( $doc->id ) ? get_page_template_slug( $doc->id ) : 'default',
			'is_front_page' => 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $doc->id,
			'total'         => $doc->count(),
			'elements'      => array_slice( $rows, 0, 400 ),
			'more'          => count( $rows ) > 400 ? 'Only the first 400 are shown; use element_id, depth or search.' : '',
			'design_used'   => array( 'global' => array_keys( $design['global'] ), 'own_colors' => array_keys( $design['colors'] ), 'own_fonts' => array_keys( $design['fonts'] ) ),
			'next_step'     => $atomic ? 'Elements marked atomic: use elementor/* tools. Others: wmc/elementor-update-elements.' : 'wmc/elementor-get-element for the settings of one element, wmc/elementor-update-elements to change it.',
		);
	}

	private static function text_of( array $settings ) {
		foreach ( self::TEXT_KEYS as $key ) {
			$value = $settings[ $key ] ?? '';
			if ( is_array( $value ) ) { // Atomic values are wrapped.
				$value = $value['value'] ?? '';
			}
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $value ) ) );
				if ( '' !== $text ) {
					return mb_strlen( $text ) > 80 ? mb_substr( $text, 0, 80 ) . '…' : $text;
				}
			}
		}
		foreach ( $settings as $key => $value ) {
			if ( is_array( $value ) && isset( $value[0]['_id'] ) ) {
				return count( $value ) . ' items in ' . $key;
			}
		}
		return isset( $settings['image']['url'] ) && is_string( $settings['image']['url'] ) ? basename( $settings['image']['url'] ) : '';
	}

	public static function get_element( array $input ) {
		$doc = WMC_Elementor_Doc::read( $input['post_id'] );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		$path = $doc->path( $input['element_id'] );
		if ( null === $path ) {
			return $doc->not_found( $input['element_id'] );
		}
		$element = $doc->at( $path );
		$index   = array_pop( $path );
		return array(
			'id'        => $element['id'],
			'type'      => $element['widgetType'] ?? $element['elType'],
			'atomic'    => WMC_Elementor_Schema::is_atomic( WMC_Elementor_Schema::type( $element['elType'], $element['widgetType'] ?? '' ) ),
			'parent_id' => $path ? $doc->at( $path )['id'] : '',
			'position'  => $index,
			'settings'  => (object) ( $element['settings'] ?? array() ),
			'children'  => array_map( function ( $child ) {
				return array( 'id' => $child['id'], 'type' => $child['widgetType'] ?? $child['elType'] );
			}, $element['elements'] ?? array() ),
		);
	}

	public static function list_widgets( array $input ) {
		$search  = (string) ( $input['search'] ?? '' );
		$widgets = array();
		foreach ( \Elementor\Plugin::$instance->widgets_manager->get_widget_types() as $name => $widget ) {
			if ( 0 === strpos( $name, 'common' ) || 0 === strpos( $name, 'wp-widget-' ) || ! $widget->show_in_panel() ) {
				continue;
			}
			$row = array( 'type' => $name, 'title' => $widget->get_title(), 'category' => implode( ', ', (array) $widget->get_categories() ) );
			if ( WMC_Elementor_Schema::is_atomic( $widget ) ) {
				$row['atomic'] = true;
			}
			if ( WMC_Elementor_Schema::is_nested( $widget ) ) {
				$row['children'] = 'one container per item';
			}
			if ( '' === $search || false !== stripos( implode( ' ', array( $name, $row['title'], $row['category'], implode( ' ', (array) $widget->get_keywords() ) ) ), $search ) ) {
				$widgets[] = $row;
			}
		}
		return array( 'total' => count( $widgets ), 'widgets' => $widgets, 'next_step' => 'wmc/elementor-get-widget-schema for the settings of one.' );
	}

	public static function get_widget_schema( array $input ) {
		$name = $input['type'];
		if ( 'site' === $name ) {
			$stack = \Elementor\Plugin::$instance->kits_manager->get_active_kit();
		} elseif ( 'page' === $name ) {
			$stack = self::sample_page();
		} else {
			$stack = WMC_Elementor_Schema::type( $name ) ?? WMC_Elementor_Schema::type( 'widget', $name );
		}
		if ( ! $stack ) {
			return WMC_Tool::error( 'wmc_no_widget', 'There is no widget "' . $name . '" on this site.', 'see wmc/elementor-list-widgets.' );
		}
		if ( WMC_Elementor_Schema::is_atomic( $stack ) ) {
			return WMC_Tool::error( 'wmc_atomic', '"' . $name . '" belongs to the new Atomic Editor.', 'use elementor/get-widget-schemas and elementor/build-composition.' );
		}
		return array( 'type' => $name ) + WMC_Elementor_Schema::describe( $stack, (string) ( $input['search'] ?? '' ), (string) ( $input['section'] ?? '' ), max( 1, (int) ( $input['page'] ?? 1 ) ) );
	}

	public static function list_choices( array $input ) {
		$kind = $input['kind'];
		if ( 'icon' === $kind ) {
			$names = array();
			foreach ( WMC_Elementor_Schema::icons() as $prefix => $icons ) {
				foreach ( $icons as $icon ) {
					$names[] = $prefix . ' fa-' . $icon;
				}
			}
		} elseif ( 'font' === $kind ) {
			$names = array_keys( \Elementor\Fonts::get_fonts() );
		} else {
			$names = WMC_Elementor_Schema::animations( $kind );
		}
		foreach ( preg_split( '/[\s-]+/', (string) ( $input['search'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
			$names = array_values( array_filter( $names, function ( $name ) use ( $word ) {
				return false !== stripos( $name, $word );
			} ) );
		}
		$out = array( 'total' => count( $names ), 'names' => array_slice( $names, 0, 100 ) );
		if ( count( $names ) > 100 ) {
			$out['more'] = 'Only 100 are shown; use search.';
		} elseif ( ! $names ) {
			$out['more'] = 'Nothing has this in its name. Try another word.';
		}
		return $out;
	}

	public static function check_page( array $input ) {
		$doc = WMC_Elementor_Doc::read( $input['post_id'] );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		$issues   = WMC_Elementor_Check::run( $doc );
		$problems = count( array_filter( $issues, function ( $issue ) {
			return 'problem' === $issue['level'];
		} ) );
		return array(
			'post_id'   => $doc->id,
			'elements'  => $doc->count(),
			'problems'  => $problems,
			'hints'     => count( $issues ) - $problems,
			'issues'    => array_slice( $issues, 0, 80 ),
			'not_seen'  => 'This reads the settings only. Overlaps, theme styles and text on images need a look in a browser, on desktop and phone width.',
			'next_step' => $problems ? 'Fix the problems with one wmc/elementor-edit-page call.' : '',
		);
	}

	// ------------------------------------------------------------------
	//  Creating
	// ------------------------------------------------------------------

	/** Create an empty Elementor page. Returns a document or WP_Error. */
	private static function create( $title, $post_type, $status, $slug = '' ) {
		$type = get_post_type_object( $post_type );
		if ( ! $type || ! post_type_supports( $post_type, 'elementor' ) ) {
			return WMC_Tool::error( 'wmc_post_type', 'Elementor is not switched on for "' . $post_type . '".', 'the site owner can add it under Elementor > Settings > Post Types.' );
		}
		if ( ! current_user_can( $type->cap->create_posts ) || ( in_array( $status, array( 'publish', 'private' ), true ) && ! current_user_can( $type->cap->publish_posts ) ) ) {
			return WMC_Tool::error( 'wmc_forbidden', 'You cannot create or publish this kind of page.' );
		}
		$id = wp_insert_post( wp_slash( array( 'post_title' => $title, 'post_type' => $post_type, 'post_status' => $status, 'post_name' => $slug, 'meta_input' => array( '_elementor_edit_mode' => 'builder' ) ) ), true );
		return is_wp_error( $id ) ? $id : WMC_Elementor_Doc::read( $id );
	}

	/** Remove a page that could not be filled, so failed attempts leave nothing behind. */
	private static function abandon( $doc, $error ) {
		wp_delete_post( $doc->id, true );
		return new WP_Error( $error->get_error_code(), str_replace( ' The page was put back to how it was before.', ' No page was created.', $error->get_error_message() ) );
	}

	public static function build_page( array $input ) {
		$existing = ! empty( $input['post_id'] );
		if ( $existing ) {
			$doc = WMC_Elementor_Doc::open( $input['post_id'] );
			if ( is_wp_error( $doc ) ) {
				return $doc;
			}
		} elseif ( '' === trim( (string) ( $input['title'] ?? '' ) ) ) {
			return WMC_Tool::error( 'wmc_no_title', 'A new page needs a title.', 'add title, or post_id to work on an existing page.' );
		} else {
			$doc = new WMC_Elementor_Doc();
		}

		$specs = $input['elements'];
		foreach ( $specs as $index => $spec ) {
			$kind = is_array( $spec ) ? ( $spec['elType'] ?? ( $spec['type'] ?? 'container' ) ) : '';
			if ( is_array( $spec ) && ! in_array( $kind, array( 'container', 'section', 'column' ), true ) && null === WMC_Elementor_Schema::type( $kind ) ) {
				$specs[ $index ] = array( 'type' => 'container', 'children' => array( $spec ) );
				$doc->notes[]    = 'elements[' . $index . ']: put in a container, because a widget cannot stand directly on the page.';
			}
		}
		$new = $doc->build( $specs );
		if ( is_wp_error( $new ) ) {
			return $new;
		}

		$page_settings = null;
		$wanted        = (array) ( $input['page_settings'] ?? array() );
		if ( isset( $input['template'] ) ) {
			$wanted['template'] = $input['template'];
		}
		if ( $wanted ) {
			$checked = self::page_settings( $existing ? $doc->id : 0, $wanted );
			if ( is_wp_error( $checked ) ) {
				return $checked;
			}
			$page_settings = $checked['settings'];
			$doc->notes    = array_merge( $doc->notes, $checked['notes'] );
			$doc->warnings = array_merge( $doc->warnings, $checked['warnings'] );
		}

		if ( $existing && 'replace' === ( $input['mode'] ?? 'append' ) ) {
			$doc->elements = array();
		}
		$placed = $doc->insert( array( array(), count( $doc->elements ) ), $new );
		if ( is_wp_error( $placed ) ) {
			return $placed;
		}
		if ( $doc->count() > self::MAX_ELEMENTS && ! $existing ) {
			return WMC_Tool::error( 'wmc_too_many', 'That is ' . $doc->count() . ' elements in one call; the limit is ' . self::MAX_ELEMENTS . '.', 'build the first part, then add the rest with post_id and mode "append".' );
		}
		if ( ! empty( $input['dry_run'] ) ) {
			return array( 'dry_run' => true, 'elements' => $doc->count(), 'notes' => $doc->notes, 'warnings' => $doc->warnings, 'next_step' => 'Nothing was saved. Send the same call without dry_run.' );
		}

		if ( ! $existing ) {
			$created = self::create( $input['title'], $input['post_type'] ?? 'page', $input['status'] ?? 'draft', sanitize_title( $input['slug'] ?? '' ) );
			if ( is_wp_error( $created ) ) {
				return $created;
			}
			$created->elements = $doc->elements;
			$created->notes    = $doc->notes;
			$created->warnings = $doc->warnings;
			$doc               = $created;
		}
		$saved = $doc->save( true, $page_settings );
		if ( is_wp_error( $saved ) ) {
			return $existing ? $saved : self::abandon( $doc, $saved );
		}
		return self::result( $doc, array( 'created' => ! $existing, 'elements' => $doc->count(), 'top_level' => array_column( $doc->elements, 'id' ) ) );
	}

	public static function duplicate_page( array $input ) {
		$doc = WMC_Elementor_Doc::open( $input['post_id'] );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		$source = get_post( $doc->id );
		$copy   = self::create( $input['title'] ?? $source->post_title . ' (copy)', $source->post_type, 'draft' );
		if ( is_wp_error( $copy ) ) {
			return $copy;
		}
		$kind = get_post_meta( $doc->id, '_elementor_template_type', true );
		if ( 'elementor_library' === $source->post_type && $kind ) {
			update_post_meta( $copy->id, '_elementor_template_type', $kind );
			wp_set_object_terms( $copy->id, $kind, 'elementor_library_type' );
		}
		$copy->elements = array_map( array( 'WMC_Elementor_Doc', 'with_new_ids' ), $doc->elements );
		$settings       = (array) get_post_meta( $doc->id, WMC_Elementor_Doc::SETTINGS_META, true );
		$template       = get_page_template_slug( $doc->id );
		$saved          = $copy->save( true, array_filter( $settings ) + ( $template ? array( 'template' => $template ) : array() ) );
		if ( is_wp_error( $saved ) ) {
			return self::abandon( $copy, $saved );
		}
		if ( has_post_thumbnail( $doc->id ) ) {
			set_post_thumbnail( $copy->id, get_post_thumbnail_id( $doc->id ) );
		}
		return self::result( $copy, array( 'copied_from' => $doc->id, 'elements' => $copy->count() ) );
	}

	public static function export_page( array $input ) {
		$doc = WMC_Elementor_Doc::open( $input['post_id'] );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		$data = \Elementor\Plugin::$instance->documents->get( $doc->id, false )->get_export_data();
		return array(
			'title'         => get_the_title( $doc->id ),
			'type'          => get_post_meta( $doc->id, '_elementor_template_type', true ),
			'version'       => '0.4',
			'page_settings' => $data['settings'],
			'content'       => $data['content'],
		);
	}

	public static function import_page( array $input ) {
		$data    = $input['data'];
		$content = $data['content'] ?? null;
		if ( ! is_array( $content ) || ! $content ) {
			return WMC_Tool::error( 'wmc_no_content', 'data.content is missing or empty.', 'send the whole JSON of the export.' );
		}
		$doc           = new WMC_Elementor_Doc();
		$doc->elements = array_values( $content );
		$missing       = array();
		$count         = 0;
		$doc->walk( function ( $element ) use ( &$missing, &$count ) {
			++$count;
			if ( ! WMC_Elementor_Schema::type( $element['elType'] ?? '', $element['widgetType'] ?? '' ) ) {
				$missing[] = $element['widgetType'] ?? ( $element['elType'] ?? 'unknown' );
			}
		} );
		if ( $missing ) {
			return WMC_Tool::error( 'wmc_missing_widgets', 'This site does not have: ' . implode( ', ', array_unique( $missing ) ) . '. Importing would lose them, so nothing was created.', 'tell the user which plugin the page needs.' );
		}
		if ( $count > self::MAX_ELEMENTS * 3 ) {
			return WMC_Tool::error( 'wmc_too_many', 'The file has ' . $count . ' elements, which is too much for one call.' );
		}
		$title = $input['title'] ?? ( $data['title'] ?? 'Imported page' );
		$page  = self::create( sanitize_text_field( $title ), $input['post_type'] ?? 'page', 'draft' );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		$document       = \Elementor\Plugin::$instance->documents->get( $page->id, false );
		$page->elements = array_map( function ( $element ) use ( $document ) {
			return self::import_element( WMC_Elementor_Doc::with_new_ids( $element ), $document );
		}, $doc->elements );
		$settings = array_diff_key( (array) ( $data['page_settings'] ?? array() ), array_flip( array( 'post_status', 'post_title', 'id' ) ) );
		$saved    = $page->save( true, $settings );
		if ( is_wp_error( $saved ) ) {
			return self::abandon( $page, $saved );
		}
		return self::result( $page, array( 'elements' => $page->count() ) );
	}

	/** Lets each control bring its files along, the way Elementor's own import does. */
	private static function import_element( array $element, $document ) {
		foreach ( $element['elements'] ?? array() as $index => $child ) {
			$element['elements'][ $index ] = self::import_element( $child, $document );
		}
		$instance = \Elementor\Plugin::$instance->elements_manager->create_element_instance( array( 'elements' => array() ) + $element );
		if ( ! $instance || ! method_exists( $document, 'process_element_import_export' ) ) {
			return $element;
		}
		$done             = $document->process_element_import_export( $instance, 'on_import' );
		$done['elements'] = $element['elements'] ?? array();
		return $done;
	}

	// ------------------------------------------------------------------
	//  Editing
	// ------------------------------------------------------------------

	/** Open, change, save. $change returns extra result fields or WP_Error. */
	private static function edit( array $input, callable $change ) {
		$doc = WMC_Elementor_Doc::open( $input['post_id'] );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		$extra = $change( $doc );
		if ( is_wp_error( $extra ) ) {
			return $extra;
		}
		if ( ! empty( $input['dry_run'] ) ) {
			return array( 'dry_run' => true, 'notes' => $doc->notes, 'warnings' => $doc->warnings, 'next_step' => 'Nothing was saved. Send the same call without dry_run.' );
		}
		$saved = $doc->save();
		return is_wp_error( $saved ) ? $saved : self::result( $doc, $extra );
	}

	private static function result( $doc, array $extra = array() ) {
		$status = get_post_status( $doc->id );
		$out    = array( 'post_id' => $doc->id ) + $extra + array(
			'status'   => $status,
			'url'      => 'publish' === $status ? get_permalink( $doc->id ) : get_preview_post_link( $doc->id ),
			'edit_url' => admin_url( 'post.php?post=' . $doc->id . '&action=elementor' ),
		);
		if ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $doc->id ) {
			$out['is_front_page'] = true;
		}
		foreach ( array( 'notes', 'warnings' ) as $list ) {
			if ( $doc->{$list} ) {
				$out[ $list ] = array_values( array_unique( $doc->{$list} ) );
			}
		}
		return $out;
	}

	public static function add_elements( array $input ) {
		return self::edit( $input, function ( $doc ) use ( $input ) {
			return self::do_add( $doc, $input );
		} );
	}

	private static function do_add( $doc, array $input ) {
		$place = $doc->place( $input );
		if ( is_wp_error( $place ) ) {
			return $place;
		}
		$new = $doc->build( $input['elements'] );
		if ( is_wp_error( $new ) ) {
			return $new;
		}
		$placed = $doc->insert( $place, $new );
		return is_wp_error( $placed ) ? $placed : array( 'added' => array_column( $new, 'id' ) );
	}

	public static function update_elements( array $input ) {
		return self::edit( $input, function ( $doc ) use ( $input ) {
			return self::do_update( $doc, $input['changes'] );
		} );
	}

	private static function do_update( $doc, array $changes ) {
		$errors = array();
		$done   = array();
		foreach ( $changes as $change ) {
			$ok = $doc->change( $change['element_id'], $change['settings'] );
			if ( true !== $ok ) {
				$errors[] = $ok;
			} else {
				$done[] = $change['element_id'];
			}
		}
		if ( $errors ) {
			return WMC_Tool::error( 'wmc_invalid_changes', 'Nothing was saved. Fix these: ' . implode( ' ', $errors ), 'read the setting names with wmc/elementor-get-widget-schema.' );
		}
		return array( 'updated' => $done );
	}

	public static function move_element( array $input ) {
		return self::edit( $input, function ( $doc ) use ( $input ) {
			return self::do_move( $doc, $input );
		} );
	}

	private static function do_move( $doc, array $input ) {
		$id   = $input['element_id'];
		$path = $doc->path( $id );
		if ( null === $path ) {
			return $doc->not_found( $id );
		}
		$element = $doc->at( $path );
		$target  = $input['before_id'] ?? ( $input['after_id'] ?? ( $input['parent_id'] ?? '' ) );
		if ( $target && null !== $doc->path( $target, array( $element ) ) ) {
			return WMC_Tool::error( 'wmc_inside_itself', 'An element cannot be moved into or next to itself.' );
		}
		if ( count( $path ) > 1 ) {
			$parent = $doc->at( array_slice( $path, 0, -1 ) );
			if ( 'widget' === $parent['elType'] ) {
				return WMC_Tool::error( 'wmc_panel', 'This is a panel of "' . $parent['widgetType'] . '" and stays with its item.', 'reorder the items with wmc/elementor-update-elements instead.' );
			}
		}
		$doc->detach( $path );
		$place = $doc->place( $input );
		if ( is_wp_error( $place ) ) {
			return $place;
		}
		$placed = $doc->insert( $place, array( $element ) );
		return is_wp_error( $placed ) ? $placed : array( 'moved' => $id );
	}

	public static function duplicate_element( array $input ) {
		return self::edit( $input, function ( $doc ) use ( $input ) {
			return self::do_duplicate( $doc, $input );
		} );
	}

	private static function do_duplicate( $doc, array $input ) {
		$element = $doc->find( $input['element_id'] );
		if ( ! $element ) {
			return $doc->not_found( $input['element_id'] );
		}
		if ( ! array_intersect_key( $input, array_flip( array( 'parent_id', 'position', 'before_id', 'after_id' ) ) ) ) {
			$input['after_id'] = $input['element_id'];
		}
		$place = $doc->place( $input );
		if ( is_wp_error( $place ) ) {
			return $place;
		}
		$copy   = WMC_Elementor_Doc::with_new_ids( $element );
		$placed = $doc->insert( $place, array( $copy ) );
		return is_wp_error( $placed ) ? $placed : array( 'copy_id' => $copy['id'] );
	}

	/** Several operations, one save. */
	public static function edit_page( array $input ) {
		return self::edit( $input, function ( $doc ) use ( $input ) {
			$done = array();
			foreach ( array_values( $input['operations'] ) as $index => $operation ) {
				$action = $operation['action'];
				$needs  = 'add' === $action ? array( 'elements' ) : ( 'update' === $action ? array( 'element_id', 'settings' ) : array( 'element_id' ) );
				foreach ( $needs as $key ) {
					if ( empty( $operation[ $key ] ) ) {
						return WMC_Tool::error( 'wmc_missing', 'operations[' . $index . ']: "' . $action . '" needs ' . $key . '. Nothing was saved.' );
					}
				}
				if ( 'update' === $action ) {
					$result = self::do_update( $doc, array( $operation ) );
				} else {
					$result = call_user_func( array( self::class, 'do_' . $action ), $doc, $operation );
				}
				if ( is_wp_error( $result ) ) {
					return new WP_Error( $result->get_error_code(), 'operations[' . $index . '] (' . $action . '), so nothing was saved: ' . $result->get_error_message() );
				}
				$done[] = array( 'action' => $action ) + $result;
			}
			return array( 'done' => $done );
		} );
	}

	public static function remove_element( array $input ) {
		return self::edit( $input, function ( $doc ) use ( $input ) {
			$gone = $doc->remove( $input['element_id'] );
			if ( null === $gone ) {
				return $doc->not_found( $input['element_id'] );
			}
			$count = 0;
			$doc->walk( function () use ( &$count ) {
				++$count;
			}, array( $gone ) );
			return array( 'removed' => $input['element_id'], 'elements_removed' => $count );
		} );
	}

	/** Any page as a document, to know which page settings exist. */
	private static function sample_page() {
		$class = \Elementor\Plugin::$instance->documents->get_document_type( 'wp-page' );
		$ids   = get_posts( array( 'post_type' => 'page', 'post_status' => 'any', 'posts_per_page' => 1, 'fields' => 'ids' ) );
		return $ids ? new $class( array( 'post_id' => $ids[0] ) ) : new $class();
	}

	/** Checked, complete page settings: what is stored plus the changes. */
	private static function page_settings( $post_id, array $changes ) {
		if ( $post_id ) {
			$document = \Elementor\Plugin::$instance->documents->get( $post_id, false );
			$stored   = get_post_meta( $post_id, WMC_Elementor_Doc::SETTINGS_META, true );
			if ( isset( $changes['post_status'] ) ) {
				$type = get_post_type_object( get_post_type( $post_id ) );
				if ( in_array( $changes['post_status'], array( 'publish', 'private' ), true ) && ! current_user_can( $type->cap->publish_posts ) ) {
					return WMC_Tool::error( 'wmc_forbidden', 'You cannot publish this page.' );
				}
			}
		} else {
			$document = self::sample_page();
			$stored   = array();
		}
		$stored = is_array( $stored ) ? $stored : array();

		// The layout template is chosen by its file name; Elementor lists the theme's own as well.
		$template = null;
		if ( isset( $changes['template'] ) ) {
			$template = (string) $changes['template'];
			$known    = array_merge( array( 'default', 'elementor_theme', 'elementor_header_footer', 'elementor_canvas' ), array_keys( wp_get_theme()->get_page_templates() ) );
			if ( ! in_array( $template, $known, true ) ) {
				return WMC_Tool::error( 'wmc_bad_template', 'There is no page template "' . $template . '".', 'use one of: ' . implode( ', ', $known ) . '.' );
			}
			unset( $changes['template'] );
		}
		$result = WMC_Elementor_Schema::apply( $document, $changes, $stored );
		if ( $result['errors'] ) {
			return WMC_Tool::error( 'wmc_invalid_settings', 'Nothing was saved. ' . implode( ' ', $result['errors'] ), 'see wmc/elementor-get-widget-schema with type "page".' );
		}
		if ( null !== $template ) {
			$result['settings']['template'] = $template;
		}
		return $result;
	}

	public static function update_page_settings( array $input ) {
		$doc = WMC_Elementor_Doc::open( $input['post_id'] );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		$result = self::page_settings( $doc->id, $input['settings'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$doc->notes    = array_merge( $doc->notes, $result['notes'] );
		$doc->warnings = array_merge( $doc->warnings, $result['warnings'] );
		if ( ! empty( $input['dry_run'] ) ) {
			return array( 'dry_run' => true, 'notes' => $doc->notes, 'warnings' => $doc->warnings );
		}
		$saved = $doc->save( false, $result['settings'] );
		return is_wp_error( $saved ) ? $saved : self::result( $doc, array( 'updated' => array_keys( $input['settings'] ) ) );
	}

	public static function regenerate_css( array $input ) {
		if ( empty( $input['post_id'] ) ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return WMC_Tool::error( 'wmc_forbidden', 'Only an administrator can rebuild the whole site.' );
			}
			\Elementor\Plugin::$instance->files_manager->clear_cache();
			return array( 'scope' => 'site', 'message' => 'Styles are rebuilt as pages are visited.' );
		}
		$doc = WMC_Elementor_Doc::read( $input['post_id'] );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		delete_post_meta( $doc->id, '_elementor_element_cache' );
		$problem = WMC_Elementor_Doc::refresh( $doc->id );
		return $problem ? WMC_Tool::error( 'wmc_render', $problem ) : array( 'scope' => 'page', 'post_id' => $doc->id );
	}

	// ------------------------------------------------------------------
	//  Text
	// ------------------------------------------------------------------

	/** Visit every readable text (and link) of an element. $callback( text, setting ) returns the new text. */
	private static function each_text( array $controls, array $settings, $links, callable $callback, $prefix = '' ) {
		foreach ( $settings as $key => $value ) {
			$control = $controls[ $key ] ?? null;
			if ( ! $control ) {
				continue;
			}
			if ( is_string( $value ) && '' !== $value && in_array( $control['type'], self::TEXT_TYPES, true ) && ! in_array( $key, array( '_element_id', '_css_classes', 'css_classes', 'button_css_id', '_title' ), true ) ) {
				$settings[ $key ] = $callback( $value, $prefix . $key );
			} elseif ( $links && 'url' === $control['type'] && ! empty( $value['url'] ) ) {
				$settings[ $key ]['url'] = $callback( $value['url'], $prefix . $key );
			} elseif ( ! empty( $control['fields'] ) && is_array( $value ) ) {
				foreach ( $value as $index => $item ) {
					if ( is_array( $item ) ) {
						$settings[ $key ][ $index ] = self::each_text( $control['fields'], $item, $links, $callback, $prefix . $key . '[' . $index . '].' );
					}
				}
			}
		}
		return $settings;
	}

	/** Matches in one page; with $replace, also changes $doc. */
	private static function match_text( $doc, $find, $replace, $links, &$atomic ) {
		$matches = array();
		$ids     = array();
		$doc->walk( function ( $element ) use ( &$ids ) {
			$ids[] = $element['id'];
		} );
		foreach ( $ids as $id ) {
			$path    = $doc->path( $id );
			$element = &$doc->at( $path );
			$type    = WMC_Elementor_Schema::type( $element['elType'], $element['widgetType'] ?? '' );
			if ( ! $type || ! is_array( $element['settings'] ?? null ) ) {
				unset( $element );
				continue;
			}
			if ( WMC_Elementor_Schema::is_atomic( $type ) ) {
				$atomic = $atomic || false !== strpos( (string) wp_json_encode( $element['settings'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), $find );
				unset( $element );
				continue;
			}
			$changed = self::each_text( WMC_Elementor_Schema::controls( $type ), $element['settings'], $links, function ( $text, $setting ) use ( &$matches, $find, $replace, $element ) {
				$count = substr_count( $text, $find );
				if ( $count ) {
					$plain     = wp_strip_all_tags( $text );
					$at        = max( 0, mb_strlen( substr( $plain, 0, (int) strpos( $plain, $find ) ) ) - 30 );
					$matches[] = array( 'element_id' => $element['id'], 'type' => $element['widgetType'] ?? $element['elType'], 'setting' => $setting, 'count' => $count, 'text' => mb_substr( $plain, $at, 100 ) );
				}
				return $count && null !== $replace ? str_replace( $find, $replace, $text ) : $text;
			} );
			if ( null !== $replace ) {
				$element['settings'] = $changed;
			}
			unset( $element );
		}
		return $matches;
	}

	public static function find_text( array $input ) {
		$all    = ! empty( $input['post_ids'] ) ? array_map( 'intval', $input['post_ids'] ) : self::page_ids();
		$page   = (int) ( $input['page'] ?? 1 );
		$pages  = array();
		$atomic = false;
		foreach ( array_slice( $all, ( $page - 1 ) * 100, 100 ) as $id ) {
			$doc = WMC_Elementor_Doc::read( $id );
			if ( is_wp_error( $doc ) ) {
				continue;
			}
			$found = self::match_text( $doc, $input['find'], null, $input['include_links'] ?? true, $atomic );
			if ( $found ) {
				$pages[] = array( 'post_id' => $id, 'title' => get_the_title( $id ), 'type' => get_post_type( $id ), 'matches' => array_slice( $found, 0, 20 ), 'total' => array_sum( array_column( $found, 'count' ) ) );
			}
		}
		$out = array( 'searched' => min( 100, max( 0, count( $all ) - ( $page - 1 ) * 100 ) ), 'pages_total' => count( $all ), 'page' => $page, 'results' => $pages );
		if ( $atomic ) {
			$out['note'] = 'Some atomic elements contain it too; change those with elementor/manage-elements.';
		}
		return $out;
	}

	public static function replace_text( array $input ) {
		$dry     = $input['dry_run'] ?? true;
		$results = array();
		$atomic  = false;
		foreach ( array_unique( array_map( 'intval', $input['post_ids'] ) ) as $id ) {
			WMC_Elementor_Doc::unlock(); // One page at a time.
			$doc = WMC_Elementor_Doc::open( $id );
			if ( is_wp_error( $doc ) ) {
				$results[] = array( 'post_id' => $id, 'error' => $doc->get_error_message() );
				continue;
			}
			$found = self::match_text( $doc, $input['find'], $input['replace'], ! empty( $input['include_links'] ), $atomic );
			$row   = array( 'post_id' => $id, 'title' => get_the_title( $id ), 'replacements' => array_sum( array_column( $found, 'count' ) ), 'matches' => array_slice( $found, 0, 20 ) );
			if ( $found && ! $dry ) {
				$saved = $doc->save();
				if ( is_wp_error( $saved ) ) {
					$row = array( 'post_id' => $id, 'error' => $saved->get_error_message() );
				}
			}
			$results[] = $row;
		}
		$out = array( 'dry_run' => $dry, 'results' => $results );
		if ( $atomic ) {
			$out['note'] = 'Atomic elements were skipped; change those with elementor/manage-elements.';
		}
		if ( $dry ) {
			$out['next_step'] = 'Nothing was saved. Show the matches to the user, then send dry_run=false.';
		}
		return $out;
	}

	// ------------------------------------------------------------------
	//  Templates
	// ------------------------------------------------------------------

	public static function list_templates( array $input ) {
		$args = array( 'post_type' => 'elementor_library', 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => 100, 's' => (string) ( $input['search'] ?? '' ), 'post__not_in' => array( (int) get_option( 'elementor_active_kit' ) ) );
		if ( ! empty( $input['type'] ) ) {
			$args['meta_key']   = '_elementor_template_type'; // phpcs:ignore WordPress.DB.SlowDBQuery
			$args['meta_value'] = $input['type']; // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		$out = array();
		foreach ( get_posts( $args ) as $post ) {
			if ( current_user_can( 'edit_post', $post->ID ) ) {
				$out[] = array( 'template_id' => $post->ID, 'title' => $post->post_title, 'type' => get_post_meta( $post->ID, '_elementor_template_type', true ), 'status' => $post->post_status, 'modified' => $post->post_modified );
			}
		}
		return array( 'total' => count( $out ), 'templates' => $out );
	}

	public static function list_blocks( array $input ) {
		$sources = WMC_Elementor_Library::sources();
		if ( ! $sources ) {
			return array( 'sources' => array(), 'message' => 'Neither the theme nor a plugin offers a block library that can be read here.', 'next_step' => 'wmc/elementor-list-templates shows saved templates. A JSON file from the theme maker can be added with wmc/elementor-import-page.' );
		}
		$refresh = ! empty( $input['refresh'] );
		$search  = preg_split( '/\s+/', strtolower( trim( (string) ( $input['search'] ?? '' ) ) ), -1, PREG_SPLIT_NO_EMPTY );
		$wanted  = strtolower( (string) ( $input['category'] ?? '' ) );
		$type    = strtolower( (string) ( $input['type'] ?? '' ) );
		if ( empty( $input['source'] ) && ! $search && '' === $wanted ) {
			$out = array();
			foreach ( $sources as $id => $source ) {
				$items = WMC_Elementor_Library::items( $id, $refresh );
				if ( is_wp_error( $items ) ) {
					$out[] = array( 'source' => $id, 'title' => $source['title'], 'error' => $items->get_error_message() );
					continue;
				}
				$categories = array_count_values( array_merge( array(), ...array_map( function ( $item ) {
					return array_unique( explode( ', ', $item['category'] ?? '' ) );
				}, $items ) ) );
				unset( $categories[''] );
				arsort( $categories );
				$out[] = array(
					'source'     => $id,
					'title'      => $source['title'],
					'from'       => $source['package'],
					'blocks'     => count( $items ),
					'types'      => (object) array_count_values( array_filter( array_column( $items, 'type' ) ) ),
					'categories' => (object) array_slice( $categories, 0, 60, true ),
				) + ( $items ? array() : array( 'note' => 'elementor' === $id ? 'Empty. Elementor gives its own blocks only after its account is connected in the editor.' : 'Empty. The theme may need its licence activated, or its server did not answer.' ) );
			}
			return array( 'sources' => $out, 'next_step' => 'Ask for blocks with source and search or category, then wmc/elementor-import-blocks.' );
		}
		$found  = array();
		$errors = array();
		foreach ( empty( $input['source'] ) ? array_keys( $sources ) : array( sanitize_key( $input['source'] ) ) as $id ) {
			$items = WMC_Elementor_Library::items( $id, $refresh );
			if ( is_wp_error( $items ) ) {
				$errors[] = $items;
				continue;
			}
			foreach ( $items as $item ) {
				$text = strtolower( implode( ' ', array( $item['title'], $item['category'] ?? '', $item['tags'] ?? '' ) ) );
				$fits = ( '' === $type || strtolower( $item['type'] ?? '' ) === $type ) && ( '' === $wanted || in_array( $wanted, explode( ', ', strtolower( $item['category'] ?? '' ) ), true ) );
				foreach ( $search as $word ) {
					$fits = $fits && false !== strpos( $text, $word );
				}
				if ( $fits ) {
					unset( $item['tags'] );
					$found[] = $item;
				}
			}
		}
		if ( ! $found && $errors ) {
			return $errors[0];
		}
		$page = (int) ( $input['page'] ?? 1 );
		return array(
			'total'     => count( $found ),
			'blocks'    => array_slice( $found, ( $page - 1 ) * 50, 50 ),
			'more'      => max( 0, count( $found ) - $page * 50 ),
			'next_step' => $found ? 'Show the user the preview links when they should choose. Insert with wmc/elementor-import-blocks.' : 'Nothing fits. Call this without parameters to see the categories.',
		);
	}

	public static function import_blocks( array $input ) {
		$new = empty( $input['post_id'] );
		if ( $new ) {
			if ( ! WMC_Tool::enabled( 'elementor', 'create' ) ) {
				return WMC_Tool::disabled( 'Creating Elementor pages' );
			}
			if ( '' === trim( (string) ( $input['title'] ?? '' ) ) ) {
				return WMC_Tool::error( 'wmc_no_title', 'A new page needs a title.', 'add title, or post_id to insert into an existing page.' );
			}
			$doc = self::create( sanitize_text_field( $input['title'] ), 'page', 'draft' );
			$id  = is_wp_error( $doc ) ? 0 : $doc->id;
		} else {
			// Checked before anything is downloaded; the page is opened again for the change.
			$doc = WMC_Elementor_Doc::open( $input['post_id'] );
			$id  = (int) $input['post_id'];
			$place = is_wp_error( $doc ) ? $doc : $doc->place( $input );
			WMC_Elementor_Doc::unlock();
			if ( is_wp_error( $place ) ) {
				return $place;
			}
		}
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}

		// Pictures are downloaded one by one.
		wp_raise_memory_limit( 'admin' );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$document = \Elementor\Plugin::$instance->documents->get( $id, false );
		$blocks   = array();
		foreach ( $input['blocks'] as $block ) {
			$fetched = WMC_Elementor_Library::fetch( $block, $id, function ( $element ) use ( $document ) {
				return self::import_element( $element, $document );
			} );
			if ( is_wp_error( $fetched ) ) {
				return $new ? self::abandon( $doc, $fetched ) : $fetched;
			}
			$blocks[ $block ][] = $fetched;
		}

		$add = function ( $doc ) use ( $input, $blocks ) {
			$place = $doc->place( $input );
			if ( is_wp_error( $place ) ) {
				return $place;
			}
			$done = array();
			foreach ( $input['blocks'] as $block ) {
				$fetched = array_shift( $blocks[ $block ] );
				$placed  = $doc->insert( $place, $fetched['elements'] );
				if ( is_wp_error( $placed ) ) {
					return $placed;
				}
				$place[1]     += count( $fetched['elements'] );
				$doc->warnings = array_merge( $doc->warnings, $fetched['warnings'] );
				$count         = 0;
				$doc->walk( function () use ( &$count ) {
					++$count;
				}, $fetched['elements'] );
				$done[] = array( 'block' => $block, 'element_ids' => array_column( $fetched['elements'], 'id' ), 'elements' => $count );
			}
			return array( 'imported' => $done, 'next_step' => 'The texts, numbers and names are the theme\'s samples: read them with wmc/elementor-inspect and replace them with wmc/elementor-update-elements.' );
		};
		if ( ! $new ) {
			return self::edit( array_diff_key( $input, array( 'dry_run' => 1 ) ), $add );
		}
		$added = $add( $doc );
		$saved = is_wp_error( $added ) ? $added : $doc->save( true, isset( $input['template'] ) ? array( 'template' => $input['template'] ) : null );
		return is_wp_error( $saved ) ? self::abandon( $doc, $saved ) : self::result( $doc, array( 'created' => true ) + $added );
	}

	public static function save_template( array $input ) {
		$doc = WMC_Elementor_Doc::open( $input['post_id'] );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		$content  = $doc->elements;
		$kind     = 'page';
		$settings = array();
		if ( ! empty( $input['element_id'] ) ) {
			$element = $doc->find( $input['element_id'] );
			if ( ! $element ) {
				return $doc->not_found( $input['element_id'] );
			}
			if ( ! in_array( $element['elType'], array( 'container', 'section' ), true ) ) {
				return WMC_Tool::error( 'wmc_not_container', 'Only a container or section can be saved as a template.', 'use the ID of the container around it.' );
			}
			$content            = array( $element );
			$content[0]['isInner'] = false;
			$kind               = $element['elType'];
		} else {
			$settings = array_filter( (array) get_post_meta( $doc->id, WMC_Elementor_Doc::SETTINGS_META, true ) );
		}
		if ( ! $content ) {
			return WMC_Tool::error( 'wmc_empty', 'The page has no elements.' );
		}
		$id = \Elementor\Plugin::$instance->templates_manager->get_source( 'local' )->save_item( array( 'title' => sanitize_text_field( $input['title'] ), 'type' => $kind, 'content' => $content, 'page_settings' => $settings ) );
		return is_wp_error( $id ) ? $id : array( 'template_id' => $id, 'title' => get_the_title( $id ), 'type' => $kind, 'next_step' => 'Insert it anywhere with wmc/elementor-apply-template.' );
	}

	public static function apply_template( array $input ) {
		$template = WMC_Elementor_Doc::open( $input['template_id'] );
		if ( is_wp_error( $template ) ) {
			return $template;
		}
		if ( ! $template->elements ) {
			return WMC_Tool::error( 'wmc_empty', 'This template has no elements.' );
		}
		if ( ! empty( $input['element_id'] ) ) {
			$part = $template->find( $input['element_id'] );
			if ( ! $part ) {
				return $template->not_found( $input['element_id'] );
			}
			$template->elements = array( $part );
		}
		WMC_Elementor_Doc::unlock(); // Only read; two calls copying from each other's page must not wait for one another.
		return self::edit( $input, function ( $doc ) use ( $input, $template ) {
			$place = $doc->place( $input );
			if ( is_wp_error( $place ) ) {
				return $place;
			}
			$new    = array_map( array( 'WMC_Elementor_Doc', 'with_new_ids' ), $template->elements );
			$placed = $doc->insert( $place, $new );
			return is_wp_error( $placed ) ? $placed : array( 'added' => array_column( $new, 'id' ) );
		} );
	}

	// ------------------------------------------------------------------
	//  Site design
	// ------------------------------------------------------------------

	/** $write: wait for other changes to the site design and read it again. */
	private static function kit( $write = false ) {
		$kit = \Elementor\Plugin::$instance->kits_manager->get_active_kit();
		if ( ! $kit || ! $kit->get_main_id() ) {
			return WMC_Tool::error( 'wmc_no_kit', 'This site has no Elementor design settings yet.', 'ask the user to open Elementor > Tools and recreate the default kit.' );
		}
		if ( $write ) {
			$locked = WMC_Elementor_Doc::lock( $kit->get_main_id() );
			return is_wp_error( $locked ) ? $locked : \Elementor\Plugin::$instance->documents->get( $kit->get_main_id(), false );
		}
		return $kit;
	}

	public static function get_kit() {
		$kit = self::kit();
		if ( is_wp_error( $kit ) ) {
			return $kit;
		}
		$colors = array();
		$fonts  = array();
		foreach ( array( 'system', 'custom' ) as $group ) {
			foreach ( (array) $kit->get_settings( $group . '_colors' ) as $item ) {
				$colors[] = array( 'id' => $item['_id'] ?? '', 'title' => $item['title'] ?? '', 'color' => $item['color'] ?? '', 'use_as' => 'global:' . ( $item['_id'] ?? '' ), 'custom' => 'custom' === $group );
			}
			foreach ( (array) $kit->get_settings( $group . '_typography' ) as $item ) {
				$font = array( 'id' => $item['_id'] ?? '', 'title' => $item['title'] ?? '', 'use_as' => 'global:' . ( $item['_id'] ?? '' ), 'custom' => 'custom' === $group );
				foreach ( $item as $key => $value ) {
					if ( 0 !== strpos( $key, 'typography_' ) || 'typography_typography' === $key ) {
						continue;
					}
					if ( is_array( $value ) ) {
						$value = '' === (string) ( $value['size'] ?? '' ) ? '' : $value['size'] . $value['unit'];
					}
					if ( '' !== $value ) {
						$font[ substr( $key, 11 ) ] = $value;
					}
				}
				$fonts[] = $font;
			}
		}
		$stored = get_post_meta( $kit->get_main_id(), WMC_Elementor_Doc::SETTINGS_META, true );
		$other  = array_diff_key( is_array( $stored ) ? $stored : array(), array_flip( array( 'system_colors', 'custom_colors', 'system_typography', 'custom_typography', 'site_name', 'site_description', 'viewport_md', 'viewport_lg' ) ) );
		return array(
			'colors'         => $colors,
			'fonts'          => $fonts,
			'other_settings' => (object) $other,
			'how_to_link'    => 'Color: "title_color": "global:primary". Font: "typography_typography": "global:primary".',
		);
	}

	/** Save the whole kit; sending only the changes would erase every other color and style. */
	private static function save_kit( $kit, array $changes ) {
		$id       = $kit->get_main_id();
		$stored   = get_post_meta( $id, WMC_Elementor_Doc::SETTINGS_META, true );
		$stored   = is_array( $stored ) ? $stored : array();
		$settings = array_merge( $stored, $changes );
		$before   = WMC_History::snapshot( 'post', $id );
		$problem  = '';
		try {
			if ( ! \Elementor\Plugin::$instance->documents->get( $id, false )->save( array( 'settings' => $settings ) ) ) {
				$problem = 'Elementor refused the save.';
			}
		} catch ( \Throwable $e ) {
			$problem = $e->getMessage();
		}
		$after = (array) get_post_meta( $id, WMC_Elementor_Doc::SETTINGS_META, true );
		$lost  = array_diff( array_keys( $settings ), array_keys( $after ) );
		if ( ! $problem && $lost ) {
			$problem = 'These settings were lost: ' . implode( ', ', $lost ) . '.';
		}
		if ( $problem ) {
			WMC_History::restore_snapshot( 'post', $id, $before );
			return WMC_Tool::error( 'wmc_save_undone', $problem . ' The site design was put back to how it was before.' );
		}
		\Elementor\Plugin::$instance->documents->get( $id, false );
		\Elementor\Core\Files\CSS\Post::create( $id )->update();
		return true;
	}

	/** Pages that use a site color or font. */
	private static function used_on( $kind, $id ) {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( str_replace( '/', '\\/', 'globals/' . $kind . '?id=' . $id . '"' ) ) . '%';
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT m.post_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_elementor_data' AND p.post_type <> 'revision' AND m.meta_value LIKE %s LIMIT 20", $like ) ) );
	}

	/** Shared by colors and fonts. $prepare turns one input into item fields or an error text. */
	private static function update_globals( $kind, array $items, array $remove, callable $prepare ) {
		$kit = self::kit( true );
		if ( is_wp_error( $kit ) ) {
			return $kit;
		}
		$system  = array_values( (array) $kit->get_settings( 'system_' . $kind ) );
		$custom  = array_values( (array) $kit->get_settings( 'custom_' . $kind ) );
		$changed = array();
		$errors  = array();
		$notes   = array();

		foreach ( $items as $number => $item ) {
			$id    = sanitize_key( (string) ( $item['id'] ?? '' ) );
			$where = null;
			foreach ( array( 'system', 'custom' ) as $group ) {
				foreach ( ${$group} as $index => $one ) {
					if ( '' !== $id && ( $one['_id'] ?? '' ) === $id ) {
						$where = array( $group, $index );
					}
				}
			}
			if ( '' !== $id && ! $where ) {
				$errors[] = 'There is no "' . $id . '". Leave id out to add a new one.';
				continue;
			}
			$old    = $where ? ${$where[0]}[ $where[1] ] : array();
			$fields = $prepare( $item, $old, $kit );
			if ( is_string( $fields ) ) {
				$errors[] = ( $id ? $id : 'item ' . $number ) . ': ' . $fields;
				continue;
			}
			if ( isset( $item['title'] ) ) {
				$fields['title'] = sanitize_text_field( $item['title'] );
			}
			if ( ! $where && empty( $fields['title'] ) ) {
				$errors[] = 'item ' . $number . ': a new one needs a title.';
				continue;
			}
			$new = array_merge( $old, $fields );
			if ( $where ) {
				${$where[0]}[ $where[1] ] = $new;
			} else {
				$new      = array( '_id' => WMC_Elementor_Doc::new_id() ) + $new;
				$custom[] = $new;
			}
			$changed[] = array( 'id' => $new['_id'], 'title' => $new['title'] ?? '', 'use_as' => 'global:' . $new['_id'] );
		}

		foreach ( $remove as $id ) {
			$index = array_search( $id, array_column( $custom, '_id' ), true );
			if ( false === $index ) {
				$errors[] = '"' . $id . '" is not a custom one, so it cannot be removed.';
				continue;
			}
			$pages = self::used_on( $kind, $id );
			if ( $pages ) {
				$errors[] = '"' . $id . '" is still used on: ' . implode( ', ', $pages ) . '. Those elements would lose it.';
				continue;
			}
			array_splice( $custom, $index, 1 );
			$notes[] = 'Removed ' . $id . '.';
		}
		if ( $errors ) {
			return WMC_Tool::error( 'wmc_invalid_design', 'Nothing was saved. ' . implode( ' ', $errors ), 'see the current ones with wmc/elementor-get-kit.' );
		}
		if ( ! $changed && ! $notes ) {
			return WMC_Tool::error( 'wmc_nothing', 'Nothing to change was given.' );
		}
		$saved = self::save_kit( $kit, array( 'system_' . $kind => $system, 'custom_' . $kind => $custom ) );
		return is_wp_error( $saved ) ? $saved : array( 'updated' => $changed, 'notes' => $notes, 'message' => 'Elements linked to these follow on every page.' );
	}

	public static function update_colors( array $input ) {
		return self::update_globals( 'colors', $input['colors'] ?? array(), $input['remove'] ?? array(), function ( $item, $old ) {
			if ( ! isset( $item['color'] ) ) {
				return $old ? array() : 'needs a color.';
			}
			return preg_match( '/^(#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})|(rgb|hsl)a?\([\d\s.,%\/deg-]+\))$/i', $item['color'] ) ? array( 'color' => $item['color'] ) : '"' . $item['color'] . '" is not a color. Use #RRGGBB or rgba().';
		} );
	}

	public static function update_fonts( array $input ) {
		return self::update_globals( 'typography', $input['fonts'] ?? array(), $input['remove'] ?? array(), function ( $item, $old, $kit ) {
			$fields = array( 'typography_typography' => 'custom' );
			foreach ( array_diff_key( $item, array_flip( array( 'id', 'title' ) ) ) as $key => $value ) {
				$fields[ 0 === strpos( $key, 'typography_' ) ? $key : 'typography_' . $key ] = $value;
			}
			$result = WMC_Elementor_Schema::apply( $kit, array( 'system_typography' => array( $fields + array( '_id' => 'check' ) ) ), array( 'system_typography' => array( array( '_id' => 'check' ) + $old ) ) );
			if ( $result['errors'] ) {
				return str_replace( 'system_typography[0].', '', implode( ' ', $result['errors'] ) );
			}
			return array_diff_key( $result['settings']['system_typography'][0], array( '_id' => 1 ) );
		} );
	}

	public static function update_site_settings( array $input ) {
		$kit = self::kit( true );
		if ( is_wp_error( $kit ) ) {
			return $kit;
		}
		foreach ( array(
			'system_colors'     => 'wmc/elementor-update-colors',
			'custom_colors'     => 'wmc/elementor-update-colors',
			'system_typography' => 'wmc/elementor-update-fonts',
			'custom_typography' => 'wmc/elementor-update-fonts',
			'site_name'         => 'wmc/update-option (blogname)',
			'site_description'  => 'wmc/update-option (blogdescription)',
		) as $key => $tool ) {
			if ( array_key_exists( $key, $input['settings'] ) ) {
				return WMC_Tool::error( 'wmc_other_tool', '"' . $key . '" is not changed here.', 'use ' . $tool . '.' );
			}
		}
		$stored = get_post_meta( $kit->get_main_id(), WMC_Elementor_Doc::SETTINGS_META, true );
		$stored = is_array( $stored ) ? $stored : array();
		$result = WMC_Elementor_Schema::apply( $kit, $input['settings'], $stored );
		if ( $result['errors'] ) {
			return WMC_Tool::error( 'wmc_invalid_settings', 'Nothing was saved. ' . implode( ' ', $result['errors'] ), 'see wmc/elementor-get-widget-schema with type "site".' );
		}
		if ( ! empty( $input['dry_run'] ) ) {
			return array( 'dry_run' => true, 'notes' => $result['notes'], 'warnings' => $result['warnings'] );
		}
		// Settings reset with null must really go.
		foreach ( array_keys( array_diff_key( $stored, $result['settings'] ) ) as $gone ) {
			unset( $stored[ $gone ] );
			delete_post_meta( $kit->get_main_id(), WMC_Elementor_Doc::SETTINGS_META );
			update_post_meta( $kit->get_main_id(), WMC_Elementor_Doc::SETTINGS_META, wp_slash( $stored ) );
		}
		$saved = self::save_kit( $kit, $result['settings'] );
		return is_wp_error( $saved ) ? $saved : array( 'updated' => array_keys( $input['settings'] ), 'notes' => $result['notes'], 'warnings' => $result['warnings'], 'message' => 'This changes every page of the site.' );
	}
}

WMC_Elementor::init();
