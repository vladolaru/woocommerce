<?php
/**
 * Class Buyer_Fingerprinting_Service_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\FraudPrevention;

use Automattic\WooCommerce\Internal\WooPayments\Constants\CountryCode;
use Automattic\WooCommerce\Internal\WooPayments\FraudPrevention\BuyerFingerprintingService;
use Automattic\WooCommerce\Internal\WooPayments\FraudPrevention\FraudPreventionService;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * Buyer_Fingerprinting_Service_Test unit tests.
 */
class BuyerFingerprintingServiceTest extends WooPaymentsUnitTestCase {

	/**
	 * Fraud_Prevention_Service mock object.
	 *
	 * @var FraudPreventionService
	 */
	private $fraud_prevention_service_mock;

	/**
	 * The service under test.
	 *
	 * @var BuyerFingerprintingService
	 */
	private $buyer_fingerprinting_service;

	public function set_up() {
		parent::set_up();

		$this->fraud_prevention_service_mock = $this->createMock( FraudPreventionService::class );

		BuyerFingerprintingService::set_instance( null );
		$this->buyer_fingerprinting_service = BuyerFingerprintingService::get_instance( $this->fraud_prevention_service_mock );
	}

	public function test_it_hashes_using_sha512() {
		$result                 = $this->buyer_fingerprinting_service->hash_data_for_fraud_prevention( 'test_string' );
		$expected_hashed_string = hash( 'sha512', 'test_string' );

		$this->assertSame( $result, $expected_hashed_string );
	}

	public function test_it_hashes_order_info() {
		$fingerprint = 'abc123';
		$ip_country  = CountryCode::UNITED_KINGDOM;
		add_filter(
			'woocommerce_geolocate_ip',
			function () use ( $ip_country ) {
				return $ip_country;
			}
		);

		$order_hashes          = $this->buyer_fingerprinting_service->get_hashed_data_for_customer( $fingerprint );
		$expected_hashed_array = [
			'fraud_prevention_data_shopper_ip_hash' => hash( 'sha512', '127.0.0.1', false ),
			'fraud_prevention_data_shopper_ua_hash' => $fingerprint,
			'fraud_prevention_data_ip_country'      => $ip_country,
			'fraud_prevention_data_cart_contents'   => 0,
		];

		$this->assertSame( $order_hashes, $expected_hashed_array );

		remove_all_filters( 'woocommerce_geolocate_ip' );
	}
}
