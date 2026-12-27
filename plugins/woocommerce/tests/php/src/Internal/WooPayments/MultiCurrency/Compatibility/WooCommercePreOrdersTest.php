<?php
/**
 * Class WCPay_Multi_Currency_WooCommercePreOrders_Tests
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\MultiCurrency\Compatibility;

use Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\Compatibility\WooCommercePreOrders;
use Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\MultiCurrency;
use Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\Utils;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use PHPUnit_Framework_MockObject_MockObject;

/**
 * WCPay\MultiCurrency\Compatibility\WooCommercePreOrders unit tests.
 */
class WooCommercePreOrdersTest extends WooPaymentsUnitTestCase {

	/**
	 * Mock WCPay\MultiCurrency\MultiCurrency.
	 *
	 * @var \Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\MultiCurrency|PHPUnit_Framework_MockObject_MockObject
	 */
	private $mock_multi_currency;

	/**
	 * Mock WCPay\MultiCurrency\Utils.
	 *
	 * @var \Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\Utils|PHPUnit_Framework_MockObject_MockObject
	 */
	private $mock_utils;

	/**
	 * WCPay\MultiCurrency\Compatibility\WooCommercePreOrders instance.
	 *
	 * @var \Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\Compatibility\WooCommercePreOrders
	 */
	private $woocommerce_pre_orders;

	/**
	 * Pre-test setup
	 */
	public function set_up() {
		parent::set_up();

		$this->mock_multi_currency    = $this->createMock( MultiCurrency::class );
		$this->mock_utils             = $this->createMock( Utils::class );
		$this->woocommerce_pre_orders = new WooCommercePreOrders( $this->mock_multi_currency, $this->mock_utils );
	}

	public function test_wc_pre_orders_fee() {
		$expected = [ 'amount' => 42.0 ];
		$args     = [ 'amount' => 21.0 ];
		$this->mock_multi_currency
			->expects( $this->once() )
			->method( 'get_price' )
			->with( $args['amount'] )
			->willReturn( 42.0 );
		$this->assertSame( $expected, $this->woocommerce_pre_orders->wc_pre_orders_fee( $args ) );
	}
}
