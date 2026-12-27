<?php
/**
 * Class API_Exception
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Exceptions;

use Exception;

defined( 'ABSPATH' ) || exit;

/**
 * The server answered with an error.
 */
class ApiException extends Exception {
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Exceptions\\API_Exception', false ) || \class_alias( ApiException::class, 'WCPay\\Exceptions\\API_Exception', false );
