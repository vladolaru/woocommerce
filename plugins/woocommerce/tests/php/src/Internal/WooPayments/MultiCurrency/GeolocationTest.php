<?php
/**
 * Class WCPay_Multi_Currency_Geolocation_Tests
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\MultiCurrency;

use Automattic\WooCommerce\Internal\WooPayments\LocalizationService;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * WCPay\MultiCurrency\Geolocation unit tests.
 */
class GeolocationTest extends WooPaymentsUnitTestCase {
	/**
	 * WC_Payments_Localization_Service mock.
	 *
	 * @var LocalizationService
	 */
	private $mock_localization_service;

	/**
	 * WCPay\MultiCurrency\Geolocation instance.
	 *
	 * @var \Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\Geolocation
	 */
	private $geolocation;

	/**
	 * Pre-test setup.
	 */
	public function set_up() {
		parent::set_up();

		$this->mock_localization_service = $this->createMock( LocalizationService::class );
		$this->geolocation               = new \Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\Geolocation( $this->mock_localization_service );
	}

	/**
	 * Post-test cleanup.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_all_filters( 'woocommerce_geolocate_ip' );
		remove_all_filters( 'woocommerce_customer_default_location' );

		parent::tear_down();
	}

	public function test_get_country_by_customer_location_returns_geolocation_country() {
		add_filter(
			'woocommerce_geolocate_ip',
			function () {
				return 'CA';
			}
		);
		$this->assertSame( 'CA', $this->geolocation->get_country_by_customer_location() );
	}

	public function test_get_country_by_customer_location_returns_default_country_when_no_geolocation() {
		add_filter(
			'woocommerce_geolocate_ip',
			function () {
				return '';
			}
		);

		add_filter(
			'woocommerce_customer_default_location',
			function () {
				return 'BR';
			}
		);

		$this->assertSame( 'BR', $this->geolocation->get_country_by_customer_location() );
	}

	public function test_get_currency_by_customer_location_returns_geolocation_currency_code() {
		$this->mock_localization_service->method( 'get_country_locale_data' )->with( 'CA' )->willReturn( [ 'currency_code' => 'CAD' ] );

		add_filter(
			'woocommerce_geolocate_ip',
			function () {
				return 'CA';
			}
		);

		$this->assertSame( 'CAD', $this->geolocation->get_currency_by_customer_location() );
	}

	public function test_get_currency_by_customer_location_returns_default_currency_code() {
		$this->mock_localization_service->method( 'get_country_locale_data' )->with( 'BR' )->willReturn( [ 'currency_code' => 'BRL' ] );

		add_filter(
			'woocommerce_geolocate_ip',
			function () {
				return '';
			}
		);
		add_filter(
			'woocommerce_customer_default_location',
			function () {
				return 'BR';
			}
		);

		$this->assertSame( 'BRL', $this->geolocation->get_currency_by_customer_location() );
	}

	public function test_get_currency_by_customer_location_returns_null() {
		add_filter(
			'woocommerce_geolocate_ip',
			function () {
				return '';
			}
		);
		add_filter(
			'woocommerce_customer_default_location',
			function () {
				return '';
			}
		);
		$this->assertSame( null, $this->geolocation->get_currency_by_customer_location() );
	}
}
