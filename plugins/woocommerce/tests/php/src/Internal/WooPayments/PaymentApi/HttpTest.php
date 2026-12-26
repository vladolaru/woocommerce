<?php
/**
 * Class WC_Payments_Http_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\PaymentApi;

use Automattic\Jetpack\Connection\Manager;
use Automattic\WooCommerce\Internal\WooPayments\Exceptions\ApiException;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\Http;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use WP_Error;

/**
 * WC_Payments_Http unit tests.
 */
class HttpTest extends WooPaymentsUnitTestCase {

	/**
	 * A merchant's Connect click must never be held back by a remembered registration failure.
	 */
	public function test_start_connection_forces_the_registration_attempt() {
		$connection_manager = $this->createMock( Manager::class );
		$connection_manager->method( 'is_connected' )->willReturn( false );
		$connection_manager
			->expects( $this->once() )
			->method( 'try_registration' )
			->with( true, true )
			->willReturn( new WP_Error( 'siteurl_private_ip', 'The site URL is a private IP address.' ) );

		$this->expectException( ApiException::class );
		$this->expectExceptionMessage( 'The site URL is a private IP address.' );

		( new Http( $connection_manager ) )->start_connection( 'https://example.com/return' );
	}
}
