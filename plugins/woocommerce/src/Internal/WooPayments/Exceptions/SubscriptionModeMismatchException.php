<?php
/**
 * Class Subscription_Mode_Mismatch_Exception
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Exceptions;

use Automattic\WooCommerce\Internal\WooPayments\Exceptions\BaseException;

defined( 'ABSPATH' ) || exit;

/**
 * Subscription_Mode_Mismatch_Exception class.
 */
class SubscriptionModeMismatchException extends BaseException {

	/**
	 * Subscription_Mode_Mismatch_Exception constructor.
	 *
	 * @param string          $message  The exception message.
	 * @param int             $code     The exception code.
	 * @param \Throwable|null $previous The previous exception.
	 */
	public function __construct( $message = 'The subscription mode does not match the current WooPayments mode.', $code = 0, $previous = null ) {
		parent::__construct( $message, 'subscription_mode_mismatch', $code, $previous );
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Exceptions\\Subscription_Mode_Mismatch_Exception', false ) || \class_alias( SubscriptionModeMismatchException::class, 'WCPay\\Exceptions\\Subscription_Mode_Mismatch_Exception', false );
