<?php
/**
 * Contact forms made with Contact Form 7, and the messages Flamingo keeps for them.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WMC_Forms {

	const MAIL_FIELDS = array( 'subject', 'sender', 'recipient', 'body', 'additional_headers', 'use_html', 'exclude_blank' );

	public static function init() {
		WMC_Tool::module(
			array(
				'id'      => 'forms',
				'title'   => 'Contact Form 7',
				'group'   => 'content',
				'active'  => array( self::class, 'active' ),
				'toggles' => array(
					'read'     => array( 'label' => 'Read Forms', 'desc' => 'Fields, e-mail settings and problems of every form.', 'badge' => 'read' ),
					'messages' => array( 'label' => 'Read Messages', 'desc' => 'Messages visitors sent, with their names and addresses. Needs the plugin Flamingo.', 'badge' => 'read', 'default' => 0 ),
					'write'    => array( 'label' => 'Create and Change Forms', 'desc' => 'Fields, e-mail and texts of forms.', 'badge' => 'write' ),
				),
				'prompt'  => 'wmc/list-forms, then wmc/get-form before any change. Every [field] used in the mail must exist in the form. Put a form on a page with its shortcode. Contact Form 7 does not store messages itself; wmc/get-form-messages needs the plugin Flamingo. Ask before you change who receives the e-mail.',
			)
		);
		add_action( 'wmc_register_tools', array( self::class, 'register' ) );
	}

	public static function active() {
		return class_exists( 'WPCF7_ContactForm' );
	}

	public static function register() {
		if ( ! self::active() ) {
			return;
		}
		$id = array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Form ID from wmc/list-forms.' );

		WMC_Tool::register(
			'wmc/list-forms',
			array(
				'label'       => 'List Forms',
				'description' => 'All Contact Form 7 forms: id, title, shortcode, recipient, number of configuration problems.',
				'properties'  => array(
					'search' => array( 'type' => 'string' ),
					'page'   => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ),
				),
				'readonly'    => true,
				'toggle'      => array( 'forms', 'read' ),
				'permission'  => function () {
					return current_user_can( 'wpcf7_edit_contact_forms' );
				},
				'execute'     => array( self::class, 'list_forms' ),
			)
		);
		WMC_Tool::register(
			'wmc/get-form',
			array(
				'label'       => 'Get Form',
				'description' => 'One Contact Form 7 form: its template, fields, e-mails, texts, shortcode and configuration problems.',
				'properties'  => array( 'id' => $id ),
				'required'    => array( 'id' ),
				'readonly'    => true,
				'toggle'      => array( 'forms', 'read' ),
				'permission'  => function () {
					return current_user_can( 'wpcf7_edit_contact_forms' );
				},
				'execute'     => array( self::class, 'get_form' ),
			)
		);

		$mail = function ( $what ) {
			return array(
				'type'                 => 'object',
				'description'          => $what . ' Only the keys you send change.',
				'additionalProperties' => false,
				'properties'           => array(
					'active'             => array( 'type' => 'boolean' ),
					'subject'            => array( 'type' => 'string' ),
					'sender'             => array( 'type' => 'string', 'description' => 'An address of this site\'s own domain, such as "Site <wordpress@example.com>".' ),
					'recipient'          => array( 'type' => 'string' ),
					'body'               => array( 'type' => 'string' ),
					'additional_headers' => array( 'type' => 'string', 'description' => 'One per line, such as "Reply-To: [your-email]".' ),
					'use_html'           => array( 'type' => 'boolean' ),
					'exclude_blank'      => array( 'type' => 'boolean' ),
				),
			);
		};
		WMC_Tool::register(
			'wmc/save-form',
			array(
				'label'       => 'Save Form',
				'description' => 'Create a Contact Form 7 form (without id, title needed) or change one (with id). Returns the form and its problems. Can be undone.',
				'properties'  => array(
					'id'       => $id,
					'title'    => array( 'type' => 'string' ),
					'form'     => array( 'type' => 'string', 'description' => 'The whole template, HTML with tags such as [text* your-name], [email* your-email], [textarea your-message], [submit "Send"].' ),
					'mail'     => $mail( 'The e-mail to the site.' ),
					'mail_2'   => $mail( 'A second e-mail, often the copy to the visitor. Set active to use it.' ),
					'messages' => array( 'type' => 'object', 'additionalProperties' => array( 'type' => 'string' ), 'description' => 'Texts by key, such as mail_sent_ok. Keys as in wmc/get-form.' ),
				),
				'toggle'      => array( 'forms', 'write' ),
				'permission'  => function ( $input = array() ) {
					$form = (int) ( ( (array) $input )['id'] ?? 0 );
					return $form ? current_user_can( 'wpcf7_edit_contact_form', $form ) : current_user_can( 'wpcf7_edit_contact_forms' );
				},
				'execute'     => array( self::class, 'save_form' ),
			)
		);
		WMC_Tool::register(
			'wmc/get-form-messages',
			array(
				'label'       => 'Get Form Messages',
				'description' => 'Messages sent through the forms, newest first. Only those Flamingo stored. They hold personal data: use them only for what the user asked.',
				'properties'  => array(
					'search'   => array( 'type' => 'string' ),
					'spam'     => array( 'type' => 'boolean', 'default' => false, 'description' => 'Show messages marked as spam instead.' ),
					'page'     => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ),
					'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20 ),
				),
				'readonly'    => true,
				'toggle'      => array( 'forms', 'messages' ),
				'permission'  => function () {
					return current_user_can( 'manage_options' );
				},
				'execute'     => array( self::class, 'messages' ),
			)
		);
	}

	/** Contact Form 7's own check, without its links to help pages. */
	private static function problems( $form ) {
		if ( ! class_exists( 'WPCF7_ConfigValidator' ) ) {
			return array();
		}
		$validator = new WPCF7_ConfigValidator( $form );
		$validator->validate();
		$list = array();
		foreach ( (array) $validator->collect_error_messages() as $section => $errors ) {
			foreach ( (array) $errors as $error ) {
				$list[] = $section . ': ' . ( is_array( $error ) ? ( $error['message'] ?? '' ) : $error );
			}
		}
		return $list;
	}

	/** Mail tags that no field fills. They would arrive as plain text. */
	private static function unknown_tags( $form ) {
		$known   = (array) $form->collect_mail_tags();
		$unknown = array();
		foreach ( array( 'mail', 'mail_2' ) as $which ) {
			$mail = (array) $form->prop( $which );
			if ( empty( $mail['active'] ) ) {
				continue;
			}
			preg_match_all( '#\[(?:_raw_|_format_)?([a-zA-Z][\w:.|-]*)(?:\s[^\]]*)?\]#', implode( "\n", array_map( 'strval', array_intersect_key( $mail, array_flip( self::MAIL_FIELDS ) ) ) ), $tags );
			$unknown = array_merge( $unknown, array_diff( $tags[1], $known ) );
		}
		return array_values( array_unique( $unknown ) );
	}

	public static function list_forms( array $input ) {
		$args = array( 'posts_per_page' => 50, 'paged' => (int) ( $input['page'] ?? 1 ), 'orderby' => 'ID', 'order' => 'DESC' );
		if ( ! empty( $input['search'] ) ) {
			$args['s'] = $input['search'];
		}
		$forms = array();
		foreach ( WPCF7_ContactForm::find( $args ) as $form ) {
			$mail    = (array) $form->prop( 'mail' );
			$forms[] = array(
				'id'        => $form->id(),
				'title'     => $form->title(),
				'shortcode' => $form->shortcode(),
				'recipient' => $mail['recipient'] ?? '',
				'problems'  => count( self::problems( $form ) ),
			);
		}
		return array( 'total' => (int) WPCF7_ContactForm::count(), 'forms' => $forms );
	}

	private static function find( $id ) {
		$form = wpcf7_contact_form( (int) $id );
		return $form ? $form : WMC_Tool::error( 'wmc_not_found', 'There is no form ' . (int) $id . '.', 'use wmc/list-forms.' );
	}

	private static function describe( $form ) {
		$fields = array();
		foreach ( $form->scan_form_tags() as $tag ) {
			if ( '' !== (string) $tag->name ) {
				$fields[] = array_filter( array( 'name' => $tag->name, 'type' => $tag->basetype, 'required' => $tag->is_required(), 'choices' => array_slice( (array) $tag->values, 0, 30 ) ) );
			}
		}
		$keep = array_flip( array_merge( array( 'active' ), self::MAIL_FIELDS ) );
		$out  = array(
			'id'        => $form->id(),
			'title'     => $form->title(),
			'shortcode' => $form->shortcode(),
			'form'      => $form->prop( 'form' ),
			'fields'    => $fields,
			'mail'      => array_intersect_key( (array) $form->prop( 'mail' ), $keep ),
			'mail_2'    => array_intersect_key( (array) $form->prop( 'mail_2' ), $keep ),
			'messages'  => $form->prop( 'messages' ),
			'problems'  => self::problems( $form ),
		);
		$unknown = self::unknown_tags( $form );
		if ( $unknown ) {
			$out['problems'][] = 'These tags in the e-mail have no field in the form: ' . implode( ', ', $unknown );
		}
		return $out;
	}

	public static function get_form( array $input ) {
		$form = self::find( $input['id'] );
		return is_wp_error( $form ) ? $form : self::describe( $form );
	}

	public static function save_form( array $input ) {
		$new = empty( $input['id'] );
		if ( $new && '' === trim( (string) ( $input['title'] ?? '' ) ) ) {
			return WMC_Tool::error( 'wmc_missing_value', 'A new form needs a title.', 'send title.' );
		}
		if ( isset( $input['form'] ) && '' === trim( $input['form'] ) ) {
			return WMC_Tool::error( 'wmc_bad_value', 'The form template is empty. Nothing was saved.' );
		}
		$form = $new ? WPCF7_ContactForm::get_template() : self::find( $input['id'] );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$data = array( 'id' => $new ? -1 : (int) $input['id'] );
		foreach ( array( 'title', 'form' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$data[ $key ] = 'title' === $key ? sanitize_text_field( $input[ $key ] ) : $input[ $key ];
			}
		}
		// Contact Form 7 replaces a whole mail, so what was not sent is taken from the form.
		foreach ( array( 'mail', 'mail_2' ) as $which ) {
			if ( isset( $input[ $which ] ) ) {
				if ( 'mail' === $which && isset( $input['mail']['active'] ) && ! $input['mail']['active'] ) {
					return WMC_Tool::error( 'wmc_bad_value', 'The first e-mail of a form cannot be switched off. Nothing was saved.' );
				}
				$data[ $which ] = array_merge( (array) $form->prop( $which ), $input[ $which ] );
			}
		}
		if ( isset( $input['messages'] ) ) {
			$current = (array) $form->prop( 'messages' );
			$unknown = array_diff_key( $input['messages'], $current );
			if ( $unknown ) {
				return WMC_Tool::error( 'wmc_bad_value', 'Unknown texts: ' . implode( ', ', array_keys( $unknown ) ) . '. Nothing was saved.', 'use the keys wmc/get-form shows: ' . implode( ', ', array_keys( $current ) ) );
			}
			$data['messages'] = array_merge( $current, $input['messages'] );
		}
		if ( 1 === count( $data ) ) {
			return WMC_Tool::error( 'wmc_missing_value', 'Nothing to change.', 'send title, form, mail, mail_2 or messages.' );
		}
		$saved = wpcf7_save_contact_form( $data );
		if ( ! $saved || ! $saved->id() ) {
			return WMC_Tool::error( 'wmc_failed', 'Contact Form 7 did not save the form.' );
		}
		return self::describe( wpcf7_contact_form( $saved->id() ) );
	}

	public static function messages( array $input ) {
		if ( ! class_exists( 'Flamingo_Inbound_Message' ) ) {
			return WMC_Tool::error( 'wmc_no_flamingo', 'Messages are not stored on this site; Contact Form 7 only sends them by e-mail.', 'tell the user that the free plugin Flamingo stores new messages.' );
		}
		$per_page = (int) ( $input['per_page'] ?? 20 );
		$args     = array( 'posts_per_page' => $per_page, 'offset' => ( (int) ( $input['page'] ?? 1 ) - 1 ) * $per_page, 'orderby' => 'date', 'order' => 'DESC' );
		if ( ! empty( $input['spam'] ) ) {
			$args['post_status'] = Flamingo_Inbound_Message::spam_status;
		}
		if ( ! empty( $input['search'] ) ) {
			$args['s'] = $input['search'];
		}
		$messages = array();
		foreach ( Flamingo_Inbound_Message::find( $args ) as $message ) {
			$messages[] = array(
				'id'      => $message->id(),
				'date'    => get_the_date( 'Y-m-d H:i:s', $message->id() ),
				'form'    => $message->channel,
				'subject' => $message->subject,
				'from'    => $message->from,
				'fields'  => $message->fields,
			);
		}
		return array( 'total' => (int) Flamingo_Inbound_Message::count( array_diff_key( $args, array( 'posts_per_page' => 1, 'offset' => 1 ) ) ), 'messages' => $messages );
	}
}

WMC_Forms::init();
