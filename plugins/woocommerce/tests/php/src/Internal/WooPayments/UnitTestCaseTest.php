<?php
/**
 * Class WCPAY_UnitTestCase_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\GetIntention;

/**
 * Tests for the helpers in WCPAY_UnitTestCase.
 */
class UnitTestCaseTest extends WooPaymentsUnitTestCase {

	public function test_zero_call_mock_replaces_the_request() {
		$this->mock_wcpay_request( GetIntention::class, 0 );

		$this->assertInstanceOf( MockObject::class, GetIntention::create( 'pi_test' ) );
	}
}
