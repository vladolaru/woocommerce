<?php
/**
 * Class WC_Payments_Express_Checkout_Store_API_Extension_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\ExpressCheckout;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\ExpressCheckout\ExpressCheckoutButtonHelper;
use Automattic\WooCommerce\Internal\WooPayments\ExpressCheckout\ExpressCheckoutStoreApiExtension;
use Automattic\WooCommerce\Internal\WooPayments\Gateway;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * Unit tests for the Store API cart extension that surfaces the ECE method
 * list filtered against the cart's currency.
 */
class ExpressCheckoutStoreApiExtensionTest extends WooPaymentsUnitTestCase {

	/**
	 * Mock helper.
	 *
	 * @var ExpressCheckoutButtonHelper|MockObject
	 */
	private $mock_helper;

	/**
	 * Mock gateway.
	 *
	 * @var Gateway|MockObject
	 */
	private $mock_gateway;

	/**
	 * System under test.
	 *
	 * @var ExpressCheckoutStoreApiExtension
	 */
	private $extension;

	public function set_up() {
		parent::set_up();
		$this->mock_helper  = $this->createMock( ExpressCheckoutButtonHelper::class );
		$this->mock_gateway = $this->createMock( Gateway::class );
		$this->extension    = new ExpressCheckoutStoreApiExtension(
			$this->mock_helper,
			$this->mock_gateway
		);
	}

	public function test_extend_cart_data_includes_payment_request_when_enabled() {
		$this->mock_gateway->method( 'is_payment_request_enabled' )->willReturn( true );
		$this->mock_helper->method( 'can_use_amazon_pay' )->willReturn( false );

		$result = $this->extension->extend_cart_data();

		$this->assertSame(
			[
				'express_checkout_methods' => [ 'payment_request' ],
				'setup_future_usage'       => null,
			],
			$result
		);
	}

	public function test_extend_cart_data_includes_amazon_pay_when_can_use() {
		$this->mock_gateway->method( 'is_payment_request_enabled' )->willReturn( false );
		$this->mock_helper->method( 'can_use_amazon_pay' )->willReturn( true );

		$result = $this->extension->extend_cart_data();

		$this->assertSame(
			[
				'express_checkout_methods' => [ 'amazon_pay' ],
				'setup_future_usage'       => null,
			],
			$result
		);
	}

	public function test_extend_cart_data_includes_both_when_both_pass() {
		$this->mock_gateway->method( 'is_payment_request_enabled' )->willReturn( true );
		$this->mock_helper->method( 'can_use_amazon_pay' )->willReturn( true );

		$result = $this->extension->extend_cart_data();

		$this->assertSame(
			[
				'express_checkout_methods' => [ 'payment_request', 'amazon_pay' ],
				'setup_future_usage'       => null,
			],
			$result
		);
	}

	public function test_extend_cart_data_returns_empty_list_when_neither_passes() {
		$this->mock_gateway->method( 'is_payment_request_enabled' )->willReturn( false );
		$this->mock_helper->method( 'can_use_amazon_pay' )->willReturn( false );

		$result = $this->extension->extend_cart_data();

		$this->assertSame(
			[
				'express_checkout_methods' => [],
				'setup_future_usage'       => null,
			],
			$result
		);
	}

	public function test_extend_cart_data_carries_the_setup_future_usage_for_the_cart() {
		$this->mock_gateway->method( 'is_payment_request_enabled' )->willReturn( false );
		$this->mock_helper->method( 'can_use_amazon_pay' )->willReturn( false );
		$this->mock_helper->method( 'get_setup_future_usage' )->willReturn( 'off_session' );

		$result = $this->extension->extend_cart_data();

		$this->assertSame( 'off_session', $result['setup_future_usage'] );
	}

	/**
	 * This endpoint runs with no page context, so the context has to be named — inferring
	 * it would make every cart look plain and mint tokens without `setup_future_usage`.
	 */
	public function test_extend_cart_data_asks_for_the_cart_context_explicitly() {
		$this->mock_gateway->method( 'is_payment_request_enabled' )->willReturn( false );
		$this->mock_helper->method( 'can_use_amazon_pay' )->willReturn( false );
		$this->mock_helper->expects( $this->once() )
			->method( 'get_setup_future_usage' )
			->with( 'cart' )
			->willReturn( null );

		$this->extension->extend_cart_data();
	}

	public function test_extend_cart_schema_describes_the_methods_field() {
		$schema = $this->extension->extend_cart_schema();

		$this->assertArrayHasKey( 'express_checkout_methods', $schema );
		$this->assertSame( 'array', $schema['express_checkout_methods']['type'] );
		$this->assertSame( 'string', $schema['express_checkout_methods']['items']['type'] );
		$this->assertTrue( $schema['express_checkout_methods']['readonly'] );
	}

	public function test_extend_cart_schema_describes_the_setup_future_usage_field() {
		$schema = $this->extension->extend_cart_schema();

		$this->assertArrayHasKey( 'setup_future_usage', $schema );
		$this->assertSame( [ 'string', 'null' ], $schema['setup_future_usage']['type'] );
		$this->assertSame( [ 'off_session', null ], $schema['setup_future_usage']['enum'] );
		$this->assertTrue( $schema['setup_future_usage']['readonly'] );
	}
}
