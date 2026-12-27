<?php
$exception = include __DIR__ . '/exceptions/class-api-exception.php';
$root      = dirname( __DIR__ );
$script    = file_get_contents( $root . '/client/index.js' );
$main      = WCPAY_ABSPATH . 'includes/wcpay-functions.php';
$built     = __DIR__ . '/../dist/index.asset.php';
