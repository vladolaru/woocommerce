<?php
/**
 * Class Amount_Too_Large_Exception
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Class representing Amount_Too_Large_Exception
 */
class AmountTooLargeException extends ApiException {

	/**
	 * Constructor
	 *
	 * @param string $message        The Exception message to throw.
	 * @param int    $http_code      HTTP response code.
	 */
	public function __construct( $message, $http_code ) {
		parent::__construct( $message, 'amount_too_large', $http_code, null, null );
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Exceptions\\Amount_Too_Large_Exception', false ) || \class_alias( AmountTooLargeException::class, 'WCPay\\Exceptions\\Amount_Too_Large_Exception', false );
