<?php
/**
 * Class WC_Payment_Gateway_WCPay_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments;

use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\CreateAndConfirmIntention;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\CreateAndConfirmSetupIntention;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\CreateSetupIntention;
use Automattic\WooCommerce\Internal\WooPayments\Constants\OrderStatus;
use Automattic\WooCommerce\Internal\WooPayments\Constants\IntentStatus;
use Automattic\WooCommerce\Internal\WooPayments\DuplicatePaymentPreventionService;
use Automattic\WooCommerce\Internal\WooPayments\DuplicatesDetectionService;
use Automattic\WooCommerce\Internal\WooPayments\Exceptions\ApiException;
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
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\Models\ApiPaymentIntention;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\Models\ApiSetupIntention;
use Automattic\WooCommerce\Internal\WooPayments\TokenService;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\IntentionHelper;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\OrderHelper;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\ProductHelper;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\TokenHelper;
use PHPUnit_Framework_MockObject_MockObject;
use WC_Payment_Gateway_WCPay_Subscriptions_Compat;
use WC_Payment_Token;
use WC_Product_Simple;
use WC_Subscription;
use WC_Subscriptions;

/**
 * WC_Payment_Gateway_WCPay unit tests.
 */
class GatewaySubscriptionsProcessPaymentTest extends WooPaymentsUnitTestCase {
	const USER_ID           = 1;
	const CUSTOMER_ID       = 'cus_mock';
	const PAYMENT_METHOD_ID = 'pm_mock';
	const CHARGE_ID         = 'ch_mock';
	const SETUP_INTENT_ID   = 'si_mock';
	const PAYMENT_INTENT_ID = 'pi_mock';
	const TOKEN_REQUEST_KEY = 'wc-' . Gateway::GATEWAY_ID . '-payment-token';

	/**
	 * System under test.
	 *
	 * @var WC_Payment_Gateway_WCPay_Subscriptions_Compat
	 */
	private $mock_wcpay_gateway;

	/**
	 * Mock WC_Payments_Customer_Service.
	 *
	 * @var CustomerService|PHPUnit_Framework_MockObject_MockObject
	 */
	private $mock_customer_service;

	/**
	 * Mock WC_Payments_Token_Service.
	 *
	 * @var TokenService|PHPUnit_Framework_MockObject_MockObject
	 */
	private $mock_token_service;

	/**
	 * Mock WC_Payments_API_Client.
	 *
	 * @var ApiClient|PHPUnit_Framework_MockObject_MockObject
	 */
	private $mock_api_client;

	/**
	 * Mock WC_Payments_Action_Scheduler_Service.
	 *
	 * @var ActionSchedulerService|PHPUnit_Framework_MockObject_MockObject
	 */
	private $mock_action_scheduler_service;

	/**
	 * Mock Session_Rate_Limiter.
	 *
	 * @var SessionRateLimiter|PHPUnit_Framework_MockObject_MockObject
	 */
	private $mock_rate_limiter;

	/**
	 * WC_Payments_Order_Service.
	 *
	 * @var OrderService
	 */
	private $order_service;

	/**
	 * Mock WC_Payments_Account.
	 *
	 * @var Account|PHPUnit_Framework_MockObject_MockObject
	 */
	private $mock_wcpay_account;

	/**
	 * Setup intent to be used during tests.
	 *
	 * @var ApiSetupIntention
	 */
	private $setup_intent;

	/**
	 * Payment intent to be used during tests.
	 *
	 * @var ApiPaymentIntention
	 */
	private $payment_intent;

	/**
	 * Token to be used during the tests.
	 *
	 * @var WC_Payment_Token
	 */
	private $token;

