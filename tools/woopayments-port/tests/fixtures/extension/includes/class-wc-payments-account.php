<?php
/**
 * Class WC_Payments_Account
 */

defined( 'ABSPATH' ) || exit;

/**
 * The merchant's account.
 */
class WC_Payments_Account {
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
