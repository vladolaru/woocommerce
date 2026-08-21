<?php
/**
 * Tests for WCPay\Internal\Abilities\Domain\GetTransactionsSummary.
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Abilities\Domain;

use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use Automattic\WooCommerce\Internal\WooPayments\Abilities\AbilitiesRegistrar;
use Automattic\WooCommerce\Internal\WooPayments\Abilities\Domain\GetTransactionsSummary;

/**
 * @coversDefaultClass \Automattic\WooCommerce\Internal\WooPayments\Abilities\Domain\GetTransactionsSummary
 */
class GetTransactionsSummaryTest extends WooPaymentsUnitTestCase {


	public function test_name(): void {
		$this->assertSame( 'woocommerce-payments/get-transactions-summary', GetTransactionsSummary::get_name() );
	}

	public function test_registration_args_shape(): void {
		$args = GetTransactionsSummary::get_registration_args();

		$this->assertSame( AbilitiesRegistrar::CATEGORY_SLUG, $args['category'] );
		$this->assertSame( [ GetTransactionsSummary::class, 'execute' ], $args['execute_callback'] );
		$this->assertSame( [ AbilitiesRegistrar::class, 'current_user_can_manage_woocommerce' ], $args['permission_callback'] );
		$this->assertTrue( $args['meta']['show_in_rest'] );
		$this->assertTrue( $args['meta']['annotations']['readonly'] );
		$this->assertSame( 'object', $args['input_schema']['type'] );
		$this->assertFalse( $args['input_schema']['additionalProperties'] );
	}

	public function test_execute_delegates_to_transactions_summary_endpoint(): void {
		$canned = [
			'count' => 42,
			'total' => 9999,
		];
		$filter = function ( $result, $server, $request ) use ( $canned ) {
			if ( $request->get_route() === '/wc/v3/payments/transactions/summary' ) {
				return new \WP_REST_Response( $canned, 200 );
			}
			return $result;
		};
		add_filter( 'rest_pre_dispatch', $filter, 10, 3 );

		try {
			$result = GetTransactionsSummary::execute( [] );
		} finally {
			remove_filter( 'rest_pre_dispatch', $filter, 10 );
		}

		$this->assertSame(
			$canned,
			$result,
			'execute() must delegate to /wc/v3/payments/transactions/summary and unwrap the response.'
		);
	}
}
