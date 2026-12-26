<?php
/**
 * Class WC_REST_Payments_Tos_Controller_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\RestApi;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\CompatibilityService;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\AddAccountTosAgreement;
use Automattic\WooCommerce\Internal\WooPayments\DatabaseCache;
use Automattic\WooCommerce\Internal\WooPayments\DuplicatePaymentPreventionService;
use Automattic\WooCommerce\Internal\WooPayments\DuplicatesDetectionService;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\UpePaymentMethod;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\CardDefinition;
use Automattic\WooCommerce\Internal\WooPayments\SessionRateLimiter;
use Automattic\WooCommerce\Internal\WooPayments\Account;
use Automattic\WooCommerce\Internal\WooPayments\ActionSchedulerService;
use Automattic\WooCommerce\Internal\WooPayments\CustomerService;
use Automattic\WooCommerce\Internal\WooPayments\FraudService;
use Automattic\WooCommerce\Internal\WooPayments\Gateway;
use Automattic\WooCommerce\Internal\WooPayments\LocalizationService;
use Automattic\WooCommerce\Internal\WooPayments\OrderService;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\TosRestController;
use Automattic\WooCommerce\Internal\WooPayments\SessionService;
use Automattic\WooCommerce\Internal\WooPayments\TokenService;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use WP_REST_Request;

/**
 * WC_REST_Payments_Tos_Controller unit tests.
 */
class TosRestControllerTest extends WooPaymentsUnitTestCase {

	/**
	 * The system under test.
	 *
	 * @var TosRestController
	 */
	private $controller;

	/**
	 * Gateway.
	 *
	 * @var Gateway
	 */
	private $gateway;


	/**
	 * @var WP_REST_Request
	 */
	private $request;

	/**
	 * Pre-test setup
	 */
	public function set_up() {
		parent::set_up();

		// Set the user so that we can pass the authentication.
		wp_set_current_user( 1 );

		/** @var ApiClient|MockObject $mock_api_client */
		$mock_api_client = $this->getMockBuilder( ApiClient::class )
			->disableOriginalConstructor()
			->getMock();

		$mock_rate_limiter = $this->getMockBuilder( SessionRateLimiter::class )
			->disableOriginalConstructor()
			->getMock();

		$mock_wcpay_account                = $this->createMock( Account::class );
		$mock_fraud_service                = $this->createMock( FraudService::class );
		$mock_session_service              = $this->createMock( SessionService::class );
		$order_service                     = new OrderService( $this->createMock( ApiClient::class ) );
		$customer_service                  = new CustomerService( $mock_api_client, $mock_wcpay_account, $mock_session_service, $order_service );
		$token_service                     = new TokenService( $mock_api_client, $customer_service );
		$mock_compatibility_service        = $this->createMock( CompatibilityService::class );
		$action_scheduler_service          = new ActionSchedulerService( $mock_api_client, $order_service, $mock_compatibility_service );
		$mock_dpps                         = $this->createMock( DuplicatePaymentPreventionService::class );
		$mock_payment_method               = $this->createMock( UpePaymentMethod::class );
		$mock_duplicates_detection_service = $this->createMock( DuplicatesDetectionService::class );

		$this->gateway    = new Gateway(
			$mock_api_client,
			$mock_wcpay_account,
			$customer_service,
			$token_service,
			$action_scheduler_service,
			$mock_payment_method,
			[ 'card' => $mock_payment_method ],
			$order_service,
			$mock_dpps,
			$this->createMock( LocalizationService::class ),
			$mock_fraud_service,
			$mock_duplicates_detection_service,
			$mock_rate_limiter
		);
		$this->controller = new TosRestController( $mock_api_client, $this->gateway, $mock_wcpay_account );

		// Setup a test request.
		$this->request = new WP_REST_Request(
			'POST',
			'/wc/v3/payments/tos'
		);

		$this->request->set_header( 'Content-Type', 'application/json' );
	}

	public function test_gateway_disabled_on_tos_declined() {
		$this->gateway->enable();
		$this->request->set_body( wp_json_encode( [ 'accept' => false ] ) );

		// Run the test.
		$response = $this->controller->handle_tos( $this->request );

		// Check the response.
		$response_data = $response->get_data();

		$this->assertEquals( 200, $response->get_status() );
		$this->assertEquals( [ 'result' => 'success' ], $response_data );
		$this->assertEquals( 'no', $this->gateway->get_option( 'enabled' ) );
	}

	public function test_gateway_enabled_on_tos_accepted() {
		$this->gateway->disable();
		$this->request->set_body( wp_json_encode( [ 'accept' => true ] ) );
		$this->mock_wcpay_request( AddAccountTosAgreement::class, 1 );

		// Run the test.
		$response = $this->controller->handle_tos( $this->request );

		// Check the response.
		$response_data = $response->get_data();

		$this->assertEquals( 200, $response->get_status() );
		$this->assertEquals( [ 'result' => 'success' ], $response_data );
		$this->assertEquals( 'yes', $this->gateway->get_option( 'enabled' ) );
	}

	public function test_accept_argument_is_required() {
		$this->request->set_body( wp_json_encode( [ 'key' => 'value' ] ) );

		// Run the test.
		$response = $this->controller->handle_tos( $this->request );

		// Check the response.
		$response_data = $response->get_data();

		$this->assertEquals( 400, $response->get_status() );
		$this->assertEquals( [ 'result' => 'bad_request' ], $response_data );
	}

	public function test_remove_stripe_connect_track_should_delete_option() {
		add_option( '_wcpay_onboarding_stripe_connected', [ 'props' => true ] );

		// Run the test.
		$this->controller->remove_stripe_connect_track( $this->request );

		$this->assertFalse( get_option( '_wcpay_onboarding_stripe_connected', false ) );
	}
}
