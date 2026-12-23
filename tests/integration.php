<?php
// Integration test, run inside WordPress: wp eval-file tests/integration.php
// Exercises the real woocommerce_package_rates recording path against MySQL.
global $wpdb;
if ( ! function_exists( 'csgm_table' ) ) {
	echo "FAIL plugin main file not loaded; active plugins: " . wp_json_encode( get_option( 'active_plugins' ) ) . "\n";
	exit( 1 );
}
$fail = 0;
function icheck( $label, $cond ) {
	global $fail;
	echo ( $cond ? 'PASS ' : 'FAIL ' ) . $label . "\n";
	if ( ! $cond ) { $fail++; }
}

$table = csgm_table();
icheck( 'custom table exists', $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table );
$idx = $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $table, 'agg' ) );
icheck( 'unique agg index present', count( $idx ) >= 8 );
icheck( 'cleanup cron scheduled', (bool) wp_next_scheduled( 'csgm_cleanup' ) );

// Force checkout context (WP-CLI is otherwise excluded by design).
add_filter( 'csgm_record_context', '__return_true' );
$package = array(
	'destination'   => array( 'country' => 'US', 'state' => 'TX', 'postcode' => '73301' ),
	'contents_cost' => 40.0,
);
apply_filters( 'woocommerce_package_rates', array(), $package );
$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE postcode_prefix = %s', $table, '733' ) );
icheck( 'gap event recorded', $row && 1 === (int) $row->events );
icheck( 'reason no_zone_match', $row && 'no_zone_match' === $row->reason );
icheck( 'cart value stored', $row && 40.0 === (float) $row->cart_value_sum );

apply_filters( 'woocommerce_package_rates', array(), $package );
$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE postcode_prefix = %s', $table, '733' ) );
icheck( 'duplicate key accumulates events=2', $row && 2 === (int) $row->events );
icheck( 'duplicate key accumulates value=80', $row && 80.0 === (float) $row->cart_value_sum );

// A package WITH a real rate must not record.
$rate = new WC_Shipping_Rate( 'flat_rate:1', 'Flat', 5.0, array(), 'flat_rate' );
apply_filters( 'woocommerce_package_rates', array( 'flat_rate:1' => $rate ), $package );
$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE postcode_prefix = %s', $table, '733' ) );
icheck( 'shippable package not recorded', $row && 2 === (int) $row->events );

// Report-style aggregate query (same shape as admin rows()).
$sum = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(events),0) FROM %i WHERE day = %s', $table, gmdate( 'Y-m-d' ) ) );
icheck( 'report aggregate SUM(events)=2', 2 === $sum );

echo $fail ? "INTEGRATION FAILURES: $fail\n" : "INTEGRATION ALL PASS\n";
if ( $fail ) { exit( 1 ); }
