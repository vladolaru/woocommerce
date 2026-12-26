<?php
class WC_Payments {
	public function start() {
		// The account is only for the admin.
		if ( is_admin() ) {
			include_once __DIR__ . '/class-wc-payments-account.php';
		}

		$this->run();
	}
}
