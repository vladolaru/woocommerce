<?php
/**
 * Class Get_Charge_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Core\Server\Request;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\GetCharge;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\HttpInterface;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * WCPay\Core\Server\Request unit tests.
 */
class GetChargeTest extends WooPaymentsUnitTestCase {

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

	public function test_exception_will_throw_if_charge_id_is_not_set() {
		$this->expectException( InvalidRequestParameterException::class );

		new GetCharge( $this->mock_api_client, $this->mock_wc_payments_http_client, null );
	}

	public function test_exception_will_throw_if_charge_id_is_invalid() {
		$this->expectException( InvalidRequestParameterException::class );
		new GetCharge( $this->mock_api_client, $this->mock_wc_payments_http_client, '1' );
	}

	public function test_py_prefix_will_not_throw_exception() {
		new GetCharge( $this->mock_api_client, $this->mock_wc_payments_http_client, 'py_xyz' );
		$this->addToAssertionCount( 1 ); // We're not asserting anything, just not expecting an exception.
	}

	public function test_charge_request_class_is_created() {
		$request = new GetCharge( $this->mock_api_client, $this->mock_wc_payments_http_client, 'ch_mock' );
		$this->assertSame( ApiClient::CHARGES_API . '/ch_mock', $request->get_api() );
	}
}
