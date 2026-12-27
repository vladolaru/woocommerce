<?php
/**
 * Class WC_Payments
 */

class WC_Payments {
	public function texts( $count ) {
		wp_set_script_translations( 'WCPAY_DASH_APP', 'woocommerce' );
		wp_set_script_module_translations( 'wcpay/route', 'woocommerce' );
		has_translation( 'Order', 'woocommerce' );
		as_schedule_single_action( time(), 'wcpay_refresh', [], 'woocommerce-payments' );
		esc_html_e( 'Order', 'woocommerce' );
		return [
			__( 'woocommerce-payments', 'woocommerce' ),
			translate_with_gettext_context( 'Order', 'In a list', 'woocommerce' ),
			translate_with_context( 'Order|In a list', 'woocommerce' ),
			_c( 'Order|In a list', 'woocommerce' ),
			_nc( '%d order|In a list', '%d orders|In a list', $count, 'woocommerce' ),
			_nx( '%d payout', '%d payouts', $count, 'In a list', 'woocommerce' ),
		];
	}
}
