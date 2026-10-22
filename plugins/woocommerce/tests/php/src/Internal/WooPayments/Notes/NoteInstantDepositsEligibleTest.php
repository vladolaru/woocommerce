<?php
/**
 * Class WC_Payments_Notes_Instant_Deposits_Eligible_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Notes;

use Automattic\WooCommerce\Internal\WooPayments\Notes\NoteInstantDepositsEligible;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use WC_Data_Store;

/**
 * Class WC_Payments_Notes_Instant_Deposits_Eligible tests.
 */
class NoteInstantDepositsEligibleTest extends WooPaymentsUnitTestCase {
	public function test_removes_note_on_extension_deactivation() {
		if ( version_compare( WC_VERSION, '4.4.0', '>=' ) ) {
			require_once WCPAY_ABSPATH . '../src/Internal/WooPayments/Notes/NoteInstantDepositsEligible.php';
			$note_id = NoteInstantDepositsEligible::NOTE_NAME;
			NoteInstantDepositsEligible::get_note()->save();
			$this->assertNotSame( [], ( WC_Data_Store::load( 'admin-note' ) )->get_notes_with_name( $note_id ) );

			// Trigger WCPay extension deactivation callback.
			wcpay_deactivated();

			$this->assertSame( [], ( WC_Data_Store::load( 'admin-note' ) )->get_notes_with_name( $note_id ) );
		} else {
			$this->markTestSkipped( 'The used WC components are not backward compatible' );
		}
	}
}
