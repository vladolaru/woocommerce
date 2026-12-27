<?php
/**
 * Class Get_Setup_Intention_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Core\Server\Request;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\GetSetupIntention;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\HttpInterface;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * WCPay\Core\Server\Get_Intention_Test unit tests.
 */
class GetSetupIntentionTest extends WooPaymentsUnitTestCase {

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


	public function test_exception_will_throw_if_payment_setup_intent_is_invalid() {
		$this->expectException( InvalidRequestParameterException::class );
		new GetSetupIntention( $this->mock_api_client, $this->mock_wc_payments_http_client, '1' );
	}
	public function test_get_payment_setup_intent_request_will_be_created() {
		$request = new GetSetupIntention( $this->mock_api_client, $this->mock_wc_payments_http_client, 'seti_1' );
		$this->assertSame( ApiClient::SETUP_INTENTS_API . '/seti_1', $request->get_api() );
	}
}
