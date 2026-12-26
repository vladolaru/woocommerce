<?php
/**
 * Class Payment_Intent_Status
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Constants;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Payment_Intent_Status was deprecated in favor of Intent_Status.
 *
 * @deprecated 6.4.0
 * @see IntentStatus
 *
 * @phpstan-immutable
 */
class PaymentIntentStatus extends IntentStatus {

}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Constants\\Payment_Intent_Status', false ) || \class_alias( PaymentIntentStatus::class, 'WCPay\\Constants\\Payment_Intent_Status', false );