	public function set_up() {
		parent::set_up();

		wp_set_current_user( self::USER_ID );
		$this->payment_intent = IntentionHelper::create_intention();
		$this->setup_intent   = IntentionHelper::create_setup_intention(
			[
				'id'             => self::SETUP_INTENT_ID,
				'status'         => IntentStatus::SUCCEEDED,
				'client_secret'  => 'test_client_secret',
				'next_action'    => [],
				'payment_method' => self::PAYMENT_METHOD_ID,
			]
		);

		$this->mock_api_client = $this->getMockBuilder( 'Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient' )
			->disableOriginalConstructor()
			->getMock();

		$this->mock_wcpay_account = $this->createMock( Account::class );
		$this->mock_wcpay_account
			->method( 'get_account_default_currency' )
			->willReturn( 'usd' );

		$this->mock_customer_service = $this->getMockBuilder( 'Automattic\WooCommerce\Internal\WooPayments\CustomerService' )
			->disableOriginalConstructor()
			->getMock();

		$this->mock_token_service = $this->getMockBuilder( 'Automattic\WooCommerce\Internal\WooPayments\TokenService' )
			->disableOriginalConstructor()
			->getMock();

		$this->mock_action_scheduler_service = $this->getMockBuilder( 'Automattic\WooCommerce\Internal\WooPayments\ActionSchedulerService' )
			->disableOriginalConstructor()
			->getMock();

		$this->mock_rate_limiter = $this->createMock( SessionRateLimiter::class );

		$this->order_service = new OrderService( $this->mock_api_client );

		$mock_dpps           = $this->createMock( DuplicatePaymentPreventionService::class );
		$mock_payment_method = $this->createMock( UpePaymentMethod::class );
		$mock_payment_method->method( 'is_reusable' )->willReturn( true );

		$this->mock_wcpay_gateway = $this->getMockBuilder( '\Automattic\WooCommerce\Internal\WooPayments\Gateway' )
			->setConstructorArgs(
				[
					$this->mock_api_client,
					$this->mock_wcpay_account,
					$this->mock_customer_service,
					$this->mock_token_service,
					$this->mock_action_scheduler_service,
					$mock_payment_method,
					[ 'card' => $mock_payment_method ],
					$this->order_service,
					$mock_dpps,
					$this->createMock( LocalizationService::class ),
					$this->createMock( FraudService::class ),
					$this->createMock( DuplicatesDetectionService::class ),
					$this->mock_rate_limiter,
				]
			)
			->setMethods(
				[
					'get_return_url',
					'mark_payment_complete_for_order',
					'get_level3_data_from_order', // To avoid needing to mock the order items.
					'get_metadata_from_order',
				]
			)
			->getMock();

		$this->mock_customer_service
			->expects( $this->once() )
			->method( 'get_customer_id_by_user_id' )
			->with( get_current_user_id() )
			->willReturn( self::CUSTOMER_ID );

		$this->mock_customer_service
			->expects( $this->any() )
			->method( 'update_customer_for_user' )
			->willReturn( self::CUSTOMER_ID );

		$this->token = TokenHelper::create_token( self::PAYMENT_METHOD_ID, self::USER_ID );

		$_POST = [
			'wcpay-payment-method' => self::PAYMENT_METHOD_ID,
			'payment_method'       => Gateway::GATEWAY_ID,
		];

		// Intent metadata is generated elsewhere, use empty arrays here.
		$this->mock_wcpay_gateway->expects( $this->any() )
			->method( 'get_metadata_from_order' )
			->willReturn( [] );
	}

	public function tear_down() {
		$_GET     = [];
		$_POST    = [];
		$_REQUEST = [];
		parent::tear_down();
	}

