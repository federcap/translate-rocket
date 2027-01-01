<?php
/**
 * The e-mails contact forms send back to the visitor, in the visitor's language.
 *
 * @package TranslateRocket
 */

namespace TranslateRocket\Frontend;

use TranslateRocket\Plugin;
use TranslateRocket\Strings;
use TranslateRocket\Settings;
use TranslateRocket\NoTranslate;

defined( 'ABSPATH' ) || exit;

/**
 * Contact Form 7 (10M+ sites) sends «Mail (2)» — the automatic reply — to whoever wrote, in the site's language
 * even when they wrote from /it/ (reproduced 3/10/2026, collaudo-cf7-mail.sh). Its wording is the shop's own text,
 * never seen on a page, so it never became translatable either.
 *
 * The template is translated BEFORE Contact Form 7 puts the visitor's data in («Dear [your-name],»): the [tags]
 * travel with the sentence and are filled in afterwards. A translation that lost or changed a tag is not used
 * for that line — an e-mail saying «Dear [tuo-nome],» would be worse than an English one. The mail to the site's
 * owner (Mail) keeps the site's language.
 */
class FormMails {

	/**
	 * Where the e-mails' wording is filed in the translation screens.
	 */
	const CF7_URL = '[contact form 7 e-mails]';

	/**
	 * Where WPForms' notification wording is filed.
	 */
	const WPFORMS_URL = '[wpforms e-mails]';

	/**
	 * Where Fluent Forms' notification wording is filed.
	 */
	const FLUENT_URL = '[fluent forms e-mails]';

	/**
	 * Where Ninja Forms' e-mail wording is filed.
	 */
	const NINJA_URL = '[ninja forms e-mails]';

	/**
	 * Where Formidable's e-mail wording is filed.
	 */
	const FORMIDABLE_URL = '[formidable e-mails]';

	/**
	 * Where Everest Forms' notification wording is filed.
	 */
	const EVEREST_URL = '[everest forms e-mails]';

	/**
	 * Where SureForms' notification wording is filed.
	 */
	const SUREFORMS_URL = '[sureforms e-mails]';

	/**
	 * Where GiveWP's e-mails to the donor are filed.
	 */
	const GIVE_URL = '[givewp e-mails]';

	/**
	 * Where Gravity Forms' notification wording is filed (1.8.8).
	 */
	const GRAVITY_URL = '[gravity forms e-mails]';

	/**
	 * Where the e-mails of plugins without an integration of their own are filed (1.8.8).
	 */
	const VISITOR_URL = '[e-mails to visitors]';

	/**
	 * The forms' tags: Contact Form 7's [your-name], WPForms' {field_id="1"} and {all_fields}.
	 */
	const TAGS = '/\[[^\]]*\]|\{[^}]*\}/';

	/**
	 * Set by every integration that already put an e-mail in the visitor's language, so the generic
	 * wp_mail pass leaves it alone (its lines are no longer the owner's wording).
	 *
	 * @var bool
	 */
	public static $handled = false;

	/**
	 * End of an Avada notification already read from its template (never seen by anyone: removed before sending).
	 */
	const AVADA_MARK = '<!--trr-avada-->';

	/**
	 * The next wp_mail is an Avada notification already put in the visitor's language.
	 *
	 * @var bool
	 */
	private static $avada_next = false;

	/**
	 * Avada form being submitted, and the names of its fields holding an address the visitor typed.
	 *
	 * @var array{0:int,1:string[]}
	 */
	private static $avada_form = array( 0, array() );

	/**
	 * Its notifications, worked out once per submission (Avada reads the form's settings many times).
	 *
	 * @var mixed
	 */
	private static $avada_ready = null;

