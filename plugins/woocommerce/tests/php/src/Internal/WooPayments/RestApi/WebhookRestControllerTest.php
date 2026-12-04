<?php
/**
 * Class WC_REST_Payments_Webhook_Controller_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\RestApi;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Exceptions\InvalidWebhookDataException;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\WebhookRestController;
use Automattic\WooCommerce\Internal\WooPayments\WebhookProcessingService;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use Exception;
use WP_REST_Request;

/**
 * WC_REST_Payments_Webhook_Controller unit tests.
 */
class WebhookRestControllerTest extends WooPaymentsUnitTestCase {

	/**
	 * The system under test.
	 *
	 * @var WebhookRestController
	 */
	private $controller;

	/**
	 * @var WP_REST_Request
	 */
	private $request;

	/**
	 * @var array
	 */
	private $request_body;

	/**
	 * Pre-test setup
	 */
	public function set_up() {
		parent::set_up();

		// There are checks for is_admin() along with tests for test requests, this allows them to pass.
		set_current_screen( 'admin' );

		// Set the user so that we can pass the authentication.
		wp_set_current_user( 1 );

		/** @var ApiClient|MockObject $mock_api_client */
		$mock_api_client = $this->getMockBuilder( ApiClient::class )
			->disableOriginalConstructor()
			->getMock();

		$this->mock_webhook_processing_service = $this->createMock( WebhookProcessingService::class );

		$this->controller = new WebhookRestController( $mock_api_client, $this->mock_webhook_processing_service );

		// Setup a test request.
		$this->request = new WP_REST_Request(
			'POST',
			'/wc/v3/payments/webhook'
		);

		$this->request->set_header( 'Content-Type', 'application/json' );

		// Build the test request data.
		$event_object = [];

		$event_data           = [];
		$event_data['object'] = $event_object;

		$this->request_body         = [];
		$this->request_body['data'] = $event_data;

		$this->request->set_body( wp_json_encode( $this->request_body ) );
	}

	public function tear_down() {
		set_current_screen( 'front' );
		parent::tear_down();
	}

	public function test_handle_webhook_returns_success_message() {
		$event = [
			'id'       => 'evt_note_123',
			'type'     => 'wcpay.notification',
			'livemode' => true,
			'data'     => [
				'title'   => 'Store update',
				'content' => 'A new report is available.',
			],
		];
		$body  = wp_json_encode( $event );
		$this->request->set_body( $body );

		$forwarded = null;
		$this->mock_webhook_processing_service
			->expects( $this->once() )
			->method( 'process' )
			->willReturnCallback(
				static function ( array $event ) use ( &$forwarded ): void {
					$forwarded = $event;
				}
			);

		// Run the test.
		$response = $this->controller->handle_webhook( $this->request );

		// Check the response.
		$response_data = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( [ 'result' => 'success' ], $response_data );
		$this->assertJsonStringEqualsJsonString( $body, wp_json_encode( $forwarded ) );
	}

	public function test_handle_webhook_with_invalid_data_returns_bad_request_message() {
		$this->mock_webhook_processing_service
			->expects( $this->once() )
			->method( 'process' )
			->willThrowException( new InvalidWebhookDataException( 'message' ) );

		// Run the test.
		$response = $this->controller->handle_webhook( $this->request );

		// Check the response.
		$response_data = $response->get_data();

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( [ 'result' => 'bad_request' ], $response_data );
	}

	public function test_handle_webhook_returns_error_message() {
		$this->mock_webhook_processing_service
			->expects( $this->once() )
			->method( 'process' )
			->willThrowException( new Exception( 'message' ) );

		// Run the test.
		$response = $this->controller->handle_webhook( $this->request );

		// Check the response.
		$response_data = $response->get_data();

		$this->assertSame( 500, $response->get_status() );
		$this->assertSame( [ 'result' => 'error' ], $response_data );
	}
}
