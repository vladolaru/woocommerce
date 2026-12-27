<?php
/**
 * Klarna Payment Method Definition
 *
 * @package WCPay\PaymentMethods\Configs\Definitions
 */

namespace Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions;

use Automattic\WooCommerce\Internal\WooPayments\Utils;
use Automattic\WooCommerce\Internal\WooPayments\PluginManagement\AssetLocator;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Interfaces\PaymentMethodDefinitionInterface;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Constants\PaymentMethodCapability;
use Automattic\WooCommerce\Internal\WooPayments\Constants\CountryCode;
use Automattic\WooCommerce\Internal\WooPayments\Constants\CurrencyCode;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Utils\PaymentMethodUtils;

/**
 * Class implementing the Klarna payment method definition.
 */
class KlarnaDefinition implements PaymentMethodDefinitionInterface {

	/**
	 * Get the internal ID for the payment method
	 *
	 * @return string
	 */
	public static function get_id(): string {
		return 'klarna';
	}

	/**
	 * Get the keywords for the payment method. These are used by the duplicate detection service.
	 *
	 * @return string[]
	 */
	public static function get_keywords(): array {
		return [ 'klarna' ];
	}

	/**
	 * Get the Stripe payment method ID
	 *
	 * @return string
	 */
	public static function get_stripe_id(): string {
		return PaymentMethodUtils::get_stripe_id( self::get_id() );
	}

	/**
	 * Get the Stripe PaymentMethod type.
	 *
	 * @return string
	 */
	public static function get_stripe_payment_method_type(): string {
		return self::get_id();
	}

	/**
	 * Get the customer-facing title of the payment method
	 *
	 * @param string|null $_unused_account_country Optional. The merchant's account country.
	 *
	 * @return string
	 */
	public static function get_title( ?string $_unused_account_country = null ): string {
		return __( 'Klarna', 'woocommerce' );
	}

	/**
	 * Get a dynamic title based on charge details from Stripe.
	 *
	 * @param string $_unused_account_country The merchant's account country.
	 * @param array  $_unused_payment_details The payment method details from the Stripe charge.
	 *
	 * @return string|null The dynamic title, or null to use the default get_title().
	 */
	public static function get_title_from_charge_details( string $_unused_account_country, array $_unused_payment_details ): ?string {
		return null;
	}

	/**
	 * Get the title of the payment method for the settings page.
	 *
	 * @param string|null $account_country Optional. The merchant's account country.
	 *
	 * @return string
	 */
	public static function get_settings_label( ?string $account_country = null ): string {
		return self::get_title( $account_country );
	}

	/**
	 * Get the customer-facing description of the payment method
	 *
	 * @param string|null $_unused_account_country Optional. The merchant's account country.
	 * @return string
	 */
	public static function get_description( ?string $_unused_account_country = null ): string {
		return __( 'Offer flexible ways to pay with Klarna: in full, later, or over time.', 'woocommerce' );
	}

	/**
	 * Get the list of supported currencies
	 *
	 * @return string[] Array of currency codes
	 */
	public static function get_supported_currencies(): array {
		return [
			CurrencyCode::UNITED_STATES_DOLLAR,
			CurrencyCode::POUND_STERLING,
			CurrencyCode::EURO,
			CurrencyCode::DANISH_KRONE,
			CurrencyCode::NORWEGIAN_KRONE,
			CurrencyCode::SWEDISH_KRONA,
		];
	}

