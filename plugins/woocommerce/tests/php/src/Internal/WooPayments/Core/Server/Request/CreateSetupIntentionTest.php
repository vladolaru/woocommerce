<?php
/**
 * Class Create_Setup_Intention_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Core\Server\Request;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\CreateSetupIntention;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\HttpInterface;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * WCPay\Core\Server\Create_Setup_Intention_Test unit tests.
 */
class CreateSetupIntentionTest extends WooPaymentsUnitTestCase {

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



	public function test_exception_will_throw_if_customer_id_is_invalid() {
		$request = new CreateSetupIntention( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->expectException( InvalidRequestParameterException::class );
		$request->set_customer( '1' );
	}

	public function test_exception_will_throw_if_customer_id_is_not_set() {
		$request = new CreateSetupIntention( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_payment_method_types( [ 'card' ] );
		$this->expectException( InvalidRequestParameterException::class );
		$request->get_params();
	}
	public function test_exception_will_throw_if_payment_method_types_is_not_set() {
		$request = new CreateSetupIntention( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_customer( 'cus_1' );
		$this->expectException( InvalidRequestParameterException::class );
		$request->get_params();
	}
	public function test_create_intent_request_will_be_created() {
		$customer = 'cus_1';
		$pm       = [ 'card' ];
		$request  = new CreateSetupIntention( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_customer( 'cus_1' );
		$request->set_payment_method_types( [ 'card' ] );
		$this->assertInstanceOf( CreateSetupIntention::class, $request );
		$params = $request->get_params();

		$this->assertIsArray( $params );
		$this->assertArrayHasKey( 'customer', $params );
		$this->assertSame( $customer, $params['customer'] );
		$this->assertArrayHasKey( 'payment_method_types', $params );
		$this->assertSame( $pm, $params['payment_method_types'] );
		$this->assertSame( 'false', $params['confirm'] );
		$this->assertSame( 'POST', $request->get_method() );
		$this->assertSame( ApiClient::SETUP_INTENTS_API, $request->get_api() );
	}
}
