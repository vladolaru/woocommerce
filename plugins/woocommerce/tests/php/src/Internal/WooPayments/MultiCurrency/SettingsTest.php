<?php
/**
 * Class WCPay_Multi_Currency_Settings_Tests
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\MultiCurrency;

use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use PHPUnit_Framework_MockObject_MockObject;

/**
 * WCPay\MultiCurrency\Settings unit tests.
 */
class SettingsTest extends WooPaymentsUnitTestCase {
	/**
	 * Mock WCPay\MultiCurrency\MultiCurrency.
	 *
	 * @var \Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\MultiCurrency|PHPUnit_Framework_MockObject_MockObject
	 */
	private $mock_multi_currency;

	/**
	 * WCPay\MultiCurrency\Settings instance.
	 *
	 * @var \Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\Settings
	 */
	private $settings;

	/**
	 * Pre-test setup
	 */
	public function set_up() {
		parent::set_up();

		/** @var \Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\MultiCurrency|PHPUnit_Framework_MockObject_MockObject */
		$this->mock_multi_currency = $this->createMock( \Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\MultiCurrency::class );

		// The settings pages file is only included in woocommerce_get_settings_pages, so we need to manually include it here.
		$this->settings = new \Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\Settings( $this->mock_multi_currency );
		$this->settings->init_hooks();
	}

	/**
	 * @dataProvider woocommerce_action_provider
	 */
	public function test_registers_internal_actions_with_account( $action, $function_name ) {
		$this->assertNotFalse(
			has_action( $action, [ $this->settings, $function_name ] ),
			"Action '$action' was not registered with '$function_name'"
		);
	}

	public function woocommerce_action_provider() {
		return [
			[ 'woocommerce_admin_field_wcpay_multi_currency_settings_page', 'wcpay_multi_currency_settings_page' ],
			[ 'admin_print_scripts', 'maybe_add_print_emoji_detection_script' ],
		];
	}
}
