<?php
/**
 * Class WC_Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments;

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Internal\WooPayments\Exceptions\ApiException;
use WC_Logger;

/**
 * Starts everything.
 */
class WooPayments {
	/**
	 * The account.
	 *
	 * @var Account
	 */
	private static $account;

	/**
	 * Entry point.
	 *
	 * @throws ApiException When the server does not answer.
	 */
	public static function init() {
		require_once __DIR__ . '/../../../includes/woopayments/wcpay-functions.php';

		self::$account = new Account( new WC_Logger() );
		if ( ! class_exists( 'Automattic\WooCommerce\Internal\WooPayments\Account' ) ) {
			throw new ApiException( 'No account' );
		}
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WC_Payments', false ) || \class_alias( WooPayments::class, 'WC_Payments', false );
