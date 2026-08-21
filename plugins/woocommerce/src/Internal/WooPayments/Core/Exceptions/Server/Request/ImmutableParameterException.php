<?php
/**
 * Class Immutable_Param
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request;

use Automattic\WooCommerce\Internal\WooPayments\Exceptions\BaseException;

defined( 'ABSPATH' ) || exit;

/**
 * Exception for throwing an error when someone tries to change an immutable param.
 */
class ImmutableParameterException extends BaseException {
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Core\\Exceptions\\Server\\Request\\Immutable_Parameter_Exception', false ) || \class_alias( ImmutableParameterException::class, 'WCPay\\Core\\Exceptions\\Server\\Request\\Immutable_Parameter_Exception', false );
