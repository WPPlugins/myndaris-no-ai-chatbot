<?php
/**
 * Frontend: prints the launcher and the panel in the footer, the CSS
 * variables and the (validated) flow for the script.
 * No AJAX or REST endpoints: the conversation runs in the browser.
 *
 * @package MyndarisChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Myndaris_Chatbot_Frontend
 */
class Myndaris_Chatbot_Frontend {

	/**
	 * Script/style handle.
	 */
	const HANDLE = 'myndaris-chatbot-frontend';

	/**
	 * Settings component.
	 *
	 * @var Myndaris_Chatbot_Settings
	 */
	private $settings;

	/**
	 * Whether the widget was already printed (one instance per page).
	 *
	 * @var bool
	 */
	private $rendered = false;

	/**
	 * Chat icon SVG (speech bubble), used in the launcher.
	 *
	 * @var string
	 */
	private $chat_svg = '<svg class="mcb-symbol" viewBox="0 0 32 32" width="26" height="26" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg"><path d="M8 5 h16 a4.5 4.5 0 0 1 4.5 4.5 v9 a4.5 4.5 0 0 1 -4.5 4.5 h-8.5 l-6.5 5.5 v-5.5 h-1 a4.5 4.5 0 0 1 -4.5 -4.5 v-9 a4.5 4.5 0 0 1 4.5 -4.5 z" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/><path d="M10.2 14 h.02 M16 14 h.02 M21.8 14 h.02" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linecap="round"/></svg>';

	/**
	 * Assistant icon SVG (headset), used in the header of the panel.
	 *
	 * @var string
	 */
	private $agent_svg = '<svg class="mcb-symbol" viewBox="0 0 32 32" width="26" height="26" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg"><path d="M5.7 16.5 v-1.5 a10.3 10.3 0 0 1 20.6 0 v1.5" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/><rect x="3.4" y="15.4" width="4.8" height="8.4" rx="2.4" fill="currentColor"/><rect x="23.8" y="15.4" width="4.8" height="8.4" rx="2.4" fill="currentColor"/><path d="M26.2 23.8 a5 5 0 0 1 -5 4.2 h-3.2" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>';

	/**
	 * Close (X) icon SVG.
	 *
	 * @var string
	 */
	private $close_svg = '<svg class="mcb-close-icon" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg"><path d="M6 6 L18 18 M18 6 L6 18" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg>';

	/**
	 * Constructor.
	 *
	 * @param Myndaris_Chatbot_Settings $settings Settings component.
	 */
	public function __construct( Myndaris_Chatbot_Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registers the frontend hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_footer', array( $this, 'render_widget' ), 99 );
	}

	/**
	 * Whether the chatbot is shown on the current page.
	 *
	 * @return bool
	 */
	private function should_display() {
		$s       = $this->settings->get_settings();
		$display = ! empty( $s['enabled'] );

		/**
		 * Filters whether the chatbot is displayed on the current request.
		 *
		 * Example: hide it on the checkout page.
		 * add_filter( 'myndaris_chatbot_display', function ( $display ) {
		 *     return is_page( 'checkout' ) ? false : $display;
		 * } );
		 *
		 * @param bool $display True when the chatbot is enabled in the settings.
		 */
		return (bool) apply_filters( 'myndaris_chatbot_display', $display );
	}

	/**
	 * Enqueues the frontend CSS/JS and passes the validated flow.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		if ( ! $this->should_display() ) {
			return;
		}

		$s = $this->settings->get_settings();

		wp_enqueue_style(
			self::HANDLE,
			MYNDARIS_CHATBOT_URL . 'public/css/myndaris-chatbot.css',
			array(),
			MYNDARIS_CHATBOT_VERSION
		);

		// Colors and sizes from the settings, as CSS variables.
		wp_add_inline_style( self::HANDLE, $this->build_css_vars( $s ) );

		wp_enqueue_script(
			self::HANDLE,
			MYNDARIS_CHATBOT_URL . 'public/js/myndaris-chatbot.js',
			array(),
			MYNDARIS_CHATBOT_VERSION,
			true
		);

		$flow          = $this->settings->get_flow_array();
		$flow['steps'] = (object) $flow['steps'];

		$data = array(
			'flow' => $flow,
			'i18n' => array(
				'open'   => __( 'Open chat', 'myndaris-no-ai-chatbot' ),
				'close'  => __( 'Close chat', 'myndaris-no-ai-chatbot' ),
				'newTab' => __( '(opens in a new tab)', 'myndaris-no-ai-chatbot' ),
			),
		);

		// JSON_HEX_* keeps "</script>", quotes and "&" from breaking the inline script.
		wp_add_inline_script(
			self::HANDLE,
			'window.myndarisChatbotData = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
			'before'
		);
	}

	/**
	 * Builds the CSS variables from the settings (values validated again).
	 *
	 * @param array $s Settings.
	 * @return string
	 */
	private function build_css_vars( $s ) {
		$defaults = Myndaris_Chatbot_Settings::get_default_settings();
		$ranges   = Myndaris_Chatbot_Settings::get_number_ranges();

		$colors = array(
			'--mcb-header-bg'      => 'header_bg',
			'--mcb-header-text'    => 'header_text',
			'--mcb-panel-bg'       => 'panel_bg',
			'--mcb-bot-bubble-bg'  => 'bot_bubble_bg',
			'--mcb-bot-bubble-txt' => 'bot_bubble_txt',
			'--mcb-opt-bg'         => 'opt_bg',
			'--mcb-opt-txt'        => 'opt_txt',
			'--mcb-opt-hover-bg'   => 'opt_hover_bg',
			'--mcb-launcher-bg'    => 'launcher_bg',
			'--mcb-launcher-icon'  => 'launcher_icon',
		);

		$sizes = array(
			'--mcb-radius'        => 'corner_radius',
			'--mcb-font-size'     => 'font_size',
			'--mcb-panel-width'   => 'panel_width',
			'--mcb-panel-height'  => 'panel_height',
			'--mcb-launcher-size' => 'launcher_size',
			'--mcb-offset-x'      => 'offset_x',
			'--mcb-offset-y'      => 'offset_y',
		);

		$css = '.mcb-root{';
		foreach ( $colors as $var => $key ) {
			$css .= $var . ':' . Myndaris_Chatbot_Settings::clean_hex( isset( $s[ $key ] ) ? $s[ $key ] : '', $defaults[ $key ] ) . ';';
		}
		foreach ( $sizes as $var => $key ) {
			$value = Myndaris_Chatbot_Settings::clamp_int( isset( $s[ $key ] ) ? $s[ $key ] : null, $ranges[ $key ][0], $ranges[ $key ][1], $defaults[ $key ] );
			$css  .= $var . ':' . $value . 'px;';
		}
		$css .= '}';

		return $css;
	}

