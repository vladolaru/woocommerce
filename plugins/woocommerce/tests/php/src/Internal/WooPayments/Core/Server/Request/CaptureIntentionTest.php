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
		$request->set_level3( [ 'level3' => 'level3' ] );
		$params = $request->get_params();

		$this->assertIsArray( $params );
		$this->assertSame( $amount, $params['amount_to_capture'] );
		$this->assertArrayHasKey( 'level3', $params );
		$this->assertSame( 'POST', $request->get_method() );
		$this->assertSame( ApiClient::INTENTIONS_API . '/' . $intent_id . '/capture', $request->get_api() );
	}
}