	/**
	 * Hooks.
	 */
	public function boot(): void {
		if ( empty( Settings::get()['translate_interface'] ) ) {
			return;
		}
		add_filter( 'wpcf7_contact_form_property_mail_2', array( $this, 'cf7_reply' ), 20, 2 );
		// 16/10/2026 (competitors' code, ×4): every other plugin's e-mail to the visitor — membership, booking,
		// newsletter, directory — in the language of the page it was sent from. Only when the recipient is an
		// address the visitor typed in this very request: the owner's own e-mails never change language.
		add_filter( 'wp_mail', array( $this, 'visitor_mail' ), 20 );
		// Avada Forms (1M sites): the notification to the visitor, read from the form's settings before [name] is filled in.
		add_action( 'fusion_form_submission_data', array( $this, 'avada_submission' ), 20, 2 );
		add_filter( 'fusion_form_send_mail_args', array( $this, 'avada_send' ), 20 );
		// WPForms (6M sites): the notification sent to the address the visitor typed in the form.
		add_filter( 'wpforms_entry_email_atts', array( $this, 'wpforms_notification' ), 20, 5 );
		// Fluent Forms (600k sites): its notifications, before the {inputs.name} shortcodes are filled in.
		add_filter( 'fluentform/integration_feed_before_parse', array( $this, 'fluent_notification' ), 20, 4 );
		// Ninja Forms (800k sites): its «Email» actions, before its merge tags (priority 10) fill in {field:name}.
		add_filter( 'ninja_forms_run_action_settings', array( $this, 'ninja_email' ), 5 );
		// Formidable (300k sites): its «Email» action, before FrmNotification (priority 10) builds the e-mail.
		add_action( 'frm_trigger_email_action', array( $this, 'formidable_email' ), 1 );
		add_action( 'frm_trigger_email_action', array( $this, 'formidable_restore' ), 999 );
		// Everest Forms (100k sites): which notification is next is only known here; its wording arrives just after.
		add_filter( 'everest_forms_entry_email_process', array( $this, 'everest_which' ), 20, 5 );
		add_filter( 'everest_forms_entry_email_atts', array( $this, 'everest_notification' ), 20, 4 );
		// SureForms (300k sites): every notification of the form, as stored, before its smart tags are filled in.
		add_filter( 'srfm_email_notification_should_send', array( $this, 'sureforms_notifications' ), 20 );

		// The message shown after sending («Thank you, we will be in touch.»). It never appears on a page, so it
		// never became translatable; it is read here from the form's settings — the owner's wording, never what
		// the visitor typed — before the plugin fills in its tags, and shown in the page's language.
		add_filter( 'wpforms_process_before_form_data', array( $this, 'wpforms_confirmation' ), 20 );
		add_filter( 'fluentform/form_submission_confirmation', array( $this, 'fluent_confirmation' ), 20 );
		add_filter( 'everest_forms_process_before_form_data', array( $this, 'everest_confirmation' ), 20 );
		add_filter( 'srfm_form_confirmation_data', array( $this, 'sureforms_confirmation' ), 20 );
		add_filter( 'wpcf7_display_message', array( $this, 'cf7_message' ), 20 );
		// Otter Blocks (300k sites): its form's success and error messages, answered through the REST API.
		add_filter( 'otter_form_data_preparation', array( $this, 'otter_messages' ), 20 );
		// 1.8.8 (Gravity Forms docs: gform_notification, gform_confirmation): the e-mail to the visitor and
		// what they see after sending, in the language of the page they sent it from.
		add_filter( 'gform_notification', array( $this, 'gravity_notification' ), 20, 3 );
		add_filter( 'gform_confirmation', array( $this, 'gravity_confirmation' ), 20, 4 );
		// GiveWP (100k sites): the e-mails to the donor, before their {tags} are filled in.
		foreach ( array( 'donation-receipt', 'offline-donation-instruction' ) as $id ) {
			add_filter( "give_{$id}_get_email_subject", array( $this, 'give_text' ), 20 );
			add_filter( "give_{$id}_get_email_message", array( $this, 'give_text' ), 20 );
			add_filter( "give_{$id}_get_email_header", array( $this, 'give_text' ), 20 );
		}
	}

	/**
	 * A plugin's e-mail (wp_mail) to the visitor, in the language of the page it was sent from.
	 *
	 * @param mixed $args wp_mail arguments (to, subject, message, headers, attachments).
	 * @return mixed
	 */
	public function visitor_mail( $args ) {
		if ( self::$avada_next ) {
			self::$avada_next = false;
			return $args;
		}
		if ( ! is_array( $args ) || self::$handled || wp_doing_cron() || ( is_admin() && ! wp_doing_ajax() ) ) {
			return $args;
		}
		$router = Plugin::instance()->router();
		$lang   = $router->request_language();
		if ( '' === $lang || $router->is_default( $lang ) || ! in_array( $lang, $router->secondary_languages(), true ) ) {
			return $args;
		}
		$to = $args['to'] ?? '';
		$to = is_array( $to ) ? $to : explode( ',', (string) $to );
		$to = array_filter( array_map( static function ( $a ) { return strtolower( trim( (string) preg_replace( '/^.*<([^>]+)>.*$/', '$1', (string) $a ) ) ); }, $to ) );
		if ( empty( $to ) || in_array( strtolower( (string) get_option( 'admin_email' ) ), $to, true ) ) {
			return $args;
		}
		$typed = self::typed_addresses();
		if ( empty( $typed ) || ! array_intersect( $to, $typed ) ) {
			return $args; // not to the visitor
		}
		$subject = isset( $args['subject'] ) ? (string) $args['subject'] : '';
		$message = isset( $args['message'] ) ? (string) $args['message'] : '';
		if ( '' === trim( $message ) ) {
			return $args;
		}
		self::remember( self::VISITOR_URL, self::without_typed( array_merge( array( $subject ), self::lines( $message ) ) ) );
		if ( ! Strings::has_translations( $lang ) ) {
			return $args;
		}
		$map             = Strings::translate_texts( array_merge( array( trim( $subject ) ), self::lines( $message ) ), $lang );
		$args['subject'] = self::put( $subject, $map );
		$args['message'] = self::put_body( $message, $map );
		return $args;
	}

