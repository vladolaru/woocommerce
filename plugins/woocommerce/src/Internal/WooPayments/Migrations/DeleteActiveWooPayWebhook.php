<?php
/**
 * Class Delete_Active_WooPay_Webhook
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * Class Delete_Active_WooPay_Webhook
 *
 * Fires an event on plugin upgrade to delete the active webhook.
 * Runs only once. We want to know whether existing install had it
 * enabled before the current version.
 */
class DeleteActiveWooPayWebhook {
	/**
	 * Checks whether we should trigger the event.
	 */
	public static function maybe_delete() {
		if ( version_compare( get_option( 'woocommerce_woocommerce_payments_version' ), '4.9.0', '>=' ) ) {
			return;
		}

		self::delete();
	}

	/**
	 * Deletes the active webhook.
	 */
	private static function delete() {
		\Automattic\WooCommerce\Internal\WooPayments\WooPay\WooPayOrderStatusSync::remove_webhook();
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Migrations\\Delete_Active_WooPay_Webhook', false ) || \class_alias( DeleteActiveWooPayWebhook::class, 'WCPay\\Migrations\\Delete_Active_WooPay_Webhook', false );
