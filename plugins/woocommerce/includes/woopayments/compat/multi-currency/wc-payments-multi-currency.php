<?php
/**
 * Main functions to start MultiCurrency class.
 *
 * @package WooCommerce\Payments
 */

use Automattic\WooCommerce\Internal\WooPayments\Features;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;

defined( 'ABSPATH' ) || exit;

/**
 * Whether this is the Multi-Currency setup flow.
 */
function wcpay_multi_currency_onboarding_check() {
	$is_setup_page = false;

	// Skip checking the HTTP referer if it is a cron job.
	if ( ! defined( 'DOING_CRON' ) ) {
		$http_referer = sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ?? '' ) );
		if ( ! empty( $http_referer ) ) {
			$is_setup_page = strpos( $http_referer, 'multi-currency-setup' ) !== false;
		}
	}

	return $is_setup_page && current_user_can( 'manage_woocommerce' );
}

/**
 * Returns the MultiCurrency singleton.
 *
 * This function is declared unconditionally, on purpose: PHP hoists top-level function declarations
 * at compile time, so the early `return` below never prevented it from existing, and callers across
 * the plugin and in third-party code — including `MultiCurrency::instance()`, which delegates here —
 * rely on it being available whether or not the feature is enabled. When the module is disabled
 * (see `MultiCurrency::is_enabled()`), the instance is inert: it registers no hooks, and
 * `MultiCurrency::init()` refuses to initialize, so its getters return empty collections and the
 * store currency.
 *
 * @return \Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\MultiCurrency
 */
function WC_Payments_Multi_Currency() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid
	static $instance = null;

	if ( is_null( $instance ) ) {
		$instance = new \Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\MultiCurrency(
			WooPayments::get_settings_service(),
			WooPayments::get_payments_api_client(),
			WooPayments::get_account_service(),
			WooPayments::get_localization_service(),
			WooPayments::get_database_cache()
		);

		if ( \Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\MultiCurrency::is_enabled() ) {
			$instance->init_hooks();
		}
	}

	return $instance;
}

// Deliberately class-free: this file is included on every request of every store, and referencing
// MultiCurrency here would autoload it even where the feature is off, fataling during an old/new file
// mix while a manual update is in progress. This is the same predicate as MultiCurrency::is_enabled();
// keep the two in sync.
if ( ! Features::is_customer_multi_currency_enabled() && ! wcpay_multi_currency_onboarding_check() ) {
	return;
}

add_action( 'plugins_loaded', 'WC_Payments_Multi_Currency', 12 );

/**
 * Cleans up after multi-currency. Called when WooPayments leaves the store.
 *
 * @see \Automattic\WooCommerce\Internal\WooPayments\PluginManagement\StoreLifecycle::leave()
 */
function wcpay_multi_currency_deactivated() {
	\Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\MultiCurrency::remove_woo_admin_notes();
}

if ( ! function_exists( 'wc_get_currency_switcher_markup' ) ) {
	/**
	 * Gets the switcher widget markup.
	 *
	 * @param array $instance The widget's instance settings.
	 * @param array $args     The widget's arguments.
	 *
	 * @return string The widget markup.
	 */
	function wc_get_currency_switcher_markup( array $instance = [], array $args = [] ): string {
		return WC_Payments_Multi_Currency()->get_switcher_widget_markup( $instance, $args );
	}
}
