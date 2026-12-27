<?php
/**
 * Class WC_Payments_Notes_Set_Https_For_Checkout_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Notes;

use Automattic\WooCommerce\Admin\Notes\DataStore;
use Automattic\WooCommerce\Admin\Notes\Notes;
use Automattic\WooCommerce\Internal\WooPayments\PluginManagement\StoreLifecycle;
use Automattic\WooCommerce\Internal\WooPayments\Notes\NoteSetHttpsForCheckout;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use WC_Data_Store;

/**
 * Class WC_Payments_Notes_Set_Https_For_Checkout tests.
 */
class NoteSetHttpsForCheckoutTest extends WooPaymentsUnitTestCase {
	public function test_removes_note_on_extension_deactivation() {
		require_once WCPAY_ABSPATH . 'src/Internal/WooPayments/Notes/NoteSetHttpsForCheckout.php';
		$note_id = NoteSetHttpsForCheckout::NOTE_NAME;
		NoteSetHttpsForCheckout::get_note()->save();
		$this->assertNotSame( [], ( WC_Data_Store::load( 'admin-note' ) )->get_notes_with_name( $note_id ) );

		StoreLifecycle::leave();

		$this->assertSame( [], ( WC_Data_Store::load( 'admin-note' ) )->get_notes_with_name( $note_id ) );
	}

	public function test_adds_note_in_hook() {
		$data_store = new DataStore();
		$note_name  = 'wc-payments-notes-set-https-for-checkout';
		// The case transaction restores any existing checkout note after this test.
		Notes::delete_notes_with_name( $note_name );

		$this->add_notes_for_checkout( 'https://example.org', 'no' );
		$this->assertSame( [], $data_store->get_notes_with_name( $note_name ) );

		$this->add_notes_for_checkout( 'http://example.org', 'yes' );
		$this->assertSame( [], $data_store->get_notes_with_name( $note_name ) );

		$this->add_notes_for_checkout( 'http://example.org', 'no' );
		$this->assertCount( 1, $data_store->get_notes_with_name( $note_name ) );
	}

	/**
	 * Run the notes hook with the supplied checkout settings.
	 *
	 * @param string $home The storefront home URL.
	 * @param string $force_ssl The force SSL checkout option.
	 */
	private function add_notes_for_checkout( string $home, string $force_ssl ): void {
		$home_url = static fn () => $home;
		$ssl      = static fn () => $force_ssl;
		add_filter( 'pre_option_home', $home_url, PHP_INT_MAX );
		add_filter( 'pre_option_woocommerce_force_ssl_checkout', $ssl, PHP_INT_MAX );

		try {
			WooPayments::add_woo_admin_notes();
		} finally {
			remove_filter( 'pre_option_home', $home_url, PHP_INT_MAX );
			remove_filter( 'pre_option_woocommerce_force_ssl_checkout', $ssl, PHP_INT_MAX );
		}
	}
}
