<?php
namespace WCPay\Exceptions;

/**
 * Collects things.
 *
 * @template API_Exception of \WC_Payments_Account
 * @method \WC_Payments_Account get( \WC_Payments_Account $account )
 * @property-read \WC_Payments_Account $account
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
