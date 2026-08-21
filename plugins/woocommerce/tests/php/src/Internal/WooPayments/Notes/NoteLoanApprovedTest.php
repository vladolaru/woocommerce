<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Notes;
/**
 * Class WC_Payments_Notes_Loan_Approved_Test
 *
 * @package WooCommerce\Payments\Tests
 */

use Automattic\WooCommerce\Internal\WooPayments\Constants\CurrencyCode;
use Automattic\WooCommerce\Internal\WooPayments\Notes\NoteLoanApproved;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

require_once WCPAY_ABSPATH . '../src/Internal/WooPayments/Notes/NoteLoanApproved.php';

/**
 * Class WC_Payments_Notes_Loan_Approved_Test
 */
class NoteLoanApprovedTest extends WooPaymentsUnitTestCase {

	public function set_up() {
		parent::set_up();

		if ( ! version_compare( WC_VERSION, '4.4.0', '>=' ) ) {
			$this->markTestSkipped( 'The used WC components are not backward compatible' );
		}
	}

	public function test_get_note_generates_content_with_formatted_price() {
		NoteLoanApproved::set_loan_details(
			[
				'details' => [
					'advance_amount'      => 1234567,
					'advance_paid_out_at' => time(),
					'currency'            => CurrencyCode::UNITED_STATES_DOLLAR,
				],
			]
		);

		$note = NoteLoanApproved::get_note();

		$this->assertInstanceOf( \Automattic\WooCommerce\Admin\Notes\Note::class, $note );
		$this->assertStringContainsString( 'capital loan has been approved', $note->get_content() );
		$this->assertEquals( 'wc-payments-notes-loan-approved', $note->get_name() );
	}
}
