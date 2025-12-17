<?php
/**
 * Uninstall script for Order API Integration plugin
 *
 * @package Order_API_Integration
 */

// Exit if uninstall not called from WordPress
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Delete plugin options
delete_option( 'oapi_settings' );
delete_option( 'oapi_api_base_url' );
delete_option( 'oapi_api_token' );
delete_option( 'oapi_version' );

// Delete transients
global $wpdb;
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_oapi_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_oapi_' ) . '%'
	)
);

// Clear any scheduled events
wp_clear_scheduled_hook( 'oapi_sync_order_statuses' );

