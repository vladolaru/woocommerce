<?php
/**
 * Class Rest_Request_Exception
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Exceptions;

use Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Exception for throwing errors in REST API controllers (e.g. issues with missing parameters in requests).
 */
class RestRequestException extends Exception {}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Exceptions\\Rest_Request_Exception', false ) || \class_alias( RestRequestException::class, 'WCPay\\Exceptions\\Rest_Request_Exception', false );
