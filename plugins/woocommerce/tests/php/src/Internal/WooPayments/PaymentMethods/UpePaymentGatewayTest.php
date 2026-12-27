<?php
/**
 * Class WC_Payment_Gateway_WCPay_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\PaymentMethods;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\FraudService;
use Automattic\WooCommerce\Internal\WooPayments\Constants\CurrencyCode;
use Automattic\WooCommerce\Internal\WooPayments\Constants\OrderStatus;
use Automattic\WooCommerce\Internal\WooPayments\Constants\IntentStatus;
use Automattic\WooCommerce\Internal\WooPayments\Constants\PaymentMethod;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\GetIntention;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\GetSetupIntention;
use Automattic\WooCommerce\Internal\WooPayments\Exceptions\ProcessPaymentException;
use Automattic\WooCommerce\Internal\WooPayments\WooPay\WooPayUtilities;
use Automattic\WooCommerce\Internal\WooPayments\SessionRateLimiter;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\OrderHelper;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\IntentionHelper;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\TokenHelper;
use Automattic\WooCommerce\Internal\WooPayments\Account;
use Automattic\WooCommerce\Internal\WooPayments\ActionSchedulerService;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\Db;
use Automattic\WooCommerce\Internal\WooPayments\CustomerService;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\Http;
use Automattic\WooCommerce\Internal\WooPayments\Gateway;
use Automattic\WooCommerce\Internal\WooPayments\OrderService as WC_Payments_Order_Service;
use Automattic\WooCommerce\Internal\WooPayments\TokenService;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use Automattic\WooCommerce\Internal\WooPayments\DuplicatePaymentPreventionService;
use Automattic\WooCommerce\Internal\WooPayments\LocalizationService;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\CreateAndConfirmIntention;
use Automattic\WooCommerce\Internal\WooPayments\DatabaseCache;
use Automattic\WooCommerce\Internal\WooPayments\DuplicatesDetectionService;
use Automattic\WooCommerce\Internal\WooPayments\Service\Level3Service;
use Automattic\WooCommerce\Internal\WooPayments\Service\OrderService;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Registry\PaymentMethodDefinitionRegistry;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\UpePaymentMethod;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\WC_Helper_Site_Currency;

/**
 * WC_Payment_Gateway_WCPay unit tests
 */
class UpePaymentGatewayTest extends WooPaymentsUnitTestCase {

	const SAVED_CARD   = 'pm_selected_card';
	const OTHER_CARD   = 'pm_other_card';
	const WALLET_TOKEN = 'ctoken_google_pay_checkout';
	const ORDER_TOTAL  = '50.00';

	/**
	 * Mock site currency string
	 *
	 * @var string
	 */
	public static $mock_site_currency = '';

	/**
	 * System under test.
	 *
	 * @var Gateway
	 */
	private $mock_gateway;

	/**
	 * Mock WC_Payments_Customer_Service.
	 *
	 * @var CustomerService|MockObject
	 */
	private $mock_customer_service;

	/**
	 * Mock WC_Payments_Token_Service.
	 *
	 * @var TokenService|MockObject
	 */
	private $mock_token_service;

	/**
	 * Mock WC_Payments_API_Client.
	 *
	 * @var ApiClient|MockObject
	 */
	private $mock_api_client;

	/**
	 * Mock WC_Payments_Action_Scheduler_Service.
	 *
	 * @var ActionSchedulerService|MockObject
	 */
	private $mock_action_scheduler_service;

	/**
	 * Mock Session_Rate_Limiter.
	 *
	 * @var SessionRateLimiter|MockObject
	 */
	private $mock_rate_limiter;

	/**
	 * Mock WC_Payments_Order_Service.
	 *
	 * @var WC_Payments_Order_Service|MockObject
	 */
	private $mock_order_service;

	/**
	 * Array of mock UPE payment methods.
	 *
	 * @var array
	 */
	private $mock_payment_methods;

	/**
	 * Mock UPE payment method.
	 *
	 * @var UpePaymentMethod|MockObject
	 */
	private $mock_payment_method;

	/**
	 * WC_Payments_Account instance.
	 *
	 * @var Account
	 */
	private $mock_wcpay_account;

	/**
	 * WooPay_Utilities instance.
	 *
	 * @var WooPayUtilities
	 */
	private $mock_woopay_utilities;

	/**
	 * Duplicate_Payment_Prevention_Service instance.
	 * @var DuplicatePaymentPreventionService
	 */
	private $mock_dpps;

	/**
	 * @var string Mocked value of return_url.
	 */
	private $icon_url = 'test_icon_url';

	/**
	 * Mocked object to be used as response from process_payment_using_saved_method()
	 *
	 * @var array
	 */
	private $mock_payment_result = [
		'result'         => 'success',
		'payment_needed' => true,
		'redirect'       => 'testURL/key=mock_order_key',
	];

	/**
	 * WC_Payments_Localization_Service instance.
	 *
	 * @var LocalizationService
	 */
	private $mock_localization_service;

