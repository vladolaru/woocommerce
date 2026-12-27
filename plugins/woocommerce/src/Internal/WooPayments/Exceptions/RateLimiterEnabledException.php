<?php
/**
 * Class Rate_Limiter_Enabled_Exception
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Exception for throwing an error when rate limiter is enabled.
 */
class RateLimiterEnabledException extends ProcessPaymentException {
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Exceptions\\Rate_Limiter_Enabled_Exception', false ) || \class_alias( RateLimiterEnabledException::class, 'WCPay\\Exceptions\\Rate_Limiter_Enabled_Exception', false );
