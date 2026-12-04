<?php
/**
 * Class WC_REST_Payments_Payment_Intents_Controller_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\RestApi;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\CreateAndConfirmIntention;
use Automattic\WooCommerce\Internal\WooPayments\Constants\CurrencyCode;
use Automattic\WooCommerce\Internal\WooPayments\Constants\IntentStatus;
use Automattic\WooCommerce\Internal\WooPayments\Constants\PaymentMethod;
use Automattic\WooCommerce\Internal\WooPayments\Constants\PaymentType;
use Automattic\WooCommerce\Internal\WooPayments\Service\Level3Service;
use Automattic\WooCommerce\Internal\WooPayments\Service\OrderService;
use Automattic\WooCommerce\Internal\WooPayments\Db;
use Automattic\WooCommerce\Internal\WooPayments\Gateway;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\Http;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\PaymentIntentsRestController;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\OrderHelper;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use WC_Order;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * WC_REST_Payments_Payment_Intents_Controller unit tests.
 */
class PaymentIntentsRestControllerTest extends WooPaymentsUnitTestCase {

	/**
	 * Controller under test.
	 *
	 * @var PaymentIntentsRestController
	 */
	private $controller;

	/**
	 * @var ApiClient|MockObject
	 */
	private $mock_api_client;

	/**
	 * @var OrderService|MockObject
	 */
	private $mock_order_service;

	/**
	 * @var Level3Service|MockObject
	 */
	private $mock_level3_service;

	/**
	 * @var Gateway|MockObject
	 */
	private $mock_gateway;

	public function set_up() {
		parent::set_up();

		$this->mock_api_client     = $this->createMock( ApiClient::class );
		$this->mock_gateway        = $this->createMock( Gateway::class );
		$this->mock_order_service  = $this->createMock( OrderService::class );
		$this->mock_level3_service = $this->createMock( Level3Service::class );

		$this->controller = new PaymentIntentsRestController(
			$this->mock_api_client,
			$this->mock_gateway,
			$this->mock_order_service,
			$this->mock_level3_service
		);
	}

