<?php
/**
 * Plugin core: wires the settings, admin and frontend components.
 *
 * @package MyndarisChatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Myndaris_Chatbot_Core
 */
final class Myndaris_Chatbot_Core {

	/**
	 * Singleton instance.
	 *
	 * @var Myndaris_Chatbot_Core|null
	 */
	private static $instance = null;

	/**
	 * Settings component.
	 *
	 * @var Myndaris_Chatbot_Settings
	 */
	public $settings;

	/**
	 * Admin component (only in wp-admin).
	 *
	 * @var Myndaris_Chatbot_Admin|null
	 */
	public $admin;

	/**
	 * Frontend component (only on the public site).
	 *
	 * @var Myndaris_Chatbot_Frontend|null
	 */
	public $frontend;

	/**
	 * Returns the singleton instance.
	 *
	 * @return Myndaris_Chatbot_Core
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor (use instance()).
	 */
	private function __construct() {}

	/**
	 * Initializes the components. Runs on plugins_loaded: it only registers
	 * hooks, nothing here translates strings.
	 *
	 * @return void
	 */
	public function init() {
		if ( null !== $this->settings ) {
			return;
		}

		$this->settings = new Myndaris_Chatbot_Settings();
		$this->settings->init();

		if ( is_admin() ) {
			$this->admin = new Myndaris_Chatbot_Admin( $this->settings );
			$this->admin->init();
		} else {
			$this->frontend = new Myndaris_Chatbot_Frontend( $this->settings );
			$this->frontend->init();
		}
	}
}