	public function test_new_card_subscription() {
		$order         = OrderHelper::create_order( self::USER_ID );
		$subscriptions = [ new WC_Subscription() ];
		$subscriptions[0]->set_parent( $order );

		$this->mock_wcs_order_contains_subscription( true );
		$this->mock_wcs_get_subscriptions_for_order( $subscriptions );

		$this->mock_customer_service
			->expects( $this->once() )
			->method( 'get_customer_id_by_user_id' )
			->with( self::USER_ID )
			->willReturn( self::CUSTOMER_ID );

		$request = $this->mock_wcpay_request( CreateAndConfirmIntention::class );

		$request->expects( $this->once() )
			->method( 'set_customer' )
			->with( self::CUSTOMER_ID );

		$request->expects( $this->once() )
			->method( 'set_payment_method' )
			->with( self::PAYMENT_METHOD_ID );

		$request->expects( $this->once() )
			->method( 'set_cvc_confirmation' )
			->with( null );

		$request->expects( $this->once() )
			->method( 'set_amount' )
			->with( 5000 )
			->willReturn( $request );

		$request->expects( $this->once() )
			->method( 'set_currency_code' )
			->with( 'usd' )
			->willReturn( $request );

		$request->expects( $this->once() )
			->method( 'setup_future_usage' );

		$request->expects( $this->once() )
			->method( 'set_capture_method' )
			->with( false );

		$request->expects( $this->once() )
			->method( 'set_off_session' )
			->with( false );

		$request->expects( $this->once() )
			->method( 'set_capture_method' )
			->with( false )
			->willReturn( $request );

		$request->expects( $this->once() )
			->method( 'set_metadata' )
			->with( [] );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn( $this->payment_intent );

		$this->mock_token_service
			->expects( $this->once() )
			->method( 'add_payment_method_to_user' )
			->with( $this->payment_intent->get_payment_method_id(), $order->get_user() )
			->willReturn( $this->token );

		$result       = $this->mock_wcpay_gateway->process_payment( $order->get_id() );
		$result_order = wc_get_order( $order->get_id() );

		$this->assertEquals( OrderStatus::PROCESSING, $result_order->get_status() );
		$this->assertEquals( 'success', $result['result'] );

		// Expect add token to order to be called, so it can be reused in renewals.
		// This is an integration test, different scenarios for add_token_to_order method
		// are tested in WC_Payment_Gateway_WCPay_Subscriptions_Test.
		$orders = array_merge( [ $order ], $subscriptions );
		foreach ( $orders as $order ) {
			$payment_tokens = $order->get_payment_tokens();
			$this->assertEquals( $this->token->get_id(), end( $payment_tokens ) );
		}
	}

	public function test_new_card_zero_dollar_subscription() {
		$order         = OrderHelper::create_order( self::USER_ID, 0 );
		$subscriptions = [ new WC_Subscription() ];
		$subscriptions[0]->set_parent( $order );

		$this->mock_wcs_order_contains_subscription( true );
		$this->mock_wcs_get_subscriptions_for_order( $subscriptions );

		$request = $this->mock_wcpay_request( CreateAndConfirmSetupIntention::class );

		$request->expects( $this->once() )
			->method( 'set_customer' )
			->with( self::CUSTOMER_ID );

		$request->expects( $this->once() )
			->method( 'set_payment_method' )
			->with( self::PAYMENT_METHOD_ID );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn( $this->setup_intent );

		$this->mock_token_service
			->expects( $this->once() )
			->method( 'add_payment_method_to_user' )
			->with( self::PAYMENT_METHOD_ID, $order->get_user() )
			->willReturn( $this->token );

		$result       = $this->mock_wcpay_gateway->process_payment( $order->get_id() );
		$result_order = wc_get_order( $order->get_id() );

		$this->assertEquals( OrderStatus::PROCESSING, $result_order->get_status() );
		$this->assertEquals( 'success', $result['result'] );

		// Expect add token to order to be called, so it can be reused in renewals.
		// This is an integration test, different scenarios for add_token_to_order method
		// are tested in WC_Payment_Gateway_WCPay_Subscriptions_Test.
		$orders = array_merge( [ $order ], $subscriptions );
		foreach ( $orders as $order ) {
			$payment_tokens = $order->get_payment_tokens();
			$this->assertEquals( $this->token->get_id(), end( $payment_tokens ) );
		}
	}