	/**
	 * Prints the widget markup in the footer (only the launcher is visible
	 * until the visitor opens the panel).
	 *
	 * @return void
	 */
	public function render_widget() {
		if ( $this->rendered ) {
			return;
		}
		// Only when the script is on the page (respects the enabled setting and the display filter).
		if ( ! wp_script_is( self::HANDLE, 'enqueued' ) && ! wp_script_is( self::HANDLE, 'done' ) ) {
			return;
		}
		$this->rendered = true;

		$s        = $this->settings->get_settings();
		$position = in_array( $s['position'], Myndaris_Chatbot_Settings::get_positions(), true ) ? $s['position'] : 'bottom-right';
		$credit   = ! empty( $s['credit_link'] );
		$title    = is_string( $s['panel_title'] ) ? trim( $s['panel_title'] ) : '';
		$name     = is_string( $s['avatar_name'] ) ? trim( $s['avatar_name'] ) : '';
		$welcome  = is_string( $s['welcome'] ) ? trim( $s['welcome'] ) : '';

		if ( '' === $title ) {
			// The title labels the dialog for screen readers.
			$defaults = Myndaris_Chatbot_Settings::get_default_settings();
			$title    = $defaults['panel_title'];
		}

		$classes = array( 'mcb-root', 'mcb-pos-' . $position );
		if ( $credit ) {
			$classes[] = 'mcb-has-credit';
		}

		$allowed_svg = $this->allowed_svg_tags();
		?>
		<div id="mcb-root" class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" data-mcb-root>
			<div class="mcb-panel" id="mcb-panel" role="dialog" aria-modal="false" aria-labelledby="mcb-panel-title" hidden>
				<div class="mcb-header">
					<span class="mcb-header-icon" aria-hidden="true"><?php echo wp_kses( $this->agent_svg, $allowed_svg ); ?></span>
					<div class="mcb-header-titles">
						<span class="mcb-header-title" id="mcb-panel-title"><?php echo esc_html( $title ); ?></span>
						<?php if ( '' !== $name ) : ?>
							<span class="mcb-header-name"><?php echo esc_html( $name ); ?></span>
						<?php endif; ?>
					</div>
					<button type="button" class="mcb-header-close" data-mcb-close aria-label="<?php esc_attr_e( 'Close chat', 'myndaris-no-ai-chatbot' ); ?>">
						<?php echo wp_kses( $this->close_svg, $allowed_svg ); ?>
					</button>
				</div>

				<div class="mcb-body" id="mcb-body" role="log" aria-live="polite" aria-relevant="additions text" tabindex="-1">
					<?php if ( '' !== $welcome ) : ?>
						<p class="mcb-welcome"><?php echo esc_html( $welcome ); ?></p>
					<?php endif; ?>
				</div>

				<div class="mcb-controls" id="mcb-controls" hidden>
					<button type="button" class="mcb-control-btn" data-mcb-back hidden><?php esc_html_e( 'Back', 'myndaris-no-ai-chatbot' ); ?></button>
					<button type="button" class="mcb-control-btn" data-mcb-restart hidden><?php esc_html_e( 'Restart', 'myndaris-no-ai-chatbot' ); ?></button>
				</div>
			</div>

			<button
				type="button"
				class="mcb-launcher"
				data-mcb-launcher
				aria-expanded="false"
				aria-controls="mcb-panel"
				aria-label="<?php esc_attr_e( 'Open chat', 'myndaris-no-ai-chatbot' ); ?>"
			>
				<span class="mcb-launcher-open" aria-hidden="true"><?php echo wp_kses( $this->chat_svg, $allowed_svg ); ?></span>
				<span class="mcb-launcher-close" aria-hidden="true" hidden><?php echo wp_kses( $this->close_svg, $allowed_svg ); ?></span>
			</button>

			<?php if ( $credit ) : ?>
				<div class="mcb-powered"><a href="https://myndaris.com/" target="_blank" rel="noopener">powered by myndaris.com</a></div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Allowed SVG tags/attributes for wp_kses().
	 *
	 * @return array
	 */
	private function allowed_svg_tags() {
		return array(
			'svg'  => array(
				'class'       => true,
				'viewbox'     => true,
				'width'       => true,
				'height'      => true,
				'aria-hidden' => true,
				'focusable'   => true,
				'xmlns'       => true,
			),
			'path' => array(
				'd'               => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
			),
			'rect' => array(
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
				'rx'     => true,
				'fill'   => true,
			),
		);
	}
}
