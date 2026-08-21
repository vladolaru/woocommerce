/**
 * External dependencies
 */
import { __ } from '@wordpress/i18n';

const RequirementsInfoObject: Record< string, string > = {
	'individual.id_number': __(
		'Personal Identification Number',
		'woocommerce'
	),
	'business_profile.url': __( 'Business Website', 'woocommerce' ),
	'company.tax_id': __( 'Business Number', 'woocommerce' ),
};

export default RequirementsInfoObject;
