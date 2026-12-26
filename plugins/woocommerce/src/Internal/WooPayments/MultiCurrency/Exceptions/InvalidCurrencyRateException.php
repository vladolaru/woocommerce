<?php
/**
 * Class InvalidCurrencyRateException
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\Exceptions;

use Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Exception for throwing errors when an invalid currency rate is used.
 */
class InvalidCurrencyRateException extends Exception {}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\MultiCurrency\\Exceptions\\InvalidCurrencyRateException', false ) || \class_alias( InvalidCurrencyRateException::class, 'WCPay\\MultiCurrency\\Exceptions\\InvalidCurrencyRateException', false );
