<?php
/**
 * Class WC_REST_Payments_Accounts_Controller_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\RestApi;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Constants\CountryCode;
use Automattic\WooCommerce\Internal\WooPayments\Constants\CurrencyCode;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\GetAccount;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Response;
use Automattic\WooCommerce\Internal\WooPayments\Exceptions\ApiException;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\AccountsRestController;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use ReflectionClass;
use WP_REST_Request;

/**
 * WC_REST_Payments_Accounts_Controller unit tests.
 */
class AccountsRestControllerTest extends WooPaymentsUnitTestCase {
	/**
	 * Controller under test.
	 *
	 * @var AccountsRestController
	 */
	private $controller;

	/**
	 * @var ApiClient|MockObject
	 */
	private $mock_api_client;

	/**
	 * @var ApiClient
	 */
	private $original_api_client;

	public function set_up() {
		parent::set_up();

		// Set the user so that we can pass the authentication.
		wp_set_current_user( 1 );
		WooPayments::mode()->test();

		$this->mock_api_client = $this->createMock( ApiClient::class );
		$this->controller      = new AccountsRestController( $this->mock_api_client );

		// Inject the mocked client into service (happens in WCPay int, so reflection here).
		$account_service     = WooPayments::get_account_service();
		$property_reflection = ( new ReflectionClass( $account_service ) )->getProperty( 'payments_api_client' );
		$property_reflection->setAccessible( true );
		$this->original_api_client = $property_reflection->getValue( $account_service );
		$property_reflection->setValue( $account_service, $this->mock_api_client );

		// Clear the account cache before each test.
		$account_service->clear_cache();
	}

	public function tear_down() {
		parent::tear_down();

		WooPayments::mode()->live();
		WooPayments::get_gateway()->update_option( 'test_mode', 'no' );

		// Restore the original client.
		$account_service     = WooPayments::get_account_service();
		$property_reflection = ( new ReflectionClass( $account_service ) )->getProperty( 'payments_api_client' );
		$property_reflection->setAccessible( true );
		$property_reflection->setValue( $account_service, $this->original_api_client );
	}

	public function test_get_account_data_with_connected_account() {
		$this->mock_api_client
			->expects( $this->atLeastOnce() )
			->method( 'is_server_connected' )
			->willReturn( true );

		$this->mock_wcpay_request( GetAccount::class )
			->expects( $this->once() )
			->method( 'format_response' )
			->willReturn(
				// We are providing only some of fields, needed for the assertions we are relying to.
				new Response(
					[
						'is_live'          => true,
						'country'          => CountryCode::GERMANY,
						'status'           => 'complete',
						'store_currencies' => [ 'default' => CurrencyCode::EURO ],
					]
				)
			);

		$response      = $this->controller->get_account_data( new WP_REST_Request( 'GET' ) );
		$response_data = $response->get_data();

		$this->assertSame( 200, $response->status );
		$this->assertTrue( $response_data['test_mode'] );
		$this->assertSame( 'complete', $response_data['status'] );
		$this->assertSame( CountryCode::GERMANY, $response_data['country'] );
		$this->assertSame( 'EUR', $response_data['store_currencies']['default'] );
	}

	public function test_get_account_data_without_connected_account_and_enabled_onboarding() {
		$this->mock_api_client
			->expects( $this->atLeastOnce() )
			->method( 'is_server_connected' )
			->willReturn( true );

		$this->mock_wcpay_request( GetAccount::class )
			->expects( $this->once() )
			->method( 'format_response' )
			->willReturn(
				// Indicates that server connection is ok, but no connected accounts available.
				new Response( [] )
			);

		$response      = $this->controller->get_account_data( new WP_REST_Request( 'GET' ) );
		$response_data = $response->get_data();

		$this->assertSame( 200, $response->status );
		$this->assertTrue( $response_data['test_mode'] );
		$this->assertSame( 'NOACCOUNT', $response_data['status'] );
		// The default country and currency have changed in WC 5.3, hence multiple options in assertions.
		$this->assertContains( $response_data['country'], [ CountryCode::UNITED_STATES, CountryCode::UNITED_KINGDOM ] );
		$this->assertContains( $response_data['store_currencies']['default'], [ 'USD', 'GBP' ] );
	}

	public function test_get_account_data_without_connected_account_and_disabled_onboarding() {
		$this->mock_api_client
			->expects( $this->atLeastOnce() )
			->method( 'is_server_connected' )
			->willReturn( true );

		$this->mock_wcpay_request( GetAccount::class )
			->expects( $this->once() )
			->method( 'format_response' )
			->willThrowException(
				new ApiException( 'On-boarding unavailable.', 'wcpay_on_boarding_disabled', 401 )
			);

		$response      = $this->controller->get_account_data( new WP_REST_Request( 'GET' ) );
		$response_data = $response->get_data();

		$this->assertSame( 200, $response->status );
		$this->assertTrue( $response_data['test_mode'] );
		$this->assertSame( 'ONBOARDING_DISABLED', $response_data['status'] );
		// The default country and currency have changed in WC 5.3, hence multiple options in assertions.
		$this->assertContains( $response_data['country'], [ CountryCode::UNITED_STATES, CountryCode::UNITED_KINGDOM ] );
		$this->assertContains( $response_data['store_currencies']['default'], [ 'USD', 'GBP' ] );
	}

	public function test_get_account_data_with_card_eligible_present_true() {
		$this->mock_api_client
			->expects( $this->atLeastOnce() )
			->method( 'is_server_connected' )
			->willReturn( true );

		$this->mock_wcpay_request( GetAccount::class )
			->expects( $this->once() )
			->method( 'format_response' )
			->willReturn(
				new Response(
					[
						'is_live'               => true,
						'card_present_eligible' => true,
					]
				)
			);

		$response      = $this->controller->get_account_data( new WP_REST_Request( 'GET' ) );
		$response_data = $response->get_data();

		$this->assertSame( 200, $response->status );
		$this->assertTrue( $response_data['test_mode'] );
		$this->assertFalse( $response_data['card_present_eligible'] );
	}
}
