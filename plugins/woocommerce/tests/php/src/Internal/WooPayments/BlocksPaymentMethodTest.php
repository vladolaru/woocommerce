<?php
/**
 * Class WC_Payments_Blocks_Payment_Method_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments;

use Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry;
use Automattic\WooCommerce\Internal\WooPayments\BlocksPaymentMethod;
use Automattic\WooCommerce\Internal\WooPayments\Features;

/**
 * WC_Payments_Blocks_Payment_Method unit tests.
 */
class BlocksPaymentMethodTest extends WooPaymentsUnitTestCase {

	/**
	 * @var BlocksPaymentMethod
	 */
	private $system_under_test;

	public function set_up() {
		parent::set_up();

		$this->system_under_test = new BlocksPaymentMethod();
		$this->system_under_test->initialize();
		wp_deregister_script( 'stripe' );
	}

	public function tear_down() {
		wp_deregister_script( 'stripe' );
		wp_deregister_script( 'WCPAY_BLOCKS_CHECKOUT' );
		delete_option( Features::STRIPE_JS_DAHLIA_FLAG_NAME );

		parent::tear_down();
	}

	public function test_registers_under_gateway_id_before_initialize() {
		$registry = new PaymentMethodRegistry();

		$registry->register( new BlocksPaymentMethod() );

		$this->assertTrue( $registry->is_registered( 'woocommerce_payments' ) );
		$this->assertFalse( $registry->is_registered( '' ) );
	}

	/**
	 * @dataProvider stripe_js_flag_provider
	 */
	public function test_get_payment_method_script_handles_registers_stripe_js_for_flag( string $flag_value, string $expected_src, $expected_ver ) {
		update_option( Features::STRIPE_JS_DAHLIA_FLAG_NAME, $flag_value );

		$this->system_under_test->get_payment_method_script_handles();

		$this->assertSame( $expected_src, wp_scripts()->registered['stripe']->src );
		$this->assertSame( $expected_ver, wp_scripts()->registered['stripe']->ver );
	}

	public function stripe_js_flag_provider(): array {
		return [
			'flag off' => [ '0', 'https://js.stripe.com/v3/', '3.0' ],
			'flag on'  => [ '1', 'https://js.stripe.com/dahlia/stripe.js', null ],
		];
	}
}
