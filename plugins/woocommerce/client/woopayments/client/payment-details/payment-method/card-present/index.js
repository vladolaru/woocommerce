/** @format **/

/**
 * External dependencies
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import PaymentDetailsPaymentMethodDetail from '../detail';

const getCardNetworkDisplayName = ( network ) => {
	const networkDisplayNames = {
		cartes_bancaires: __( 'Cartes Bancaires', 'woocommerce' ),
		cb: __( 'Cartes Bancaires', 'woocommerce' ),
		eftpos: __( 'eftpos', 'woocommerce' ),
		eftpos_au: __( 'eftpos', 'woocommerce' ),
	};

	if ( ! network ) {
		return __( 'Unknown', 'woocommerce' );
	}

	return (
		networkDisplayNames[ network ] ??
		network.charAt( 0 ).toUpperCase() + network.slice( 1 )
	);
};

/**
 * Extracts and formats payment method details from a card-present charge.
 *
 * @param {Object} charge The charge object.
 * @return {Object}       A flat hash of all necessary values.
 */
const formatPaymentMethodDetails = ( charge ) => {
	const { billing_details: billingDetails, payment_method: id } = charge;

	const {
		last4,
		fingerprint,
		exp_month: month,
		exp_year: year,
		funding,
		network,
		country: countryCode,
	} = charge.payment_method_details.card_present;

	const { name, email, formatted_address: formattedAddress } = billingDetails;

	// Format the date, MM/YYYY. No translations needed.
	const date = month + ' / ' + year;

	// Generate the full funding type.
	const fundingTypes = {
		credit: __( 'credit', 'woocommerce' ),
		debit: __( 'debit', 'woocommerce' ),
		prepaid: __( 'prepaid', 'woocommerce' ),
		unknown: __( 'unknown', 'woocommerce' ),
	};
	const cardType = sprintf(
		// Translators: %1$s card network, %2$s card funding (prepaid, credit, etc.).
		__( '%1$s %2$s card', 'woocommerce' ),
		getCardNetworkDisplayName( network ),
		fundingTypes[ funding ]
	);

	// Use the full country name.
	const country = wcSettings.countries[ countryCode ];

	return {
		last4,
		fingerprint,
		date,
		cardType,
		id,
		name,
		email,
		country,
		formattedAddress,
	};
};

/**
 * Placeholders to display while loading.
 */
const paymentMethodPlaceholders = {
	last4: '0000',
	fingerprint: __( 'fingerprint placeholder', 'woocommerce' ),
	date: __( 'date placeholder', 'woocommerce' ),
	cardType: __( 'card type placeholder', 'woocommerce' ),
	id: __( 'id placeholder', 'woocommerce' ),
	name: __( 'name placeholder', 'woocommerce' ),
	email: __( 'email placeholder', 'woocommerce' ),
	formattedAddress: __( 'address placeholder', 'woocommerce' ),
	country: __( 'country placeholder', 'woocommerce' ),
};

const CardPresentDetails = ( { charge = {}, isLoading } ) => {
	const details =
		charge && charge.payment_method_details
			? formatPaymentMethodDetails( charge )
			: paymentMethodPlaceholders;

	const {
		last4,
		date,
		cardType,
		id,
		name,
		email,
		country,
		formattedAddress,
	} = details;

	// Shorthand for more readable code.
	const Detail = PaymentDetailsPaymentMethodDetail;

	return (
		<div className="payment-method-details">
			<div className="payment-method-details__column">
				<Detail
					isLoading={ isLoading }
					label={ __( 'Number', 'woocommerce' ) }
				>
					&bull;&bull;&bull;&bull;&nbsp;{ last4 }
				</Detail>

				<Detail
					isLoading={ isLoading }
					label={ __( 'Expires', 'woocommerce' ) }
				>
					{ date }
				</Detail>

				<Detail
					isLoading={ isLoading }
					label={ __( 'Type', 'woocommerce' ) }
				>
					{ cardType }
				</Detail>

				<Detail
					isLoading={ isLoading }
					label={ __( 'ID', 'woocommerce' ) }
				>
					{ id }
				</Detail>
			</div>

			<div className="payment-method-details__column">
				<Detail
					isLoading={ isLoading }
					label={ __( 'Owner', 'woocommerce' ) }
				>
					{ name }
				</Detail>

				<Detail
					isLoading={ isLoading }
					label={ __( 'Owner email', 'woocommerce' ) }
				>
					{ email }
				</Detail>

				<Detail
					isLoading={ isLoading }
					label={ __( 'Address', 'woocommerce' ) }
				>
					<span
						dangerouslySetInnerHTML={ {
							__html: formattedAddress,
						} }
					/>
				</Detail>

				<Detail
					isLoading={ isLoading }
					label={ __( 'Origin', 'woocommerce' ) }
				>
					{ country }
				</Detail>
			</div>
		</div>
	);
};

export default CardPresentDetails;
