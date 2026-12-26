<?php
/**
 * Class Rest_Request_Exception
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Exceptions;

use Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Exception for throwing errors in REST API controllers (e.g. issues with missing parameters in requests).
 */
class InvalidPriceException extends Exception {}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Exceptions\\Invalid_Price_Exception', false ) || \class_alias( InvalidPriceException::class, 'WCPay\\Exceptions\\Invalid_Price_Exception', false );
