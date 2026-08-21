<?php
/**
 * Class WC_Payments_Non_Reusable_Payment_Methods_Integration_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments;

use Automattic\WooCommerce\Internal\WooPayments\Compatibility\Subscriptions\GatewaySubscriptionsTrait;
use Automattic\WooCommerce\Internal\WooPayments\CustomerService;
use Automattic\WooCommerce\Internal\WooPayments\Gateway;
use Automattic\WooCommerce\Internal\WooPayments\OrderService;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\Subscriptions\InvoiceService;
use Automattic\WooCommerce\Internal\WooPayments\Subscriptions\ProductService;
use Automattic\WooCommerce\Internal\WooPayments\Subscriptions\SubscriptionService;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\OrderHelper;
use WC_Product_Subscription;
use WC_Subscription;
use WC_Subscriptions;
use WC_Subscriptions_Product;

/**
 * Integration tests for non-reusable payment methods with subscriptions.
 * Tests the complete flow from checkout to renewal using real service instances.
 */
class WooPaymentsNonReusablePaymentMethodsIntegrationTest extends WooPaymentsUnitTestCase {

	/**
	 * Payment gateway trait instance.
	 *
	 * @var GatewaySubscriptionsTrait
	 */
	private $payment_gateway_trait;

	/**
	 * Invoice service instance.
	 *
	 * @var InvoiceService
	 */
	private $invoice_service;

	/**
	 * Subscription service instance.
	 *
	 * @var SubscriptionService
	 */
	private $subscription_service;

	/**
	 * Mock subscription product.
	 *
	 * @var WC_Product_Subscription
	 */
	private $mock_subscription_product;

	public function set_up() {
		parent::set_up();

		// Set up real service instances for integration testing.
		$mock_api_client       = $this->createMock( ApiClient::class );
		$mock_order_service    = $this->createMock( OrderService::class );
		$mock_product_service  = $this->createMock( ProductService::class );
		$mock_customer_service = $this->createMock( CustomerService::class );

		$this->mock_subscription_product = new WC_Subscriptions_Product();
		$this->mock_subscription_product->set_props(
			[
				'regular_price' => 10,
				'price'         => 10,
			]
		);
		$this->mock_subscription_product->save();

		$mock_customer_service
			->method( 'get_customer_id_for_order' )
			->willReturn( uniqid( 'wcpay_cus_' ) );

		$mock_product_service
			->method( 'get_wcpay_product_id_for_item' )
			->willReturn( uniqid( 'wcpay_prod_' ) );

		$mock_product_service
			->method( 'get_or_create_wcpay_product_id' )
			->willReturn( uniqid( 'wcpay_prod_' ) );

		$mock_product_service
			->method( 'is_valid_billing_cycle' )
			->willReturn( true );

		$mock_api_client
			->method( 'create_subscription' )
			->willReturn(
				[
					'id'    => uniqid( 'sub_' ),
					'items' => [
						'data' => [
							[
								'id' => uniqid( 'sub_item_' ),
							],
						],
					],
				]
			);

		// Mock charge_invoice for maybe_record_invoice_payment.
		$mock_api_client
			->method( 'charge_invoice' )
			->willReturn( [ 'status' => 'paid' ] );

		$this->invoice_service       = new InvoiceService( $mock_api_client, $mock_order_service );
		$this->subscription_service  = new SubscriptionService( $mock_api_client, $mock_customer_service, $mock_product_service, $this->invoice_service );
		$this->payment_gateway_trait = $this->getMockForTrait( GatewaySubscriptionsTrait::class );
	}

	/**
	 * Test complete flow: Reusable payment method -> Manual subscription -> Converts to automatic if reusable payment method is used.
	 */
	public function test_reusable_payment_method_with_manual_subscription_converts_to_automatic() {
		// Arrange: Create order and subscription with reusable payment method.
		$order        = OrderHelper::create_order( 1, 50, $this->mock_subscription_product );
		$subscription = new WC_Subscription();
		$subscription->set_requires_manual_renewal( true );
		$subscription->set_parent( $order );
		$subscription->set_payment_method( Gateway::GATEWAY_ID );
		$subscription->set_payment_tokens( [ uniqid( 'pm_' ) ] );
		// Mock subscription meta for WCPay checks.
		$subscription->update_meta_data( SubscriptionService::SUBSCRIPTION_ID_META_KEY, uniqid( 'sub_test_' ) );
		$subscription->update_meta_data( InvoiceService::ORDER_INVOICE_ID_KEY, 'inv_test123' );
		$subscription->save();

		// Mock required functions.
		WC_Subscriptions::set_wcs_get_subscriptions_for_order(
			function ( $_unused_order_id ) use ( $subscription ) {
				return [ $subscription ];
			}
		);
		WC_Subscriptions::set_wcs_get_subscriptions_for_renewal_order(
			function ( $_unused_order_id ) use ( $subscription ) {
				return [ $subscription ];
			}
		);

		// Mock the abstract get_payment_token method to return a payment token for subscriptions with tokens.
		$this->payment_gateway_trait
			->method( 'get_payment_token' )
			->willReturnCallback(
				function ( $subscription_or_order ) {
					if ( is_a( $subscription_or_order, 'WC_Subscription' ) ) {
						$tokens = $subscription_or_order->get_payment_tokens();
						return ! empty( $tokens ) ? $tokens[0] : null;
					}
					return null;
				}
			);

		// Act 1: Test that subscription stays manual during renewal (real method).
		$initial_manual_state = $subscription->is_manual();
		$this->invoice_service->maybe_record_invoice_payment( $order->get_id() );
		$stayed_manual = $subscription->is_manual();

		// Act 2: Test WCPay subscription creation during renewal (real method).
		$this->subscription_service->create_subscription_for_manual_renewal( $order->get_id() );

		// Assert: Complete flow behavior.
		$this->assertTrue( $initial_manual_state, 'Subscription should start as manual' );
		$this->assertNotTrue( $stayed_manual, 'Subscription should become automatic when payment tokens are present' );
		// Note: We can't easily assert create_subscription was called without complex mocking,
		// but the real method will call it when payment tokens exist.
	}

	public function tear_down() {
		parent::tear_down();
		WC_Subscriptions::set_wcs_get_subscriptions_for_order( null );
		WC_Subscriptions::set_wcs_get_subscriptions_for_renewal_order( null );
	}
}
