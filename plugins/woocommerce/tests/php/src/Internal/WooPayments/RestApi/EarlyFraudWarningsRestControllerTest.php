<?php
/**
 * Class WC_REST_Payments_Early_Fraud_Warnings_Controller_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\RestApi;

use Automattic\WooCommerce\Internal\WooPayments\DatabaseCache;
use Automattic\WooCommerce\Internal\WooPayments\OrderService;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\EarlyFraudWarningsRestController;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use WP_REST_Request;

require_once WCPAY_ABSPATH . '../src/Internal/WooPayments/RestApi/EarlyFraudWarningsRestController.php';

/**
 * WC_REST_Payments_Early_Fraud_Warnings_Controller unit tests.
 */
class EarlyFraudWarningsRestControllerTest extends WooPaymentsUnitTestCase {
	/**
	 * Controller under test.
	 *
	 * @var EarlyFraudWarningsRestController
	 */
	private $controller;

	/**
	 * API client mock.
	 *
	 * @var ApiClient|\PHPUnit\Framework\MockObject\MockObject
	 */
	private $api_client;

	/**
	 * Order service mock.
	 *
	 * @var OrderService|\PHPUnit\Framework\MockObject\MockObject
	 */
	private $order_service;

	/**
	 * Database cache mock.
	 *
	 * @var DatabaseCache|\PHPUnit\Framework\MockObject\MockObject
	 */
	private $database_cache;

	public function set_up() {
		$this->capture_option_cache( DatabaseCache::EARLY_FRAUD_WARNING_ORDERS_KEY, DatabaseCache::EARLY_FRAUD_WARNING_ORDERS_KEY_TEST_MODE );
		parent::set_up();

		$this->api_client     = $this->createMock( ApiClient::class );
		$this->order_service  = $this->createMock( OrderService::class );
		$this->database_cache = $this->createMock( DatabaseCache::class );
		$this->controller     = new EarlyFraudWarningsRestController(
			$this->api_client,
			$this->order_service,
			$this->database_cache
		);

		WooPayments::mode()->live();
	}

	public function tear_down() {
		WooPayments::mode()->live();

		parent::tear_down();
	}

	public function test_get_active_early_fraud_warnings_returns_the_cached_list() {
		// Arrange: The cache holds one actionable warning.
		$warnings = [
			[
				'order_id'     => 42,
				'order_number' => 'INV-42',
				'charge_id'    => 'ch_actionable',
				'created'      => 1719800000,
			],
		];
		$this->database_cache
			->expects( $this->once() )
			->method( 'get_or_add' )
			->willReturn( $warnings );

		// Act: Read the endpoint.
		$response = $this->controller->get_active_early_fraud_warnings( new WP_REST_Request( 'GET' ) );

		// Assert: The list is returned as-is.
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $warnings, $response->get_data() );
	}

	public function test_test_mode_reads_the_test_mode_cache_key() {
		$this->assert_active_warnings_match_mode( true );
	}

	public function test_live_mode_reads_the_live_mode_cache_key() {
		$this->assert_active_warnings_match_mode( false );
	}

	/**
	 * Assert each store mode sees its own warnings when both caches are populated.
	 *
	 * @param bool $test_mode Whether the store is in test mode.
	 */
	private function assert_active_warnings_match_mode( bool $test_mode ): void {
		$this->restore_captured_option_cache_on_tear_down();

		$live_warnings = [
			[
				'order_id'     => 42,
				'order_number' => 'INV-42',
				'charge_id'    => 'ch_live_fixture',
				'created'      => 1719800000,
			],
		];
		$test_warnings = [
			[
				'order_id'     => 57,
				'order_number' => 'INV-57',
				'charge_id'    => 'ch_test_fixture',
				'created'      => 1719900000,
			],
		];

		$cache = new DatabaseCache();
		$cache->add( DatabaseCache::EARLY_FRAUD_WARNING_ORDERS_KEY, $live_warnings );
		$cache->add( DatabaseCache::EARLY_FRAUD_WARNING_ORDERS_KEY_TEST_MODE, $test_warnings );
		$controller = new EarlyFraudWarningsRestController( $this->api_client, $this->order_service, new DatabaseCache() );
		$test_mode ? WooPayments::mode()->test() : WooPayments::mode()->live();

		$response = $controller->get_active_early_fraud_warnings( new WP_REST_Request( 'GET' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $test_mode ? $test_warnings : $live_warnings, $response->get_data() );
	}

	public function test_a_cache_miss_returns_an_empty_list_rather_than_null() {
		// Arrange: get_or_add hands back null, as it does when the generator fails validation.
		$this->database_cache
			->expects( $this->once() )
			->method( 'get_or_add' )
			->willReturn( null );

		// Act.
		$response = $this->controller->get_active_early_fraud_warnings( new WP_REST_Request( 'GET' ) );

		// Assert: The client always receives a list.
		$this->assertSame( [], $response->get_data() );
	}
}
