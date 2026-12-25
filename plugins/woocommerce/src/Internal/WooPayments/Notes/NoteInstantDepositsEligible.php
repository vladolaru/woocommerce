<?php
/**
 * Notify merchant that they are eligible for Instant Deposits.
 *
 * @package WooCommerce\Payments\Admin
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Notes;

use Automattic\WooCommerce\Admin\Notes\Note;
use Automattic\WooCommerce\Admin\Notes\NoteTraits;
use Automattic\WooCommerce\Internal\WooPayments\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Class WC_Payments_Notes_Instant_Deposits_Eligible
 */
class NoteInstantDepositsEligible {
	use NoteTraits;

	/**
	 * Name of the note for use in the database.
	 */
	const NOTE_NAME = 'wc-payments-notes-instant-deposits-eligible';

	/**
	 * Get the note.
	 */
	public static function get_note() {
		$note = new Note();

		$note->set_title(
			sprintf(
				/* translators: %s: WooPayments */
				__( 'You’re now eligible to receive Instant Payouts with %s', 'woocommerce-payments' ),
				'WooPayments'
			)
		);
		$note->set_content(
			Utils::esc_interpolated_html(
				sprintf(
					/* translators: %s: WooPayments */
					__( "Get immediate access to your funds when you need them – including nights, weekends, and holidays. With %s' <a>Instant Payouts feature</a>, you're able to transfer your earnings to a debit card within minutes.", 'woocommerce-payments' ),
					'WooPayments'
				),
				[ 'a' => '<a href="https://woocommerce.com/document/woopayments/payouts/instant-payouts/">' ]
			)
		);
		$note->set_content_data( (object) [] );
		$note->set_type( Note::E_WC_ADMIN_NOTE_INFORMATIONAL );
		$note->set_name( self::NOTE_NAME );
		$note->set_source( 'woocommerce-payments' );
		$note->add_action(
			self::NOTE_NAME,
			__( 'Request an instant payout', 'woocommerce-payments' ),
			'https://woocommerce.com/document/woopayments/payouts/instant-payouts/#request-an-instant-payout',
			'unactioned',
			true
		);

		return $note;
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WC_Payments_Notes_Instant_Deposits_Eligible', false ) || \class_alias( NoteInstantDepositsEligible::class, 'WC_Payments_Notes_Instant_Deposits_Eligible', false );
