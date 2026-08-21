/**
 * External dependencies
 */
import { __ } from '@wordpress/i18n';

/**
 * Tax description mapping for localization.
 * Keys are the tax descriptions from the API response.
 * Values are the translatable strings.
 *
 * @see Transaction_Fee_Tax_Service::format_tax_name_from_fee_detail()
 * for the server-side implementation of the tax descriptions.
 */
const taxDescriptions: Record< string, string > = {
	// European Union VAT
	'AT VAT': __( 'AT VAT', 'woocommerce' ), // Austria
	'BE VAT': __( 'BE VAT', 'woocommerce' ), // Belgium
	'BG VAT': __( 'BG VAT', 'woocommerce' ), // Bulgaria
	'CY VAT': __( 'CY VAT', 'woocommerce' ), // Cyprus
	'CZ VAT': __( 'CZ VAT', 'woocommerce' ), // Czech Republic
	'DE VAT': __( 'DE VAT', 'woocommerce' ), // Germany
	'DK VAT': __( 'DK VAT', 'woocommerce' ), // Denmark
	'EE VAT': __( 'EE VAT', 'woocommerce' ), // Estonia
	'ES VAT': __( 'ES VAT', 'woocommerce' ), // Spain
	'FI VAT': __( 'FI VAT', 'woocommerce' ), // Finland
	'FR VAT': __( 'FR VAT', 'woocommerce' ), // France
	'GB VAT': __( 'UK VAT', 'woocommerce' ), // United Kingdom
	'GR VAT': __( 'GR VAT', 'woocommerce' ), // Greece
	'HR VAT': __( 'HR VAT', 'woocommerce' ), // Croatia
	'HU VAT': __( 'HU VAT', 'woocommerce' ), // Hungary
	'IE VAT': __( 'IE VAT', 'woocommerce' ), // Ireland
	'IT VAT': __( 'IT VAT', 'woocommerce' ), // Italy
	'LT VAT': __( 'LT VAT', 'woocommerce' ), // Lithuania
	'LU VAT': __( 'LU VAT', 'woocommerce' ), // Luxembourg
	'LV VAT': __( 'LV VAT', 'woocommerce' ), // Latvia
	'MT VAT': __( 'MT VAT', 'woocommerce' ), // Malta
	'NO VAT': __( 'NO VAT', 'woocommerce' ), // Norway
	'NL VAT': __( 'NL VAT', 'woocommerce' ), // Netherlands
	'PL VAT': __( 'PL VAT', 'woocommerce' ), // Poland
	'PT VAT': __( 'PT VAT', 'woocommerce' ), // Portugal
	'RO VAT': __( 'RO VAT', 'woocommerce' ), // Romania
	'SE VAT': __( 'SE VAT', 'woocommerce' ), // Sweden
	'SI VAT': __( 'SI VAT', 'woocommerce' ), // Slovenia
	'SK VAT': __( 'SK VAT', 'woocommerce' ), // Slovakia

	// GST Countries
	'AU GST': __( 'AU GST', 'woocommerce' ), // Australia
	'NZ GST': __( 'NZ GST', 'woocommerce' ), // New Zealand
	'SG GST': __( 'SG GST', 'woocommerce' ), // Singapore

	// Other Tax Systems
	'CH VAT': __( 'CH VAT', 'woocommerce' ), // Switzerland
	'JP JCT': __( 'JP JCT', 'woocommerce' ), // Japan Consumption Tax

	// Fallback for unknown tax descriptions
	default: __( 'Tax', 'woocommerce' ),
};

/**
 * Get the localized tax description.
 *
 * @param {string} taxDescription - The tax description from the API
 * @return {string} The localized tax description
 */
export const getLocalizedTaxDescription = (
	taxDescription: string
): string => {
	return taxDescription in taxDescriptions
		? taxDescriptions[ taxDescription ]
		: taxDescriptions.default;
};
