<?php
/**
 * Class WCPAY_UnitTestCase_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\GetIntention;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\PhpunitUtils;

/**
 * Tests for the helpers in WCPAY_UnitTestCase.
 */
class UnitTestCaseTest extends WooPaymentsUnitTestCase {

	public function test_repeated_option_cache_capture_preserves_each_original_value() {
		$first  = 'wcpay_test_first_cache_slot';
		$second = 'wcpay_test_second_cache_slot';

		try {
			wp_cache_set( $first, 'original', 'options' );
			wp_cache_delete( $second, 'options' );
			$this->capture_option_cache( $first );
			wp_cache_set( $first, 'changed', 'options' );
			$this->capture_option_cache( $first, $second );
			wp_cache_set( $second, 'new', 'options' );

			PhpunitUtils::call_method( $this, 'restore_option_cache', [] );

			$this->assertSame( 'original', wp_cache_get( $first, 'options' ) );
			$found = false;
			wp_cache_get( $second, 'options', false, $found );
			$this->assertFalse( $found );
		} finally {
			wp_cache_delete( $first, 'options' );
			wp_cache_delete( $second, 'options' );
		}
	}

	public function test_zero_call_mock_replaces_the_request() {
		$this->mock_wcpay_request( GetIntention::class, 0 );

		$this->assertInstanceOf( MockObject::class, GetIntention::create( 'pi_test' ) );
	}
}
