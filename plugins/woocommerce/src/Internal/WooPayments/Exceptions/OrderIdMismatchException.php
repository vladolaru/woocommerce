<?php
/**
 * Class Order_ID_Mismatch_Exception
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Exception for throwing an error when payment processing is not possible or fails.
 */
class OrderIdMismatchException extends BaseException {
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Exceptions\\Order_ID_Mismatch_Exception', false ) || \class_alias( OrderIdMismatchException::class, 'WCPay\\Exceptions\\Order_ID_Mismatch_Exception', false );
