/** @format **/

/**
 * External dependencies
 */
import { __ } from '@wordpress/i18n';
import type { ChipType } from '../chip';

const status: {
	[ key: string ]: {
		type: ChipType;
		message: string;
	};
} = {
	warning_needs_response: {
		type: 'warning',
		message: __( 'Inquiry: Response needed', 'woocommerce' ),
	},
	warning_under_review: {
		type: 'primary',
		message: __( 'Inquiry: Under review', 'woocommerce' ),
	},
	warning_closed: {
		type: 'light',
		message: __( 'Inquiry: Closed', 'woocommerce' ),
	},
	needs_response: {
		type: 'warning',
		message: __( 'Response needed', 'woocommerce' ),
	},
	under_review: {
		type: 'primary',
		message: __( 'Under review', 'woocommerce' ),
	},
	charge_refunded: {
		type: 'light',
		message: __( 'Charge refunded', 'woocommerce' ),
	},
	won: {
		type: 'success',
		message: __( 'Won', 'woocommerce' ),
	},
	lost: {
		type: 'light',
		message: __( 'Lost', 'woocommerce' ),
	},
};

export default status;
