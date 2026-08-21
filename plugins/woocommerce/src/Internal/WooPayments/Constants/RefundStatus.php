<?php
/**
 * Class Refund_Status
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Constants;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * This class gives a list of all the possible WCPay refund status constants.
 *
 * @phpstan-immutable
 */
class RefundStatus extends BaseConstant {
	const PENDING   = 'pending';
	const SUCCEEDED = 'succeeded';
	const FAILED    = 'failed';
	const CANCELED  = 'canceled';
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Constants\\Refund_Status', false ) || \class_alias( RefundStatus::class, 'WCPay\\Constants\\Refund_Status', false );
