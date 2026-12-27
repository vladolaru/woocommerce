<?php
/**
 * Class Fraud_Prevention_Enabled_Exception
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Exception for throwing an error when fraud prevension service is enabled.
 */
class FraudPreventionEnabledException extends ProcessPaymentException {
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Exceptions\\Fraud_Prevention_Enabled_Exception', false ) || \class_alias( FraudPreventionEnabledException::class, 'WCPay\\Exceptions\\Fraud_Prevention_Enabled_Exception', false );
