<?php
/**
 * WeChat Pay Payment Method Definition
 *
 * @package WCPay\PaymentMethods\Configs\Definitions
 */

namespace Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions;

use Automattic\WooCommerce\Internal\WooPayments\PluginManagement\AssetLocator;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Interfaces\PaymentMethodDefinitionInterface;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Constants\PaymentMethodCapability;
use Automattic\WooCommerce\Internal\WooPayments\Constants\CountryCode;
use Automattic\WooCommerce\Internal\WooPayments\Constants\CurrencyCode;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Utils\PaymentMethodUtils;

/**
 * Class implementing the WeChat Pay payment method definition.
 */
class WechatPayDefinition implements PaymentMethodDefinitionInterface {

	/**
	 * Get the internal ID for the payment method
	 *
	 * @return string
	 */
	public static function get_id(): string {
		return 'wechat_pay';
	}

	/**
	 * Get the keywords for the payment method. These are used by the duplicate detection service.
	 *
	 * @return string[]
	 */
	public static function get_keywords(): array {
		return [ 'wechat_pay', 'wechatpay' ];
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
		return __( 'WeChat Pay', 'woocommerce' );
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
		return __( 'A digital wallet for customers with mainland China WeChat Pay wallets. Regional versions like WeChat Pay HK are not supported.', 'woocommerce' );
	}

	/**
	 * Get the list of supported currencies
	 *
	 * @return string[] Array of currency codes
	 */
	public static function get_supported_currencies(): array {
		$account         = \Automattic\WooCommerce\Internal\WooPayments\WooPayments::get_account_service()->get_cached_account_data();
		$account_country = isset( $account['country'] ) ? strtoupper( $account['country'] ) : '';

		// For all European countries in the supported list, return EUR.
		if ( in_array(
			$account_country,
			[
				CountryCode::AUSTRIA,
				CountryCode::BELGIUM,
				CountryCode::FINLAND,
				CountryCode::FRANCE,
				CountryCode::GERMANY,
				CountryCode::IRELAND,
				CountryCode::ITALY,
				CountryCode::LUXEMBOURG,
				CountryCode::NETHERLANDS,
				CountryCode::PORTUGAL,
				CountryCode::SPAIN,
			],
			true
		) ) {
			return [ CurrencyCode::EURO ];
		}

		if ( CountryCode::AUSTRALIA === $account_country ) {
			return [ CurrencyCode::AUSTRALIAN_DOLLAR ];
		}

		if ( CountryCode::CANADA === $account_country ) {
			return [ CurrencyCode::CANADIAN_DOLLAR ];
		}

		if ( CountryCode::DENMARK === $account_country ) {
			return [ CurrencyCode::DANISH_KRONE ];
		}

		if ( CountryCode::HONG_KONG === $account_country ) {
			return [ CurrencyCode::HONG_KONG_DOLLAR ];
		}

		if ( CountryCode::JAPAN === $account_country ) {
			return [ CurrencyCode::JAPANESE_YEN ];
		}

		if ( CountryCode::NORWAY === $account_country ) {
			return [ CurrencyCode::NORWEGIAN_KRONE ];
		}

		if ( CountryCode::SINGAPORE === $account_country ) {
			return [ CurrencyCode::SINGAPORE_DOLLAR ];
		}

		if ( CountryCode::SWEDEN === $account_country ) {
			return [ CurrencyCode::SWEDISH_KRONA ];
		}

		if ( CountryCode::SWITZERLAND === $account_country ) {
			return [ CurrencyCode::SWISS_FRANC ];
		}

		if ( CountryCode::UNITED_KINGDOM === $account_country ) {
			return [ CurrencyCode::POUND_STERLING ];
		}

		if ( CountryCode::UNITED_STATES === $account_country ) {
			return [ CurrencyCode::UNITED_STATES_DOLLAR ];
		}

		return [ 'NONE_SUPPORTED' ];
	}

	/**
	 * Get the list of supported countries
	 *
	 * @param string|null $_unused_account_country Optional. The merchant's account country.
	 * @return string[] Array of country codes
	 */
	public static function get_supported_countries( ?string $_unused_account_country = null ): array {
		return [
			CountryCode::UNITED_STATES,
			CountryCode::AUSTRALIA,
			CountryCode::CANADA,
			CountryCode::AUSTRIA,
			CountryCode::BELGIUM,
			CountryCode::DENMARK,
			CountryCode::FINLAND,
			CountryCode::FRANCE,
			CountryCode::GERMANY,
			CountryCode::IRELAND,
			CountryCode::ITALY,
			CountryCode::LUXEMBOURG,
			CountryCode::NETHERLANDS,
			CountryCode::NORWAY,
			CountryCode::PORTUGAL,
			CountryCode::SPAIN,
			CountryCode::SWEDEN,
			CountryCode::SWITZERLAND,
			CountryCode::UNITED_KINGDOM,
			CountryCode::HONG_KONG,
			CountryCode::JAPAN,
			CountryCode::SINGAPORE,
		];
	}

	/**
	 * Get the payment method capabilities
	 *
	 * @return string[]
	 */
	public static function get_capabilities(): array {
		return [
			PaymentMethodCapability::REFUNDS,
			PaymentMethodCapability::MULTI_CURRENCY,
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
		return AssetLocator::get_url( 'assets/images/payment-methods/wechat-pay.svg' );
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
	 * @param string|null $account_country Optional. The merchant's account country.
	 *
	 * @return string
	 */
	public static function get_settings_icon_url( ?string $account_country = null ): string {
		return self::get_icon_url( $account_country );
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
		return [];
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
	 * @param string $_unused_currency The currency code.
	 * @param string $_unused_country The country code.
	 *
	 * @return int|null The minimum amount or null if no minimum.
	 */
	public static function get_minimum_amount( string $_unused_currency, string $_unused_country ): ?int {
		return null;
	}

	/**
	 * Get the maximum amount for this payment method for a given currency and country
	 *
	 * @param string $_unused_currency The currency code.
	 * @param string $_unused_country The country code.
	 *
	 * @return int|null The maximum amount or null if no maximum.
	 */
	public static function get_maximum_amount( string $_unused_currency, string $_unused_country ): ?int {
		return null;
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\PaymentMethods\\Configs\\Definitions\\WechatPayDefinition', false ) || \class_alias( WechatPayDefinition::class, 'WCPay\\PaymentMethods\\Configs\\Definitions\\WechatPayDefinition', false );
