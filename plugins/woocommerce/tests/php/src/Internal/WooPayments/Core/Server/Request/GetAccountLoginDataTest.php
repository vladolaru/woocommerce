<?php
/**
 * Class Get_Account_Login_Data_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Core\Server\Request;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\GetAccountLoginData;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\HttpInterface;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * WCPay\Core\Server\Get_Account_Login_Data_Test unit tests.
 */
class GetAccountLoginDataTest extends WooPaymentsUnitTestCase {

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

		// Reset the mode.
		WooPayments::mode()->live();

		$this->mock_api_client              = $this->createMock( ApiClient::class );
		$this->mock_wc_payments_http_client = $this->createMock( HttpInterface::class );
	}

	public function test_get_account_login_data_will_be_sent() {
		$request   = new GetAccountLoginData( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$valid_url = home_url() . '/a-valid-url';
		$request->set_redirect_url( $valid_url );
		$this->assertInstanceOf( GetAccountLoginData::class, $request );
		$params = $request->get_params();

		$this->assertIsArray( $params );
		$this->assertSame( $valid_url, $params['redirect_url'] );
		$this->assertFalse( $params['test_mode'] );
		$this->assertSame( 'accounts/login_links', $request->get_api() );
		$this->assertSame( 'POST', $request->get_method() );
		$this->assertTrue( $request->should_use_user_token() );
	}
	public function test_get_account_will_be_requested_as_test_mode_only_in_test_mode_onboarding() {
		// enable test mode.
		WooPayments::mode()->test();
		$request_test = new GetAccountLoginData( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->assertFalse( $request_test->get_default_params()['test_mode'] );

		// enable live mode.
		WooPayments::mode()->live();
		$request_live = new GetAccountLoginData( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->assertFalse( $request_live->get_default_params()['test_mode'] );

		// enable test mode onboarding.
		WooPayments::mode()->test_mode_onboarding();
		$request_dev = new GetAccountLoginData( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->assertTrue( $request_dev->get_default_params()['test_mode'] );

		// enable dev mode.
		WooPayments::mode()->dev();
		$request_dev = new GetAccountLoginData( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->assertTrue( $request_dev->get_default_params()['test_mode'] );

		// reset the test.
		WooPayments::mode()->live();
	}

	public function test_get_account_login_data_with_invalid_redirect_url_param_will_throw_exception() {
		$request = new GetAccountLoginData( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->expectException( InvalidRequestParameterException::class );
		$request->set_redirect_url( 'http://invalid.url' );
	}
}