	/**
	 * Get the list of supported countries.
	 *
	 * Klarna has domestic transaction restrictions with special handling for EEA merchants:
	 * - Non-EEA merchants (e.g., US): Only domestic transactions allowed (single country).
	 * - EEA/UK/Switzerland merchants: Cross-border within EEA allowed, but only to countries
	 *   that share the store's domestic currency.
	 *
	 * @param string|null $account_country Optional. The merchant's account country.
	 *                                     Required for domestic/EEA cross-border logic.
	 * @return string[] Array of country codes
	 */
	public static function get_supported_countries( ?string $account_country = null ): array {
		// All countries where Klarna is available.
		$all_supported_countries = [
			CountryCode::UNITED_STATES,
			CountryCode::UNITED_KINGDOM,
			CountryCode::AUSTRIA,
			CountryCode::GERMANY,
			CountryCode::NETHERLANDS,
			CountryCode::BELGIUM,
			CountryCode::SPAIN,
			CountryCode::ITALY,
			CountryCode::IRELAND,
			CountryCode::DENMARK,
			CountryCode::FINLAND,
			CountryCode::NORWAY,
			CountryCode::SWEDEN,
			CountryCode::FRANCE,
		];

		if ( null === $account_country ) {
			return $all_supported_countries;
		}

		$account_country = strtoupper( $account_country );

		// Countries in the EEA can transact across all other EEA countries.
		// This includes Switzerland and the UK who aren't strictly in the EU.
		$eea_extended_countries = array_merge(
			Utils::get_european_economic_area_countries(),
			[ CountryCode::SWITZERLAND, CountryCode::UNITED_KINGDOM ]
		);

		// If the merchant is NOT in the EEA/UK/Switzerland, apply strict domestic restriction.
		if ( ! in_array( $account_country, $eea_extended_countries, true ) ) {
			// Non-EEA merchants can only accept domestic transactions.
			if ( in_array( $account_country, $all_supported_countries, true ) ) {
				return [ $account_country ];
			}
			return $all_supported_countries;
		}

		// Merchant is in EEA/UK/Switzerland - apply cross-border currency logic.
		$store_currency = strtoupper( \get_woocommerce_currency() );
		$limits         = self::get_limits_per_currency();

		// If the store currency is not supported by Klarna, return no countries.
		if ( ! isset( $limits[ $store_currency ] ) ) {
			return [ 'NONE_SUPPORTED' ];
		}

		// Only countries that support the store's currency are eligible.
		$countries_supporting_currency = array_keys( $limits[ $store_currency ] );

		return array_values( array_intersect( $eea_extended_countries, $countries_supporting_currency ) );
	}

	/**
	 * Get the payment method capabilities
	 *
	 * @return string[]
	 */
	public static function get_capabilities(): array {
		return [
			PaymentMethodCapability::BUY_NOW_PAY_LATER,
			PaymentMethodCapability::REFUNDS,
			PaymentMethodCapability::DOMESTIC_TRANSACTIONS_ONLY,
			PaymentMethodCapability::CAPTURE_LATER,
		];
	}

	/**
	 * Get the URL for the payment method's icon
	 *
	 * @param string|null $_unused_account_country Optional. The merchant's account country.
	 *
	 * @return string
	 */
	public static function get_icon_url( ?string $_unused_account_country = null ): string {
		return AssetLocator::get_url( 'assets/images/payment-methods/klarna-pill.svg' );
	}

	/**
	 * Get the URL for the payment method's dark mode icon
	 *
	 * @param string|null $account_country Optional. The merchant's account country.
	 *
	 * @return string Returns regular icon URL if no dark mode icon exists
	 */
	public static function get_dark_icon_url( ?string $account_country = null ): string {
		return self::get_icon_url( $account_country );
	}

	/**
	 * Get the URL for the payment method's settings icon
	 *
	 * @param string|null $_unused_account_country Optional. The merchant's account country.
	 *
	 * @return string
	 */
	public static function get_settings_icon_url( ?string $_unused_account_country = null ): string {
		return AssetLocator::get_url( 'assets/images/payment-methods/klarna.svg' );
	}

	/**
	 * Get the testing instructions for the payment method
	 *
	 * @param string $_unused_account_country The merchant's account country.
	 * @return string HTML string containing testing instructions
	 */
	public static function get_testing_instructions( string $_unused_account_country ): string {
		return '';
	}

