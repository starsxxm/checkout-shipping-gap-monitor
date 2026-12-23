<?php
/** Pure helpers: postcode prefixing, reason classification, amount buckets. */
final class CSGM_Core {
	/** Store only a coarse prefix, never a full postcode. */
	public static function postcode_prefix( $country, $postcode ) {
		$pc = strtoupper( trim( (string) $postcode ) );
		if ( '' === $pc ) { return ''; }
		switch ( strtoupper( (string) $country ) ) {
			case 'GB':
				$parts = preg_split( '/\s+/', $pc );
				return $parts[0];
			case 'CA':
				return substr( str_replace( ' ', '', $pc ), 0, 3 );
			case 'US':
				return substr( preg_replace( '/\D/', '', $pc ), 0, 3 );
			default:
				$clean = preg_replace( '/[^A-Z0-9]/', '', $pc );
				return substr( $clean, 0, 3 );
		}
	}

	/**
	 * Classify why no (non-pickup) rate was available.
	 * $zone_id 0 = rest-of-world fallback zone.
	 */
	public static function classify( $rates, $zone_id, $zone_has_methods, $country_shippable ) {
		$non_pickup = array();
		$pickup = false;
		foreach ( (array) $rates as $rate ) {
			$method = is_object( $rate ) && isset( $rate->method_id ) ? (string) $rate->method_id : '';
			if ( 'local_pickup' === $method ) { $pickup = true; } else { $non_pickup[] = $rate; }
		}
		if ( $non_pickup ) { return null; } // shippable: no gap event
		if ( $pickup ) { return 'pickup_only'; }
		if ( ! $country_shippable ) { return 'country_not_shippable'; }
		if ( 0 === (int) $zone_id ) { return 'no_zone_match'; }
		if ( ! $zone_has_methods ) { return 'zone_no_methods'; }
		return 'methods_no_rate';
	}

	public static function amount_bucket( $amount ) {
		$a = (float) $amount;
		if ( $a < 25 ) { return '0-25'; }
		if ( $a < 50 ) { return '25-50'; }
		if ( $a < 100 ) { return '50-100'; }
		if ( $a < 250 ) { return '100-250'; }
		return '250+';
	}
}
