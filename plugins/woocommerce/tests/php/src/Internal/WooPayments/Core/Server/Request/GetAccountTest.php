<?php
/**
 * Class Get_Account_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Core\Server\Request;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\GetAccount;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\HttpInterface;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * WCPay\Core\Server\Get_Account_Test unit tests.
 */
class GetAccountTest extends WooPaymentsUnitTestCase {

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

	public function test_get_account_will_be_request_with_correct_method_and_endpoint() {
		$request = new GetAccount( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->assertSame( ApiClient::ACCOUNTS_API, $request->get_api() );
		$this->assertSame( 'GET', $request->get_method() );
	}

	public function test_set_woocommerce_store_id() {
		$request  = new GetAccount( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$store_id = 'test-store-uuid-1234';

		$request->set_woocommerce_store_id( $store_id );

		$params = $request->get_params();
		$this->assertSame( $store_id, $params['woocommerce_store_id'] );
	}

	public function test_set_woocommerce_store_id_empty_string() {
		$request = new GetAccount( $this->mock_api_client, $this->mock_wc_payments_http_client );

		$request->set_woocommerce_store_id( '' );

		$params = $request->get_params();
		$this->assertSame( '', $params['woocommerce_store_id'] );
	}

	public function test_get_account_will_be_requested_as_test_mode_only_in_test_mode_onboarding() {
		// enable test mode.
		WooPayments::mode()->test();
		$request_test = new GetAccount( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->assertFalse( $request_test->get_default_params()['test_mode'] );

		// enable live mode.
		WooPayments::mode()->live();
		$request_live = new GetAccount( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->assertFalse( $request_live->get_default_params()['test_mode'] );

		// enable test mode onboarding.
		WooPayments::mode()->test_mode_onboarding();
		$request_dev = new GetAccount( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->assertTrue( $request_dev->get_default_params()['test_mode'] );

		// enable dev mode.
		WooPayments::mode()->dev();
		$request_dev = new GetAccount( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->assertTrue( $request_dev->get_default_params()['test_mode'] );

		// reset the test.
		WooPayments::mode()->live();
	}
}