	/**
	 * Get the currency limits for the payment method
	 *
	 * @return array<string,array<string,array{min:int,max:int}>>
	 */
	public static function get_limits_per_currency(): array {
		return [
			CurrencyCode::UNITED_STATES_DOLLAR => [
				CountryCode::UNITED_STATES => [
					'min' => 100,
					'max' => 1000000,
				], // Represents USD 1 - 10,000 USD.
			],
			CurrencyCode::POUND_STERLING       => [
				CountryCode::UNITED_KINGDOM => [
					'min' => 100,
					'max' => 500000,
				], // Represents GBP 1 - 5,000 GBP.
			],
			CurrencyCode::EURO                 => [
				CountryCode::AUSTRIA     => [
					'min' => 100,
					'max' => 1000000,
				], // Represents EUR 1 - 10,000 EUR.
				CountryCode::BELGIUM     => [
					'min' => 100,
					'max' => 1000000,
				], // Represents EUR 1 - 10,000 EUR.
				CountryCode::GERMANY     => [
					'min' => 100,
					'max' => 1000000,
				], // Represents EUR 1 - 10,000 EUR.
				CountryCode::NETHERLANDS => [
					'min' => 100,
					'max' => 500000,
				], // Represents EUR 1 - 5,000 EUR.
				CountryCode::FINLAND     => [
					'min' => 100,
					'max' => 1000000,
				], // Represents EUR 1 - 10,000 EUR.
				CountryCode::SPAIN       => [
					'min' => 100,
					'max' => 1000000,
				], // Represents EUR 1 - 10,000 EUR.
				CountryCode::IRELAND     => [
					'min' => 100,
					'max' => 400000,
				], // Represents EUR 1 - 4,000 EUR.
				CountryCode::ITALY       => [
					'min' => 100,
					'max' => 400000,
				], // Represents EUR 1 - 4,000 EUR.
				CountryCode::FRANCE      => [
					'min' => 100,
					'max' => 400000,
				], // Represents EUR 1 - 4,000 EUR.
			],
			CurrencyCode::DANISH_KRONE         => [
				CountryCode::DENMARK => [
					'min' => 100,
					'max' => 10000000,
				], // Represents DKK 1 - 100,000 DKK.
			],
			CurrencyCode::NORWEGIAN_KRONE      => [
				CountryCode::NORWAY => [
					'min' => 100,
					'max' => 10000000,
				], // Represents NOK 1 - 100,000 NOK.
			],
			CurrencyCode::SWEDISH_KRONA        => [
				CountryCode::SWEDEN => [
					'min' => 100,
					'max' => 10000000,
				], // Represents SEK 1 - 100,000 SEK.
			],
		];
	}

	/**
	 * Whether this payment method is available for the given currency and country
	 *
	 * @param string $currency The currency code to check.
	 * @param string $account_country The merchant's account country.
	 *
	 * @return bool
	 */
	public static function is_available_for( string $currency, string $account_country ): bool {
		return PaymentMethodUtils::is_available_for( self::get_supported_currencies(), self::get_supported_countries( $account_country ), $currency, $account_country );
	}

	/**
	 * Get the minimum amount for this payment method for a given currency and country
	 *
	 * @param string $currency The currency code.
	 * @param string $country The country code.
	 *
	 * @return int|null The minimum amount or null if no minimum.
	 */
	public static function get_minimum_amount( string $currency, string $country ): ?int {
		$limits = self::get_limits_per_currency();

		if ( isset( $limits[ $currency ][ $country ]['min'] ) ) {
			return $limits[ $currency ][ $country ]['min'];
		}

		return null;
	}

	/**
	 * Get the maximum amount for this payment method for a given currency and country
	 *
	 * @param string $currency The currency code.
	 * @param string $country The country code.
	 *
	 * @return int|null The maximum amount or null if no maximum.
	 */
	public static function get_maximum_amount( string $currency, string $country ): ?int {
		$limits = self::get_limits_per_currency();

		if ( isset( $limits[ $currency ][ $country ]['max'] ) ) {
			return $limits[ $currency ][ $country ]['max'];
		}

		return null;
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\PaymentMethods\\Configs\\Definitions\\KlarnaDefinition', false ) || \class_alias( KlarnaDefinition::class, 'WCPay\\PaymentMethods\\Configs\\Definitions\\KlarnaDefinition', false );
