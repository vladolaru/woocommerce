<?php
/**
 * Class Create_Intention_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Core\Server\Request;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\ImmutableParameterException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\CreateIntention;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\WooPayCreateIntent;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\HttpInterface;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * WCPay\Core\Server\Create_Intention_Test unit tests.
 */
class CreateIntentionTest extends WooPaymentsUnitTestCase {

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
		$request = new CreateIntention( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->expectException( InvalidRequestParameterException::class );
		$request->set_amount( -1 );
	}
	public function test_exception_will_throw_if_amount_is_not_set() {
		$request = new CreateIntention( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->expectException( InvalidRequestParameterException::class );
		$request->set_currency_code( 'usd' );
		$request->get_params();
	}
	public function test_exception_will_throw_if_currency_is_not_set() {
		$request = new CreateIntention( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->expectException( InvalidRequestParameterException::class );
		$request->set_amount( 1 );
		$request->get_params();
	}

	public function test_exception_will_throw_if_amount_parameter_is_changed_when_filter_is_applied() {
		$request = new CreateIntention( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->expectException( ImmutableParameterException::class );
		$request->set_amount( 1 );
		$request->set_currency_code( 'usd' );
		add_filter(
			'test_exception_will_throw_if_immutable_parameter_is_changed_when_filter_is_applied',
			function () {
				$new_class = new class( $this->mock_api_client, $this->mock_wc_payments_http_client) extends CreateIntention {

				};
				$new_class->set_amount( 3 );
				$new_class->set_currency_code( 'usd' );
				return $new_class;
			}
		);
		$request->apply_filters( 'test_exception_will_throw_if_immutable_parameter_is_changed_when_filter_is_applied' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
	}

	public function test_create_intent_request_will_be_created() {
		$amount   = 1;
		$currency = 'usd';
		$request  = new CreateIntention( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_amount( $amount );
		$request->set_currency_code( $currency );
		$this->assertInstanceOf( CreateIntention::class, $request );
		$params = $request->get_params();

		$this->assertIsArray( $params );
		$this->assertArrayHasKey( 'amount', $params );
		$this->assertSame( $amount, $params['amount'] );
		$this->assertArrayHasKey( 'currency', $params );
		$this->assertSame( $currency, $params['currency'] );
		$this->assertSame( 'POST', $request->get_method() );
		$this->assertSame( ApiClient::INTENTIONS_API, $request->get_api() );
	}

	public function test_woopay_create_intent_request_will_be_created() {
		$amount   = 1;
		$currency = 'usd';
		$request  = new WooPayCreateIntent( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_amount( $amount );
		$request->set_save_payment_method_to_platform( true );
		$request->set_currency_code( $currency );
		$this->assertInstanceOf( WooPayCreateIntent::class, $request );
		$params = $request->get_params();

		$this->assertIsArray( $params );
		$this->assertArrayHasKey( 'amount', $params );
		$this->assertSame( $amount, $params['amount'] );
		$this->assertArrayHasKey( 'currency', $params );
		$this->assertSame( 'true', $params['save_payment_method_to_platform'] );
		$this->assertSame( $currency, $params['currency'] );
		$this->assertSame( 'POST', $request->get_method() );
		$this->assertSame( ApiClient::INTENTIONS_API, $request->get_api() );
	}

	public function test_set_confirmation_token() {
		$amount             = 1;
		$currency           = 'usd';
		$confirmation_token = 'ctoken_123';
		$request            = new CreateIntention( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_amount( $amount );
		$request->set_currency_code( $currency );
		$request->set_confirmation_token( $confirmation_token );

		$params = $request->get_params();

		$this->assertIsArray( $params );
		$this->assertArrayHasKey( 'confirmation_token', $params );
		$this->assertSame( $confirmation_token, $params['confirmation_token'] );
	}

	public function test_exception_will_throw_if_confirmation_token_is_invalid() {
		$request = new CreateIntention( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$this->expectException( InvalidRequestParameterException::class );
		$request->set_confirmation_token( 'pm_invalid' );
	}
}
