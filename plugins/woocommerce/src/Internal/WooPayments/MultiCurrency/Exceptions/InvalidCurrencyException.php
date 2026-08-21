<?php
/**
 * Class InvalidCurrencyException
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\Exceptions;

use Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Exception for throwing errors when an invalid currency is used.
 */
class InvalidCurrencyException extends Exception {}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\MultiCurrency\\Exceptions\\InvalidCurrencyException', false ) || \class_alias( InvalidCurrencyException::class, 'WCPay\\MultiCurrency\\Exceptions\\InvalidCurrencyException', false );
