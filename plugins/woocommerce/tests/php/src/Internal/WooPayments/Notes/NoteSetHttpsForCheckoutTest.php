<?php
/**
 * Class WC_Payments_Notes_Set_Https_For_Checkout_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Notes;

use Automattic\WooCommerce\Internal\WooPayments\Notes\NoteSetHttpsForCheckout;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use WC_Data_Store;

/**
 * Class WC_Payments_Notes_Set_Https_For_Checkout tests.
 */
class NoteSetHttpsForCheckoutTest extends WooPaymentsUnitTestCase {
	public function test_removes_note_on_extension_deactivation() {
		if ( version_compare( WC_VERSION, '4.4.0', '>=' ) ) {
			require_once WCPAY_ABSPATH . '../src/Internal/WooPayments/Notes/NoteSetHttpsForCheckout.php';
			$note_id = NoteSetHttpsForCheckout::NOTE_NAME;
			NoteSetHttpsForCheckout::get_note()->save();
			$this->assertNotSame( [], ( WC_Data_Store::load( 'admin-note' ) )->get_notes_with_name( $note_id ) );

			// Trigger WCPay extension deactivation callback.
			wcpay_deactivated();

			$this->assertSame( [], ( WC_Data_Store::load( 'admin-note' ) )->get_notes_with_name( $note_id ) );
		} else {
			$this->markTestSkipped( 'The used WC components are not backward compatible' );
		}
	}

	public function test_adds_note_in_hook() {
		if ( version_compare( WC_VERSION, '4.4.0', '>=' ) ) {
			// Trigger WCPay extension woo notes hook.
			WooPayments::add_woo_admin_notes();

			$note_id = NoteSetHttpsForCheckout::NOTE_NAME;
			if ( 'yes' === get_option( 'woocommerce_force_ssl_checkout' ) || wc_site_is_https() ) {
				$this->assertSame( [], ( WC_Data_Store::load( 'admin-note' ) )->get_notes_with_name( $note_id ) );
			} else {
				$this->assertNotSame( [], ( WC_Data_Store::load( 'admin-note' ) )->get_notes_with_name( $note_id ) );
			}
		} else {
			$this->markTestSkipped( 'The used WC components are not backward compatible' );
		}
	}
}