	/**
	 * Mock Fraud Service.
	 *
	 * @var FraudService|MockObject;
	 */
	private $mock_fraud_service;

	/**
	 * Mock Duplicates Detection Service.
	 *
	 * @var DuplicatesDetectionService
	 */
	private $mock_duplicates_detection_service;

	/**
	 * Pre-test setup
	 */
	public function set_up() {
		parent::set_up();

		$this->reset_payment_method_registry();

		// Arrange: Mock WC_Payments_API_Client so we can configure the
		// return value of create_and_confirm_intention().
		// Note that we cannot use createStub here since it's not defined in PHPUnit 6.5.
		$this->mock_api_client = $this->getMockBuilder( 'Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient' )
			->disableOriginalConstructor()
			->onlyMethods(
				[
					'get_payment_method',
					'is_server_connected',
					'get_timeline',
				]
			)
			->getMock();

		$this->mock_wcpay_account = $this->createMock( Account::class );
		$this->mock_wcpay_account->method( 'get_account_country' )->willReturn( 'US' );
		$this->mock_wcpay_account->method( 'get_account_default_currency' )->willReturn( CurrencyCode::UNITED_STATES_DOLLAR );

		// Mock the main class's cache service.
		$this->_cache     = WooPayments::get_database_cache();
		$this->mock_cache = $this->createMock( DatabaseCache::class );
		WooPayments::set_database_cache( $this->mock_cache );

		$payment_methods = [
			'link' => [
				'base' => 0.1,
			],
		];

		$this->mock_wcpay_account
			->expects( $this->any() )
			->method( 'get_fees' )
			->willReturn( $payment_methods );

		$this->mock_woopay_utilities = $this->createMock( WooPayUtilities::class );

		// Arrange: Mock WC_Payments_Customer_Service so its methods aren't called directly.
		$this->mock_customer_service = $this->getMockBuilder( 'Automattic\WooCommerce\Internal\WooPayments\CustomerService' )
			->disableOriginalConstructor()
			->getMock();

		// Arrange: Mock WC_Payments_Customer_Service so its methods aren't called directly.
		$this->mock_token_service = $this->getMockBuilder( 'Automattic\WooCommerce\Internal\WooPayments\TokenService' )
			->disableOriginalConstructor()
			->onlyMethods( [ 'add_payment_method_to_user' ] )
			->getMock();

		// Arrange: Mock WC_Payments_Action_Scheduler_Service so its methods aren't called directly.
		$this->mock_action_scheduler_service = $this->getMockBuilder( 'Automattic\WooCommerce\Internal\WooPayments\ActionSchedulerService' )
			->disableOriginalConstructor()
			->getMock();

		$this->mock_dpps = $this->createMock( DuplicatePaymentPreventionService::class );

		$this->mock_localization_service         = $this->createMock( LocalizationService::class );
		$this->mock_fraud_service                = $this->createMock( FraudService::class );
		$this->mock_duplicates_detection_service = $this->createMock( DuplicatesDetectionService::class );

		$this->mock_payment_methods = [];

		$payment_method_definitions = [
			\Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\AffirmDefinition::class,
			\Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\AfterpayDefinition::class,
			\Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\CardDefinition::class,
			\Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\BancontactDefinition::class,
			\Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\EpsDefinition::class,
			\Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\P24Definition::class,
			\Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\IdealDefinition::class,
			\Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\SepaDefinition::class,
			\Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\BecsDefinition::class,
			\Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\KlarnaDefinition::class,
			\Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\LinkDefinition::class,
		];

		$this->mock_rate_limiter = $this->createMock( SessionRateLimiter::class );

		$registry = PaymentMethodDefinitionRegistry::instance();
		foreach ( $payment_method_definitions as $definition_class ) {
			$registry->register_payment_method( $definition_class );
		}

		foreach ( $payment_method_definitions as $definition_class ) {
			$mock_payment_method = $this->getMockBuilder( UpePaymentMethod::class )
				->setConstructorArgs( [ $this->mock_token_service, $definition_class ] )
				->onlyMethods( [ 'is_subscription_item_in_cart', 'get_icon' ] )
				->getMock();
			$this->mock_payment_methods[ $mock_payment_method->get_id() ] = $mock_payment_method;
		}

		$this->mock_order_service = $this->getMockBuilder( WC_Payments_Order_Service::class )
			->setConstructorArgs(
				[
					$this->mock_api_client,
				]
			)
			->onlyMethods(
				[
					'get_payment_method_id_for_order',
				]
			)
			->getMock();

		$this->mock_payment_method = $this->getMockBuilder( UpePaymentMethod::class )
			->setConstructorArgs( [ $this->mock_token_service, \Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\CardDefinition::class ] )
			->onlyMethods( [ 'is_subscription_item_in_cart', 'get_icon' ] )
			->getMock();
		$this->mock_payment_methods[ $this->mock_payment_method->get_id() ] = $this->mock_payment_method;

		// Arrange: Mock WC_Payment_Gateway_WCPay so that some of its methods can be
		// mocked, and their return values can be used for testing.
		$this->mock_gateway = $this->getMockBuilder( Gateway::class )
			->setConstructorArgs(
				[
					$this->mock_api_client,
					$this->mock_wcpay_account,
					$this->mock_customer_service,
					$this->mock_token_service,
					$this->mock_action_scheduler_service,
					$this->mock_payment_method,
					$this->mock_payment_methods,
					$this->mock_order_service,
					$this->mock_dpps,
					$this->mock_localization_service,
					$this->mock_fraud_service,
					$this->mock_duplicates_detection_service,
					$this->mock_rate_limiter,
				]
			)
			->setMethods(
				[
					'manage_customer_details_for_order',
					'parent_process_payment',
					'get_upe_enabled_payment_method_statuses',
					'is_payment_recurring',
				]
			)
			->getMock();

		$this->mock_gateway
			->expects( $this->any() )
			->method( 'parent_process_payment' )
			->will(
				$this->returnValue( $this->mock_payment_result )
			);

		// Arrange: Define a $_POST array which includes the payment method,
		// so that get_payment_method_from_request() does not throw error.
		$_POST = [
			'wcpay-payment-method' => 'pm_mock',
			'payment_method'       => Gateway::GATEWAY_ID,
		];

		// Mock the level3 service to always return an empty array.
		$mock_level3_service = $this->createMock( Level3Service::class );
		$mock_level3_service->expects( $this->any() )
			->method( 'get_data_from_order' )
			->willReturn( [] );
		wcpay_get_test_container()->replace( Level3Service::class, $mock_level3_service );

		// Mock the order service to always return an empty array for meta.
		$mock_order_service = $this->createMock( OrderService::class );
		$mock_order_service->expects( $this->any() )
			->method( 'get_payment_metadata' )
			->willReturn( [] );
		wcpay_get_test_container()->replace( OrderService::class, $mock_order_service );
	}

