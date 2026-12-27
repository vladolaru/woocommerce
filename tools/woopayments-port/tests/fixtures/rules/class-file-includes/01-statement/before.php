<?php
class WC_Payments {
	public function start() {
		include_once __DIR__ . '/class-wc-payments-account.php';

		require_once __DIR__ . '/wcpay-functions.php';
	}
}
