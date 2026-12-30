<?php
/**
 * Plugin Name:       Myndaris No-AI Chatbot
 * Description:       Rule-based chatbot with clickable answer buttons. Build branching flows in a visual builder or as JSON. No AI, no external requests.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Myndaris
 * Author URI:        https://myndaris.com/
 * License:           GPLv3
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       myndaris-no-ai-chatbot
 * Domain Path:       /languages
 *
 * @package MyndarisChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MYNDARIS_CHATBOT_VERSION', '1.0.0' );
define( 'MYNDARIS_CHATBOT_FILE', __FILE__ );
define( 'MYNDARIS_CHATBOT_DIR', plugin_dir_path( __FILE__ ) );
define( 'MYNDARIS_CHATBOT_URL', plugin_dir_url( __FILE__ ) );
define( 'MYNDARIS_CHATBOT_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Option names (settings array and flow JSON).
 */
define( 'MYNDARIS_CHATBOT_OPTION', 'myndaris_chatbot_settings' );
define( 'MYNDARIS_CHATBOT_FLOW_OPTION', 'myndaris_chatbot_flow' );

require_once MYNDARIS_CHATBOT_DIR . 'includes/class-myndaris-chatbot-core.php';
require_once MYNDARIS_CHATBOT_DIR . 'includes/class-myndaris-chatbot-settings.php';
require_once MYNDARIS_CHATBOT_DIR . 'includes/class-myndaris-chatbot-admin.php';
require_once MYNDARIS_CHATBOT_DIR . 'includes/class-myndaris-chatbot-frontend.php';

/**
 * Loads the bundled translations (Spanish is included in /languages).
 *
 * @return void
 */
function myndaris_chatbot_load_textdomain() {
	load_plugin_textdomain( 'myndaris-no-ai-chatbot', false, dirname( MYNDARIS_CHATBOT_BASENAME ) . '/languages' );
}
add_action( 'init', 'myndaris_chatbot_load_textdomain' );

/**
 * Boots the plugin.
 *
 * @return void
 */
function myndaris_chatbot_bootstrap() {
	Myndaris_Chatbot_Core::instance()->init();
}
add_action( 'plugins_loaded', 'myndaris_chatbot_bootstrap' );

/**
 * Activation: stores the default settings and the sample flow without
 * overwriting existing values. Visitors see these texts, so they are saved in
 * the site language even if the administrator uses another one.
 *
 * @return void
 */
function myndaris_chatbot_activate() {
	$switched = switch_to_locale( get_locale() );
	myndaris_chatbot_load_textdomain();

	if ( false === get_option( MYNDARIS_CHATBOT_OPTION, false ) ) {
		add_option( MYNDARIS_CHATBOT_OPTION, Myndaris_Chatbot_Settings::get_default_settings() );
	}
	if ( false === get_option( MYNDARIS_CHATBOT_FLOW_OPTION, false ) ) {
		// Not autoloaded: the flow is only read when the widget is printed.
		add_option( MYNDARIS_CHATBOT_FLOW_OPTION, Myndaris_Chatbot_Settings::get_default_flow_json(), '', false );
	}

	if ( $switched ) {
		restore_previous_locale();
	}
}
register_activation_hook( __FILE__, 'myndaris_chatbot_activate' );
