<?php
/**
 * Tests for WCPay\Internal\Abilities\Domain\GetFeesSummary.
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Abilities\Domain;

use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use Automattic\WooCommerce\Internal\WooPayments\Abilities\Domain\GetFeesSummary;

/**
 * @coversDefaultClass \Automattic\WooCommerce\Internal\WooPayments\Abilities\Domain\GetFeesSummary
 */
class GetFeesSummaryTest extends WooPaymentsUnitTestCase {

	public function test_execute_delegates_and_returns_summary(): void {
		$fixture = [
			'count'    => 15,
			'fees'     => 12500,
			'net'      => 87500,
			'currency' => 'usd',
		];
		$filter  = function ( $result, $server, $request ) use ( $fixture ) {
			if ( $request->get_route() === '/wc/v3/payments/reports/fees/summary' ) {
				$this->assertSame( 'GET', $request->get_method() );
				$query = $request->get_query_params();
				$this->assertSame( '2026-01-01', $query['date_after'] ?? null );
				return new \WP_REST_Response( $fixture, 200 );
			}
			return $result;
		};
		add_filter( 'rest_pre_dispatch', $filter, 10, 3 );
		try {
			$result = GetFeesSummary::execute( [ 'date_after' => '2026-01-01' ] );
		} finally {
			remove_filter( 'rest_pre_dispatch', $filter, 10 );
		}

		$this->assertSame( $fixture, $result );
	}
}
