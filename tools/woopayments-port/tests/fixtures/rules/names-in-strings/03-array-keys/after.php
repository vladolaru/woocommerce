<?php
class WC_Payments {
	public function check( $services ) {
		$known = array( 'WC_Payments_Account' => true );
		return array_key_exists( 'WC_Payments_Account', $services );
	}
}
