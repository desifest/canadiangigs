<?php
/**
 * Uninstall handler. Removes plugin options and any cached video transients.
 *
 * @package HeyGen_Integration
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'heygen_integration_settings' );

// Best-effort cleanup of cached video lookups created by the shortcode.
global $wpdb;
if ( isset( $wpdb ) ) {
	$wpdb->query(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_heygen\\_video\\_%' OR option_name LIKE '\\_transient\\_timeout\\_heygen\\_video\\_%'"
	);
}
