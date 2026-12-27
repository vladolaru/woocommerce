<?php
/**
 * Class AssetLocator
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\PluginManagement;

/**
 * Decides where the scripts, styles and images of WooPayments are served from. Nothing else should.
 *
 * Only for the files in `dist/`, `assets/` and `includes/subscriptions/assets/`. This is not an extension point.
 */
class AssetLocator {
	/**
	 * Where core serves the files from: how a path begins in the extension, and how it begins in WooCommerce's folder.
	 */
	private const PLACES = [
		'dist/'                              => 'assets/client/woopayments/',
		'assets/css/'                        => 'assets/css/woopayments-',
		'assets/fonts/'                      => 'assets/fonts/',
		'assets/images/'                     => 'assets/images/woopayments/',
		'includes/subscriptions/assets/css/' => 'assets/css/woopayments-subscriptions-',
		'includes/subscriptions/assets/js/'  => 'assets/js/admin/woopayments-subscriptions-',
	];

	/**
	 * Returns the URL of a file.
	 *
	 * @param string $file Path of the file in the plugin, e.g. `dist/index.js`.
	 * @return string
	 */
	public static function get_url( string $file ): string {
		return plugins_url( self::get_place( $file ), WC_PLUGIN_FILE );
	}

	/**
	 * Returns the path of a file on disk.
	 *
	 * @param string $file Path of the file in the plugin, e.g. `dist/index.js`.
	 * @return string
	 */
	public static function get_path( string $file ): string {
		return dirname( WC_PLUGIN_FILE ) . '/' . self::get_place( $file );
	}

	/**
	 * Returns the place of a file, counted from WooCommerce's folder.
	 *
	 * @param string $file Path of the file in the extension.
	 * @return string
	 */
	private static function get_place( string $file ): string {
		foreach ( self::PLACES as $start => $place ) {
			if ( 0 === strpos( $file, $start ) ) {
				return $place . substr( $file, strlen( $start ) );
			}
		}
		return $file;
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Internal\\PluginManagement\\AssetLocator', false ) || \class_alias( AssetLocator::class, 'WCPay\\Internal\\PluginManagement\\AssetLocator', false );