	/**
	 * Cleanup after tests.
	 *
	 * @return void
	 */
	public function tear_down() {
		parent::tear_down();
		WooPayments::set_database_cache( $this->_cache );
		wcpay_get_test_container()->reset_all_replacements();
	}

	public function test_process_payment_returns_correct_redirect_when_using_saved_payment() {
		$shopper = wp_set_current_user( self::factory()->user->create( [ 'role' => 'customer' ] ) );
		TokenHelper::create_token( self::OTHER_CARD );
		$selected_token = TokenHelper::create_token( self::SAVED_CARD );
		$order          = $this->create_checkout_order( $shopper->ID );
		$_POST          = [
			'payment_method' => Gateway::GATEWAY_ID,
			'wc-' . Gateway::GATEWAY_ID . '-payment-token' => (string) $selected_token->get_id(),
		];

		$this->mock_gateway->expects( $this->once() )
			->method( 'manage_customer_details_for_order' )
			->willReturn( [ $shopper, 'cus_mock' ] );
		$sent = [];
		$this->intercept_checkout_intent(
			IntentionHelper::payment_intent_response( [ 'payment_method' => self::SAVED_CARD ] ),
			$sent
		);
		$this->set_cart_contains_subscription_items( false );

		$result = $this->mock_gateway->process_payment( $order->get_id() );

		$this->assertSame( 'success', $result['result'] );
		$this->assertSame( $order->get_checkout_order_received_url(), $result['redirect'] );
		$this->assertSame( 'pm_selected_card', $sent['payment_method'] );
		$saved_order   = wc_get_order( $order->get_id() );
		$order_service = WooPayments::get_order_service();
		$this->assertSame( 'completed', $saved_order->get_status() );
		$this->assertSame( 'pm_selected_card', $order_service->get_payment_method_id_for_order( $saved_order ) );
		$this->assertSame( 'pi_mock', $order_service->get_intent_id_for_order( $saved_order ) );
		$this->assertSame( 'pi_mock', $saved_order->get_transaction_id() );
		$this->assertSame( 'ch_mock', $order_service->get_charge_id_for_order( $saved_order ) );
		$this->assertSame( [ $selected_token->get_id() ], array_map( 'intval', $saved_order->get_payment_tokens() ) );
	}

