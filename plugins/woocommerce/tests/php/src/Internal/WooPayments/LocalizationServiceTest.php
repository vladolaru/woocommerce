<?php
/**
 * Class WC_Payments_Localization_Service_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments;

use Automattic\WooCommerce\Internal\WooPayments\Constants\CountryCode;
use Automattic\WooCommerce\Internal\WooPayments\LocalizationService;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use WP_Object_Cache;

/**
 * WC_Payments_Localization_Service_Test unit tests.
 */
class LocalizationServiceTest extends WooPaymentsUnitTestCase {
	public function tear_down() {
		wp_set_current_user( 0 );
		remove_all_filters( 'locale' );
		remove_all_filters( 'wcpay_eur_format' );

		parent::tear_down();
	}

	public function test_get_currency_format_returns_default_format() {
		$this->assertSame(
			[
				'currency_pos' => 'left',
				'thousand_sep' => ',',
				'decimal_sep'  => '.',
				'num_decimals' => 2,
			],
			( new LocalizationService() )->get_currency_format( 'FFF' )
		);
	}

	public function test_get_currency_format_returns_default_locale_format() {
		$this->assertSame(
			[
				'currency_pos' => 'right_space',
				'thousand_sep' => '.',
				'decimal_sep'  => ',',
				'num_decimals' => 2,
			],
			( new LocalizationService() )->get_currency_format( 'EUR' )
		);
	}

	public function test_get_currency_format_returns_specific_locale_format() {
		$service = new LocalizationService();

		$this->mock_locale( 'nl_NL' );

		$this->assertSame(
			[
				'currency_pos' => 'left_space',
				'thousand_sep' => '.',
				'decimal_sep'  => ',',
				'num_decimals' => 2,
			],
			$service->get_currency_format( 'EUR' )
		);
	}

	public function test_get_currency_format_returns_filtered_format() {
		$service = new LocalizationService();

		$filtered_format = [
			'currency_pos' => 'right_space',
			'thousand_sep' => ' ',
			'decimal_sep'  => '.',
			'num_decimals' => 3,
		];

		$this->mock_locale( 'nl_NL' );

		add_filter(
			'wcpay_eur_format',
			function ( $currency_format, $locale ) use ( $filtered_format ) {
				$this->assertSame( 'nl_NL', $locale );
				$this->assertSame(
					[
						'currency_pos' => 'left_space',
						'thousand_sep' => '.',
						'decimal_sep'  => ',',
						'num_decimals' => 2,
					],
					$currency_format
				);

				return $filtered_format;
			},
			10,
			2
		);

		$this->assertSame(
			$filtered_format,
			$service->get_currency_format( 'EUR' )
		);
	}

	public function test_get_user_locale_returns_default_locale() {
		$en_locale = $this->is_wpcom() ? 'en' : 'en_US';
		$this->assertSame( $en_locale, WooPayments::get_localization_service()->get_user_locale() );
	}

	public function test_get_user_locale_returns_filtered_locale() {
		$this->mock_locale( 'pt_BR' );

		$this->assertSame( 'pt_BR', WooPayments::get_localization_service()->get_user_locale() );
	}

	public function test_get_user_locale_returns_user_locale() {
		$this->mock_locale( 'pt_BR' ); // Make sure filtered locale is ignored.

		wp_set_current_user( 1 );
		wp_get_current_user()->locale = 'en_GB';

		$this->assertSame( 'en_GB', WooPayments::get_localization_service()->get_user_locale() );
	}

	public function test_get_country_locale_data() {
		$country_data = ( new LocalizationService() )->get_country_locale_data( CountryCode::BRAZIL );
		$this->assertSame(
			[
				'currency_code'  => 'BRL',
				'currency_pos'   => 'left_space',
				'thousand_sep'   => '.',
				'decimal_sep'    => ',',
				'num_decimals'   => 2,
				'weight_unit'    => 'kg',
				'dimension_unit' => 'cm',
				'direction'      => 'ltr',
				'default_locale' => 'pt_BR',
				'name'           => 'Brazilian real',
				'singular'       => 'Brazilian real',
				'plural'         => 'Brazilian reals',
				'short_symbol'   => 'R$',
				'locales'        => [
					'default' => [
						'thousand_sep' => '.',
						'decimal_sep'  => ',',
						'direction'    => 'ltr',
						'currency_pos' => 'left_space',
					],
					'pt_BR'   => [
						'thousand_sep' => '.',
						'decimal_sep'  => ',',
						'direction'    => 'ltr',
						'currency_pos' => 'left_space',
					],
				],
			],
			$country_data
		);
	}

	public function test_get_country_locale_data_for_invalid_country() {
		$this->assertSame(
			[],
			( new LocalizationService() )->get_country_locale_data( 'COUNTRY' )
		);
	}

	public function test_transient_data_set() {
		global $wp_object_cache;

		// Give both transients an empty in-memory backend without evicting the caller's cached maps.
		$original_cache  = $wp_object_cache;
		$wp_object_cache = new WP_Object_Cache(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate transient writes in this test.
		$had_cache_mode  = array_key_exists( '_wp_using_ext_object_cache', $GLOBALS );
		$using_ext_cache = wp_using_ext_object_cache( true );
		try {
			new LocalizationService();

			$formats = get_transient( LocalizationService::WCPAY_CURRENCY_FORMAT_TRANSIENT );
			$locales = get_transient( LocalizationService::WCPAY_LOCALE_INFO_TRANSIENT );
			$this->assertSame(
				[
					'currency_pos' => 'left_space',
					'thousand_sep' => '.',
					'decimal_sep'  => ',',
					'num_decimals' => 2,
				],
				$formats['BRL']['pt_BR'] ?? null
			);
			$this->assertSame( 'BRL', $locales['BR']['currency_code'] ?? null );
			$this->assertSame( 'pt_BR', $locales['BR']['default_locale'] ?? null );
		} finally {
			if ( $had_cache_mode ) {
				$GLOBALS['_wp_using_ext_object_cache'] = $using_ext_cache; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The setter treats null as a read.
			} else {
				unset( $GLOBALS['_wp_using_ext_object_cache'] );
			}
			$wp_object_cache = $original_cache; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the caller's cache instance.
		}
	}

	private function mock_locale( $locale ) {
		add_filter(
			'locale',
			function () use ( $locale ) {
				return $locale;
			}
		);
	}
}
