<?php
/**
 * Class WC_REST_Payments_Settings_Controller_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\RestApi;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\CompatibilityService;
use Automattic\WooCommerce\Internal\WooPayments\Constants\CountryCode;
use Automattic\WooCommerce\Internal\WooPayments\Constants\PaymentMethod;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\RequestAccountCapability;
use Automattic\WooCommerce\Internal\WooPayments\DatabaseCache;
use Automattic\WooCommerce\Internal\WooPayments\DuplicatePaymentPreventionService;
use Automattic\WooCommerce\Internal\WooPayments\Service\DisputeReadinessService;
use Automattic\WooCommerce\Internal\WooPayments\DuplicatesDetectionService;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\UpePaymentMethod;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\AmazonPayDefinition;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\ApplePayDefinition;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\BancontactDefinition;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\BecsDefinition;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\CardDefinition;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\EpsDefinition;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\GooglePayDefinition;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\IdealDefinition;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\LinkDefinition;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\P24Definition;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\SepaDefinition;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Registry\PaymentMethodDefinitionRegistry;
use Automattic\WooCommerce\Internal\WooPayments\SessionRateLimiter;
use Automattic\WooCommerce\Internal\WooPayments\Account;
use Automattic\WooCommerce\Internal\WooPayments\ActionSchedulerService;
use Automattic\WooCommerce\Internal\WooPayments\CustomerService;
use Automattic\WooCommerce\Internal\WooPayments\Features;
use Automattic\WooCommerce\Internal\WooPayments\FraudService;
use Automattic\WooCommerce\Internal\WooPayments\Gateway;
use Automattic\WooCommerce\Internal\WooPayments\LocalizationService;
use Automattic\WooCommerce\Internal\WooPayments\OrderService;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethodPromotionsService;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\SettingsRestController;
use Automattic\WooCommerce\Internal\WooPayments\SessionService;
use Automattic\WooCommerce\Internal\WooPayments\TokenService;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\BlocksRestApiRegistrationPreventer;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use Closure;
use WP_Error;
use WP_REST_Request;

/**
 * WC_REST_Payments_Settings_Controller_Test unit tests.
 */
class SettingsRestControllerTest extends WooPaymentsUnitTestCase {

	/**
	 * Tested REST route.
	 * @var string
	 */
	protected static $settings_route;

	/**
	 * The system under test.
	 *
	 * @var SettingsRestController
	 */
	private $controller;

	/**
	 * Gateway.
	 *
	 * @var Gateway
	 */
	private $gateway;

	/**
	 * @var ApiClient|MockObject
	 */
	private $mock_api_client;

	/**
	 * Mock WC_Payments_Account.
	 *
	 * @var Account|MockObject
	 */
	private $mock_wcpay_account;

	/**
	 * Mock Duplicate_Payment_Prevention_Service.
	 *
	 * @var DuplicatesDetectionService|MockObject
	 */
	private $mock_duplicates_detection_service;

	/**
	 * @var DatabaseCache|MockObject
	 */
	private $mock_cache;

	/**
	 * WC_Payments_Localization_Service instance.
	 *
	 * @var LocalizationService|MockObject
	 */
	private $mock_localization_service;

	/**
	 * Mock Fraud Service.
	 *
	 * @var FraudService|MockObject
	 */
	private $mock_fraud_service;

	/**
	 * Mock WC_Payments_Session_Service.
	 *
	 * @var SessionService|MockObject
	 */
	private $mock_session_service;

	/**
	 * Mock PM Promotions Service.
	 *
	 * @var PaymentMethodPromotionsService|MockObject
	 */
	private $mock_pm_promotions_service;

	/**
	 * Domestic currency.
	 *
	 * @var string
	 */
	private $domestic_currency = 'usd';

	/**
	 * Backup of the original payment_gateway_map
	 *
	 * @var array
	 */
	private $original_payment_gateway_map;

	/**
	 * @var Gateway
	 */
	private $original_gateway;

	/**
	 * Pre-test setup
	 */
	public function set_up() {
		parent::set_up();
		$this->preserve_gateway_settings( WooPayments::get_gateway(), ...array_values( WooPayments::get_payment_gateway_map() ) );

		$this->reset_payment_method_registry();

		$this->original_gateway             = WooPayments::get_gateway();
		$this->original_payment_gateway_map = $this->get_payment_gateway_map();

		self::$settings_route = '/wc/v3/' . ( $this->is_wpcom() ? 'sites/3/' : '' ) . 'payments/settings';

		require_once __DIR__ . '/../Helpers/BlocksRestApiRegistrationPreventer.php';
		BlocksRestApiRegistrationPreventer::prevent();

		wp_set_current_user( 1 );

		$this->_cache     = WooPayments::get_database_cache();
		$this->mock_cache = $this->createMock( DatabaseCache::class );
		WooPayments::set_database_cache( $this->mock_cache );

		$this->mock_api_client = $this->getMockBuilder( ApiClient::class )
			->disableOriginalConstructor()
			->getMock();

		$this->mock_wcpay_account                = $this->createMock( Account::class );
		$this->mock_session_service              = $this->createMock( SessionService::class );
		$order_service                           = new OrderService( $this->mock_api_client );
		$customer_service                        = new CustomerService( $this->mock_api_client, $this->mock_wcpay_account, $this->mock_session_service, $order_service );
		$token_service                           = new TokenService( $this->mock_api_client, $customer_service );
		$compatibility_service                   = new CompatibilityService( $this->mock_api_client );
		$action_scheduler_service                = new ActionSchedulerService( $this->mock_api_client, $order_service, $compatibility_service );
		$mock_rate_limiter                       = $this->createMock( SessionRateLimiter::class );
		$mock_dpps                               = $this->createMock( DuplicatePaymentPreventionService::class );
		$this->mock_localization_service         = $this->createMock( LocalizationService::class );
		$this->mock_fraud_service                = $this->createMock( FraudService::class );
		$this->mock_duplicates_detection_service = $this->createMock( DuplicatesDetectionService::class );
		$this->mock_pm_promotions_service        = $this->createMock( PaymentMethodPromotionsService::class );

		$mock_payment_methods = [];

		$payment_method_definitions = [
			CardDefinition::class,
			AmazonPayDefinition::class,
			ApplePayDefinition::class,
			BancontactDefinition::class,
			BecsDefinition::class,
			EpsDefinition::class,
			GooglePayDefinition::class,
			IdealDefinition::class,
			LinkDefinition::class,
			P24Definition::class,
			SepaDefinition::class,
		];

		$mock_cc_payment_method = $this->getMockBuilder( UpePaymentMethod::class )
			->setConstructorArgs( [ $token_service, CardDefinition::class ] )
			->onlyMethods( [ 'is_subscription_item_in_cart' ] )
			->getMock();
		$mock_cc_payment_method->expects( $this->any() )
			->method( 'is_subscription_item_in_cart' )
			->will( $this->returnValue( false ) );

		$registry = PaymentMethodDefinitionRegistry::instance();
		foreach ( $payment_method_definitions as $definition_class ) {
			$registry->register_payment_method( $definition_class );
		}

		foreach ( $payment_method_definitions as $definition_class ) {
			$mock_payment_method_instance = $this->getMockBuilder( UpePaymentMethod::class )
				->setConstructorArgs( [ $token_service, $definition_class ] )
				->onlyMethods( [ 'is_subscription_item_in_cart' ] )
				->getMock();
			$mock_payment_method_instance->expects( $this->any() )
				->method( 'is_subscription_item_in_cart' )
				->will( $this->returnValue( false ) );

			$mock_payment_methods[ $mock_payment_method_instance->get_id() ] = $mock_payment_method_instance;
		}

		$this->mock_wcpay_account
			->method( 'get_account_default_currency' )
			->willReturn( $this->domestic_currency );

		$this->gateway    = new Gateway(
			$this->mock_api_client,
			$this->mock_wcpay_account,
			$customer_service,
			$token_service,
			$action_scheduler_service,
			$mock_cc_payment_method,
			$mock_payment_methods,
			$order_service,
			$mock_dpps,
			$this->mock_localization_service,
			$this->mock_fraud_service,
			$this->mock_duplicates_detection_service,
			$mock_rate_limiter
		);
		$this->controller = new SettingsRestController( $this->mock_api_client, $this->gateway, $this->mock_wcpay_account, $this->mock_pm_promotions_service );

		$this->mock_api_client
			->method( 'is_server_connected' )
			->willReturn( true );

		$this->mock_wcpay_account
			->expects( $this->any() )
			->method( 'get_fees' )
			->willReturn( $mock_payment_methods );

		$this->mock_wcpay_account
			->expects( $this->any() )
			->method( 'is_card_present_eligible' )
			->willReturn( true );

		$this->mock_wcpay_account
			->expects( $this->any() )
			->method( 'get_is_live' )
			->willReturn( true );
	}

