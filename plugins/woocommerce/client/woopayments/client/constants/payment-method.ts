/**
 * External dependencies
 */
import { __ } from '@wordpress/i18n';

/**
 * FLAG: PAYMENT_METHODS_LIST
 * New payment methods should be added here, the value should match the definition ID.
 */
enum PAYMENT_METHOD_IDS {
	AFFIRM = 'affirm',
	AFTERPAY_CLEARPAY = 'afterpay_clearpay',
	ALIPAY = 'alipay',
	AMAZON_PAY = 'amazon_pay',
	APPLE_PAY = 'apple_pay',
	AU_BECS_DEBIT = 'au_becs_debit',
	BANCONTACT = 'bancontact',
	CARD = 'card',
	CARD_PRESENT = 'card_present',
	EPS = 'eps',
	GIROPAY = 'giropay',
	GOOGLE_PAY = 'google_pay',
	GRABPAY = 'grabpay',
	IDEAL = 'ideal',
	KLARNA = 'klarna',
	LINK = 'link',
	MULTIBANCO = 'multibanco',
	P24 = 'p24',
	SEPA_DEBIT = 'sepa_debit',
	SOFORT = 'sofort',
	WECHAT_PAY = 'wechat_pay',
}

export enum PAYMENT_METHOD_BRANDS {
	AMEX = 'amex',
	CARTES_BANCAIRES = 'cartes_bancaires',
	DINERS = 'diners',
	DISCOVER = 'discover',
	EFTPOS_AU = 'eftpos_au',
	JCB = 'jcb',
	MASTERCARD = 'mastercard',
	UNIONPAY = 'unionpay',
	VISA = 'visa',
}

// This constant is used for rendering tooltip titles for "payment methods" in transaction list and details pages.
// eslint-disable-next-line @typescript-eslint/naming-convention
export const TRANSACTION_PAYMENT_METHOD_TITLES = {
	ach_credit_transfer: __( 'ACH Credit Transfer', 'woocommerce' ),
	ach_debit: __( 'ACH Debit', 'woocommerce' ),
	acss_debit: __( 'ACSS Debit', 'woocommerce' ),
	amazon_pay: __( 'Amazon Pay', 'woocommerce' ),
	amex: __( 'American Express', 'woocommerce' ),
	card: __( 'Card Payment', 'woocommerce' ),
	card_present: __( 'In-Person Card Payment', 'woocommerce' ),
	cartes_bancaires: __( 'Cartes Bancaires', 'woocommerce' ),
	diners: __( 'Diners Club', 'woocommerce' ),
	discover: __( 'Discover', 'woocommerce' ),
	eftpos_au: __( 'eftpos', 'woocommerce' ),
	jcb: __( 'JCB', 'woocommerce' ),
	mastercard: __( 'Mastercard', 'woocommerce' ),
	stripe_account: __( 'Stripe Account', 'woocommerce' ),
	unionpay: __( 'Union Pay', 'woocommerce' ),
	visa: __( 'Visa', 'woocommerce' ),
};

export default PAYMENT_METHOD_IDS;
