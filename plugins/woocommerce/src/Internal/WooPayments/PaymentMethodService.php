<?php
/**
 * Class WC_Payments_Payment_Method_Service
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

use Automattic\WooCommerce\Internal\WooPayments\Exceptions\ApiException;
use Automattic\WooCommerce\Internal\WooPayments\Logger;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use WC_Order;
use WC_Payment_Tokens;

/**
 * Class handling payment method-related functionality.
 *
 * Note that this is regarding Stripe-like PaymentMethod objects, not payment methods (p24, card, etc.).
 */
class PaymentMethodService {
	/**
	 * Client for making requests to the WooCommerce Payments API
	 *
	 * @var ApiClient
	 */
	private $payments_api_client;

	/**
	 * Order service.
	 *
	 * @var OrderService
	 */
	private $order_service;

	/**
	 * Constructor for WC_Payments_Payment_Method_Service.
	 *
	 * @param ApiClient    $payments_api_client Client for making requests to the WooCommerce Payments API.
	 * @param OrderService $order_service Order service.
	 */
	public function __construct(
		ApiClient $payments_api_client,
		OrderService $order_service
	) {
		$this->payments_api_client = $payments_api_client;
		$this->order_service       = $order_service;
	}

	/**
	 * Initializes this class's WP hooks.
	 *
	 * @return void
	 */
	public function init_hooks() {
		add_filter( 'wc_order_payment_card_info', [ $this, 'get_card_info' ], 10, 2 );
	}


	/**
	 * Prepare card info for an order.
	 *
	 * @param array    $card_info The card info.
	 * @param WC_Order $order The order.
	 * @return array The card info.
	 */
	public function get_card_info( $card_info, WC_Order $order ) {
		if ( Gateway::GATEWAY_ID !== $order->get_payment_method() ) {
			return $card_info;
		}

		$payment_method_details = $this->order_service->get_payment_method_details( $order );
		$payment_method_id      = $order->get_meta( OrderService::PAYMENT_METHOD_ID_META_KEY );
		$cached_id              = $payment_method_details['id'] ?? null;

		if ( ! is_string( $payment_method_id ) ) {
			$payment_method_id = '';
		}

		$needs_refresh      = $cached_id && $payment_method_id && $cached_id !== $payment_method_id;
		$has_charge_details = $payment_method_details && ! $cached_id;

		// Before 11.3, a subscription could inherit its parent order's charge details without a payment method ID.
		// A declined change can also leave the attempted ID on the subscription while the previous token is still active,
		// including before any details have been cached.
		if ( ( $needs_refresh || $has_charge_details || ! $payment_method_details ) && 'shop_subscription' === $order->get_type() ) {
			$token_ids = $order->get_payment_tokens();
			$token_id  = end( $token_ids );
			$token     = $token_id ? WC_Payment_Tokens::get( $token_id ) : null;
			if ( $token && Gateway::GATEWAY_ID === $token->get_gateway_id() ) {
				$payment_method_id = $token->get_token();
				$needs_refresh     = $cached_id !== $payment_method_id;
			}
		}

		if ( $needs_refresh || ! $payment_method_details ) {
			if ( ! $payment_method_id ) {
				return $card_info;
			}

			// Return non-empty blanks so WooCommerce doesn't swap in its own cached copy of the old card.
			if ( $needs_refresh && empty( $card_info ) ) {
				$card_info = [
					'brand' => '',
					'last4' => '',
				];
			}

			try {
				$payment_method_details = $this->payments_api_client->get_payment_method( $payment_method_id );
			} catch ( ApiException $ex ) {
				Logger::error(
					sprintf(
						'Retrieving info for payment method for order %s: %s',
						$order->get_id(),
						$ex->getMessage()
					)
				);

				return $card_info;
			}

			$type = $payment_method_details['type'] ?? null;
			if ( ! is_string( $type ) || ! is_array( $payment_method_details[ $type ] ?? null ) ) {
				return $card_info;
			}

			$this->order_service->store_payment_method_details( $order, $payment_method_details );
		}

		$card_info = [];

		if ( isset( $payment_method_details['type'], $payment_method_details[ $payment_method_details['type'] ] ) ) {
			$details = $payment_method_details[ $payment_method_details['type'] ];
			switch ( $payment_method_details['type'] ) {
				case 'card':
				default:
					$card_info['brand'] = $details['brand'] ?? '';
					$card_info['last4'] = $details['last4'] ?? '';
					break;
				case 'card_present':
				case 'interac_present':
					$card_info['brand']        = Utils::get_terminal_card_display_brand( $details );
					$card_info['last4']        = $details['last4'] ?? '';
					$card_info['account_type'] = $details['receipt']['account_type'] ?? '';
					$card_info['aid']          = $details['receipt']['dedicated_file_name'] ?? '';
					$card_info['app_name']     = $details['receipt']['application_preferred_name'] ?? '';

					$card_brand_icon = Utils::get_terminal_card_brand_icon_base64( $card_info['brand'] );
					if ( '' !== $card_brand_icon ) {
						$card_info['icon'] = $card_brand_icon;
					}
					break;
			}
		}

		return array_map( 'sanitize_text_field', $card_info );
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WC_Payments_Payment_Method_Service', false ) || \class_alias( PaymentMethodService::class, 'WC_Payments_Payment_Method_Service', false );
