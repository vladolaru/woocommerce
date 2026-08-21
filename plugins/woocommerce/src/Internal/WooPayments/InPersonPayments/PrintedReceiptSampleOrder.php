<?php
/**
 * Class WC_Payments_Printed_Receipt_Sample_Order
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\InPersonPayments;

use Automattic\WooCommerce\Internal\WooPayments\Constants\CurrencyCode;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\ReaderRestController;
use WC_Order;

defined( 'ABSPATH' ) || exit;
/**
 * This class represents a sample order to be used when generating a preview of a printed receipt.
 *
 * @see ReaderRestController::preview_print_receipt
 */
class PrintedReceiptSampleOrder extends WC_Order {
	const PREVIEW_RECEIPT_ORDER_DATA = [
		'id'           => '42',
		'currency'     => CurrencyCode::UNITED_STATES_DOLLAR,
		'subtotal'     => 0,
		'line_items'   => [
			[
				'name'     => 'Sample',
				'quantity' => 1,
				'subtotal' => 0,
				'product'  => [
					'price'         => 0,
					'regular_price' => 1,
					'id'            => 'sample',
				],
			],
			[
				'name'     => 'Sample',
				'quantity' => 1,
				'subtotal' => 0,
				'product'  => [
					'price'         => 0,
					'regular_price' => 1,
					'id'            => 'sample',
				],
			],
		],
		'coupon_lines' => [
			[
				'code'        => 'DISCOUNT',
				'description' => 'sample',
				'discount'    => 0,
			],
		],
		'tax_lines'    => [
			[
				'rate_percent' => 0,
				'tax_total'    => '0',
			],
		],
		'total'        => 0,
		'shipping_tax' => 0,
		'total_fees'   => 0,
	];

	/**
	 * __construct
	 */
	public function __construct() {
		// noop.
	}

	/**
	 * Returns order data
	 *
	 * @return array
	 */
	public function get_data(): array {
		return self::PREVIEW_RECEIPT_ORDER_DATA;
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WC_Payments_Printed_Receipt_Sample_Order', false ) || \class_alias( PrintedReceiptSampleOrder::class, 'WC_Payments_Printed_Receipt_Sample_Order', false );
