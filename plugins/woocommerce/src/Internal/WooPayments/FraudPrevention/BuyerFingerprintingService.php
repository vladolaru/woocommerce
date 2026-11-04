<?php
/**
 * Class Buyer_Fingerprinting_Service
 *
 * @package WCPay\Fraud_Prevention
 */

namespace Automattic\WooCommerce\Internal\WooPayments\FraudPrevention;

use WC_Geolocation;

/**
 * Class Buyer_Fingerprinting_Service
 */
class BuyerFingerprintingService {
	/**
	 * Singleton instance.
	 *
	 * @var BuyerFingerprintingService
	 */
	private static $instance;

	/**
	 * Returns singleton instance.
	 *
	 * @return BuyerFingerprintingService
	 */
	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Sets a instance to be used in request cycle.
	 * Introduced primarily for supporting unit tests.
	 *
	 * @param BuyerFingerprintingService|null $instance Instance of self.
	 */
	public static function set_instance( ?self $instance = null ) {
		self::$instance = $instance;
	}

	/**
	 * Hashes customer data for the fraud prevention.
	 *
	 * @param string $data The data you want to hash.
	 *
	 * @return string Hashed data.
	 */
	public function hash_data_for_fraud_prevention( string $data ): string {
		return hash( 'sha512', $data, false );
	}

	/**
	 * Returns fraud prevention data for the customer and optional payment order.
	 *
	 * @param string         $fingerprint User fingerprint.
	 * @param \WC_Order|null $order       Payment order, or null when adding a payment method.
	 *
	 * @return array An array of fraud prevention data for the current customer.
	 */
	public function get_hashed_data_for_customer( $fingerprint, ?\WC_Order $order = null ): array {
		$data = [
			'fraud_prevention_data_shopper_ip_hash' => $this->hash_data_for_fraud_prevention( WC_Geolocation::get_ip_address() ),
			'fraud_prevention_data_shopper_ua_hash' => $fingerprint,
			'fraud_prevention_data_ip_country'      => WC_Geolocation::geolocate_ip( '', true )['country'],
		];
		if ( $order ) {
			$data['fraud_prevention_data_cart_contents'] = $order->get_item_count();
		}

		return array_filter( $data, 'strlen' );
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Fraud_Prevention\\Buyer_Fingerprinting_Service', false ) || \class_alias( BuyerFingerprintingService::class, 'WCPay\\Fraud_Prevention\\Buyer_Fingerprinting_Service', false );