	public function tear_down() {
		parent::tear_down();
		BlocksRestApiRegistrationPreventer::stop_preventing();
		WooPayments::set_database_cache( $this->_cache );
		$this->set_payment_gateway_map( $this->original_payment_gateway_map );
		WooPayments::set_gateway( $this->original_gateway );
	}

	public function test_get_settings_fails_if_user_cannot_manage_woocommerce() {
		$response = rest_do_request( new WP_REST_Request( 'GET', self::$settings_route ) );
		$this->assertSame( 200, $response->get_status() );

		$cb = $this->create_manage_woocommerce_cap_denial();
		add_filter( 'user_has_cap', $cb );
		try {
			$response = rest_do_request( new WP_REST_Request( 'GET', self::$settings_route ) );
			$this->assertSame( 403, $response->get_status() );
		} finally {
			remove_filter( 'user_has_cap', $cb );
		}
	}

	public function test_get_settings_returns_enabled_payment_method_ids() {
		$this->mock_localization_service->method( 'get_country_locale_data' )->willReturn(
			[
				'currency_code' => 'usd',
			]
		);

		$response           = $this->controller->get_settings();
		$enabled_method_ids = $response->get_data()['enabled_payment_method_ids'];

		$this->assertEquals(
			[ PaymentMethod::CARD ],
			$enabled_method_ids
		);
	}

	public function test_get_settings_returns_available_payment_method_ids() {
		$this->mock_localization_service->method( 'get_country_locale_data' )->willReturn(
			[
				'currency_code' => 'usd',
			]
		);
		$response             = $this->controller->get_settings();
		$available_method_ids = $response->get_data()['available_payment_method_ids'];

		$expected_method_ids = [
			PaymentMethod::AMAZON_PAY,
			PaymentMethod::CARD,
			PaymentMethod::BECS,
			PaymentMethod::BANCONTACT,
			PaymentMethod::EPS,
			PaymentMethod::IDEAL,
			PaymentMethod::SEPA,
			PaymentMethod::P24,
			PaymentMethod::LINK,
			PaymentMethod::APPLE_PAY,
			PaymentMethod::GOOGLE_PAY,
		];

		sort( $expected_method_ids );
		sort( $available_method_ids );

		$this->assertEquals(
			$expected_method_ids,
			$available_method_ids
		);
	}

	public function test_get_settings_request_returns_test_mode_flag() {
		$this->mock_localization_service->method( 'get_country_locale_data' )->willReturn(
			[
				'currency_code' => 'usd',
			]
		);
		WooPayments::mode()->dev();
		$this->assertEquals( true, $this->controller->get_settings()->get_data()['is_test_mode_enabled'] );

		$this->gateway->update_option( 'test_mode', 'no' );
		$this->assertEquals( true, $this->controller->get_settings()->get_data()['is_test_mode_enabled'] );

		WooPayments::mode()->test();
		$this->assertEquals( true, $this->controller->get_settings()->get_data()['is_test_mode_enabled'] );

		WooPayments::mode()->live();
		$this->assertEquals( false, $this->controller->get_settings()->get_data()['is_test_mode_enabled'] );
	}

	public function test_get_settings_returns_if_wcpay_is_enabled() {
		$this->mock_localization_service->method( 'get_country_locale_data' )->willReturn(
			[
				'currency_code' => 'usd',
			]
		);
		$this->gateway->enable();
		$response = $this->controller->get_settings();
		$this->assertTrue( $response->get_data()['is_wcpay_enabled'] );

		$this->gateway->disable();
		$response = $this->controller->get_settings();
		$this->assertFalse( $response->get_data()['is_wcpay_enabled'] );
	}

	public function test_get_settings_without_error_when_faulty_enabled_payment_methods() {
		$this->mock_localization_service->method( 'get_country_locale_data' )->willReturn(
			[
				'currency_code' => 'usd',
			]
		);
		$this->capture_option_cache( $this->gateway->get_option_key() );
		$this->restore_captured_option_cache_on_tear_down();
		$this->gateway->update_option( 'upe_enabled_payment_method_ids', [ PaymentMethod::CARD, PaymentMethod::LINK ] );
		// Pin the method IDs returned by the gateway after the settings change.
		$this->assertSame( [ 'card', 'link' ], $this->gateway->get_upe_enabled_payment_method_ids() );

		$exclude_link = static function ( array $methods ): array {
			return array_diff( $methods, [ PaymentMethod::LINK ] );
		};
		add_filter( 'wcpay_upe_available_payment_methods', $exclude_link );
		try {
			$response = $this->controller->get_settings();
		} finally {
			remove_filter( 'wcpay_upe_available_payment_methods', $exclude_link );
		}

		$this->assertSame( 200, $response->get_status() );
		$this->assertContains( 'card', $response->get_data()['available_payment_method_ids'] );
		$this->assertNotContains( 'link', $response->get_data()['available_payment_method_ids'] );
		$this->assertSame( [ 'card' ], $response->get_data()['enabled_payment_method_ids'] );
	}

