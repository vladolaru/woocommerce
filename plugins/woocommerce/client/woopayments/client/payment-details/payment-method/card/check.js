/** @format **/

/**
 * External dependencies
 */

import { __ } from '@wordpress/i18n';

const PaymentDetailsPaymentMethodCheck = ( props ) => {
	const { checked } = props;

	switch ( checked ) {
		case 'pass':
			return __( 'Passed', 'woocommerce' );
		case 'fail':
			return __( 'Failed', 'woocommerce' );
		case 'unavailable':
			return __( 'Unavailable', 'woocommerce' );
		default:
			return __( 'Not checked', 'woocommerce' );
	}
};

export default PaymentDetailsPaymentMethodCheck;
