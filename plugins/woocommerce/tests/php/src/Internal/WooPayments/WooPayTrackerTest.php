<?php
/**
 * Class WooPay_Tracker_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments;

use Automattic\WooCommerce\Internal\WooPayments\WooPayTracker;
use Automattic\WooCommerce\Internal\WooPayments\Account;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\Http;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use Jetpack_Tracks_Event;

/**
 * WooPay_Tracker unit tests.
 */
class WooPayTrackerTest extends WooPaymentsUnitTestCase {
	/**
	 * @var WooPayTracker
	 */
	private $tracker;

	/**
	 * @var Http
	 */
	private $http_client_stub;

	/**
	 * @var Account
	 */
	private $mock_account;

	/**
	 * @var \Automattic\WooCommerce\Internal\WooPayments\DatabaseCache
	 */
	private $mock_cache;

	/**
	 * @var \Automattic\WooCommerce\Internal\WooPayments\DatabaseCache
	 */
	private $cache;

	/**
	 * @var string
	 */
	private $platform_checkout_setting;

	public function setUp(): void {
		parent::setUp();

		$this->http_client_stub = $this->createMock( Http::class );
		$this->http_client_stub->method( 'is_user_connected' )->willReturn( true );
		$this->http_client_stub->method( 'get_connected_user_data' )->willReturn( [ 'ID' => 1234 ] );

		$this->tracker = new WooPayTracker( $this->http_client_stub );
		$this->tracker->init_hooks();

		$this->cache      = WooPayments::get_database_cache();
		$this->mock_cache = $this->createMock( \Automattic\WooCommerce\Internal\WooPayments\DatabaseCache::class );
		WooPayments::set_database_cache( $this->mock_cache );
		WooPayments::get_gateway()->enable();
		$this->platform_checkout_setting = WooPayments::get_gateway()->get_option( 'platform_checkout' );

		$this->mock_account = $this->createMock( Account::class );
		update_option( 'woocommerce_allow_tracking', 'yes' );
	}

	public function tearDown(): void {
		WooPayments::set_database_cache( $this->cache );
		WooPayments::get_gateway()->update_option( 'platform_checkout', $this->platform_checkout_setting );
		parent::tearDown();
	}

	public function test_tracks_obeys_woopay_flag(): void {
		$is_woopay_eligible   = false;
		$is_account_connected = true;

		$this->setup_woopay_environment( $is_woopay_eligible, $is_account_connected );
		$this->assertFalse( $this->tracker->should_enable_tracking() );
	}

	public function test_does_not_track_admin_pages(): void {
		$is_woopay_eligible   = true;
		$is_account_connected = true;
		$is_admin_page        = true;
		$this->setup_woopay_environment( $is_woopay_eligible, $is_account_connected, $is_admin_page );
		$this->assertFalse( $this->tracker->should_enable_tracking() );
	}

	public function test_does_track_non_admins(): void {
		$is_woopay_eligible   = true;
		$is_account_connected = true;
		$this->setup_woopay_environment( $is_woopay_eligible, $is_account_connected );
		WooPayments::get_gateway()->update_option( 'platform_checkout', 'yes' );

		global $wp_roles;
		$all_roles = array_diff( array_keys( $wp_roles->get_names() ), [ 'administrator' ] );

		foreach ( $all_roles as $role ) {
			wp_set_current_user( self::factory()->user->create( [ 'role' => $role ] ) );
			$this->assertTrue( $this->tracker->should_enable_tracking(), "Tracking should be enabled for the $role role." );
		}
	}

	public function test_does_not_track_when_account_not_connected(): void {
		$is_woopay_eligible   = true;
		$is_account_connected = false;
		$this->setup_woopay_environment( $is_woopay_eligible, $is_account_connected );
		$this->assertFalse( $this->tracker->should_enable_tracking() );
	}

