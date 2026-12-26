<?php
/**
 * Class Process_Payment_Exception
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Exception for throwing an error when payment processing is not possible or fails.
 */
class ProcessPaymentException extends BaseException {
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Exceptions\\Process_Payment_Exception', false ) || \class_alias( ProcessPaymentException::class, 'WCPay\\Exceptions\\Process_Payment_Exception', false );
