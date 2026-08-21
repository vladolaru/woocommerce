<?php
/**
 * Class Add_Account_Tos_Agreement_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Core\Server\Request;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\AddAccountTosAgreement;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\HttpInterface;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * WCPay\Core\Server\Get_Intention_Test unit tests.
 */
class AddAccountTosAgreementTest extends WooPaymentsUnitTestCase {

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

	public function test_add_account_tos_agreement_will_be_sent() {
		$request = new AddAccountTosAgreement( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_source( 'test_source' );
		$admin_username = get_user_by( 'id', 1 )->user_login;
		$request->set_user_name( $admin_username );
		$this->assertInstanceOf( AddAccountTosAgreement::class, $request );
		$params = $request->get_params();

		$this->assertIsArray( $params );
		$this->assertSame( 'test_source', $params['source'] );
		$this->assertSame( $admin_username, $params['user_name'] );
		$this->assertSame( 'accounts/tos_agreements', $request->get_api() );
		$this->assertSame( 'POST', $request->get_method() );
		$this->assertTrue( $request->should_use_user_token() );
	}

	public function test_add_account_tos_agreement_with_invalid_user_name_param_will_throw_exception() {
		$request = new AddAccountTosAgreement( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->expectException( InvalidRequestParameterException::class );
		$request->set_user_name( 'invalid.test.username' );
	}
}
