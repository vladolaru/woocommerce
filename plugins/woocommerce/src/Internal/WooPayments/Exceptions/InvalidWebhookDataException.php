<?php
/**
 * Class Invalid_Webhook_Data_Exception
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Exceptions;

use Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Exception for throwing an error when webhook data is invalid.
 */
class InvalidWebhookDataException extends Exception {
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Exceptions\\Invalid_Webhook_Data_Exception', false ) || \class_alias( InvalidWebhookDataException::class, 'WCPay\\Exceptions\\Invalid_Webhook_Data_Exception', false );
