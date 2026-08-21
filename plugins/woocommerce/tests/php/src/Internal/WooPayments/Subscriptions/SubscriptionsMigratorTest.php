<?php
/**
 * Class WC_Payments_Subscriptions_Migrator Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Subscriptions;

use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\Subscriptions\SubscriptionsMigrator;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use MockObject;
use WC_Subscription;
use WC_Subscriptions;

/**
 * WC_Payments_Subscriptions_Migrator unit tests.
 */
class SubscriptionsMigratorTest extends WooPaymentsUnitTestCase {

	/**
	 * Mock WC_Payments_API_Client.
	 *
	 * @var ApiClient|MockObject
	 */
	private $mock_api_client;

	/**
	 * Pre-test setup
	 */
	public function set_up() {
		parent::set_up();

		$this->mock_api_client = $this->createMock( ApiClient::class );
	}

	public function test_payments_subscriptions_migrate_simple() {
		$mock_subscription          = new WC_Subscription();
		$mock_wcpay_subscription_id = 'wcpay_subscription_id_12345';

		$mock_subscription->update_meta_data( '_wcpay_subscription_id', $mock_wcpay_subscription_id );
		$mock_subscription->save();

		WC_Subscriptions::set_wcs_get_subscription(
			function ( $_unused_id ) use ( $mock_subscription ) {
				return $mock_subscription;
			}
		);

		$this->mock_api_client->expects( $this->once() )
			->method( 'get_subscription' )
			->with( $mock_wcpay_subscription_id )
			->willReturn(
				[
					'id'     => $mock_wcpay_subscription_id,
					'status' => 'active',
				]
			);

		$this->mock_api_client->expects( $this->once() )
			->method( 'cancel_subscription' )
			->with( $mock_wcpay_subscription_id )
			->willReturn(
				[
					'id' => $mock_wcpay_subscription_id,
				]
			);

		$this->assertEmpty( $mock_subscription->get_meta( '_migrated_wcpay_subscription_id' ) );

		$migrator = new SubscriptionsMigrator( $this->mock_api_client );
		$migrator->migrate_wcpay_subscription( $mock_subscription->get_id() );

		// set WCPay Subscription ID.
		$this->assertEquals( $mock_wcpay_subscription_id, $mock_subscription->get_meta( '_migrated_wcpay_subscription_id' ) );
	}
}