	public function test_zero_dollar_subscription_with_confirmation_token() {
		$confirmation_token = 'ctoken_mock';
		$order              = OrderHelper::create_order( self::USER_ID, 0 );
		$subscriptions      = [ new WC_Subscription() ];
		$subscriptions[0]->set_parent( $order );

		$this->mock_wcs_order_contains_subscription( true );
		$this->mock_wcs_get_subscriptions_for_order( $subscriptions );

		$_POST = [
			'wcpay-confirmation-token' => $confirmation_token,
			'payment_method'           => Gateway::GATEWAY_ID,
		];

		// For ECE confirmation tokens, Create_Setup_Intention is used (unconfirmed).
		// The frontend will confirm the intent with the confirmation token.
		$unconfirmed_setup_intent = IntentionHelper::create_setup_intention(
			[
				'id'             => self::SETUP_INTENT_ID,
				'status'         => IntentStatus::REQUIRES_PAYMENT_METHOD,
				'client_secret'  => 'test_client_secret',
				'next_action'    => [],
				'payment_method' => null, // No payment method yet - will be attached during frontend confirmation.
			]
		);

		$request = $this->mock_wcpay_request( CreateSetupIntention::class );

		$request->expects( $this->once() )
			->method( 'set_customer' )
			->with( self::CUSTOMER_ID );

		// For ECE, set_payment_method_types is called instead of set_payment_method.
		$request->expects( $this->once() )
			->method( 'set_payment_method_types' );

		$request->expects( $this->once() )
			->method( 'set_metadata' );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn( $unconfirmed_setup_intent );

		// No token is added at this point - the payment method is unknown until frontend confirmation.
		$this->mock_token_service
			->expects( $this->never() )
			->method( 'add_payment_method_to_user' );

		$result       = $this->mock_wcpay_gateway->process_payment( $order->get_id() );
		$result_order = wc_get_order( $order->get_id() );

		// The result should be success with a redirect containing the confirmation token.
		$this->assertEquals( 'success', $result['result'] );
		$this->assertStringContainsString( '#wcpay-confirm-si:', $result['redirect'] );
		$this->assertStringContainsString( $confirmation_token, $result['redirect'] );

		// The order status is NOT 'processing' yet - it will be set after frontend confirmation
		// via the update_order_status AJAX handler. At this point it should not be 'failed'.
		$this->assertNotEquals( OrderStatus::FAILED, $result_order->get_status() );
	}

	public function test_new_card_is_added_before_status_update() {
		$order         = OrderHelper::create_order( self::USER_ID, 0 );
		$subscriptions = [ new WC_Subscription() ];
		$subscriptions[0]->set_parent( $order );

		$this->mock_wcs_order_contains_subscription( true );
		$this->mock_wcs_get_subscriptions_for_order( $subscriptions );

		$request = $this->mock_wcpay_request( CreateAndConfirmSetupIntention::class );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn( $this->setup_intent );

		$this->mock_token_service
			->expects( $this->once() )
			->method( 'add_payment_method_to_user' )
			->with( self::PAYMENT_METHOD_ID, $order->get_user() )
			->willReturn( $this->token );

		$this->mock_wcpay_gateway->process_payment( $order->get_id() );

		// Expect add token to order to be called, so it can be reused in renewals.
		// This is an integration test, different scenarios for add_token_to_order method
		// are tested in WC_Payment_Gateway_WCPay_Subscriptions_Test.
		$orders = array_merge( [ $order ], $subscriptions );
		foreach ( $orders as $order ) {
			$payment_tokens = $order->get_payment_tokens();
			$this->assertEquals( $this->token->get_id(), end( $payment_tokens ) );
		}
	}

