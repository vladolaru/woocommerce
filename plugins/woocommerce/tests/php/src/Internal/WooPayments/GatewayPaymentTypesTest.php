<?php
/**
 * Class WC_Payment_Gateway_WCPay_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\CreateAndConfirmIntention;
use Automattic\WooCommerce\Internal\WooPayments\Constants\PaymentMethod;
use Automattic\WooCommerce\Internal\WooPayments\Constants\PaymentType;
use Automattic\WooCommerce\Internal\WooPayments\DuplicatePaymentPreventionService;
use Automattic\WooCommerce\Internal\WooPayments\DuplicatesDetectionService;
use Automattic\WooCommerce\Internal\WooPayments\SessionRateLimiter;
use Automattic\WooCommerce\Internal\WooPayments\FraudPrevention\FraudPreventionService;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\UpePaymentMethod;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\CardDefinition;
use Automattic\WooCommerce\Internal\WooPayments\Account;
use Automattic\WooCommerce\Internal\WooPayments\ActionSchedulerService;
use Automattic\WooCommerce\Internal\WooPayments\CustomerService;
use Automattic\WooCommerce\Internal\WooPayments\FraudService;
use Automattic\WooCommerce\Internal\WooPayments\Gateway;
use Automattic\WooCommerce\Internal\WooPayments\LocalizationService;
use Automattic\WooCommerce\Internal\WooPayments\OrderService;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\TokenService;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\IntentionHelper;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\OrderHelper;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\TokenHelper;
use WC_Payment_Token;
use WC_Subscription;
use WC_Subscriptions;

/**
 * WC_Payment_Gateway_WCPay unit tests.
 */
class GatewayPaymentTypesTest extends WooPaymentsUnitTestCase {
	/**
	 * Original WCPay gateway.
	 *
	 * @var Gateway
	 */
	private $wcpay_gateway;

	/**
	 * System under test.
	 *
	 * @var Gateway
	 */
	private $mock_wcpay_gateway;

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
	 * Mock WC_Payments_Order_Service.
	 *
	 * @var OrderService|MockObject
	 */
	private $mock_order_service;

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
	 * Mock WC_Payments_Account.
	 *
	 * @var Account|MockObject
	 */
	private $mock_wcpay_account;

	/**
	 * Token to be used during the tests.
	 *
	 * @var WC_Payment_Token
	 */
	private $token;

	/**
	 * Posted fields before the test arranges a checkout request.
	 *
	 * @var array
	 */
	private $original_post;

	const USER_ID           = 1;
	const PAYMENT_METHOD_ID = 'pm_mock';

