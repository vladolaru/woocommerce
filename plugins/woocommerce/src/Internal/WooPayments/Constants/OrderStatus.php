<?php
/**
 * Class Order_Status
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Constants;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * This class gives a list of all the possible order status constants.
 *
 * @phpstan-immutable
 */
class OrderStatus extends BaseConstant {
	const CANCELLED  = 'cancelled';
	const COMPLETED  = 'completed';
	const FAILED     = 'failed';
	const ON_HOLD    = 'on-hold';
	const PENDING    = 'pending';
	const PROCESSING = 'processing';
	const REFUNDED   = 'refunded';
	const TRASH      = 'trash';
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Constants\\Order_Status', false ) || \class_alias( OrderStatus::class, 'WCPay\\Constants\\Order_Status', false );
