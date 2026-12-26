<?php
class WC_Payments {
	public function check( $services ) {
		class_exists( 'WC_Payments_Account' );
		is_callable( 'WC_Payments_Account::country' );
		is_a( $this, "\\WCPay\\Exceptions\\API_Exception" );
		$services['WC_Payments_Account'] = 'See WC_Payments_Account';
	}
}
