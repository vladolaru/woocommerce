<?php
/**
 * Class WC_Payments_Subscriptions_Plugin_Notice_Manager
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Subscriptions;

use Automattic\WooCommerce\Internal\WooPayments\PluginManagement\AssetLocator;
use Automattic\WooCommerce\Internal\WooPayments\Compatibility\Subscriptions\SubscriptionsUtilities;
use Automattic\WooCommerce\Internal\WooPayments\Utils;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;

defined( 'ABSPATH' ) || exit;

/**
 * A class to handle the displaying of a warning notice when admin deactivate the WC Subscriptions extension.
 */
class SubscriptionsPluginNoticeManager {

	use SubscriptionsUtilities;

	/**
	 * Initialize the class.
	 */
	public function __construct() {
	}

	/**
	 * Registers the hooks for this class.
	 */
	public function init_hooks() {
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_scripts_and_styles' ], 100 );
		add_action( 'admin_footer', [ $this, 'output_notice_template' ] );
	}

	/**
	 * Determines if the current screen is the admin plugins screen.
	 *
	 * @return bool Whether the current request is for the admin plugins screen.
	 */
	private function is_admin_plugins_screen() {
		if ( ! is_admin() ) {
			return false;
		}

		$screen = get_current_screen();

		return $screen && 'plugins' === $screen->id;
	}

	/**
	 * Enqueues the admin scripts needed on the plugins screen.
	 */
	public function enqueue_scripts_and_styles() {
		if ( ! $this->is_admin_plugins_screen() || ! SubscriptionService::store_has_active_wcpay_subscriptions() ) {
			return;
		}

		// The backbone modal requires the WC admin styles to be loaded.
		wp_enqueue_style( 'woocommerce_admin_styles' );

		wp_register_script(
			'wcpay-subscriptions-plugin',
			AssetLocator::get_url( 'includes/subscriptions/assets/js/plugin-page.js' ),
			[ 'jquery', 'wc-backbone-modal' ],
			WCPAY_VERSION_NUMBER,
			true
		);

		wp_enqueue_script( 'wcpay-subscriptions-plugin' );

		Utils::enqueue_style(
			'wcpay-subscriptions-plugin-styles',
			AssetLocator::get_url( 'includes/subscriptions/assets/css/plugin-page.css' ),
			[],
			WCPAY_VERSION_NUMBER,
			'all'
		);
	}

	/**
	 * Enqueues templates for plugin deactivation warnings on the admin plugin screen.
	 */
	public function output_notice_template() {
		if ( ! $this->is_admin_plugins_screen() ) {
			return;
		}

		wc_get_template( 'html-subscriptions-plugin-notice.php', [], '', dirname( __DIR__ ) . '/../../../includes/woopayments/subscriptions/templates/' );

		// Load a slightly different notice for folks still using the legacy WCPay Subscriptions functionality.
		if ( WooPayments::get_gateway()->is_subscriptions_plugin_active() ) {
			wc_get_template( 'html-woo-payments-deactivate-warning.php', [], '', dirname( __DIR__ ) . '/../../../includes/woopayments/subscriptions/templates/' );
		} else {
			wc_get_template( 'html-wcpay-deactivate-warning.php', [], '', dirname( __DIR__ ) . '/../../../includes/woopayments/subscriptions/templates/' );
		}
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WC_Payments_Subscriptions_Plugin_Notice_Manager', false ) || \class_alias( SubscriptionsPluginNoticeManager::class, 'WC_Payments_Subscriptions_Plugin_Notice_Manager', false );
