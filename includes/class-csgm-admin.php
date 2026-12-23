<?php
/** Admin report, settings, CSV export. Capability + nonce gated. */
final class CSGM_Admin {
	const CAP = 'manage_woocommerce';
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_csgm_export_csv', array( __CLASS__, 'export_csv' ) );
		add_action( 'admin_post_csgm_save_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_post_csgm_clear', array( __CLASS__, 'clear' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}
	public static function menu() {
		add_submenu_page( 'woocommerce', __( 'Shipping Gaps', 'checkout-shipping-gap-monitor' ), __( 'Shipping Gaps', 'checkout-shipping-gap-monitor' ), self::CAP, 'csgm-shipping-gaps', array( __CLASS__, 'render' ) );
	}
	private static function rows( $days ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			'SELECT country, state, postcode_prefix, reason, zone_id, amount_bucket, currency, SUM(events) AS events, SUM(cart_value_sum) AS cart_value_sum, MIN(day) AS first_day, MAX(day) AS last_day
			 FROM %i WHERE day >= %s GROUP BY country, state, postcode_prefix, reason, zone_id, amount_bucket, currency
			 ORDER BY events DESC, cart_value_sum DESC LIMIT 500',
			csgm_table(), gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS )
		) );
	}
	public static function notice() {
		if ( ! current_user_can( self::CAP ) ) { return; }
		global $wpdb;
		$today = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(events),0) FROM %i WHERE day = %s AND reason != %s', csgm_table(), gmdate( 'Y-m-d' ), 'pickup_only' ) );
		if ( $today > 0 ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( sprintf(
				/* translators: %d: number of events */
				__( 'Shipping gaps: at least %d checkout(s) today found no shipping method. See WooCommerce > Shipping Gaps.', 'checkout-shipping-gap-monitor' ), $today
			) ) . '</p></div>';
		}
	}
	public static function render() {
		if ( ! current_user_can( self::CAP ) ) { wp_die( esc_html__( 'Not allowed.', 'checkout-shipping-gap-monitor' ) ); }
		$days = isset( $_GET['days'] ) ? max( 1, min( 365, (int) $_GET['days'] ) ) : 30; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$rows = self::rows( $days );
		echo '<div class="wrap"><h1>' . esc_html__( 'Checkout Shipping Gaps', 'checkout-shipping-gap-monitor' ) . '</h1>';
		echo '<p>' . esc_html__( 'Real checkout moments where no shipping method was available, aggregated by coarse postcode area. Counts are a lower bound (session caching can hide repeats) and cart value is possible missed checkout opportunity, not lost revenue. No full postcode, name, email or IP is stored.', 'checkout-shipping-gap-monitor' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( 'Country', 'State', 'Postcode area', 'Reason', 'Zone', 'Cart bucket', 'Events (at least)', 'Cart value sum', 'Currency', 'First', 'Last' ) as $h ) {
			echo '<th>' . esc_html( $h ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( ! $rows ) { echo '<tr><td colspan="11">' . esc_html__( 'No shipping gap events recorded in this window.', 'checkout-shipping-gap-monitor' ) . '</td></tr>'; }
		foreach ( (array) $rows as $r ) {
			echo '<tr>';
			foreach ( array( $r->country, $r->state, $r->postcode_prefix, $r->reason, $r->zone_id, $r->amount_bucket, $r->events, $r->cart_value_sum, $r->currency, $r->first_day, $r->last_day ) as $v ) {
				echo '<td>' . esc_html( (string) $v ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:12px">';
		wp_nonce_field( 'csgm_export_csv' );
		echo '<input type="hidden" name="action" value="csgm_export_csv"><input type="hidden" name="days" value="' . esc_attr( $days ) . '">';
		submit_button( __( 'Export CSV', 'checkout-shipping-gap-monitor' ), 'secondary', 'submit', false );
		echo '</form>';
		echo '<h2>' . esc_html__( 'Settings', 'checkout-shipping-gap-monitor' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'csgm_save_settings' );
		echo '<input type="hidden" name="action" value="csgm_save_settings">';
		echo '<p><label><input type="checkbox" name="enabled" value="1" ' . checked( 1, (int) get_option( 'csgm_enabled', 1 ), false ) . '> ' . esc_html__( 'Record shipping gap events', 'checkout-shipping-gap-monitor' ) . '</label></p>';
		echo '<p><label>' . esc_html__( 'Retention days', 'checkout-shipping-gap-monitor' ) . ' <input type="number" name="retention_days" min="1" max="3650" value="' . esc_attr( (int) get_option( 'csgm_retention_days', 90 ) ) . '"></label></p>';
		echo '<p><label>' . esc_html__( 'Ignore countries (comma-separated ISO codes you deliberately do not ship to)', 'checkout-shipping-gap-monitor' ) . ' <input type="text" name="ignore_countries" value="' . esc_attr( (string) get_option( 'csgm_ignore_countries', '' ) ) . '"></label></p>';
		submit_button( __( 'Save', 'checkout-shipping-gap-monitor' ) );
		echo '</form>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'csgm_clear' );
		echo '<input type="hidden" name="action" value="csgm_clear">';
		submit_button( __( 'Clear all recorded events', 'checkout-shipping-gap-monitor' ), 'delete', 'submit', false );
		echo '</form></div>';
	}
	public static function save_settings() {
		if ( ! current_user_can( self::CAP ) || ! check_admin_referer( 'csgm_save_settings' ) ) { wp_die( esc_html__( 'Not allowed.', 'checkout-shipping-gap-monitor' ) ); }
		update_option( 'csgm_enabled', isset( $_POST['enabled'] ) ? 1 : 0 );
		update_option( 'csgm_retention_days', isset( $_POST['retention_days'] ) ? max( 1, min( 3650, (int) $_POST['retention_days'] ) ) : 90 );
		update_option( 'csgm_ignore_countries', isset( $_POST['ignore_countries'] ) ? sanitize_text_field( wp_unslash( $_POST['ignore_countries'] ) ) : '' );
		wp_safe_redirect( admin_url( 'admin.php?page=csgm-shipping-gaps' ) );
		exit;
	}
	public static function clear() {
		if ( ! current_user_can( self::CAP ) || ! check_admin_referer( 'csgm_clear' ) ) { wp_die( esc_html__( 'Not allowed.', 'checkout-shipping-gap-monitor' ) ); }
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', csgm_table() ) );
		wp_safe_redirect( admin_url( 'admin.php?page=csgm-shipping-gaps' ) );
		exit;
	}
	private static function csv_cell( $value ) {
		$v = (string) $value;
		if ( preg_match( '/^[=+\-@\t\r]/', $v ) ) { $v = "'" . $v; }
		return $v;
	}
	public static function export_csv() {
		if ( ! current_user_can( self::CAP ) || ! check_admin_referer( 'csgm_export_csv' ) ) { wp_die( esc_html__( 'Not allowed.', 'checkout-shipping-gap-monitor' ) ); }
		$days = isset( $_POST['days'] ) ? max( 1, min( 365, (int) $_POST['days'] ) ) : 30;
		$rows = self::rows( $days );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=checkout-shipping-gaps.csv' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fputcsv( $out, array( 'country', 'state', 'postcode_prefix', 'reason', 'zone_id', 'amount_bucket', 'events_at_least', 'cart_value_sum', 'currency', 'first_day', 'last_day' ) );
		foreach ( (array) $rows as $r ) {
			fputcsv( $out, array_map( array( __CLASS__, 'csv_cell' ), array( $r->country, $r->state, $r->postcode_prefix, $r->reason, $r->zone_id, $r->amount_bucket, $r->events, $r->cart_value_sum, $r->currency, $r->first_day, $r->last_day ) ) );
		}
		exit;
	}
}
