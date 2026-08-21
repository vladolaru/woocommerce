<?php
/**
 * Class WC_REST_Payments_Refunds_Controller_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\RestApi;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\RefundCharge;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\RefundsRestController;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use WP_REST_Request;

/**
 * WC_REST_Payments_Refunds_Controller_Test unit tests.
 */
class RefundsRestControllerTest extends WooPaymentsUnitTestCase {

	/**
	 * Controller under test.
	 *
	 * @var RefundsRestController
	 */
	private $controller;

	/**
	 * @var ApiClient|MockObject
	 */
	private $mock_api_client;

	public function set_up() {
		parent::set_up();

		$this->mock_api_client = $this->createMock( ApiClient::class );

		$this->controller = new RefundsRestController(
			$this->mock_api_client
		);
	}

	public function test_process_refund_without_order_id(): void {

		$request = new WP_REST_Request( 'POST' );
		$request->set_body_params(
			[
				'order_id'  => null,
				'charge_id' => 'ch_test',
				'amount'    => 5000,
				'reason'    => 'duplicate',
			]
		);

		$refund_request = $this->mock_wcpay_request( RefundCharge::class );

		$refund_request->expects( $this->once() )
			->method( 'set_charge' )
			->with( 'ch_test' );
		$refund_request->expects( $this->once() )
			->method( 'set_amount' )
			->with( 5000 );
		$refund_request->expects( $this->once() )
			->method( 'set_full_reason' )
			->with( 'duplicate' );
		$refund_response = [
			'id' => 're_test',
		];
		$refund_request->expects( $this->once() )
			->method( 'format_response' )
			->with()
			->willReturn( $refund_response );

		$response = $this->controller->process_refund( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $refund_response, $response->get_data() );
	}

	public function test_process_refund_without_order_id_or_reason(): void {
		$request = new WP_REST_Request( 'POST' );
		$request->set_body_params(
			[
				'order_id'  => null,
				'charge_id' => 'ch_test',
				'amount'    => 5000,
				'reason'    => null,
			]
		);

		$refund_request = $this->mock_wcpay_request( RefundCharge::class );

		$refund_request->expects( $this->once() )
			->method( 'set_charge' )
			->with( 'ch_test' );
		$refund_request->expects( $this->once() )
			->method( 'set_amount' )
			->with( 5000 );

		// The gating lives in Refund_Charge::set_full_reason(); the controller just delegates.
		$refund_request->expects( $this->once() )
			->method( 'set_full_reason' )
			->with( null );

		$refund_response = [
			'id' => 're_test',
		];
		$refund_request->expects( $this->once() )
			->method( 'format_response' )
			->with()
			->willReturn( $refund_response );

		$response = $this->controller->process_refund( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $refund_response, $response->get_data() );
	}
}
