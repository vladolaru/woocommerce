<?php
/**
 * Class WC_Payments_Account_Fees_Test
 */

/**
 * An account with a fee.
 */
class Account_Double extends WC_Payments_Account {
}

/**
 * A helper with no parent can have any property.
 */
class Fees_Log {
	public $cache;
}

/**
 * Unit tests.
 */
class WC_Payments_Account_Fees_Test extends WP_UnitTestCase {
	private $cache_key = 'a';

	public function setUp(): void {
		parent::setUp();
		$this->account = new Account_Double( new WC_Logger() );
		require_once __DIR__ . '/../../includes/wcpay-functions.php';
	}

	public static function setUpBeforeClass(): void {
	}

	public function tearDown(): void {
	}

	public static function tearDownAfterClass(): void {
	}

	protected function data() {
		return $this->createMock( 'Account_Double' );
	}
}
