/** @format **/

/**
 * External dependencies
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import disputeStatuses from 'wcpay/components/dispute-status-chip/mappings';
import type { ChipType } from '../chip';

interface StatusMapping {
	type: ChipType;
	message: string;
}

const formattedDisputeStatuses = Object.entries( disputeStatuses ).reduce(
	( statuses: Record< string, StatusMapping >, [ status, mapping ] ) => {
		statuses[ 'disputed_' + status ] = {
			type: mapping.type,
			message: status.startsWith( 'warning_' )
				? mapping.message
				: sprintf(
						/** translators: %s dispute status, e.g. Won, Lost, Under review, etc. */
						__( 'Disputed: %s', 'woocommerce' ),
						mapping.message
				  ),
		};
		return statuses;
	},
	{}
);

const paymentStatusMappings: Record< string, StatusMapping > = {
	refunded_partial: {
		type: 'light',
		message: __( 'Partial refund', 'woocommerce' ),
	},
	refunded_full: {
		type: 'light',
		message: __( 'Refunded', 'woocommerce' ),
	},
	paid: {
		type: 'success',
		message: __( 'Paid', 'woocommerce' ),
	},
	authorized: {
		type: 'primary',
		message: __( 'Payment authorized', 'woocommerce' ),
	},
	refund_failed: {
		type: 'alert',
		message: __( 'Refund failure', 'woocommerce' ),
	},
	failed: {
		type: 'alert',
		message: __( 'Payment failed', 'woocommerce' ),
	},
	blocked: {
		type: 'alert',
		message: __( 'Payment blocked', 'woocommerce' ),
	},
	fraud_outcome_review: {
		type: 'warning',
		message: __( 'Needs review', 'woocommerce' ),
	},
	fraud_outcome_block: {
		type: 'alert',
		message: __( 'Payment blocked', 'woocommerce' ),
	},
	...formattedDisputeStatuses,
};

export default paymentStatusMappings;
