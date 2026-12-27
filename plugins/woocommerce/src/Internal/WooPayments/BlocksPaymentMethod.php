<?php
/**
 * Class WC_Payments_Blocks_Payment_Method
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use Automattic\WooCommerce\Internal\WooPayments\FraudPrevention\FraudPreventionService;
use Automattic\WooCommerce\Internal\WooPayments\PluginManagement\AssetLocator;
use Automattic\WooCommerce\Internal\WooPayments\Checkout;
use Automattic\WooCommerce\Internal\WooPayments\WooPay\WooPayUtilities;

/**
 * The payment method, which allows the gateway to work with WooCommerce Blocks.
 */
class BlocksPaymentMethod extends AbstractPaymentMethodType {
	/**
	 * Set here, not in initialize(): the registry reads the name before calling initialize().
	 *
	 * @var string
	 */
	protected $name = Gateway::GATEWAY_ID;

	/**
	 * The gateway instance.
	 *
	 * @var Gateway
	 */
	private $gateway;

	/**
	 * WC Payments Checkout
	 *
	 * @var Checkout
	 */
	private $wc_payments_checkout;

	/**
	 * Initializes the class.
	 */
	public function initialize() {
		$this->gateway              = WooPayments::get_gateway();
		$this->wc_payments_checkout = WooPayments::get_wc_payments_checkout();
	}

	/**
	 * Checks whether the gateway is active.
	 *
	 * @return boolean True when active.
	 */
	public function is_active() {
		return $this->gateway->is_available();
	}

	/**
	 * Defines all scripts, necessary for the payment method.
	 *
	 * @return string[] A list of script handles.
	 */
	public function get_payment_method_script_handles() {
		if ( ( is_cart() || is_checkout() || is_product() || has_block( 'woocommerce/checkout' ) || has_block( 'woocommerce/cart' ) || is_admin() ) ) {
			Utils::enqueue_style(
				'wc-blocks-checkout-style',
				AssetLocator::get_url( 'dist/blocks-checkout.css' ),
				[],
				WooPayments::get_file_version( 'dist/checkout.css' ),
				'all'
			);
		}

		Utils::register_stripe_js();

		WooPayments::register_script_with_dependencies( 'WCPAY_BLOCKS_CHECKOUT', 'dist/blocks-checkout', [ 'stripe' ] );

		wp_set_script_translations( 'WCPAY_BLOCKS_CHECKOUT', 'woocommerce' );

		FraudPreventionService::maybe_append_fraud_prevention_token();

		return [ 'WCPAY_BLOCKS_CHECKOUT' ];
	}

	/**
	 * Loads the data about the gateway, which will be exposed in JavaScript.
	 *
	 * @return array An associative array, containing all necessary values.
	 */
	public function get_payment_method_data() {
		$is_woopay_eligible = Features::is_woopay_eligible(); // Feature flag.
		$is_woopay_enabled  = 'yes' === $this->gateway->get_option( 'platform_checkout', 'no' );
		$woopay_config      = [];

		if ( $is_woopay_eligible && $is_woopay_enabled ) {
			$woopay_config = [
				'woopayHost' => WooPayUtilities::get_woopay_url(),
			];
		}

		return array_merge(
			[
				'title'       => $this->gateway->get_option( 'title', '' ),
				'description' => $this->gateway->get_option( 'description', '' ),
				'is_admin'    => is_admin(), // Used to display payment method preview in wp-admin.
			],
			$woopay_config,
			$this->wc_payments_checkout->get_payment_fields_js_config()
		);
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WC_Payments_Blocks_Payment_Method', false ) || \class_alias( BlocksPaymentMethod::class, 'WC_Payments_Blocks_Payment_Method', false );