	/**
	 * The e-mail addresses the visitor typed in this request (any field of the form), lower-case.
	 *
	 * @return string[]
	 */
	private static function typed_addresses(): array {
		$out  = array();
		$walk = static function ( $v ) use ( &$walk, &$out ) {
			if ( is_array( $v ) ) {
				foreach ( $v as $x ) {
					$walk( $x );
				}
			} elseif ( is_string( $v ) && strlen( $v ) < 20000 && false !== strpos( $v, '=' ) && ( false !== strpos( $v, '@' ) || false !== stripos( $v, '%40' ) ) ) {
				// 31/12/2026 (ticket 62, Avada Forms): the whole form travels in one field, written like a query
				// string («formData=name=Anna&email=anna%40example.com»). The address typed by the visitor is in
				// there. Looked at before the plain case: is_email() accepts «name=Anna&email=anna@example.com» whole.
				$fields = array();
				parse_str( $v, $fields );
				$found  = false;
				foreach ( $fields as $x ) {
					if ( is_string( $x ) && strlen( $x ) < 200 && is_email( trim( $x ) ) ) {
						$out[ strtolower( trim( $x ) ) ] = true;
						$found                           = true;
					}
				}
				if ( ! $found && strlen( $v ) < 200 && is_email( trim( $v ) ) ) {
					$out[ strtolower( trim( $v ) ) ] = true;
				}
			} elseif ( is_string( $v ) && strlen( $v ) < 200 && is_email( trim( $v ) ) ) {
				$out[ strtolower( trim( $v ) ) ] = true;
			}
		};
		$walk( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification -- read only, to recognise the visitor
		// JSON bodies (REST, fetch)
		$raw = (string) file_get_contents( 'php://input' );
		if ( '' !== $raw && '{' === $raw[0] ) {
			$j = json_decode( $raw, true );
			if ( is_array( $j ) ) {
				$walk( $j );
			}
		}
		return array_keys( $out );
	}

	/**
	 * A GiveWP e-mail to the donor (subject, heading or message), in the language of the page the donation
	 * was made from. The ones to the site's owner are not hooked.
	 *
	 * @param mixed $text Wording as the owner wrote it.
	 * @return mixed
	 */
	public function give_text( $text ) {
		self::$handled = true;
		if ( ! is_string( $text ) || '' === trim( $text ) ) {
			return $text;
		}
		self::remember( self::GIVE_URL, self::lines( $text ) );
		$router = Plugin::instance()->router();
		$lang   = $router->request_language();
		if ( '' === $lang || $router->is_default( $lang ) || ! Strings::has_translations( $lang ) ) {
			return $text;
		}
		return self::put_body( $text, Strings::translate_texts( self::lines( $text ), $lang ) );
	}

	/**
	 * Otter Blocks' form messages («submitMessage», «errorMessage»), in the form's settings while it is sent.
	 *
	 * @param mixed $form_data Otter's Form_Data_Request.
	 * @return mixed
	 */
	public function otter_messages( $form_data ) {
		if ( ! is_object( $form_data ) || ! method_exists( $form_data, 'get_wp_options' ) ) {
			return $form_data;
		}
		$options = $form_data->get_wp_options();
		if ( ! is_object( $options ) ) {
			return $form_data;
		}
		foreach ( array( 'submit_message', 'error_message' ) as $what ) {
			if ( method_exists( $options, 'get_' . $what ) && method_exists( $options, 'set_' . $what ) ) {
				$text = $options->{'get_' . $what}();
				if ( is_string( $text ) && '' !== $text ) {
					$options->{'set_' . $what}( self::message( $text ) );
				}
			}
		}
		return $form_data;
	}

	/**
	 * A message the visitor reads after sending a form: made translatable, and translated for a translated page.
	 *
	 * @param string $text The form's own wording, tags not yet filled in.
	 */
	private static function message( string $text ): string {
		if ( '' === trim( $text ) ) {
			return $text;
		}
		self::remember( Forminator::URL, self::lines( $text ) );
		$router = Plugin::instance()->router();
		$lang   = $router->request_language();
		if ( '' === $lang || $router->is_default( $lang ) || ! Strings::has_translations( $lang ) ) {
			return $text;
		}
		return self::put_body( $text, Strings::translate_texts( self::lines( $text ), $lang ) );
	}

	/**
	 * WPForms' confirmation messages, in the form's settings while it is processed.
	 *
	 * @param mixed $form_data Form settings.
	 * @return mixed
	 */
	public function wpforms_confirmation( $form_data ) {
		if ( ! is_array( $form_data ) || empty( $form_data['settings']['confirmations'] ) || ! is_array( $form_data['settings']['confirmations'] ) ) {
			return $form_data;
		}
		foreach ( $form_data['settings']['confirmations'] as $i => $c ) {
			if ( is_array( $c ) && isset( $c['message'] ) && is_string( $c['message'] ) && 'message' === ( $c['type'] ?? 'message' ) ) {
				$form_data['settings']['confirmations'][ $i ]['message'] = self::message( $c['message'] );
			}
		}
		return $form_data;
	}

	/**
	 * Fluent Forms' confirmation («Message to show»).
	 *
	 * @param mixed $confirmation Confirmation settings.
	 * @return mixed
	 */
	public function fluent_confirmation( $confirmation ) {
		if ( is_array( $confirmation ) && isset( $confirmation['messageToShow'] ) && is_string( $confirmation['messageToShow'] ) ) {
			$confirmation['messageToShow'] = self::message( $confirmation['messageToShow'] );
		}
		return $confirmation;
	}

	/**
	 * Everest Forms' success message, in the form's settings while it is processed.
	 *
	 * @param mixed $form_data Form settings.
	 * @return mixed
	 */
	public function everest_confirmation( $form_data ) {
		if ( is_array( $form_data ) && isset( $form_data['settings']['successful_form_submission_message'] ) && is_string( $form_data['settings']['successful_form_submission_message'] ) ) {
			$form_data['settings']['successful_form_submission_message'] = self::message( $form_data['settings']['successful_form_submission_message'] );
		}
		return $form_data;
	}

	/**
	 * SureForms' confirmation, read when a submission is answered.
	 *
	 * @param mixed $confirmations The «_srfm_form_confirmation» values.
	 * @return mixed
	 */
	public function sureforms_confirmation( $confirmations ) {
		if ( ! is_array( $confirmations ) ) {
			return $confirmations;
		}
		foreach ( $confirmations as $i => $list ) {
			if ( ! is_array( $list ) ) {
				continue;
			}
			foreach ( $list as $j => $c ) {
				if ( is_array( $c ) && isset( $c['message'] ) && is_string( $c['message'] ) ) {
					$confirmations[ $i ][ $j ]['message'] = self::message( $c['message'] );
				}
			}
		}
		return $confirmations;
	}

	/**
	 * Contact Form 7's messages (sent, failed, a field to correct…) as the form's owner wrote them.
	 *
	 * @param mixed $message Message.
	 * @return mixed
	 */
	public function cf7_message( $message ) {
		return is_string( $message ) ? self::message( $message ) : $message;
	}

	/**
	 * SureForms' notifications: the ones sent to a field of the form ({form:email}) in the visitor's language.
	 *
	 * @param mixed $notifications The «_srfm_email_notification» values (lists of notifications).
	 * @return mixed
	 */
	public function sureforms_notifications( $notifications ) {
		self::$handled = true;
		if ( ! is_array( $notifications ) ) {
			return $notifications;
		}
		$router = Plugin::instance()->router();
		$lang   = $router->request_language();
		$live   = '' !== $lang && ! $router->is_default( $lang ) && Strings::has_translations( $lang );
		foreach ( $notifications as $i => $list ) {
			if ( ! is_array( $list ) ) {
				continue;
			}
			foreach ( $list as $j => $item ) {
				if ( ! is_array( $item ) || false === strpos( (string) ( $item['email_to'] ?? '' ), '{form:' ) ) {
					continue; // Not to the visitor.
				}
				$subject = (string) ( $item['subject'] ?? '' );
				$body    = (string) ( $item['email_body'] ?? '' );
				self::remember( self::SUREFORMS_URL, array_merge( array( $subject ), self::lines( $body ) ) );
				if ( ! $live ) {
					continue;
				}
				$map                                      = Strings::translate_texts( array_merge( array( trim( $subject ) ), self::lines( $body ) ), $lang );
				$notifications[ $i ][ $j ]['subject']    = self::put( $subject, $map );
				$notifications[ $i ][ $j ]['email_body'] = self::put_body( $body, $map );
			}
		}
		return $notifications;
	}

	/**
	 * Whether the Everest Forms notification about to be built goes to the visitor.
	 *
	 * @var bool
	 */
	private $evf_to_visitor = false;

	/**
	 * Note whether the next Everest Forms notification is sent to a field of the form ({field_id="…"}).
	 *
	 * @param mixed $process       Whether it is sent.
	 * @param mixed $fields        Submitted fields.
	 * @param mixed $form_data     Form settings.
	 * @param mixed $context       Context.
	 * @param mixed $connection_id The notification.
	 * @return mixed
	 */
	public function everest_which( $process, $fields = null, $form_data = null, $context = null, $connection_id = null ) {
		unset( $fields, $context );
		$to                   = is_array( $form_data ) ? (string) ( $form_data['settings']['email'][ $connection_id ]['evf_to_email'] ?? '' ) : '';
		$this->evf_to_visitor = false !== strpos( $to, '{field_id=' );
		return $process;
	}

	/**
	 * An Everest Forms notification to the visitor, before its smart tags are filled in.
	 *
	 * @param mixed $email Subject, message, addresses…
	 * @return mixed
	 */
	public function everest_notification( $email ) {
		self::$handled = true;
		if ( ! $this->evf_to_visitor || ! is_array( $email ) ) {
			return $email;
		}
		$this->evf_to_visitor = false;
		$subject              = (string) ( $email['subject'] ?? '' );
		$message              = (string) ( $email['message'] ?? '' );
		self::remember( self::EVEREST_URL, array_merge( array( $subject ), self::lines( $message ) ) );

		$router = Plugin::instance()->router();
		$lang   = $router->request_language();
		if ( '' === $lang || $router->is_default( $lang ) || ! Strings::has_translations( $lang ) ) {
			return $email;
		}
		$map              = Strings::translate_texts( array_merge( array( trim( $subject ) ), self::lines( $message ) ), $lang );
		$email['subject'] = self::put( $subject, $map );
		$email['message'] = self::put_body( $message, $map );
		return $email;
	}

	/**
	 * Formidable's email action as stored, while its translation is being sent (the action object is shared).
	 *
	 * @var array<int,array{0:object,1:mixed}>
	 */
	private $frm_saved = array();

	/**
	 * A Formidable «Email» action sent to a field of the form ([25] or [email-key], the visitor's e-mail):
	 * subject and message in the visitor's language, the [shortcodes] untouched.
	 *
	 * @param mixed $action The action (a post object; its post_content holds the settings).
	 */
	public function formidable_email( $action ): void {
		self::$handled = true;
		if ( ! is_object( $action ) || ! isset( $action->post_content ) || ! is_array( $action->post_content ) ) {
			return;
		}
		$settings = $action->post_content;
		preg_match_all( '/\[([^\]\s]+)/', (string) ( $settings['email_to'] ?? '' ), $m );
		if ( ! array_diff( $m[1], array( 'admin_email', 'default-email', 'default-from-email', 'sitename' ) ) ) {
			return; // Not to the visitor.
		}
		$subject = (string) ( $settings['email_subject'] ?? '' );
		$message = (string) ( $settings['email_message'] ?? '' );
		self::remember( self::FORMIDABLE_URL, array_merge( array( $subject ), self::lines( $message ) ) );

		$router = Plugin::instance()->router();
		$lang   = $router->request_language();
		if ( '' === $lang || $router->is_default( $lang ) || ! Strings::has_translations( $lang ) ) {
			return;
		}
		$map                       = Strings::translate_texts( array_merge( array( trim( $subject ) ), self::lines( $message ) ), $lang );
		$this->frm_saved[]         = array( $action, $action->post_content );
		$settings['email_subject'] = self::put( $subject, $map );
		$settings['email_message'] = self::put_body( $message, $map );
		$action->post_content      = $settings;
	}

	/**
	 * Put Formidable's action back as stored once its e-mail has been sent.
	 */
	public function formidable_restore(): void {
		foreach ( $this->frm_saved as $saved ) {
			$saved[0]->post_content = $saved[1];
		}
		$this->frm_saved = array();
	}

	/**
	 * A Ninja Forms «Email» action sent to a field of the form (the visitor's e-mail): subject and message
	 * (HTML or plain text) in the visitor's language.
	 *
	 * @param mixed $settings The action's settings.
	 * @return mixed
	 */
	public function ninja_email( $settings ) {
		self::$handled = true;
		// The «Success Message» action: what the visitor reads once the form is sent.
		if ( is_array( $settings ) && 'successmessage' === ( $settings['type'] ?? '' ) && isset( $settings['success_msg'] ) && is_string( $settings['success_msg'] ) ) {
			$settings['success_msg'] = self::message( $settings['success_msg'] );
			return $settings;
		}
		if ( ! is_array( $settings ) || 'email' !== ( $settings['type'] ?? '' ) || false === strpos( (string) ( $settings['to'] ?? '' ), '{field:' ) ) {
			return $settings;
		}
		$keys  = array( 'email_message', 'email_message_plain' );
		$texts = array( (string) ( $settings['email_subject'] ?? '' ) );
		foreach ( $keys as $k ) {
			$texts = array_merge( $texts, self::lines( (string) ( $settings[ $k ] ?? '' ) ) );
		}
		self::remember( self::NINJA_URL, $texts );

		$router = Plugin::instance()->router();
		$lang   = $router->request_language();
		if ( '' === $lang || $router->is_default( $lang ) || ! Strings::has_translations( $lang ) ) {
			return $settings;
		}
		$map = Strings::translate_texts( array_map( 'trim', $texts ), $lang );
		if ( isset( $settings['email_subject'] ) ) {
			$settings['email_subject'] = self::put( (string) $settings['email_subject'], $map );
		}
		foreach ( $keys as $k ) {
			if ( isset( $settings[ $k ] ) && is_string( $settings[ $k ] ) ) {
				$settings[ $k ] = self::put_body( $settings[ $k ], $map );
			}
		}
		return $settings;
	}

	/**
	 * A Fluent Forms e-mail notification. Only the one whose «Send To» is a field of the form (the visitor's e-mail)
	 * changes language. Its message is HTML from the editor («<p>Dear {inputs.names},</p>»): only the text between
	 * the tags is translated.
	 *
	 * @param mixed $feed      The notification.
	 * @param mixed $insert_id Entry.
	 * @param mixed $form_data Submitted data.
	 * @param mixed $form      Form.
	 * @return mixed
	 */
	public function fluent_notification( $feed, $insert_id = null, $form_data = null, $form = null ) {
		self::$handled = true;
		unset( $insert_id, $form_data, $form );
		if ( ! is_array( $feed ) || 'notifications' !== ( $feed['meta_key'] ?? '' ) || ! isset( $feed['settings'] ) || ! is_array( $feed['settings'] ) ) {
			return $feed;
		}
		$settings = $feed['settings'];
		if ( 'field' !== ( $settings['sendTo']['type'] ?? '' ) ) {
			return $feed; // Not to the visitor.
		}
		$subject = isset( $settings['subject'] ) ? (string) $settings['subject'] : '';
		$message = isset( $settings['message'] ) ? (string) $settings['message'] : '';
		self::remember( self::FLUENT_URL, array_merge( array( $subject ), self::lines( $message ) ) );

		$router = Plugin::instance()->router();
		$lang   = $router->request_language();
		if ( '' === $lang || $router->is_default( $lang ) || ! Strings::has_translations( $lang ) ) {
			return $feed;
		}
		$map                         = Strings::translate_texts( array_merge( array( trim( $subject ) ), self::lines( $message ) ), $lang );
		$feed['settings']['subject'] = self::put( $subject, $map );
		$feed['settings']['message'] = self::put_body( $message, $map );
		return $feed;
	}

	/**
	 * A WPForms notification, before its smart tags ({field_id="1"}, {all_fields}) are filled in.
	 * Only the one sent to the visitor — its «Send To» is a field of the form — changes language;
	 * the ones to the site's owner keep the site's language.
	 *
	 * @param mixed $email           Subject, message, addresses…
	 * @param mixed $fields          Submitted fields.
	 * @param mixed $entry           Entry.
	 * @param mixed $form_data       Form settings.
	 * @param mixed $notification_id Notification.
	 * @return mixed
	 */
	public function wpforms_notification( $email, $fields = null, $entry = null, $form_data = null, $notification_id = null ) {
		self::$handled = true;
		unset( $fields, $entry );
		if ( ! is_array( $email ) || ! is_array( $form_data ) ) {
			return $email;
		}
		$send_to = (string) ( $form_data['settings']['notifications'][ $notification_id ]['email'] ?? '' );
		if ( false === strpos( $send_to, '{field_id=' ) ) {
			return $email; // Not to the visitor.
		}
		$subject = isset( $email['subject'] ) ? (string) $email['subject'] : '';
		$message = isset( $email['message'] ) ? (string) $email['message'] : '';
		self::remember( self::WPFORMS_URL, array_merge( array( $subject ), self::lines( $message ) ) );

		$router = Plugin::instance()->router();
		$lang   = $router->request_language();
		if ( '' === $lang || $router->is_default( $lang ) || ! Strings::has_translations( $lang ) ) {
			return $email;
		}
		$map              = Strings::translate_texts( array_merge( array( trim( $subject ) ), self::lines( $message ) ), $lang );
		$email['subject'] = self::put( $subject, $map );
		$email['message'] = self::put_body( $message, $map );
		return $email;
	}

	/**
	 * Gravity Forms: a notification sent to an address typed in the form (the visitor), in their language.
	 * Notifications to the site's own addresses stay in the site's language.
	 *
	 * @param mixed $notification Notification settings (subject, message, toType…).
	 * @param mixed $form         Form.
	 * @param mixed $entry        Entry.
	 * @return mixed
	 */
	public function gravity_notification( $notification, $form = null, $entry = null ) {
		self::$handled = true;
		unset( $form, $entry );
		if ( ! is_array( $notification ) || 'field' !== ( $notification['toType'] ?? '' ) ) {
			return $notification;
		}
		$subject = isset( $notification['subject'] ) ? (string) $notification['subject'] : '';
		$message = isset( $notification['message'] ) ? (string) $notification['message'] : '';
		self::remember( self::GRAVITY_URL, array_merge( array( $subject ), self::lines( $message ) ) );

		$router = Plugin::instance()->router();
		$lang   = $router->request_language();
		if ( '' === $lang || $router->is_default( $lang ) || ! Strings::has_translations( $lang ) ) {
			return $notification;
		}
		$map                     = Strings::translate_texts( array_merge( array( trim( $subject ) ), self::lines( $message ) ), $lang );
		$notification['subject'] = self::put( $subject, $map );
		$notification['message'] = self::put_body( $message, $map );
		return $notification;
	}

	/**
	 * Gravity Forms' confirmation: the message translated, a redirect to the page in the same language.
	 *
	 * @param mixed $confirmation Message (HTML) or array( 'redirect' => URL ).
	 * @param mixed $form         Form.
	 * @param mixed $entry        Entry.
	 * @param mixed $ajax         Sent with AJAX.
	 * @return mixed
	 */
	public function gravity_confirmation( $confirmation, $form = null, $entry = null, $ajax = false ) {
		unset( $form, $entry, $ajax );
		if ( is_string( $confirmation ) ) {
			return self::message( $confirmation );
		}
		if ( is_array( $confirmation ) && isset( $confirmation['redirect'] ) && is_string( $confirmation['redirect'] ) ) {
			$router = Plugin::instance()->router();
			$lang   = $router->request_language();
			if ( '' !== $lang && ! $router->is_default( $lang ) ) {
				$home                     = (string) get_option( 'home' );
				$confirmation['redirect'] = Engine::localize_link( $confirmation['redirect'], (string) wp_parse_url( $home, PHP_URL_HOST ), rtrim( (string) wp_parse_url( $home, PHP_URL_PATH ), '/' ), $lang, $router->secondary_languages() );
			}
		}
		return $confirmation;
	}

	/**
	 * Avada Forms: a form is being submitted. From here on its settings are read with the notifications to the visitor
	 * in the language of the page (31/12/2026, ticket 62: read after filling in, a line with a number, a long one or
	 * «Hello [name],» could not be told from the visitor's own words and stayed in the original language).
	 *
	 * @param mixed $data    Submission (data, field_types…).
	 * @param mixed $form_id Form.
	 */
	public function avada_submission( $data, $form_id = 0 ): void {
		$fields = array();
		$types  = is_array( $data ) && is_array( $data['field_types'] ?? null ) ? $data['field_types'] : array();
		foreach ( is_array( $data ) && is_array( $data['data'] ?? null ) ? $data['data'] : array() as $name => $value ) {
			// A list of departments to choose from holds addresses too, but not the visitor's.
			if ( is_string( $value ) && is_email( trim( $value ) ) && ! in_array( $types[ $name ] ?? '', array( 'select', 'radio', 'checkbox', 'image_select', 'hidden' ), true ) ) {
				$fields[] = (string) $name;
			}
		}
		if ( empty( $fields ) || ! (int) $form_id ) {
			return;
		}
		self::$avada_form  = array( (int) $form_id, $fields );
		self::$avada_ready = null;
		add_filter( 'fusion_get_all_meta', array( $this, 'avada_meta' ), 20, 2 );
	}

	/**
	 * The settings of the Avada form being submitted.
	 *
	 * @param mixed $meta    Form settings.
	 * @param mixed $post_id Form.
	 * @return mixed
	 */
	public function avada_meta( $meta, $post_id = 0 ) {
		if ( (int) $post_id !== self::$avada_form[0] || ! is_array( $meta ) || empty( $meta['notifications'] ) ) {
			return $meta;
		}
		if ( null === self::$avada_ready ) {
			self::$avada_ready = self::avada_notifications( $meta['notifications'] );
		}
		$meta['notifications'] = self::$avada_ready;
		return $meta;
	}

	/**
	 * Avada's notifications with the ones to the visitor made translatable and put in the language of the page.
	 * One without a message of its own (Avada sends the table of the fields) is left to the generic pass.
	 *
	 * @param mixed $stored As stored: JSON or array.
	 * @return mixed Same type.
	 */
	private static function avada_notifications( $stored ) {
		$list = is_string( $stored ) ? json_decode( $stored, true ) : $stored;
		if ( ! is_array( $list ) ) {
			return $stored;
		}
		$router  = Plugin::instance()->router();
		$lang    = $router->request_language();
		$other   = '' !== $lang && ! $router->is_default( $lang ) && in_array( $lang, $router->secondary_languages(), true );
		$changed = false;
		foreach ( $list as $i => $n ) {
			if ( ! is_array( $n ) || empty( $n['email_message'] ) || ! is_string( $n['email_message'] ) || '0' === (string) ( $n['notification_status'] ?? '' ) ) {
				continue;
			}
			$visitor = false;
			foreach ( self::$avada_form[1] as $field ) {
				$visitor = $visitor || false !== strpos( (string) ( $n['email'] ?? '' ), '[' . $field . ']' );
			}
			if ( ! $visitor ) {
				continue;
			}
			$subject = (string) ( $n['email_subject'] ?? '' );
			$lines   = array_merge( array( trim( $subject ) ), self::lines( $n['email_message'] ) );
			self::remember( self::VISITOR_URL, $lines );
			if ( ! $other ) {
				continue;
			}
			if ( Strings::has_translations( $lang ) ) {
				$map                         = Strings::translate_texts( $lines, $lang );
				$list[ $i ]['email_subject'] = self::put( $subject, $map );
				$list[ $i ]['email_message'] = self::put_body( $n['email_message'], $map );
			}
			$list[ $i ]['email_message'] .= self::AVADA_MARK;
			$changed                      = true;
		}
		if ( ! $changed ) {
			return $stored;
		}
		return is_string( $stored ) ? (string) wp_json_encode( $list ) : $list;
	}

	/**
	 * An Avada notification about to leave: if it was read from its template, the generic pass must not file its
	 * lines, now filled in. The names of the fields ([all_fields]) are still put in the language, when known.
	 *
	 * @param mixed $args to, subject, message, headers, attachments.
	 * @return mixed
	 */
	public function avada_send( $args ) {
		self::$avada_next = false;
		if ( ! is_array( $args ) || ! is_string( $args['message'] ?? null ) || false === strpos( $args['message'], self::AVADA_MARK ) ) {
			return $args;
		}
		$args['message']  = (string) preg_replace( '#<p>\s*' . self::AVADA_MARK . '\s*</p>\n?|' . self::AVADA_MARK . '#', '', $args['message'] );
		$args['message']  = self::known_lines_in_language( $args['message'], Plugin::instance()->router()->request_language() );
		self::$avada_next = true;
		return $args;
	}

	/**
	 * Contact Form 7's automatic reply, read while a form is being sent.
	 *
	 * @param mixed $mail The «mail_2» property.
	 * @param mixed $form The contact form.
	 * @return mixed
	 */
	public function cf7_reply( $mail, $form = null ) {
		self::$handled = true;
		unset( $form );
		// Only while a visitor's submission is processed (the property is read in the editor too).
		if ( ! is_array( $mail ) || empty( $mail['active'] ) || ! isset( $_POST['_wpcf7'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read-only check of who is sending; Contact Form 7 verifies the submission.
			return $mail;
		}
		$subject = isset( $mail['subject'] ) ? (string) $mail['subject'] : '';
		$body    = isset( $mail['body'] ) ? (string) $mail['body'] : '';
		self::remember( self::CF7_URL, array_merge( array( $subject ), self::lines( $body ) ) );

		$router = Plugin::instance()->router();
		$lang   = $router->request_language();
		if ( '' === $lang || $router->is_default( $lang ) || ! Strings::has_translations( $lang ) ) {
			return $mail;
		}
		$map             = Strings::translate_texts( array_merge( array( trim( $subject ) ), self::lines( $body ) ), $lang );
		$mail['subject'] = self::put( $subject, $map );
		$mail['body']    = self::put_body( $body, $map );
		return $mail;
	}

	/**
	 * Templates written by the owner, for an e-mail that leaves with no page behind it (a scheduled job): made
	 * translatable, and given back in the language asked for ('' = only made translatable).
	 *
	 * @param string   $url   Heading in the translation screens.
	 * @param string[] $texts Templates, tags not filled in.
	 * @param string   $lang  Language code or ''.
	 * @param string[] $own   Fixed words the plugin adds by itself.
	 * @return string[]
	 */
	public static function template_in_language( string $url, array $texts, string $lang, array $own = array() ): array {
		$lines = array();
		foreach ( $texts as $t ) {
			$lines = array_merge( $lines, self::lines( (string) $t ) );
		}
		self::remember( $url, array_merge( $lines, $own ) );
		if ( '' === $lang || ! Strings::has_translations( $lang ) ) {
			return $texts;
		}
		$map = Strings::translate_texts( $lines, $lang );
		foreach ( $texts as $i => $t ) {
			$texts[ $i ] = self::put_body( (string) $t, $map );
		}
		return $texts;
	}

	/**
	 * A finished e-mail with the lines already known put in a language; nothing new is recorded (it holds a
	 * customer's name and cart).
	 */
	public static function known_lines_in_language( string $html, string $lang ): string {
		return Strings::has_translations( $lang ) ? self::put_body( $html, Strings::translate_texts( self::lines( $html ), $lang ) ) : $html;
	}

	/**
	 * A template cut into lines and, when it is HTML, into the text between its tags.
	 *
	 * @param string $body Template body.
	 * @return string[] Text at even keys; the tags and line breaks between them at odd keys.
	 */
	private static function pieces( string $body ): array {
		return (array) preg_split( '/(<[^>]*>|\r?\n)/', $body, -1, PREG_SPLIT_DELIM_CAPTURE );
	}

	/**
	 * The template with each sentence replaced by its translation; tags and line breaks untouched.
	 *
	 * @param string               $body Template body.
	 * @param array<string,string> $map  Translations.
	 */
	private static function put_body( string $body, array $map ): string {
		$out = '';
		foreach ( self::pieces( $body ) as $i => $piece ) {
			$out .= ( $i % 2 ) ? $piece : self::put( $piece, $map );
		}
		return $out;
	}

	/**
	 * The wording of a template, one sentence per line («Dear [your-name],», «We received…»).
	 *
	 * @param string $body Template body.
	 * @return string[]
	 */
	private static function lines( string $body ): array {
		$out = array();
		foreach ( self::pieces( $body ) as $i => $line ) {
			if ( $i % 2 ) {
				continue; // A tag or a line break.
			}
			$t = trim( $line );
			// A line made only of tags («[your-message]») or without words is not a sentence.
			if ( '' === $t || ! preg_match( '/\p{L}/u', (string) preg_replace( self::TAGS, '', $t ) ) ) {
				continue;
			}
			$out[] = $t;
		}
		return $out;
	}

	/**
	 * A line with its translation, if the translation kept every [tag] of the original.
	 *
	 * @param string               $line Original line (untrimmed).
	 * @param array<string,string> $map  Translations.
	 */
	private static function put( string $line, array $map ): string {
		$t = trim( $line );
		if ( '' === $t || ! isset( $map[ $t ] ) || '' === $map[ $t ] ) {
			return $line;
		}
		preg_match_all( self::TAGS, $t, $prima );
		preg_match_all( self::TAGS, $map[ $t ], $dopo );
		$a = $prima[0];
		$b = $dopo[0];
		sort( $a );
		sort( $b );
		if ( $a !== $b ) {
			return $line; // A tag lost or renamed by the translation: the original line is safer.
		}
		return str_replace( $t, $map[ $t ], $line );
	}

	/**
	 * The lines of an e-mail already filled in that are safe to keep as sentences: the ones a plugin
	 * we do not know sends are read after the visitor's answers went in, so what the visitor typed,
	 * and anything with a number, an address or a link (a reset link, an order), is left out.
	 *
	 * @param string[] $texts Lines.
	 * @return string[]
	 */
	private static function without_typed( array $texts ): array {
		$typed = array();
		$note = static function ( $v ) use ( &$typed ) {
			$v = is_scalar( $v ) ? (string) $v : '';
			// 31/12/2026 (ticket 62, Avada Forms): the whole form in one field, written like a query string
			// («formData=name=Anna&email=…»): what the visitor typed is each value in it, not the field as a whole.
			if ( preg_match( '/^[^=&\s]+=/', $v ) ) {
				$fields = array();
				parse_str( $v, $fields );
				array_walk_recursive( $fields, static function ( $x ) use ( &$typed ) {
					$x = trim( wp_strip_all_tags( (string) $x ) );
					if ( mb_strlen( $x ) >= 3 ) {
						$typed[] = mb_strtolower( $x );
					}
				} );
			}
			$v = trim( wp_strip_all_tags( $v ) );
			if ( mb_strlen( $v ) >= 3 ) {
				$typed[] = mb_strtolower( $v );
			}
		};
		$posted = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read only, to leave the visitor's own words out.
		array_walk_recursive( $posted, $note );
		$out = array();
		foreach ( $texts as $t ) {
			$t = trim( (string) $t );
			if ( '' === $t || mb_strlen( $t ) > 300 || preg_match( '/\d|@|:\/\/|www\./u', $t ) ) {
				continue;
			}
			$low = mb_strtolower( wp_strip_all_tags( $t ) );
			foreach ( $typed as $v ) {
				if ( false !== mb_strpos( $low, $v ) ) {
					continue 2;
				}
			}
			$out[] = $t;
			if ( count( $out ) >= 40 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Make the wording translatable (filed under its own heading), at most once a day per template.
	 *
	 * @param string   $url   Heading in the translation screens.
	 * @param string[] $texts Sentences.
	 */
	private static function remember( string $url, array $texts ): void {
		$targets = array_values( (array) ( Settings::get()['target_languages'] ?? array() ) );
		$items   = array();
		foreach ( $texts as $t ) {
			$t = trim( (string) $t );
			if ( '' === $t || ! preg_match( '/\p{L}/u', $t ) || NoTranslate::text_excluded( $t ) ) {
				continue;
			}
			$items[ $t ] = array( 'original' => $t, 'type' => 'text' );
		}
		if ( empty( $targets ) || empty( $items ) ) {
			return;
		}
		$key = 'trrocket_formmail_' . md5( $url . implode( "\n", array_keys( $items ) ) );
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, DAY_IN_SECONDS );
		// The heading's name is given again in the reader's language when shown (Strings::heading_name).
		Strings::remember_batch( array_values( $items ), $targets, $url, Strings::heading_name( $url, '' ) );
	}
}
