<?php
/**
 * Class WC_Payments_Subscriptions_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Subscriptions;

use Automattic\WooCommerce\Internal\WooPayments\Subscriptions\Subscriptions;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * WC_Payments_Subscriptions unit tests.
 */
class SubscriptionsTest extends WooPaymentsUnitTestCase {

	/**
	 * Tests WC_Payments_Subscriptions::get_product_service().
	 */
	public function test_get_product_service() {
		$this->assertInstanceOf( 'Automattic\WooCommerce\Internal\WooPayments\Subscriptions\ProductService', Subscriptions::get_product_service() );
	}

	/**
	 * Tests WC_Payments_Subscriptions::get_invoice_service().
	 */
	public function test_get_invoice_service() {
		$this->assertInstanceOf( 'Automattic\WooCommerce\Internal\WooPayments\Subscriptions\InvoiceService', Subscriptions::get_invoice_service() );
	}

	/**
	 * Tests WC_Payments_Subscriptions::get_subscription_service().
	 */
	public function test_get_subscription_service() {
		$this->assertInstanceOf( 'Automattic\WooCommerce\Internal\WooPayments\Subscriptions\SubscriptionService', Subscriptions::get_subscription_service() );
	}

	/**
	 * Tests WC_Payments_Subscriptions::get_subscription_service().
	 */
	public function test_get_event_handler() {
		$this->assertInstanceOf( 'Automattic\WooCommerce\Internal\WooPayments\Subscriptions\SubscriptionsEventHandler', Subscriptions::get_event_handler() );
	}
}
