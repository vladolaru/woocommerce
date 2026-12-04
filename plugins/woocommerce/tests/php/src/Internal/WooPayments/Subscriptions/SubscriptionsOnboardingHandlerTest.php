<?php
/**
 * Class WC_Payments_Subscriptions_Onboarding_Handler_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Subscriptions;

use Automattic\WooCommerce\Internal\WooPayments\Account;
use Automattic\WooCommerce\Internal\WooPayments\Subscriptions\SubscriptionsOnboardingHandler;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use WC_Product_Subscription;
use WC_Subscriptions_Product;

/**
 * WC_Payments_Subscriptions_Onboarding_Handler unit tests.
 */
class SubscriptionsOnboardingHandlerTest extends WooPaymentsUnitTestCase {
	public function set_up() {
		$this->capture_option_cache( SubscriptionsOnboardingHandler::WCPAY_SUBSCRIPTION_AUTO_PUBLISH_PRODUCTS );
		parent::set_up();
	}

	public function test_payments_subscriptions_onboarding_handler_product_save() {
		$account = $this->createMock( Account::class );
		$account->method( 'is_stripe_connected' )->willReturn( true );
		$product_id = $this->queue_subscription_draft();

		$onboarding_handler = new SubscriptionsOnboardingHandler( $account );
		$onboarding_handler->account_data_refreshed();

		$this->assertSame( 'publish', get_post_status( $product_id ) );
		$this->assertSame( [], get_option( SubscriptionsOnboardingHandler::WCPAY_SUBSCRIPTION_AUTO_PUBLISH_PRODUCTS, [] ) );
	}

	public function test_payments_subscriptions_onboarding_handler_product_save_stripe_is_not_connected() {
		$account = $this->createMock( Account::class );
		$account->method( 'is_stripe_connected' )->willReturn( false );
		$product_id = $this->queue_subscription_draft();

		$onboarding_handler = new SubscriptionsOnboardingHandler( $account );
		$onboarding_handler->account_data_refreshed();

		$this->assertSame( 'draft', get_post_status( $product_id ) );
		$this->assertSame( [ $product_id ], get_option( SubscriptionsOnboardingHandler::WCPAY_SUBSCRIPTION_AUTO_PUBLISH_PRODUCTS, [] ) );
	}

	private function queue_subscription_draft(): int {
		WC_Subscriptions_Product::$is_subscription = true;
		$product                                   = new WC_Product_Subscription();
		$product->set_name( 'Subscription awaiting onboarding' );
		$product->set_status( 'draft' );
		$product_id = $product->save();
		$this->restore_captured_option_cache_on_tear_down();
		update_option( SubscriptionsOnboardingHandler::WCPAY_SUBSCRIPTION_AUTO_PUBLISH_PRODUCTS, [ $product_id ] );

		return $product_id;
	}
}
