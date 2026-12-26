<?php
/**
 * Class WC_Payments_Account
 */

namespace Automattic\WooCommerce\Internal\WooPayments;

use WC_Logger;

defined( 'ABSPATH' ) || exit;

/**
 * The merchant's account.
 */
class Account {
	/**
	 * Writes to the log.
	 *
	 * @var WC_Logger
	 */
	private $logger;

	/**
	 * Takes the logger.
	 *
	 * @param WC_Logger $logger Writes to the log.
	 */
	public function __construct( WC_Logger $logger ) {
		$this->logger = $logger;
	}

	/**
	 * The account's country.
	 */
	public function country(): string {
		return 'US';
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WC_Payments_Account', false ) || \class_alias( Account::class, 'WC_Payments_Account', false );
