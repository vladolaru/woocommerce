<?php
/**
 * Class Order_Not_Found_Exception
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Exception for throwing an error when we have issues when trying to find/use an order.
 */
class OrderNotFoundException extends BaseException {}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Exceptions\\Order_Not_Found_Exception', false ) || \class_alias( OrderNotFoundException::class, 'WCPay\\Exceptions\\Order_Not_Found_Exception', false );
