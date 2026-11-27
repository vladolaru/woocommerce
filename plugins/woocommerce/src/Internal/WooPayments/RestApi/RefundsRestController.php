<?php
/**
 * Class WC_REST_Payments_Timeline_Controller
 *
 * @package WooCommerce\Payments\Admin
 */

namespace Automattic\WooCommerce\Internal\WooPayments\RestApi;

use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\RefundCharge;
use Automattic\WooCommerce\Internal\WooPayments\Exceptions\ApiException;
use Automattic\WooCommerce\Internal\WooPayments\Utils;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use WC_Order;
use WC_Order_Refund;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST controller for the timeline, which includes all events related to an intention.
 */
class RefundsRestController extends BaseRestController {
	/**
	 * Endpoint path.
	 *
	 * @var string
	 */
	protected $rest_base = 'payments/refund';

	/**
	 * Configure REST API routes.
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'process_refund' ],
				'permission_callback' => [ $this, 'check_permission' ],
			]
		);
	}

	/**
	 * Makes direct refund bypassing any order checks.
	 *
	 * @internal Not intended for usage in integrations or outside of WooCommerce Payments.
	 * @param WP_REST_Request $request Full data about the request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function process_refund( $request ) {
		$order_id  = $request->get_param( 'order_id' );
		$charge_id = $request->get_param( 'charge_id' );
		$amount    = $request->get_param( 'amount' );
		$reason    = $request->get_param( 'reason' );

		$order = null;
		if ( $order_id ) {
			$order = wc_get_order( $order_id );
			if ( false !== $order && $order instanceof WC_Order ) {
				$result = $this->process_order_refund( $order, $amount, $reason );
				if ( is_wp_error( $result ) || false === $result ) {
					return rest_ensure_response(
						new WP_Error(
							'wcpay_refund_payment',
							__( 'Failed to create refund', 'woocommerce-payments' )
						)
					);
				}
				return rest_ensure_response( $result );
			}
		}

		try {
			return rest_ensure_response( $this->process_charge_refund( $charge_id, $amount, $reason ) );
		} catch ( ApiException $e ) {
			if ( 'insufficient_balance_for_refund' === $e->get_error_code() && $order instanceof WC_Order ) {
				WooPayments::get_order_service()->handle_insufficient_balance_for_refund( $order, $amount );
			}
			return rest_ensure_response( new WP_Error( 'wcpay_refund_payment', $e->getMessage() ) );
		}
	}

	/**
	 * Process refund for an order.
	 *
	 * @param WC_Order $order  The order to refund.
	 * @param int      $amount Refund amount.
	 * @param string   $reason Refund reason.
	 * @return WC_Order_Refund|WP_Error|false
	 */
	private function process_order_refund( WC_Order $order, $amount, $reason ) {
		$refund_amount = Utils::interpret_stripe_amount( $amount, $order->get_currency() );

		return wc_create_refund(
			[
				'amount'         => $refund_amount,
				'reason'         => $reason,
				'order_id'       => $order->get_id(),
				'line_items'     => WooPayments::get_order_service()->get_remaining_refund_line_items( $order, (float) $refund_amount ),
				'refund_payment' => true,
				'restock_items'  => false,
			]
		);
	}

	/**
	 * Process refund for a charge.
	 *
	 * @param string $charge_id The charge to refund.
	 * @param int    $amount    Refund amount.
	 * @param string $reason    Refund reason.
	 * @return array
	 */
	private function process_charge_refund( $charge_id, $amount, $reason ) {
		$refund_request = RefundCharge::create( $charge_id );
		$refund_request->set_charge( $charge_id );
		$refund_request->set_amount( $amount );
		$refund_request->set_full_reason( $reason );
		$refund_request->set_source( 'transaction_details_no_order' );
		return $refund_request->send();
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WC_REST_Payments_Refunds_Controller', false ) || \class_alias( RefundsRestController::class, 'WC_REST_Payments_Refunds_Controller', false );
