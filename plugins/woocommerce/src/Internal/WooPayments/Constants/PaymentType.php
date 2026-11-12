<?php
/**
 * Class Payment_Type
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Constants;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Enum used in WCPay\Payment_Information to determine whether a payment
 * is a single payment or a part of a recurring series.
 *
 * @method static PaymentType SINGLE()
 * @method static PaymentType RECURRING()
 *
 * @phpstan-immutable
 */
class PaymentType extends BaseConstant {
	const SINGLE    = 'single';
	const RECURRING = 'recurring';
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Constants\\Payment_Type', false ) || \class_alias( PaymentType::class, 'WCPay\\Constants\\Payment_Type', false );
