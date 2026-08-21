<?php
/**
 * Class Invalid_Payment_Method_Exception
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Exception for throwing an error when payment method can not be identified or used.
 */
class InvalidPaymentMethodException extends BaseException {
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Exceptions\\Invalid_Payment_Method_Exception', false ) || \class_alias( InvalidPaymentMethodException::class, 'WCPay\\Exceptions\\Invalid_Payment_Method_Exception', false );
