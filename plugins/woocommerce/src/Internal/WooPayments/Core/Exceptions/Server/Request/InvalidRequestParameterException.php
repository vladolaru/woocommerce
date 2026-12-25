<?php
/**
 * Class Invalid_Request_Parameter_Exception
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request;

use Automattic\WooCommerce\Internal\WooPayments\Exceptions\BaseException;

defined( 'ABSPATH' ) || exit;

/**
 * Exception for throwing an error when immutable parameter inside request class is changed.
 */
class InvalidRequestParameterException extends BaseException {
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Core\\Exceptions\\Server\\Request\\Invalid_Request_Parameter_Exception', false ) || \class_alias( InvalidRequestParameterException::class, 'WCPay\\Core\\Exceptions\\Server\\Request\\Invalid_Request_Parameter_Exception', false );
