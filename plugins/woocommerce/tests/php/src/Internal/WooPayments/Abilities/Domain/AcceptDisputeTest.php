<?php
/**
 * Tests for WCPay\Internal\Abilities\Domain\AcceptDispute.
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Abilities\Domain;

use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use Automattic\WooCommerce\Internal\WooPayments\Abilities\AbilitiesRegistrar;
use Automattic\WooCommerce\Internal\WooPayments\Abilities\Domain\AcceptDispute;

/**
 * @coversDefaultClass \Automattic\WooCommerce\Internal\WooPayments\Abilities\Domain\AcceptDispute
 */
class AcceptDisputeTest extends WooPaymentsUnitTestCase {

	public function test_name(): void {
		$this->assertSame( 'woocommerce-payments/accept-dispute', AcceptDispute::get_name() );
	}

	public function test_registration_args_has_destructive_irreversible_annotations(): void {
		$args = AcceptDispute::get_registration_args();

		$this->assertFalse( $args['meta']['annotations']['readonly'] );
		$this->assertTrue( $args['meta']['annotations']['destructive'] );
		$this->assertFalse( $args['meta']['annotations']['idempotent'] );
		$this->assertFalse( $args['meta']['mcp']['public'] );
		$this->assertContains( 'dispute_id', $args['input_schema']['required'] );
	}

	public function test_execute_returns_error_when_dispute_id_missing(): void {
		$result = AcceptDispute::execute( [] );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'wcpay_missing_dispute_id', $result->get_error_code() );
	}

	public function test_execute_returns_error_when_dispute_id_not_a_string(): void {
		$result = AcceptDispute::execute( [ 'dispute_id' => 123 ] );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'wcpay_missing_dispute_id', $result->get_error_code() );
	}

	public function test_execute_delegates_to_dispute_service(): void {
		$mock_service = $this->createMock( \Automattic\WooCommerce\Internal\WooPayments\Service\DisputeService::class );
		$mock_service->expects( $this->once() )->method( 'accept' )
			->with( 'du_1' )
			->willReturn( [ 'id' => 'du_1' ] );
		wcpay_get_test_container()->replace( \Automattic\WooCommerce\Internal\WooPayments\Service\DisputeService::class, $mock_service );
		try {
			$result = AcceptDispute::execute( [ 'dispute_id' => 'du_1' ] );
		} finally {
			wcpay_get_test_container()->reset_all_replacements();
		}
		$this->assertSame( [ 'id' => 'du_1' ], $result );
	}
}