	public function test_process_payment_returns_correct_redirect_when_using_payment_request() {
		$order = $this->create_checkout_order( 0 );
		$_POST = [
			'payment_method'                     => Gateway::GATEWAY_ID,
			'wcpay-confirmation-token'           => self::WALLET_TOKEN,
			'wcpay-express-payment-method-types' => wp_json_encode( [ PaymentMethod::CARD ] ),
		];

		$this->mock_gateway->expects( $this->once() )
			->method( 'manage_customer_details_for_order' )
			->willReturn( [ wp_get_current_user(), 'cus_mock' ] );
		$sent = [];
		$this->intercept_checkout_intent(
			IntentionHelper::payment_intent_response(
				[],
				[
					'type' => PaymentMethod::CARD,
					'card' => [
						'brand'  => 'visa',
						'last4'  => '4242',
						'wallet' => [ 'type' => PaymentMethod::GOOGLE_PAY ],
					],
				]
			),
			$sent
		);
		$this->set_cart_contains_subscription_items( false );

		$result = $this->mock_gateway->process_payment( $order->get_id() );

		$this->assertSame( 'success', $result['result'] );
		$this->assertSame( $order->get_checkout_order_received_url(), $result['redirect'] );
		$this->assertSame( 'ctoken_google_pay_checkout', $sent['confirmation_token'] );
		$this->assertSame( [ 'card' ], $sent['payment_method_types'] );
		$saved_order = wc_get_order( $order->get_id() );
		$this->assertSame( 'google_pay', $saved_order->get_meta( '_wcpay_express_checkout_payment_method' ) );
		$this->assertSame( 'woocommerce_payments', $saved_order->get_payment_method() );
	}

	public function test_process_redirect_payment_intent_processing() {
		$order               = OrderHelper::create_order();
		$order_id            = $order->get_id();
		$save_payment_method = false;
		$user                = wp_get_current_user();
		$intent_status       = IntentStatus::PROCESSING;
		$intent_metadata     = [ 'order_id' => (string) $order_id ];
		$charge_id           = 'ch_mock';
		$customer_id         = 'cus_mock';
		$intent_id           = 'pi_mock';
		$payment_method_id   = 'pm_mock';

		// Supply the order with the intent id so that it can be retrieved during the redirect payment processing.
		$order->update_meta_data( '_intent_id', $intent_id );
		$order->save();

		$payment_intent = IntentionHelper::create_intention(
			[
				'status'   => $intent_status,
				'metadata' => $intent_metadata,
			]
		);

		$this->mock_gateway->expects( $this->once() )
			->method( 'manage_customer_details_for_order' )
			->will(
				$this->returnValue( [ $user, $customer_id ] )
			);

		$request = $this->mock_wcpay_request( GetIntention::class, 1, $intent_id );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->will( $this->returnValue( $payment_intent ) );

		$this->set_cart_contains_subscription_items( false );

		$this->mock_gateway->process_redirect_payment( $order, $intent_id, $save_payment_method );

		$result_order = wc_get_order( $order_id );
		$note         = wc_get_order_notes(
			[
				'order_id' => $order_id,
				'limit'    => 1,
			]
		)[0];

		$this->assertStringContainsString( 'authorized', $note->content );
		$this->assertEquals( $intent_id, $result_order->get_meta( '_intent_id', true ) );
		$this->assertEquals( $charge_id, $result_order->get_meta( '_charge_id', true ) );
		$this->assertEquals( $intent_status, $result_order->get_meta( '_intention_status', true ) );
		$this->assertEquals( $payment_method_id, $result_order->get_meta( '_payment_method_id', true ) );
		$this->assertEquals( $customer_id, $result_order->get_meta( '_stripe_customer_id', true ) );
		$this->assertEquals( OrderStatus::ON_HOLD, $result_order->get_status() );
	}

	public function test_process_redirect_payment_intent_succeded() {
		$order               = OrderHelper::create_order();
		$order_id            = $order->get_id();
		$save_payment_method = false;
		$user                = wp_get_current_user();
		$intent_status       = IntentStatus::SUCCEEDED;
		$intent_metadata     = [ 'order_id' => (string) $order_id ];
		$charge_id           = 'ch_mock';
		$customer_id         = 'cus_mock';
		$intent_id           = 'pi_mock';
		$payment_method_id   = 'pm_mock';

		// Supply the order with the intent id so that it can be retrieved during the redirect payment processing.
		$order->update_meta_data( '_intent_id', $intent_id );
		$order->save();

		$payment_intent = IntentionHelper::create_intention(
			[
				'status'   => $intent_status,
				'metadata' => $intent_metadata,
			]
		);

		$this->mock_gateway->expects( $this->once() )
			->method( 'manage_customer_details_for_order' )
			->will(
				$this->returnValue( [ $user, $customer_id ] )
			);

		$request = $this->mock_wcpay_request( GetIntention::class, 1, $intent_id );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->will( $this->returnValue( $payment_intent ) );

		$this->set_cart_contains_subscription_items( false );

		$this->mock_gateway->process_redirect_payment( $order, $intent_id, $save_payment_method );

		$result_order = wc_get_order( $order_id );

		$this->assertEquals( $intent_id, $result_order->get_meta( '_intent_id', true ) );
		$this->assertEquals( $charge_id, $result_order->get_meta( '_charge_id', true ) );
		$this->assertEquals( $intent_status, $result_order->get_meta( '_intention_status', true ) );
		$this->assertEquals( $payment_method_id, $result_order->get_meta( '_payment_method_id', true ) );
		$this->assertEquals( $customer_id, $result_order->get_meta( '_stripe_customer_id', true ) );
		$this->assertEquals( OrderStatus::PROCESSING, $result_order->get_status() );
	}

