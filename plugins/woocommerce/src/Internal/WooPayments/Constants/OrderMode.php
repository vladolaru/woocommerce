<?php
/**
 * Class Order_Mode
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Constants;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Enum saved in the order meta for the mode that the payment was processed in.
 *
 * @phpstan-immutable
 */
class OrderMode extends BaseConstant {
	const TEST       = 'test';
	const PRODUCTION = 'prod';
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Constants\\Order_Mode', false ) || \class_alias( OrderMode::class, 'WCPay\\Constants\\Order_Mode', false );
