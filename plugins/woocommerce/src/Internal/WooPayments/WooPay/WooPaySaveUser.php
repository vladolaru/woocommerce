<?php
/**
 * Class WooPaySaveUser
 *
 * @package WooCommerce\Payments\WooPay
 */

namespace Automattic\WooCommerce\Internal\WooPayments\WooPay;

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Internal\WooPayments\PluginManagement\AssetLocator;
use Automattic\WooCommerce\Internal\WooPayments\WooPay\WooPaySession;
use Automattic\WooCommerce\Internal\WooPayments\WooPay\WooPayUtilities;
use Automattic\WooCommerce\Internal\WooPayments\Utils;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;

/**
 * Class that adds a section to save new user for woopay on the frontend.
 */
class WooPaySaveUser {

	/**
	 * WooPay utilities.
	 *
	 * @var WooPayUtilities
	 */
	protected $woopay_util;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->woopay_util = new WooPayUtilities();
	}

	/**
	 * Register hooks.
	 */
	public function init_hooks() {
		add_action( 'wp_enqueue_scripts', [ $this, 'register_checkout_page_scripts' ] );
		add_filter( 'wcpay_metadata_from_order', [ $this, 'maybe_add_userdata_to_metadata' ], 10, 2 );
		add_action( 'woocommerce_payment_complete', [ $this, 'maybe_clear_session_key' ], 10, 0 );
	}

	/**
	 * Load scripts and styles for checkout page.
	 */
	public function register_checkout_page_scripts() {
		if ( ! is_checkout() && ! has_block( 'woocommerce/checkout' ) ) {
			return;
		}

		// Don't enqueue checkout page scripts when WCPay isn't available.
		$gateways = WC()->payment_gateways()->get_available_payment_gateways();
		if ( ! isset( $gateways['woocommerce_payments'] ) ) {
			return;
		}

		if ( ! $this->woopay_util->is_country_available() ) {
			return;
		}

		$style_url = AssetLocator::get_url( 'dist/woopay.css' );

		Utils::register_style(
			'WCPAY_WOOPAY',
			$style_url,
			[],
			\Automattic\WooCommerce\Internal\WooPayments\WooPayments::get_file_version( 'dist/woopay.css' ),
			'all'
		);
		// The section reads `wcSettings`, which the classic checkout loads for nothing else.
		$dependencies = [ 'wc-settings' ];
		// Where the checkout block renders, the section also reads `wc.blocksCheckout` and the `wc/store/*` stores. The
		// block loads those scripts anyway; declaring them keeps them ahead of this one and satisfies WooCommerce's
		// dependency check. The block does not render on the order-pay and order-received endpoints.
		if ( has_block( 'woocommerce/checkout' ) && ! is_wc_endpoint_url() ) {
			array_push( $dependencies, 'wc-blocks-checkout', 'wc-blocks-data-store' );
		}
		WooPayments::register_script_with_dependencies( 'WCPAY_WOOPAY', 'dist/woopay', $dependencies );

		$account_data = WooPayments::get_account_service()->get_cached_account_data();

		wp_localize_script(
			'WCPAY_WOOPAY',
			'woopayCheckout',
			[
				'PRE_CHECK_SAVE_MY_INFO' => isset( $account_data['pre_check_save_my_info'] ) ? $account_data['pre_check_save_my_info'] : false,
			]
		);

		// The order-received page is a checkout endpoint, but it shows a receipt: there is no checkout form for the
		// "save my info" section, and the WooPay sign-up already went with the payment. The assets stay registered
		// there, as before, for code that depends on them; they are just not loaded for the receipt itself.
		if ( ! Utils::is_order_receipt_page() ) {
			wp_enqueue_style( 'WCPAY_WOOPAY' );
			wp_enqueue_script( 'WCPAY_WOOPAY' );
		}
	}

	/**
	 * Checks if the user chose to save their data for woopay and adds appropriate metadata.
	 *
	 * @param array     $metadata Metadata to be saved.
	 * @param \WC_Order $order Order object.
	 *
	 * @return array
	 */
	public function maybe_add_userdata_to_metadata( $metadata, $order ) {
		$should_save_platform_customer = $this->woopay_util->should_save_platform_customer();
		$woopay_phone                  = $this->woopay_util->get_woopay_phone();

		if ( $should_save_platform_customer && $woopay_phone ) {
			$woopay_source_url = $this->woopay_util->get_woopay_source_url();
			$woopay_is_blocks  = $this->woopay_util->get_woopay_is_blocks();
			$woopay_viewport   = $this->woopay_util->get_woopay_viewport();

			// Add the metadata.
			$metadata['platform_checkout_primary_first_name']   = wc_clean( $order->get_billing_first_name() );
			$metadata['platform_checkout_primary_last_name']    = wc_clean( $order->get_billing_last_name() );
			$metadata['platform_checkout_primary_phone']        = wc_clean( $order->get_billing_phone() );
			$metadata['platform_checkout_primary_company']      = wc_clean( $order->get_billing_company() );
			$metadata['platform_checkout_secondary_first_name'] = wc_clean( $order->get_shipping_first_name() );
			$metadata['platform_checkout_secondary_last_name']  = wc_clean( $order->get_shipping_last_name() );
			$metadata['platform_checkout_secondary_phone']      = wc_clean( $order->get_shipping_phone() );
			$metadata['platform_checkout_secondary_company']    = wc_clean( $order->get_shipping_company() );
			$metadata['platform_checkout_phone']                = $woopay_phone;
			$metadata['platform_checkout_source_url']           = $woopay_source_url;
			$metadata['platform_checkout_is_blocks']            = $woopay_is_blocks;
			$metadata['platform_checkout_viewport']             = $woopay_viewport;
		}

		return $metadata;
	}

	/**
	 * Clears if woopay user data is set.
	 *
	 * @return void
	 */
	public function maybe_clear_session_key() {
		$session_data = WC()->session->get( WooPaySession::WOOPAY_SESSION_KEY );

		if ( ! empty( $session_data ) ) {
			WC()->session->__unset( WooPaySession::WOOPAY_SESSION_KEY );
		}
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WooPay_Save_User', false ) || \class_alias( WooPaySaveUser::class, 'WooPay_Save_User', false );
