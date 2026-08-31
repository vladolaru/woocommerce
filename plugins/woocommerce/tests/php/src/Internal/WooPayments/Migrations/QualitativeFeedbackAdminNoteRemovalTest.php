<?php
/**
 * Class Qualitative_Feedback_Admin_Note_Removal_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Migrations;

use Automattic\WooCommerce\Admin\Notes\Note;
use Automattic\WooCommerce\Admin\Notes\Notes;
use WC_Data_Store;
use Automattic\WooCommerce\Internal\WooPayments\Notes\NoteQualitativeFeedback;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use Automattic\WooCommerce\Internal\WooPayments\Migrations\QualitativeFeedbackAdminNoteRemoval;

/**
 * WCPay\Migrations\Qualitative_Feedback_Admin_Note_Removal unit tests.
 */
class QualitativeFeedbackAdminNoteRemovalTest extends WooPaymentsUnitTestCase {

	/**
	 * @var QualitativeFeedbackAdminNoteRemoval
	 */
	private $migration;

	public function set_up() {
		parent::set_up();

		require_once WCPAY_ABSPATH . '../src/Internal/WooPayments/Notes/NoteQualitativeFeedback.php';

		$this->migration = new QualitativeFeedbackAdminNoteRemoval();
		Notes::delete_notes_with_name( NoteQualitativeFeedback::NOTE_NAME );
	}

	public function tear_down() {
		Notes::delete_notes_with_name( NoteQualitativeFeedback::NOTE_NAME );
		delete_option( 'woocommerce_woocommerce_payments_version' );

		parent::tear_down();
	}

	public function test_it_removes_the_note_when_upgrading_from_an_older_version() {
		update_option( 'woocommerce_woocommerce_payments_version', '11.1.0' );
		$this->create_deprecated_note();

		$this->migration->maybe_migrate();

		$this->assertSame( [], $this->get_deprecated_note_ids() );
	}

	public function test_it_removes_the_note_through_the_plugin_update_hook() {
		update_option( 'woocommerce_woocommerce_payments_version', '10.9.0' );
		$this->create_deprecated_note();

		\Automattic\WooCommerce\Internal\WooPayments\WooPayments::install_actions();

		$this->assertSame( [], $this->get_deprecated_note_ids() );
	}

	public function test_it_removes_the_note_when_the_stored_version_is_missing() {
		delete_option( 'woocommerce_woocommerce_payments_version' );
		$this->create_deprecated_note();

		$this->migration->maybe_migrate();

		$this->assertSame( [], $this->get_deprecated_note_ids() );
	}

	/**
	 * @dataProvider versions_without_applying_migration_provider
	 */
	public function test_it_keeps_the_note_when_the_migration_was_already_applied( string $stored_wcpay_version ) {
		update_option( 'woocommerce_woocommerce_payments_version', $stored_wcpay_version );
		$this->create_deprecated_note();

		$this->migration->maybe_migrate();

		$this->assertNotSame( [], $this->get_deprecated_note_ids() );
	}

	public function versions_without_applying_migration_provider() {
		return [
			'same version'  => [ QualitativeFeedbackAdminNoteRemoval::VERSION_SINCE ],
			'newer version' => [ '11.3.0' ],
		];
	}

	private function create_deprecated_note() {
		$note = new Note();
		$note->set_name( NoteQualitativeFeedback::NOTE_NAME );
		$note->save();
	}

	private function get_deprecated_note_ids() {
		return ( WC_Data_Store::load( 'admin-note' ) )->get_notes_with_name( NoteQualitativeFeedback::NOTE_NAME );
	}
}
