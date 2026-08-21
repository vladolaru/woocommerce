<?php
/**
 * Class Create_And_Confirm_Intention_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Core\Server\Request;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\ImmutableParameterException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\CreateAndConfirmIntention;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\WooPayCreateAndConfirmIntention;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\HttpInterface;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * WCPay\Core\Server\Create_And_Confirm_Intention_Test unit tests.
 */
class CreateAndConfirmIntentionTest extends WooPaymentsUnitTestCase {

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

	public function test_exception_will_throw_if_amount_is_negative_number() {
		$request = new CreateAndConfirmIntention( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->expectException( InvalidRequestParameterException::class );
		$request->set_amount( -1 );
	}
	public function test_exception_will_throw_if_amount_is_not_set() {
		$request = new CreateAndConfirmIntention( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->expectException( InvalidRequestParameterException::class );
		$request->set_payment_method( 'pm_1' );
		$request->set_customer( 'cus_1' );
		$request->set_metadata( [ 'order_number' => 1 ] );
		$request->set_currency_code( 'usd' );
		$request->get_params();
	}
	public function test_exception_will_throw_if_currency_is_not_set() {
		$request = new CreateAndConfirmIntention( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->expectException( InvalidRequestParameterException::class );
		$request->set_amount( 1 );
		$request->set_customer( 'cus_1' );
		$request->set_metadata( [ 'order_number' => 1 ] );
		$request->set_payment_method( 'pm_1' );
		$request->get_params();
	}

	public function test_request_is_valid_with_payment_method() {
		$request = new CreateAndConfirmIntention( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_amount( 1 );
		$request->set_customer( 'cus_1' );
		$request->set_metadata( [ 'order_number' => 1 ] );
		$request->set_currency_code( 'usd' );
		$request->set_payment_method( 'pm_1' );

		$params = $request->get_params();

		$this->assertIsArray( $params );
		$this->assertArrayHasKey( 'payment_method', $params );
		$this->assertSame( 'pm_1', $params['payment_method'] );
	}

	public function test_confirmation_token_can_replace_payment_method() {
		$amount             = 1;
		$currency           = 'usd';
		$confirmation_token = 'ctoken_123';
		$customer           = 'cus_1';

		$request = new CreateAndConfirmIntention( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_amount( $amount );
		$request->set_currency_code( $currency );
		$request->set_confirmation_token( $confirmation_token );
		$request->set_customer( $customer );
		$request->set_metadata( [ 'order_number' => 1 ] );

		$params = $request->get_params();

		$this->assertIsArray( $params );
		$this->assertArrayHasKey( 'confirmation_token', $params );
		$this->assertSame( $confirmation_token, $params['confirmation_token'] );
		$this->assertArrayNotHasKey( 'payment_method', $params );
	}

	public function test_exception_will_throw_if_payment_method_is_invalid() {
		$request = new CreateAndConfirmIntention( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->expectException( InvalidRequestParameterException::class );
		$request->set_payment_method( '1' );
	}

	public function test_exception_will_throw_if_customer_is_not_set() {
		$request = new CreateAndConfirmIntention( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->expectException( InvalidRequestParameterException::class );
		$request->set_amount( 1 );
		$request->set_payment_method( 'pm_1' );
		$request->set_metadata( [ 'order_number' => 1 ] );
		$request->set_currency_code( 'usd' );
		$request->get_params();
	}
	public function test_exception_will_throw_if_customer_is_invalid() {
		$request = new CreateAndConfirmIntention( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->expectException( InvalidRequestParameterException::class );
		$request->set_customer( '1' );
	}

	public function test_exception_will_throw_if_amount_parameter_is_changed_when_filter_is_applied() {
		$request = new CreateAndConfirmIntention( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->expectException( ImmutableParameterException::class );
		$request->set_amount( 2 );
		$request->set_customer( 'cus_1' );
		$request->set_metadata( [ 'order_number' => 1 ] );
		$request->set_payment_method( 'pm_1' );
		$request->set_currency_code( 'usd' );
		add_filter(
			'cac_test_exception_will_throw_if_immutable_parameter_is_changed_when_filter_is_applied',
			function () {
				$new_class = new class( $this->mock_api_client, $this->mock_wc_payments_http_client) extends CreateAndConfirmIntention {

				};
				$new_class->set_amount( 3 );
				$new_class->set_payment_method( 'pm_2' );
				$new_class->set_customer( 'cus_2' );
				$new_class->set_metadata( [ 'order_number' => 2 ] );
				$new_class->set_currency_code( 'eur' );

				return $new_class;
			}
		);
		$request->apply_filters( 'cac_test_exception_will_throw_if_immutable_parameter_is_changed_when_filter_is_applied' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
	}

	public function test_create_intent_request_will_be_created() {
		$amount     = 1;
		$currency   = 'usd';
		$pm         = 'pm_1';
		$cs         = 'cus_1';
		$cvc        = 'cvc';
		$return_url = 'localhost/order-received/';

		$request = new CreateAndConfirmIntention( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_amount( $amount );
		$request->set_currency_code( $currency );
		$request->set_payment_method( $pm );
		$request->set_customer( $cs );
		$request->set_capture_method( true );
		$request->setup_future_usage();
		$request->set_metadata( [ 'order_number' => 1 ] );
		$request->set_level3( [ 'level3' => 'level3' ] );
		$request->set_off_session();
		$request->set_payment_methods( [ 'pm' => '1' ] );
		$request->set_cvc_confirmation( $cvc );
		$request->set_return_url( $return_url );
		$this->assertInstanceOf( CreateAndConfirmIntention::class, $request );
		$params = $request->get_params();

		$this->assertIsArray( $params );
		$this->assertSame( $amount, $params['amount'] );
		$this->assertSame( $currency, $params['currency'] );
		$this->assertSame( $pm, $params['payment_method'] );
		$this->assertSame( $cs, $params['customer'] );
		$this->assertSame( 'manual', $params['capture_method'] );
		$this->assertSame( 'off_session', $params['setup_future_usage'] );
		$this->assertArrayHasKey( 'description', $params );
		$this->assertArrayHasKey( 'metadata', $params );
		$this->assertSame( 1, $params['metadata']['order_number'] );
		$this->assertArrayHasKey( 'level3', $params );
		$this->assertSame( 'true', $params['off_session'] );
		$this->assertArrayHasKey( 'payment_method_types', $params );
		$this->assertSame( $cvc, $params['cvc_confirmation'] );
		$this->assertSame( $return_url, $params['return_url'] );
		$this->assertSame( 'POST', $request->get_method() );
		$this->assertSame( ApiClient::INTENTIONS_API, $request->get_api() );
	}

	public function create_intent_request_provider() {
		return [
			[ 'pm_1', 'cus_1' ],
			[ 'src_2', 'cus_3' ],
			[ 'card_1', 'cus_1' ],
		];
	}

	/**
	 *   * @dataProvider create_intent_request_provider
	 */
	public function test_woopay_create_intent_request_will_be_created( $payment_method, $customer_id ) {
		$amount     = 1;
		$currency   = 'usd';
		$cvc        = 'cvc';
		$return_url = 'localhost/order-received/';
		$request    = new WooPayCreateAndConfirmIntention( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_amount( 1 );
		$request->set_currency_code( 'usd' );
		$request->set_payment_method( $payment_method );
		$request->set_customer( $customer_id );
		$request->set_capture_method( true );
		$request->setup_future_usage();
		$request->set_metadata( [ 'order_number' => 1 ] );
		$request->set_level3( [ 'level3' => 'level3' ] );
		$request->set_off_session();
		$request->set_payment_methods( [ 'pm' => '1' ] );
		$request->set_cvc_confirmation( 'cvc' );
		$request->set_return_url( $return_url );
		$request->set_is_platform_payment_method();
		$request->set_has_woopay_subscription();
		$params = $request->get_params();

		$this->assertIsArray( $params );
		$this->assertSame( $amount, $params['amount'] );
		$this->assertSame( $currency, $params['currency'] );
		$this->assertSame( $payment_method, $params['payment_method'] );
		$this->assertSame( $customer_id, $params['customer'] );
		$this->assertSame( 'manual', $params['capture_method'] );
		$this->assertSame( 'off_session', $params['setup_future_usage'] );
		$this->assertArrayHasKey( 'description', $params );
		$this->assertArrayHasKey( 'metadata', $params );
		$this->assertSame( 1, $params['metadata']['order_number'] );
		$this->assertArrayHasKey( 'level3', $params );
		$this->assertSame( 'true', $params['off_session'] );
		$this->assertSame( 'true', $params['is_platform_payment_method'] );
		$this->assertSame( 'true', $params['woopay_has_subscription'] );
		$this->assertArrayHasKey( 'payment_method_types', $params );
		$this->assertSame( $cvc, $params['cvc_confirmation'] );
		$this->assertSame( $return_url, $params['return_url'] );
		$this->assertSame( 'POST', $request->get_method() );
		$this->assertSame( ApiClient::INTENTIONS_API, $request->get_api() );
	}
}