	/**
	 * Pre-test setup
	 */
	public function set_up() {
		parent::set_up();

		// Stub the account connection and payment-method lookup.
		$this->mock_api_client = $this->getMockBuilder( 'Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient' )
			->disableOriginalConstructor()
			->onlyMethods( [ 'get_payment_method', 'is_server_connected' ] )
			->getMock();

		// Arrange: Mock WC_Payments_Account instance to use later.
		$this->mock_wcpay_account = $this->createMock( Account::class );

		// Arrange: Mock WC_Payments_Customer_Service so its methods aren't called directly.
		$this->mock_customer_service = $this->getMockBuilder( 'Automattic\WooCommerce\Internal\WooPayments\CustomerService' )
			->disableOriginalConstructor()
			->getMock();

		// Arrange: Mock WC_Payments_Customer_Service so its methods aren't called directly.
		$this->mock_token_service = $this->getMockBuilder( 'Automattic\WooCommerce\Internal\WooPayments\TokenService' )
			->disableOriginalConstructor()
			->getMock();

		// Arrange: Mock WC_Payments_Action_Scheduler_Service so its methods aren't called directly.
		$this->mock_action_scheduler_service = $this->getMockBuilder( 'Automattic\WooCommerce\Internal\WooPayments\ActionSchedulerService' )
			->disableOriginalConstructor()
			->getMock();

		$this->token = TokenHelper::create_token( self::PAYMENT_METHOD_ID, self::USER_ID );
		$this->mock_token_service
			->expects( $this->any() )
			->method( 'add_payment_method_to_user' )
			->willReturn( $this->token );

		$this->mock_rate_limiter = $this->createMock( SessionRateLimiter::class );

		$this->mock_order_service = $this->createMock( OrderService::class );

		$mock_dpps           = $this->createMock( DuplicatePaymentPreventionService::class );
		$mock_payment_method = $this->createMock( UpePaymentMethod::class );
		// The gateway derives its ID from the payment method, so the card gateway needs a card one.
		$mock_payment_method->method( 'get_id' )->willReturn( PaymentMethod::CARD );

		// Arrange: Mock WC_Payment_Gateway_WCPay so that some of its methods can be
		// mocked, and their return values can be used for testing.
		$this->mock_wcpay_gateway = $this->getMockBuilder( 'Automattic\WooCommerce\Internal\WooPayments\Gateway' )
			->setConstructorArgs(
				[
					$this->mock_api_client,
					$this->mock_wcpay_account,
					$this->mock_customer_service,
					$this->mock_token_service,
					$this->mock_action_scheduler_service,
					$mock_payment_method,
					[ 'card' => $mock_payment_method ],
					$this->mock_order_service,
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
					'get_level3_data_from_order', // To avoid needing to mock the order items.
					'get_payment_method_ids_enabled_at_checkout',
					'get_metadata_from_order',
				]
			)
			->getMock();

		$this->mock_wcpay_gateway
			->expects( $this->any() )
			->method( 'get_payment_method_ids_enabled_at_checkout' )
			->willReturn( [ PaymentMethod::CARD ] );

		$this->wcpay_gateway = WooPayments::get_gateway();
		WooPayments::set_gateway( $this->mock_wcpay_gateway );
		// Arrange: Define a $_POST array which includes the payment method,
		// so that get_payment_method_from_request() does not throw error.
		$this->original_post = $_POST;
		$_POST               = [
			'wcpay-payment-method' => 'pm_mock',
			'payment_method'       => Gateway::GATEWAY_ID,
		];

		// Intent metadata is generated elsewhere, use empty arrays here.
		$this->mock_wcpay_gateway->expects( $this->any() )
			->method( 'get_metadata_from_order' )
			->willReturn( [] );
	}

	/**
	 * Cleanup after each test.
	 */
	public function tear_down() {
		$_POST = $this->original_post;

		parent::tear_down();
		WooPayments::set_gateway( $this->wcpay_gateway );
		FraudPreventionService::set_instance( null );
	}

	/**
	 * Cleanup after all tests.
	 */
	public static function tear_down_after_class() {
		WC_Subscriptions::set_wcs_order_contains_subscription( null );
		WC_Subscriptions::set_wcs_get_subscriptions_for_order( null );
		parent::tear_down_after_class();
	}

	private function mock_wcs_order_contains_subscription( $value ) {
		WC_Subscriptions::set_wcs_order_contains_subscription(
			function ( $_unused_order ) use ( $value ) {
				return $value;
			}
		);
	}

	private function mock_wcs_get_subscriptions_for_order( $value ) {
		WC_Subscriptions::set_wcs_get_subscriptions_for_order(
			function ( $_unused_order ) use ( $value ) {
				return $value;
			}
		);
	}

	private function mock_wcs_get_subscriptions_for_renewal_order( $value ) {
		WC_Subscriptions::set_wcs_get_subscriptions_for_renewal_order(
			function ( $_unused_order ) use ( $value ) {
				return $value;
			}
		);
	}

	public function test_single_payment() {
		$order = OrderHelper::create_order();
		$this->mock_wcs_order_contains_subscription( false );
		$this->mock_wcs_get_subscriptions_for_order( [] );

		$this->mock_wcpay_gateway->expects( $this->once() )
			->method( 'get_metadata_from_order' )
			->with( $this->anything(), PaymentType::SINGLE() );

		$intent  = IntentionHelper::create_intention();
		$request = $this->mock_wcpay_request( CreateAndConfirmIntention::class );

		$request->expects( $this->once() )
			->method( 'set_metadata' )
			->with( [] );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn( $intent );

		$mock_fraud_prevention = $this->createMock( FraudPreventionService::class );
		FraudPreventionService::set_instance( $mock_fraud_prevention );
		$mock_fraud_prevention
			->expects( $this->once() )
			->method( 'is_enabled' )
			->willReturn( false );

		$this->mock_wcpay_gateway->process_payment( $order->get_id() );
	}

