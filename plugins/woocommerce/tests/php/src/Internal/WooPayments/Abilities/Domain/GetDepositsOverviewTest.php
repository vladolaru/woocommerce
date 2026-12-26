<?php
/**
 * Tests for WCPay\Internal\Abilities\Domain\GetDepositsOverview.
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Abilities\Domain;

use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use Automattic\WooCommerce\Internal\WooPayments\Abilities\Domain\GetDepositsOverview;

/**
 * @coversDefaultClass \Automattic\WooCommerce\Internal\WooPayments\Abilities\Domain\GetDepositsOverview
 */
class GetDepositsOverviewTest extends WooPaymentsUnitTestCase {

	public function test_execute_delegates_to_deposits_overview_endpoint(): void {
		$canned = [ 'overviews' => [] ];
		$filter = function ( $result, $server, $request ) use ( $canned ) {
			if ( $request->get_route() === '/wc/v3/payments/deposits/overview-all' ) {
				return new \WP_REST_Response( $canned, 200 );
			}
			return $result;
		};
		add_filter( 'rest_pre_dispatch', $filter, 10, 3 );

		try {
			$result = GetDepositsOverview::execute( null );
		} finally {
			remove_filter( 'rest_pre_dispatch', $filter, 10 );
		}

		$this->assertSame(
			$canned,
			$result,
			'execute() must delegate to /wc/v3/payments/deposits/overview-all and unwrap the response.'
		);
	}
}
