<?php
/**
 * Class WC_Payments_Retired
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Retired;

/**
 * On the list of code the built-in does not carry.
 */
class Retired {
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WC_Payments_Retired', false ) || \class_alias( Retired::class, 'WC_Payments_Retired', false );
