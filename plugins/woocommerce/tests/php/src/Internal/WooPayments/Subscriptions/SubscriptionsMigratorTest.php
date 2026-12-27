<?php
/**
 * Class WC_Payments_Subscriptions_Migrator Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Subscriptions;

use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\Subscriptions\SubscriptionMigrationLogHandler;
use Automattic\WooCommerce\Internal\WooPayments\Subscriptions\SubscriptionsMigrator;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\PhpunitUtils;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use MockObject;
use ReflectionClass;
use WC_Log_Levels;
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

	public function test_the_file_loads_without_woocommerce_subscriptions() {
		// The test suite always has the parent class, so load the file in a process without it.
		$result = PhpunitUtils::run_in_fresh_process(
			'define( "ABSPATH", "/" ); require $argv[1]; echo "loaded";',
			( new ReflectionClass( SubscriptionsMigrator::class ) )->getFileName()
		);

		$this->assertSame( 'loaded', $result );
	}

	public function test_payments_subscriptions_migrate_simple() {
		$mock_subscription          = new WC_Subscription();
		$mock_wcpay_subscription_id = 'wcpay_subscription_id_12345';

		$mock_subscription->set_content( 'Subscription to migrate' );
		$mock_subscription->update_meta_data( '_wcpay_subscription_id', $mock_wcpay_subscription_id );
		$mock_subscription->save();

		WC_Subscriptions::set_wcs_get_subscription(
			function ( $_unused_id ) use ( $mock_subscription ) {
				return $mock_subscription;
			}
		);

		$this->mock_api_client->expects( $this->once() )
			->method( 'get_subscription' )
			->with( 'wcpay_subscription_id_12345' )
			->willReturn(
				[
					'id'     => $mock_wcpay_subscription_id,
					'status' => 'active',
				]
			);

		$this->mock_api_client->expects( $this->once() )
			->method( 'cancel_subscription' )
			->with( 'wcpay_subscription_id_12345' )
			->willReturn(
				[
					'id' => $mock_wcpay_subscription_id,
				]
			);

		$this->assertEmpty( $mock_subscription->get_meta( '_migrated_wcpay_subscription_id' ) );

		$migrator = new SubscriptionsMigrator( $this->mock_api_client );

		// The migration log handler tests cover writing these diagnostics.
		$discard_migration_log = static function ( $message, $level, $context ) {
			return WC_Log_Levels::DEBUG === $level && SubscriptionMigrationLogHandler::HANDLE === ( $context['source'] ?? null ) ? null : $message;
		};
		add_filter( 'woocommerce_logger_log_message', $discard_migration_log, PHP_INT_MAX, 3 );
		try {
			$migrator->migrate_wcpay_subscription( $mock_subscription->get_id() );
		} finally {
			remove_filter( 'woocommerce_logger_log_message', $discard_migration_log, PHP_INT_MAX );
		}

		$migrated_subscription = new WC_Subscription( $mock_subscription->get_id() );
		$this->assertSame( 'wcpay_subscription_id_12345', $migrated_subscription->get_meta( '_migrated_wcpay_subscription_id' ) );
	}

	/**
	 * A store that activates WooCommerce Subscriptions keeps the built-in subscriptions option on, and must still
	 * find the migration tool.
	 */
	public function test_migration_tool_is_offered_while_the_built_in_subscriptions_option_is_on() {
		update_option( '_wcpay_feature_subscriptions', '1' );
		$migrator = $this->getMockBuilder( SubscriptionsMigrator::class )
			->setConstructorArgs( [ $this->mock_api_client ] )
			->onlyMethods( [ 'get_stripe_billing_subscription_count', 'is_migrating' ] )
			->getMock();
		$migrator->method( 'get_stripe_billing_subscription_count' )->willReturn( 1 );
		$migrator->method( 'is_migrating' )->willReturn( false );

		$tools = $migrator->add_manual_migration_tool( [] );
		delete_option( '_wcpay_feature_subscriptions' );

		$this->assertArrayHasKey( 'migrate_wcpay_subscriptions', $tools );
	}

	public function test_migration_tool_is_not_offered_without_stripe_billing_subscriptions() {
		$migrator = $this->getMockBuilder( SubscriptionsMigrator::class )
			->setConstructorArgs( [ $this->mock_api_client ] )
			->onlyMethods( [ 'get_stripe_billing_subscription_count' ] )
			->getMock();
		$migrator->method( 'get_stripe_billing_subscription_count' )->willReturn( 0 );

		$this->assertSame( [], $migrator->add_manual_migration_tool( [] ) );
	}
}
