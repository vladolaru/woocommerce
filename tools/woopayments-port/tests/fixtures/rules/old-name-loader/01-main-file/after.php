<?php
require_once __DIR__ . '/vendor/autoload_packages.php';
\Automattic\WooCommerce\Internal\WooPayments\Legacy\OldNames::register();

add_action( 'init', 'start' );
