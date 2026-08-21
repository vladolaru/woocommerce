<?php
/**
 * Class Refund_Failure_Reason_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Constants;

use Automattic\WooCommerce\Internal\WooPayments\Constants\RefundFailureReason;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * Refund_Failure_Reason unit tests.
 */
class RefundFailureReasonTest extends WooPaymentsUnitTestCase {

	/**
	 * Test that all failure reason constants are defined.
	 */
	public function test_failure_reason_constants_are_defined() {
		$this->assertTrue( defined( 'Automattic\WooCommerce\Internal\WooPayments\Constants\RefundFailureReason::LOST_OR_STOLEN_CARD' ) );
		$this->assertTrue( defined( 'Automattic\WooCommerce\Internal\WooPayments\Constants\RefundFailureReason::EXPIRED_OR_CANCELED_CARD' ) );
		$this->assertTrue( defined( 'Automattic\WooCommerce\Internal\WooPayments\Constants\RefundFailureReason::CHARGE_FOR_PENDING_REFUND_DISPUTED' ) );
		$this->assertTrue( defined( 'Automattic\WooCommerce\Internal\WooPayments\Constants\RefundFailureReason::INSUFFICIENT_FUNDS' ) );
		$this->assertTrue( defined( 'Automattic\WooCommerce\Internal\WooPayments\Constants\RefundFailureReason::DECLINED' ) );
		$this->assertTrue( defined( 'Automattic\WooCommerce\Internal\WooPayments\Constants\RefundFailureReason::MERCHANT_REQUEST' ) );
		$this->assertTrue( defined( 'Automattic\WooCommerce\Internal\WooPayments\Constants\RefundFailureReason::UNKNOWN' ) );
	}

	/**
	 * Test that get_failure_message returns correct messages for all failure reasons.
	 */
	public function test_get_failure_message_returns_correct_messages() {
		$test_cases = [
			RefundFailureReason::LOST_OR_STOLEN_CARD => 'The card used for the original payment has been reported lost or stolen.',
			RefundFailureReason::EXPIRED_OR_CANCELED_CARD => 'The card used for the original payment has expired or been canceled.',
			RefundFailureReason::CHARGE_FOR_PENDING_REFUND_DISPUTED => 'The charge for this refund is being disputed by the customer.',
			RefundFailureReason::INSUFFICIENT_FUNDS  => 'Insufficient funds in your WooPayments balance.',
			RefundFailureReason::DECLINED            => 'The refund was declined by the card issuer.',
			RefundFailureReason::MERCHANT_REQUEST    => 'The refund was canceled at your request.',
			RefundFailureReason::UNKNOWN             => 'An unknown error occurred while processing the refund.',
		];

		foreach ( $test_cases as $reason => $expected_message ) {
			$this->assertEquals( $expected_message, RefundFailureReason::get_failure_message( $reason ) );
		}
	}

	/**
	 * Test that get_failure_message returns unknown message for invalid reason.
	 */
	public function test_get_failure_message_returns_unknown_for_invalid_reason() {
		$invalid_reason   = 'invalid_reason';
		$expected_message = 'An unknown error occurred while processing the refund.';

		$this->assertEquals( $expected_message, RefundFailureReason::get_failure_message( $invalid_reason ) );
	}

	/**
	 * Test that get_failure_message returns unknown message for empty reason.
	 */
	public function test_get_failure_message_returns_unknown_for_empty_reason() {
		$empty_reason     = '';
		$expected_message = 'An unknown error occurred while processing the refund.';

		$this->assertEquals( $expected_message, RefundFailureReason::get_failure_message( $empty_reason ) );
	}
}