	public function test_saved_card_subscription() {
		$order         = OrderHelper::create_order( self::USER_ID );
		$subscriptions = [ new WC_Subscription() ];
		$subscriptions[0]->set_parent( $order );

		$_POST = [
			'payment_method'        => Gateway::GATEWAY_ID,
			self::TOKEN_REQUEST_KEY => $this->token->get_id(),
		];

		$this->mock_wcs_order_contains_subscription( true );
		$this->mock_wcs_get_subscriptions_for_order( $subscriptions );

		$request = $this->mock_wcpay_request( CreateAndConfirmIntention::class );

		$request->expects( $this->once() )
			->method( 'set_customer' )
			->with( self::CUSTOMER_ID );

		$request->expects( $this->once() )
			->method( 'set_payment_method' )
			->with( self::PAYMENT_METHOD_ID );

		$request->expects( $this->once() )
			->method( 'set_cvc_confirmation' )
			->with( null );

		$request->expects( $this->once() )
			->method( 'set_amount' )
			->with( 5000 )
			->willReturn( $request );

		$request->expects( $this->once() )
			->method( 'set_currency_code' )
			->with( 'usd' )
			->willReturn( $request );

		$request->expects( $this->never() )
			->method( 'setup_future_usage' );

		$request->expects( $this->once() )
			->method( 'set_capture_method' )
			->with( false );

		$request->expects( $this->once() )
			->method( 'set_off_session' )
			->with( false );

		$request->expects( $this->once() )
			->method( 'set_capture_method' )
			->with( false )
			->willReturn( $request );

		$request->expects( $this->once() )
			->method( 'set_metadata' )
			->with( [] );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn( $this->payment_intent );

		$this->mock_token_service
			->expects( $this->never() )
			->method( 'add_payment_method_to_user' );

		$result       = $this->mock_wcpay_gateway->process_payment( $order->get_id() );
		$result_order = wc_get_order( $order->get_id() );

		$this->assertEquals( OrderStatus::PROCESSING, $result_order->get_status() );
		$this->assertEquals( 'success', $result['result'] );

		// Expect add token to order to be called, so it can be reused in renewals.
		// This is an integration test, different scenarios for add_token_to_order method
		// are tested in WC_Payment_Gateway_WCPay_Subscriptions_Test.
		$orders = array_merge( [ $order ], $subscriptions );
		foreach ( $orders as $order ) {
			$payment_tokens = $order->get_payment_tokens();
			$this->assertEquals( $this->token->get_id(), end( $payment_tokens ) );
		}
	}

	public function test_saved_card_zero_dollar_subscription() {
		$order         = OrderHelper::create_order( self::USER_ID, 0 );
		$subscriptions = [ new WC_Subscription() ];
		$subscriptions[0]->set_parent( $order );

		$this->mock_wcs_order_contains_subscription( true );
		$this->mock_wcs_get_subscriptions_for_order( $subscriptions );

		$_POST = [
			'payment_method'        => Gateway::GATEWAY_ID,
			self::TOKEN_REQUEST_KEY => $this->token->get_id(),
		];

		// The card is already saved and there's no payment needed, so no Setup Intent needs to be created.
		$this->mock_wcpay_request( CreateAndConfirmSetupIntention::class, 0 );

		// We're not saving a new payment method, so we don't need to add the payment method to
		// a user account.
		$this->mock_token_service
			->expects( $this->never() )
			->method( 'add_payment_method_to_user' );

		$result       = $this->mock_wcpay_gateway->process_payment( $order->get_id() );
		$result_order = wc_get_order( $order->get_id() );

		$this->assertEquals( 'processing', $result_order->get_status() );
		$this->assertEquals( 'success', $result['result'] );

		// We do need to add the payment method to the order so we can charge it when it's time to
		// renew the order or when the free trial is over.
		// This is an integration test, different scenarios for add_token_to_order method
		// are tested in WC_Payment_Gateway_WCPay_Subscriptions_Test.
		$orders = array_merge( [ $order ], $subscriptions );
		foreach ( $orders as $order ) {
			$payment_tokens = $order->get_payment_tokens();
			$this->assertEquals( $this->token->get_id(), end( $payment_tokens ) );
		}
	}

