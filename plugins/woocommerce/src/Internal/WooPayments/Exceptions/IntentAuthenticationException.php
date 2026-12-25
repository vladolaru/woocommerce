<?php
/**
 * Class Intent_Authentication_Exception
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Exception for throwing an error when there's a problem updating an order after a payment
 * authentication attempt was made by the customer, e.g. for 3DS authentication.
 */
class IntentAuthenticationException extends BaseException {
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Exceptions\\Intent_Authentication_Exception', false ) || \class_alias( IntentAuthenticationException::class, 'WCPay\\Exceptions\\Intent_Authentication_Exception', false );