	public function test_update_settings_enables_wcpay() {
		$request = new WP_REST_Request();
		$request->set_param( 'is_wcpay_enabled', true );

		$this->controller->update_settings( $request );

		$this->assertTrue( $this->gateway->is_enabled() );
	}

	public function test_update_settings_disables_wcpay() {
		$request = new WP_REST_Request();
		$request->set_param( 'is_wcpay_enabled', false );

		$this->controller->update_settings( $request );

		$this->assertFalse( $this->gateway->is_enabled() );
	}

	public function test_update_settings_does_not_toggle_is_wcpay_enabled_if_not_supplied() {
		$status_before_request = $this->gateway->is_enabled();

		$request = new WP_REST_Request();

		$this->controller->update_settings( $request );

		$this->assertEquals( $status_before_request, $this->gateway->is_enabled() );
	}

	public function test_update_settings_returns_error_on_non_bool_is_wcpay_enabled_value() {
		$request = new WP_REST_Request( 'POST', self::$settings_route );
		$request->set_param( 'is_wcpay_enabled', 'foo' );

		$response = rest_do_request( $request );

		$this->assertEquals( 400, $response->get_status() );
	}

	/**
	 * The controller and registry use the same card instance when saving settings.
	 */
	private function use_local_card_gateway(): void {
		$gateway_map                         = WooPayments::get_payment_gateway_map();
		$gateway_map[ PaymentMethod::CARD ] = $this->gateway;
		$this->set_payment_gateway_map( $gateway_map );
		WooPayments::set_gateway( $this->gateway );
	}

	public function test_update_settings_saves_enabled_payment_methods() {
		$this->use_local_card_gateway();
		$this->gateway->update_option( 'upe_enabled_payment_method_ids', [ PaymentMethod::CARD ] );

		$this->mock_wcpay_request( RequestAccountCapability::class, 1, null, [ 'status' => 'pending' ] );

		$request = new WP_REST_Request();

		$request->set_param( 'enabled_payment_method_ids', [ PaymentMethod::CARD, PaymentMethod::IDEAL ] );

		$this->controller->update_settings( $request );

		$stored_settings = get_option( 'woocommerce_woocommerce_payments_settings' );
		$this->assertSame( [ 'card', 'ideal' ], $stored_settings['upe_enabled_payment_method_ids'] );
		$this->assertSame( [ 'card', 'ideal' ], WooPayments::get_gateway()->get_option( 'upe_enabled_payment_method_ids' ) );
	}

	public function test_update_settings_requests_capability_absent_from_cached_account_data() {
		// On a fresh account the cached account data does not enumerate every capability.
		// Enabling such a method must still request its capability from the server, otherwise
		// it shows as enabled in settings while never being activated on the account.
		WooPayments::get_gateway()->update_option( 'upe_enabled_payment_method_ids', [ PaymentMethod::CARD ] );

		$this->mock_wcpay_account
			->method( 'get_cached_account_data' )
			->willReturn(
				[
					'capabilities' => [ 'card_payments' => 'active' ],
				]
			);

		$capability_request = $this->mock_wcpay_request( RequestAccountCapability::class, 1, null, [ 'status' => 'pending' ] );
		$capability_request->expects( $this->once() )->method( 'set_capability_id' )->with( 'ideal_payments' );
		$capability_request->expects( $this->once() )->method( 'set_requested' )->with( true );

		$request = new WP_REST_Request();
		$request->set_param( 'enabled_payment_method_ids', [ PaymentMethod::CARD, PaymentMethod::IDEAL ] );

		$this->controller->update_settings( $request );
	}

	public function test_update_settings_calls_promotion_activation_for_newly_enabled_payment_methods() {
		// Set up initial state: CARD is already enabled.
		WooPayments::get_gateway()->update_option( 'upe_enabled_payment_method_ids', [ PaymentMethod::CARD ] );

		// Create a mock that expects maybe_activate_promotion_for_payment_method to be called only for IDEAL (the newly enabled method).
		$mock_pm_promotions_service = $this->createMock( PaymentMethodPromotionsService::class );
		$mock_pm_promotions_service->expects( $this->once() )
			->method( 'maybe_activate_promotion_for_payment_method' )
			->with( PaymentMethod::IDEAL );

		$this->mock_wcpay_request( RequestAccountCapability::class, 1, null, [ 'status' => 'pending' ] );

		// Create controller with the specific mock.
		$controller = new SettingsRestController(
			$this->mock_api_client,
			$this->gateway,
			$this->mock_wcpay_account,
			$mock_pm_promotions_service
		);

		$request = new WP_REST_Request();
		$request->set_param( 'enabled_payment_method_ids', [ PaymentMethod::CARD, PaymentMethod::IDEAL ] );

		$controller->update_settings( $request );
	}

	public function test_update_settings_does_not_call_promotion_activation_when_no_new_payment_methods() {
		// Set up initial state: CARD is already enabled.
		WooPayments::get_gateway()->update_option( 'upe_enabled_payment_method_ids', [ PaymentMethod::CARD ] );

		// Create a mock that expects maybe_activate_promotion_for_payment_method to never be called.
		$mock_pm_promotions_service = $this->createMock( PaymentMethodPromotionsService::class );
		$mock_pm_promotions_service->expects( $this->never() )
			->method( 'maybe_activate_promotion_for_payment_method' );

		// Create controller with the specific mock.
		$controller = new SettingsRestController(
			$this->mock_api_client,
			$this->gateway,
			$this->mock_wcpay_account,
			$mock_pm_promotions_service
		);

		$request = new WP_REST_Request();
		// Request with the same enabled payment methods (no change).
		$request->set_param( 'enabled_payment_method_ids', [ PaymentMethod::CARD ] );

		$controller->update_settings( $request );
	}

	public function test_update_settings_fails_if_user_cannot_manage_woocommerce() {
		$cb = $this->create_manage_woocommerce_cap_denial();
		add_filter( 'user_has_cap', $cb );
		try {
			$response = rest_do_request( new WP_REST_Request( 'POST', self::$settings_route ) );
			$this->assertSame( 403, $response->get_status() );
		} finally {
			remove_filter( 'user_has_cap', $cb );
		}

		$request = new WP_REST_Request( 'POST', self::$settings_route );
		$request->set_param( 'is_wcpay_enabled', true );
		$request->set_param( 'enabled_payment_method_ids', [ PaymentMethod::CARD ] );

		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );

