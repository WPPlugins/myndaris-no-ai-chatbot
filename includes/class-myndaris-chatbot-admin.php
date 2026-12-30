<?php
/**
 * Admin: menu, assets, settings page and privacy policy text.
 *
 * @package MyndarisChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Myndaris_Chatbot_Admin
 */
class Myndaris_Chatbot_Admin {

	/**
	 * Settings page slug.
	 */
	const PAGE_SLUG = 'myndaris-chatbot';

	/**
	 * "Rate this plugin" URL (WordPress.org reviews).
	 */
	const REVIEW_URL = 'https://wordpress.org/support/plugin/myndaris-chatbot/reviews/#new-post';

	/**
	 * Settings component.
	 *
	 * @var Myndaris_Chatbot_Settings
	 */
	private $settings;

	/**
	 * Hook suffix of the settings page (to enqueue assets only there).
	 *
	 * @var string
	 */
	private $hook_suffix = '';

	/**
	 * Default settings cache for the settings page.
	 *
	 * @var array|null
	 */
	private $defaults = null;

	/**
	 * Constructor.
	 *
	 * @param Myndaris_Chatbot_Settings $settings Settings component.
	 */
	public function __construct( Myndaris_Chatbot_Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registers the admin hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_init', array( $this, 'add_privacy_policy_content' ) );
		add_filter( 'plugin_action_links_' . MYNDARIS_CHATBOT_BASENAME, array( $this, 'action_links' ) );
	}

	/**
	 * Adds the menu page (manage_options).
	 *
	 * @return void
	 */
	public function add_menu() {
		$this->hook_suffix = (string) add_menu_page(
			__( 'Myndaris Chatbot', 'myndaris-no-ai-chatbot' ),
			__( 'Chatbot', 'myndaris-no-ai-chatbot' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' ),
			'dashicons-format-chat',
			58
		);
	}

	/**
	 * Adds a "Settings" link in the plugins list.
	 *
	 * @param array $links Action links.
	 * @return array
	 */
	public function action_links( $links ) {
		$url      = admin_url( 'admin.php?page=' . self::PAGE_SLUG );
		$settings = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'myndaris-no-ai-chatbot' ) . '</a>';
		array_unshift( $links, $settings );
		return $links;
	}

	/**
	 * Suggested privacy policy text (Settings > Privacy > Policy guide).
	 *
	 * @return void
	 */
	public function add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content  = '<p class="privacy-policy-tutorial">' . esc_html__( 'Myndaris Chatbot does not collect, store or send any personal data. The conversation runs entirely in the visitor\'s browser, and the options chosen are not sent to your server or to third parties.', 'myndaris-no-ai-chatbot' ) . '</p>';
		$content .= '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'myndaris-no-ai-chatbot' ) . ' </strong>';
		$content .= esc_html__( 'This website offers a chat assistant that helps you find information by choosing options. It works entirely in your browser: the options you choose are not stored or sent to us or to third parties. It only remembers, in your browser\'s session storage, whether the chat window is open; this value is deleted when you close the browser tab.', 'myndaris-no-ai-chatbot' ) . '</p>';

