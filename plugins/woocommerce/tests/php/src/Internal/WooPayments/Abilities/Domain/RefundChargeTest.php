<?php
/**
 * Tests for WCPay\Internal\Abilities\Domain\RefundCharge.
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Abilities\Domain;

use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use Automattic\WooCommerce\Internal\WooPayments\Abilities\Domain\RefundCharge;

/**
 * @coversDefaultClass \Automattic\WooCommerce\Internal\WooPayments\Abilities\Domain\RefundCharge
 */
class RefundChargeTest extends WooPaymentsUnitTestCase {

	public function test_execute_returns_error_when_charge_id_missing(): void {
		$result = RefundCharge::execute( [] );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'wcpay_missing_charge_id', $result->get_error_code() );
	}

	public function test_execute_returns_error_when_charge_id_not_a_string(): void {
		$result = RefundCharge::execute( [ 'charge_id' => 123 ] );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'wcpay_missing_charge_id', $result->get_error_code() );
	}

	public function test_execute_returns_error_when_idempotency_key_missing(): void {
		$result = RefundCharge::execute( [ 'charge_id' => 'ch_1' ] );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'wcpay_missing_idempotency_key', $result->get_error_code() );
	}

	public function test_execute_delegates_to_refund_service(): void {
		$mock_service = $this->createMock( \Automattic\WooCommerce\Internal\WooPayments\Service\RefundService::class );
		$mock_service->expects( $this->once() )->method( 'refund_charge' )
			->with( 'ch_1', 500, 'requested_by_customer', 'ik_1' )
			->willReturn( [ 'id' => 're_1' ] );
		wcpay_get_test_container()->replace( \Automattic\WooCommerce\Internal\WooPayments\Service\RefundService::class, $mock_service );
		try {
			$result = RefundCharge::execute(
				[
					'charge_id'       => 'ch_1',
					'amount'          => 500,
					'reason'          => 'requested_by_customer',
					'idempotency_key' => 'ik_1',
				]
			);
		} finally {
			wcpay_get_test_container()->reset_all_replacements();
		}
		$this->assertSame( [ 'id' => 're_1' ], $result );
	}
}