		$response = rest_do_request( new WP_REST_Request( 'POST', self::$settings_route ) );
		$this->assertSame( 200, $response->get_status() );
	}

	public function test_update_settings_enables_manual_capture() {
		$request = new WP_REST_Request();
		$request->set_param( 'is_manual_capture_enabled', true );

		$this->controller->update_settings( $request );

		$this->assertEquals( 'yes', $this->gateway->get_option( 'manual_capture' ) );
	}

	public function test_update_settings_manual_capture_keeps_payment_methods_with_capture_later_capability() {
		$this->use_local_card_gateway();
		$this->gateway->update_option( 'manual_capture', 'no' );
		$this->gateway->update_option( 'upe_enabled_payment_method_ids', [ PaymentMethod::CARD ] );

		$this->mock_wcpay_request( RequestAccountCapability::class, 1, null, [ 'status' => 'pending' ] );

		$request = new WP_REST_Request();
		$request->set_param( 'is_manual_capture_enabled', true );
		$request->set_param(
			'enabled_payment_method_ids',
			[ PaymentMethod::CARD, PaymentMethod::GOOGLE_PAY, PaymentMethod::AMAZON_PAY, PaymentMethod::IDEAL ]
		);

		$this->controller->update_settings( $request );

		$stored_settings = get_option( 'woocommerce_woocommerce_payments_settings' );
		$enabled_lists   = [
			'Stored methods'  => $stored_settings['upe_enabled_payment_method_ids'] ?? null,
			'Gateway methods' => WooPayments::get_gateway()->get_option( 'upe_enabled_payment_method_ids' ),
		];
		foreach ( $enabled_lists as $source => $methods ) {
			$this->assertIsArray( $methods, $source );
			$this->assertSame( [ 0, 1, 2 ], array_keys( $methods ), $source );
			sort( $methods, SORT_STRING );
			$this->assertSame( [ 'amazon_pay', 'card', 'google_pay' ], $methods, $source );
		}
	}

	public function test_update_settings_disables_manual_capture() {
		$request = new WP_REST_Request();
		$request->set_param( 'is_manual_capture_enabled', false );

		$this->controller->update_settings( $request );

		$this->assertEquals( 'no', $this->gateway->get_option( 'manual_capture' ) );
	}

	public function test_update_settings_does_not_toggle_is_manual_capture_enabled_if_not_supplied() {
		$status_before_request = $this->gateway->get_option( 'manual_capture' );

		$request = new WP_REST_Request();

		$this->controller->update_settings( $request );

		$this->assertEquals( $status_before_request, $this->gateway->get_option( 'manual_capture' ) );
	}

	public function test_update_settings_returns_error_on_non_bool_is_manual_capture_enabled_value() {
		$request = new WP_REST_Request( 'POST', self::$settings_route );
		$request->set_param( 'is_manual_capture_enabled', 'foo' );

		$response = rest_do_request( $request );

		$this->assertEquals( 400, $response->get_status() );
	}

	public function test_update_settings_saves_debug_log() {
		$this->assertEquals( 'no', $this->gateway->get_option( 'enable_logging' ) );

		$request = new WP_REST_Request();
		$request->set_param( 'is_debug_log_enabled', true );

		$this->controller->update_settings( $request );

		$this->assertEquals( 'yes', $this->gateway->get_option( 'enable_logging' ) );
	}

	public function test_get_settings_returns_fraud_prevention_proxy_support_default_true() {
		$this->assertTrue( $this->controller->get_settings()->get_data()['fraud_prevention_proxy_support'] );
	}

	public function test_update_settings_saves_fraud_prevention_proxy_support_false() {
		$request = new WP_REST_Request();
		$request->set_param( 'fraud_prevention_proxy_support', false );

		$this->controller->update_settings( $request );

		$this->assertEquals( 'no', $this->gateway->get_option( 'fraud_prevention_proxy_support' ) );
		$this->assertFalse( $this->controller->get_settings()->get_data()['fraud_prevention_proxy_support'] );
	}

	public function test_update_settings_saves_fraud_prevention_proxy_support_true() {
		$this->gateway->update_option( 'fraud_prevention_proxy_support', 'no' );

		$request = new WP_REST_Request();
		$request->set_param( 'fraud_prevention_proxy_support', true );

		$this->controller->update_settings( $request );

		$this->assertEquals( 'yes', $this->gateway->get_option( 'fraud_prevention_proxy_support' ) );
		$this->assertTrue( $this->controller->get_settings()->get_data()['fraud_prevention_proxy_support'] );
	}

	public function test_update_settings_leaves_fraud_prevention_proxy_support_when_not_supplied() {
		$this->gateway->update_option( 'fraud_prevention_proxy_support', 'no' );

		$this->controller->update_settings( new WP_REST_Request() );

		$this->assertEquals( 'no', $this->gateway->get_option( 'fraud_prevention_proxy_support' ) );
	}

	public function test_update_settings_returns_error_on_non_bool_fraud_prevention_proxy_support() {
		$request = new WP_REST_Request( 'POST', self::$settings_route );
		$request->set_param( 'fraud_prevention_proxy_support', 'maybe' );

		$response = rest_do_request( $request );

		$this->assertEquals( 400, $response->get_status() );
	}

	public function test_update_settings_does_not_save_debug_log_when_dev_mode_enabled() {
		WooPayments::mode()->dev();
		$this->assertEquals( 'no', $this->gateway->get_option( 'enable_logging' ) );

		$request = new WP_REST_Request();
		$request->set_param( 'is_debug_log_enabled', true );

		$this->controller->update_settings( $request );

		$this->assertEquals( 'no', $this->gateway->get_option( 'enable_logging' ) );
		WooPayments::mode()->live();
	}

	public function test_update_settings_saves_test_mode() {
		$this->assertEquals( 'no', $this->gateway->get_option( 'test_mode' ) );

		$request = new WP_REST_Request();
		$request->set_param( 'is_test_mode_enabled', true );

		$this->controller->update_settings( $request );

		$this->assertEquals( 'yes', $this->gateway->get_option( 'test_mode' ) );
	}

	public function test_update_settings_does_not_save_test_mode_when_dev_mode_enabled() {
		WooPayments::mode()->dev();
		$this->assertEquals( 'no', $this->gateway->get_option( 'test_mode' ) );
		$this->assertEquals( true, WooPayments::mode()->is_test() );

		$request = new WP_REST_Request();
		$request->set_param( 'is_test_mode_enabled', true );

		$this->controller->update_settings( $request );

		$this->assertEquals( 'no', $this->gateway->get_option( 'test_mode' ) );
		$this->assertEquals( true, WooPayments::mode()->is_test() );

		WooPayments::mode()->live();
	}

	public function test_update_settings_saves_account() {
		$this->mock_wcpay_account->expects( $this->once() )
			->method( 'update_stripe_account' )
			->with(
				$this->equalTo(
					[
						'statement_descriptor'            => 'test statement descriptor',
						'business_name'                   => 'test business_name',
						'business_url'                    => 'test business_url',
						'business_support_address'        => 'test business_support_address',
						'business_support_email'          => 'test business_support_email',
						'business_support_phone'          => 'test business_support_phone',
						'branding_logo'                   => 'test branding_logo',
						'branding_icon'                   => 'test branding_icon',
						'branding_primary_color'          => 'test branding_primary_color',
						'branding_secondary_color'        => 'test branding_secondary_color',
						'deposit_schedule_interval'       => 'test deposit_schedule_interval',
						'deposit_schedule_weekly_anchor'  => 'test deposit_schedule_weekly_anchor',
						'deposit_schedule_monthly_anchor' => 'test deposit_schedule_monthly_anchor',
					]
				)
			);

		$request = new WP_REST_Request();
		$request->set_param( 'account_statement_descriptor', 'test statement descriptor' );
		$request->set_param( 'account_business_name', 'test business_name' );
		$request->set_param( 'account_business_url', 'test business_url' );
		$request->set_param( 'account_business_support_address', 'test business_support_address' );
		$request->set_param( 'account_business_support_email', 'test business_support_email' );
		$request->set_param( 'account_business_support_phone', 'test business_support_phone' );
		$request->set_param( 'account_branding_logo', 'test branding_logo' );
		$request->set_param( 'account_branding_icon', 'test branding_icon' );
		$request->set_param( 'account_branding_primary_color', 'test branding_primary_color' );
		$request->set_param( 'account_branding_secondary_color', 'test branding_secondary_color' );
		$request->set_param( 'deposit_schedule_interval', 'test deposit_schedule_interval' );
		$request->set_param( 'deposit_schedule_weekly_anchor', 'test deposit_schedule_weekly_anchor' );
		$request->set_param( 'deposit_schedule_monthly_anchor', 'test deposit_schedule_monthly_anchor' );

		$this->controller->update_settings( $request );
	}

	public function test_update_settings_updates_account_cache_and_clears_descriptor_confirmation() {
		update_option(
			DisputeReadinessService::STATEMENT_DESCRIPTOR_CONFIRMATION_OPTION,
			[
				'confirmed'             => true,
				'normalized_descriptor' => 'olddescriptor',
			]
		);

		$this->mock_wcpay_account->expects( $this->once() )
			->method( 'update_stripe_account' )
			->with( [ 'statement_descriptor' => 'MY STORE' ] );
		$this->mock_wcpay_account->expects( $this->once() )
			->method( 'update_account_data' )
			->with( 'statement_descriptor', 'MY STORE' );

		$request = new WP_REST_Request();
		$request->set_param( 'account_statement_descriptor', 'MY STORE' );

		$this->controller->update_settings( $request );

		$this->assertFalse( get_option( DisputeReadinessService::STATEMENT_DESCRIPTOR_CONFIRMATION_OPTION ) );
	}

	public function test_update_settings_returns_field_targeted_error_when_error_param_maps_to_setting() {
		$this->mock_wcpay_account
			->method( 'update_stripe_account' )
			->willReturn(
				new WP_Error(
					'wcpay_failed_to_update_stripe_account',
					'Invalid Japanese phone number.',
					[ 'param' => 'business_support_phone' ]
				)
			);

		$request = new WP_REST_Request();
		$request->set_param( 'account_business_support_phone', '+15555555555' );

		$response = $this->controller->update_settings( $request );
		$data     = $response->get_data();

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'wcpay_server_error', $data['code'] );
		$this->assertArrayNotHasKey( 'server_error', $data );
		$this->assertSame(
			'Invalid Japanese phone number.',
			$data['data']['details']['account_business_support_phone']['message']
		);
		$this->assertSame(
			'wcpay_failed_to_update_stripe_account',
			$data['data']['details']['account_business_support_phone']['code']
		);
		$this->assertSame(
			'Invalid Japanese phone number.',
			$data['data']['params']['account_business_support_phone']
		);
	}

	public function test_update_settings_falls_back_to_server_error_for_raw_stripe_param_form() {
		// The server resolves Stripe's raw bracketed params (e.g.
		// `business_profile[support_phone]`) to the request field name before responding.
		// If a raw form ever reaches this client unmapped, it must not be guessed at —
		// the legacy notice keeps the message visible.
		$this->mock_wcpay_account
			->method( 'update_stripe_account' )
			->willReturn(
				new WP_Error(
					'wcpay_failed_to_update_stripe_account',
					'Invalid Japanese phone number.',
					[ 'param' => 'business_profile[support_phone]' ]
				)
			);

		$request = new WP_REST_Request();
		$request->set_param( 'account_business_support_phone', '+15555555555' );

		$response = $this->controller->update_settings( $request );
		$data     = $response->get_data();

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'Invalid Japanese phone number.', $data['server_error'] );
		$this->assertArrayNotHasKey( 'details', $data['data'] ?? [] );
	}

	public function test_update_settings_falls_back_to_server_error_for_fields_without_inline_ui() {
		// `business_name` maps to the `account_business_name` setting, but no client
		// component renders its errors inline, so the legacy shape must be kept.
		$this->mock_wcpay_account
			->method( 'update_stripe_account' )
			->willReturn(
				new WP_Error(
					'wcpay_failed_to_update_stripe_account',
					'Invalid business name.',
					[ 'param' => 'business_name' ]
				)
			);

		$request = new WP_REST_Request();
		$request->set_param( 'account_business_name', 'Some name' );

		$response = $this->controller->update_settings( $request );
		$data     = $response->get_data();

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'Invalid business name.', $data['server_error'] );
		$this->assertArrayNotHasKey( 'details', $data['data'] ?? [] );
	}

	public function test_update_settings_falls_back_to_server_error_when_stripe_param_does_not_map() {
		$this->mock_wcpay_account
			->method( 'update_stripe_account' )
			->willReturn(
				new WP_Error(
					'wcpay_failed_to_update_stripe_account',
					'Account is restricted.',
					[ 'param' => 'unrelated_field' ]
				)
			);

		$request = new WP_REST_Request();
		$request->set_param( 'account_business_support_phone', '+15555555555' );

		$response = $this->controller->update_settings( $request );
		$data     = $response->get_data();

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'Account is restricted.', $data['server_error'] );
		$this->assertArrayNotHasKey( 'details', $data['data'] ?? [] );
	}

	public function test_update_settings_falls_back_to_server_error_when_no_param_provided() {
		$this->mock_wcpay_account
			->method( 'update_stripe_account' )
			->willReturn(
				new WP_Error(
					'wcpay_failed_to_update_stripe_account',
					'Generic Stripe failure.'
				)
			);

		$request = new WP_REST_Request();
		$request->set_param( 'account_business_support_phone', '+15555555555' );

		$response = $this->controller->update_settings( $request );
		$data     = $response->get_data();

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'Generic Stripe failure.', $data['server_error'] );
		$this->assertArrayNotHasKey( 'details', $data['data'] ?? [] );
	}

	public function test_update_settings_calls_store_setup_sync() {
		$this->mock_wcpay_account->expects( $this->once() )
			->method( 'store_setup_sync' );

		$request = new WP_REST_Request();
		$request->set_param( 'is_wcpay_enabled', true );

		$this->controller->update_settings( $request );
	}

	public function test_update_settings_saves_payment_request_button_theme() {
		$this->assertEquals( 'dark', $this->gateway->get_option( 'payment_request_button_theme' ) );

		$request = new WP_REST_Request();
		$request->set_param( 'payment_request_button_theme', 'light' );

		$this->controller->update_settings( $request );

		$this->assertEquals( 'light', $this->gateway->get_option( 'payment_request_button_theme' ) );
	}

	public function test_update_settings_saves_payment_request_button_size() {
		$this->assertEquals( 'medium', $this->gateway->get_option( 'payment_request_button_size' ) );

		$request = new WP_REST_Request();
		$request->set_param( 'payment_request_button_size', 'default' );

		$this->controller->update_settings( $request );

		$this->assertEquals( 'default', $this->gateway->get_option( 'payment_request_button_size' ) );
	}

	public function test_update_settings_saves_payment_request_button_type() {
		$this->assertEquals( 'default', $this->gateway->get_option( 'payment_request_button_type' ) );

		$request = new WP_REST_Request();
		$request->set_param( 'payment_request_button_type', 'book' );

		$this->controller->update_settings( $request );

		$this->assertEquals( 'book', $this->gateway->get_option( 'payment_request_button_type' ) );
	}

	public function test_update_settings_enables_express_checkout_in_payment_methods() {
		$request = new WP_REST_Request();
		$request->set_param( 'is_express_checkout_in_payment_methods_enabled', true );

		$this->controller->update_settings( $request );

		$this->assertEquals( 'yes', $this->gateway->get_option( 'express_checkout_in_payment_methods' ) );
	}

	public function test_update_settings_disables_express_checkout_in_payment_methods() {
		$request = new WP_REST_Request();
		$request->set_param( 'is_express_checkout_in_payment_methods_enabled', false );

		$this->controller->update_settings( $request );

		$this->assertEquals( 'no', $this->gateway->get_option( 'express_checkout_in_payment_methods' ) );
	}

	public function test_update_settings_does_not_toggle_express_checkout_in_payment_methods_if_not_supplied() {
		$this->gateway->update_option( 'express_checkout_in_payment_methods', 'yes' );
		$status_before_request = $this->gateway->get_option( 'express_checkout_in_payment_methods' );

		$request = new WP_REST_Request();

		$this->controller->update_settings( $request );

		$this->assertEquals( $status_before_request, $this->gateway->get_option( 'express_checkout_in_payment_methods' ) );
	}

	public function test_update_settings_does_not_save_account_if_not_supplied() {
		$request = new WP_REST_Request();

		$this->mock_wcpay_account->expects( $this->never() )
			->method( 'update_stripe_account' )
			->with( $this->anything() );

		$this->controller->update_settings( $request );
	}

	public function test_update_settings_enables_saved_cards() {
		$request = new WP_REST_Request();
		$request->set_param( 'is_saved_cards_enabled', true );

		$this->controller->update_settings( $request );

		$this->assertEquals( 'yes', $this->gateway->get_option( 'saved_cards' ) );
	}

	public function test_update_settings_disables_saved_cards() {
		$request = new WP_REST_Request();
		$request->set_param( 'is_saved_cards_enabled', false );

		$this->controller->update_settings( $request );

		$this->assertEquals( 'no', $this->gateway->get_option( 'saved_cards' ) );
	}

	public function test_update_settings_disables_wcpay_subscriptions() {
		// Set initial value to enabled.
		$flag_name = Features::WCPAY_SUBSCRIPTIONS_FLAG_NAME;
		update_option( $flag_name, '1' );
		// Verify it was set correctly.
		$this->assertEquals( '1', get_option( $flag_name ) );

		// Mock store_setup_sync to avoid side effects.
		$this->mock_wcpay_account->expects( $this->once() )
			->method( 'store_setup_sync' );

		$request = new WP_REST_Request();
		$request->set_param( 'is_wcpay_subscriptions_enabled', false );

		$this->controller->update_settings( $request );

		$this->assertEquals( '0', get_option( $flag_name ) );
	}

	public function test_update_settings_does_not_enable_wcpay_subscriptions() {
		// Set initial value to disabled.
		update_option( Features::WCPAY_SUBSCRIPTIONS_FLAG_NAME, '0' );

		// Mock store_setup_sync to avoid side effects.
		$this->mock_wcpay_account->expects( $this->once() )
			->method( 'store_setup_sync' );

		$request = new WP_REST_Request();
		$request->set_param( 'is_wcpay_subscriptions_enabled', true );

		$this->controller->update_settings( $request );

		// Should remain disabled - feature is deprecated and cannot be re-enabled.
		$this->assertEquals( '0', get_option( Features::WCPAY_SUBSCRIPTIONS_FLAG_NAME ) );
	}

	public function test_update_settings_does_not_toggle_wcpay_subscriptions_if_not_supplied() {
		// Set initial value to enabled.
		update_option( Features::WCPAY_SUBSCRIPTIONS_FLAG_NAME, '1' );
		$status_before_request = get_option( Features::WCPAY_SUBSCRIPTIONS_FLAG_NAME );

		// Mock store_setup_sync to avoid side effects.
		$this->mock_wcpay_account->expects( $this->once() )
			->method( 'store_setup_sync' );

		$request = new WP_REST_Request();

		$this->controller->update_settings( $request );

		// Should remain unchanged when parameter is not supplied.
		$this->assertEquals( $status_before_request, get_option( Features::WCPAY_SUBSCRIPTIONS_FLAG_NAME ) );
	}

	public function deposit_schedules_data_provider() {
		return [
			[
				[ 'deposit_schedule_interval' => 'daily' ],
				[ 'deposit_schedule_interval' => 'daily' ],
				'manual',
			],
			[
				[
					'deposit_schedule_interval'      => 'weekly',
					'deposit_schedule_weekly_anchor' => 'tuesday',
				],
				[
					'deposit_schedule_interval'      => 'weekly',
					'deposit_schedule_weekly_anchor' => 'tuesday',
				],
			],
			[
				// If only the weekly anchor is sent through as an update, we should re-send through the previously set interval.
				[ 'deposit_schedule_weekly_anchor' => 'tuesday' ],
				[
					'deposit_schedule_interval'      => 'weekly',
					'deposit_schedule_weekly_anchor' => 'tuesday',
				],
				'weekly',
			],
			[
				[
					'deposit_schedule_interval'       => 'monthly',
					'deposit_schedule_monthly_anchor' => '3',
				],
				[
					'deposit_schedule_interval'       => 'monthly',
					'deposit_schedule_monthly_anchor' => '3',
				],
			],
			[
				// If only the monthly anchor is sent through as an update, we should re-send through the previously set interval.
				[ 'deposit_schedule_monthly_anchor' => '6' ],
				[
					'deposit_schedule_interval'       => 'monthly',
					'deposit_schedule_monthly_anchor' => '6',
				],
				'monthly',
			],
			[
				[ 'deposit_schedule_interval' => 'manual' ],
				[ 'deposit_schedule_interval' => 'manual' ],
			],
			[
				// we don't expect to send an update request if the settings match the current settings.
				[ 'deposit_schedule_interval' => 'daily' ],
				null,
				'daily',
			],
		];
	}

	/**
	 * @dataProvider deposit_schedules_data_provider
	 */
	public function test_update_account_deposit_schedule( $request_params, $expected_updates, $initial_period = '' ) {

		$this->mock_wcpay_account->method( 'get_deposit_schedule_interval' )->willReturn( $initial_period );
		$this->mock_wcpay_account->method( 'is_stripe_connected' )->willReturn( true );

		$request = new WP_REST_Request();
		foreach ( $request_params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		$this->mock_wcpay_account->expects( null === $expected_updates ? $this->never() : $this->once() )
			->method( 'update_stripe_account' )
			->with( $expected_updates );

		$this->controller->update_settings( $request );
	}


	/**
	 * @return Closure
	 */
	private function create_manage_woocommerce_cap_denial() {
		return static function ( $allcaps ) {
			$allcaps['manage_woocommerce'] = false;

			return $allcaps;
		};
	}

	public function test_get_settings_card_eligible_flag(): void {
		// Enable Cash on Delivery gateway for the purpose of this test.
		$cod_gateway          = WC()->payment_gateways()->payment_gateways()['cod'];
		$cod_gateway->enabled = 'yes';

		$this->mock_localization_service->method( 'get_country_locale_data' )->willReturn(
			[
				'currency_code' => 'usd',
			]
		);

		$response = $this->controller->get_settings();

		$this->assertArrayHasKey( 'is_card_present_eligible', $response->get_data() );
		$this->assertTrue( $response->get_data()['is_card_present_eligible'] );

		// Disable Cash on Delivery gateway.
		$cod_gateway->enabled = 'no';
	}

	public function test_get_settings_domestic_currency(): void {
		$this->mock_localization_service->method( 'get_country_locale_data' )->willReturn(
			[
				'currency_code' => $this->domestic_currency,
			]
		);
		$this->mock_wcpay_account
			->expects( $this->never() )
			->method( 'get_account_default_currency' );

		$response = $this->controller->get_settings();

		$this->assertArrayHasKey( 'account_domestic_currency', $response->get_data() );
		$this->assertSame( $this->domestic_currency, $response->get_data()['account_domestic_currency'] );
	}

	public function test_get_settings_domestic_currency_fallbacks_to_default_currency(): void {
		$this->mock_localization_service->method( 'get_country_locale_data' )->willReturn( [] );
		$this->mock_wcpay_account
			->expects( $this->once() )
			->method( 'get_account_default_currency' )
			->willReturn( $this->domestic_currency );
		$response = $this->controller->get_settings();

		$this->assertArrayHasKey( 'account_domestic_currency', $response->get_data() );
		$this->assertSame( $this->domestic_currency, $response->get_data()['account_domestic_currency'] );
	}

	public function test_get_settings_is_woopay_enabled_returns_true(): void {
		$current_platform_checkout = $this->gateway->get_option( 'platform_checkout' );

		$this->gateway->update_option( 'platform_checkout', 'yes' );
		$this->mock_cache->method( 'get' )->willReturn( [ 'platform_checkout_eligible' => true ] );

		$response = $this->controller->get_settings();

		$this->assertArrayHasKey( 'is_woopay_enabled', $response->get_data() );
		$this->assertTrue( $response->get_data()['is_woopay_enabled'] );
		$this->gateway->update_option( 'platform_checkout', $current_platform_checkout );
	}

	public function test_get_settings_is_woopay_enabled_returns_false_if_it_is_not_eligible(): void {
		$current_platform_checkout = $this->gateway->get_option( 'platform_checkout' );

		$this->gateway->update_option( 'platform_checkout', 'yes' );
		$this->mock_cache->method( 'get' )->willReturn( [ 'platform_checkout_eligible' => false ] );

		$response = $this->controller->get_settings();

		$this->assertArrayHasKey( 'is_woopay_enabled', $response->get_data() );
		$this->assertFalse( $response->get_data()['is_woopay_enabled'] );
		$this->gateway->update_option( 'platform_checkout', $current_platform_checkout );
	}

	public function test_get_settings_returns_express_checkout_in_payment_methods_enabled_true(): void {
		$this->gateway->update_option( 'express_checkout_in_payment_methods', 'yes' );

		$response = $this->controller->get_settings();

		$this->assertTrue( $response->get_data()['is_express_checkout_in_payment_methods_enabled'] );
	}

	public function test_get_settings_returns_express_checkout_in_payment_methods_enabled_false(): void {
		$this->gateway->update_option( 'express_checkout_in_payment_methods', 'no' );

		$response = $this->controller->get_settings();

		$this->assertFalse( $response->get_data()['is_express_checkout_in_payment_methods_enabled'] );
	}

	public function test_get_settings_returns_express_checkout_in_payment_methods_enabled_false_by_default(): void {
		$this->gateway->update_option( 'express_checkout_in_payment_methods', '' );

		$response = $this->controller->get_settings();

		$this->assertFalse( $response->get_data()['is_express_checkout_in_payment_methods_enabled'] );
	}

	/**
	 * Tests account business support address validator
	 *
	 * @dataProvider account_business_support_address_validation_provider
	 */
	public function test_validate_business_support_address( $value, $request, $param, $expected ) {
		$return = $this->controller->validate_business_support_address( $value, $request, $param );
		$this->assertEquals( $return, $expected );
	}

	/**
	 * Provider for test_validate_business_support_address.
	 * @return array[] test method params.
	 */
	public function account_business_support_address_validation_provider() {
		$request = new WP_REST_Request();
		return [
			[
				[
					'city'    => 'test city',
					'country' => CountryCode::UNITED_STATES,
				],
				$request,
				'account_business_support_address',
				true,
			],
			[
				[
					'invalid_param' => 'value',
				],
				$request,
				'account_business_support_address',
				new WP_Error( 'rest_invalid_pattern', 'Error: Invalid address format!' ),
			],
		];
	}

	/**
	 * Tests account business support email validator
	 *
	 * @dataProvider account_business_support_email_validation_provider
	 */
	public function test_validate_business_support_email( $value, $request, $param, $expected ) {
		$return = $this->controller->validate_business_support_email_address( $value, $request, $param );
		$this->assertEquals( $return, $expected );
	}

	/**
	 * Provider for test_validate_business_support_email.
	 * @return array[] test method params.
	 */
	public function account_business_support_email_validation_provider() {
		$request = new WP_REST_Request();
		return [
			[
				'test@test.com',
				$request,
				'account_business_support_email',
				true,
			],
			[
				'', // Empty value should trigger error.
				$request,
				'account_business_support_email',
				true,
			],
			[
				'test@test',
				$request,
				'account_business_support_email',
				new WP_Error( 'rest_invalid_pattern', 'Error: Invalid email address: test@test' ),
			],
		];
	}

	/**
	 * Tests account business support phone validator
	 *
	 * @dataProvider account_business_support_phone_validation_provider
	 */
	public function test_validate_business_support_phone( $value, $request, $param, $expected ) {
		$return = $this->controller->validate_business_support_phone( $value, $request, $param );
		$this->assertEquals( $return, $expected );
	}

	/**
	 * Provider for test_validate_business_support_phone.
	 * @return array[] test method params.
	 */
	public function account_business_support_phone_validation_provider() {
		$request = new WP_REST_Request();
		return [
			[
				'123-123456',
				$request,
				'account_business_support_phone',
				true,
			],
			[
				'', // Empty value should be allowed.
				$request,
				'account_business_support_phone',
				true,
			],
			[
				'123test',
				$request,
				'account_business_support_phone',
				new WP_Error( 'rest_invalid_pattern', 'Error: Invalid phone number: 123test' ),
			],
		];
	}

	/**
	 * Tests account communications email validator
	 *
	 * @dataProvider account_communications_email_validation_provider
	 */
	public function test_validate_account_communications_email( $value, $request, $param, $expected ) {
		$return = $this->controller->validate_account_communications_email( $value, $request, $param );
		$this->assertEquals( $return, $expected );
	}

	/**
	 * Provider for test_validate_account_communications_email.
	 * @return array[] test method params.
	 */
	public function account_communications_email_validation_provider() {
		$request = new WP_REST_Request();
		return [
			[
				'test@test.com',
				$request,
				'account_communications_email',
				true,
			],
			[
				'', // Empty value should trigger error.
				$request,
				'account_communications_email',
				new WP_Error( 'rest_invalid_pattern', 'Error: Communications email is required.' ),
			],
			[
				'invalid-email',
				$request,
				'account_communications_email',
				new WP_Error( 'rest_invalid_pattern', 'Error: Invalid email address: invalid-email' ),
			],
		];
	}

	public function test_get_settings_returns_account_communications_email() {
		$test_email = 'test@example.com';
		$this->mock_wcpay_account
			->method( 'is_stripe_connected' )
			->willReturn( true );
		$this->mock_wcpay_account
			->method( 'get_communications_email' )
			->willReturn( $test_email );

		$response = $this->controller->get_settings();

		$this->assertEquals( $test_email, $response->get_data()['account_communications_email'] );
	}

	public function test_update_is_payment_request_enabled_updates_google_pay_and_apple_pay() {
		$google_pay_gateway = $this->createMock( Gateway::class );
		$google_pay_gateway->expects( $this->once() )->method( 'enable' );

		$apple_pay_gateway = $this->createMock( Gateway::class );
		$apple_pay_gateway->expects( $this->once() )->method( 'enable' );

		$this->set_payment_gateway_map(
			[
				'google_pay' => $google_pay_gateway,
				'apple_pay'  => $apple_pay_gateway,
			]
		);

		$request = new WP_REST_Request();
		$request->set_param( 'is_payment_request_enabled', true );

		$this->controller->update_settings( $request );
	}

	public function test_update_is_payment_request_disabled_updates_google_pay_and_apple_pay() {
		$google_pay_gateway = $this->createMock( Gateway::class );
		$google_pay_gateway->expects( $this->once() )->method( 'disable' );

		$apple_pay_gateway = $this->createMock( Gateway::class );
		$apple_pay_gateway->expects( $this->once() )->method( 'disable' );

		$this->set_payment_gateway_map(
			[
				'google_pay' => $google_pay_gateway,
				'apple_pay'  => $apple_pay_gateway,
			]
		);

		$request = new WP_REST_Request();
		$request->set_param( 'is_payment_request_enabled', false );

		$this->controller->update_settings( $request );
	}

	public function test_get_is_payment_request_enabled_reads_from_google_pay() {
		$google_pay_gateway = $this->createMock( Gateway::class );
		$google_pay_gateway->expects( $this->once() )
			->method( 'is_enabled' )
			->willReturn( true );

		$this->set_payment_gateway_map( [ 'google_pay' => $google_pay_gateway ] );

		$request  = new WP_REST_Request();
		$response = $this->controller->get_settings( $request );
		$data     = $response->get_data();

		$this->assertTrue( $data['is_payment_request_enabled'] );
	}

	public function test_get_is_payment_request_enabled_falls_back_to_apple_pay() {
		$apple_pay_gateway = $this->createMock( Gateway::class );
		$apple_pay_gateway->expects( $this->once() )
			->method( 'is_enabled' )
			->willReturn( true );

		$this->set_payment_gateway_map( [ 'apple_pay' => $apple_pay_gateway ] );

		$request  = new WP_REST_Request();
		$response = $this->controller->get_settings( $request );
		$data     = $response->get_data();

		$this->assertTrue( $data['is_payment_request_enabled'] );
	}

	public function test_get_is_payment_request_enabled_returns_false_when_both_unavailable() {
		$this->set_payment_gateway_map( [] );

		$request  = new WP_REST_Request();
		$response = $this->controller->get_settings( $request );
		$data     = $response->get_data();

		$this->assertFalse( $data['is_payment_request_enabled'] );
	}

	/**
	 * @dataProvider provider_wrong_typed_params
	 */
	public function test_update_settings_rejects_wrong_typed_param( string $param, $value ) {
		$request = new WP_REST_Request( 'POST', self::$settings_route );
		$request->set_param( $param, $value );

		$response = rest_do_request( $request );

		$this->assertSame( 400, $response->get_status() );
		$this->assertArrayHasKey( $param, $response->get_data()['data']['params'] );
	}

	public function provider_wrong_typed_params(): array {
		return [
			'support email as array'        => [ 'account_business_support_email', [ 'test@test.com' ] ],
			'support phone as array'        => [ 'account_business_support_phone', [ '123-123456' ] ],
			'communications email as array' => [ 'account_communications_email', [ 'test@test.com' ] ],
			'support address as string'     => [ 'account_business_support_address', 'not an object' ],
		];
	}
}