	public function test_card_is_saved_when_updating_subscription_payment_method() {
		$order = OrderHelper::create_order( self::USER_ID, 0 );

		$_GET = [ 'change_payment_method' => 10 ];

		$this->mock_wcs_order_contains_subscription( false );

		WC_Subscriptions::set_wcs_is_subscription(
			function ( $_unused_order ) {
				return true;
			}
		);

		$this->mock_wcs_get_subscriptions_for_order( [] );
		$request = $this->mock_wcpay_request( CreateAndConfirmSetupIntention::class );

		$request->expects( $this->once() )
			->method( 'set_customer' )
			->with( self::CUSTOMER_ID );

		$request->expects( $this->once() )
			->method( 'set_payment_method' )
			->with( self::PAYMENT_METHOD_ID );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn( $this->setup_intent );

		$this->mock_token_service
			->expects( $this->once() )
			->method( 'add_payment_method_to_user' )
			->with( self::PAYMENT_METHOD_ID, $order->get_user() )
			->willReturn( $this->token );

		$result       = $this->mock_wcpay_gateway->process_payment( $order->get_id() );
		$result_order = wc_get_order( $order->get_id() );

		// A card change only saves the card: the SetupIntent must not mark the order paid.
		$this->assertSame( 'pending', $result_order->get_status() );
		foreach ( wc_get_order_notes( [ 'order_id' => $order->get_id() ] ) as $note ) {
			$this->assertStringNotContainsString( 'si_mock', $note->content );
		}
		$this->assertEquals( 'success', $result['result'] );
		// Expect add token to order to be called, so it can be reused in renewals.
		// This is an integration test, different scenarios for add_token_to_order method
		// are tested in WC_Payment_Gateway_WCPay_Subscriptions_Test.
		$payment_tokens = $order->get_payment_tokens();
		$this->assertEquals( $this->token->get_id(), end( $payment_tokens ) );
	}

	public function test_card_change_counts_declines_in_the_session_only() {
		$order = OrderHelper::create_order( self::USER_ID, 0 );

		$_GET = [ 'change_payment_method' => 10 ];

		$this->mock_wcs_order_contains_subscription( false );
		WC_Subscriptions::set_wcs_is_subscription(
			function ( $_unused_order ) {
				return true;
			}
		);
		$this->mock_wcs_get_subscriptions_for_order( [] );

		$request = $this->mock_wcpay_request( CreateAndConfirmSetupIntention::class );
		$request->expects( $this->once() )
			->method( 'format_response' )
			->willThrowException( new ApiException( 'Your card was declined.', 'card_declined', 402 ) );

		$this->mock_rate_limiter
			->expects( $this->once() )
			->method( 'is_limited_or_reserve' )
			->with( null );
		$this->mock_rate_limiter
			->expects( $this->once() )
			->method( 'bump' )
			->with( null );

		$this->mock_wcpay_gateway->process_payment( $order->get_id() );
	}

	public function test_card_is_saved_when_updating_subscription_using_saved_payment_method() {
		$order = OrderHelper::create_order( self::USER_ID, 0 );

		$_POST = [
			'payment_method'        => Gateway::GATEWAY_ID,
			self::TOKEN_REQUEST_KEY => $this->token->get_id(),
		];
		$_GET  = [ 'change_payment_method' => 10 ];

		$this->mock_wcs_order_contains_subscription( false );

		WC_Subscriptions::set_wcs_is_subscription(
			function ( $_unused_order ) {
				return true;
			}
		);
		$this->mock_wcs_get_subscriptions_for_order( [] );

		$this->mock_wcpay_request( CreateAndConfirmSetupIntention::class, 0 );

		$this->mock_token_service
			->expects( $this->never() )
			->method( 'add_payment_method_to_user' );

		$result       = $this->mock_wcpay_gateway->process_payment( $order->get_id() );
		$result_order = wc_get_order( $order->get_id() );

		// A card change saves the card but must not complete the order, so it stays pending.
		$this->assertEquals( 'pending', $result_order->get_status() );
		$this->assertEquals( 'success', $result['result'] );
		// Expect add token to order to be called, so it can be reused in renewals.
		// This is an integration test, different scenarios for add_token_to_order method
		// are tested in WC_Payment_Gateway_WCPay_Subscriptions_Test.
		$payment_tokens = $order->get_payment_tokens();
		$this->assertEquals( $this->token->get_id(), end( $payment_tokens ) );
	}

