<?php
/**
 * Class Fraud_Ruleset_Exception
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Exceptions;

use Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Exception for throwing errors in the fraud prevention and ruleset logic.
 */
class FraudRulesetException extends Exception {}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Exceptions\\Fraud_Ruleset_Exception', false ) || \class_alias( FraudRulesetException::class, 'WCPay\\Exceptions\\Fraud_Ruleset_Exception', false );
