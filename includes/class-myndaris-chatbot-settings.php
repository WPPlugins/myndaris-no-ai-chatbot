<?php
/**
 * Settings API: registration, defaults and in-depth sanitization.
 *
 * Every write goes through this class. The flow JSON is validated with
 * allowlists, size limits and reference integrity checks before it is stored,
 * and validated again before it is sent to the browser.
 *
 * @package MyndarisChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Myndaris_Chatbot_Settings
 */
class Myndaris_Chatbot_Settings {

	/**
	 * Settings API option group (shared by both options).
	 */
	const OPTION_GROUP = 'myndaris_chatbot_settings_group';

	/**
	 * Flow limits (protect the site against oversized or abusive flows).
	 */
	const MAX_STEPS       = 2000;
	const MAX_OPTIONS     = 30;
	const MAX_MESSAGE_LEN = 2000;
	const MAX_LABEL_LEN   = 200;
	const MAX_URL_LEN     = 2000;
	const MAX_ID_LEN      = 64;
	const JSON_DEPTH      = 64;
	const MAX_JSON_BYTES  = 2097152; // 2 MB hard limit for the incoming JSON.

	/**
	 * Links accepted in a flow: allowed protocols, relative URLs ("/page/", "#id",
	 * "?p=1") and domain names such as "example.com/page". Anything else, like
	 * "contact/", "contact.html" or "info@example.com", would become a broken link.
	 * The visual builder uses the same pattern (case-insensitive), so it must be
	 * valid both in PHP and in JavaScript.
	 */
	const LINK_PATTERN = '^(?:https?://[^\s/?#]|mailto:\S|tel:\s*\S|[/?#]|(?![\w-]+\.(?:php|html?)\b)(?:[^\s/?#:@.]+\.)+[^\s\d/?#:@.][^\s/?#:@.]*(?:[/?#]|:\d|$))';

	/**
	 * General limits.
	 */
	const MAX_OFFSET      = 400;
	const MAX_TITLE_LEN   = 120;
	const MAX_NAME_LEN    = 60;
	const MAX_WELCOME_LEN = 500;

	/**
	 * Allowed positions (allowlist).
	 *
	 * @var string[]
	 */
	private static $positions = array( 'bottom-right', 'bottom-left', 'top-right', 'top-left' );

	/**
	 * Color settings (validated with sanitize_hex_color).
	 *
	 * @var string[]
	 */
	private static $color_keys = array(
		'header_bg',
		'header_text',
		'panel_bg',
		'bot_bubble_bg',
		'bot_bubble_txt',
		'opt_bg',
		'opt_txt',
		'opt_hover_bg',
		'launcher_bg',
		'launcher_icon',
	);

