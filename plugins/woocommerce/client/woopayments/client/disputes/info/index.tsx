/** @format **/

/**
 * External dependencies
 */
import React from 'react';
import { __ } from '@wordpress/i18n';
import { Link } from '@woocommerce/components';

/**
 * Internal dependencies.
 */
import OrderLink from 'components/order-link';
import { getDetailsURL } from 'components/details-link';
import { reasons } from '../strings';
import { formatStringValue } from 'utils';
import { formatExplicitCurrency } from 'multi-currency/interface/functions';
import './style.scss';
import Loadable from 'components/loadable';
import { Dispute } from 'wcpay/types/disputes';
import { formatDateTimeFromTimestamp } from 'wcpay/utils/date-time';

const fields: { key: string; label: string }[] = [
	{ key: 'created', label: __( 'Dispute date', 'woocommerce' ) },
	{ key: 'amount', label: __( 'Disputed amount', 'woocommerce' ) },
	{ key: 'dueBy', label: __( 'Respond by', 'woocommerce' ) },
	{ key: 'reason', label: __( 'Reason', 'woocommerce' ) },
	{ key: 'order', label: __( 'Order', 'woocommerce' ) },
	{ key: 'customer', label: __( 'Customer', 'woocommerce' ) },
	{
		key: 'transactionId',
		label: __( 'Transaction ID', 'woocommerce' ),
	},
];

const composeTransactionIdLink = ( dispute: Dispute ): JSX.Element => {
	const chargeId = dispute.charge.id;
	return (
		<Link href={ getDetailsURL( chargeId, 'transactions' ) }>
			{ chargeId }
		</Link>
	);
};

const composeDisputeReason = ( dispute: Dispute ): string => {
	const reasonMapping = reasons[ dispute.reason ];
	return reasonMapping
		? reasonMapping.display
		: formatStringValue( dispute.reason );
};

const Info = ( {
	dispute,
	isLoading,
}: {
	dispute: Dispute;
	isLoading: boolean;
} ): JSX.Element => {
	const data: Record< string, any > = isLoading
		? {
				created: __( 'Created date', 'woocommerce' ),
				amount: __( 'Amount', 'woocommerce' ),
				dueBy: __( 'Due by date', 'woocommerce' ),
				reason: __( 'Dispute reason', 'woocommerce' ),
				order: __( 'Order link', 'woocommerce' ),
				customer: __( 'Customer name', 'woocommerce' ),
				transactionId: __( 'Transaction link', 'woocommerce' ),
		  }
		: {
				created: formatDateTimeFromTimestamp( dispute.created ),
				amount: formatExplicitCurrency(
					dispute.amount || 0,
					dispute.currency || 'USD'
				),
				dueBy: dispute.evidence_details
					? formatDateTimeFromTimestamp(
							dispute.evidence_details.due_by,
							{ separator: ' - ', includeTime: true }
					  )
					: null,
				reason: composeDisputeReason( dispute ),
				order: dispute.order ? (
					<OrderLink order={ dispute.order } />
				) : null,
				customer: dispute.charge.billing_details.name,
				transactionId: composeTransactionIdLink( dispute ),
		  };

	return (
		<div className="wcpay-dispute-info">
			{ fields.map( ( { key, label } ) => {
				if ( data[ key ] == null ) {
					return null;
				}
				return (
					<div key={ key } className="wcpay-dispute-info-item">
						<Loadable isLoading={ isLoading } display="inline">
							<span className="wcpay-dispute-info-key">{ `${ label }: ` }</span>
							<span className="wcpay-dispute-info-value">
								{ data[ key ] }
							</span>
						</Loadable>
					</div>
				);
			} ) }
		</div>
	);
};

export default Info;
