<?php
/**
 * Class WC_Payments_Subscriptions.
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Subscriptions;

use Automattic\WooCommerce\Internal\WooPayments\Account;
use Automattic\WooCommerce\Internal\WooPayments\CustomerService;
use Automattic\WooCommerce\Internal\WooPayments\OrderService;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\TokenService;
use WC_Subscriptions;
use WCS_Staging;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Class for loading WooCommerce Payments Subscriptions.
 */
class Subscriptions {

	/**
	 * Instance of WC_Payments_Product_Service, created in init function.
	 *
	 * @var ProductService
	 */
	private static $product_service;

	/**
	 * Instance of WC_Payments_Order_Service, created in init function.
	 *
	 * @var OrderService
	 */
	private static $order_service;

	/**
	 * Instance of WC_Payments_Invoice_Service, created in init function.
	 *
	 * @var InvoiceService
	 */
	private static $invoice_service;

	/**
	 * Instance of WC_Payments_Subscription_Service, created in init function.
	 *
	 * @var SubscriptionService
	 */
	private static $subscription_service;

	/**
	 * Instance of WC_Payments_Subscriptions_Event_Handler, created in init function.
	 *
	 * @var SubscriptionsEventHandler
	 */
	private static $event_handler;

	/**
	 * Instance of WC_Payments_Subscriptions_Migrator, created in init function.
	 *
	 * @var SubscriptionsMigrator
	 */
	private static $stripe_billing_migrator;

	/**
	 * Initialize WooCommerce Payments subscriptions. (Stripe Billing)
	 *
	 * @param ApiClient       $api_client       WCPay API client.
	 * @param CustomerService $customer_service WCPay Customer Service.
	 * @param OrderService    $order_service    WCPay Order Service.
	 * @param Account          $account          WC_Payments_Account.
	 * @param TokenService    $token_service    WC_Payments_Token_Service.
	 */
	public static function init( ApiClient $api_client, CustomerService $customer_service, OrderService $order_service, Account $account, TokenService $token_service ) {
		// Store dependencies.
		self::$order_service = $order_service;

		// Instantiate additional classes.
		self::$product_service      = new ProductService( $api_client, $account );
		self::$invoice_service      = new InvoiceService( $api_client, self::$order_service );
		self::$subscription_service = new SubscriptionService( $api_client, $customer_service, self::$product_service, self::$invoice_service );
		self::$event_handler        = new SubscriptionsEventHandler( self::$invoice_service, self::$subscription_service );

		self::$product_service->init_hooks();
		self::$invoice_service->init_hooks();
		self::$subscription_service->init_hooks();

		( new SubscriptionChangePaymentMethodHandler() )->init_hooks();
		( new SubscriptionsPluginNoticeManager() )->init_hooks();
		( new SubscriptionsEmptyStateManager( $account ) )->init_hooks();
		( new SubscriptionsOnboardingHandler( $account ) )->init_hooks();
		( new SubscriptionMinimumAmountHandler( $api_client ) )->init_hooks();

		// Only disable bundled subscriptions UI when the full WooCommerce Subscriptions plugin is not active.
		if ( ! class_exists( 'WC_Subscriptions' ) ) {
			( new SubscriptionsDisabler() )->init_hooks();
		}

		if ( class_exists( 'WCS_Background_Repairer' ) && function_exists( 'wcs_get_orders_with_meta_query' ) ) {
			self::$stripe_billing_migrator = new SubscriptionsMigrator( $api_client, $token_service );
			self::$stripe_billing_migrator->init_hooks();
		}
	}

	/**
	 * Get the Event Handler class instance.
	 *
	 * @return SubscriptionsEventHandler
	 */
	public static function get_event_handler() {
		return self::$event_handler;
	}

	/**
	 * Returns the the product service instance.
	 *
	 * @return ProductService The product service object.
	 */
	public static function get_product_service() {
		return self::$product_service;
	}

	/**
	 * Returns the the invoice service instance.
	 *
	 * @return InvoiceService
	 */
	public static function get_invoice_service() {
		return self::$invoice_service;
	}

	/**
	 * Returns the the subscription service instance.
	 *
	 * @return SubscriptionService
	 */
	public static function get_subscription_service() {
		return self::$subscription_service;
	}

	/**
	 * Returns the the Stripe Billing migrator instance.
	 *
	 * @return SubscriptionsMigrator
	 */
	public static function get_stripe_billing_migrator() {
		return self::$stripe_billing_migrator;
	}

	/**
	 * Determines if this is a duplicate/staging site.
	 *
	 * This function is a wrapper for WCS_Staging::is_duplicate_site().
	 *
	 * @return bool Whether the site is a duplicate URL or not.
	 */
	public static function is_duplicate_site() {
		if ( class_exists( 'WC_Subscriptions' )
				&& version_compare( WC_Subscriptions::$version, '4.0.0', '<' )
				&& method_exists( 'WC_Subscriptions', 'is_duplicate_site' )
			) {
			return WC_Subscriptions::is_duplicate_site();
		}

		return class_exists( 'WCS_Staging' )
			&& method_exists( 'WCS_Staging', 'is_duplicate_site' )
			&& WCS_Staging::is_duplicate_site();
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WC_Payments_Subscriptions', false ) || \class_alias( Subscriptions::class, 'WC_Payments_Subscriptions', false );
