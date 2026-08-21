<?php
/**
 * Interface MultiCurrencyLocalizationInterface
 *
 * @package WooCommerce\Payments\MultiCurrency\Interfaces
 */

namespace Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\Interfaces;

defined( 'ABSPATH' ) || exit;

interface MultiCurrencyLocalizationInterface {

	/**
	 * Retrieves the currency's format from mapped data.
	 *
	 * @param string $currency_code The currency code.
	 *
	 * @return array The currency's format.
	 */
	public function get_currency_format( $currency_code ): array;

	/**
	 * Returns the locale data for a country.
	 *
	 * @param string $country Country code.
	 *
	 * @return array Array with the country's locale data. Empty array if country not found.
	 */
	public function get_country_locale_data( $country ): array;
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \interface_exists( 'WCPay\\MultiCurrency\\Interfaces\\MultiCurrencyLocalizationInterface', false ) || \class_alias( MultiCurrencyLocalizationInterface::class, 'WCPay\\MultiCurrency\\Interfaces\\MultiCurrencyLocalizationInterface', false );
