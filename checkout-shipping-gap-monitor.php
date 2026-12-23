<?php
/**
 * Plugin Name: Checkout Shipping Gap Monitor
 * Description: Records real checkout moments where no shipping method was available, aggregated by coarse postcode area. No full postcode, name, email or IP is stored. Counts are a lower bound, not lost revenue.
 * Version: 0.1.2
 * Text Domain: checkout-shipping-gap-monitor
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * WC requires at least: 8.0
 * WC tested up to: 11.4
 * Requires Plugins: woocommerce
 * License: GPLv2 or later
 */
defined( 'ABSPATH' ) || exit;

/**
 * HPOS compatibility declaration. This plugin never reads or writes orders,
 * order meta or order queries; it only observes shipping rates at checkout
 * and stores aggregates in its own table, so it is unaffected by the order
 * storage mode. The class check keeps older WooCommerce versions (without
 * FeaturesUtil) safe.
 */
add_action( 'before_woocommerce_init', function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );

require_once __DIR__ . '/includes/class-csgm-core.php';
require_once __DIR__ . '/includes/class-csgm-admin.php';
if ( is_admin() ) { CSGM_Admin::init(); }

register_activation_hook( __FILE__, 'csgm_install' );
function csgm_install() {
	global $wpdb;
	$table = csgm_table();
	$wpdb->query( $wpdb->prepare( "CREATE TABLE IF NOT EXISTS %i (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		day DATE NOT NULL,
		country VARCHAR(2) NOT NULL DEFAULT '',
		state VARCHAR(32) NOT NULL DEFAULT '',
		postcode_prefix VARCHAR(16) NOT NULL DEFAULT '',
		reason VARCHAR(32) NOT NULL,
		zone_id BIGINT NOT NULL DEFAULT 0,
		amount_bucket VARCHAR(16) NOT NULL DEFAULT '',
		events INT NOT NULL DEFAULT 0,
		cart_value_sum DECIMAL(14,2) NOT NULL DEFAULT 0,
		currency VARCHAR(8) NOT NULL DEFAULT '',
		PRIMARY KEY (id),
		UNIQUE KEY agg (day, country, state, postcode_prefix, reason, zone_id, amount_bucket, currency)
	) {$wpdb->get_charset_collate()}", $table ) );
	if ( ! wp_next_scheduled( 'csgm_cleanup' ) ) {
		wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'csgm_cleanup' );
	}
	add_option( 'csgm_enabled', 1 );
	add_option( 'csgm_retention_days', 90 );
	add_option( 'csgm_ignore_countries', '' );
}
function csgm_table() { global $wpdb; return $wpdb->prefix . 'csgm_shipping_gaps'; }
register_deactivation_hook( __FILE__, function () { wp_clear_scheduled_hook( 'csgm_cleanup' ); } );

add_action( 'csgm_cleanup', function () {
	global $wpdb;
	$days = min( 3650, max( 1, (int) get_option( 'csgm_retention_days', 90 ) ) );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', csgm_table(), gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS ) ) );
} );

/** Only record in real storefront checkout contexts, never admin/cron/CLI tests. */
function csgm_is_checkout_context() {
	if ( is_admin() && ! wp_doing_ajax() ) { return false; }
	if ( wp_doing_cron() ) { return false; }
	if ( defined( 'WP_CLI' ) && WP_CLI ) { return false; }
	// Store API (Blocks checkout) and classic checkout AJAX both run the
	// same PHP shipping calculation; allow REST store requests + AJAX +
	// checkout page loads.
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
		return false !== strpos( $route, '/wc/store/' );
	}
	return wp_doing_ajax() || ( function_exists( 'is_checkout' ) && is_checkout() ) || ( function_exists( 'is_cart' ) && is_cart() );
}

/**
 * Capture the final rate list the customer actually sees. Priority near
 * PHP_INT_MAX so other plugins' additions/removals are already applied.
 * Session rate caching means repeat refreshes may not re-trigger this:
 * counts are a lower bound ("at least N"), never exact lost orders.
 */
add_filter( 'woocommerce_package_rates', function ( $rates, $package ) {
	if ( ! get_option( 'csgm_enabled', 1 ) ) { return $rates; }
	if ( ! apply_filters( 'csgm_record_context', csgm_is_checkout_context(), $package ) ) { return $rates; }
	$dest = isset( $package['destination'] ) ? $package['destination'] : array();
	$country = isset( $dest['country'] ) ? strtoupper( sanitize_text_field( $dest['country'] ) ) : '';
	$postcode = isset( $dest['postcode'] ) ? sanitize_text_field( $dest['postcode'] ) : '';
	$state = isset( $dest['state'] ) ? sanitize_text_field( $dest['state'] ) : '';
	$contents_cost = isset( $package['contents_cost'] ) ? (float) $package['contents_cost'] : 0.0;
	if ( '' === $country || $contents_cost <= 0 ) { return $rates; }
	// Blocks checkout recalculates mid-typing (state chosen, postcode still
	// empty) and would record a noise row with no area. Require a postcode
	// except for destinations that do not use postcodes.
	$no_postcode_countries = array( 'HK', 'MO', 'QA', 'AE', 'BH', 'KW', 'OM' );
	if ( '' === $postcode && ! in_array( $country, $no_postcode_countries, true ) ) { return $rates; }
	$ignore = array_filter( array_map( 'trim', explode( ',', strtoupper( (string) get_option( 'csgm_ignore_countries', '' ) ) ) ) );
	if ( in_array( $country, $ignore, true ) ) { return $rates; }

	$zone_id = 0; $zone_has_methods = false;
	if ( class_exists( 'WC_Shipping_Zones' ) ) {
		$zone = WC_Shipping_Zones::get_zone_matching_package( $package );
		if ( $zone ) {
			$zone_id = (int) $zone->get_id();
			$zone_has_methods = (bool) $zone->get_shipping_methods( true );
		}
	}
	$shippable = true;
	if ( function_exists( 'WC' ) && WC()->countries ) {
		$allowed = WC()->countries->get_shipping_countries();
		$shippable = isset( $allowed[ $country ] );
	}
	$reason = CSGM_Core::classify( $rates, $zone_id, $zone_has_methods, $shippable );
	if ( null === $reason ) { return $rates; }

	global $wpdb;
	$day = gmdate( 'Y-m-d' );
	$prefix = CSGM_Core::postcode_prefix( $country, $postcode );
	$bucket = CSGM_Core::amount_bucket( $contents_cost );
	$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
	$wpdb->query( $wpdb->prepare(
		'INSERT INTO %i (day, country, state, postcode_prefix, reason, zone_id, amount_bucket, events, cart_value_sum, currency)
		 VALUES (%s,%s,%s,%s,%s,%d,%s,1,%f,%s)
		 ON DUPLICATE KEY UPDATE events = events + 1, cart_value_sum = cart_value_sum + VALUES(cart_value_sum)',
		csgm_table(), $day, $country, $state, $prefix, $reason, $zone_id, $bucket, $contents_cost, $currency
	) );
	return $rates;
}, PHP_INT_MAX - 10, 2 );
