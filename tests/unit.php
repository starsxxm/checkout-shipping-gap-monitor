<?php
// Pure-logic unit tests for CSGM_Core. Run: php tests/unit.php
error_reporting( E_ALL );
require __DIR__ . '/../includes/class-csgm-core.php';

$fail = 0;
function check( $label, $actual, $expected ) {
	global $fail;
	if ( $actual === $expected ) {
		echo "PASS $label\n";
	} else {
		$fail++;
		echo "FAIL $label: got " . var_export( $actual, true ) . " want " . var_export( $expected, true ) . "\n";
	}
}

check( 'prefix US', CSGM_Core::postcode_prefix( 'US', '73301' ), '733' );
check( 'prefix GB', CSGM_Core::postcode_prefix( 'GB', 'SW1A 1AA' ), 'SW1A' );
check( 'prefix CA', CSGM_Core::postcode_prefix( 'CA', 'K1A 0B1' ), 'K1A' );
check( 'prefix DE', CSGM_Core::postcode_prefix( 'DE', '10115' ), '101' );
check( 'prefix empty', CSGM_Core::postcode_prefix( 'US', '' ), '' );

$pickup = (object) array( 'method_id' => 'local_pickup' );
$flat   = (object) array( 'method_id' => 'flat_rate' );
check( 'classify shippable', CSGM_Core::classify( array( $flat ), 1, true, true ), null );
check( 'classify pickup only', CSGM_Core::classify( array( $pickup ), 1, true, true ), 'pickup_only' );
check( 'classify not shippable', CSGM_Core::classify( array(), 0, false, false ), 'country_not_shippable' );
check( 'classify no zone', CSGM_Core::classify( array(), 0, false, true ), 'no_zone_match' );
check( 'classify zone no methods', CSGM_Core::classify( array(), 3, false, true ), 'zone_no_methods' );
check( 'classify methods no rate', CSGM_Core::classify( array(), 3, true, true ), 'methods_no_rate' );

check( 'bucket 10', CSGM_Core::amount_bucket( 10 ), '0-25' );
check( 'bucket 40', CSGM_Core::amount_bucket( 40 ), '25-50' );
check( 'bucket 300', CSGM_Core::amount_bucket( 300 ), '250+' );

echo $fail ? "UNIT FAILURES: $fail\n" : "UNIT ALL PASS\n";
exit( $fail ? 1 : 0 );