	public function test_correct_payment_method_title_for_order() {
		$order = OrderHelper::create_order();

		$visa_credit_details       = [
			'type' => 'card',
			'card' => [
				'network' => 'visa',
				'funding' => 'credit',
			],
		];
		$visa_debit_details        = [
			'type' => 'card',
			'card' => [
				'network' => 'visa',
				'funding' => 'debit',
			],
		];
		$mastercard_credit_details = [
			'type' => 'card',
			'card' => [
				'network' => 'mastercard',
				'funding' => 'credit',
			],
		];
		$eps_details               = [
			'type' => 'eps',
		];
		$p24_details               = [
			'type' => 'p24',
		];
		$bancontact_details        = [
			'type' => 'bancontact',
		];
		$sepa_details              = [
			'type' => 'sepa_debit',
		];
		$ideal_details             = [
			'type' => 'ideal',
		];
		$becs_details              = [
			'type' => 'au_becs_debit',
		];

		$charge_payment_method_details = [
			$visa_credit_details,
			$visa_debit_details,
			$mastercard_credit_details,
			$bancontact_details,
			$eps_details,
			$p24_details,
			$ideal_details,
			$sepa_details,
			$becs_details,
		];

		$expected_payment_method_titles = [
			'Visa credit card',
			'Visa debit card',
			'Mastercard credit card',
			'Bancontact',
			'EPS',
			'Przelewy24 (P24)',
			'iDEAL | Wero',
			'SEPA Direct Debit',
			'BECS Direct Debit',
		];

		foreach ( $charge_payment_method_details as $i => $payment_method_details ) {
			$this->mock_gateway->set_payment_method_title_for_order( $order, $payment_method_details['type'], $payment_method_details );
			$this->assertEquals( $expected_payment_method_titles[ $i ], $order->get_payment_method_title() );
		}
	}

