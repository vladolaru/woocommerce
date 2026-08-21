<?php
/**
 * Class WC_Payments_Address_Provider
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( ! class_exists( 'Automattic\\WooCommerce\\Internal\\AddressProvider\\AbstractAutomatticAddressProvider' ) ) {
	return;
}

use Automattic\WooCommerce\Internal\AddressProvider\AbstractAutomatticAddressProvider;
use Automattic\WooCommerce\Internal\WooPayments\DatabaseCache;
use Automattic\WooCommerce\Internal\WooPayments\Logger;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use WC_Site_Tracking;
use WP_Error;

/**
 * Address provider implementation for WooCommerce Payments.
 */
class AddressProvider extends AbstractAutomatticAddressProvider {
	/**
	 * Placeholder value to use in the cache when the token retrieval fails.
	 */
	const INVALID_TOKEN = 'INVALID_TOKEN';

	/**
	 * Client for making requests to the WooCommerce Payments API
	 *
	 * @var ApiClient
	 */
	protected $payments_api_client;

	/**
	 * Payments account service.
	 *
	 * @var Account
	 */
	private $account;

	/**
	 * Database cache instance.
	 *
	 * @var DatabaseCache
	 */
	private $database_cache;

	/**
	 * Constructor.
	 *
	 * @param ApiClient $payments_api_client The API client for making requests.
	 * @param Account    $account The payments account service.
	 * @param DatabaseCache         $database_cache The database cache instance.
	 */
	public function __construct( ApiClient $payments_api_client, Account $account, DatabaseCache $database_cache ) {
		$this->id                  = 'woocommerce_payments';
		$this->name                = __( 'WooCommerce Payments', 'woocommerce-payments' );
		$this->payments_api_client = $payments_api_client;
		$this->account             = $account;
		$this->database_cache      = $database_cache;
		parent::__construct();
	}

	/**
	 * Checks if the core setting is enabled before loading scripts.
	 * The parent method does not check this (will be patched and this override can be removed when WC 10.4 is released)
	 */
	public function load_scripts() {
		if ( wc_string_to_bool( get_option( 'woocommerce_address_autocomplete_enabled', 'no' ) ) === true ) {
			parent::load_scripts();
		}
	}

	/**
	 * Get address service JWT token from the WCPay server.
	 *
	 * This method calls the address-autocomplete-token endpoint to retrieve
	 * a JWT token for address autocomplete services.
	 *
	 * Caching and retries and backoff logic is handled by the parent class, if you must override that without fixing it upstream, you should also override `load_jwt`.
	 *
	 * @return string|WP_Error The JWT token on success, WP_Error on failure.
	 */
	public function get_address_service_jwt() {
		if ( ! $this->account->is_stripe_connected( true ) ) {
			$this->database_cache->delete( DatabaseCache::ADDRESS_AUTOCOMPLETE_JWT_KEY );
			return new WP_Error(
				'wcpay_address_service_error',
				'Address autocomplete is unavailable because the payment account is not connected.'
			);
		}

		$token = $this->database_cache->get_or_add(
			DatabaseCache::ADDRESS_AUTOCOMPLETE_JWT_KEY,
			function () {
				try {
					$response = $this->payments_api_client->get_address_autocomplete_token();
					return $response['token'] ?? null;
				} catch ( \Exception $e ) {
					Logger::error( 'Unexpected error getting address service JWT: ' . $e->getMessage() );
					return null;
				}
			},
			'__return_true'
		);

		if ( null === $token || self::INVALID_TOKEN === $token ) {
			return new WP_Error(
				'wcpay_address_service_error',
				'An unexpected error occurred while retrieving the address service token.'
			);
		}

		return $token;
	}

	/**
	 * Whether the address provider can send frontend telemetry data.
	 *
	 * @return bool True if telemetry is allowed, false otherwise.
	 */
	public function can_telemetry() {
		// We defer to the global Woo setting.
		return WC_Site_Tracking::is_tracking_enabled();
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WC_Payments_Address_Provider', false ) || \class_alias( AddressProvider::class, 'WC_Payments_Address_Provider', false );
