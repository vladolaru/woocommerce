<?php
/**
 * Class WC_Payments_Account_Test
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments;

use Automattic\WooCommerce\Internal\WooPayments\Account;
use WC_Logger;
use WCPAY_UnitTestCase;

/**
 * WC_Payments_Account unit tests.
 */
class AccountTest extends WCPAY_UnitTestCase {
	/**
	 * The country is there.
	 */
	public function test_country() {
		$account = new Account( new WC_Logger() );
		$this->assertSame( 'US', $account->country() );
	}
}
