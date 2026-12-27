/** @format **/

/**
 * External dependencies
 */
import { __ } from '@wordpress/i18n';

// Mapping of transaction types to display string.
export const displayType = {
	charge: __( 'Charge', 'woocommerce' ),
	payment: __( 'Payment', 'woocommerce' ),
	payment_failure_refund: __(
		'Payment failure refund',
		'woocommerce'
	),
	payment_refund: __( 'Payment refund', 'woocommerce' ),
	refund: __( 'Refund', 'woocommerce' ),
	refund_failure: __( 'Refund failure', 'woocommerce' ),
	partial_capture_reversal: __(
		'Uncaptured amount released',
		'woocommerce'
	),
	dispute: __( 'Dispute', 'woocommerce' ),
	dispute_reversal: __( 'Dispute reversal', 'woocommerce' ),
	card_reader_fee: __( 'Reader fee', 'woocommerce' ),
	financing_payout: __( 'Loan disbursement', 'woocommerce' ),
	financing_paydown: __( 'Loan repayment', 'woocommerce' ),
	fee_refund: __( 'Fee refund', 'woocommerce' ),
	network_costs: __( 'Network costs', 'woocommerce' ),
};

// Mapping of transaction device type string.
export const sourceDevice = {
	android: __( 'Android', 'woocommerce' ),
	ios: __( 'iPhone', 'woocommerce' ),
};

// Mapping of transaction channel type string.
export const channel = {
	online: __( 'Online store', 'woocommerce' ),
	in_person: __( 'In-Person', 'woocommerce' ),
	in_person_pos: __( 'In-Person (POS)', 'woocommerce' ),
};

// Mapping of transaction risk level string.
export const riskLevel = {
	'0': __( 'Normal', 'woocommerce' ),
	'1': __( 'Elevated', 'woocommerce' ),
	'2': __( 'Highest', 'woocommerce' ),
};
