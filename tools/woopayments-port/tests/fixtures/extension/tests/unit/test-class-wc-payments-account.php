<?php
/**
 * Class WC_Payments_Account_Test
 */

/**
 * WC_Payments_Account unit tests.
 */
class WC_Payments_Account_Test extends WCPAY_UnitTestCase {
	/**
	 * The country is there.
	 */
	public function test_country() {
		$account = new WC_Payments_Account( new WC_Logger() );
		$this->assertSame( 'US', $account->country() );
	}
}
