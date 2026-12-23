<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
global $wpdb;
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'csgm_shipping_gaps' ) );
delete_option( 'csgm_enabled' );
delete_option( 'csgm_retention_days' );
delete_option( 'csgm_ignore_countries' );
wp_clear_scheduled_hook( 'csgm_cleanup' );
