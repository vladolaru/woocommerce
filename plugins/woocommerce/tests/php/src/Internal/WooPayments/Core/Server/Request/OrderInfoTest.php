<?php
/**
 * Class Trait_Order_Info_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Core\Server\Request;

use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\OrderInfo;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\OrderHelper;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use WC_Subscription;
use WC_Subscriptions;

/**
 * WCPay\Core\Server\Order_Info unit tests.
 */
class OrderInfoTest extends WooPaymentsUnitTestCase {
	use OrderInfo;

	public function test_build_order_info() {
		$mock_order     = OrderHelper::create_order();
		$mock_order_id  = $mock_order->get_id();
		$edit_order_url = "http://example.org/wp-admin/post.php?post=$mock_order_id&action=edit";

		$expected = [
			'number'        => $mock_order_id,
			'url'           => $edit_order_url,
			'customer_url'  => null,
			'subscriptions' => [],
		];

		$result = $this->build_order_info( $mock_order );

		$this->assertEquals( $expected, $result );
	}

	public function test_build_order_info_with_subscriptions() {
		$mock_order     = OrderHelper::create_order();
		$mock_order_id  = $mock_order->get_id();
		$edit_order_url = "http://example.org/wp-admin/post.php?post=$mock_order_id&action=edit";

		$expected = [
			'number'        => $mock_order_id,
			'url'           => $edit_order_url,
			'customer_url'  => null,
			'subscriptions' => [
				[
					'number' => $mock_order_id,
					'url'    => $edit_order_url,
				],
			],
		];

		$mock_subscription = new WC_Subscription();
		$mock_subscription->set_parent( $mock_order );

		WC_Subscriptions::set_wcs_get_subscriptions_for_order(
			function ( $_unused_parent_order ) use ( $mock_subscription ) {
				return [ $mock_subscription ];
			}
		);

		$result = $this->build_order_info( $mock_order );

		$this->assertEquals( $expected, $result );
	}
}
