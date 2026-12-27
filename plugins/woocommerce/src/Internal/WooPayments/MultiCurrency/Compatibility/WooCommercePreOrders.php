<?php
/**
 * Class WooCommercePreOrders
 *
 * @package WCPay\MultiCurrency\Compatibility
 */

namespace Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\Compatibility;

use Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\MultiCurrency;
use Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\Utils;

/**
 * Class that controls Multi Currency Compatibility with WooCommerce Pre-Orders Plugin.
 */
class WooCommercePreOrders extends BaseCompatibility {

	/**
	 * Init the class.
	 *
	 * @return  void
	 */
	public function init() {
		// Add needed actions and filters if Pre-Orders is active.
		if ( class_exists( 'WC_Pre_Orders' ) ) {
			add_filter( 'wc_pre_orders_fee', [ $this, 'wc_pre_orders_fee' ] );
		}
	}

	/**
	 * Convert the Pre-Orders fee.
	 *
	 * @param array $args Array of args for the Pre-Orders fee.
	 *
	 * @return array
	 */
	public function wc_pre_orders_fee( array $args ): array {
		$args['amount'] = $this->multi_currency->get_price( $args['amount'], 'product' );
		return $args;
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\MultiCurrency\\Compatibility\\WooCommercePreOrders', false ) || \class_alias( WooCommercePreOrders::class, 'WCPay\\MultiCurrency\\Compatibility\\WooCommercePreOrders', false );
