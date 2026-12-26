<?php
$exception = include __DIR__ . '/../../src/Internal/WooPayments/Exceptions/ApiException.php';
$root      = dirname( __DIR__ );
$script    = file_get_contents( $root . '/../client/woopayments/client/index.js' );
$main      = WCPAY_ABSPATH . '../includes/woopayments/wcpay-functions.php';
$built     = __DIR__ . '/../dist/index.asset.php';
