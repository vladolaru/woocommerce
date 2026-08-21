/**
 * External dependencies
 */
import { __, _x } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { getSetting } from 'wcpay/utils/wc-settings';
import { depositStatusLabels } from 'deposits/strings';

const depositStatusOptions = Object.entries( depositStatusLabels )
	// Ignore the 'deducted' status, which is only a display status and not to be used in filters.
	.filter( ( [ status ] ) => status !== 'deducted' )
	.map( ( [ status, label ] ) => {
		if ( status === 'paid' ) {
			return {
				label: __( 'Completed', 'woocommerce' ),
				value: 'paid',
			};
		}
		return { label, value: status };
	} );

export const filters = [
	{
		label: __( 'Payout currency', 'woocommerce' ),
		param: 'store_currency_is',
		staticParams: [
			'paged',
			'per_page',
			'orderby',
			'order',
			'filter',
			'date_before',
			'date_after',
			'date_between',
			'status_is',
			'status_is_not',
			'match',
		],
		showFilters: () => false,
		filters: [
			{
				label: __( 'All', 'woocommerce' ),
				value: '---',
			},
			// Other values are getting injected later, taking values from store.
		],
		defaultValue: '---',
	},
	{
		label: __( 'Show', 'woocommerce' ),
		param: 'filter',
		staticParams: [
			'paged',
			'per_page',
			'orderby',
			'order',
			'store_currency_is',
		],
		showFilters: () => true,
		filters: [
			{
				label: __( 'All payouts', 'woocommerce' ),
				value: 'all',
			},
			{
				label: __( 'Advanced filters', 'woocommerce' ),
				value: 'advanced',
			},
		],
	},
	// Declare advanced filters here.
];

// TODO: Remove this and all the checks once we drop support of WooCommerce 7.7 and below.
const wooCommerceVersionString = getSetting( 'wcVersion' );
const wooCommerceVersion = parseFloat( wooCommerceVersionString ); // This will parse 7.7.1 to 7.7, but it's fine for this purpose

/*eslint-disable max-len*/
export const advancedFilters = {
	/** translators: A sentence describing filters for deposits. See screen shot for context: https://d.pr/i/NcGpwL */
	title:
		wooCommerceVersion < 7.8
			? __( 'Payouts match {{select /}} filters', 'woocommerce' )
			: __( 'Payouts match <select /> filters', 'woocommerce' ),
	filters: {
		date: {
			labels: {
				add: __( 'Date', 'woocommerce' ),
				remove: __(
					'Remove payout date filter',
					'woocommerce'
				),
				rule: __(
					'Select a payout date filter match',
					'woocommerce'
				),
				/* translators: A sentence describing a deposit date filter. See screen shot for context: https://d.pr/i/NcGpwL */
				title:
					wooCommerceVersion < 7.8
						? __(
								'{{title}}Date{{/title}} {{rule /}} {{filter /}}',
								'woocommerce'
						  )
						: __(
								'<title>Date</title> <rule /> <filter />',
								'woocommerce'
						  ),
				filter: __( 'Select a payout date', 'woocommerce' ),
			},
			rules: [
				{
					value: 'before',
					label: __( 'Before', 'woocommerce' ),
				},
				{
					value: 'after',
					label: __( 'After', 'woocommerce' ),
				},
				{
					value: 'between',
					label: __( 'Between', 'woocommerce' ),
				},
			],
			input: {
				component: 'Date',
			},
		},
		status: {
			labels: {
				add: __( 'Status', 'woocommerce' ),
				remove: __(
					'Remove payout status filter',
					'woocommerce'
				),
				rule: __(
					'Select a payout status filter match',
					'woocommerce'
				),
				/* translators: A sentence describing a deposit status filter. See screen shot for context: https://d.pr/i/NcGpwL */
				title:
					wooCommerceVersion < 7.8
						? __(
								'{{title}}Status{{/title}} {{rule /}} {{filter /}}',
								'woocommerce'
						  )
						: __(
								'<title>Status</title> <rule /> <filter />',
								'woocommerce'
						  ),
				filter: __( 'Select a payout status', 'woocommerce' ),
			},
			rules: [
				{
					value: 'is',
					/* translators: Sentence fragment, logical, "Is" refers to searching for deposits matching a chosen deposit status. Screenshot for context: https://d.pr/i/NcGpwL */
					label: _x( 'Is', 'payout status', 'woocommerce' ),
				},
				{
					value: 'is_not',
					/* translators: Sentence fragment, logical, "Is not" refers to searching for deposits that don\'t match a chosen deposit status. Screenshot for context: https://d.pr/i/NcGpwL */
					label: _x(
						'Is not',
						'payout status',
						'woocommerce'
					),
				},
			],
			input: {
				component: 'SelectControl',
				options: depositStatusOptions,
			},
		},
	},
};
