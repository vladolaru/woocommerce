<?php
/**
 * Class Prepare_Terminal_Payment_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Core\Server\Request;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\PrepareTerminalPayment;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\HttpInterface;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * WCPay\Core\Server\Prepare_Terminal_Payment_Test unit tests.
 */
class PrepareTerminalPaymentRequestTest extends WooPaymentsUnitTestCase {

	/**
	 * Mock WC_Payments_API_Client.
	 *
	 * @var ApiClient|MockObject
	 */
	private $mock_api_client;

	/**
	 * Mock WC_Payments_API_Client.
	 *
	 * @var HttpInterface|MockObject
	 */
	private $mock_wc_payments_http_client;

	/**
	 * Set up the unit tests objects.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->mock_api_client              = $this->createMock( ApiClient::class );
		$this->mock_wc_payments_http_client = $this->createMock( HttpInterface::class );
	}

	public function test_exception_will_throw_if_intent_is_invalid() {
		$this->expectException( InvalidRequestParameterException::class );
		new PrepareTerminalPayment( $this->mock_api_client, $this->mock_wc_payments_http_client, '1' );
	}

	public function test_prepare_terminal_payment_request_will_be_created() {
		$intent_id = 'pi_1';
		$order_id  = 123;

		$request = new PrepareTerminalPayment( $this->mock_api_client, $this->mock_wc_payments_http_client, $intent_id );
		$request->set_order_id( $order_id );

		$this->assertSame( [ 'order_id' => $order_id ], $request->get_params() );
		$this->assertSame( 'POST', $request->get_method() );
		$this->assertSame( ApiClient::INTENTIONS_API . '/' . $intent_id . '/prepare_terminal_payment', $request->get_api() );
	}

	public function test_exception_will_throw_if_order_id_is_missing() {
		$this->expectException( InvalidRequestParameterException::class );

		$request = new PrepareTerminalPayment( $this->mock_api_client, $this->mock_wc_payments_http_client, 'pi_1' );
		$request->get_params();
	}
}
