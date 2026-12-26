<?php
/**
 * Class WC_Payments
 */

defined( 'ABSPATH' ) || exit;

use WCPay\Exceptions\API_Exception;

/**
 * Starts everything.
 */
class WC_Payments {
	/**
	 * The account.
	 *
	 * @var WC_Payments_Account
	 */
	private static $account;

	/**
	 * Entry point.
	 *
	 * @throws API_Exception When the server does not answer.
	 */
	public static function init() {
		include_once __DIR__ . '/class-wc-payments-account.php';
		require_once __DIR__ . '/wcpay-functions.php';

		self::$account = new WC_Payments_Account( new WC_Logger() );
		if ( ! class_exists( 'WC_Payments_Account' ) ) {
			throw new API_Exception( 'No account' );
		}
	}
}
