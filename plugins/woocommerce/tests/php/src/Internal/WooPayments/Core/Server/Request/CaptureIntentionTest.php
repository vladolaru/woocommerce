<?php
/**
 * Class Capture_Intention_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Core\Server\Request;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\CaptureIntention;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\HttpInterface;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * WCPay\Core\Server\Capture_Intention_Test unit tests.
 */
class CaptureIntentionTest extends WooPaymentsUnitTestCase {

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
		new CaptureIntention( $this->mock_api_client, $this->mock_wc_payments_http_client, '1' );
	}

	public function test_capture_intent_request_will_be_created() {
		$amount    = 1;
		$intent_id = 'pi_1';

		$request = new CaptureIntention( $this->mock_api_client, $this->mock_wc_payments_http_client, $intent_id );
		$request->set_amount_to_capture( $amount );
		$request->set_level3( [ 'merchant_reference' => 'order-1' ] );
		$params = $request->get_params();

		$this->assertIsArray( $params );
		$this->assertSame( 1, $params['amount_to_capture'] );
		$this->assertSame( 'order-1', $params['level3']['merchant_reference'] );
		$this->assertCount( 1, $params['level3']['line_items'] );
		$line = $params['level3']['line_items'][0];
		$this->assertSame( 'empty-order', $line['product_code'] );
		$this->assertSame( 'The order is empty', $line['product_description'] );
		$this->assertSame( 1, $line['quantity'] );
		$this->assertSame( 0, $line['unit_cost'] );
		$this->assertSame( 0, $line['tax_amount'] );
		$this->assertSame( 0, $line['discount_amount'] );
		$this->assertSame( 'POST', $request->get_method() );
		$this->assertSame( 'intentions/pi_1/capture', $request->get_api() );
	}
}