	public function test_initial_subscription_payment() {
		$order        = OrderHelper::create_order();
		$subscription = new WC_Subscription();
		$subscription->set_parent( $order );
		$this->mock_wcs_order_contains_subscription( true );
		$this->mock_wcs_get_subscriptions_for_order( [ $subscription ] );

		$this->mock_wcpay_gateway->expects( $this->once() )
			->method( 'get_metadata_from_order' )
			->with( $this->anything(), PaymentType::RECURRING() );

		$intent  = IntentionHelper::create_intention();
		$request = $this->mock_wcpay_request( CreateAndConfirmIntention::class );

		$request->expects( $this->once() )
			->method( 'set_metadata' )
			->with( [] );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn( $intent );

		$this->mock_wcpay_gateway->process_payment( $order->get_id() );
	}

	public function test_renewal_subscription_payment() {
		$order             = OrderHelper::create_order();
		$mock_subscription = new WC_Subscription();
		$mock_subscription->set_parent( $order );

		$this->mock_wcs_order_contains_subscription( true );
		$this->mock_wcs_get_subscriptions_for_order( [ $mock_subscription ] );
		$this->mock_wcs_get_subscriptions_for_renewal_order( [] );

		$order->add_payment_token( $this->token );

		$this->mock_wcpay_gateway->expects( $this->once() )
			->method( 'get_metadata_from_order' )
			->with( $this->anything(), PaymentType::RECURRING() );

		$intent  = IntentionHelper::create_intention();
		$request = $this->mock_wcpay_request( CreateAndConfirmIntention::class );

		$request->expects( $this->once() )
			->method( 'set_metadata' )
			->with( [] );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn( $intent );

		$this->mock_wcpay_gateway->scheduled_subscription_payment( 100, $order );
	}

	/**
	 * Test the scheduled_subscription_payment method is halted before payment when the renewal order is linked to a WCPay Subscription.
	 */
	public function test_scheduled_subscription_payment_skipped() {
		$order = OrderHelper::create_order( self::USER_ID );
		$order->add_payment_token( $this->token );
		$order->add_order_note( 'Awaiting the subscription invoice.' );

		$subscription = new WC_Subscription();
		$subscription->set_payment_method( Gateway::GATEWAY_ID );
		$subscription->update_meta_data( '_wcpay_subscription_id', 'sub_billing_renewal' );
		$subscription->save();
		$order->update_meta_data( '_wcpay_subscription_id', 'sub_billing_renewal' );
		$order->save_meta_data();

		$this->mock_wcs_order_contains_subscription( true );
		$this->mock_wcs_get_subscriptions_for_order( [ $subscription ] );
		$this->mock_wcs_get_subscriptions_for_renewal_order( [ $subscription ] );
		$this->mock_order_service->method( 'get_customer_id_for_order' )->willReturn( 'cus_mock' );
		$this->mock_wcpay_request( CreateAndConfirmIntention::class, 0 );

		$this->mock_wcpay_gateway->scheduled_subscription_payment( $order->get_total(), $order );

		$stored_order = wc_get_order( $order->get_id() );
		$this->assertSame( 'pending', $stored_order->get_status() );
		$this->assertSame( '', $stored_order->get_transaction_id() );
		$this->assertSame( '', $stored_order->get_meta( '_intent_id', true ) );
		$this->assertSame( '', $stored_order->get_meta( '_charge_id', true ) );
		$this->assertSame( 'sub_billing_renewal', $stored_order->get_meta( '_wcpay_subscription_id', true ) );
		$this->assertSame( [ 'Awaiting the subscription invoice.' ], array_column( wc_get_order_notes( [ 'order_id' => $order->get_id() ] ), 'content' ) );
	}
}
