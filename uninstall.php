<?php
/**
 * Uninstall: removes everything the plugin stores (its two options).
 * The plugin creates no tables, transients or post/user meta.
 *
 * Multisite aware: cleans every site of the network.
 *
 * @package MyndarisChatbot
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$myndaris_chatbot_options = array( 'myndaris_chatbot_settings', 'myndaris_chatbot_flow' );

if ( is_multisite() ) {
	$myndaris_chatbot_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $myndaris_chatbot_site_ids as $myndaris_chatbot_site_id ) {
		switch_to_blog( (int) $myndaris_chatbot_site_id );
		foreach ( $myndaris_chatbot_options as $myndaris_chatbot_option ) {
			delete_option( $myndaris_chatbot_option );
		}
		restore_current_blog();
	}
} else {
	foreach ( $myndaris_chatbot_options as $myndaris_chatbot_option ) {
		delete_option( $myndaris_chatbot_option );
	}
}
