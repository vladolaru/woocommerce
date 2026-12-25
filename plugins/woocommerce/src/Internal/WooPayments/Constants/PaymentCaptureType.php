<?php
/**
 * Class Capture_Type
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Constants;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Enum used in WCPay\Payment_Information to determine whether a payment was
 * initated by a merchant or a customer.
 *
 * @method static PaymentCaptureType AUTOMATIC()
 * @method static PaymentCaptureType MANUAL()
 *
 * @phpstan-immutable
 */
class PaymentCaptureType extends BaseConstant {
	const AUTOMATIC = 'automatic_capture';
	const MANUAL    = 'manual_capture';
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Constants\\Payment_Capture_Type', false ) || \class_alias( PaymentCaptureType::class, 'WCPay\\Constants\\Payment_Capture_Type', false );
