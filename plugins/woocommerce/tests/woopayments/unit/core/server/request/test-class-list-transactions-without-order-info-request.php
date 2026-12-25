<?php
/**
 * Class List_Transactions_Without_Order_Info_Test
 *
 * @package WooCommerce\Payments\Tests
 */

use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\ListTransactionsWithoutOrderInfo;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\HttpInterface;

/**
 * WCPay\Core\Server\Request\List_Transactions_Without_Order_Info unit tests.
 */
class List_Transactions_Without_Order_Info_Test extends WCPAY_UnitTestCase {

	public function test_format_response_returns_the_rows_without_local_order_info() {
		$order = WC_Helper_Order::create_order();
		$order->update_meta_data( '_charge_id', 'ch_123' );
		$order->save();
		$rows    = [
			[
				'transaction_id' => 'txn_123',
				'charge_id'      => 'ch_123',
				'order_id'       => $order->get_id(),
			],
		];
		$request = new ListTransactionsWithoutOrderInfo(
			$this->createMock( ApiClient::class ),
			$this->createMock( HttpInterface::class )
		);

		$response = $request->format_response( [ 'data' => $rows ] );

		$this->assertSame( [ 'data' => $rows ], $response->to_array() );
	}

	public function test_request_lists_transactions_through_its_own_hook() {
		$request = new ListTransactionsWithoutOrderInfo(
			$this->createMock( ApiClient::class ),
			$this->createMock( HttpInterface::class )
		);

		$this->assertSame( ApiClient::TRANSACTIONS_API, $request->get_api() );
		$this->assertSame( 'GET', $request->get_method() );
		$this->assertSame( 'wcpay_list_transactions_without_order_info_request', $request->get_hook() );
	}
}
