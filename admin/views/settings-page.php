<?php
/**
 * Settings page view (tabs). Included from Myndaris_Chatbot_Admin::render_page().
 *
 * Variables available:
 *
 * @var Myndaris_Chatbot_Admin $this                        Admin component.
 * @var array                  $myndaris_chatbot_settings   Current settings.
 * @var string                 $myndaris_chatbot_flow_json  Flow JSON.
 * @var array                  $myndaris_chatbot_positions  Position => label.
 * @var array                  $myndaris_chatbot_tabs       Tab key => label.
 * @var string                 $myndaris_chatbot_active_tab Active tab.
 * @var string                 $myndaris_chatbot_base_url   Settings page URL.
 * @var string                 $myndaris_chatbot_schema_doc Flow schema documentation.
 *
 * @package MyndarisChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap mcb-wrap">
	<h1>
		<span class="dashicons dashicons-format-chat" aria-hidden="true"></span>
		<?php esc_html_e( 'Myndaris Chatbot', 'myndaris-no-ai-chatbot' ); ?>
	</h1>
	<hr class="wp-header-end">
	<p class="mcb-intro"><?php esc_html_e( 'A 100% option-based chatbot, with no AI. Visitors move forward by clicking the buttons of a tree of steps that you set up.', 'myndaris-no-ai-chatbot' ); ?></p>

	<?php settings_errors(); ?>

	<nav class="nav-tab-wrapper mcb-tabs" aria-label="<?php esc_attr_e( 'Settings sections', 'myndaris-no-ai-chatbot' ); ?>">
		<?php foreach ( $myndaris_chatbot_tabs as $myndaris_chatbot_tab_key => $myndaris_chatbot_tab_label ) : ?>
			<a
				href="<?php echo esc_url( add_query_arg( 'tab', $myndaris_chatbot_tab_key, $myndaris_chatbot_base_url ) ); ?>"
				class="nav-tab mcb-tab-link<?php echo ( $myndaris_chatbot_active_tab === $myndaris_chatbot_tab_key ) ? ' nav-tab-active' : ''; ?>"
				data-mcb-tab="<?php echo esc_attr( $myndaris_chatbot_tab_key ); ?>"
				<?php echo ( $myndaris_chatbot_active_tab === $myndaris_chatbot_tab_key ) ? 'aria-current="page"' : ''; ?>
			><?php echo esc_html( $myndaris_chatbot_tab_label ); ?></a>
		<?php endforeach; ?>
	</nav>

	<form method="post" action="options.php" class="mcb-form">
		<?php
		// Nonce and hidden fields of the Settings API for BOTH options.
		settings_fields( Myndaris_Chatbot_Settings::OPTION_GROUP );
		?>

		<!-- ============ TAB: GENERAL ============ -->
		<div class="mcb-tab-panel" data-mcb-panel="general" <?php echo ( 'general' === $myndaris_chatbot_active_tab ) ? '' : 'hidden'; ?>>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Enable the chatbot', 'myndaris-no-ai-chatbot' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( MYNDARIS_CHATBOT_OPTION . '[enabled]' ); ?>" value="1" <?php checked( ! empty( $myndaris_chatbot_settings['enabled'] ) ); ?> />
							<?php esc_html_e( 'Show the chatbot on the site', 'myndaris-no-ai-chatbot' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="mcb-panel_title"><?php esc_html_e( 'Panel title', 'myndaris-no-ai-chatbot' ); ?></label></th>
					<td>
						<input type="text" id="mcb-panel_title" class="regular-text" name="<?php echo esc_attr( MYNDARIS_CHATBOT_OPTION . '[panel_title]' ); ?>" value="<?php echo esc_attr( $myndaris_chatbot_settings['panel_title'] ); ?>" maxlength="<?php echo esc_attr( (string) Myndaris_Chatbot_Settings::MAX_TITLE_LEN ); ?>" required />
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="mcb-avatar_name"><?php esc_html_e( 'Assistant name', 'myndaris-no-ai-chatbot' ); ?></label></th>
					<td>
						<input type="text" id="mcb-avatar_name" class="regular-text" name="<?php echo esc_attr( MYNDARIS_CHATBOT_OPTION . '[avatar_name]' ); ?>" value="<?php echo esc_attr( $myndaris_chatbot_settings['avatar_name'] ); ?>" maxlength="<?php echo esc_attr( (string) Myndaris_Chatbot_Settings::MAX_NAME_LEN ); ?>" aria-describedby="mcb-avatar_name-help" />
						<p class="description" id="mcb-avatar_name-help"><?php esc_html_e( 'Shown under the title. Leave it empty to hide it.', 'myndaris-no-ai-chatbot' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="mcb-welcome"><?php esc_html_e( 'Welcome message', 'myndaris-no-ai-chatbot' ); ?></label></th>
					<td>
						<textarea id="mcb-welcome" class="large-text" rows="3" maxlength="<?php echo esc_attr( (string) Myndaris_Chatbot_Settings::MAX_WELCOME_LEN ); ?>" name="<?php echo esc_attr( MYNDARIS_CHATBOT_OPTION . '[welcome]' ); ?>" aria-describedby="mcb-welcome-help"><?php echo esc_textarea( wp_specialchars_decode( $myndaris_chatbot_settings['welcome'], ENT_QUOTES ) ); ?></textarea>
						<p class="description" id="mcb-welcome-help"><?php esc_html_e( 'Shown at the top of the conversation. Leave it empty to hide it.', 'myndaris-no-ai-chatbot' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="mcb-position"><?php esc_html_e( 'Position', 'myndaris-no-ai-chatbot' ); ?></label></th>
					<td>
						<select id="mcb-position" name="<?php echo esc_attr( MYNDARIS_CHATBOT_OPTION . '[position]' ); ?>">
							<?php foreach ( $myndaris_chatbot_positions as $myndaris_chatbot_pos => $myndaris_chatbot_pos_label ) : ?>
								<option value="<?php echo esc_attr( $myndaris_chatbot_pos ); ?>" <?php selected( $myndaris_chatbot_settings['position'], $myndaris_chatbot_pos ); ?>><?php echo esc_html( $myndaris_chatbot_pos_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<?php
				$this->number_field( 'offset_x', __( 'Horizontal offset (px)', 'myndaris-no-ai-chatbot' ), $myndaris_chatbot_settings, __( 'Distance between the button and the side of the screen.', 'myndaris-no-ai-chatbot' ) );
				$this->number_field( 'offset_y', __( 'Vertical offset (px)', 'myndaris-no-ai-chatbot' ), $myndaris_chatbot_settings, __( 'Distance between the button and the top or bottom of the screen. At the bottom, if your theme or another plugin already has a bar or a button in that corner, the chat button moves up by itself and sits above it.', 'myndaris-no-ai-chatbot' ) );
				$this->number_field( 'launcher_size', __( 'Launcher size (px)', 'myndaris-no-ai-chatbot' ), $myndaris_chatbot_settings );
				?>
			</table>

			<div class="mcb-support-box">
				<h2><?php esc_html_e( 'Support Myndaris', 'myndaris-no-ai-chatbot' ); ?></h2>
				<p>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( MYNDARIS_CHATBOT_OPTION . '[credit_link]' ); ?>" value="1" <?php checked( ! empty( $myndaris_chatbot_settings['credit_link'] ) ); ?> aria-describedby="mcb-credit_link-help" />
						<?php esc_html_e( 'Show a small "powered by myndaris.com" credit link', 'myndaris-no-ai-chatbot' ); ?>
					</label>
				</p>
				<p class="description" id="mcb-credit_link-help"><?php esc_html_e( 'Optional and off by default. If you enable it, a small link to myndaris.com is shown next to the chat launcher. Thank you for supporting this free plugin!', 'myndaris-no-ai-chatbot' ); ?></p>
				<p>
					<a href="<?php echo esc_url( Myndaris_Chatbot_Admin::REVIEW_URL ); ?>" target="_blank" rel="noopener">
						<?php esc_html_e( 'Rate this plugin', 'myndaris-no-ai-chatbot' ); ?>
						<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'myndaris-no-ai-chatbot' ); ?></span>
						<span aria-hidden="true" class="dashicons dashicons-external"></span>
					</a>
				</p>
			</div>
		</div>

		<!-- ============ TAB: DESIGN ============ -->
		<div class="mcb-tab-panel" data-mcb-panel="design" <?php echo ( 'design' === $myndaris_chatbot_active_tab ) ? '' : 'hidden'; ?>>
			<table class="form-table" role="presentation">
				<?php
				$this->color_field( 'header_bg', __( 'Header background', 'myndaris-no-ai-chatbot' ), $myndaris_chatbot_settings );
				$this->color_field( 'header_text', __( 'Header text', 'myndaris-no-ai-chatbot' ), $myndaris_chatbot_settings );
				$this->color_field( 'panel_bg', __( 'Panel background', 'myndaris-no-ai-chatbot' ), $myndaris_chatbot_settings );
				$this->color_field( 'bot_bubble_bg', __( 'Bot bubble (background)', 'myndaris-no-ai-chatbot' ), $myndaris_chatbot_settings );
				$this->color_field( 'bot_bubble_txt', __( 'Bot bubble (text)', 'myndaris-no-ai-chatbot' ), $myndaris_chatbot_settings );
				$this->color_field( 'opt_bg', __( 'Option button (background)', 'myndaris-no-ai-chatbot' ), $myndaris_chatbot_settings );
				$this->color_field( 'opt_txt', __( 'Option button (text)', 'myndaris-no-ai-chatbot' ), $myndaris_chatbot_settings );
				$this->color_field( 'opt_hover_bg', __( 'Option button (hover)', 'myndaris-no-ai-chatbot' ), $myndaris_chatbot_settings );
				$this->color_field( 'launcher_bg', __( 'Launcher color', 'myndaris-no-ai-chatbot' ), $myndaris_chatbot_settings );
				$this->color_field( 'launcher_icon', __( 'Launcher icon color', 'myndaris-no-ai-chatbot' ), $myndaris_chatbot_settings );
				$this->number_field( 'corner_radius', __( 'Corner radius (px)', 'myndaris-no-ai-chatbot' ), $myndaris_chatbot_settings );
				$this->number_field( 'font_size', __( 'Font size (px)', 'myndaris-no-ai-chatbot' ), $myndaris_chatbot_settings );
				$this->number_field( 'panel_width', __( 'Panel width (px)', 'myndaris-no-ai-chatbot' ), $myndaris_chatbot_settings );
				$this->number_field( 'panel_height', __( 'Panel height (px)', 'myndaris-no-ai-chatbot' ), $myndaris_chatbot_settings );
				?>
			</table>
		</div>

		<!-- ============ TAB: FLOW BUILDER ============ -->
		<div class="mcb-tab-panel" data-mcb-panel="builder" <?php echo ( 'builder' === $myndaris_chatbot_active_tab ) ? '' : 'hidden'; ?>>
			<p class="description">
				<?php esc_html_e( 'Build the conversation step by step: what the chatbot says and the buttons your visitors can press. Your site does not change until you press "Save Changes".', 'myndaris-no-ai-chatbot' ); ?>
			</p>
			<p class="description">
				<?php esc_html_e( 'Options without text or destination step and links without text or with a URL that is not allowed are highlighted, and they are discarded when you save.', 'myndaris-no-ai-chatbot' ); ?>
			</p>

			<div class="mcb-builder-toolbar">
				<button type="button" class="button button-primary" data-mcb-add-step><?php esc_html_e( 'Add step', 'myndaris-no-ai-chatbot' ); ?></button>
				<span class="mcb-builder-status" data-mcb-builder-status role="status" aria-live="polite"></span>
			</div>

			<div class="mcb-builder-list" data-mcb-builder-list>
				<noscript><p><?php esc_html_e( 'The visual builder needs JavaScript. You can still edit the flow in the "Code" tab.', 'myndaris-no-ai-chatbot' ); ?></p></noscript>
			</div>
		</div>

		<!-- ============ TAB: CODE / EXPORT-IMPORT ============ -->
		<div class="mcb-tab-panel" data-mcb-panel="code" <?php echo ( 'code' === $myndaris_chatbot_active_tab ) ? '' : 'hidden'; ?>>
			<p class="description" id="mcb-flow-json-help">
				<?php esc_html_e( 'This text area is the source of truth: its content is sanitized and saved on the server. The visual builder writes here.', 'myndaris-no-ai-chatbot' ); ?>
			</p>

			<label for="mcb-flow-json" class="screen-reader-text"><?php esc_html_e( 'Flow JSON', 'myndaris-no-ai-chatbot' ); ?></label>
			<textarea
				id="mcb-flow-json"
				name="<?php echo esc_attr( MYNDARIS_CHATBOT_FLOW_OPTION ); ?>"
				class="large-text code mcb-flow-area"
				rows="18"
				spellcheck="false"
				aria-describedby="mcb-flow-json-help"
				data-mcb-flow-json
			><?php echo esc_textarea( $myndaris_chatbot_flow_json ); ?></textarea>
			<p class="mcb-json-status" data-mcb-json-status role="status" aria-live="polite"></p>

			<div class="mcb-code-actions">
				<button type="button" class="button" data-mcb-export><?php esc_html_e( 'Export JSON', 'myndaris-no-ai-chatbot' ); ?></button>
				<button type="button" class="button" data-mcb-format><?php esc_html_e( 'Format JSON', 'myndaris-no-ai-chatbot' ); ?></button>
				<label class="button mcb-import-label">
					<?php esc_html_e( 'Import file', 'myndaris-no-ai-chatbot' ); ?>
					<input type="file" accept="application/json,.json" data-mcb-import-file class="mcb-import-input" />
				</label>
			</div>

			<details class="mcb-schema-doc" open>
				<summary><strong><?php esc_html_e( 'Schema documentation (to paste into an AI)', 'myndaris-no-ai-chatbot' ); ?></strong></summary>
				<div class="mcb-schema-body">
					<p><?php esc_html_e( 'You can copy the following block and ask a capable AI to create or modify your flow, then import it or paste it above. The plugin validates it and discards anything invalid without breaking.', 'myndaris-no-ai-chatbot' ); ?></p>
					<p class="mcb-copy-row">
						<button type="button" class="button" data-mcb-copy-doc><?php esc_html_e( 'Copy documentation', 'myndaris-no-ai-chatbot' ); ?></button>
						<span class="mcb-copy-status" data-mcb-copy-status role="status" aria-live="polite"></span>
					</p>
					<pre class="mcb-doc-pre" data-mcb-doc tabindex="0"><?php echo esc_html( $myndaris_chatbot_schema_doc ); ?></pre>
				</div>
			</details>
		</div>

		<?php submit_button(); ?>
	</form>
</div>
