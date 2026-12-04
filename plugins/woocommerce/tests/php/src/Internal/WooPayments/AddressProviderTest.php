<?php
/**
 * Class WC_Payments_Address_Provider_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\DatabaseCache;
use Automattic\WooCommerce\Internal\WooPayments\Account;
use Automattic\WooCommerce\Internal\WooPayments\AddressProvider;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Exception;
use WP_Error;

/**
 * WC_Payments_Address_Provider unit tests.
 */
class AddressProviderTest extends WooPaymentsUnitTestCase {

	/**
	 * Mock WC_Payments_API_Client.
	 *
	 * @var MockObject|ApiClient
	 */
	private $mock_api_client;

	/**
	 * Mock WC_Payments_Account.
	 *
	 * @var MockObject|Account
	 */
	private $mock_account;

	private const CACHE_KEY = 'wcpay_address_autocomplete_jwt';

	/**
	 * Pre-test setup.
	 */
	public function set_up() {
		$this->capture_option_cache( self::CACHE_KEY );
		parent::set_up();

		if ( ! class_exists( 'Automattic\\WooCommerce\\Internal\\AddressProvider\\AbstractAutomatticAddressProvider' ) ) {
			$this->markTestSkipped( 'AbstractAutomatticAddressProvider not available (requires WC 10.3+).' );
		}

		require_once WCPAY_ABSPATH . '../src/Internal/WooPayments/AddressProvider.php';

		$this->mock_api_client = $this->createMock( ApiClient::class );
		$this->mock_account    = $this->createMock( Account::class );

		$this->restore_captured_option_cache_on_tear_down();
		( new DatabaseCache() )->delete( self::CACHE_KEY );
	}

	private function new_provider(): AddressProvider {
		return new AddressProvider( $this->mock_api_client, $this->mock_account, new DatabaseCache() );
	}

	public function test_get_address_service_jwt_reuses_the_token_across_instances() {
		// The true flag permits using a cached token if account data is temporarily unavailable.
		$this->mock_account
			->expects( $this->exactly( 2 ) )
			->method( 'is_stripe_connected' )
			->with( true )
			->willReturn( true );
		$this->mock_api_client
			->expects( $this->once() )
			->method( 'get_address_autocomplete_token' )
			->willReturn( [ 'token' => 'jwt_test_token' ] );

		$first_provider = $this->new_provider();
		$this->assertSame( 'jwt_test_token', $first_provider->get_address_service_jwt() );

		// Read the persisted token in a fresh cache, even without the WordPress object-cache entry.
		wp_cache_delete( self::CACHE_KEY, 'options' );
		$second_provider = $this->new_provider();
		$this->assertSame( 'jwt_test_token', $second_provider->get_address_service_jwt() );
	}

	public function test_get_address_service_jwt_removes_cached_token_when_disconnected() {
		( new DatabaseCache() )->add( self::CACHE_KEY, 'jwt_test_token' );
		$this->mock_account
			->expects( $this->exactly( 2 ) )
			->method( 'is_stripe_connected' )
			->with( true )
			->willReturn( false );
		$this->mock_api_client
			->expects( $this->never() )
			->method( 'get_address_autocomplete_token' );

		$result = $this->new_provider()->get_address_service_jwt();

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wcpay_address_service_error', $result->get_error_code() );
		$this->assertFalse( get_option( self::CACHE_KEY ) );

		// Once the warm token is deleted, disconnected requests must still avoid an API fetch.
		$result = $this->new_provider()->get_address_service_jwt();
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wcpay_address_service_error', $result->get_error_code() );
	}

	public function test_get_address_service_jwt_retries_after_a_cached_api_failure() {
		$this->mock_account
			->method( 'is_stripe_connected' )
			->willReturn( true );
		$this->mock_api_client
			->expects( $this->exactly( 2 ) )
			->method( 'get_address_autocomplete_token' )
			->willReturnOnConsecutiveCalls(
				$this->throwException( new Exception( 'API error' ) ),
				[ 'token' => 'recovered_jwt' ]
			);

		$first = $this->new_provider()->get_address_service_jwt();
		$this->assertInstanceOf( WP_Error::class, $first );
		$this->assertSame( 'wcpay_address_service_error', $first->get_error_code() );

		$cached = $this->new_provider()->get_address_service_jwt();
		$this->assertInstanceOf( WP_Error::class, $cached );
		$this->assertSame( 'wcpay_address_service_error', $cached->get_error_code() );

		// Move the persisted response past the two-minute failure TTL while leaving
		// it inside the twelve-hour TTL for a token that was fetched successfully.
		$entry = get_option( self::CACHE_KEY );
		$this->assertIsArray( $entry );
		$entry['fetched'] = time() - 3 * MINUTE_IN_SECONDS;
		update_option( self::CACHE_KEY, $entry );

		$this->assertSame( 'recovered_jwt', $this->new_provider()->get_address_service_jwt() );
	}

	public function test_get_address_service_jwt_returns_wp_error_when_token_missing_from_response() {
		$this->mock_account
			->method( 'is_stripe_connected' )
			->willReturn( true );
		$this->mock_api_client
			->expects( $this->once() )
			->method( 'get_address_autocomplete_token' )
			->willReturn( [] );

		$result = $this->new_provider()->get_address_service_jwt();

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wcpay_address_service_error', $result->get_error_code() );
	}

	public function test_get_address_service_jwt_returns_wp_error_for_legacy_cached_invalid_token() {
		update_option(
			self::CACHE_KEY,
			[
				'data'    => 'INVALID_TOKEN',
				'fetched' => time(),
				'errored' => false,
			],
			false
		);
		$this->mock_account
			->method( 'is_stripe_connected' )
			->willReturn( true );
		$this->mock_api_client
			->expects( $this->never() )
			->method( 'get_address_autocomplete_token' );

		$result = $this->new_provider()->get_address_service_jwt();

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wcpay_address_service_error', $result->get_error_code() );
	}
}
