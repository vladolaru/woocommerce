<?php
/**
 * Class WCPay_Multi_Currency_WooCommerceDeposits_Tests
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\MultiCurrency\Compatibility;

use Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\Compatibility\WooCommerceDeposits;
use Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\MultiCurrency;
use Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\Utils;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\OrderHelper;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\ProductHelper;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use PHPUnit_Framework_MockObject_MockObject;

/**
 * WCPay\MultiCurrency\Compatibility\WooCommerceDeposits unit tests.
 */
class WooCommerceDepositsTest extends WooPaymentsUnitTestCase {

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
	 * WCPay\MultiCurrency\Compatibility\WooCommerceDeposits instance.
	 *
	 * @var \Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\Compatibility\WooCommerceDeposits
	 */
	private $woocommerce_deposits;

	/**
	 * Pre-test setup
	 */
	public function set_up() {
		parent::set_up();

		$this->mock_multi_currency  = $this->createMock( MultiCurrency::class );
		$this->mock_utils           = $this->createMock( Utils::class );
		$this->woocommerce_deposits = new WooCommerceDeposits( $this->mock_multi_currency, $this->mock_utils );
	}

	public function test_should_modify_cart_item_deposit_amounts_when_item_is_a_deposit() {
		$this->mock_multi_currency
			->method( 'get_price' )
			->willReturnCallback(
				function ( $input ) {
					return $input * 2;
				}
			);

		$cart_contents_mock = [
			[
				'is_deposit'     => true,
				'deposit_amount' => 250,
			],
			[
				'is_deposit'     => false,
				'deposit_amount' => 100,
			],
			[
				'item_price' => 150,
			],
		];

		$cart_contents_modified = $this->woocommerce_deposits->modify_cart_item_deposit_amounts( $cart_contents_mock );

		$this->assertEquals( 500, $cart_contents_modified[0]['deposit_amount'] );
		$this->assertEquals( 100, $cart_contents_modified[1]['deposit_amount'] );
		$this->assertEquals( 150, $cart_contents_modified[2]['item_price'] );
		$this->assertFalse( isset( $cart_contents_modified[2]['deposit_amount'] ) );
	}

	public function test_should_modify_cart_item_deposit_amount_metas_when_item_is_not_a_plan_type_deposit() {
		$this->mock_multi_currency
			->method( 'get_price' )
			->willReturnCallback(
				function ( $input ) {
					return $input * 2;
				}
			);

		$this->mock_utils->expects( $this->once() )
			->method( 'is_call_in_backtrace' )
			->with( [ 'WC_Deposits_Cart_Manager->deposits_form_output' ] )
			->willReturn( true );

		$amount  = 10.00;
		$product = ProductHelper::create_simple_product();
		$product->add_meta_data( '_wc_deposit_enabled', 'optional' );
		$product->add_meta_data( '_wc_deposit_type', 'plan' );
		$product->save();

		$this->assertEquals( $amount, $this->woocommerce_deposits->modify_cart_item_deposit_amount_meta( $amount, $product ) );

		$product->update_meta_data( '_wc_deposit_type', 'percent' );
		$product->save();

		$this->assertEquals( $amount * 2, $this->woocommerce_deposits->modify_cart_item_deposit_amount_meta( $amount, $product ) );
	}

	public function test_maybe_convert_product_prices_for_deposits() {
		$this->mock_utils->expects( $this->once() )
			->method( 'is_call_in_backtrace' )
			->with( [ 'WC_Cart->calculate_totals' ] )
			->willReturn( true );

		$product = ProductHelper::create_simple_product();
		$product->add_meta_data( '_wc_deposit_enabled', 'optional' );
		$product->add_meta_data( '_wc_deposit_type', 'plan' );
		$product->save();

		$this->assertEquals( false, $this->woocommerce_deposits->maybe_convert_product_prices_for_deposits( true, $product ) );

		$product->update_meta_data( '_wc_deposit_type', 'percent' );
		$product->save();

		$this->assertEquals( true, $this->woocommerce_deposits->maybe_convert_product_prices_for_deposits( true, $product ) );
	}

	public function test_should_modify_order_currency() {
		$original_order = OrderHelper::create_order();
		$original_order->set_currency( 'JPY' );
		$original_order->save();

		$next_order = OrderHelper::create_order();
		$next_order->set_currency( 'USD' );
		$next_order_items = $next_order->get_items();
		foreach ( $next_order_items as $item ) {
			$item->add_meta_data( '_original_order_id', $original_order->get_id() );
			$item->save();
		}

		$this->woocommerce_deposits->modify_order_currency( $next_order->get_id() );

		// Refresh the order.
		$next_order = wc_get_order( $next_order->get_id() );

		$this->assertEquals( 'JPY', $next_order->get_currency() );
	}
}