	public function test_stock_is_not_reduced_when_changing_subscription_payment_method() {
		$product = $this->create_stock_managed_product( 10 );
		$order   = OrderHelper::create_order( self::USER_ID, 0, $product );

		$_GET = [ 'change_payment_method' => 10 ];

		$this->mock_wcs_order_contains_subscription( false );
		WC_Subscriptions::set_wcs_is_subscription(
			function ( $_unused_order ) {
				return true;
			}
		);
		$this->mock_wcs_get_subscriptions_for_order( [] );

		$request = $this->mock_wcpay_request( CreateAndConfirmSetupIntention::class );
		$request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn( $this->setup_intent );

		$this->mock_token_service
			->expects( $this->once() )
			->method( 'add_payment_method_to_user' )
			->willReturn( $this->token );

		$result = $this->mock_wcpay_gateway->process_payment( $order->get_id() );

		$this->assertEquals( 'success', $result['result'] );
		$this->assertEquals( 10, wc_get_product( $product->get_id() )->get_stock_quantity() );
		$this->assertEmpty( wc_get_order( $order->get_id() )->get_meta( '_order_stock_reduced', true ) );
	}

	public function test_stock_is_reduced_for_regular_subscription_purchase() {
		$product = $this->create_stock_managed_product( 10 );
		$order   = OrderHelper::create_order( self::USER_ID, 50, $product );

		$subscriptions = [ new WC_Subscription() ];
		$subscriptions[0]->set_parent( $order );

		$this->mock_wcs_order_contains_subscription( true );
		$this->mock_wcs_get_subscriptions_for_order( $subscriptions );

		$request = $this->mock_wcpay_request( CreateAndConfirmIntention::class );
		$request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn( $this->payment_intent );

		$this->mock_token_service
			->expects( $this->once() )
			->method( 'add_payment_method_to_user' )
			->willReturn( $this->token );

		$result = $this->mock_wcpay_gateway->process_payment( $order->get_id() );

		$this->assertEquals( 'success', $result['result'] );
		$this->assertEquals( 6, wc_get_product( $product->get_id() )->get_stock_quantity() );
	}

	private function create_stock_managed_product( int $stock_quantity ): WC_Product_Simple {
		$product = ProductHelper::create_simple_product();
		$product->set_manage_stock( true );
		$product->set_stock_quantity( $stock_quantity );
		$product->save();

		return wc_get_product( $product->get_id() );
	}

	private function mock_wcs_order_contains_subscription( $value ) {
		WC_Subscriptions::set_wcs_order_contains_subscription(
			function ( $_unused_order ) use ( $value ) {
				return $value;
			}
		);
	}

	private function mock_wcs_get_subscriptions_for_order( $subscriptions ) {
		WC_Subscriptions::set_wcs_get_subscriptions_for_order(
			function ( $_unused_order ) use ( $subscriptions ) {
				return $subscriptions;
			}
		);
	}

	private function match_order_id( $order_id ) {
		return function ( $order ) use ( $order_id ) {
			return $order_id === $order->get_id();
		};
	}

	private function match_order_status( $status ) {
		return function ( $order ) use ( $status ) {
			return $status === $order->get_status();
		};
	}
}
