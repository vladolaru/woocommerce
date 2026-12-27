<?php
/**
 * Registers the gateway's hooks next to a current WooCommerce Subscriptions, and prints what they do.
 *
 * @package WooCommerce\Payments\Tests
 */

use Automattic\WooCommerce\Internal\WooPayments\Account;
use Automattic\WooCommerce\Internal\WooPayments\ActionSchedulerService;
use Automattic\WooCommerce\Internal\WooPayments\CustomerService;
use Automattic\WooCommerce\Internal\WooPayments\FraudService;
use Automattic\WooCommerce\Internal\WooPayments\Gateway;
use Automattic\WooCommerce\Internal\WooPayments\LocalizationService;
use Automattic\WooCommerce\Internal\WooPayments\OrderService;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\TokenService;

// phpcs:disable VariableAnalysis -- Globals WordPress reads.

define( 'ABSPATH', $argv[1] );
define( 'WPINC', 'wp-includes' );
define( 'WC_PLUGIN_FILE', $argv[2] . '/woocommerce.php' );
define( 'WCPAY_PLUGIN_FILE', WC_PLUGIN_FILE );
define( 'WP_PLUGIN_DIR', dirname( $argv[2] ) );
define( 'WPMU_PLUGIN_DIR', ABSPATH . 'wp-content/mu-plugins' );
define( 'WP_PLUGIN_URL', 'https://example.test/wp-content/plugins' );

foreach ( [ 'compat', 'plugin', 'load', 'functions', 'link-template' ] as $file ) {
	require ABSPATH . WPINC . '/' . $file . '.php';
}
require $argv[2] . '/vendor/autoload.php';
foreach ( array_slice( $argv, 3 ) as $file ) {
	require_once $file;
}

/** Marks a WooCommerce Subscriptions version with the current filters. */
class WC_Subscriptions_Data_Copier {}

$wp_plugin_paths = [];
$options         = [
	'woocommerce_woocommerce_payments_settings' => [
		'enabled'     => 'yes',
		'saved_cards' => 'yes',
	],
	'wcpay_check_subscriptions_eligibility_after_onboarding' => '0',
	'_wcpay_feature_subscriptions'              => '1',
	'_wcpay_feature_stripe_billing'             => '0',
];
foreach ( $options as $option => $value ) {
	add_filter(
		'pre_option_' . $option,
		static function () use ( $value ) {
			return $value;
		}
	);
}

// Registration needs typed collaborators. The metadata callbacks do not use their state.
$dependency    = static function ( string $name ) {
	return ( new ReflectionClass( $name ) )->newInstanceWithoutConstructor();
};
$token_service = $dependency( TokenService::class );
$card          = new \Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\UpePaymentMethod( $token_service, \Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\CardDefinition::class );
$gateway       = new Gateway(
	$dependency( ApiClient::class ),
	$dependency( Account::class ),
	$dependency( CustomerService::class ),
	$token_service,
	$dependency( ActionSchedulerService::class ),
	$card,
	[ 'card' => $card ],
	$dependency( OrderService::class ),
	$dependency( \Automattic\WooCommerce\Internal\WooPayments\DuplicatePaymentPreventionService::class ),
	$dependency( LocalizationService::class ),
	$dependency( FraudService::class ),
	$dependency( \Automattic\WooCommerce\Internal\WooPayments\DuplicatesDetectionService::class )
);
$gateway->init_hooks();

$data         = [
	'_new_order_tracking_complete' => 'yes',
	'_intent_id'                   => 'pi_old_payment',
	'_payment_method_id'           => 'pm_reusable',
];
$renewal_hook = 'wc_subscriptions_renewal_order_data';
$object_hook  = 'wc_subscriptions_object_data';

echo json_encode(
	[
		$gateway->supports( 'subscriptions' ),
		has_action( 'init', [ $gateway, 'maybe_update_properties_with_country' ] ),
		has_filter( $renewal_hook, [ $gateway, 'remove_data_renewal_order' ] ),
		has_filter( $object_hook, [ $gateway, 'remove_single_payment_data' ] ),
		apply_filters( $renewal_hook, $data, null, null ),
		apply_filters( $object_hook, $data ),
	],
	JSON_THROW_ON_ERROR
);
