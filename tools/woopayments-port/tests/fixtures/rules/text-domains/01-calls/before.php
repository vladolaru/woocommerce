<?php
/**
 * Class WC_Payments
 */

class WC_Payments {
	public function texts( $count ) {
		wp_set_script_translations( 'WCPAY_DASH_APP', 'woocommerce-payments' );
		wp_set_script_module_translations( 'wcpay/route', 'woocommerce-payments' );
		has_translation( 'Order', 'woocommerce-payments' );
		as_schedule_single_action( time(), 'wcpay_refresh', [], 'woocommerce-payments' );
		esc_html_e( 'Order', 'woocommerce' );
		return [
			__( 'woocommerce-payments', 'woocommerce-payments' ),
			translate_with_gettext_context( 'Order', 'In a list', 'woocommerce-payments' ),
			translate_with_context( 'Order|In a list', 'woocommerce-payments' ),
			_c( 'Order|In a list', 'woocommerce-payments' ),
			_nc( '%d order|In a list', '%d orders|In a list', $count, 'woocommerce-payments' ),
			_nx( '%d payout', '%d payouts', $count, 'In a list', "woocommerce-payments" ),
		];
	}
}
