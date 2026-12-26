<?php
/**
 * Class Update_Intention_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Core\Server\Request;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\UpdateIntention;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\HttpInterface;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * WCPay\Core\Server\Update_Intention_Test unit tests.
 */
class UpdateIntentionTest extends WooPaymentsUnitTestCase {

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
		$request = new UpdateIntention( $this->mock_api_client, $this->mock_wc_payments_http_client, 'pi_mock' );
		$this->expectException( InvalidRequestParameterException::class );
		$request->set_amount( -1 );
	}
	public function test_exception_will_throw_if_customer_is_invalid() {
		$request = new UpdateIntention( $this->mock_api_client, $this->mock_wc_payments_http_client, 'pi_mock' );
		$this->expectException( InvalidRequestParameterException::class );
		$request->set_customer( '1' );
	}

	public function test_exception_will_throw_if_intent_is_invalid() {
		$this->expectException( InvalidRequestParameterException::class );
		new UpdateIntention( $this->mock_api_client, $this->mock_wc_payments_http_client, '1' );
	}

	public function test_update_intent_request_will_be_created() {
		$amount       = 38;
		$currency     = 'usd';
		$cs           = 'cus_1';
		$country      = 'usa';
		$payment_type = 'card';
		$intent_id    = 'pi_1';

		$request = new UpdateIntention( $this->mock_api_client, $this->mock_wc_payments_http_client, $intent_id );
		$request->set_amount( $amount );
		$request->set_currency_code( $currency );
		$request->set_customer( $cs );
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
		$request->set_payment_method_types( [ $payment_type ] );
		$request->set_payment_country( $country );
		$params = $request->get_params();

		$this->assertIsArray( $params );
		$this->assertSame( 38, $params['amount'] );
		$this->assertSame( '', $params['receipt_email'] );
		$this->assertSame( $currency, $params['currency'] );
		$this->assertSame( $cs, $params['customer'] );
		$this->assertSame( 'off_session', $params['setup_future_usage'] );
		$this->assertSame( 'Online Payment for Order #1 for shop.example.test', $params['description'] );
		$this->assertSame( 1, $params['metadata']['order_number'] );
		$this->assertSame( [ 'card' ], $params['payment_method_types'] );
		$this->assertCount( 1, $params['level3']['line_items'] );
		$line = $params['level3']['line_items'][0];
		$this->assertSame( 'sku-1', $line['product_code'] );
		$this->assertSame( 2, $line['quantity'] );
		$this->assertSame( 19, $line['unit_cost'] );
		$this->assertSame( 'POST', $request->get_method() );
		$this->assertSame( ApiClient::INTENTIONS_API . '/' . $intent_id, $request->get_api() );
	}
}
