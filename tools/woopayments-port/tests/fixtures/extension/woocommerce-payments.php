<?php
/**
 * Plugin Name: WooPayments
 * WC requires at least: 7.6
 * WC tested up to: 11.3.0
 * Requires at least: 6.0
 * Version: 11.3.1
 */

defined( 'ABSPATH' ) || exit;

define( 'WCPAY_PLUGIN_FILE', __FILE__ );
define( 'WCPAY_ABSPATH', __DIR__ . '/' );

require_once __DIR__ . '/vendor/autoload_packages.php';
require_once WCPAY_ABSPATH . 'includes/class-wc-payments.php';

add_action( 'plugins_loaded', [ WC_Payments::class, 'init' ] );
