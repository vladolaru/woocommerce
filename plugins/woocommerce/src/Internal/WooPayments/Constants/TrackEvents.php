<?php
/**
 * Class Track_Events
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Constants;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Event names for WooCommerce Analytics.
 *
 * @phpstan-immutable
 */
class TrackEvents extends BaseConstant {
	// Payment method events.
	public const PAYMENT_METHOD_ENABLED                     = 'wcpay_payment_method_enabled';
	public const PAYMENT_METHOD_DISABLED                    = 'wcpay_payment_method_disabled';
	public const PAYMENT_METHOD_PROMOTION_DISMISSED         = 'wcpay_payment_method_promotion_dismissed';
	public const PAYMENT_METHOD_PROMOTION_ACTIVATED         = 'wcpay_payment_method_promotion_activated';
	public const PAYMENT_METHOD_PROMOTION_ACTIVATION_FAILED = 'wcpay_payment_method_promotion_activation_failed';
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Constants\\Track_Events', false ) || \class_alias( TrackEvents::class, 'WCPay\\Constants\\Track_Events', false );
