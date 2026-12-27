<?php
/**
 * Display a notice to merchants that have WCPay installed (and don't have UPE enabled)
 * to inform them that they can enable additional payment methods.
 *
 * @package WooCommerce\Payments\Admin
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Notes;

use Automattic\WooCommerce\Admin\Notes\NoteTraits;

defined( 'ABSPATH' ) || exit;

/**
 * Class WC_Payments_Notes_Additional_Payment_Methods
 */
class NoteAdditionalPaymentMethods {
	use NoteTraits;

	/**
	 * Name of the note for use in the database.
	 */
	const NOTE_NAME = 'wc-payments-notes-additional-payment-methods';

	/**
	 * Get the note.
	 */
	public static function get_note() {
		// The notice should not be shown anymore because UPE is the default now.
		return false;
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WC_Payments_Notes_Additional_Payment_Methods', false ) || \class_alias( NoteAdditionalPaymentMethods::class, 'WC_Payments_Notes_Additional_Payment_Methods', false );