	public function test_shopper_tracking_config_is_enabled_when_woopay_is_not_eligible(): void {
		$is_woopay_eligible   = false;
		$is_account_connected = true;
		$this->setup_woopay_environment( $is_woopay_eligible, $is_account_connected );

		$config = $this->tracker->add_tracking_config_to_payment_fields( [] );
		$params = $this->tracker->add_tracking_config_to_express_checkout( [] );

		$this->assertTrue( $config['isShopperTrackingEnabled'] );
		$this->assertTrue( $params['is_shopper_tracking_enabled'] );
	}

	public function test_shopper_tracking_config_is_disabled_when_store_opts_out(): void {
		$is_woopay_eligible   = true;
		$is_account_connected = true;
		$this->setup_woopay_environment( $is_woopay_eligible, $is_account_connected );
		update_option( 'woocommerce_allow_tracking', 'no' );

		$config = $this->tracker->add_tracking_config_to_payment_fields( [] );
		$params = $this->tracker->add_tracking_config_to_express_checkout( [] );

		$this->assertFalse( $config['isShopperTrackingEnabled'] );
		$this->assertFalse( $params['is_shopper_tracking_enabled'] );
	}

	public function test_tracks_build_event_obj_for_admin_events(): void {
		$this->set_account_connected( true );
		$event_name = 'wcadmin_test_event';
		$properties = [ 'test_property' => 'value' ];

		$event_obj = $this->invoke_method( $this->tracker, 'tracks_build_event_obj', [ wp_get_current_user(), $event_name, $properties ] );
		$this->assertEquals( 'value', $event_obj->test_property );
		$this->assertEquals( 1234, $event_obj->_ui );
		$this->assertEquals( $event_name, $event_obj->_en );
	}

	public function test_tracks_build_event_obj_for_shopper_events() {
		$this->set_account_connected( true );
		$event_name = 'wcpay_test_event';
		$properties = [ 'test_property' => 'value' ];

		$event_obj = $this->invoke_method( $this->tracker, 'tracks_build_event_obj', [ wp_get_current_user(), $event_name, $properties ] );

		$this->assertInstanceOf( Jetpack_Tracks_Event::class, $event_obj );
		$this->assertEquals( 'value', $event_obj->test_property );
		$this->assertEquals( 1234, $event_obj->_ui );
		$this->assertEquals( $event_name, $event_obj->_en );
	}

	private function setup_woopay_environment( bool $is_woopay_eligible, bool $is_stripe_connected, bool $is_admin = false ): void {
		$this->set_is_woopay_eligible( $is_woopay_eligible );
		$this->set_account_connected( $is_stripe_connected );
		$this->set_is_admin( $is_admin );
		WooPayments::set_account_service( $this->mock_account );
	}

	/**
	 * Utility method to access protected methods for testing.
	 */
	protected function invoke_method( &$instance, $method_name, array $parameters = [] ) {
		$reflection = new \ReflectionClass( get_class( $instance ) );
		$method     = $reflection->getMethod( $method_name );
		$method->setAccessible( true );
		return $method->invokeArgs( $instance, $parameters );
	}

	/**
	 * Mock is_admin() function.
	 *
	 * @param bool $is_admin
	 */
	private function set_is_admin( bool $is_admin ) {
		global $current_screen;

		if ( ! $is_admin ) {
			$current_screen = null; // phpcs:ignore: WordPress.WP.GlobalVariablesOverride.Prohibited
			return;
		}

		// phpcs:ignore: WordPress.WP.GlobalVariablesOverride.Prohibited
		$current_screen = $this->getMockBuilder( \stdClass::class )
			->setMethods( [ 'in_admin' ] )
			->getMock();

		$current_screen->method( 'in_admin' )->willReturn( $is_admin );
	}

	/**
	 * Cache account details.
	 *
	 * @param $is_woopay_eligible
	 */
	private function set_is_woopay_eligible( $is_woopay_eligible ) {
		$this->mock_cache->method( 'get' )->willReturn( [ 'platform_checkout_eligible' => $is_woopay_eligible ] );
	}

	/**
	 * Set Stripe Account connections status.
	 *
	 * @param $is_stripe_connected
	 */
	private function set_account_connected( $is_stripe_connected ) {
		$this->mock_account
			->method( 'is_stripe_connected' )
			->willReturn( $is_stripe_connected );
	}
}
