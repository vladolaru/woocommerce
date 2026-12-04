<?php
/**
 * Class Create_And_Confirm_Intention_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Core\Server\Request;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Constants\PaymentMethod;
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

		try {
			$request->set_customer( '' );
			$this->fail( 'An empty Stripe customer ID must be rejected.' );
		} catch ( InvalidRequestParameterException $exception ) {
			$this->assertSame( 'Empty parameter is not allowed', $exception->getMessage() );
		}

		$this->expectException( InvalidRequestParameterException::class );
		$this->expectExceptionMessage( '1 is not a valid Stripe identifier' );
		$request->set_customer( '1' );
	}

	public function test_exception_will_throw_if_payment_fields_are_changed_when_filter_is_applied() {
		$changes = [
			'amount'         => [ 'set_amount', 2, 3 ],
			'currency'       => [ 'set_currency_code', 'usd', 'eur' ],
			'payment_method' => [ 'set_payment_method', 'pm_1', 'pm_2' ],
		];
		$hook    = 'cac_test_exception_will_throw_if_immutable_parameter_is_changed_when_filter_is_applied';

		foreach ( $changes as $field => [ $setter, $initial, $value ] ) {
			$request = new CreateAndConfirmIntention( $this->mock_api_client, $this->mock_wc_payments_http_client );
			$request->$setter( $initial );

			$replacement = clone $request;
			$replace     = static function () use ( $replacement, $setter, $value ) {
				$replacement->$setter( $value );
				return $replacement;
			};
			add_filter( $hook, $replace );

			try {
				$request->apply_filters( $hook ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
				$this->fail( "The filter changed $field." );
			} catch ( ImmutableParameterException $exception ) {
				$this->assertStringContainsString( "::$field is immutable and cannot be changed.", $exception->getMessage() );
			} finally {
				remove_filter( $hook, $replace );
			}
		}
	}

	public function test_create_intent_request_will_be_created() {
		$amount     = 38;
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
		update_option( 'siteurl', 'https://shop.example.test' );
		$request->set_metadata( [ 'order_number' => 1 ] );
		$request->set_level3(
			[
				'line_items' => [
					[
						'product_code' => 'sku-1',
						'unit_cost'    => 19,
						'quantity'     => 2,
					],
				],
			]
		);
		$request->set_off_session();
		$request->set_payment_methods( [ PaymentMethod::CARD ] );
		$request->set_cvc_confirmation( $cvc );
		$request->set_return_url( $return_url );
		$this->assertInstanceOf( CreateAndConfirmIntention::class, $request );
		$params = $request->get_params();

		$this->assertIsArray( $params );
		$this->assertSame( 38, $params['amount'] );
		$this->assertSame( $currency, $params['currency'] );
		$this->assertSame( $pm, $params['payment_method'] );
		$this->assertSame( $cs, $params['customer'] );
		$this->assertSame( 'true', $params['confirm'] );
		$this->assertSame( 'manual', $params['capture_method'] );
		$this->assertSame( 'off_session', $params['setup_future_usage'] );
		$this->assertSame( 'Online Payment for Order #1 for shop.example.test', $params['description'] );
		$this->assertSame( 1, $params['metadata']['order_number'] );
		$this->assertCount( 1, $params['level3']['line_items'] );
		$line = $params['level3']['line_items'][0];
		$this->assertSame( 'sku-1', $line['product_code'] );
		$this->assertSame( 2, $line['quantity'] );
		$this->assertSame( 19, $line['unit_cost'] );
		$this->assertSame( 'true', $params['off_session'] );
		$this->assertSame( [ 'card' ], $params['payment_method_types'] );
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
		$currency   = 'usd';
		$cvc        = 'cvc';
		$return_url = 'localhost/order-received/';
		$request    = new WooPayCreateAndConfirmIntention( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_amount( 38 );
		$request->set_currency_code( 'usd' );
		$request->set_payment_method( $payment_method );
		$request->set_customer( $customer_id );
		$request->set_capture_method( true );
		$request->setup_future_usage();
		update_option( 'siteurl', 'https://shop.example.test' );
		$request->set_metadata( [ 'order_number' => 1 ] );
		$request->set_level3(
			[
				'line_items' => [
					[
						'product_code' => 'sku-1',
						'unit_cost'    => 19,
						'quantity'     => 2,
					],
				],
			]
		);
		$request->set_off_session();
		$request->set_payment_methods( [ PaymentMethod::CARD ] );
		$request->set_cvc_confirmation( 'cvc' );
		$request->set_return_url( $return_url );
		$request->set_is_platform_payment_method();
		$request->set_has_woopay_subscription();
		$params = $request->get_params();

		$this->assertIsArray( $params );
		$this->assertSame( 38, $params['amount'] );
		$this->assertSame( $currency, $params['currency'] );
		$this->assertSame( $payment_method, $params['payment_method'] );
		$this->assertSame( $customer_id, $params['customer'] );
		$this->assertSame( 'true', $params['confirm'] );
		$this->assertSame( 'manual', $params['capture_method'] );
		$this->assertSame( 'off_session', $params['setup_future_usage'] );
		$this->assertSame( 'Online Payment for Order #1 for shop.example.test', $params['description'] );
		$this->assertSame( 1, $params['metadata']['order_number'] );
		$this->assertCount( 1, $params['level3']['line_items'] );
		$line = $params['level3']['line_items'][0];
		$this->assertSame( 'sku-1', $line['product_code'] );
		$this->assertSame( 2, $line['quantity'] );
		$this->assertSame( 19, $line['unit_cost'] );
		$this->assertSame( 'true', $params['off_session'] );
		$this->assertSame( 'true', $params['is_platform_payment_method'] );
		$this->assertSame( 'true', $params['woopay_has_subscription'] );
		$this->assertSame( [ 'card' ], $params['payment_method_types'] );
		$this->assertSame( $cvc, $params['cvc_confirmation'] );
		$this->assertSame( $return_url, $params['return_url'] );
		$this->assertSame( 'POST', $request->get_method() );
		$this->assertSame( ApiClient::INTENTIONS_API, $request->get_api() );
	}
}
