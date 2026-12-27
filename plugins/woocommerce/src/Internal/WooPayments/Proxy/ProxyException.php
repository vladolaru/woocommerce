<?php
/**
 * Class ProxyException
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Proxy;

use Exception;

/**
 * Exception for proxy-related actions.
 */
class ProxyException extends Exception {

}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Internal\\Proxy\\ProxyException', false ) || \class_alias( ProxyException::class, 'WCPay\\Internal\\Proxy\\ProxyException', false );
