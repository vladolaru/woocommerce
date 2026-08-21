<?php
/**
 * Class Server_Response_Exception
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Response;

use Automattic\WooCommerce\Internal\WooPayments\Exceptions\BaseException;

defined( 'ABSPATH' ) || exit;

/**
 * Exception for throwing an error when server response has exception.
 */
class ServerResponseException extends BaseException {
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Core\\Exceptions\\Server\\Response\\Server_Response_Exception', false ) || \class_alias( ServerResponseException::class, 'WCPay\\Core\\Exceptions\\Server\\Response\\Server_Response_Exception', false );
