<?php
/**
 * Class Add_Payment_Method_Exception
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Exception for throwing an error when we have issues with creating
 * payment methods, e.g. invalid requests or errors on the server side.
 */
class AddPaymentMethodException extends BaseException {
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Exceptions\\Add_Payment_Method_Exception', false ) || \class_alias( AddPaymentMethodException::class, 'WCPay\\Exceptions\\Add_Payment_Method_Exception', false );