	/**
	 * Number of items that the last flow validation discarded or shortened.
	 *
	 * @var int
	 */
	private $discarded = 0;

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Registers both options with the Settings API.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			self::OPTION_GROUP,
			MYNDARIS_CHATBOT_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'show_in_rest'      => false,
			)
		);

		register_setting(
			self::OPTION_GROUP,
			MYNDARIS_CHATBOT_FLOW_OPTION,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_flow' ),
				'show_in_rest'      => false,
			)
		);
	}

	/* --------------------------------------------------------------------- */
	/* Getters                                                               */
	/* --------------------------------------------------------------------- */

	/**
	 * Returns the stored settings merged with the defaults.
	 *
	 * @return array
	 */
	public function get_settings() {
		$stored = get_option( MYNDARIS_CHATBOT_OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		// Every setting is a scalar: anything else (a corrupted value) falls back to its default.
		return wp_parse_args( array_filter( $stored, 'is_scalar' ), self::get_default_settings() );
	}

	/**
	 * Returns the stored (already sanitized) flow JSON.
	 *
	 * @return string
	 */
	public function get_flow_json() {
		$flow = get_option( MYNDARIS_CHATBOT_FLOW_OPTION, '' );
		if ( ! is_string( $flow ) || '' === trim( $flow ) ) {
			return self::get_default_flow_json();
		}
		return $flow;
	}

	/**
	 * Returns the flow JSON for the code editor: indented, unless that would
	 * push a big flow over the size limit (it could not be saved again).
	 *
	 * @return string
	 */
	public function get_flow_editor_json() {
		$json    = $this->get_flow_json();
		$decoded = json_decode( $json, true, self::JSON_DEPTH );
		if ( ! is_array( $decoded ) ) {
			// Edited outside the plugin: shown as it is so it can be fixed.
			return $json;
		}

		$pretty = self::encode_flow( $decoded, true );
		return ( false === $pretty || strlen( $pretty ) > self::MAX_JSON_BYTES ) ? $json : $pretty;
	}

	/**
	 * Returns the flow as a validated PHP array, ready for the frontend.
	 *
	 * @return array
	 */
	public function get_flow_array() {
		$decoded = json_decode( $this->get_flow_json(), true, self::JSON_DEPTH );
		$flow    = is_array( $decoded ) ? $this->validate_flow_structure( $decoded ) : array();

		if ( empty( $flow['steps'] ) ) {
			// Stored value unusable (edited outside the plugin): fall back to the sample flow.
			$flow = $this->validate_flow_structure( self::get_default_flow() );
		}
		return $flow;
	}

	/**
	 * Allowed positions.
	 *
	 * @return string[]
	 */
	public static function get_positions() {
		return self::$positions;
	}

	/**
	 * Color setting keys.
	 *
	 * @return string[]
	 */
	public static function get_color_keys() {
		return self::$color_keys;
	}

	/**
	 * Numeric settings and their allowed range: key => array( min, max ).
	 *
	 * @return array
	 */
	public static function get_number_ranges() {
		return array(
			'offset_x'      => array( 0, self::MAX_OFFSET ),
			'offset_y'      => array( 0, self::MAX_OFFSET ),
			'launcher_size' => array( 40, 120 ),
			'corner_radius' => array( 0, 40 ),
			'font_size'     => array( 11, 24 ),
			'panel_width'   => array( 280, 600 ),
			'panel_height'  => array( 360, 800 ),
		);
	}

	/**
	 * Protocols allowed in flow links.
	 *
	 * @return string[]
	 */
	public static function get_allowed_protocols() {
		return array( 'http', 'https', 'mailto', 'tel' );
	}

	/* --------------------------------------------------------------------- */
	/* Defaults                                                              */
	/* --------------------------------------------------------------------- */

	/**
	 * Default settings. Must not be called before `init` (translated strings).
	 *
	 * @return array
	 */
	public static function get_default_settings() {
		return array(
			// General.
			'enabled'        => 1,
			'panel_title'    => __( 'Virtual assistant', 'myndaris-no-ai-chatbot' ),
			'welcome'        => __( 'Hi, I am your assistant. Choose an option to get started.', 'myndaris-no-ai-chatbot' ),
			'avatar_name'    => self::default_assistant_name(),
			'position'       => 'bottom-right',
			'offset_x'       => 20,
			'offset_y'       => 20,
			'launcher_size'  => 60,

			// Design.
			'header_bg'      => '#1f2937',
			'header_text'    => '#ffffff',
			'panel_bg'       => '#ffffff',
			'bot_bubble_bg'  => '#f3f4f6',
			'bot_bubble_txt' => '#111827',
			'opt_bg'         => '#1f2937',
			'opt_txt'        => '#ffffff',
			'opt_hover_bg'   => '#374151',
			'launcher_bg'    => '#1f2937',
			'launcher_icon'  => '#ffffff',
			'corner_radius'  => 16,
			'font_size'      => 15,
			'panel_width'    => 360,
			'panel_height'   => 520,

			// Optional credit link (WordPress.org guideline 10: off by default).
			'credit_link'    => 0,
		);
	}

	/**
	 * Default name shown under the panel title: the site name.
	 *
	 * @return string
	 */
	private static function default_assistant_name() {
		$name = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		return self::truncate( self::clean_text( $name ), self::MAX_NAME_LEN );
	}

	/**
	 * Sample flow used on activation (and as a fallback). It shows branching,
	 * answer buttons and a final link. Must not be called before `init`.
	 *
	 * @return array
	 */
	public static function get_default_flow() {
		$contact_label = __( 'I want to contact you', 'myndaris-no-ai-chatbot' );

		return array(
			'version' => 1,
			'start'   => 'start',
			'steps'   => array(
				'start'    => array(
					'message' => __( 'Welcome! What can we help you with?', 'myndaris-no-ai-chatbot' ),
					'options' => array(
						array(
							'label' => __( 'Information about our services', 'myndaris-no-ai-chatbot' ),
							'next'  => 'services',
						),
						array(
							'label' => __( 'How does this chat work?', 'myndaris-no-ai-chatbot' ),
							'next'  => 'how',
						),
						array(
							'label' => $contact_label,
							'next'  => 'contact',
						),
					),
				),
				'services' => array(
					'message' => __( 'We will be glad to tell you about our services. Contact us and we will answer your questions.', 'myndaris-no-ai-chatbot' ),
					'options' => array(
						array(
							'label' => $contact_label,
							'next'  => 'contact',
						),
					),
				),
				'how'      => array(
					'message' => __( 'Just choose one of the options. Use "Back" to return to the previous step or "Restart" to start again.', 'myndaris-no-ai-chatbot' ),
					'options' => array(
						array(
							'label' => __( 'Back to the main menu', 'myndaris-no-ai-chatbot' ),
							'next'  => 'start',
						),
					),
				),
				'contact'  => array(
					'message' => __( 'We will be happy to help you. You will find all our contact details on our website.', 'myndaris-no-ai-chatbot' ),
					'options' => array(),
					'link'    => array(
						'label' => __( 'Go to the homepage', 'myndaris-no-ai-chatbot' ),
						'url'   => home_url( '/' ),
					),
				),
			),
		);
	}

	/**
	 * Sample flow as JSON.
	 *
	 * @param bool $pretty Indent the JSON.
	 * @return string
	 */
	public static function get_default_flow_json( $pretty = false ) {
		$json = self::encode_flow( self::get_default_flow(), $pretty );
		return false === $json ? '' : $json;
	}

	/**
	 * Encodes a flow as JSON ("steps" is always a JSON object).
	 *
	 * The database keeps the compact version, which is about three times smaller
	 * and is read on every page view; the editor shows the indented one.
	 *
	 * @param array $flow   Flow array.
	 * @param bool  $pretty Indent the JSON.
	 * @return string|false
	 */
	public static function encode_flow( $flow, $pretty = false ) {
		if ( isset( $flow['steps'] ) && is_array( $flow['steps'] ) ) {
			$flow['steps'] = (object) $flow['steps'];
		}
		$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
		return wp_json_encode( $flow, $pretty ? $flags | JSON_PRETTY_PRINT : $flags );
	}

	/* --------------------------------------------------------------------- */
	/* Settings sanitization                                                 */
	/* --------------------------------------------------------------------- */

	/**
	 * Sanitizes the settings array.
	 *
	 * @param mixed $input Raw input (already unslashed by options.php).
	 * @return array
	 */
	public function sanitize_settings( $input ) {
		if ( ! is_array( $input ) ) {
			// Never wipe the stored settings because of a malformed request.
			return $this->get_settings();
		}

		$defaults = self::get_default_settings();
		$out      = array();

		// General.
		$out['enabled'] = empty( $input['enabled'] ) ? 0 : 1;

		$out['panel_title'] = self::truncate( self::clean_text( self::scalar( $input, 'panel_title' ) ), self::MAX_TITLE_LEN );
		if ( '' === $out['panel_title'] ) {
			// The title labels the chat dialog for screen readers: it cannot be empty.
			$out['panel_title'] = $defaults['panel_title'];
		}
		$out['avatar_name'] = self::truncate( self::clean_text( self::scalar( $input, 'avatar_name' ) ), self::MAX_NAME_LEN );
		// A line break counts as one character, as it does in the browser.
		$out['welcome'] = self::truncate( self::clean_text( str_replace( "\r\n", "\n", self::scalar( $input, 'welcome' ) ), true ), self::MAX_WELCOME_LEN );

		$position        = sanitize_key( self::scalar( $input, 'position' ) );
		$out['position'] = in_array( $position, self::$positions, true ) ? $position : $defaults['position'];

		foreach ( self::get_number_ranges() as $key => $range ) {
			$out[ $key ] = self::clamp_int( self::scalar( $input, $key ), $range[0], $range[1], $defaults[ $key ] );
		}

		$wrong_color = false;
		foreach ( self::$color_keys as $key ) {
			$raw_color   = trim( self::scalar( $input, $key ) );
			$color       = self::clean_hex( $raw_color, '' );
			$wrong_color = $wrong_color || ( '' === $color && '' !== $raw_color );
			$out[ $key ] = '' !== $color ? $color : $defaults[ $key ];
		}
		if ( $wrong_color ) {
			add_settings_error(
				MYNDARIS_CHATBOT_OPTION,
				'myndaris_chatbot_color',
				__( 'The settings were saved, but one or more colors were not valid codes (a valid one is, for example, #1f2937). Those colors are the default ones again.', 'myndaris-no-ai-chatbot' ),
				'warning'
			);
		}

		// Opt-in credit link: 0 unless the checkbox was ticked.
		$out['credit_link'] = empty( $input['credit_link'] ) ? 0 : 1;

		return $out;
	}

	/**
	 * Reads a scalar value from an input array as a string.
	 *
	 * @param array  $input Input array.
	 * @param string $key   Key.
	 * @return string
	 */
	private static function scalar( $input, $key ) {
		if ( ! isset( $input[ $key ] ) || ! is_scalar( $input[ $key ] ) ) {
			return '';
		}
		return (string) $input[ $key ];
	}

	/**
	 * Cleans a text with sanitize_text_field() or sanitize_textarea_field(), but keeps its percent signs: those
	 * functions delete "%" and the two characters after it when they look like a code, as in "%50 off".
	 *
	 * @param string $value     Unslashed text.
	 * @param bool   $multiline Whether to keep the line breaks.
	 * @return string
	 */
	private static function clean_text( $value, $multiline = false ) {
		$value = str_replace( '%', "\x1A", (string) $value );
		$value = $multiline ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );

		return str_replace( "\x1A", '%', $value );
	}

	/**
	 * Validates a hex color, with or without the "#"; falls back to the given default.
	 *
	 * @param string $value    Value.
	 * @param string $fallback Default color.
	 * @return string
	 */
	public static function clean_hex( $value, $fallback ) {
		$hex = sanitize_hex_color( maybe_hash_hex_color( trim( (string) $value ) ) );
		return empty( $hex ) ? $fallback : $hex;
	}

	/**
	 * Returns an integer clamped to a range (fallback if not numeric).
	 *
	 * @param mixed $value    Value.
	 * @param int   $min      Minimum.
	 * @param int   $max      Maximum.
	 * @param int   $fallback Value used when the input is not a number.
	 * @return int
	 */
	public static function clamp_int( $value, $min, $max, $fallback ) {
		if ( ! is_numeric( $value ) ) {
			return (int) $fallback;
		}
		$value = (int) round( (float) $value );
		return max( (int) $min, min( (int) $max, $value ) );
	}

	/**
	 * Multibyte-safe truncation by characters.
	 *
	 * @param string $value Value.
	 * @param int    $max   Maximum number of characters.
	 * @return string
	 */
	private static function truncate( $value, $max ) {
		$value = (string) $value;
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, $max, 'UTF-8' );
		}
		return substr( $value, 0, $max );
	}

	/* --------------------------------------------------------------------- */
	/* Flow (JSON) sanitization                                              */
	/* --------------------------------------------------------------------- */

	/**
	 * Sanitizes the flow JSON posted from the settings page.
	 *
	 * If the JSON is not usable, the previous flow is kept and an error is shown.
	 *
	 * @param mixed $input Raw JSON (already unslashed by options.php).
	 * @return string Sanitized JSON.
	 */
	public function sanitize_flow( $input ) {
		$previous = $this->get_flow_json();

		if ( ! is_string( $input ) ) {
			$this->flow_notice( __( 'The flow received is not valid. The previous version was kept.', 'myndaris-no-ai-chatbot' ) );
			return $previous;
		}

		// Text areas send CRLF line breaks, files may start with a BOM and AI
		// assistants often wrap the JSON in a ``` code block.
		$input = str_replace( array( "\r", "\xEF\xBB\xBF" ), '', $input );
		$input = trim( (string) preg_replace( '/^\s*```\w*|```\s*$/', '', $input ) );

		if ( strlen( $input ) > self::MAX_JSON_BYTES ) {
			$this->flow_notice( __( 'The flow is too large. The previous version was kept.', 'myndaris-no-ai-chatbot' ) );
			return $previous;
		}

		if ( '' === $input ) {
			$this->flow_notice( __( 'The flow was empty. The previous version was kept.', 'myndaris-no-ai-chatbot' ) );
			return $previous;
		}

		$decoded = json_decode( $input, true, self::JSON_DEPTH );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
			$this->flow_notice( __( 'The flow JSON is not valid. The previous version was kept.', 'myndaris-no-ai-chatbot' ) );
			return $previous;
		}

		$clean = $this->validate_flow_structure( $decoded );

		if ( empty( $clean['steps'] ) ) {
			$this->flow_notice( __( 'The flow does not contain any valid step. The previous version was kept.', 'myndaris-no-ai-chatbot' ) );
			return $previous;
		}

		$encoded = self::encode_flow( $clean );
		if ( false === $encoded ) {
			return $previous;
		}

		if ( $this->discarded > 0 ) {
			$this->flow_notice(
				sprintf(
					/* translators: %d: number of flow items that were discarded or shortened. */
					_n(
						'The flow was saved, but %d item was discarded or shortened because it is not valid or exceeds the limits (for example, an option without text or destination step, a link with a URL that is not allowed or a text that is too long).',
						'The flow was saved, but %d items were discarded or shortened because they are not valid or exceed the limits (for example, options without text or destination step, links with a URL that is not allowed or texts that are too long).',
						$this->discarded,
						'myndaris-no-ai-chatbot'
					),
					$this->discarded
				),
				'warning'
			);
		}

		return $encoded;
	}

	/**
	 * Validates and rebuilds the flow structure applying every limit.
	 *
	 * Builds a clean tree: only valid steps and options, existing references
	 * and URLs with allowed protocols. Every item that is left out or shortened
	 * is counted in $this->discarded.
	 *
	 * @param mixed $decoded Decoded flow (associative array).
	 * @return array Sanitized flow.
	 */
	public function validate_flow_structure( $decoded ) {
		$this->discarded = 0;

		$result = array(
			'version' => 1,
			'start'   => '',
			'steps'   => array(),
		);

		if ( ! is_array( $decoded ) || empty( $decoded['steps'] ) || ! is_array( $decoded['steps'] ) ) {
			return $result;
		}

		// First pass: validate the IDs and build the nodes without resolving "next".
		$valid_steps = array();

		foreach ( $decoded['steps'] as $raw_id => $raw_step ) {
			if ( count( $valid_steps ) >= self::MAX_STEPS ) {
				++$this->discarded;
				continue;
			}

			$id = self::sanitize_step_id( $raw_id );
			if ( '' === $id || isset( $valid_steps[ $id ] ) || ! is_array( $raw_step ) ) {
				++$this->discarded;
				continue;
			}

			$faulty = false;
			$node   = array(
				'message' => self::clean_flow_text( $raw_step, 'message', self::MAX_MESSAGE_LEN, true, $faulty ),
				'options' => array(),
			);
			$this->discarded += (int) $faulty;

			// Optional final link (call to action).
			if ( ! empty( $raw_step['link'] ) ) {
				$faulty = false;
				$link   = self::sanitize_link( $raw_step['link'], $faulty );
				if ( null !== $link ) {
					$node['link'] = $link;
				}
				$this->discarded += (int) $faulty;
			}

			$valid_steps[ $id ] = array(
				'node' => $node,
				'raw'  => $raw_step,
			);
		}

		if ( empty( $valid_steps ) ) {
			return $result;
		}

		// Second pass: resolve the options, dropping the ones that point nowhere.
		foreach ( $valid_steps as $id => $bundle ) {
			$node = $bundle['node'];
			$raw  = $bundle['raw'];

			$options = empty( $raw['options'] ) ? array() : $raw['options'];
			if ( ! is_array( $options ) ) {
				++$this->discarded;
				$options = array();
			}

			foreach ( $options as $opt ) {
				if ( count( $node['options'] ) >= self::MAX_OPTIONS || ! is_array( $opt ) ) {
					++$this->discarded;
					continue;
				}

				$faulty = false;
				$label  = self::clean_flow_text( $opt, 'label', self::MAX_LABEL_LEN, false, $faulty );
				$next   = isset( $opt['next'] ) ? self::sanitize_step_id( $opt['next'] ) : '';

				// An option is only valid with a label and an existing destination.
				if ( '' !== $label && '' !== $next && isset( $valid_steps[ $next ] ) ) {
					$node['options'][] = array(
						'label' => $label,
						'next'  => $next,
					);
				} else {
					$faulty = true;
				}
				$this->discarded += (int) $faulty;
			}

			$result['steps'][ $id ] = $node;
		}

		// "start" must point to an existing step; otherwise the first one is used.
		$start = isset( $decoded['start'] ) ? self::sanitize_step_id( $decoded['start'] ) : '';
		if ( '' === $start || ! isset( $result['steps'][ $start ] ) ) {
			$this->discarded += (int) ! empty( $decoded['start'] );

			$keys  = array_keys( $result['steps'] );
			$start = isset( $keys[0] ) ? (string) $keys[0] : '';
		}
		$result['start'] = $start;

		return $result;
	}

	/**
	 * Sanitizes a flow text (plain text only, length-limited).
	 *
	 * @param array  $raw       Raw step, option or link.
	 * @param string $key       Key of the text.
	 * @param int    $max       Maximum number of characters.
	 * @param bool   $multiline Keep line breaks.
	 * @param bool   $faulty    Set to true when the value is not a text or it is too long.
	 * @return string
	 */
	private static function clean_flow_text( $raw, $key, $max, $multiline, &$faulty ) {
		$value = isset( $raw[ $key ] ) ? $raw[ $key ] : '';
		if ( ! is_scalar( $value ) ) {
			$faulty = true;
			return '';
		}

		// A line break counts as one character, as it does in the browser.
		$text  = self::clean_text( str_replace( "\r\n", "\n", (string) $value ), $multiline );
		$short = self::truncate( $text, $max );
		if ( $short !== $text ) {
			$faulty = true;
		}
		return $short;
	}

	/**
	 * Sanitizes a final link. Returns null when it is not usable.
	 *
	 * @param mixed $raw    Raw link (label + url).
	 * @param bool  $faulty Set to true when the link is discarded or its text shortened.
	 * @return array|null
	 */
	private static function sanitize_link( $raw, &$faulty ) {
		if ( is_array( $raw ) && empty( $raw['label'] ) && empty( $raw['url'] ) ) {
			// Added in the builder but never filled in: nothing is lost.
			return null;
		}

		$label = is_array( $raw ) ? self::clean_flow_text( $raw, 'label', self::MAX_LABEL_LEN, false, $faulty ) : '';
		$url   = self::sanitize_link_url( isset( $raw['url'] ) ? $raw['url'] : '' );
		if ( '' === $label || '' === $url ) {
			$faulty = true;
			return null;
		}

		return array(
			'label' => $label,
			'url'   => $url,
		);
	}

	/**
	 * Sanitizes the URL of a link. Returns an empty string when it is not allowed.
	 *
	 * @param mixed $url Raw URL.
	 * @return string
	 */
	private static function sanitize_link_url( $url ) {
		$url = is_string( $url ) ? trim( $url ) : '';
		if ( ! preg_match( '~' . self::LINK_PATTERN . '~i', $url ) ) {
			return '';
		}

		if ( 0 === stripos( $url, 'tel:' ) ) {
			// Phone numbers are often written with spaces.
			$url = (string) preg_replace( '/\s+/', '', $url );
		} elseif ( ! preg_match( '~^(?:https?:|mailto:|[/?#])~i', $url ) ) {
			// Domain name without protocol.
			$url = 'https://' . $url;
		}

		$url = esc_url_raw( $url, self::get_allowed_protocols() );
		return strlen( $url ) > self::MAX_URL_LEN ? '' : $url;
	}

	/**
	 * Sanitizes a step ID: [a-zA-Z0-9_-], up to MAX_ID_LEN characters.
	 *
	 * @param mixed $id Raw ID.
	 * @return string Valid ID or an empty string.
	 */
	public static function sanitize_step_id( $id ) {
		if ( ! is_scalar( $id ) ) {
			return '';
		}
		$id = substr( (string) preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $id ), 0, self::MAX_ID_LEN );

		// "__proto__" is not a normal key in JavaScript: the browser would lose the step.
		return '__proto__' === $id ? '' : $id;
	}

	/**
	 * Registers a flow message for the settings page.
	 *
	 * @param string $message Message.
	 * @param string $type    error|warning.
	 * @return void
	 */
	private function flow_notice( $message, $type = 'error' ) {
		add_settings_error( MYNDARIS_CHATBOT_FLOW_OPTION, 'myndaris_chatbot_flow_' . $type, $message, $type );
	}
}
