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
use Automattic\WooCommerce\Internal\WooPayments\DatabaseCache;
use Automattic\WooCommerce\Internal\WooPayments\Exceptions\ApiException;
use Automattic\WooCommerce\Internal\WooPayments\Account;
use Automattic\WooCommerce\Internal\WooPayments\OnboardingService;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\RedirectService;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\AccountsRestController;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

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
	 * @var ApiClient&MockObject
	 */
	private $mock_api_client;

	public function set_up() {
		parent::set_up();

		wp_set_current_user( 1 );
		WooPayments::mode()->test();
		update_option( 'woocommerce_default_country', CountryCode::CANADA );
		update_option( 'woocommerce_currency', CurrencyCode::CANADIAN_DOLLAR );

		$this->mock_api_client = $this->getMockBuilder( ApiClient::class )
			->disableOriginalConstructor()
			->getMock();
		$this->controller      = new AccountsRestController( $this->mock_api_client );

		$cache           = new DatabaseCache();
		$account_service = new Account(
			$this->mock_api_client,
			$cache,
			WooPayments::get_action_scheduler_service(),
			new OnboardingService( $this->mock_api_client, $cache, WooPayments::get_session_service() ),
			new RedirectService( $this->mock_api_client )
		);
		$account_service->clear_cache();
		WooPayments::set_account_service( $account_service );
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

		$response      = $this->controller->get_account_data();
		$response_data = $response->get_data();

		$this->assertSame( 200, $response->status );
		$this->assertTrue( $response_data['test_mode'] );
		$this->assertSame( 'complete', $response_data['status'] );
		// Pin the country code returned to REST clients independently of the account fixture.
		$this->assertSame( 'DE', $response_data['country'] );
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

		$response      = $this->controller->get_account_data();
		$response_data = $response->get_data();

		$this->assertSame( 200, $response->status );
		$this->assertTrue( $response_data['test_mode'] );
		$this->assertSame( 'NOACCOUNT', $response_data['status'] );
		$this->assertSame( 'CA', $response_data['country'] );
		$this->assertSame( 'CAD', $response_data['store_currencies']['default'] );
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

		$response      = $this->controller->get_account_data();
		$response_data = $response->get_data();

		$this->assertSame( 200, $response->status );
		$this->assertTrue( $response_data['test_mode'] );
		$this->assertSame( 'ONBOARDING_DISABLED', $response_data['status'] );
		$this->assertSame( 'CA', $response_data['country'] );
		$this->assertSame( 'CAD', $response_data['store_currencies']['default'] );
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

		$response      = $this->controller->get_account_data();
		$response_data = $response->get_data();

		$this->assertSame( 200, $response->status );
		$this->assertTrue( $response_data['test_mode'] );
		$this->assertFalse( $response_data['card_present_eligible'] );
	}
}
