<?php
// HPOS leg: run after enabling custom order tables. wp eval-file tests/hpos.php
global $wpdb;
$fail = 0;
function hcheck( $label, $cond ) {
	global $fail;
	echo ( $cond ? 'PASS ' : 'FAIL ' ) . $label . "\n";
	if ( ! $cond ) { $fail++; }
}
hcheck( 'HPOS option enabled', 'yes' === get_option( 'woocommerce_custom_orders_table_enabled' ) );
if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
	$compat = \Automattic\WooCommerce\Utilities\FeaturesUtil::get_compatible_plugins_for_feature( 'custom_order_tables' );
	$slugs  = array();
	foreach ( array( 'compatible', 'incompatible', 'uncertain' ) as $k ) {
		foreach ( (array) ( isset( $compat[ $k ] ) ? $compat[ $k ] : array() ) as $p ) {
			$slugs[ $k ][] = is_array( $p ) && isset( $p['slug'] ) ? $p['slug'] : (string) $p;
		}
	}
	echo 'HPOS compat: ' . wp_json_encode( $slugs ) . "\n";
	hcheck( 'plugin not incompatible with HPOS', false === strpos( implode( ',', isset( $slugs['incompatible'] ) ? $slugs['incompatible'] : array() ), 'checkout-shipping-gap-monitor' ) );
} else {
	echo "NOT_RUN FeaturesUtil unavailable in this WooCommerce version\n";
}
add_filter( 'csgm_record_context', '__return_true' );
$package = array(
	'destination'   => array( 'country' => 'US', 'state' => 'TX', 'postcode' => '73301' ),
	'contents_cost' => 40.0,
);
apply_filters( 'woocommerce_package_rates', array(), $package );
$events = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT events FROM %i WHERE postcode_prefix = %s', csgm_table(), '733' ) );
hcheck( 'recording still works under HPOS (events=3)', 3 === $events );
echo $fail ? "HPOS FAILURES: $fail\n" : "HPOS ALL PASS\n";
if ( $fail ) { exit( 1 ); }
