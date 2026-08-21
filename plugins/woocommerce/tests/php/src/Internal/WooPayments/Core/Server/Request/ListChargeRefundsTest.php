<?php
/**
 * Class Refund_Charge_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Core\Server\Request;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\ListChargeRefunds;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\HttpInterface;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * WCPay\Core\Server\Request unit tests.
 */
class ListChargeRefundsTest extends WooPaymentsUnitTestCase {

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

	public function test_exception_will_throw_if_charge_id_is_invalid() {
		$request = new ListChargeRefunds( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->expectException( InvalidRequestParameterException::class );
		$request->set_charge( '1' );
	}

	public function test_py_prefix_will_not_throw_exception() {
		$request = new ListChargeRefunds( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_charge( 'py_xyz' );
		$this->addToAssertionCount( 1 ); // We're not asserting anything, just not expecting an exception.
	}
	public function test_exception_will_throw_if_limit_is_invalid() {
		$request = new ListChargeRefunds( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_charge( 'ch_mock' );
		$this->expectException( InvalidRequestParameterException::class );
		$request->set_limit( 0 );
	}

	public function test_exception_will_throw_if_charge_id_is_not_set() {
		$request = new ListChargeRefunds( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->expectException( InvalidRequestParameterException::class );
		$request->get_params();
	}

	public function test_list_charge_refunds_request_class_is_created() {
		$charge  = 'ch_mock';
		$limit   = 50;
		$request = new ListChargeRefunds( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_charge( $charge );
		$request->set_limit( $limit );
		$this->assertSame( ApiClient::REFUNDS_API, $request->get_api() );
		$this->assertSame( 'GET', $request->get_method() );
		$params = $request->get_params();
		$this->assertSame( $limit, $params['limit'] );
		$this->assertSame( $charge, $params['charge'] );
	}
}
