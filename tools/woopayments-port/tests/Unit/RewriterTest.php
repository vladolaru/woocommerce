<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\Unit;

use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\Folders;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\TinyExtension;
use PHPUnit\Framework\TestCase;

/**
 * All rules together, on the whole synthetic extension: tests/fixtures/extension becomes tests/fixtures/core.
 */
final class RewriterTest extends TestCase {

	/**
	 * The result is the reviewed one, file by file.
	 */
	public function test_the_synthetic_extension(): void {
		$rewritten = TinyExtension::rewrite();
		if ( '1' === getenv( 'ACCEPT' ) ) {
			Folders::write( TinyExtension::FIXTURES . '/core', TinyExtension::contents( $rewritten ) );
		}
		$contents = TinyExtension::contents( $rewritten );
		ksort( $contents );
		$this->assertSame( Folders::read( TinyExtension::FIXTURES . '/core' ), $contents );
	}

	/**
	 * Class files go where the autoloader looks, other files keep their path under a new folder, plumbing stays out.
	 */
	public function test_where_files_go(): void {
		$this->assertSame(
			array(
				'client/index.js'                        => 'plugins/woocommerce/client/woopayments/client/index.js',
				'includes/class-wc-payments-account.php' => 'plugins/woocommerce/src/Internal/WooPayments/Account.php',
				'includes/class-wc-payments.php'         => 'plugins/woocommerce/src/Internal/WooPayments/WooPayments.php',
				'includes/exceptions/class-api-exception.php' => 'plugins/woocommerce/src/Internal/WooPayments/Exceptions/ApiException.php',
				'includes/retired/class-wc-payments-retired.php' => 'plugins/woocommerce/includes/woopayments/retired/class-wc-payments-retired.php',
				'includes/wcpay-functions.php'           => 'plugins/woocommerce/includes/woopayments/wcpay-functions.php',
				'tests/unit/test-class-wc-payments-account.php' => 'plugins/woocommerce/tests/php/src/Internal/WooPayments/AccountTest.php',
				'woocommerce-payments.php'               => 'plugins/woocommerce/woopayments/woocommerce-payments.php', // Core does not get it.
			),
			TinyExtension::rewrite()->paths
		);
	}

	/**
	 * The same input gives the same output.
	 */
	public function test_it_is_deterministic(): void {
		$this->assertEquals( TinyExtension::rewrite(), TinyExtension::rewrite() );
	}
}
