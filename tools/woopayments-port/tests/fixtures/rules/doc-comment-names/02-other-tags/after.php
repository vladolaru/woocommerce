<?php
namespace WCPay\Exceptions;

/**
 * Collects things.
 *
 * @template API_Exception of \Automattic\WooCommerce\Internal\WooPayments\Account
 * @method \Automattic\WooCommerce\Internal\WooPayments\Account get( \Automattic\WooCommerce\Internal\WooPayments\Account $account )
 * @property-read \Automattic\WooCommerce\Internal\WooPayments\Account $account
 */
class Collector {
	/**
	 * Gives the first one.
	 *
	 * @phpstan-param API_Exception $first
	 * @return API_Exception
	 */
	public function first( $first ) {}
}