	public function test_payment_methods_show_correct_default_outputs() {
		$mock_token = TokenHelper::create_token( 'pm_mock' );
		$this->mock_token_service->expects( $this->any() )
			->method( 'add_payment_method_to_user' )
			->will(
				$this->returnValue( $mock_token )
			);

		$mock_user              = 'mock_user';
		$mock_payment_method_id = 'pm_mock';

		$mock_visa_details       = [
			'type' => 'card',
			'card' => [
				'network' => 'visa',
				'funding' => 'debit',
			],
		];
		$mock_mastercard_details = [
			'type' => 'card',
			'card' => [
				'network' => 'mastercard',
				'funding' => 'credit',
			],
		];
		$mock_p24_details        = [
			'type' => 'p24',
		];
		$mock_bancontact_details = [
			'type' => 'bancontact',
		];
		$mock_eps_details        = [
			'type' => 'eps',
		];
		$mock_sepa_details       = [
			'type' => 'sepa_debit',
		];
		$mock_ideal_details      = [
			'type' => 'ideal',
		];
		$mock_becs_details       = [
			'type' => 'au_becs_debit',
		];
		$mock_affirm_details     = [
			'type' => 'affirm',
		];
		$mock_afterpay_details   = [
			'type' => 'afterpay_clearpay',
		];

		$this->set_cart_contains_subscription_items( false );
		$card_method       = $this->mock_payment_methods['card'];
		$p24_method        = $this->mock_payment_methods['p24'];
		$bancontact_method = $this->mock_payment_methods['bancontact'];
		$eps_method        = $this->mock_payment_methods['eps'];
		$sepa_method       = $this->mock_payment_methods['sepa_debit'];
		$ideal_method      = $this->mock_payment_methods['ideal'];
		$becs_method       = $this->mock_payment_methods['au_becs_debit'];
		$affirm_method     = $this->mock_payment_methods['affirm'];
		$afterpay_method   = $this->mock_payment_methods['afterpay_clearpay'];

		$this->assertEquals( 'card', $card_method->get_id() );
		$this->assertEquals( 'Card', $card_method->get_title( 'US' ) );
		$this->assertEquals( 'Visa debit card', $card_method->get_title( 'US', $mock_visa_details ) );
		$this->assertEquals( 'Mastercard credit card', $card_method->get_title( 'US', $mock_mastercard_details ) );
		$this->assertTrue( $card_method->is_enabled_at_checkout( 'US' ) );
		$this->assertTrue( $card_method->is_reusable() );
		$this->assertEquals( $mock_token, $card_method->get_payment_token_for_user( $mock_user, $mock_payment_method_id ) );

		$this->assertEquals( 'p24', $p24_method->get_id() );
		$this->assertEquals( 'Przelewy24 (P24)', $p24_method->get_title( 'US' ) );
		$this->assertEquals( 'Przelewy24 (P24)', $p24_method->get_title( 'US', $mock_p24_details ) );
		$this->assertTrue( $p24_method->is_enabled_at_checkout( 'US' ) );
		$this->assertFalse( $p24_method->is_reusable() );

		$this->assertEquals( 'bancontact', $bancontact_method->get_id() );
		$this->assertEquals( 'Bancontact', $bancontact_method->get_title( 'US' ) );
		$this->assertEquals( 'Bancontact', $bancontact_method->get_title( 'US', $mock_bancontact_details ) );
		$this->assertTrue( $bancontact_method->is_enabled_at_checkout( 'US' ) );
		$this->assertFalse( $bancontact_method->is_reusable() );

		$this->assertEquals( 'eps', $eps_method->get_id() );
		$this->assertEquals( 'EPS', $eps_method->get_title( 'US' ) );
		$this->assertEquals( 'EPS', $eps_method->get_title( 'US', $mock_eps_details ) );
		$this->assertTrue( $eps_method->is_enabled_at_checkout( 'US' ) );
		$this->assertFalse( $eps_method->is_reusable() );

		$this->assertEquals( 'sepa_debit', $sepa_method->get_id() );
		$this->assertEquals( 'SEPA Direct Debit', $sepa_method->get_title( 'US' ) );
		$this->assertEquals( 'SEPA Direct Debit', $sepa_method->get_title( 'US', $mock_sepa_details ) );
		$this->assertTrue( $sepa_method->is_enabled_at_checkout( 'US' ) );
		$this->assertFalse( $sepa_method->is_reusable() );

		$this->assertEquals( 'ideal', $ideal_method->get_id() );
		$this->assertEquals( 'iDEAL | Wero', $ideal_method->get_title( 'US' ) );
		$this->assertEquals( 'iDEAL | Wero', $ideal_method->get_title( 'US', $mock_ideal_details ) );
		$this->assertTrue( $ideal_method->is_enabled_at_checkout( 'US' ) );
		$this->assertFalse( $ideal_method->is_reusable() );

		$this->assertEquals( 'au_becs_debit', $becs_method->get_id() );
		$this->assertEquals( 'BECS Direct Debit', $becs_method->get_title( 'US' ) );
		$this->assertEquals( 'BECS Direct Debit', $becs_method->get_title( 'US', $mock_becs_details ) );
		$this->assertTrue( $becs_method->is_enabled_at_checkout( 'US' ) );
		$this->assertFalse( $becs_method->is_reusable() );

		$this->assertSame( 'affirm', $affirm_method->get_id() );
		$this->assertSame( 'Affirm', $affirm_method->get_title( 'US' ) );
		$this->assertSame( 'Affirm', $affirm_method->get_title( 'US', $mock_affirm_details ) );
		$this->assertTrue( $affirm_method->is_enabled_at_checkout( 'US' ) );
		$this->assertFalse( $affirm_method->is_reusable() );

		$this->assertSame( 'afterpay_clearpay', $afterpay_method->get_id() );
		$this->assertSame( 'Afterpay', $afterpay_method->get_title( 'US' ) );
		$this->assertSame( 'Afterpay', $afterpay_method->get_title( 'US', $mock_afterpay_details ) );
		$this->assertSame( 'Allow customers to pay over time with Afterpay.', $afterpay_method->get_description( 'US' ) );
		$this->assertTrue( $afterpay_method->is_enabled_at_checkout( 'US' ) );
		$this->assertFalse( $afterpay_method->is_reusable() );
		$this->assertSame( 'Clearpay', $afterpay_method->get_title( 'GB' ) );
		$this->assertSame( 'Clearpay', $afterpay_method->get_title( 'GB', $mock_afterpay_details ) );
		$this->assertTrue( $afterpay_method->is_enabled_at_checkout( 'GB' ) );
	}

	public function test_only_reusabled_payment_methods_enabled_with_subscription_item_present() {
		$this->set_cart_contains_subscription_items( true );

		$card_method       = $this->mock_payment_methods['card'];
		$bancontact_method = $this->mock_payment_methods['bancontact'];
		$eps_method        = $this->mock_payment_methods['eps'];
		$sepa_method       = $this->mock_payment_methods['sepa_debit'];
		$p24_method        = $this->mock_payment_methods['p24'];
		$ideal_method      = $this->mock_payment_methods['ideal'];
		$becs_method       = $this->mock_payment_methods['au_becs_debit'];
		$affirm_method     = $this->mock_payment_methods['affirm'];
		$afterpay_method   = $this->mock_payment_methods['afterpay_clearpay'];

		$this->assertTrue( $card_method->is_enabled_at_checkout( 'US' ) );
		$this->assertFalse( $bancontact_method->is_enabled_at_checkout( 'US' ) );
		$this->assertFalse( $eps_method->is_enabled_at_checkout( 'US' ) );
		$this->assertFalse( $sepa_method->is_enabled_at_checkout( 'US' ) );
		$this->assertFalse( $p24_method->is_enabled_at_checkout( 'US' ) );
		$this->assertFalse( $ideal_method->is_enabled_at_checkout( 'US' ) );
		$this->assertFalse( $becs_method->is_enabled_at_checkout( 'US' ) );
		$this->assertFalse( $affirm_method->is_enabled_at_checkout( 'US' ) );
		$this->assertFalse( $afterpay_method->is_enabled_at_checkout( 'US' ) );
	}

