<?php
/**
 * Class WCPay_Multi_Currency_User_Settings_Tests
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\MultiCurrency;

use Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\Currency;
use Automattic\WooCommerce\Internal\WooPayments\LocalizationService;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use PHPUnit_Framework_MockObject_MockObject;

/**
 * WCPay\MultiCurrency\UserSettings unit tests.
 */
class UserSettingsTest extends WooPaymentsUnitTestCase {
	/**
	 * Mock WCPay\MultiCurrency\MultiCurrency.
	 *
	 * @var \Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\MultiCurrency|PHPUnit_Framework_MockObject_MockObject
	 */
	private $mock_multi_currency;

	/**
	 * WC_Payments_Localization_Service.
	 *
	 * @var LocalizationService
	 */
	private $localization_service;

	/**
	 * WCPay\MultiCurrency\UserSettings instance.
	 *
	 * @var \Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\UserSettings
	 */
	private $user_settings;

	/**
	 * Pre-test setup
	 */
	public function set_up() {
		parent::set_up();

		$this->mock_multi_currency  = $this->createMock( \Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\MultiCurrency::class );
		$this->localization_service = WooPayments::get_localization_service();
		$this->mock_multi_currency
			->method( 'get_enabled_currencies' )
			->willReturn(
				[
					new Currency( $this->localization_service, 'USD' ),
					new Currency( $this->localization_service, 'GBP' ),
					new Currency( $this->localization_service, 'EUR' ),
				]
			);

		$this->user_settings = new \Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\UserSettings( $this->mock_multi_currency );
		$this->user_settings->init_hooks();
	}

	public function test_add_presentment_currency_switch_renders_markup() {
		$this->user_settings->add_presentment_currency_switch();
		$this->expectOutputRegex(
			'/' .
			'<p class="woocommerce-form-row woocommerce-form-row--first form-row form-row-first">' .
			'.+<label for="wcpay_selected_currency">Default currency<\/label>' .
			'.+<select.+name="wcpay_selected_currency"' .
			'.+<span><em>Select your preferred currency for shopping and payments.<\/em><\/span>' .
			'.+<div class="clear"><\/div>' .
			'/s'
		);
	}

	public function test_add_presentment_currency_switch_renders_enabled_currencies() {
		$this->user_settings->add_presentment_currency_switch();
		$this->expectOutputRegex( '/value="USD">&#36; USD.+value="GBP">&pound; GBP.+value="EUR">&euro; EUR/s' );
	}

	public function test_add_presentment_currency_switch_selects_selected_currency() {
		$this->mock_multi_currency->method( 'get_selected_currency' )->willReturn( new Currency( $this->localization_service, 'EUR' ) );
		$this->user_settings->add_presentment_currency_switch();
		$this->expectOutputRegex( '/<option value="GBP">&pound; GBP.+<option value="EUR" selected>&euro; EUR/s' );
	}

	public function test_save_presentment_currency() {
		$original_post                    = $_POST;
		$_POST['wcpay_selected_currency'] = 'GBP';

		try {
			$this->mock_multi_currency
				->expects( $this->once() )
				->method( 'update_selected_currency' )
				->with( 'GBP' );
			$this->user_settings->save_presentment_currency();
		} finally {
			$_POST = $original_post;
		}
	}
}
