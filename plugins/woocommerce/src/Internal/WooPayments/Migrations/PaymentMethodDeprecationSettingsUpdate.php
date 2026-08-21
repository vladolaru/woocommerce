<?php
/**
 * Class Payment_Method_Deprecation_Settings_Update
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Migrations;

use Automattic\WooCommerce\Internal\WooPayments\Gateway;

defined( 'ABSPATH' ) || exit;

/**
 * Class Payment_Method_Deprecation_Settings_Update
 *
 * Aligns settings object for every gateway to support new approach of settings handling without the need of using the settings controller.
 */
class PaymentMethodDeprecationSettingsUpdate {
	/**
	 * WCPay gateway.
	 *
	 * @var Gateway
	 */
	private $main_gateway;

	/**
	 * All registered gateways.
	 *
	 * @var array
	 */
	private $all_registered_gateways;

	/**
	 * Payment method type ID.
	 *
	 * @var string
	 */
	private $payment_method_id;

	/**
	 * Version in which this migration was introduced.
	 *
	 * @var string
	 */
	private $migration_version;

	/**
	 * Gateway_Settings_Sync constructor.
	 *
	 * @param Gateway $main_gateway WCPay gateway.
	 * @param array                    $all_registered_gateways All registered gateways.
	 * @param string                   $payment_method_id Stripe payment method ID of payment method to deprecate.
	 * @param string                   $migration_version Plugin version after which migration should run.
	 */
	public function __construct( Gateway $main_gateway, $all_registered_gateways, $payment_method_id, $migration_version ) {
		$this->main_gateway            = $main_gateway;
		$this->all_registered_gateways = $all_registered_gateways;
		$this->payment_method_id       = $payment_method_id;
		$this->migration_version       = $migration_version;
	}

	/**
	 * Checks whether we should trigger the event.
	 */
	public function maybe_migrate() {
		$previous_version = get_option( 'woocommerce_woocommerce_payments_version' );
		if ( version_compare( $this->migration_version, $previous_version, '>' ) ) {
			$this->migrate();
		}
	}

	/**
	 * Syncs gateway setting objects.
	 */
	private function migrate() {
		$enabled_payment_methods = $this->main_gateway->get_option( 'upe_enabled_payment_method_ids', [] );

		$filtered_payment_methods = array_filter(
			$enabled_payment_methods,
			function ( $method ) {
				return $this->payment_method_id !== $method;
			}
		);

		foreach ( $this->all_registered_gateways as $gateway ) {
			if ( $this->payment_method_id === $gateway->get_stripe_id() ) {
				if ( in_array( $gateway->get_stripe_id(), $enabled_payment_methods, true ) ) {
					$gateway->disable();
					$gateway->update_option( 'upe_enabled_payment_method_ids', $filtered_payment_methods );
				} else {
					$gateway->update_option( 'upe_enabled_payment_method_ids', $filtered_payment_methods );
				}
			} else {
				$gateway->update_option( 'upe_enabled_payment_method_ids', $filtered_payment_methods );
			}
		}
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Migrations\\Payment_Method_Deprecation_Settings_Update', false ) || \class_alias( PaymentMethodDeprecationSettingsUpdate::class, 'WCPay\\Migrations\\Payment_Method_Deprecation_Settings_Update', false );
