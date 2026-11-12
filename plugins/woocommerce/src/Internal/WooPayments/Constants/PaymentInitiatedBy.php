<?php
/**
 * Class Payment_Information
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
 * @method static PaymentInitiatedBy MERCHANT()
 * @method static PaymentInitiatedBy CUSTOMER()
 *
 * @phpstan-immutable
 */
class PaymentInitiatedBy extends BaseConstant {
	const MERCHANT = 'initiated_by_merchant';
	const CUSTOMER = 'initiated_by_customer';
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Constants\\Payment_Initiated_By', false ) || \class_alias( PaymentInitiatedBy::class, 'WCPay\\Constants\\Payment_Initiated_By', false );
