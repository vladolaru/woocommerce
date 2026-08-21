<?php
/**
 * Trait file for WCPay\Core\Server\Request\Date_Parameters.
 *
 * @package WooCommerce Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request;

use Automattic\WooCommerce\Admin\API\Reports\Customers\DataStore;
use WC_Order;
use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException;

/**
 * Tait for request date parameters.
 */
trait DateParameters {

	/**
	 * Set date after.
	 *
	 * @param string $date_after Date after.
	 *
	 * @return void
	 * @throws \Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException
	 */
	public function set_date_after( string $date_after ) {
		$this->validate_date( $date_after );
		$this->set_param( 'date_after', $date_after );
	}

	/**
	 * Set date before.
	 *
	 * @param string $date_before Date before.
	 *
	 * @return void
	 * @throws \Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException
	 */
	public function set_date_before( string $date_before ) {
		$this->validate_date( $date_before );
		$this->set_param( 'date_before', $date_before );
	}

	/**
	 * Set date between.
	 *
	 * @param array $date_between Date between.
	 *
	 * @return void
	 * @throws InvalidRequestParameterException
	 */
	public function set_date_between( array $date_between ) {
		if ( ! empty( $date_between ) ) {
			foreach ( $date_between as $date ) {
				$this->validate_date( $date );
			}
			$this->set_param( 'date_between', $date_between );
		}
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \trait_exists( 'WCPay\\Core\\Server\\Request\\Date_Parameters', false ) || \class_alias( DateParameters::class, 'WCPay\\Core\\Server\\Request\\Date_Parameters', false );
