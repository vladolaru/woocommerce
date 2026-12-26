<?php
class WC_Payments {
	public function check( $services ) {
		class_exists( 'Automattic\WooCommerce\Internal\WooPayments\Account' );
		is_callable( 'Automattic\WooCommerce\Internal\WooPayments\Account::country' );
		is_a( $this, "\\Automattic\\WooCommerce\\Internal\\WooPayments\\Exceptions\\ApiException" );
		$services['WC_Payments_Account'] = 'See WC_Payments_Account';
	}
}
