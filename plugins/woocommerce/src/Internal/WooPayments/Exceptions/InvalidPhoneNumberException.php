<?php
/**
 * Class Invalid_Phone_Number_Exception
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Exception for throwing an error when phone number is invalid.
 */
class InvalidPhoneNumberException extends ProcessPaymentException {
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Exceptions\\Invalid_Phone_Number_Exception', false ) || \class_alias( InvalidPhoneNumberException::class, 'WCPay\\Exceptions\\Invalid_Phone_Number_Exception', false );
