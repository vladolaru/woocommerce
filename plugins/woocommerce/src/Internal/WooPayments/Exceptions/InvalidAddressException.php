<?php
/**
 * Class Invalid_Address_Exception
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Exceptions;

use Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Exception for throwing errors when address is invalid.
 */
class InvalidAddressException extends Exception {}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Exceptions\\Invalid_Address_Exception', false ) || \class_alias( InvalidAddressException::class, 'WCPay\\Exceptions\\Invalid_Address_Exception', false );
