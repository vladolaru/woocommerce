<?php
/**
 * Class Server_Request_Exception
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request;

use Automattic\WooCommerce\Internal\WooPayments\Exceptions\BaseException;

defined( 'ABSPATH' ) || exit;

/**
 * Default exception for throwing when using server request classes.
 */
class ServerRequestException extends BaseException {
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Core\\Exceptions\\Server\\Request\\Server_Request_Exception', false ) || \class_alias( ServerRequestException::class, 'WCPay\\Core\\Exceptions\\Server\\Request\\Server_Request_Exception', false );
