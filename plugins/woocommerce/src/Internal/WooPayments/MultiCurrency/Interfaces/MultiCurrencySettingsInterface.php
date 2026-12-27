<?php
/**
 * Interface MultiCurrencySettingsInterface
 *
 * @package WooCommerce\Payments\MultiCurrency\Interfaces
 */

namespace Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\Interfaces;

defined( 'ABSPATH' ) || exit;

interface MultiCurrencySettingsInterface {

	/**
	 * Checks if dev mode is enabled.
	 *
	 * @return bool
	 */
	public function is_dev_mode(): bool;

	/**
	 * Gets the plugin file path. Multi-currency doesn't use it for its scripts and styles: `AssetLocator` finds those.
	 *
	 * @return string
	 */
	public function get_plugin_file_path(): string;

	/**
	 * Gets the plugin version.
	 *
	 * @return string
	 */
	public function get_plugin_version(): string;
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \interface_exists( 'WCPay\\MultiCurrency\\Interfaces\\MultiCurrencySettingsInterface', false ) || \class_alias( MultiCurrencySettingsInterface::class, 'WCPay\\MultiCurrency\\Interfaces\\MultiCurrencySettingsInterface', false );