	public function test_only_valid_payment_methods_returned_for_currency() {
		$card_method       = $this->mock_payment_methods['card'];
		$bancontact_method = $this->mock_payment_methods['bancontact'];
		$eps_method        = $this->mock_payment_methods['eps'];
		$sepa_method       = $this->mock_payment_methods['sepa_debit'];
		$p24_method        = $this->mock_payment_methods['p24'];
		$ideal_method      = $this->mock_payment_methods['ideal'];
		$becs_method       = $this->mock_payment_methods['au_becs_debit'];
		$affirm_method     = $this->mock_payment_methods['affirm'];
		$afterpay_method   = $this->mock_payment_methods['afterpay_clearpay'];

		WC_Helper_Site_Currency::$mock_site_currency = CurrencyCode::EURO;

		$account_domestic_currency = CurrencyCode::UNITED_STATES_DOLLAR;
		$this->assertTrue( $card_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertTrue( $bancontact_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertTrue( $eps_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertTrue( $sepa_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertTrue( $p24_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertTrue( $ideal_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertFalse( $becs_method->is_currency_valid( $account_domestic_currency ) );
		// BNPLs can accept only domestic payments.
		$this->assertFalse( $affirm_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertFalse( $afterpay_method->is_currency_valid( $account_domestic_currency ) );

		WC_Helper_Site_Currency::$mock_site_currency = CurrencyCode::UNITED_STATES_DOLLAR;

		$this->assertTrue( $card_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertFalse( $bancontact_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertFalse( $eps_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertFalse( $sepa_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertFalse( $p24_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertFalse( $ideal_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertFalse( $becs_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertTrue( $affirm_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertTrue( $afterpay_method->is_currency_valid( $account_domestic_currency ) );

		WC_Helper_Site_Currency::$mock_site_currency = CurrencyCode::AUSTRALIAN_DOLLAR;
		$this->assertTrue( $becs_method->is_currency_valid( $account_domestic_currency ) );

		// BNPLs can accept only domestic payments.
		WC_Helper_Site_Currency::$mock_site_currency = CurrencyCode::UNITED_STATES_DOLLAR;
		$account_domestic_currency                   = CurrencyCode::CANADIAN_DOLLAR;
		$this->assertFalse( $affirm_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertFalse( $afterpay_method->is_currency_valid( $account_domestic_currency ) );

		WC_Helper_Site_Currency::$mock_site_currency = '';
	}

	public function test_payment_method_compares_correct_currency() {
		$card_method       = $this->mock_payment_methods['card'];
		$bancontact_method = $this->mock_payment_methods['bancontact'];
		$eps_method        = $this->mock_payment_methods['eps'];
		$sepa_method       = $this->mock_payment_methods['sepa_debit'];
		$p24_method        = $this->mock_payment_methods['p24'];
		$ideal_method      = $this->mock_payment_methods['ideal'];
		$becs_method       = $this->mock_payment_methods['au_becs_debit'];
		$affirm_method     = $this->mock_payment_methods['affirm'];
		$afterpay_method   = $this->mock_payment_methods['afterpay_clearpay'];

		WC_Helper_Site_Currency::$mock_site_currency = CurrencyCode::EURO;
		$account_domestic_currency                   = CurrencyCode::UNITED_STATES_DOLLAR;

		$this->assertTrue( $card_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertTrue( $bancontact_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertTrue( $eps_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertTrue( $sepa_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertTrue( $p24_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertTrue( $ideal_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertFalse( $becs_method->is_currency_valid( $account_domestic_currency ) );

		global $wp;
		$order          = OrderHelper::create_order();
		$order_id       = $order->get_id();
		$wp->query_vars = [ 'order-pay' => strval( $order_id ) ];
		$order->set_currency( CurrencyCode::UNITED_STATES_DOLLAR );
		$_GET['key'] = $order->get_order_key();
		wp_set_current_user( $order->get_user_id() );

		$this->assertTrue( $card_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertFalse( $bancontact_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertFalse( $eps_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertFalse( $sepa_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertFalse( $p24_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertFalse( $ideal_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertFalse( $becs_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertTrue( $affirm_method->is_currency_valid( $account_domestic_currency ) );
		$this->assertTrue( $afterpay_method->is_currency_valid( $account_domestic_currency ) );

		$wp->query_vars = [];
	}

	public function test_create_token_from_setup_intent_adds_token() {
		$mock_token           = TokenHelper::create_token( 'pm_mock' );
		$mock_setup_intent_id = 'si_mock';
		$mock_user            = wp_get_current_user();

		$request = $this->mock_wcpay_request( GetSetupIntention::class, 1, $mock_setup_intent_id );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn(
				IntentionHelper::create_setup_intention(
					[
						'id'             => $mock_setup_intent_id,
						'payment_method' => 'pm_mock',
					]
				)
			);

		$this->mock_token_service->expects( $this->once() )
			->method( 'add_payment_method_to_user' )
			->with( 'pm_mock', $mock_user )
			->will(
				$this->returnValue( $mock_token )
			);

		$this->assertEquals( $mock_token, $this->mock_gateway->create_token_from_setup_intent( $mock_setup_intent_id, $mock_user ) );
	}

	public function test_remove_link_payment_method_if_card_disabled() {
		$this->mock_gateway->settings['upe_enabled_payment_method_ids'] = [ 'link' ];

		$this->mock_gateway
			->expects( $this->once() )
			->method( 'get_upe_enabled_payment_method_statuses' )
			->will(
				$this->returnValue( [ 'link_payments' => [ 'status' => 'active' ] ] )
			);

		$this->assertSame( $this->mock_gateway->get_payment_method_ids_enabled_at_checkout(), [] );
	}

	/**
	 * @dataProvider available_payment_methods_provider
	 */
	public function test_get_upe_available_payment_methods( $payment_methods, $expected_result ) {
		$mock_wcpay_account = $this->createMock( Account::class );
		$mock_wcpay_account
			->expects( $this->any() )
			->method( 'get_fees' )
			->willReturn( $payment_methods );

		$gateway = new Gateway(
			$this->mock_api_client,
			$mock_wcpay_account,
			$this->mock_customer_service,
			$this->mock_token_service,
			$this->mock_action_scheduler_service,
			$this->mock_payment_method,
			$this->mock_payment_methods,
			$this->mock_order_service,
			$this->mock_dpps,
			$this->mock_localization_service,
			$this->mock_fraud_service,
			$this->mock_duplicates_detection_service,
			$this->mock_rate_limiter
		);

		$this->assertEquals( $expected_result, $gateway->get_upe_available_payment_methods() );
	}

	public function available_payment_methods_provider() {
		return [
			'card only'                  => [
				[ 'card' => [ 'base' => 0.1 ] ],
				[ 'card' ],
			],
			'no match with fees'         => [
				[ 'some_other_payment_method' => [ 'base' => 0.1 ] ],
				[],
			],
			'multiple matches with fees' => [
				[
					'card'       => [ 'base' => 0.1 ],
					'bancontact' => [ 'base' => 0.2 ],
				],
				[ 'card', 'bancontact' ],
			],
			'no fees no methods'         => [
				[],
				[],
			],
		];
	}

	/**
	 * Helper function to mock subscriptions for internal UPE payment methods.
	 */
	private function set_cart_contains_subscription_items( $cart_contains_subscriptions ) {
		foreach ( $this->mock_payment_methods as $mock_payment_method ) {
			$mock_payment_method->expects( $this->any() )
				->method( 'is_subscription_item_in_cart' )
				->will(
					$this->returnValue( $cart_contains_subscriptions )
				);
		}
	}

	/**
	 * Persist the order fields used by checkout and the received page.
	 *
	 * @param int $customer_id Order owner.
	 * @return \WC_Order
	 */
	private function create_checkout_order( int $customer_id ): \WC_Order {
		$order = new \WC_Order();
		$order->set_customer_id( $customer_id );
		$order->set_currency( CurrencyCode::UNITED_STATES_DOLLAR );
		$order->set_total( self::ORDER_TOTAL );
		$order->save();
		return $order;
	}

	/**
	 * Capture the checkout request at the HTTP boundary and return a processor reply.
	 *
	 * @param array $intent      Synthetic processor response.
	 * @param array $sent_params JSON body received by the local HTTP fixture.
	 */
	private function intercept_checkout_intent( array $intent, array &$sent_params ): void {
		/** @var Http&MockObject $http */
		$http = $this->createMock( Http::class );
		$http->expects( $this->once() )
			->method( 'remote_request' )
			->willReturnCallback(
				static function ( $request, $body ) use ( $intent, &$sent_params ): array {
					$sent_params        = json_decode( $body, true );
					$intent['metadata'] = ( $sent_params['metadata'] ?? [] ) + $intent['metadata'];
					return [
						'response' => [ 'code' => 200 ],
						'headers'  => [ 'content-type' => 'application/json' ],
						'body'     => wp_json_encode( $intent ),
					];
				}
			);
		$api_client = new ApiClient( 'test', $http, new Db() );
		add_filter(
			'wcpay_create_request',
			static function ( $request, $request_class ) use ( $api_client, $http ) {
				if ( CreateAndConfirmIntention::class === $request_class ) {
					return new CreateAndConfirmIntention( $api_client, $http );
				}
				return $request;
			},
			10,
			2
		);
	}

	private function set_get_upe_enabled_payment_method_statuses_return_value( $return_value = null ) {
		if ( null === $return_value ) {
			$return_value = [
				'card_payments' => [
					'status' => 'active',
				],
			];
		}
		$this->mock_gateway
			->expects( $this->any() )
			->method( 'get_upe_enabled_payment_method_statuses' )
			->will( $this->returnValue( $return_value ) );
	}
}
