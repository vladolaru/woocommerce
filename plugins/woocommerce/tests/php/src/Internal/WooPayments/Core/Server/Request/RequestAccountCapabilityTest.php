<?php
/**
 * Class Request_Account_Capability_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Core\Server\Request;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\RequestAccountCapability;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\HttpInterface;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * WCPay\Core\Server\Request\Request_Account_Capability unit tests.
 */
class RequestAccountCapabilityTest extends WooPaymentsUnitTestCase {
	/**
	 * Mock WC_Payments_API_Client.
	 *
	 * @var ApiClient|MockObject
	 */
	private $mock_api_client;

	/**
	 * Mock WC_Payments_Http_Interface.
	 *
	 * @var HttpInterface|MockObject
	 */
	private $mock_wc_payments_http_client;

	public function set_up() {
		parent::set_up();

		$this->mock_api_client              = $this->createMock( ApiClient::class );
		$this->mock_wc_payments_http_client = $this->createMock( HttpInterface::class );
	}

	public function test_request_carries_capability_and_source() {
		$request = new RequestAccountCapability( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_capability_id( 'card_payments' );
		$request->set_requested( true );
		$request->set_source( 'background_request' );

		$params = $request->get_params();

		$this->assertSame( 'card_payments', $params['capability_id'] );
		$this->assertSame( 'true', $params['requested'] );
		$this->assertSame( 'background_request', $params['source'] );
		$this->assertSame( 'accounts/capabilities', $request->get_api() );
		$this->assertSame( 'POST', $request->get_method() );
		$this->assertTrue( $request->should_use_user_token() );
	}

	public function test_request_without_source_omits_it() {
		$request = new RequestAccountCapability( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_capability_id( 'card_payments' );
		$request->set_requested( true );

		$this->assertArrayNotHasKey( 'source', $request->get_params() );
	}
}