		wp_add_privacy_policy_content( 'Myndaris Chatbot', wp_kses_post( $content ) );
	}

	/**
	 * Enqueues the admin CSS/JS only on the plugin page.
	 *
	 * @param string $hook Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( '' === $this->hook_suffix || $hook !== $this->hook_suffix ) {
			return;
		}

		wp_enqueue_style( 'wp-color-picker' );

		wp_enqueue_style(
			'myndaris-chatbot-admin',
			MYNDARIS_CHATBOT_URL . 'admin/css/admin.css',
			array( 'wp-color-picker' ),
			MYNDARIS_CHATBOT_VERSION
		);

		wp_enqueue_script(
			'myndaris-chatbot-admin',
			MYNDARIS_CHATBOT_URL . 'admin/js/admin.js',
			array( 'jquery', 'wp-color-picker' ),
			MYNDARIS_CHATBOT_VERSION,
			true
		);

		$data = array(
			'maxSteps'      => Myndaris_Chatbot_Settings::MAX_STEPS,
			'maxOptions'    => Myndaris_Chatbot_Settings::MAX_OPTIONS,
			'maxIdLen'      => Myndaris_Chatbot_Settings::MAX_ID_LEN,
			'maxLabelLen'   => Myndaris_Chatbot_Settings::MAX_LABEL_LEN,
			'maxMessageLen' => Myndaris_Chatbot_Settings::MAX_MESSAGE_LEN,
			'maxUrlLen'     => Myndaris_Chatbot_Settings::MAX_URL_LEN,
			'maxJsonBytes'  => Myndaris_Chatbot_Settings::MAX_JSON_BYTES,
			'linkPattern'   => Myndaris_Chatbot_Settings::LINK_PATTERN,
			'i18n'          => array(
				'invalidJson'     => __( 'The JSON is not valid. Fix the code to sync the visual builder.', 'myndaris-no-ai-chatbot' ),
				'notAFlow'        => __( 'The JSON does not contain any valid step, so it cannot be used as a flow.', 'myndaris-no-ai-chatbot' ),
				/* translators: %d: number of flow items that are not valid or exceed the limits. */
				'skipped'         => __( 'Items that will be discarded or shortened because they are not valid or exceed the limits: %d', 'myndaris-no-ai-chatbot' ),
				'invalidOnSubmit' => __( 'The flow JSON is not valid, so the flow will not be saved (the previous version will be kept). Do you want to save the other settings anyway?', 'myndaris-no-ai-chatbot' ),
				'confirmDelete'   => __( 'Delete this step?', 'myndaris-no-ai-chatbot' ),
				'stepId'          => __( 'Step ID', 'myndaris-no-ai-chatbot' ),
				'idExists'        => __( 'That ID is already used by another step.', 'myndaris-no-ai-chatbot' ),
				'startStep'       => __( 'Start step', 'myndaris-no-ai-chatbot' ),
				'deleteStep'      => __( 'Delete step', 'myndaris-no-ai-chatbot' ),
				'botMessage'      => __( 'Bot message', 'myndaris-no-ai-chatbot' ),
				'options'         => __( 'Options (buttons)', 'myndaris-no-ai-chatbot' ),
				'optionText'      => __( 'Button text', 'myndaris-no-ai-chatbot' ),
				'optionTarget'    => __( 'Destination step', 'myndaris-no-ai-chatbot' ),
				'noTarget'        => __( '(no destination)', 'myndaris-no-ai-chatbot' ),
				'deleteOption'    => __( 'Delete option', 'myndaris-no-ai-chatbot' ),
				'addOption'       => __( 'Add option', 'myndaris-no-ai-chatbot' ),
				'finalLink'       => __( 'Final link (call to action)', 'myndaris-no-ai-chatbot' ),
				'linkText'        => __( 'Link text', 'myndaris-no-ai-chatbot' ),
				'linkUrl'         => __( 'Link URL', 'myndaris-no-ai-chatbot' ),
				'linkUrlHint'     => __( 'https://, mailto:, tel: or /page/', 'myndaris-no-ai-chatbot' ),
				'noSteps'         => __( 'There are no steps yet. Add the first one.', 'myndaris-no-ai-chatbot' ),
				/* translators: %d: number of steps in the flow. */
				'stepCount'       => __( 'Steps: %d', 'myndaris-no-ai-chatbot' ),
				'maxOptions'      => sprintf(
					/* translators: %d: maximum number of options per step. */
					__( 'You can add up to %d options per step.', 'myndaris-no-ai-chatbot' ),
					Myndaris_Chatbot_Settings::MAX_OPTIONS
				),
				'maxSteps'        => sprintf(
					/* translators: %d: maximum number of steps. */
					__( 'You can add up to %d steps.', 'myndaris-no-ai-chatbot' ),
					Myndaris_Chatbot_Settings::MAX_STEPS
				),
				'copied'          => __( 'Copied to the clipboard.', 'myndaris-no-ai-chatbot' ),
				'copyFailed'      => __( 'The text could not be copied automatically. Select it and copy it manually.', 'myndaris-no-ai-chatbot' ),
				'imported'        => __( 'Flow imported. Review it and save the changes.', 'myndaris-no-ai-chatbot' ),
				'fileTooLarge'    => __( 'The file is too large.', 'myndaris-no-ai-chatbot' ),
				'newStepId'       => 'step',
				'exportName'      => 'myndaris-chatbot-flow.json',
			),
		);

		wp_add_inline_script(
			'myndaris-chatbot-admin',
			'var myndarisChatbotAdmin = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
			'before'
		);
	}

	/**
	 * Renders the settings page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'myndaris-no-ai-chatbot' ) );
		}

		$myndaris_chatbot_settings   = $this->settings->get_settings();
		$myndaris_chatbot_flow_json  = $this->settings->get_flow_editor_json();
		$myndaris_chatbot_positions  = array(
			'bottom-right' => __( 'Bottom right', 'myndaris-no-ai-chatbot' ),
			'bottom-left'  => __( 'Bottom left', 'myndaris-no-ai-chatbot' ),
			'top-right'    => __( 'Top right', 'myndaris-no-ai-chatbot' ),
			'top-left'     => __( 'Top left', 'myndaris-no-ai-chatbot' ),
		);
		$myndaris_chatbot_tabs       = array(
			'general' => __( 'General', 'myndaris-no-ai-chatbot' ),
			'design'  => __( 'Appearance', 'myndaris-no-ai-chatbot' ),
			'builder' => __( 'Flow builder', 'myndaris-no-ai-chatbot' ),
			'code'    => __( 'Code / Export-Import', 'myndaris-no-ai-chatbot' ),
		);
		$myndaris_chatbot_active_tab = 'general';

		// Active tab: presentation only, it does not change what is saved.
		if ( isset( $_GET['tab'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$myndaris_chatbot_requested = sanitize_key( wp_unslash( $_GET['tab'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $myndaris_chatbot_tabs[ $myndaris_chatbot_requested ] ) ) {
				$myndaris_chatbot_active_tab = $myndaris_chatbot_requested;
			}
		}

		$myndaris_chatbot_base_url   = admin_url( 'admin.php?page=' . self::PAGE_SLUG );
		$myndaris_chatbot_schema_doc = $this->get_schema_doc();

		require MYNDARIS_CHATBOT_DIR . 'admin/views/settings-page.php';
	}

	/**
	 * Default settings (cached for the settings page).
	 *
	 * @return array
	 */
	private function defaults() {
		if ( null === $this->defaults ) {
			$this->defaults = Myndaris_Chatbot_Settings::get_default_settings();
		}
		return $this->defaults;
	}

	/**
	 * Prints a color field row.
	 *
	 * @param string $key      Setting key.
	 * @param string $label    Label.
	 * @param array  $settings Current settings.
	 * @return void
	 */
	private function color_field( $key, $label, $settings ) {
		$defaults = $this->defaults();
		$field_id = 'mcb-' . $key;
		$value    = isset( $settings[ $key ] ) ? (string) $settings[ $key ] : '';
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $field_id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<input
					type="text"
					id="<?php echo esc_attr( $field_id ); ?>"
					name="<?php echo esc_attr( MYNDARIS_CHATBOT_OPTION . '[' . $key . ']' ); ?>"
					value="<?php echo esc_attr( $value ); ?>"
					class="mcb-color-field"
					data-default-color="<?php echo esc_attr( isset( $defaults[ $key ] ) ? $defaults[ $key ] : '' ); ?>"
				/>
			</td>
		</tr>
		<?php
	}

	/**
	 * Prints a number field row (range taken from the settings class).
	 *
	 * @param string $key      Setting key.
	 * @param string $label    Label.
	 * @param array  $settings Current settings.
	 * @param string $help     Optional help text.
	 * @return void
	 */
	private function number_field( $key, $label, $settings, $help = '' ) {
		$ranges   = Myndaris_Chatbot_Settings::get_number_ranges();
		$range    = isset( $ranges[ $key ] ) ? $ranges[ $key ] : array( 0, 9999 );
		$field_id = 'mcb-' . $key;
		$value    = isset( $settings[ $key ] ) ? (int) $settings[ $key ] : 0;
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $field_id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<input
					type="number"
					id="<?php echo esc_attr( $field_id ); ?>"
					name="<?php echo esc_attr( MYNDARIS_CHATBOT_OPTION . '[' . $key . ']' ); ?>"
					value="<?php echo esc_attr( (string) $value ); ?>"
					min="<?php echo esc_attr( (string) $range[0] ); ?>"
					max="<?php echo esc_attr( (string) $range[1] ); ?>"
					step="1"
					class="small-text"
					<?php if ( '' !== $help ) : ?>
						aria-describedby="<?php echo esc_attr( $field_id . '-help' ); ?>"
					<?php endif; ?>
				/>
				<?php if ( '' !== $help ) : ?>
					<p class="description" id="<?php echo esc_attr( $field_id . '-help' ); ?>"><?php echo esc_html( $help ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Flow schema documentation (plain text, meant to be pasted into an AI).
	 *
	 * @return string
	 */
	private function get_schema_doc() {
		$skeleton = array(
			'version' => 1,
			'start'   => __( '<ID of the first step>', 'myndaris-no-ai-chatbot' ),
			'steps'   => array(
				__( '<step ID>', 'myndaris-no-ai-chatbot' ) => array(
					'message' => __( '<text the bot shows>', 'myndaris-no-ai-chatbot' ),
					'options' => array(
						array(
							'label' => __( '<button text>', 'myndaris-no-ai-chatbot' ),
							'next'  => __( '<ID of another step>', 'myndaris-no-ai-chatbot' ),
						),
					),
					'link'    => array(
						'label' => __( '<link text>', 'myndaris-no-ai-chatbot' ),
						'url'   => 'https://...',
					),
				),
			),
		);

		$lines = array(
			__( 'FLOW SCHEMA (Myndaris Chatbot)', 'myndaris-no-ai-chatbot' ),
			'==============================',
			__( 'The flow is a single JSON object with this shape:', 'myndaris-no-ai-chatbot' ),
			'',
			(string) wp_json_encode( $skeleton, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'',
			__( 'RULES AND LIMITS (the plugin applies them when saving: it discards anything that does not comply and shortens the texts that are too long):', 'myndaris-no-ai-chatbot' ),
			__( '- version: integer, always 1.', 'myndaris-no-ai-chatbot' ),
			__( '- start: ID of an existing step in "steps" (the first message of the conversation).', 'myndaris-no-ai-chatbot' ),
			sprintf(
				/* translators: %d: maximum length of a step ID. */
				__( '- Step IDs: only letters, numbers, hyphens and underscores [a-zA-Z0-9_-], up to %d characters.', 'myndaris-no-ai-chatbot' ),
				Myndaris_Chatbot_Settings::MAX_ID_LEN
			),
			sprintf(
				/* translators: %d: maximum number of steps. */
				__( '- steps: object with up to %d steps.', 'myndaris-no-ai-chatbot' ),
				Myndaris_Chatbot_Settings::MAX_STEPS
			),
			sprintf(
				/* translators: %d: maximum number of characters. */
				__( '- message: plain text, up to %d characters (line breaks are kept).', 'myndaris-no-ai-chatbot' ),
				Myndaris_Chatbot_Settings::MAX_MESSAGE_LEN
			),
			sprintf(
				/* translators: %d: maximum number of options per step. */
				__( '- options: array with up to %d options per step. Each option needs "label" and "next".', 'myndaris-no-ai-chatbot' ),
				Myndaris_Chatbot_Settings::MAX_OPTIONS
			),
			sprintf(
				/* translators: %d: maximum number of characters. */
				__( '- label: plain text, up to %d characters.', 'myndaris-no-ai-chatbot' ),
				Myndaris_Chatbot_Settings::MAX_LABEL_LEN
			),
			__( '- next: ID of an existing step, otherwise the option is discarded. It can point to any step, including previous ones.', 'myndaris-no-ai-chatbot' ),
			__( '- link (optional): button shown at the end of the step. It needs "label" and "url".', 'myndaris-no-ai-chatbot' ),
			__( '- url: http, https, mailto and tel links are allowed, as well as relative URLs such as /contact/. Anything else is discarded.', 'myndaris-no-ai-chatbot' ),
			__( '- HTML is not allowed: every text is displayed as plain text.', 'myndaris-no-ai-chatbot' ),
			__( 'When you write or change a flow, reply only with the complete JSON object, without comments.', 'myndaris-no-ai-chatbot' ),
			'',
			__( 'EXAMPLE:', 'myndaris-no-ai-chatbot' ),
			Myndaris_Chatbot_Settings::get_default_flow_json( true ),
		);

		return implode( "\n", $lines );
	}
}
