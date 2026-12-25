<?php
/**
 * Class Connection_Exception
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Class representing Connection_Exception
 */
class ConnectionException extends ApiException {
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Exceptions\\Connection_Exception', false ) || \class_alias( ConnectionException::class, 'WCPay\\Exceptions\\Connection_Exception', false );
