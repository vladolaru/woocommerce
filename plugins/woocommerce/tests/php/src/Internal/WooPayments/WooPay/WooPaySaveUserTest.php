<?php
/**
 * Class WooPay_Save_User_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\WooPay;

use Automattic\WooCommerce\Internal\WooPayments\WooPay\WooPaySaveUser;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\CheckoutEndpointFixtureTrait;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

// Test helpers are not autoloaded.
require_once __DIR__ . '/../Helpers/CheckoutEndpointFixtureTrait.php';

/**
 * WooPay_Save_User unit tests.
 */
class WooPaySaveUserTest extends WooPaymentsUnitTestCase {
	use CheckoutEndpointFixtureTrait;

	/**
	 * System under test.
	 *
	 * @var WooPaySaveUser
	 */
	private $save_user;

	public function set_up() {
		parent::set_up();

		// Loaded only when WooPay is enabled.
		require_once WCPAY_ABSPATH . '../src/Internal/WooPayments/WooPay/WooPaySaveUser.php';

		$this->connect_test_mode_account();
		$this->turn_on_woopay( WooPayments::get_gateway() );
		$this->save_user = new WooPaySaveUser();
	}

	public function tear_down() {
		$this->tear_down_checkout_endpoint_fixture();
		parent::tear_down();
	}

	public function test_order_received_page_registers_the_save_user_assets_without_loading_them() {
		$this->view_checkout_endpoint( [ 'order-received' => '7725' ] );

		[ $scripts, $styles ] = $this->run_in_fresh_registries( [ $this->save_user, 'register_checkout_page_scripts' ] );

		$this->assertNotFalse( $scripts->query( 'WCPAY_WOOPAY', 'registered' ) );
		$this->assertFalse( $scripts->query( 'WCPAY_WOOPAY', 'enqueued' ) );
		$this->assertNotEmpty( $scripts->get_data( 'WCPAY_WOOPAY', 'data' ) );
		$this->assertNotFalse( $styles->query( 'WCPAY_WOOPAY', 'registered' ) );
		$this->assertFalse( $styles->query( 'WCPAY_WOOPAY', 'enqueued' ) );
	}

	public function test_order_pay_page_loads_the_save_user_assets() {
		// With both endpoints in the request the assets still load: the shortcode checkout gives order-pay priority and can show the payment form.
		$this->view_checkout_endpoint(
			[
				'order-pay'      => '7727',
				'order-received' => '',
			]
		);

		[ $scripts, $styles ] = $this->run_in_fresh_registries( [ $this->save_user, 'register_checkout_page_scripts' ] );

		$this->assertTrue( $scripts->query( 'WCPAY_WOOPAY', 'enqueued' ) );
		$this->assertTrue( $styles->query( 'WCPAY_WOOPAY', 'enqueued' ) );
	}

	/**
	 * Some plugins that show the checkout form elsewhere (a community profile tab, for one) filter WooCommerce's
	 * order-received check to true on that form.
	 */
	public function test_checkout_form_another_plugin_reports_as_order_received_loads_the_save_user_assets() {
		$this->view_checkout_endpoint( [] );
		add_filter( 'woocommerce_is_order_received_page', '__return_true' );

		[ $scripts, $styles ] = $this->run_in_fresh_registries( [ $this->save_user, 'register_checkout_page_scripts' ] );

		$this->assertTrue( $scripts->query( 'WCPAY_WOOPAY', 'enqueued' ) );
		$this->assertTrue( $styles->query( 'WCPAY_WOOPAY', 'enqueued' ) );
	}
}
