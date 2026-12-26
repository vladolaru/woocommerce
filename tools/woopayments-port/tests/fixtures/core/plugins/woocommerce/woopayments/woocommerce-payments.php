<?php
/**
 * Plugin Name: WooPayments
 */

defined( 'ABSPATH' ) || exit;

define( 'WCPAY_PLUGIN_FILE', __FILE__ );
define( 'WCPAY_ABSPATH', __DIR__ . '/' );

require_once __DIR__ . '/vendor/autoload_packages.php';
\Automattic\WooCommerce\Internal\WooPayments\Legacy\OldNames::register();

add_action( 'plugins_loaded', [ 'WC_Payments', 'init' ] );
