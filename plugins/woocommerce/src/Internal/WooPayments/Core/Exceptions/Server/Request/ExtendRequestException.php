<?php
/**
 * Class Extend_Request_Exception
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request;

use Automattic\WooCommerce\Internal\WooPayments\Exceptions\BaseException;

defined( 'ABSPATH' ) || exit;

/**
 * Exception for throwing an error when a request object is extended in wrong way.
 */
class ExtendRequestException extends BaseException {
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Core\\Exceptions\\Server\\Request\\Extend_Request_Exception', false ) || \class_alias( ExtendRequestException::class, 'WCPay\\Core\\Exceptions\\Server\\Request\\Extend_Request_Exception', false );