	public function test_create_payment_intent_success() {
		$request = $this->create_payment_intent_request();
		$this->mock_gateway->method( 'get_option' )->with( 'manual_capture' )->willReturn( 'yes' );

		// The collection response uses the processor's values, independent of the order values sent.
		$sent = [];
		$this->intercept_intent_http(
			$sent,
			200,
			[
				'id'             => 'pi_created',
				'amount'         => 1250,
				'currency'       => 'usd',
				'customer'       => 'cus_returned',
				'payment_method' => 'pm_returned',
				'created'        => 1653073538,
				'status'         => IntentStatus::SUCCEEDED,
				'client_secret'  => 'pi_created_secret',
				'metadata'       => [ 'order_id' => (string) $request->get_param( 'order_id' ) ],
				'charges'        => [
					'total_count' => 1,
					'data'        => [
						[
							'id'                     => 'ch_created',
							'amount'                 => 1250,
							'created'                => 1653073538,
							'application_fee_amount' => 45,
							'status'                 => IntentStatus::SUCCEEDED,
							'payment_method_details' => [
								'type' => PaymentMethod::CARD,
								'card' => [
									'amount_authorized' => 1250,
									'brand'             => 'visa',
									'last4'             => '4242',
								],
							],
						],
					],
				],
			]
		);

		$response = $this->controller->create_payment_intent( $request );

		$this->assertCount( 1, $sent );
		[ $method, $path, $payment ] = $sent[0];
		$this->assertSame( 'POST', $method );
		$this->assertSame( '/wpcom/v2/sites/%s/wcpay/intentions', $path );
		$this->assertSame( 1234, $payment['amount'] );
		$this->assertSame( 'gbp', $payment['currency'] );
		$this->assertSame( $request->get_param( 'order_id' ), $payment['metadata']['order_id'] );
		$this->assertSame( 'cus_123', $payment['customer'] );
		$this->assertSame( 'pm_123', $payment['payment_method'] );
		$this->assertSame( [ 'card' ], $payment['payment_method_types'] );
		$this->assertSame( 'true', $payment['off_session'] ?? null );
		$this->assertSame( 'manual', $payment['capture_method'] );

		$this->assertInstanceOf( WP_REST_Response::class, $response, is_wp_error( $response ) ? $response->get_error_message() : '' );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 'pi_created', $data['id'] );
		$this->assertSame( 'USD', $data['currency'] );
		$this->assertSame( 1250, $data['amount'] );
		$this->assertSame( 'cus_returned', $data['customer'] );
		$this->assertSame( 'pm_returned', $data['payment_method'] );
		$this->assertSame( 'ch_created', $data['charge']['id'] );
		$this->assertSame( '4242', $data['charge']['payment_method_details']['card']['last4'] ?? null );
	}

	public function test_create_payment_intent_no_order() {
		$request = new WP_REST_Request( 'POST' );
		$request->set_body_params(
			[
				'order_id'             => 'no_such_order',
				'customer'             => 'cus_123',
				'payment_method'       => 'pm_123',
				'payment_method_types' => [ 'card' ],
			]
		);

		$response = $this->controller->create_payment_intent( $request );
		$this->assertInstanceOf( 'WP_Error', $response );
		$data = $response->get_error_data();
		$this->assertArrayHasKey( 'status', $data );
		$this->assertSame( 500, $data['status'] );
	}


	public function test_create_payment_intent_missing_required_params() {
		$current_order    = OrderHelper::create_order();
		$current_order_id = $current_order->get_id();
		$this->mock_order_service
			->expects( $this->once() )
			->method( 'get_payment_metadata' )
			->with( $current_order_id, PaymentType::SINGLE() )
			->willReturn(
				[
					'order_id' => $current_order->get_id(),
				]
			);

		$request = new WP_REST_Request( 'POST' );
		$request->set_body_params(
			[
				'order_id' => $current_order_id,
			]
		);

		$response = $this->controller->create_payment_intent( $request );
		$this->assertInstanceOf( 'WP_Error', $response );
		$data = $response->get_error_data();
		$this->assertArrayHasKey( 'status', $data );
		$this->assertSame( 500, $data['status'] );
	}

	public function test_create_payment_intent_server_error() {
		$request = $this->create_payment_intent_request();
		$sent    = [];
		$this->intercept_intent_http(
			$sent,
			400,
			[
				'code'    => 'test_error',
				'message' => 'Test error.',
			]
		);

		$response = $this->controller->create_payment_intent( $request );

		$this->assertCount( 1, $sent );
		$this->assertInstanceOf( WP_Error::class, $response );
		$this->assertSame( 'wcpay_server_error', $response->get_error_code() );
		$this->assertSame( 500, $response->get_error_data()['status'] );
		$this->assertSame( 'Error: Test error.', $response->get_error_message() );
	}

	/**
	 * Create the REST request for a persisted order.
	 *
	 * @return WP_REST_Request
	 */
	private function create_payment_intent_request(): WP_REST_Request {
		$order = new WC_Order();
		$order->set_currency( CurrencyCode::POUND_STERLING );
		$order->set_total( '12.34' );
		$order->save();
		$order_id = $order->get_id();
		$this->mock_order_service
			->expects( $this->once() )
			->method( 'get_payment_metadata' )
			->with( $order_id, PaymentType::SINGLE() )
			->willReturn( [ 'order_id' => $order_id ] );

		$request = new WP_REST_Request( 'POST' );
		$request->set_body_params(
			[
				'order_id'             => $order_id,
				'customer'             => 'cus_123',
				'payment_method'       => 'pm_123',
				'payment_method_types' => [ PaymentMethod::CARD ],
			]
		);

		return $request;
	}

	/**
	 * Capture the processor request after the real API client serializes it.
	 *
	 * @param array $sent Captured HTTP requests.
	 * @param int   $status HTTP response status.
	 * @param array $payload Processor response body.
	 */
	private function intercept_intent_http( array &$sent, int $status, array $payload ): void {
		/** @var Http&MockObject $http */
		$http = $this->createMock( Http::class );
		$http->method( 'remote_request' )->willReturnCallback(
			static function ( $request, $body ) use ( &$sent, $status, $payload ): array {
				$sent[] = [ $request['method'], wp_parse_url( $request['url'], PHP_URL_PATH ), json_decode( $body, true ) ];
				return [
					'response' => [ 'code' => $status ],
					'body'     => wp_json_encode( $payload ),
				];
			}
		);
		$api_client = new ApiClient( 'test', $http, new Db() );
		add_filter(
			'wcpay_create_request',
			static function ( $request, $class_name, $id ) use ( $api_client, $http ) {
				return CreateAndConfirmIntention::class === $class_name ? new CreateAndConfirmIntention( $api_client, $http, $id ) : $request;
			},
			10,
			3
		);
	}
}
