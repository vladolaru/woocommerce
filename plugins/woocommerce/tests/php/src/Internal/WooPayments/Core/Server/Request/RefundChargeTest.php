<?php
/**
 * Class Refund_Charge_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Core\Server\Request;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\RefundCharge;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\HttpInterface;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * WCPay\Core\Server\Request unit tests.
 */
class RefundChargeTest extends WooPaymentsUnitTestCase {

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

	public function test_exception_will_throw_if_amount_is_invalid() {
		$request = new RefundCharge( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_charge( 'ch_xyz' );
		$this->expectException( InvalidRequestParameterException::class );
		$request->set_amount( 0 );
	}

	public function test_exception_will_throw_if_charge_id_is_not_set() {
		$request = new RefundCharge( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->expectException( InvalidRequestParameterException::class );
		$request->get_params();
	}

	public function test_exception_will_throw_if_charge_id_is_invalid() {
		$this->expectException( InvalidRequestParameterException::class );
		$request = new RefundCharge( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_charge( '1' );
	}

	public function test_py_prefix_will_not_throw_exception() {
		$request = new RefundCharge( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_charge( 'py_xyz' );
		$this->addToAssertionCount( 1 ); // We're not asserting anything, just not expecting an exception.
	}

	public function test_refund_charge_request_class_is_created() {
		$charge  = 'ch_mock';
		$amount  = 100;
		$request = new RefundCharge( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_charge( $charge );
		$request->set_amount( $amount );
		$this->assertSame( ApiClient::REFUNDS_API, $request->get_api() );
		$this->assertSame( 'POST', $request->get_method() );
		$params = $request->get_params();
		$this->assertSame( $amount, $params['amount'] );
		$this->assertSame( $charge, $params['charge'] );
	}

	public function test_full_reason_preserves_existing_metadata() {
		$request = new RefundCharge( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_charge( 'ch_mock' );
		$request->set_source( 'edit_order' );
		$request->set_full_reason( 'Customer changed their mind' );

		$params = $request->get_params();
		$this->assertSame( 'edit_order', $params['metadata']['refund_source'] );
		$this->assertSame( 'Customer changed their mind', $params['metadata']['merchant_refund_reason'] );
	}

	public function test_full_reason_with_stripe_enum_sets_both_reason_and_metadata() {
		$request = new RefundCharge( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_charge( 'ch_mock' );
		$request->set_full_reason( 'duplicate' );

		$params = $request->get_params();
		$this->assertSame( 'duplicate', $params['reason'] );
		$this->assertSame( 'duplicate', $params['metadata']['merchant_refund_reason'] );
	}

	public function test_full_reason_with_free_text_only_sets_metadata() {
		$request = new RefundCharge( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_charge( 'ch_mock' );
		$request->set_full_reason( 'Customer changed their mind' );

		$params = $request->get_params();
		$this->assertNull( $params['reason'] );
		$this->assertSame( 'Customer changed their mind', $params['metadata']['merchant_refund_reason'] );
	}

	public function test_full_reason_preserves_metadata_at_character_limit() {
		$request = new RefundCharge( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_charge( 'ch_mock' );
		$request->set_full_reason( str_repeat( 'a', 500 ) );

		$this->assertSame( str_repeat( 'a', 500 ), $request->get_params()['metadata']['merchant_refund_reason'] );
	}

	public function test_full_reason_truncates_metadata_above_character_limit() {
		$request = new RefundCharge( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_charge( 'ch_mock' );
		$request->set_full_reason( str_repeat( 'a', 501 ) );

		$this->assertSame( str_repeat( 'a', 500 ), $request->get_params()['metadata']['merchant_refund_reason'] );
	}

	public function test_full_reason_truncates_multibyte_metadata_by_character() {
		$request = new RefundCharge( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_charge( 'ch_mock' );
		$request->set_full_reason( str_repeat( 'é', 500 ) . 'x' );

		$this->assertSame( str_repeat( 'é', 500 ), $request->get_params()['metadata']['merchant_refund_reason'] );
	}

	public function test_full_reason_with_empty_reason_sets_nothing() {
		$request = new RefundCharge( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_charge( 'ch_mock' );
		$request->set_full_reason( null );

		$params = $request->get_params();
		$this->assertNull( $params['reason'] );
		$this->assertArrayNotHasKey( 'metadata', $params );
	}

	public function test_set_idempotency_key_sets_the_param(): void {
		$request = new RefundCharge( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_charge( 'ch_test' );
		$request->set_idempotency_key( 'ik_test_42' );

		$this->assertSame( 'ik_test_42', $request->get_params()['idempotency_key'] );
	}
}
