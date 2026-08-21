<?php
/**
 * Class WC_REST_Payments_Promotions_Controller_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\RestApi;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Gateway;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethodPromotionsService;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\PaymentMethodPromotionsRestController;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use WP_REST_Request;

/**
 * WC_REST_Payments_Promotions_Controller unit tests.
 */
class PaymentMethodPromotionsRestControllerTest extends WooPaymentsUnitTestCase {
	/**
	 * Controller under test.
	 *
	 * @var PaymentMethodPromotionsRestController
	 */
	private $controller;

	/**
	 * @var ApiClient|MockObject
	 */
	private $mock_api_client;

	/**
	 * @var Gateway|MockObject
	 */
	private $mock_gateway;

	/**
	 * @var PaymentMethodPromotionsService
	 */
	private $promotions_service;

	public function set_up() {
		parent::set_up();

		// Create and set an admin user (required for permission checks).
		$admin_user = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $admin_user );

		$this->mock_api_client = $this->createMock( ApiClient::class );

		// Create mock gateway with available payment methods.
		$this->mock_gateway = $this->createMock( Gateway::class );
		$this->mock_gateway->method( 'get_upe_available_payment_methods' )
			->willReturn( [ 'card', 'klarna', 'affirm', 'afterpay_clearpay' ] );
		$this->mock_gateway->method( 'get_upe_enabled_payment_method_ids' )
			->willReturn( [] );

		$this->promotions_service = new PaymentMethodPromotionsService( $this->mock_gateway );

		$this->controller = new PaymentMethodPromotionsRestController( $this->mock_api_client, $this->promotions_service );
	}

	public function tear_down() {
		parent::tear_down();
		delete_transient( PaymentMethodPromotionsService::PROMOTIONS_CACHE_KEY );
		delete_option( PaymentMethodPromotionsService::PROMOTION_DISMISSALS_OPTION );
		$this->promotions_service->reset_memo();
	}

	public function test_get_promotions_returns_promotions_from_service() {
		// Mock promotions in the flat structure.
		$mock_promotions = [
			[
				'id'             => 'test_promo__spotlight',
				'promo_id'       => 'test_promo',
				'payment_method' => 'klarna',
				'type'           => 'spotlight',
				'title'          => 'Test Promotion',
				'description'    => 'Test description',
				'cta_label'      => 'Enable Klarna',
				'tc_url'         => 'https://example.com/terms',
				'tc_label'       => 'See terms',
			],
		];

		// Create a mock service that returns the promotions directly.
		$mock_service = $this->createMock( PaymentMethodPromotionsService::class );
		$mock_service->method( 'get_visible_promotions' )
			->willReturn( $mock_promotions );

		// Create controller with mock service.
		$controller = new PaymentMethodPromotionsRestController( $this->mock_api_client, $mock_service );

		$request  = new WP_REST_Request( 'GET' );
		$response = $controller->get_promotions( $request );

		$this->assertSame( 200, $response->status );
		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertCount( 1, $data );
		$this->assertSame( 'test_promo__spotlight', $data[0]['id'] );
		$this->assertSame( 'klarna', $data[0]['payment_method'] );
		$this->assertSame( 'spotlight', $data[0]['type'] );
	}

	public function test_get_promotions_returns_empty_array_when_no_promotions() {
		// Create a mock service that returns null (no promotions).
		$mock_service = $this->createMock( PaymentMethodPromotionsService::class );
		$mock_service->method( 'get_visible_promotions' )
			->willReturn( null );

		// Create controller with mock service.
		$controller = new PaymentMethodPromotionsRestController( $this->mock_api_client, $mock_service );

		$request  = new WP_REST_Request( 'GET' );
		$response = $controller->get_promotions( $request );

		$this->assertSame( 200, $response->status );
		$this->assertIsArray( $response->get_data() );
		$this->assertEmpty( $response->get_data() );
	}
}
